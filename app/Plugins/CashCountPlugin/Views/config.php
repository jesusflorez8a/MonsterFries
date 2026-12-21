<?php
/**
 * @var array $settings
 */
?>
<?= form_open(site_url('plugins/saveConfig/cash_count'), ['id' => 'config_form', 'class' => 'form-horizontal']) ?>
<div id="config_wrapper">
    <fieldset id="config_info">
        <ul id="error_message_box" class="error_message_box"></ul>

        <div class="form-group form-group-sm">
            <?= form_label(lang('CashCountPlugin.recipients'), 'recipients', ['class' => 'control-label col-xs-3']) ?>
            <div class="col-xs-8">
                <?= form_input([
                    'name'        => 'recipients',
                    'id'          => 'recipients',
                    'class'       => 'form-control input-sm',
                    'value'       => $settings['recipients'] ?? '',
                    'placeholder' => lang('CashCountPlugin.recipients_placeholder'),
                ]) ?>
                <span class="help-block"><?= esc(lang('CashCountPlugin.recipients_help')) ?></span>
            </div>
        </div>

        <div class="form-group form-group-sm">
            <?= form_label(lang('CashCountPlugin.tip_category'), 'tip_category', ['class' => 'control-label col-xs-3']) ?>
            <div class="col-xs-8">
                <?= form_input(['name' => 'tip_category', 'id' => 'tip_category', 'class' => 'form-control input-sm', 'value' => $settings['tip_category'] ?? '']) ?>
            </div>
        </div>

        <div class="form-group form-group-sm">
            <?= form_label(lang('CashCountPlugin.delivery_category'), 'delivery_category', ['class' => 'control-label col-xs-3']) ?>
            <div class="col-xs-8">
                <?= form_input(['name' => 'delivery_category', 'id' => 'delivery_category', 'class' => 'form-control input-sm', 'value' => $settings['delivery_category'] ?? '']) ?>
            </div>
        </div>
    </fieldset>
</div>
<?= form_close() ?>

<script type="text/javascript">
    $(document).ready(function() {
        $('#config_form').validate($.extend(form_support.handler, {
            submitHandler: function(form) {
                $(form).ajaxSubmit({
                    success: function(response) {
                        $.notify({ message: response.message }, { type: response.success ? 'success' : 'danger' });
                        if (response.success) {
                            $('#plugin-config-modal').modal('hide');
                        }
                    },
                    dataType: 'json'
                });
            },
            errorLabelContainer: '#error_message_box'
        }));
    });
</script>
