<?php

namespace Tests\Unit;

use Halo\Deployment\ReleaseContinuity;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../../scripts/release-continuity.php';

class ReleaseContinuityTest extends TestCase
{
    private ?string $templateRoot = null;

    protected function tearDown(): void
    {
        if ($this->templateRoot !== null) {
            $entries = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->templateRoot, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($entries as $entry) {
                if ($entry->isDir() && ! $entry->isLink()) {
                    rmdir($entry->getPathname());
                } else {
                    unlink($entry->getPathname());
                }
            }
            rmdir($this->templateRoot);
        }
        parent::tearDown();
    }

    private function mailFixture(bool $published = false): array
    {
        $this->templateRoot = tempnam(sys_get_temp_dir(), 'halo-mail-test-');
        unlink($this->templateRoot);
        mkdir($this->templateRoot, 0700);
        $source = $this->templateRoot.'/source';
        $release = $this->templateRoot.'/release';
        foreach ([$source, $release] as $root) {
            $fallback = $root.'/vendor/laravel/framework/src/Illuminate/Mail/resources/views';
            mkdir($fallback, 0700, true);
            file_put_contents($fallback.'/message.blade.php', 'identical fallback fixture');
            mkdir($root.'/resources/views', 0700, true);
            if ($published) {
                mkdir($root.'/resources/views/vendor/mail', 0700, true);
                file_put_contents($root.'/resources/views/vendor/mail/header.blade.php', 'identical published fixture');
            }
        }
        $mail = ['default' => 'smtp', 'mailers' => ['smtp' => ['password' => 'fixture-password']], 'from' => ['address' => 'fixture@example.invalid'], 'markdown' => ['theme' => 'default', 'paths' => [$release.'/resources/views/vendor/mail']]];
        $before = $mail;
        $before['markdown']['paths'][0] = $source.'/resources/views/vendor/mail';
        return [$source, $release, $mail, $before];
    }

    public function test_only_the_default_mail_path_is_mapped_when_published_templates_are_absent(): void
    {
        [$source, $release, $mail, $before] = $this->mailFixture();
        $this->assertSame($before, ReleaseContinuity::mailAtSource($mail, $source, $release));
        $this->assertSame($release.'/resources/views/vendor/mail', $mail['markdown']['paths'][0]);
    }

    public function test_identical_published_and_fallback_templates_allow_the_default_path_mapping(): void
    {
        [$source, $release, $mail, $before] = $this->mailFixture(true);
        $this->assertSame($before, ReleaseContinuity::mailAtSource($mail, $source, $release));
    }

    public function test_path_mapping_does_not_hide_changed_mail_credentials_or_sender_settings(): void
    {
        [$source, $release, $mail, $before] = $this->mailFixture();
        foreach (['password', 'sender', 'theme'] as $change) {
            $changed = $mail;
            match ($change) {
                'password' => $changed['mailers']['smtp']['password'] = 'different-password',
                'sender' => $changed['from']['address'] = 'different@example.invalid',
                'theme' => $changed['markdown']['theme'] = 'different',
            };
            $this->assertNotSame(hash('sha256', serialize($before)), hash('sha256', serialize(ReleaseContinuity::mailAtSource($changed, $source, $release))));
        }
    }

    public function test_custom_extra_and_nonstandard_index_mail_paths_remain_strict(): void
    {
        [$source, $release, $mail] = $this->mailFixture();
        foreach ([[$release.'/custom/mail'], [$release.'/resources/views/vendor/mail', $release.'/custom/mail'], [1 => $release.'/resources/views/vendor/mail']] as $paths) {
            $mail['markdown']['paths'] = $paths;
            $this->assertSame($mail, ReleaseContinuity::mailAtSource($mail, $source, $release));
        }
    }

    public function test_changed_published_template_content_blocks_path_mapping(): void
    {
        [$source, $release, $mail] = $this->mailFixture(true);
        file_put_contents($release.'/resources/views/vendor/mail/header.blade.php', 'changed published fixture');
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('published mail template contents differ');
        ReleaseContinuity::mailAtSource($mail, $source, $release);
    }

    public function test_changed_fallback_template_content_blocks_mapping_even_with_the_same_dependencies(): void
    {
        [$source, $release, $mail] = $this->mailFixture();
        file_put_contents($release.'/vendor/laravel/framework/src/Illuminate/Mail/resources/views/message.blade.php', 'changed fallback fixture');
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('fallback mail template contents differ');
        ReleaseContinuity::mailAtSource($mail, $source, $release);
    }

    public function test_a_regular_file_at_the_template_root_is_not_treated_as_absent(): void
    {
        [$source, $release, $mail] = $this->mailFixture();
        mkdir($release.'/resources/views/vendor', 0700);
        file_put_contents($release.'/resources/views/vendor/mail', 'file fixture');
        $this->expectException(\RuntimeException::class);
        ReleaseContinuity::mailAtSource($mail, $source, $release);
    }

    public function test_a_broken_template_symlink_is_not_treated_as_absent(): void
    {
        [$source, $release, $mail] = $this->mailFixture();
        mkdir($release.'/resources/views/vendor', 0700);
        symlink($release.'/missing', $release.'/resources/views/vendor/mail');
        $this->expectException(\RuntimeException::class);
        ReleaseContinuity::mailAtSource($mail, $source, $release);
    }

    public function test_template_tree_symlinks_block_mapping(): void
    {
        [$source, $release, $mail] = $this->mailFixture(true);
        symlink($release.'/missing', $release.'/resources/views/vendor/mail/link');
        $this->expectException(\RuntimeException::class);
        ReleaseContinuity::mailAtSource($mail, $source, $release);
    }

    public function test_an_unreadable_ancestor_is_not_treated_as_an_absent_template_directory(): void
    {
        [$source, $release, $mail] = $this->mailFixture();
        $parent = $release.'/resources/views/vendor';
        mkdir($parent, 0000);
        try {
            if (is_readable($parent)) {
                $this->markTestSkipped('The current user can read directories without read permission.');
            }
            $this->expectException(\RuntimeException::class);
            ReleaseContinuity::mailAtSource($mail, $source, $release);
        } finally {
            chmod($parent, 0700);
        }
    }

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
