<?php
/**
 * @var array<string, list<array{id: int, name: string, cost: string, supplierId: int}>> $categories
 * @var int $supplierId
 * @var string $supplierName
 * @var array<string, string|null> $paymentLabels
 */
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>
<div class="menu-grid menu-grid-receiving" id="menu_grid_receiving">
    <div class="menu-grid-tabs" role="tablist">
        <?php if ($supplierId > 0): ?>
            <button type="button" class="menu-grid-tab active" data-filter="supplier"><?= esc(lang('MenuGridPlugin.supplier_only', ['supplier' => $supplierName])) ?></button>
        <?php endif; ?>
        <button type="button" class="menu-grid-tab<?= $supplierId > 0 ? '' : ' active' ?>" data-filter="all"><?= lang('MenuGridPlugin.all') ?></button>
        <?php foreach (array_keys($categories) as $category): ?>
            <button type="button" class="menu-grid-tab" data-filter="<?= esc('category:' . $category, 'attr') ?>"><?= esc($category) ?></button>
        <?php endforeach; ?>
    </div>
    <div class="menu-grid-body">
        <?php foreach ($categories as $category => $items): ?>
            <section class="menu-grid-section" data-category="<?= esc($category, 'attr') ?>">
                <h4 class="menu-grid-section-title"><?= esc($category) ?></h4>
                <div class="menu-grid-items">
                    <?php foreach ($items as $item): ?>
                        <button type="button" class="menu-grid-stock-item" data-item-id="<?= $item['id'] ?>" data-supplier-id="<?= $item['supplierId'] ?>">
                            <span class="menu-grid-stock-name"><?= esc($item['name']) ?></span>
                            <span class="menu-grid-stock-cost"><?= esc(to_currency($item['cost'])) ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>
    </div>
</div>

<style>
    /* The add form stays in the page: the grid submits items through it. */
    #add_item_form { display: none; }
    .menu-grid-receiving { padding: 8px; }
    .menu-grid-receiving .menu-grid-tabs { display: flex; gap: 6px; overflow-x: auto; padding-bottom: 8px; }
    .menu-grid-receiving .menu-grid-tab { flex: 0 0 auto; border: 2px solid #ccc; border-radius: 999px; background: #fff; padding: 6px 14px; font-weight: bold; white-space: nowrap; }
    .menu-grid-receiving .menu-grid-tab.active { background: #2c3e50; border-color: #2c3e50; color: #fff; }
    .menu-grid-receiving .menu-grid-body { max-height: 40vh; overflow-y: auto; }
    .menu-grid-receiving .menu-grid-items { display: grid; grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); gap: 8px; }
    .menu-grid-stock-item { display: flex; flex-direction: column; justify-content: space-between; min-height: 64px; padding: 8px; border: 2px solid #1f3d1a; border-radius: 12px; background: #fffaf0; text-align: left; }
    .menu-grid-stock-name { font-weight: bold; }
    .menu-grid-stock-cost { font-size: 12px; color: #666; }
    .menu-grid-receiving [hidden] { display: none !important; }
</style>

<script>
    (function () {
        const grid = document.getElementById('menu_grid_receiving');
        const supplierId = <?= (int) $supplierId ?>;
        const paymentLabels = <?= json_encode((object) $paymentLabels, $jsonFlags) ?>;

        function applyFilter(filter) {
            grid.querySelectorAll('.menu-grid-tab').forEach(function (tab) { tab.classList.toggle('active', tab.dataset.filter === filter); });
            grid.querySelectorAll('.menu-grid-section').forEach(function (section) {
                let visible = 0;
                section.querySelectorAll('.menu-grid-stock-item').forEach(function (item) {
                    const show = filter === 'all'
                        || (filter === 'supplier' && Number(item.dataset.supplierId) === supplierId)
                        || filter === 'category:' + section.dataset.category;
                    item.hidden = !show;
                    visible += show ? 1 : 0;
                });
                section.hidden = visible === 0;
            });
        }

        grid.querySelectorAll('.menu-grid-tab').forEach(function (tab) {
            tab.addEventListener('click', function () { applyFilter(tab.dataset.filter); });
        });
        applyFilter(supplierId > 0 ? 'supplier' : 'all');

        grid.querySelectorAll('.menu-grid-stock-item').forEach(function (item) {
            item.addEventListener('click', function () {
                grid.querySelectorAll('.menu-grid-stock-item').forEach(function (other) { other.disabled = true; });
                $('#item').val(item.dataset.itemId);
                $('#add_item_form').submit();
            });
        });

        // The payment panel comes after this view in the page.
        $(function () {
            document.querySelectorAll('select[name="payment_type"]').forEach(function (select) {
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
                if (window.jQuery && $.fn.selectpicker) {
                    $(select).selectpicker('refresh');
                }
            });
        });
    })();
</script>
