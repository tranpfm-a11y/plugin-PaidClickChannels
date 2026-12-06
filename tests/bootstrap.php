<?php

/**
 * PaidClickChannels - Matomo plugin
 *
 * Autoloader for the unit tests outside Matomo: the classes in Model/ need no Matomo installation.
 *
 * @link https://nam-tran.de/matomo-experte/
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 */

spl_autoload_register(function ($class) {
    $prefix = 'Piwik\\Plugins\\PaidClickChannels\\';
    if (strpos($class, $prefix) !== 0) {
        return;
    }
    $file = dirname(__DIR__) . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});
