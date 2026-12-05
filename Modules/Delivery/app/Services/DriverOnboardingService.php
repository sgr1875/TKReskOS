<?php

namespace Modules\Delivery\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Delivery\Models\Delivery;
use Modules\Delivery\Models\DeliveryOtp;
use Modules\Delivery\Models\Rider;
use Modules\Sms\Services\WhatsApp\WhatsAppService;
use Throwable;

/**
 * Driver self sign-up and PIN recovery. Phone ownership is proven with a 6-digit code sent on WhatsApp.
 * Identity documents are stored on the private disk and only served to staff with the riders permission.
 */
class DriverOnboardingService
{
    public const OTP_TTL_MINUTES = 10;

    private const OTP_MAX_ATTEMPTS = 5;

    private const OTP_RESEND_SECONDS = 60;

    private const OTP_MAX_PER_HOUR = 5;

    private const TOKEN_TTL_HOURS = 24;

    public const DOCUMENT_DISK = 'local';

    public const DOCUMENT_TYPES = ['aadhaar', 'pan', 'license'];

    public function __construct(private DeliveryService $deliveries) {}

    public function defaultBranchId(): int
    {
        return (int) DB::table('branches')->orderBy('id')->value('id');
    }

    /** Create a sign-up code and send it on WhatsApp. The name and PIN wait in the code row until it is verified. */
    public function requestSignupCode(int $branchId, string $name, string $phone, string $pin, string $gender): void
    {
        $phone = $this->phoneOrFail($phone);

        $existing = $this->riderFor($branchId, $phone);
        if ($existing && in_array($existing->onboarding_status, [Rider::APPROVED, Rider::PENDING_REVIEW], true)) {
            throw ValidationException::withMessages([
                'phone' => $existing->isApproved()
                    ? 'This number is already registered. Sign in, or use Forgot PIN if you lost your PIN.'
                    : 'Your documents are already under review. We will message you on WhatsApp.',
            ]);
        }

        $this->sendCode($branchId, $phone, DeliveryOtp::SIGNUP, [
            'name' => Str::limit(trim($name), 120, ''),
            'gender' => $gender,
            'pin_hash' => Hash::make($pin),
        ]);
    }

    /** Check the sign-up code. Creates the driver (or resumes an unfinished sign-up) and returns the applicant token. */
    public function verifySignupCode(int $branchId, string $phone, string $code): array
    {
        $phone = $this->phoneOrFail($phone);
        $otp = $this->consumeCode($branchId, $phone, DeliveryOtp::SIGNUP, $code);

        $rider = $this->riderFor($branchId, $phone);
        if ($rider && in_array($rider->onboarding_status, [Rider::APPROVED, Rider::PENDING_REVIEW], true)) {
            throw ValidationException::withMessages(['code' => 'This number is already registered. Sign in instead.']);
        }

        $token = Str::random(48);
        $fields = [
            'name' => $otp->name ?: ($rider->name ?? 'Driver'),
            'gender' => $otp->gender,
            'pin_hash' => $otp->pin_hash,
            'phone_verified_at' => now(),
            'onboarding_status' => Rider::DOCUMENTS_PENDING,
            'api_token_hash' => hash('sha256', $token),
            'api_token_expires_at' => now()->addHours(self::TOKEN_TTL_HOURS),
        ];

        if ($rider) {
            $rider->update($fields + ['is_active' => true]);
        } else {
            $rider = Rider::create($fields + [
                'branch_id' => $branchId,
                'phone' => $phone,
                'is_active' => true,
            ]);
        }

        return [
            'token' => $token,
            'expires_at' => $rider->api_token_expires_at->toIso8601String(),
            'rider' => $rider->refresh(),
        ];
    }

    /**
     * Save the identity numbers and images, then queue the application for staff review.
     *
     * @param  array{aadhaar_number: string, pan_number: string, license_number: string}  $numbers
     * @param  array{aadhaar_image: UploadedFile, pan_image: UploadedFile, license_image: UploadedFile}  $files
     */
    public function submitDocuments(Rider $rider, array $numbers, array $files): Rider
    {
        $rider = $this->attachDocuments($rider, $numbers, $files);
        $rider->update([
            'onboarding_status' => Rider::PENDING_REVIEW,
            'submitted_at' => now(),
            'reviewed_at' => null,
            'rejection_reason' => null,
        ]);

        return $rider->refresh();
    }

