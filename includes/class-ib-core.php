<?php
/**
 * Core helpers shared by every part of the game: table names, settings,
 * game-level exceptions, logging and rank titles.
 */
if (!defined('ABSPATH')) exit;

/**
 * Thrown by services when a player action cannot be completed.
 * The message is shown to the player; $type controls the flash colour.
 *
 * The message is HTML-escaped text: every throw site passes it through esc_html(), so it is safe
 * wherever it ends up, even if an exception were ever left uncaught. Notices print it through
 * wp_kses() with no tags allowed, which does not escape it a second time.
 */
class IB_Game_Exception extends Exception {
    public $type;

    /**
     * Every game action runs inside a database transaction (IB_Actions::handle), and an exception
     * normally rolls it back so a half-finished action leaves nothing behind. A few refusals are
     * themselves the result and must stick: a customs fine, a spent haggle attempt, a counted
     * failed team password. Those are thrown with $commit = true.
     */
    public $commit;

    public function __construct($message, $type = 'error', $commit = false) {
        parent::__construct($message);
        $this->type = $type;
        $this->commit = (bool) $commit;
    }
}

class IB_DB {
    const TABLES = ['players', 'sectors', 'warps', 'ports', 'planets', 'teams', 'messages', 'fleets', 'explored', 'news', 'admin_log'];

    public static function t($name) {
        global $wpdb;
        return $wpdb->prefix . 'ib_' . $name;
    }

    /**
     * Checks the result of a $wpdb write. false means the database refused it: the database's own
     * words go to the PHP error log only, and the player gets a generic message, so a failed write
     * can never be reported as a success or leak schema details to a page.
     *
     * @param mixed  $result what $wpdb->insert/update/query returned
     * @param string $what   a short description for the error log
     * @return mixed $result, when it is not false
     */
    public static function check($result, $what) {
        if ($result === false) {
            global $wpdb;
            error_log('Imperial Barons Online: database write failed (' . $what . '): ' . $wpdb->last_error);
            throw new IB_Game_Exception('The Imperial records office could not save that. Nothing has changed; please try again.');
        }
        return $result;
    }

    /**
     * Fixed-window rate limit kept in two columns of a row, applied in one guarded UPDATE so that
     * parallel requests cannot all slip under the limit together. Counts this attempt.
     *
     * @return bool true if the attempt is allowed, false if the window's limit is already used up
     */
    public static function rate_limit($table, $id, $count_col, $window_col, $limit, $seconds) {
        global $wpdb;
        // Column names come only from the callers below, never from a request.
        $allowed = ['join_attempts' => 'join_window', 'msg_count' => 'msg_window'];
        if (!isset($allowed[$count_col]) || $allowed[$count_col] !== $window_col) return false;
        // current_time('timestamp') is already shifted to site time, so gmdate() formats it as-is.
        $start = gmdate('Y-m-d H:i:s', current_time('timestamp') - (int) $seconds);
        $now = current_time('mysql');
        $c = $count_col;
        $w = $window_col;
        $ok = $wpdb->query($wpdb->prepare(
            'UPDATE %i SET
                %i = IF(%i IS NULL OR %i < %s, 1, %i + 1),
                %i = IF(%i IS NULL OR %i < %s, %s, %i)
             WHERE id = %d AND (%i IS NULL OR %i < %s OR %i < %d)',
            self::t($table),
            $c, $w, $w, $start, $c,
            $w, $w, $w, $start, $now, $w,
            (int) $id, $w, $w, $start, $c, (int) $limit
        ));
        return (bool) $ok;
    }
}

/**
 * The HTML that the plugin's own markup builders (IB_UI::button(), form_open(), pattern() and the
 * like, and IB_Admin::form_open()) may produce. Every dynamic value is already escaped inside those
 * builders; templates still pass their output through wp_kses() with this list, so a builder that
 * ever let something through could only emit these tags and attributes.
 */
