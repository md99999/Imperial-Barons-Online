<?php
/**
 * Signed release checksums: tools/verify-install.php (the check that counts, run off the server),
 * IB_Health::integrity_problems() (the wp-admin tripwire), tools/build-zip.php's signing rules, and
 * the CLI bootstrap's refusals.
 */
final class IntegrityTest extends IB_Test_Case {
    private $dir;
    private $plugin;
    private $secret;
    private $public_b64;
    private $pub_file;

    protected function setUp(): void {
        parent::setUp();
        if (!function_exists('sodium_crypto_sign_keypair')) $this->markTestSkipped('no sodium');
        $this->dir = sys_get_temp_dir() . '/ib-integrity-' . bin2hex(random_bytes(6));
        $this->plugin = $this->dir . '/imperial-barons-online';
        mkdir($this->plugin . '/includes', 0777, true);
        file_put_contents($this->plugin . '/imperial-barons-online.php', "<?php // main\n");
        file_put_contents($this->plugin . '/includes/class-x.php', "<?php // x\n");
        file_put_contents($this->plugin . '/.htaccess', "Require all denied\n");
        $pair = sodium_crypto_sign_keypair();
        $this->secret = sodium_crypto_sign_secretkey($pair);
        $this->public_b64 = base64_encode(sodium_crypto_sign_publickey($pair));
        $this->pub_file = $this->dir . '/release.pub';
        file_put_contents($this->pub_file, $this->public_b64 . "\n");
        $this->sign(IB_VERSION);
    }

