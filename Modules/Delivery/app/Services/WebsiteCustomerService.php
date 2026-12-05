<?php

namespace Modules\Delivery\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Modules\Delivery\Models\WebsiteCustomerAddress;
use Modules\Delivery\Models\WebsiteCustomerOtp;
use Modules\Loyalty\Models\LoyaltyCustomer;
use Modules\Loyalty\Models\LoyaltyProgram;
use Modules\Loyalty\Models\LoyaltyReward;
use Modules\Loyalty\Services\LoyaltyGift\LoyaltyGiftServiceInterface;
use Modules\Sms\Services\WhatsApp\WhatsAppService;
use Modules\User\Models\User;
use Modules\User\Services\Customer\CustomerService;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Customer accounts for the public website. Customers are the same rows as POS/WhatsApp customers
 * (users table), so existing points and history carry over. Login is a WhatsApp code to the phone.
 * Guests can still order; only signed-in customers earn and redeem loyalty points.
 */
class WebsiteCustomerService
{
    public const SESSION_KEY = 'website_customer_id';

    public const OTP_TTL_MINUTES = 10;

    private const OTP_MAX_ATTEMPTS = 5;

    private const OTP_RESEND_SECONDS = 60;

    private const OTP_MAX_PER_HOUR = 5;

    public function __construct(
        private CustomerService $customers,
        private LoyaltyGiftServiceInterface $gifts,
    ) {}

    /** Digits only, Indian mobile without country code, or null when it is not a valid mobile. */
    public static function normalizePhone(string $input): ?string
    {
        $digits = preg_replace('/\D+/', '', $input) ?? '';
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        }

