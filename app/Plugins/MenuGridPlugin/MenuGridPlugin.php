<?php

namespace App\Plugins\MenuGridPlugin;

use App\Libraries\Plugins\BasePlugin;
use App\Models\Item;
use CodeIgniter\Events\Events;

/**
 * Shows the catalog as a grid of tappable product tiles, grouped by category, above the
 * sales register cart so items can be added with one tap instead of searching.
 */
class MenuGridPlugin extends BasePlugin
{
    private const PICTURE_DIRECTORY = 'uploads/item_pics/';

    public function getPluginId(): string
    {
        return 'menu_grid';
    }

    public function getPluginName(): string
    {
        return lang('MenuGridPlugin.name');
    }

    public function getPluginDescription(): string
    {
        return lang('MenuGridPlugin.description');
    }

    public function getVersion(): string
    {
        return '1.0.0';
    }

    public function registerEvents(): void
    {
        Events::on('view:sales_register_item_picker', $this->renderPicker(...));
    }

    public function getConfigView(): ?string
    {
        return null;
    }

    public function renderPicker(array $data = []): void
    {
        $items = model(Item::class)->get_all()->getResultArray();

        echo $this->renderView('picker', ['categories' => self::groupItems($items, $this->pictureUrl(...))]);
    }

    /**
     * Groups sellable items by category, keeping categories and items in the order they were
     * created, so the grid follows the order the catalog was entered in.
     *
     * @return array<string, list<array{id: int, name: string, price: string, picture: ?string}>>
     */
    public static function groupItems(array $items, callable $pictureUrl): array
    {
        $items = array_filter($items, fn (array $item): bool => (int) $item['item_type'] !== ITEM_TEMP);
        usort($items, fn (array $a, array $b): int => (int) $a['item_id'] <=> (int) $b['item_id']);

        $categories = [];
        foreach ($items as $item) {
            $categories[$item['category']][] = [
                'id'      => (int) $item['item_id'],
                'name'    => $item['name'],
                'price'   => (string) $item['unit_price'],
                'picture' => $pictureUrl((string) ($item['pic_filename'] ?? '')),
            ];
        }

        return $categories;
    }

    private function pictureUrl(string $picFilename): ?string
    {
        $picFilename = basename($picFilename);
        if ($picFilename === '') {
            return null;
        }

        if (is_file(FCPATH . self::PICTURE_DIRECTORY . $picFilename)) {
            return base_url(self::PICTURE_DIRECTORY . rawurlencode($picFilename));
        }

        // Pictures saved by older versions are stored without their extension.
        $matches = glob(FCPATH . self::PICTURE_DIRECTORY . str_replace(['*', '?', '[', ']'], '', $picFilename) . '.*');
        if (!empty($matches)) {
            return base_url(self::PICTURE_DIRECTORY . rawurlencode(basename($matches[0])));
        }

        return null;
    }
}
