<?php

namespace App\Database\Seeds;

use App\Models\Appconfig;
use App\Models\Dinner_table;
use App\Models\Employee;
use App\Models\Item;
use App\Models\Item_quantity;
use App\Models\Stock_location;
use CodeIgniter\CLI\CLI;
use CodeIgniter\Database\Seeder;
use RuntimeException;
use Transliterator;

/**
 * Sets up one Monster Fries branch. Each branch runs its own OSPOS installation and database,
 * so no branch can see another branch's sales, expenses or cash-ups.
 *
 *   MONSTER_FRIES_SEDE=san_gil php spark db:seed MonsterFriesSeeder
 *
 * Initial passwords come from MF_OWNER_PASSWORD, MF_ADMIN_PASSWORD and MF_MESERO_PASSWORD;
 * any that is not set is generated and printed once. MF_MESEROS adds one login per waiter
 * (comma-separated full names), each with a generated password. Safe to run more than once: existing
 * users, locations and items (matched by name) are left as they are.
 */
class MonsterFriesSeeder extends Seeder
{
    private const SEDES = [
        'san_gil' => [
            'name'    => 'San Gil',
            'slug'    => 'sangil',
            'address' => 'Cra 17 N 12-51 Villa Olímpica, San Gil',
            'phone'   => '302 866 0578',
        ],
        'barbosa' => [
            'name'    => 'Barbosa',
            'slug'    => 'barbosa',
            'address' => 'Carrera 9 # 14a-18, Barbosa',
            'phone'   => '312 322 6995',
        ],
    ];

    private const SETTINGS = [
        'website'             => 'instagram.com/monsterfriesoficial_',
        'return_policy'       => '¡Gracias por tu compra! Síguenos en @monsterfriesoficial_',
        'language_code'       => 'es-MX',
        'language'            => 'spanish',
        'number_locale'       => 'es_CO',
        'currency_code'       => 'COP',
        'currency_symbol'     => '$',
        'currency_decimals'   => '0',
        'cash_decimals'       => '0',
        'thousands_separator' => '1',
        'country_codes'       => 'co',
        'timezone'            => 'America/Bogota',
        'dateformat'          => 'd/m/Y',
        'timeformat'          => 'h:i A',
        'tax_included'        => '1',
        'receipt_show_description' => '0',
        'receipt_show_serialnumber' => '0',
        'theme'               => 'flatly',
    ];

    // Store-wide settings stay with the owner; a branch admin runs everything else.
    private const ADMIN_EXCLUDED_PERMISSIONS = ['config', 'plugins', 'taxes'];

    private const TABLE_COUNT = 10;

    // Tappable product tiles in the sales register, so waiters pick items without searching.
    private const MENU_GRID_PLUGIN = 'menu_grid';

    // Tapping a salchipapa or the build-your-own base asks for the potato base.
    private const BASE_CATEGORY = 'Base';
    private const BASE_TRIGGERS = ['Salchipapas', 'Base de papa'];

    // Toppings go with the latest "Base de papa", so two different builds stay apart in the order.
    private const BUILD_CATEGORY = 'Ármala a tu gusto';

    // Food goes in one cart line per unit so a single dish is removed with one tap; OSPOS keeps
    // serialized items on separate lines. Drinks still add up on one line.
    private const ONE_LINE_PER_UNIT_CATEGORIES = ['Salchipapas', 'Base', 'Ármala a tu gusto'];

    // Dish photos bundled with the image, named after the item (e.g. combo-monstrico.jpg).
    private const PICTURES_SOURCE = 'images/monsterfries/menu/';
    private const PICTURES_TARGET = 'uploads/item_pics/';

    // A waiter only takes orders: no reports, catalog, deletions or price changes.
    private const MESERO_PERMISSIONS = ['home', 'sales'];

