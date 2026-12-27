<?php
// CLI-only MyGee card wording deployment. Never changes Git HEAD or application data.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
umask(0077);

function cardCopyPublish(string $source, string $destination, int $mode = 0644): void
{
    $temporary = tempnam(dirname($destination), '.mygee-card-copy-');
    if ($temporary === false) { throw new RuntimeException('Cannot stage a public file.'); }
    try {
        if (!copy($source, $temporary) || !chmod($temporary, $mode) || !rename($temporary, $destination)) {
            throw new RuntimeException('Cannot publish a MyGee card wording file.');
        }
    } finally { if (is_file($temporary)) { unlink($temporary); } }
}

function cardCopyRuntime(string $release): array
{
    return [
        hash_file('sha256', $release.'/.env'),
        is_file($release.'/bootstrap/cache/config.php') ? hash_file('sha256', $release.'/bootstrap/cache/config.php') : null,
        is_link($release.'/storage') ? readlink($release.'/storage') : realpath($release.'/storage'),
    ];
}

$files = [
    'resources/views/partials/contactless-campaign-hero.blade.php' => 'b4863edc5c14864ad0a7257ac5e17d34f28d5f87a37f4cf9533be31aa1dc5e1b',
    'resources/views/pages/index.blade.php' => 'bc38b2d907fc768a670adeaa7d7b2ed52bb6e0ef3f6a827b0a598faa84bac8c2',
    'resources/views/pages/contactless.blade.php' => '47cb52280ef851b0844cbfb97d0f869689a85893bb72f4ed5684106020651bf1',
    'resources/views/pages/card.blade.php' => 'df2a66e50c36f9ffda2a7db82d9bfa192f13391995a3350c7934a98c7e6f5d51',
    'resources/views/pages/admin-cards.blade.php' => '70db908fbbb8e97eb23b5816a52b475337784cbec17b57ed07aa2c936cfdf3fd',
    'resources/views/layouts/admin.blade.php' => '46ec701a8fa53781ba901f7a8c2033131abf7559032c84f76cd29b45fd067d6d',
];
$requiredExisting = ['resources/views/partials/contactless-campaign-hero.blade.php', 'resources/views/pages/index.blade.php', 'resources/views/pages/contactless.blade.php', 'resources/views/pages/card.blade.php', 'resources/views/pages/admin-cards.blade.php', 'resources/views/layouts/admin.blade.php'];
$baselines = [
    'resources/views/partials/contactless-campaign-hero.blade.php' => ['527980810b05fe8abc3b00bb249ccbea160e7cef59d1f3dd387930021c89c666'],
    'resources/views/pages/index.blade.php' => ['48968e93071333a91da6a1000ad18aafc1d4d9108975cbed0f801eabd08535b0'],
    'resources/views/pages/contactless.blade.php' => ['a79db76cd0317e4c57ea161952da82e380bcf66529457fd3cae0b5240b745695'],
    'resources/views/pages/card.blade.php' => ['695ea8b17c27c71b0b10da0619e5a9cff7555b318812925e2598d1a2ba90bef8'],
    'resources/views/pages/admin-cards.blade.php' => ['f01bd6a40342224e42cc9d017be32e6cb87784d1dfb796339526558b24fea03a'],
    'resources/views/layouts/admin.blade.php' => ['9be083d5a39dc5b6fcffd84856e3a390e62a9ebe6ec0fe59dfbb660cd8c715eb'],
];
$allCurrent = true;
$originals = []; $published = []; $kernel = null; $lock = null; $backup = null;
try {
    if ($argc < 3 || $argc > 4 || PHP_VERSION_ID < 80200) {
        throw new RuntimeException('Use PHP 8.2+: apply-card-copy.php RELEASE PAYLOAD [PRIVATE_BACKUP_ROOT]');
    }
    $release = realpath($argv[1]); $payload = realpath($argv[2]);
    if (!$release || !$payload || !is_file($release.'/artisan') || !is_file($release.'/vendor/autoload.php') || !is_file($release.'/.env')) {
        throw new RuntimeException('The existing Laravel application and prepared payload are required.');
    }
    if (!is_link($release.'/../public_html') || realpath($release.'/../public_html') !== $release.'/public') {
        throw new RuntimeException('The domain public_html link does not point to this release public directory.');
    }
    // Shared assets are prerequisites only; this deployment never replaces them.
    foreach (['public/css/app.css', 'public/css/branding.css', 'public/css/site-footer.css', 'public/css/whatsapp-ai.css', 'public/js/halo-ai.js', 'public/js/theme.js', 'public/js/site-footer.js', 'resources/views/partials/brand-head.blade.php', 'resources/views/partials/brand-mark.blade.php', 'resources/views/partials/site-footer.blade.php'] as $dependency) {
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
        foreach (['payload' => $payload, 'destination' => $release] as $kind => $directory) {
            foreach (explode('/', dirname($relative)) as $part) {
                $directory .= '/'.$part;
                if (is_link($directory) || (file_exists($directory) && !is_dir($directory))) {
                    throw new RuntimeException('A '.$kind.' directory needs review: '.$relative);
                }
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
            if (in_array($relative, $requiredExisting, true)) { throw new RuntimeException('An existing MyGee card wording file is missing: '.$relative); }
            $originals[$relative] = null;
        }
        if (($originals[$relative]['sha256'] ?? null) !== $expected) { $allCurrent = false; }
    }
    $runtime = cardCopyRuntime($release);
    if ($allCurrent) {
        echo "PASS this exact MyGee card wording is already installed\n";
        exit(0);
    }
    $backup = $backupRoot.'/card-copy-'.gmdate('Ymd\THis\Z').'-'.bin2hex(random_bytes(4));
    if (!mkdir($backup, 0700)) { throw new RuntimeException('Cannot create the private card wording backup.'); }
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
        $directory = $release;
        foreach (explode('/', dirname($relative)) as $part) {
            $directory .= '/'.$part;
            if (!is_dir($directory) && (!mkdir($directory, 0755) || !chmod($directory, 0755))) {
                throw new RuntimeException('Cannot create the public asset directory.');
            }
        }
        cardCopyPublish($payload.'/'.$relative, $destination);
        $published[] = $relative;
        if (hash_file('sha256', $destination) !== $expected) { throw new RuntimeException('Installed file checksum failed.'); }
    }
    chdir($release);
    require $release.'/vendor/autoload.php';
    $application = require $release.'/bootstrap/app.php';
    $kernel = $application->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();
    if ($kernel->call('view:cache') !== 0) { throw new RuntimeException('Blade view compilation failed.'); }
    if (cardCopyRuntime($release) !== $runtime) { throw new RuntimeException('Runtime identity changed during deployment.'); }
    echo "PASS six card wording files installed with public permissions\nPASS Blade views compiled\nPASS environment, cached configuration and storage preserved\nREADY MyGee card wording pages\n";
} catch (Throwable $error) {
    $rollbackFailed = false;
    foreach (array_reverse($published) as $relative) {
        try {
            $destination = $release.'/'.$relative;
            if (is_link($destination) || !is_file($destination) || hash_file('sha256', $destination) !== $files[$relative]) {
                throw new RuntimeException('A deployed file changed during recovery.');
            }
            if ($originals[$relative] === null) {
                if (!unlink($destination)) { throw new RuntimeException('Cannot remove the new card wording asset.'); }
            } else { cardCopyPublish($backup.'/originals/'.$relative, $destination, $originals[$relative]['mode']); }
        } catch (Throwable) { $rollbackFailed = true; }
    }
    if ($published && $kernel) {
        try { if ($kernel->call('view:clear') !== 0) { $rollbackFailed = true; } } catch (Throwable) { $rollbackFailed = true; }
    }
    fwrite(STDERR, 'STOP: '.$error->getMessage()."\n");
    if ($published) { fwrite(STDERR, $rollbackFailed ? "Recovery needs review. Private backup: $backup\n" : "RESTORED the preceding card wording files; application data was preserved.\n"); }
    exit(1);
} finally {
    if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); }
}
