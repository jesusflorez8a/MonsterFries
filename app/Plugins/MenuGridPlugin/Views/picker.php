<?php
/**
 * @var array<string, list<array{id: int, name: string, price: string, picture: ?string}>> $categories
 * @var list<array{id: int, name: string, price: string, picture: ?string}> $options
 * @var list<int> $choiceItemIds
 * @var list<array{saleId: int, table: string, employee: string}> $openOrders
 * @var bool $gridOnly
 */
?>
<?php if (!empty($categories)): ?>
<div id="menu_grid" class="menu-grid panel panel-default">
    <?php if (!empty($openOrders)): ?>
        <div class="menu-grid-open">
            <h4 class="menu-grid-heading"><?= lang('MenuGridPlugin.open_orders') ?></h4>
            <div class="menu-grid-open-list">
                <?php foreach ($openOrders as $order): ?>
                    <?= form_open('sales/unsuspend', ['class' => 'menu-grid-open-form']) ?>
                        <?= form_hidden('suspended_sale_id', (string) $order['saleId']) ?>
                        <button type="submit" class="menu-grid-open-order">
                            <span class="menu-grid-name"><?= esc($order['table'] !== '' ? $order['table'] : '#' . $order['saleId']) ?></span>
                            <span class="menu-grid-price"><?= esc(html_entity_decode($order['employee'], ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?></span>
                        </button>
                    <?= form_close() ?>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="menu-grid-tabs" role="tablist">
        <button type="button" class="menu-grid-tab active" data-category=""><?= lang('MenuGridPlugin.all') ?></button>
        <?php foreach (array_keys($categories) as $index => $category): ?>
            <button type="button" class="menu-grid-tab" data-category="<?= $index ?>"><?= esc($category) ?></button>
        <?php endforeach; ?>
    </div>

    <div class="menu-grid-body">
        <?php foreach (array_values($categories) as $index => $items): ?>
            <section class="menu-grid-section" data-category="<?= $index ?>">
                <h4 class="menu-grid-heading"><?= esc(array_keys($categories)[$index]) ?></h4>
                <div class="menu-grid-tiles">
                    <?php foreach ($items as $item): ?>
                        <button type="button" class="menu-grid-tile<?= $item['picture'] === null ? ' no-picture' : '' ?>" data-item-id="<?= $item['id'] ?>"<?= in_array($item['id'], $choiceItemIds, true) ? ' data-choice="1"' : '' ?> title="<?= esc($item['name'], 'attr') ?>">
                            <?php if ($item['picture'] !== null): ?>
                                <img src="<?= esc($item['picture'], 'attr') ?>" alt="" loading="lazy">
                            <?php endif; ?>
                            <span class="menu-grid-name"><?= esc($item['name']) ?></span>
                            <span class="menu-grid-price"><?= to_currency($item['price']) ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>
    </div>

    <?php if (!empty($options)): ?>
        <div class="menu-grid-choice" hidden>
            <div class="menu-grid-choice-box" role="dialog" aria-modal="true" aria-labelledby="menu_grid_choice_title">
                <h4 id="menu_grid_choice_title" class="menu-grid-heading"><?= lang('MenuGridPlugin.choose_option') ?></h4>
                <p class="menu-grid-choice-item"></p>
                <div class="menu-grid-tiles">
                    <?php foreach ($options as $option): ?>
                        <button type="button" class="menu-grid-tile menu-grid-option<?= $option['picture'] === null ? ' no-picture' : '' ?>" data-item-id="<?= $option['id'] ?>">
                            <?php if ($option['picture'] !== null): ?>
                                <img src="<?= esc($option['picture'], 'attr') ?>" alt="" loading="lazy">
                            <?php endif; ?>
                            <span class="menu-grid-name"><?= esc($option['name']) ?></span>
                            <span class="menu-grid-price"><?= to_currency($option['price']) ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
                <button type="button" class="btn btn-default btn-block menu-grid-choice-cancel"><?= lang('MenuGridPlugin.cancel') ?></button>
            </div>
        </div>
    <?php endif; ?>
</div>

<style>
    /* Products come from the grid and are managed in Items; the add form stays in the page because the grid submits through it. */
    #add_item_form { display: none; }
</style>

<?php if ($gridOnly): ?>
<style>
    #mode_form .panel-body > ul > li:nth-child(-n+2) { display: none; }
</style>
<?php endif; ?>

<style>
    .menu-grid { padding: 8px; }
    .menu-grid-tabs { display: flex; gap: 6px; overflow-x: auto; padding-bottom: 8px; -webkit-overflow-scrolling: touch; }
    .menu-grid-tab { flex: 0 0 auto; border: 2px solid #ccc; border-radius: 999px; background: #fff; padding: 6px 14px; font-weight: bold; white-space: nowrap; }
    .menu-grid-tab.active { background: #2c3e50; border-color: #2c3e50; color: #fff; }
    .menu-grid-body { max-height: 48vh; overflow-y: auto; -webkit-overflow-scrolling: touch; }
    .menu-grid-heading { margin: 10px 4px 6px; font-weight: bold; }
    .menu-grid-tiles { display: grid; grid-template-columns: repeat(auto-fill, minmax(118px, 1fr)); gap: 10px; }
    .menu-grid-tile { display: flex; flex-direction: column; align-items: center; padding: 6px; border: 2px solid #ddd; border-radius: 12px; background: #fff; text-align: center; touch-action: manipulation; }
    .menu-grid-tile:active, .menu-grid-tile.adding { transform: scale(0.96); opacity: 0.7; }
    .menu-grid-tile img { width: 100%; aspect-ratio: 1; border-radius: 8px; object-fit: cover; }
    .menu-grid-tile.no-picture { justify-content: center; min-height: 92px; }
    .menu-grid-tile.no-picture .menu-grid-name { margin-top: 0; font-size: 15px; }
    .menu-grid-name { margin-top: 6px; font-size: 12px; font-weight: bold; line-height: 1.2; }
    .menu-grid-price { font-size: 12px; }
    .menu-grid-open { margin-bottom: 8px; }
    .menu-grid-open-list { display: flex; gap: 8px; overflow-x: auto; padding-bottom: 4px; -webkit-overflow-scrolling: touch; }
    .menu-grid-open-form { flex: 0 0 auto; margin: 0; }
    .menu-grid-open-order { display: flex; flex-direction: column; align-items: center; min-width: 110px; padding: 8px 12px; border: 2px solid #f2631d; border-radius: 12px; background: #fff4ec; touch-action: manipulation; }
    .menu-grid-choice { position: fixed; inset: 0; z-index: 1050; display: flex; align-items: center; justify-content: center; padding: 16px; background: rgba(0, 0, 0, 0.55); }
    .menu-grid-choice[hidden] { display: none; }
    .menu-grid-choice-box { width: 100%; max-width: 420px; padding: 16px; border-radius: 16px; background: #fff; }
    .menu-grid-choice-box .menu-grid-tiles { grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); margin-bottom: 12px; }
    .menu-grid-choice-item { margin: 0 4px 10px; font-size: 16px; font-weight: bold; }
</style>

<script>
    (function () {
        const grid = document.getElementById('menu_grid');
        const body = grid.querySelector('.menu-grid-body');
        const storageKey = 'menu_grid_state';

        function showCategory(category) {
            grid.querySelectorAll('.menu-grid-tab').forEach(function (tab) {
                tab.classList.toggle('active', tab.dataset.category === category);
            });
            grid.querySelectorAll('.menu-grid-section').forEach(function (section) {
                section.style.display = category === '' || section.dataset.category === category ? '' : 'none';
            });
        }

        grid.querySelectorAll('.menu-grid-tab').forEach(function (tab) {
            tab.addEventListener('click', function () {
                showCategory(tab.dataset.category);
                body.scrollTop = 0;
            });
        });

        // Adding an item reloads the register, so keep the waiter's place in the menu.
        const saved = JSON.parse(sessionStorage.getItem(storageKey) || 'null');
        if (saved) {
            const savedTab = grid.querySelector('.menu-grid-tab[data-category="' + saved.category + '"]');
            showCategory(savedTab ? saved.category : '');
            body.scrollTop = saved.scrollTop;
        }

        const pendingKey = 'menu_grid_pending_option';
        const choice = grid.querySelector('.menu-grid-choice');
        let choiceTile = null;

        function addItem(itemId) {
            grid.classList.add('busy');
            $('#item').val(itemId);
            $('#add_item_form').submit();
        }

        // The chosen option is added right after the item, once the register has reloaded.
        const pending = JSON.parse(sessionStorage.getItem(pendingKey) || 'null');
        sessionStorage.removeItem(pendingKey);
        if (pending && Date.now() - pending.at < 30000) {
            addItem(pending.optionId);
            return;
        }

        function closeChoice() {
            choice.hidden = true;
            choiceTile = null;
        }

        grid.querySelectorAll('.menu-grid-tile:not(.menu-grid-option)').forEach(function (tile) {
            tile.addEventListener('click', function () {
                if (grid.classList.contains('busy')) {
                    return;
                }

                const activeTab = grid.querySelector('.menu-grid-tab.active');
                sessionStorage.setItem(storageKey, JSON.stringify({
                    category: activeTab ? activeTab.dataset.category : '',
                    scrollTop: body.scrollTop
                }));

                if (choice && tile.dataset.choice) {
                    choiceTile = tile;
                    choice.querySelector('.menu-grid-choice-item').textContent = tile.title;
                    choice.hidden = false;
                    return;
                }

                tile.classList.add('adding');
                addItem(tile.dataset.itemId);
            });
        });

        if (choice) {
            choice.querySelectorAll('.menu-grid-option').forEach(function (option) {
                option.addEventListener('click', function () {
                    if (!choiceTile || grid.classList.contains('busy')) {
                        return;
                    }
                    option.classList.add('adding');
                    choiceTile.classList.add('adding');
                    sessionStorage.setItem(pendingKey, JSON.stringify({optionId: option.dataset.itemId, at: Date.now()}));
                    addItem(choiceTile.dataset.itemId);
                });
            });
            choice.querySelector('.menu-grid-choice-cancel').addEventListener('click', closeChoice);
            choice.addEventListener('click', function (event) {
                if (event.target === choice) {
                    closeChoice();
                }
            });
        }
    })();
</script>
<?php endif; ?>
