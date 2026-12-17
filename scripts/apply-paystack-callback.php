<?php
// CLI-only, two-file callback repair. Does not bootstrap Laravel or contact Paystack.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
umask(0077);

function callbackRepairPublish(string $source, string $destination, int $mode = 0644, ?string $checksum = null): void
{
    $temporary = tempnam(dirname($destination), '.mygee-paystack-callback-');
    if ($temporary === false) { throw new RuntimeException('Cannot stage the callback repair.'); }
    try {
        if (!copy($source, $temporary) || ($checksum !== null && hash_file('sha256', $temporary) !== $checksum) || !chmod($temporary, $mode) || !rename($temporary, $destination)) {
            throw new RuntimeException('Cannot publish the callback repair.');
        }
    } finally { if (is_file($temporary)) { unlink($temporary); } }
}

function callbackRepairDirectories(string $root, string $relative, string $kind): void
{
    $directory = $root;
    foreach (explode('/', dirname($relative)) as $part) {
        $directory .= '/'.$part;
        if (is_link($directory) || !is_dir($directory)) {
            throw new RuntimeException('A '.$kind.' directory needs review: '.$relative);
        }
    }
}

function callbackRepairGitIdentity(string $release): array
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

function callbackRepairRuntime(string $release): array
{
    clearstatcache();
    return [
        hash_file('sha256', $release.'/.env'),
        is_file($release.'/bootstrap/cache/config.php') ? hash_file('sha256', $release.'/bootstrap/cache/config.php') : null,
        is_link($release.'/storage') ? readlink($release.'/storage') : realpath($release.'/storage'),
        callbackRepairGitIdentity($release),
    ];
}

