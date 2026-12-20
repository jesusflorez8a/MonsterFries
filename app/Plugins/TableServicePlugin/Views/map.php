<?php
/**
 * @var array{counters: list<array>, tables: list<array>} $tables
 * @var list<array{id: int, name: string, role: string}> $staff
 * @var list<array{id: int, name: string, hasPin: bool}> $allStaff
 * @var bool $editing
 * @var string $serverNow
 * @var array{print: list<array>, pending: list<array>, done: list<array>, average: array{count: int, minutes: int}} $tickets
 * @var list<array{name: string, amount: float, orders: int}> $tips
 */

use App\Plugins\TableServicePlugin\TableServicePlugin;
use Config\OSPOS;

$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$texts = [
    'add_table'       => lang('TableServicePlugin.add_table'),
    'add_waiter'      => lang('TableServicePlugin.add_waiter'),
    'bar'             => lang('TableServicePlugin.bar'),
    'change_pin'      => lang('TableServicePlugin.change_pin'),
    'change_waiter'   => lang('TableServicePlugin.change_waiter'),
    'delete_table'    => lang('TableServicePlugin.delete_table'),
    'done_today'      => lang('TableServicePlugin.done_today'),
    'first_name'      => lang('TableServicePlugin.first_name'),
    'kitchen'         => lang('TableServicePlugin.kitchen'),
    'kitchen_minutes' => lang('TableServicePlugin.kitchen_minutes'),
    'last_name'       => lang('TableServicePlugin.last_name'),
    'minutes'         => lang('TableServicePlugin.minutes'),
    'move_order'      => lang('TableServicePlugin.move_order'),
    'move_to'         => lang('TableServicePlugin.move_to'),
    'next'            => lang('TableServicePlugin.next'),
    'no_tips'         => lang('TableServicePlugin.no_tips'),
    'new_order'       => lang('TableServicePlugin.new_order'),
    'new_pin_for'     => lang('TableServicePlugin.new_pin_for'),
    'no_pending'      => lang('TableServicePlugin.no_pending_tickets'),
    'no_pin'          => lang('TableServicePlugin.no_pin'),
    'open_order'      => lang('TableServicePlugin.open_order'),
    'owner_pin'       => lang('TableServicePlugin.owner_pin'),
    'pin_for'         => lang('TableServicePlugin.pin_for'),
    'rename_table'    => lang('TableServicePlugin.rename_table'),
    'reprint'         => lang('TableServicePlugin.reprint'),
    'round'           => lang('TableServicePlugin.round'),
    'table_name'      => lang('TableServicePlugin.table_name'),
    'ticket_done'     => lang('TableServicePlugin.ticket_done'),
    'ticket_remove'   => lang('TableServicePlugin.ticket_remove'),
    'ticket_times'    => lang('TableServicePlugin.ticket_times'),
    'tickets'         => lang('TableServicePlugin.tickets'),
    'today_average'   => lang('TableServicePlugin.today_average'),
    'who_manages'     => lang('TableServicePlugin.who_manages'),
    'who_now'         => lang('TableServicePlugin.who_now'),
    'who_takes'       => lang('TableServicePlugin.who_takes'),
    'save_failed'     => lang('TableServicePlugin.save_failed'),
    'split_choose'    => lang('TableServicePlugin.split_choose'),
    'split_order'     => lang('TableServicePlugin.split_order'),
    'split_same'      => lang('TableServicePlugin.split_same_table'),
    'split_to'        => lang('TableServicePlugin.split_to'),
    'tips_orders'     => lang('TableServicePlugin.tips_orders'),
    'tips_today'      => lang('TableServicePlugin.tips_today'),
    'total'           => lang('TableServicePlugin.total'),
    'who_authorizes'  => lang('TableServicePlugin.who_authorizes'),
];
$settings = config(OSPOS::class)->settings;
$currency = [
    'symbol'   => $settings['currency_symbol'] ?? '$',
    'decimals' => (int) ($settings['currency_decimals'] ?? 0),
    'locale'   => str_replace('_', '-', (string) ($settings['number_locale'] ?? 'en-US')),
];
?>
<div id="table_service" class="ts-map<?= $editing ? ' ts-editing' : '' ?>">
    <div class="ts-header">
        <h3 class="ts-title"><?= lang('TableServicePlugin.tables') ?></h3>
        <div class="ts-actions">
            <?php if ($editing): ?>
                <button type="button" class="btn btn-default" data-ts-action="add-table"><?= lang('TableServicePlugin.add_table') ?></button>
                <button type="button" class="btn btn-default" data-ts-action="staff"><?= lang('TableServicePlugin.staff') ?></button>
                <button type="button" class="btn btn-success" data-ts-action="save-layout"><?= lang('TableServicePlugin.save_map') ?></button>
            <?php else: ?>
                <button type="button" class="btn btn-warning" data-ts-action="tickets">
                    <?= lang('TableServicePlugin.tickets') ?> <span class="ts-badge"><?= count($tickets['pending']) ?></span>
                </button>
                <button type="button" class="btn btn-default" data-ts-action="tips"><?= lang('TableServicePlugin.tips') ?></button>
                <button type="button" class="btn btn-default" data-ts-action="edit"><?= lang('TableServicePlugin.edit_map') ?></button>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!empty($tickets['print'])): ?>
        <div class="ts-print-bar">
            <span><?= lang('TableServicePlugin.tickets_ready', ['table' => esc($tickets['print'][0]['table'])]) ?></span>
            <?php foreach ($tickets['print'] as $ticket): ?>
                <button type="button" class="btn btn-success" data-ts-print="<?= (int) $ticket['id'] ?>">
                    <?= lang('TableServicePlugin.print_station', ['station' => $ticket['station'] === TableServicePlugin::STATION_BAR ? lang('TableServicePlugin.bar') : lang('TableServicePlugin.kitchen')]) ?>
                </button>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($editing): ?>
        <p class="ts-hint"><?= lang('TableServicePlugin.edit_hint') ?></p>
    <?php endif; ?>

    <div class="ts-counters">
        <?php foreach ($tables['counters'] as $counter): ?>
            <button type="button" class="ts-counter" data-ts-table="<?= $counter['id'] ?>">
                <span class="ts-table-name"><?= esc($counter['name']) ?></span>
                <span class="ts-badge"><?= count($counter['orders']) ?></span>
            </button>
        <?php endforeach; ?>
    </div>

    <div class="ts-floor" id="table_service_floor">
        <?php foreach ($tables['tables'] as $table): ?>
            <?php $order = $table['orders'][0] ?? null; ?>
            <button type="button" class="ts-table<?= $order === null ? '' : ' ts-busy' ?>" data-ts-table="<?= $table['id'] ?>" style="left: <?= (float) $table['x'] ?>%; top: <?= (float) $table['y'] ?>%;">
                <span class="ts-table-name"><?= esc($table['name']) ?></span>
                <?php if (count($table['orders']) > 1): ?>
                    <span class="ts-badge ts-table-count"><?= count($table['orders']) ?></span>
                <?php endif; ?>
                <?php if ($order !== null): ?>
                    <span class="ts-table-waiter"><?= esc($order['waiter']) ?></span>
                    <span class="ts-table-time" data-ts-opened="<?= esc($order['openedAt'], 'attr') ?>"></span>
                    <?php if ($order['kitchenSince'] !== null): ?>
                        <span class="ts-table-kitchen" data-ts-kitchen="<?= esc($order['kitchenSince'], 'attr') ?>"></span>
                    <?php endif; ?>
                <?php else: ?>
                    <span class="ts-table-free"><?= lang('TableServicePlugin.free') ?></span>
                <?php endif; ?>
            </button>
        <?php endforeach; ?>
    </div>

    <div class="ts-dialog" id="table_service_dialog" hidden>
        <div class="ts-dialog-box">
            <h4 class="ts-dialog-title"></h4>
            <div class="ts-dialog-body"></div>
            <button type="button" class="btn btn-default btn-block ts-dialog-cancel"><?= lang('TableServicePlugin.cancel') ?></button>
        </div>
    </div>
