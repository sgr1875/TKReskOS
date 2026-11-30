<?php

namespace Modules\Setting\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Branch\Models\Branch;
use Modules\Setting\Enums\SettingSection;
use Modules\Setting\Services\Setting\SettingServiceInterface;
use Tests\TestCase;

class KioskCategoryStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_category_switch_saves_the_category_active_flag(): void
    {
        $branch = Branch::factory()->create(['currency' => 'JOD']);
        $menuId = DB::table('menus')->insertGetId([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'branch_id' => $branch->id,
            'name' => json_encode(['en' => 'All day']),
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $categoryId = $this->category($menuId, 'Dosas', 1);

        app(SettingServiceInterface::class)->update(SettingSection::Kiosk, [
            'category_order' => [$categoryId],
            'category_status' => [['id' => $categoryId, 'is_active' => false]],
        ]);

        $this->assertDatabaseHas('categories', ['id' => $categoryId, 'is_active' => 0]);

        app(SettingServiceInterface::class)->update(SettingSection::Kiosk, [
            'category_order' => [$categoryId],
            'category_status' => [['id' => $categoryId, 'is_active' => true]],
        ]);

        $this->assertDatabaseHas('categories', ['id' => $categoryId, 'is_active' => 1]);
    }

    private function category(int $menuId, string $name, int $order): int
    {
        return DB::table('categories')->insertGetId([
            'menu_id' => $menuId,
            'name' => json_encode(['en' => $name]),
            'slug' => strtolower($name).'-'.uniqid(),
            'order' => $order,
            'is_active' => 1,
            'company_id' => 1,
            '_lft' => 1,
            '_rgt' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
