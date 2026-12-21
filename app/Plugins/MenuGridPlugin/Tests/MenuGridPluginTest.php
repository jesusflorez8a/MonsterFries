<?php

namespace App\Plugins\MenuGridPlugin\Tests;

use App\Plugins\MenuGridPlugin\MenuGridPlugin;
use CodeIgniter\Test\CIUnitTestCase;

class MenuGridPluginTest extends CIUnitTestCase
{
    private function item(int $id, string $name, string $category, int $itemType = ITEM, ?string $picture = null): array
    {
        return [
            'item_id'      => (string) $id,
            'name'         => $name,
            'category'     => $category,
            'unit_price'   => '1000.00',
            'item_type'    => (string) $itemType,
            'pic_filename' => $picture,
        ];
    }

    public function testIngredientUsage_AcceptsRecipesTimesQuantityByLocation(): void
    {
        $lines = [
            ['item_id' => '10', 'quantity_purchased' => '2.000', 'item_location' => '1'],
            ['item_id' => '11', 'quantity_purchased' => '1.000', 'item_location' => '1'],
            ['item_id' => '10', 'quantity_purchased' => '1.000', 'item_location' => '2'],
        ];
        $recipes = [
            10 => [['item_id' => '50', 'quantity' => '1.000'], ['item_id' => '51', 'quantity' => '0.500']],
            11 => [['item_id' => '50', 'quantity' => '3.000']],
        ];

        $this->assertSame([
            ['item_id' => 50, 'location_id' => 1, 'quantity' => 5.0],
            ['item_id' => 51, 'location_id' => 1, 'quantity' => 1.0],
            ['item_id' => 50, 'location_id' => 2, 'quantity' => 1.0],
            ['item_id' => 51, 'location_id' => 2, 'quantity' => 0.5],
        ], MenuGridPlugin::ingredientUsage($lines, $recipes));
    }

    public function testIngredientUsage_RejectsItemsWithoutRecipe(): void
    {
        $lines = [['item_id' => '12', 'quantity_purchased' => '1.000', 'item_location' => '1']];

        $this->assertSame([], MenuGridPlugin::ingredientUsage($lines, [10 => [['item_id' => '50', 'quantity' => '1.000']]]));
    }

    public function testRecipeCosts_AcceptsComponentCostsTimesQuantity(): void
    {
        $costs = MenuGridPlugin::recipeCosts(
            [
                7 => [['item_id' => 1, 'quantity' => '1.000'], ['item_id' => 2, 'quantity' => '2.000']],
                8 => [],
            ],
            [1 => 2000.0, 2 => 500.0]
        );

        $this->assertSame([7 => 3000.0, 8 => 0.0], $costs);
    }

    public function testGroupStockItems_AcceptsOnlyStockedItemsWithCostAndSupplier(): void
    {
        $items = [
            ['item_id' => 2, 'name' => 'Tocineta', 'category' => 'Porciones', 'cost_price' => '2400.00', 'supplier_id' => '7', 'item_type' => ITEM, 'stock_type' => HAS_STOCK],
            ['item_id' => 1, 'name' => 'Salchicha', 'category' => 'Porciones', 'cost_price' => '2000.00', 'supplier_id' => null, 'item_type' => ITEM, 'stock_type' => HAS_STOCK],
            ['item_id' => 3, 'name' => 'COSTIMONSTER', 'category' => 'Salchipapas', 'cost_price' => '0.00', 'supplier_id' => null, 'item_type' => ITEM, 'stock_type' => HAS_NO_STOCK],
            ['item_id' => 4, 'name' => 'Temporal', 'category' => 'Porciones', 'cost_price' => '1.00', 'supplier_id' => null, 'item_type' => ITEM_TEMP, 'stock_type' => HAS_STOCK],
        ];

        $this->assertSame([
            'Porciones' => [
                ['id' => 1, 'name' => 'Salchicha', 'cost' => '2000.00', 'supplierId' => 0],
                ['id' => 2, 'name' => 'Tocineta', 'cost' => '2400.00', 'supplierId' => 7],
            ],
        ], MenuGridPlugin::groupStockItems($items));
    }