class IB_Kses {
    public static function allowed() {
        static $allowed = null;
        if ($allowed === null) {
            $allowed = [
                'form'   => ['method' => true, 'action' => true, 'class' => true, 'style' => true, 'data-confirm' => true],
                'input'  => ['type' => true, 'name' => true, 'value' => true, 'id' => true, 'class' => true],
                'button' => ['type' => true, 'class' => true, 'title' => true, 'name' => true, 'value' => true, 'data-confirm' => true],
                'span'   => ['class' => true, 'title' => true],
                'a'      => ['href' => true, 'class' => true, 'title' => true, 'target' => true, 'rel' => true, 'aria-current' => true],
                'div'    => ['class' => true],
                'nav'    => ['class' => true, 'aria-label' => true],
                'strong' => [],
            ];
        }
        return $allowed;
    }

    /** The SVG elements the galaxy map draws its lanes and sectors with. */
    public static function svg() {
        return [
            'line'   => ['x1' => true, 'y1' => true, 'x2' => true, 'y2' => true, 'class' => true, 'marker-end' => true],
            'circle' => ['cx' => true, 'cy' => true, 'r' => true, 'class' => true],
            'text'   => ['x' => true, 'y' => true, 'class' => true],
            'title'  => [],
            'a'      => ['href' => true],
        ];
    }
}

/**
 * Random numbers for the game.
 *
 * Play (combat, discoveries, customs, colony output, roaming fleets) uses wp_rand(), which draws
 * from the operating system's CSPRNG, so no pilot can predict a roll from earlier ones.
 *
 * The Universe Forge is the one exception: an administrator can give it a seed and get the same
 * universe back, which needs a seedable generator. While a forge run is in progress (between
 * seed() and unseed()) rolls come from PHP's seeded Mersenne Twister instead. Nothing secret is
 * drawn in that window: the map, port stock and planet names are public once generated.
 */
class IB_Random {
    private static $seeded = false;

    /** Starts a reproducible run. Always pair with unseed(), in a finally block. */
    public static function seed($seed) {
        self::$seeded = true;
        mt_srand((int) $seed); // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_seeding_mt_srand -- deliberate: a seeded Universe Forge run must be reproducible; see the class comment.
    }

    /** Ends a reproducible run and reseeds the Mersenne Twister unpredictably. */
    public static function unseed() {
        self::$seeded = false;
        mt_srand(wp_rand()); // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_seeding_mt_srand -- reseeds from the CSPRNG so nothing after a forge run follows the admin's seed.
    }

    public static function is_seeded() {
        return self::$seeded;
    }

    /** A whole number from $min to $max inclusive. */
    public static function int($min, $max) {
        $min = (int) $min;
        $max = (int) $max;
        if ($max < $min) throw new InvalidArgumentException('IB_Random::int(): max is below min.');
        if (self::$seeded) {
            return mt_rand($min, $max); // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand -- only inside a seeded Universe Forge run; see the class comment.
        }
        return wp_rand($min, $max);
    }

    /** True with probability $fraction (0 to 1), in steps of one in a million. */
    public static function chance($fraction) {
        return self::int(0, 999999) < (int) round(max(0.0, min(1.0, (float) $fraction)) * 1000000);
    }
}

/**
 * A SQL statement assembled from fragments, for the few queries whose shape depends on which
 * columns change (IB_Player::add, spend, set_if_unchanged). Every fragment is a template written
 * in this plugin's own code: identifiers go in as %i and values as %d/%s/%f, and the whole
 * statement is bound by ONE $wpdb->prepare() at the end. Nothing is ever pasted into the SQL.
 *
 * As a second line of defence, a template may not contain a quote, a statement separator or a
 * comment marker, so a literal value can never be smuggled into one even by a coding mistake.
 */
class IB_SQL {
    /** @var array[] list of [template, args] */
    private $parts = [];

    /** Adds one fragment. $template must be a literal from this plugin; values go in $args. */
    public function add($template, ...$args) {
        $template = (string) $template;
        if (preg_match('/[\'"`;\\\\]|--|#|\/\*/', $template)) {
            throw new LogicException('IB_SQL: a template may not contain quotes, semicolons, backslashes or comments.');
        }
        if (substr_count(str_replace('%%', '', $template), '%') !== count($args)) {
            throw new LogicException('IB_SQL: placeholder and argument counts differ.');
        }
        $this->parts[] = [$template, $args];
        return $this;
    }

