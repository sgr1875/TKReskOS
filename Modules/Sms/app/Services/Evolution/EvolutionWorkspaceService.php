<?php

namespace Modules\Sms\Services\Evolution;

use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\Branch\Models\Branch;
use Modules\Sms\Enums\WhatsAppProvider;
use Modules\Sms\Services\WhatsApp\WhatsAppService;

/**
 * The WhatsApp (Evolution) workspace: settings, and one Evolution instance (WhatsApp number) per branch.
 */
final class EvolutionWorkspaceService
{
    public function __construct(
        private EvolutionSettingsService $settings,
    ) {}

    /**
     * @return array{settings: array<string, mixed>, branches: list<array{id: int, name: string, instance_name: ?string}>}
     */
    public function overview(): array
    {
        return [
            'settings' => $this->settings->values(),
            'branches' => Branch::query()->orderBy('id')->get(['id', 'name', 'whatsapp_instance_name'])
                ->map(fn (Branch $branch) => [
                    'id' => (int) $branch->id,
                    'name' => (string) $branch->name,
                    'instance_name' => $branch->whatsapp_instance_name,
                ])->values()->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveSettings(array $data): void
    {
        $this->settings->save($data);
    }

    /**
     * Creates the branch's Evolution instance and returns the pairing QR. The instance name is kept on the branch.
     *
     * @return array{instance_name: string, qr: ?string, pairing_code: ?string}
     */
    public function createInstance(int $branchId): array
    {
        $branch = Branch::query()->findOrFail($branchId);
        $name = $branch->whatsapp_instance_name ?: 'tkrestos-branch-'.$branch->id;

        $response = EvolutionClient::fromSettings()->createInstance($name);

        if ($branch->whatsapp_instance_name !== $name) {
            $branch->update(['whatsapp_instance_name' => $name]);
        }

        return [
            'instance_name' => $name,
            'qr' => $response['qrcode']['base64'] ?? null,
            'pairing_code' => $response['qrcode']['pairingCode'] ?? null,
        ];
    }

    /**
     * Fresh pairing QR for a branch's instance (the QR expires after a short time).
     *
     * @return array{state: ?string, qr: ?string, pairing_code: ?string}
     */
    public function connect(int $branchId): array
    {
        $response = EvolutionClient::fromSettings()->connect($this->instanceFor($branchId));

        return [
            'state' => $response['instance']['state'] ?? null,
            'qr' => $response['base64'] ?? null,
            'pairing_code' => $response['pairingCode'] ?? null,
        ];
    }

    public function status(int $branchId): string
    {
        return EvolutionClient::fromSettings()->state($this->instanceFor($branchId));
    }

    public function logout(int $branchId): void
    {
        EvolutionClient::fromSettings()->logout($this->instanceFor($branchId));
    }

    /**
     * Sends a one-line check message from the branch's number to the given number. Evolution only.
     *
     * @return array<string, mixed>
     */
    public function test(int $branchId, string $number): array
    {
        $whatsapp = app(WhatsAppService::class)->forBranch($branchId);

        if ($whatsapp->provider() !== WhatsAppProvider::Evolution) {
            throw new DomainException('Test messages are sent through Evolution API. Switch the provider to Evolution first.');
        }

        return $whatsapp->sendText($number, 'TKRestOS test: this branch WhatsApp number is connected.');
    }

    private function instanceFor(int $branchId): string
    {
        $name = DB::table('branches')->where('id', $branchId)->value('whatsapp_instance_name');

        if (! is_string($name) || $name === '') {
            throw new DomainException('Create a WhatsApp instance for this branch first.');
        }

        return $name;
    }
}
