<?php

namespace App\Plugins\CashCountPlugin;

use App\Libraries\Email_lib;
use App\Libraries\Plugins\BasePlugin;
use App\Models\Cashup;
use App\Models\PluginMigrationModel;
use App\Plugins\CashCountPlugin\Models\CashCountData;
use App\Plugins\CashCountPlugin\Models\CashCountEmail;
use CodeIgniter\Events\Events;
use Config\Database;
use Config\OSPOS;
use Throwable;

/**
 * The cash count of a shift: when a cash-up is closed it works out what came in by cash, card
 * and transfer (sales, tips and delivery charges apart), what went out in cash expenses, and how
 * the counted cash compares with what was expected; it shows it on the cash-up and emails it.
 */
class CashCountPlugin extends BasePlugin
{
    public const GROUP_CASH = 'cash';
    public const GROUP_CARD = 'card';
    public const GROUP_TRANSFER = 'transfer';
    public const GROUP_OTHER = 'other';

    public function getPluginId(): string
    {
        return 'cash_count';
    }

    public function getPluginName(): string
    {
        return lang('CashCountPlugin.name');
    }

    public function getPluginDescription(): string
    {
        return lang('CashCountPlugin.description');
    }

    public function getVersion(): string
    {
        return '1.0.0';
    }

    public function registerEvents(): void
    {
        Events::on('cashup_saved', $this->onCashupSaved(...));
        Events::on('view:cashups_form', $this->renderSummary(...));
        Events::on('plugin_tasks', $this->sendPending(...));
    }

    public function install(): bool
    {
        return $this->setSetting('recipients', '')
            && $this->setSetting('tip_category', '')
            && $this->setSetting('delivery_category', '');
    }

    public function uninstall(): bool
    {
        Database::forge()->dropTable('cash_count_emails', true);
        (new PluginMigrationModel())->setVersion($this->getPluginId(), 0);

        return true;
    }

    public function getConfigView(): ?string
    {
        return __DIR__ . '/Views/config';
    }

    public function onCashupSaved(int $cashupId, array $pluginData = []): void
    {
        $this->sendFor($cashupId);
    }

    public function renderSummary(array $data = []): void
    {
        try {
            $count = $this->countFor((int) ($data['cashup_id'] ?? 0));
        } catch (Throwable $e) {
            // The cash-up form still opens if the count cannot be worked out.
            log_message('error', 'Could not work out the cash count: ' . $e->getMessage());

            return;
        }
        if ($count === null) {
            return;
        }

        echo $this->renderView('form_summary', [
            'summary'    => $this->renderView('summary', ['count' => $count]),
            'cashupId'   => $count['cashupId'],
            'recipients' => $this->recipients(),
            'isPending'  => $this->isPending($count['cashupId']),
        ]);
    }

    /**
     * Emails the count of a closed cash-up to the configured recipients. If it cannot be sent
     * now, as when there is no connection, it stays pending for sendPending().
     */
    public function sendFor(int $cashupId): bool
    {
        $count = $this->countFor($cashupId);
        if ($count === null || $this->recipients() === []) {
            return false;
        }

        try {
            model(CashCountEmail::class)->enqueue($cashupId);
        } catch (Throwable $e) {
            log_message('error', "Could not queue cash count {$cashupId}: " . $e->getMessage());
        }

        return $this->sendAndForget($count);
    }

