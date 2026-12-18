<?php
if (!defined('ABSPATH')) exit;

/**
 * Handles every game form (POST -> redirect -> GET). Services throw IB_Game_Exception
 * on failure; the message becomes a flash notice on the next page.
 */
class IB_Actions {

    public static function handle() {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || empty($_POST['ib_action']) || !is_user_logged_in()) return;

        // Where to go afterwards for actions that keep the player on the same page: the page the
        // form was submitted from. wp_get_referer() is no help here, as it returns false when the
        // referring page is the same URL as the request, which these self-posting forms always are.
        $return = isset($_POST['ib_return']) && is_scalar($_POST['ib_return']) ? esc_url_raw(wp_unslash((string) $_POST['ib_return'])) : '';
        $redirect = $return
            ? wp_validate_redirect($return, IB_UI::url('dashboard'))
            : (wp_get_raw_referer() ?: IB_UI::url('dashboard'));
        // Each form carries a nonce minted for its own action, so a nonce lifted from one form
        // cannot be replayed against a different action.
        $action = is_scalar($_POST['ib_action']) ? sanitize_key(wp_unslash((string) $_POST['ib_action'])) : '';
        $nonce = isset($_POST['ib_nonce']) && is_scalar($_POST['ib_nonce']) ? sanitize_text_field(wp_unslash((string) $_POST['ib_nonce'])) : '';
        if ($action === '' || $nonce === '' || !wp_verify_nonce($nonce, 'ib_action_' . $action)) {
            self::log_nonce_failure($action);
            IB_UI::flash('error', 'Your session expired. Please try again.');
            wp_safe_redirect($redirect);
            exit;
        }

