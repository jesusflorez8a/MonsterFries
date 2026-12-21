<?php
/**
 * Styles are inline so the summary looks the same in an email as on the cash-up.
 *
 * @var array $count
 */

use App\Plugins\CashCountPlugin\CashCountPlugin;

$cell = 'border:1px solid #333;padding:3px 6px;font-family:Arial,sans-serif;font-size:13px;';
$label = $cell . 'text-align:center;';
$amount = $cell . 'text-align:right;white-space:nowrap;';
$cash = $count['byGroup'][CashCountPlugin::GROUP_CASH];
$card = $count['byGroup'][CashCountPlugin::GROUP_CARD];
$transfer = $count['byGroup'][CashCountPlugin::GROUP_TRANSFER];
$other = $count['byGroup'][CashCountPlugin::GROUP_OTHER];
$money = static fn (float $value): string => esc(to_currency((string) $value));

$rows = [
    [lang('CashCountPlugin.open_amount'), $count['open'], false],
    [lang('CashCountPlugin.sales_cash'), $cash['sales'], false],
];
if ($card['sales'] !== 0.0) {
    $rows[] = [lang('CashCountPlugin.sales_card'), $card['sales'], false];
}
$rows[] = [lang('CashCountPlugin.sales_transfer'), $transfer['sales'], false];
if ($other['sales'] !== 0.0) {
    $rows[] = [lang('CashCountPlugin.sales_other'), $other['sales'], false];
}
array_push(
    $rows,
    [lang('CashCountPlugin.total_sales'), $count['totalSales'], true],
    [lang('CashCountPlugin.before_taxes'), $count['beforeTaxes'], false],
    [lang('CashCountPlugin.taxes'), $count['taxes'], false],
    [lang('CashCountPlugin.cash_sales_open'), $count['cashSalesOpen'], true],
    [lang('CashCountPlugin.tips_cash'), $cash['tips'], false],
);
if ($card['tips'] !== 0.0) {
    $rows[] = [lang('CashCountPlugin.tips_card'), $card['tips'], false];
}
array_push(
    $rows,
    [lang('CashCountPlugin.tips_transfer'), $transfer['tips'], false],
    [lang('CashCountPlugin.total_tips'), $count['totalTips'], false],
);
foreach (['deliveries_cash' => $cash, 'deliveries_card' => $card, 'deliveries_transfer' => $transfer] as $key => $group) {
    if ($group['deliveries'] !== 0.0) {
        $rows[] = [lang('CashCountPlugin.' . $key), $group['deliveries'], false];
    }
}
if ($count['otherCashIn'] !== 0.0) {
    $rows[] = [lang('CashCountPlugin.other_cash_in'), $count['otherCashIn'], false];
}
array_push(
    $rows,
    [lang('CashCountPlugin.cash_in'), $count['cashIn'], true],
    [lang('CashCountPlugin.cash_expenses'), $count['expenses'], true],
    [lang('CashCountPlugin.cash_in_minus_out'), $count['expected'], true],
    [lang('CashCountPlugin.cash_counted'), $count['counted'], false],
    [lang('CashCountPlugin.cash_expected'), $count['expected'], false],
    [lang($count['shortfall'] >= 0 ? 'CashCountPlugin.shortfall' : 'CashCountPlugin.surplus'), abs($count['shortfall']), true],
);
?>
<table style="border-collapse:collapse;width:100%;max-width:520px;">
    <tr>
        <th colspan="2" style="background:#2f8be6;color:#fff;padding:12px;font-family:Arial,sans-serif;font-size:20px;"><?= esc(lang('CashCountPlugin.title')) ?></th>
    </tr>
    <tr>
        <td colspan="2" style="<?= $label ?>">
            <?= esc($count['company']) ?><br>
            <?= esc(lang('CashCountPlugin.period', [
                'open'  => to_datetime(strtotime($count['openDate'])),
                'close' => to_datetime(strtotime($count['closeDate'])),
            ])) ?>
        </td>
    </tr>
    <?php foreach ($rows as [$text, $value, $bold]): ?>
        <tr>
            <td style="<?= $label ?><?= $bold ? 'font-weight:bold;' : '' ?>"><?= esc($text) ?></td>
            <td style="<?= $amount ?><?= $bold ? 'font-weight:bold;' : '' ?>"><?= $money((float) $value) ?></td>
        </tr>
    <?php endforeach; ?>
    <tr>
        <td colspan="2" style="<?= $label ?>"><?= esc(lang('CashCountPlugin.cash_note')) ?></td>
    </tr>
    <tr>
        <td style="<?= $label ?>"><?= esc(lang('CashCountPlugin.card_line', [
            'sales'      => to_currency((string) $card['sales']),
            'tips'       => to_currency((string) $card['tips']),
            'deliveries' => to_currency((string) $card['deliveries']),
        ])) ?></td>
        <td style="<?= $amount ?>"><?= $money($count['groupTotals'][CashCountPlugin::GROUP_CARD]) ?></td>
    </tr>
    <tr>
        <td style="<?= $label ?>"><?= esc(lang('CashCountPlugin.transfer_line', [
            'sales'      => to_currency((string) $transfer['sales']),
            'tips'       => to_currency((string) $transfer['tips']),
            'deliveries' => to_currency((string) $transfer['deliveries']),
        ])) ?></td>
        <td style="<?= $amount ?>"><?= $money($count['groupTotals'][CashCountPlugin::GROUP_TRANSFER]) ?></td>
    </tr>
    <?php if ($count['expenseRows'] !== []): ?>
        <tr>
            <th colspan="2" style="<?= $label ?>background:#eee;"><?= esc(lang('CashCountPlugin.expense_detail')) ?></th>
        </tr>
        <?php foreach ($count['expenseRows'] as $expense): ?>
            <tr>
                <td style="<?= $cell ?>"><?= esc(trim($expense['category'] . ' · ' . $expense['description'], ' ·')) ?></td>
                <td style="<?= $amount ?>"><?= $money($expense['amount']) ?></td>
            </tr>
        <?php endforeach; ?>
    <?php endif; ?>
</table>
