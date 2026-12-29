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

    public function testOrderParts_AcceptsEachDishWithItsLinesAndPrice(): void
    {
        $parts = TableServicePlugin::orderParts([
            $this->line(1, 7, 'CHORI', 'Salchipapas', 1, '', 25900),
            $this->line(2, 40, 'Papa criolla', 'Base'),
            $this->line(3, 30, 'Coca', 'Bebidas', 2, '', 5000),
            $this->line(4, 99, 'Propina voluntaria', 'Propina', 1, '', 4000),
        ], self::TICKET_CONFIG + ['skipCategories' => ['Propina']]);

        $this->assertSame([
            ['CHORI', [1, 2], 25900.0],
            ['Coca', [3], 10000.0],
        ], array_map(fn (array $part): array => [$part['name'], array_column($part['lines'], 'line'), $part['price']], $parts));
    }

    public function testSentShare_AcceptsWhatWasAlreadySentOfTheMovedUnits(): void
    {
        $sent = TableServicePlugin::ticketUnits([
            $this->line(1, 30, 'Coca', 'Bebidas', 2),
        ], self::TICKET_CONFIG);
        $moved = TableServicePlugin::ticketUnits([
            $this->line(1, 30, 'Coca', 'Bebidas', 1),
            $this->line(2, 8, 'COSTI', 'Salchipapas'),
        ], self::TICKET_CONFIG);

        $this->assertSame([['Coca', 1.0]], array_map(fn (array $unit): array => [$unit['name'], $unit['quantity']], TableServicePlugin::sentShare($moved, $sent)));
    }

    public function testSuggestedTip_AcceptsPercentRoundedToHundreds(): void
    {
        $this->assertSame(4000.0, TableServicePlugin::suggestedTip(39900, 10));
        $this->assertSame(0.0, TableServicePlugin::suggestedTip(0, 10));
    }

    public function testTipBase_AcceptsDiscountedTotalsWithoutTheTip(): void
    {
        $base = TableServicePlugin::tipBase([
            1 => ['item_id' => 7, 'discounted_total' => '32900'],
            2 => ['item_id' => 30, 'discounted_total' => '0'],
            3 => ['item_id' => 99, 'discounted_total' => '4300'],
        ], 99);

        $this->assertSame(32900.0, $base);
        $this->assertSame(3300.0, TableServicePlugin::suggestedTip($base, 10));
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

    private function line(int $line, int $itemId, string $name, string $category, float $quantity = 1, string $note = '', float $price = 0): array
    {
        return ['line' => $line, 'item_id' => $itemId, 'name' => $name, 'category' => $category, 'quantity_purchased' => $quantity, 'description' => $note, 'item_unit_price' => $price];
    }
}
