<?php
/** @var object $p */
if (!defined('ABSPATH')) exit;
$port = IB_Ports::in_sector($p->sector_id);
?>
<?php if (!$port) : ?>
    <div class="ib-panel">
        <h2>No port</h2>
        <p>There is no port in sector <?php echo (int) $p->sector_id; ?>. Pick one below and fly straight to it.</p>
    </div>
    <?php include IB_PATH . 'includes/frontend/views/_next-run.php'; ?>
    <?php $ib_panel_page = 'port'; include IB_PATH . 'includes/frontend/views/_computer-panel.php'; ?>
    <?php include IB_PATH . 'includes/frontend/views/_where-to-buy.php'; ?>
<?php return; endif;

$docked = (int) $p->docked_port_id === (int) $port->id;
$class = (int) $port->port_class;
$den = IB_Ports::is_smuggler($port);
?>
<div class="ib-panel">
    <h2><?php echo esc_html($port->port_name); ?> <?php echo wp_kses(IB_UI::pattern($port), IB_Kses::allowed()); ?></h2>
    <?php if ($class === IB_Ports::ARMORY) : ?>
        <p>The Aurelian Armory: holds, fighters, shields, survey drones and charts, and the Crown's recruiting office for colonists.</p>
    <?php elseif ($class === IB_Ports::SHIPYARD) : ?>
        <p>The Imperial Drydock: shipwrights, hardware and Worldseeds.</p>
    <?php elseif ($den) :
        $visits = IB_Ports::recent_visits($p, $port); ?>
        <p class="ib-warn"><strong>Smugglers' den.</strong> A class <?php echo esc_html($class); ?> (<?php echo esc_html(IB_Ports::class_code($class)); ?>) port
            gone bad. What it sells can be stolen off the docks for <?php echo esc_html(IB_Ports::smuggler_discount()); ?>% under market, no haggling,
            up to <?php echo esc_html(IB_Game::fmt(IB_Ports::smuggler_haul($p))); ?> units a visit.<?php
            $den_buys = array_filter(IB_Ports::goods($port), function ($k) use ($port) { return IB_Ports::mode($port, $k) === 'buying'; });
            if ($den_buys) echo ' What it buys, it buys at the usual prices.'; ?></p>
        <?php if (!$docked) : ?>
            <p class="ib-small">Imperial customs watches the dens: docking here carries a
                <strong><?php echo esc_html(IB_Ports::catch_chance($visits)); ?>%</strong> chance of being caught, fined
                <?php echo (int) IB_Settings::get('smuggler_fine_percent'); ?>% of the credits you carry and turned away.
                The odds rise the more often you come back in a day (<?php echo (int) $visits; ?> docking<?php echo $visits === 1 ? '' : 's'; ?> here in the last 24 hours).</p>
        <?php endif; ?>
    <?php else : ?>
        <p>Commerce report for a class <?php echo esc_html($class); ?> (<?php echo esc_html(IB_Ports::class_code($class)); ?>) port.</p>
    <?php endif; ?>

    <?php if (!$docked) : ?>
        <p><?php echo wp_kses(IB_UI::button('dock', ($den ? 'Slip in and dock' : 'Dock') . ' (' . (int) IB_Settings::get('dock_turn_cost') . ' turn)'), IB_Kses::allowed()); ?></p>
    <?php elseif ($den) : ?>
        <p class="ib-good">Docked, and customs never saw you. You can carry off <?php echo esc_html(IB_Game::fmt(max(0, (int) $p->smuggle_left))); ?> more units this visit.
            <?php echo wp_kses(IB_UI::button('undock', 'Undock', [], 'ib-btn-alt'), IB_Kses::allowed()); ?></p>
    <?php else : ?>
        <p class="ib-good">Docked. Trading is free while you stay docked. <?php echo wp_kses(IB_UI::button('undock', 'Undock', [], 'ib-btn-alt'), IB_Kses::allowed()); ?></p>
    <?php endif; ?>
</div>

