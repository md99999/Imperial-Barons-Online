<?php
/**
 * Builds an installable plugin zip with nothing but PHP: no git, no zip command, no
 * dependencies. Handy on Windows, and on hosts where PHP is the only tool you have.
 *
 *   php tools/build-zip.php --key=C:\keys\ib-release.key              a signed release zip in ..
 *   php tools/build-zip.php --key=FILE /path/to/output.zip            the same, written there
 *   php tools/build-zip.php --unsigned                                a development build
 *
 * Every build adds checksums.json, the SHA-256 of each packed file. A release also needs
 * checksums.json.sig, an Ed25519 signature made with the secret key from tools/keygen.php, which
 * tools/verify-install.php checks against the public key in tools/release-signing-key.pub. The key
 * can also be given as the IB_SIGNING_KEY environment variable (a path, never the key itself).
 * --unsigned builds leave the signature out, so the verifier rejects them: never publish one.
 *
 * It packs the working tree, so uncommitted edits are included. That is the difference from
 * `git archive`, which packs the last commit; both produce the same single top-level folder,
 * imperial-barons-online, which is what Plugins -> Add New -> Upload Plugin expects.
 */
if (PHP_SAPI !== 'cli') {
    header('HTTP/1.1 403 Forbidden');
    exit("CLI only.\n");
}
if (!class_exists('ZipArchive')) {
    fwrite(STDERR, "PHP's zip extension is not enabled, so this script cannot build the archive.\n");
    exit(1);
}

$root = dirname(__DIR__);
$slug = 'imperial-barons-online';

/** Anything that is not part of the plugin: repository metadata, this script, build output. */
$skip_dirs  = ['.git', '.github', '.idea', '.vscode', 'node_modules', 'vendor', 'tools', 'tests', 'build'];
$skip_files = ['checksums.json', 'checksums.json.sig', '.gitignore', '.gitattributes', '.DS_Store', 'Thumbs.db', 'desktop.ini', 'composer.json', 'composer.lock', 'phpunit.xml.dist', '.phpunit.result.cache'];
$skip_exts  = ['zip', 'log', 'swp', 'bak', 'orig', 'rej'];

$version = 'unknown';
$header = (string) file_get_contents($root . '/' . $slug . '.php');
if (preg_match('/^\s*\*?\s*Version:\s*(.+)$/mi', $header, $m)) $version = trim($m[1]);

$key_file = getenv('IB_SIGNING_KEY') ?: null;
$unsigned = false;
$out = null;
foreach (array_slice($argv, 1) as $arg) {
    if (strpos($arg, '--key=') === 0) {
        $key_file = substr($arg, 6);
    } elseif ($arg === '--unsigned') {
        $unsigned = true;
    } elseif ($arg !== '' && $arg[0] !== '-' && $out === null) {
        $out = $arg;
    } else {
        fwrite(STDERR, "Unknown or repeated argument: $arg\n");
        exit(2);
    }
}
if ($out === null) $out = dirname($root) . '/' . $slug . '-' . $version . '.zip';

$secret_key = null;
if (!$unsigned) {
    if (!$key_file) {
        fwrite(STDERR, "A release must be signed: pass --key=FILE (see tools/keygen.php), or --unsigned for a development build.\n");
        exit(2);
    }
    if (!function_exists('sodium_crypto_sign_detached')) {
        fwrite(STDERR, "PHP's sodium extension is not enabled, so the release cannot be signed.\n");
        exit(1);
    }
    $key_real = realpath($key_file);
    $norm = function ($p) { return rtrim(str_replace('\\', '/', $p), '/') . '/'; };
    if ($key_real === false || !is_file($key_real)) {
        fwrite(STDERR, "Cannot read the signing key $key_file\n");
        exit(1);
    }
    if (stripos($norm($key_real), $norm($root)) === 0) {
        fwrite(STDERR, "The signing key is inside the repository, where it could be committed or packed. Move it out.\n");
        exit(1);
    }
    $secret_key = base64_decode(trim((string) file_get_contents($key_real, false, null, 0, 1024)), true);
    if ($secret_key === false || strlen($secret_key) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
        fwrite(STDERR, "$key_file does not hold an Ed25519 secret key made by tools/keygen.php\n");
        exit(1);
    }
    // The key must match the public key the verifier and the plugin trust, or the release
    // would be signed with a key nobody checks against.
    $public = base64_encode(sodium_crypto_sign_publickey_from_secretkey($secret_key));
    $pub_file = trim((string) @file_get_contents($root . '/tools/release-signing-key.pub'));
    $health_src = (string) file_get_contents($root . '/includes/class-ib-health.php');
    $pub_const = preg_match("/const RELEASE_PUBLIC_KEY = '([^']*)';/", $health_src, $pk) ? $pk[1] : '';
    if (!hash_equals($public, $pub_file) || !hash_equals($public, $pub_const)) {
        fwrite(STDERR, "This key's public half is $public\n");
        fwrite(STDERR, "It must be in tools/release-signing-key.pub and in IB_Health::RELEASE_PUBLIC_KEY; one or both differ.\n");
        sodium_memzero($secret_key);
        exit(1);
    }
}

