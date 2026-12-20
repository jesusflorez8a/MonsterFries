<?php
/**
 * @var string $tableName
 * @var string $waiterName
 * @var string $role
 * @var bool $cartIsEmpty
 * @var bool $tipEnabled
 * @var float $tipPercent
 * @var float $tipAmount
 * @var array<string, string|null> $paymentTypes
 */

use App\Plugins\TableServicePlugin\TableServicePlugin;

$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
// Payment types this restaurant does not take are hidden, and some are shown under a local name.
$paymentLabels = [];
foreach ($paymentTypes as $key => $label) {
    $paymentLabels[lang('Sales.' . $key)] = $label;
}
?>
<div id="table_service_order" class="ts-order">
    <div class="ts-order-title">
        <span class="ts-order-table"><?= esc($tableName) ?></span>
        <span class="ts-order-waiter"><?= esc(lang('TableServicePlugin.taken_by', ['name' => $waiterName])) ?></span>
    </div>
    <?php if ($cartIsEmpty): ?>
        <button type="button" class="btn btn-default ts-order-leave" id="table_service_leave"><?= lang('TableServicePlugin.back_to_map') ?></button>
    <?php endif; ?>
</div>

<?php if ($tipEnabled): ?>
    <div class="ts-tip" id="table_service_tip">
        <span class="ts-tip-title">
            <?= lang('TableServicePlugin.tip') ?>:
            <strong><?= $tipAmount > 0 ? esc(to_currency($tipAmount)) : lang('TableServicePlugin.no_tip') ?></strong>
        </span>
        <button type="button" class="btn btn-success" data-ts-tip="percent"><?= lang('TableServicePlugin.tip_percent', ['percent' => $tipPercent]) ?></button>
        <span class="ts-tip-other">
            <input type="text" inputmode="numeric" class="form-control" id="table_service_tip_amount" placeholder="<?= esc(lang('TableServicePlugin.tip_other'), 'attr') ?>">
            <button type="button" class="btn btn-default" data-ts-tip="amount"><?= lang('TableServicePlugin.tip_set') ?></button>
        </span>
        <?php if ($tipAmount > 0): ?>
            <button type="button" class="btn btn-default" data-ts-tip="none"><?= lang('TableServicePlugin.no_tip') ?></button>
        <?php endif; ?>
    </div>
<?php endif; ?>

<style>
    .ts-order { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 10px; padding: 10px 16px; border-radius: 14px; background: #1f3d1a; color: #fff; }
    .ts-order-table { margin-right: 10px; font-size: 22px; font-weight: bold; color: #ffd23f; }
    .ts-order-waiter { font-size: 16px; }
    .ts-tip { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-bottom: 10px; padding: 8px 14px; border: 2px solid #ffd23f; border-radius: 14px; background: #fffaf0; }
    .ts-tip-title { margin-right: auto; font-size: 16px; }
    .ts-tip-other { display: flex; gap: 6px; }
    .ts-tip-other input { width: 130px; }
    /* With the table picker and suspended list gone, only managers keep something in the top bar. */
    #mode_form:not(:has(#sales_takings_button)) { display: none !important; }
    #mode_form li:has(select[name="dinner_table"]), #mode_form li:has(+ li select[name="dinner_table"]), #show_suspended_sales_button { display: none !important; }
    <?php if ($role === TableServicePlugin::ROLE_WAITER): ?>
    /* Waiters take the order and suspend it; a manager charges it. */
    #payment_details, #payment_totals, #cancel_sale_button { display: none !important; }
    <?php endif; ?>
</style>

<script>
    (function () {
        const urls = <?= json_encode(['base' => site_url('plugins/table_service/'), 'sales' => site_url('sales')], $jsonFlags) ?>;
        const paymentLabels = <?= json_encode((object) $paymentLabels, $jsonFlags) ?>;

        const leave = document.getElementById('table_service_leave');
        if (leave) {
            leave.addEventListener('click', function () {
                $.post(urls.base + 'leave').always(function () { window.location.href = urls.sales; });
            });
        }

        document.querySelectorAll('[data-ts-tip]').forEach(function (button) {
            button.addEventListener('click', function () {
                button.disabled = true;
                $.post(urls.base + 'tip', {mode: button.dataset.tsTip, amount: document.getElementById('table_service_tip_amount').value})
                    .always(function () { window.location.href = urls.sales; });
            });
        });

        // The payment panel comes after this view in the page.
        $(function () {
            document.querySelectorAll('select[name="payment_type"]').forEach(relabelPayments);
        });

        function relabelPayments(select) {
            Array.from(select.options).forEach(function (option) {
                if (!Object.prototype.hasOwnProperty.call(paymentLabels, option.value)) {
                    return;
                }
                if (paymentLabels[option.value] === null) {
                    option.remove();
                } else {
                    option.textContent = paymentLabels[option.value];
                }
            });
            if ($(select).data('selectpicker')) {
                $(select).selectpicker('refresh');
            }
        }
    })();
</script>
