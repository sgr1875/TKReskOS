<?php

namespace Modules\Delivery\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Delivery\Services\MessageTemplateService;
use Modules\Support\ApiResponse;

/** WhatsApp messages sent to drivers. Staff edit the HTML in a WYSIWYG editor; the text is converted on send. */
class MessageTemplateController
{
    public function __construct(private MessageTemplateService $templates) {}

    public function index(): JsonResponse
    {
        $rows = [];
        foreach ($this->templates->definitions() as $key => $def) {
            $rows[] = [
                'key' => $key,
                'label' => $def['label'],
                'description' => $def['description'],
                'variables' => collect($def['variables'])->map(fn (string $desc, string $name) => [
                    'name' => $name,
                    'token' => '{{'.$name.'}}',
                    'description' => $desc,
                ])->values(),
                'body' => $this->templates->body($key),
                'default' => $def['default'],
                'customised' => $this->templates->isCustomised($key),
            ];
        }

        return ApiResponse::success(body: $rows);
    }

    public function update(Request $request, string $key): JsonResponse
    {
        abort_unless($this->templates->isKnown($key), 404);
        $data = $request->validate(['body' => ['required', 'string', 'min:3', 'max:6000']]);

        $this->templates->save($key, $data['body']);

        return ApiResponse::success(message: 'Message saved. Drivers get it from now on.', body: ['key' => $key, 'customised' => true]);
    }

    public function reset(string $key): JsonResponse
    {
        abort_unless($this->templates->isKnown($key), 404);
        $this->templates->reset($key);

        return ApiResponse::success(message: 'Default message restored.', body: ['key' => $key, 'customised' => false]);
    }

    /** What the driver will see on WhatsApp, with sample values. Nothing is saved or sent. */
    public function preview(Request $request, string $key): JsonResponse
    {
        abort_unless($this->templates->isKnown($key), 404);
        $data = $request->validate(['body' => ['required', 'string', 'max:6000']]);

        return ApiResponse::success(body: ['text' => $this->templates->preview($key, $data['body'])]);
    }
}
