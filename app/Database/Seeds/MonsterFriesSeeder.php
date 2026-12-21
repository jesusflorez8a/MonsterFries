<?php

namespace App\Database\Seeds;

use App\Models\Appconfig;
use App\Models\Dinner_table;
use App\Models\Employee;
use App\Models\Expense_category;
use App\Models\Inventory;
use App\Models\Item;
use App\Models\Item_kit;
use App\Models\Item_kit_items;
use App\Models\Item_quantity;
use App\Models\Stock_location;
use App\Models\Supplier;
use App\Plugins\TableServicePlugin\Models\TableServicePin;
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
 * Initial passwords come from MF_OWNER_PASSWORD, MF_ADMIN_PASSWORD, MF_MESERO_PASSWORD and
 * MF_CAJA_PASSWORD; any that is not set is generated and printed once. MF_MESEROS adds one login per
 * waiter (comma-separated full names), each with a generated password. Everyone but the shared
 * register login gets a 4-digit PIN for the table map, generated and printed once. Safe to run more
 * than once: existing users, PINs, locations and items (matched by name) are left as they are.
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
        'receipt_show_description' => '1',
        'receipt_show_serialnumber' => '0',
        // Receiving at a new cost averages it with the stock on hand, so recipe costs follow purchases.
        'receiving_calculate_average_price' => '1',
        'theme'               => 'flatly',
    ];

    // Store-wide settings stay with the owner; a branch admin runs everything else.
    private const ADMIN_EXCLUDED_PERMISSIONS = ['config', 'plugins', 'taxes'];

    private const TABLE_COUNT = 10;

    // Tappable product tiles in the sales register, so waiters pick items without searching.
    private const MENU_GRID_PLUGIN = 'menu_grid';

    // Tables are opened from a map on one shared register login, under each waiter's PIN.
    private const TABLE_SERVICE_PLUGIN = 'table_service';

    // Drinks go out on the bar ticket; everything else on the kitchen ticket.
    private const BAR_CATEGORIES = ['Bebidas', 'Granizados', 'Sodas'];
    private const BUILD_STARTS = ['Base de papa'];

    // Added when charging, never from the grid, never taxed, and credited to the waiter.
    private const TIP_ITEM = 'Propina voluntaria';
    private const TIP_CATEGORY = 'Propina';

    // What a delivery costs the customer, charged as its own line so the cash count sets it apart.
    private const DELIVERY_ITEM = 'Valor domicilio';
    private const DELIVERY_CATEGORY = 'Domicilio';
    private const DELIVERY_PRICE = '4500.00';

    private const CASH_COUNT_PLUGIN = 'cash_count';

    private const EXPENSE_CATEGORIES = [
        'Compras a proveedores' => 'Carnes, fruver, lácteos, bebidas y empaques',
        'Pago de turnos'        => 'Meseros, cocina y domiciliarios',
        'Servicios y gas'       => 'Gas, luz, agua e internet',
        'Varios'                => 'Gastos menores',
    ];
    private const TIP_PERCENT = '10';

    // Payment types (by Sales language key) hidden at the register, or shown under a local name.
    // Purchases are paid in cash, by card or transfer, or owed to the supplier.
    private const RECEIVING_PAYMENT_TYPES = ['check' => null, 'due' => 'A crédito (por pagar)', 'wallet' => 'Nequi / Daviplata'];

    private const PAYMENT_TYPES = ['check' => null, 'due' => null, 'giftcard' => null, 'rewards' => null, 'wallet' => 'Nequi / Daviplata'];

    // Tapping a salchipapa or the build-your-own base asks for the potato base.
    private const BASE_CATEGORY = 'Base';
    private const BASE_TRIGGERS = ['Salchipapas', 'Base de papa'];

    // Toppings go with the latest "Base de papa", so two different builds stay apart in the order.
    private const BUILD_CATEGORY = 'Ármala a tu gusto';

    // Food goes in one cart line per unit so a single dish is removed with one tap; OSPOS keeps
    // serialized items on separate lines. Drinks still add up on one line.
    private const ONE_LINE_PER_UNIT_CATEGORIES = ['Salchipapas', 'Base', 'Ármala a tu gusto'];

    /**
     * The "Ármala a tu gusto" options are the portions every dish is made of: they are stocked,
     * sold on their own at their price, and used by the recipes. The potato options are the
     * potato portion of each dish. Costs are Colombian reference costs to be adjusted in Items;
     * the starting stock is a placeholder for testing.
     */
    private const ARRIVAL_COMMENT = 'Alta del artículo';
    private const PORTION_STOCK = 100;
    private const PORTION_REORDER_LEVEL = 20;
    private const PORTIONS = [
        'Base papa criolla'         => 2200,
        'Base papa francesa'        => 1800,
        'Salchicha'                 => 2000,
        'Salchicha ranchera'        => 3200,
        'Tocineta'                  => 2400,
        'Chorizo'                   => 2200,
        'Pollo desmechado'          => 3000,
        'Pulled Pork'               => 3500,
        'Morrongo'                  => 4800,
        'Carne en trozos'           => 3600,
        'Pechuga en trozos'         => 3000,
        'Chicharrón carnudo'        => 5200,
        'Costillas de cerdo en bbq' => 4800,
        'Nuggets de pollo'          => 3000,
        'Carne desmechada'          => 3500,
        'Huevitos de codorniz'      => 1500,
        'Queso gratinado'           => 1800,
        'Guacamole'                 => 2200,
        'Pico de gallo'             => 600,
        'Maíz dulce'                => 1200,
        'Tostacos'                  => 800,
        'Maduritos'                 => 1300,
        'Papa ripio'                => 700,
        'Cebolla grillé'            => 500,
        'Sour Cream'                => 900,
        'Limón'                     => 300,
    ];

    /**
     * Ingredients that are never sold on their own, kept out of the grid.
     */
    private const INGREDIENT_CATEGORY = 'Ingredientes';
    private const INGREDIENTS = [
        'Porción salsas de la casa'       => 500,
        'Jugo en caja'                    => 1600,
        'Juguete sorpresa'                => 2500,
        'Porción pulpa de maracuyá'       => 1500,
        'Porción pulpa de mango'          => 1300,
        'Porción pulpa frutos tropicales' => 1500,
        'Porción pulpa frutos amarillos'  => 1500,
        'Porción jarabe soda de verano'   => 1000,
        'Porción hielo'                   => 300,
    ];

    /**
     * Drinks sold as they come are stocked by the unit, so selling one takes it out of stock
     * and voiding the sale puts it back.
     */
    private const BOTTLED_STOCK = 48;
    private const BOTTLED_REORDER_LEVEL = 12;
    private const BOTTLED = [
        'Coca Cola 400'    => 2300,
        'Coca Cola Zero'   => 2300,
        'Sprite 400'       => 2100,
        'Cuatro 400'       => 2100,
        'Soda Bretaña'     => 1900,
        'Agua sin gas'     => 1200,
        'Quatro 1.5Lt'     => 4300,
        'Coca Cola 1.5 Lt' => 5200,
    ];

    /**
     * Separate portion items an earlier version created for the "Ármala a tu gusto" options;
     * they are replaced by the options themselves.
     */
    private const LEGACY_PORTIONS = [
        'Porción papa francesa', 'Porción papa criolla', 'Porción salchicha', 'Porción salchicha ranchera',
        'Porción tocineta', 'Porción chorizo', 'Porción pollo desmechado', 'Porción pulled pork',
        'Porción carne en trozos', 'Porción pechuga en trozos', 'Porción chicharrón carnudo', 'Porción costillas bbq',
        'Porción nuggets de pollo', 'Porción carne desmechada', 'Porción huevitos de codorniz', 'Porción queso gratinado',
        'Porción guacamole', 'Porción pico de gallo', 'Porción maíz dulce', 'Porción tostacos', 'Porción maduritos',
        'Porción papa ripio', 'Porción cebolla grillé', 'Porción sour cream', 'Porción limón',
    ];

    /**
     * One kit per dish made of portions, named like it. Its cost is the sum of its portions and
     * its selling price is the dish's. The potato comes from the potato option picked with each
     * dish, so dishes list everything but the potato.
     */
    private const RECIPES = [
        'CHILIMONSTER'                => ['Porción salsas de la casa' => 1, 'Salchicha' => 1, 'Carne desmechada' => 1, 'Guacamole' => 1, 'Pico de gallo' => 1, 'Tostacos' => 1],
        'CAMPIMONSTER'                => ['Porción salsas de la casa' => 1, 'Salchicha' => 1, 'Queso gratinado' => 1, 'Pulled Pork' => 1, 'Maduritos' => 1],
        'COSTIMONSTER'                => ['Porción salsas de la casa' => 1, 'Salchicha' => 1, 'Queso gratinado' => 1, 'Tocineta' => 1, 'Costillas de cerdo en bbq' => 1],
        'CHICKENMONSTER'              => ['Porción salsas de la casa' => 1, 'Chorizo' => 1, 'Queso gratinado' => 1, 'Pollo desmechado' => 1, 'Papa ripio' => 1, 'Maíz dulce' => 1],
        'COMBO MONSTRICO'             => ['Porción salsas de la casa' => 1, 'Queso gratinado' => 1, 'Salchicha' => 1, 'Nuggets de pollo' => 1, 'Jugo en caja' => 1, 'Juguete sorpresa' => 1],
        'FILIMONSTER'                 => ['Chorizo' => 2, 'Pulled Pork' => 2, 'Chicharrón carnudo' => 2, 'Pechuga en trozos' => 2, 'Costillas de cerdo en bbq' => 2, 'Huevitos de codorniz' => 2],
        'MONSTERGIL'                  => ['Salchicha' => 1, 'Queso gratinado' => 1, 'Morrongo' => 1, 'Huevitos de codorniz' => 1],
        'PORKIMONSTER'                => ['Porción salsas de la casa' => 1, 'Salchicha' => 1, 'Queso gratinado' => 1, 'Chicharrón carnudo' => 1, 'Guacamole' => 1, 'Limón' => 1],
        'CHORIMONSTER'                => ['Porción salsas de la casa' => 1, 'Queso gratinado' => 1, 'Salchicha' => 1, 'Chorizo' => 1],
        'Base de papa'                => ['Porción salsas de la casa' => 1],
        'Salsa x3'                    => ['Porción salsas de la casa' => 3],
        'Granizado Maracumango'       => ['Porción pulpa de maracuyá' => 1, 'Porción pulpa de mango' => 1, 'Porción hielo' => 1],
        'Granizado Frutos tropicales' => ['Porción pulpa frutos tropicales' => 1, 'Porción hielo' => 1],
        'Granizado Maracuyá'          => ['Porción pulpa de maracuyá' => 1, 'Porción hielo' => 1],
        'Granizado de limón'          => ['Limón' => 2, 'Porción hielo' => 1],
        'Soda de verano'              => ['Soda Bretaña' => 1, 'Porción jarabe soda de verano' => 1, 'Porción hielo' => 1],
        'Soda frutos amarillos'       => ['Soda Bretaña' => 1, 'Porción pulpa frutos amarillos' => 1, 'Porción hielo' => 1],
        'Soda con limón'              => ['Soda Bretaña' => 1, 'Limón' => 1],
        'Zumo de limón'               => ['Limón' => 2],
    ];

    /**
     * Typical suppliers to start with, each with the items it usually brings, so Receivings can
     * show a supplier's items first. The restaurant replaces them with its real suppliers.
     */
    private const SUPPLIERS = [
        'Carnes y embutidos' => [
            'Salchicha', 'Salchicha ranchera', 'Tocineta', 'Chorizo', 'Pollo desmechado', 'Pulled Pork', 'Morrongo',
            'Carne en trozos', 'Pechuga en trozos', 'Chicharrón carnudo', 'Costillas de cerdo en bbq', 'Nuggets de pollo',
            'Carne desmechada',
        ],
        'Fruver' => [
            'Base papa criolla', 'Base papa francesa', 'Guacamole', 'Pico de gallo', 'Maduritos', 'Cebolla grillé', 'Limón',
            'Porción pulpa de maracuyá', 'Porción pulpa de mango', 'Porción pulpa frutos tropicales', 'Porción pulpa frutos amarillos',
        ],
        'Lácteos y abarrotes' => [
            'Queso gratinado', 'Sour Cream', 'Huevitos de codorniz', 'Maíz dulce', 'Tostacos', 'Papa ripio',
            'Porción salsas de la casa', 'Porción jarabe soda de verano', 'Porción hielo', 'Jugo en caja',
        ],
        'Coca-Cola FEMSA' => ['Coca Cola 400', 'Coca Cola Zero', 'Sprite 400', 'Cuatro 400', 'Agua sin gas', 'Quatro 1.5Lt', 'Coca Cola 1.5 Lt'],
        'Postobón' => ['Soda Bretaña'],
        'Desechables y empaques' => ['Juguete sorpresa'],
    ];

    // Dish photos bundled with the image, named after the item (e.g. combo-monstrico.jpg).

    private const PICTURES_SOURCE = 'images/monsterfries/menu/';
    private const PICTURES_TARGET = 'uploads/item_pics/';

    // A waiter only takes orders: no reports, catalog, deletions or price changes.
    private const MESERO_PERMISSIONS = ['home', 'sales'];

    // Salchipapas let the customer pick criolla or francesa at no charge; OSPOS has no
    // per-line modifiers, so the base is rung up as a $0 item that prints on the ticket.
    // Items carry no description: a cart line starts with the item's description, and that
    // field is left free for notes to the kitchen.
    private const MENU = [
        'Salchipapas' => [
            ['CHILIMONSTER', 32900],
            ['CAMPIMONSTER', 29900],
            ['COSTIMONSTER', 34900],
            ['CHICKENMONSTER', 30900],
            ['COMBO MONSTRICO', 26900],
            ['FILIMONSTER', 59900],
            ['MONSTERGIL', 33900],
            ['PORKIMONSTER', 35900],
            ['CHORIMONSTER', 25900],
        ],
        'Base' => [
            ['Base papa criolla', 0],
            ['Base papa francesa', 0],
        ],
        'Ármala a tu gusto' => [
            ['Base de papa', 10000],
            ['Salchicha', 6000],
            ['Salchicha ranchera', 8900],
            ['Tocineta', 6000],
            ['Chorizo', 6000],
            ['Pollo desmechado', 9000],
            ['Pulled Pork', 9000],
            ['Morrongo', 13000],
            ['Carne en trozos', 9000],
            ['Pechuga en trozos', 9000],
            ['Chicharrón carnudo', 14000],
            ['Costillas de cerdo en bbq', 12000],
            ['Nuggets de pollo', 8900],
            ['Carne desmechada', 9000],
            ['Huevitos de codorniz', 5000],
            ['Queso gratinado', 5000],
            ['Guacamole', 7000],
            ['Pico de gallo', 2000],
            ['Maíz dulce', 4000],
            ['Tostacos', 3000],
            ['Maduritos', 5000],
            ['Papa ripio', 2500],
            ['Cebolla grillé', 2500],
            ['Sour Cream', 3000],
            ['Salsa x3', 2500],
            ['Limón', 1000],
        ],
        'Sodas' => [
            ['Soda de verano', 9500],
            ['Soda frutos amarillos', 9500],
        ],
        'Granizados' => [
            ['Granizado Maracumango', 9500],
            ['Granizado Frutos tropicales', 9500],
            ['Granizado Maracuyá', 9000],
            ['Granizado de limón', 6000],
        ],
        'Bebidas' => [
            ['Coca Cola 400', 5000],
            ['Coca Cola Zero', 5000],
            ['Sprite 400', 5000],
            ['Cuatro 400', 5000],
            ['Soda Bretaña', 4500],
            ['Soda con limón', 5000],
            ['Zumo de limón', 1500],
            ['Agua sin gas', 4000],
            ['Quatro 1.5Lt', 9900],
            ['Coca Cola 1.5 Lt', 9900],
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
        // Inventory rows are stamped in the restaurant's time, as the web app stamps them;
        // the command line runs in UTC, which would date them in the future for the Items list.
        date_default_timezone_set(self::SETTINGS['timezone']);
        $this->seedMenu($locationId);
        $this->seedTipItem($locationId);
        $this->seedDeliveryItem($locationId);
        $this->seedExpenseCategories();
        $this->replaceLegacyPortions();
        $this->seedIngredients($locationId);
        $this->seedStock(self::PORTIONS, self::PORTION_STOCK, self::PORTION_REORDER_LEVEL, $locationId);
        $this->seedStock(self::BOTTLED, self::BOTTLED_STOCK, self::BOTTLED_REORDER_LEVEL, $locationId);
        $this->seedRecipes();
        $this->seedSuppliers();
        $this->seedArrivalRows($locationId);
        $this->seedPictures();
        $this->seedLineSplitting();
        $this->seedTables();
        $this->seedEmployees($sede);

        $pluginManager = service('pluginManager');
        if (!$pluginManager->enablePlugin(self::MENU_GRID_PLUGIN)
            || !$pluginManager->setSetting(self::MENU_GRID_PLUGIN, 'choice_category', self::BASE_CATEGORY)
            || !$pluginManager->setSetting(self::MENU_GRID_PLUGIN, 'choice_triggers', json_encode(self::BASE_TRIGGERS, JSON_UNESCAPED_UNICODE))
            || !$pluginManager->setSetting(self::MENU_GRID_PLUGIN, 'build_category', self::BUILD_CATEGORY)
            || !$pluginManager->setSetting(self::MENU_GRID_PLUGIN, 'show_open_orders', '0')
            || !$pluginManager->setSetting(self::MENU_GRID_PLUGIN, 'receiving_payment_types', json_encode(self::RECEIVING_PAYMENT_TYPES, JSON_UNESCAPED_UNICODE))
            || !$pluginManager->setSetting(self::MENU_GRID_PLUGIN, 'hidden_categories', json_encode([self::TIP_CATEGORY, self::INGREDIENT_CATEGORY], JSON_UNESCAPED_UNICODE))) {
            throw new RuntimeException('Could not set up the product grid plugin.');
        }

        if (!$pluginManager->enablePlugin(self::TABLE_SERVICE_PLUGIN)
            || !$pluginManager->setSetting(self::TABLE_SERVICE_PLUGIN, 'bar_categories', json_encode(self::BAR_CATEGORIES, JSON_UNESCAPED_UNICODE))
            || !$pluginManager->setSetting(self::TABLE_SERVICE_PLUGIN, 'option_category', self::BASE_CATEGORY)
            || !$pluginManager->setSetting(self::TABLE_SERVICE_PLUGIN, 'build_category', self::BUILD_CATEGORY)
            || !$pluginManager->setSetting(self::TABLE_SERVICE_PLUGIN, 'build_starts', json_encode(self::BUILD_STARTS, JSON_UNESCAPED_UNICODE))
            || !$pluginManager->setSetting(self::TABLE_SERVICE_PLUGIN, 'tip_item', self::TIP_ITEM)
            || !$pluginManager->setSetting(self::TABLE_SERVICE_PLUGIN, 'tip_category', self::TIP_CATEGORY)
            || !$pluginManager->setSetting(self::TABLE_SERVICE_PLUGIN, 'skip_categories', json_encode([self::DELIVERY_CATEGORY], JSON_UNESCAPED_UNICODE))
            || !$pluginManager->setSetting(self::TABLE_SERVICE_PLUGIN, 'tip_percent', self::TIP_PERCENT)
            || !$pluginManager->setSetting(self::TABLE_SERVICE_PLUGIN, 'payment_types', json_encode(self::PAYMENT_TYPES, JSON_UNESCAPED_UNICODE))) {
            throw new RuntimeException('Could not set up the table map plugin.');
        }

        // Recipients stay as the restaurant set them.
        $recipients = (string) ($pluginManager->getSetting(self::CASH_COUNT_PLUGIN, 'recipients') ?? '');
        if (!$pluginManager->enablePlugin(self::CASH_COUNT_PLUGIN)
            || !$pluginManager->setSetting(self::CASH_COUNT_PLUGIN, 'tip_category', self::TIP_CATEGORY)
            || !$pluginManager->setSetting(self::CASH_COUNT_PLUGIN, 'delivery_category', self::DELIVERY_CATEGORY)
            || !$pluginManager->setSetting(self::CASH_COUNT_PLUGIN, 'recipients', $recipients)) {
            throw new RuntimeException('Could not set up the cash count plugin.');
        }
        $this->seedPins($sede);
    }

    /**
     * Gives everyone who takes or manages orders a PIN for the table map, except the shared
     * waiters' login, which is no person and takes no orders.
     */
    private function seedPins(array $sede): void
    {
        $pins = model(TableServicePin::class);
        $sharedLogin = 'mesero.' . $sede['slug'];

        foreach ($this->db->table('employees')->select('person_id, username')->where('deleted', 0)->get()->getResultArray() as $employee) {
            $personId = (int) $employee['person_id'];
            if ($employee['username'] === $sharedLogin) {
                if (!$pins->removePin($personId)) {
                    throw new RuntimeException("Could not remove the PIN of {$sharedLogin}.");
                }

                continue;
            }
            if ($pins->hasPin($personId)) {
                continue;
            }

            $pin = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
            if (!$pins->setPin($personId, $pin)) {
                throw new RuntimeException("Could not set the PIN of {$employee['username']}.");
            }
            CLI::write("PIN {$employee['username']}: {$pin}", 'yellow');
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

    /**
     * The voluntary tip, a priceless line the cashier sets when charging. It has no taxes.
     */
    /**
     * Creates the missing ingredients with the placeholder stock. Ingredients already there
     * keep their stock and cost, which the restaurant manages from Items and Receivings.
     */
    private function seedIngredients(int $locationId): void
    {
        $item = model(Item::class);
        $itemQuantity = model(Item_quantity::class);
        $inventory = model(Inventory::class);

        foreach (self::INGREDIENTS as $name => $cost) {
            if ($this->itemId($name) !== null) {
                continue;
            }

            $itemData = [
                'name'                  => $name,
                'category'              => self::INGREDIENT_CATEGORY,
                'description'           => '',
                'cost_price'            => number_format($cost, 2, '.', ''),
                'unit_price'            => '0.00',
                'reorder_level'         => self::PORTION_REORDER_LEVEL,
                'allow_alt_description' => 0,
                'is_serialized'         => 0,
                'stock_type'            => HAS_STOCK,
                'item_type'             => ITEM,
            ];
            if (!$item->save_value($itemData)) {
                throw new RuntimeException("Could not save ingredient {$name}.");
            }

            $itemQuantity->save_value(
                ['item_id' => $itemData['item_id'], 'location_id' => $locationId, 'quantity' => self::PORTION_STOCK],
                $itemData['item_id'],
                $locationId
            );
            $inventory->insert([
                'trans_date'      => date('Y-m-d H:i:s'),
                'trans_items'     => $itemData['item_id'],
                'trans_user'      => 1,
                'trans_location'  => $locationId,
                'trans_comment'   => 'Existencia inicial de prueba',
                'trans_inventory' => self::PORTION_STOCK,
            ], false);
        }
    }

    /**
     * Gives the one-off structure of an earlier version its current shape: the separate
     * portion items go away, the recipes that used them are rebuilt from the options, and the
     * remaining ingredients and drinks take the reference costs. Runs only while such a
     * portion item is still there.
     */
    private function replaceLegacyPortions(): void
    {
        $legacyIds = array_column(
            $this->db->table('items')->select('item_id')->whereIn('name', self::LEGACY_PORTIONS)->where('deleted', 0)->get()->getResultArray(),
            'item_id'
        );
        if ($legacyIds === []) {
            return;
        }

        $this->db->transStart();
        $this->db->table('item_kit_items')->emptyTable();
        $this->db->table('item_kits')->emptyTable();
        $this->db->table('items')->whereIn('item_id', $legacyIds)->update(['deleted' => 1]);
        foreach (self::INGREDIENTS + self::BOTTLED as $name => $cost) {
            $this->db->table('items')->where('name', $name)->where('deleted', 0)->update(['cost_price' => number_format($cost, 2, '.', '')]);
        }
        $this->db->transComplete();

        if (!$this->db->transStatus()) {
            throw new RuntimeException('Could not replace the earlier portion items.');
        }
    }

    /**
     * Starts stocking the listed items that have never been stocked, with their reference
     * cost. An item the restaurant already counted, or set back to unstocked, is left alone.
     *
     * @param array<string, int> $costs cost by item name
     */
    private function seedStock(array $costs, int $stock, int $reorderLevel, int $locationId): void
    {
        $itemQuantity = model(Item_quantity::class);
        $inventory = model(Inventory::class);

        foreach ($costs as $name => $cost) {
            $itemId = $this->itemId($name);
            if ($itemId === null) {
                continue;
            }
            $counted = $inventory->builder()
                ->where('trans_items', $itemId)
                ->where('trans_comment !=', self::ARRIVAL_COMMENT)
                ->countAllResults() > 0;
            if ($counted) {
                continue;
            }

            $this->db->table('items')->where('item_id', $itemId)->update([
                'stock_type'    => HAS_STOCK,
                'cost_price'    => number_format($cost, 2, '.', ''),
                'reorder_level' => $reorderLevel,
            ]);
            $itemQuantity->save_value(
                ['item_id' => $itemId, 'location_id' => $locationId, 'quantity' => $stock],
                $itemId,
                $locationId
            );
            $inventory->insert([
                'trans_date'      => date('Y-m-d H:i:s'),
                'trans_items'     => $itemId,
                'trans_user'      => 1,
                'trans_location'  => $locationId,
                'trans_comment'   => 'Existencia inicial de prueba',
                'trans_inventory' => $stock,
            ], false);
        }
    }

    /**
     * Gives each dish without a kit its recipe. Kits edited later in Item Kits are kept.
     */
    private function seedRecipes(): void
    {
        $itemKit = model(Item_kit::class);
        $itemKitItems = model(Item_kit_items::class);

        foreach (self::RECIPES as $dish => $portions) {
            $dishId = $this->itemId($dish);
            if ($dishId === null || $itemKit->builder()->where('item_id', $dishId)->countAllResults() > 0) {
                continue;
            }

            $kitData = [
                'name'              => $dish,
                'description'       => 'Receta',
                'item_id'           => $dishId,
                'kit_discount'      => '0.00',
                'kit_discount_type' => PERCENT,
                'price_option'      => PRICE_KIT,
                'print_option'      => PRINT_ALL,
            ];
            if (!$itemKit->save_value($kitData)) {
                throw new RuntimeException("Could not save the recipe of {$dish}.");
            }

            $kitItems = [];
            $sequence = 0;
            foreach ($portions as $ingredient => $quantity) {
                $ingredientId = $this->itemId($ingredient);
                if ($ingredientId === null) {
                    throw new RuntimeException("Unknown ingredient {$ingredient} in the recipe of {$dish}.");
                }
                $kitItems[] = ['item_id' => $ingredientId, 'quantity' => $quantity, 'kit_sequence' => $sequence++];
            }
            if (!$itemKitItems->save_value($kitItems, (int) $kitData['item_kit_id'])) {
                throw new RuntimeException("Could not save the ingredients of {$dish}.");
            }
        }
    }

    /**
     * The Items list only shows items with an inventory row in its date range, and items
     * created from the Items screen get one; seeded items without any get an empty one.
     */
    private function seedArrivalRows(int $locationId): void
    {
        $inventory = model(Inventory::class);
        $items = $this->db->table('items')
            ->select('items.item_id')
            ->join('inventory', 'inventory.trans_items = items.item_id', 'left')
            ->where('items.deleted', 0)
            ->where('inventory.trans_id', null)
            ->get()
            ->getResultArray();

        foreach ($items as $row) {
            $inventory->insert([
                'trans_date'      => date('Y-m-d H:i:s'),
                'trans_items'     => (int) $row['item_id'],
                'trans_user'      => 1,
                'trans_location'  => $locationId,
                'trans_comment'   => self::ARRIVAL_COMMENT,
                'trans_inventory' => 0,
            ], false);
        }
    }

    /**
     * Creates the missing suppliers and gives their items a supplier when they have none, so
     * a supplier chosen later from the Items screen is kept.
     */
    private function seedSuppliers(): void
    {
        $supplier = model(Supplier::class);

        foreach (self::SUPPLIERS as $companyName => $itemNames) {
            $row = $this->db->table('suppliers')->select('person_id')->where('company_name', $companyName)->where('deleted', 0)->get()->getRow();
            if ($row === null) {
                $personData = ['first_name' => $companyName, 'last_name' => '-'];
                $supplierData = ['company_name' => $companyName, 'agency_name' => '', 'account_number' => null, 'tax_id' => '', 'category' => GOODS_SUPPLIER];
                if (!$supplier->save_supplier($personData, $supplierData)) {
                    throw new RuntimeException("Could not save supplier {$companyName}.");
                }
                $supplierId = (int) $personData['person_id'];
            } else {
                $supplierId = (int) $row->person_id;
            }

            $this->db->table('items')
                ->whereIn('name', $itemNames)
                ->where('deleted', 0)
                ->where('supplier_id', null)
                ->update(['supplier_id' => $supplierId]);
        }
    }

    private function itemId(string $name): ?int
    {
        $row = $this->db->table('items')->select('item_id')->where('name', $name)->where('deleted', 0)->get()->getRow();

        return $row === null ? null : (int) $row->item_id;
    }

    private function seedDeliveryItem(int $locationId): void
    {
        if ($this->db->table('items')->where('name', self::DELIVERY_ITEM)->where('deleted', 0)->countAllResults() > 0) {
            return;
        }

        $itemData = [
            'name'                  => self::DELIVERY_ITEM,
            'category'              => self::DELIVERY_CATEGORY,
            'description'           => '',
            'cost_price'            => '0.00',
            'unit_price'            => self::DELIVERY_PRICE,
            'allow_alt_description' => 0,
            'is_serialized'         => 0,
            'stock_type'            => HAS_NO_STOCK,
            'item_type'             => ITEM,
        ];
        if (!model(Item::class)->save_value($itemData)) {
            throw new RuntimeException('Could not save the delivery item.');
        }

        model(Item_quantity::class)->save_value(
            ['item_id' => $itemData['item_id'], 'location_id' => $locationId, 'quantity' => 0],
            $itemData['item_id'],
            $locationId
        );
    }

    private function seedExpenseCategories(): void
    {
        $expenseCategory = model(Expense_category::class);
        foreach (self::EXPENSE_CATEGORIES as $name => $description) {
            if ($this->db->table('expense_categories')->where('category_name', $name)->where('deleted', 0)->countAllResults() > 0) {
                continue;
            }

            $categoryData = ['category_name' => $name, 'category_description' => $description];
            if (!$expenseCategory->save_value($categoryData)) {
                throw new RuntimeException("Could not save the expense category {$name}.");
            }
        }
    }

    private function seedTipItem(int $locationId): void
    {
        if ($this->db->table('items')->where('name', self::TIP_ITEM)->where('deleted', 0)->countAllResults() > 0) {
            return;
        }

        $itemData = [
            'name'                  => self::TIP_ITEM,
            'category'              => self::TIP_CATEGORY,
            'description'           => '',
            'cost_price'            => '0.00',
            'unit_price'            => '0.00',
            'allow_alt_description' => 0,
            'is_serialized'         => 0,
            'stock_type'            => HAS_NO_STOCK,
            'item_type'             => ITEM,
        ];
        if (!model(Item::class)->save_value($itemData)) {
            throw new RuntimeException('Could not save the tip item.');
        }

        model(Item_quantity::class)->save_value(
            ['item_id' => $itemData['item_id'], 'location_id' => $locationId, 'quantity' => 0],
            $itemData['item_id'],
            $locationId
        );
    }

    private function seedMenu(int $locationId): void
    {
        $item = model(Item::class);
        $itemQuantity = model(Item_quantity::class);

        foreach (self::MENU as $category => $products) {
            foreach ($products as [$name, $price]) {
                $alreadyThere = $this->db->table('items')
                    ->where('name', $name)
                    ->where('deleted', 0)
                    ->countAllResults() > 0;

                if ($alreadyThere) {
                    // Earlier versions stored the menu text as the description.
                    $this->db->table('items')
                        ->where('name', $name)
                        ->where('deleted', 0)
                        ->update(['description' => '']);

                    continue;
                }

                $itemData = [
                    'name'                  => $name,
                    'category'              => $category,
                    'description'           => '',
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
        // The login the waiters' computer stays on; each waiter identifies with their PIN, from
        // this login or the administrator's.
        $this->saveEmployee($employee, NEW_ENTRY, 'mesero.' . $sede['slug'], 'Mesero', $sede['name'], 'MF_MESERO_PASSWORD', $meseroGrants);
        $this->retireEmployee('caja.' . $sede['slug']);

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

    /**
     * Turns off a login no longer used, the way OSPOS deletes an employee: it can be restored.
     */
    private function retireEmployee(string $username): void
    {
        $row = $this->db->table('employees')->select('person_id')->where('username', $username)->where('deleted', 0)->get()->getRowArray();
        if ($row === null) {
            return;
        }

        $this->db->transStart();
        $this->db->table('grants')->where('person_id', (int) $row['person_id'])->delete();
        $this->db->table('employees')->where('person_id', (int) $row['person_id'])->update(['deleted' => 1]);
        if (!$this->db->transComplete()) {
            throw new RuntimeException("Could not turn off the login {$username}.");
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