    /** Adds another statement's fragments as one fragment, joined by $glue. */
    public function append(IB_SQL $other, $glue) {
        if (!in_array($glue, [' ', ', ', ' + ', ' AND '], true)) throw new LogicException('IB_SQL: unsupported glue.');
        $this->parts[] = [$other->template($glue), $other->args()];
        return $this;
    }

    public function is_empty() {
        return !$this->parts;
    }

    public function template($glue = ' ') {
        return implode($glue, array_column($this->parts, 0));
    }

    public function args() {
        $out = [];
        foreach ($this->parts as $part) $out = array_merge($out, $part[1]);
        return $out;
    }

    /** @return string the statement with every value bound by $wpdb->prepare() */
    public function prepare() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the template is built only from validated literal fragments (see add()); every identifier and value is a placeholder bound here.
        return $wpdb->prepare($this->template(), $this->args());
    }

    /** Runs the statement. @return int|bool what $wpdb->query() returns */
    public function query() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- prepare() above binds every value; see the class comment.
        return $wpdb->query($this->prepare());
    }
}

/**
 * Names players choose (aliases, ships, planets, teams): cleaned, measured in characters rather
 * than bytes, and checked against names that would let one pilot pass as the game itself.
 */
class IB_Names {
    /** Names, compared without case, accents, spaces or punctuation, that only the game may use. */
    const RESERVED = ['theimperialchancery', 'imperialchancery', 'chancery', 'thechancery', 'thecrown', 'crown',
                      'theimperialcrown', 'imperialcrown', 'imperium', 'admin', 'administrator', 'sysop', 'system',
                      'moderator', 'unknown', 'thecrownsfactors', 'imperialcustoms'];

    /**
     * sanitize_text_field() plus removal of the invisible characters that let a name look like
     * another one: zero-width characters, byte-order marks and the bidirectional overrides that
     * can make text display reversed.
     */
    public static function clean($value) {
        $value = sanitize_text_field((string) $value);
        $value = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2069}\x{FEFF}]/u', '', $value);
        return $value === null ? '' : trim($value);
    }

    public static function length($value) {
        return mb_strlen((string) $value, 'UTF-8');
    }

    /** Cuts to $max characters without splitting a multibyte character. */
    public static function cut($value, $max) {
        return mb_substr((string) $value, 0, (int) $max, 'UTF-8');
    }

    public static function is_reserved($value) {
        $key = strtolower(preg_replace('/[^a-z0-9]/i', '', remove_accents((string) $value)));
        return $key !== '' && in_array($key, self::RESERVED, true);
    }
}

class IB_Settings {
    const OPTION = 'ib_settings';

    /** Imperial Bounty: credits paid to every pilot each night. 0 turns it off; never more than the max. */
    const IMPERIAL_BOUNTY_DEFAULT = 500;
    const IMPERIAL_BOUNTY_MAX = 1000000;

    public static function defaults() {
        return [
            'turns_per_day'        => 10,
            'starting_credits'     => 5000,
            'starting_fighters'    => 30,
            'starting_shields'     => 0,
            'starting_holds'       => 20,
            'move_turn_cost'       => 1,
            'dock_turn_cost'       => 1,
            'attack_turn_cost'     => 1,
            'port_regen_percent'   => 5,
            'max_haggle_attempts'  => 3,
            'core_sectors'     => 10,
            'team_max_members'     => 6,
            'news_retention_days'  => 14,
            'allow_new_players'    => 1,
            'price_fighter'        => 50,
            'price_shield'         => 25,
            'price_hold_base'      => 200,
            'price_worldseed'        => 20000,
            'price_colonist'       => 5,
            'colonists_per_hold'   => 50,
            'planet_output_percent' => 500,
            'planet_autosell_percent' => 100,
            'planet_autosell_price_percent' => 70,
            'vault_transfer_fee_percent' => 2,
            'price_vending'        => 500,
            'vending_per_1000'     => 1,
            'vending_restock'      => 100,
            'vending_bastion_percent' => 10,
            'vending_vault_pays'   => 0,
            'vending_warn_days'    => 3,
            'vending_grace_days'   => 3,
            'vending_desert_percent' => 5,
            'smuggler_ports_percent' => 15,
            'smuggler_discount_percent' => 60,
            'smuggler_haul_percent' => 50,
            'smuggler_catch_percent' => 15,
            'smuggler_free_visits' => 2,
            'smuggler_repeat_step' => 10,
            'smuggler_fine_percent' => 10,
            'strongbox_seed' => 500,
            'imperial_bounty' => self::IMPERIAL_BOUNTY_DEFAULT,
            'price_survey_drone'   => 400,
            'price_nebula_chart'   => 1500,
            'discovery_chance'     => 30,
            'vraxori_regeneration_rate' => 100,
        ];
    }

