<?php

// CLI-only deployment support. Configuration values are written only to private
// backup files; terminal output contains check names and aggregate row counts.
namespace Halo\Deployment;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

final class ReleaseContinuity
{
    public static function option(string $value): string
    {
        if (str_contains($value, "\0")) {
            throw new \RuntimeException('Unsupported database option value.');
        }
        return '"'.strtr($value, ["\\" => "\\\\", '"' => '\\"', "\n" => '\\n', "\r" => '\\r', "\t" => '\\t']).'"';
    }

    public static function environment(string $text, array $values): string
    {
        foreach ($values as $name => $value) {
            $line = $name.'='.json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            $pattern = '/^[ \t]*(?:export[ \t]+)?'.preg_quote($name, '/').'[ \t]*=[^\r\n]*\r?$/m';
            if (preg_match($pattern, $text)) {
                $text = preg_replace_callback($pattern, fn () => $line, $text);
            } else {
                $text = rtrim($text, "\r\n")."\n".$line."\n";
            }
        }
        return $text;
    }

    public static function write(string $path, string $content): void
    {
        $temporary = tempnam(dirname($path), '.halo-private-');
        if ($temporary === false) {
            throw new \RuntimeException('Could not write a private deployment file.');
        }
        try {
            if (! chmod($temporary, 0600) || file_put_contents($temporary, $content, LOCK_EX) !== strlen($content) || ! rename($temporary, $path)) {
                throw new \RuntimeException('Could not write a private deployment file.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    private static function templateManifest(string $path): array
    {
        if (! file_exists($path) && ! is_link($path)) {
            $parent = dirname($path);
            while (! file_exists($parent) && ! is_link($parent)) {
                $parent = dirname($parent);
            }
            if (! is_dir($parent) || ! is_readable($parent) || ! is_executable($parent)) {
                throw new \RuntimeException('STOP: could not inspect the mail template directory.');
            }
            return ['absent' => true];
        }
        if (! is_dir($path) || is_link($path) || ! is_readable($path) || ! is_executable($path)) {
            throw new \RuntimeException('STOP: published mail templates need an explicit preservation plan.');
        }
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
        foreach ($iterator as $file) {
            if ($file->isLink()) {
                throw new \RuntimeException('STOP: published mail template symlinks need an explicit preservation plan.');
            }
            $relative = substr($file->getPathname(), strlen($path) + 1);
            if ($file->isDir()) {
                $files[$relative] = ['type' => 'directory'];
            } elseif ($file->isFile()) {
                $digest = hash_file('sha256', $file->getPathname());
                if ($digest === false) {
                    throw new \RuntimeException('STOP: could not compare published mail templates.');
                }
                $files[$relative] = ['type' => 'file', 'sha256' => $digest];
            } else {
                throw new \RuntimeException('STOP: unsupported published mail template entry.');
            }
        }
        ksort($files);
        return ['files' => $files];
    }

    public static function mailAtSource(array $mail, string $source, string $release): array
    {
        $oldPath = rtrim($source, '/').'/resources/views/vendor/mail';
        $newPath = rtrim($release, '/').'/resources/views/vendor/mail';
        if (($mail['markdown']['paths'] ?? []) !== [$newPath]) {
            return $mail;
        }
        if (self::templateManifest($oldPath) !== self::templateManifest($newPath)) {
            throw new \RuntimeException('STOP: published mail template contents differ between releases.');
        }
        $fallback = '/vendor/laravel/framework/src/Illuminate/Mail/resources/views';
        if (! is_dir($source.$fallback) || ! is_dir($release.$fallback) ||
            self::templateManifest($source.$fallback) !== self::templateManifest($release.$fallback)) {
            throw new \RuntimeException('STOP: fallback mail template contents differ between releases.');
        }
        // Map only Laravel's single release-relative default. All mail
        // credentials, sender fields, themes and other paths remain exact.
        $mail['markdown']['paths'][0] = $oldPath;
        return $mail;
    }

    private static function frameworkRuntime(): array
    {
        return [
            'version' => \Composer\InstalledVersions::getVersion('laravel/framework'),
            'reference' => \Composer\InstalledVersions::getReference('laravel/framework'),
        ];
    }

    public static function identity(?array $db = null, ?callable $lookup = null): array
    {
        $db ??= \Illuminate\Support\Facades\DB::connection()->getConfig();
        $lookup ??= fn (string $key) => config($key);
        $database = [];
        foreach (['driver', 'host', 'port', 'database', 'username', 'password', 'unix_socket', 'prefix', 'charset', 'collation'] as $key) {
            $database[$key] = (string) ($db[$key] ?? '');
        }
        $database['options'] = $db['options'] ?? [];
        $cache = $lookup('cache.stores.'.$lookup('cache.default'));
        if (is_array($cache)) {
            foreach (['path', 'lock_path'] as $path) {
                if (isset($cache[$path])) {
                    $cache[$path] = realpath($cache[$path]) ?: $cache[$path];
                }
            }
        }
        $values = [
            'encryption' => [$lookup('app.key'), $lookup('app.cipher'), $lookup('app.previous_keys')],
            'database' => $database,
            'services' => $lookup('services'),
            'mail' => $lookup('mail'),
            'cache' => [$lookup('cache.default'), $lookup('cache.prefix'), $cache],
            'queue' => [$lookup('queue.default'), $lookup('queue.connections.database.connection'), $lookup('queue.connections.database.table'), $lookup('queue.connections.database.queue')],
            'session' => [$lookup('session.driver'), $lookup('session.encrypt'), $lookup('session.connection'), $lookup('session.table'), $lookup('session.store')],
            'storage' => [$lookup('filesystems.default'), realpath($lookup('filesystems.disks.local.root')), realpath($lookup('filesystems.disks.public.root'))],
        ];
        // Only hashes are retained here. The source archive contains the actual
        // configuration and is itself private, outside all public directories.
        return array_map(fn ($value) => hash('sha256', serialize($value)), $values);
    }

    public static function boot(string $root): void
    {
        chdir($root);
        require $root.'/vendor/autoload.php';
        $app = require $root.'/bootstrap/app.php';
        $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    }

    public static function snapshot(string $source, string $backup): void
    {
        self::boot($source);
        $text = file_get_contents($source.'/.env');
        $env = \Dotenv\Dotenv::parse($text);
        $key = (string) config('app.key');
        if ($key === '' || ! hash_equals($key, (string) ($env['APP_KEY'] ?? ''))) {
            throw new \RuntimeException('STOP: .env encryption key does not match the active runtime.');
        }
        foreach (['local' => 'private', 'public' => 'public'] as $disk => $directory) {
            if (realpath(config('filesystems.disks.'.$disk.'.root')) !== realpath($source.'/storage/app/'.$directory)) {
                throw new \RuntimeException('STOP: nonstandard storage roots require a separate backup plan.');
            }
        }
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($source.'/storage/app', \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isLink() && (! $file->getRealPath() || ! str_starts_with($file->getRealPath(), $source.'/'))) {
                throw new \RuntimeException('STOP: an external upload symlink requires a separate backup.');
            }
        }
        $db = \Illuminate\Support\Facades\DB::connection()->getConfig();
        if (($db['driver'] ?? '') !== 'mysql') {
            throw new \RuntimeException('STOP: this backup procedure requires the existing MySQL connection.');
        }
        if (isset($db['read']) || isset($db['write'])) {
            throw new \RuntimeException('STOP: replicated database connections need a coordinated backup plan.');
        }
        $actual = \Illuminate\Support\Facades\DB::connection()->selectOne('SELECT DATABASE() AS active_database', [], false);
        if ((string) ($actual->active_database ?? '') !== (string) ($db['database'] ?? '')) {
            throw new \RuntimeException('STOP: effective database name does not match the backup target.');
        }
        $nonTransactional = \Illuminate\Support\Facades\DB::select("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' AND ENGINE <> 'InnoDB'");
        if ($nonTransactional !== []) {
            throw new \RuntimeException('STOP: nontransactional tables require a hosting snapshot or write pause.');
        }
        $options = "[client]\n";
        foreach (['host' => 'host', 'port' => 'port', 'user' => 'username', 'password' => 'password', 'socket' => 'unix_socket'] as $option => $name) {
            if (in_array($option, ['user', 'password'], true) || (isset($db[$name]) && (string) $db[$name] !== '')) {
                $options .= $option.'='.self::option((string) ($db[$name] ?? ''))."\n";
            }
        }
        if (defined('PDO::MYSQL_ATTR_SSL_CA') && isset($db['options'][\PDO::MYSQL_ATTR_SSL_CA])) {
            $options .= 'ssl-ca='.self::option($db['options'][\PDO::MYSQL_ATTR_SSL_CA])."\n";
        }
        $name = (string) ($db['database'] ?? '');
        if ($name === '' || str_starts_with($name, '-') || strpbrk($name, "\r\n\0") !== false) {
            throw new \RuntimeException('STOP: unsupported database name.');
        }
        self::write($backup.'/client.cnf', $options);
        self::write($backup.'/database.name', $name."\n");
        self::write($backup.'/source.env', $text);
        self::write($backup.'/continuity.json', json_encode(self::identity(), JSON_THROW_ON_ERROR));
        self::write($backup.'/source.path', $source."\n");
        self::write($backup.'/framework-runtime.json', json_encode(self::frameworkRuntime(), JSON_THROW_ON_ERROR));
        $size = \Illuminate\Support\Facades\DB::selectOne('SELECT COALESCE(SUM(DATA_LENGTH + INDEX_LENGTH), 0) AS bytes FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()');
        self::write($backup.'/database.bytes', (string) (int) $size->bytes."\n");
        echo "PASS active encryption key matches .env\nPASS standard persistent storage\nPASS transactional MySQL tables\n";
        foreach (['users', 'products', 'orders', 'order_items'] as $table) {
            echo $table.': '.\Illuminate\Support\Facades\DB::table($table)->count()." rows\n";
        }
    }

    public static function configure(string $source, string $release, string $backup, string $url): void
    {
        self::boot($source);
        if (parse_url($url, PHP_URL_SCHEME) !== 'https' || ! parse_url($url, PHP_URL_HOST) || parse_url($url, PHP_URL_USER) || parse_url($url, PHP_URL_QUERY) || parse_url($url, PHP_URL_FRAGMENT) || ! in_array(parse_url($url, PHP_URL_PATH), [null, '', '/'], true)) {
            throw new \RuntimeException('STOP: supply an HTTPS origin without credentials or a path.');
        }
        $before = json_decode(file_get_contents($backup.'/continuity.json'), true, flags: JSON_THROW_ON_ERROR);
        if ($before !== self::identity()) {
            throw new \RuntimeException('STOP: the source configuration changed during preparation.');
        }
        if (file_exists($release.'/.env') || is_link($release.'/.env')) {
            throw new \RuntimeException('STOP: the release already has an environment file.');
        }
        $values = [
            'APP_ENV' => 'production', 'APP_DEBUG' => false, 'APP_URL' => rtrim($url, '/'),
            'SESSION_DOMAIN' => 'null', 'SESSION_COOKIE' => 'halo_'.preg_replace('/[^a-z0-9]/i', '_', parse_url($url, PHP_URL_HOST)).'_session',
            'SESSION_SECURE_COOKIE' => true, 'SESSION_HTTP_ONLY' => true,
            'SALES_ASSISTANT_ENABLED' => false, 'SALES_SIMULATOR_ENABLED' => false,
            'SALES_CRON_WORKER' => false, 'DB_QUEUE_RETRY_AFTER' => 240,
            'VIEW_COMPILED_PATH' => $release.'/bootstrap/cache/views',
        ];
        // Preserve SMTP's existing EHLO hostname when APP_URL changes.
        if (config('mail.mailers.smtp.local_domain') !== null) {
            $values['MAIL_EHLO_DOMAIN'] = config('mail.mailers.smtp.local_domain');
        }
        $text = self::environment(file_get_contents($backup.'/source.env'), $values);
        // Parse before writing; never print the resulting environment.
        \Dotenv\Dotenv::parse($text);
        self::write($release.'/.env', $text);
        echo "PASS preserved environment prepared privately\n";
    }

    public static function verify(string $release, string $backup): void
    {
        self::boot($release);
        $before = json_decode(file_get_contents($backup.'/continuity.json'), true, flags: JSON_THROW_ON_ERROR);
        foreach (self::identity() as $group => $identity) {
            $mappedMail = false;
            if ($group === 'mail' && ($before[$group] ?? '') !== $identity && is_file($backup.'/source.path')) {
                $source = rtrim(file_get_contents($backup.'/source.path'), "\r\n");
                if (! is_dir($source) || realpath($source) === realpath($release)) {
                    throw new \RuntimeException('STOP: invalid source reference for mail template comparison.');
                }
                $framework = json_decode(file_get_contents($backup.'/framework-runtime.json'), true, flags: JSON_THROW_ON_ERROR);
                if ($framework !== self::frameworkRuntime()) {
                    throw new \RuntimeException('STOP: Laravel runtime versions differ; review mail rendering first.');
                }
                $mail = self::mailAtSource(config('mail'), $source, $release);
                $identity = hash('sha256', serialize($mail));
                $mappedMail = true;
            }
            if (! isset($before[$group]) || ! hash_equals($before[$group], $identity)) {
                throw new \RuntimeException('STOP: runtime continuity mismatch: '.$group.'.');
            }
            echo 'PASS preserved '.$group.($mappedMail ? ' (default template path mapped; template contents match)' : '')."\n";
        }
        if (! app()->environment('production') || config('app.debug') || config('sales_assistant.enabled') || config('sales_assistant.simulator')) {
            throw new \RuntimeException('STOP: release feature/environment flags are incorrect.');
        }
        \Illuminate\Support\Facades\DB::select('select 1');
        echo "PASS database reachable with preserved settings\nPASS production flags; live assistant activation pending\n";
    }

    public static function sourceReference(string $source, string $backup): void
    {
        $source = realpath($source);
        if ($source === false) {
            throw new \RuntimeException('STOP: existing source folder is missing.');
        }
        self::boot($source);
        $before = json_decode(file_get_contents($backup.'/continuity.json'), true, flags: JSON_THROW_ON_ERROR);
        if ($before !== self::identity()) {
            throw new \RuntimeException('STOP: source settings changed since the backup; refresh preparation first.');
        }
        self::write($backup.'/source.path', $source."\n");
        self::write($backup.'/framework-runtime.json', json_encode(self::frameworkRuntime(), JSON_THROW_ON_ERROR));
        echo "PASS source settings still match the private backup\n";
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    umask(0077);
    try {
        $action = $argv[1] ?? '';
        match ($action) {
            'snapshot' => ReleaseContinuity::snapshot($argv[2], $argv[3]),
            'configure' => ReleaseContinuity::configure($argv[2], $argv[3], $argv[4], $argv[5]),
            'verify' => ReleaseContinuity::verify($argv[2], $argv[3]),
            'source-reference' => ReleaseContinuity::sourceReference($argv[2], $argv[3]),
            default => throw new \RuntimeException('Unknown deployment support action.'),
        };
    } catch (\Throwable $error) {
        // Only our static validation messages may reach the terminal.
        $message = str_starts_with($error->getMessage(), 'STOP:') ? $error->getMessage() : 'STOP: deployment check failed ('.get_class($error).').';
        fwrite(STDERR, $message."\n");
        exit(1);
    }
}
