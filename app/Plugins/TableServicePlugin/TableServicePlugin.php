<?php

namespace App\Plugins\TableServicePlugin;

use App\Libraries\Plugins\BasePlugin;
use App\Libraries\Sale_lib;
use App\Models\Dinner_table;
use App\Models\Employee;
use App\Models\PluginMigrationModel;
use App\Models\Sale;
use App\Plugins\TableServicePlugin\Models\TableServiceLayout;
use App\Plugins\TableServicePlugin\Models\TableServiceOrder;
use App\Plugins\TableServicePlugin\Models\TableServicePin;
use App\Plugins\TableServicePlugin\Models\TableServiceTicket;
use App\Plugins\TableServicePlugin\Models\TableServiceTicketLine;
use App\Plugins\TableServicePlugin\Models\TableServiceTip;
use CodeIgniter\Events\Events;
use Config\Database;
use Throwable;

/**
 * Table service on one shared register: tables are opened from a map, and every order is taken
 * under the waiter who typed their 4-digit PIN, so it stays theirs whoever charges it. Each time an
 * order is suspended or charged, what is new since its last round goes out on a kitchen ticket and
 * a bar ticket.
 */
class TableServicePlugin extends BasePlugin
{
    public const ROLE_OWNER = 'owner';
    public const ROLE_MANAGER = 'manager';
    public const ROLE_WAITER = 'waiter';

    // Delivery and take-away (OSPOS tables 1 and 2) are never occupied and take any number of orders.
    public const LAST_COUNTER_TABLE = 2;

    public const STATION_KITCHEN = 'kitchen';
    public const STATION_BAR = 'bar';

    private const SESSION_ORDER = 'table_service_order';
    private const SESSION_PRINT = 'table_service_print';

    public function getPluginId(): string
    {
        return 'table_service';
    }

    public function getPluginName(): string
    {
        return lang('TableServicePlugin.name');
    }

    public function getPluginDescription(): string
    {
        return lang('TableServicePlugin.description');
    }

    public function getVersion(): string
    {
        return '1.2.0';
    }

    public function registerEvents(): void
    {
        Events::on('view:sales_register_item_picker', $this->renderMap(...));
        Events::on('sale_suspended', $this->onSaleSuspended(...));
        Events::on('sale_completed', $this->onSaleCompleted(...));
        Events::on('sale_canceled', $this->onSaleCanceled(...));
    }

    public function getConfigView(): ?string
    {
        return null;
    }

    public function uninstall(): bool
    {
        $forge = Database::forge();
        foreach (['table_service_pins', 'table_service_layout', 'table_service_orders', 'table_service_tickets', 'table_service_ticket_lines', 'table_service_tips'] as $table) {
            $forge->dropTable($table, true);
        }
        (new PluginMigrationModel())->setVersion($this->getPluginId(), 0);

        return true;
    }

    public static function roleOf(int $employeeId): string
    {
        $employee = model(Employee::class);
        if ($employee->has_grant('config', $employeeId)) {
            return self::ROLE_OWNER;
        }

        return $employee->has_grant('reports_sales', $employeeId) ? self::ROLE_MANAGER : self::ROLE_WAITER;
    }

    /**
     * Starts taking an order in the register session, for $waiterId, opened by $actorId.
     */
    public static function startOrder(int $tableId, int $waiterId, int $actorId, int $saleId, string $openedAt): void
    {
        session()->set(self::SESSION_ORDER, [
            'table'    => $tableId,
            'waiter'   => $waiterId,
            'actor'    => $actorId,
            'role'     => self::roleOf($actorId),
            'saleId'   => $saleId,
            'openedAt' => $openedAt,
        ]);
    }

    public static function endOrder(): void
    {
        session()->remove(self::SESSION_ORDER);
    }

