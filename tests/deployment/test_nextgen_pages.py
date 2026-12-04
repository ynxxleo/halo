"""Verify real Git/tar backups and recovery; PHP commands are inert fixtures."""
import os
from pathlib import Path
import shutil
import subprocess
import tarfile
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[2]


class NextgenPagesTest(unittest.TestCase):
    def setUp(self):
        self.scratch = tempfile.TemporaryDirectory(prefix="mygee-pages-test-")
        self.home = Path(self.scratch.name).resolve()
        self.release = self.home / "domain/release"
        self.release.mkdir(parents=True)
        self.bin = self.home / "bin"
        self.bin.mkdir()
        self.env = dict(os.environ, HOME=str(self.home), PATH=str(self.bin) + os.pathsep + os.environ["PATH"],
                        GIT_CONFIG_GLOBAL=os.devnull, GIT_CONFIG_SYSTEM=os.devnull,
                        GIT_AUTHOR_NAME="Deployment Test", GIT_AUTHOR_EMAIL="test@example.invalid",
                        GIT_COMMITTER_NAME="Deployment Test", GIT_COMMITTER_EMAIL="test@example.invalid")
        for directory in ["resources/views", "public/css", "public/js", "public/assets", "bootstrap/cache", "scripts"]:
            (self.release / directory).mkdir(parents=True)
        (self.release / "artisan").write_text("fixture")
        (self.release / ".gitignore").write_text(".env\n.deployment-backup-path\nbootstrap/cache/\n")
        (self.release / "resources/views/home.blade.php").write_text("old page")
        for directory in ["public/css", "public/js", "public/assets"]:
            (self.release / directory / "baseline.txt").write_text("original asset")
        (self.release / "scripts/release-continuity.php").write_text("fixture")
        self.storage_markers = [
            "app/private/.gitignore", "app/public/.gitignore", "framework/cache/.gitignore",
            "framework/sessions/.gitignore", "framework/testing/.gitignore",
            "framework/views/.gitignore", "logs/.gitignore",
        ]
        for name in self.storage_markers:
            path = self.release / "storage" / name
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_text("*\n!.gitignore\n" if name.startswith("framework/") else "")
        self.git("init", "--quiet")
        self.git("add", ".")
        self.git("commit", "--quiet", "-m", "fixture original")
        self.old = self.git("rev-parse", "HEAD").strip()
        (self.release / "resources/views/home.blade.php").write_text("new page")
        (self.release / "scripts/rebrand-mygee.php").write_text("fixture")
        (self.release / "public/css/mygee-marketing.css").write_text("new style")
        (self.release / "public/js/mygee-marketing.js").write_text("new script")
        images = self.release / "public/assets/brand/nextgen"
        images.mkdir(parents=True)
        for name in ["mygee-merchant-hero-v1", "mygee-conversation-sculpture-v1", "mygee-tote-brand-v1"]:
            (images / (name + ".webp")).write_bytes(b"fixture image")
        self.git("add", ".")
        self.git("commit", "--quiet", "-m", "fixture marketing")
        self.target = self.git("rev-parse", "HEAD").strip()
        self.git("checkout", "--quiet", "--detach", self.old)
        (self.release / ".env").write_text("APP_NAME=Original\nAPP_KEY=fixture-only\n")
        (self.release / ".deployment-backup-path").write_text("fixture-marker")
        (self.release / "bootstrap/cache/config.php").write_text("original runtime cache")
        (self.home / "domain/public_html").symlink_to(self.release / "public", target_is_directory=True)
        self.runner = self.home / "runner.sh"
        # Substitute only the reviewed baseline ID with this disposable repository's baseline.
        self.runner.write_text((ROOT / "scripts/apply-nextgen-pages.sh").read_text().replace(
            "e12909f4da6f45979b7b86f0e849dcedd4e89411", self.old))
        fake_php = self.bin / "php"
        fake_php.write_text('''#!/usr/bin/env python3
import os, pathlib, sys
root = pathlib.Path.cwd()
args = sys.argv[1:]
if args == ['scripts/rebrand-mygee.php', 'prepare']:
    (root / '.env').write_text('APP_NAME=MyGee\\nAPP_KEY=fixture-only\\n')
if args == ['artisan', 'config:cache']:
    (root / 'bootstrap/cache/config.php').write_text('new runtime cache')
    if os.environ.get('MYGEE_TEST_CONFIG_FAIL'):
        sys.exit(17)
if args == ['artisan', 'route:cache']:
    (root / 'bootstrap/cache/routes-v7.php').write_text('new routes')
''')
        fake_php.chmod(0o755)

    def tearDown(self):
        self.scratch.cleanup()

    def git(self, *args):
        return subprocess.run(["git", *args], cwd=self.release, env=self.env,
                              capture_output=True, text=True, check=True).stdout

    def apply(self, fail=False):
        env = dict(self.env)
        if fail:
            env["MYGEE_TEST_CONFIG_FAIL"] = "1"
        return subprocess.run(["bash", str(self.runner), str(self.release), self.target],
                              env=env, capture_output=True, text=True)

    def backup(self):
        return next((self.home / "halo-deployment-backups").glob("pages-*"))

    def shared_storage(self):
        source = self.home / "original"
        source.mkdir()
        (source / "artisan").write_text("original application")
        (self.release / "storage").rename(source / "storage")
        (self.release / "storage").symlink_to(source / "storage", target_is_directory=True)
        original_backup = self.home / "original-private-backup"
        original_backup.mkdir(mode=0o700)
        (original_backup / "source.path").write_text(str(source) + "\n")
        (self.release / ".deployment-backup-path").write_text(str(original_backup) + "\n")
        self.persistent = source / "storage"
        self.sentinels = {
            "app/public/customer-upload.txt": b"existing upload",
            "framework/sessions/customer-session": b"existing session",
            "logs/application.log": b"existing log",
        }
        for name, content in self.sentinels.items():
            (self.persistent / name).write_bytes(content)

    def assert_persistent_storage(self):
        self.assertTrue((self.release / "storage").is_symlink())
        self.assertEqual((self.release / "storage").resolve(), self.persistent)
        for name, content in self.sentinels.items():
            self.assertEqual((self.persistent / name).read_bytes(), content)
        for name in self.storage_markers:
            self.assertTrue((self.persistent / name).is_file())

    def test_backups_precede_checkout_and_manual_restore_preserves_later_environment(self):
        result = self.apply()
        self.assertEqual(result.returncode, 0, result.stderr + result.stdout)
        backup = self.backup()
        self.assertEqual(backup.stat().st_mode & 0o777, 0o700)
        self.assertEqual((backup / "original.env").stat().st_mode & 0o777, 0o600)
        with tarfile.open(backup / "pages.tar.gz") as archive:
            self.assertEqual(archive.extractfile("resources/views/home.blade.php").read(), b"old page")
        self.assertEqual(self.git("rev-parse", "HEAD").strip(), self.target)
        later_environment = "APP_NAME=MyGee\nAPP_KEY=fixture-only\nLATER_SETTING=preserved\n"
        (self.release / ".env").write_text(later_environment)
        restored = subprocess.run(["bash", str(backup / "restore-pages.sh")], env=self.env,
                                  capture_output=True, text=True)
        self.assertEqual(restored.returncode, 0, restored.stderr + restored.stdout)
        self.assertEqual((self.release / "resources/views/home.blade.php").read_text(), "old page")
        self.assertEqual((self.release / ".env").read_text(), later_environment)
        self.assertFalse((backup.parent / ".nextgen-pages.lock").exists())

    def test_failed_configuration_restores_code_environment_and_original_cache(self):
        result = self.apply(fail=True)
        self.assertEqual(result.returncode, 17, result.stderr + result.stdout)
        self.assertIn("RESTORED previous commit and environment", result.stderr)
        self.assertEqual(self.git("rev-parse", "HEAD").strip(), self.old)
        self.assertEqual((self.release / ".env").read_text(), (self.backup() / "original.env").read_text())
        self.assertEqual((self.release / "bootstrap/cache/config.php").read_text(), "original runtime cache")
        self.assertFalse((self.release / "bootstrap/cache/routes-v7.php").exists())
        self.assertFalse((self.backup().parent / ".nextgen-pages.lock").exists())

    def test_dirty_server_stops_before_mutation(self):
        (self.release / "resources/views/home.blade.php").write_text("local change")
        result = self.apply()
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("Tracked server changes", result.stderr)
        self.assertEqual(self.git("rev-parse", "HEAD").strip(), self.old)
        self.assertFalse((self.home / "halo-deployment-backups").exists())

    def test_established_storage_symlink_survives_update_and_page_restore(self):
        self.shared_storage()
        result = self.apply()
        self.assertEqual(result.returncode, 0, result.stderr + result.stdout)
        self.assertIn("PASS established shared storage link", result.stdout)
        self.assert_persistent_storage()
        restored = subprocess.run(["bash", str(self.backup() / "restore-pages.sh")], env=self.env,
                                  capture_output=True, text=True)
        self.assertEqual(restored.returncode, 0, restored.stderr + restored.stdout)
        self.assertEqual((self.release / "resources/views/home.blade.php").read_text(), "old page")
        self.assert_persistent_storage()

    def test_established_storage_symlink_survives_failed_update_recovery(self):
        self.shared_storage()
        result = self.apply(fail=True)
        self.assertEqual(result.returncode, 17, result.stderr + result.stdout)
        self.assertEqual(self.git("rev-parse", "HEAD").strip(), self.old)
        self.assertEqual((self.release / ".env").read_text(), (self.backup() / "original.env").read_text())
        self.assert_persistent_storage()

    def test_missing_housekeeping_in_regular_storage_is_rejected(self):
        shutil.rmtree(self.release / "storage")
        (self.release / "storage").mkdir()
        result = self.apply()
        self.assertNotEqual(result.returncode, 0)
        self.assertEqual(self.git("rev-parse", "HEAD").strip(), self.old)
        self.assertFalse((self.home / "halo-deployment-backups").exists())

    def test_wrong_and_broken_storage_links_are_rejected(self):
        self.shared_storage()
        wrong = self.home / "wrong-storage"
        wrong.mkdir()
        for destination in [wrong, self.home / "missing-storage"]:
            with self.subTest(destination=destination.name):
                (self.release / "storage").unlink()
                (self.release / "storage").symlink_to(destination, target_is_directory=True)
                result = self.apply()
                self.assertNotEqual(result.returncode, 0)
                self.assertEqual(self.git("rev-parse", "HEAD").strip(), self.old)
                self.assertFalse((self.home / "halo-deployment-backups").exists())

    def test_an_extra_deletion_with_shared_storage_is_rejected(self):
        self.shared_storage()
        (self.release / "resources/views/home.blade.php").unlink()
        result = self.apply()
        self.assertNotEqual(result.returncode, 0)
        self.assertEqual(self.git("rev-parse", "HEAD").strip(), self.old)
        self.assert_persistent_storage()
        self.assertFalse((self.home / "halo-deployment-backups").exists())

    def test_staged_changes_with_shared_storage_are_rejected(self):
        self.shared_storage()
        (self.release / "resources/views/home.blade.php").write_text("staged edit")
        self.git("add", "resources/views/home.blade.php")
        result = self.apply()
        self.assertNotEqual(result.returncode, 0)
        self.assertEqual(self.git("rev-parse", "HEAD").strip(), self.old)
        self.assert_persistent_storage()

    def test_incoming_storage_tree_change_is_rejected(self):
        self.git("checkout", "--quiet", "--detach", self.target)
        (self.release / "storage/logs/new-tracked-file").write_text("incoming storage change")
        self.git("add", "storage/logs/new-tracked-file")
        self.git("commit", "--quiet", "-m", "fixture unsafe storage change")
        self.target = self.git("rev-parse", "HEAD").strip()
        self.git("checkout", "--quiet", "--detach", self.old)
        self.shared_storage()
        result = self.apply()
        self.assertNotEqual(result.returncode, 0)
        self.assertEqual(self.git("rev-parse", "HEAD").strip(), self.old)
        self.assert_persistent_storage()
        self.assertFalse((self.home / "halo-deployment-backups").exists())


if __name__ == "__main__":
    unittest.main()