if (file_exists($out) && !unlink($out)) {
    fwrite(STDERR, "Could not replace $out\n");
    exit(1);
}

$zip = new ZipArchive();
if ($zip->open($out, ZipArchive::CREATE) !== true) {
    fwrite(STDERR, "Could not create $out\n");
    exit(1);
}

$files = new RecursiveIteratorIterator(
    new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        function ($file) use ($skip_dirs) {
            return !($file->isDir() && in_array($file->getFilename(), $skip_dirs, true));
        }
    ),
    RecursiveIteratorIterator::LEAVES_ONLY
);

$count = 0;
$packed = [];
$hashes = [];
foreach ($files as $file) {
    if ($file->isDir()) continue;
    $name = $file->getFilename();
    if (in_array($name, $skip_files, true)) continue;
    if (in_array(strtolower($file->getExtension()), $skip_exts, true)) continue;
    // Zip entries always use forward slashes, whatever the platform's separator is.
    $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root) + 1));
    // Read once, then hash and pack the same bytes, so the checksum is of exactly what shipped.
    $bytes = file_get_contents($file->getPathname());
    if ($bytes === false) {
        fwrite(STDERR, "Could not read $relative\n");
        exit(1);
    }
    $zip->addFromString($slug . '/' . $relative, $bytes);
    $hashes[$relative] = hash('sha256', $bytes);
    $packed[] = $relative;
    $count++;
}

ksort($hashes, SORT_STRING);
$checksums = json_encode(['plugin' => $slug, 'version' => $version, 'files' => $hashes],
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
$zip->addFromString($slug . '/checksums.json', $checksums);
$packed[] = 'checksums.json';
$count++;
if ($secret_key !== null) {
    $zip->addFromString($slug . '/checksums.json.sig', base64_encode(sodium_crypto_sign_detached($checksums, $secret_key)) . "\n");
    sodium_memzero($secret_key);
    $packed[] = 'checksums.json.sig';
    $count++;
}

if (!$zip->close()) {
    fwrite(STDERR, "Could not write $out\n");
    exit(1);
}

// The health check tells administrators which files are not part of a release, which only works
// while its manifest matches what a release actually contains. Compare the two here, where the
// drift is cheap to notice, rather than leaving a stale list to cry wolf on somebody's site.
$health = (string) file_get_contents($root . '/includes/class-ib-health.php');
if (preg_match('/const MANIFEST = \[(.*?)\];/s', $health, $m)
    && preg_match_all("/'([^']+)'/", $m[1], $entries)) {
    $expected = array_values(array_filter($entries[1], function ($path) use ($unsigned) {
        return substr($path, -1) !== '/' && !($unsigned && $path === 'checksums.json.sig');
    }));
    $missing = array_diff($expected, $packed);
    $extra   = array_diff($packed, $expected);
    if ($missing || $extra) {
        fwrite(STDERR, "\nThe zip and IB_Health::MANIFEST disagree, so the install health check would be wrong.\n");
        foreach ($missing as $path) fwrite(STDERR, "  in the manifest but not packed: $path\n");
        foreach ($extra as $path)   fwrite(STDERR, "  packed but not in the manifest: $path\n");
        fwrite(STDERR, "Update const MANIFEST in includes/class-ib-health.php and build again.\n");
        @unlink($out);
        exit(1);
    }
}

printf("%s\n%d files, %.1f KB, version %s, %s\n", $out, $count, filesize($out) / 1024, $version,
    $unsigned ? 'UNSIGNED (development only, the verifier will reject it)' : 'signed');
