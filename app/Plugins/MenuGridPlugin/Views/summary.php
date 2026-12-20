<?php
/**
 * @var list<array{name: string, quantity: string, total: string, options: list<array{name: string, quantity: string, total: string}>}> $lines
 */
?>
<?php if (!empty($lines)): ?>
<div id="menu_grid_summary" class="menu-grid-summary">
    <h5 class="menu-grid-summary-title"><?= lang('MenuGridPlugin.summary') ?></h5>
    <table class="sales_table_100">
        <?php foreach ($lines as $line): ?>
            <tr>
                <td class="menu-grid-summary-quantity"><?= to_quantity_decimals($line['quantity']) ?> ×</td>
                <td><?= esc($line['name']) ?></td>
                <td class="menu-grid-summary-total"><?= to_currency($line['total']) ?></td>
            </tr>
            <?php foreach ($line['options'] as $option): ?>
                <tr class="menu-grid-summary-option">
                    <td></td>
                    <td><?= to_quantity_decimals($option['quantity']) ?> × <?= esc($option['name']) ?></td>
                    <td class="menu-grid-summary-total"><?= (float) $option['total'] !== 0.0 ? to_currency($option['total']) : '' ?></td>
                </tr>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </table>
</div>

<style>
    .menu-grid-summary { margin-bottom: 10px; padding-bottom: 6px; border-bottom: 2px solid #ddd; }
    .menu-grid-summary-title { margin: 0 0 6px; font-weight: bold; text-transform: uppercase; }
    .menu-grid-summary td { padding: 2px 0; vertical-align: top; }
    .menu-grid-summary-quantity { width: 42px; font-weight: bold; white-space: nowrap; }
    .menu-grid-summary-option td { padding-top: 0; font-size: 12px; color: #666; }
    .menu-grid-summary-total { text-align: right; white-space: nowrap; }
</style>
<?php endif; ?>