    /** Settings that are free text rather than integers. (None at present: every setting is a number.) */
    public static function text_keys() {
        return [];
    }

    public static function all() {
        $saved = get_option(self::OPTION, []);
        return wp_parse_args(is_array($saved) ? $saved : [], self::defaults());
    }

    public static function get($key) {
        $all = self::all();
        return isset($all[$key]) ? $all[$key] : null;
    }

    public static function update(array $values) {
        $current = self::all();
        foreach (self::defaults() as $key => $default) {
            if (!array_key_exists($key, $values)) continue;
            $current[$key] = in_array($key, self::text_keys(), true)
                ? sanitize_text_field($values[$key])
                : max(0, (int) $values[$key]);
        }
        $current['turns_per_day'] = max(1, $current['turns_per_day']);
        // Vending: a switch, and two percentages with ceilings so a typo cannot empty every garrison.
        $current['vending_vault_pays'] = min(1, (int) $current['vending_vault_pays']);
        $current['vending_desert_percent'] = min(50, (int) $current['vending_desert_percent']);
        $current['vending_bastion_percent'] = min(100, (int) $current['vending_bastion_percent']);
        // Smugglers: always at least half off the market, never more than 90% off; the other
        // percentages are capped so a heavy hand cannot make dens free or certain death.
        $current['smuggler_discount_percent'] = max(50, min(90, (int) $current['smuggler_discount_percent']));
        $current['smuggler_ports_percent'] = min(50, (int) $current['smuggler_ports_percent']);
        $current['smuggler_haul_percent'] = max(1, min(100, (int) $current['smuggler_haul_percent']));
        $current['smuggler_catch_percent'] = min(80, (int) $current['smuggler_catch_percent']);
        $current['smuggler_fine_percent'] = min(50, (int) $current['smuggler_fine_percent']);
        $current['strongbox_seed'] = max(0, (int) $current['strongbox_seed']);
        $current['imperial_bounty'] = self::clamp_imperial_bounty($current['imperial_bounty']);
        update_option(self::OPTION, $current);
        return $current;
    }

    /**
     * The nightly Imperial Bounty, in credits, always a whole number from 0 to IMPERIAL_BOUNTY_MAX.
     * Clamped on read as well as on save, so a value written straight into the database (or left
     * there by a damaged option) can never pay out more than the ceiling. Anything that is not a
     * number pays nothing rather than guessing.
     */
    public static function imperial_bounty() {
        return self::clamp_imperial_bounty(self::get('imperial_bounty'));
    }

    private static function clamp_imperial_bounty($value) {
        if (is_int($value)) {
            $n = $value;
        } elseif (is_string($value) && preg_match('/^\s*\d{1,10}\s*$/', $value)) {
            $n = (int) $value;
        } elseif (is_float($value) && is_finite($value)) {
            $n = $value >= self::IMPERIAL_BOUNTY_MAX ? self::IMPERIAL_BOUNTY_MAX : (int) $value;
        } else {
            return 0;
        }
        return max(0, min(self::IMPERIAL_BOUNTY_MAX, $n));
    }
}

class IB_Log {
    /** Public "Imperial Gazette" item shown to all players. */
    public static function news($type, $message) {
        global $wpdb;
        $wpdb->insert(IB_DB::t('news'), [
            'event_type' => $type,
            'message'    => $message,
            'created_at' => current_time('mysql'),
        ]);
    }

