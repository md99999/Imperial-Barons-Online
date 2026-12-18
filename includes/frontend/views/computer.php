<?php
/** @var object $p */
if (!defined('ABSPATH')) exit;
global $wpdb;
$here = (int) $p->sector_id;
$find = isset($_GET['find']) && is_string($_GET['find']) ? sanitize_key(wp_unslash($_GET['find'])) : '';
$want = isset($_GET['want']) && $_GET['want'] === 'sell' ? 'sell' : 'buy';
// Ports are known in every charted sector (visited, swept by sensors, or surveyed).
$explored = array_flip(IB_Player::charted_ids($p->id));
$visited = array_flip(IB_Player::visited_ids($p->id));
$dist = IB_Pathfinder::distances(null, $here);
$move_cost = (int) IB_Settings::get('move_turn_cost');

// Ports in explored sectors, nearest first.
$known_ports = [];
foreach ($wpdb->get_results($wpdb->prepare('SELECT * FROM %i', IB_DB::t('ports'))) as $port) {
    if (isset($explored[(int) $port->sector_id]) && isset($dist[(int) $port->sector_id])) {
        $port->distance = $dist[(int) $port->sector_id];
        $known_ports[] = $port;
    }
}
usort($known_ports, function ($a, $b) { return $a->distance <=> $b->distance; });
?>
<?php $ib_panel_page = 'computer'; include IB_PATH . 'includes/frontend/views/_plot-course.php'; ?>

<div class="ib-panel">
    <h3>Port finder</h3>
    <?php echo wp_kses(IB_UI::get_form_open('computer'), IB_Kses::allowed()); ?>
        <label>Where can I
            <select name="want">
                <option value="buy" <?php selected($want, 'buy'); ?>>buy</option>
                <option value="sell" <?php selected($want, 'sell'); ?>>sell</option>
            </select>
        </label>
        <select name="find" aria-label="Commodity">
            <?php foreach (IB_Game::COMMODITIES as $key => $c) : ?>
                <option value="<?php echo esc_attr($key); ?>" <?php selected($find, $key); ?>><?php echo esc_html($c['label']); ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="ib-btn">Search</button>
    </form>
    <?php if (isset(IB_Game::COMMODITIES[$find])) :
        $matches = IB_Ports::search($p, $find, $want, 10); ?>
        <?php if (!$matches) : ?>
            <p class="ib-dim">No charted port matches. Explore further, or buy a survey drone or nebula chart.</p>
        <?php else : ?>
            <div class="ib-table-wrap">
            <table class="ib-table">
                <thead><tr><th>Sector</th><th>Port</th><th>Class</th><th>Units</th><th>Price</th><th>Warps</th><th>Turns</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($matches as $m) : $port = $m['port']; ?>
                    <tr<?php echo $m['reachable'] ? '' : ' class="ib-dim"'; ?>>
                        <td><?php echo wp_kses(IB_UI::fly_to($p, $port->sector_id, $m['turns'], null, true), IB_Kses::allowed()); ?></td>
                        <td><?php echo esc_html($port->port_name); ?></td>
                        <td><?php echo wp_kses(IB_UI::pattern($port), IB_Kses::allowed()); ?></td>
                        <td><?php echo esc_html(IB_Game::fmt($m['units'])); ?></td>
                        <td><?php echo esc_html(IB_Game::fmt($m['price'])); ?></td>
                        <td><?php echo (int) $m['hops']; ?></td>
                        <td><?php echo (int) $m['turns']; ?></td>
                        <td>
                            <a href="<?php echo esc_url(IB_UI::url('computer', ['target' => $port->sector_id])); ?>">Plot</a>
                            <?php if ($m['reachable']) {
                                echo ' ' . wp_kses(IB_UI::button('fly', 'Fly & dock', ['target' => (int) $port->sector_id, 'dock' => 1], 'ib-btn-small'), IB_Kses::allowed());
                            } ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <p class="ib-small ib-dim"><strong>Plot</strong> shows the course first; <strong>Fly &amp; dock</strong>
                flies it and docks on arrival. Turns counts the warps plus docking.</p>
        <?php endif; ?>
    <?php endif; ?>
