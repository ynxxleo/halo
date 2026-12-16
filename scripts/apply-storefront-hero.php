<?php
// CLI-only MyGee storefront hero deployment. Never changes Git HEAD or application data.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
umask(0077);

function storefrontHeroPublish(string $source, string $destination, int $mode = 0644): void
{
    $temporary = tempnam(dirname($destination), '.mygee-storefront-hero-');
    if ($temporary === false) { throw new RuntimeException('Cannot stage a public file.'); }
    try {
        if (!copy($source, $temporary) || !chmod($temporary, $mode) || !rename($temporary, $destination)) {
            throw new RuntimeException('Cannot publish a MyGee storefront hero file.');
        }
    } finally { if (is_file($temporary)) { unlink($temporary); } }
}

function storefrontHeroRuntime(string $release): array
{
    return [
        hash_file('sha256', $release.'/.env'),
        is_file($release.'/bootstrap/cache/config.php') ? hash_file('sha256', $release.'/bootstrap/cache/config.php') : null,
        is_link($release.'/storage') ? readlink($release.'/storage') : realpath($release.'/storage'),
    ];
}

$files = [
    'public/assets/storefront/mygee-shop-editorial-v2.webp' => '4020bc4195cfb4dd9dc595631d2c40f8d312acfbe833fc05099b180524dab5ea',
    'public/assets/storefront/mygee-shop-editorial-v2-960.webp' => '81bb2f22f194c2f40567aa83fcfe180108173c17e9fdc639dc6ed33dbe388919',
    'public/css/storefront-hero.css' => '340f9a248e396d9a5c4d22f859245110c029d4b6c8337006661a02963ba2ea0c',
    'public/js/storefront-hero.js' => 'af2cde8043a0f82d47d71620de242d31c2159922315cf3a3249ed95ea9a9c713',
    'resources/views/partials/storefront-hero-icon.blade.php' => 'f0fa0f61e1504896cc7250c8ee348473b1ec4dcf04dd9e4dacd65f98aafd1cec',
    'resources/views/partials/storefront-hero.blade.php' => '5ab3731192dbff4acf112dc621f3a0224449bb5057ac63ac66861d481bca60e1',
    'resources/views/pages/shop.blade.php' => '6032275940d9da8fad4fa67fc32bac6597022e8df116d50228e5410dff9760ea',
];
$requiredExisting = ['resources/views/pages/shop.blade.php'];
$baselines = [
    'resources/views/pages/shop.blade.php' => ['eaa87026a9f721b1e91e76f74518555586d7547c064175d5fa7faada4bb40d45'],
];
$allCurrent = true;
$originals = []; $published = []; $kernel = null; $lock = null; $backup = null;
try {
    if ($argc < 3 || $argc > 4 || PHP_VERSION_ID < 80200) {
        throw new RuntimeException('Use PHP 8.2+: apply-storefront-hero.php RELEASE PAYLOAD [PRIVATE_BACKUP_ROOT]');
    }
    $release = realpath($argv[1]); $payload = realpath($argv[2]);
    if (!$release || !$payload || !is_file($release.'/artisan') || !is_file($release.'/vendor/autoload.php') || !is_file($release.'/.env')) {
        throw new RuntimeException('The existing Laravel application and prepared payload are required.');
    }
    if (!is_link($release.'/../public_html') || realpath($release.'/../public_html') !== $release.'/public') {
        throw new RuntimeException('The domain public_html link does not point to this release public directory.');
    }
    // Shared assets are prerequisites only; this deployment never replaces them.
    foreach (['public/css/app.css', 'public/js/shop.js', 'public/js/theme.js', 'resources/views/partials/brand-head.blade.php', 'resources/views/partials/brand-mark.blade.php', 'resources/views/partials/site-footer.blade.php', 'public/css/site-footer.css', 'public/js/site-footer.js'] as $dependency) {
        if (!is_file($release.'/'.$dependency) || !is_readable($release.'/'.$dependency)) {
            throw new RuntimeException('An existing shared MyGee dependency is missing or unreadable: '.$dependency);
        }
    }
    $backupRoot = $argv[3] ?? rtrim((string)getenv('HOME'), '/').'/halo-deployment-backups';
    if (is_link($backupRoot) || (!is_dir($backupRoot) && !mkdir($backupRoot, 0700, true))) {
        throw new RuntimeException('A private backup directory is required.');
    }
    $backupRoot = realpath($backupRoot);
    if (!$backupRoot || str_starts_with($backupRoot.'/', $release.'/') || !chmod($backupRoot, 0700)) {
        throw new RuntimeException('Backups must be private and outside the application.');
    }
    $lockPath = $backupRoot.'/.contactless-deploy.lock';
    if (is_link($lockPath)) { throw new RuntimeException('The deployment lock needs review.'); }
    $lock = fopen($lockPath, 'c');
    if (!$lock || !chmod($lockPath, 0600) || !flock($lock, LOCK_EX | LOCK_NB)) {
        throw new RuntimeException('Another MyGee deployment is running.');
    }
    foreach ($files as $relative => $expected) {
        if (!is_file($payload.'/'.$relative) || is_link($payload.'/'.$relative) || hash_file('sha256', $payload.'/'.$relative) !== $expected) {
            throw new RuntimeException('Payload checksum failed: '.$relative);
        }
        $directory = $release;
        foreach (explode('/', dirname($relative)) as $part) {
            $directory .= '/'.$part;
            if (is_link($directory) || (file_exists($directory) && !is_dir($directory))) {
                throw new RuntimeException('A destination directory needs review: '.$relative);
            }
        }
        $destination = $release.'/'.$relative;
        if (is_link($destination) || (file_exists($destination) && !is_file($destination))) {
            throw new RuntimeException('A destination file needs review: '.$relative);
        }
        if (is_file($destination)) {
            $current = hash_file('sha256', $destination);
            $accepted = array_merge($baselines[$relative] ?? [], [$expected]);
            if (!in_array($current, $accepted, true)) {
                throw new RuntimeException('Existing server edits must be reviewed before replacement: '.$relative);
            }
            $originals[$relative] = ['mode' => fileperms($destination) & 0777, 'sha256' => $current];
        } else {
            if (in_array($relative, $requiredExisting, true)) { throw new RuntimeException('An existing MyGee storefront hero file is missing: '.$relative); }
            $originals[$relative] = null;
        }
        if (($originals[$relative]['sha256'] ?? null) !== $expected) { $allCurrent = false; }
    }
    $runtime = storefrontHeroRuntime($release);
    if ($allCurrent) {
        echo "PASS this exact MyGee storefront hero is already installed\n";
        exit(0);
    }
    $backup = $backupRoot.'/storefront-hero-'.gmdate('Ymd\THis\Z').'-'.bin2hex(random_bytes(4));
    if (!mkdir($backup, 0700)) { throw new RuntimeException('Cannot create the private storefront hero backup.'); }
    foreach ($originals as $relative => $original) {
        if ($original === null) { continue; }
        $saved = $backup.'/originals/'.$relative;
        if (!is_dir(dirname($saved)) && !mkdir(dirname($saved), 0700, true)) { throw new RuntimeException('Cannot prepare the backup.'); }
        if (!copy($release.'/'.$relative, $saved) || !chmod($saved, 0600) || hash_file('sha256', $saved) !== $original['sha256']) {
            throw new RuntimeException('The original file backup failed.');
        }
    }
    if (file_put_contents($backup.'/manifest.json', json_encode(['release' => $release, 'files' => $originals], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)) === false) {
        throw new RuntimeException('Cannot save the private backup manifest.');
    }
    echo 'PASS private backup: '.$backup."\n";
    foreach ($files as $relative => $expected) {
        $destination = $release.'/'.$relative;
        if (!is_dir(dirname($destination)) && !mkdir(dirname($destination), 0755, true)) { throw new RuntimeException('Cannot create the public asset directory.'); }
        storefrontHeroPublish($payload.'/'.$relative, $destination);
        $published[] = $relative;
        if (hash_file('sha256', $destination) !== $expected) { throw new RuntimeException('Installed file checksum failed.'); }
    }
    chdir($release);
    require $release.'/vendor/autoload.php';
    $application = require $release.'/bootstrap/app.php';
    $kernel = $application->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();
    if ($kernel->call('view:cache') !== 0) { throw new RuntimeException('Blade view compilation failed.'); }
    if (storefrontHeroRuntime($release) !== $runtime) { throw new RuntimeException('Runtime identity changed during deployment.'); }
    echo "PASS seven storefront hero files installed with public permissions\nPASS Blade views compiled\nPASS environment, cached configuration and storage preserved\nREADY MyGee storefront hero pages\n";
} catch (Throwable $error) {
    $rollbackFailed = false;
    foreach (array_reverse($published) as $relative) {
        try {
            $destination = $release.'/'.$relative;
            if (is_link($destination) || !is_file($destination) || hash_file('sha256', $destination) !== $files[$relative]) {
                throw new RuntimeException('A deployed file changed during recovery.');
            }
            if ($originals[$relative] === null) {
                if (!unlink($destination)) { throw new RuntimeException('Cannot remove the new storefront hero asset.'); }
            } else { storefrontHeroPublish($backup.'/originals/'.$relative, $destination, $originals[$relative]['mode']); }
        } catch (Throwable) { $rollbackFailed = true; }
    }
    if ($published && $kernel) {
        try { if ($kernel->call('view:clear') !== 0) { $rollbackFailed = true; } } catch (Throwable) { $rollbackFailed = true; }
    }
    fwrite(STDERR, 'STOP: '.$error->getMessage()."\n");
    if ($published) { fwrite(STDERR, $rollbackFailed ? "Recovery needs review. Private backup: $backup\n" : "RESTORED the preceding storefront hero files; application data was preserved.\n"); }
    exit(1);
} finally {
    if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); }
}
