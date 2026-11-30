<?php

namespace Modules\Sms\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Branch\Models\Branch;
use Modules\Setting\Models\Setting;
use Modules\Sms\Services\Evolution\EvolutionSettingsService;
use Modules\User\Models\Permission;
use Modules\User\Models\User;
use Tests\TestCase;

class EvolutionWorkspaceTest extends TestCase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;

    private function actingAsAdmin(): self
    {
        foreach (['admin.services.index', 'admin.services.edit'] as $name) {
            Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => 'api']);
        }

        $user = User::factory()->create(['is_active' => true]);
        $user->givePermissionTo(['admin.services.index', 'admin.services.edit']);
        $this->actingAs($user, 'api');

        return $this;
    }

    private function configure(): void
    {
        Setting::set('services.notifications.whatsapp.enabled', true);
        Setting::set('services.notifications.whatsapp.provider', 'evolution');
        Setting::set('services.notifications.whatsapp.evolution.base_url', 'https://evo.example.test');
        Setting::setEncryptableSettings(['services.notifications.whatsapp.evolution.api_key' => 'test-key-not-real']);
        EvolutionSettingsService::refreshCache();
    }

    public function test_api_key_is_stored_encrypted_and_never_returned(): void
    {
        $this->actingAsAdmin()->putJson('/api/v1/evolution/settings', [
            'enabled' => true,
            'provider' => 'evolution',
            'base_url' => 'https://evo.example.test',
            'instance_name' => 'shared',
            'api_key' => 'test-key-not-real',
        ])->assertOk()->assertJsonPath('body.settings.api_key_set', true);

        $row = DB::table('settings')->where('key', 'services.notifications.whatsapp.evolution.api_key')->first();
        $this->assertNotNull($row);
        $this->assertNotSame('test-key-not-real', $row->payload);

        $this->actingAsAdmin()->getJson('/api/v1/evolution')
            ->assertOk()
            ->assertDontSee('test-key-not-real');
    }

    public function test_blank_key_on_save_keeps_the_saved_key(): void
    {
        $this->configure();

        $this->actingAsAdmin()->putJson('/api/v1/evolution/settings', [
            'enabled' => true,
            'provider' => 'evolution',
            'base_url' => 'https://evo.example.test',
            'api_key' => '',
        ])->assertOk();

        $this->assertSame('test-key-not-real', setting('services.notifications.whatsapp.evolution.api_key'));
    }

    public function test_creating_an_instance_stores_its_name_on_the_branch(): void
    {
        $this->configure();
        Http::fake(['evo.example.test/*' => Http::response(['qrcode' => ['base64' => 'data:image/png;base64,AAA', 'pairingCode' => 'ABCD-1234']], 201)]);
        $branch = Branch::factory()->create(['currency' => 'JOD']);

        $this->actingAsAdmin()->postJson("/api/v1/evolution/branches/{$branch->id}/instance")
            ->assertOk()
            ->assertJsonPath('body.instance_name', 'tkrestos-branch-'.$branch->id)
            ->assertJsonPath('body.pairing_code', 'ABCD-1234');

        $this->assertSame('tkrestos-branch-'.$branch->id, $branch->fresh()->whatsapp_instance_name);
        Http::assertSent(fn ($r) => $r->url() === 'https://evo.example.test/instance/create' && $r->hasHeader('apikey', 'test-key-not-real'));
    }

    public function test_status_uses_the_branch_instance(): void
    {
        $this->configure();
        Http::fake(['evo.example.test/*' => Http::response(['instance' => ['state' => 'open']])]);
        $branch = Branch::factory()->create(['currency' => 'JOD', 'whatsapp_instance_name' => 'branch-two']);

        $this->actingAsAdmin()->getJson("/api/v1/evolution/branches/{$branch->id}/status")
            ->assertOk()
            ->assertJsonPath('body.state', 'open');

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/instance/connectionState/branch-two'));
    }

    public function test_branch_without_an_instance_cannot_check_status(): void
    {
        $this->configure();
        Http::fake();
        $branch = Branch::factory()->create(['currency' => 'JOD']);

        $this->actingAsAdmin()->getJson("/api/v1/evolution/branches/{$branch->id}/status")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Create a WhatsApp instance for this branch first.');
    }

    public function test_provider_failure_is_a_readable_502(): void
    {
        $this->configure();
        Http::fake(['evo.example.test/*' => Http::response(['response' => ['message' => 'Instance not found']], 404)]);
        $branch = Branch::factory()->create(['currency' => 'JOD', 'whatsapp_instance_name' => 'gone']);

        $this->actingAsAdmin()->getJson("/api/v1/evolution/branches/{$branch->id}/connect")
            ->assertStatus(502)
            ->assertJsonPath('message', 'QR code could not be fetched (HTTP 404): Instance not found');
    }
}
