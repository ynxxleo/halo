<?php
// CLI-only MyGee utility pages deployment. Never changes Git HEAD or application data.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
umask(0077);

function utilityPagesPublish(string $source, string $destination, int $mode = 0644): void
{
    $temporary = tempnam(dirname($destination), '.mygee-utility-pages-');
    if ($temporary === false) { throw new RuntimeException('Cannot stage a public file.'); }
    try {
        if (!copy($source, $temporary) || !chmod($temporary, $mode) || !rename($temporary, $destination)) {
            throw new RuntimeException('Cannot publish a MyGee utility pages file.');
        }
    } finally { if (is_file($temporary)) { unlink($temporary); } }
}

function utilityPagesGitIdentity(string $release): array
{
    $git = $release.'/.git';
    $pointer = null;
    if (is_file($git)) {
        $pointer = file_get_contents($git);
        if (!preg_match('/^gitdir: (.+)\s*$/D', trim($pointer), $match)) {
            throw new RuntimeException('The existing Git worktree needs review.');
        }
        $git = realpath(str_starts_with($match[1], '/') ? $match[1] : $release.'/'.$match[1]);
    }
    if (!$git || !is_dir($git) || !is_file($git.'/HEAD')) {
        throw new RuntimeException('The existing Git HEAD is required.');
    }
    $head = file_get_contents($git.'/HEAD');
    $common = is_file($git.'/commondir') ? realpath($git.'/'.trim(file_get_contents($git.'/commondir'))) : $git;
    $reference = null;
    if (str_starts_with($head, 'ref: ')) {
        $name = trim(substr($head, 5));
        if (!preg_match('~^refs/[A-Za-z0-9._/-]+$~D', $name) || str_contains($name, '..')) {
            throw new RuntimeException('The existing Git reference needs review.');
        }
        if ($common && is_file($common.'/'.$name)) { $reference = file_get_contents($common.'/'.$name); }
        elseif ($common && is_file($common.'/packed-refs')) {
            foreach (file($common.'/packed-refs', FILE_IGNORE_NEW_LINES) as $line) {
                if (preg_match('/^([a-f0-9]{40,64}) '.preg_quote($name, '/').'$/D', $line, $match)) { $reference = $match[1]; break; }
            }
        }
    }
    return [$pointer, realpath($git), $head, $reference];
}

function utilityPagesRuntime(string $release): array
{
    clearstatcache();
    return [
        hash_file('sha256', $release.'/.env'),
        is_file($release.'/bootstrap/cache/config.php') ? hash_file('sha256', $release.'/bootstrap/cache/config.php') : null,
        is_link($release.'/storage') ? readlink($release.'/storage') : realpath($release.'/storage'),
        utilityPagesGitIdentity($release),
    ];
}

