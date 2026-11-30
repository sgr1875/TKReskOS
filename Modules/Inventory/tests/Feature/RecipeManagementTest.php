<?php

namespace Modules\Inventory\Tests\Feature;

use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\Services\Recipe\RecipeService;
use Tests\TestCase;

class RecipeManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_draft_recipe_is_deleted_with_its_lines(): void
    {
        $service = app(RecipeService::class);
        $id = $service->createDraft('dish', ['en' => 'Test dosa']);

        $service->delete($id);

        $this->assertDatabaseMissing('recipes', ['id' => $id]);
    }

    public function test_published_recipe_cannot_be_deleted(): void
    {
        $service = app(RecipeService::class);
        $id = $service->createDraft('dish', ['en' => 'Locked dosa']);
        DB::table('recipes')->where('id', $id)->update(['status' => 'published']);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Retire the recipe instead');
        $service->delete($id);
    }

    public function test_prep_used_by_another_recipe_cannot_be_deleted(): void
    {
        $service = app(RecipeService::class);
        $prep = $service->createDraft('prep', ['en' => 'Batter']);
        $prepKey = DB::table('recipes')->where('id', $prep)->value('recipe_key');
        $dish = $service->createDraft('dish', ['en' => 'Idli']);
        DB::table('recipe_lines')->insert([
            'recipe_id' => $dish,
            'line_type' => 'prep',
            'sub_recipe_key' => $prepKey,
            'quantity' => 1,
            'loss_pct' => 0,
            'sort' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Another recipe uses this prep');
        $service->delete($prep);
    }

    public function test_only_a_published_recipe_can_be_retired(): void
    {
        $service = app(RecipeService::class);
        $id = $service->createDraft('dish', ['en' => 'Pongal']);

        try {
            $service->retire($id);
            $this->fail('A draft should not be retirable.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('Only a published recipe', $e->getMessage());
        }

        DB::table('recipes')->where('id', $id)->update(['status' => 'published']);
        $service->retire($id);

        $this->assertDatabaseHas('recipes', ['id' => $id, 'status' => 'retired']);
    }

    public function test_saved_draft_keeps_the_uploaded_image(): void
    {
        $service = app(RecipeService::class);
        $prep = $service->createDraft('prep', ['en' => 'Chutney']);
        DB::table('recipes')->where('id', $prep)->update(['status' => 'published', 'portion_unit' => 'cup']);
        $prepKey = DB::table('recipes')->where('id', $prep)->value('recipe_key');
        $id = $service->createDraft('dish', ['en' => 'Upma']);
        $line = [['type' => 'prep', 'ref' => $prepKey, 'quantity' => 1, 'unit' => 'cup', 'loss_pct' => 0]];

        $service->saveDraft($id, ['name' => ['en' => 'Upma'], 'portion_qty' => 1, 'image_media_id' => 42], $line);

        $this->assertDatabaseHas('recipes', ['id' => $id, 'image_media_id' => 42]);

        $service->saveDraft($id, ['name' => ['en' => 'Upma'], 'portion_qty' => 1, 'image_media_id' => null], $line);

        $this->assertDatabaseHas('recipes', ['id' => $id, 'image_media_id' => null]);
    }
}
