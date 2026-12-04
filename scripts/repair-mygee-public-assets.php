<?php
// CLI-only repair of the five public campaign assets and the saved page restore.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
umask(0077);
try {
    if ($argc < 2 || $argc > 3) {
        throw new RuntimeException('Usage: php repair-mygee-public-assets.php RELEASE_DIRECTORY [PAGE_BACKUP_DIRECTORY]');
    }
    $release = realpath($argv[1]);
    if (! $release || ! is_file($release.'/artisan')) {
        throw new RuntimeException('The existing application directory is required.');
    }
    $directories = ['public', 'public/css', 'public/js', 'public/assets', 'public/assets/brand', 'public/assets/brand/nextgen'];
    $assets = ['public/css/mygee-marketing.css', 'public/js/mygee-marketing.js',
        'public/assets/brand/nextgen/mygee-merchant-hero-v1.webp',
        'public/assets/brand/nextgen/mygee-conversation-sculpture-v1.webp',
        'public/assets/brand/nextgen/mygee-tote-brand-v1.webp'];
    foreach ($directories as $relative) {
        if (! is_dir($release.'/'.$relative) || is_link($release.'/'.$relative)) {
            throw new RuntimeException('An expected public directory is unavailable or is a symlink.');
        }
    }
    foreach ($assets as $relative) {
        if (! is_file($release.'/'.$relative) || is_link($release.'/'.$relative)) {
            throw new RuntimeException('An expected public asset is unavailable or is a symlink.');
        }
    }
    $restore = null;
    if (isset($argv[2])) {
        $backup = realpath($argv[2]);
        if (! $backup || ! is_dir($backup) || str_starts_with($backup.'/', $release.'/') || (fileperms($backup) & 0077) !== 0) {
            throw new RuntimeException('The private page backup directory is required.');
        }
        $restore = $backup.'/restore-pages.sh';
        if (! is_file($restore) || is_link($restore) || (fileperms($restore) & 0077) !== 0
            || trim(file_get_contents($backup.'/release-directory.txt')) !== $release) {
            throw new RuntimeException('The private restore script does not match this release.');
        }
        $text = file_get_contents($restore);
        $before = 'tar -xzf "$backup/pages.tar.gz" -C "$release"';
        $after = 'tar -xzpf "$backup/pages.tar.gz" -C "$release"';
        if (substr_count($text, $before) === 1 && substr_count($text, $after) === 0) {
            $updated = str_replace($before, $after, $text);
        } elseif (substr_count($text, $before) === 0 && substr_count($text, $after) === 1) {
            $updated = $text;
        } else {
            throw new RuntimeException('The restore script format needs review.');
        }
    }
    foreach ($directories as $relative) {
        if (! chmod($release.'/'.$relative, 0755)) {
            throw new RuntimeException('Could not set public directory traversal permissions.');
        }
    }
    foreach ($assets as $relative) {
        if (! chmod($release.'/'.$relative, 0644)) {
            throw new RuntimeException('Could not set public asset read permissions.');
        }
    }
    if ($restore && $updated !== $text) {
        $original = $backup.'/restore-pages.before-permission-fix.sh';
        if (file_exists($original) || is_link($original)) {
            if (is_link($original) || file_get_contents($original) !== $text) {
                throw new RuntimeException('The original restore-script backup needs review.');
            }
        } elseif (file_put_contents($original, $text, LOCK_EX) !== strlen($text)) {
            throw new RuntimeException('Could not back up the original private restore script.');
        }
        $temporary = tempnam($backup, '.restore-repair-');
        if (! $temporary) {
            throw new RuntimeException('Could not prepare the private restore-script update.');
        }
        try {
            if (file_put_contents($temporary, $updated, LOCK_EX) !== strlen($updated) || ! chmod($temporary, 0700) || ! rename($temporary, $restore)) {
                throw new RuntimeException('Could not atomically update the private restore script.');
            }
        } finally {
            if (file_exists($temporary)) {
                unlink($temporary);
            }
        }
    }
    echo "PASS public campaign directories 0755 and five assets 0644\n";
    if ($restore) {
        echo "PASS private page restore preserves archived permissions\n";
    }
    echo "No Git checkout, environment update, database change or storage-link change was performed.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'STOP: '.$error->getMessage()."\n");
    exit(1);
}