        return strlen($digits) === 10 && preg_match('/^[6-9]/', $digits) ? $digits : null;
    }

    public function findCustomer(string $phone): ?User
    {
        $id = DB::table('users')
            ->whereNull('deleted_at')
            ->whereRaw("REPLACE(REPLACE(REPLACE(phone, '+', ''), ' ', ''), '-', '') LIKE ?", ['%'.substr($phone, -10)])
            ->value('id');

        return $id ? User::query()->find($id) : null;
    }

    /** Sends a 6-digit code on WhatsApp. The name comes from the WhatsApp profile when it is a real name; a typed name is the fallback. */
    public function requestCode(int $branchId, string $phone, ?string $name): array
    {
        $recent = WebsiteCustomerOtp::query()->where('branch_id', $branchId)->where('phone', $phone);
        if ((clone $recent)->where('created_at', '>', now()->subSeconds(self::OTP_RESEND_SECONDS))->exists()) {
            throw ValidationException::withMessages(['phone' => 'Please wait a minute before asking for another code.']);
        }
        if ((clone $recent)->where('created_at', '>', now()->subHour())->count() >= self::OTP_MAX_PER_HOUR) {
            throw ValidationException::withMessages(['phone' => 'Too many codes were requested. Please try again later.']);
        }

        $known = $this->findCustomer($phone) !== null;
        $typed = trim((string) $name);
        $waName = $known ? null : $this->whatsAppName($branchId, $phone);
        if (! $known && $typed === '' && $waName === null) {
            throw ValidationException::withMessages(['name' => 'Enter your name to create your account.']);
        }

        $code = (string) random_int(100000, 999999);
        $otp = WebsiteCustomerOtp::query()->create([
            'branch_id' => $branchId,
            'phone' => $phone,
            'name' => $known ? null : mb_substr($waName ?? $typed, 0, 120),
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(self::OTP_TTL_MINUTES),
        ]);

        try {
            app(WhatsAppService::class)->forBranch($branchId)->sendText(
                '91'.$phone,
                "Your Thaayar Cafe login code is {$code}. It expires in ".self::OTP_TTL_MINUTES.' minutes. Do not share it with anyone.',
            );
        } catch (Throwable $e) {
            $otp->delete();
            Log::warning('Website customer code not sent', ['branch_id' => $branchId, 'error' => $e->getMessage()]);
            throw ValidationException::withMessages(['phone' => 'We could not send the code on WhatsApp. Please try again or continue as a guest.']);
        }

        return ['sent' => true, 'known' => $known, 'name_from_whatsapp' => $waName !== null];
    }

    /** Display name from the customer's WhatsApp profile (Evolution), or null when it is missing or only a number. */
    public function whatsAppName(int $branchId, string $phone): ?string
    {
        try {
            $name = app(WhatsAppService::class)->forBranch($branchId)->contactName('91'.$phone);
        } catch (Throwable) {
            return null;
        }

        return self::isRealName($name) ? trim((string) $name) : null;
    }

    /** A name a person would be greeted by: letters, not only digits or a placeholder such as "Customer 1234". */
    public static function isRealName(?string $name): bool
    {
        $name = trim((string) $name);
        if (mb_strlen($name) < 2 || preg_match('/^[\d\s+().-]+$/', $name)) {
            return false;
        }

        return ! preg_match('/^(customer|whatsapp)\b/iu', $name);
    }

    /** Checks the code and signs the customer in on the website session. */
    public function verify(int $branchId, string $phone, string $code): User
    {
        $otp = WebsiteCustomerOtp::query()
            ->where('branch_id', $branchId)->where('phone', $phone)
            ->whereNull('consumed_at')->where('expires_at', '>', now())
            ->latest('id')->first();

        if (! $otp || $otp->attempts >= self::OTP_MAX_ATTEMPTS) {
            throw ValidationException::withMessages(['code' => 'This code has expired. Please ask for a new one.']);
        }
        if (! Hash::check($code, $otp->code_hash)) {
            $otp->increment('attempts');
            throw ValidationException::withMessages(['code' => 'That code is not right. Check the WhatsApp message and try again.']);
        }
        $otp->update(['consumed_at' => now()]);

        $customer = $this->findCustomer($phone);
        if (! $customer) {
            $customer = $this->customers->store([
                'name' => $otp->name ?: 'Customer '.substr($phone, -4),
                'phone' => $phone,
                'phone_country_iso_code' => 'IN',
                'is_active' => true,
                'customer_type' => 'regular',
                'note' => 'Registered on the website',
            ]);
        } elseif (! self::isRealName($customer->name)) {
            $waName = $this->whatsAppName($branchId, $phone);
            if ($waName !== null) {
                DB::table('users')->where('id', $customer->id)->update(['name' => mb_substr($waName, 0, 120), 'updated_at' => now()]);
                $customer->refresh();
            }
        }

        session()->regenerate();
        session()->put(self::SESSION_KEY, (int) $customer->id);

        return $customer;
    }

    public function signedInCustomerId(): ?int
    {
        $id = (int) session(self::SESSION_KEY, 0);

        return $id > 0 && User::query()->whereKey($id)->exists() ? $id : null;
    }

    public function logout(): void
    {
        session()->forget(self::SESSION_KEY);
    }

    /** Points, active rewards and redemption state for the account page. */
    public function summary(int $customerId): array
    {
        $customer = User::query()->findOrFail($customerId);
        $program = $this->program();
        $lc = $program ? LoyaltyCustomer::query()->where('customer_id', $customerId)->where('loyalty_program_id', $program->id)->first() : null;
        $points = (int) ($lc->points_balance ?? 0);

        $today = now()->toDateString();
        $rewards = $program ? LoyaltyReward::query()
            ->where('loyalty_program_id', $program->id)
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhereDate('starts_at', '<=', $today))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhereDate('ends_at', '>=', $today))
            ->orderBy('points_cost')->get() : collect();

        return [
            'signed_in' => true,
            'name' => $customer->name,
            'phone' => $customer->phone,
            'points' => $points,
            'rewards' => $rewards->map(fn (LoyaltyReward $r) => [
                'id' => $r->id,
                'name' => $this->text($r->name),
                'points_cost' => (int) $r->points_cost,
                'can_redeem' => $points >= (int) $r->points_cost,
            ])->values(),
        ];
    }

    /** Spends points on a reward and returns the coupon code. */
    public function redeem(int $branchId, int $customerId, int $rewardId): array
    {
        try {
            $gift = $this->gifts->redeem($rewardId, $customerId, ['branch_id' => $branchId]);
        } catch (HttpException $e) {
            throw ValidationException::withMessages(['reward' => $e->getMessage() ?: 'This reward cannot be redeemed right now.']);
        } catch (ModelNotFoundException) {
            throw ValidationException::withMessages(['reward' => 'You have no points in this program yet. Order and complete an order to start earning.']);
        }
        $gift->load('artifact');

        return [
            'code' => (string) ($gift->artifact->code ?? ''),
            'points_spent' => (int) $gift->points_spent,
        ];
    }

    /** Saved addresses, default first. */
    public function addresses(int $userId): array
    {
        return WebsiteCustomerAddress::query()->where('user_id', $userId)
            ->orderByDesc('is_default')->orderBy('id')->get()
            ->map(fn (WebsiteCustomerAddress $a) => $this->addressRow($a))->values()->all();
    }

    /** Creates or updates one address. The first address, or one marked default, becomes the default. */
    public function saveAddress(int $userId, array $data, ?int $id = null): array
    {
        return DB::transaction(function () use ($userId, $data, $id) {
            $address = $id
                ? WebsiteCustomerAddress::query()->where('user_id', $userId)->whereKey($id)->lockForUpdate()->firstOrFail()
                : new WebsiteCustomerAddress(['user_id' => $userId]);

            $address->fill([
                'label' => mb_substr(trim((string) ($data['label'] ?? '')) ?: 'Home', 0, 40),
                'address' => mb_substr(trim((string) $data['address']), 0, 500),
                'landmark' => isset($data['landmark']) && trim((string) $data['landmark']) !== '' ? mb_substr(trim($data['landmark']), 0, 120) : null,
                'pincode' => isset($data['pincode']) && $data['pincode'] !== '' ? (string) $data['pincode'] : null,
                'lat' => $data['lat'] ?? null,
                'lng' => $data['lng'] ?? null,
            ]);
            $address->save();

            $hasDefault = WebsiteCustomerAddress::query()->where('user_id', $userId)->where('is_default', true)->exists();
            if (! empty($data['is_default']) || ! $hasDefault) {
                $this->makeDefault($userId, (int) $address->id);
            }

            return $this->addresses($userId);
        });
    }

    /** Name and email for a signed-in customer. The phone number is the login, so it stays as it is. */
    public function updateProfile(int $userId, array $data): array
    {
        $user = User::query()->whereKey($userId)->firstOrFail();
        $user->name = mb_substr(trim((string) $data['name']), 0, 80);
        $user->email = isset($data['email']) && trim((string) $data['email']) !== '' ? mb_strtolower(trim((string) $data['email'])) : null;
        $user->save();

        return $this->summary($userId);
    }

    /** Saves a checkout address for a signed-in customer unless the same text is already saved. */
    public function rememberAddress(int $userId, array $data): void
    {
        $text = mb_strtolower(trim((string) ($data['address'] ?? '')));
        if ($text === '') {
            return;
        }
        $exists = WebsiteCustomerAddress::query()->where('user_id', $userId)
            ->whereRaw('LOWER(address) = ?', [$text])->exists();
        if (! $exists) {
            $this->saveAddress($userId, $data + ['label' => 'Home']);
        }
    }

    public function deleteAddress(int $userId, int $id): array
    {
        return DB::transaction(function () use ($userId, $id) {
            $address = WebsiteCustomerAddress::query()->where('user_id', $userId)->whereKey($id)->firstOrFail();
            $wasDefault = (bool) $address->is_default;
            $address->delete();
            if ($wasDefault) {
                $next = WebsiteCustomerAddress::query()->where('user_id', $userId)->orderByDesc('id')->value('id');
                if ($next) {
                    $this->makeDefault($userId, (int) $next);
                }
            }

            return $this->addresses($userId);
        });
    }

    public function setDefaultAddress(int $userId, int $id): array
    {
        WebsiteCustomerAddress::query()->where('user_id', $userId)->whereKey($id)->firstOrFail();
        $this->makeDefault($userId, $id);

        return $this->addresses($userId);
    }

    /** Last 20 website orders of this customer, newest first, with item names. */
    public function orders(int $userId): array
    {
        $orders = DB::table('orders')
            ->where('customer_id', $userId)->where('source', 'website')
            ->orderByDesc('id')->limit(20)
            ->get(['id', 'reference_no', 'status', 'type', 'payment_status', 'total', 'created_at']);
        if ($orders->isEmpty()) {
            return [];
        }

        $lines = DB::table('order_products as op')
            ->leftJoin('products as p', 'p.id', '=', 'op.product_id')
            ->whereIn('op.order_id', $orders->pluck('id'))
            ->get(['op.order_id', 'op.quantity', 'p.name']);

        return $orders->map(fn ($o) => [
            'reference' => (string) $o->reference_no,
            'date' => Carbon::parse($o->created_at)->format('d M Y, h:i A'),
            'status' => ucfirst((string) $o->status),
            'fulfilment' => $o->type === 'takeaway' ? 'Takeaway' : 'Delivery',
            'payment_status' => (string) $o->payment_status,
            'total' => (float) $o->total,
            'items' => $lines->where('order_id', $o->id)->map(fn ($l) => [
                'name' => $this->text($l->name),
                'qty' => (int) $l->quantity,
            ])->values()->all(),
        ])->values()->all();
    }

    private function makeDefault(int $userId, int $id): void
    {
        WebsiteCustomerAddress::query()->where('user_id', $userId)->update(['is_default' => false]);
        WebsiteCustomerAddress::query()->where('user_id', $userId)->whereKey($id)->update(['is_default' => true]);
    }

    private function addressRow(WebsiteCustomerAddress $a): array
    {
        return [
            'id' => (int) $a->id,
            'label' => (string) $a->label,
            'address' => (string) $a->address,
            'landmark' => $a->landmark,
            'pincode' => $a->pincode,
            'lat' => $a->lat,
            'lng' => $a->lng,
            'is_default' => (bool) $a->is_default,
        ];
    }

    private function program(): ?LoyaltyProgram
    {
        return LoyaltyProgram::query()->where('is_active', true)->orderBy('id')->first();
    }

    private function text(mixed $json): string
    {
        $decoded = is_string($json) ? json_decode($json, true) : $json;

        return is_array($decoded) ? (string) ($decoded['en'] ?? reset($decoded) ?? '') : (string) $json;
    }
}
