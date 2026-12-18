<?php
/**
 * PHPUnit bootstrap: loads the real WordPress escaping, kses and wpdb::prepare() code from a
 * pinned copy of WordPress core (Composer dev dependency), stubs the few functions that would
 * need a database or a request, and then loads the plugin.
 *
 * Nothing here connects to a database. $wpdb is a real wpdb object built without its
 * constructor, so prepare() is WordPress's own and query() is recorded instead of run.
 */

$root = dirname(__DIR__);
$core = $root . '/vendor/johnpbloch/wordpress-core/';
if (!is_file($core . 'wp-includes/version.php')) {
    fwrite(STDERR, "WordPress core is missing: run composer install first.\n");
    exit(1);
}

define('ABSPATH', $core);
define('WPINC', 'wp-includes');
define('WP_CONTENT_DIR', sys_get_temp_dir());
define('WP_PLUGIN_DIR', dirname($root));
define('WPMU_PLUGIN_DIR', sys_get_temp_dir() . '/mu-plugins');
define('WP_PLUGIN_URL', 'https://example.test/wp-content/plugins');
define('WP_DEBUG', false);
define('MINUTE_IN_SECONDS', 60);
define('HOUR_IN_SECONDS', 3600);
define('DAY_IN_SECONDS', 86400);

require ABSPATH . WPINC . '/load.php';
require ABSPATH . WPINC . '/compat-utf8.php';
require ABSPATH . WPINC . '/compat.php';
require ABSPATH . WPINC . '/utf8.php';
require ABSPATH . WPINC . '/plugin.php';
require ABSPATH . WPINC . '/class-wp-error.php';
require ABSPATH . WPINC . '/functions.php';
require ABSPATH . WPINC . '/formatting.php';
require ABSPATH . WPINC . '/class-wp-token-map.php';
foreach (['html5-named-character-references', 'class-wp-html-attribute-token', 'class-wp-html-span',
          'class-wp-html-doctype-info', 'class-wp-html-text-replacement', 'class-wp-html-decoder',
          'class-wp-html-tag-processor'] as $file) {
    require ABSPATH . WPINC . '/html-api/' . $file . '.php';
}
require ABSPATH . WPINC . '/kses.php';
require ABSPATH . WPINC . '/class-wpdb.php';

require __DIR__ . '/stubs.php';
require $root . '/imperial-barons-online.php';
require $root . '/admin/class-ib-admin.php';
