<?php

namespace App\Plugins\TableServicePlugin\Controllers;

use App\Controllers\Secure_Controller;
use App\Libraries\Sale_lib;
use App\Models\Dinner_table;
use App\Models\Employee;
use App\Models\Item;
use App\Models\Sale;
use App\Plugins\TableServicePlugin\Models\TableServiceLayout;
use App\Plugins\TableServicePlugin\Models\TableServiceOrder;
use App\Plugins\TableServicePlugin\Models\TableServicePin;
use App\Plugins\TableServicePlugin\Models\TableServiceTicket;
use App\Plugins\TableServicePlugin\Models\TableServiceTicketLine;
use App\Plugins\TableServicePlugin\TableServicePlugin;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Opens tables from the map under the PIN of whoever takes them, lets a manager, after typing
 * their PIN, change the map and the staff PINs, prints and clears kitchen and bar tickets, moves
 * and splits suspended orders, and adds the voluntary tip when charging.
 */
class TableServiceController extends Secure_Controller
{
    private const MAX_FAILED_PINS = 5;
    private const LOCK_SECONDS = 60;
    private const EDITOR_SECONDS = 900;

    private readonly Sale_lib $saleLib;
    private readonly Sale $sale;
    private readonly Dinner_table $dinnerTable;
    private readonly TableServicePin $pins;

    public function __construct()
    {
        parent::__construct('sales');

        if (!service('pluginManager')->isPluginEnabled('table_service')) {
            throw PageNotFoundException::forPageNotFound();
        }

        $this->saleLib = new Sale_lib();
        $this->sale = model(Sale::class);
        $this->dinnerTable = model(Dinner_table::class);
        $this->pins = model(TableServicePin::class);
    }

    /**
     * Opens a free table, a new delivery or take-away order, or a suspended order. Only the waiter
     * of a suspended order, or a manager, may open it.
     */
    public function postOpen(): ResponseInterface
    {
        $employeeId = (int) $this->request->getPost('employee_id');
        $tableId = (int) $this->request->getPost('table_id');
        $saleId = (int) $this->request->getPost('sale_id');

        $refusal = $this->checkPin($employeeId);
        if ($refusal !== null) {
            return $refusal;
        }

        if (!empty($this->saleLib->get_cart())) {
            return $this->fail(lang('TableServicePlugin.finish_current_order'));
        }

        $role = TableServicePlugin::roleOf($employeeId);
        if ($saleId > 0) {
            if ((int) $this->sale->getSaleStatus($saleId) !== SUSPENDED) {
                return $this->fail(lang('TableServicePlugin.order_not_found'));
            }

            $waiterId = (int) $this->sale->get_employee($saleId)->person_id;
            if ($waiterId !== $employeeId && $role === TableServicePlugin::ROLE_WAITER) {
                return $this->fail(lang('TableServicePlugin.not_your_table'));
            }

            $this->saleLib->clear_all();
            $this->saleLib->copy_entire_sale($saleId);
            TableServicePlugin::startOrder((int) $this->saleLib->get_dinner_table(), $waiterId, $employeeId, $saleId, date('Y-m-d H:i:s'));

            return $this->response->setJSON(['success' => true]);
        }

        if (!$this->dinnerTable->exists($tableId)) {
            return $this->fail(lang('TableServicePlugin.order_not_found'));
        }
        if ($tableId > TableServicePlugin::LAST_COUNTER_TABLE && $this->dinnerTable->is_occupied($tableId)) {
            return $this->fail(lang('TableServicePlugin.table_taken'));
        }

        $this->saleLib->clear_all();
        $this->saleLib->set_dinner_table($tableId);
        $this->saleLib->set_employee($employeeId);
        TableServicePlugin::startOrder($tableId, $employeeId, $employeeId, NEW_ENTRY, date('Y-m-d H:i:s'));

        return $this->response->setJSON(['success' => true]);
    }

