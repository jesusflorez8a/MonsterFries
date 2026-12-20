<?php

namespace App\Plugins\TableServicePlugin\Models;

use CodeIgniter\Model;

/**
 * One ticket per station and round of an order, with when it was sent and when the station
 * had it out.
 */
class TableServiceTicket extends Model
{
    protected $table         = 'table_service_tickets';
    protected $primaryKey    = 'ticket_id';
    protected $returnType    = 'array';
    protected $allowedFields = ['sale_id', 'station', 'round', 'table_name', 'waiter_name', 'created_at', 'done_at'];

    public function nextRound(int $saleId): int
    {
        $row = $this->selectMax('round', 'last_round')->where('sale_id', $saleId)->get()->getRowArray();

        return (int) ($row['last_round'] ?? 0) + 1;
    }

    public function create(int $saleId, string $station, int $round, string $tableName, string $waiterName): int|false
    {
        $ticketId = $this->insert([
            'sale_id'     => $saleId,
            'station'     => $station,
            'round'       => $round,
            'table_name'  => mb_substr($tableName, 0, 60),
            'waiter_name' => mb_substr($waiterName, 0, 255),
            'created_at'  => date('Y-m-d H:i:s'),
        ]);

        return $ticketId === false ? false : (int) $ticketId;
    }

    /**
     * Tickets sent since $since that are not out yet.
     *
     * @return list<array>
     */
    public function pending(string $since): array
    {
        return $this->where('done_at', null)->where('created_at >=', $since)->orderBy('created_at', 'ASC')->orderBy('ticket_id', 'ASC')->findAll();
    }

    /**
     * @return list<array>
     */
    public function doneSince(string $since): array
    {
        return $this->where('done_at >=', $since)->orderBy('done_at', 'DESC')->findAll();
    }

    /**
     * @param list<int> $ticketIds
     *
     * @return list<array>
     */
    public function byIds(array $ticketIds): array
    {
        if (empty($ticketIds)) {
            return [];
        }

        return $this->whereIn('ticket_id', $ticketIds)->orderBy('ticket_id', 'ASC')->findAll();
    }

    /**
     * @return list<int>
     */
    public function idsForSale(int $saleId): array
    {
        return array_map('intval', array_column($this->select('ticket_id')->where('sale_id', $saleId)->findAll(), 'ticket_id'));
    }

    public function deleteForSale(int $saleId): bool
    {
        return $this->where('sale_id', $saleId)->delete() !== false;
    }

    public function markDone(int $ticketId): bool
    {
        $this->where('ticket_id', $ticketId)->where('done_at', null)->set('done_at', date('Y-m-d H:i:s'))->update();

        return $this->db->affectedRows() === 1;
    }
}
