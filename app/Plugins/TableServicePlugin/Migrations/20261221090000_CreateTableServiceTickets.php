<?php

declare(strict_types=1);

namespace App\Plugins\TableServicePlugin\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Forge;

/**
 * Kitchen and bar tickets: what each round of an order sent to each station, and when the
 * station had it out.
 *
 * Dropped by TableServicePlugin::uninstall(): `down()` is never called by the PluginManager.
 */
class CreateTableServiceTickets
{
    public function __construct(
        private readonly BaseConnection $db,
        private readonly Forge $forge,
    ) {
    }

    public function up(): void
    {
        $this->forge->addField([
            'ticket_id'   => ['type' => 'INT', 'constraint' => 10, 'auto_increment' => true],
            'sale_id'     => ['type' => 'INT', 'constraint' => 10],
            'station'     => ['type' => 'VARCHAR', 'constraint' => 10],
            'round'       => ['type' => 'SMALLINT', 'constraint' => 5],
            'table_name'  => ['type' => 'VARCHAR', 'constraint' => 60],
            'waiter_name' => ['type' => 'VARCHAR', 'constraint' => 255],
            'created_at'  => ['type' => 'DATETIME'],
            'done_at'     => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('ticket_id', true);
        $this->forge->addKey('sale_id');
        $this->forge->addKey('done_at');
        $this->forge->createTable('table_service_tickets', true);

        $this->forge->addField([
            'ticket_line_id' => ['type' => 'INT', 'constraint' => 10, 'auto_increment' => true],
            'ticket_id'      => ['type' => 'INT', 'constraint' => 10],
            'sale_id'        => ['type' => 'INT', 'constraint' => 10],
            'station'        => ['type' => 'VARCHAR', 'constraint' => 10],
            'unit_key'       => ['type' => 'VARCHAR', 'constraint' => 1000],
            'name'           => ['type' => 'VARCHAR', 'constraint' => 255],
            'detail'         => ['type' => 'VARCHAR', 'constraint' => 1000, 'default' => ''],
            'note'           => ['type' => 'VARCHAR', 'constraint' => 1000, 'default' => ''],
            'quantity'       => ['type' => 'DECIMAL', 'constraint' => '15,3'],
        ]);
        $this->forge->addKey('ticket_line_id', true);
        $this->forge->addKey('ticket_id');
        $this->forge->addKey('sale_id');
        $this->forge->createTable('table_service_ticket_lines', true);
    }
}