    // Salchipapas let the customer pick criolla or francesa at no charge; OSPOS has no
    // per-line modifiers, so the base is rung up as a $0 item that prints on the ticket.
    private const MENU = [
        'Salchipapas' => [
            ['CHILIMONSTER', 32900, 'Papas de tu elección bañadas en salsas de la casa, con salchicha, carne desmechada, guacamole, pico de gallo y tostacos picantes.'],
            ['CAMPIMONSTER', 29900, 'Papas de tu elección bañadas en salsas de la casa, con salchicha, queso gratinado, pulled pork y maduritos.'],
            ['COSTIMONSTER', 34900, 'Papas de tu elección bañadas en salsa de la casa, con salchicha, queso gratinado, tocineta y costillitas de cerdo sin hueso en salsa bbq.'],
            ['CHICKENMONSTER', 30900, 'Papas de tu elección bañadas en salsas de la casa, con chorizo, queso gratinado, pollo desmechado en tártara, papa ripio y maíz dulce.'],
            ['COMBO MONSTRICO', 26900, 'Papitas a la francesa bañadas en salsas de la casa, con queso gratinado, salchicha, nuggets de pollo, jugo en caja y juguete sorpresa.'],
            ['FILIMONSTER', 59900, '¡Ideal para compartir! Papas de tu elección con chorizo ahumado, pulled pork, chicharrón carnudo, pechuga en trozos, costilla de cerdo sin hueso y huevos de codorniz.'],
            ['MONSTERGIL', 33900, 'Papas de tu elección con salchicha, queso gratinado, morrongo (carne y pechuga en trozos en salsa bbq y cebolla grillé) y huevitos de codorniz.'],
            ['PORKIMONSTER', 35900, 'Papas de tu elección bañadas en salsas de la casa, con salchicha, queso gratinado, chicharrón carnudo, guacamole y limón.'],
            ['CHORIMONSTER', 25900, 'Papas de tu elección bañadas en salsas de la casa, con queso gratinado, salchicha ahumada y chorizo.'],
        ],
        'Base' => [
            ['Base papa criolla', 0, 'Base sin costo adicional para salchipapas.'],
            ['Base papa francesa', 0, 'Base sin costo adicional para salchipapas.'],
        ],
        'Ármala a tu gusto' => [
            ['Base de papa', 10000, ''],
            ['Salchicha', 6000, ''],
            ['Salchicha ranchera', 8900, ''],
            ['Tocineta', 6000, ''],
            ['Chorizo', 6000, ''],
            ['Pollo desmechado', 9000, ''],
            ['Pulled Pork', 9000, ''],
            ['Morrongo', 13000, ''],
            ['Carne en trozos', 9000, ''],
            ['Pechuga en trozos', 9000, ''],
            ['Chicharrón carnudo', 14000, ''],
            ['Costillas de cerdo en bbq', 12000, ''],
            ['Nuggets de pollo', 8900, ''],
            ['Carne desmechada', 9000, ''],
            ['Huevitos de codorniz', 5000, ''],
            ['Queso gratinado', 5000, ''],
            ['Guacamole', 7000, ''],
            ['Pico de gallo', 2000, ''],
            ['Maíz dulce', 4000, ''],
            ['Tostacos', 3000, ''],
            ['Maduritos', 5000, ''],
            ['Papa ripio', 2500, ''],
            ['Cebolla grillé', 2500, ''],
            ['Sour Cream', 3000, ''],
            ['Salsa x3', 2500, ''],
            ['Limón', 1000, ''],
        ],
        'Sodas' => [
            ['Soda de verano', 9500, 'Reducción de vino tinto, canela, sirope de naranja y limón.'],
            ['Soda frutos amarillos', 9500, 'Infusión de maracuyá y naranja.'],
        ],
        'Granizados' => [
            ['Granizado Maracumango', 9500, ''],
            ['Granizado Frutos tropicales', 9500, ''],
            ['Granizado Maracuyá', 9000, ''],
            ['Granizado de limón', 6000, ''],
        ],
        'Bebidas' => [
            ['Coca Cola 400', 5000, ''],
            ['Coca Cola Zero', 5000, ''],
            ['Sprite 400', 5000, ''],
            ['Cuatro 400', 5000, ''],
            ['Soda Bretaña', 4500, ''],
            ['Soda con limón', 5000, ''],
            ['Zumo de limón', 1500, ''],
            ['Agua sin gas', 4000, ''],
            ['Quatro 1.5Lt', 9900, ''],
            ['Coca Cola 1.5 Lt', 9900, ''],
        ],
    ];

    public function run(): void
    {
        $sedeKey = (string) getenv('MONSTER_FRIES_SEDE');
        if (!isset(self::SEDES[$sedeKey])) {
            throw new RuntimeException('Set MONSTER_FRIES_SEDE to one of: ' . implode(', ', array_keys(self::SEDES)));
        }
        $sede = self::SEDES[$sedeKey];

        $locationId = $this->seedLocation($sede['name']);
        $this->seedSettings($sede);
        $this->seedMenu($locationId);
        $this->seedPictures();
        $this->seedLineSplitting();
        $this->seedTables();
        $this->seedEmployees($sede);

        $pluginManager = service('pluginManager');
        if (!$pluginManager->enablePlugin(self::MENU_GRID_PLUGIN)
            || !$pluginManager->setSetting(self::MENU_GRID_PLUGIN, 'choice_category', self::BASE_CATEGORY)
            || !$pluginManager->setSetting(self::MENU_GRID_PLUGIN, 'choice_triggers', json_encode(self::BASE_TRIGGERS, JSON_UNESCAPED_UNICODE))
            || !$pluginManager->setSetting(self::MENU_GRID_PLUGIN, 'build_category', self::BUILD_CATEGORY)) {
            throw new RuntimeException('Could not set up the product grid plugin.');
        }
    }

