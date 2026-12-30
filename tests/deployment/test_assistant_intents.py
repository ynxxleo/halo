"""Run the assistant-only installer against disposable hosting-shaped filesystems."""
from pathlib import Path
import hashlib, json, os, re, shutil, subprocess, tempfile, unittest

ROOT = Path(__file__).resolve().parents[2]
SCRIPT = ROOT / 'scripts/apply-assistant-intents.php'
def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest() if path.is_file() else None

class AssistantIntentInstallerTest(unittest.TestCase):
    def setUp(self):
        self.scratch = tempfile.TemporaryDirectory(prefix='mygee-assistant-install-')
        self.home = Path(self.scratch.name).resolve()
        self.app = self.home / 'domain/release'; self.app.mkdir(parents=True)
        source = SCRIPT.read_text()
        self.files = dict(re.findall(r"'([^']+)' => '([a-f0-9]{64})'", re.search(r'\$files = \[(.*?)\];', source, re.S).group(1)))
        self.dependencies = dict(re.findall(r"'([^']+)' => '([a-f0-9]{64})'", re.search(r'\$dependencies = \[(.*?)\];', source, re.S).group(1)))
        self.assertEqual(len(self.files), 2)
        self.payload = self.home / 'payload'; self.payload.mkdir()
        names = list(self.dependencies) + ['app/Http/Controllers/HaloAssistantController.php', 'routes/web.php', 'resources/views/bookings/index.blade.php']
        for name in names:
            target = self.app / name; target.parent.mkdir(parents=True, exist_ok=True)
            target.write_bytes(subprocess.check_output(['git', 'show', '519ca2d:' + name], cwd=ROOT))
        for name, digest in self.files.items():
            self.assertEqual(sha(ROOT / name), digest, name)
            target = self.payload / name; target.parent.mkdir(parents=True, exist_ok=True); shutil.copyfile(ROOT / name, target)
        (self.app / 'public').mkdir(); (self.app.parent / 'public_html').symlink_to(self.app / 'public', target_is_directory=True)
        (self.app / 'artisan').write_text('Do not execute Laravel during this update.')
        (self.app / 'vendor').mkdir(); (self.app / 'vendor/autoload.php').write_text("<?php throw new RuntimeException('Autoload must not run during file deployment.');")
        (self.app / '.env').write_text('fixture environment, unchanged')
        (self.app / 'bootstrap/cache').mkdir(parents=True); (self.app / 'bootstrap/cache/config.php').write_text('fixture cached configuration, unchanged')
        (self.app / '.git/refs/heads').mkdir(parents=True); (self.app / '.git/HEAD').write_text('ref: refs/heads/server\n'); (self.app / '.git/refs/heads/server').write_text('a' * 40 + '\n')
        self.storage = self.home / 'persistent'; self.storage.mkdir(); (self.storage / 'sentinel').write_text('customer uploads stay')
        (self.app / 'storage').symlink_to(self.storage, target_is_directory=True)
        self.backups = self.home / 'private-backups'
        self.before = {name: (self.app / name).read_bytes() if (self.app / name).exists() else None for name in self.files}
        self.identity = [sha(self.app / n) for n in ['.env', 'bootstrap/cache/config.php', '.git/HEAD', '.git/refs/heads/server']]
    def tearDown(self):
        self.scratch.cleanup()
    def run_install(self, script=SCRIPT):
        return subprocess.run(['php', '-d', 'disable_functions=proc_open,exec,shell_exec,system,passthru,popen', str(script), str(self.app), str(self.payload), str(self.backups)], capture_output=True, text=True)
    def preserved(self):
        self.assertEqual(self.identity, [sha(self.app / n) for n in ['.env', 'bootstrap/cache/config.php', '.git/HEAD', '.git/refs/heads/server']])
        self.assertTrue((self.app / 'storage').is_symlink()); self.assertEqual((self.storage / 'sentinel').read_text(), 'customer uploads stay')
    def preceding_files(self):
        for name, content in self.before.items():
            self.assertEqual((self.app / name).read_bytes() if (self.app / name).exists() else None, content, name)
    def test_install_is_scoped_linted_and_idempotent_with_php_subprocesses_disabled(self):
        run = self.run_install(); self.assertEqual(run.returncode, 0, run.stdout + run.stderr)
        for name, digest in self.files.items():
            self.assertEqual(sha(self.app / name), digest); self.assertEqual((self.app / name).stat().st_mode & 0o777, 0o644)
        self.preserved()
        backups = list(self.backups.glob('assistant-intents-*')); self.assertEqual(len(backups), 1)
        self.assertEqual(self.backups.stat().st_mode & 0o777, 0o700)
        for file in self.backups.rglob('*'):
            if file.is_file(): self.assertEqual(file.stat().st_mode & 0o777, 0o600)
        for name, digest in self.dependencies.items(): self.assertEqual(sha(self.app / name), digest)
        again = self.run_install(); self.assertEqual(again.returncode, 0, again.stdout + again.stderr); self.assertIn('already installed', again.stdout)
        self.assertEqual(len(list(self.backups.glob('assistant-intents-*'))), 1)
    def test_previous_assistant_update_can_be_upgraded_without_losing_runtime(self):
        for name in self.files:
            content = subprocess.check_output(['git', 'show', 'c859124:' + name], cwd=ROOT)
            (self.app / name).write_bytes(content)
            self.before[name] = content
        run = self.run_install(); self.assertEqual(run.returncode, 0, run.stdout + run.stderr)
        for name, digest in self.files.items(): self.assertEqual(sha(self.app / name), digest)
        self.preserved()
    def test_corrupt_payload_is_rejected_before_changes(self):
        (self.payload / 'app/Services/AccountBusinessIntents.php').write_text('corrupt')
        run = self.run_install(); self.assertNotEqual(run.returncode, 0); self.assertIn('checksum', run.stderr); self.preceding_files(); self.preserved()
    def test_server_edits_are_rejected_before_changes(self):
        name = 'app/Http/Controllers/HaloAssistantController.php'; (self.app / name).write_bytes(self.before[name] + b'\nserver edit'); self.before[name] = (self.app / name).read_bytes()
        run = self.run_install(); self.assertNotEqual(run.returncode, 0); self.assertIn('server edits', run.stderr); self.preceding_files(); self.preserved()
    def test_ownership_dependency_must_match_supported_release(self):
        (self.app / 'app/Models/User.php').write_text('different ownership implementation')
        run = self.run_install(); self.assertNotEqual(run.returncode, 0); self.assertIn('ownership or entitlement dependency', run.stderr); self.preceding_files(); self.preserved()
    def test_native_booking_route_must_keep_its_plan_guard(self):
        path = self.app / 'routes/web.php'; path.write_text(path.read_text().replace("middleware('plan.feature:bookings')", "middleware('auth')"))
        run = self.run_install(); self.assertNotEqual(run.returncode, 0); self.assertIn('route or plan guard', run.stderr); self.preceding_files(); self.preserved()
    def test_destination_symlink_does_not_overwrite_other_files(self):
        path = self.app / 'app/Http/Controllers/HaloAssistantController.php'; path.unlink(); path.symlink_to(self.storage / 'sentinel')
        run = self.run_install(); self.assertNotEqual(run.returncode, 0); self.assertIn('needs review', run.stderr); self.preserved()
    def test_invalid_php_is_rejected_by_lint_before_any_publication(self):
        name = 'app/Services/AccountBusinessIntents.php'; target = self.payload / name; target.write_text('<?php function broken(')
        script = self.home / 'lint-failure-installer.php'; script.write_text(SCRIPT.read_text().replace(self.files[name], sha(target), 1))
        run = self.run_install(script); self.assertNotEqual(run.returncode, 0); self.assertIn('PHP lint failed', run.stderr); self.preceding_files(); self.preserved()
        self.assertEqual(list(self.backups.glob('assistant-intents-*')), [])
    @unittest.skipIf(os.geteuid() == 0, 'Filesystem permissions cannot inject a publish failure as root.')
    def test_failed_controller_publication_rolls_back_new_service(self):
        directory = self.app / 'app/Http/Controllers'; directory.chmod(0o555)
        try: run = self.run_install()
        finally: directory.chmod(0o755)
        self.assertNotEqual(run.returncode, 0); self.assertIn('RESTORED', run.stderr); self.preceding_files(); self.preserved()
    def test_shared_lock_blocks_changes(self):
        import fcntl
        self.backups.mkdir(mode=0o700)
        with (self.backups / '.contactless-deploy.lock').open('w') as lock:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
            run = self.run_install(); self.assertNotEqual(run.returncode, 0); self.assertIn('Another MyGee deployment', run.stderr); self.preceding_files(); self.preserved()

if __name__ == '__main__': unittest.main()
