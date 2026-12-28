<?php
// CLI-only MyGee public workspace deployment. Never changes Git HEAD or application data.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
umask(0077);

function publicWorkspacePublish(string $source, string $destination, int $mode = 0644): void
{
    $temporary = tempnam(dirname($destination), '.mygee-public-workspace-');
    if ($temporary === false) { throw new RuntimeException('Cannot stage a public file.'); }
    try {
        if (!copy($source, $temporary) || !chmod($temporary, $mode) || !rename($temporary, $destination)) {
            throw new RuntimeException('Cannot publish a MyGee public workspace file.');
        }
    } finally { if (is_file($temporary)) { unlink($temporary); } }
}

function publicWorkspaceRuntime(string $release): array
{
    return [
        hash_file('sha256', $release.'/.env'),
        is_file($release.'/bootstrap/cache/config.php') ? hash_file('sha256', $release.'/bootstrap/cache/config.php') : null,
        is_link($release.'/storage') ? readlink($release.'/storage') : realpath($release.'/storage'),
        is_file($release.'/.git/HEAD') ? hash_file('sha256', $release.'/.git/HEAD') : (is_file($release.'/.git') ? hash_file('sha256', $release.'/.git') : null),
    ];
}

$files = [
    'resources/views/pages/index.blade.php' => '43d209ffa864223fd1418e96912036aee9f881ca957753d4c66a76a90bc1ae4c',
    'resources/views/pages/product.blade.php' => '1cf0e8e9511157a6b43f1db918d21853e03afff8de08b7fd068b71e63b5544ef',
    'resources/views/pages/templates.blade.php' => 'b320f0ecf3e8cafa6ce879fec13d7f63cd181ed5a66ef391b726bf54de624e16',
    'resources/views/pages/pricing.blade.php' => '33e2734b449694bee68f03102ebfcc4c3bedb85f322bcad46ca5463f88cdaca7',
    'resources/views/pages/contactless.blade.php' => 'e6392f5692f17c9f67c4792f255e11d893570a984d12ed7dd917d431195a7bc6',
    'resources/views/pages/contact.blade.php' => '466f0511604ba8efb4f64c18740c85e83da76064bf40e728afb508a11dc364ca',
    'resources/views/partials/contactless-campaign-hero.blade.php' => 'ee7def74eb1fc0aab48039d72a8f7241a5a9c444fd6cfd67365379b7aee15b4b',
    'resources/views/partials/marketing-nav.blade.php' => '6bcc2d12e284ac3420d073c404d6a8f7862bd38cb5bc4f046b45543698f12e84',
    'resources/views/layouts/public-workspace.blade.php' => '84ccb2a1b1fbe3784c014d5c52fb23c8575eee6591a932739b3185ba56ce48c6',
    'public/css/marketing-workspace.css' => 'b0a1616a87340c19cdd14cb1eae2a57cdd610a685a561e053c733af3a6e3532b',
    'public/js/public-workspace.js' => '7121d1e2e16fdb82c348688b757adda761f700b7fbb15c2a9bdb428f2f165e94',
];
$requiredExisting = ['resources/views/pages/index.blade.php', 'resources/views/pages/product.blade.php', 'resources/views/pages/templates.blade.php', 'resources/views/pages/pricing.blade.php', 'resources/views/pages/contactless.blade.php', 'resources/views/pages/contact.blade.php', 'resources/views/partials/contactless-campaign-hero.blade.php', 'resources/views/partials/marketing-nav.blade.php'];
$baselines = [
    'resources/views/pages/index.blade.php' => ['bc38b2d907fc768a670adeaa7d7b2ed52bb6e0ef3f6a827b0a598faa84bac8c2', '48968e93071333a91da6a1000ad18aafc1d4d9108975cbed0f801eabd08535b0'],
    'resources/views/pages/product.blade.php' => ['490a1766673f63fc55b4f02741aa14e52154dc2bb130dfff1fcfeef55e44ceaf'],
    'resources/views/pages/templates.blade.php' => ['8d39b85f1b9d3d5c6444cfcb92b719c156dd24ac08cce341ef320ea17091966a'],
    'resources/views/pages/pricing.blade.php' => ['cd6bcbf3ff373a8cf0b83a37c9cc98aaab4596b944d523777bcbc6e72d0f1aca', '20a6beb346fc13e9b23f73cbeff27abfa0e336fc9c230742c18b12a9b228d00e'],
    'resources/views/pages/contactless.blade.php' => ['47cb52280ef851b0844cbfb97d0f869689a85893bb72f4ed5684106020651bf1', 'a79db76cd0317e4c57ea161952da82e380bcf66529457fd3cae0b5240b745695'],
    'resources/views/pages/contact.blade.php' => ['0a0b762eeb9d9cc55d8a7fa203d122539742f7dd7d774854f4b2970fe6b9e506'],
    'resources/views/partials/contactless-campaign-hero.blade.php' => ['b4863edc5c14864ad0a7257ac5e17d34f28d5f87a37f4cf9533be31aa1dc5e1b', '527980810b05fe8abc3b00bb249ccbea160e7cef59d1f3dd387930021c89c666'],
    'resources/views/partials/marketing-nav.blade.php' => ['deb75189fc1194df69ab53ea24e52cad29eb4f4d688e6d00dac0e65c03b90f40'],
    'public/css/marketing-workspace.css' => ['9416878061537d481aada4bd427920f4d5f49000087588f3056ff25d9da37117'],
    'resources/views/layouts/public-workspace.blade.php' => ['5e8180e7fc7f94cbecef3ee81e6495020c78be3e4d6f5533182e97d28eba1325'],
];
$allCurrent = true;
$originals = []; $published = []; $kernel = null; $lock = null; $backup = null;
try {
    if ($argc < 3 || $argc > 4 || PHP_VERSION_ID < 80200) {
        throw new RuntimeException('Use PHP 8.2+: apply-public-workspace.php RELEASE PAYLOAD [PRIVATE_BACKUP_ROOT]');
    }
    $release = realpath($argv[1]); $payload = realpath($argv[2]);
    if (!$release || !$payload || !is_file($release.'/artisan') || !is_file($release.'/vendor/autoload.php') || !is_file($release.'/.env')) {
        throw new RuntimeException('The existing Laravel application and prepared payload are required.');
    }
    if (!is_link($release.'/../public_html') || realpath($release.'/../public_html') !== $release.'/public') {
        throw new RuntimeException('The domain public_html link does not point to this release public directory.');
    }
    // The design uses the established billing presentation helpers; it must never install their backend implementation.
    require_once $release.'/vendor/autoload.php';
    foreach (['supportsBillingInterval', 'defaultBillingInterval', 'priceForInterval'] as $method) {
        if (!method_exists(\App\Models\Plan::class, $method)) {
            throw new RuntimeException('Install the MyGee onboarding and subscription update before this design update.');
        }
    }
    // Shared assets are prerequisites only; this deployment never replaces them.
    foreach (['public/css/styles.css', 'public/css/app.css', 'public/css/contactless-hero.css', 'public/css/floating-nav.css', 'public/css/plan-billing.css', 'public/css/branding.css', 'public/css/site-footer.css', 'public/js/site-footer.js', 'public/js/script.js', 'public/js/theme.js', 'resources/views/partials/brand-head.blade.php', 'resources/views/partials/brand-mark.blade.php', 'resources/views/partials/site-footer.blade.php', 'resources/views/partials/floating-nav.blade.php', 'resources/views/partials/workspace-icon.blade.php', 'resources/views/partials/public-profile-icon.blade.php', 'public/assets/contactless/mygee-contactless-hero-v1.webp', 'public/assets/contactless/mygee-contactless-hero-v1-960.webp'] as $dependency) {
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
            if (in_array($relative, $requiredExisting, true)) { throw new RuntimeException('An existing MyGee public workspace file is missing: '.$relative); }
            $originals[$relative] = null;
        }
        if (($originals[$relative]['sha256'] ?? null) !== $expected) { $allCurrent = false; }
    }
    $runtime = publicWorkspaceRuntime($release);
    if ($allCurrent) {
        echo "PASS this exact MyGee public workspace is already installed\n";
        exit(0);
    }
    $backup = $backupRoot.'/public-workspace-'.gmdate('Ymd\THis\Z').'-'.bin2hex(random_bytes(4));
    if (!mkdir($backup, 0700)) { throw new RuntimeException('Cannot create the private public workspace backup.'); }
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
        publicWorkspacePublish($payload.'/'.$relative, $destination);
        $published[] = $relative;
        if (hash_file('sha256', $destination) !== $expected) { throw new RuntimeException('Installed file checksum failed.'); }
    }
    chdir($release);
    $application = require $release.'/bootstrap/app.php';
    $kernel = $application->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();
    if ($kernel->call('view:cache') !== 0) { throw new RuntimeException('Blade view compilation failed.'); }
    if (publicWorkspaceRuntime($release) !== $runtime) { throw new RuntimeException('Runtime identity changed during deployment.'); }
    echo "PASS eleven public workspace files installed with public permissions\nPASS Blade views compiled\nPASS environment, cached configuration, storage and Git HEAD preserved\nREADY MyGee public workspace pages\n";
} catch (Throwable $error) {
    $rollbackFailed = false;
    foreach (array_reverse($published) as $relative) {
        try {
            $destination = $release.'/'.$relative;
            if (is_link($destination) || !is_file($destination) || hash_file('sha256', $destination) !== $files[$relative]) {
                throw new RuntimeException('A deployed file changed during recovery.');
            }
            if ($originals[$relative] === null) {
                if (!unlink($destination)) { throw new RuntimeException('Cannot remove the new public workspace asset.'); }
            } else { publicWorkspacePublish($backup.'/originals/'.$relative, $destination, $originals[$relative]['mode']); }
        } catch (Throwable) { $rollbackFailed = true; }
    }
    if ($published && $kernel) {
        try { if ($kernel->call('view:clear') !== 0) { $rollbackFailed = true; } } catch (Throwable) { $rollbackFailed = true; }
    }
    fwrite(STDERR, 'STOP: '.$error->getMessage()."\n");
    if ($published) { fwrite(STDERR, $rollbackFailed ? "Recovery needs review. Private backup: $backup\n" : "RESTORED the preceding public workspace files; application data was preserved.\n"); }
    exit(1);
} finally {
    if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); }
}
