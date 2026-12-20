<?php
/**
 * @var list<array{name: string, quantity: string, total: string, build: ?int, options: list<array{name: string, quantity: string, total: string}>}> $lines
 * @var list<array{head: int, option: ?int, optionName: string, members: list<int>, build: ?int}> $cartGroups
 */

$buildLabel = fn (int $number): string => lang('MenuGridPlugin.build_number', ['number' => $number]);

foreach ($cartGroups as &$group) {
    $group['buildLabel'] = $group['build'] === null ? '' : $buildLabel($group['build']);
}
unset($group);
?>
<?php if (!empty($lines)): ?>
<div id="menu_grid_summary" class="menu-grid-summary">
    <h5 class="menu-grid-summary-title"><?= lang('MenuGridPlugin.summary') ?></h5>
    <table class="sales_table_100">
        <?php foreach ($lines as $line): ?>
            <tr>
                <td class="menu-grid-summary-quantity"><?= to_quantity_decimals($line['quantity']) ?> ×</td>
                <td><?= esc($line['build'] === null ? $line['name'] : $buildLabel($line['build'])) ?></td>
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
    .menu-grid-cart-label { display: inline-block; margin-top: 3px; padding: 1px 8px; border-radius: 10px; background: #ffd23f; color: #1f3d1a; font-size: 12px; font-weight: bold; }
    .menu-grid-cart-member > td:first-child { border-left: 4px solid #ffd23f; }
    .menu-grid-cart-member .delete_item_button { opacity: 0.85; }
</style>

<script>
    // Shows each dish's cart lines together: the dish carries its option, and a build its
    // toppings right under it. Deleting the dish deletes all of its lines.
    (function () {
        const groups = <?= json_encode($cartGroups, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const deleteUrl = <?= json_encode(site_url('sales/deleteItem/'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const salesUrl = <?= json_encode(site_url('sales'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

        function rowsOf(line) {
            const button = document.querySelector('#cart_contents button[data-item-id="' + line + '"]');
            if (!button) {
                return [];
            }
            const row = button.closest('tr');
            return [row, row.nextElementSibling].filter(Boolean);
        }

        function addLabel(rows, text) {
            if (rows.length === 0 || text === '') {
                return;
            }
            const label = document.createElement('div');
            label.className = 'menu-grid-cart-label';
            label.textContent = text;
            rows[0].children[2].appendChild(label);
        }

        groups.forEach(function (group) {
            const head = rowsOf(group.head);
            if (head.length === 0) {
                return;
            }

            addLabel(head, [group.buildLabel, group.optionName].filter(Boolean).join(' · '));
            if (group.option !== null) {
                rowsOf(group.option).forEach(function (row) {
                    row.hidden = true;
                });
            }

            // The cart lists the newest line first, so move the build above its toppings.
            let top = null;
            group.members.forEach(function (line) {
                const rows = rowsOf(line);
                rows.forEach(function (row) {
                    row.classList.add('menu-grid-cart-member');
                });
                addLabel(rows, group.buildLabel);
                if (rows.length > 0 && (top === null || line > top.line)) {
                    top = {line: line, row: rows[0]};
                }
            });
            if (top !== null) {
                top.row.before(...head);
            }

            const button = head[0].querySelector('.delete_item_button');
            if (!button) {
                return;
            }
            // Taken out of the register's own single-line delete handler, bound later on page ready.
            button.classList.remove('delete_item_button');
            button.addEventListener('click', async function () {
                button.disabled = true;
                const lines = group.members.concat(group.option === null ? [] : [group.option], [group.head]);
                for (const line of lines) {
                    await $.post(deleteUrl + line);
                }
                window.location.href = salesUrl;
            });
        });
    })();
</script>

<script>
    // The line description is used as an optional note to the kitchen, saved as soon as it changes.
    (function () {
        const noteLabel = <?= json_encode(lang('MenuGridPlugin.note'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const placeholder = <?= json_encode(lang('MenuGridPlugin.note_placeholder'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

        document.querySelectorAll('#cart_contents input[name="description"]').forEach(function (input) {
            input.placeholder = placeholder;
            input.removeAttribute('onclick');
            const labelCell = input.closest('td').previousElementSibling;
            if (labelCell) {
                labelCell.textContent = noteLabel;
            }
            input.addEventListener('change', function () {
                if (input.form) {
                    input.form.submit();
                }
            });
        });
    })();
</script>
<?php endif; ?>