    /**
     * Back to the map from an order with nothing in it yet.
     */
    public function postLeave(): ResponseInterface
    {
        if (!empty($this->saleLib->get_cart())) {
            return $this->fail(lang('TableServicePlugin.finish_current_order'));
        }

        $this->saleLib->clear_all();
        $this->saleLib->remove_employee();
        TableServicePlugin::endOrder();

        return $this->response->setJSON(['success' => true]);
    }

    /**
     * Hands a suspended order to another waiter. Only the owner may do it.
     */
    public function postReassign(): ResponseInterface
    {
        $ownerId = (int) $this->request->getPost('employee_id');
        $saleId = (int) $this->request->getPost('sale_id');
        $newWaiterId = (int) $this->request->getPost('new_employee_id');

        $refusal = $this->checkPin($ownerId);
        if ($refusal !== null) {
            return $refusal;
        }
        if (TableServicePlugin::roleOf($ownerId) !== TableServicePlugin::ROLE_OWNER) {
            return $this->fail(lang('TableServicePlugin.owner_only'));
        }
        if ((int) $this->sale->getSaleStatus($saleId) !== SUSPENDED || !$this->pins->hasPin($newWaiterId)) {
            return $this->fail(lang('TableServicePlugin.order_not_found'));
        }

        if (!$this->sale->update($saleId, ['employee_id' => $newWaiterId])) {
            return $this->fail(lang('TableServicePlugin.save_failed'));
        }

        return $this->response->setJSON(['success' => true]);
    }

    /**
     * A manager's PIN unlocks editing the map and the staff for a while.
     */
    public function postUnlock(): ResponseInterface
    {
        $employeeId = (int) $this->request->getPost('employee_id');

        $refusal = $this->checkPin($employeeId);
        if ($refusal !== null) {
            return $refusal;
        }
        if (TableServicePlugin::roleOf($employeeId) === TableServicePlugin::ROLE_WAITER) {
            return $this->fail(lang('TableServicePlugin.manager_only'));
        }

        $this->session->set('table_service_editor_until', time() + self::EDITOR_SECONDS);

        return $this->response->setJSON(['success' => true]);
    }

    public function postLayout(): ResponseInterface
    {
        if (!$this->editorUnlocked()) {
            return $this->fail(lang('TableServicePlugin.manager_only'), 403);
        }

        $positions = json_decode((string) $this->request->getPost('positions'), true);
        if (!is_array($positions)) {
            return $this->fail(lang('TableServicePlugin.save_failed'));
        }

        $layout = model(TableServiceLayout::class);
        foreach ($positions as $position) {
            $tableId = (int) ($position['id'] ?? 0);
            if ($tableId <= TableServicePlugin::LAST_COUNTER_TABLE || !$this->dinnerTable->exists($tableId)
                || !$layout->savePosition($tableId, (float) ($position['x'] ?? 0), (float) ($position['y'] ?? 0))) {
                return $this->fail(lang('TableServicePlugin.save_failed'));
            }
        }

        // Saving the map ends editing.
        $this->session->remove('table_service_editor_until');

        return $this->response->setJSON(['success' => true]);
    }

    public function postAddTable(): ResponseInterface
    {
        $name = $this->tableName();
        if (!$this->editorUnlocked() || $name === null) {
            return $this->fail(lang('TableServicePlugin.save_failed'), 400);
        }

        return $this->dinnerTable->save_value(['name' => $name], NEW_ENTRY)
            ? $this->response->setJSON(['success' => true])
            : $this->fail(lang('TableServicePlugin.save_failed'));
    }

    public function postRenameTable(): ResponseInterface
    {
        $tableId = (int) $this->request->getPost('table_id');
        $name = $this->tableName();
        if (!$this->editorUnlocked() || $name === null || !$this->dinnerTable->exists($tableId)) {
            return $this->fail(lang('TableServicePlugin.save_failed'), 400);
        }

        return $this->dinnerTable->save_value(['name' => $name], $tableId)
            ? $this->response->setJSON(['success' => true])
            : $this->fail(lang('TableServicePlugin.save_failed'));
    }

