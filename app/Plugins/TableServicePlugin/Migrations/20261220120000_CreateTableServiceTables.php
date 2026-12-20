<?php

declare(strict_types=1);

namespace App\Plugins\TableServicePlugin\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Forge;

/**
 * Waiter PINs, the table map layout and when each table order was opened.
 *
 * Dropped by TableServicePlugin::uninstall(): `down()` is never called by the PluginManager.
 */
class CreateTableServiceTables
{
    public function __construct(
        private readonly BaseConnection $db,
        private readonly Forge $forge,
    ) {
    }

    public function up(): void
    {
        $this->forge->addField([
            'employee_id' => ['type' => 'INT', 'constraint' => 10],
            'pin_hash'    => ['type' => 'VARCHAR', 'constraint' => 255],
            'updated_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('employee_id', true);
        $this->forge->createTable('table_service_pins', true);

        $this->forge->addField([
            'dinner_table_id' => ['type' => 'INT', 'constraint' => 11],
            'pos_x'           => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => '0.00'],
            'pos_y'           => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => '0.00'],
        ]);
        $this->forge->addKey('dinner_table_id', true);
        $this->forge->createTable('table_service_layout', true);

        $this->forge->addField([
            'sale_id'         => ['type' => 'INT', 'constraint' => 10],
            'dinner_table_id' => ['type' => 'INT', 'constraint' => 11, 'null' => true],
            'opened_at'       => ['type' => 'DATETIME'],
            'closed_at'       => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('sale_id', true);
        $this->forge->createTable('table_service_orders', true);
    }
}
