<?php

namespace Modules\Sms\Http\Controllers\Api\V1;

use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Sms\Services\Evolution\EvolutionWorkspaceService;
use Modules\Support\ApiResponse;
use RuntimeException;

class EvolutionController extends Controller
{
    public function __construct(private EvolutionWorkspaceService $workspace) {}

    public function overview(): JsonResponse
    {
        return ApiResponse::success(body: $this->workspace->overview());
    }

    public function saveSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'enabled' => 'required|boolean',
            'provider' => 'required|in:evolution,meta_cloud',
            'base_url' => 'nullable|url|max:255',
            'public_base_url' => 'nullable|url|max:255',
            'instance_name' => 'nullable|alpha_dash|max:100',
            'api_key' => 'nullable|string|max:255',
            'phone_number_id' => 'nullable|digits_between:5,30',
            'access_token' => 'nullable|string|max:1000',
            'template_name' => 'nullable|alpha_dash|max:100',
            'payment_template_name' => 'nullable|alpha_dash|max:100',
            'template_language' => 'nullable|alpha_dash|max:10',
            'api_version' => ['nullable', 'regex:/^v\d+\.\d+$/'],
        ]);

        $this->workspace->saveSettings($data);

        return ApiResponse::success(body: $this->workspace->overview());
    }

    public function createInstance(int $id): JsonResponse
    {
        return $this->guard(fn () => $this->workspace->createInstance($id));
    }

    public function connect(int $id): JsonResponse
    {
        return $this->guard(fn () => $this->workspace->connect($id));
    }

    public function status(int $id): JsonResponse
    {
        return $this->guard(fn () => ['state' => $this->workspace->status($id)]);
    }

    public function logout(int $id): JsonResponse
    {
        return $this->guard(function () use ($id) {
            $this->workspace->logout($id);

            return ['logged_out' => true];
        });
    }

    public function test(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['number' => 'required|string|max:20']);

        return $this->guard(fn () => ['sent' => true, 'provider_response' => $this->workspace->test($id, $data['number'])]);
    }

    /**
     * Turns the workspace's expected failures into readable messages instead of server errors.
     */
    private function guard(callable $action): JsonResponse
    {
        try {
            return ApiResponse::success(body: $action());
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }
    }
}
