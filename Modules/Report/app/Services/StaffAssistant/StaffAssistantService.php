<?php

namespace Modules\Report\Services\StaffAssistant;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\Indent\Models\Indent;
use Modules\Inventory\Models\Ingredient;
use Modules\Order\Models\Order;
use Throwable;

/**
 * Staff assistant for admins. Facts come only from the fixed read-only queries below.
 * The local model never writes SQL and never sees HR, payroll, or posted financial records.
 */
class StaffAssistantService
{
    /**
     * @return array{facts: array<string, mixed>, answer: string|null, error: string|null}
     */
    public function ask(string $question): array
    {
        $facts = $this->facts();

        $prompt = "Answer the staff question using only these facts. If the facts do not answer it, say so.\n\n"
            ."Facts (JSON):\n".json_encode($facts, JSON_PRETTY_PRINT)."\n\nQuestion: ".$question;

        try {
            $response = Http::timeout((int) config('services.openjarvis.timeout', 60))
                ->post(rtrim((string) config('services.openjarvis.url'), '/').'/v1/chat/completions', [
                    'model' => (string) config('services.openjarvis.model'),
                    'messages' => [
                        ['role' => 'system', 'content' => 'You are a concise assistant for restaurant staff.'],
                        ['role' => 'user', 'content' => $prompt],
                    ],
                    'stream' => false,
                ]);

            if (! $response->successful()) {
                throw new \RuntimeException('Assistant returned HTTP '.$response->status());
            }

            return ['facts' => $facts, 'answer' => (string) $response->json('choices.0.message.content'), 'error' => null];
        } catch (Throwable $e) {
            Log::warning('Staff assistant unavailable.', ['error' => $e->getMessage()]);

            return ['facts' => $facts, 'answer' => null, 'error' => 'The local assistant is not running. Showing the facts only.'];
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function facts(): array
    {
        // An alert quantity of 0 means no alert is set, so those items are not counted as low.
        $lowStock = Ingredient::query()->where('alert_quantity', '>', 0)->whereColumn('current_stock', '<=', 'alert_quantity');

        $todaySales = Order::query()
            ->whereDate('business_date', today())
            ->whereNotIn('status', ['cancelled', 'refunded', 'merged']);

        $openIndents = Indent::query()
            ->whereIn('status', ['pending_approval', 'store_queue', 'partially_issued']);

        return [
            'as_of' => now()->toDateTimeString(),
            'low_stock' => [
                'count' => (clone $lowStock)->count(),
                'items' => (clone $lowStock)->orderBy('name')->limit(10)->get(['id', 'unit_id', 'name', 'current_stock', 'alert_quantity'])
                    ->map(fn ($i) => ['name' => $i->name, 'current_stock' => (string) $i->current_stock, 'alert_quantity' => (string) $i->alert_quantity])
                    ->all(),
            ],
            'sales_today' => [
                'orders' => (clone $todaySales)->count(),
                'total' => (string) ((clone $todaySales)->sum('total')),
            ],
            'open_indents' => [
                'count' => (clone $openIndents)->count(),
            ],
        ];
    }
}