    /** Administrative audit log. */
    public static function admin($type, $message) {
        global $wpdb;
        $wpdb->insert(IB_DB::t('admin_log'), [
            'event_type' => $type,
            'message'    => $message,
            'user_id'    => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
    }
}

class IB_Game {
    /**
     * Tradeable goods.
     *
     * Every trading port (classes 1-8) handles the three staples, and the port's class code is
     * its buy/sell stance on them. Specialist goods are rarer, dearer and swing further in price;
     * a port deals in at most one of them, and only some ports do at all. 'col' is the port's
     * column prefix for staples, while specialists live in the port's spec_* columns.
     * 'vol' scales how far the price moves from base as stock or demand changes.
     */
    const COMMODITIES = [
        'ore'       => ['label' => 'Ferrium Ore',   'base' => 30,  'col' => 'ore', 'vol' => 1.0, 'specialist' => false],
        'organics'  => ['label' => 'Biostock',      'base' => 50,  'col' => 'org', 'vol' => 1.0, 'specialist' => false],
        'equipment' => ['label' => 'Machinery',     'base' => 90,  'col' => 'equ', 'vol' => 1.0, 'specialist' => false],
        'isotopes'  => ['label' => 'Rare Isotopes', 'base' => 320, 'col' => '',    'vol' => 1.7, 'specialist' => true],
        'medicine'  => ['label' => 'Medicine',      'base' => 200, 'col' => '',    'vol' => 1.5, 'specialist' => true],
        'luxuries'  => ['label' => 'Luxuries',      'base' => 480, 'col' => '',    'vol' => 1.9, 'specialist' => true],
    ];

    /** @return string[] commodity keys: staples by default, specialists when $specialist is true. */
    public static function commodities($specialist = false) {
        $out = [];
        foreach (self::COMMODITIES as $key => $c) {
            if ((bool) $c['specialist'] === (bool) $specialist) $out[] = $key;
        }
        return $out;
    }

    public static function is_specialist($commodity) {
        return isset(self::COMMODITIES[$commodity]) && !empty(self::COMMODITIES[$commodity]['specialist']);
    }

    /** Experience thresholds and titles, lowest first. */
    const RANKS = [
        0 => 'Vagrant', 2 => 'Freeholder', 8 => 'Yeoman', 16 => 'Squire',
        32 => 'Knight-Errant', 64 => 'Knight', 128 => 'Knight Banneret',
        256 => 'Baronet', 512 => 'Baron', 1000 => 'High Baron',
        2000 => 'Viscount', 3500 => 'Earl', 5000 => 'Count Palatine',
        7500 => 'Marquess', 10000 => 'Margrave', 15000 => 'Duke',
        22000 => 'Grand Duke', 30000 => 'Archduke', 45000 => 'Prince',
        65000 => 'Prince-Elector', 90000 => 'Lord Regent', 130000 => 'Imperial Paragon',
    ];

    /** Display name for a cargo/stock column key. */
    public static function label($key) {
        if (isset(self::COMMODITIES[$key])) return self::COMMODITIES[$key]['label'];
        return ucfirst(str_replace('_', ' ', $key));
    }

    public static function rank_title($experience) {
        $title = 'Vagrant';
        foreach (self::RANKS as $threshold => $name) {
            if ($experience >= $threshold) $title = $name;
        }
        return $title;
    }

    public static function alignment_label($alignment) {
        if ($alignment >= 1000) return 'Saintly';
        if ($alignment >= 100)  return 'Good';
        if ($alignment > -100)  return 'Neutral';
        if ($alignment > -1000) return 'Evil';
        return 'Notorious';
    }

    public static function universe_exists() {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', IB_DB::t('sectors'))) > 0;
    }

    public static function is_core($sector_id) {
        global $wpdb;
        return (bool) $wpdb->get_var($wpdb->prepare(
            'SELECT is_core FROM %i WHERE id = %d', IB_DB::t('sectors'), $sector_id
        ));
    }

    public static function today() {
        return current_time('Y-m-d');
    }

    public static function fmt($n) {
        return number_format_i18n((float) $n);
    }
}
