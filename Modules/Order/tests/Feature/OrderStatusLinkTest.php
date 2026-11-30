<?php

namespace Modules\Order\tests\Feature;

use Illuminate\Support\Facades\DB;
use Modules\Order\Enums\OrderStatus;
use Modules\Order\Enums\OrderType;
use Modules\Order\Services\OrderStatus\OrderStatusLinkService;
use Modules\Setting\Models\Setting;
use Modules\Setting\Services\Setting\SettingServiceInterface;
use Tests\NotificationWorkflowTestCase;

class OrderStatusLinkTest extends NotificationWorkflowTestCase
{
    public function test_link_uses_a_random_token_not_the_order_number(): void
    {
        $order = $this->takeawayOrder();

        $url = app(OrderStatusLinkService::class)->url($order->id);
        $token = DB::table('orders')->where('id', $order->id)->value('status_token');

        $this->assertNotEmpty($token);
        $this->assertSame(40, strlen($token));
        $this->assertStringEndsWith('/order-status/'.$token, $url);
        $this->assertStringNotContainsString($order->reference_no, $url);
    }

    public function test_the_same_order_keeps_the_same_link(): void
    {
        $order = $this->takeawayOrder();

        $first = app(OrderStatusLinkService::class)->url($order->id);
        $second = app(OrderStatusLinkService::class)->url($order->id);

        $this->assertSame($first, $second);
    }

    public function test_configured_public_address_is_used_for_the_link(): void
    {
        Setting::set('services.notifications.whatsapp.public_base_url', 'https://orders.example.test/');
        app(SettingServiceInterface::class)->refreshSettingBinding();
        $order = $this->takeawayOrder();

        $this->assertStringStartsWith('https://orders.example.test/order-status/', app(OrderStatusLinkService::class)->url($order->id));
    }

    public function test_public_status_shows_status_without_customer_or_money_details(): void
    {
        $order = $this->takeawayOrder(status: OrderStatus::Preparing);
        $token = app(OrderStatusLinkService::class)->tokenFor($order->id);

        $response = $this->getJson('/api/v1/public/orders/'.$token.'/status');

        $response->assertOk();
        $this->assertSame(['branch_name', 'items', 'payment_status', 'placed_at', 'reference_no', 'status', 'type', 'updated_at'], $this->sortedKeys($response->json('body')));
        $response->assertJsonPath('body.reference_no', $order->reference_no);
        $response->assertJsonPath('body.status', 'preparing');
        $response->assertJsonPath('body.type', 'takeaway');
        $this->assertArrayNotHasKey('notify_whatsapp', $response->json('body'));
        $this->assertArrayNotHasKey('total', $response->json('body'));
    }

    public function test_status_page_needs_no_login(): void
    {
        $order = $this->takeawayOrder();
        $token = app(OrderStatusLinkService::class)->tokenFor($order->id);

        $this->assertGuest();
        $this->getJson('/api/v1/public/orders/'.$token.'/status')->assertOk();
    }

    public function test_unknown_token_is_not_found(): void
    {
        $this->getJson('/api/v1/public/orders/'.str_repeat('a', 40).'/status')
            ->assertStatus(404)
            ->assertJsonPath('message', 'Order not found.');
    }

    public function test_order_number_cannot_be_used_as_the_token(): void
    {
        $order = $this->takeawayOrder();

        $this->getJson('/api/v1/public/orders/'.$order->reference_no.'/status')->assertStatus(404);
    }

    public function test_public_status_lists_each_item_with_its_own_status_and_no_prices(): void
    {
        $branch = \Modules\Branch\Models\Branch::factory()->create(['currency' => 'JOD']);
        $menu = \Modules\Menu\Models\Menu::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
        $order = $this->createOrder($branch, ['status' => OrderStatus::Preparing, 'type' => OrderType::Takeaway, 'total' => 100.0]);
        $idli = \Modules\Product\Models\Product::factory()->create(['menu_id' => $menu->id, 'name' => ['en' => 'Idli'], 'price' => 50, 'is_active' => true]);
        $dosa = \Modules\Product\Models\Product::factory()->create(['menu_id' => $menu->id, 'name' => ['en' => 'Masala Dosa'], 'price' => 70, 'is_active' => true]);

        $this->orderItem($order->id, $idli->id, 2, 'ready');
        $this->orderItem($order->id, $dosa->id, 1, 'preparing');
        $this->orderItem($order->id, $dosa->id, 1, 'cancelled');

        $token = app(OrderStatusLinkService::class)->tokenFor($order->id);
        $items = $this->getJson('/api/v1/public/orders/'.$token.'/status')->assertOk()->json('body.items');

        $this->assertSame([
            ['name' => 'Idli', 'quantity' => 2, 'status' => 'ready'],
            ['name' => 'Masala Dosa', 'quantity' => 1, 'status' => 'preparing'],
            ['name' => 'Masala Dosa', 'quantity' => 1, 'status' => 'cancelled'],
        ], $items);
        $this->assertArrayNotHasKey('price', $items[0]);
        $this->assertArrayNotHasKey('total', $items[0]);
    }

