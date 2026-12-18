<?php
/**
 * Stand-ins for the WordPress functions the plugin calls that need a database, a request or a
 * signed-in user. Everything else (escaping, kses, add_query_arg, wpdb::prepare) is WordPress's
 * own code, loaded by bootstrap.php.
 */

/**
 * An in-memory object cache. With it, WordPress's own get_option(), update_option() and
 * transient functions work unchanged: they read and write the cache, and the few database
 * statements they issue go to the recording wpdb below. Reset by IB_Test_Case::setUp().
 */
$_SERVER['REQUEST_URI'] = '/test/';
$GLOBALS['wp_plugin_paths'] = [];
$GLOBALS['ib_test_cache'] = [];
function wp_cache_get($key, $group = '', $force = false, &$found = null) {
    $found = isset($GLOBALS['ib_test_cache'][$group]) && array_key_exists($key, $GLOBALS['ib_test_cache'][$group]);
    return $found ? $GLOBALS['ib_test_cache'][$group][$key] : false;
}
function wp_cache_set($key, $data, $group = '', $expire = 0) { $GLOBALS['ib_test_cache'][$group][$key] = $data; return true; }
function wp_cache_add($key, $data, $group = '', $expire = 0) {
    if (isset($GLOBALS['ib_test_cache'][$group]) && array_key_exists($key, $GLOBALS['ib_test_cache'][$group])) return false;
    return wp_cache_set($key, $data, $group);
}
function wp_cache_delete($key, $group = '') { unset($GLOBALS['ib_test_cache'][$group][$key]); return true; }
function wp_cache_get_multiple($keys, $group = '', $force = false) { $o = []; foreach ($keys as $k) $o[$k] = wp_cache_get($k, $group); return $o; }
function wp_cache_set_multiple(array $data, $group = '', $expire = 0) { foreach ($data as $k => $v) wp_cache_set($k, $v, $group); return []; }
function wp_cache_delete_multiple(array $keys, $group = '') { foreach ($keys as $k) wp_cache_delete($k, $group); return []; }
function wp_cache_flush_runtime() { $GLOBALS['ib_test_cache'] = []; return true; }
function wp_cache_supports($feature) { return false; }
wp_using_ext_object_cache(true);
add_filter('pre_option_blog_charset', function () { return 'UTF-8'; });

function get_current_user_id() { return 7; }
function current_user_can($cap) { return false; }
function is_user_logged_in() { return true; }

/** The real wp_rand() lives in pluggable.php with the rest of the login stack; same contract. */
function wp_rand($min = null, $max = null) {
    $min = (int) ($min ?? 0);
    $max = (int) ($max ?? 4294967295);
    $GLOBALS['ib_test_wp_rand_calls'] = ($GLOBALS['ib_test_wp_rand_calls'] ?? 0) + 1;
    return random_int(min($min, $max), max($min, $max));
}

function home_url($path = '') { return 'https://example.test' . $path; }
function admin_url($path = '') { return 'https://example.test/wp-admin/' . ltrim($path, '/'); }
function plugins_url($path = '', $plugin = '') { return WP_PLUGIN_URL . '/imperial-barons-online/' . ltrim($path, '/'); }
function get_permalink($post = 0) { return 'https://example.test/page/'; }
function get_post_status($post = null) { return 'publish'; }
function get_page_by_path($path) { return null; }
function wp_create_nonce($action = -1) { return substr(hash('sha256', 'nonce|' . $action), 0, 10); }
function wp_add_inline_style($handle, $css) { return true; }
function wp_add_inline_script($handle, $js, $position = 'after') { return true; }
function __($text, $domain = 'default') { return $text; }
function _x($text, $context, $domain = 'default') { return $text; }

/**
 * A real wpdb with no connection: prepare() is WordPress's own, statements are recorded rather
 * than run, and the reads return what a test queued up.
 */
class IB_Test_WPDB extends wpdb {
    public $queries = [];
    public $results = [];

    public function __construct() {
        $this->prefix = 'wp_';
        $this->charset = 'utf8mb4';
        $this->ready = true;
    }

    /** mysqli_real_escape_string() needs a connection; for these ASCII test values addslashes() matches it. */
    public function _real_escape($data) {
        if (!is_scalar($data)) return '';
        return $this->add_placeholder_escape(addslashes((string) $data));
    }

    public function query($query) {
        $this->queries[] = $this->remove_placeholder_escape($query);
        return 1;
    }

    public function get_var($query = null, $x = 0, $y = 0) { if ($query) $this->query($query); return array_shift($this->results); }
    public function get_row($query = null, $output = OBJECT, $y = 0) { if ($query) $this->query($query); return array_shift($this->results); }
    public function get_results($query = null, $output = OBJECT) { if ($query) $this->query($query); return array_shift($this->results) ?: []; }
    public function get_col($query = null, $x = 0) { if ($query) $this->query($query); return array_shift($this->results) ?: []; }
    public function insert($table, $data, $format = null) { $this->queries[] = ['insert', $table, $data]; return 1; }
    public function update($table, $data, $where, $format = null, $where_format = null) { $this->queries[] = ['update', $table, $data, $where]; return 1; }
}

$GLOBALS['wpdb'] = new IB_Test_WPDB();

abstract class IB_Test_Case extends PHPUnit\Framework\TestCase {
    protected function setUp(): void {
        $GLOBALS['ib_test_cache'] = [];
        $GLOBALS['wpdb'] = new IB_Test_WPDB();
        $GLOBALS['ib_test_wp_rand_calls'] = 0;
    }

    /** The plugin folder. */
    protected static function root() {
        return dirname(__DIR__);
    }

    /** PHP files that ship in a release: every tracked .php file outside the export-ignored paths. */
    protected static function shipped_php_files() {
        $out = [];
        foreach (IB_Health::MANIFEST as $rel) {
            if (substr($rel, -4) === '.php') $out[] = $rel;
        }
        return $out;
    }
}
