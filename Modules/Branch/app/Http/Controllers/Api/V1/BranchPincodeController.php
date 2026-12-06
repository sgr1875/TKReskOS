<?php

namespace Modules\Branch\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Branch\Services\PincodeLookupService;
use Modules\Support\ApiResponse;

class BranchPincodeController extends Controller
{
    public function show(string $pincode, PincodeLookupService $lookup): JsonResponse
    {
        $result = $lookup->lookup($pincode);
        if ($result === null) {
            return ApiResponse::errors(['pincode' => ['No area found for this pincode.']], 'Pincode not found.', 404);
        }

        return ApiResponse::success(body: $result);
    }
}
