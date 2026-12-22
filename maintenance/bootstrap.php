<?php
/**
 * Loads WordPress for the CLI maintenance scripts.
 *
 *   php .../maintenance/hourly_maintenance.php --wp-root=/home/account/public_html
 *
 * With --wp-root, WordPress is loaded from exactly that folder. Without it, the script walks up
 * from the plugin to the first folder that looks like a WordPress install, as it always has; give
 * --wp-root where you can, so a wp-load.php planted in a folder above the plugin is never the one
 * that runs. The Maintenance screen in wp-admin prints the commands with the right path filled in.
 *
 * These checks guard against mistakes in how the job is set up, not against someone who can
 * already edit this file: see "Hardening" in README.md for that.
 */
if (PHP_SAPI !== 'cli') exit("CLI only.\n");

/** Reports a setup problem on standard error, which cron mails or logs, and stops. */
$ib_fail = function ($message) {
    // On the command line, error_log() with no log file configured writes to standard error.
    error_log('Imperial Barons Online: ' . $message);
    exit(1);
};

// Never as root. WordPress, its plugins and its uploads are all writable by the web account, so a
// root cron job running them would hand that account the whole server.
if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
    $ib_fail('refusing to run as root. Run this job as the account that owns the WordPress files'
        . ' (for example: crontab -u www-data, or runuser -u www-data -- php ...).');
}

$ib_wp_root = null;
foreach (array_slice(isset($argv) && is_array($argv) ? $argv : [], 1) as $ib_arg) {
    if (strpos($ib_arg, '--wp-root=') === 0 && $ib_wp_root === null) {
        $ib_wp_root = substr($ib_arg, 10);
    } else {
        $ib_fail('unknown or repeated argument. The only option is --wp-root=/path/to/wordpress.');
    }
}

/** True when $dir holds a WordPress install rather than only a file called wp-load.php. */
$ib_is_wp = function ($dir) {
    return is_file($dir . '/wp-load.php') && is_file($dir . '/wp-settings.php')
        && is_file($dir . '/wp-includes/version.php');
};

if ($ib_wp_root !== null) {
    $dir = realpath($ib_wp_root);
    if ($dir === false || !is_dir($dir) || !$ib_is_wp($dir)) {
        $ib_fail('--wp-root does not point at a WordPress install.');
    }
} else {
    $dir = __DIR__;
    while ($dir !== dirname($dir) && !$ib_is_wp($dir)) {
        $dir = dirname($dir);
    }
    if (!$ib_is_wp($dir)) {
        $ib_fail('could not locate WordPress; pass --wp-root=/path/to/wordpress.');
    }
}

// A file anyone on the server can write is a file anyone on the server can run as this account.
if (DIRECTORY_SEPARATOR === '/') {
    foreach ([__DIR__ . '/bootstrap.php', (isset($argv[0]) && is_string($argv[0]) ? $argv[0] : ''), $dir . '/wp-load.php', $dir . '/wp-config.php', dirname($dir) . '/wp-config.php'] as $ib_file) {
        if ($ib_file === '' || !is_file($ib_file)) continue;
        $ib_perms = @fileperms($ib_file);
        if ($ib_perms !== false && ($ib_perms & 0002)) {
            $ib_fail(basename($ib_file) . ' is writable by every user on the server; fix with chmod o-w before running maintenance.');
        }
    }
}

require_once $dir . '/wp-load.php';
// WordPress is loaded now; stop if it somehow did not define its root.
if (!defined('ABSPATH')) exit(1);
if (!class_exists('IB_Maintenance')) {
    $ib_fail('the plugin is not active.');
}
// The WordPress that loaded must be the one this plugin is installed in, not some other site's.
$ib_plugins = defined('WP_PLUGIN_DIR') ? realpath(WP_PLUGIN_DIR) : false;
$ib_here = realpath(dirname(__DIR__));
if ($ib_plugins === false || $ib_here === false || strpos($ib_here . DIRECTORY_SEPARATOR, $ib_plugins . DIRECTORY_SEPARATOR) !== 0) {
    $ib_fail('the WordPress that loaded does not contain this copy of the plugin; check --wp-root.');
}
