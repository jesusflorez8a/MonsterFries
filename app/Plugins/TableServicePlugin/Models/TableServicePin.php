<?php

namespace App\Plugins\TableServicePlugin\Models;

use CodeIgniter\Model;

/**
 * The 4-digit PIN each employee types to open or take over a table on the shared register.
 */
class TableServicePin extends Model
{
    protected $table            = 'table_service_pins';
    protected $primaryKey       = 'employee_id';
    protected $useAutoIncrement = false;
    protected $returnType       = 'array';
    protected $allowedFields    = ['employee_id', 'pin_hash', 'updated_at'];

    public static function isValidPin(string $pin): bool
    {
        return preg_match('/^\d{4}$/', $pin) === 1;
    }

    public function setPin(int $employeeId, string $pin): bool
    {
        if (!self::isValidPin($pin)) {
            return false;
        }

        $data = ['pin_hash' => password_hash($pin, PASSWORD_DEFAULT), 'updated_at' => date('Y-m-d H:i:s')];
        if ($this->find($employeeId) === null) {
            return $this->insert(['employee_id' => $employeeId] + $data) !== false;
        }

        return $this->update($employeeId, $data);
    }

    public function checkPin(int $employeeId, string $pin): bool
    {
        $row = $this->find($employeeId);

        return $row !== null && self::isValidPin($pin) && password_verify($pin, $row['pin_hash']);
    }

    public function removePin(int $employeeId): bool
    {
        return $this->where('employee_id', $employeeId)->delete() !== false;
    }

    public function hasPin(int $employeeId): bool
    {
        return $this->find($employeeId) !== null;
    }

    /**
     * @return list<int>
     */
    public function employeeIds(): array
    {
        return array_map('intval', array_column($this->findAll(), 'employee_id'));
    }
}