    public function postDeleteTable(): ResponseInterface
    {
        $tableId = (int) $this->request->getPost('table_id');
        if (!$this->editorUnlocked() || $tableId <= TableServicePlugin::LAST_COUNTER_TABLE || !$this->dinnerTable->exists($tableId)) {
            return $this->fail(lang('TableServicePlugin.save_failed'), 400);
        }
        if ($this->dinnerTable->is_occupied($tableId)) {
            return $this->fail(lang('TableServicePlugin.table_taken'));
        }

        return $this->dinnerTable->delete($tableId)
            ? $this->response->setJSON(['success' => true])
            : $this->fail(lang('TableServicePlugin.save_failed'));
    }

    /**
     * Adds a waiter who only takes orders on the shared register: no login of their own.
     */
    public function postAddWaiter(): ResponseInterface
    {
        $firstName = trim((string) $this->request->getPost('first_name'));
        $lastName = trim((string) $this->request->getPost('last_name'));
        $pin = (string) $this->request->getPost('pin');
        if (!$this->editorUnlocked() || $firstName === '' || mb_strlen($firstName) > 50 || mb_strlen($lastName) > 50 || !TableServicePin::isValidPin($pin)) {
            return $this->fail(lang('TableServicePlugin.save_failed'), 400);
        }

        $personData = ['first_name' => $firstName, 'last_name' => $lastName, 'email' => ''];
        $employeeData = [
            'username'      => 'mesero.' . bin2hex(random_bytes(4)),
            'password'      => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
            'hash_version'  => 2,
            'language_code' => 'es-MX',
            'language'      => 'spanish',
        ];
        $grants = [];

        $employee = model(Employee::class);
        if (!$employee->save_employee($personData, $employeeData, $grants) || !$this->pins->setPin((int) $employeeData['person_id'], $pin)) {
            return $this->fail(lang('TableServicePlugin.save_failed'));
        }

        return $this->response->setJSON(['success' => true]);
    }

    public function postSetPin(): ResponseInterface
    {
        $employeeId = (int) $this->request->getPost('employee_id');
        $pin = (string) $this->request->getPost('pin');
        if (!$this->editorUnlocked() || !model(Employee::class)->exists($employeeId) || !TableServicePin::isValidPin($pin)) {
            return $this->fail(lang('TableServicePlugin.save_failed'), 400);
        }

        return $this->pins->setPin($employeeId, $pin)
            ? $this->response->setJSON(['success' => true])
            : $this->fail(lang('TableServicePlugin.save_failed'));
    }

    /**
     * The dishes and drinks of a suspended order, grouped as they are served, for choosing what
     * goes to a separate bill.
     */
    public function getOrder(int $saleId): ResponseInterface
    {
        if ((int) $this->sale->getSaleStatus($saleId) !== SUSPENDED) {
            return $this->fail(lang('TableServicePlugin.order_not_found'), 404);
        }

        $parts = [];
        foreach (TableServicePlugin::orderParts($this->sale->get_sale_items_ordered($saleId)->getResultArray(), $this->plugin()->ticketConfig()) as $part) {
            $parts[] = [
                'name'     => $part['name'],
                'detail'   => TableServicePlugin::partDetail($part),
                'note'     => implode(' / ', $part['notes']),
                'quantity' => $part['quantity'],
                'price'    => $part['price'],
                'lines'    => $part['lines'],
            ];
        }

        return $this->response->setJSON(['success' => true, 'parts' => $parts]);
    }

