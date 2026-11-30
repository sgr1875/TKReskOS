<?php

namespace Modules\Indent\Tests\Feature;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Modules\Branch\Models\Branch;
use Modules\Indent\Enums\IndentStatus;
use Modules\Indent\Models\Indent;
use Modules\Indent\Services\Indent\IndentServiceInterface;
use Modules\Indent\Services\IndentStore\IndentStoreService;
use Modules\Inventory\Enums\StockMovementType;
use Modules\Inventory\Models\Ingredient;
use Modules\Inventory\Models\InventoryCostBalance;
use Modules\Inventory\Models\StockMovement;
use Modules\Inventory\Models\Unit;
use Modules\User\Models\Permission;
use Modules\User\Models\User;
use Tests\TestCase;

class IndentStoreWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Ingredient $rice;

    private Ingredient $dal;

    private Unit $unit;

    private User $requester;

    private User $departmentHead;

    private User $storeManager;

    private User $storeKeeper;

    private IndentServiceInterface $indents;

    private IndentStoreService $store;

    public function test_final_approval_reserves_stock_without_moving_it(): void
    {
        $indent = $this->approved($this->lines(rice: '10', dal: '5'));

        $this->assertSame(IndentStatus::StoreQueue, $indent->status);
        $this->assertSame('10.000', (string) $indent->items->firstWhere('ingredient_id', $this->rice->id)->reserved_qty);
        $this->assertEqualsWithDelta(20.0, (float) $this->rice->fresh()->getRawOriginal('current_stock'), 0.0001);
        $this->assertSame(0, StockMovement::query()->count());
    }

    public function test_reservation_is_limited_to_free_stock_and_the_rest_is_short(): void
    {
        $this->approved($this->lines(rice: '10'));
        $second = $this->approved($this->lines(rice: '15'));
        $line = $second->items->firstWhere('ingredient_id', $this->rice->id);

        $this->assertSame('10.000', (string) $line->reserved_qty);
        $this->assertSame('5.000', (string) $line->short_qty);
    }

    public function test_issue_moves_stock_through_the_movement_service(): void
    {
        $indent = $this->approved($this->lines(rice: '10'));
        $line = $indent->items->firstWhere('ingredient_id', $this->rice->id);

        $issued = $this->store->issue($indent->id, [['item_id' => $line->id, 'quantity' => '4']], $this->storeKeeper);

        $this->assertEqualsWithDelta(16.0, (float) $this->rice->fresh()->getRawOriginal('current_stock'), 0.0001);
        $this->assertSame(1, StockMovement::query()->where('type', StockMovementType::IndentIssue->value)->count());
        $this->assertSame(IndentStatus::PartiallyIssued, $issued->status);
        $this->assertSame('4.000', (string) $issued->items->firstWhere('id', $line->id)->issued_qty);
    }

    public function test_issue_cannot_exceed_what_is_reserved(): void
    {
        $indent = $this->approved($this->lines(rice: '10'));
        $line = $indent->items->firstWhere('ingredient_id', $this->rice->id);

        $this->expectException(ValidationException::class);
        $this->store->issue($indent->id, [['item_id' => $line->id, 'quantity' => '11']], $this->storeKeeper);
    }

    public function test_close_short_turns_the_unissued_part_into_a_shortage(): void
    {
        $indent = $this->approved($this->lines(rice: '10'));
        $line = $indent->items->firstWhere('ingredient_id', $this->rice->id);
        $this->store->issue($indent->id, [['item_id' => $line->id, 'quantity' => '4']], $this->storeKeeper);

        $closed = $this->store->closeShort($indent->id, $this->storeKeeper);
        $closedLine = $closed->items->firstWhere('id', $line->id);

        $this->assertSame(IndentStatus::ShortIssued, $closed->status);
        $this->assertSame('4.000', (string) $closedLine->reserved_qty);
        $this->assertSame('6.000', (string) $closedLine->short_qty);
    }

    public function test_requester_receives_and_returns_unused_stock(): void
    {
        $indent = $this->approved($this->lines(rice: '10', dal: '5'));
        $rice = $indent->items->firstWhere('ingredient_id', $this->rice->id);
        $dal = $indent->items->firstWhere('ingredient_id', $this->dal->id);
        $this->store->issue($indent->id, [
            ['item_id' => $rice->id, 'quantity' => '10'],
            ['item_id' => $dal->id, 'quantity' => '5'],
        ], $this->storeKeeper);

        $this->assertEqualsWithDelta(10.0, (float) $this->rice->fresh()->getRawOriginal('current_stock'), 0.0001);

        $this->store->receive($indent->id, [['item_id' => $rice->id, 'quantity' => '7']], $this->requester);
        $this->store->returnUnused($indent->id, [['item_id' => $rice->id, 'quantity' => '3']], $this->requester);
        $after = $this->store->receive($indent->id, [['item_id' => $dal->id, 'quantity' => '5']], $this->requester);

        $this->assertSame(IndentStatus::Received, $after->status);
        $this->assertEqualsWithDelta(13.0, (float) $this->rice->fresh()->getRawOriginal('current_stock'), 0.0001);
        $this->assertSame(1, StockMovement::query()->where('type', StockMovementType::IndentReturn->value)->count());
    }

    public function test_only_the_requester_can_confirm_receipt(): void
    {
        $indent = $this->approved($this->lines(rice: '10'));
        $line = $indent->items->firstWhere('ingredient_id', $this->rice->id);
        $this->store->issue($indent->id, [['item_id' => $line->id, 'quantity' => '10']], $this->storeKeeper);

        $this->expectException(AuthorizationException::class);
        $this->store->receive($indent->id, [['item_id' => $line->id, 'quantity' => '10']], $this->storeKeeper);
    }

    public function test_shortages_add_up_across_indents(): void
    {
        $this->approved($this->lines(rice: '10'));
        $this->approved($this->lines(rice: '15'));

        $shortage = $this->store->shortages($this->branch->id)->firstWhere('ingredient_id', $this->rice->id);

        $this->assertSame('5.000', $shortage['short_qty']);
        $this->assertSame(1, $shortage['indents']);
    }

    /**
     * @return array{rice: string|null, dal: string|null}
     */
    private function lines(?string $rice = null, ?string $dal = null): array
    {
        return ['rice' => $rice, 'dal' => $dal];
    }

    /**
     * Create, submit and approve an indent through both levels. Returns the indent in its new state.
     *
     * @param  array{rice: string|null, dal: string|null}  $lines
     */
    private function approved(array $lines): Indent
    {
        $items = [];

        if ($lines['rice'] !== null) {
            $items[] = ['ingredient_id' => $this->rice->id, 'requested_qty' => $lines['rice']];
        }

        if ($lines['dal'] !== null) {
            $items[] = ['ingredient_id' => $this->dal->id, 'requested_qty' => $lines['dal']];
        }

        $indent = $this->indents->create([
            'branch_id' => $this->branch->id,
            'department_id' => $this->department()->id,
            'priority' => 'normal',
            'required_at' => now()->addDay()->toDateTimeString(),
            'purpose' => 'Prep',
            'items' => $items,
        ], $this->requester);

        $this->indents->submit($indent->id, $this->requester);
        $this->indents->decide($indent->id, ['decision' => 'approve'], $this->departmentHead);

        return $this->indents->decide($indent->id, ['decision' => 'approve'], $this->storeManager);
    }

    private function department(): \Modules\Indent\Models\IndentDepartment
    {
        return \Modules\Indent\Models\IndentDepartment::query()->firstOrCreate(
            ['branch_id' => $this->branch->id, 'code' => 'KIT'],
            ['name' => 'Kitchen', 'is_active' => true],
        );
    }

    private function ingredient(string $name, float $stock): Ingredient
    {
        $ingredient = Ingredient::query()->create([
            'name' => ['en' => $name],
            'branch_id' => $this->branch->id,
            'unit_id' => $this->unit->id,
            'cost_per_unit' => 2,
            'alert_quantity' => 0,
            'current_stock' => $stock,
            'is_returnable' => false,
        ]);

        InventoryCostBalance::query()->create([
            'branch_id' => $this->branch->id,
            'ingredient_id' => $ingredient->id,
            'quantity_on_hand' => $stock,
            'inventory_value' => $stock * 2,
            'average_unit_cost' => 2,
            'currency' => $this->branch->currency,
        ]);

        return $ingredient;
    }

    /**
     * @param  list<string>  $permissions
     */
    private function userWith(array $permissions): User
    {
        $user = User::factory()->create(['branch_id' => $this->branch->id, 'is_active' => true]);

        foreach ($permissions as $name) {
            Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => 'api']);
        }

        $user->givePermissionTo($permissions);
        $this->actingAs($user, 'api');

        return $user;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::factory()->create(['currency' => 'JOD']);
        $this->unit = Unit::query()->create(['name' => ['en' => 'Kilogram'], 'symbol' => ['en' => 'kg'], 'type' => 'mass']);
        $this->rice = $this->ingredient('Rice', 20);
        $this->dal = $this->ingredient('Urad dal', 8);

        $this->requester = $this->userWith([]);
        $this->departmentHead = $this->userWith(['admin.indent_approval_department.approve']);
        $this->storeManager = $this->userWith(['admin.indent_approval_store.approve']);
        $this->storeKeeper = $this->userWith(['admin.indent_store.prepare', 'admin.indent_store.close']);

        $this->indents = app(IndentServiceInterface::class);
        $this->store = app(IndentStoreService::class);
    }
}