    public function testGroupItems_KeepsCreationOrderOfCategoriesAndItems(): void
    {
        $items = [
            $this->item(3, 'Soda', 'Bebidas'),
            $this->item(2, 'Chori', 'Salchipapas'),
            $this->item(1, 'Chili', 'Salchipapas'),
        ];

        $grouped = MenuGridPlugin::groupItems($items, fn (string $picture): ?string => null);

        $this->assertSame(['Salchipapas', 'Bebidas'], array_keys($grouped));
        $this->assertSame(['Chili', 'Chori'], array_column($grouped['Salchipapas'], 'name'));
    }

    public function testGroupItems_RejectsTemporaryItems(): void
    {
        $items = [
            $this->item(1, 'Chili', 'Salchipapas'),
            $this->item(2, 'Temporary', 'Salchipapas', ITEM_TEMP),
        ];

        $grouped = MenuGridPlugin::groupItems($items, fn (string $picture): ?string => null);

        $this->assertSame(['Chili'], array_column($grouped['Salchipapas'], 'name'));
    }

    public function testGroupItems_AcceptsPictureResolver(): void
    {
        $items = [
            $this->item(1, 'Chili', 'Salchipapas', ITEM, 'chili.jpg'),
            $this->item(2, 'Soda', 'Bebidas'),
        ];

        $grouped = MenuGridPlugin::groupItems(
            $items,
            fn (string $picture): ?string => $picture === '' ? null : "pictures/{$picture}"
        );

        $this->assertSame('pictures/chili.jpg', $grouped['Salchipapas'][0]['picture']);
        $this->assertNull($grouped['Bebidas'][0]['picture']);
        $this->assertSame(1, $grouped['Salchipapas'][0]['id']);
    }

    public function testSplitChoice_AcceptsTriggersByCategoryAndName(): void
    {
        $grouped = MenuGridPlugin::groupItems([
            $this->item(1, 'Chili', 'Salchipapas'),
            $this->item(2, 'Base de papa', 'Ármala'),
            $this->item(3, 'Salchicha', 'Ármala'),
            $this->item(4, 'Criolla', 'Base'),
            $this->item(5, 'Francesa', 'Base'),
        ], fn (string $picture): ?string => null);

        $choice = MenuGridPlugin::splitChoice($grouped, 'Base', ['Salchipapas', 'Base de papa']);

        $this->assertSame(['Salchipapas', 'Ármala'], array_keys($choice['categories']));
        $this->assertSame(['Criolla', 'Francesa'], array_column($choice['options'], 'name'));
        $this->assertSame([1, 2], $choice['choiceItemIds']);
    }

    public function testSplitChoice_RejectsMissingChoiceCategory(): void
    {
        $grouped = MenuGridPlugin::groupItems([$this->item(1, 'Chili', 'Salchipapas')], fn (string $picture): ?string => null);

        $choice = MenuGridPlugin::splitChoice($grouped, 'Base', ['Salchipapas']);

        $this->assertSame($grouped, $choice['categories']);
        $this->assertSame([], $choice['options']);
        $this->assertSame([], $choice['choiceItemIds']);
    }

    public function testSummarizeCart_AcceptsSeparateLinesOfTheSameItem(): void
    {
        $cart = [
            1 => ['line' => 1, 'item_id' => 7, 'name' => 'Chili', 'quantity' => '1', 'discounted_total' => '32900'],
            2 => ['line' => 2, 'item_id' => 9, 'name' => 'Coca Cola', 'quantity' => '2', 'discounted_total' => '10000'],
            3 => ['line' => 3, 'item_id' => 7, 'name' => 'Chili', 'quantity' => '1', 'discounted_total' => '32900'],
        ];

        $lines = MenuGridPlugin::summarizeCart(MenuGridPlugin::groupCart($cart, [], []));

        $this->assertSame(['Chili', 'Coca Cola'], array_column($lines, 'name'));
        $this->assertSame('2.000', $lines[0]['quantity']);
        $this->assertSame('65800.00', $lines[0]['total']);
    }

