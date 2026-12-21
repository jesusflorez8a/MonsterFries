<?php

namespace App\Plugins\MenuGridPlugin;

use App\Libraries\Plugins\BasePlugin;
use App\Models\Dinner_table;
use App\Models\Employee;
use App\Models\Inventory;
use App\Models\Item;
use App\Models\Item_kit;
use App\Models\Item_kit_items;
use App\Models\Item_quantity;
use App\Models\Sale;
use App\Models\Supplier;
use App\Libraries\Receiving_lib;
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
        return '1.4.0';
    }

    public function registerEvents(): void
    {
        Events::on('view:sales_register_item_picker', $this->renderPicker(...));
        Events::on('view:sales_register_summary', $this->renderSummary(...));
        Events::on('view:receivings_item_picker', $this->renderReceivingPicker(...));
        Events::on('sale_completed', $this->onSaleCompleted(...));
        Events::on('sale_deleted', $this->onSaleDeleted(...));
    }

    public static function recipeComment(int $saleId): string
    {
        return 'POS ' . $saleId . ' (receta)';
    }

    private static function recipeReturnComment(int $saleId): string
    {
        return 'Anulación POS ' . $saleId . ' (receta)';
    }

    /**
     * Voiding a completed sale returns the ingredients its recipes took, once.
     */
    public function onSaleDeleted(int $saleId, bool $updateInventory = true, array $pluginData = []): void
    {
        if (!$updateInventory) {
            return;
        }

        $inventory = model(Inventory::class);
        $alreadyReturned = $inventory->builder()->where('trans_comment', self::recipeReturnComment($saleId))->countAllResults() > 0;
        if ($alreadyReturned) {
            return;
        }

        $taken = $inventory->builder()
            ->select('trans_items, trans_location, SUM(trans_inventory) AS quantity')
            ->where('trans_comment', self::recipeComment($saleId))
            ->groupBy(['trans_items', 'trans_location'])
            ->get()
            ->getResultArray();

        $usage = [];
        foreach ($taken as $row) {
            $usage[] = ['item_id' => (int) $row['trans_items'], 'location_id' => (int) $row['trans_location'], 'quantity' => -(float) $row['quantity']];
        }

        $this->moveStock($usage, self::recipeReturnComment($saleId), "returning the ingredients of voided sale {$saleId}");
    }

    /**
     * Items sold from the grid carry no stock of their own; an item kit linked to a sold item
     * is its recipe, and completing the sale takes the recipe's stocked ingredients out of
     * the location the item was sold from.
     */
    public function onSaleCompleted(int $saleId, int $saleType = 0, array $pluginData = []): void
    {
        $lines = model(Sale::class)->get_sale_items_ordered($saleId)->getResultArray();
        $itemIds = array_values(array_unique(array_map('intval', array_column($lines, 'item_id'))));
        if ($itemIds === []) {
            return;
        }

        $itemKitItems = model(Item_kit_items::class);
        $components = [];
        $kits = model(Item_kit::class)->builder()->select('item_kit_id, item_id')->whereIn('item_id', $itemIds)->get()->getResultArray();
        foreach ($kits as $kit) {
            $components[(int) $kit['item_id']] = $itemKitItems->get_info((int) $kit['item_kit_id']);
        }
        $recipes = array_map(
            static fn (array $recipe): array => array_filter($recipe, static fn (array $component): bool => (int) $component['stock_type'] === HAS_STOCK),
            $components
        );

        $this->stampRecipeCosts($saleId, $components);

        $taken = array_map(static function (array $use): array {
            $use['quantity'] = -$use['quantity'];

            return $use;
        }, self::ingredientUsage($lines, $recipes));

        $this->moveStock($taken, self::recipeComment($saleId), "taking the ingredients of sale {$saleId} out of stock");
    }

    /**
     * Applies stock changes (negative to take out) with one inventory row each, all or none.
     *
     * @param list<array{item_id: int, location_id: int, quantity: float}> $changes
     */
    private function moveStock(array $changes, string $comment, string $what): void
    {
        if ($changes === []) {
            return;
        }

        $inventory = model(Inventory::class);
        $itemQuantity = model(Item_quantity::class);
        $employeeId = (int) session('person_id');

        if (!$inventory->db->transBegin()) {
            log_message('error', "Could not start {$what}.");

            return;
        }

        $success = true;
        foreach ($changes as $change) {
            $success = $success
                && $itemQuantity->changeQuantity($change['item_id'], $change['location_id'], $change['quantity'])
                && $inventory->insert([
                    'trans_date'      => date('Y-m-d H:i:s'),
                    'trans_items'     => $change['item_id'],
                    'trans_user'      => $employeeId,
                    'trans_location'  => $change['location_id'],
                    'trans_comment'   => $comment,
                    'trans_inventory' => $change['quantity'],
                ], false) !== false;
        }

        if ($success && $inventory->db->transStatus()) {
            $inventory->db->transCommit();
        } else {
            $inventory->db->transRollback();
            log_message('error', "Failed {$what}.");
        }
    }

    /**
     * Adds up the ingredients the sold lines use, by location.
     *
     * @param array<int, array<string, mixed>> $lines   sale lines with item_id, quantity_purchased and item_location
     * @param array<int, array<int, array<string, mixed>>> $recipes components with item_id and quantity, by sold item id
     *
     * @return list<array{item_id: int, location_id: int, quantity: float}>
     */
    /**
     * A dish's cost lives in its recipe, so its sale lines take the recipe's cost at the time of
     * the sale; reports then show what each dish really earned.
     *
     * @param array<int, list<array{item_id: int|string, quantity: float|string}>> $components sold item id => recipe
     */
    private function stampRecipeCosts(int $saleId, array $components): void
    {
        $componentIds = [];
        foreach ($components as $recipe) {
            foreach ($recipe as $component) {
                $componentIds[] = (int) $component['item_id'];
            }
        }
        if ($componentIds === []) {
            return;
        }

        $costs = [];
        $rows = model(Item::class)->builder()->select('item_id, cost_price')->whereIn('item_id', array_values(array_unique($componentIds)))->get()->getResultArray();
        foreach ($rows as $row) {
            $costs[(int) $row['item_id']] = (float) $row['cost_price'];
        }

        $sale = model(Sale::class);
        foreach (self::recipeCosts($components, $costs) as $itemId => $cost) {
            if (!$sale->setLineCostPrice($saleId, $itemId, number_format($cost, 2, '.', ''))) {
                log_message('error', "Could not set the recipe cost of item {$itemId} in sale {$saleId}.");
            }
        }
    }

    /**
     * @param array<int, list<array{item_id: int|string, quantity: float|string}>> $components sold item id => recipe
     * @param array<int, float>                                                   $costs      component item id => cost
     *
     * @return array<int, float> sold item id => cost of one
     */
    public static function recipeCosts(array $components, array $costs): array
    {
        $result = [];
        foreach ($components as $soldId => $recipe) {
            $result[$soldId] = 0.0;
            foreach ($recipe as $component) {
                $result[$soldId] += (float) $component['quantity'] * ($costs[(int) $component['item_id']] ?? 0.0);
            }
        }

        return $result;
    }

    public static function ingredientUsage(array $lines, array $recipes): array
    {
        $usage = [];
        foreach ($lines as $line) {
            $soldId = (int) $line['item_id'];
            if (!isset($recipes[$soldId])) {
                continue;
            }
            $locationId = (int) $line['item_location'];
            foreach ($recipes[$soldId] as $component) {
                $key = $locationId . ':' . (int) $component['item_id'];
                $usage[$key] ??= ['item_id' => (int) $component['item_id'], 'location_id' => $locationId, 'quantity' => 0.0];
                $usage[$key]['quantity'] += (float) $component['quantity'] * (float) $line['quantity_purchased'];
            }
        }

        return array_values(array_filter($usage, static fn (array $use): bool => $use['quantity'] !== 0.0));
    }

    public function getConfigView(): ?string
    {
        return null;
    }

    public function renderPicker(array $data = []): void
    {
        $items = model(Item::class)->get_all()->getResultArray();
        $categories = self::groupItems($items, $this->pictureUrl(...));
        // Categories added some other way (such as a tip) stay off the grid.
        $hidden = json_decode((string) $this->getSetting('hidden_categories', '[]'), true);
        $categories = array_diff_key($categories, array_flip(is_array($hidden) ? array_map('strval', $hidden) : []));

        $triggers = json_decode((string) $this->getSetting('choice_triggers', '[]'), true);
        $choice = self::splitChoice($categories, (string) $this->getSetting('choice_category', ''), is_array($triggers) ? $triggers : []);

        // Off when another way of reopening orders (e.g. a table map) is in use.
        $showOpenOrders = (string) $this->getSetting('show_open_orders', '1') === '1';
        $choice['openOrders'] = $showOpenOrders && empty($data['cart']) ? $this->openOrders() : [];
        // Whoever keeps the catalog (the manager) also gets the register's search, new item and
        // mode controls; everyone else only picks from the grid.
        $choice['gridOnly'] = !model(Employee::class)->has_grant('items', (int) session('person_id'));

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
        $categories = self::groupItems(model(Item::class)->get_all()->getResultArray(), fn (string $picture): ?string => null);
        $triggers = json_decode((string) $this->getSetting('choice_triggers', '[]'), true);
        $choice = self::splitChoice($categories, (string) $this->getSetting('choice_category', ''), is_array($triggers) ? $triggers : []);
        $buildItemIds = array_column($categories[(string) $this->getSetting('build_category', '')] ?? [], 'id');

        $groups = self::groupCart($data['cart'] ?? [], array_column($choice['options'], 'id'), $choice['choiceItemIds'], $buildItemIds);

        echo $this->renderView('summary', [
            'lines'      => self::summarizeCart($groups),
            'cartGroups' => self::cartRowGroups($groups),
        ]);
    }

    /**
     * Groups the cart lines that belong to one dish, in the order they were added:
     * - an option line (e.g. the potato base) right after a dish that asks for one goes with that dish;
     * - a line of the build category (e.g. a topping of "build your own") goes with the latest
     *   build starter, a dish of that category that asks for an option, and each starter is numbered.
     * Every other line is a group of its own.
     *
     * @param list<int> $optionItemIds
     * @param list<int> $choiceItemIds
     * @param list<int> $buildItemIds
     *
     * @return list<array{items: list<array>, option: ?array, build: ?int}>
     */
    public static function groupCart(array $cart, array $optionItemIds, array $choiceItemIds, array $buildItemIds = []): array
    {
        usort($cart, fn (array $a, array $b): int => (int) $a['line'] <=> (int) $b['line']);

        $groups = [];
        $awaitingOption = null;
        $currentBuild = null;
        $buildCount = 0;
        foreach ($cart as $item) {
            $itemId = (int) $item['item_id'];
            $isBuild = in_array($itemId, $buildItemIds, true);

            if ($awaitingOption !== null && in_array($itemId, $optionItemIds, true)) {
                $groups[$awaitingOption]['items'][] = $item;
                $groups[$awaitingOption]['option'] = $item;
                $awaitingOption = null;

                continue;
            }

            $awaitingOption = null;
            if ($isBuild && $currentBuild !== null && !in_array($itemId, $choiceItemIds, true)) {
                $groups[$currentBuild]['items'][] = $item;

                continue;
            }

            $key = count($groups);
            $groups[$key] = ['items' => [$item], 'option' => null, 'build' => null];
            if (in_array($itemId, $choiceItemIds, true)) {
                $awaitingOption = $key;
                if ($isBuild) {
                    $groups[$key]['build'] = ++$buildCount;
                    $currentBuild = $key;
                }
            }
        }

        return $groups;
    }

    /**
     * Adds up the groups of the same item, so an order taken one line per unit still reads as
     * "2 × CHORIMONSTER", with the options each one was ordered with beneath it. Every build is
     * listed on its own, with all of its lines beneath it.
     *
     * @param list<array{items: list<array>, option: ?array, build: ?int}> $groups
     *
     * @return list<array{name: string, quantity: string, total: string, build: ?int, options: list<array{name: string, quantity: string, total: string}>}>
     */
    public static function summarizeCart(array $groups): array
    {
        $lines = [];
        foreach ($groups as $group) {
            $head = $group['items'][0];

            if ($group['build'] !== null) {
                $key = 'build-' . $group['build'];
                $lines[$key] = ['name' => (string) $head['name'], 'quantity' => '1', 'total' => '0', 'build' => $group['build'], 'options' => []];
                foreach ($group['items'] as $item) {
                    $lines[$key]['total'] = bcadd($lines[$key]['total'], (string) $item['discounted_total'], 2);
                    self::addToLine($lines[$key]['options'][(int) $item['item_id']], $item);
                }

                continue;
            }

            $key = ($group['option'] === null && count($group['items']) === 1 ? 'item-' : 'dish-') . (int) $head['item_id'];
            self::addToLine($lines[$key], $head);
            $lines[$key]['build'] = null;
            $lines[$key]['options'] ??= [];
            foreach (array_slice($group['items'], 1) as $item) {
                self::addToLine($lines[$key]['options'][(int) $item['item_id']], $item);
            }
        }

        foreach ($lines as &$line) {
            $line['options'] = array_values($line['options']);
        }
        unset($line);

        return array_values($lines);
    }

    /**
     * The register's cart rows of each dish that has more than one line, so they can be shown
     * and deleted together.
     *
     * @param list<array{items: list<array>, option: ?array, build: ?int}> $groups
     *
     * @return list<array{head: int, option: ?int, optionName: string, members: list<int>, build: ?int}>
     */
    public static function cartRowGroups(array $groups): array
    {
        $rowGroups = [];
        foreach ($groups as $group) {
            if (count($group['items']) === 1 && $group['build'] === null) {
                continue;
            }

            $optionLine = $group['option'] === null ? null : (int) $group['option']['line'];
            $members = [];
            foreach (array_slice($group['items'], 1) as $item) {
                if ((int) $item['line'] !== $optionLine) {
                    $members[] = (int) $item['line'];
                }
            }

            $rowGroups[] = [
                'head'       => (int) $group['items'][0]['line'],
                'option'     => $optionLine,
                'optionName' => $group['option'] === null ? '' : (string) $group['option']['name'],
                'members'    => $members,
                'build'      => $group['build'],
            ];
        }

        return $rowGroups;
    }

    private static function addToLine(?array &$line, array $item): void
    {
        $line ??= ['name' => (string) $item['name'], 'quantity' => '0', 'total' => '0'];
        $line['quantity'] = bcadd($line['quantity'], (string) $item['quantity'], 3);
        $line['total'] = bcadd($line['total'], (string) $item['discounted_total'], 2);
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
    /**
     * Shows the stocked items (portions, ingredients and drinks) as tiles on the receiving
     * screen, the chosen supplier's first.
     */
    public function renderReceivingPicker(array $data = []): void
    {
        $supplierId = (new Receiving_lib())->get_supplier();
        $supplierName = $supplierId > 0 ? (string) model(Supplier::class)->getInfo($supplierId)->company_name : '';
        $paymentLabels = json_decode((string) $this->getSetting('receiving_payment_types', '{}'), true);

        $labels = [];
        foreach (is_array($paymentLabels) ? $paymentLabels : [] as $code => $label) {
            // Receivings list payment types by their translated names.
            $labels[lang('Sales.' . $code)] = $label;
        }

        echo $this->renderView('receiving_picker', [
            'categories'    => self::groupStockItems(model(Item::class)->get_all()->getResultArray()),
            'supplierId'    => $supplierId,
            'supplierName'  => $supplierName,
            'paymentLabels' => $labels,
        ]);
    }

    /**
     * Groups the stocked, non-temporary items by category, in creation order.
     *
     * @return array<string, list<array{id: int, name: string, cost: string, supplierId: int}>>
     */
    public static function groupStockItems(array $items): array
    {
        $items = array_filter(
            $items,
            static fn (array $item): bool => (int) $item['item_type'] !== ITEM_TEMP && (int) $item['stock_type'] === HAS_STOCK
        );
        usort($items, static fn (array $a, array $b): int => (int) $a['item_id'] <=> (int) $b['item_id']);

        $categories = [];
        foreach ($items as $item) {
            $categories[$item['category']][] = [
                'id'         => (int) $item['item_id'],
                'name'       => $item['name'],
                'cost'       => (string) $item['cost_price'],
                'supplierId' => (int) ($item['supplier_id'] ?? 0),
            ];
        }

        return $categories;
    }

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
