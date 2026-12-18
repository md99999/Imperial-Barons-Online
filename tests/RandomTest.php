<?php
/**
 * Plugin Check findings WordPress.WP.AlternativeFunctions.rand_mt_rand and rand_seeding_mt_srand:
 * play now draws from wp_rand() (the CSPRNG); only a seeded Universe Forge run uses the
 * Mersenne Twister, so the same seed still forges the same universe.
 */
final class RandomTest extends IB_Test_Case {

    protected function tearDown(): void {
        if (IB_Random::is_seeded()) IB_Random::unseed();
    }

    public function test_play_uses_wp_rand() {
        $before = $GLOBALS['ib_test_wp_rand_calls'];
        for ($i = 0; $i < 50; $i++) {
            $n = IB_Random::int(3, 9);
            $this->assertGreaterThanOrEqual(3, $n);
            $this->assertLessThanOrEqual(9, $n);
        }
        $this->assertSame($before + 50, $GLOBALS['ib_test_wp_rand_calls']);
    }

    public function test_a_seeded_run_is_reproducible_and_skips_wp_rand() {
        IB_Random::seed(12345);
        $a = [];
        for ($i = 0; $i < 20; $i++) $a[] = IB_Random::int(1, 1000000);
        IB_Random::unseed();
        IB_Random::seed(12345);
        $before = $GLOBALS['ib_test_wp_rand_calls'];
        $b = [];
        for ($i = 0; $i < 20; $i++) $b[] = IB_Random::int(1, 1000000);
        $calls = $GLOBALS['ib_test_wp_rand_calls'] - $before;
        IB_Random::unseed();
        $this->assertSame($a, $b);
        $this->assertSame(0, $calls, 'a seeded run must not touch wp_rand()');
    }

    public function test_unseed_returns_to_the_csprng() {
        IB_Random::seed(1);
        IB_Random::unseed();
        $this->assertFalse(IB_Random::is_seeded());
        $before = $GLOBALS['ib_test_wp_rand_calls'];
        IB_Random::int(1, 2);
        $this->assertSame($before + 1, $GLOBALS['ib_test_wp_rand_calls']);
    }

    public function test_chance_honours_its_bounds() {
        for ($i = 0; $i < 50; $i++) {
            $this->assertFalse(IB_Random::chance(0));
            $this->assertTrue(IB_Random::chance(1));
        }
        $this->assertFalse(IB_Random::chance(-5));
        $this->assertTrue(IB_Random::chance(7));
    }

    public function test_inverted_range_is_refused() {
        $this->expectException(InvalidArgumentException::class);
        IB_Random::int(5, 1);
    }

    /** Static check: nothing outside IB_Random calls the predictable generators. */
    public function test_no_mersenne_twister_outside_ib_random() {
        $bad = [];
        foreach (self::shipped_php_files() as $rel) {
            $toks = token_get_all(file_get_contents(self::root() . '/' . $rel));
            $class = null;
            foreach ($toks as $k => $t) {
                if (is_array($t) && $t[0] === T_CLASS) {
                    for ($m = $k + 1; is_array($toks[$m]) && $toks[$m][0] !== T_STRING; $m++);
                    $class = $toks[$m][1] ?? null;
                }
                if (is_array($t) && $t[0] === T_STRING && in_array(strtolower($t[1]), ['mt_rand', 'mt_srand', 'rand', 'srand', 'mt_getrandmax', 'lcg_value'], true)
                    && $class !== 'IB_Random') {
                    $prev = $toks[$k - 1];
                    if (is_array($prev) && in_array($prev[0], [T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], true)) continue;
                    $bad[] = $rel . ':' . $t[2] . ' ' . $t[1];
                }
            }
        }
        $this->assertSame([], $bad);
    }

    /** The strongbox's hiding place is secret, so it must be chosen after the seeded run ends. */
    public function test_strongbox_is_hidden_outside_the_seeded_run() {
        $src = file_get_contents(self::root() . '/includes/services/class-universe-forge.php');
        $finally = strpos($src, 'IB_Random::unseed();');
        $strongbox = strpos($src, 'IB_Ports::seed_strongbox();');
        $this->assertNotFalse($finally);
        $this->assertNotFalse($strongbox);
        $this->assertGreaterThan($finally, $strongbox);
        $this->assertSame(1, substr_count($src, 'IB_Ports::seed_strongbox();'));
    }
}
