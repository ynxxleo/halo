<?php

// CLI-only branding update for the already deployed, preserved installation.
// No migrations, account changes, provider calls or legacy environment edits.
use Halo\Deployment\ReleaseContinuity;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__.'/release-continuity.php';
umask(0077);

function brandingRuntime(): string
{
    return hash('sha256', serialize([
        config('app.env'), config('app.debug'), config('app.url'),
        config('session'), config('database.redis.options.prefix'),
        config('view.compiled'), config('sales_assistant'),
    ]));
}

try {
    $release = realpath(__DIR__.'/..');
    ReleaseContinuity::boot($release);
    if (! app()->environment('production') || config('app.debug') || rtrim(config('app.url'), '/') !== 'https://mygee.ng') {
        throw new RuntimeException('STOP: this update requires the deployed production domain configuration.');
    }
    $backup = realpath(trim(file_get_contents($release.'/.deployment-backup-path')));
    if (! $backup || ! is_dir($backup) || (fileperms($backup) & 0077) !== 0 || str_starts_with($backup.'/', $release.'/')) {
        throw new RuntimeException('STOP: the private deployment backup directory is unavailable.');
    }
    $reference = $backup.'/mygee-branding-latest.path';
    $action = $argv[1] ?? '';
    if ($action === 'prepare') {
        $text = file_get_contents($release.'/.env');
        $env = Dotenv\Dotenv::parse($text);
        if (! config('app.key') || ! hash_equals((string) config('app.key'), (string) ($env['APP_KEY'] ?? ''))) {
            throw new RuntimeException('STOP: the existing environment encryption key differs from the active key.');
        }
        $snapshot = $backup.'/branding-'.gmdate('Ymd\THis\Z').'-'.bin2hex(random_bytes(4));
        if (! mkdir($snapshot, 0700)) {
            throw new RuntimeException('STOP: could not create the private branding backup.');
        }
        ReleaseContinuity::write($snapshot.'/original.env', $text);
        $expected = ReleaseContinuity::identity();
        $mail = config('mail');
        $mail['from']['name'] = 'MyGee';
        $expected['mail'] = hash('sha256', serialize($mail));
        $expected['branding_runtime'] = brandingRuntime();
        ReleaseContinuity::write($snapshot.'/expected.json', json_encode($expected, JSON_THROW_ON_ERROR));
        ReleaseContinuity::write($reference, $snapshot."\n");
        $updated = ReleaseContinuity::environment($text, [
            'APP_NAME' => 'MyGee', 'MAIL_FROM_NAME' => 'MyGee',
            // Pin active namespaces, including defaults derived from APP_NAME.
            'CACHE_PREFIX' => config('cache.prefix'),
            'REDIS_PREFIX' => config('database.redis.options.prefix'),
            'SESSION_COOKIE' => config('session.cookie'),
        ]);
        Dotenv\Dotenv::parse($updated);
        ReleaseContinuity::write($release.'/.env', $updated);
        echo "PASS private branding backup; display names updated and active namespaces preserved\n";
    } elseif (in_array($action, ['verify', 'restore'], true)) {
        $snapshot = realpath(trim(file_get_contents($reference)));
        if (! $snapshot || dirname($snapshot) !== $backup || ! str_starts_with(basename($snapshot), 'branding-')) {
            throw new RuntimeException('STOP: invalid private branding backup reference.');
        }
        if ($action === 'restore') {
            ReleaseContinuity::write($release.'/.env', file_get_contents($snapshot.'/original.env'));
            echo "RESTORED pre-branding environment; rebuild the configuration cache\n";
            exit;
        }
        $expected = json_decode(file_get_contents($snapshot.'/expected.json'), true, flags: JSON_THROW_ON_ERROR);
        $current = ReleaseContinuity::identity();
        $current['branding_runtime'] = brandingRuntime();
        if ($expected !== $current || config('app.name') !== 'MyGee' || config('mail.from.name') !== 'MyGee') {
            throw new RuntimeException('STOP: branding configuration changed settings beyond the approved display names.');
        }
        Illuminate\Support\Facades\DB::select('select 1');
        echo "PASS MyGee application and mail names\nPASS preserved encryption, database, services, mail transport, cache, queues, sessions, storage and feature flags\n";
    } else {
        throw new RuntimeException('STOP: use prepare, verify or restore.');
    }
} catch (Throwable $error) {
    $message = str_starts_with($error->getMessage(), 'STOP:') ? $error->getMessage() : 'STOP: branding check failed ('.get_class($error).').';
    fwrite(STDERR, $message."\n");
    exit(1);
}
