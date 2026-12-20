<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */
$controller = '\App\Plugins\TableServicePlugin\Controllers\TableServiceController';

$routes->post('plugins/table_service/open', $controller . '::postOpen');
$routes->post('plugins/table_service/leave', $controller . '::postLeave');
$routes->post('plugins/table_service/reassign', $controller . '::postReassign');
$routes->post('plugins/table_service/unlock', $controller . '::postUnlock');
$routes->post('plugins/table_service/layout', $controller . '::postLayout');
$routes->post('plugins/table_service/addTable', $controller . '::postAddTable');
$routes->post('plugins/table_service/renameTable', $controller . '::postRenameTable');
$routes->post('plugins/table_service/deleteTable', $controller . '::postDeleteTable');
$routes->post('plugins/table_service/addWaiter', $controller . '::postAddWaiter');
$routes->post('plugins/table_service/setPin', $controller . '::postSetPin');
$routes->get('plugins/table_service/ticket/(:num)', $controller . '::getTicket/$1');
$routes->post('plugins/table_service/ticketDone', $controller . '::postTicketDone');
$routes->get('plugins/table_service/order/(:num)', $controller . '::getOrder/$1');
$routes->post('plugins/table_service/move', $controller . '::postMove');
$routes->post('plugins/table_service/split', $controller . '::postSplit');
$routes->post('plugins/table_service/tip', $controller . '::postTip');