$files = [
    'resources/views/auth/login-otp.blade.php' => '32a278ee4896a9fd26efca78b9b45f9ca4fa7f31bf069fa94bf06ab9cef6f747',
    'resources/views/auth/whatsapp-verify.blade.php' => 'fb7696f0338a973695433d0ccab523060d86a7987414a9427347dff54cbeaa6a',
    'resources/views/auth/whatsapp-login.blade.php' => '154ca629747b571f2dd774cc24079a291ee6822c88ce22fed6c135824dfda312',
    'resources/views/pages/legal.blade.php' => '6cddafac48f84c0e871ebfb1f527d8cf8a5a6f142988fa9dac2be31ee17e36a7',
    'resources/views/partials/utility-verification-panel.blade.php' => '1bc526295c02c15bb662ff0d03051ff7bd5470890dc3f5e283fb9d47e96b89f2',
    'public/css/public-utility-pages.css' => 'da160a4808f5070acead49193d6e601b5cab0fed8fc856bccdf266d4564480cf',
];
$requiredExisting = ['resources/views/auth/login-otp.blade.php', 'resources/views/auth/whatsapp-verify.blade.php', 'resources/views/auth/whatsapp-login.blade.php', 'resources/views/pages/legal.blade.php'];
$baselines = [
    'resources/views/auth/login-otp.blade.php' => ['8314f5572b3ce6fa5122c3ad8d4751576b0aa6f05d4496f88851b75dd75d7eec'],
    'resources/views/auth/whatsapp-verify.blade.php' => ['f45fb21fe0890f002d86a7d3dfd51f616644dc7baf0003f17a4ff69c264974a7'],
    'resources/views/auth/whatsapp-login.blade.php' => ['167678de44c71350a286ae9df0e63de6647372015150391f44d81a9b4ae19aa9'],
    'resources/views/pages/legal.blade.php' => ['bc201397ff1085730936070f9a9a0851e49b1cf1cc8b41ff28b344c6dc1660e2'],
];
$allCurrent = true;
$originals = []; $published = []; $kernel = null; $lock = null; $backup = null;
try {
    if ($argc < 3 || $argc > 4 || PHP_VERSION_ID < 80200) {
        throw new RuntimeException('Use PHP 8.2+: apply-utility-pages.php RELEASE PAYLOAD [PRIVATE_BACKUP_ROOT]');
    }
    $release = realpath($argv[1]); $payload = realpath($argv[2]);
    if (!$release || !$payload || !is_file($release.'/artisan') || !is_file($release.'/vendor/autoload.php') || !is_file($release.'/.env')) {
        throw new RuntimeException('The existing Laravel application and prepared payload are required.');
    }
    if (!is_link($release.'/../public_html') || realpath($release.'/../public_html') !== $release.'/public') {
        throw new RuntimeException('The domain public_html link does not point to this release public directory.');
    }
    require_once $release.'/vendor/autoload.php';
    // Reuse the installed public design; this update changes presentation only.
    foreach (['resources/views/layouts/public-workspace.blade.php', 'public/css/marketing-workspace.css', 'public/js/public-workspace.js', 'public/css/styles.css', 'public/css/app.css', 'public/css/floating-nav.css', 'public/css/site-footer.css', 'public/js/script.js', 'public/js/theme.js', 'resources/views/partials/brand-head.blade.php', 'resources/views/partials/brand-mark.blade.php', 'resources/views/partials/marketing-nav.blade.php', 'resources/views/partials/site-footer.blade.php', 'resources/views/partials/floating-nav.blade.php', 'resources/views/partials/workspace-icon.blade.php', 'resources/views/partials/public-profile-icon.blade.php'] as $dependency) {
        if (!is_file($release.'/'.$dependency) || !is_readable($release.'/'.$dependency)) {
            throw new RuntimeException('Install the public workspace update first; missing dependency: '.$dependency);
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
            if (in_array($relative, $requiredExisting, true)) { throw new RuntimeException('An existing MyGee utility pages file is missing: '.$relative); }
            $originals[$relative] = null;
        }
        if (($originals[$relative]['sha256'] ?? null) !== $expected) { $allCurrent = false; }
    }
    $runtime = utilityPagesRuntime($release);
    if ($allCurrent) {
        echo "PASS these exact MyGee utility pages are already installed\n";
        exit(0);
    }
    $backup = $backupRoot.'/utility-pages-'.gmdate('Ymd\THis\Z').'-'.bin2hex(random_bytes(4));
    if (!mkdir($backup, 0700)) { throw new RuntimeException('Cannot create the private utility pages backup.'); }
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
        utilityPagesPublish($payload.'/'.$relative, $destination);
        $published[] = $relative;
        if (hash_file('sha256', $destination) !== $expected) { throw new RuntimeException('Installed file checksum failed.'); }
    }
    chdir($release);
    $application = require $release.'/bootstrap/app.php';
    $kernel = $application->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();
    if ($kernel->call('view:cache') !== 0) { throw new RuntimeException('Blade view compilation failed.'); }
    if (utilityPagesRuntime($release) !== $runtime) { throw new RuntimeException('Runtime identity changed during deployment.'); }
    echo "PASS six utility page files installed with public permissions\nPASS Blade views compiled\nPASS environment, cached configuration, storage and Git HEAD preserved\nREADY MyGee verification and policy pages\n";
} catch (Throwable $error) {
    $rollbackFailed = false;
    foreach (array_reverse($published) as $relative) {
        try {
            $destination = $release.'/'.$relative;
            if (is_link($destination) || !is_file($destination) || hash_file('sha256', $destination) !== $files[$relative]) {
                throw new RuntimeException('A deployed file changed during recovery.');
            }
            if ($originals[$relative] === null) {
                if (!unlink($destination)) { throw new RuntimeException('Cannot remove the new utility pages asset.'); }
            } else { utilityPagesPublish($backup.'/originals/'.$relative, $destination, $originals[$relative]['mode']); }
        } catch (Throwable) { $rollbackFailed = true; }
    }
    if ($published && $kernel) {
        try { if ($kernel->call('view:clear') !== 0) { $rollbackFailed = true; } } catch (Throwable) { $rollbackFailed = true; }
    }
    fwrite(STDERR, 'STOP: '.$error->getMessage()."\n");
    if ($published) { fwrite(STDERR, $rollbackFailed ? "Recovery needs review. Private backup: $backup\n" : "RESTORED the preceding utility pages files; application data was preserved.\n"); }
    exit(1);
} finally {
    if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); }
}
