"""Exercise the real guarded installer with disposable, inert Laravel kernels.

Only the accepted old-file hashes are replaced with distinct fixture hashes. The
payload checksums remain the production manifest and are checked against the
actual project files. No database, provider, Git branch, or live server is used.
"""
import fcntl
import hashlib
import os
from pathlib import Path
import re
import shutil
import subprocess
import tempfile
import unittest

ROOT = Path(os.environ.get("MYGEE_RELEASE_ROOT", Path(__file__).resolve().parents[2]))
HELPER = ROOT / "scripts/apply-utility-pages.php"


def sha(value):
    return hashlib.sha256(value).hexdigest()


def php_array(source, name):
    return re.search(r"\$" + name + r" = \[(.*?)\];", source, re.S).group(1)


class UtilityPagesInstallerTest(unittest.TestCase):
    def setUp(self):
        self.scratch = tempfile.TemporaryDirectory(prefix="mygee-utility-pages-test-")
        self.home = Path(self.scratch.name).resolve()
        self.app = self.home / "domain/release"
        self.payload = self.home / "payload"
        self.backups = self.home / "backups"
        self.script = self.home / "apply-utility-pages.php"
        script = HELPER.read_text()
        self.files = dict(re.findall(r"'([^']+)' => '([a-f0-9]{64})'", php_array(script, "files")))
        self.required = re.findall(r"'([^']+)'", php_array(script, "requiredExisting"))
        dependencies = re.search(r"foreach \(\[(.*?)\] as \$dependency\)", script, re.S).group(1)
        self.dependencies = re.findall(r"'([^']+)'", dependencies)
        self.legacy = {}
        self.older = {}
        entries = re.findall(r"'([^']+)' => \[([^]]*)\]", php_array(script, "baselines"))
        fixture_baselines = []
        for relative, hashes in entries:
            count = len(re.findall(r"'[a-f0-9]{64}'", hashes))
            values = [f"preceding fixture: {relative} {index}\n".encode() for index in range(count)]
            self.legacy[relative] = values[0]
            self.older[relative] = values[-1]
            fixture_baselines.append("    '" + relative + "' => [" + ", ".join("'" + sha(v) + "'" for v in values) + "],")
        script = re.sub(r"\$baselines = \[.*?\];", lambda _: "$baselines = [\n" + "\n".join(fixture_baselines) + "\n];", script, count=1, flags=re.S)
        self.script.write_text(script)
        self.assertEqual(len(self.files), 6)
        for directory in ["vendor", "bootstrap/cache", ".git"]:
            (self.app / directory).mkdir(parents=True, exist_ok=True)
        (self.app / "artisan").write_text("<?php")
        (self.app / "vendor/autoload.php").write_text("<?php")
        (self.app / ".git/HEAD").write_text("ref: refs/heads/server-custom-branch\n")
        (self.app / ".env").write_text("DO_NOT_CHANGE=sentinel\n")
        (self.app / "bootstrap/cache/config.php").write_text("<?php return ['sentinel' => true];")
        self.persistent = self.home / "persistent"
        self.persistent.mkdir()
        (self.persistent / "customer-upload").write_text("keep")
        (self.app / "storage").symlink_to(self.persistent, target_is_directory=True)
        (self.app / "public").mkdir()
        (self.app.parent / "public_html").symlink_to(self.app / "public", target_is_directory=True)
        (self.app / "bootstrap/app.php").write_text("""<?php return new class {
            public function make($name) { return new class {
                public function bootstrap() {}
                public function call($name) {
                    file_put_contents(__DIR__.'/calls', $name."\n", FILE_APPEND);
                    return $name === 'view:cache' && is_file(__DIR__.'/fail-view-cache') ? 1 : 0;
                }
            }; }
        };""")
        for relative in self.dependencies:
            path = self.app / relative
            path.parent.mkdir(parents=True, exist_ok=True)
            shutil.copyfile(ROOT / relative, path)
        for relative, expected in self.files.items():
            content = (ROOT / relative).read_bytes()
            self.assertEqual(sha(content), expected, f"Refresh installer manifest: {relative}")
            path = self.payload / relative
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_bytes(content)
        self.populate()
        self.originals = self.snapshot()

    def tearDown(self):
        self.scratch.cleanup()

    def populate(self, without_new_assets=False):
        for relative in self.files:
            path = self.app / relative
            if without_new_assets and relative not in self.required:
                if path.exists():
                    path.unlink()
                continue
            path.parent.mkdir(parents=True, exist_ok=True)
            data = (self.older if without_new_assets else self.legacy).get(relative)
            if data is None and relative not in ["public/css/public-utility-pages.css", "resources/views/partials/utility-verification-panel.blade.php"]:
                data = (ROOT / relative).read_bytes()
            if data is not None:
                path.write_bytes(data)
                path.chmod(0o640)

    def snapshot(self):
        return {name: (self.app / name).read_bytes() if (self.app / name).exists() else None for name in self.files}

    def apply(self):
        return subprocess.run(["php", str(self.script), str(self.app), str(self.payload), str(self.backups)], capture_output=True, text=True)

    def assertRuntime(self):
        self.assertEqual((self.app / ".git/HEAD").read_text(), "ref: refs/heads/server-custom-branch\n")
        self.assertEqual((self.app / ".env").read_text(), "DO_NOT_CHANGE=sentinel\n")
        self.assertEqual((self.app / "bootstrap/cache/config.php").read_text(), "<?php return ['sentinel' => true];")
        self.assertTrue((self.app / "storage").is_symlink())
        self.assertEqual((self.app / "storage").resolve(), self.persistent)
        self.assertEqual((self.persistent / "customer-upload").read_text(), "keep")
        for relative in self.dependencies:
            self.assertEqual((self.app / relative).read_bytes(), (ROOT / relative).read_bytes(), relative)

    def assertIntact(self, originals=None):
        self.assertEqual(self.snapshot(), originals or self.originals)
        self.assertRuntime()

    def assertInstalled(self):
        for relative in self.files:
            path = self.app / relative
            self.assertEqual(path.read_bytes(), (self.payload / relative).read_bytes(), relative)
            self.assertEqual(path.stat().st_mode & 0o777, 0o644, relative)
        self.assertRuntime()

    def test_existing_workspace_upgrade_and_idempotent_redeployment(self):
        result = self.apply()
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertInstalled()
        self.assertEqual(self.backups.stat().st_mode & 0o777, 0o700)
        self.assertEqual(len(list(self.backups.glob("utility-pages-*"))), 1)
        for path in self.backups.rglob("*"):
            self.assertEqual(path.stat().st_mode & 0o777, 0o700 if path.is_dir() else 0o600, str(path))
        result = self.apply()
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertIn("already installed", result.stdout)
        self.assertEqual(len(list(self.backups.glob("utility-pages-*"))), 1)

    def test_new_utility_assets_are_added_to_existing_public_workspace(self):
        self.populate(without_new_assets=True)
        result = self.apply()
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertInstalled()

    def test_partial_upgrade_finishes_remaining_files(self):
        for relative in list(self.files)[:4]:
            shutil.copyfile(self.payload / relative, self.app / relative)
        result = self.apply()
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertNotIn("already installed", result.stdout)
        self.assertInstalled()

    def test_failed_view_compile_rolls_back_old_files_modes_and_new_files(self):
        (self.app / "bootstrap/fail-view-cache").touch()
        result = self.apply()
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("RESTORED", result.stderr)
        self.assertIntact()
        self.assertIn("view:clear", (self.app / "bootstrap/calls").read_text())
        for relative, original in self.originals.items():
            if original is not None:
                self.assertEqual((self.app / relative).stat().st_mode & 0o777, 0o640)

    def test_unknown_server_edit_stops_before_changes(self):
        path = self.app / "resources/views/pages/legal.blade.php"
        path.write_bytes(path.read_bytes() + b"server customization")
        self.originals = self.snapshot()
        result = self.apply()
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("Existing server edits", result.stderr)
        self.assertIntact()
        self.assertFalse(list(self.backups.glob("utility-pages-*")))

    def test_corrupt_payload_is_rejected(self):
        (self.payload / "public/css/public-utility-pages.css").write_text("corrupt")
        result = self.apply()
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("checksum failed", result.stderr)
        self.assertIntact()

    def test_destination_file_symlink_is_rejected(self):
        path = self.app / "public/css/public-utility-pages.css"
        path.symlink_to(self.persistent / "customer-upload")
        result = self.apply()
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("needs review", result.stderr)
        self.assertRuntime()

    def test_destination_directory_symlink_is_rejected(self):
        original = self.app / "resources/views/pages"
        moved = self.home / "views"
        original.rename(moved)
        original.symlink_to(moved, target_is_directory=True)
        result = self.apply()
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("destination directory needs review", result.stderr)
        self.assertIntact()

    def test_payload_directory_symlink_is_rejected(self):
        original = self.payload / "public/css"
        moved = self.home / "payload-css"
        original.rename(moved)
        original.symlink_to(moved, target_is_directory=True)
        result = self.apply()
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("payload directory needs review", result.stderr)
        self.assertIntact()

    def test_missing_existing_page_is_rejected(self):
        (self.app / "resources/views/auth/login-otp.blade.php").unlink()
        self.originals = self.snapshot()
        result = self.apply()
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("file is missing", result.stderr)
        self.assertIntact()

    def test_wrong_document_root_is_rejected(self):
        (self.app.parent / "public_html").unlink()
        (self.app.parent / "public_html").symlink_to(self.persistent, target_is_directory=True)
        result = self.apply()
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("public_html link", result.stderr)
        self.assertIntact()

    def test_missing_shared_dependency_is_rejected(self):
        path = self.app / "public/css/marketing-workspace.css"
        path.unlink()
        result = self.apply()
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("missing dependency", result.stderr)
        self.assertEqual(self.snapshot(), self.originals)

    def test_shared_deployment_lock_prevents_overlapping_installs(self):
        self.backups.mkdir()
        with (self.backups / ".contactless-deploy.lock").open("w") as lock:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
            result = self.apply()
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("Another MyGee deployment", result.stderr)
        self.assertIntact()

    def test_private_backup_cannot_be_inside_application(self):
        self.backups = self.app / "unsafe-backup"
        result = self.apply()
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("outside the application", result.stderr)
        self.assertIntact()


if __name__ == "__main__":
    unittest.main()