    private function seedLocation(string $locationName): int
    {
        $stockLocation = model(Stock_location::class);
        $existing = array_column($stockLocation->getUndeleted(), 'location_id', 'location_name');

        if (isset($existing[$locationName])) {
            return (int) $existing[$locationName];
        }

        // A fresh install ships with a single location called "stock": it becomes the branch.
        $locationId = isset($existing['stock']) ? (int) $existing['stock'] : NEW_ENTRY;
        $locationData = ['location_name' => $locationName];

        if (!$stockLocation->saveValue($locationData, $locationId)) {
            throw new RuntimeException("Could not save location {$locationName}.");
        }

        return $locationId === NEW_ENTRY ? (int) $locationData['location_id'] : $locationId;
    }

    private function seedSettings(array $sede): void
    {
        $settings = self::SETTINGS + [
            'company' => 'Monster Fries ' . $sede['name'],
            'address' => $sede['address'],
            'phone'   => $sede['phone'],
        ];

        if (!model(Appconfig::class)->batch_save($settings)) {
            throw new RuntimeException('Could not save the store settings.');
        }
    }

    private function seedMenu(int $locationId): void
    {
        $item = model(Item::class);
        $itemQuantity = model(Item_quantity::class);

        foreach (self::MENU as $category => $products) {
            foreach ($products as [$name, $price, $description]) {
                $alreadyThere = $this->db->table('items')
                    ->where('name', $name)
                    ->where('deleted', 0)
                    ->countAllResults() > 0;

                if ($alreadyThere) {
                    continue;
                }

                $itemData = [
                    'name'                  => $name,
                    'category'              => $category,
                    'description'           => $description,
                    'cost_price'            => '0.00',
                    'unit_price'            => number_format($price, 2, '.', ''),
                    'allow_alt_description' => 1,
                    'is_serialized'         => 0,
                    'stock_type'            => HAS_NO_STOCK,
                    'item_type'             => ITEM,
                ];

                if (!$item->save_value($itemData)) {
                    throw new RuntimeException("Could not save item {$name}.");
                }

                $itemQuantity->save_value(
                    ['item_id' => $itemData['item_id'], 'location_id' => $locationId, 'quantity' => 0],
                    $itemData['item_id'],
                    $locationId
                );
            }
        }
    }

    /**
     * Gives each item without a picture the bundled photo named after it. Pictures uploaded
     * later from the Items screen are never replaced.
     */
    private function seedPictures(): void
    {
        $item = model(Item::class);
        $items = $this->db->table('items')
            ->select('item_id, name')
            ->where('deleted', 0)
            ->groupStart()->where('pic_filename', null)->orWhere('pic_filename', '')->groupEnd()
            ->get()
            ->getResultArray();

        foreach ($items as $row) {
            $filename = trim(preg_replace('/[^a-z0-9.]+/', '-', Transliterator::create('Any-Latin; Latin-ASCII; Lower()')->transliterate($row['name'])), '-') . '.jpg';
            $source = FCPATH . self::PICTURES_SOURCE . $filename;

            if (!is_file($source)) {
                continue;
            }

            if (!is_dir(FCPATH . self::PICTURES_TARGET) || !copy($source, FCPATH . self::PICTURES_TARGET . $filename)) {
                throw new RuntimeException("Could not copy the picture {$filename}.");
            }

            $itemData = ['pic_filename' => $filename];
            if (!$item->save_value($itemData, (int) $row['item_id'])) {
                throw new RuntimeException("Could not set the picture of {$row['name']}.");
            }
        }
    }

    private function seedLineSplitting(): void
    {
        $item = model(Item::class);
        $rows = $this->db->table('items')
            ->select('item_id')
            ->where('deleted', 0)
            ->where('is_serialized', 0)
            ->whereIn('category', self::ONE_LINE_PER_UNIT_CATEGORIES)
            ->get()
            ->getResultArray();

        foreach ($rows as $row) {
            $itemData = ['is_serialized' => 1];
            if (!$item->save_value($itemData, (int) $row['item_id'])) {
                throw new RuntimeException("Could not split the cart lines of item {$row['item_id']}.");
            }
        }
    }

