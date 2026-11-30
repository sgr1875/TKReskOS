<?php

namespace Modules\Report\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Core\Http\Controllers\Controller;
use Modules\Report\Services\StaffAssistant\OpenJarvisChat;
use Modules\Report\Services\StaffAssistant\StaffAssistantService;
use Modules\Support\ApiResponse;
use Throwable;

class StaffAssistantController extends Controller
{
    public function __construct(protected StaffAssistantService $assistant, protected OpenJarvisChat $chat) {}

    public function ask(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user && $user->hasAnyRole(['super_admin', 'admin']), 403);

        $data = $request->validate(['question' => 'required|string|max:500']);

        return ApiResponse::success($this->assistant->ask($data['question']));
    }

    /**
     * General chat with the local model. The client sends the whole conversation each time.
     */
    public function chat(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user && $user->hasAnyRole(['super_admin', 'admin']), 403);

        $data = $request->validate([
            'messages' => 'required|array|min:1|max:40',
            'messages.*.role' => 'required|string|in:user,assistant',
            'messages.*.content' => 'required|string|max:4000',
        ]);

        try {
            return ApiResponse::success(['reply' => $this->chat->reply($data['messages'])]);
        } catch (Throwable) {
            return ApiResponse::errors(['assistant' => ['The local assistant is not running.']], 'The local assistant is not running. Try again later.', 503);
        }
    }
}
