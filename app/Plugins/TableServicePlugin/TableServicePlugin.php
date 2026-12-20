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
use CodeIgniter\Events\Events;
use Config\Database;

/**
 * Table service on one shared register: tables are opened from a map, and every order is taken
 * under the waiter who typed their 4-digit PIN, so it stays theirs whoever charges it.
 */
class TableServicePlugin extends BasePlugin
{
    public const ROLE_OWNER = 'owner';
    public const ROLE_MANAGER = 'manager';
    public const ROLE_WAITER = 'waiter';

    // Delivery and take-away (OSPOS tables 1 and 2) are never occupied and take any number of orders.
    public const LAST_COUNTER_TABLE = 2;

    private const SESSION_ORDER = 'table_service_order';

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
        return '1.0.0';
    }

    public function registerEvents(): void
    {
        Events::on('view:sales_register_item_picker', $this->renderMap(...));
        Events::on('sale_suspended', $this->onSaleSuspended(...));
        Events::on('sale_completed', $this->onSaleCompleted(...));
    }

    public function getConfigView(): ?string
    {
        return null;
    }

    public function uninstall(): bool
    {
        $forge = Database::forge();
        foreach (['table_service_pins', 'table_service_layout', 'table_service_orders'] as $table) {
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
    }

    public function onSaleCompleted(int $saleId, int $saleType, array $pluginData = []): void
    {
        model(TableServiceOrder::class)->recordClosed($saleId);
        self::endOrder();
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
            echo $this->renderView('order', [
                'tableName'   => $dinnerTable->get_name((string) $order['table']),
                'waiterName'  => $nameOf($order['waiter']),
                'role'        => $order['role'],
                'cartIsEmpty' => $cartIsEmpty,
            ]);

            return;
        }

        $suspended = model(Sale::class)->get_all_suspended(NEW_ENTRY);
        $openedAt = model(TableServiceOrder::class)->openedAt(array_map('intval', array_column($suspended, 'sale_id')));
        $orders = [];
        foreach ($suspended as $sale) {
            $orders[(int) $sale['dinner_table_id']][] = [
                'saleId'   => (int) $sale['sale_id'],
                'waiterId' => (int) $sale['employee_id'],
                'waiter'   => $nameOf((int) $sale['employee_id']),
                'openedAt' => $openedAt[(int) $sale['sale_id']] ?? $sale['sale_time'],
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

        echo $this->renderView('map', [
            'tables'    => self::placeTables($tables, model(TableServiceLayout::class)->positions()),
            'staff'     => $staff,
            'allStaff'  => $allStaff,
            'editing'   => $editing,
            'serverNow' => date('Y-m-d H:i:s'),
        ]);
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
