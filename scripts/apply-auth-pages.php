<?php
// CLI-only MyGee authentication layout deployment. Never changes Git HEAD or application data.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
umask(0077);

function authPublish(string $source, string $destination, int $mode = 0644): void
{
    $temporary = tempnam(dirname($destination), '.mygee-auth-');
    if ($temporary === false) { throw new RuntimeException('Cannot stage a public file.'); }
    try {
        if (!copy($source, $temporary) || !chmod($temporary, $mode) || !rename($temporary, $destination)) {
            throw new RuntimeException('Cannot publish a MyGee authentication file.');
        }
    } finally { if (is_file($temporary)) { unlink($temporary); } }
}

function authRuntime(string $release): array
{
    return [
        hash_file('sha256', $release.'/.env'),
        is_file($release.'/bootstrap/cache/config.php') ? hash_file('sha256', $release.'/bootstrap/cache/config.php') : null,
        is_link($release.'/storage') ? readlink($release.'/storage') : realpath($release.'/storage'),
    ];
}

$files = [
    'public/css/auth.css' => '2c41353699ab7f3d7e37b56dacbd56f268b149666e690f43f411268becbba876',
    'resources/views/partials/auth-field-icon.blade.php' => '47298d17999b65693078dbaac31513c64e32a107fec170aa85899fc85ff4cbef',
    'resources/views/partials/auth-brand-panel.blade.php' => '79a482a4d4aa9497fcdb7426fd61296040d62f9fa973e2ac1c41d8acb94a7078',
    'resources/views/layouts/auth.blade.php' => 'bf6ca0d5c2d7cd43f8d8daacd0547b9ce8ff025ce15fd2735d6a325c524150bf',
    'public/js/theme.js' => 'a5c20fcdc4260bf467df87229b21b1e390eaecce13aa74d1954db890e719a244',
    'resources/views/auth/login.blade.php' => '83b4320bf4a61295f1991d89bcb37de5ced7e3b88ca37c33d862ab60dc518088',
    'resources/views/auth/register.blade.php' => '71f30e2f6ad336f597c44854035f869784328dc28773074f0963b982d50ca904',
];
$requiredExisting = ['public/js/theme.js', 'resources/views/auth/login.blade.php', 'resources/views/auth/register.blade.php'];
$baselines = [
    'public/js/theme.js' => ['0f990a3e212a78fea99515b673a07cbb2f40b4ed007e5e4623b176e6e9cc6259'],
    'resources/views/auth/login.blade.php' => ['63e667aeb8fb85b658dc33e5626ed7385bf38ee7066856c98a97bb9c900e5280'],
    'resources/views/auth/register.blade.php' => ['c67556d2be457bbf00d185829faf652aa55b4637e0fcf4765ee94c146db1e46c'],
];
$allCurrent = true;
$originals = []; $published = []; $kernel = null; $lock = null; $backup = null;
try {
    if ($argc < 3 || $argc > 4 || PHP_VERSION_ID < 80200) {
        throw new RuntimeException('Use PHP 8.2+: apply-auth-pages.php RELEASE PAYLOAD [PRIVATE_BACKUP_ROOT]');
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
            if (in_array($relative, $requiredExisting, true)) { throw new RuntimeException('An existing MyGee authentication file is missing: '.$relative); }
            $originals[$relative] = null;
        }
        if (($originals[$relative]['sha256'] ?? null) !== $expected) { $allCurrent = false; }
    }
    $runtime = authRuntime($release);
    if ($allCurrent) {
        echo "PASS these exact MyGee authentication pages are already installed\n";
        exit(0);
    }
    $backup = $backupRoot.'/auth-'.gmdate('Ymd\THis\Z').'-'.bin2hex(random_bytes(4));
    if (!mkdir($backup, 0700)) { throw new RuntimeException('Cannot create the private authentication backup.'); }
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
        authPublish($payload.'/'.$relative, $destination);
        $published[] = $relative;
        if (hash_file('sha256', $destination) !== $expected) { throw new RuntimeException('Installed file checksum failed.'); }
    }
    chdir($release);
    require $release.'/vendor/autoload.php';
    $application = require $release.'/bootstrap/app.php';
    $kernel = $application->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();
    if ($kernel->call('view:cache') !== 0) { throw new RuntimeException('Blade view compilation failed.'); }
    if (authRuntime($release) !== $runtime) { throw new RuntimeException('Runtime identity changed during deployment.'); }
    echo "PASS seven authentication files installed with public permissions\nPASS Blade views compiled\nPASS environment, cached configuration and storage preserved\nREADY https://mygee.ng/\n";
} catch (Throwable $error) {
    $rollbackFailed = false;
    foreach (array_reverse($published) as $relative) {
        try {
            $destination = $release.'/'.$relative;
            if (is_link($destination) || !is_file($destination) || hash_file('sha256', $destination) !== $files[$relative]) {
                throw new RuntimeException('A deployed file changed during recovery.');
            }
            if ($originals[$relative] === null) {
                if (!unlink($destination)) { throw new RuntimeException('Cannot remove the new authentication asset.'); }
            } else { authPublish($backup.'/originals/'.$relative, $destination, $originals[$relative]['mode']); }
        } catch (Throwable) { $rollbackFailed = true; }
    }
    if ($published && $kernel) {
        try { if ($kernel->call('view:clear') !== 0) { $rollbackFailed = true; } } catch (Throwable) { $rollbackFailed = true; }
    }
    fwrite(STDERR, 'STOP: '.$error->getMessage()."\n");
    if ($published) { fwrite(STDERR, $rollbackFailed ? "Recovery needs review. Private backup: $backup\n" : "RESTORED the preceding authentication files; application data was preserved.\n"); }
    exit(1);
} finally {
    if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); }
}