</div>

<style>
    #register_wrapper:has(#table_service) > :not(#table_service), body:has(#table_service) #overall_sale { display: none !important; }
    #register_wrapper:has(#table_service) { width: 100%; float: none; }
    .ts-map { padding: 14px; border: 3px solid #1f3d1a; border-radius: 18px; background: #fffaf0; }
    .ts-header { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
    .ts-title { margin: 0; font-weight: bold; }
    .ts-actions { display: flex; gap: 8px; }
    .ts-hint { margin: 8px 0 0; color: #666; }
    .ts-counters { display: flex; gap: 10px; margin: 12px 0; }
    .ts-counter { display: flex; align-items: center; gap: 10px; padding: 12px 18px; border: 2px solid #1f3d1a; border-radius: 14px; background: #fff; font-size: 16px; font-weight: bold; touch-action: manipulation; }
    .ts-badge { min-width: 28px; padding: 2px 8px; border-radius: 12px; background: #ffd23f; }
    .ts-floor { position: relative; width: 100%; aspect-ratio: 16 / 9; min-height: 360px; border-radius: 14px; background: repeating-linear-gradient(45deg, #f4ecd8, #f4ecd8 12px, #efe5cc 12px, #efe5cc 24px); overflow: hidden; }
    .ts-table { position: absolute; display: flex; flex-direction: column; align-items: center; justify-content: center; width: 15%; min-height: 18%; padding: 6px; border: 3px solid #2e7d32; border-radius: 16px; background: #e8f5e9; touch-action: manipulation; }
    .ts-table.ts-busy { border-color: #f2631d; background: #fff1e6; }
    .ts-table-name { font-size: 18px; font-weight: bold; }
    .ts-table-waiter { font-size: 13px; }
    .ts-table-time, .ts-table-free { font-size: 12px; color: #555; }
    .ts-table-kitchen { margin-top: 2px; padding: 0 6px; border-radius: 8px; background: #f2631d; color: #fff; font-size: 12px; font-weight: bold; }
    .ts-print-bar { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin-top: 12px; padding: 10px 14px; border-radius: 14px; background: #ffd23f; font-weight: bold; }
    .ts-print-bar .btn { font-size: 16px; }
    .ts-dialog-box:has(.ts-tickets) { max-width: 600px; }
    .ts-tickets { display: grid; gap: 10px; }
    .ts-ticket { padding: 10px 12px; border: 2px solid #1f3d1a; border-left-width: 8px; border-radius: 12px; }
    .ts-ticket-kitchen { border-left-color: #f2631d; }
    .ts-ticket-bar { border-left-color: #1976d2; }
    .ts-ticket-head { display: flex; justify-content: space-between; gap: 8px; font-weight: bold; }
    .ts-ticket-line { margin-top: 4px; }
    .ts-ticket-line.ts-removed { color: #c62828; text-decoration: line-through; }
    .ts-ticket-actions { display: flex; gap: 8px; margin-top: 8px; }
    .ts-ticket-actions .btn { flex: 1; padding: 10px; font-size: 16px; }
    .ts-section { margin: 14px 0 6px; font-weight: bold; }
    .ts-muted { color: #666; }
    .ts-table-count { position: absolute; top: 4px; right: 6px; min-width: 22px; padding: 0 6px; font-size: 12px; }
    .ts-split-row { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 8px 4px; border-bottom: 1px solid #eee; }
    .ts-split-row small { display: block; color: #666; }
    .ts-split-row.ts-chosen { background: #fff4c2; }
    .ts-stepper { display: flex; align-items: center; gap: 6px; }
    .ts-stepper button { width: 40px; height: 40px; border: 2px solid #1f3d1a; border-radius: 10px; background: #fffaf0; font-size: 20px; font-weight: bold; }
    .ts-stepper span { min-width: 34px; font-size: 18px; font-weight: bold; text-align: center; }
    .ts-split-next { margin-top: 12px; }
    .ts-tip-row { display: flex; justify-content: space-between; padding: 6px 0; border-bottom: 1px solid #eee; font-size: 16px; }
    .ts-editing .ts-table { cursor: move; border-style: dashed; }
    .ts-dialog { position: fixed; inset: 0; z-index: 1060; display: flex; align-items: center; justify-content: center; padding: 16px; background: rgba(0, 0, 0, 0.55); }
    .ts-dialog[hidden] { display: none; }
    .ts-dialog-box { width: 100%; max-width: 420px; max-height: 92vh; overflow-y: auto; padding: 18px; border-radius: 18px; background: #fff; }
    .ts-dialog-title { margin-top: 0; font-weight: bold; text-align: center; }
    .ts-dialog-body { margin-bottom: 12px; }
    .ts-list { display: grid; gap: 8px; }
    .ts-list .btn { padding: 12px; font-size: 16px; white-space: normal; }
    .ts-role { display: block; font-size: 12px; opacity: 0.7; }
    .ts-pin-dots { display: flex; justify-content: center; gap: 14px; margin: 6px 0 14px; }
    .ts-pin-dots span { width: 18px; height: 18px; border: 2px solid #1f3d1a; border-radius: 50%; }
    .ts-pin-dots span.ts-filled { background: #1f3d1a; }
    .ts-pad { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; }
    .ts-pad button { padding: 16px 0; border: 2px solid #1f3d1a; border-radius: 14px; background: #fffaf0; font-size: 24px; font-weight: bold; touch-action: manipulation; }
    .ts-error { margin: 10px 0 0; color: #c62828; font-weight: bold; text-align: center; }
    .ts-field { margin-bottom: 8px; }
</style>

<script>
    (function () {
        const root = document.getElementById('table_service');
        const tables = <?= json_encode(array_merge($tables['counters'], $tables['tables']), $jsonFlags) ?>;
        const staff = <?= json_encode($staff, $jsonFlags) ?>;
        const allStaff = <?= json_encode($allStaff, $jsonFlags) ?>;
        const editing = <?= json_encode($editing) ?>;
        const tickets = <?= json_encode($tickets, $jsonFlags) ?>;
        const tips = <?= json_encode($tips, $jsonFlags) ?>;
        const currency = <?= json_encode($currency, $jsonFlags) ?>;
        const texts = <?= json_encode($texts, $jsonFlags) ?>;
        const urls = <?= json_encode([
            'base'  => site_url('plugins/table_service/'),
            'sales' => site_url('sales'),
        ], $jsonFlags) ?>;
        const clockOffset = Date.now() - new Date(<?= json_encode(str_replace(' ', 'T', $serverNow)) ?>).getTime();

        const dialog = document.getElementById('table_service_dialog');
        const dialogTitle = dialog.querySelector('.ts-dialog-title');
        const dialogBody = dialog.querySelector('.ts-dialog-body');

        function text(key, values) {
            let value = texts[key];
            Object.keys(values || {}).forEach(function (name) {
                value = value.replace('{' + name + '}', values[name]);
            });
            return value;
        }

        function minutesSince(openedAt) {
            const opened = new Date(openedAt.replace(' ', 'T')).getTime();
            return Math.max(0, Math.floor((Date.now() - clockOffset - opened) / 60000));
        }

        function refreshTimes() {
            root.querySelectorAll('[data-ts-opened]').forEach(function (element) {
                element.textContent = text('minutes', {minutes: minutesSince(element.dataset.tsOpened)});
            });
            root.querySelectorAll('[data-ts-kitchen]').forEach(function (element) {
                element.textContent = text('kitchen_minutes', {minutes: minutesSince(element.dataset.tsKitchen)});
            });
        }
        refreshTimes();
        setInterval(refreshTimes, 30000);

        function element(tag, className, content) {
            const node = document.createElement(tag);
            if (className) {
                node.className = className;
            }
            if (content !== undefined) {
                node.textContent = content;
            }
            return node;
        }

        function show(title, body) {
            dialogTitle.textContent = title;
            dialogBody.replaceChildren(body);
            dialog.hidden = false;
        }

        function close() {
            dialog.hidden = true;
        }

        dialog.querySelector('.ts-dialog-cancel').addEventListener('click', close);

        function post(action, data) {
            return $.post(urls.base + action, data).then(null, function (response) {
                const message = response.responseJSON && response.responseJSON.message ? response.responseJSON.message : texts.save_failed;
                return $.Deferred().reject(message);
            });
        }

        function buttonList(items) {
            const list = element('div', 'ts-list');
            items.forEach(function (item) {
                const button = element('button', 'btn ' + (item.primary ? 'btn-success' : 'btn-default'), item.label);
                button.type = 'button';
                if (item.note) {
                    button.appendChild(element('span', 'ts-role', item.note));
                }
                button.addEventListener('click', item.onClick);
                list.appendChild(button);
            });
            return list;
        }

        function roleNote(person) {
            return person.role === 'waiter' ? '' : person.role === 'owner' ? '★' : '◆';
        }

        function chooseStaff(title, people, onChosen) {
            show(title, buttonList(people.map(function (person) {
                return {label: person.name, note: roleNote(person), primary: person.highlight, onClick: function () { onChosen(person); }};
            })));
        }

        function askPin(title, onPin) {
            const body = element('div');
            const dots = element('div', 'ts-pin-dots');
            for (let i = 0; i < 4; i++) {
                dots.appendChild(element('span'));
            }
            const error = element('p', 'ts-error');
            const pad = element('div', 'ts-pad');
            let pin = '';
            let busy = false;

            function render() {
                dots.querySelectorAll('span').forEach(function (dot, index) {
                    dot.classList.toggle('ts-filled', index < pin.length);
                });
            }

            ['1', '2', '3', '4', '5', '6', '7', '8', '9', '⌫', '0', ''].forEach(function (key) {
                const button = element('button', '', key);
                button.type = 'button';
                if (key === '') {
                    button.style.visibility = 'hidden';
                }
                button.addEventListener('click', function () {
                    if (busy) {
                        return;
                    }
                    error.textContent = '';
                    pin = key === '⌫' ? pin.slice(0, -1) : (pin + key).slice(0, 4);
                    render();
                    if (pin.length === 4) {
                        busy = true;
                        onPin(pin).fail(function (message) {
                            error.textContent = message;
                            pin = '';
                            busy = false;
                            render();
                        });
                    }
                });
                pad.appendChild(button);
            });

            body.append(dots, pad, error);
            show(title, body);
        }

        function goToRegister() {
            window.location.href = urls.sales;
        }

        // The map may be showing the answer to a form post (such as Suspend): reloading it would
        // post the form again, so load the register afresh instead.
        function reload() {
            window.location.href = urls.sales;
        }

        function openWithPin(person, data) {
            askPin(text('pin_for', {name: person.name}), function (pin) {
                return post('open', Object.assign({employee_id: person.id, pin: pin}, data)).done(goToRegister);
            });
        }

        // Orders are taken by waiters and managers; the owner only authorizes.
        function orderTakers() {
            return staff.filter(function (person) { return person.role !== 'owner'; });
        }

        function openOrder(order) {
            const people = orderTakers()
                .filter(function (person) { return person.id === order.waiterId || person.role !== 'waiter'; })
                .map(function (person) { return Object.assign({highlight: person.id === order.waiterId}, person); })
                .sort(function (a, b) { return b.highlight - a.highlight; });
            chooseStaff(text('who_takes'), people, function (person) {
                openWithPin(person, {sale_id: order.saleId});
            });
        }

        function newOrder(table) {
            chooseStaff(text('who_takes'), orderTakers(), function (person) {
                openWithPin(person, {table_id: table.id});
            });
        }

        function changeWaiter(order) {
            chooseStaff(text('who_now'), staff.filter(function (person) { return person.id !== order.waiterId; }), function (newWaiter) {
                const owners = staff.filter(function (person) { return person.role === 'owner'; });
                const askOwner = function (owner) {
                    askPin(text('owner_pin', {name: owner.name}), function (pin) {
                        return post('reassign', {employee_id: owner.id, pin: pin, sale_id: order.saleId, new_employee_id: newWaiter.id}).done(reload);
                    });
                };
                owners.length === 1 ? askOwner(owners[0]) : chooseStaff(text('who_manages'), owners, askOwner);
            });
        }

        function orderLabel(order) {
            return order.waiter + ' · ' + text('minutes', {minutes: minutesSince(order.openedAt)});
        }

        function tapTable(table) {
            if (table.orders.length === 0 && !table.counter) {
                newOrder(table);
                return;
            }

            const items = [];
            table.orders.forEach(function (order) {
                items.push({label: text('open_order') + ': ' + orderLabel(order), primary: true, onClick: function () { openOrder(order); }});
                items.push({label: text('move_order'), onClick: function () { moveOrder(order, table); }});
                items.push({label: text('split_order'), onClick: function () { splitOrder(order, table); }});
                items.push({label: text('change_waiter'), onClick: function () { changeWaiter(order); }});
            });
            if (table.counter) {
                items.push({label: text('new_order'), primary: table.orders.length === 0, onClick: function () { newOrder(table); }});
            }
            show(table.name, buttonList(items));
        }

        function money(amount) {
            return currency.symbol + ' ' + new Intl.NumberFormat(currency.locale, {
                minimumFractionDigits: currency.decimals,
                maximumFractionDigits: currency.decimals,
            }).format(amount);
        }

        function freeTargets(table) {
            return tables.filter(function (candidate) {
                return candidate.id !== table.id && (candidate.counter || candidate.orders.length === 0);
            });
        }

        function chooseTable(title, options, onChosen) {
            show(title, buttonList(options.map(function (option) {
                return {label: option.name, primary: option.primary, onClick: function () { onChosen(option.id); }};
            })));
        }

        // The order's waiter or a manager confirms with their PIN.
        function authorize(order, onPin) {
            const people = staff
                .filter(function (person) { return person.id === order.waiterId || person.role !== 'waiter'; })
                .map(function (person) { return Object.assign({highlight: person.id === order.waiterId}, person); })
                .sort(function (a, b) { return b.highlight - a.highlight; });
            chooseStaff(text('who_authorizes'), people, function (person) {
                askPin(text('pin_for', {name: person.name}), function (pin) { return onPin(person, pin); });
            });
        }

        function moveOrder(order, table) {
            chooseTable(text('move_to'), freeTargets(table), function (targetId) {
                authorize(order, function (person, pin) {
                    return post('move', {employee_id: person.id, pin: pin, sale_id: order.saleId, table_id: targetId}).done(reload);
                });
            });
        }

        function splitOrder(order, table) {
            $.get(urls.base + 'order/' + order.saleId).done(function (response) {
                const parts = response.parts;
                const chosen = parts.map(function () { return 0; });
                const body = element('div');
                const next = element('button', 'btn btn-success btn-block ts-split-next', texts.next);
                next.type = 'button';

                function refresh() {
                    const some = chosen.some(function (quantity) { return quantity > 0; });
                    const all = parts.every(function (part, index) { return chosen[index] >= part.quantity; });
                    next.disabled = !some || all;
                }

                parts.forEach(function (part, index) {
                    const row = element('div', 'ts-split-row');
                    const label = element('div', '', (part.quantity > 1 ? part.quantity + ' × ' : '') + part.name);
                    label.appendChild(element('small', '', [part.detail, part.note, money(part.price)].filter(Boolean).join(' · ')));
                    const stepper = element('div', 'ts-stepper');
                    const count = element('span', '', '0');
                    // A drink line can be split by quantity; a dish moves with its potato and toppings.
                    const step = part.lines.length === 1 ? 1 : part.quantity;
                    const minus = element('button', '', '−');
                    const plus = element('button', '', '+');
                    [[minus, -step], [plus, step]].forEach(function (pair) {
                        pair[0].type = 'button';
                        pair[0].addEventListener('click', function () {
                            chosen[index] = Math.min(part.quantity, Math.max(0, chosen[index] + pair[1]));
                            count.textContent = String(chosen[index]);
                            row.classList.toggle('ts-chosen', chosen[index] > 0);
                            refresh();
                        });
                    });
                    stepper.append(minus, count, plus);
                    row.append(label, stepper);
                    body.appendChild(row);
                });

                next.addEventListener('click', function () {
                    const moves = [];
                    parts.forEach(function (part, index) {
                        if (chosen[index] === 0) {
                            return;
                        }
                        if (part.lines.length === 1) {
                            moves.push({line: part.lines[0].line, quantity: chosen[index]});
                        } else {
                            part.lines.forEach(function (line) { moves.push({line: line.line, quantity: line.quantity}); });
                        }
                    });
                    const targets = [{id: 0, name: text('split_same', {table: table.name}), primary: true}].concat(freeTargets(table));
                    chooseTable(text('split_to'), targets, function (targetId) {
                        authorize(order, function (person, pin) {
                            return post('split', {employee_id: person.id, pin: pin, sale_id: order.saleId, table_id: targetId, moves: JSON.stringify(moves)}).done(reload);
                        });
                    });
                });

                body.appendChild(next);
                refresh();
                show(text('split_choose'), body);
            }).fail(reload);
        }

        function tipsPanel() {
            const body = element('div');
            if (tips.length === 0) {
                body.appendChild(element('p', 'ts-muted', texts.no_tips));
            }
            let total = 0;
            tips.forEach(function (tip) {
                total += tip.amount;
                const row = element('div', 'ts-tip-row');
                row.append(element('span', '', tip.name + ' (' + text('tips_orders', {count: tip.orders}) + ')'), element('strong', '', money(tip.amount)));
                body.appendChild(row);
            });
            if (tips.length > 1) {
                const row = element('div', 'ts-tip-row');
                row.append(element('strong', '', texts.total), element('strong', '', money(total)));
                body.appendChild(row);
            }
            show(texts.tips_today, body);
        }

        function form(fields, submitLabel, onSubmit) {
            const body = element('div');
            const inputs = fields.map(function (field) {
                const input = element('input', 'form-control ts-field');
                input.placeholder = field.label;
                input.value = field.value || '';
                input.maxLength = field.maxLength || 50;
                body.appendChild(input);
                return input;
            });
            const error = element('p', 'ts-error');
            const submit = element('button', 'btn btn-success btn-block', submitLabel);
            submit.type = 'button';
            submit.addEventListener('click', function () {
                onSubmit(inputs.map(function (input) { return input.value.trim(); })).fail(function (message) {
                    error.textContent = message;
                });
            });
            body.append(submit, error);
            return body;
        }

        function editTable(table) {
            const body = form([{label: texts.table_name, value: table.name, maxLength: 30}], texts.rename_table, function (values) {
                return post('renameTable', {table_id: table.id, name: values[0]}).done(reload);
            });
            if (!table.counter && table.orders.length === 0) {
                const remove = element('button', 'btn btn-danger btn-block', texts.delete_table);
                remove.type = 'button';
                remove.addEventListener('click', function () {
                    post('deleteTable', {table_id: table.id}).done(reload);
                });
                body.appendChild(remove);
            }
            show(table.name, body);
        }

        function staffPanel() {
            const items = allStaff.map(function (person) {
                return {
                    label: person.name,
                    note: person.hasPin ? texts.change_pin : texts.no_pin,
                    onClick: function () {
                        askPin(text('new_pin_for', {name: person.name}), function (pin) {
                            return post('setPin', {employee_id: person.id, pin: pin}).done(reload);
                        });
                    }
                };
            });
            items.unshift({label: texts.add_waiter, primary: true, onClick: function () {
                show(texts.add_waiter, form([{label: texts.first_name}, {label: texts.last_name}], texts.add_waiter, function (values) {
                    const deferred = $.Deferred();
                    if (values[0] === '') {
                        return deferred.reject(texts.save_failed);
                    }
                    askPin(text('new_pin_for', {name: values[0]}), function (pin) {
                        return post('addWaiter', {first_name: values[0], last_name: values[1], pin: pin}).done(reload);
                    });
                    return deferred;
                }));
            }});
            show(<?= json_encode(lang('TableServicePlugin.staff'), $jsonFlags) ?>, buttonList(items));
        }

        root.querySelectorAll('[data-ts-table]').forEach(function (button) {
            const table = tables.find(function (candidate) { return candidate.id === Number(button.dataset.tsTable); });
            button.addEventListener('click', function () {
                if (button.dataset.tsDragged) {
                    delete button.dataset.tsDragged;
                    return;
                }
                editing ? editTable(table) : tapTable(table);
            });
        });

        function printTicket(ticketId) {
            let frame = document.getElementById('table_service_print_frame');
            if (!frame) {
                frame = element('iframe');
                frame.id = 'table_service_print_frame';
                frame.title = texts.tickets;
                frame.style.cssText = 'position: absolute; left: -10000px; top: 0; width: 80mm; height: 100px; border: 0;';
                document.body.appendChild(frame);
            }
            frame.onload = function () {
                frame.contentWindow.focus();
                frame.contentWindow.print();
            };
            frame.src = urls.base + 'ticket/' + ticketId;
        }

        function stationName(station) {
            return station === 'bar' ? texts.bar : texts.kitchen;
        }

        function quantityText(quantity) {
            return String(Math.round(Math.abs(quantity) * 1000) / 1000).replace('.', ',');
        }

        function lineText(line) {
            return (line.quantity < 0 ? texts.ticket_remove + ' ' : '') + quantityText(line.quantity) + ' × ' + line.name
                + (line.detail ? ' · ' + line.detail : '') + (line.note ? ' — ' + line.note : '');
        }

        function clockTime(dateTime) {
            return dateTime.substr(11, 5);
        }

        function ticketsPanel() {
            const body = element('div', 'ts-tickets');
            if (tickets.pending.length === 0) {
                body.appendChild(element('p', 'ts-muted', texts.no_pending));
            }
            tickets.pending.forEach(function (ticket) {
                const card = element('div', 'ts-ticket ts-ticket-' + ticket.station);
                const head = element('div', 'ts-ticket-head');
                head.append(
                    element('span', '', ticket.table + ' · ' + stationName(ticket.station) + ' · ' + text('round', {round: ticket.round})),
                    element('span', '', text('minutes', {minutes: minutesSince(ticket.createdAt)}))
                );
                card.append(head, element('div', 'ts-muted', ticket.waiter));
                ticket.lines.forEach(function (line) {
                    card.appendChild(element('div', 'ts-ticket-line' + (line.quantity < 0 ? ' ts-removed' : ''), lineText(line)));
                });
                const buttons = element('div', 'ts-ticket-actions');
                const reprint = element('button', 'btn btn-default', texts.reprint);
                reprint.type = 'button';
                reprint.addEventListener('click', function () { printTicket(ticket.id); });
                const done = element('button', 'btn btn-success', texts.ticket_done);
                done.type = 'button';
                done.addEventListener('click', function () {
                    done.disabled = true;
                    post('ticketDone', {ticket_id: ticket.id}).done(reload).fail(function () { reload(); });
                });
                buttons.append(reprint, done);
                card.appendChild(buttons);
                body.appendChild(card);
            });

            if (tickets.done.length > 0) {
                body.appendChild(element('div', 'ts-section', texts.done_today));
                if (tickets.average.count > 0) {
                    body.appendChild(element('p', '', text('today_average', {minutes: tickets.average.minutes, count: tickets.average.count})));
                }
                tickets.done.forEach(function (ticket) {
                    body.appendChild(element('div', 'ts-muted', ticket.table + ' · ' + stationName(ticket.station) + ' · ' + text('round', {round: ticket.round}) + ': '
                        + text('ticket_times', {sent: clockTime(ticket.createdAt), done: clockTime(ticket.doneAt), minutes: ticket.minutes})));
                });
            }
            show(texts.tickets, body);
        }

        root.querySelectorAll('[data-ts-print]').forEach(function (button) {
            button.addEventListener('click', function () { printTicket(Number(button.dataset.tsPrint)); });
        });

        const actions = {
            tickets: ticketsPanel,
            tips: tipsPanel,
            edit: function () {
                chooseStaff(text('who_manages'), staff.filter(function (person) { return person.role !== 'waiter'; }), function (person) {
                    askPin(text('pin_for', {name: person.name}), function (pin) {
                        return post('unlock', {employee_id: person.id, pin: pin}).done(reload);
                    });
                });
            },
            'add-table': function () {
                show(texts.add_table, form([{label: texts.table_name, maxLength: 30}], texts.add_table, function (values) {
                    return post('addTable', {name: values[0]}).done(reload);
                }));
            },
            staff: staffPanel,
            'save-layout': function () {
                const floor = document.getElementById('table_service_floor');
                const positions = Array.from(floor.querySelectorAll('.ts-table')).map(function (button) {
                    return {id: Number(button.dataset.tsTable), x: parseFloat(button.style.left), y: parseFloat(button.style.top)};
                });
                post('layout', {positions: JSON.stringify(positions)}).done(reload).fail(function (message) {
                    alert(message);
                });
            }
        };
        root.querySelectorAll('[data-ts-action]').forEach(function (button) {
            button.addEventListener('click', actions[button.dataset.tsAction]);
        });

        // "Split the bill" from the order summary suspends the order and lands here.
        const splitTableId = Number(sessionStorage.getItem('table_service_split_table'));
        sessionStorage.removeItem('table_service_split_table');
        const splitTable = tables.find(function (table) { return table.id === splitTableId; });
        if (splitTable && splitTable.orders.length > 0) {
            const latest = splitTable.orders.reduce(function (a, b) { return b.saleId > a.saleId ? b : a; });
            splitOrder(latest, splitTable);
        }

        if (editing) {
            const floor = document.getElementById('table_service_floor');
            floor.querySelectorAll('.ts-table').forEach(function (button) {
                button.addEventListener('pointerdown', function (event) {
                    const box = floor.getBoundingClientRect();
                    const startX = event.clientX;
                    const startY = event.clientY;
                    const startLeft = parseFloat(button.style.left);
                    const startTop = parseFloat(button.style.top);
                    button.setPointerCapture(event.pointerId);

                    function move(moveEvent) {
                        const dx = (moveEvent.clientX - startX) / box.width * 100;
                        const dy = (moveEvent.clientY - startY) / box.height * 100;
                        if (Math.abs(dx) + Math.abs(dy) > 1) {
                            button.dataset.tsDragged = '1';
                        }
                        button.style.left = Math.max(0, Math.min(85, startLeft + dx)).toFixed(2) + '%';
                        button.style.top = Math.max(0, Math.min(82, startTop + dy)).toFixed(2) + '%';
                    }

                    function stop() {
                        button.removeEventListener('pointermove', move);
                        button.removeEventListener('pointerup', stop);
                    }

                    button.addEventListener('pointermove', move);
                    button.addEventListener('pointerup', stop);
                });
            });
        }
    })();
</script>
