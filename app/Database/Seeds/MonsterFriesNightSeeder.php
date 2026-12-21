<?php

namespace App\Database\Seeds;

use App\Models\Item_kit_items;
use App\Models\Item_quantity;
use App\Plugins\MenuGridPlugin\MenuGridPlugin;
use CodeIgniter\Database\Seeder;
use RuntimeException;

/**
 * Fills yesterday evening of one sede with made-up orders, expenses and a closed cash-up, so the
 * reports and the cash count can be tried with realistic numbers. It is for test installs only:
 * php spark db:seed MonsterFriesNightSeeder
 *
 * It does nothing when yesterday already has sales or a cash-up, so running it twice is harmless.
 */
class MonsterFriesNightSeeder extends Seeder
{
    // The same seed gives the same night every time.
    private const RANDOM_SEED = 20261219;

    private const OPEN_TIME = '16:30';
    private const FIRST_ORDER = '17:00';
    private const LAST_ORDER = '23:10';
    private const LAST_CHARGE = '23:45';
    private const CLOSE_TIME = '23:55';

    private const OPENING_CASH = 6677700.0;
    // Orders keep coming until sales (without tips or deliveries) reach this.
    private const TARGET_SALES = 4650000.0;
    // The counted cash falls this much short of what was expected.
    private const SHORTFALL = 9150.0;

    private const DISH_CATEGORY = 'Salchipapas';
    private const POTATO_CATEGORY = 'Base';
    private const BUILD_CATEGORY = 'Ármala a tu gusto';
    private const BUILD_BASE = 'Base de papa';
    private const DRINK_CATEGORIES = ['Bebidas', 'Granizados', 'Sodas'];
    private const NOT_A_DRINK = ['Zumo de limón'];
    private const TIP_ITEM = 'Propina voluntaria';
    private const DELIVERY_ITEM = 'Valor domicilio';
    private const DELIVERY_TABLE = 'Domicilio';
    private const TAKE_AWAY_TABLE = 'Para llevar';

    // Shares of each dish among orders (the big FILIMONSTER is ordered less).
    private const DISH_WEIGHTS = [
        'CHORIMONSTER'    => 14,
        'COSTIMONSTER'    => 14,
        'CHILIMONSTER'    => 12,
        'MONSTERGIL'      => 12,
        'PORKIMONSTER'    => 11,
        'CHICKENMONSTER'  => 11,
        'CAMPIMONSTER'    => 10,
        'COMBO MONSTRICO' => 8,
        'FILIMONSTER'     => 4,
    ];

    // Category, description, amount and time of each cash expense of the night.
    private const EXPENSES = [
        ['Compras a proveedores', 'Carnes y embutidos', 1850000, '17:20'],
        ['Compras a proveedores', 'Fruver', 620000, '17:40'],
        ['Compras a proveedores', 'Lácteos y abarrotes', 540000, '18:05'],
        ['Compras a proveedores', 'Coca-Cola FEMSA', 486500, '18:30'],
        ['Servicios y gas', 'Pipa de gas', 190000, '19:10'],
        ['Varios', 'Bolsas y servilletas', 120000, '20:15'],
        ['Pago de turnos', 'Turnos de meseros y cocina', 1080000, '23:40'],
    ];

    private string $day;
    private int $locationId;
    private int $cashierId;
    /** @var array<int, string> employee id => name */
    private array $waiters = [];
    /** @var array<string, array<string, array>> category => name => item */
    private array $items = [];
    /** @var array<int, list<array>> sold item id => recipe */
    private array $recipes = [];
    /** @var array<int, float> sold item id => cost of one */
    private array $recipeCosts = [];
    /** @var array<string, int> table name => id */
    private array $tables = [];
    private string $cash;
    private string $transfer;
    private string $wallet;

    public function run(): void
    {
        $settings = $this->settings();
        date_default_timezone_set($settings['timezone'] ?? 'America/Bogota');
        service('language')->setLocale($settings['language_code'] ?? 'es-MX');
        $this->cash = lang('Sales.cash');
        $this->transfer = lang('Sales.bank_transfer');
        $this->wallet = lang('Sales.wallet');

        $this->day = date('Y-m-d', strtotime('yesterday'));
        if ($this->dayIsTaken()) {
            echo "{$this->day} ya tiene ventas o un cierre de caja; no se simula otra noche." . PHP_EOL;

            return;
        }

        $this->load();
        mt_srand(self::RANDOM_SEED);

        $this->db->transStart();
        $sales = $this->seedOrders();
        $expenses = $this->seedExpenses();
        $this->seedCashup($expenses);
        $this->db->transComplete();

        if (!$this->db->transStatus()) {
            throw new RuntimeException('Could not save the simulated night.');
        }

        echo "Noche del {$this->day}: {$sales['orders']} pedidos, ventas $" . number_format($sales['total'], 0, ',', '.') . PHP_EOL;
    }

