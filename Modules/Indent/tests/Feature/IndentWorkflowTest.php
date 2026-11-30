<?php

namespace Modules\Indent\Tests\Feature;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Modules\Branch\Models\Branch;
use Modules\Indent\Enums\IndentItemStatus;
use Modules\Indent\Enums\IndentStatus;
use Modules\Indent\Models\IndentCostCentre;
use Modules\Indent\Models\IndentDepartment;
use Modules\Indent\Models\StockLocation;
use Modules\Indent\Support\ApprovalChain;
use Modules\Indent\Services\Indent\IndentServiceInterface;
use Modules\Inventory\Models\Ingredient;
use Modules\Inventory\Models\StockMovement;
use Modules\Inventory\Models\Unit;
use Modules\User\Models\Permission;
use Modules\User\Models\User;
use Tests\TestCase;

class IndentWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Branch $otherBranch;

    private IndentDepartment $kitchen;

    private IndentDepartment $bakery;

    private Unit $unit;

    private Ingredient $rice;

    private Ingredient $dal;

    private IndentDepartment $foreignDepartment;

    private Ingredient $foreignIngredient;

    private User $requester;

    private User $departmentHead;

    private User $storeManager;

    private IndentServiceInterface $service;

    public function test_create_draft_assigns_number_and_stores_items(): void
    {
        $indent = $this->service->create($this->payload(), $this->requester);

        $this->assertSame(IndentStatus::Draft, $indent->status);
        $this->assertMatchesRegularExpression('/^IND-\d{8}-\d{4}$/', $indent->number);
        $this->assertCount(2, $indent->items);
        $this->assertSame($this->unit->id, $indent->items->first()->unit_id);
    }

    public function test_indent_numbers_are_unique_in_sequence(): void
    {
        $first = $this->service->create($this->payload(), $this->requester);
        $second = $this->service->create($this->payload(), $this->requester);

        $this->assertNotSame($first->number, $second->number);
        $this->assertStringEndsWith('0002', $second->number);
    }

    public function test_creating_and_approving_an_indent_never_moves_stock(): void
    {
        $before = (string) $this->rice->fresh()->current_stock;
        $indent = $this->service->create($this->payload(), $this->requester);
        $this->service->submit($indent->id, $this->requester);
        $this->service->decide($indent->id, ['decision' => 'approve'], $this->departmentHead);
        $this->service->decide($indent->id, ['decision' => 'approve'], $this->storeManager);

        $this->assertSame($before, (string) $this->rice->fresh()->current_stock);
        $this->assertSame(0, StockMovement::query()->count());
    }

    public function test_submit_requires_items(): void
    {
        $payload = $this->payload();
        $payload['items'] = [];
        // An empty item list is rejected at validation; a draft saved with no lines is refused on submit.
        $indent = $this->service->create($this->payload(), $this->requester);
        $indent->items()->delete();

        $this->expectException(ValidationException::class);
        $this->service->submit($indent->id, $this->requester);
    }

    public function test_only_the_requester_can_submit(): void
    {
        $indent = $this->service->create($this->payload(), $this->requester);

        $this->expectException(AuthorizationException::class);
        $this->service->submit($indent->id, $this->departmentHead);
    }

    public function test_full_two_level_approval_approves_the_indent(): void
    {
        $indent = $this->service->create($this->payload(), $this->requester);
        $indent = $this->service->submit($indent->id, $this->requester);
        $this->assertSame(IndentStatus::PendingApproval, $indent->status);
        $this->assertSame(1, $indent->current_level);

        $indent = $this->service->decide($indent->id, ['decision' => 'approve'], $this->departmentHead);
        $this->assertSame(IndentStatus::PendingApproval, $indent->status);
        $this->assertSame(2, $indent->current_level);

        $indent = $this->service->decide($indent->id, ['decision' => 'approve'], $this->storeManager);
        $this->assertSame(IndentStatus::StoreQueue, $indent->status);
        $this->assertNotNull($indent->decided_at);
        $this->assertCount(2, $indent->approvals);
        $this->assertSame(IndentItemStatus::Approved, $indent->items->first()->status);
    }

    public function test_partial_approval_lowers_quantity_and_next_level_cannot_raise_it(): void
    {
        $indent = $this->service->create($this->payload(), $this->requester);
        $this->service->submit($indent->id, $this->requester);
        $ricePartial = $indent->items->firstWhere('ingredient_id', $this->rice->id);

        $indent = $this->service->decide($indent->id, [
            'decision' => 'approve',
            'lines' => [['id' => $ricePartial->id, 'approved_qty' => '4']],
        ], $this->departmentHead);

        $line = $indent->items->firstWhere('id', $ricePartial->id);
        $this->assertSame(IndentItemStatus::PartiallyApproved, $line->status);
        $this->assertSame('4.000', (string) $line->approved_qty);

        $this->expectException(ValidationException::class);
        $this->service->decide($indent->id, [
            'decision' => 'approve',
            'lines' => [['id' => $ricePartial->id, 'approved_qty' => '6']],
        ], $this->storeManager);
    }

    public function test_quantity_above_requested_is_refused_at_first_level(): void
    {
        $indent = $this->service->create($this->payload(), $this->requester);
        $this->service->submit($indent->id, $this->requester);
        $line = $indent->items->first();

        $this->expectException(ValidationException::class);
        $this->service->decide($indent->id, [
            'decision' => 'approve',
            'lines' => [['id' => $line->id, 'approved_qty' => '999']],
        ], $this->departmentHead);
    }

    public function test_approving_with_every_line_zero_is_refused(): void
    {
        $indent = $this->service->create($this->payload(), $this->requester);
        $this->service->submit($indent->id, $this->requester);

        $this->expectException(ValidationException::class);
        $this->service->decide($indent->id, [
            'decision' => 'approve',
            'lines' => $indent->items->map(fn ($item) => ['id' => $item->id, 'approved_qty' => '0'])->all(),
        ], $this->departmentHead);
    }

    public function test_reject_needs_a_reason_and_is_final(): void
    {
        $indent = $this->service->create($this->payload(), $this->requester);
        $this->service->submit($indent->id, $this->requester);

        try {
            $this->service->decide($indent->id, ['decision' => 'reject'], $this->departmentHead);
            $this->fail('A rejection without a reason must fail.');
        } catch (ValidationException) {
        }

        $indent = $this->service->decide($indent->id, ['decision' => 'reject', 'remarks' => 'Not needed this week'], $this->departmentHead);
        $this->assertSame(IndentStatus::Rejected, $indent->status);

        $this->expectException(ValidationException::class);
        $this->service->submit($indent->id, $this->requester);
    }

    public function test_return_for_clarification_then_resubmit_restarts_at_level_one(): void
    {
        $indent = $this->service->create($this->payload(), $this->requester);
        $this->service->submit($indent->id, $this->requester);
        $this->service->decide($indent->id, ['decision' => 'approve'], $this->departmentHead);

        $indent = $this->service->decide($indent->id, ['decision' => 'return', 'remarks' => 'Specify brand'], $this->storeManager);
        $this->assertSame(IndentStatus::Returned, $indent->status);
        $this->assertSame(1, $indent->current_level);

        $indent = $this->service->update($indent->id, $this->payload(['purpose' => 'Revised purpose']), $this->requester);
        $this->assertSame('Revised purpose', $indent->purpose);

        $indent = $this->service->submit($indent->id, $this->requester);
        $this->assertSame(IndentStatus::PendingApproval, $indent->status);
        $this->assertSame(1, $indent->current_level);
    }

    public function test_approver_without_level_permission_is_refused(): void
    {
        $indent = $this->service->create($this->payload(), $this->requester);
        $this->service->submit($indent->id, $this->requester);

        $this->expectException(AuthorizationException::class);
        $this->service->decide($indent->id, ['decision' => 'approve'], $this->storeManager);
    }

    public function test_store_manager_cannot_approve_level_one(): void
    {
        $indent = $this->service->create($this->payload(), $this->requester);
        $this->service->submit($indent->id, $this->requester);

        $this->expectException(AuthorizationException::class);
        $this->service->decide($indent->id, ['decision' => 'approve'], $this->storeManager);
    }

    public function test_withdraw_stops_further_decisions(): void
    {
        $indent = $this->service->create($this->payload(), $this->requester);
        $this->service->submit($indent->id, $this->requester);
        $indent = $this->service->withdraw($indent->id, $this->requester);
        $this->assertSame(IndentStatus::Withdrawn, $indent->status);

        $this->expectException(ValidationException::class);
        $this->service->decide($indent->id, ['decision' => 'approve'], $this->departmentHead);
    }

    public function test_department_must_belong_to_the_indent_branch(): void
    {
        $this->expectException(ValidationException::class);
        $this->service->create($this->payload(['department_id' => $this->foreignDepartment->id]), $this->requester);
    }

    public function test_cost_centre_must_belong_to_the_chosen_department(): void
    {
        $centre = IndentCostCentre::query()->create([
            'branch_id' => $this->branch->id,
            'department_id' => $this->bakery->id,
            'name' => 'Bakery main',
            'code' => 'BK-MAIN',
            'is_active' => true,
        ]);

        $this->expectException(ValidationException::class);
        $this->service->create($this->payload(['cost_centre_id' => $centre->id]), $this->requester);
    }

    public function test_issue_store_must_be_a_store_location(): void
    {
        $section = StockLocation::query()->create([
            'branch_id' => $this->branch->id,
            'type' => 'section',
            'department_id' => $this->kitchen->id,
            'name' => 'Kitchen section',
            'code' => 'K-SEC',
            'is_active' => true,
        ]);

        $this->expectException(ValidationException::class);
        $this->service->create($this->payload(['issue_store_id' => $section->id]), $this->requester);
    }

    public function test_item_from_another_branch_is_refused(): void
    {
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $this->service->create($this->payload([
            'items' => [['ingredient_id' => $this->foreignIngredient->id, 'requested_qty' => '1']],
        ]), $this->requester);
    }

    public function test_edit_is_refused_once_submitted(): void
    {
        $indent = $this->service->create($this->payload(), $this->requester);
        $this->service->submit($indent->id, $this->requester);

        $this->expectException(ValidationException::class);
        $this->service->update($indent->id, $this->payload(), $this->requester);
    }

    public function test_unassigned_user_gets_branch_choices_and_no_data_until_a_branch_is_chosen(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        // A creation hook assigns a branch; clear it directly so the user is genuinely unassigned.
        User::query()->whereKey($admin->id)->update(['branch_id' => null]);
        $admin = $admin->fresh();
        $this->assertNull($admin->branch_id, 'user is still assigned to a branch');
        foreach (['admin.indents.create', 'admin.indent_masters.index'] as $name) {
            Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => 'api']);
        }
        $admin->givePermissionTo(['admin.indents.create', 'admin.indent_masters.index']);
        $this->actingAs($admin, 'api');

        $meta = $this->getJson('/api/v1/indents/form/meta')->assertOk()->json('body');
        $this->assertTrue($meta['requires_branch']);
        $this->assertNotEmpty($meta['branches']);
        $this->assertSame([], $meta['departments']);

        $this->assertSame([], $this->getJson('/api/v1/indent-masters/departments')->assertOk()->json('body'));

        $chosen = $this->getJson('/api/v1/indents/form/meta?branch_id='.$this->branch->id)->assertOk()->json('body');
        $this->assertFalse($chosen['requires_branch']);
        $this->assertCount(2, $chosen['departments']);

        $masters = $this->getJson('/api/v1/indent-masters/departments?branch_id='.$this->branch->id)->assertOk()->json('body');
        $this->assertCount(2, $masters);
    }

    public function test_approval_chain_comes_from_settings(): void
    {
        setting([ApprovalChain::SETTING_KEY => [['name' => 'Store only', 'permission' => 'admin.indent_approval_store.approve']]]);
        app()->forgetInstance('setting');

        $indent = $this->service->create($this->payload(), $this->requester);
        $this->service->submit($indent->id, $this->requester);
        $indent = $this->service->decide($indent->id, ['decision' => 'approve'], $this->storeManager);

        $this->assertSame(IndentStatus::StoreQueue, $indent->status);
    }

    public function test_chain_validation_refuses_unknown_and_repeated_permissions(): void
    {
        $this->expectException(ValidationException::class);
        ApprovalChain::validate([
            ['name' => 'A', 'permission' => 'admin.indent_approval_store.approve'],
            ['name' => 'B', 'permission' => 'admin.indent_approval_store.approve'],
        ]);
    }

    public function test_chain_validation_refuses_permissions_outside_the_catalog(): void
    {
        $this->expectException(ValidationException::class);
        ApprovalChain::validate([['name' => 'A', 'permission' => 'admin.settings.edit']]);
    }

    public function test_template_saves_lines_and_lists_by_department(): void
    {
        $service = app(\Modules\Indent\Services\IndentTemplate\IndentTemplateService::class);

        $kitchen = $service->store($this->branch->id, [
            'department_id' => $this->kitchen->id,
            'name' => 'Daily rice prep',
            'items' => [
                ['ingredient_id' => $this->rice->id, 'default_qty' => '10'],
                ['ingredient_id' => $this->dal->id, 'default_qty' => '2.5', 'remarks' => 'Soaked'],
            ],
        ], $this->requester->id);

        $service->store($this->branch->id, [
            'department_id' => $this->bakery->id,
            'name' => 'Bakery basics',
            'items' => [['ingredient_id' => $this->dal->id, 'default_qty' => '1']],
        ], $this->requester->id);

        $this->assertCount(2, $kitchen->items);
        $this->assertEqualsWithDelta(10.0, (float) $kitchen->items->firstWhere('ingredient_id', $this->rice->id)->default_qty, 0.0001);
        $this->assertCount(1, $service->list($this->branch->id, $this->kitchen->id));
        $this->assertCount(2, $service->list($this->branch->id));
    }

    public function test_template_refuses_duplicate_items_zero_quantity_and_foreign_departments(): void
    {
        $service = app(\Modules\Indent\Services\IndentTemplate\IndentTemplateService::class);

        try {
            $service->store($this->branch->id, [
                'department_id' => $this->kitchen->id,
                'name' => 'Twice',
                'items' => [
                    ['ingredient_id' => $this->rice->id, 'default_qty' => '1'],
                    ['ingredient_id' => $this->rice->id, 'default_qty' => '2'],
                ],
            ], $this->requester->id);
            $this->fail('A duplicate item must be refused.');
        } catch (ValidationException) {
        }

        try {
            $service->store($this->branch->id, [
                'department_id' => $this->kitchen->id,
                'name' => 'Zero',
                'items' => [['ingredient_id' => $this->rice->id, 'default_qty' => '0']],
            ], $this->requester->id);
            $this->fail('A zero quantity must be refused.');
        } catch (ValidationException) {
        }

        $this->expectException(ValidationException::class);
        $service->store($this->branch->id, [
            'department_id' => $this->foreignDepartment->id,
            'name' => 'Other branch',
            'items' => [['ingredient_id' => $this->rice->id, 'default_qty' => '1']],
        ], $this->requester->id);
    }

    public function test_attached_supervisor_approves_department_level_without_permission(): void
    {
        $supervisor = $this->userWith($this->branch, []);
        $this->attachMember($supervisor, $this->kitchen, 'supervisor');

        $indent = $this->service->create($this->payload(), $this->requester);
        $indent = $this->service->submit($indent->id, $this->requester);

        $indent = $this->service->decide($indent->id, ['decision' => 'approve'], $supervisor);
        $this->assertSame(2, $indent->current_level);
        $this->assertSame(IndentStatus::PendingApproval, $indent->status);
    }

    public function test_member_of_another_department_cannot_approve(): void
    {
        $bakerySupervisor = $this->userWith($this->branch, []);
        $this->attachMember($bakerySupervisor, $this->bakery, 'manager');

        $indent = $this->service->create($this->payload(), $this->requester);
        $indent = $this->service->submit($indent->id, $this->requester);

        $this->expectException(AuthorizationException::class);
        $this->service->decide($indent->id, ['decision' => 'approve'], $bakerySupervisor);
    }

    public function test_membership_does_not_open_the_store_level(): void
    {
        $supervisor = $this->userWith($this->branch, []);
        $this->attachMember($supervisor, $this->kitchen, 'manager');

        $indent = $this->service->create($this->payload(), $this->requester);
        $indent = $this->service->submit($indent->id, $this->requester);
        $this->service->decide($indent->id, ['decision' => 'approve'], $this->departmentHead);

        $this->expectException(AuthorizationException::class);
        $this->service->decide($indent->id, ['decision' => 'approve'], $supervisor);
    }

    public function test_approve_flag_matches_membership_for_the_department_level(): void
    {
        $supervisor = $this->userWith($this->branch, []);
        $this->attachMember($supervisor, $this->kitchen, 'supervisor');

        $indent = $this->service->create($this->payload(), $this->requester);
        $indent = $this->service->submit($indent->id, $this->requester);

        $request = \Illuminate\Http\Request::create('/', 'GET');
        $request->setUserResolver(fn () => $supervisor);
        $flag = fn (User $user) => (new \Modules\Indent\Transformers\Api\V1\IndentResource($indent->fresh()->load('items')))
            ->toArray(tap(\Illuminate\Http\Request::create('/', 'GET'), fn ($r) => $r->setUserResolver(fn () => $user)))['can']['approve'];

        $this->assertTrue($flag($supervisor));
        $this->assertFalse($flag($this->requester));
    }

    public function test_supervisor_flow_index_then_open_then_approve_over_http(): void
    {
        $supervisor = $this->userWith($this->branch, ['admin.indents.index', 'admin.indents.show']);
        $this->attachMember($supervisor, $this->kitchen, 'supervisor');

        $indent = $this->service->create($this->payload(), $this->requester);
        $indent = $this->service->submit($indent->id, $this->requester);

        // 1. The index lists the pending indent for the supervisor.
        $this->actingAs($supervisor, 'api');
        $this->getJson('/api/v1/indents')
            ->assertOk()
            ->assertJsonFragment(['number' => $indent->number]);

        // 2. Opening it shows the approve action.
        $this->getJson('/api/v1/indents/'.$indent->id)
            ->assertOk()
            ->assertJsonPath('body.can.approve', true);

        // 3. Approving at the department level moves it to the next level.
        $lines = $indent->items->map(fn ($item) => ['id' => $item->id, 'approved_qty' => (string) $item->requested_qty])->values()->all();
        $this->postJson('/api/v1/indents/'.$indent->id.'/decision', ['decision' => 'approve', 'lines' => $lines])
            ->assertOk();

        $this->assertSame(2, $indent->fresh()->current_level);
        $this->assertSame(IndentStatus::PendingApproval, $indent->fresh()->status);
    }

    public function test_department_template_saves_over_http(): void
    {
        $manager = $this->userWith($this->branch, ['admin.indent_templates.create', 'admin.indent_templates.index']);

        $response = $this->postJson('/api/v1/indent-templates', [
            'branch_id' => $this->branch->id,
            'department_id' => $this->kitchen->id,
            'name' => 'Dosa',
            'is_active' => true,
            'items' => [
                ['ingredient_id' => $this->rice->id, 'unit_id' => $this->unit->id, 'default_qty' => '20', 'remarks' => null],
                ['ingredient_id' => $this->dal->id, 'unit_id' => $this->unit->id, 'default_qty' => '10', 'remarks' => 'Soaked'],
            ],
        ]);

        $response->assertSuccessful();
        $this->assertDatabaseHas('indent_templates', ['name' => 'Dosa', 'department_id' => $this->kitchen->id]);
        $this->assertSame(2, \Illuminate\Support\Facades\DB::table('indent_template_items')->count());
    }

    private function attachMember(User $user, IndentDepartment $department, string $role): void
    {
        \Modules\Indent\Models\IndentDepartmentMember::query()->create([
            'branch_id' => $this->branch->id,
            'department_id' => $department->id,
            'user_id' => $user->id,
            'role' => $role,
            'created_by' => $this->departmentHead->id,
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::factory()->create(['currency' => 'JOD']);
        $this->otherBranch = Branch::factory()->create(['currency' => 'JOD']);
        $this->kitchen = $this->department($this->branch, 'KIT', 'Main kitchen');
        $this->bakery = $this->department($this->branch, 'BKY', 'Bakery');

        $this->unit = Unit::query()->create([
            'name' => ['en' => 'Kilogram'],
            'symbol' => ['en' => 'kg'],
            'type' => 'mass',
        ]);

        $this->rice = $this->ingredient('Rice', $this->branch, 20);
        $this->dal = $this->ingredient('Urad dal', $this->branch, 8);
        // Created before any user is acting, so the branch hook cannot reassign them.
        $this->foreignDepartment = $this->department($this->otherBranch, 'OTH', 'Other branch');
        $this->foreignIngredient = $this->ingredient('Foreign item', $this->otherBranch, 5);

        $this->requester = $this->userWith($this->branch, []);
        $this->departmentHead = $this->userWith($this->branch, ['admin.indent_approval_department.approve']);
        $this->storeManager = $this->userWith($this->branch, ['admin.indent_approval_store.approve']);

        $this->service = app(IndentServiceInterface::class);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_replace([
            'branch_id' => $this->branch->id,
            'department_id' => $this->kitchen->id,
            'priority' => 'normal',
            'required_at' => now()->addDay()->toDateTimeString(),
            'purpose' => 'Weekend prep',
            'items' => [
                ['ingredient_id' => $this->rice->id, 'requested_qty' => '10'],
                ['ingredient_id' => $this->dal->id, 'requested_qty' => '5', 'remarks' => 'Soaked overnight'],
            ],
        ], $overrides);
    }

    private function department(Branch $branch, string $code, string $name): IndentDepartment
    {
        return IndentDepartment::query()->create([
            'branch_id' => $branch->id,
            'name' => $name,
            'code' => $code,
            'is_active' => true,
        ]);
    }

    private function ingredient(string $name, Branch $branch, float $stock): Ingredient
    {
        return Ingredient::query()->create([
            'name' => ['en' => $name],
            'branch_id' => $branch->id,
            'unit_id' => $this->unit->id,
            'cost_per_unit' => 2,
            'alert_quantity' => 0,
            'current_stock' => $stock,
            'is_returnable' => false,
        ]);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function userWith(Branch $branch, array $permissions): User
    {
        $user = User::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);

        foreach ($permissions as $permission) {
            Permission::query()->firstOrCreate(['name' => $permission, 'guard_name' => 'api']);
        }

        if ($permissions !== []) {
            $user->givePermissionTo($permissions);
        }

        $this->actingAs($user, 'api');

        return $user;
    }
}
