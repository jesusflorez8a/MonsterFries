<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */
$routes->post('plugins/cash_count/send/(:num)', '\App\Plugins\CashCountPlugin\Controllers\CashCountController::postSend/$1');
