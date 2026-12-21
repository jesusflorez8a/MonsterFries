<?php

namespace App\Plugins\CashCountPlugin\Models;

use CodeIgniter\Model;

/**
 * Reads what a cash count needs from the completed sales and the expenses of a shift.
 */
class CashCountData extends Model
{
    protected $table      = 'sales';
    protected $primaryKey = 'sale_id';
    protected $returnType = 'array';

    /**
     * @return list<array{sale_id: int, payment_type: string, amount: float}>
     */
    public function payments(string $start, string $end): array
    {
        $rows = $this->db->table('sales_payments AS payments')
            ->select('payments.sale_id, payments.payment_type')
            // An expression the builder would quote as one column name; the alias needs no prefix.
            ->select('payments.payment_amount - payments.cash_refund AS amount', false)
            ->join('sales', 'sales.sale_id = payments.sale_id')
            ->where('sales.sale_status', COMPLETED)
            ->where('sales.sale_time >=', $start)
            ->where('sales.sale_time <=', $end)
            ->orderBy('payments.sale_id')
            ->get()
            ->getResultArray();

        return array_map(static fn (array $row): array => [
            'sale_id'      => (int) $row['sale_id'],
            'payment_type' => (string) $row['payment_type'],
            'amount'       => (float) $row['amount'],
        ], $rows);
    }

    /**
     * What each completed sale of the shift charged for the given item categories.
     *
     * @param list<string> $categories
     *
     * @return list<array{sale_id: int, category: string, amount: float}>
     */
    public function lineTotals(string $start, string $end, array $categories): array
    {
        if ($categories === []) {
            return [];
        }

        $rows = $this->db->table('sales_items AS sale_lines')
            ->select('sale_lines.sale_id, items.category, SUM(sale_lines.quantity_purchased * sale_lines.item_unit_price) AS amount')
            ->join('sales', 'sales.sale_id = sale_lines.sale_id')
            ->join('items', 'items.item_id = sale_lines.item_id')
            ->where('sales.sale_status', COMPLETED)
            ->where('sales.sale_time >=', $start)
            ->where('sales.sale_time <=', $end)
            ->whereIn('items.category', $categories)
            ->groupBy(['sale_lines.sale_id', 'items.category'])
            ->get()
            ->getResultArray();

        return array_map(static fn (array $row): array => [
            'sale_id'  => (int) $row['sale_id'],
            'category' => (string) $row['category'],
            'amount'   => (float) $row['amount'],
        ], $rows);
    }

    public function taxes(string $start, string $end): float
    {
        $row = $this->db->table('sales_taxes AS taxes')
            ->select('SUM(taxes.sale_tax_amount) AS amount')
            ->join('sales', 'sales.sale_id = taxes.sale_id')
            ->where('sales.sale_status', COMPLETED)
            ->where('sales.sale_time >=', $start)
            ->where('sales.sale_time <=', $end)
            ->get()
            ->getRowArray();

        return (float) ($row['amount'] ?? 0);
    }

    /**
     * @return list<array{category: string, description: string, amount: float}>
     */
    public function expenses(string $start, string $end, string $paymentType): array
    {
        $rows = $this->db->table('expenses')
            ->select('expense_categories.category_name AS category, expenses.description, expenses.amount')
            ->join('expense_categories', 'expense_categories.expense_category_id = expenses.expense_category_id', 'left')
            ->where('expenses.deleted', 0)
            ->where('expenses.payment_type', $paymentType)
            ->where('expenses.date >=', $start)
            ->where('expenses.date <=', $end)
            ->orderBy('expenses.date')
            ->get()
            ->getResultArray();

        return array_map(static fn (array $row): array => [
            'category'    => (string) ($row['category'] ?? ''),
            'description' => (string) $row['description'],
            'amount'      => (float) $row['amount'],
        ], $rows);
    }
}
