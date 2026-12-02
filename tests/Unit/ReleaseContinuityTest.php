<?php

namespace Tests\Unit;

use Halo\Deployment\ReleaseContinuity;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../../scripts/release-continuity.php';

class ReleaseContinuityTest extends TestCase
{
    public function test_private_mysql_options_escape_control_characters_and_quotes(): void
    {
        $this->assertSame('"a\\\\b\\"c\\nd\\re\\tf#;"', ReleaseContinuity::option("a\\b\"c\nd\re\tf#;"));
    }

    public function test_private_mysql_options_reject_nul_bytes(): void
    {
        $this->expectException(\RuntimeException::class);
        ReleaseContinuity::option("invalid\0value");
    }

    public function test_environment_update_preserves_multiline_credentials_and_interpolation(): void
    {
        $source = "APP_URL=https://old.example\nAPP_DEBUG=true\nDB_PASSWORD=\"line1\nline2#secret\"\nMAIL_FROM_NAME=\"\${APP_NAME}\"\n";
        $result = ReleaseContinuity::environment($source, ['APP_URL' => 'https://new.example', 'APP_DEBUG' => false, 'SESSION_DOMAIN' => 'null']);
        $this->assertStringContainsString("DB_PASSWORD=\"line1\nline2#secret\"\n", $result);
        $this->assertStringContainsString('MAIL_FROM_NAME="${APP_NAME}"', $result);
        $parsed = \Dotenv\Dotenv::parse($result);
        $this->assertSame('https://new.example', $parsed['APP_URL']);
        $this->assertSame('false', $parsed['APP_DEBUG']);
        $this->assertSame('null', $parsed['SESSION_DOMAIN']);
        $this->assertSame("line1\nline2#secret", $parsed['DB_PASSWORD']);
    }

    public function test_environment_update_replaces_duplicate_exported_and_crlf_values(): void
    {
        $result = ReleaseContinuity::environment("export APP_URL = https://old.example\r\nAPP_URL=https://duplicate.example\r\n", ['APP_URL' => 'https://new.example']);
        $this->assertSame(2, substr_count($result, 'https://new.example'));
        $this->assertStringNotContainsString('old.example', $result);
        $this->assertStringNotContainsString('duplicate.example', $result);
        $this->assertSame('https://new.example', \Dotenv\Dotenv::parse($result)['APP_URL']);
    }

    public function test_private_files_are_written_without_group_or_public_permissions(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'halo-private-test-');
        try {
            ReleaseContinuity::write($path, 'private-test-fixture');
            clearstatcache(true, $path);
            $this->assertSame(0600, fileperms($path) & 0777);
            $this->assertSame('private-test-fixture', file_get_contents($path));
        } finally {
            unlink($path);
        }
    }

    public function test_runtime_continuity_detects_changed_database_credentials_and_encryption_keys(): void
    {
        $values = ['app.key' => 'fixture-key-one', 'filesystems.disks.local.root' => sys_get_temp_dir(), 'filesystems.disks.public.root' => sys_get_temp_dir()];
        $lookup = fn ($key) => $values[$key] ?? null;
        $database = ['driver' => 'mysql', 'database' => 'fixture', 'password' => 'fixture-password-one'];
        $before = ReleaseContinuity::identity($database, $lookup);
        $database['password'] = 'fixture-password-two';
        $changed = ReleaseContinuity::identity($database, $lookup);
        $this->assertNotSame($before['database'], $changed['database']);
        $this->assertSame($before['encryption'], $changed['encryption']);
        $values['app.key'] = 'fixture-key-two';
        $changedKey = ReleaseContinuity::identity($database, fn ($key) => $values[$key] ?? null);
        $this->assertNotSame($before['encryption'], $changedKey['encryption']);
    }

    public function test_runtime_continuity_accepts_storage_and_cache_symlinks_to_the_same_persistent_files(): void
    {
        $root = tempnam(sys_get_temp_dir(), 'halo-path-test-');
        unlink($root);
        mkdir($root, 0700);
        mkdir($root.'/actual', 0700);
        symlink($root.'/actual', $root.'/alias');
        try {
            $values = [
                'cache.default' => 'file',
                'cache.stores.file' => ['path' => $root.'/actual', 'lock_path' => $root.'/actual'],
                'filesystems.disks.local.root' => $root.'/actual',
                'filesystems.disks.public.root' => $root.'/actual',
            ];
            $before = ReleaseContinuity::identity([], fn ($key) => $values[$key] ?? null);
            $values['cache.stores.file'] = ['path' => $root.'/alias', 'lock_path' => $root.'/alias'];
            $values['filesystems.disks.local.root'] = $root.'/alias';
            $values['filesystems.disks.public.root'] = $root.'/alias';
            $this->assertSame($before, ReleaseContinuity::identity([], fn ($key) => $values[$key] ?? null));
        } finally {
            unlink($root.'/alias');
            rmdir($root.'/actual');
            rmdir($root);
        }
    }
}