    /**
     * Moves a suspended order to another table, under the PIN of its waiter or a manager.
     */
    public function postMove(): ResponseInterface
    {
        $saleId = (int) $this->request->getPost('sale_id');
        $targetId = (int) $this->request->getPost('table_id');

        $refusal = $this->checkOrderAccess((int) $this->request->getPost('employee_id'), $saleId);
        if ($refusal !== null) {
            return $refusal;
        }

        $currentId = (int) ($this->sale->find($saleId)['dinner_table_id'] ?? 0);
        $refusal = $this->checkTargetTable($targetId, $currentId);
        if ($refusal !== null) {
            return $refusal;
        }

        $db = $this->sale->db;
        if (!$db->transBegin()) {
            return $this->fail(lang('TableServicePlugin.save_failed'));
        }

        $saved = $this->sale->update($saleId, ['dinner_table_id' => $targetId])
            && $this->occupyTables($currentId, $targetId, $saleId)
            && model(TableServiceOrder::class)->recordOpened($saleId, $targetId, date('Y-m-d H:i:s'));

        if (!$saved || !$db->transStatus() || !$db->transCommit()) {
            $db->transRollback();

            return $this->fail(lang('TableServicePlugin.save_failed'));
        }

        return $this->response->setJSON(['success' => true]);
    }

    /**
     * Moves some dishes and drinks of a suspended order to a new order of the same waiter, on the
     * same table or another one, so each can be charged on its own. What the kitchen and the bar
     * already got for them moves too, so no ticket repeats or takes them back.
     */
    public function postSplit(): ResponseInterface
    {
        $saleId = (int) $this->request->getPost('sale_id');
        $refusal = $this->checkOrderAccess((int) $this->request->getPost('employee_id'), $saleId);
        if ($refusal !== null) {
            return $refusal;
        }
        if (!empty($this->saleLib->get_cart())) {
            return $this->fail(lang('TableServicePlugin.finish_current_order'));
        }

        $sale = $this->sale->find($saleId);
        $currentId = (int) $sale['dinner_table_id'];
        $targetId = (int) $this->request->getPost('table_id') ?: $currentId;
        if ($targetId !== $currentId) {
            $refusal = $this->checkTargetTable($targetId, $currentId);
            if ($refusal !== null) {
                return $refusal;
            }
        }

        // Resuming a sale numbers its cart lines 1, 2, 3... in the order its rows are read.
        $rows = $this->sale->get_sale_items_ordered($saleId)->getResultArray();
        $cartLines = [];
        foreach ($rows as $index => $row) {
            $cartLines[(int) $row['line']] = $index + 1;
        }

        $moves = json_decode((string) $this->request->getPost('moves'), true);
        $moveQuantities = [];
        foreach (is_array($moves) ? $moves : [] as $move) {
            $line = (int) ($move['line'] ?? 0);
            $quantity = (float) ($move['quantity'] ?? 0);
            if (!isset($cartLines[$line]) || $quantity <= 0) {
                return $this->fail(lang('TableServicePlugin.order_not_found'));
            }
            $moveQuantities[$cartLines[$line]] = $quantity;
        }

        $this->saleLib->clear_all();
        $this->saleLib->copy_entire_sale($saleId);
        $kept = [];
        $moved = [];
        $movedRows = [];
        foreach ($this->saleLib->get_cart() as $line => $item) {
            $quantity = min($moveQuantities[$line] ?? 0.0, (float) $item['quantity']);
            $rest = round((float) $item['quantity'] - $quantity, 3);
            if ($quantity > 0) {
                $moved[$line] = ['quantity' => $quantity] + $item;
                $movedRows[] = ['quantity_purchased' => $quantity] + $rows[$line - 1];
            }
            if ($rest > 0) {
                $kept[$line] = ['quantity' => $rest] + $item;
            }
        }
        $this->saleLib->clear_all();

        if (empty($moved) || empty($kept)) {
            return $this->fail(lang('TableServicePlugin.split_needs_both'));
        }

        $lineModel = model(TableServiceTicketLine::class);
        $movedSent = TableServicePlugin::sentShare(TableServicePlugin::ticketUnits($movedRows, $this->plugin()->ticketConfig()), $lineModel->sentUnits($saleId));
        $openedAt = model(TableServiceOrder::class)->openedAt([$saleId])[$saleId] ?? date('Y-m-d H:i:s');

        $db = $this->sale->db;
        if (!$db->transBegin()) {
            return $this->fail(lang('TableServicePlugin.save_failed'));
        }

        $keptId = $this->saveSuspended($saleId, $kept, $sale, $currentId);
        $newId = $keptId === $saleId ? $this->saveSuspended(NEW_ENTRY, $moved, $sale, $targetId) : NEW_ENTRY;
        $saved = $newId > 0
            && $lineModel->transferSent($saleId, $newId, $movedSent)
            && model(TableServiceOrder::class)->recordOpened($newId, $targetId, $openedAt);

        if (!$saved || !$db->transStatus() || !$db->transCommit()) {
            $db->transRollback();

            return $this->fail(lang('TableServicePlugin.save_failed'));
        }

        return $this->response->setJSON(['success' => true]);
    }

