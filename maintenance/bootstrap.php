<?php
/**
 * Loads WordPress for the CLI maintenance scripts by walking up to wp-load.php.
 */
if (PHP_SAPI !== 'cli') exit("CLI only.\n");
$dir = __DIR__;
while ($dir !== dirname($dir) && !file_exists($dir . '/wp-load.php')) {
    $dir = dirname($dir);
}
if (!file_exists($dir . '/wp-load.php')) {
    // On the command line, error_log() with no log file configured writes to standard error.
    error_log('Imperial Barons Online: could not locate wp-load.php.');
    exit(1);
}
require_once $dir . '/wp-load.php';
// WordPress is loaded now; stop if it somehow did not define its root.
if (!defined('ABSPATH')) exit(1);
if (!class_exists('IB_Maintenance')) {
    error_log('Imperial Barons Online: the plugin is not active.');
    exit(1);
}
