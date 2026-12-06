<?php

namespace Modules\Order\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Core\Http\Controllers\Controller;
use Modules\Order\Enums\AggregatorPlatform;
use Modules\Order\Services\Aggregator\AggregatorOrderService;

/**
 * Inbound Swiggy / Zomato webhook. No login: the HMAC signature is the only credential.
 */
class AggregatorWebhookController extends Controller
{
    public function receive(Request $request, string $platform, AggregatorOrderService $service): JsonResponse
    {
        $source = AggregatorPlatform::tryFrom($platform);
        abort_if($source === null, 404);

        $secret = (string) config("aggregators.platforms.{$source->value}.webhook_secret", '');
        if ($secret === '') {
            return response()->json(['message' => 'This aggregator webhook is not configured.'], 503);
        }

        $expected = hash_hmac('sha256', $request->getContent(), $secret);
        if (! hash_equals($expected, (string) $request->header('X-Aggregator-Signature', ''))) {
            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        if (! \Modules\Setting\Support\OnlineChannelAvailability::isOpen($source->value)) {
            return response()->json(['message' => \Modules\Setting\Support\OnlineChannelAvailability::CLOSED_MESSAGE], 503);
        }

        $result = $service->receive($source, $request->json()->all());

        return response()->json(['data' => $result], $result['status'] === 'failed' ? 422 : 200);
    }
}