// Keep service first: its new method is compatible with the preceding controller.
$files = [
    'app/Services/PaystackService.php' => 'f39e49064efc0c84754d7d15255f9239c46fa9baf0c133c94e7bde109dabd0e3',
    'app/Http/Controllers/PaystackController.php' => '589d7d627a3bd24907ed4a4a7247c27329b167861ad06aeec49ea5b50a18e7c5',
];
$baselines = [
    'app/Services/PaystackService.php' => ['a96d4596f60d1c3076ac95d73c6370d8f3ba6ed59e72d99f92cffa5cf0d408c4'],
    'app/Http/Controllers/PaystackController.php' => ['118847b10378cf80ef73b315f5f56226f4553d212f29bc9f5d0cde976409beca'],
];
$originals = []; $published = []; $lock = null; $backup = null;
try {
    if ($argc < 3 || $argc > 4 || PHP_VERSION_ID < 80200) {
        throw new RuntimeException('Use PHP 8.2+: apply-paystack-callback.php RELEASE PAYLOAD [PRIVATE_BACKUP_ROOT]');
    }
    $release = realpath($argv[1]); $payload = realpath($argv[2]);
    if (!$release || !$payload || $release === $payload || !is_file($release.'/artisan') || !is_file($release.'/vendor/autoload.php') || !is_file($release.'/.env') || !is_dir($release.'/storage')) {
        throw new RuntimeException('The existing Laravel application and separate prepared payload are required.');
    }
    if (!is_link($release.'/../public_html') || realpath($release.'/../public_html') !== $release.'/public') {
        throw new RuntimeException('The domain public_html link does not point to this release public directory.');
    }
    $dependency = 'app/Models/User.php';
    callbackRepairDirectories($release, $dependency, 'dependency');
    if (is_link($release.'/'.$dependency) || !is_file($release.'/'.$dependency) || !preg_match('/function\s+onboardingNextRoute\s*\(/', file_get_contents($release.'/'.$dependency))) {
        throw new RuntimeException('Deploy guided onboarding first: User::onboardingNextRoute is required.');
    }
    $allCurrent = true;
    foreach ($files as $relative => $expected) {
        callbackRepairDirectories($payload, $relative, 'payload');
        callbackRepairDirectories($release, $relative, 'destination');
        $source = $payload.'/'.$relative; $destination = $release.'/'.$relative;
        if (!preg_match('/^[a-f0-9]{64}$/D', $expected) || is_link($source) || !is_file($source) || hash_file('sha256', $source) !== $expected) {
            throw new RuntimeException('Payload checksum failed: '.$relative);
        }
        // Parse PHP without loading the app, executing source, or using provider keys.
        token_get_all(file_get_contents($source), TOKEN_PARSE);
        if (is_link($destination) || !is_file($destination)) {
            throw new RuntimeException('An existing destination file needs review: '.$relative);
        }
        $current = hash_file('sha256', $destination);
        if (!in_array($current, array_merge($baselines[$relative], [$expected]), true)) {
            throw new RuntimeException('Existing server edits must be reviewed before replacement: '.$relative);
        }
        $originals[$relative] = ['mode' => fileperms($destination) & 0777, 'sha256' => $current];
        if ($current !== $expected) { $allCurrent = false; }
    }
    $runtime = callbackRepairRuntime($release);
    $backupRoot = $argv[3] ?? rtrim((string)getenv('HOME'), '/').'/halo-deployment-backups';
    if (!$backupRoot || !str_starts_with($backupRoot, '/')) { throw new RuntimeException('An absolute private backup directory is required.'); }
    $directory = '';
    foreach (explode('/', trim($backupRoot, '/')) as $part) {
        if ($part === '' || $part === '.' || $part === '..') { throw new RuntimeException('The private backup path needs review.'); }
        $directory .= '/'.$part;
        if (is_link($directory) || (file_exists($directory) && !is_dir($directory))) { throw new RuntimeException('The private backup directory needs review.'); }
    }
    if (str_starts_with($backupRoot.'/', $release.'/') || str_starts_with($backupRoot.'/', $payload.'/')) { throw new RuntimeException('Backups must be outside the application and payload.'); }
    if (!is_dir($backupRoot) && !mkdir($backupRoot, 0700, true)) { throw new RuntimeException('Cannot prepare the private backup directory.'); }
    $backupRoot = realpath($backupRoot);
    if (!$backupRoot || str_starts_with($backupRoot.'/', $release.'/') || str_starts_with($backupRoot.'/', $payload.'/') || !chmod($backupRoot, 0700)) {
        throw new RuntimeException('Backups must be private and outside the application and payload.');
    }
    $lockPath = $backupRoot.'/.contactless-deploy.lock';
    if (is_link($lockPath) || (file_exists($lockPath) && !is_file($lockPath))) { throw new RuntimeException('The deployment lock needs review.'); }
    $lock = fopen($lockPath, 'c');
    if (!$lock || !chmod($lockPath, 0600) || !flock($lock, LOCK_EX | LOCK_NB)) { throw new RuntimeException('Another MyGee deployment is running.'); }
    // Recheck after taking the shared lock; no earlier check authorizes a changed file.
    foreach ($originals as $relative => $original) {
        if (is_link($release.'/'.$relative) || hash_file('sha256', $release.'/'.$relative) !== $original['sha256']) { throw new RuntimeException('An application file changed while acquiring the deployment lock.'); }
    }
    if (callbackRepairRuntime($release) !== $runtime) { throw new RuntimeException('Runtime identity changed before deployment.'); }
    if ($allCurrent) {
        echo "PASS this exact Paystack callback repair is already installed\n";
        exit(0);
    }
    $backup = $backupRoot.'/paystack-callback-'.gmdate('Ymd\THis\Z').'-'.bin2hex(random_bytes(4));
    if (!mkdir($backup, 0700)) { throw new RuntimeException('Cannot create the private callback backup.'); }
    foreach ($originals as $relative => $original) {
        $saved = $backup.'/originals/'.$relative;
        if (!is_dir(dirname($saved)) && !mkdir(dirname($saved), 0700, true)) { throw new RuntimeException('Cannot prepare the callback backup.'); }
        if (!copy($release.'/'.$relative, $saved) || !chmod($saved, 0600) || hash_file('sha256', $saved) !== $original['sha256']) { throw new RuntimeException('The original file backup failed.'); }
    }
    $manifest = ['release' => $release, 'files' => $originals, 'payload_sha256' => $files];
    if (file_put_contents($backup.'/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)) === false || !chmod($backup.'/manifest.json', 0600)) { throw new RuntimeException('Cannot save the private callback backup manifest.'); }
    echo 'PASS private backup: '.$backup."\n";
    foreach ($files as $relative => $expected) {
        callbackRepairDirectories($release, $relative, 'destination');
        if (is_link($release.'/'.$relative) || hash_file('sha256', $release.'/'.$relative) !== $originals[$relative]['sha256']) { throw new RuntimeException('An application file changed during deployment.'); }
        callbackRepairPublish($payload.'/'.$relative, $release.'/'.$relative, 0644, $expected);
        $published[] = $relative;
        if (hash_file('sha256', $release.'/'.$relative) !== $expected) { throw new RuntimeException('Installed file checksum failed.'); }
    }
    foreach ($files as $relative => $expected) {
        if (is_link($release.'/'.$relative) || hash_file('sha256', $release.'/'.$relative) !== $expected) { throw new RuntimeException('An installed callback file changed during deployment.'); }
    }
    if (callbackRepairRuntime($release) !== $runtime) { throw new RuntimeException('Runtime identity changed during deployment.'); }
    echo "PASS two Paystack callback files installed\nPASS environment, cached configuration, storage and Git HEAD preserved\nPASS no database, migrations, provider requests or cache changes\nREADY Paystack callback repair\n";
} catch (Throwable $error) {
    $rollbackFailed = false;
    foreach (array_reverse($published) as $relative) {
        try {
            callbackRepairDirectories($release, $relative, 'destination');
            $destination = $release.'/'.$relative;
            if (is_link($destination) || !is_file($destination) || hash_file('sha256', $destination) !== $files[$relative]) { throw new RuntimeException('A deployed file changed during recovery.'); }
            callbackRepairPublish($backup.'/originals/'.$relative, $destination, $originals[$relative]['mode'], $originals[$relative]['sha256']);
        } catch (Throwable) { $rollbackFailed = true; }
    }
    fwrite(STDERR, 'STOP: '.$error->getMessage()."\n");
    if ($published) { fwrite(STDERR, $rollbackFailed ? "Recovery needs review. Private backup: $backup\n" : "RESTORED the preceding Paystack callback files; application data was preserved.\n"); }
    exit(1);
} finally {
    if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); }
}