    /**
     * @return array<string, string>
     */
    private function settings(): array
    {
        $rows = $this->db->table('app_config')->whereIn('key', ['timezone', 'language_code'])->get()->getResultArray();

        return array_column($rows, 'value', 'key');
    }

    private function dayIsTaken(): bool
    {
        [$start, $end] = [$this->day . ' 00:00:00', $this->day . ' 23:59:59'];

        return $this->db->table('sales')->where('sale_time >=', $start)->where('sale_time <=', $end)->countAllResults() > 0
            || $this->db->table('cash_up')->where('open_date >=', $start)->where('open_date <=', $end)->where('deleted', 0)->countAllResults() > 0;
    }

    private function load(): void
    {
        $location = $this->db->table('stock_locations')->where('deleted', 0)->orderBy('location_id')->get()->getRowArray();
        if ($location === null) {
            throw new RuntimeException('There is no stock location.');
        }
        $this->locationId = (int) $location['location_id'];

        $cashier = $this->db->table('employees')->where('deleted', 0)->like('username', 'admin.', 'after')->get()->getRowArray();
        if ($cashier === null) {
            throw new RuntimeException('There is no admin.* employee to charge the orders.');
        }
        $this->cashierId = (int) $cashier['person_id'];

        $waiters = $this->db->table('table_service_pins AS pins')
            ->select('employees.person_id, people.first_name, people.last_name')
            ->join('employees', 'employees.person_id = pins.employee_id')
            ->join('people', 'people.person_id = employees.person_id')
            ->where('employees.deleted', 0)
            ->where('employees.username !=', 'owner')
            ->notLike('employees.username', 'admin.', 'after')
            ->get()
            ->getResultArray();
        foreach ($waiters as $waiter) {
            $this->waiters[(int) $waiter['person_id']] = trim($waiter['first_name'] . ' ' . $waiter['last_name']);
        }
        if ($this->waiters === []) {
            $this->waiters[$this->cashierId] = 'Caja';
        }

        $items = $this->db->table('items')->where('deleted', 0)->get()->getResultArray();
        foreach ($items as $item) {
            $this->items[$item['category']][$item['name']] = $item;
        }

        $kits = $this->db->table('item_kits')->select('item_kit_id, item_id')->where('item_id IS NOT NULL')->get()->getResultArray();
        $costs = array_map('floatval', array_column($items, 'cost_price', 'item_id'));
        foreach ($kits as $kit) {
            $this->recipes[(int) $kit['item_id']] = model(Item_kit_items::class)->get_info((int) $kit['item_kit_id']);
        }
        $this->recipeCosts = MenuGridPlugin::recipeCosts($this->recipes, $costs);

        $tables = $this->db->table('dinner_tables')->where('deleted', 0)->get()->getResultArray();
        $this->tables = array_map('intval', array_column($tables, 'dinner_table_id', 'name'));

        foreach ([self::DISH_CATEGORY, self::POTATO_CATEGORY, self::BUILD_CATEGORY] as $category) {
            if (empty($this->items[$category])) {
                throw new RuntimeException("The menu has no {$category}; run MonsterFriesSeeder first.");
            }
        }
    }

    /**
     * @return array{orders: int, total: float}
     */
    private function seedOrders(): array
    {
        $minute = $this->minutes(self::FIRST_ORDER);
        $lastOrder = $this->minutes(self::LAST_ORDER);
        $salesTotal = 0.0;
        $orders = 0;

        while ($salesTotal < self::TARGET_SALES && $minute <= $lastOrder) {
            $salesTotal += $this->seedOrder($minute);
            $orders++;
            $minute += mt_rand(3, 8);
        }

        return ['orders' => $orders, 'total' => $salesTotal];
    }

