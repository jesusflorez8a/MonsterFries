<?php

declare(strict_types=1);

namespace App\Plugins\TableServicePlugin\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Forge;

/**
 * The voluntary tip left on each charged order, under the waiter who took it.
 *
 * Dropped by TableServicePlugin::uninstall(): `down()` is never called by the PluginManager.
 */
class CreateTableServiceTips
{
    public function __construct(
        private readonly BaseConnection $db,
        private readonly Forge $forge,
    ) {
    }

    public function up(): void
    {
        $this->forge->addField([
            'sale_id'     => ['type' => 'INT', 'constraint' => 10],
            'employee_id' => ['type' => 'INT', 'constraint' => 10],
            'amount'      => ['type' => 'DECIMAL', 'constraint' => '15,2'],
            'created_at'  => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('sale_id', true);
        $this->forge->addKey('created_at');
        $this->forge->createTable('table_service_tips', true);
    }
}