    /** Store numbers and photos without changing the approval state (used by staff). */
    public function attachDocuments(Rider $rider, array $numbers, array $files): Rider
    {
        $paths = [];
        foreach (self::DOCUMENT_TYPES as $type) {
            $file = $files[$type.'_image'];
            $paths[$type.'_image_path'] = $file->storeAs(
                'delivery-drivers/'.$rider->id,
                $type.'.'.$this->extension($file),
                ['disk' => self::DOCUMENT_DISK],
            );
        }

        // Remove images from an earlier attempt that used a different file extension.
        foreach (self::DOCUMENT_TYPES as $type) {
            $old = $rider->{$type.'_image_path'};
            if ($old && $old !== $paths[$type.'_image_path']) {
                Storage::disk(self::DOCUMENT_DISK)->delete($old);
            }
        }

        $rider->update($paths + [
            'aadhaar_number' => preg_replace('/\s+/', '', $numbers['aadhaar_number']),
            'pan_number' => strtoupper($numbers['pan_number']),
            'license_number' => strtoupper(preg_replace('/[\s-]+/', '', $numbers['license_number'])),
        ]);

        return $rider->refresh();
    }

    /**
     * Delete a driver and their identity images. Past deliveries stay in history with the driver unset.
     * A driver on a live delivery cannot be deleted; disable them instead.
     */
    public function destroy(Rider $rider): void
    {
        if (Delivery::query()->where('rider_id', $rider->id)->whereIn('status', [Delivery::ASSIGNED, Delivery::PICKED_UP])->exists()) {
            throw ValidationException::withMessages(['rider' => 'This driver has a delivery in progress. Disable them instead, and delete after it is finished.']);
        }

        DB::transaction(function () use ($rider) {
            $rider->delete();
        });
        Storage::disk(self::DOCUMENT_DISK)->deleteDirectory('delivery-drivers/'.$rider->id);
    }

    /** Send a PIN-reset code to an approved driver. Unknown numbers get the same reply, so the sign-up status is not revealed. */
    public function requestPinResetCode(int $branchId, string $phone): void
    {
        $phone = $this->phoneOrFail($phone);
        $rider = $this->riderFor($branchId, $phone);
        if (! $rider || ! $rider->isApproved()) {
            return;
        }

        $this->sendCode($branchId, $phone, DeliveryOtp::PIN_RESET, ['pin_hash' => null], $rider);
    }

    public function resetPin(int $branchId, string $phone, string $code, string $pin): void
    {
        $phone = $this->phoneOrFail($phone);
        $otp = $this->consumeCode($branchId, $phone, DeliveryOtp::PIN_RESET, $code);

        $rider = $this->riderFor($branchId, $phone);
        if (! $rider || ! $rider->isApproved()) {
            throw ValidationException::withMessages(['code' => 'This code is no longer valid. Ask for a new one.']);
        }

        $rider->update([
            'pin_hash' => Hash::make($pin),
            'api_token_hash' => null,
            'api_token_expires_at' => null,
        ]);
    }

    public function approve(Rider $rider): Rider
    {
        $this->assertHasDocuments($rider);
        $rider->update([
            'onboarding_status' => Rider::APPROVED,
            'is_active' => true,
            'reviewed_at' => now(),
            'rejection_reason' => null,
        ]);
        $this->notify($rider, 'application_approved', ['name' => e($this->firstName($rider))]);

        return $rider->refresh();
    }

    public function reject(Rider $rider, string $reason): Rider
    {
        $rider->update([
            'onboarding_status' => Rider::REJECTED,
            'is_active' => false,
            'reviewed_at' => now(),
            'rejection_reason' => Str::limit($reason, 255, ''),
        ]);
        $this->notify($rider, 'application_rejected', [
            'name' => e($this->firstName($rider)),
            'reason' => e((string) $rider->rejection_reason),
        ]);

        return $rider->refresh();
    }

    public function documentPath(Rider $rider, string $type): ?string
    {
        return $rider->{$type.'_image_path'} ?: null;
    }

