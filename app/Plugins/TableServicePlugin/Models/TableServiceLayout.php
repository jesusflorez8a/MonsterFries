<?php

namespace App\Plugins\TableServicePlugin\Models;

use CodeIgniter\Model;

/**
 * Where each table sits on the map, as percentages of the map's width and height.
 */
class TableServiceLayout extends Model
{
    protected $table            = 'table_service_layout';
    protected $primaryKey       = 'dinner_table_id';
    protected $useAutoIncrement = false;
    protected $returnType       = 'array';
    protected $allowedFields    = ['dinner_table_id', 'pos_x', 'pos_y'];

    /**
     * @return array<int, array{x: float, y: float}>
     */
    public function positions(): array
    {
        $positions = [];
        foreach ($this->findAll() as $row) {
            $positions[(int) $row['dinner_table_id']] = ['x' => (float) $row['pos_x'], 'y' => (float) $row['pos_y']];
        }

        return $positions;
    }

    public function savePosition(int $dinnerTableId, float $x, float $y): bool
    {
        $data = [
            'pos_x' => number_format(max(0.0, min(100.0, $x)), 2, '.', ''),
            'pos_y' => number_format(max(0.0, min(100.0, $y)), 2, '.', ''),
        ];

        if ($this->find($dinnerTableId) === null) {
            return $this->insert(['dinner_table_id' => $dinnerTableId] + $data) !== false;
        }

        return $this->update($dinnerTableId, $data);
    }
}
