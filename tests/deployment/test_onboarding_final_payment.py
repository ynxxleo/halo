"""Run the final-payment installer against real, disposable Laravel/SQLite apps.

Both supported preceding releases are exercised. The newer fixture already has an
active, paid recurring subscriber and an admin-edited annual price; installation
must preserve those records rather than recreating or enrolling them.
"""
from pathlib import Path
import hashlib
import json
import os
import re
import shutil
import sqlite3
import subprocess
import tempfile
import unittest

ROOT = Path(os.environ.get("MYGEE_RELEASE_ROOT", Path(__file__).resolve().parents[2]))
SCRIPT = ROOT / "scripts/apply-onboarding-final-payment.php"
CALLBACK_RELEASE = "4c73efa65a05c91189116c877750d523f690ff44"
SUBSCRIPTION_RELEASE = "62d4885dd9c7bce9490533233154e150f80e913d"
FINAL_RELEASE = "517faedd937c9ea6867e731ed67a684c1257a8b8"
RECURRING_TABLES = ("recurring_plan_prices", "recurring_subscriptions", "recurring_billing_receipts")


def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest() if path.exists() else None


class FinalPaymentInstallerFixture:
    baseline = CALLBACK_RELEASE

    def setUp(self):
        self.scratch = tempfile.TemporaryDirectory(prefix="mygee-final-payment-install-test-")
        self.home = Path(self.scratch.name).resolve()
        self.app = self.home / "domain/release"
        self.app.mkdir(parents=True)
        archive = subprocess.Popen(
            ["git", "archive", self.baseline, "app", "bootstrap", "config", "database",
             "resources/views", "routes", "public/css", "public/js", "artisan", "composer.json"],
            cwd=ROOT, stdout=subprocess.PIPE,
        )
        extracted = subprocess.run(["tar", "-x", "-C", str(self.app)], stdin=archive.stdout, capture_output=True)
        archive.stdout.close()
        self.assertEqual(archive.wait(), 0)
        self.assertEqual(extracted.returncode, 0, extracted.stderr)
        self.payload = self.home / "payload"
        self.payload.mkdir()
        self.backup = self.home / "private-backups"
        script = SCRIPT.read_text()
        body = re.search(r"\$files = \[(.*?)\];", script, re.S).group(1)
        self.files = dict(re.findall(r"'([^']+)' => '([a-f0-9]{64})'", body))
        self.assertEqual(len(self.files), 32, "The final-payment runtime manifest must contain the complete scoped update.")
        migration_body = re.search(r"\$migrations = \[(.*?)\];", script, re.S).group(1)
        self.migrations = re.findall(r"'([^']+\.php)'", migration_body)
        self.assertEqual(len(self.migrations), 3)
        self.selection_migration = next(name for name in self.migrations if "2026_12_18_" not in name)
        self.migration_names = [Path(name).stem for name in self.migrations]
        for name, digest in self.files.items():
            self.assertEqual(sha(ROOT / name), digest, name)
            target = self.payload / name
            target.parent.mkdir(parents=True, exist_ok=True)
            shutil.copyfile(ROOT / name, target)
        self.vendor = self.app / "vendor"
        self.vendor.mkdir()
        vendor = str(ROOT / "vendor/autoload.php")
        base = str(self.app)
        (self.vendor / "autoload.php").write_text(
            "<?php\n$loader=require '" + vendor + "';\n$base='" + base + "';\n"
            "$prefixes=['App\\\\'=>$base.'/app/','Database\\\\Factories\\\\'=>$base.'/database/factories/',"
            "'Database\\\\Seeders\\\\'=>$base.'/database/seeders/'];\n"
            "foreach($prefixes as $prefix=>$directory)$loader->setPsr4($prefix,[$directory]);\n"
            "$map=[];foreach($loader->getClassMap() as $class=>$path)foreach($prefixes as $prefix=>$directory)"
            "if(str_starts_with($class,$prefix)){$candidate=$directory.str_replace('\\\\','/',"
            "substr($class,strlen($prefix))).'.php';if(is_file($candidate))$map[$class]=$candidate;break;}\n"
            "$loader->addClassMap($map);return $loader;\n"
        )
        self.storage = self.home / "persistent"
        for name in ("framework/views", "framework/sessions", "framework/cache/data", "logs", "app/private", "app/public"):
            (self.storage / name).mkdir(parents=True, exist_ok=True)
        (self.storage / "sentinel").write_text("customer uploads stay")
        (self.app / "storage").symlink_to(self.storage, target_is_directory=True)
        (self.app.parent / "public_html").symlink_to(self.app / "public", target_is_directory=True)
        (self.app / ".git").mkdir()
        (self.app / ".git/HEAD").write_text("server-branch-sentinel")
        self.db = self.home / "database.sqlite"
        self.db.touch()
        (self.app / ".env").write_text(
            "APP_ENV=testing\nAPP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=\n"
            "APP_URL=http://localhost\nDB_CONNECTION=sqlite\nDB_DATABASE=" + str(self.db) +
            "\nCACHE_STORE=array\nSESSION_DRIVER=array\nMAIL_MAILER=array\nQUEUE_CONNECTION=sync\n"
        )
        # Any attempt to contact a provider fails the real installer immediately.
        (self.app / "app/Providers/AppServiceProvider.php").write_text(r"""<?php namespace App\Providers;
        class AppServiceProvider extends \Illuminate\Support\ServiceProvider {
            public function register():void {}
            public function boot():void {
                \Illuminate\Support\Facades\Http::preventStrayRequests();
                \Illuminate\Support\Facades\Blade::directive('fixtureFail', function () {
                    if (is_file(base_path('fail-view-cache'))) throw new \RuntimeException('Fixture-injected Blade compilation failure.');
                    return '';
                });
            }
        }""")
        (self.app / "resources/views/fixture-command-check.blade.php").write_text("@fixtureFail")
        seed = self.home / "seed.php"
        seed.write_text(
            "<?php require '" + str(self.vendor / "autoload.php") + "';$app=require '" +
            str(self.app / "bootstrap/app.php") + "';$kernel=$app->make(Illuminate\\Contracts\\Console\\Kernel::class);"
            "$kernel->bootstrap();if($kernel->call('migrate',['--force'=>true])!==0)exit(8);"
            "$p=App\\Models\\Plan::where('slug','glow')->firstOrFail();"
            "$u=App\\Models\\User::create(['name'=>'Legacy owner','email'=>'legacy@example.test',"
            "'password'=>'not-live','plan'=>'glow','plan_id'=>$p->id,'is_active'=>true]);"
            "$u->forceFill(['plan_selected_at'=>'2026-12-01 12:00:00','profile_setup_at'=>'2026-12-01 12:01:00',"
            "'onboarding_completed_at'=>'2026-12-01 12:02:00','onboarding_business_mode'=>'skip'])->save();"
            "App\\Models\\Profile::create(['user_id'=>$u->id,'slug'=>'legacy','display_name'=>'Legacy owner',"
            "'is_published'=>true,'socials'=>['instagram'=>'https://instagram.com/legacy']]);"
            "App\\Models\\PlanSubscription::create(['user_id'=>$u->id,'plan_id'=>$p->id,'status'=>'active',"
            "'amount'=>$p->price,'currency'=>'NGN','payment_reference'=>'legacy-paid-reference',"
            "'starts_at'=>'2026-12-01 12:00:00','ends_at'=>'2027-01-01 12:00:00',"
            "'metadata'=>['billing_interval'=>'month']]);"
            "if($kernel->call('config:cache')!==0)exit(9);"
            "echo json_encode([base_path(),config('database.default'),config('database.connections.sqlite.database')]);"
        )
        run = subprocess.run(["php", str(seed)], cwd=self.app, capture_output=True, text=True, env=self.env())
        self.assertEqual(run.returncode, 0, run.stdout + run.stderr)
        self.assertEqual(json.loads(run.stdout)[2], str(self.db))
        self.originals = {name: (self.app / name).read_bytes() if (self.app / name).exists() else None for name in self.files}
        self.identity = [sha(self.app / ".env"), sha(self.app / "bootstrap/cache/config.php"), (self.app / ".git/HEAD").read_text()]
        with sqlite3.connect(self.db) as db:
            if self.baseline in (SUBSCRIPTION_RELEASE, FINAL_RELEASE):
                self.seed_recurring(db)
            if self.baseline == FINAL_RELEASE:
                db.execute("update users set onboarding_plan_id=(select id from plans where slug='glow'),onboarding_billing_interval='year'")
            tables = ("plans", "users", "profiles", "plan_subscriptions")
            if self.baseline in (SUBSCRIPTION_RELEASE, FINAL_RELEASE):
                tables += RECURRING_TABLES
            self.before = {}
            for table in tables:
                columns = [c[1] for c in db.execute("pragma table_info(" + table + ")")]
                self.before[table] = (columns, db.execute("select " + ",".join(columns) + " from " + table + " order by id").fetchall())
        self.unrelated_migration = "2099_01_01_000000_fixture_must_not_run"
        (self.app / ("database/migrations/" + self.unrelated_migration + ".php")).write_text(
            "<?php throw new RuntimeException('Unrelated pending migrations must not run.');"
        )

    def seed_recurring(self, db):
        plan_id, price = db.execute("select id,price from plans where slug='glow'").fetchone()
        user_id, local_id = db.execute("select user_id,id from plan_subscriptions where payment_reference='legacy-paid-reference'").fetchone()
        db.execute("update plans set annual_price=123456 where id=?", (plan_id,))
        fingerprint = "a" * 64
        db.execute("""insert into recurring_plan_prices
            (plan_id,identity,credential_fingerprint,billing_interval,amount,currency,status,provider_plan_code,provider_plan_id,created_at,updated_at)
            values (?,?,?,?,?,'NGN','ready','PLN_fixture_immutable',41,'2026-12-01 12:00:00','2026-12-01 12:00:00')""",
            (plan_id, "b" * 64, fingerprint, "month", price))
        price_id = db.execute("select last_insert_rowid()").fetchone()[0]
        db.execute("""insert into recurring_subscriptions
            (user_id,plan_subscription_id,plan_id,recurring_plan_price_id,credential_fingerprint,checkout_reference,
             billing_interval,amount,currency,status,provider_plan_code,customer_code,provider_subscription_code,
             initial_paid_at,paid_through_at,next_payment_at,cancelled_at,created_at,updated_at)
            values (?,?,?,?,?,'legacy-paid-reference','month',?,'NGN','active','PLN_fixture_immutable','CUS_fixture',
             'SUB_fixture','2026-12-01 12:00:00','2027-01-01 12:00:00','2027-01-01 12:00:00',null,
             '2026-12-01 12:00:00','2026-12-01 12:00:00')""",
            (user_id, local_id, plan_id, price_id, fingerprint, price))
        recurring_id = db.execute("select last_insert_rowid()").fetchone()[0]
        db.execute("update plan_subscriptions set metadata=? where id=?",
                   (json.dumps({"billing_interval": "month", "recurring": True, "payment_driver": "paystack",
                                "paystack_id": 41, "recurring_subscription_id": recurring_id}), local_id))
        db.execute("""insert into recurring_billing_receipts
            (recurring_subscription_id,credential_fingerprint,kind,invoice_code,transaction_reference,
             provider_subscription_code,provider_plan_code,customer_code,amount,currency,provider_status,
             period_start,period_end,created_at,updated_at)
            values (?,?,'renewal','INV_fixture','fixture-renewal-reference',null,'PLN_fixture_immutable','CUS_fixture',
             ?,'NGN','success','2026-12-01 12:00:00','2027-01-01 12:00:00','2026-12-01 12:00:00','2026-12-01 12:00:00')""",
            (recurring_id, fingerprint, price))

    def tearDown(self):
        self.scratch.cleanup()

    def env(self):
        env = os.environ.copy()
        for key in list(env):
            if key.startswith(("APP_", "DB_", "VIEW_", "SESSION_", "CACHE_", "MAIL_", "QUEUE_")):
                env.pop(key, None)
        return env

    def run_install(self):
        return subprocess.run(["php", str(SCRIPT), str(self.app), str(self.payload), str(self.backup)],
                              cwd=self.app, capture_output=True, text=True, env=self.env())

    def preserved(self):
        self.assertEqual(self.identity, [sha(self.app / ".env"), sha(self.app / "bootstrap/cache/config.php"), (self.app / ".git/HEAD").read_text()])
        self.assertTrue((self.app / "storage").is_symlink())
        self.assertEqual((self.storage / "sentinel").read_text(), "customer uploads stay")

    def old_files(self, keep_migrations=False):
        for name, before in self.originals.items():
            if keep_migrations and name in self.migrations:
                continue
            self.assertEqual((self.app / name).read_bytes() if (self.app / name).exists() else None, before, name)

    def assert_unchanged_data(self, db):
        # Users gain nullable selection fields; compare every preceding column,
        # including the paid plan/access and all saved onboarding state.
        for table, (columns, rows) in self.before.items():
            self.assertEqual(db.execute("select " + ",".join(columns) + " from " + table + " order by id").fetchall(), rows, table)

    def assert_installed(self, maintenance=False):
        for name, digest in self.files.items():
            self.assertEqual(sha(self.app / name), digest, name)
            self.assertEqual((self.app / name).stat().st_mode & 0o777, 0o644)
        self.preserved()
        with sqlite3.connect(self.db) as db:
            self.assert_unchanged_data(db)
            if self.baseline == CALLBACK_RELEASE:
                for price, interval, annual in db.execute("select price,billing_interval,annual_price from plans"):
                    self.assertEqual(annual, 0 if price == 0 else price * 12 if interval == "month" else None)
                for table in RECURRING_TABLES:
                    self.assertEqual(db.execute("select count(*) from " + table).fetchone()[0], 0, table)
            else:
                self.assertEqual(db.execute("select annual_price from plans where slug='glow'").fetchone()[0], 123456)
            self.assertEqual(db.execute("select count(*) from migrations where migration=?", (self.unrelated_migration,)).fetchone()[0], 0)
            placeholders = ",".join("?" for _ in self.migration_names)
            self.assertEqual(db.execute("select count(*) from migrations where migration in (" + placeholders + ")", self.migration_names).fetchone()[0], 3)
            old_user_columns = self.before["users"][0]
            new_columns = [c for c in db.execute("pragma table_info(users)") if c[1] not in old_user_columns]
            self.assertEqual({column[1] for column in new_columns}, {"onboarding_plan_id", "onboarding_billing_interval"} - set(old_user_columns))
            for column in new_columns:
                self.assertEqual(column[3], 0, column[1] + " must be nullable")
                self.assertIsNone(db.execute('select "' + column[1] + '" from users').fetchone()[0], column[1])
        self.assertEqual((self.storage / "framework/down").exists(), maintenance)

    def test_scoped_install_preserves_paid_access_private_backups_and_idempotency(self):
        run = self.run_install()
        self.assertEqual(run.returncode, 0, run.stdout + run.stderr)
        self.assert_installed()
        backups = list(self.backup.glob("onboarding-final-payment-*"))
        self.assertEqual(len(backups), 1)
        self.assertEqual(self.backup.stat().st_mode & 0o777, 0o700)
        for file in self.backup.rglob("*"):
            if file.is_file():
                self.assertEqual(file.stat().st_mode & 0o777, 0o600, str(file))
        plans = json.loads((backups[0] / "plans-before.json").read_text())
        self.assertEqual(next(plan for plan in plans if plan["slug"] == "glow")["price"], 14500)
        again = self.run_install()
        self.assertEqual(again.returncode, 0, again.stdout + again.stderr)
        self.assertIn("already installed", again.stdout)
        self.assertEqual(len(list(self.backup.glob("onboarding-final-payment-*"))), 1)
        self.assert_installed()
        with sqlite3.connect(self.db) as db:
            db.execute("update plans set annual_price=234567 where slug='glow'")
        edited = self.run_install()
        self.assertEqual(edited.returncode, 0, edited.stdout + edited.stderr)
        with sqlite3.connect(self.db) as db:
            self.assertEqual(db.execute("select annual_price from plans where slug='glow'").fetchone()[0], 234567)

    def test_partial_runtime_install_still_runs_only_scoped_schema(self):
        for name in list(self.files)[:5]:
            (self.app / name).parent.mkdir(parents=True, exist_ok=True)
            shutil.copyfile(self.payload / name, self.app / name)
        run = self.run_install()
        self.assertEqual(run.returncode, 0, run.stdout + run.stderr)
        self.assert_installed()

    def test_view_failure_restores_runtime_and_keeps_schema_data_then_retry_succeeds(self):
        (self.app / "fail-view-cache").touch()
        run = self.run_install()
        self.assertNotEqual(run.returncode, 0)
        self.assertIn("RESTORED", run.stderr)
        self.old_files(keep_migrations=True)
        self.preserved()
        self.assertFalse((self.storage / "framework/down").exists())
        with sqlite3.connect(self.db) as db:
            self.assert_unchanged_data(db)
            self.assertEqual(db.execute("select count(*) from migrations where migration=?", (Path(self.selection_migration).stem,)).fetchone()[0], 1)
        (self.app / "fail-view-cache").unlink()
        retry = self.run_install()
        self.assertEqual(retry.returncode, 0, retry.stdout + retry.stderr)
        self.assert_installed()

    def test_partial_additive_selection_migration_is_retryable(self):
        if self.baseline == FINAL_RELEASE:
            self.skipTest("The selection migration is already installed on this baseline.")
        # MySQL can retain the first nullable column when later DDL fails.
        # Simulate that valid additive state without pretending its journal ran.
        with sqlite3.connect(self.db) as db:
            db.execute("ALTER TABLE users ADD COLUMN onboarding_plan_id INTEGER REFERENCES plans(id) ON DELETE SET NULL")
        run = self.run_install()
        self.assertEqual(run.returncode, 0, run.stdout + run.stderr)
        self.assert_installed()
        with sqlite3.connect(self.db) as db:
            selection = [row for row in db.execute("pragma foreign_key_list(users)") if row[3] == "onboarding_plan_id"]
            self.assertEqual(len(selection), 1)
            self.assertEqual((selection[0][2], selection[0][4], selection[0][6]), ("plans", "id", "SET NULL"))

    def test_payload_corruption_is_rejected_before_changes(self):
        (self.payload / "app/Models/User.php").write_text("corrupt")
        run = self.run_install()
        self.assertNotEqual(run.returncode, 0)
        self.assertIn("checksum", run.stderr)
        self.old_files()
        self.preserved()

    def test_existing_server_customizations_are_rejected_before_changes(self):
        name = "app/Models/User.php"
        (self.app / name).write_bytes(self.originals[name] + b"\nserver customization")
        self.originals[name] = (self.app / name).read_bytes()
        run = self.run_install()
        self.assertNotEqual(run.returncode, 0)
        self.assertIn("server edits", run.stderr)
        self.old_files()
        self.preserved()

    def test_symlink_destination_is_protected(self):
        name = "app/Models/User.php"
        (self.app / name).unlink()
        (self.app / name).symlink_to(self.storage / "sentinel")
        run = self.run_install()
        self.assertNotEqual(run.returncode, 0)
        self.assertIn("needs review", run.stderr)
        self.assertEqual((self.storage / "sentinel").read_text(), "customer uploads stay")

    def test_missing_shared_dependency_stops_before_changes(self):
        (self.app / "public/css/app.css").unlink()
        run = self.run_install()
        self.assertNotEqual(run.returncode, 0)
        self.assertIn("dependency", run.stderr)
        self.old_files()
        self.preserved()

    def test_existing_maintenance_mode_is_preserved(self):
        (self.storage / "framework/down").write_text(json.dumps({"retry": 60, "status": 503}))
        run = self.run_install()
        self.assertEqual(run.returncode, 0, run.stdout + run.stderr)
        self.assert_installed(maintenance=True)
        again = self.run_install()
        self.assertEqual(again.returncode, 0, again.stdout + again.stderr)
        self.assertTrue((self.storage / "framework/down").exists())

    def test_shared_lock_blocks_another_deployment_before_changes(self):
        import fcntl
        self.backup.mkdir(mode=0o700)
        with (self.backup / ".contactless-deploy.lock").open("w") as lock:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
            run = self.run_install()
            self.assertNotEqual(run.returncode, 0)
            self.assertIn("Another MyGee deployment", run.stderr)
            self.old_files()
            self.preserved()

    def test_installed_schema_is_checked_before_idempotent_success(self):
        run = self.run_install()
        self.assertEqual(run.returncode, 0, run.stdout + run.stderr)
        with sqlite3.connect(self.db) as db:
            if self.baseline == CALLBACK_RELEASE:
                db.execute("DROP TABLE recurring_billing_receipts")
            else:
                db.execute("ALTER TABLE users DROP COLUMN onboarding_billing_interval")
        again = self.run_install()
        self.assertNotEqual(again.returncode, 0)
        self.assertIn("schema needs review", again.stderr)
        self.preserved()


