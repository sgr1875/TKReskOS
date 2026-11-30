<?php

namespace Modules\Order\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Modules\Branch\Models\Branch;
use Modules\Order\Enums\OrderStatus;
use Modules\Order\Enums\OrderType;
use Tests\NotificationWorkflowTestCase;

class TokenBoardTest extends NotificationWorkflowTestCase
{
    public function test_public_board_lists_active_tokens_with_vip_first_and_no_customer_data(): void
    {
        $branch = Branch::factory()->create(['currency' => 'JOD']);
        $regular = $this->createOrder($branch, ['status' => OrderStatus::Preparing, 'type' => OrderType::Takeaway, 'total' => 50.0]);
        $vip = $this->createOrder($branch, ['status' => OrderStatus::Ready, 'type' => OrderType::Takeaway, 'total' => 50.0]);
        $served = $this->createOrder($branch, ['status' => OrderStatus::Served, 'type' => OrderType::Takeaway, 'total' => 50.0]);
        DB::table('orders')->where('id', $vip->id)->update(['is_vip' => true]);

        $response = $this->getJson('/api/v1/public/tokens/'.$branch->id)->assertOk();

        $tokens = $response->json('body.tokens');
        $this->assertSame([$vip->order_number, $regular->order_number], array_column($tokens, 'token'));
        $this->assertSame(['ready', 'preparing'], array_column($tokens, 'status'));
        $this->assertTrue($tokens[0]['is_vip']);
        $this->assertFalse($tokens[1]['is_vip']);
        $this->assertNotContains($served->order_number, array_column($tokens, 'token'));
        $this->assertArrayNotHasKey('total', $tokens[0]);
        $this->assertArrayNotHasKey('customer', $tokens[0]);
    }

    public function test_unknown_branch_returns_not_found(): void
    {
        $this->getJson('/api/v1/public/tokens/999999')->assertStatus(404);
    }
}
