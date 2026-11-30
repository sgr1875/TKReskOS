<?php

namespace Modules\Order\tests\Feature;

use Illuminate\Support\Facades\DB;
use Modules\Branch\Models\Branch;
use Modules\Order\Enums\OrderStatus;
use Modules\Order\Enums\OrderType;
use Modules\Order\Events\OrderPaid;
use Modules\Order\Events\OrderUpdateStatus;
use Modules\Order\Listeners\SendTakeawayPaymentWhatsApp;
use Modules\Order\Listeners\SendTakeawayReadyWhatsApp;
use Modules\Printer\Services\Render\PrintRenderServiceInterface;
use Modules\Sms\Services\WhatsApp\WhatsAppService;
use RuntimeException;
use Tests\NotificationWorkflowTestCase;

class TakeawayWhatsAppTest extends NotificationWorkflowTestCase
{
    public function test_ready_order_sends_one_alert_and_is_marked_sent(): void
    {
        $fake = $this->fakeWhatsApp();
        $order = $this->takeawayOrder('919876543210');

        $this->handleReady($order);
        $this->handleReady($order);

        $this->assertSame([['ready', '919876543210', $order->reference_no]], $fake->sent);
        $this->assertNotNull(DB::table('orders')->where('id', $order->id)->value('notify_whatsapp_sent_at'));
    }

    public function test_other_statuses_send_nothing(): void
    {
        $fake = $this->fakeWhatsApp();
        $order = $this->takeawayOrder('919876543210');

        (new SendTakeawayReadyWhatsApp)->handle(new OrderUpdateStatus($order, OrderStatus::Preparing));

        $this->assertSame([], $fake->sent);
    }

    public function test_ready_alert_without_a_number_sends_nothing(): void
    {
        $fake = $this->fakeWhatsApp();
        $order = $this->takeawayOrder(null);

        $this->handleReady($order);

        $this->assertSame([], $fake->sent);
    }

    public function test_disabled_whatsapp_sends_nothing(): void
    {
        $fake = $this->fakeWhatsApp(enabled: false);
        $order = $this->takeawayOrder('919876543210');

        $this->handleReady($order);

        $this->assertSame([], $fake->sent);
        $this->assertNull(DB::table('orders')->where('id', $order->id)->value('notify_whatsapp_sent_at'));
    }

    public function test_a_failed_ready_alert_is_logged_and_does_not_block_the_kitchen(): void
    {
        $this->fakeWhatsApp(fail: true);
        $order = $this->takeawayOrder('919876543210');

        $this->handleReady($order);

        $this->assertNull(DB::table('orders')->where('id', $order->id)->value('notify_whatsapp_sent_at'));
    }

    public function test_paid_takeaway_order_sends_one_receipt_with_the_amount(): void
    {
        $fake = $this->fakeWhatsApp();
        $this->fakeReceiptRenderer();
        $order = $this->takeawayOrder('919876543210', total: 245.5);

        $this->handlePaid($order);
        $this->handlePaid($order);

        $this->assertCount(1, $fake->sent);
        $this->assertSame('document', $fake->sent[0][0]);
        $this->assertSame('919876543210', $fake->sent[0][1]);
        $this->assertSame('receipt-'.$order->reference_no.'.pdf', $fake->sent[0][2]);
        $this->assertStringContainsString('JOD 245.50', $fake->sent[0][3]);
        $this->assertNotNull(DB::table('orders')->where('id', $order->id)->value('notify_whatsapp_paid_sent_at'));
    }

    public function test_when_the_receipt_cannot_be_rendered_the_text_note_is_sent(): void
    {
        $fake = $this->fakeWhatsApp();
        $this->fakeReceiptRenderer(fail: true);
        $order = $this->takeawayOrder('919876543210', total: 245.5);

        $this->handlePaid($order);

        $this->assertSame([['payment', '919876543210', $order->reference_no, 'JOD 245.50']], $fake->sent);
        $this->assertNotNull(DB::table('orders')->where('id', $order->id)->value('notify_whatsapp_paid_sent_at'));
    }


