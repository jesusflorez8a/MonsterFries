<?php

use App\Plugins\TableServicePlugin\TableServicePlugin;

/**
 * @var array $ticket
 * @var list<array> $lines
 * @var string|null $openedAt
 */

$added = array_filter($lines, fn (array $line): bool => (float) $line['quantity'] > 0);
$removed = array_filter($lines, fn (array $line): bool => (float) $line['quantity'] < 0);
$station = $ticket['station'] === TableServicePlugin::STATION_BAR ? lang('TableServicePlugin.bar') : lang('TableServicePlugin.kitchen');
$time = fn (?string $dateTime): string => $dateTime === null ? '' : date('H:i', strtotime($dateTime));
?>
<!DOCTYPE html>
<html lang="<?= esc(service('request')->getLocale(), 'attr') ?>">
<head>
    <meta charset="utf-8">
    <title><?= esc($station . ' · ' . $ticket['table_name']) ?></title>
    <style>
        @page { margin: 0; }
        body { width: 72mm; margin: 0 auto; padding: 3mm; color: #000; font-family: "Courier New", monospace; font-size: 14px; }
        h1 { margin: 0; font-size: 24px; text-align: center; letter-spacing: 2px; }
        .ticket-table { margin: 2px 0; font-size: 22px; font-weight: bold; text-align: center; }
        .ticket-meta { text-align: center; }
        hr { border: 0; border-top: 2px dashed #000; }
        .ticket-line { display: flex; gap: 6px; margin-top: 6px; font-size: 17px; font-weight: bold; }
        .ticket-qty { min-width: 30px; }
        .ticket-detail, .ticket-note { padding-left: 36px; }
        .ticket-note { font-weight: bold; text-transform: uppercase; }
        .ticket-removed { margin-top: 10px; padding: 2px; border: 2px solid #000; font-size: 16px; font-weight: bold; text-align: center; }
        .ticket-removed ~ .ticket-item .ticket-line { text-decoration: line-through; }
    </style>
</head>
<body>
    <h1><?= esc(mb_strtoupper($station)) ?></h1>
    <div class="ticket-table"><?= esc($ticket['table_name']) ?></div>
    <div class="ticket-meta">
        <?= esc($ticket['waiter_name']) ?> · <?= lang('TableServicePlugin.round', ['round' => (int) $ticket['round']]) ?><br>
        <?php if ($openedAt !== null): ?>
            <?= lang('TableServicePlugin.ticket_ordered', ['time' => $time($openedAt)]) ?> ·
        <?php endif; ?>
        <?= lang('TableServicePlugin.ticket_sent', ['time' => $time($ticket['created_at'])]) ?> · #<?= (int) $ticket['ticket_id'] ?>
    </div>
    <hr>

    <?php foreach ([$added, $removed] as $index => $group): ?>
        <?php if ($index === 1 && !empty($group)): ?>
            <div class="ticket-removed"><?= lang('TableServicePlugin.ticket_remove') ?></div>
        <?php endif; ?>
        <?php foreach ($group as $line): ?>
            <div class="ticket-item">
                <div class="ticket-line">
                    <span class="ticket-qty"><?= esc(TableServicePlugin::formatQuantity((float) $line['quantity'])) ?></span>
                    <span><?= esc($line['name']) ?></span>
                </div>
                <?php if ($line['detail'] !== ''): ?>
                    <div class="ticket-detail"><?= esc($line['detail']) ?></div>
                <?php endif; ?>
                <?php if ($line['note'] !== ''): ?>
                    <div class="ticket-note"><?= lang('TableServicePlugin.ticket_note') ?>: <?= esc($line['note']) ?></div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php endforeach; ?>
    <hr>
</body>
</html>
