<?php

namespace Modules\Order\tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Branch\Models\Branch;
use Modules\Order\Support\KioskHours;
use Tests\TestCase;

class KioskOpeningHoursTest extends TestCase
{
    use RefreshDatabase;

    private function closedNow(): array
    {
        // Every day closed, so the kiosk is closed at any time.
        return array_fill_keys(['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'], ['closed' => true, 'open' => null, 'close' => null]);
    }

    public function test_menu_is_refused_while_kiosk_is_closed(): void
    {
        Branch::factory()->create(['currency' => 'JOD', 'is_main' => 1, 'is_active' => 1, 'timezone' => 'Asia/Kolkata']);
        setting(['kiosk_hours' => $this->closedNow()]);
        // Settings are cached per app instance; reload them so the request sees the saved hours.
        app()->forgetInstance('setting');

        $response = $this->getJson('/kiosk/menu');

        $response->assertForbidden();
        $this->assertTrue($response->json('closed'));
        $this->assertFalse($response->json('hours.open'));
    }

    public function test_menu_is_served_when_no_hours_are_saved(): void
    {
        Branch::factory()->create(['currency' => 'JOD', 'is_main' => 1, 'is_active' => 1, 'timezone' => 'Asia/Kolkata']);

        $this->getJson('/kiosk/menu')->assertOk();
    }

    public function test_status_helper_matches_saved_setting_format(): void
    {
        $hours = array_fill_keys(['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'], ['closed' => false, 'open' => '10:00', 'close' => '22:00']);
        $status = KioskHours::status($hours, 'Asia/Kolkata', CarbonImmutable::parse('2026-11-25 12:00', 'Asia/Kolkata'));

        $this->assertTrue($status['open']);
    }

    public function test_temporary_close_blocks_service_with_reason_and_resumes_when_off(): void
    {
        Branch::factory()->create(['currency' => 'JOD', 'is_main' => 1, 'is_active' => 1, 'timezone' => 'Asia/Kolkata']);
        setting(['kiosk_temp_close' => ['active' => true, 'reason' => 'Kitchen issue']]);
        app()->forgetInstance('setting');

        $response = $this->getJson('/kiosk/menu');

        $response->assertForbidden();
        $this->assertTrue($response->json('hours.temp_closed'));
        $this->assertSame('Kitchen issue', $response->json('hours.reason'));
        $this->assertSame('Kiosk will resume soon.', $response->json('hours.message'));

        setting(['kiosk_temp_close' => ['active' => false, 'reason' => '']]);
        app()->forgetInstance('setting');

        $this->getJson('/kiosk/menu')->assertOk();
    }
}
