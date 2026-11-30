<?php

namespace Modules\Report\tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Modules\Branch\Models\Branch;
use Modules\User\Models\User;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StaffAssistantTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Branch::factory()->create(['currency' => 'JOD']);
        config(['services.openjarvis.url' => 'http://127.0.0.1:8000', 'services.openjarvis.model' => 'test-model']);
    }

    public function test_non_admin_is_refused(): void
    {
        $this->actingAs(User::factory()->create());

        $this->postJson('/api/v1/staff-assistant/ask', ['question' => 'stock?'])->assertForbidden();
    }

    public function test_admin_gets_answer_from_local_model_with_fixed_facts(): void
    {
        Role::findOrCreate('admin', 'api');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);

        Http::fake(['127.0.0.1:8000/v1/chat/completions' => Http::response([
            'choices' => [['message' => ['role' => 'assistant', 'content' => 'Two items are low.']]],
        ])]);

        $response = $this->postJson('/api/v1/staff-assistant/ask', ['question' => 'What is low?']);

        $response->assertOk();
        $this->assertSame('Two items are low.', $response->json('body.answer'));
        $this->assertArrayHasKey('low_stock', $response->json('body.facts'));
        Http::assertSent(fn ($request) => $request['model'] === 'test-model' && $request['stream'] === false);
    }

    public function test_facts_are_returned_when_local_model_is_down(): void
    {
        Role::findOrCreate('admin', 'api');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);

        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('refused'));

        $response = $this->postJson('/api/v1/staff-assistant/ask', ['question' => 'sales?']);

        $response->assertOk();
        $this->assertNull($response->json('body.answer'));
        $this->assertArrayHasKey('sales_today', $response->json('body.facts'));
    }

    public function test_chat_refuses_non_admin(): void
    {
        $this->actingAs(User::factory()->create());

        $this->postJson('/api/v1/assistant/chat', ['messages' => [['role' => 'user', 'content' => 'hi']]])->assertForbidden();
    }

    public function test_chat_returns_model_reply_and_forwards_conversation(): void
    {
        Role::findOrCreate('admin', 'api');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);

        Http::fake(['127.0.0.1:8000/v1/chat/completions' => Http::response([
            'choices' => [['message' => ['role' => 'assistant', 'content' => 'Hello there.']]],
        ])]);

        $response = $this->postJson('/api/v1/assistant/chat', [
            'messages' => [
                ['role' => 'user', 'content' => 'hi'],
                ['role' => 'assistant', 'content' => 'hello'],
                ['role' => 'user', 'content' => 'how are you?'],
            ],
        ]);

        $response->assertOk();
        $this->assertSame('Hello there.', $response->json('body.reply'));
        Http::assertSent(fn ($request) => count($request['messages']) === 4 && $request['messages'][0]['role'] === 'system');
    }

    public function test_chat_reports_unavailable_when_model_is_down(): void
    {
        Role::findOrCreate('admin', 'api');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);

        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('refused'));

        $this->postJson('/api/v1/assistant/chat', ['messages' => [['role' => 'user', 'content' => 'hi']]])
            ->assertStatus(503);
    }
}