class FinalPaymentFromCallbackTest(FinalPaymentInstallerFixture, unittest.TestCase):
    baseline = CALLBACK_RELEASE

    def test_migration_failure_restores_old_app_availability_then_retry_succeeds(self):
        with sqlite3.connect(self.db) as db:
            db.execute("CREATE TRIGGER fixture_migration_fail BEFORE UPDATE ON plans BEGIN SELECT RAISE(ABORT, 'Fixture-injected annual migration failure'); END")
        run = self.run_install()
        self.assertNotEqual(run.returncode, 0)
        self.assertIn("RESTORED", run.stderr)
        self.old_files(keep_migrations=True)
        self.preserved()
        self.assertFalse((self.storage / "framework/down").exists())
        with sqlite3.connect(self.db) as db:
            self.assert_unchanged_data(db)
            db.execute("DROP TRIGGER fixture_migration_fail")
        retry = self.run_install()
        self.assertEqual(retry.returncode, 0, retry.stdout + retry.stderr)
        self.assert_installed()

    def test_unknown_preexisting_recurring_schema_requires_review(self):
        with sqlite3.connect(self.db) as db:
            db.execute("create table recurring_plan_prices (sentinel text)")
        run = self.run_install()
        self.assertNotEqual(run.returncode, 0)
        self.assertIn("schema needs review", run.stderr)
        self.old_files()
        self.preserved()


class FinalPaymentFromSubscriptionsTest(FinalPaymentInstallerFixture, unittest.TestCase):
    baseline = SUBSCRIPTION_RELEASE



class SocialFirstFromFinalPaymentTest(FinalPaymentInstallerFixture, unittest.TestCase):
    baseline = FINAL_RELEASE

if __name__ == "__main__":
    unittest.main()
