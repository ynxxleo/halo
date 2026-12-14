<?php
// CLI-only MyGee landing hero deployment. Never changes Git HEAD or application data.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
umask(0077);

function heroPublish(string $source, string $destination, int $mode = 0644): void
{
    $temporary = tempnam(dirname($destination), '.contactless-');
    if ($temporary === false) { throw new RuntimeException('Cannot stage a public file.'); }
    try {
        if (!copy($source, $temporary) || !chmod($temporary, $mode) || !rename($temporary, $destination)) {
            throw new RuntimeException('Cannot publish a Contactless file.');
        }
    } finally { if (is_file($temporary)) { unlink($temporary); } }
}

function heroRuntime(string $release): array
{
    return [
        hash_file('sha256', $release.'/.env'),
        is_file($release.'/bootstrap/cache/config.php') ? hash_file('sha256', $release.'/bootstrap/cache/config.php') : null,
        is_link($release.'/storage') ? readlink($release.'/storage') : realpath($release.'/storage'),
    ];
}

$files = [
    'public/css/contactless-hero.css' => '62608688c05cb867744b7d8f3a1dd2606dd67aba2e1ce0c10b5edb941c35512b',
    'public/css/floating-nav.css' => '4520dc0bcaa87a3b81ee3235d98be3a24851d41ecbdfca595c6aac8e6b1d0198',
    'public/assets/contactless/mygee-contactless-hero-v1.webp' => '60337e4efc0ec96a0698a0f7b786fb58b7cc94fc875009ee281e4e2e9f395b13',
    'public/assets/contactless/mygee-contactless-hero-v1-960.webp' => '6910a2392c53bc0a9a21576e7edb63f21e8801762415c43e940e841f4a37d838',
    'resources/views/partials/floating-nav.blade.php' => '578674b7ff18df4624f59de8e97a908f24f91d14d0595986120a3b43a5d15780',
    'resources/views/partials/contactless-campaign-hero.blade.php' => '527980810b05fe8abc3b00bb249ccbea160e7cef59d1f3dd387930021c89c666',
    'resources/views/pages/contactless.blade.php' => 'a79db76cd0317e4c57ea161952da82e380bcf66529457fd3cae0b5240b745695',
    'resources/views/pages/index.blade.php' => '48968e93071333a91da6a1000ad18aafc1d4d9108975cbed0f801eabd08535b0',
];
$requiredViews = ['resources/views/pages/index.blade.php', 'resources/views/pages/contactless.blade.php'];
$baselines = [
    'resources/views/pages/index.blade.php' => [
        '23ba0563dc9dcbba0bd1248b1ea84d009944045250dcfcd9f969a8625484d86c',
        'abea5b940e08a26e8fe44eff56a18bb1e9542358e224343210bfec28e53fdb17',
        '6e54944883e3e630e496b111be9e41b3eee67d61bff04a8273d22c0cacbe8b0a',
    ],
    'resources/views/pages/contactless.blade.php' => [
        '89619d8438a5f5b37d7d67dd8bfdaf32685151febfdac62735d4b750c537bdd8',
        '37909c90ebff8fc424d2f98350eeb9c0d069bcf4fb91c26712dd830328e79880',
        'bebcc3f204b342b3b673d926d42397f8c151b024be069efb94ab94536cab69aa',
        'a31a0e4379e0051cb9294fc038090002f52f023ba0161120cd01d49cd9331585',
    ],
    'public/css/contactless-hero.css' => ['4990280f1ffaf29fa8dcf94e33fbb56b46f01b8753fe525960739a9dbeb90683'],
    'public/css/floating-nav.css' => ['e1ef0e1e93382aa5200e5a08b13a57e1b574e2b1a8a16a77623f4e76d6d25dcb'],
    'resources/views/partials/contactless-campaign-hero.blade.php' => ['1ce21f01f1c97af9a37fcf7db8c221845936b4743ff750b808b38af55ca32be6'],
];
$allCurrent = true;
$originals = []; $published = []; $kernel = null; $lock = null; $backup = null;
try {
    if ($argc < 3 || $argc > 4 || PHP_VERSION_ID < 80200) {
        throw new RuntimeException('Use PHP 8.2+: apply-contactless-hero.php RELEASE PAYLOAD [PRIVATE_BACKUP_ROOT]');
    }
    $release = realpath($argv[1]); $payload = realpath($argv[2]);
    if (!$release || !$payload || !is_file($release.'/artisan') || !is_file($release.'/vendor/autoload.php') || !is_file($release.'/.env')) {
        throw new RuntimeException('The existing Laravel application and prepared payload are required.');
    }
    if (!is_link($release.'/../public_html') || realpath($release.'/../public_html') !== $release.'/public') {
        throw new RuntimeException('The domain public_html link does not point to this release public directory.');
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
        throw new RuntimeException('Another Contactless deployment is running.');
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
            if (in_array($relative, $requiredViews, true)) { throw new RuntimeException('An existing MyGee page is missing: '.$relative); }
            $originals[$relative] = null;
        }
        if (($originals[$relative]['sha256'] ?? null) !== $expected) { $allCurrent = false; }
    }
    $runtime = heroRuntime($release);
    if ($allCurrent) {
        echo "PASS this exact MyGee hero and floating navigation are already installed\n";
        exit(0);
    }
    $backup = $backupRoot.'/landing-'.gmdate('Ymd\THis\Z').'-'.bin2hex(random_bytes(4));
    if (!mkdir($backup, 0700)) { throw new RuntimeException('Cannot create the private hero backup.'); }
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
        if (dirname($relative) === 'public/assets/contactless' && !chmod(dirname($destination), 0755)) {
            throw new RuntimeException('Cannot set public asset directory permissions.');
        }
        heroPublish($payload.'/'.$relative, $destination);
        $published[] = $relative;
        if (hash_file('sha256', $destination) !== $expected) { throw new RuntimeException('Installed file checksum failed.'); }
    }
    chdir($release);
    require $release.'/vendor/autoload.php';
    $application = require $release.'/bootstrap/app.php';
    $kernel = $application->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();
    if ($kernel->call('view:cache') !== 0) { throw new RuntimeException('Blade view compilation failed.'); }
    if (heroRuntime($release) !== $runtime) { throw new RuntimeException('Runtime identity changed during deployment.'); }
    echo "PASS eight hero and navigation files installed with public permissions\nPASS Blade views compiled\nPASS environment, cached configuration and storage preserved\nREADY https://mygee.ng/\n";
} catch (Throwable $error) {
    $rollbackFailed = false;
    foreach (array_reverse($published) as $relative) {
        try {
            $destination = $release.'/'.$relative;
            if (is_link($destination) || !is_file($destination) || hash_file('sha256', $destination) !== $files[$relative]) {
                throw new RuntimeException('A deployed file changed during recovery.');
            }
            if ($originals[$relative] === null) {
                if (!unlink($destination)) { throw new RuntimeException('Cannot remove the new hero asset.'); }
            } else { heroPublish($backup.'/originals/'.$relative, $destination, $originals[$relative]['mode']); }
        } catch (Throwable) { $rollbackFailed = true; }
    }
    if ($published && $kernel) {
        try { if ($kernel->call('view:clear') !== 0) { $rollbackFailed = true; } } catch (Throwable) { $rollbackFailed = true; }
    }
    fwrite(STDERR, 'STOP: '.$error->getMessage()."\n");
    if ($published) { fwrite(STDERR, $rollbackFailed ? "Recovery needs review. Private backup: $backup\n" : "RESTORED the preceding hero files; application data was preserved.\n"); }
    exit(1);
} finally {
    if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); }
}
