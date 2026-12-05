<?php

namespace Modules\Delivery\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Delivery\Services\WebsiteCustomerService;

/** Customer sign-in for the public website: WhatsApp code, points and rewards. Guests never call these. */
class WebsiteAccountController extends Controller
{
    public function __construct(private WebsiteCustomerService $accounts) {}

    public function me(Request $request): JsonResponse
    {
        $id = $this->accounts->signedInCustomerId();

        return response()->json($id ? $this->accounts->summary($id) : ['signed_in' => false]);
    }

    public function requestCode(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'phone' => ['required', 'string', 'max:20'],
            'name' => ['nullable', 'string', 'max:80'],
        ]);
        $phone = WebsiteCustomerService::normalizePhone($data['phone']);
        if ($phone === null) {
            return response()->json(['message' => 'Enter a valid 10-digit mobile number.', 'errors' => ['phone' => ['Enter a valid 10-digit mobile number.']]], 422);
        }

        return response()->json($this->accounts->requestCode((int) $data['branch_id'], $phone, $data['name'] ?? null));
    }

    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'phone' => ['required', 'string', 'max:20'],
            'code' => ['required', 'string', 'size:6'],
        ]);
        $phone = WebsiteCustomerService::normalizePhone($data['phone']);
        if ($phone === null) {
            return response()->json(['message' => 'Enter a valid 10-digit mobile number.', 'errors' => ['phone' => ['Enter a valid 10-digit mobile number.']]], 422);
        }

        $customer = $this->accounts->verify((int) $data['branch_id'], $phone, $data['code']);

        return response()->json($this->accounts->summary((int) $customer->id));
    }

    public function logout(): JsonResponse
    {
        $this->accounts->logout();

        return response()->json(['signed_in' => false]);
    }

    public function redeem(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'reward_id' => ['required', 'integer'],
        ]);
        $id = $this->accounts->signedInCustomerId();
        if (! $id) {
            return response()->json(['message' => 'Please sign in to redeem rewards.'], 401);
        }

        $result = $this->accounts->redeem((int) $data['branch_id'], $id, (int) $data['reward_id']);

        return response()->json(['redeemed' => $result] + $this->accounts->summary($id));
    }

    public function addresses(): JsonResponse
    {
        $id = $this->accounts->signedInCustomerId();
        if (! $id) {
            return response()->json(['message' => 'Please sign in.'], 401);
        }

        return response()->json(['addresses' => $this->accounts->addresses($id)]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $id = $this->accounts->signedInCustomerId();
        if (! $id) {
            return response()->json(['message' => 'Please sign in.'], 401);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'email' => ['nullable', 'email', 'max:120', 'unique:users,email,'.$id],
        ]);

        return response()->json($this->accounts->updateProfile($id, $data));
    }

    public function storeAddress(Request $request): JsonResponse
    {
        $id = $this->accounts->signedInCustomerId();
        if (! $id) {
            return response()->json(['message' => 'Please sign in.'], 401);
        }
        $data = $request->validate([
            'id' => ['nullable', 'integer'],
            'label' => ['nullable', 'string', 'max:40'],
            'address' => ['required', 'string', 'max:500'],
            'landmark' => ['nullable', 'string', 'max:120'],
            'pincode' => ['nullable', 'digits:6'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        return response()->json(['addresses' => $this->accounts->saveAddress($id, $data, $data['id'] ?? null)]);
    }

    public function destroyAddress(int $addressId): JsonResponse
    {
        $id = $this->accounts->signedInCustomerId();
        if (! $id) {
            return response()->json(['message' => 'Please sign in.'], 401);
        }

        return response()->json(['addresses' => $this->accounts->deleteAddress($id, $addressId)]);
    }

    public function defaultAddress(int $addressId): JsonResponse
    {
        $id = $this->accounts->signedInCustomerId();
        if (! $id) {
            return response()->json(['message' => 'Please sign in.'], 401);
        }

        return response()->json(['addresses' => $this->accounts->setDefaultAddress($id, $addressId)]);
    }

    public function orders(): JsonResponse
    {
        $id = $this->accounts->signedInCustomerId();
        if (! $id) {
            return response()->json(['message' => 'Please sign in.'], 401);
        }

        return response()->json(['orders' => $this->accounts->orders($id)]);
    }
}