    /**
     * Sets the voluntary tip of the order being charged: the suggested percentage, an amount, or
     * none. Only a manager charges, so only a manager sets it.
     */
    public function postTip(): ResponseInterface
    {
        $order = TableServicePlugin::activeOrder($this->saleLib);
        if ($order === null || $order['role'] === TableServicePlugin::ROLE_WAITER) {
            return $this->fail(lang('TableServicePlugin.manager_only'), 403);
        }

        $tip = $this->plugin()->tipSettings();
        $tipItem = model(Item::class)->where('name', $tip['item'])->where('deleted', 0)->first();
        if ($tipItem === null) {
            return $this->fail(lang('TableServicePlugin.save_failed'));
        }
        $tipItemId = (int) (is_array($tipItem) ? $tipItem['item_id'] : $tipItem->item_id);

        $subtotal = 0.0;
        $tipBase = TableServicePlugin::tipBase($this->saleLib->get_cart(), $tipItemId);
        foreach ($this->saleLib->get_cart() as $line => $item) {
            if ((int) $item['item_id'] === $tipItemId) {
                $this->saleLib->delete_item($line);
            } else {
                $subtotal += (float) $item['quantity'] * (float) $item['price'];
            }
        }

        $mode = (string) $this->request->getPost('mode');
        $amount = match ($mode) {
            'percent' => TableServicePlugin::suggestedTip($tipBase, $tip['percent']),
            'amount'  => min($subtotal, (float) preg_replace('/\D/', '', (string) $this->request->getPost('amount'))),
            default   => 0.0,
        };

        if ($amount > 0) {
            $itemId = (string) $tipItemId;
            $discount = '0';
            $this->saleLib->add_item($itemId, (int) $this->saleLib->get_sale_location(), '1', $discount, 0, PRICE_MODE_STANDARD, null, null, number_format($amount, 2, '.', ''));
        }

        return $this->response->setJSON(['success' => true]);
    }