    /**
     * Waiters suspend each order on a table so the admin can charge it later. OSPOS never marks
     * tables 1 and 2 as occupied, so they hold any number of takeaway and delivery orders.
     */
    private function seedTables(): void
    {
        $dinnerTable = model(Dinner_table::class);
        $existing = array_column($dinnerTable->get_all()->getResultArray(), 'name', 'dinner_table_id');

        $renames = [1 => ['Delivery', 'Domicilio'], 2 => ['Take Away', 'Para llevar']];
        foreach ($renames as $tableId => [$defaultName, $name]) {
            if (($existing[$tableId] ?? null) === $defaultName && !$dinnerTable->save_value(['name' => $name], $tableId)) {
                throw new RuntimeException("Could not rename table {$defaultName}.");
            }
        }

        for ($number = 1; $number <= self::TABLE_COUNT; $number++) {
            $name = "Mesa {$number}";
            if (!in_array($name, $existing, true) && !$dinnerTable->save_value(['name' => $name], NEW_ENTRY)) {
                throw new RuntimeException("Could not create {$name}.");
            }
        }

        if (!model(Appconfig::class)->batch_save(['dinner_table_enable' => '1'])) {
            throw new RuntimeException('Could not enable tables.');
        }
    }

    private function seedEmployees(array $sede): void
    {
        $employee = model(Employee::class);

        // Every permission with the menu group the installer gave the built-in administrator.
        $allGrants = $this->db->table('grants')
            ->select('permission_id, menu_group')
            ->where('person_id', 1)
            ->get()
            ->getResultArray();

        $locationPermission = 'sales_' . str_replace(' ', '_', $sede['name']);

        $adminGrants = array_values(array_filter(
            $allGrants,
            fn (array $grant): bool => !in_array($grant['permission_id'], self::ADMIN_EXCLUDED_PERMISSIONS, true)
        ));

        $meseroGrants = array_values(array_filter(
            $allGrants,
            fn (array $grant): bool => in_array($grant['permission_id'], [...self::MESERO_PERMISSIONS, $locationPermission], true)
        ));

        // The built-in administrator (person 1) always has full access in OSPOS: it becomes the owner,
        // and its well-known default login is replaced.
        $owner = $this->db->table('employees')->where('person_id', 1)->get()->getRowArray();
        if ($owner !== null && $owner['username'] === 'admin') {
            $this->saveEmployee($employee, 1, 'owner', 'Dueño', 'Monster Fries', 'MF_OWNER_PASSWORD', []);
        }

        $this->saveEmployee($employee, NEW_ENTRY, 'admin.' . $sede['slug'], 'Administrador', $sede['name'], 'MF_ADMIN_PASSWORD', $adminGrants);
        $this->saveEmployee($employee, NEW_ENTRY, 'mesero.' . $sede['slug'], 'Mesero', $sede['name'], 'MF_MESERO_PASSWORD', $meseroGrants);

        // One login per waiter, so the employee reports show what each of them sold:
        // MF_MESEROS="Juan Pérez,Ana Gómez" creates juan.perez.sangil and ana.gomez.sangil.
        foreach (array_filter(array_map('trim', explode(',', (string) getenv('MF_MESEROS')))) as $fullName) {
            $nameParts = preg_split('/\s+/', $fullName, 2);
            $usernameBase = trim(preg_replace('/[^a-z0-9]+/', '.', Transliterator::create('Any-Latin; Latin-ASCII; Lower()')->transliterate($fullName)), '.');
            if ($usernameBase === '') {
                throw new RuntimeException("Cannot build a username from the waiter name \"{$fullName}\".");
            }

            $this->saveEmployee($employee, NEW_ENTRY, $usernameBase . '.' . $sede['slug'], $nameParts[0], $nameParts[1] ?? '', null, $meseroGrants);
        }
    }

    private function saveEmployee(Employee $employee, int $personId, string $username, string $firstName, string $lastName, ?string $passwordEnv, array $grants): void
    {
        if ($personId === NEW_ENTRY && $this->db->table('employees')->where('username', $username)->countAllResults() > 0) {
            return;
        }

        $password = $passwordEnv === null ? '' : (string) getenv($passwordEnv);
        if ($password === '') {
            $password = bin2hex(random_bytes(6));
            CLI::write("{$username}: {$password}", 'yellow');
        }

        $personData = [
            'first_name' => $firstName,
            'last_name'  => $lastName,
            'email'      => '',
        ];
        $employeeData = [
            'username'      => $username,
            'password'      => password_hash($password, PASSWORD_DEFAULT),
            'hash_version'  => 2,
            'language_code' => 'es-MX',
            'language'      => 'spanish',
        ];

        if (!$employee->save_employee($personData, $employeeData, $grants, $personId)) {
            throw new RuntimeException("Could not save employee {$username}.");
        }
    }
}
