<?php
/**
 * Plugin Check findings missing_direct_file_access_protection, hidden_files, no_stable_tag,
 * no_license and missing_readme_header_tested, plus the release packaging they depend on.
 */
final class PackagingTest extends IB_Test_Case {

    /** The same patterns Plugin Check accepts as a direct-access guard. */
    private static function has_guard($src) {
        return (bool) preg_match('/if\s*\(\s*!\s*defined\s*\(\s*[\'"](ABSPATH|WPINC)[\'"]\s*\)\s*\)\s*(exit|die)/i', $src)
            || (bool) preg_match('/defined\s*\(\s*[\'"](ABSPATH|WPINC)[\'"]\s*\)\s*(\|\||or)\s*(exit|die)/i', $src);
    }

    public function test_every_shipped_php_file_refuses_direct_access() {
        $missing = [];
        foreach (self::shipped_php_files() as $rel) {
            if ($rel === 'uninstall.php') continue;   // guarded by WP_UNINSTALL_PLUGIN; Plugin Check has its own rule for it
            $src = file_get_contents(self::root() . '/' . $rel);
            if (preg_match('/^<\?php\s*(\/\/[^\n]*\s*)*$/', trim($src))) continue;   // an empty "silence is golden" index.php
            if (!self::has_guard($src)) $missing[] = $rel;
        }
        $this->assertSame([], $missing);
    }

    public function test_uninstall_only_runs_from_wordpress() {
        $this->assertMatchesRegularExpression("/defined\\s*\\(\\s*'WP_UNINSTALL_PLUGIN'\\s*\\)/", file_get_contents(self::root() . '/uninstall.php'));
    }

    public function test_cli_scripts_refuse_the_web_before_doing_anything() {
        foreach (['maintenance/bootstrap.php', 'maintenance/hourly_maintenance.php', 'maintenance/daily_maintenance.php'] as $rel) {
            $src = file_get_contents(self::root() . '/' . $rel);
            $sapi = strpos($src, "if (PHP_SAPI !== 'cli') exit");
            $this->assertNotFalse($sapi, "$rel must check PHP_SAPI");
            foreach (['require', 'echo', 'IB_Maintenance::'] as $first_use) {
                $at = strpos($src, $first_use);
                if ($at !== false) $this->assertGreaterThan($sapi, $at, "$rel uses $first_use before the CLI check");
            }
        }
    }

    public function test_readme_headers_match_the_plugin() {
        $readme = file_get_contents(self::root() . '/readme.txt');
        $main = file_get_contents(self::root() . '/imperial-barons-online.php');
        preg_match('/^Version:\s*(\S+)/m', $main, $version);
        preg_match('/^Stable tag:\s*(\S+)/m', $readme, $stable);
        $this->assertSame($version[1], $stable[1] ?? null, 'Stable tag must equal the plugin Version');
        $this->assertSame(IB_VERSION, $version[1], 'IB_VERSION must equal the plugin Version');
        foreach (['Requires at least', 'Requires PHP'] as $h) {
            preg_match('/^' . $h . ':\s*(\S+)/m', $readme, $r);
            preg_match('/^' . $h . ':\s*(\S+)/m', $main, $m);
            $this->assertSame($m[1], $r[1] ?? null, "$h must match the plugin header");
        }
        $this->assertMatchesRegularExpression('/^Tested up to:\s*\d+\.\d+/m', $readme);
        $this->assertMatchesRegularExpression('/^License:\s*GPLv2 or later/m', $readme);
    }

    public function test_wordpress_minimum_supports_identifier_placeholders() {
        // %i in $wpdb->prepare() arrived in WordPress 6.2; every query now depends on it.
        preg_match('/^Requires at least:\s*(\S+)/m', file_get_contents(self::root() . '/imperial-barons-online.php'), $m);
        $this->assertTrue(version_compare($m[1], '6.2', '>='));
    }

    public function test_development_files_are_left_out_of_releases() {
        $attrs = file_get_contents(self::root() . '/.gitattributes');
        foreach (['/.github', '/tests', '/tools', '/composer.json', '/composer.lock', '/phpunit.xml.dist', '/.gitattributes', '/.gitignore'] as $path) {
            $this->assertMatchesRegularExpression('#^' . preg_quote($path, '#') . '\s+export-ignore#m', $attrs, "$path must be export-ignore");
        }
        $build = file_get_contents(self::root() . '/tools/build-zip.php');
        foreach (['.github', 'tests', 'tools', 'vendor'] as $dir) {
            $this->assertStringContainsString("'$dir'", $build, "build-zip.php must skip $dir");
        }
    }

    public function test_the_only_hidden_file_shipped_is_htaccess() {
        $hidden = array_filter(IB_Health::MANIFEST, function ($rel) { return (bool) preg_match('#(^|/)\.#', $rel); });
        $this->assertSame(['.htaccess'], array_values($hidden));
        $workflow = file_get_contents(self::root() . '/.github/workflows/plugin-check.yml');
        $this->assertMatchesRegularExpression('/^\s+exclude-files:\s*\.htaccess\s*$/m', $workflow);
    }

    public function test_release_contents_match_the_manifest() {
        if (!is_dir(self::root() . '/.git')) $this->markTestSkipped('not a git checkout');
        $out = [];
        exec('git -C ' . escapeshellarg(self::root()) . ' archive --format=tar HEAD | tar -t 2>/dev/null', $out, $code);
        if ($code !== 0 || !$out) $this->markTestSkipped('git archive unavailable');
        $archived = array_values(array_filter($out, 'strlen'));
        sort($archived);
        // The checksums and their signature are made by tools/build-zip.php, never committed.
        $manifest = array_values(array_diff(IB_Health::MANIFEST, ['checksums.json', 'checksums.json.sig']));
        sort($manifest);
        $this->assertSame($manifest, $archived, 'git archive HEAD and IB_Health::MANIFEST disagree (commit first, then compare)');
    }
}
