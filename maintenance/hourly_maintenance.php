<?php
/**
 * Optional: run from a system cron instead of relying on WP-Cron.
 *   0 * * * * php /path/to/wp-content/plugins/imperial-barons-online/maintenance/hourly_maintenance.php
 */
if (PHP_SAPI !== 'cli') exit("CLI only.\n");
require_once __DIR__ . '/bootstrap.php';
// bootstrap.php has loaded WordPress; stop if it somehow did not.
if (!defined('ABSPATH')) exit(1);
// Plain text for a cron log on the command line: this script exits above unless PHP_SAPI is cli,
// so the output never reaches a browser and HTML escaping would only garble it.
echo IB_Maintenance::hourly(false, 'cli') . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI-only plain text, see above.
