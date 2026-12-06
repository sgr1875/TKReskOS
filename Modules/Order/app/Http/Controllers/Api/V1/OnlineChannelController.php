<?php

namespace Modules\Order\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Order\Enums\AggregatorPlatform;
use Modules\Order\Services\Aggregator\AggregatorOutboxService;
use Modules\Setting\Support\OnlineChannelAvailability;
use Modules\Support\ApiResponse;

/**
 * One-click open/closed control for each online ordering channel (header switch). Swiggy and Zomato
 * changes are also queued to the platform as a store_status message through the aggregator outbox.
 */
class OnlineChannelController extends Controller
{
    /** Display order in the header and priority order on the Online KDS. */
    public const LABELS = [
        'whatsapp' => 'WhatsApp',
        'website' => 'Website',
        'swiggy' => 'Swiggy',
        'zomato' => 'Zomato',
    ];

    public function index(): JsonResponse
    {
        return ApiResponse::success(body: $this->state());
    }

    public function update(Request $request, string $channel, AggregatorOutboxService $outbox): JsonResponse
    {
        abort_unless(array_key_exists($channel, self::LABELS), 404);
        $data = $request->validate(['accepting' => ['required', 'boolean']]);
        $open = (bool) $data['accepting'];

        setting()->set([OnlineChannelAvailability::SETTINGS[$channel] => $open]);
        // The request's settings cache was loaded before this write; drop it so the response and the
        // next check both read the new value.
        try {
            \Illuminate\Support\Facades\Cache::tags('settings')->flush();
        } catch (\Throwable) {
            // Non-taggable cache store: the singleton reset below is enough for this request.
        }
        app()->forgetInstance('setting');

        if (in_array($channel, ['swiggy', 'zomato'], true)) {
            $outbox->enqueue(
                AggregatorPlatform::from($channel),
                'store_status',
                ['open' => $open, 'changed_at' => now()->toIso8601String()],
            );
        }

        $message = $open
            ? self::LABELS[$channel].' orders are open.'
            : self::LABELS[$channel].' orders are closed.';

        return ApiResponse::success(body: $this->state(), message: $message);
    }

    /** @return list<array{key: string, label: string, accepting: bool}> */
    private function state(): array
    {
        return collect(self::LABELS)->map(fn (string $label, string $key) => [
            'key' => $key,
            'label' => $label,
            'accepting' => OnlineChannelAvailability::isOpen($key),
        ])->values()->all();
    }
}
