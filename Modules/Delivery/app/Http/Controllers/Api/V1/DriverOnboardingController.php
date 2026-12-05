<?php

namespace Modules\Delivery\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Delivery\Models\Rider;
use Modules\Delivery\Services\DriverOnboardingService;
use Modules\Delivery\Support\DriverDocumentRules;
use Modules\Support\ApiResponse;

/**
 * Public driver sign-up and PIN recovery. Everything here is reached without staff login;
 * the applicant token from sign-up only opens the document and status endpoints.
 */
class DriverOnboardingController
{
    public function __construct(private DriverOnboardingService $onboarding) {}

    public function requestSignup(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'gender' => ['required', 'in:'.implode(',', Rider::GENDERS)],
            'phone' => ['required', 'string', 'max:20'],
            'pin' => ['required', 'digits:4'],
        ]);

        $this->onboarding->requestSignupCode(
            $this->branchId($data),
            $data['name'],
            $data['phone'],
            $data['pin'],
            $data['gender'],
        );

        return ApiResponse::success(message: 'We sent a 6-digit code to your WhatsApp.');
    }

    public function verifySignup(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'phone' => ['required', 'string', 'max:20'],
            'code' => ['required', 'digits:6'],
        ]);

        $session = $this->onboarding->verifySignupCode($this->branchId($data), $data['phone'], $data['code']);

        return ApiResponse::success(message: 'Phone verified. Now upload your documents.', body: [
            'token' => $session['token'],
            'expires_at' => $session['expires_at'],
            'status' => $session['rider']->onboarding_status,
        ]);
    }

    public function status(Request $request): JsonResponse
    {
        $rider = $this->applicant($request);

        return ApiResponse::success(body: [
            'status' => $rider->onboarding_status,
            'name' => $rider->name,
            'rejection_reason' => $rider->rejection_reason,
            'has_documents' => $rider->aadhaar_image_path !== null && $rider->pan_image_path !== null && $rider->license_image_path !== null,
        ]);
    }

    public function documents(Request $request): JsonResponse
    {
        $rider = $this->applicant($request);
        if ($rider->onboarding_status === Rider::PENDING_REVIEW) {
            return ApiResponse::errors(['status' => ['Your documents are already with the branch.']], 'Your documents are already with the branch.', 422);
        }

        $documents = DriverDocumentRules::validate($request);

        $updated = $this->onboarding->submitDocuments($rider, $documents['numbers'], $documents['files']);

        return ApiResponse::success(message: 'Documents received. The branch will review them and message you on WhatsApp.', body: [
            'status' => $updated->onboarding_status,
        ]);
    }

    public function requestPinReset(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'phone' => ['required', 'string', 'max:20'],
        ]);

        $this->onboarding->requestPinResetCode($this->branchId($data), $data['phone']);

        // Same reply whether or not the number is registered.
        return ApiResponse::success(message: 'If this number is registered, we sent a code to its WhatsApp.');
    }

    public function resetPin(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'phone' => ['required', 'string', 'max:20'],
            'code' => ['required', 'digits:6'],
            'pin' => ['required', 'digits:4'],
        ]);

        $this->onboarding->resetPin($this->branchId($data), $data['phone'], $data['code'], $data['pin']);

        return ApiResponse::success(message: 'PIN changed. Sign in with your new PIN.');
    }

    private function applicant(Request $request): Rider
    {
        $rider = app(\Modules\Delivery\Services\DeliveryService::class)->applicantForToken((string) $request->bearerToken());
        abort_if($rider === null, 401, 'Sign up again to continue.');

        return $rider;
    }

    /** @param  array<string, mixed>  $data */
    private function branchId(array $data): int
    {
        return (int) ($data['branch_id'] ?? $this->onboarding->defaultBranchId());
    }
}
