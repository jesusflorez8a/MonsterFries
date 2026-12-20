<?php
/**
 * @var string $tableName
 * @var string $waiterName
 * @var string $role
 * @var bool $cartIsEmpty
 */

use App\Plugins\TableServicePlugin\TableServicePlugin;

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

<style>
    .ts-order { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 10px; padding: 10px 16px; border-radius: 14px; background: #1f3d1a; color: #fff; }
    .ts-order-table { margin-right: 10px; font-size: 22px; font-weight: bold; color: #ffd23f; }
    .ts-order-waiter { font-size: 16px; }
    /* With the table picker and suspended list gone, only managers keep something in the top bar. */
    #mode_form:not(:has(#sales_takings_button)) { display: none !important; }
    #mode_form li:has(select[name="dinner_table"]), #mode_form li:has(+ li select[name="dinner_table"]), #show_suspended_sales_button { display: none !important; }
    <?php if ($role === TableServicePlugin::ROLE_WAITER): ?>
    /* Waiters take the order and suspend it; a manager charges it. */
    #payment_details, #payment_totals, #cancel_sale_button { display: none !important; }
    <?php endif; ?>
</style>

<?php if ($cartIsEmpty): ?>
<script>
    document.getElementById('table_service_leave').addEventListener('click', function () {
        $.post(<?= json_encode(site_url('plugins/table_service/leave'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>).always(function () {
            window.location.href = <?= json_encode(site_url('sales'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        });
    });
</script>
<?php endif; ?>
