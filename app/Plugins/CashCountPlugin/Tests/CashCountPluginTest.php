<?php

namespace App\Plugins\CashCountPlugin\Tests;

use App\Plugins\CashCountPlugin\CashCountPlugin;
use App\Plugins\CashCountPlugin\Models\CashCountEmail;
use Tests\Support\PluginTestCase;

class CashCountPluginTest extends PluginTestCase
{
    private const GROUPS = [
        'Efectivo'               => CashCountPlugin::GROUP_CASH,
        'Tarjeta de débito'      => CashCountPlugin::GROUP_CARD,
        'Transferencia Bancaria' => CashCountPlugin::GROUP_TRANSFER,
        'Monedero'               => CashCountPlugin::GROUP_TRANSFER,
    ];

    public function testSplitPayments_AcceptsTipsAndDeliveriesApartFromSales(): void
    {
        $byGroup = CashCountPlugin::splitPayments(
            [
                ['sale_id' => 1, 'payment_type' => 'Efectivo', 'amount' => 37900.0],
                ['sale_id' => 2, 'payment_type' => 'Monedero', 'amount' => 30400.0],
            ],
            [
                ['sale_id' => 1, 'category' => 'Propina', 'amount' => 3000.0],
                ['sale_id' => 2, 'category' => 'Domicilio', 'amount' => 4500.0],
            ],
            'Propina',
            'Domicilio',
            self::GROUPS
        );

        $this->assertSame(['sales' => 34900.0, 'tips' => 3000.0, 'deliveries' => 0.0], $byGroup[CashCountPlugin::GROUP_CASH]);
        $this->assertSame(['sales' => 25900.0, 'tips' => 0.0, 'deliveries' => 4500.0], $byGroup[CashCountPlugin::GROUP_TRANSFER]);
    }

    public function testSplitPayments_AcceptsMixedPaymentsSharingTheTip(): void
    {
        $byGroup = CashCountPlugin::splitPayments(
            [
                ['sale_id' => 1, 'payment_type' => 'Efectivo', 'amount' => 30000.0],
                ['sale_id' => 1, 'payment_type' => 'Tarjeta de débito', 'amount' => 10000.0],
            ],
            [['sale_id' => 1, 'category' => 'Propina', 'amount' => 4000.0]],
            'Propina',
            'Domicilio',
            self::GROUPS
        );

        $this->assertSame(['sales' => 27000.0, 'tips' => 3000.0, 'deliveries' => 0.0], $byGroup[CashCountPlugin::GROUP_CASH]);
        $this->assertSame(['sales' => 9000.0, 'tips' => 1000.0, 'deliveries' => 0.0], $byGroup[CashCountPlugin::GROUP_CARD]);
    }

    public function testSplitPayments_AcceptsUnknownPaymentTypesAsOther(): void
    {
        $byGroup = CashCountPlugin::splitPayments(
            [['sale_id' => 1, 'payment_type' => 'Adeudo', 'amount' => 20000.0]],
            [],
            'Propina',
            'Domicilio',
            self::GROUPS
        );

        $this->assertSame(20000.0, $byGroup[CashCountPlugin::GROUP_OTHER]['sales']);
    }

    public function testCount_AcceptsTheShiftFromTheCashSheet(): void
    {
        $empty = ['sales' => 0.0, 'tips' => 0.0, 'deliveries' => 0.0];
        $count = CashCountPlugin::count(
            [
                CashCountPlugin::GROUP_CASH     => ['sales' => 3187000.0, 'tips' => 60300.0, 'deliveries' => 0.0],
                CashCountPlugin::GROUP_CARD     => $empty,
                CashCountPlugin::GROUP_TRANSFER => ['sales' => 1481100.0, 'tips' => 32850.0, 'deliveries' => 67500.0],
                CashCountPlugin::GROUP_OTHER    => $empty,
            ],
            ['open' => 6677700.0, 'transfer' => 0.0, 'counted' => 5029350.0, 'taxes' => 0.0, 'expenses' => 4886500.0]
        );

        $this->assertSame(4668100.0, $count['totalSales']);
        $this->assertSame(9864700.0, $count['cashSalesOpen']);
        $this->assertSame(93150.0, $count['totalTips']);
        $this->assertSame(9925000.0, $count['cashIn']);
        $this->assertSame(5038500.0, $count['expected']);
        $this->assertSame(9150.0, $count['shortfall']);
        $this->assertSame(1581450.0, $count['groupTotals'][CashCountPlugin::GROUP_TRANSFER]);
    }

    public function testCount_RejectsMoreCashThanExpectedAsShortfall(): void
    {
        $empty = ['sales' => 0.0, 'tips' => 0.0, 'deliveries' => 0.0];
        $count = CashCountPlugin::count(
            [
                CashCountPlugin::GROUP_CASH     => ['sales' => 100000.0, 'tips' => 0.0, 'deliveries' => 0.0],
                CashCountPlugin::GROUP_CARD     => $empty,
                CashCountPlugin::GROUP_TRANSFER => $empty,
                CashCountPlugin::GROUP_OTHER    => $empty,
            ],
            ['open' => 50000.0, 'transfer' => 0.0, 'counted' => 152000.0, 'taxes' => 0.0, 'expenses' => 0.0]
        );

        $this->assertSame(-2000.0, $count['shortfall']);
    }

    public function testRetryDelay_AcceptsLongerWaitsUpToHalfAnHour(): void
    {
        $this->assertSame(5, CashCountEmail::retryDelay(0));
        $this->assertSame(5, CashCountEmail::retryDelay(1));
        $this->assertSame(15, CashCountEmail::retryDelay(3));
        $this->assertSame(30, CashCountEmail::retryDelay(500));
    }
}
