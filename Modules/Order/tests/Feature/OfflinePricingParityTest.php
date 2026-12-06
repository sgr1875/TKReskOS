<?php

namespace Modules\Order\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Branch\Models\Branch;
use Modules\Menu\Models\Menu;
use Modules\Option\Enums\OptionType;
use Modules\Option\Models\Option;
use Modules\Option\Models\OptionValue;
use Modules\Order\Enums\OrderType;
use Modules\Order\Facades\Pricing;
use Modules\Order\Services\Checkout\CheckoutPricing;
use Modules\Product\Models\Product;
use Modules\Support\Enums\PriceType;
use Modules\Tax\Enums\TaxType;
use Modules\Tax\Models\Tax;
use Tests\TestCase;

/**
 * Runs the shared offline POS pricing cases through the real server pricing engine.
 * The same fixture is checked by the browser mirror (offlinePricing.parity.test.ts).
 */
class OfflinePricingParityTest extends TestCase
{
    use RefreshDatabase;

    public function test_server_pricing_matches_the_shared_offline_fixture(): void
    {
        $fixture = json_decode(
            file_get_contents(base_path('Modules/Pos/resources/assets/js/services/offlinePricing.fixture.json')),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        foreach ($fixture['cases'] as $case) {
            $this->assertCaseMatches($case, $fixture['currency']);
        }
    }

    private function assertCaseMatches(array $case, string $currency): void
    {
        // Global taxes apply to every branch, so earlier cases must not leak into later ones.
        DB::table('product_taxes')->delete();
        DB::table('taxes')->delete();

        $branch = Branch::factory()->create([
            'currency' => $currency,
            'order_types' => [OrderType::DineIn->value, OrderType::Takeaway->value],
        ]);
        $menu = Menu::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);

        foreach ($case['globalTaxes'] as $rule) {
            $this->createTax($rule, true, null);
        }

        $products = [];
        foreach ($case['items'] as $index => $line) {
            $product = Product::factory()->create([
                'menu_id' => $menu->id,
                'name' => ['en' => "Case item $index"],
                'price' => $line['price'],
                'special_price' => null,
                'packing_charge' => $line['packingCharge'],
                'is_active' => true,
            ]);
            foreach ($line['productTaxes'] as $rule) {
                $product->taxes()->attach($this->createTax($rule, false, $branch->id));
            }
            $selections = [];
            foreach ($line['options'] as $optionRule) {
                $option = Option::factory()->create([
                    'name' => ['en' => "Option $index"],
                    'type' => OptionType::Select,
                    'is_required' => false,
                    'branch_id' => $branch->id,
                ]);
                $value = OptionValue::factory()->create([
                    'option_id' => $option->id,
                    'branch_id' => $branch->id,
                    'label' => ['en' => 'Value'],
                    'price' => $optionRule['price'],
                    'price_type' => PriceType::from($optionRule['priceType']),
                ]);
                $product->options()->attach($option);
                $selections[$option->id] = $value->id;
            }
            $products[] = [$product, $line['qty'], $selections];
        }

        // The settings repository keeps the values loaded at boot, so write them and reload the repository.
        setting(['packing_enabled' => $case['packingEnabled'] ?? true]);
        setting(['takeaway_packing_flat' => $case['takeawayPackingFlat'] ?? 0]);
        app()->forgetInstance('setting');

        // The same entry point a checkout uses, so takeaway packing is added exactly as it is on the server.
        $items = [];
        foreach ($products as $index => [$product, $qty, $selections]) {
            $items[] = [
                'line_id' => "line-$index",
                'product_id' => $product->id,
                'qty' => $qty,
                'options' => $selections,
            ];
        }
        $pricing = app(CheckoutPricing::class)->calculate([
            'branch_id' => $branch->id,
            'menu_id' => $menu->id,
            'type' => $case['orderType'],
            'items' => $items,
        ]);

        $expected = $case['expected'];
        $message = $case['name'];
        $this->assertEqualsWithDelta($expected['subTotal'], $pricing->subTotal()->amount(), 0.0001, "$message: subTotal");
        $this->assertEqualsWithDelta(
            $expected['productTaxes'],
            $pricing->items()->sum(fn ($item) => $item->taxTotal()->amount()),
            0.0001,
            "$message: productTaxes"
        );
        $this->assertEqualsWithDelta($expected['globalTaxTotal'], $pricing->tax()->amount(), 0.0001, "$message: globalTaxTotal");
        $this->assertEqualsWithDelta($expected['charges'], $pricing->chargesTotal()->amount(), 0.0001, "$message: charges");
        $this->assertEqualsWithDelta($expected['total'], $pricing->total()->amount(), 0.0001, "$message: total");
    }

    private function createTax(array $rule, bool $global, ?int $branchId): Tax
    {
        return Tax::query()->create([
            'name' => ['en' => $rule['name'] ?? "Tax {$rule['rate']}"],
            'code' => 'PARITY_'.uniqid(),
            'rate' => $rule['rate'],
            'type' => TaxType::from($rule['type']),
            'compound' => $rule['compound'],
            'is_global' => $global,
            'branch_id' => $branchId,
            'order_types' => $rule['orderTypes'],
            'is_active' => true,
        ]);
    }
}
