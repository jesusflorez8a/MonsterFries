<?php

namespace App\Commands;

use App\Libraries\Plugins\PluginManager;
use CodeIgniter\CLI\BaseCommand;
use Config\OSPOS;

/**
 * Lets the enabled plugins do work that does not belong to a web request, such as retrying what
 * could not be sent while there was no connection. Meant to be run every few minutes.
 */
class PluginTasks extends BaseCommand
{
    protected $group = 'Plugins';
    protected $name = 'plugins:tasks';
    protected $usage = 'plugins:tasks';
    protected $description = 'Runs the background tasks of the enabled plugins.';

    public function run(array $params): void
    {
        // Web requests get these from Load_config, which needs a session.
        $settings = config(OSPOS::class)->settings;
        service('language')->setLocale($settings['language_code'] ?? DEFAULT_LANGUAGE_CODE);
        date_default_timezone_set($settings['timezone'] ?? date_default_timezone_get());
        bcscale(max(2, totals_decimals() + tax_decimals()));

        PluginManager::registerAllNamespaces();
        // Until an administrator authorizes the migration at login, a plugin's tables may be missing.
        if (service('pluginManager')->hasPendingMigrations()) {
            return;
        }

        triggerPluginEvent('plugin_tasks');
    }
}