    private function orderItem(int $orderId, int $productId, int $quantity, string $status): void
    {
        DB::table('order_products')->insert([
            'created_by' => null,
            'order_id' => $orderId,
            'product_id' => $productId,
            'quantity' => $quantity,
            'currency' => 'JOD',
            'currency_rate' => 1,
            'unit_price' => 0,
            'subtotal' => 0,
            'tax_total' => 0,
            'total' => 0,
            'cost_price' => 0,
            'gross_profit' => 0,
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_picked_order_link_works_for_three_minutes_then_expires(): void
    {
        $order = $this->takeawayOrder(OrderStatus::Completed);
        $token = app(OrderStatusLinkService::class)->tokenFor($order->id);

        DB::table('orders')->where('id', $order->id)->update(['picked_at' => now()->subMinutes(2)]);
        $this->getJson('/api/v1/public/orders/'.$token.'/status')->assertOk();

        DB::table('orders')->where('id', $order->id)->update(['picked_at' => now()->subMinutes(4)]);
        $this->getJson('/api/v1/public/orders/'.$token.'/status')
            ->assertStatus(410)
            ->assertJsonPath('message', 'This order link has expired.');
    }

    public function test_orders_still_in_progress_never_expire(): void
    {
        $order = $this->takeawayOrder(OrderStatus::Preparing);
        $token = app(OrderStatusLinkService::class)->tokenFor($order->id);

        DB::table('orders')->where('id', $order->id)->update(['updated_at' => now()->subHours(5)]);

        $this->getJson('/api/v1/public/orders/'.$token.'/status')->assertOk();
    }

    public function test_picked_order_with_no_recorded_time_is_treated_as_expired(): void
    {
        $order = $this->takeawayOrder(OrderStatus::Completed);
        $token = app(OrderStatusLinkService::class)->tokenFor($order->id);

        DB::table('orders')->where('id', $order->id)->update(['picked_at' => null, 'updated_at' => null]);

        $this->getJson('/api/v1/public/orders/'.$token.'/status')->assertStatus(410);
    }

    public function test_the_pick_time_is_recorded_once_when_the_order_is_picked(): void
    {
        $order = $this->takeawayOrder(OrderStatus::Ready);

        (new \Modules\Order\Listeners\RecordOrderPickedAt)->handle(new \Modules\Order\Events\OrderUpdateStatus($order, OrderStatus::Completed));
        $first = DB::table('orders')->where('id', $order->id)->value('picked_at');
        $this->assertNotNull($first);

        DB::table('orders')->where('id', $order->id)->update(['picked_at' => now()->subMinute()]);
        (new \Modules\Order\Listeners\RecordOrderPickedAt)->handle(new \Modules\Order\Events\OrderUpdateStatus($order, OrderStatus::Served));

        $this->assertSame(now()->subMinute()->format('Y-m-d H:i'), substr((string) DB::table('orders')->where('id', $order->id)->value('picked_at'), 0, 16));
    }

    public function test_cancelled_orders_are_not_expired_by_the_pick_rule(): void
    {
        $this->assertFalse(OrderStatusLinkService::isExpired('cancelled', now()->subHour()->toDateTimeString(), null));
    }

    private function takeawayOrder(OrderStatus $status = OrderStatus::Ready): object
    {
        $branch = \Modules\Branch\Models\Branch::factory()->create(['currency' => 'JOD']);

        return $this->createOrder($branch, ['status' => $status, 'type' => OrderType::Takeaway, 'total' => 100.0]);
    }

    /** @return list<string> */
    private function sortedKeys(array $body): array
    {
        $keys = array_keys($body);
        sort($keys);

        return $keys;
    }
}
