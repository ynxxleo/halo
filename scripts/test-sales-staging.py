#!/usr/bin/env python3
"""Exercise real database queue jobs in a new, disposable SQLite staging database."""
import base64
import os
from pathlib import Path
import secrets
import subprocess
import tempfile

root = Path(__file__).resolve().parents[1]
handle, path = tempfile.mkstemp(prefix="halo-sales-", suffix=".sqlite")
os.close(handle)
env = os.environ.copy()
env.update({
    "APP_ENV": "staging", "APP_DEBUG": "false", "APP_URL": "http://127.0.0.1:8765",
    "APP_KEY": "base64:" + base64.b64encode(secrets.token_bytes(32)).decode(),
    "APP_CONFIG_CACHE": path + ".config.php", "DB_CONNECTION": "sqlite", "DB_DATABASE": path,
    "CACHE_STORE": "database", "QUEUE_CONNECTION": "database", "SESSION_DRIVER": "database",
    "MAIL_MAILER": "array", "LOG_CHANNEL": "stderr", "PAYMENT_DRIVER": "manual",
    "OPENAI_API_KEY": "", "PAYSTACK_SECRET_KEY": "", "WHATSAPP_ACCESS_TOKEN": "",
    "SALES_META_APP_SECRET": "", "SALES_ASSISTANT_ENABLED": "true", "SALES_SIMULATOR_ENABLED": "true",
    "SALES_AI_PROVIDER": "mock", "SALES_SIMULATOR_AI_PROVIDER": "mock", "SALES_WHATSAPP_PROVIDER": "mock",
    "SALES_MONTHLY_VOICE": "2", "SALES_MONTHLY_IMAGES": "2", "SALES_ADMIN_ALERTS_ENABLED": "false",
    "SALES_PAYMENT_PROVIDER": "mock", "SALES_QUEUE_CONNECTION": "database",
})
try:
    result = subprocess.run(["php", "tests/Support/SalesStagingSmoke.php"], cwd=root, env=env, check=False, capture_output=True, text=True)
    print(result.stdout, end="")
    if result.stderr:
        print(result.stderr, end="")
finally:
    for suffix in ("", "-journal", "-wal", "-shm", ".config.php"):
        Path(path + suffix).unlink(missing_ok=True)
raise SystemExit(result.returncode if result.returncode else (0 if "PASS: additive migrations" in result.stdout else 1))
