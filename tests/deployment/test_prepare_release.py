"""Exercise preparation ordering and failure cleanup with disposable Git repos.

The PHP and database processes are fixtures; no production or local app database
is opened. Real tar/gzip/Git exercise the filesystem and backup behavior.
"""
import os
from pathlib import Path
import shutil
import subprocess
import tempfile
import unittest


ROOT = Path(__file__).resolve().parents[2]


class PrepareReleaseTest(unittest.TestCase):
    def setUp(self):
        self.scratch = tempfile.TemporaryDirectory(prefix="halo-deploy-check-")
        self.home = Path(self.scratch.name).resolve()
        self.source = self.home / "existing"
        self.release = self.home / "release"
        self.bin = self.home / "bin"
        self.bin.mkdir()
        self.source.mkdir()
        for directory in ["app", "config", "database", "routes", "resources", "public", "storage/app/public", "bootstrap/cache"]:
            (self.source / directory).mkdir(parents=True, exist_ok=True)
        (self.source / "artisan").write_text("<?php // fixture\n")
        (self.source / "public/index.php").write_text("<?php // fixture\n")
        (self.source / ".gitignore").write_text(".env\n/vendor\n/storage\n")
        self.git(self.source, "init", "--quiet")
        self.git(self.source, "add", ".")
        self.git(self.source, "commit", "--quiet", "-m", "fixture baseline")
        self.git(self.home, "clone", "--quiet", str(self.source), str(self.release))
        (self.release / "scripts").mkdir()
        for name in ["prepare-existing-release.sh", "release-continuity.php"]:
            shutil.copy2(ROOT / "scripts" / name, self.release / "scripts" / name)
        self.git(self.release, "add", "scripts")
        self.git(self.release, "commit", "--quiet", "-m", "fixture release")
        for directory in ["vendor", "storage/app/public", "bootstrap/cache/views"]:
            (self.release / directory).mkdir(parents=True, exist_ok=True)
        (self.release / "vendor/autoload.php").write_text("<?php // fixture\n")
        (self.source / ".env").write_text("APP_KEY=fixture-secret-key\n")
        (self.source / "storage/app/public/photo.txt").write_text("existing-upload")
        self.fake("php", r'''#!/usr/bin/env python3
import pathlib, shutil, sys
args = sys.argv[1:]
if args[0].endswith('release-continuity.php'):
    action = args[1]
    if action == 'snapshot':
        source, backup = map(pathlib.Path, args[2:4])
        (backup / 'client.cnf').write_text('[client]\npassword="fixture-secret-password"\n')
        (backup / 'database.name').write_text('fixture_database\n')
        (backup / 'database.bytes').write_text('1024\n')
        shutil.copyfile(source / '.env', backup / 'source.env')
        (backup / 'continuity.json').write_text('{}')
        print('PASS fixture snapshot')
    elif action == 'configure':
        source, release, backup = map(pathlib.Path, args[2:5])
        shutil.copyfile(backup / 'source.env', release / '.env')
    elif action == 'verify':
        assert (pathlib.Path(args[2]) / 'storage').is_symlink()
''')
        self.fake("mariadb-dump", r'''#!/usr/bin/env python3
import os, sys
assert sys.argv[1].startswith('--defaults-file=')
assert all('fixture-secret-password' not in arg for arg in sys.argv)
print('-- fixture SQL dump')
print('CREATE TABLE fixture(id integer);')
if os.environ.get('HALO_TEST_DUMP_FAIL'):
    print('fixture dump interrupted', file=sys.stderr)
    sys.exit(7)
''')
        self.env = dict(os.environ, HOME=str(self.home), PATH=str(self.bin) + os.pathsep + os.environ["PATH"])

    def tearDown(self):
        self.scratch.cleanup()

    def git(self, cwd, *args):
        env = dict(os.environ, GIT_CONFIG_GLOBAL=os.devnull, GIT_CONFIG_SYSTEM=os.devnull,
                   GIT_AUTHOR_NAME="Deployment Test", GIT_AUTHOR_EMAIL="test@example.invalid",
                   GIT_COMMITTER_NAME="Deployment Test", GIT_COMMITTER_EMAIL="test@example.invalid")
        subprocess.run(["git", *args], cwd=cwd, env=env, check=True, capture_output=True, text=True)

    def fake(self, name, code):
        path = self.bin / name
        path.write_text(code)
        path.chmod(0o755)

    def run_prepare(self, fail=False):
        env = dict(self.env)
        if fail:
            env["HALO_TEST_DUMP_FAIL"] = "1"
        return subprocess.run(["bash", str(self.release / "scripts/prepare-existing-release.sh"),
                               str(self.source), str(self.release), "https://new.example"],
                              env=env, capture_output=True, text=True)

    def backup(self):
        return next((self.home / "halo-deployment-backups").iterdir())

    def test_interrupted_dump_stops_before_configuration_and_cleans_credentials_and_partial_files(self):
        result = self.run_prepare(fail=True)
        self.assertNotEqual(0, result.returncode)
        self.assertFalse((self.release / ".env").exists())
        self.assertFalse((self.release / "storage").is_symlink())
        self.assertFalse((self.release / ".deployment-backup-path").exists())
        self.assertFalse((self.backup() / "client.cnf").exists())
        self.assertFalse(list(self.backup().glob("*.partial")))
        self.assertNotIn("READY:", result.stdout)
        self.assertNotIn("fixture-secret", result.stdout + result.stderr)
        self.assertEqual("existing-upload", (self.source / "storage/app/public/photo.txt").read_text())

    def test_success_keeps_source_intact_and_private_backups_outside_public_root(self):
        result = self.run_prepare()
        self.assertEqual(0, result.returncode, result.stdout + result.stderr)
        backup = self.backup()
        self.assertIn("READY:", result.stdout)
        self.assertTrue((backup / "database.sql.gz").is_file())
        self.assertTrue((backup / "application.tar.gz").is_file())
        self.assertFalse((backup / "client.cnf").exists())
        self.assertFalse(list(backup.glob("*.partial")))
        self.assertEqual(0o700, backup.stat().st_mode & 0o777)
        self.assertEqual(0o600, (backup / "database.sql.gz").stat().st_mode & 0o777)
        self.assertEqual(self.source / "storage", (self.release / "storage").resolve())
        self.assertEqual(self.source / "storage/app/public", (self.release / "public/storage").resolve())
        self.assertEqual("APP_KEY=fixture-secret-key\n", (self.source / ".env").read_text())
        self.assertEqual("existing-upload", (self.release / "public/storage/photo.txt").read_text())
        self.assertNotIn("fixture-secret", result.stdout + result.stderr)


if __name__ == "__main__":
    unittest.main()
