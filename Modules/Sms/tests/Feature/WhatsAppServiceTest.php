<?php

namespace Modules\Sms\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Modules\Branch\Models\Branch;
use Modules\Service\Services\ServiceRegistry\ServiceRegistryServiceInterface;
use Modules\Sms\Enums\WhatsAppProvider;
use Modules\Sms\Services\WhatsApp\WhatsAppService;
use RuntimeException;
use Tests\TestCase;

class WhatsAppServiceTest extends TestCase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;

    private array $evolution = [
        'enabled' => true,
        'provider' => 'evolution',
        'evolution.base_url' => 'https://evo.example.test/',
        'evolution.instance_name' => 'forkiva main',
        'evolution.api_key' => 'test-key-not-real',
    ];

    private array $meta = [
        'enabled' => true,
        'provider' => 'meta_cloud',
        'meta_cloud.access_token' => 'test-token-not-real',
        'meta_cloud.phone_number_id' => '1234567890',
        'meta_cloud.template_name' => 'order_ready',
        'meta_cloud.payment_template_name' => 'payment_received',
        'meta_cloud.template_language' => 'en',
        'meta_cloud.api_version' => 'v21.0',
    ];

    public function test_evolution_sends_text_with_digits_only_number(): void
    {
        Http::fake(['evo.example.test/*' => Http::response(['key' => ['id' => 'abc']], 201)]);

        $result = (new WhatsAppService($this->evolution))->sendText('+91 98765 43210', 'Your order is ready');

        $this->assertSame('abc', $result['key']['id']);
        Http::assertSent(function ($request) {
            return $request->url() === 'https://evo.example.test/message/sendText/forkiva%20main'
                && $request->hasHeader('apikey', 'test-key-not-real')
                && $request['number'] === '919876543210'
                && $request['text'] === 'Your order is ready';
        });
    }

    public function test_evolution_failed_send_raises_an_error(): void
    {
        Http::fake(['evo.example.test/*' => Http::response(['error' => 'bad'], 401)]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('HTTP 401');
        (new WhatsAppService($this->evolution))->sendText('919876543210', 'hi');
    }

    public function test_evolution_reads_connection_state(): void
    {
        Http::fake(['evo.example.test/*' => Http::response(['instance' => ['state' => 'open']])]);

        $this->assertSame('open', (new WhatsAppService($this->evolution))->connectionState());
    }

    public function test_evolution_ready_alert_and_payment_note_are_the_only_message_kinds(): void
    {
        Http::fake(['evo.example.test/*' => Http::response(['key' => ['id' => 'x']], 201)]);
        $service = new WhatsAppService($this->evolution);

        $service->sendOrderReady('919876543210', 'ORD-1');
        $service->sendPaymentReceived('919876543210', 'ORD-1', 'JOD 12.50');

        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => str_contains($request['text'], 'is ready'));
        Http::assertSent(fn ($request) => str_contains($request['text'], 'Payment received') && str_contains($request['text'], 'JOD 12.50'));
    }

    public function test_receipt_is_sent_as_a_base64_pdf_document_through_evolution(): void
    {
        Http::fake(['evo.example.test/*' => Http::response(['key' => ['id' => 'doc1']], 201)]);

        (new WhatsAppService($this->evolution))->sendDocument('+91 98765 43210', '%PDF-1.4 test', 'receipt-ORD-1.pdf', 'Thank you!');

        Http::assertSent(function ($request) {
            return $request->url() === 'https://evo.example.test/message/sendMedia/forkiva%20main'
                && $request['number'] === '919876543210'
                && $request['mediatype'] === 'document'
                && $request['mimetype'] === 'application/pdf'
                && $request['fileName'] === 'receipt-ORD-1.pdf'
                && $request['caption'] === 'Thank you!'
                && base64_decode($request['media']) === '%PDF-1.4 test';
        });
    }

    public function test_meta_does_not_send_receipt_attachments(): void
    {
        Http::fake();

        $this->expectException(RuntimeException::class);
        (new WhatsAppService($this->meta))->sendDocument('919876543210', '%PDF', 'r.pdf', 'hi');
    }

    public function test_payment_message_puts_each_detail_on_its_own_line_with_emoji(): void
    {
        $text = WhatsAppService::paymentMessage('ORD-1', 'JOD 12.50', withReceipt: true);

        $this->assertSame([
            '✅ *Payment received*',
            '🧾 Order: ORD-1',
            '💰 Amount: JOD 12.50',
            '🥡 Type: Takeaway',
            '📎 Receipt: attached',
            '🙏 Thank you for your order!',
        ], explode("\n", $text));

        $this->assertStringNotContainsString('Receipt', WhatsAppService::paymentMessage('ORD-1', 'JOD 12.50', withReceipt: false));
    }

    public function test_branch_instance_overrides_the_shared_one(): void
    {
        Http::fake(['evo.example.test/*' => Http::response(['key' => ['id' => 'x']], 201)]);
        $branch = Branch::factory()->create(['currency' => 'JOD', 'whatsapp_instance_name' => 'branch-two']);

        (new WhatsAppService($this->evolution))->forBranch($branch->id)->sendText('919876543210', 'hi');

        Http::assertSent(fn ($request) => $request->url() === 'https://evo.example.test/message/sendText/branch-two');
    }

    public function test_branch_without_an_instance_uses_the_shared_one(): void
    {
        Http::fake(['evo.example.test/*' => Http::response(['key' => ['id' => 'x']], 201)]);
        $branch = Branch::factory()->create(['currency' => 'JOD']);

        (new WhatsAppService($this->evolution))->forBranch($branch->id)->sendText('919876543210', 'hi');

        Http::assertSent(fn ($request) => $request->url() === 'https://evo.example.test/message/sendText/forkiva%20main');
    }

    public function test_meta_sends_the_order_template_with_the_reference_as_parameter(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]], 200)]);

        $result = (new WhatsAppService($this->meta))->sendOrderReady('+91 81900 01144', 'ORD-ABC123');

        $this->assertSame('wamid.1', $result['messages'][0]['id']);
        Http::assertSent(function ($request) {
            return $request->url() === 'https://graph.facebook.com/v21.0/1234567890/messages'
                && $request->hasHeader('Authorization', 'Bearer test-token-not-real')
                && $request['messaging_product'] === 'whatsapp'
                && $request['to'] === '918190001144'
                && $request['type'] === 'template'
                && $request['template']['name'] === 'order_ready'
                && $request['template']['language']['code'] === 'en'
                && $request['template']['components'][0]['parameters'][0]['text'] === 'ORD-ABC123';
        });
    }

    public function test_meta_payment_note_uses_the_payment_template_with_reference_and_amount(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.2']]], 200)]);

        (new WhatsAppService($this->meta))->sendPaymentReceived('919876543210', 'ORD-9', 'JOD 12.50');

        Http::assertSent(function ($request) {
            $params = $request['template']['components'][0]['parameters'];

            return $request['template']['name'] === 'payment_received'
                && $params[0]['text'] === 'ORD-9'
                && $params[1]['text'] === 'JOD 12.50';
        });
    }

    public function test_meta_error_message_is_shown_without_the_token(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(
            ['error' => ['message' => '(#132001) Template name does not exist']],
            400,
        )]);

        try {
            (new WhatsAppService($this->meta))->sendOrderReady('919876543210', 'ORD-1');
            $this->fail('Expected the send to fail.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Template name does not exist', $e->getMessage());
            $this->assertStringNotContainsString('test-token-not-real', $e->getMessage());
        }
    }

    public function test_meta_needs_a_template_name(): void
    {
        Http::fake();

        $settings = array_merge($this->meta, ['meta_cloud.template_name' => '']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('template name is not set');
        (new WhatsAppService($settings))->sendOrderReady('919876543210', 'ORD-1');
    }

    public function test_meta_reads_connection_state_from_the_phone_number(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['display_phone_number' => '+91 81900 01144'])]);

        $this->assertSame('open', (new WhatsAppService($this->meta))->connectionState());
    }

    public function test_provider_defaults_to_evolution_when_unset(): void
    {
        $this->assertSame(WhatsAppProvider::Evolution, (new WhatsAppService(['enabled' => true]))->provider());
    }

    public function test_rejects_numbers_that_are_too_short(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new WhatsAppService($this->evolution))->normalizeNumber('12345');
    }

    public function test_refuses_to_send_when_evolution_is_not_configured(): void
    {
        Http::fake();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('not configured');
        (new WhatsAppService(['provider' => 'evolution', 'evolution.base_url' => '', 'evolution.api_key' => '']))
            ->sendText('919876543210', 'hi');
    }

    public function test_whatsapp_has_moved_out_of_services_into_its_own_workspace(): void
    {
        $services = collect(app(ServiceRegistryServiceInterface::class)->all());

        $this->assertNull(
            collect($services->firstWhere('key', 'notifications')['services'] ?? [])->firstWhere('key', 'whatsapp'),
            'WhatsApp configuration belongs to the WhatsApp workspace, not Services.',
        );
    }
}