    /**
     * Saves one charged order taken at the given minute of the day and returns what it sold,
     * without tip or delivery.
     */
    private function seedOrder(int $minute): float
    {
        $kind = mt_rand(1, 100);
        $tableName = match (true) {
            $kind <= 15 => self::DELIVERY_TABLE,
            $kind <= 30 => self::TAKE_AWAY_TABLE,
            default     => 'Mesa ' . mt_rand(1, 10),
        };
        $atTable = str_starts_with($tableName, 'Mesa');
        $people = $atTable ? mt_rand(1, 4) : mt_rand(1, 2);

        $lines = [];
        for ($person = 0; $person < $people; $person++) {
            if (mt_rand(1, 100) <= 12) {
                $lines[] = $this->item(self::BUILD_CATEGORY, self::BUILD_BASE);
                $lines[] = $this->potato();
                foreach ($this->pick(array_keys(array_diff_key($this->items[self::BUILD_CATEGORY], [self::BUILD_BASE => true, 'Salsa x3' => true])), 3) as $topping) {
                    $lines[] = $this->item(self::BUILD_CATEGORY, $topping);
                }
            } else {
                $lines[] = $this->item(self::DISH_CATEGORY, $this->weighted(self::DISH_WEIGHTS));
                $lines[] = $this->potato();
            }

            if (mt_rand(1, 100) <= 85) {
                $lines[] = $this->drink();
            }
        }

        $sales = array_sum(array_map(static fn (array $item): float => (float) $item['unit_price'], $lines));
        $tip = $atTable && mt_rand(1, 100) <= 25 ? round($sales * 0.10, -2) : 0.0;
        if ($tip > 0) {
            $lines[] = ['unit_price' => (string) $tip] + $this->item('Propina', self::TIP_ITEM);
        }
        if ($tableName === self::DELIVERY_TABLE && isset($this->items['Domicilio'][self::DELIVERY_ITEM])) {
            $lines[] = $this->item('Domicilio', self::DELIVERY_ITEM);
        }

        $total = array_sum(array_map(static fn (array $item): float => (float) $item['unit_price'], $lines));
        $waiterId = (int) array_rand($this->waiters);
        $openedAt = $this->at($minute);
        $chargedAt = $this->at(min($minute + ($atTable ? mt_rand(35, 70) : mt_rand(15, 30)), $this->minutes(self::LAST_CHARGE)));

        $this->db->table('sales')->insert([
            'sale_time'         => $chargedAt,
            'customer_id'       => null,
            'employee_id'       => $waiterId,
            'comment'           => '',
            'sale_status'       => COMPLETED,
            'invoice_number'    => null,
            'quote_number'      => null,
            'work_order_number' => null,
            'dinner_table_id'   => $this->tables[$tableName] ?? null,
            'sale_type'         => SALE_TYPE_POS,
        ]);
        $saleId = (int) $this->db->insertID();

        $this->seedLines($saleId, $lines, $chargedAt);
        $this->seedPayments($saleId, $total, $tableName === self::DELIVERY_TABLE, $chargedAt);
        $this->seedTableService($saleId, $lines, $tableName, $waiterId, $openedAt, $minute, $chargedAt, $tip);

        return $sales;
    }

    private function seedLines(int $saleId, array $lines, string $chargedAt): void
    {
        $soldLines = [];
        foreach ($lines as $index => $item) {
            $itemId = (int) $item['item_id'];
            $line = [
                'sale_id'            => $saleId,
                'item_id'            => $itemId,
                'description'        => '',
                'serialnumber'       => '',
                'line'               => $index + 1,
                'quantity_purchased' => '1.000',
                'item_cost_price'    => number_format($this->recipeCosts[$itemId] ?? (float) $item['cost_price'], 2, '.', ''),
                'item_unit_price'    => number_format((float) $item['unit_price'], 2, '.', ''),
                'discount'           => '0.00',
                'discount_type'      => PERCENT,
                'item_location'      => $this->locationId,
                'print_option'       => PRINT_ALL,
            ];
            $this->db->table('sales_items')->insert($line);
            $soldLines[] = $line;

            if ((int) $item['stock_type'] === HAS_STOCK) {
                $this->takeStock($itemId, 1.0, 'POS ' . $saleId, $chargedAt);
            }
        }

        $recipes = array_map(
            static fn (array $recipe): array => array_filter($recipe, static fn (array $component): bool => (int) $component['stock_type'] === HAS_STOCK),
            $this->recipes
        );
        foreach (MenuGridPlugin::ingredientUsage($soldLines, $recipes) as $use) {
            $this->takeStock($use['item_id'], $use['quantity'], MenuGridPlugin::recipeComment($saleId), $chargedAt);
        }
    }