<?php if (IB_Ports::is_trading_port($port)) : ?>
<div class="ib-panel">
    <h3>Trading</h3>
    <div class="ib-table-wrap">
    <table class="ib-table ib-trade">
        <thead><tr><th>Commodity</th><th>Status</th><th>Units</th><th>Price/unit</th><th>In holds</th><?php if ($docked) : ?><th>Trade</th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach (IB_Ports::goods($port) as $key) :
            $c = IB_Game::COMMODITIES[$key];
            $special = IB_Game::is_specialist($key);
            $mode = IB_Ports::mode($port, $key);
            $qty = IB_Ports::qty($port, $key);
            $max = IB_Ports::max($port, $key);
            $price = IB_Ports::price($port, $key);
            $pct = $max ? round(100 * $qty / $max) : 0;
            $steal = $den && $mode === 'selling';
            if ($mode === 'selling') {
                $suggest = max(0, min($qty, IB_Player::holds_free($p), (int) floor($p->credits / max(1, $price))));
                if ($steal) $suggest = min($suggest, max(0, (int) $p->smuggle_left));
            } else {
                $suggest = max(0, min($qty, (int) $p->$key));
            }
            $counter = IB_Ports::counter_offer($p, $port, $key);
            ?>
            <tr>
                <td><?php echo esc_html($c['label']); ?><?php if ($special) : ?> <span class="ib-special" title="Specialist good: scarce, valuable and volatile">&#9670;</span><?php endif; ?></td>
                <td class="<?php echo $mode === 'selling' ? 'ib-sell' : 'ib-buy'; ?>"><?php echo $steal ? 'For the taking' : ($mode === 'selling' ? 'Selling' : 'Buying'); ?></td>
                <td><?php echo esc_html(IB_Game::fmt($qty)); ?> <span class="ib-dim">(<?php echo esc_html($pct); ?>%)</span></td>
                <td><?php echo esc_html(IB_Game::fmt($price)); ?><?php if ($steal) : ?> <span class="ib-dim ib-small" title="Market price at an honest port with this stock">(market <?php echo esc_html(IB_Game::fmt(IB_Ports::market_price($port, $key))); ?>)</span><?php endif; ?></td>
                <td><?php echo (int) $p->$key; ?></td>
                <?php if ($docked) : ?>
                <td>
                    <?php if ($suggest > 0) : ?>
                        <?php echo wp_kses(IB_UI::form_open('trade', 'ib-inline ib-trade-form'), IB_Kses::allowed()); ?>
                            <input type="hidden" name="commodity" value="<?php echo esc_attr($key); ?>">
                            <label class="ib-small">Qty <input type="number" name="qty" min="1" max="<?php echo esc_html($suggest); ?>" value="<?php echo esc_html($suggest); ?>" class="ib-num"></label>
                            <?php if (!$steal) : ?>
                            <label class="ib-small">Offer <input type="number" name="offer" min="1" value="<?php echo (int) ($counter ?: $price); ?>" class="ib-num" title="Price per unit. Haggle for a better deal."></label>
                            <?php endif; ?>
                            <button type="submit" class="ib-btn"><?php echo $steal ? 'Steal' : ($mode === 'selling' ? 'Buy' : 'Sell'); ?></button>
                        </form>
                    <?php else : ?>
                        <span class="ib-dim ib-small"><?php echo $steal && (int) $p->smuggle_left <= 0 ? 'Haul taken; undock and come back' : ($mode === 'selling' ? 'No room, credits or stock' : 'Nothing to sell'); ?></span>
                    <?php endif; ?>
                </td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <p class="ib-small ib-dim"><span class="ib-special">&#9670;</span> marks a specialist good: scarce and valuable, stocked in small
        quantities and swinging further in price than the staples. Only some ports deal in one, more often out on the frontier.<br>
        <?php if ($den) : ?>Nobody haggles over stolen goods; what the den buys can still be haggled.<?php else : ?>Tip: enter a lower offer when buying or a higher one when selling to haggle.<?php endif; ?>
        You have <?php echo esc_html(IB_Player::holds_free($p)); ?> empty holds and <?php echo esc_html(IB_Game::fmt($p->credits)); ?> credits.</p>
</div>
<?php endif; ?>

<?php if ($class === IB_Ports::ARMORY) :
    $free_holds = IB_Player::holds_free($p);
    $berths = IB_Player::colonist_room($p);
    $colonist_price = (int) IB_Settings::get('price_colonist'); ?>
<div class="ib-panel">
    <h3>Colonist recruiting office</h3>
    <p class="ib-small">Settlers bound for the frontier: <?php echo esc_html(IB_Game::fmt($colonist_price)); ?> credits each, travelling
        <?php echo (int) IB_Player::colonists_per_hold(); ?> to a cargo hold.
        Carry them to a planet you own and they will produce goods and fighters every hour. You can also recruit them
        on Aurelia Prime itself, the Crown World in this sector.</p>
    <?php if (!$docked) : ?>
        <p class="ib-dim ib-small">Dock to recruit colonists.</p>
    <?php elseif ($berths < 1) : ?>
        <p class="ib-dim ib-small">Your holds are full.</p>
    <?php else : ?>
        <?php echo wp_kses(IB_UI::form_open('buy_colonists', 'ib-inline'), IB_Kses::allowed()); ?>
            <input type="number" name="qty" min="1" max="<?php echo (int) $berths; ?>" value="<?php echo (int) $berths; ?>" class="ib-num" aria-label="Colonists">
            <button type="submit" class="ib-btn">Take colonists aboard</button>
        </form>
        <p class="ib-dim ib-small">You have <?php echo esc_html($free_holds); ?> empty holds, berths for
            <?php echo esc_html(IB_Game::fmt($berths)); ?> more settlers, and carry <?php echo esc_html(IB_Game::fmt($p->colonists)); ?> colonists.</p>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if (in_array($class, [IB_Ports::ARMORY, IB_Ports::SHIPYARD], true)) : ?>
