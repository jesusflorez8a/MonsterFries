<?php
/**
 * @var string       $summary
 * @var int          $cashupId
 * @var list<string> $recipients
 * @var bool         $isPending
 */
?>
<div class="cash-count" id="cash_count">
    <?= $summary ?>
    <p class="cash-count-actions">
        <?php if ($recipients === []): ?>
            <span class="text-muted"><?= esc(lang('CashCountPlugin.no_recipients')) ?></span>
        <?php else: ?>
            <button type="button" class="btn btn-default btn-sm" id="cash_count_send"><?= esc(lang('CashCountPlugin.send', ['recipients' => implode(', ', $recipients)])) ?></button>
            <span id="cash_count_status"><?= $isPending ? esc(lang('CashCountPlugin.pending')) : '' ?></span>
        <?php endif; ?>
    </p>
</div>

<style>
    .cash-count { margin: 12px 0 0; }
    .cash-count table { margin: 0 auto; }
    .cash-count-actions { margin-top: 10px; text-align: center; }
</style>

<?php if ($recipients !== []): ?>
<script>
    (function () {
        const button = document.getElementById('cash_count_send');
        const status = document.getElementById('cash_count_status');
        button.addEventListener('click', function () {
            button.disabled = true;
            status.textContent = <?= json_encode(lang('CashCountPlugin.sending'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            $.post(<?= json_encode(site_url('plugins/cash_count/send/' . $cashupId), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)
                .done(function (response) { status.textContent = response.message; })
                .fail(function () { status.textContent = <?= json_encode(lang('CashCountPlugin.send_failed'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>; })
                .always(function () { button.disabled = false; });
        });
    })();
</script>
<?php endif; ?>
