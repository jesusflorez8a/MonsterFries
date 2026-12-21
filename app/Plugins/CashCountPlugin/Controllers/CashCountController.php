<?php

namespace App\Plugins\CashCountPlugin\Controllers;

use App\Controllers\Secure_Controller;
use App\Plugins\CashCountPlugin\CashCountPlugin;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;

class CashCountController extends Secure_Controller
{
    public function __construct()
    {
        parent::__construct('cashups');

        if (!service('pluginManager')->isPluginEnabled('cash_count')) {
            throw PageNotFoundException::forPageNotFound();
        }
    }

    public function postSend(int $cashupId): ResponseInterface
    {
        $plugin = service('pluginManager')->getPlugin('cash_count');
        if (!$plugin instanceof CashCountPlugin || $plugin->countFor($cashupId) === null) {
            return $this->response->setStatusCode(404)->setJSON(['success' => false, 'message' => lang('CashCountPlugin.not_closed')]);
        }

        $sent = $plugin->sendFor($cashupId);

        return $this->response->setJSON([
            'success' => $sent,
            'message' => lang($sent ? 'CashCountPlugin.sent' : 'CashCountPlugin.send_failed'),
        ]);
    }
}
