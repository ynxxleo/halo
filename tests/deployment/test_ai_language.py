"""Exercise the real scoped installer on disposable, hosting-shaped Laravel apps."""
from pathlib import Path
import fcntl
import hashlib
import json
import os
import re
import shutil
import sqlite3
import subprocess
import tempfile
import unittest


ROOT = Path(os.environ.get('MYGEE_RELEASE_ROOT', Path(__file__).resolve().parents[2]))
SCRIPT = ROOT / 'scripts/apply-ai-language.php'
BASELINE = 'be80daf26ad35c51ea432e7ac87de01366bd85d2'
MIGRATION = '2026_12_30_000001_add_language_preference_to_sales_settings'


def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest() if path.is_file() else None


class AiLanguageInstallerTest(unittest.TestCase):
    def setUp(self):
        self.scratch = tempfile.TemporaryDirectory(prefix='mygee-ai-language-install-')
        self.home = Path(self.scratch.name).resolve()
        self.app = self.home / 'domain/release'
        self.app.mkdir(parents=True)
        archive = subprocess.Popen(
            ['git', 'archive', BASELINE, 'app', 'bootstrap', 'config', 'database',
             'resources/views', 'routes', 'public/css', 'public/js', 'artisan', 'composer.json'],
            cwd=ROOT, stdout=subprocess.PIPE)
        extracted = subprocess.run(['tar', '-x', '-C', str(self.app)], stdin=archive.stdout, capture_output=True)
        archive.stdout.close()
        self.assertEqual(archive.wait(), 0)
        self.assertEqual(extracted.returncode, 0, extracted.stderr)
        source = SCRIPT.read_text()
        match = re.search(r'\$files\s*=\s*\[(.*?)\];', source, re.S)
        self.assertIsNotNone(match, 'Installer must declare its exact payload manifest.')
        self.files = dict(re.findall(r"'([^']+)'\s*=>\s*'([a-f0-9]{64})'", match.group(1)))
        self.assertTrue({'app/Http/Controllers/HaloAssistantController.php', 'app/Services/AccountAssistantLanguage.php', 'public/js/halo-ai.js', 'resources/views/partials/account-ai-language.blade.php', 'routes/web.php', 'database/migrations/' + MIGRATION + '.php'}.issubset(self.files), 'The cumulative payload must include the owner chat, visible control and language schema.')
        dependencies = re.search(r'\$dependencies\s*=\s*\[(.*?)\];', source, re.S)
        self.dependencies = dict(re.findall(r"'([^']+)'\s*=>\s*'([a-f0-9]{64})'", dependencies.group(1))) if dependencies else {}
        self.assertTrue(self.dependencies, 'Ownership/provider dependencies must be pinned.')
        self.payload = self.home / 'payload'
        self.payload.mkdir()
        self.backup = self.home / 'private-backups'
        for name, digest in self.files.items():
            self.assertEqual(sha(ROOT / name), digest, name)
            target = self.payload / name
            target.parent.mkdir(parents=True, exist_ok=True)
            shutil.copyfile(ROOT / name, target)

        vendor = self.app / 'vendor'
        vendor.mkdir()
        # Composer's shared vendor directory otherwise resolves App classes from the real workspace.
        (vendor / 'autoload.php').write_text("<?php\n$loader=require " + json.dumps(str(ROOT / 'vendor/autoload.php')) + ";\n$base=" + json.dumps(str(self.app)) + r""";
$prefixes=['App\\'=>$base.'/app/','Database\\Factories\\'=>$base.'/database/factories/','Database\\Seeders\\'=>$base.'/database/seeders/'];
foreach($prefixes as $prefix=>$directory)$loader->setPsr4($prefix,[$directory]);
$map=[];foreach($loader->getClassMap() as $class=>$path)foreach($prefixes as $prefix=>$directory)if(str_starts_with($class,$prefix)){$candidate=$directory.str_replace('\\','/',substr($class,strlen($prefix))).'.php';if(is_file($candidate))$map[$class]=$candidate;break;}
$loader->addClassMap($map);return $loader;
""")
        self.storage = self.home / 'persistent'
        for name in ['framework/views', 'framework/sessions', 'framework/cache/data', 'logs', 'app/private', 'app/public']:
            (self.storage / name).mkdir(parents=True, exist_ok=True)
        (self.storage / 'sentinel').write_text('customer uploads stay')
        (self.app / 'storage').symlink_to(self.storage, target_is_directory=True)
        (self.app.parent / 'public_html').symlink_to(self.app / 'public', target_is_directory=True)
        (self.app / '.git/refs/heads').mkdir(parents=True)
        (self.app / '.git/HEAD').write_text('ref: refs/heads/server\n')
        (self.app / '.git/refs/heads/server').write_text('a' * 40 + '\n')
        self.db = self.home / 'database.sqlite'
        self.db.touch()
        (self.app / '.env').write_text(
            'APP_ENV=testing\nAPP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=\n'
            'APP_URL=http://localhost\nDB_CONNECTION=sqlite\nDB_DATABASE=' + str(self.db) + '\n'
            'CACHE_STORE=database\nSESSION_DRIVER=array\nMAIL_MAILER=array\nQUEUE_CONNECTION=database\n'
            'SALES_QUEUE_CONNECTION=database\nSALES_AI_PROVIDER=mock\nSALES_PAYMENT_PROVIDER=mock\nSALES_WHATSAPP_PROVIDER=mock\n')
        (self.app / 'app/Providers/AppServiceProvider.php').write_text(r"""<?php namespace App\Providers;
class AppServiceProvider extends \Illuminate\Support\ServiceProvider {
 public function register():void{}
 public function boot():void{
  \Illuminate\Support\Facades\Http::preventStrayRequests();
  \Illuminate\Support\Facades\DB::listen(function($query){
   if(preg_match('/alter table.*sales_settings/i',$query->sql)&&str_contains($query->sql,'language_preference')){
    file_put_contents(base_path('fixture-migration-runtime'),hash_file('sha256',base_path('app/Models/SalesAssistant/Settings.php')));
   }
  });
  \Illuminate\Support\Facades\Blade::directive('fixtureFail',function(){
   if(is_file(base_path('fail-view-cache')))throw new \RuntimeException('Fixture-injected Blade compilation failure.');
   return '';
  });
 }
}
""")
        (self.app / 'resources/views/fixture-command-check.blade.php').write_text('@fixtureFail')
        seeded = self.php(r"""
if($kernel->call('migrate',['--force'=>true])!==0)exit(8);
foreach(['professional','pidgin'] as $i=>$tone){
 $u=App\Models\User::create(['name'=>'Fictional owner '.$i,'email'=>'owner'.$i.'@example.test','password'=>'fixture-only','is_active'=>true]);
 App\Models\SalesAssistant\Settings::create(['user_id'=>$u->id,'tone'=>$tone,'response_length'=>'short','instructions'=>'Keep fictional business tone '.$i,'enabled'=>true,'auto_orders'=>true,'auto_payments'=>true]);
}
if($kernel->call('config:cache')!==0)exit(9);
echo json_encode([base_path(),config('database.connections.sqlite.database'),config('cache.default')]);
""")
        self.assertEqual(seeded.returncode, 0, seeded.stdout + seeded.stderr)
        self.assertEqual(json.loads(seeded.stdout), [str(self.app), str(self.db), 'database'])
        self.originals = {name: (self.app / name).read_bytes() if (self.app / name).exists() else None for name in self.files}
        self.identity = [sha(self.app / name) for name in ['.env', 'bootstrap/cache/config.php', '.git/HEAD', '.git/refs/heads/server']]
        with sqlite3.connect(self.db) as db:
            self.settings_columns = [row[1] for row in db.execute('pragma table_info(sales_settings)')]
            self.settings_before = db.execute('select * from sales_settings order by id').fetchall()
            self.accounts_before = db.execute('select * from users order by id').fetchall()
            self.migrations_before = db.execute('select * from migrations order by id').fetchall()
        self.unrelated_migration = '2099_01_01_000000_fixture_must_not_run'
        (self.app / ('database/migrations/' + self.unrelated_migration + '.php')).write_text("<?php throw new RuntimeException('Unrelated pending migrations must not run.');")

    def tearDown(self):
        self.scratch.cleanup()

    def env(self):
        environment = os.environ.copy()
        for key in list(environment):
            if key.startswith(('APP_', 'DB_', 'VIEW_', 'SESSION_', 'CACHE_', 'MAIL_', 'QUEUE_', 'SALES_', 'OPENAI_', 'PAYSTACK_')):
                environment.pop(key, None)
        return environment

    def php(self, body):
        script = self.home / 'fixture-command.php'
        script.write_text('<?php require ' + json.dumps(str(self.app / 'vendor/autoload.php')) + ';$app=require ' + json.dumps(str(self.app / 'bootstrap/app.php')) + ';$kernel=$app->make(Illuminate\\Contracts\\Console\\Kernel::class);$kernel->bootstrap();' + body)
        return subprocess.run(['php', str(script)], cwd=self.app, capture_output=True, text=True, env=self.env())

    def run_install(self):
        return subprocess.run(
            ['php', '-d', 'disable_functions=proc_open,exec,shell_exec,system,passthru,popen',
             str(SCRIPT), str(self.app), str(self.payload), str(self.backup)],
            cwd=self.app, capture_output=True, text=True, env=self.env(), timeout=35)

    def preserved(self):
        self.assertEqual(self.identity, [sha(self.app / name) for name in ['.env', 'bootstrap/cache/config.php', '.git/HEAD', '.git/refs/heads/server']])
        self.assertTrue((self.app / 'storage').is_symlink())
        self.assertEqual((self.storage / 'sentinel').read_text(), 'customer uploads stay')
        with sqlite3.connect(self.db) as db:
            self.assertEqual(db.execute('select * from users order by id').fetchall(), self.accounts_before)
            self.assertEqual(db.execute('select ' + ','.join(self.settings_columns) + ' from sales_settings order by id').fetchall(), self.settings_before)
            self.assertEqual(db.execute('select count(*) from migrations where migration=?', (self.unrelated_migration,)).fetchone()[0], 0)
            self.assertEqual(db.execute('select count(*) from jobs').fetchone()[0], 0)

    def preceding_files(self, keep_migration=False):
        for name, before in self.originals.items():
            if keep_migration and name == 'database/migrations/' + MIGRATION + '.php':
                continue
            self.assertEqual((self.app / name).read_bytes() if (self.app / name).exists() else None, before, name)

    def installed(self, maintenance=False):
        for name, digest in self.files.items():
            self.assertEqual(sha(self.app / name), digest, name)
            self.assertEqual((self.app / name).stat().st_mode & 0o777, 0o644, name)
        self.preserved()
        self.assertEqual((self.app / 'fixture-migration-runtime').read_text(), hashlib.sha256(self.originals['app/Models/SalesAssistant/Settings.php']).hexdigest(), 'Schema must migrate while the preceding Settings runtime is still installed.')
        self.assertEqual((self.storage / 'framework/down').exists(), maintenance)
        with sqlite3.connect(self.db) as db:
            self.assertEqual(db.execute('select count(*) from migrations where migration=?', (MIGRATION,)).fetchone()[0], 1)
            self.assertEqual(db.execute('select count(*) from migrations').fetchone()[0], len(self.migrations_before) + 1)
            self.assertEqual(db.execute('select language_preference from sales_settings order by id').fetchall(), [('en',), ('pcm',)])
            column = next(row for row in db.execute('pragma table_info(sales_settings)') if row[1] == 'language_preference')
            self.assertEqual(column[3], 1)
            self.assertEqual(column[4].strip("'\""), 'en')
            self.assertEqual(db.execute("select count(*) from cache where key like '%illuminate:queue:restart'").fetchone()[0], 1)
            self.assertEqual(db.execute("select count(*) from cache_locks where key like '%sales:cron-worker'").fetchone()[0], 0)

    def test_install_scoped_defaults_backfill_private_backup_and_idempotence(self):
        run = self.run_install()
        self.assertEqual(run.returncode, 0, run.stdout + run.stderr)
        self.installed()
        backups = [path for path in self.backup.iterdir() if path.is_dir()]
        self.assertEqual(len(backups), 1)
        self.assertEqual(self.backup.stat().st_mode & 0o777, 0o700)
        for path in self.backup.rglob('*'):
            if path.is_file():
                self.assertEqual(path.stat().st_mode & 0o777, 0o600)
        with sqlite3.connect(self.db) as db:
            db.execute("update sales_settings set language_preference=case tone when 'pidgin' then 'en' else 'auto' end")
        again = self.run_install()
        self.assertEqual(again.returncode, 0, again.stdout + again.stderr)
        self.assertIn('already installed', again.stdout)
        self.assertEqual(len([path for path in self.backup.iterdir() if path.is_dir()]), 1)
        with sqlite3.connect(self.db) as db:
            self.assertEqual(db.execute('select language_preference from sales_settings order by id').fetchall(), [('auto',), ('en',)])
        self.preserved()

    def test_view_compilation_failure_restores_runtime_retains_schema_then_retry(self):
        (self.app / 'fail-view-cache').touch()
        run = self.run_install()
        self.assertNotEqual(run.returncode, 0)
        self.assertIn('RESTORED', run.stderr)
        self.preceding_files(keep_migration=True)
        self.preserved()
        self.assertFalse((self.storage / 'framework/down').exists())
        with sqlite3.connect(self.db) as db:
            self.assertEqual(db.execute('select language_preference from sales_settings order by id').fetchall(), [('en',), ('pcm',)])
            self.assertEqual(db.execute('select count(*) from migrations where migration=?', (MIGRATION,)).fetchone()[0], 1)
            self.assertEqual(db.execute("select count(*) from cache_locks where key like '%sales:cron-worker'").fetchone()[0], 0, 'A failed install must release its own worker lock before allowing retry.')
        (self.app / 'fail-view-cache').unlink()
        retry = self.run_install()
        self.assertEqual(retry.returncode, 0, retry.stdout + retry.stderr)
        self.installed()

    def test_upgrade_from_first_customer_language_install_preserves_saved_choice(self):
        old_commit = '4f9487070df41105eb2d8cb5c5d4fad80a7ebab4'
        old_script = self.home / 'old-language-helper.php'
        old_source = subprocess.check_output(['git', 'show', old_commit + ':scripts/apply-ai-language.php'], cwd=ROOT)
        old_script.write_bytes(old_source)
        old_files = dict(re.findall(r"'([^']+)' => '([a-f0-9]{64})'", re.search(r'\$files = \[(.*?)\];', old_source.decode(), re.S).group(1)))
        old_payload = self.home / 'old-payload'
        for name in old_files:
            target = old_payload / name
            target.parent.mkdir(parents=True, exist_ok=True)
            target.write_bytes(subprocess.check_output(['git', 'show', old_commit + ':' + name], cwd=ROOT))
        first = subprocess.run(['php', '-d', 'disable_functions=proc_open,exec,shell_exec,system,passthru,popen', str(old_script), str(self.app), str(old_payload), str(self.backup)], cwd=self.app, capture_output=True, text=True, env=self.env())
        self.assertEqual(first.returncode, 0, first.stdout + first.stderr)
        with sqlite3.connect(self.db) as db:
            db.execute("update sales_settings set language_preference='auto' where id=(select min(id) from sales_settings)")
        run = self.run_install()
        self.assertEqual(run.returncode, 0, run.stdout + run.stderr)
        for name, digest in self.files.items():
            self.assertEqual(sha(self.app / name), digest, name)
        self.preserved()
        with sqlite3.connect(self.db) as db:
            self.assertEqual(db.execute('select language_preference from sales_settings order by id').fetchall(), [('auto',), ('pcm',)])
            self.assertEqual(db.execute('select count(*) from migrations where migration=?', (MIGRATION,)).fetchone()[0], 1)

    def test_older_owner_controller_and_missing_native_intent_service_can_be_upgraded(self):
        name = 'app/Http/Controllers/HaloAssistantController.php'
        (self.app / name).write_bytes(subprocess.check_output(['git', 'show', '519ca2d:' + name], cwd=ROOT))
        (self.app / 'app/Services/AccountBusinessIntents.php').unlink()
        run = self.run_install()
        self.assertEqual(run.returncode, 0, run.stdout + run.stderr)
        self.installed()

    def test_corrupt_payload_is_rejected_before_changes(self):
        (self.payload / 'app/Services/SalesAssistant/LanguagePolicy.php').write_text('corrupt')
        run = self.run_install()
        self.assertNotEqual(run.returncode, 0)
        self.assertIn('checksum', run.stderr.lower())
        self.preceding_files()
        self.preserved()

    def test_unknown_server_edits_are_rejected_before_changes(self):
        name = 'app/Models/SalesAssistant/Settings.php'
        (self.app / name).write_bytes(self.originals[name] + b'\nserver customization')
        self.originals[name] = (self.app / name).read_bytes()
        run = self.run_install()
        self.assertNotEqual(run.returncode, 0)
        self.assertIn('server edits', run.stderr)
        self.preceding_files()
        self.preserved()

    def test_active_worker_lock_blocks_changes_without_releasing_its_lock(self):
        claim = self.php("$lock=Illuminate\\Support\\Facades\\Cache::lock('sales:cron-worker',300);if(!$lock->get())exit(8);echo $lock->owner();")
        self.assertEqual(claim.returncode, 0, claim.stdout + claim.stderr)
        with sqlite3.connect(self.db) as db:
            before = db.execute("select key,owner,expiration from cache_locks where key like '%sales:cron-worker'").fetchall()
        run = self.run_install()
        self.assertNotEqual(run.returncode, 0)
        self.assertRegex(run.stderr.lower(), r'worker|processing')
        self.preceding_files()
        self.preserved()
        self.assertFalse((self.storage / 'framework/down').exists())
        with sqlite3.connect(self.db) as db:
            self.assertEqual(db.execute("select key,owner,expiration from cache_locks where key like '%sales:cron-worker'").fetchall(), before)

    def test_existing_maintenance_is_preserved(self):
        content = json.dumps({'retry': 60, 'status': 503, 'fixture': 'preexisting maintenance'})
        (self.storage / 'framework/down').write_text(content)
        run = self.run_install()
        self.assertEqual(run.returncode, 0, run.stdout + run.stderr)
        self.installed(maintenance=True)
        self.assertEqual((self.storage / 'framework/down').read_text(), content)

    def test_missing_dependency_blocks_changes(self):
        (self.app / next(iter(self.dependencies))).unlink()
        run = self.run_install()
        self.assertNotEqual(run.returncode, 0)
        self.assertRegex(run.stderr.lower(), r'dependency|missing')
        self.preceding_files()
        self.preserved()

    def test_changed_dependency_blocks_changes(self):
        name = next(iter(self.dependencies))
        (self.app / name).write_bytes((self.app / name).read_bytes() + b'\nfixture dependency edit')
        run = self.run_install()
        self.assertNotEqual(run.returncode, 0)
        self.assertIn('dependency', run.stderr.lower())
        self.preceding_files()
        self.preserved()

    def test_destination_symlink_cannot_overwrite_customer_file(self):
        name = 'app/Models/SalesAssistant/Settings.php'
        (self.app / name).unlink()
        (self.app / name).symlink_to(self.storage / 'sentinel')
        run = self.run_install()
        self.assertNotEqual(run.returncode, 0)
        self.assertRegex(run.stderr.lower(), r'review|symlink')
        self.preserved()

    def test_public_html_must_point_at_selected_release(self):
        (self.app.parent / 'public_html').unlink()
        (self.app.parent / 'public_html').symlink_to(self.storage, target_is_directory=True)
        run = self.run_install()
        self.assertNotEqual(run.returncode, 0)
        self.assertIn('public_html', run.stderr)
        self.preceding_files()
        self.preserved()

    def test_partial_schema_without_migration_record_is_refused(self):
        with sqlite3.connect(self.db) as db:
            db.execute("alter table sales_settings add column language_preference varchar(8) not null default 'en'")
        run = self.run_install()
        self.assertNotEqual(run.returncode, 0)
        self.assertRegex(run.stderr.lower(), r'schema|migration.*review')
        self.preceding_files()
        self.preserved()
        self.assertFalse((self.storage / 'framework/down').exists())
        with sqlite3.connect(self.db) as db:
            self.assertEqual(db.execute('select count(*) from migrations where migration=?', (MIGRATION,)).fetchone()[0], 0)

    def test_other_deployment_shared_lock_blocks_changes(self):
        self.backup.mkdir(mode=0o700)
        with (self.backup / '.contactless-deploy.lock').open('w') as lock:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
            run = self.run_install()
        self.assertNotEqual(run.returncode, 0)
        self.assertIn('Another MyGee deployment', run.stderr)
        self.preceding_files()
        self.preserved()


if __name__ == '__main__':
    unittest.main()