    private function sendCode(int $branchId, string $phone, string $purpose, array $extra, ?Rider $rider = null): void
    {
        $whatsapp = app(WhatsAppService::class)->forBranch($branchId);
        if (! $whatsapp->enabled()) {
            throw ValidationException::withMessages(['phone' => 'Codes cannot be sent right now. Please try again later.']);
        }

        $recent = DeliveryOtp::query()->where('branch_id', $branchId)->where('phone', $phone)->where('purpose', $purpose);
        if ((clone $recent)->where('created_at', '>', now()->subSeconds(self::OTP_RESEND_SECONDS))->exists()) {
            throw ValidationException::withMessages(['phone' => 'Wait a minute before asking for another code.']);
        }
        if ((clone $recent)->where('created_at', '>', now()->subHour())->count() >= self::OTP_MAX_PER_HOUR) {
            throw ValidationException::withMessages(['phone' => 'Too many codes were requested. Try again later.']);
        }

        $code = (string) random_int(100000, 999999);
        DeliveryOtp::query()
            ->where('branch_id', $branchId)->where('phone', $phone)->where('purpose', $purpose)
            ->whereNull('consumed_at')->update(['consumed_at' => now()]);

        $otp = DeliveryOtp::create([
            'branch_id' => $branchId,
            'phone' => $phone,
            'purpose' => $purpose,
            'code_hash' => Hash::make($code),
            'name' => $extra['name'] ?? null,
            'gender' => $extra['gender'] ?? null,
            'pin_hash' => $extra['pin_hash'] ?? null,
            'expires_at' => now()->addMinutes(self::OTP_TTL_MINUTES),
        ]);

        try {
            $whatsapp->sendText($phone, app(MessageTemplateService::class)->render(
                $purpose === DeliveryOtp::PIN_RESET ? 'pin_reset_code' : 'signup_code',
                ['code' => $code, 'minutes' => (string) self::OTP_TTL_MINUTES],
            ));
        } catch (Throwable $e) {
            $otp->delete();
            Log::warning('Driver OTP not sent', ['branch_id' => $branchId, 'error' => $e->getMessage()]);
            throw ValidationException::withMessages(['phone' => 'The code could not be sent on WhatsApp. Check the number and try again.']);
        }
    }

    private function consumeCode(int $branchId, string $phone, string $purpose, string $code): DeliveryOtp
    {
        $otp = DeliveryOtp::query()
            ->where('branch_id', $branchId)->where('phone', $phone)->where('purpose', $purpose)
            ->whereNull('consumed_at')->where('expires_at', '>', now())
            ->latest('id')->lockForUpdate()->first();

        if (! $otp || $otp->attempts >= self::OTP_MAX_ATTEMPTS) {
            throw ValidationException::withMessages(['code' => 'This code has expired. Ask for a new one.']);
        }
        if (! Hash::check($code, $otp->code_hash)) {
            $otp->increment('attempts');
            throw ValidationException::withMessages(['code' => 'The code is not correct.']);
        }

        $otp->update(['consumed_at' => now()]);

        return $otp;
    }

    private function riderFor(int $branchId, string $phone): ?Rider
    {
        // Staff may have saved the number without the country code, or with a plus sign.
        $variants = [$phone, substr($phone, -10), '+'.$phone];

        return Rider::query()
            ->where('branch_id', $branchId)
            ->whereIn('phone', $variants)
            ->first();
    }

    /** Returns the canonical number (country code and digits) or fails validation. */
    private function phoneOrFail(string $phone): string
    {
        $canonical = $this->deliveries->canonicalPhone($phone);
        if (! preg_match('/^\d{12,13}$/', $canonical)) {
            throw ValidationException::withMessages(['phone' => 'Enter a valid mobile number.']);
        }

        return $canonical;
    }

    private function assertHasDocuments(Rider $rider): void
    {
        foreach (self::DOCUMENT_TYPES as $type) {
            if (! $rider->{$type.'_image_path'} || ! $rider->{$type.'_number'}) {
                throw ValidationException::withMessages(['status' => 'This driver has not uploaded all documents yet.']);
            }
        }
    }

    private function firstName(Rider $rider): string
    {
        return explode(' ', trim((string) $rider->name))[0] ?: 'there';
    }

    private function notify(Rider $rider, string $templateKey, array $values): void
    {
        try {
            $whatsapp = app(WhatsAppService::class)->forBranch((int) $rider->branch_id);
            if ($whatsapp->enabled()) {
                $whatsapp->sendText($rider->phone, app(MessageTemplateService::class)->render($templateKey, $values));
            }
        } catch (Throwable $e) {
            Log::warning('Driver status message not sent', ['rider_id' => $rider->id, 'error' => $e->getMessage()]);
        }
    }

    private function extension(UploadedFile $file): string
    {
        $ext = strtolower((string) $file->getClientOriginalExtension());

        return in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) ? ($ext === 'jpeg' ? 'jpg' : $ext) : 'jpg';
    }
}