    /**
     * The order being taken, as long as the register still holds it: suspending, completing or
     * cancelling clears the register's sale and its employee, which ends it.
     *
     * @return array{table: int, waiter: int, actor: int, role: string, saleId: int, openedAt: string}|null
     */
    public static function activeOrder(Sale_lib $saleLib): ?array
    {
        $order = session(self::SESSION_ORDER);
        if (!is_array($order)) {
            return null;
        }

        if ($saleLib->get_sale_id() !== $order['saleId'] || $saleLib->get_employee() !== $order['waiter']) {
            self::endOrder();

            return null;
        }

        return $order;
    }

    public function onSaleSuspended(int $saleId, ?int $dinnerTableId, array $pluginData = []): void
    {
        $order = session(self::SESSION_ORDER);
        $openedAt = is_array($order) && in_array($order['saleId'], [NEW_ENTRY, $saleId], true) ? $order['openedAt'] : date('Y-m-d H:i:s');
        model(TableServiceOrder::class)->recordOpened($saleId, $dinnerTableId, $openedAt);
        self::endOrder();
        $this->sendTickets($saleId);
    }

    public function onSaleCompleted(int $saleId, int $saleType, array $pluginData = []): void
    {
        $this->sendTickets($saleId);
        $this->recordTip($saleId);
        model(TableServiceOrder::class)->recordClosed($saleId);
        self::endOrder();
    }

    /**
     * A canceled order leaves no tickets behind: none pending in the kitchen or bar, none
     * waiting to print, and no record of what was sent.
     */
    public function onSaleCanceled(int $saleId, array $pluginData = []): void
    {
        $ticket = model(TableServiceTicket::class);
        $ticketIds = $ticket->idsForSale($saleId);
        $printIds = array_map('intval', (array) session(self::SESSION_PRINT));
        session()->set(self::SESSION_PRINT, array_values(array_diff($printIds, $ticketIds)));
        self::endOrder();

        try {
            if (!$ticket->db->transBegin()) {
                log_message('error', "Could not start removing the tickets of canceled sale {$saleId}.");

                return;
            }

            if ($ticket->deleteForSale($saleId)
                && model(TableServiceTicketLine::class)->deleteForSale($saleId)
                && model(TableServiceOrder::class)->deleteForSale($saleId)
                && $ticket->db->transStatus()
                && $ticket->db->transCommit()) {
                return;
            }

            $ticket->db->transRollback();
            log_message('error', "Could not remove the tickets of canceled sale {$saleId}.");
        } catch (Throwable $e) {
            $ticket->db->transRollback();
            log_message('error', "Could not remove the tickets of canceled sale {$saleId}: " . $e->getMessage());
        }
    }