    private function seedPayments(int $saleId, float $total, bool $delivery, string $chargedAt): void
    {
        $roll = mt_rand(1, 100);
        $digital = mt_rand(1, 100) <= 55 ? $this->wallet : $this->transfer;
        $payments = match (true) {
            $delivery && $roll <= 70    => [[$digital, $total]],
            $delivery                   => [[$this->cash, $total]],
            $roll <= 68                 => [[$this->cash, $total]],
            $roll <= 95                 => [[$digital, $total]],
            default                     => [[$this->cash, round($total / 2, -3)], [$digital, $total - round($total / 2, -3)]],
        };

        foreach ($payments as [$type, $amount]) {
            $this->db->table('sales_payments')->insert([
                'sale_id'         => $saleId,
                'payment_type'    => $type,
                'payment_amount'  => number_format($amount, 2, '.', ''),
                'cash_refund'     => '0.00',
                'cash_adjustment' => 0,
                'employee_id'     => $this->cashierId,
                'payment_time'    => $chargedAt,
                'reference_code'  => '',
            ]);
        }
    }

    /**
     * The table map's records of the order: when it was opened and charged, its kitchen and bar
     * tickets (with the time each was ready) and the waiter's tip.
     */
    private function seedTableService(int $saleId, array $lines, string $tableName, int $waiterId, string $openedAt, int $minute, string $chargedAt, float $tip): void
    {
        $this->db->table('table_service_orders')->insert([
            'sale_id'         => $saleId,
            'dinner_table_id' => $this->tables[$tableName] ?? null,
            'opened_at'       => $openedAt,
            'closed_at'       => $chargedAt,
        ]);

        $stations = ['kitchen' => [], 'bar' => []];
        $dish = null;
        foreach ($lines as $item) {
            if (in_array($item['category'], self::DRINK_CATEGORIES, true)) {
                $stations['bar'][] = [$item['name'], ''];
            } elseif ($item['category'] === self::POTATO_CATEGORY && $dish !== null) {
                $stations['kitchen'][$dish][1] = $item['name'];
            } elseif (in_array($item['category'], [self::DISH_CATEGORY, self::BUILD_CATEGORY], true)) {
                $stations['kitchen'][] = [$item['name'], ''];
                $dish = array_key_last($stations['kitchen']);
            }
        }

        foreach ($stations as $station => $units) {
            if ($units === []) {
                continue;
            }

            $sentAt = $minute + 2;
            $this->db->table('table_service_tickets')->insert([
                'sale_id'     => $saleId,
                'station'     => $station,
                'round'       => 1,
                'table_name'  => $tableName,
                'waiter_name' => $this->waiters[$waiterId],
                'created_at'  => $this->at($sentAt),
                'done_at'     => $this->at($sentAt + ($station === 'kitchen' ? mt_rand(9, 24) : mt_rand(2, 6))),
            ]);
            $ticketId = (int) $this->db->insertID();

            foreach (array_values($units) as $index => [$name, $detail]) {
                $this->db->table('table_service_ticket_lines')->insert([
                    'ticket_id' => $ticketId,
                    'sale_id'   => $saleId,
                    'station'   => $station,
                    'unit_key'  => $saleId . ':' . $station . ':' . $index,
                    'name'      => $name,
                    'detail'    => $detail,
                    'note'      => '',
                    'quantity'  => '1.000',
                ]);
            }
        }

        if ($tip > 0) {
            $this->db->table('table_service_tips')->insert([
                'sale_id'     => $saleId,
                'employee_id' => $waiterId,
                'amount'      => number_format($tip, 2, '.', ''),
                'created_at'  => $chargedAt,
            ]);
        }
    }

