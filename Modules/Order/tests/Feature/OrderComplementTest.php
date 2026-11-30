<?php

namespace Modules\Order\tests\Feature;

use Illuminate\Support\Facades\Event;
use Modules\Branch\Models\Branch;
use Modules\Order\Enums\OrderPaymentStatus;
use Modules\Order\Enums\OrderStatus;
use Modules\Order\Enums\OrderType;
use Modules\Order\Events\OrderUpdateStatus;
use Modules\Order\Models\Order;
use Modules\Order\Services\Kiosk\KioskStaffPin;
use Modules\Payment\Enums\PaymentMethod;
use Modules\Pos\Models\PosRegister;
use Modules\Pos\Models\PosSession;
use Modules\User\Enums\DefaultRole;
use Modules\User\Models\Permission;
use Tests\NotificationWorkflowTestCase;

class OrderComplementTest extends NotificationWorkflowTestCase
{
    public function test_complement_is_not_offered_as_a_payment_tender(): void
    {
        $ids = array_column(PaymentMethod::toArrayTrans(), 'id');

        $this->assertNotContains(PaymentMethod::Complement->value, $ids);
    }

    public function test_regular_payment_cannot_use_the_complement_method(): void
    {
        [$order, $session, $user] = $this->fixture();
        $this->actingAs($user, 'api');

        $response = $this->postJson("/api/v1/orders/{$order->id}/payments", [
            'session_id' => $session->id,
            'payment_mode' => 'full',
            'with_print' => false,
            'payments' => [['method' => 'complement', 'amount' => 40]],
        ]);

        $response->assertStatus(422);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_wrong_pin_leaves_the_order_unpaid(): void
    {
        [$order, $session, $user] = $this->fixture();
        app(KioskStaffPin::class)->set('4321', $user->id);
        $this->actingAs($user, 'api');

        $response = $this->postJson("/api/v1/orders/{$order->id}/complement", [
            'session_id' => $session->id,
            'reason' => 'Owner guest',
            'pin' => '0000',
        ]);

        $response->assertStatus(422);
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(OrderPaymentStatus::Unpaid, $order->fresh()->payment_status);
    }

    public function test_correct_pin_writes_off_the_balance_with_reason_and_approver(): void
    {
        [$order, $session, $user] = $this->fixture();
        app(KioskStaffPin::class)->set('4321', $user->id);
        $this->actingAs($user, 'api');

        $response = $this->postJson("/api/v1/orders/{$order->id}/complement", [
            'session_id' => $session->id,
            'reason' => 'Owner guest',
            'pin' => '4321',
        ]);

        $response->assertOk();
        $payment = $order->fresh()->payments()->sole();
        $this->assertSame(PaymentMethod::Complement, $payment->method);
        $this->assertEqualsWithDelta(40.0, (float) $payment->getRawOriginal('amount'), 0.0001);
        $this->assertSame('Owner guest', $payment->meta['complement_reason']);
        $this->assertSame($user->id, (int) $payment->meta['approved_by']);
        $this->assertSame(OrderPaymentStatus::Paid, $order->fresh()->payment_status);
        $this->assertSame(OrderStatus::Completed, $order->fresh()->status);
    }

    /** @return array{Order, PosSession, \Modules\User\Models\User} */
    private function fixture(): array
    {
        $branch = Branch::factory()->create(['currency' => 'INR', 'payment_methods' => ['cash', 'card']]);
        $user = $this->createUserWithRole(DefaultRole::Admin->value, ['branch_id' => null]);
        Permission::firstOrCreate(['name' => 'admin.orders.receive_payment', 'guard_name' => 'api']);
        $user->givePermissionTo('admin.orders.receive_payment');
        $register = PosRegister::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
        $session = PosSession::factory()->create([
            'branch_id' => $branch->id,
            'pos_register_id' => $register->id,
            'opened_by' => $user->id,
            'opened_at' => now(),
        ]);
        $order = Order::query()->create([
            'branch_id' => $branch->id,
            'status' => OrderStatus::Served,
            'type' => OrderType::Takeaway,
            'payment_status' => OrderPaymentStatus::Unpaid,
            'currency' => 'INR',
            'currency_rate' => 1,
            'subtotal' => 40,
            'total' => 40,
            'due_amount' => 40,
            'guest_count' => 1,
            'order_date' => now()->toDateString(),
        ]);

        // Fake only the status event: a full Event::fake() also silences model creating events, which fill business_date.
        Event::fake([OrderUpdateStatus::class]);

        return [$order, $session, $user];
    }
}