    public function isPending(int $cashupId): bool
    {
        try {
            return $this->recipients() !== [] && model(CashCountEmail::class)->isPending($cashupId);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Retries the emails that could not be sent. It stops at the first failure, since the rest
     * would most likely fail the same way; the failed one goes to the back of the queue.
     */
    public function sendPending(): void
    {
        $queue = model(CashCountEmail::class);
        $queue->dropExpired();
        if ($this->recipients() === []) {
            return;
        }

        foreach ($queue->due() as $email) {
            $count = $this->countFor($email['cashup_id']);
            if ($count === null) {
                $queue->delete($email['cashup_id']);

                continue;
            }

            $queue->postpone($email['cashup_id'], $email['attempts'] + 1);
            if (!$this->sendAndForget($count)) {
                return;
            }
        }
    }

    /**
     * The count of a closed cash-up, or null while it is still open.
     */
    public function countFor(int $cashupId): ?array
    {
        if ($cashupId <= 0) {
            return null;
        }

        $cashup = model(Cashup::class)->get_info($cashupId);
        if (empty($cashup->cashup_id) || (int) $cashup->deleted === 1 || self::isOpen($cashup)) {
            return null;
        }

        $start = (string) $cashup->open_date;
        $end = (string) $cashup->close_date;
        $data = model(CashCountData::class);
        $tipCategory = (string) $this->getSetting('tip_category', '');
        $deliveryCategory = (string) $this->getSetting('delivery_category', '');

        $byGroup = self::splitPayments(
            $data->payments($start, $end),
            $data->lineTotals($start, $end, array_values(array_filter([$tipCategory, $deliveryCategory]))),
            $tipCategory,
            $deliveryCategory,
            self::paymentGroups()
        );
        $expenses = $data->expenses($start, $end, lang('Sales.cash'));

        return self::count(
            $byGroup,
            [
                'open'     => (float) $cashup->open_amount_cash,
                'transfer' => (float) $cashup->transfer_amount_cash,
                'counted'  => (float) $cashup->closed_amount_cash,
                'taxes'    => $data->taxes($start, $end),
                'expenses' => array_sum(array_column($expenses, 'amount')),
            ]
        ) + [
            'cashupId'    => (int) $cashup->cashup_id,
            'company'     => (string) config(OSPOS::class)->settings['company'],
            'openDate'    => $start,
            'closeDate'   => $end,
            'expenseRows' => $expenses,
        ];
    }

    /**
     * Which payment types count as cash, card or transfer, by the names payments are stored with.
     *
     * @return array<string, string>
     */
    public static function paymentGroups(): array
    {
        return [
            lang('Sales.cash')          => self::GROUP_CASH,
            lang('Sales.debit')         => self::GROUP_CARD,
            lang('Sales.credit')        => self::GROUP_CARD,
            lang('Sales.bank_transfer') => self::GROUP_TRANSFER,
            lang('Sales.wallet')        => self::GROUP_TRANSFER,
            lang('Sales.check')         => self::GROUP_TRANSFER,
        ];
    }

    /**
     * Splits what was paid with each group into sales, tips and delivery charges. A sale paid
     * several ways shares its tip and delivery charge among its payments by their amounts.
     *
     * @param list<array{sale_id: int, payment_type: string, amount: float}> $payments
     * @param list<array{sale_id: int, category: string, amount: float}>     $lineTotals
     * @param array<string, string>                                         $groups     payment type => group
     *
     * @return array<string, array{sales: float, tips: float, deliveries: float}>
     */
    public static function splitPayments(array $payments, array $lineTotals, string $tipCategory, string $deliveryCategory, array $groups): array
    {
        $result = [];
        foreach ([self::GROUP_CASH, self::GROUP_CARD, self::GROUP_TRANSFER, self::GROUP_OTHER] as $group) {
            $result[$group] = ['sales' => 0.0, 'tips' => 0.0, 'deliveries' => 0.0];
        }

        $extras = [];
        foreach ($lineTotals as $line) {
            $kind = match ($line['category']) {
                $tipCategory      => 'tips',
                $deliveryCategory => 'deliveries',
                default           => null,
            };
            if ($kind !== null && $line['category'] !== '') {
                $extras[$line['sale_id']][$kind] = ($extras[$line['sale_id']][$kind] ?? 0.0) + $line['amount'];
            }
        }

        $paidBySale = [];
        foreach ($payments as $payment) {
            $paidBySale[$payment['sale_id']] = ($paidBySale[$payment['sale_id']] ?? 0.0) + $payment['amount'];
        }

        foreach ($payments as $payment) {
            $group = $groups[$payment['payment_type']] ?? self::GROUP_OTHER;
            $paid = $paidBySale[$payment['sale_id']];
            $share = $paid !== 0.0 ? $payment['amount'] / $paid : 0.0;
            $tip = ($extras[$payment['sale_id']]['tips'] ?? 0.0) * $share;
            $delivery = ($extras[$payment['sale_id']]['deliveries'] ?? 0.0) * $share;

            $result[$group]['tips'] += $tip;
            $result[$group]['deliveries'] += $delivery;
            $result[$group]['sales'] += $payment['amount'] - $tip - $delivery;
        }

        return array_map(static fn (array $totals): array => array_map(static fn (float $value): float => round($value, 2), $totals), $result);
    }

    /**
     * The figures of the count: income by group, the cash that should be in the drawer and how
     * the counted cash compares (positive shortfall means cash is missing).
     *
     * @param array<string, array{sales: float, tips: float, deliveries: float}> $byGroup
     * @param array{open: float, transfer: float, counted: float, taxes: float, expenses: float} $cash
     */
    public static function count(array $byGroup, array $cash): array
    {
        $totalSales = array_sum(array_column($byGroup, 'sales'));
        $cashIn = $cash['open'] + $byGroup[self::GROUP_CASH]['sales'] + $byGroup[self::GROUP_CASH]['tips']
            + $byGroup[self::GROUP_CASH]['deliveries'] + $cash['transfer'];
        $expected = $cashIn - $cash['expenses'];

        $groupTotals = [];
        foreach ($byGroup as $group => $totals) {
            $groupTotals[$group] = $totals['sales'] + $totals['tips'] + $totals['deliveries'];
        }

        return [
            'byGroup'       => $byGroup,
            'groupTotals'   => $groupTotals,
            'open'          => $cash['open'],
            'otherCashIn'   => $cash['transfer'],
            'totalSales'    => $totalSales,
            'taxes'         => $cash['taxes'],
            'beforeTaxes'   => $totalSales - $cash['taxes'],
            'cashSalesOpen' => $cash['open'] + $byGroup[self::GROUP_CASH]['sales'],
            'totalTips'     => array_sum(array_column($byGroup, 'tips')),
            'cashIn'        => $cashIn,
            'expenses'      => $cash['expenses'],
            'expected'      => $expected,
            'counted'       => $cash['counted'],
            'shortfall'     => round($expected - $cash['counted'], 2),
        ];
    }

    private static function isOpen(object $cashup): bool
    {
        return (float) $cashup->closed_amount_cash === 0.0
            && (float) $cashup->closed_amount_due === 0.0
            && (float) $cashup->closed_amount_card === 0.0
            && (float) $cashup->closed_amount_check === 0.0;
    }

    /**
     * @return list<string>
     */
    private function recipients(): array
    {
        $recipients = preg_split('/[\s,;]+/', (string) $this->getSetting('recipients', ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_filter($recipients, static fn (string $email): bool => filter_var($email, FILTER_VALIDATE_EMAIL) !== false));
    }

    private function sendAndForget(array $count): bool
    {
        if (!$this->send($count)) {
            return false;
        }

        try {
            model(CashCountEmail::class)->delete($count['cashupId']);
        } catch (Throwable $e) {
            log_message('error', "Could not clear cash count {$count['cashupId']} from the queue: " . $e->getMessage());
        }

        return true;
    }

    private function send(array $count): bool
    {
        $recipients = $this->recipients();
        if ($recipients === []) {
            return false;
        }

        $subject = lang('CashCountPlugin.email_subject', [
            'company' => $count['company'],
            'date'    => to_datetime(strtotime($count['closeDate'])),
        ]);
        $message = $this->renderView('summary', ['count' => $count]);

        try {
            $sent = (new Email_lib())->sendEmail(implode(',', $recipients), $subject, $message);
        } catch (Throwable $e) {
            log_message('error', "Could not email cash count {$count['cashupId']}: " . $e->getMessage());

            return false;
        }

        if (!$sent) {
            log_message('error', "Could not email cash count {$count['cashupId']}.");
        }

        return $sent;
    }
}