<div class="ib-panel">
    <h3>Hardware</h3>
    <table class="ib-table">
        <thead><tr><th>Item</th><th>Price</th><th>You can add</th><?php if ($docked) : ?><th>Buy</th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach (IB_Ports::hardware_catalog($p, $port) as $item => $row) :
            list($label, $unit, $max) = $row;
            $price_label = $item === 'holds' ? IB_Game::fmt(IB_Ports::hold_cost($p->cargo_holds, 1)) . ' (rising)' : IB_Game::fmt($unit); ?>
            <tr>
                <td><?php echo esc_html($label); ?></td>
                <td><?php echo esc_html($price_label); ?></td>
                <td><?php echo esc_html(IB_Game::fmt($max)); ?></td>
                <?php if ($docked) : ?>
                <td>
                    <?php if ($max > 0) : ?>
                        <?php echo wp_kses(IB_UI::form_open('buy_hardware', 'ib-inline'), IB_Kses::allowed()); ?>
                            <input type="hidden" name="item" value="<?php echo esc_attr($item); ?>">
                            <input type="number" name="qty" min="1" max="<?php echo (int) $max; ?>" value="1" class="ib-num" aria-label="Quantity">
                            <button type="submit" class="ib-btn">Buy</button>
                        </form>
                    <?php else : ?><span class="ib-dim ib-small">At capacity</span><?php endif; ?>
                </td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<?php if (in_array($class, [IB_Ports::ARMORY, IB_Ports::SHIPYARD], true)) :
    $nebulae = IB_Discovery::nebulae($p); ?>
<div class="ib-panel">
    <h3>Chancery cartographers</h3>
    <p class="ib-small">A nebula chart adds every sector of one nebula to your map: its ports, planets and warp lanes,
        for <?php echo esc_html(IB_Game::fmt(IB_Settings::get('price_nebula_chart'))); ?> credits. Survey drones, sold above, chart everything within
        <?php echo esc_html(IB_Discovery::DRONE_RADIUS); ?> warps of wherever you launch them.</p>
    <?php if ($docked && $nebulae) : ?>
        <?php echo wp_kses(IB_UI::form_open('buy_chart', 'ib-inline'), IB_Kses::allowed()); ?>
            <select name="nebula" aria-label="Nebula">
                <?php foreach ($nebulae as $name => $n) : ?>
                    <option value="<?php echo esc_attr($name); ?>"<?php disabled($n[1] >= $n[0]); ?>>
                        <?php echo esc_html(sprintf('%s (%d of %d charted)', $name, $n[1], $n[0])); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="ib-btn">Buy chart</button>
        </form>
    <?php elseif (!$docked) : ?>
        <p class="ib-dim ib-small">Dock to buy charts.</p>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($class === IB_Ports::SHIPYARD) :
    $tradein = IB_Ports::trade_in_value($p); ?>
<div class="ib-panel">
    <h3>Shipyard</h3>
    <p class="ib-small">Trade-in value of your <?php echo esc_html(IB_Player::ship($p)['name']); ?>: <?php echo esc_html(IB_Game::fmt($tradein)); ?> credits.
        Cargo that doesn't fit in the new ship is lost.</p>
    <div class="ib-table-wrap">
    <table class="ib-table">
        <thead><tr><th>Ship</th><th>Holds</th><th>Fighters</th><th>Shields</th><th>Off/Def</th><th>Price</th><th>You pay</th><?php if ($docked) : ?><th></th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach (IB_Ships::all() as $type => $s) : ?>
            <tr<?php echo $type === $p->ship_type ? ' class="ib-current"' : ''; ?>>
                <td><strong><?php echo esc_html($s['name']); ?></strong><br><span class="ib-small ib-dim"><?php echo esc_html($s['desc']); ?></span></td>
                <td><?php echo (int) $s['base_holds']; ?>/<?php echo (int) $s['max_holds']; ?></td>
                <td><?php echo esc_html(IB_Game::fmt($s['max_fighters'])); ?></td>
                <td><?php echo esc_html(IB_Game::fmt($s['max_shields'])); ?></td>
                <td><?php echo esc_html($s['off'] . ' / ' . $s['def']); ?></td>
                <td><?php echo esc_html(IB_Game::fmt($s['price'])); ?></td>
                <td><?php echo $type === $p->ship_type ? '-' : esc_html(IB_Game::fmt(max(0, $s['price'] - $tradein))); ?></td>
                <?php if ($docked) : ?>
                <td><?php echo $type === $p->ship_type ? '<span class="ib-dim">Current</span>'
                        : wp_kses(IB_UI::button('buy_ship', 'Buy', ['ship_type' => $type], '', 'Trade in your ship for a ' . $s['name'] . '?'), IB_Kses::allowed()); ?></td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php endif; ?>

<?php
/* The loop a trader actually repeats - sell, choose the next port, fly, dock - lives here, so it
   no longer means a trip to the Computer page and back between every run. */
include IB_PATH . 'includes/frontend/views/_next-run.php';
$ib_panel_page = 'port';
include IB_PATH . 'includes/frontend/views/_computer-panel.php';
include IB_PATH . 'includes/frontend/views/_where-to-buy.php';
