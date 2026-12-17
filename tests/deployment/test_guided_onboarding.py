"""Run the real installer and real scoped migrations against disposable Laravel/SQLite apps."""
from pathlib import Path
import hashlib, json, os, re, shutil, sqlite3, subprocess, tempfile, unittest
ROOT=Path(os.environ.get('MYGEE_RELEASE_ROOT',Path(__file__).resolve().parents[2]))
SCRIPT=ROOT/'scripts/apply-guided-onboarding.php'
def sha(path):return hashlib.sha256(path.read_bytes()).hexdigest() if path.exists() else None
class GuidedInstallerTest(unittest.TestCase):
    def setUp(self):
        self.scratch=tempfile.TemporaryDirectory(prefix='mygee-guided-install-test-')
        self.home=Path(self.scratch.name).resolve();self.app=self.home/'domain/release';self.app.mkdir(parents=True)
        archive=subprocess.Popen(['git','archive','6097c271f7211606924d94ea269517030ef848a7','app','bootstrap','config','database','resources/views','routes','public/css','public/js','artisan','composer.json'],cwd=ROOT,stdout=subprocess.PIPE)
        extracted=subprocess.run(['tar','-x','-C',str(self.app)],stdin=archive.stdout,capture_output=True);archive.stdout.close();self.assertEqual(archive.wait(),0);self.assertEqual(extracted.returncode,0,extracted.stderr)
        self.payload=self.home/'payload';self.payload.mkdir();self.backup=self.home/'private-backups'
        script=SCRIPT.read_text();body=re.search(r'\$files = \[(.*?)\];',script,re.S).group(1)
        self.files=dict(re.findall(r"'([^']+)' => '([a-f0-9]{64})'",body))
        for name,digest in self.files.items():
            self.assertEqual(sha(ROOT/name),digest,name)
            dst=self.payload/name;dst.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(ROOT/name,dst)
        self.vendor=self.app/'vendor';self.vendor.mkdir()
        vendor=str(ROOT/'vendor/autoload.php');base=str(self.app)
        (self.vendor/'autoload.php').write_text("<?php\n$loader=require '"+vendor+"';\n$base='"+base+"';\n$prefixes=['App\\\\'=>$base.'/app/','Database\\\\Factories\\\\'=>$base.'/database/factories/','Database\\\\Seeders\\\\'=>$base.'/database/seeders/'];\nforeach($prefixes as $prefix=>$directory)$loader->setPsr4($prefix,[$directory]);\n$map=[];foreach($loader->getClassMap() as $class=>$path)foreach($prefixes as $prefix=>$directory)if(str_starts_with($class,$prefix)){$candidate=$directory.str_replace('\\\\','/',substr($class,strlen($prefix))).'.php';if(is_file($candidate))$map[$class]=$candidate;break;}\n$loader->addClassMap($map);return $loader;\n")
        self.storage=self.home/'persistent'
        for name in ['framework/views','framework/sessions','framework/cache/data','logs','app/private','app/public']:(self.storage/name).mkdir(parents=True,exist_ok=True)
        (self.storage/'sentinel').write_text('customer uploads stay')
        (self.app/'storage').symlink_to(self.storage,target_is_directory=True)
        (self.app.parent/'public_html').symlink_to(self.app/'public',target_is_directory=True)
        (self.app/'.git').mkdir();(self.app/'.git/HEAD').write_text('server-branch-sentinel')
        self.db=self.home/'database.sqlite';self.db.touch()
        (self.app/'.env').write_text('APP_ENV=testing\nAPP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=\nAPP_URL=http://localhost\nDB_CONNECTION=sqlite\nDB_DATABASE='+str(self.db)+'\nCACHE_STORE=array\nSESSION_DRIVER=array\nMAIL_MAILER=array\nQUEUE_CONNECTION=sync\n')
        (self.app/'app/Providers/AppServiceProvider.php').write_text(r"""<?php namespace App\Providers; class AppServiceProvider extends \Illuminate\Support\ServiceProvider {
          public function register():void{} public function boot():void {
            \Illuminate\Support\Facades\Blade::directive('fixtureFail',function(){
              if(is_file(base_path('fail-view-cache')))throw new \RuntimeException('Fixture-injected Blade compilation failure.');
              return '';
            });
          }
        }""")
        (self.app/'resources/views/fixture-command-check.blade.php').write_text('@fixtureFail')
        seed=self.home/'seed.php';seed.write_text("<?php require '"+str(self.vendor/'autoload.php')+"';$app=require '"+str(self.app/'bootstrap/app.php')+"';$kernel=$app->make(Illuminate\\Contracts\\Console\\Kernel::class);$kernel->bootstrap();if($kernel->call('migrate',['--force'=>true])!==0)exit(8);$p=App\\Models\\Plan::where('slug','free')->firstOrFail();$u=App\\Models\\User::create(['name'=>'Legacy owner','email'=>'legacy@example.test','password'=>'not-live','plan'=>'free','plan_id'=>$p->id,'is_active'=>true]);App\\Models\\Profile::create(['user_id'=>$u->id,'slug'=>'legacy','display_name'=>'Legacy owner','is_published'=>true]);if($kernel->call('config:cache')!==0)exit(9);echo json_encode([base_path(),config('database.default'),config('database.connections.sqlite.database')]);")
        run=subprocess.run(['php',str(seed)],cwd=self.app,capture_output=True,text=True,env=self.env())
        self.assertEqual(run.returncode,0,run.stdout+run.stderr);self.assertEqual(json.loads(run.stdout)[2],str(self.db))
        self.originals={name:(self.app/name).read_bytes() if (self.app/name).exists() else None for name in self.files}
        self.identity=[sha(self.app/'.env'),sha(self.app/'bootstrap/cache/config.php'),(self.app/'.git/HEAD').read_text()]
        with sqlite3.connect(self.db) as db:self.plans_before=db.execute('select id,price,features from plans order by id').fetchall()
    def tearDown(self):self.scratch.cleanup()
    def env(self):
        env=os.environ.copy()
        for key in list(env):
            if key.startswith(('APP_','DB_','VIEW_','SESSION_','CACHE_','MAIL_','QUEUE_')):env.pop(key,None)
        return env
    def run_install(self):return subprocess.run(['php',str(SCRIPT),str(self.app),str(self.payload),str(self.backup)],cwd=self.app,capture_output=True,text=True,env=self.env())
    def preserved(self):
        self.assertEqual(self.identity,[sha(self.app/'.env'),sha(self.app/'bootstrap/cache/config.php'),(self.app/'.git/HEAD').read_text()]);self.assertTrue((self.app/'storage').is_symlink());self.assertEqual((self.storage/'sentinel').read_text(),'customer uploads stay')
    def old_files(self,keep_migrations=False):
        for name,before in self.originals.items():
            if keep_migrations and name.startswith('database/migrations/2026_12_17_'):continue
            self.assertEqual((self.app/name).read_bytes() if (self.app/name).exists() else None,before,name)
    def assert_installed(self):
        for name,digest in self.files.items():self.assertEqual(sha(self.app/name),digest,name);self.assertEqual((self.app/name).stat().st_mode&0o777,0o644)
        self.preserved()
        with sqlite3.connect(self.db) as db:
            free=json.loads(db.execute("select features from plans where slug='free'").fetchone()[0]);self.assertEqual(free,{'link_pages':True})
            self.assertEqual(db.execute('select price from plans order by id').fetchall(),[(p[1],) for p in self.plans_before]);self.assertIsNotNone(db.execute("select onboarding_completed_at from users where email='legacy@example.test'").fetchone()[0]);self.assertEqual(db.execute('select count(*) from booking_services').fetchone()[0],0)
        self.assertFalse((self.storage/'framework/down').exists())
    def test_install_schema_prices_legacy_accounts_private_backup_and_idempotency(self):
        run=self.run_install();self.assertEqual(run.returncode,0,run.stdout+run.stderr);self.assert_installed();backups=list(self.backup.glob('guided-onboarding-*'));self.assertEqual(len(backups),1)
        self.assertEqual(self.backup.stat().st_mode&0o777,0o700)
        for file in self.backup.rglob('*'):
            if file.is_file():self.assertEqual(file.stat().st_mode&0o777,0o600)
        again=self.run_install();self.assertEqual(again.returncode,0,again.stdout+again.stderr);self.assertIn('already installed',again.stdout);self.assertEqual(len(list(self.backup.glob('guided-onboarding-*'))),1)
    def test_partial_file_install_still_runs_scoped_schema(self):
        for name in list(self.files)[:5]:(self.app/name).parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(self.payload/name,self.app/name)
        run=self.run_install();self.assertEqual(run.returncode,0,run.stdout+run.stderr);self.assert_installed()
    def test_view_failure_restores_runtime_and_plan_flags_without_dropping_data(self):
        (self.app/'fail-view-cache').touch();run=self.run_install();self.assertNotEqual(run.returncode,0);self.assertIn('RESTORED',run.stderr);self.old_files(True);self.preserved();self.assertFalse((self.storage/'framework/down').exists())
        with sqlite3.connect(self.db) as db:
            self.assertEqual(db.execute('select id,price,features from plans order by id').fetchall(),self.plans_before);self.assertEqual(db.execute('select count(*) from users').fetchone()[0],1);self.assertEqual(db.execute('select count(*) from bookings').fetchone()[0],0)
        (self.app/'fail-view-cache').unlink();retry=self.run_install();self.assertEqual(retry.returncode,0,retry.stdout+retry.stderr);self.assert_installed()
    def test_migration_command_failure_keeps_old_app_and_availability(self):
        with sqlite3.connect(self.db) as db:db.execute("CREATE TRIGGER fixture_migration_fail BEFORE UPDATE ON users BEGIN SELECT RAISE(ABORT, 'Fixture-injected user migration failure'); END")
        run=self.run_install();self.assertNotEqual(run.returncode,0);self.assertIn('RESTORED',run.stderr);self.old_files(True);self.preserved();self.assertFalse((self.storage/'framework/down').exists())
    def test_payload_corruption_is_rejected_before_changes(self):
        (self.payload/'app/Models/User.php').write_text('corrupt');run=self.run_install();self.assertNotEqual(run.returncode,0);self.assertIn('checksum',run.stderr);self.old_files();self.preserved()
    def test_existing_server_edits_are_rejected_before_changes(self):
        name='app/Models/User.php';(self.app/name).write_bytes(self.originals[name]+b'\nserver customization');self.originals[name]=(self.app/name).read_bytes();run=self.run_install();self.assertNotEqual(run.returncode,0);self.assertIn('server edits',run.stderr);self.old_files();self.preserved()
    def test_symlink_target_is_protected(self):
        name='app/Models/User.php';(self.app/name).unlink();(self.app/name).symlink_to(self.storage/'sentinel');run=self.run_install();self.assertNotEqual(run.returncode,0);self.assertIn('needs review',run.stderr);self.assertEqual((self.storage/'sentinel').read_text(),'customer uploads stay')
    def test_existing_unknown_booking_table_requires_review(self):
        with sqlite3.connect(self.db) as db:db.execute('create table booking_services (sentinel text)')
        run=self.run_install();self.assertNotEqual(run.returncode,0);self.assertIn('schema needs review',run.stderr);self.old_files();self.preserved()
    def test_missing_dependency_stops_before_changes(self):
        (self.app/'public/css/app.css').unlink();run=self.run_install();self.assertNotEqual(run.returncode,0);self.assertIn('dependency',run.stderr);self.old_files();self.preserved()
    def test_existing_maintenance_mode_is_preserved(self):
        (self.storage/'framework/down').write_text(json.dumps({'retry':60,'status':503}))
        run=self.run_install();self.assertEqual(run.returncode,0,run.stdout+run.stderr);self.assertTrue((self.storage/'framework/down').exists());self.preserved()
if __name__=='__main__':unittest.main()
