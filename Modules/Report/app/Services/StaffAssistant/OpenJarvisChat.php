<?php

namespace Modules\Report\Services\StaffAssistant;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * General chat with the local OpenJarvis model. Holds no restaurant data: the client sends the conversation
 * and the reply comes back. Nothing is stored on the server.
 */
class OpenJarvisChat
{
    /**
     * @param  list<array{role: string, content: string}>  $messages
     */
    public function reply(array $messages): string
    {
        $response = Http::timeout((int) config('services.openjarvis.timeout', 60))
            ->post(rtrim((string) config('services.openjarvis.url'), '/').'/v1/chat/completions', [
                'model' => (string) config('services.openjarvis.model'),
                'messages' => array_merge(
                    [['role' => 'system', 'content' => 'You are a helpful assistant for restaurant staff. Keep answers short and clear.']],
                    $messages,
                ),
                'stream' => false,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Assistant returned HTTP '.$response->status());
        }

        return (string) $response->json('choices.0.message.content');
    }
}
