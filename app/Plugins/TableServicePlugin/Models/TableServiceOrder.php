<?php

namespace App\Plugins\TableServicePlugin\Models;

use CodeIgniter\Model;

/**
 * When each table order was opened, kept apart from the sale's own time, which every
 * suspend overwrites.
 */
class TableServiceOrder extends Model
{
    protected $table            = 'table_service_orders';
    protected $primaryKey       = 'sale_id';
    protected $useAutoIncrement = false;
    protected $returnType       = 'array';
    protected $allowedFields    = ['sale_id', 'dinner_table_id', 'opened_at', 'closed_at'];

    public function recordOpened(int $saleId, ?int $dinnerTableId, string $openedAt): bool
    {
        if ($this->find($saleId) !== null) {
            return $this->update($saleId, ['dinner_table_id' => $dinnerTableId]);
        }

        return $this->insert(['sale_id' => $saleId, 'dinner_table_id' => $dinnerTableId, 'opened_at' => $openedAt]) !== false;
    }

    public function recordClosed(int $saleId): bool
    {
        return $this->find($saleId) === null || $this->update($saleId, ['closed_at' => date('Y-m-d H:i:s')]);
    }

    public function deleteForSale(int $saleId): bool
    {
        return $this->where('sale_id', $saleId)->delete() !== false;
    }

    /**
     * @param list<int> $saleIds
     *
     * @return array<int, string>
     */
    public function openedAt(array $saleIds): array
    {
        if (empty($saleIds)) {
            return [];
        }

        return array_column($this->whereIn('sale_id', $saleIds)->findAll(), 'opened_at', 'sale_id');
    }
}
