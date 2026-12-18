<?php
/**
 * Plugin Check findings WordPress.DB.PreparedSQL.NotPrepared and
 * PluginCheck.Security.DirectDB.UnescapedDBParameter: every table and column name now reaches
 * the database through $wpdb->prepare() as a %i identifier, and the few statements whose shape
 * depends on the columns involved are built by IB_SQL from validated literal fragments.
 */
final class SqlTest extends IB_Test_Case {

    public function test_ib_sql_binds_identifiers_and_values_through_prepare() {
        $sql = (new IB_SQL())
            ->add('UPDATE %i SET', 'wp_ib_players')
            ->append((new IB_SQL())->add('%i = %i + %d', 'credits', 'credits', 5)->add('%i = %s', 'ship_type', "O'Brien"), ', ')
            ->add('WHERE id = %d', 3);
        $this->assertSame("UPDATE `wp_ib_players` SET `credits` = `credits` + 5, `ship_type` = 'O\\'Brien' WHERE id = 3", $sql->prepare());
    }

    public function test_ib_sql_quotes_a_hostile_identifier_instead_of_running_it() {
        $sql = (new IB_SQL())->add('SELECT %i FROM %i', 'id` FROM wp_users; --', 'wp_ib_players');
        $this->assertSame('SELECT `id`` FROM wp_users; --` FROM `wp_ib_players`', $sql->prepare());
    }

    /** @return array<string, array{string}> */
    public static function forbidden_templates(): array {
        return [
            'single quote'   => ["name = 'x'"],
            'double quote'   => ['name = "x"'],
            'backtick'       => ['`credits` = 1'],
            'semicolon'      => ['id = 1; DROP TABLE wp_users'],
            'line comment'   => ['id = 1 -- '],
            'hash comment'   => ['id = 1 #'],
            'block comment'  => ['id = 1 /* x */'],
            'backslash'      => ['id = \\x'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('forbidden_templates')]
    public function test_ib_sql_refuses_a_template_that_could_carry_a_literal($template) {
        $this->expectException(LogicException::class);
        (new IB_SQL())->add($template);
    }

    public function test_ib_sql_refuses_a_placeholder_count_mismatch() {
        $this->expectException(LogicException::class);
        (new IB_SQL())->add('%i = %d', 'credits');
    }

    public function test_ib_sql_refuses_unknown_glue() {
        $this->expectException(LogicException::class);
        (new IB_SQL())->append(new IB_SQL(), '; ');
    }

    public function test_player_spend_issues_one_guarded_prepared_update() {
        $p = (object) ['id' => 9, 'credits' => 500, 'fighters' => 10, 'experience' => 0];
        IB_Player::spend($p, ['credits' => 100], ['fighters' => 2]);
        $q = end($GLOBALS['wpdb']->queries);
        $this->assertSame(
            'UPDATE `wp_ib_players` SET `credits` = `credits` + -100, `fighters` = `fighters` + 2 WHERE id = 9 AND `credits` >= 100',
            $q
        );
        $this->assertSame(400, $p->credits);
        $this->assertSame(12, $p->fighters);
    }

    public function test_player_spend_refuses_a_column_that_is_not_a_counter() {
        $this->expectException(LogicException::class);
        IB_Player::spend((object) ['id' => 9], ['credits = 0, user_id' => 1]);
    }

    public function test_rate_limit_quotes_its_columns() {
        IB_DB::rate_limit('teams', 4, 'join_attempts', 'join_window', 5, 600);
        $q = end($GLOBALS['wpdb']->queries);
        $this->assertStringStartsWith('UPDATE `wp_ib_teams` SET', $q);
        $this->assertStringContainsString('`join_attempts` = IF(`join_window` IS NULL', $q);
        $this->assertStringNotContainsString('%', $q);
    }

    public function test_rate_limit_refuses_columns_outside_its_list() {
        $this->assertFalse(IB_DB::rate_limit('teams', 4, 'credits', 'join_window', 5, 600));
        $this->assertSame([], $GLOBALS['wpdb']->queries);
    }

    public function test_forge_bulk_insert_binds_every_value() {
        $forge = new IB_Universe_Forge();
        $insert = new ReflectionMethod($forge, 'insert_rows');
        $insert->invoke($forge, 'warps', 'from_sector, to_sector', '%d, %d', [[1, 2], [2, "3); DROP TABLE wp_users; --"]]);
        $this->assertSame('INSERT INTO `wp_ib_warps` (`from_sector`, `to_sector`) VALUES (1, 2),(2, 3)', end($GLOBALS['wpdb']->queries));
    }

    /** @return array<string, array{string, string}> */
    public static function bad_insert_shapes(): array {
        return [
            'column with SQL'       => ['from_sector, to_sector) VALUES (1,1); --', '%d, %d'],
            'unknown placeholder'   => ['from_sector, to_sector', '%d, %i'],
            'literal in placeholder'=> ['from_sector, to_sector', '%d, 1'],
            'count mismatch'        => ['from_sector', '%d, %d'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('bad_insert_shapes')]
    public function test_forge_bulk_insert_refuses_a_bad_shape($columns, $placeholders) {
        $forge = new IB_Universe_Forge();
        $insert = new ReflectionMethod($forge, 'insert_rows');
        $this->expectException(InvalidArgumentException::class);
        $insert->invoke($forge, 'warps', $columns, $placeholders, [[1, 2]]);
    }

    public function test_hostile_count_query_uses_one_placeholder_per_sector() {
        $GLOBALS['wpdb']->results[] = [];
        IB_Combat::hostiles_by_sector((object) ['id' => 1, 'team_id' => 0], [5, 6, '7 OR 1=1']);
        $this->assertSame(
            'SELECT sector_id, SUM(fighter_count) total FROM `wp_ib_fleets` WHERE fighter_count > 0 AND sector_id IN (5,6,7)'
            . ' AND NOT (owner_player_id = 1 OR (owner_player_id > 0 AND 0 > 0 AND team_id = 0)) GROUP BY sector_id',
            end($GLOBALS['wpdb']->queries)
        );
    }
}
