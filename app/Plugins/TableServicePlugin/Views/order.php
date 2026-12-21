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

<?php if ($role !== TableServicePlugin::ROLE_WAITER && !$cartIsEmpty): ?>
    <!-- Moved into the order summary by the script below. -->
    <div class="ts-checkout" id="table_service_checkout" hidden>
        <div id="table_service_pay_choose">
            <div class="ts-checkout-title"><?= lang('TableServicePlugin.pay_with') ?></div>
            <div class="ts-checkout-methods" id="table_service_pay_methods"></div>
        </div>
        <div id="table_service_pay_amount_step" hidden>
            <label class="ts-checkout-title" for="table_service_pay_amount" id="table_service_pay_question"></label>
            <input type="text" inputmode="numeric" class="form-control" id="table_service_pay_amount">
            <button type="button" class="btn btn-success btn-block" id="table_service_pay_all"></button>
            <button type="button" class="btn btn-success btn-block" id="table_service_pay_add"><?= lang('TableServicePlugin.pay_add') ?></button>
            <button type="button" class="btn btn-default btn-block" id="table_service_pay_back"><?= lang('TableServicePlugin.cancel') ?></button>
        </div>
    </div>
<?php endif; ?>

<div class="ts-busy" id="table_service_busy" hidden><span><?= lang('TableServicePlugin.loading') ?></span></div>

<style>
    .ts-checkout { margin: 10px 0; padding: 10px; border: 2px solid #ffd23f; border-radius: 14px; background: #fffaf0; }
    .ts-checkout-title { display: block; margin-bottom: 8px; font-weight: bold; text-align: center; }
    .ts-checkout input { margin-bottom: 8px; font-size: 20px; font-weight: bold; text-align: right; }
    .ts-checkout-methods { display: grid; grid-template-columns: 1fr 1fr; gap: 6px; }
    .ts-checkout-methods .btn { white-space: normal; font-weight: bold; }
    .ts-busy { position: fixed; inset: 0; z-index: 3000; display: flex; align-items: center; justify-content: center; background: rgba(255, 250, 240, 0.55); }
    .ts-busy[hidden] { display: none; }
    .ts-busy span { padding: 12px 22px; border-radius: 14px; background: #1f3d1a; color: #ffd23f; font-size: 18px; font-weight: bold; }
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
        const payTexts = <?= json_encode(['question' => lang('TableServicePlugin.pay_amount', ['method' => '{method}']), 'all' => lang('TableServicePlugin.pay_all', ['amount' => '{amount}'])], $jsonFlags) ?>;
        const busy = document.getElementById('table_service_busy');

        // Each tap reloads the register; a short delay keeps quick reloads from flashing.
        let busyTimer = null;
        function showBusy() {
            if (busyTimer === null) {
                busyTimer = setTimeout(function () { busy.hidden = false; }, 250);
            }
        }
        document.addEventListener('submit', showBusy, true);
        window.addEventListener('pageshow', function () {
            clearTimeout(busyTimer);
            busyTimer = null;
            busy.hidden = true;
        });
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
                showBusy();
                $.post(urls.base + 'tip', {mode: button.dataset.tsTip, amount: document.getElementById('table_service_tip_amount').value})
                    .always(function () { window.location.href = urls.sales; });
            });
        });

        // The payment panel comes after this view in the page.
        $(function () {
            document.querySelectorAll('select[name="payment_type"]').forEach(relabelPayments);
            setUpCheckout();
        });

        // Charging happens inside the order summary: pick a payment type, then pay all that is
        // left with it or type part of it and pick another type for the rest.
        function setUpCheckout() {
            const checkout = document.getElementById('table_service_checkout');
            const paymentDetails = document.getElementById('payment_details');
            if (!checkout || !paymentDetails) {
                return;
            }
            paymentDetails.parentNode.insertBefore(checkout, paymentDetails);
            checkout.hidden = false;

            const addButton = document.getElementById('add_payment_button');
            const select = document.getElementById('payment_types');
            const tendered = document.querySelector('#amount_tendered.non-giftcard-input');
            if (!addButton || !select || !tendered) {
                // Nothing left to pay: OSPOS shows Complete instead.
                checkout.hidden = true;
                return;
            }
            tendered.closest('form').hidden = true;
            addButton.style.display = 'none';

            const remaining = tendered.value;
            const choose = document.getElementById('table_service_pay_choose');
            const step = document.getElementById('table_service_pay_amount_step');
            const amount = document.getElementById('table_service_pay_amount');
            const payAll = document.getElementById('table_service_pay_all');
            const payAdd = document.getElementById('table_service_pay_add');
            payAll.textContent = payTexts.all.replace('{amount}', remaining);

            function addPayment(value) {
                if (value.trim() === '') {
                    amount.focus();
                    return;
                }
                step.querySelectorAll('button').forEach(function (button) { button.disabled = true; });
                showBusy();
                tendered.value = value;
                addButton.click();
            }

            Array.from(select.options).forEach(function (option) {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'btn btn-success';
                button.textContent = option.textContent;
                button.addEventListener('click', function () {
                    $(select).val(option.value).trigger('change');
                    document.getElementById('table_service_pay_question').textContent = payTexts.question.replace('{method}', option.textContent);
                    amount.value = '';
                    choose.hidden = true;
                    step.hidden = false;
                    amount.focus();
                });
                document.getElementById('table_service_pay_methods').appendChild(button);
            });

            payAll.addEventListener('click', function () { addPayment(remaining); });
            payAdd.addEventListener('click', function () { addPayment(amount.value); });
            amount.addEventListener('keydown', function (event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    addPayment(amount.value);
                }
            });
            document.getElementById('table_service_pay_back').addEventListener('click', function () {
                step.hidden = true;
                choose.hidden = false;
            });
        }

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
