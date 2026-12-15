<?php
// CLI-only MyGee dashboard workspace deployment. Never changes Git HEAD or application data.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
umask(0077);

function dashboardPublish(string $source, string $destination, int $mode = 0644): void
{
    $temporary = tempnam(dirname($destination), '.mygee-dashboard-');
    if ($temporary === false) { throw new RuntimeException('Cannot stage a public file.'); }
    try {
        if (!copy($source, $temporary) || !chmod($temporary, $mode) || !rename($temporary, $destination)) {
            throw new RuntimeException('Cannot publish a MyGee dashboard file.');
        }
    } finally { if (is_file($temporary)) { unlink($temporary); } }
}

function dashboardRuntime(string $release): array
{
    return [
        hash_file('sha256', $release.'/.env'),
        is_file($release.'/bootstrap/cache/config.php') ? hash_file('sha256', $release.'/bootstrap/cache/config.php') : null,
        is_link($release.'/storage') ? readlink($release.'/storage') : realpath($release.'/storage'),
    ];
}

$files = [
    'public/css/dashboard.css' => '7686e436b0fce1b458daa3d272913b89f67c4d093b4bcde5039be3b3f95512a9',
    'public/js/dashboard.js' => '1525c9709c909257ea28fc016ad0bb1db1ff7de84d87b571559e502b7eea50f6',
    'resources/views/partials/workspace-icon.blade.php' => 'd402d7cf5da9b4a1c188aa9c771a7706b508f8ebb88de4908be991d2187f5b22',
    'resources/views/partials/dashboard-assistant.blade.php' => 'e356885106aeeaa8790d3caf480c460ef3026c1cafdd7b7768a702dea72a7001',
    'resources/views/layouts/workspace.blade.php' => '965e3207f198dea90a50ae6bf434cce145156d2c569bf3b71c698288ad6d14fb',
    'app/Http/Controllers/DashboardController.php' => 'f45ab2a0faaace8527cd54ea44be4ed9f7a569c80ce379da4d1b66662dac7cc5',
    'resources/views/pages/dashboard.blade.php' => '4f0c9b6b966b53a56fa7b505fe045e7c5cefa685513cfcc53220f92102a8ed7e',
];
$requiredExisting = ['app/Http/Controllers/DashboardController.php', 'resources/views/pages/dashboard.blade.php'];
$baselines = [
    'app/Http/Controllers/DashboardController.php' => ['0dc7a21eebd87bafdcde4d35a35155390a89ead2de4fd01c31c8b7ba4f52694c'],
    'resources/views/pages/dashboard.blade.php' => ['b6c24dadd4f500243eda33a3d9265ebfa5557ead7c5474832133796ae575d4fa'],
];
$allCurrent = true;
$originals = []; $published = []; $kernel = null; $lock = null; $backup = null;
try {
    if ($argc < 3 || $argc > 4 || PHP_VERSION_ID < 80200) {
        throw new RuntimeException('Use PHP 8.2+: apply-dashboard.php RELEASE PAYLOAD [PRIVATE_BACKUP_ROOT]');
    }
    $release = realpath($argv[1]); $payload = realpath($argv[2]);
    if (!$release || !$payload || !is_file($release.'/artisan') || !is_file($release.'/vendor/autoload.php') || !is_file($release.'/.env')) {
        throw new RuntimeException('The existing Laravel application and prepared payload are required.');
    }
    if (!is_link($release.'/../public_html') || realpath($release.'/../public_html') !== $release.'/public') {
        throw new RuntimeException('The domain public_html link does not point to this release public directory.');
    }
    // Shared assets are prerequisites only; this deployment never replaces them.
    foreach (['public/css/app.css', 'public/js/halo-ai.js', 'public/js/theme.js', 'resources/views/partials/brand-head.blade.php', 'resources/views/partials/brand-mark.blade.php'] as $dependency) {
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
            if (in_array($relative, $requiredExisting, true)) { throw new RuntimeException('An existing MyGee dashboard file is missing: '.$relative); }
            $originals[$relative] = null;
        }
        if (($originals[$relative]['sha256'] ?? null) !== $expected) { $allCurrent = false; }
    }
    $runtime = dashboardRuntime($release);
    if ($allCurrent) {
        echo "PASS this exact MyGee dashboard workspace is already installed\n";
        exit(0);
    }
    $backup = $backupRoot.'/dashboard-'.gmdate('Ymd\THis\Z').'-'.bin2hex(random_bytes(4));
    if (!mkdir($backup, 0700)) { throw new RuntimeException('Cannot create the private dashboard backup.'); }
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
        dashboardPublish($payload.'/'.$relative, $destination);
        $published[] = $relative;
        if (hash_file('sha256', $destination) !== $expected) { throw new RuntimeException('Installed file checksum failed.'); }
    }
    chdir($release);
    require $release.'/vendor/autoload.php';
    $application = require $release.'/bootstrap/app.php';
    $kernel = $application->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();
    if ($kernel->call('view:cache') !== 0) { throw new RuntimeException('Blade view compilation failed.'); }
    if (dashboardRuntime($release) !== $runtime) { throw new RuntimeException('Runtime identity changed during deployment.'); }
    echo "PASS seven dashboard files installed with public permissions\nPASS Blade views compiled\nPASS environment, cached configuration and storage preserved\nREADY https://mygee.ng/dashboard\n";
} catch (Throwable $error) {
    $rollbackFailed = false;
    foreach (array_reverse($published) as $relative) {
        try {
            $destination = $release.'/'.$relative;
            if (is_link($destination) || !is_file($destination) || hash_file('sha256', $destination) !== $files[$relative]) {
                throw new RuntimeException('A deployed file changed during recovery.');
            }
            if ($originals[$relative] === null) {
                if (!unlink($destination)) { throw new RuntimeException('Cannot remove the new dashboard asset.'); }
            } else { dashboardPublish($backup.'/originals/'.$relative, $destination, $originals[$relative]['mode']); }
        } catch (Throwable) { $rollbackFailed = true; }
    }
    if ($published && $kernel) {
        try { if ($kernel->call('view:clear') !== 0) { $rollbackFailed = true; } } catch (Throwable) { $rollbackFailed = true; }
    }
    fwrite(STDERR, 'STOP: '.$error->getMessage()."\n");
    if ($published) { fwrite(STDERR, $rollbackFailed ? "Recovery needs review. Private backup: $backup\n" : "RESTORED the preceding dashboard files; application data was preserved.\n"); }
    exit(1);
} finally {
    if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); }
}