    protected function tearDown(): void {
        if (!$this->dir || !is_dir($this->dir)) return;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) { $f->isDir() && !$f->isLink() ? rmdir($f->getPathname()) : unlink($f->getPathname()); }
        rmdir($this->dir);
    }

    /** Writes checksums.json for the plugin folder as it stands, and signs it. */
    private function sign($version, $secret = null) {
        $files = [];
        foreach (['.htaccess', 'imperial-barons-online.php', 'includes/class-x.php'] as $rel) {
            $files[$rel] = hash_file('sha256', $this->plugin . '/' . $rel);
        }
        $json = json_encode(['plugin' => 'imperial-barons-online', 'version' => $version, 'files' => $files], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
        file_put_contents($this->plugin . '/checksums.json', $json);
        file_put_contents($this->plugin . '/checksums.json.sig', base64_encode(sodium_crypto_sign_detached($json, $secret ?: $this->secret)) . "\n");
    }

    /** @return array{0:int,1:string} exit code and combined output */
    private function verify(...$args) {
        $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(self::root() . '/tools/verify-install.php') . ' '
            . escapeshellarg($this->plugin) . ' ' . escapeshellarg('--pubkey-file=' . $this->pub_file);
        foreach ($args as $a) $cmd .= ' ' . escapeshellarg($a);
        exec($cmd . ' 2>&1', $out, $code);
        return [$code, implode("\n", $out)];
    }

    public function test_an_untouched_copy_passes() {
        [$code, $out] = $this->verify();
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('all 3 files match', $out);
        $this->assertSame([], IB_Health::integrity_problems($this->plugin, $this->public_b64));
    }

    public function test_an_edited_file_fails() {
        file_put_contents($this->plugin . '/includes/class-x.php', "<?php system(\$_GET['c']);\n");
        [$code, $out] = $this->verify();
        $this->assertSame(1, $code);
        $this->assertStringContainsString('includes/class-x.php has been changed', $out);
        $this->assertSame(['includes/class-x.php has been changed'], IB_Health::integrity_problems($this->plugin, $this->public_b64));
    }

    public function test_an_added_file_fails() {
        file_put_contents($this->plugin . '/includes/shell.php', '<?php');
        [$code, $out] = $this->verify();
        $this->assertSame(1, $code);
        $this->assertStringContainsString('includes/shell.php is not part of the release', $out);
    }

    public function test_a_deleted_file_fails() {
        unlink($this->plugin . '/includes/class-x.php');
        [$code, $out] = $this->verify();
        $this->assertSame(1, $code);
        $this->assertStringContainsString('includes/class-x.php is missing', $out);
    }

    public function test_rewritten_checksums_without_the_key_fail() {
        file_put_contents($this->plugin . '/includes/class-x.php', '<?php // evil');
        $this->sign(IB_VERSION, sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair()));   // attacker's own key
        [$code, $out] = $this->verify();
        $this->assertSame(1, $code);
        $this->assertStringContainsString('signature', $out);
        $this->assertNotSame([], IB_Health::integrity_problems($this->plugin, $this->public_b64));
    }

    public function test_a_missing_signature_fails() {
        unlink($this->plugin . '/checksums.json.sig');
        [$code] = $this->verify();
        $this->assertSame(1, $code);
    }

    public function test_an_older_signed_release_fails_when_a_version_is_expected() {
        $this->sign('0.0.1');
        [$code, $out] = $this->verify('--expect-version=' . IB_VERSION);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('expected ' . IB_VERSION, $out);
    }

    public function test_a_symlink_is_never_followed() {
        if (!function_exists('symlink')) $this->markTestSkipped('no symlink support');
        mkdir($this->dir . '/outside');
        symlink($this->dir . '/outside', $this->plugin . '/includes/link');
        [$code, $out] = $this->verify();
        $this->assertSame(1, $code);
        $this->assertStringContainsString('includes/link is a link', $out);
    }

    public function test_a_traversal_path_in_signed_checksums_is_refused() {
        $json = json_encode(['plugin' => 'imperial-barons-online', 'version' => IB_VERSION, 'files' => ['../wp-config.php' => str_repeat('0', 64)]]);
        file_put_contents($this->plugin . '/checksums.json', $json);
        file_put_contents($this->plugin . '/checksums.json.sig', base64_encode(sodium_crypto_sign_detached($json, $this->secret)));
        [$code] = $this->verify();
        $this->assertSame(2, $code);
        $this->assertSame(['the signed checksums list an invalid path'], IB_Health::integrity_problems($this->plugin, $this->public_b64));
    }

    public function test_a_bad_public_key_stops_without_checking() {
        file_put_contents($this->pub_file, 'not a key');
        [$code] = $this->verify();
        $this->assertSame(2, $code);
    }

    public function test_build_zip_refuses_to_build_a_release_without_a_key() {
        $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(self::root() . '/tools/build-zip.php') . ' ' . escapeshellarg($this->dir . '/out.zip');
        exec('IB_SIGNING_KEY= ' . $cmd . ' 2>&1', $out, $code);
        $this->assertSame(2, $code, implode("\n", $out));
        $this->assertFileDoesNotExist($this->dir . '/out.zip');
    }

    public function test_build_zip_refuses_a_key_the_plugin_does_not_trust() {
        if (!class_exists('ZipArchive')) $this->markTestSkipped('no zip extension');
        file_put_contents($this->dir . '/other.key', base64_encode($this->secret));
        $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(self::root() . '/tools/build-zip.php') . ' '
            . escapeshellarg('--key=' . $this->dir . '/other.key') . ' ' . escapeshellarg($this->dir . '/out.zip');
        exec($cmd . ' 2>&1', $out, $code);
        $this->assertSame(1, $code, implode("\n", $out));
        $this->assertStringContainsString('RELEASE_PUBLIC_KEY', implode("\n", $out));
        $this->assertFileDoesNotExist($this->dir . '/out.zip');
    }

    public function test_an_unsigned_build_records_the_hash_of_every_packed_file() {
        if (!class_exists('ZipArchive')) $this->markTestSkipped('no zip extension');
        $zip_path = $this->dir . '/dev.zip';
        $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(self::root() . '/tools/build-zip.php') . ' --unsigned ' . escapeshellarg($zip_path);
        exec($cmd . ' 2>&1', $out, $code);
        $this->assertSame(0, $code, implode("\n", $out));
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($zip_path) === true);
        $manifest = json_decode($zip->getFromName('imperial-barons-online/checksums.json'), true);
        $this->assertFalse($zip->getFromName('imperial-barons-online/checksums.json.sig'));
        $this->assertSame(IB_VERSION, $manifest['version']);
        $this->assertSame($zip->numFiles - 1, count($manifest['files']));
        foreach ($manifest['files'] as $rel => $hash) {
            $this->assertSame($hash, hash('sha256', $zip->getFromName('imperial-barons-online/' . $rel)), $rel);
        }
        $zip->close();
    }

    public function test_cli_bootstrap_refuses_root_before_loading_wordpress() {
        $src = file_get_contents(self::root() . '/maintenance/bootstrap.php');
        $root_check = strpos($src, 'posix_geteuid() === 0');
        $this->assertNotFalse($root_check);
        $this->assertLessThan(strpos($src, "require_once \$dir . '/wp-load.php'"), $root_check);
        $this->assertStringContainsString('--wp-root=', $src);
        $this->assertStringContainsString("/wp-settings.php'", $src);
    }

    public function test_release_public_key_is_consistent() {
        $file = self::root() . '/tools/release-signing-key.pub';
        if (IB_Health::RELEASE_PUBLIC_KEY === '') {
            $this->assertFileDoesNotExist($file, 'tools/release-signing-key.pub is set but IB_Health::RELEASE_PUBLIC_KEY is empty');
            return;
        }
        $this->assertSame(IB_Health::RELEASE_PUBLIC_KEY, trim((string) file_get_contents($file)));
        $this->assertSame(SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES, strlen((string) base64_decode(IB_Health::RELEASE_PUBLIC_KEY, true)));
    }
}
