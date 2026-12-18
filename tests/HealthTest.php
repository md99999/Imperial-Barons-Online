<?php
/**
 * The install health check reports a .github directory (the repository's CI workflows) that was
 * copied into the plugin folder, and the release manifest never lists one.
 */
final class HealthTest extends IB_Test_Case {
    private $dir;

    protected function setUp(): void {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/ib-health-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
    }

    protected function tearDown(): void {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) { $f->isDir() && !$f->isLink() ? rmdir($f->getPathname()) : unlink($f->getPathname()); }
        rmdir($this->dir);
    }

    public function test_no_github_directory_reports_nothing() {
        $this->assertNull(IB_Health::github_entries($this->dir));
    }

    public function test_a_copied_workflow_is_reported() {
        mkdir($this->dir . '/.github/workflows', 0777, true);
        file_put_contents($this->dir . '/.github/workflows/plugin-check.yml', 'name: x');
        file_put_contents($this->dir . '/.github/dependabot.yml', 'version: 2');
        $this->assertSame(['.github/dependabot.yml', '.github/workflows/plugin-check.yml'], IB_Health::github_entries($this->dir));
    }

    public function test_an_empty_github_directory_is_still_reported() {
        mkdir($this->dir . '/.github');
        $this->assertSame([], IB_Health::github_entries($this->dir));
    }

    public function test_a_linked_github_directory_is_reported_and_not_followed() {
        if (!function_exists('symlink')) $this->markTestSkipped('no symlink support');
        mkdir($this->dir . '/elsewhere');
        file_put_contents($this->dir . '/elsewhere/secret.txt', 'x');
        if (!@symlink($this->dir . '/elsewhere', $this->dir . '/.github')) $this->markTestSkipped('cannot create a symlink here');
        $this->assertSame(['.github'], IB_Health::github_entries($this->dir));
    }

    public function test_this_repository_checkout_would_be_flagged() {
        $found = IB_Health::github_entries(self::root());
        $this->assertContains('.github/workflows/plugin-check.yml', $found);
    }

    public function test_manifest_never_lists_development_files() {
        foreach (IB_Health::MANIFEST as $rel) {
            $this->assertDoesNotMatchRegularExpression('#^(\.github|\.git|tests|tools|vendor|build)(/|$)#', $rel);
            $this->assertNotContains($rel, ['composer.json', 'composer.lock', 'phpunit.xml.dist', '.gitattributes', '.gitignore']);
        }
    }
}
