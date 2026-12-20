<?php

namespace App\Plugins\TableServicePlugin\Models;

use CodeIgniter\Model;

/**
 * The dishes and drinks on each ticket, as they read when it was sent. A negative quantity
 * takes back something an earlier round sent.
 */
class TableServiceTicketLine extends Model
{
    protected $table         = 'table_service_ticket_lines';
    protected $primaryKey    = 'ticket_line_id';
    protected $returnType    = 'array';
    protected $allowedFields = ['ticket_id', 'sale_id', 'station', 'unit_key', 'name', 'detail', 'note', 'quantity'];

    public function deleteForSale(int $saleId): bool
    {
        return $this->where('sale_id', $saleId)->delete() !== false;
    }

    /**
     * @param list<array{key: string, name: string, detail: string, note: string, quantity: float}> $units
     */
    public function addLines(int $ticketId, int $saleId, string $station, array $units): bool
    {
        $rows = [];
        foreach ($units as $unit) {
            $rows[] = [
                'ticket_id' => $ticketId,
                'sale_id'   => $saleId,
                'station'   => $station,
                'unit_key'  => mb_substr($unit['key'], 0, 1000),
                'name'      => mb_substr($unit['name'], 0, 255),
                'detail'    => mb_substr($unit['detail'], 0, 1000),
                'note'      => mb_substr($unit['note'], 0, 1000),
                'quantity'  => number_format($unit['quantity'], 3, '.', ''),
            ];
        }

        return empty($rows) || $this->insertBatch($rows) === count($rows);
    }

    /**
     * Moves what was already sent for $units from one order to another (when a bill is split), so
     * neither order sends them again nor takes them back. These rows belong to no printed ticket.
     *
     * @param list<array{key: string, station: string, name: string, detail: string, note: string, quantity: float}> $units
     */
    public function transferSent(int $fromSaleId, int $toSaleId, array $units): bool
    {
        foreach ($units as $unit) {
            if (!$this->addLines(0, $fromSaleId, $unit['station'], [['quantity' => -$unit['quantity']] + $unit])
                || !$this->addLines(0, $toSaleId, $unit['station'], [$unit])) {
                return false;
            }
        }

        return true;
    }

    /**
     * What earlier rounds of the order already sent, per unit.
     *
     * @return array<string, array{key: string, station: string, name: string, detail: string, note: string, quantity: float}>
     */
    public function sentUnits(int $saleId): array
    {
        $sent = [];
        foreach ($this->where('sale_id', $saleId)->orderBy('ticket_line_id', 'ASC')->findAll() as $line) {
            $key = $line['unit_key'];
            $sent[$key] ??= ['key' => $key, 'station' => $line['station'], 'name' => $line['name'], 'detail' => $line['detail'], 'note' => $line['note'], 'quantity' => 0.0];
            $sent[$key]['quantity'] += (float) $line['quantity'];
        }

        return $sent;
    }

    /**
     * @param list<int> $ticketIds
     *
     * @return array<int, list<array>>
     */
    public function forTickets(array $ticketIds): array
    {
        if (empty($ticketIds)) {
            return [];
        }

        $lines = [];
        foreach ($this->whereIn('ticket_id', $ticketIds)->orderBy('ticket_line_id', 'ASC')->findAll() as $line) {
            $lines[(int) $line['ticket_id']][] = $line;
        }

        return $lines;
    }
}
