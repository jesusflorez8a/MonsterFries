<?php

namespace App\Plugins\TableServicePlugin\Models;

use CodeIgniter\Model;

/**
 * Voluntary tips, one row per charged order, credited to the order's waiter.
 */
class TableServiceTip extends Model
{
    protected $table            = 'table_service_tips';
    protected $primaryKey       = 'sale_id';
    protected $useAutoIncrement = false;
    protected $returnType       = 'array';
    protected $allowedFields    = ['sale_id', 'employee_id', 'amount', 'created_at'];

    public function record(int $saleId, int $employeeId, float $amount): bool
    {
        $row = ['employee_id' => $employeeId, 'amount' => number_format($amount, 2, '.', '')];
        if ($this->find($saleId) !== null) {
            return $this->update($saleId, $row);
        }

        return $this->insert(['sale_id' => $saleId, 'created_at' => date('Y-m-d H:i:s')] + $row) !== false;
    }

    /**
     * @return array<int, array{amount: float, orders: int}>
     */
    public function totalsSince(string $since): array
    {
        $totals = [];
        $rows = $this->select('employee_id, SUM(amount) AS amount, COUNT(*) AS orders')
            ->where('created_at >=', $since)
            ->groupBy('employee_id')
            ->get()
            ->getResultArray();
        foreach ($rows as $row) {
            $totals[(int) $row['employee_id']] = ['amount' => (float) $row['amount'], 'orders' => (int) $row['orders']];
        }

        return $totals;
    }
}
