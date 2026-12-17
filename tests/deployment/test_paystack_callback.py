"""Run the real two-file callback installer against disposable, inert releases.

Only old baseline hashes are replaced with fixture hashes. Payload hashes stay
the production values. No Laravel source, database or provider code is executed.
"""
import fcntl
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import tempfile
import unittest

ROOT = Path(os.environ.get("MYGEE_RELEASE_ROOT", Path(__file__).resolve().parents[2]))
HELPER = ROOT / "scripts/apply-paystack-callback.php"


def sha(value):
    return hashlib.sha256(value).hexdigest()


class PaystackCallbackInstallerTest(unittest.TestCase):
    def setUp(self):
        self.scratch = tempfile.TemporaryDirectory(prefix="mygee-paystack-callback-test-")
        self.home = Path(self.scratch.name).resolve()
        self.app = self.home / "domain/release"
        self.payload = self.home / "payload"
        self.backups = self.home / "backups"
        self.script = self.home / "apply-paystack-callback.php"
        source = HELPER.read_text()
        manifest = re.search(r"\$files = \[(.*?)\];", source, re.S).group(1)
        self.files = dict(re.findall(r"'([^']+)' => '([a-f0-9]{64})'", manifest))
        self.assertEqual(list(self.files), ["app/Services/PaystackService.php", "app/Http/Controllers/PaystackController.php"])
        self.old = {name: ("<?php // Preceding callback fixture: " + name + "\n").encode() for name in self.files}
        fixture_baselines = ["    '" + name + "' => ['" + sha(data) + "']," for name, data in self.old.items()]
        source = re.sub(r"\$baselines = \[.*?\];", lambda _: "$baselines = [\n" + "\n".join(fixture_baselines) + "\n];", source, count=1, flags=re.S)
        self.script.write_text(source)
        for directory in ["vendor", "bootstrap/cache", ".git/refs/heads", "public", "app/Models"]:
            (self.app / directory).mkdir(parents=True, exist_ok=True)
        (self.app / "artisan").write_text("<?php throw new Exception('Never bootstrap Laravel');")
        (self.app / "vendor/autoload.php").write_text("<?php throw new Exception('Never load vendor');")
        (self.app / ".git/HEAD").write_text("ref: refs/heads/production\n")
        (self.app / ".git/refs/heads/production").write_text("0" * 40 + "\n")
        (self.app / ".env").write_text("SECRET_SENTINEL=never-print\n")
        (self.app / "bootstrap/cache/config.php").write_text("<?php return ['sentinel' => true];")
        (self.app / "app/Models/User.php").write_text("<?php class User { public function onboardingNextRoute() {} }")
        self.persistent = self.home / "persistent"
        self.persistent.mkdir()
        (self.persistent / "customer-upload").write_text("keep")
        (self.app / "storage").symlink_to(self.persistent, target_is_directory=True)
        (self.app.parent / "public_html").symlink_to(self.app / "public", target_is_directory=True)
        for name, expected in self.files.items():
            data = (ROOT / name).read_bytes()
            self.assertEqual(sha(data), expected, "Refresh payload checksum: " + name)
            (self.payload / name).parent.mkdir(parents=True, exist_ok=True)
            (self.payload / name).write_bytes(data)
            (self.app / name).parent.mkdir(parents=True, exist_ok=True)
            (self.app / name).write_bytes(self.old[name])
            (self.app / name).chmod(0o640)
        self.runtime = self.runtime_snapshot()

    def tearDown(self):
        self.scratch.cleanup()

    def apply(self):
        return subprocess.run(["php", str(self.script), str(self.app), str(self.payload), str(self.backups)], capture_output=True, text=True)

    def runtime_snapshot(self):
        result = {name: (self.app / name).read_bytes() for name in [".env", ".git/HEAD", ".git/refs/heads/production", "bootstrap/cache/config.php", "artisan", "vendor/autoload.php", "app/Models/User.php"]}
        result["storage-target"] = str((self.app / "storage").resolve())
        result["upload"] = (self.persistent / "customer-upload").read_bytes()
        return result

    def assertRuntime(self):
        self.assertEqual(self.runtime_snapshot(), self.runtime)
        self.assertTrue((self.app / "storage").is_symlink())
        self.assertFalse((self.app / "storage/framework/down").exists())

    def assertIntact(self):
        for name, data in self.old.items():
            self.assertEqual((self.app / name).read_bytes(), data)
            self.assertEqual((self.app / name).stat().st_mode & 0o777, 0o640)
        self.assertRuntime()

    def assertInstalled(self):
        for name in self.files:
            self.assertEqual((self.app / name).read_bytes(), (self.payload / name).read_bytes())
            self.assertEqual((self.app / name).stat().st_mode & 0o777, 0o644)
        self.assertRuntime()

    def assertRejected(self, text):
        result = self.apply()
        self.assertNotEqual(result.returncode, 0, result.stdout)
        self.assertIn(text, result.stderr)
        self.assertIntact()
        self.assertNotIn("never-print", result.stdout + result.stderr)
        return result

    def test_install_private_backup_and_idempotency(self):
        result = self.apply()
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertIn("READY", result.stdout)
        self.assertInstalled()
        backups = list(self.backups.glob("paystack-callback-*"))
        self.assertEqual(len(backups), 1)
        self.assertEqual(self.backups.stat().st_mode & 0o777, 0o700)
        for path in self.backups.rglob("*"):
            self.assertEqual(path.stat().st_mode & 0o777, 0o700 if path.is_dir() else 0o600)
        manifest = json.loads((backups[0] / "manifest.json").read_text())
        self.assertEqual(manifest["payload_sha256"], self.files)
        for name, data in self.old.items():
            self.assertEqual((backups[0] / "originals" / name).read_bytes(), data)
        result = self.apply()
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertIn("already installed", result.stdout)
        self.assertEqual(len(list(self.backups.glob("paystack-callback-*"))), 1)

    def test_partial_service_install_can_retry(self):
        name = next(iter(self.files))
        shutil.copyfile(self.payload / name, self.app / name)
        result = self.apply()
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertInstalled()

    def test_partial_controller_install_can_retry(self):
        name = list(self.files)[1]
        shutil.copyfile(self.payload / name, self.app / name)
        result = self.apply()
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertInstalled()

    def test_payload_checksum_mismatch(self):
        name = next(iter(self.files))
        (self.payload / name).write_bytes(b"<?php // corrupt")
        self.assertRejected("Payload checksum failed")
        self.assertFalse(self.backups.exists())

    def test_unknown_server_edit(self):
        name = list(self.files)[1]
        self.old[name] += b"// server customization"
        (self.app / name).write_bytes(self.old[name])
        self.assertRejected("Existing server edits")
        self.assertFalse(self.backups.exists())

    def test_destination_file_symlink(self):
        name = next(iter(self.files))
        moved = self.home / "original.php"
        (self.app / name).rename(moved)
        (self.app / name).symlink_to(moved)
        self.assertRejected("destination file needs review")

    def test_destination_directory_symlink(self):
        old = self.app / "app/Services"
        moved = self.home / "services"
        old.rename(moved)
        old.symlink_to(moved, target_is_directory=True)
        self.assertRejected("destination directory needs review")

    def test_payload_file_symlink(self):
        name = next(iter(self.files))
        old = self.payload / name
        moved = self.home / "payload.php"
        old.rename(moved)
        old.symlink_to(moved)
        self.assertRejected("Payload checksum failed")

    def test_payload_directory_symlink(self):
        old = self.payload / "app/Http"
        moved = self.home / "payload-http"
        old.rename(moved)
        old.symlink_to(moved, target_is_directory=True)
        self.assertRejected("payload directory needs review")

    def test_missing_guided_onboarding_dependency(self):
        (self.app / "app/Models/User.php").write_text("<?php class User {}")
        self.runtime = self.runtime_snapshot()
        self.assertRejected("Deploy guided onboarding first")

    def test_wrong_document_root(self):
        (self.app.parent / "public_html").unlink()
        (self.app.parent / "public_html").symlink_to(self.home, target_is_directory=True)
        self.assertRejected("public_html link")

    def test_backup_directory_symlink(self):
        target = self.home / "backup-target"
        target.mkdir()
        self.backups.symlink_to(target, target_is_directory=True)
        self.assertRejected("private backup directory needs review")
        self.assertFalse(list(target.iterdir()))

    def test_backup_inside_application_rejected_without_creation(self):
        self.backups = self.app / "unsafe-backups"
        self.assertRejected("Backups must be outside")
        self.assertFalse(self.backups.exists())

    def test_shared_deployment_lock(self):
        self.backups.mkdir()
        with (self.backups / ".contactless-deploy.lock").open("w") as locked:
            fcntl.flock(locked, fcntl.LOCK_EX | fcntl.LOCK_NB)
            self.assertRejected("Another MyGee deployment")

    def test_existing_maintenance_state_preserved(self):
        (self.persistent / "framework").mkdir()
        (self.persistent / "framework/down").write_text("maintenance sentinel")
        result = self.apply()
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertEqual((self.persistent / "framework/down").read_text(), "maintenance sentinel")
        for name in self.files:
            self.assertEqual((self.app / name).read_bytes(), (self.payload / name).read_bytes())
        self.assertEqual(self.runtime_snapshot(), self.runtime)

    def test_worktree_git_identity_is_preserved(self):
        worktree_git = self.home / "git/worktrees/production"
        worktree_git.parent.mkdir(parents=True)
        (self.app / ".git").rename(worktree_git)
        (self.app / ".git").write_text("gitdir: " + str(worktree_git) + "\n")
        result = self.apply()
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertEqual((worktree_git / "HEAD").read_text(), "ref: refs/heads/production\n")
        self.assertEqual((worktree_git / "refs/heads/production").read_text(), "0" * 40 + "\n")

    def test_publication_failure_restores_preceding_files_and_modes_then_retries(self):
        # Fault injection is restricted to this disposable copy of the installer.
        # Throw after the real service rename to exercise the production catch path.
        source = self.script.read_text()
        marker = "        $published[] = $relative;"
        self.assertEqual(source.count(marker), 1)
        source = source.replace(marker, marker + "\n        throw new RuntimeException('Fixture publication failure');", 1)
        self.script.write_text(source)
        result = self.apply()
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("RESTORED", result.stderr)
        self.assertIntact()
        self.script.write_text(source.replace("\n        throw new RuntimeException('Fixture publication failure');", "", 1))
        result = self.apply()
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertInstalled()


if __name__ == "__main__":
    unittest.main()
