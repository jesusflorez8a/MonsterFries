<?php

namespace App\Plugins\TableServicePlugin\Tests;

use App\Plugins\TableServicePlugin\Models\TableServicePin;
use App\Plugins\TableServicePlugin\TableServicePlugin;
use CodeIgniter\Test\CIUnitTestCase;

class TableServicePluginTest extends CIUnitTestCase
{
    public function testPlaceTables_AcceptsSavedPositionsAndGridsTheRest(): void
    {
        $tables = [
            ['id' => 1, 'name' => 'Domicilio', 'counter' => true, 'orders' => []],
            ['id' => 3, 'name' => 'Mesa 1', 'counter' => false, 'orders' => []],
            ['id' => 4, 'name' => 'Mesa 2', 'counter' => false, 'orders' => []],
            ['id' => 5, 'name' => 'Mesa 3', 'counter' => false, 'orders' => []],
        ];

        $placed = TableServicePlugin::placeTables($tables, [4 => ['x' => 50.0, 'y' => 60.0]]);

        $this->assertSame(['Domicilio'], array_column($placed['counters'], 'name'));
        $this->assertSame(['Mesa 1', 'Mesa 2', 'Mesa 3'], array_column($placed['tables'], 'name'));
        $this->assertSame([6, 50.0, 25], array_column($placed['tables'], 'x'));
        $this->assertSame([8, 60.0, 8], array_column($placed['tables'], 'y'));
    }

    public function testIsValidPin_AcceptsFourDigits(): void
    {
        $this->assertTrue(TableServicePin::isValidPin('0420'));
    }

    public function testIsValidPin_RejectsAnythingElse(): void
    {
        foreach (['', '123', '12345', '12a4', ' 1234', '１２３４'] as $pin) {
            $this->assertFalse(TableServicePin::isValidPin($pin), $pin);
        }
    }
}
