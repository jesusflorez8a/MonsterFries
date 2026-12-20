<?php
/**
 * @var array<string, list<array{id: int, name: string, price: string, picture: ?string}>> $categories
 */
?>
<?php if (!empty($categories)): ?>
<div id="menu_grid" class="menu-grid panel panel-default">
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
                        <button type="button" class="menu-grid-tile<?= $item['picture'] === null ? ' no-picture' : '' ?>" data-item-id="<?= $item['id'] ?>" title="<?= esc($item['name'], 'attr') ?>">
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
</div>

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
            showCategory(saved.category);
            body.scrollTop = saved.scrollTop;
        }

        grid.querySelectorAll('.menu-grid-tile').forEach(function (tile) {
            tile.addEventListener('click', function () {
                if (grid.classList.contains('busy')) {
                    return;
                }
                grid.classList.add('busy');
                tile.classList.add('adding');

                const activeTab = grid.querySelector('.menu-grid-tab.active');
                sessionStorage.setItem(storageKey, JSON.stringify({
                    category: activeTab ? activeTab.dataset.category : '',
                    scrollTop: body.scrollTop
                }));

                $('#item').val(tile.dataset.itemId);
                $('#add_item_form').submit();
            });
        });
    })();
</script>
<?php endif; ?>