    /**
     * A ticket laid out for a narrow ticket printer; it prints itself when opened in the map's
     * print frame.
     */
    public function getTicket(int $ticketId): string
    {
        $ticket = model(TableServiceTicket::class)->find($ticketId);
        if ($ticket === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $openedAt = model(TableServiceOrder::class)->openedAt([(int) $ticket['sale_id']]);

        return view('App\Plugins\TableServicePlugin\Views\ticket', [
            'ticket'   => $ticket,
            'lines'    => model(TableServiceTicketLine::class)->forTickets([$ticketId])[$ticketId] ?? [],
            'openedAt' => $openedAt[(int) $ticket['sale_id']] ?? null,
        ]);
    }

    /**
     * Marks a ticket as out of its station, which stops its clock.
     */
    public function postTicketDone(): ResponseInterface
    {
        if (!model(TableServiceTicket::class)->markDone((int) $this->request->getPost('ticket_id'))) {
            return $this->fail(lang('TableServicePlugin.ticket_not_found'), 404);
        }

        return $this->response->setJSON(['success' => true]);
    }

    /**
     * Checks the posted PIN against $employeeId's, locking PIN entry for a minute after too many
     * wrong tries.
     */
    private function checkPin(int $employeeId): ?ResponseInterface
    {
        $lockedUntil = (int) $this->session->get('table_service_locked_until');
        if ($lockedUntil > time()) {
            return $this->fail(lang('TableServicePlugin.too_many_tries'), 429);
        }

        if ($this->pins->checkPin($employeeId, (string) $this->request->getPost('pin'))) {
            $this->session->remove('table_service_failed_pins');

            return null;
        }

        $failures = (int) $this->session->get('table_service_failed_pins') + 1;
        if ($failures >= self::MAX_FAILED_PINS) {
            $this->session->set('table_service_locked_until', time() + self::LOCK_SECONDS);
            $failures = 0;
        }
        $this->session->set('table_service_failed_pins', $failures);

        return $this->fail(lang('TableServicePlugin.wrong_pin'), 403);
    }

    /**
     * Checks the posted PIN, that $saleId is still a suspended order, and that $employeeId is its
     * waiter or a manager.
     */
    private function checkOrderAccess(int $employeeId, int $saleId): ?ResponseInterface
    {
        $refusal = $this->checkPin($employeeId);
        if ($refusal !== null) {
            return $refusal;
        }
        if ((int) $this->sale->getSaleStatus($saleId) !== SUSPENDED) {
            return $this->fail(lang('TableServicePlugin.order_not_found'));
        }

        $waiterId = (int) $this->sale->get_employee($saleId)->person_id;
        if ($waiterId !== $employeeId && TableServicePlugin::roleOf($employeeId) === TableServicePlugin::ROLE_WAITER) {
            return $this->fail(lang('TableServicePlugin.not_your_table'));
        }

        return null;
    }

    /**
     * Checks that an order can go to $targetId: another table that exists and is free, or
     * delivery or take-away, which take any number of orders.
     */
    private function checkTargetTable(int $targetId, int $currentId): ?ResponseInterface
    {
        if ($targetId === $currentId || !$this->dinnerTable->exists($targetId)) {
            return $this->fail(lang('TableServicePlugin.order_not_found'));
        }
        if ($targetId > TableServicePlugin::LAST_COUNTER_TABLE && $this->dinnerTable->is_occupied($targetId)) {
            return $this->fail(lang('TableServicePlugin.table_taken'));
        }

        return null;
    }

    /**
     * After $saleId moved from $fromId to $toId: occupies the new table, and frees the old one
     * unless another order is still open on it.
     */
    private function occupyTables(int $fromId, int $toId, int $saleId): bool
    {
        $stillUsed = false;
        foreach ($this->sale->get_all_suspended(NEW_ENTRY) as $suspended) {
            if ((int) $suspended['dinner_table_id'] === $fromId && (int) $suspended['sale_id'] !== $saleId) {
                $stillUsed = true;
            }
        }

        $released = $fromId <= TableServicePlugin::LAST_COUNTER_TABLE || $stillUsed || $this->dinnerTable->release($fromId);

        return $released && ($toId <= TableServicePlugin::LAST_COUNTER_TABLE || $this->dinnerTable->occupy($toId));
    }

    /**
     * Saves $items as a suspended order like the register's Suspend does, keeping the original
     * order's waiter, customer and comment.
     */
    private function saveSuspended(int $saleId, array $items, array $sale, int $tableId): int
    {
        $status = (string) SUSPENDED;
        $salesTaxes = [[], []];
        $customerId = $sale['customer_id'] === null ? NEW_ENTRY : (int) $sale['customer_id'];

        return $this->sale->save_value(
            $saleId,
            $status,
            $items,
            $customerId,
            (int) $sale['employee_id'],
            (string) $sale['comment'],
            $sale['invoice_number'],
            $sale['work_order_number'],
            $sale['quote_number'],
            (int) $sale['sale_type'],
            [],
            $tableId,
            $salesTaxes
        );
    }

    private function plugin(): TableServicePlugin
    {
        return service('pluginManager')->getPlugin('table_service');
    }

    private function editorUnlocked(): bool
    {
        return (int) $this->session->get('table_service_editor_until') > time();
    }

    private function tableName(): ?string
    {
        $name = trim((string) $this->request->getPost('name'));

        return $name === '' || mb_strlen($name) > 30 ? null : $name;
    }

    private function fail(string $message, int $status = 409): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON(['success' => false, 'message' => $message]);
    }
}