    public function test_ready_alert_links_to_the_customer_status_page(): void
    {
        $fake = $this->fakeWhatsApp();
        $order = $this->takeawayOrder('919876543210');

        $this->handleReady($order);

        $this->assertCount(1, $fake->trackUrls);
        $this->assertStringContainsString('/order-status/', (string) $fake->trackUrls[0]);
    }

    public function test_dine_in_payment_sends_nothing(): void
    {
        $fake = $this->fakeWhatsApp();
        $order = $this->takeawayOrder('919876543210', type: OrderType::DineIn);

        $this->handlePaid($order);

        $this->assertSame([], $fake->sent);
    }

    public function test_payment_note_uses_the_branch_instance(): void
    {
        $fake = $this->fakeWhatsApp();
        $order = $this->takeawayOrder('919876543210');
        DB::table('branches')->where('id', $order->branch_id)->update(['whatsapp_instance_name' => 'branch-two']);

        $this->handlePaid($order);

        $this->assertSame('branch-two', $fake->instanceUsed);
    }

    private function takeawayOrder(?string $number, float $total = 100.0, OrderType $type = OrderType::Takeaway): object
    {
        $branch = Branch::factory()->create(['currency' => 'JOD']);
        $order = $this->createOrder($branch, [
            'status' => OrderStatus::Ready,
            'type' => $type,
            'total' => $total,
        ]);
        DB::table('orders')->where('id', $order->id)->update(['notify_whatsapp' => $number]);

        return $order;
    }

    private function handleReady(object $order): void
    {
        (new SendTakeawayReadyWhatsApp)->handle(new OrderUpdateStatus($order, OrderStatus::Ready));
    }

    private function handlePaid(object $order): void
    {
        (new SendTakeawayPaymentWhatsApp)->handle(new OrderPaid($order));
    }

    private function fakeReceiptRenderer(bool $fail = false): void
    {
        $this->mock(PrintRenderServiceInterface::class, function ($mock) use ($fail) {
            $expect = $mock->shouldReceive('renderToPdf');

            $fail ? $expect->andThrow(new RuntimeException('renderer down')) : $expect->andReturn('%PDF-test');
        });
    }

    private function fakeWhatsApp(bool $enabled = true, bool $fail = false): object
    {
        $fake = new class($enabled, $fail) extends WhatsAppService
        {
            /** @var list<array<int, string>> */
            public array $sent = [];

            /** @var list<string|null> */
            public array $trackUrls = [];

            public ?string $instanceUsed = null;

            public function __construct(private bool $on, private bool $boom)
            {
                parent::__construct(['enabled' => $on]);
            }

            public function enabled(): bool
            {
                return $this->on;
            }

            public function forBranch(int $branchId): self
            {
                $this->instanceUsed = (string) DB::table('branches')->where('id', $branchId)->value('whatsapp_instance_name');

                return $this;
            }

            public function sendOrderReady(string $number, string $reference, ?string $trackUrl = null): array
            {
                $this->record('ready', $number, $reference);
                $this->trackUrls[] = $trackUrl;

                return [];
            }

            public function sendPaymentReceived(string $number, string $reference, string $amount, ?string $trackUrl = null): array
            {
                $this->record('payment', $number, $reference, $amount);

                return [];
            }

            public function sendDocument(string $number, string $pdf, string $fileName, string $caption): array
            {
                $this->record('document', $number, $fileName, $caption);

                return [];
            }

            private function record(string ...$parts): void
            {
                if ($this->boom) {
                    throw new RuntimeException('WhatsApp is down');
                }

                $this->sent[] = $parts;
            }
        };

        $this->app->instance(WhatsAppService::class, $fake);

        return $fake;
    }
}