        $p = IB_Player::current();
        global $wpdb;
        // The whole action is one transaction: a refusal part-way through (or a database error)
        // rolls back every write the action had already made, so nothing is left half done.
        // Refusals that are themselves the outcome (a customs fine, a spent haggle attempt, a
        // counted wrong team password) are thrown with commit set and are kept.
        $wpdb->query('START TRANSACTION');
        try {
            if (!$p && $action !== 'register') throw new IB_Game_Exception('Create a pilot first.');
            list($messages, $goto) = self::dispatch($action, $p);
            $wpdb->query('COMMIT');
            foreach ((array) $messages as $m) {
                if (is_array($m)) IB_UI::flash($m[0], $m[1]); else IB_UI::flash('success', $m);
            }
            if ($goto) $redirect = IB_UI::url($goto);
        } catch (IB_Game_Exception $e) {
            if ($e->commit) {
                $wpdb->query('COMMIT');
            } else {
                $wpdb->query('ROLLBACK');
            }
            IB_UI::flash($e->type, $e->getMessage());
        } catch (Throwable $e) {
            // Anything unexpected: undo the action, keep the details out of the page, and log them.
            $wpdb->query('ROLLBACK');
            error_log('Imperial Barons Online: action "' . $action . '" failed with ' . get_class($e) . ': ' . $e->getMessage()
                . ' in ' . $e->getFile() . ':' . $e->getLine());
            IB_UI::flash('error', 'Something went wrong and nothing was changed. Please try again.');
        }
        wp_safe_redirect($redirect);
        exit;
    }

    /**
     * Records a failed nonce in the admin log, at most once every ten minutes per user, so a
     * stream of forged or replayed requests is visible without letting anyone flood the log.
     */
    private static function log_nonce_failure($action) {
        $user = get_current_user_id();
        $key = 'ib_nonce_fail_' . $user;
        if (get_transient($key)) return;
        set_transient($key, 1, 10 * MINUTE_IN_SECONDS);
        IB_Log::admin('security', sprintf('Rejected a game action with a missing or invalid nonce (user #%d, action "%s").',
            $user, substr((string) $action, 0, 40)));
    }

    /**
     * A posted field as a string. Anything that is not a scalar (an array posted where a string
     * is expected, say) is discarded rather than passed on, so the sanitisers below always get
     * the type they expect.
     */
    private static function field($name, $default = '') {
        if (!isset($_POST[$name]) || !is_scalar($_POST[$name])) return $default;
        return wp_unslash((string) $_POST[$name]);
    }

    /**
     * The largest number a posted field may carry. Well above anything the game can legitimately
     * ask for, and far enough below PHP_INT_MAX that multiplying two of them stays exact instead
     * of turning into a float. Posting 99999999999999999999 casts to PHP_INT_MAX, which then
     * overflows the moment it meets ceil() or a multiplication, and an overflowed value can come
     * back as zero or negative - which is how a cost becomes free. Nothing is allowed that close
     * to the edge.
     */
    const MAX_INPUT = 1000000000000000;   // 1e15

    private static function int($name) {
        $value = (int) self::field($name, 0);
        return max(-self::MAX_INPUT, min(self::MAX_INPUT, $value));
    }

    private static function text($name) {
        return sanitize_text_field(self::field($name));
    }

    /** @return array [messages, page key to redirect to or null for "back"] */
    private static function dispatch($action, $p) {
        switch ($action) {
            case 'register':
                IB_Player::create(get_current_user_id(), self::text('alias'), self::text('ship_name'));
                return [['Your pilot is registered. Welcome aboard!'], 'sector'];

            // Navigation
            case 'move':
                $events = IB_Player::move($p, self::int('to'));
                return [$events ?: [sprintf('Warped to sector %d.', $p->sector_id)], 'sector'];
            case 'autopilot':
                return [IB_Player::autopilot($p, self::int('target')), 'sector'];
            case 'fly':
                // Plot, fly and then dock or land in one go: the whole "where next" loop as a
                // single click, whether next is a port or one of your own worlds.
                return IB_Player::fly($p, self::int('target'), self::int('dock') === 1, self::int('planet'));
            case 'launch_drone':
                return [[IB_Discovery::launch_drone($p)], null];

            // Ports
            case 'dock':
                $port = IB_Ports::dock($p);
                return [[IB_Ports::docked_message($p, $port)], 'port'];
            case 'undock':
                IB_Player::update($p, ['docked_port_id' => 0]);
                return [['You undock and return to open space.'], 'sector'];
            case 'trade':
                return [[IB_Ports::trade($p, sanitize_key(self::field('commodity')), self::int('qty'), self::int('offer'))], null];
            case 'buy_hardware':
                return [[IB_Ports::buy_hardware($p, sanitize_key(self::field('item')), self::int('qty'))], null];
            case 'buy_ship':
                return [[IB_Ports::buy_ship($p, sanitize_key(self::field('ship_type')))], null];
            case 'buy_chart':
                return [[IB_Discovery::buy_nebula_chart($p, self::text('nebula'))], null];

            // Planets
            case 'land':
                $planet = IB_Planets::land($p, self::int('planet_id'));
                return [[sprintf('You land on %s.', $planet->planet_name)], 'planet'];
            case 'leave_planet':
                IB_Planets::leave($p);
                return [['You lift off into orbit.'], 'sector'];
            case 'claim_planet':
                return [[IB_Planets::claim($p)], null];
            case 'planet_transfer':
                return [[IB_Planets::transfer($p, sanitize_key(self::field('what')), sanitize_key(self::field('dir')), self::int('qty'))], null];
            case 'build_bastion':
                return [[IB_Planets::build_bastion($p)], null];
            case 'vault_draw':
                return [[IB_Planets::draw($p, self::int('planet_id'), self::int('amount'))], null];
            case 'sell_now':
                return [[IB_Planets::sell_now($p, self::int('planet_id'))], null];
            case 'set_factors':
                return [[IB_Planets::set_factors($p, sanitize_key(self::field('what')), self::int('on') === 1, self::int('planet_id'))], null];
            case 'vending_fund':
                return [[IB_Planets::vending_contribute($p, self::int('amount'), self::int('planet_id'))], null];
            case 'vault':
                return [[IB_Planets::vault($p, sanitize_key(self::field('dir')), self::int('amount'))], null];
            case 'rename_planet':
                return [[IB_Planets::rename($p, self::text('name'))], null];
            case 'buy_colonists':
                return [[IB_Planets::buy_colonists($p, self::int('qty'))], null];
            case 'launch_worldseed':
                return [[IB_Planets::launch_worldseed($p, self::text('name'))], 'planet'];

            // Combat
            case 'attack_player':
                return [[['warning', IB_Combat::attack_player($p, self::int('target_id'), self::int('fighters'))]], 'sector'];
            case 'attack_fleet':
                return [[['warning', IB_Combat::attack_fleet($p, self::int('fleet_id'), self::int('fighters'))]], 'sector'];
            case 'attack_planet':
                return [[['warning', IB_Combat::attack_planet($p, self::int('planet_id'), self::int('fighters'))]], null];
            case 'deploy':
                return [[IB_Combat::deploy($p, self::int('qty'), sanitize_key(self::field('mode')))], 'sector'];
            case 'recall':
                return [[IB_Combat::recall($p, self::int('fleet_id'), self::int('qty'))], 'sector'];

            // Ship
            case 'rename_ship':
                return [[IB_Player::rename_ship($p, self::text('name'))], null];
            case 'jettison':
                return [[IB_Player::jettison($p, sanitize_key(self::field('commodity')), self::int('qty'))], null];

            // Teams
            case 'team_create':
                return [[IB_Teams::create($p, self::text('team_name'), (string) self::field('password'))], null];
            case 'team_join':
                return [[IB_Teams::join($p, self::int('team_id'), (string) self::field('password'))], null];
            case 'team_leave':
                return [[IB_Teams::leave($p)], null];
            case 'team_kick':
                return [[IB_Teams::kick($p, self::int('member_id'))], null];
            case 'team_captain':
                return [[IB_Teams::make_captain($p, self::int('member_id'))], null];
            case 'team_disband':
                return [[IB_Teams::disband($p)], null];
            case 'team_accept':
                return [[IB_Teams::accept($p, self::int('member_id'))], null];
            case 'team_decline':
                return [[IB_Teams::decline($p, self::int('member_id'))], null];
            case 'team_cancel_request':
                return [[IB_Teams::cancel_request($p)], null];
            case 'team_password':
                return [[IB_Teams::change_password($p, (string) self::field('password'))], null];
            case 'team_post':
                return [[IB_Teams::post($p, self::field('message'))], null];

            // Messages
            case 'send_message':
                return [[IB_Messages::send($p, self::int('recipient_id'), self::text('subject'), self::field('message'))], null];
            case 'delete_message':
                return [[IB_Messages::delete($p, self::int('message_id'))], null];
            case 'delete_read':
                return [[IB_Messages::delete_read($p)], null];
        }
        throw new IB_Game_Exception('Unknown command.');
    }
}
