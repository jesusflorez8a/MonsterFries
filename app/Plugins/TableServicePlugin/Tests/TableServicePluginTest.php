<?php

namespace App\Plugins\TableServicePlugin\Tests;

use App\Plugins\TableServicePlugin\Models\TableServicePin;
use App\Plugins\TableServicePlugin\TableServicePlugin;
use Tests\Support\PluginTestCase;

class TableServicePluginTest extends PluginTestCase
{
    private const TICKET_CONFIG = [
        'barCategories'  => ['Bebidas'],
        'optionCategory' => 'Base',
        'buildCategory'  => 'Arma',
        'buildStarts'    => ['Base de papa'],
    ];

    public function testTicketUnits_AcceptsDishesWithTheirOptionsBuildsAndDrinks(): void
    {
        $units = TableServicePlugin::ticketUnits([
            $this->line(3, 30, 'Coca', 'Bebidas', 2),
            $this->line(1, 7, 'CHORI', 'Salchipapas', 1, 'Sin cebolla'),
            $this->line(2, 40, 'Papa criolla', 'Base'),
            $this->line(4, 12, 'Base de papa', 'Arma'),
            $this->line(5, 41, 'Papa francesa', 'Base'),
            $this->line(6, 20, 'Tocineta', 'Arma'),
            $this->line(7, 30, 'Coca', 'Bebidas', 1),
        ], self::TICKET_CONFIG);

        $this->assertSame([
            ['kitchen', 'CHORI', 'Papa criolla', 'Sin cebolla', 1.0],
            ['bar', 'Coca', '', '', 3.0],
            ['kitchen', lang('TableServicePlugin.build_number', ['number' => 1]), 'Papa francesa · Tocineta', '', 1.0],
        ], array_map(fn (array $unit): array => [$unit['station'], $unit['name'], $unit['detail'], $unit['note'], $unit['quantity']], array_values($units)));
    }

    public function testTicketChanges_AcceptsOnlyWhatChangedSinceTheLastRound(): void
    {
        $firstRound = TableServicePlugin::ticketUnits([
            $this->line(1, 7, 'CHORI', 'Salchipapas'),
            $this->line(2, 40, 'Papa criolla', 'Base'),
            $this->line(3, 8, 'COSTI', 'Salchipapas'),
            $this->line(4, 41, 'Papa francesa', 'Base'),
            $this->line(5, 30, 'Coca', 'Bebidas'),
        ], self::TICKET_CONFIG);

        // Resuming renumbers the lines; COSTI is gone, one more Coca and a new dish came in.
        $secondRound = TableServicePlugin::ticketUnits([
            $this->line(1, 7, 'CHORI', 'Salchipapas'),
            $this->line(2, 40, 'Papa criolla', 'Base'),
            $this->line(3, 30, 'Coca', 'Bebidas', 2),
            $this->line(4, 9, 'FILI', 'Salchipapas'),
            $this->line(5, 40, 'Papa criolla', 'Base'),
        ], self::TICKET_CONFIG);

        $changes = TableServicePlugin::ticketChanges($secondRound, $firstRound);

        $this->assertSame([
            ['bar', 'Coca', 1.0],
            ['kitchen', 'FILI', 1.0],
            ['kitchen', 'COSTI', -1.0],
        ], array_map(fn (array $unit): array => [$unit['station'], $unit['name'], $unit['quantity']], $changes));
        $this->assertSame([], TableServicePlugin::ticketChanges($secondRound, $secondRound));
    }

    public function testFormatQuantity_AcceptsWholeAndFractionalQuantities(): void
    {
        $this->assertSame('2', TableServicePlugin::formatQuantity(2.0));
        $this->assertSame('1,5', TableServicePlugin::formatQuantity(-1.5));
    }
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

    private function line(int $line, int $itemId, string $name, string $category, float $quantity = 1, string $note = ''): array
    {
        return ['line' => $line, 'item_id' => $itemId, 'name' => $name, 'category' => $category, 'quantity_purchased' => $quantity, 'description' => $note];
    }
}
