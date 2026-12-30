<?php

declare(strict_types=1);

namespace App\Plugins\CashCountPlugin\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Forge;

/**
 * The cash counts whose email has not gone out yet.
 *
 * Dropped by CashCountPlugin::uninstall(): `down()` is never called by the PluginManager.
 */
class CreateCashCountEmails
{
    public function __construct(
        private readonly BaseConnection $db,
        private readonly Forge $forge,
    ) {
    }

    public function up(): void
    {
        $this->forge->addField([
            'cashup_id'       => ['type' => 'INT', 'constraint' => 10],
            'attempts'        => ['type' => 'INT', 'constraint' => 10, 'default' => 0],
            'queued_at'       => ['type' => 'DATETIME'],
            'next_attempt_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('cashup_id', true);
        $this->forge->addKey('next_attempt_at');
        $this->forge->createTable('cash_count_emails', true);
    }
}
