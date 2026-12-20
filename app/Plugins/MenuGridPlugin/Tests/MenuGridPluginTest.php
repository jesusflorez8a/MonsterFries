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
}