    /**
     * @return float what was paid in cash
     */
    private function seedExpenses(): float
    {
        $categories = array_column(
            $this->db->table('expense_categories')->where('deleted', 0)->get()->getResultArray(),
            'expense_category_id',
            'category_name'
        );

        $total = 0.0;
        foreach (self::EXPENSES as [$category, $description, $amount, $time]) {
            if (!isset($categories[$category])) {
                throw new RuntimeException("There is no expense category {$category}; run MonsterFriesSeeder first.");
            }

            $this->db->table('expenses')->insert([
                'date'                => $this->at($this->minutes($time)),
                'amount'              => number_format($amount, 2, '.', ''),
                'payment_type'        => $this->cash,
                'expense_category_id' => (int) $categories[$category],
                'description'         => $description,
                'employee_id'         => $this->cashierId,
                'deleted'             => 0,
                'supplier_tax_code'   => null,
                'tax_amount'          => '0.00',
                'supplier_id'         => null,
            ]);
            $total += $amount;
        }

        return $total;
    }

    private function seedCashup(float $cashExpenses): void
    {
        [$openDate, $closeDate] = [$this->at($this->minutes(self::OPEN_TIME)), $this->at($this->minutes(self::CLOSE_TIME))];
        $cashPaid = (float) ($this->db->table('sales_payments AS payments')
            ->select('SUM(payments.payment_amount - payments.cash_refund) AS amount')
            ->join('sales', 'sales.sale_id = payments.sale_id')
            ->where('sales.sale_time >=', $openDate)
            ->where('sales.sale_time <=', $closeDate)
            ->where('payments.payment_type', $this->cash)
            ->get()
            ->getRowArray()['amount'] ?? 0);
        $counted = self::OPENING_CASH + $cashPaid - $cashExpenses - self::SHORTFALL;

        $this->db->table('cash_up')->insert([
            'open_date'            => $openDate,
            'close_date'           => $closeDate,
            'open_amount_cash'     => number_format(self::OPENING_CASH, 2, '.', ''),
            'transfer_amount_cash' => '0.00',
            'note'                 => 0,
            'closed_amount_cash'   => number_format($counted, 2, '.', ''),
            'closed_amount_card'   => '0.00',
            'closed_amount_check'  => '0.00',
            'closed_amount_due'    => '0.00',
            'closed_amount_total'  => number_format($counted - self::OPENING_CASH, 2, '.', ''),
            'description'          => 'Noche de prueba',
            'open_employee_id'     => $this->cashierId,
            'close_employee_id'    => $this->cashierId,
            'deleted'              => 0,
        ]);
    }

    private function takeStock(int $itemId, float $quantity, string $comment, string $date): void
    {
        if (!model(Item_quantity::class)->changeQuantity($itemId, $this->locationId, -$quantity)) {
            throw new RuntimeException("Could not take item {$itemId} out of stock.");
        }

        $this->db->table('inventory')->insert([
            'trans_date'      => $date,
            'trans_items'     => $itemId,
            'trans_user'      => $this->cashierId,
            'trans_location'  => $this->locationId,
            'trans_comment'   => $comment,
            'trans_inventory' => -$quantity,
        ]);
    }

    private function item(string $category, string $name): array
    {
        $item = $this->items[$category][$name] ?? null;
        if ($item === null) {
            throw new RuntimeException("There is no item {$name} in {$category}.");
        }

        return $item;
    }

    private function potato(): array
    {
        return $this->item(self::POTATO_CATEGORY, mt_rand(1, 100) <= 40 ? 'Base papa criolla' : 'Base papa francesa');
    }

    private function drink(): array
    {
        $drinks = [];
        foreach (self::DRINK_CATEGORIES as $category) {
            foreach ($this->items[$category] ?? [] as $name => $item) {
                if (!in_array($name, self::NOT_A_DRINK, true)) {
                    $drinks[] = $item;
                }
            }
        }

        return $drinks[mt_rand(0, count($drinks) - 1)];
    }

    /**
     * @param array<string, int> $weights
     */
    private function weighted(array $weights): string
    {
        $roll = mt_rand(1, array_sum($weights));
        foreach ($weights as $name => $weight) {
            $roll -= $weight;
            if ($roll <= 0) {
                return $name;
            }
        }

        return (string) array_key_last($weights);
    }

    /**
     * @param list<string> $names
     *
     * @return list<string>
     */
    private function pick(array $names, int $count): array
    {
        $picked = [];
        while (count($picked) < min($count, count($names))) {
            $picked[$names[mt_rand(0, count($names) - 1)]] = true;
        }

        return array_keys($picked);
    }

    private function minutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $time));

        return $hours * 60 + $minutes;
    }

    private function at(int $minute): string
    {
        return sprintf('%s %02d:%02d:00', $this->day, intdiv($minute, 60), $minute % 60);
    }
}
