<?php
/** @var object $p */
if (!defined('ABSPATH')) exit;
global $wpdb;
$tabs = ['networth' => 'Net Worth', 'experience' => 'Experience', 'kills' => 'Combat', 'teams' => 'Teams'];
$by = isset($_GET['by']) && is_string($_GET['by']) ? sanitize_key($_GET['by']) : '';
if (!isset($tabs[$by])) $by = 'networth';
?>
<?php if (!IB_Shortcodes::att('compact', false)) { $ib_logo_small = !empty($p); include IB_PATH . 'includes/frontend/views/_logo.php'; } ?>
<div class="ib-panel">
    <h2>Rankings</h2>
    <?php IB_Ports::seed_strongbox(); $ib_fund = IB_Ports::fines_fund(); $ib_hint = IB_Ports::strongbox_hint(); ?>
    <p class="ib-fund">Crown's Fines Fund: <strong class="ib-special"><?php echo esc_html(IB_Game::fmt($ib_fund)); ?> credits</strong><br>
        <span class="ib-dim ib-small">Every customs fine paid at a smugglers' den goes into the Crown's strongbox, and it keeps growing until
        a pilot finds it: the first to warp into its sector takes every credit, and the box is hidden again.<?php if ($ib_hint) : ?>
        Rumour says it lies <strong><?php echo esc_html($ib_hint); ?></strong>.<?php endif; ?></span></p>
    <nav class="ib-tabs" aria-label="Ranking type">
        <?php foreach ($tabs as $key => $label) : ?>
            <a href="<?php echo esc_url(IB_UI::url('rankings', ['by' => $key])); ?>"<?php echo $key === $by ? ' class="ib-active" aria-current="page"' : ''; ?>><?php echo esc_html($label); ?></a>
        <?php endforeach; ?>
    </nav>

<?php if ($by === 'teams') :
    $teams = IB_Teams::all();
    $ib_pilots = IB_Player::all_with_worth();
    foreach ($teams as $t) $t->worth = IB_Teams::net_worth($t->id, $ib_pilots);
    usort($teams, function ($a, $b) { return $b->worth <=> $a->worth; }); ?>
    <?php if (!$teams) : ?><p class="ib-dim">No teams have been formed yet.</p><?php else : ?>
    <table class="ib-table">
        <thead><tr><th>#</th><th>Team</th><th>Members</th><th>Combat medals</th><th>Net worth</th></tr></thead>
        <tbody>
        <?php foreach ($teams as $i => $t) : ?>
            <tr<?php echo (int) $t->id === (int) $p->team_id ? ' class="ib-current"' : ''; ?>>
                <td><?php echo (int) $i + 1; ?></td>
                <td><?php echo esc_html($t->team_name); ?></td>
                <td><?php echo (int) $t->members; ?></td>
                <td><?php echo (int) $t->combat_medals; ?></td>
                <td><?php echo esc_html(IB_Game::fmt($t->worth)); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>

<?php else :
    $players = array_values(IB_Player::all_with_worth(false));
    $sorters = [
        'networth' => function ($a, $b) { return $b->worth <=> $a->worth; },
        'experience' => function ($a, $b) { return $b->experience <=> $a->experience; },
        'kills' => function ($a, $b) { return [$b->kills, $a->deaths] <=> [$a->kills, $b->deaths]; },
    ];
    usort($players, $sorters[$by]);
    $teams = [];
    foreach (IB_Teams::all() as $t) $teams[(int) $t->id] = $t->team_name; ?>
    <div class="ib-table-wrap">
    <table class="ib-table">
        <thead><tr><th>#</th><th>Pilot</th><th>Team</th><th>Ship</th><th>Experience</th><th>Alignment</th><th>Kills</th><th>Net worth</th></tr></thead>
        <tbody>
        <?php foreach (array_slice($players, 0, 100) as $i => $pl) : ?>
            <tr<?php echo (int) $pl->id === (int) $p->id ? ' class="ib-current"' : ''; ?>>
                <td><?php echo (int) $i + 1; ?></td>
                <td><?php echo esc_html(IB_Game::rank_title($pl->experience) . ' ' . $pl->alias_name); ?></td>
                <td><?php echo esc_html($teams[(int) $pl->team_id] ?? ''); ?></td>
                <td><?php echo esc_html(IB_Ships::get($pl->ship_type)['name']); ?></td>
                <td><?php echo esc_html(IB_Game::fmt($pl->experience)); ?></td>
                <td><?php echo esc_html(IB_Game::alignment_label($pl->alignment)); ?></td>
                <td><?php echo (int) $pl->kills; ?></td>
                <td><?php echo esc_html(IB_Game::fmt($pl->worth)); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
<?php endif; ?>
</div>
