<?php

namespace Modules\Branch\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Branch\Services\BranchGeocodeService;
use Modules\Support\ApiResponse;

class BranchGeocodeController extends Controller
{
    public function show(Request $request, BranchGeocodeService $geocoder): JsonResponse
    {
        $data = $request->validate([
            'address_line1' => ['nullable', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'state' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'max:50'],
        ]);

        $result = $geocoder->locate($data);
        if ($result === null) {
            return ApiResponse::errors(
                ['address_line1' => ['Could not find this address on the map. Set the coordinates by hand or check the address.']],
                'Address not found.',
                404,
            );
        }

        return ApiResponse::success(body: $result);
    }
}
