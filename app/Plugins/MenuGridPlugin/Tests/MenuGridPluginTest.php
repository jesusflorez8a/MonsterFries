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

        $lines = MenuGridPlugin::summarizeCart($cart);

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

        $lines = MenuGridPlugin::summarizeCart($cart, [50, 51], [3]);

        $this->assertSame(['Chori', 'Coca Cola', 'Criolla'], array_column($lines, 'name'));
        $this->assertSame('2.000', $lines[0]['quantity']);
        $this->assertSame(['Criolla', 'Francesa'], array_column($lines[0]['options'], 'name'));
        $this->assertSame('1.000', $lines[0]['options'][0]['quantity']);
        $this->assertSame([], $lines[1]['options']);
    }
}