    public function testSummarizeCart_AcceptsOptionsUnderTheDishThatAsksForThem(): void
    {
        $cart = [
            5 => ['line' => 5, 'item_id' => 3, 'name' => 'Chori', 'quantity' => '1', 'discounted_total' => '25900'],
            1 => ['line' => 1, 'item_id' => 3, 'name' => 'Chori', 'quantity' => '1', 'discounted_total' => '25900'],
            2 => ['line' => 2, 'item_id' => 50, 'name' => 'Criolla', 'quantity' => '1', 'discounted_total' => '0'],
            6 => ['line' => 6, 'item_id' => 51, 'name' => 'Francesa', 'quantity' => '1', 'discounted_total' => '0'],
            3 => ['line' => 3, 'item_id' => 9, 'name' => 'Coca Cola', 'quantity' => '1', 'discounted_total' => '5000'],
            4 => ['line' => 4, 'item_id' => 50, 'name' => 'Criolla', 'quantity' => '1', 'discounted_total' => '0'],
        ];

        $lines = MenuGridPlugin::summarizeCart(MenuGridPlugin::groupCart($cart, [50, 51], [3]));

        $this->assertSame(['Chori', 'Coca Cola', 'Criolla'], array_column($lines, 'name'));
        $this->assertSame('2.000', $lines[0]['quantity']);
        $this->assertSame(['Criolla', 'Francesa'], array_column($lines[0]['options'], 'name'));
        $this->assertSame('1.000', $lines[0]['options'][0]['quantity']);
        $this->assertSame([], $lines[1]['options']);
    }

    public function testGroupCart_AcceptsToppingsUnderTheLatestBuild(): void
    {
        $cart = [];
        foreach ([[20, 10000], [50, 0], [21, 5000], [9, 5000], [22, 3000], [20, 10000], [51, 0], [21, 5000]] as $index => [$itemId, $total]) {
            $cart[] = ['line' => $index + 1, 'item_id' => $itemId, 'name' => 'Item ' . $itemId, 'quantity' => '1', 'discounted_total' => (string) $total];
        }

        $groups = MenuGridPlugin::groupCart($cart, [50, 51], [20], [20, 21, 22]);

        $this->assertSame([1, null, 2], array_column($groups, 'build'));
        $this->assertSame([1, 2, 3, 5], array_column($groups[0]['items'], 'line'));
        $this->assertSame([6, 7, 8], array_column($groups[2]['items'], 'line'));

        $rows = MenuGridPlugin::cartRowGroups($groups);
        $this->assertSame(['head' => 1, 'option' => 2, 'optionName' => 'Item 50', 'members' => [3, 5], 'build' => 1], $rows[0]);
        $this->assertCount(2, $rows);

        $lines = MenuGridPlugin::summarizeCart($groups);
        $this->assertSame([1, null, 2], array_column($lines, 'build'));
        $this->assertSame('18000.00', $lines[0]['total']);
        $this->assertSame(['Item 20', 'Item 50', 'Item 21', 'Item 22'], array_column($lines[0]['options'], 'name'));
    }

    public function testGroupCart_RejectsToppingsWithoutABuild(): void
    {
        $cart = [
            ['line' => 1, 'item_id' => 21, 'name' => 'Tocineta', 'quantity' => '1', 'discounted_total' => '5000'],
            ['line' => 2, 'item_id' => 50, 'name' => 'Criolla', 'quantity' => '1', 'discounted_total' => '0'],
        ];

        $groups = MenuGridPlugin::groupCart($cart, [50, 51], [20], [20, 21]);

        $this->assertCount(2, $groups);
        $this->assertSame([], MenuGridPlugin::cartRowGroups($groups));
    }
}
