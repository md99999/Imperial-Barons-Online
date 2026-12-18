<?php
if (!defined('ABSPATH')) exit;

/**
 * Private sub-space messages between pilots, plus system notices (sender 0).
 */
class IB_Messages {
    /** Longest message body and subject, in characters; the form's limits, enforced here too. */
    const MAX_TEXT = 5000;
    const MAX_SUBJECT = 120;

    /** Messages and team posts a pilot may send per window. */
    const RATE_LIMIT = 20;
    const RATE_WINDOW = 10 * MINUTE_IN_SECONDS;

    /** Counts one message against the pilot's allowance, or refuses it. */
    public static function rate_limit($p) {
        if (!IB_DB::rate_limit('players', $p->id, 'msg_count', 'msg_window', self::RATE_LIMIT, self::RATE_WINDOW)) {
            throw new IB_Game_Exception(esc_html(sprintf('Sub-space relays are busy: you can send %d messages every %d minutes. Try again shortly.',
                self::RATE_LIMIT, self::RATE_WINDOW / MINUTE_IN_SECONDS)));
        }
    }

    public static function send($p, $recipient_id, $subject, $text) {
        global $wpdb;
        $recipient = IB_Player::get($recipient_id);
        if (!$recipient) throw new IB_Game_Exception('Choose a pilot to send to.');
        if ((int) $recipient->id === (int) $p->id) throw new IB_Game_Exception('Talking to yourself again?');
        $subject = IB_Names::clean($subject);
        $text = trim(sanitize_textarea_field($text));
        if ($text === '') throw new IB_Game_Exception('Write a message first.');
        if (IB_Names::length($subject) > self::MAX_SUBJECT) throw new IB_Game_Exception(esc_html(sprintf('Subjects can be up to %d characters.', self::MAX_SUBJECT)));
        if (mb_strlen($text, 'UTF-8') > self::MAX_TEXT) throw new IB_Game_Exception(esc_html(sprintf('Messages can be up to %s characters.', IB_Game::fmt(self::MAX_TEXT))));
        self::rate_limit($p);
        IB_DB::check($wpdb->insert(IB_DB::t('messages'), [
            'sender_player_id' => $p->id, 'recipient_player_id' => $recipient->id, 'team_id' => 0,
            'subject' => $subject !== '' ? $subject : '(no subject)',
            'message_text' => $text, 'created_at' => current_time('mysql'),
        ]), 'message send');
        return sprintf('Message transmitted to %s.', $recipient->alias_name);
    }

    public static function system($recipient_id, $subject, $text) {
        global $wpdb;
        $wpdb->insert(IB_DB::t('messages'), [
            'sender_player_id' => 0, 'recipient_player_id' => $recipient_id, 'team_id' => 0,
            'subject' => IB_Names::cut($subject, self::MAX_SUBJECT), 'message_text' => $text, 'created_at' => current_time('mysql'),
        ]);
    }

    public static function inbox($player_id, $limit = 100) {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM %i WHERE recipient_player_id = %d ORDER BY id DESC LIMIT %d', IB_DB::t('messages'), $player_id, $limit
        ));
    }

    public static function unread_count($player_id) {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM %i WHERE recipient_player_id = %d AND is_read = 0', IB_DB::t('messages'), $player_id
        ));
    }

    public static function mark_all_read($player_id) {
        global $wpdb;
        $wpdb->update(IB_DB::t('messages'), ['is_read' => 1], ['recipient_player_id' => $player_id, 'is_read' => 0]);
    }

    public static function delete($p, $message_id) {
        global $wpdb;
        $wpdb->delete(IB_DB::t('messages'), ['id' => (int) $message_id, 'recipient_player_id' => $p->id]);
        return 'Message deleted.';
    }

    public static function delete_read($p) {
        global $wpdb;
        $wpdb->delete(IB_DB::t('messages'), ['recipient_player_id' => $p->id, 'is_read' => 1]);
        return 'All read messages deleted.';
    }

    public static function sender_label($msg) {
        return (int) $msg->sender_player_id ? IB_Player::name($msg->sender_player_id) : 'The Imperial Chancery';
    }

    public static function news($limit = 15) {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare('SELECT * FROM %i ORDER BY id DESC LIMIT %d', IB_DB::t('news'), $limit));
    }
}
