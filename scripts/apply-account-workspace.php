<?php
// CLI-only MyGee account workspace deployment. Never changes Git HEAD or application data.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
umask(0077);

function accountWorkspacePublish(string $source, string $destination, int $mode = 0644): void
{
    $temporary = tempnam(dirname($destination), '.mygee-account-workspace-');
    if ($temporary === false) { throw new RuntimeException('Cannot stage a public file.'); }
    try {
        if (!copy($source, $temporary) || !chmod($temporary, $mode) || !rename($temporary, $destination)) {
            throw new RuntimeException('Cannot publish a MyGee account workspace file.');
        }
    } finally { if (is_file($temporary)) { unlink($temporary); } }
}

function accountWorkspaceRuntime(string $release): array
{
    return [
        hash_file('sha256', $release.'/.env'),
        is_file($release.'/bootstrap/cache/config.php') ? hash_file('sha256', $release.'/bootstrap/cache/config.php') : null,
        is_link($release.'/storage') ? readlink($release.'/storage') : realpath($release.'/storage'),
    ];
}

$files = [
    'resources/views/layouts/workspace.blade.php' => 'c17fd07802cb1759c96a7dcaad7fe0b8be7925ab2f8dafad2e3df7620642b5ee',
    'resources/views/layouts/dashboard.blade.php' => 'bad72b9eaa38c3a208be6dc5c626bf4351e5d51cda929f0df06587a94cd730ad',
    'resources/views/pages/commerce.blade.php' => 'd01f547b1ad77014a3c34d21f0988ac9273c143c91ece7439c9ea4a287ac16db',
    'resources/views/pages/whatsapp-ai.blade.php' => '269881727c556bb0c89f7c5515f913a7882f5ad3fae8f14884a6e10bce57a7f9',
    'resources/views/pages/halo-ai.blade.php' => '7930656ee8efb5d2f00c670027b5911d1a2c9f3ec3a5ad02478dd0543b371f85',
    'resources/views/pages/published.blade.php' => '76d687083f02e661860271e872c79152d4f932ecb1e972b8299883108978b73c',
    'public/css/workspace-pages.css' => '85d293355fdd0e58999d93b1a8fd01ce696feb6ac66aee1a2e371582403bf0e8',
    'public/js/workspace-pages.js' => '13b4078d9289112f5f36e958ad16f6fc42c381cc4786dfa3e4306746e74fc5c7',
    'app/Http/Controllers/DashboardController.php' => 'f45ab2a0faaace8527cd54ea44be4ed9f7a569c80ce379da4d1b66662dac7cc5',
    'resources/views/pages/dashboard.blade.php' => '4f0c9b6b966b53a56fa7b505fe045e7c5cefa685513cfcc53220f92102a8ed7e',
    'resources/views/partials/dashboard-assistant.blade.php' => 'e356885106aeeaa8790d3caf480c460ef3026c1cafdd7b7768a702dea72a7001',
    'resources/views/partials/workspace-icon.blade.php' => 'd402d7cf5da9b4a1c188aa9c771a7706b508f8ebb88de4908be991d2187f5b22',
    'public/css/dashboard.css' => '7686e436b0fce1b458daa3d272913b89f67c4d093b4bcde5039be3b3f95512a9',
    'public/js/dashboard.js' => '1525c9709c909257ea28fc016ad0bb1db1ff7de84d87b571559e502b7eea50f6',
];
$requiredExisting = ['resources/views/layouts/dashboard.blade.php', 'resources/views/pages/commerce.blade.php', 'resources/views/pages/whatsapp-ai.blade.php', 'resources/views/pages/halo-ai.blade.php', 'resources/views/pages/published.blade.php', 'app/Http/Controllers/DashboardController.php', 'resources/views/pages/dashboard.blade.php'];
$baselines = [
    'resources/views/layouts/workspace.blade.php' => ['965e3207f198dea90a50ae6bf434cce145156d2c569bf3b71c698288ad6d14fb'],
    'resources/views/layouts/dashboard.blade.php' => ['f43329871b67561da4d0af2f2a61db6428ae72089247bcfd69cf07e7fb88935a'],
    'resources/views/pages/commerce.blade.php' => ['3ca9451d8e89f0197c5bb2b0d02755fb2df92c43922e4c089ceae4825af30b45'],
    'resources/views/pages/whatsapp-ai.blade.php' => ['5c7b3c818f65ded8651305b3ef962adad011a0f65fbccbfbb7043e08384dec05'],
    'resources/views/pages/halo-ai.blade.php' => ['799988ed3b4939ba8db2234a4cab342263499dcfdf62de4b02df958c87b06076'],
    'resources/views/pages/published.blade.php' => ['ac3618f9bc3366ef5a777527a925aae63022a296c17b849c7550d15b8fb754c0'],
    'app/Http/Controllers/DashboardController.php' => ['0dc7a21eebd87bafdcde4d35a35155390a89ead2de4fd01c31c8b7ba4f52694c'],
    'resources/views/pages/dashboard.blade.php' => ['b6c24dadd4f500243eda33a3d9265ebfa5557ead7c5474832133796ae575d4fa'],
    'public/js/dashboard.js' => ['1525c9709c909257ea28fc016ad0bb1db1ff7de84d87b571559e502b7eea50f6'],
];
$allCurrent = true;
$originals = []; $published = []; $kernel = null; $lock = null; $backup = null;
try {
    if ($argc < 3 || $argc > 4 || PHP_VERSION_ID < 80200) {
        throw new RuntimeException('Use PHP 8.2+: apply-account-workspace.php RELEASE PAYLOAD [PRIVATE_BACKUP_ROOT]');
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
            if (in_array($relative, $requiredExisting, true)) { throw new RuntimeException('An existing MyGee account workspace file is missing: '.$relative); }
            $originals[$relative] = null;
        }
        if (($originals[$relative]['sha256'] ?? null) !== $expected) { $allCurrent = false; }
    }
    $runtime = accountWorkspaceRuntime($release);
    if ($allCurrent) {
        echo "PASS this exact MyGee account workspace is already installed\n";
        exit(0);
    }
    $backup = $backupRoot.'/account-workspace-'.gmdate('Ymd\THis\Z').'-'.bin2hex(random_bytes(4));
    if (!mkdir($backup, 0700)) { throw new RuntimeException('Cannot create the private account workspace backup.'); }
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
        accountWorkspacePublish($payload.'/'.$relative, $destination);
        $published[] = $relative;
        if (hash_file('sha256', $destination) !== $expected) { throw new RuntimeException('Installed file checksum failed.'); }
    }
    chdir($release);
    require $release.'/vendor/autoload.php';
    $application = require $release.'/bootstrap/app.php';
    $kernel = $application->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();
    if ($kernel->call('view:cache') !== 0) { throw new RuntimeException('Blade view compilation failed.'); }
    if (accountWorkspaceRuntime($release) !== $runtime) { throw new RuntimeException('Runtime identity changed during deployment.'); }
    echo "PASS fourteen account workspace files installed with public permissions\nPASS Blade views compiled\nPASS environment, cached configuration and storage preserved\nREADY MyGee account workspace pages\n";
} catch (Throwable $error) {
    $rollbackFailed = false;
    foreach (array_reverse($published) as $relative) {
        try {
            $destination = $release.'/'.$relative;
            if (is_link($destination) || !is_file($destination) || hash_file('sha256', $destination) !== $files[$relative]) {
                throw new RuntimeException('A deployed file changed during recovery.');
            }
            if ($originals[$relative] === null) {
                if (!unlink($destination)) { throw new RuntimeException('Cannot remove the new account workspace asset.'); }
            } else { accountWorkspacePublish($backup.'/originals/'.$relative, $destination, $originals[$relative]['mode']); }
        } catch (Throwable) { $rollbackFailed = true; }
    }
    if ($published && $kernel) {
        try { if ($kernel->call('view:clear') !== 0) { $rollbackFailed = true; } } catch (Throwable) { $rollbackFailed = true; }
    }
    fwrite(STDERR, 'STOP: '.$error->getMessage()."\n");
    if ($published) { fwrite(STDERR, $rollbackFailed ? "Recovery needs review. Private backup: $backup\n" : "RESTORED the preceding account workspace files; application data was preserved.\n"); }
    exit(1);
} finally {
    if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); }
}