</div>

<div class="ib-panel">
    <h3>Known ports <span class="ib-dim ib-small">(<?php echo count($known_ports); ?> in charted space)</span></h3>
    <?php if (!$known_ports) : ?>
        <p class="ib-dim">You haven't found any ports yet.</p>
    <?php else : ?>
        <div class="ib-table-wrap">
        <table class="ib-table">
            <thead><tr><th>Sector</th><th>Port</th><th>Class</th><th>Ore</th><th>Bio</th><th>Mach</th><th>Specialist</th><th>Warps</th></tr></thead>
            <tbody>
            <?php foreach (array_slice($known_ports, 0, 60) as $port) : ?>
                <tr>
                    <td><?php echo wp_kses(IB_UI::fly_to($p, $port->sector_id, (int) $port->distance * $move_cost + (int) IB_Settings::get('dock_turn_cost'), null, true), IB_Kses::allowed()); ?>
                        <a class="ib-small ib-dim" href="<?php echo esc_url(IB_UI::url('computer', ['target' => $port->sector_id])); ?>">plot</a></td>
                    <td><?php echo esc_html($port->port_name); ?></td>
                    <td><?php echo wp_kses(IB_UI::pattern($port), IB_Kses::allowed()); ?></td>
                    <?php foreach (IB_Game::commodities() as $key) : ?>
                        <td><?php echo IB_Ports::is_trading_port($port) ? esc_html(IB_Game::fmt(IB_Ports::price($port, $key))) : '-'; ?></td>
                    <?php endforeach; ?>
                    <td><?php $spec = IB_Ports::specialty($port);
                        if ($spec) {
                            printf('<span class="ib-special">%s</span> %s @ %s', esc_html(IB_Game::label($spec)),
                                IB_Ports::mode($port, $spec) === 'selling' ? 'sells' : 'buys', esc_html(IB_Game::fmt(IB_Ports::price($port, $spec))));
                        } else { echo '<span class="ib-dim">-</span>'; } ?></td>
                    <td><?php echo (int) $port->distance; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <p class="ib-small ib-dim">Prices shown are what the port currently charges or pays per unit.
        A sector number you can reach flies you there and docks; <em>plot</em> shows the course first.
        A <span class="ib-spec-chip ib-sell">&#9670;I</span>, <span class="ib-spec-chip ib-sell">&#9670;M</span> or
        <span class="ib-spec-chip ib-sell">&#9670;L</span> on the class code marks a port dealing in Rare Isotopes,
        Medicine or Luxuries.</p>
    <?php endif; ?>
</div>

<div class="ib-panel">
    <h3>Deployed fighters</h3>
    <?php $deployed = IB_Combat::deployed_by($p->id); ?>
    <?php if (!$deployed) : ?>
        <p class="ib-dim">You have no fighters deployed.</p>
    <?php else : ?>
        <table class="ib-table">
            <thead><tr><th>Sector</th><th>Fighters</th><th>Mode</th></tr></thead>
            <tbody>
            <?php foreach ($deployed as $f) : ?>
                <tr>
                    <td><a href="<?php echo esc_url(IB_UI::url('computer', ['target' => $f->sector_id])); ?>"><?php echo (int) $f->sector_id; ?></a></td>
                    <td><?php echo esc_html(IB_Game::fmt($f->fighter_count)); ?></td>
                    <td><?php echo esc_html($f->fleet_mode); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    <p class="ib-small">Charted sectors: <?php echo esc_html(IB_Game::fmt(count($explored))); ?> (visited <?php echo esc_html(IB_Game::fmt(count($visited))); ?>) of <?php echo esc_html(IB_Game::fmt((int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', IB_DB::t('sectors'))))); ?>.</p>
</div>