    /**
     * Writes a ticket per station with what the order has gained or lost since its last round,
     * and queues them for printing on the map. A failure here is logged and never stops the sale.
     */
    private function sendTickets(int $saleId): void
    {
        try {
            $lines = model(Sale::class)->get_sale_items_ordered($saleId)->getResultArray();
            $lineModel = model(TableServiceTicketLine::class);
            $changes = self::ticketChanges(self::ticketUnits($lines, $this->ticketConfig()), $lineModel->sentUnits($saleId));
            if (empty($changes)) {
                return;
            }

            $byStation = [];
            foreach ($changes as $unit) {
                $byStation[$unit['station']][] = $unit;
            }
            uksort($byStation, fn (string $a, string $b): int => ($a === self::STATION_BAR) <=> ($b === self::STATION_BAR));

            $sale = model(Sale::class)->find($saleId) ?? [];
            $tableName = model(Dinner_table::class)->get_name((string) ($sale['dinner_table_id'] ?? ''));
            $waiter = model(Employee::class)->getInfo((int) ($sale['employee_id'] ?? 0));
            $waiterName = trim(html_entity_decode(($waiter->first_name ?? '') . ' ' . ($waiter->last_name ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            $tickets = model(TableServiceTicket::class);
            if (!$tickets->db->transBegin()) {
                return;
            }

            $round = $tickets->nextRound($saleId);
            $ticketIds = [];
            foreach ($byStation as $station => $units) {
                $ticketId = $tickets->create($saleId, $station, $round, $tableName, $waiterName);
                if ($ticketId === false || !$lineModel->addLines($ticketId, $saleId, $station, $units)) {
                    $tickets->db->transRollback();

                    return;
                }
                $ticketIds[] = $ticketId;
            }

            if (!$tickets->db->transStatus() || !$tickets->db->transCommit()) {
                $tickets->db->transRollback();

                return;
            }

            session()->set(self::SESSION_PRINT, $ticketIds);
        } catch (Throwable $exception) {
            log_message('error', 'Table service could not send the tickets of sale ' . $saleId . ': ' . $exception->getMessage());
        }
    }

    /**
     * Credits the order's tip lines to its waiter. A failure here is logged and never stops the sale.
     */
    private function recordTip(int $saleId): void
    {
        $category = $this->tipSettings()['category'];
        if ($category === '') {
            return;
        }

        try {
            $amount = 0.0;
            foreach (model(Sale::class)->get_sale_items_ordered($saleId)->getResultArray() as $line) {
                if ((string) $line['category'] === $category) {
                    $amount += (float) $line['quantity_purchased'] * (float) $line['item_unit_price'];
                }
            }

            if ($amount > 0) {
                $sale = model(Sale::class)->find($saleId) ?? [];
                model(TableServiceTip::class)->record($saleId, (int) ($sale['employee_id'] ?? 0), $amount);
            }
        } catch (Throwable $exception) {
            log_message('error', 'Table service could not record the tip of sale ' . $saleId . ': ' . $exception->getMessage());
        }
    }

    /**
     * @return array{item: string, category: string, percent: float}
     */
    public function tipSettings(): array
    {
        return [
            'item'     => (string) $this->getSetting('tip_item', ''),
            'category' => (string) $this->getSetting('tip_category', ''),
            'percent'  => (float) $this->getSetting('tip_percent', '10'),
        ];
    }

    /**
     * What the guest pays for the order itself: its lines after discounts, without the tip line.
     */
    public static function tipBase(array $cart, int $tipItemId): float
    {
        $base = 0.0;
        foreach ($cart as $item) {
            if ((int) $item['item_id'] !== $tipItemId) {
                $base += (float) $item['discounted_total'];
            }
        }

        return $base;
    }

    /**
     * A suggested tip: $percent of $subtotal, rounded to the nearest hundred pesos.
     */
    public static function suggestedTip(float $subtotal, float $percent): float
    {
        return max(0.0, round($subtotal * $percent / 100 / 100) * 100);
    }

    /**
     * @return array{barCategories: list<string>, optionCategory: string, buildCategory: string, buildStarts: list<string>, skipCategories: list<string>}
     */
    public function ticketConfig(): array
    {
        $list = function (string $key): array {
            $value = json_decode((string) $this->getSetting($key, '[]'), true);

            return is_array($value) ? array_values(array_map('strval', $value)) : [];
        };

        return [
            'barCategories'  => $list('bar_categories'),
            'optionCategory' => (string) $this->getSetting('option_category', ''),
            'buildCategory'  => (string) $this->getSetting('build_category', ''),
            'buildStarts'    => $list('build_starts'),
            // Charges that are not food or drink, such as tips and delivery, stay off the tickets.
            'skipCategories' => array_values(array_filter(array_merge([(string) $this->getSetting('tip_category', '')], $list('skip_categories')))),
        ];
    }

    /**
     * Groups an order's lines into what is served together: a dish with the options picked for it
     * (such as its potato), a build-your-own dish with its base and toppings, or a drink. Lines are
     * read in the order they were added, like the register shows them. Lines of a skipped category
     * (such as the tip) belong to no part.
     *
     * @param list<array{item_id: int|string, name: string, category: string|null, description: string|null, quantity_purchased: float|string, line: int|string, item_unit_price?: float|string}> $lines
     * @param array{barCategories: list<string>, optionCategory: string, buildCategory: string, buildStarts: list<string>, skipCategories?: list<string>} $config
     *
     * @return list<array{build: bool, itemId: int, name: string, station: string, options: list<string>, toppings: list<string>, notes: list<string>, quantity: float, lines: list<array{line: int, quantity: float}>, price: float}>
     */
    public static function orderParts(array $lines, array $config): array
    {
        usort($lines, fn (array $a, array $b): int => (int) $a['line'] <=> (int) $b['line']);

        $parts = [];
        $current = null;
        $currentBuild = null;
        $builds = 0;
        foreach ($lines as $line) {
            $name = (string) $line['name'];
            $category = (string) ($line['category'] ?? '');
            $note = trim((string) ($line['description'] ?? ''));
            $quantity = (float) $line['quantity_purchased'];
            $orderLine = ['line' => (int) $line['line'], 'quantity' => $quantity];
            $price = $quantity * (float) ($line['item_unit_price'] ?? 0);

            if (in_array($category, $config['skipCategories'] ?? [], true)) {
                continue;
            }

            if ($category === $config['optionCategory'] && $current !== null) {
                $parts[$current]['options'][] = $name;
                if ($note !== '') {
                    $parts[$current]['notes'][] = $note;
                }
                $parts[$current]['lines'][] = $orderLine;
                $parts[$current]['price'] += $price;

                continue;
            }

            $isBuildLine = $config['buildCategory'] !== '' && $category === $config['buildCategory'];
            if ($isBuildLine && !in_array($name, $config['buildStarts'], true) && $currentBuild !== null) {
                $parts[$currentBuild]['toppings'][] = $note === '' ? $name : $name . ' (' . $note . ')';
                $parts[$currentBuild]['lines'][] = $orderLine;
                $parts[$currentBuild]['price'] += $price;

                continue;
            }

            $isBuild = $isBuildLine && in_array($name, $config['buildStarts'], true);
            $parts[] = [
                'build'    => $isBuild,
                'itemId'   => (int) $line['item_id'],
                'name'     => $isBuild ? lang('TableServicePlugin.build_number', ['number' => ++$builds]) : $name,
                'station'  => in_array($category, $config['barCategories'], true) ? self::STATION_BAR : self::STATION_KITCHEN,
                'options'  => [],
                'toppings' => [],
                'notes'    => $note === '' ? [] : [$note],
                'quantity' => $quantity,
                'lines'    => [$orderLine],
                'price'    => $price,
            ];
            $current = array_key_last($parts);
            if ($isBuild) {
                $currentBuild = $current;
            }
        }

        return $parts;
    }

    /**
     * A part's options and toppings as one line of text, such as "Papa criolla · Tocineta, Queso".
     */
    public static function partDetail(array $part): string
    {
        $detail = implode(' · ', $part['options']);
        if (!empty($part['toppings'])) {
            $detail .= ($detail === '' ? '' : ' · ') . implode(', ', $part['toppings']);
        }

        return $detail;
    }

    /**
     * What each station prepares for an order: its parts, with identical ones added up.
     *
     * @param list<array> $lines
     * @param array{barCategories: list<string>, optionCategory: string, buildCategory: string, buildStarts: list<string>, skipCategories?: list<string>} $config
     *
     * @return array<string, array{key: string, station: string, name: string, detail: string, note: string, quantity: float}>
     */
    public static function ticketUnits(array $lines, array $config): array
    {
        $units = [];
        foreach (self::orderParts($lines, $config) as $part) {
            $note = implode(' / ', $part['notes']);
            $sortedOptions = $part['options'];
            $sortedToppings = $part['toppings'];
            sort($sortedOptions);
            sort($sortedToppings);
            $key = implode('|', [$part['build'] ? 'build' : 'item', $part['itemId'], implode(',', $sortedOptions), implode(',', $sortedToppings), $note]);

            if (isset($units[$key])) {
                $units[$key]['quantity'] += $part['quantity'];
                if ($part['build']) {
                    $units[$key]['name'] .= ', ' . $part['name'];
                }

                continue;
            }

            $units[$key] = [
                'key'      => $key,
                'station'  => $part['station'],
                'name'     => $part['name'],
                'detail'   => self::partDetail($part),
                'note'     => $note,
                'quantity' => $part['quantity'],
            ];
        }

        return $units;
    }

    /**
     * Of $moved (units leaving an order), how much the order had already sent to a station.
     *
     * @param array<string, array{key: string, station: string, name: string, detail: string, note: string, quantity: float}> $moved
     * @param array<string, array{key: string, station: string, name: string, detail: string, note: string, quantity: float}> $sent
     *
     * @return list<array{key: string, station: string, name: string, detail: string, note: string, quantity: float}>
     */
    public static function sentShare(array $moved, array $sent): array
    {
        $share = [];
        foreach ($moved as $key => $unit) {
            $quantity = round(min($unit['quantity'], $sent[$key]['quantity'] ?? 0.0), 3);
            if ($quantity > 0.0) {
                $share[] = ['quantity' => $quantity] + $unit;
            }
        }

        return $share;
    }

    /**
     * What the order gained since the units already sent (positive quantities) and what it lost
     * (negative quantities), new units first.
     *
     * @param array<string, array{key: string, station: string, name: string, detail: string, note: string, quantity: float}> $units
     * @param array<string, array{key: string, station: string, name: string, detail: string, note: string, quantity: float}> $sent
     *
     * @return list<array{key: string, station: string, name: string, detail: string, note: string, quantity: float}>
     */
    public static function ticketChanges(array $units, array $sent): array
    {
        $changes = [];
        foreach ($units as $key => $unit) {
            $quantity = round($unit['quantity'] - ($sent[$key]['quantity'] ?? 0.0), 3);
            if ($quantity !== 0.0) {
                $changes[] = ['quantity' => $quantity] + $unit;
            }
        }
        foreach ($sent as $key => $unit) {
            $quantity = round($unit['quantity'], 3);
            if (!isset($units[$key]) && $quantity > 0.0) {
                $changes[] = ['quantity' => -$quantity] + $unit;
            }
        }
        usort($changes, fn (array $a, array $b): int => ($a['quantity'] < 0) <=> ($b['quantity'] < 0));

        return $changes;
    }

    public function renderMap(array $data = []): void
    {
        $saleLib = new Sale_lib();
        $order = self::activeOrder($saleLib);
        $cartIsEmpty = empty($data['cart']);

        if ($order === null && !$cartIsEmpty) {
            return;
        }

        $dinnerTable = model(Dinner_table::class);
        $employee = model(Employee::class);
        $names = [];
        $nameOf = function (int $employeeId) use ($employee, &$names): string {
            $info = $employee->getInfo($employeeId);

            return $names[$employeeId] ??= trim(html_entity_decode($info->first_name . ' ' . $info->last_name, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        };

        if ($order !== null) {
            $tip = $this->tipSettings();
            $tipAmount = 0.0;
            foreach ($data['cart'] ?? [] as $line) {
                if ($tip['item'] !== '' && $line['name'] === $tip['item']) {
                    $tipAmount += (float) $line['quantity'] * (float) $line['price'];
                }
            }
            echo $this->renderView('order', [
                'tableName'    => $dinnerTable->get_name((string) $order['table']),
                'waiterName'   => $nameOf($order['waiter']),
                'role'         => $order['role'],
                'cartIsEmpty'  => $cartIsEmpty,
                'tipEnabled'   => $tip['item'] !== '' && $order['role'] !== self::ROLE_WAITER && !$cartIsEmpty,
                'tipPercent'   => $tip['percent'],
                'tipAmount'    => $tipAmount,
                'paymentTypes' => json_decode((string) $this->getSetting('payment_types', '{}'), true) ?: [],
            ]);

            return;
        }

        $ticketModel = model(TableServiceTicket::class);
        $printIds = array_map('intval', (array) session(self::SESSION_PRINT));
        session()->remove(self::SESSION_PRINT);
        $printTickets = [];
        foreach ($ticketModel->byIds($printIds) as $ticket) {
            $printTickets[] = ['id' => (int) $ticket['ticket_id'], 'station' => $ticket['station'], 'table' => $ticket['table_name']];
        }

        $today = date('Y-m-d 00:00:00');
        $pending = $ticketModel->pending($today);
        $pendingLines = model(TableServiceTicketLine::class)->forTickets(array_map('intval', array_column($pending, 'ticket_id')));
        $pendingTickets = [];
        $kitchenSince = [];
        foreach ($pending as $ticket) {
            $ticketId = (int) $ticket['ticket_id'];
            $pendingTickets[] = self::ticketForView($ticket) + ['lines' => array_map(self::lineForView(...), $pendingLines[$ticketId] ?? [])];
            if ($ticket['station'] === self::STATION_KITCHEN) {
                $kitchenSince[(int) $ticket['sale_id']] ??= $ticket['created_at'];
            }
        }

        $doneTickets = array_map(self::ticketForView(...), $ticketModel->doneSince($today));
        // Tickets that only take dishes back say nothing about how long the kitchen takes.
        $doneLines = model(TableServiceTicketLine::class)->forTickets(array_column($doneTickets, 'id'));
        $kitchenMinutes = [];
        foreach ($doneTickets as $ticket) {
            $quantities = array_map('floatval', array_column($doneLines[$ticket['id']] ?? [], 'quantity'));
            if ($ticket['station'] === self::STATION_KITCHEN && !empty($quantities) && max($quantities) > 0) {
                $kitchenMinutes[] = $ticket['minutes'];
            }
        }

        $tips = [];
        foreach (model(TableServiceTip::class)->totalsSince($today) as $employeeId => $total) {
            $tips[] = ['name' => $nameOf($employeeId), 'amount' => $total['amount'], 'orders' => $total['orders']];
        }
        usort($tips, fn (array $a, array $b): int => $b['amount'] <=> $a['amount']);

        $suspended = model(Sale::class)->get_all_suspended(NEW_ENTRY);
        $openedAt = model(TableServiceOrder::class)->openedAt(array_map('intval', array_column($suspended, 'sale_id')));
        $orders = [];
        foreach ($suspended as $sale) {
            $orders[(int) $sale['dinner_table_id']][] = [
                'saleId'   => (int) $sale['sale_id'],
                'waiterId' => (int) $sale['employee_id'],
                'waiter'   => $nameOf((int) $sale['employee_id']),
                'openedAt' => $openedAt[(int) $sale['sale_id']] ?? $sale['sale_time'],
                'kitchenSince' => $kitchenSince[(int) $sale['sale_id']] ?? null,
            ];
        }

        $tables = [];
        foreach ($dinnerTable->get_all()->getResultArray() as $table) {
            $tables[] = [
                'id'      => (int) $table['dinner_table_id'],
                'name'    => $table['name'],
                'counter' => (int) $table['dinner_table_id'] <= self::LAST_COUNTER_TABLE,
                'orders'  => $orders[(int) $table['dinner_table_id']] ?? [],
            ];
        }

        $staff = [];
        foreach (model(TableServicePin::class)->employeeIds() as $employeeId) {
            if ($employee->exists($employeeId)) {
                $staff[] = ['id' => $employeeId, 'name' => $nameOf($employeeId), 'role' => self::roleOf($employeeId)];
            }
        }
        usort($staff, fn (array $a, array $b): int => [$a['role'] !== self::ROLE_WAITER, $a['name']] <=> [$b['role'] !== self::ROLE_WAITER, $b['name']]);

        $editing = (int) session('table_service_editor_until') > time();
        $allStaff = [];
        if ($editing) {
            $pinIds = array_column($staff, 'id');
            $loggedInId = (int) session('person_id');
            foreach ($employee->get_all()->getResultArray() as $person) {
                $personId = (int) $person['person_id'];
                $hasPin = in_array($personId, $pinIds, true);
                // The shared register login itself takes no orders.
                if ($personId !== $loggedInId || $hasPin) {
                    $allStaff[] = ['id' => $personId, 'name' => $nameOf($personId), 'hasPin' => $hasPin];
                }
            }
        }

        $showTimes = self::roleOf((int) session('person_id')) !== self::ROLE_WAITER;

        echo $this->renderView('map', [
            'tables'    => self::placeTables($tables, model(TableServiceLayout::class)->positions()),
            'staff'     => $staff,
            'allStaff'  => $allStaff,
            'editing'   => $editing,
            'serverNow' => date('Y-m-d H:i:s'),
            'tips'      => $tips,
            'tickets'   => [
                'print'   => $printTickets,
                'pending' => $pendingTickets,
                // Kitchen times are for whoever logged in as a manager or the owner, not the waiters' login.
                'done'    => $showTimes ? array_slice($doneTickets, 0, 10) : [],
                'average' => [
                    'count'   => $showTimes ? count($kitchenMinutes) : 0,
                    'minutes' => !$showTimes || empty($kitchenMinutes) ? 0 : (int) round(array_sum($kitchenMinutes) / count($kitchenMinutes)),
                ],
            ],
        ]);
    }

    /**
     * @return array{id: int, saleId: int, station: string, round: int, table: string, waiter: string, createdAt: string, doneAt: string|null, minutes: int|null}
     */
    private static function ticketForView(array $ticket): array
    {
        $doneAt = $ticket['done_at'] ?? null;

        return [
            'id'        => (int) $ticket['ticket_id'],
            'saleId'    => (int) $ticket['sale_id'],
            'station'   => $ticket['station'],
            'round'     => (int) $ticket['round'],
            'table'     => $ticket['table_name'],
            'waiter'    => $ticket['waiter_name'],
            'createdAt' => $ticket['created_at'],
            'doneAt'    => $doneAt,
            'minutes'   => $doneAt === null ? null : (int) round((strtotime($doneAt) - strtotime($ticket['created_at'])) / 60),
        ];
    }

    /**
     * @return array{name: string, detail: string, note: string, quantity: float}
     */
    private static function lineForView(array $line): array
    {
        return ['name' => $line['name'], 'detail' => $line['detail'], 'note' => $line['note'], 'quantity' => (float) $line['quantity']];
    }

    /**
     * A ticket quantity without trailing zeros, such as 2 or 1,5.
     */
    public static function formatQuantity(float $quantity): string
    {
        return rtrim(rtrim(number_format(abs($quantity), 3, ',', '.'), '0'), ',');
    }

    /**
     * Puts every dining table on the map: at its saved position, or else on a grid after the
     * placed ones. Delivery and take-away stay off the map.
     *
     * @param array<int, array{x: float, y: float}> $positions
     *
     * @return array{counters: list<array>, tables: list<array>}
     */
    public static function placeTables(array $tables, array $positions): array
    {
        $counters = [];
        $placed = [];
        $slot = 0;
        foreach ($tables as $table) {
            if ($table['counter']) {
                $counters[] = $table;

                continue;
            }

            if (isset($positions[$table['id']])) {
                $table += $positions[$table['id']];
            } else {
                $table['x'] = 6 + ($slot % 5) * 19;
                $table['y'] = 8 + intdiv($slot, 5) * 22;
                $slot++;
            }
            $placed[] = $table;
        }

        return ['counters' => $counters, 'tables' => $placed];
    }
}
