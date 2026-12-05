<?php

namespace Modules\Delivery\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Delivery\Services\DeliveryService;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateRider
{
    public function __construct(private DeliveryService $deliveries) {}

    public function handle(Request $request, Closure $next): Response
    {
        $rider = $this->deliveries->riderForToken((string) $request->bearerToken());
        if (! $rider) {
            return response()->json(['message' => 'Sign in again.'], 401);
        }
        $request->attributes->set('rider', $rider);

        return $next($request);
    }
}
