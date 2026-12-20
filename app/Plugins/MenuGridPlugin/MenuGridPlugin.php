<?php

namespace App\Plugins\MenuGridPlugin;

use App\Libraries\Plugins\BasePlugin;
use App\Models\Dinner_table;
use App\Models\Employee;
use App\Models\Item;
use App\Models\Sale;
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
        return '1.1.0';
    }

    public function registerEvents(): void
    {
        Events::on('view:sales_register_item_picker', $this->renderPicker(...));
        Events::on('view:sales_register_summary', $this->renderSummary(...));
    }

    public function getConfigView(): ?string
    {
        return null;
    }

    public function renderPicker(array $data = []): void
    {
        $items = model(Item::class)->get_all()->getResultArray();
        $categories = self::groupItems($items, $this->pictureUrl(...));

        $triggers = json_decode((string) $this->getSetting('choice_triggers', '[]'), true);
        $choice = self::splitChoice($categories, (string) $this->getSetting('choice_category', ''), is_array($triggers) ? $triggers : []);

        $choice['openOrders'] = empty($data['cart']) ? $this->openOrders() : [];

        echo $this->renderView('picker', $choice);
    }

    /**
     * Suspended orders the logged-in employee may reopen: all of them for those who see sales
     * reports, otherwise only the ones they took. Shown only while the cart is empty, so reopening
     * a table never drops an order being taken.
     *
     * @return list<array{saleId: int, table: string, employee: string}>
     */
    private function openOrders(): array
    {
        $employee = model(Employee::class);
        $personId = (int) session('person_id');
        $seesAll = $employee->has_grant('reports_sales', $personId);
        $dinnerTable = model(Dinner_table::class);

        $orders = [];
        foreach (model(Sale::class)->get_all_suspended(NEW_ENTRY) as $sale) {
            if (!$seesAll && (int) $sale['employee_id'] !== $personId) {
                continue;
            }

            $info = $employee->getInfo((int) $sale['employee_id']);
            $orders[] = [
                'saleId'   => (int) $sale['sale_id'],
                'table'    => $sale['dinner_table_id'] === null ? '' : $dinnerTable->get_name((string) $sale['dinner_table_id']),
                'employee' => trim($info->first_name . ' ' . $info->last_name),
            ];
        }

        return $orders;
    }

    public function renderSummary(array $data = []): void
    {
        echo $this->renderView('summary', ['lines' => self::summarizeCart($data['cart'] ?? [])]);
    }

    /**
     * Adds up the cart lines of the same item, so an order taken one line per unit still reads as
     * "2 × CHILIMONSTER" next to the totals.
     *
     * @return list<array{name: string, quantity: string, total: string}>
     */
    public static function summarizeCart(array $cart): array
    {
        $lines = [];
        foreach ($cart as $item) {
            $key = (string) $item['item_id'];
            $lines[$key] ??= ['name' => (string) $item['name'], 'quantity' => '0', 'total' => '0'];
            $lines[$key]['quantity'] = bcadd($lines[$key]['quantity'], (string) $item['quantity'], 3);
            $lines[$key]['total'] = bcadd($lines[$key]['total'], (string) $item['discounted_total'], 2);
        }

        return array_values($lines);
    }

    /**
     * Moves the items of the choice category out of the grid: they are offered as options in a
     * prompt when a trigger item is tapped (an item whose category or name is in $triggers), so a
     * required pick such as a side or base is never forgotten.
     *
     * @param array<string, list<array{id: int, name: string, price: string, picture: ?string}>> $categories
     * @param list<string>                                                                       $triggers
     *
     * @return array{categories: array<string, list<array{id: int, name: string, price: string, picture: ?string}>>, options: list<array{id: int, name: string, price: string, picture: ?string}>, choiceItemIds: list<int>}
     */
    public static function splitChoice(array $categories, string $choiceCategory, array $triggers): array
    {
        $options = $categories[$choiceCategory] ?? [];
        if ($options === [] || $triggers === []) {
            return ['categories' => $categories, 'options' => [], 'choiceItemIds' => []];
        }

        unset($categories[$choiceCategory]);

        $choiceItemIds = [];
        foreach ($categories as $category => $items) {
            foreach ($items as $item) {
                if (in_array($category, $triggers, true) || in_array($item['name'], $triggers, true)) {
                    $choiceItemIds[] = $item['id'];
                }
            }
        }

        return ['categories' => $categories, 'options' => $options, 'choiceItemIds' => $choiceItemIds];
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
