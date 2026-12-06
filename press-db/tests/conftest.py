from pathlib import Path

import pytest

from press_db.config import load_settings
from press_db.db import connect
from press_db.outlets import sync

from fakes import FakeGmail, FakeTaskBuddy

ROOT = Path(__file__).resolve().parents[1]

# Paid services and the outreach accounts. An empty variable wins over the local .env
# (load_dotenv never overrides), so no test can spend real credits, send mail or write tasks.
SECRETS = ("BOUNCER_API_KEY", "DATAFORSEO_LOGIN", "DATAFORSEO_PASSWORD", "OPENROUTER_API_KEY",
           "FIRECRAWL_API_KEY", "DECODO_PROXY_USER", "DECODO_PROXY_PASSWORD",
           "OUTREACH_GMAIL_CLIENT_ID", "OUTREACH_GMAIL_CLIENT_SECRET", "OUTREACH_GMAIL_REFRESH_TOKEN",
           "OUTREACH_SENDER", "OUTREACH_OWNER", "TASKBUDDY_URL", "TASKBUDDY_TOKEN")


def write_settings(tmp_path: Path, name: str = "settings.yaml", extra: str = "") -> Path:
    cfg = tmp_path / name
    cfg.write_text(
        f"extends: {ROOT / 'config' / 'settings.yaml'}\n"
        f"database: {tmp_path / 'test.db'}\n"
        f"topic: {ROOT / 'config' / 'topics' / 'electricity_prices.yaml'}\n"
        f"outlets: {ROOT / 'config' / 'outlets.yaml'}\n"
        "contacts:\n  email_verification: null\n" + extra)
    return cfg


@pytest.fixture
def settings(tmp_path, monkeypatch):
    # config honours PRESS_DB_DATABASE (production); tests must never reach a real database.
    monkeypatch.setenv("PRESS_DB_DATABASE", str(tmp_path / "test.db"))
    for key in SECRETS:
        monkeypatch.setenv(key, "")
    return load_settings(write_settings(tmp_path))


@pytest.fixture
def conn(settings):
    c = connect(settings.database)
    sync(c, settings)
    return c


@pytest.fixture
def fake_gmail():
    fake = FakeGmail()
    yield fake
    fake.close()


@pytest.fixture
def fake_taskbuddy():
    fake = FakeTaskBuddy()
    yield fake
    fake.close()


@pytest.fixture
def outreach_settings(settings, tmp_path, monkeypatch, fake_gmail, fake_taskbuddy):
    """Settings whose Gmail and Task Buddy are the fakes, with every outreach variable set and no
    retry pauses. Same database as `settings`."""
    from press_db.mail import Gmail
    from press_db.taskbuddy import TaskBuddy

    for key in ("HTTP_PROXY", "HTTPS_PROXY", "ALL_PROXY", "http_proxy", "https_proxy", "all_proxy"):
        monkeypatch.delenv(key, raising=False)
    env = {
        "OUTREACH_GMAIL_CLIENT_ID": fake_gmail.client_id,
        "OUTREACH_GMAIL_CLIENT_SECRET": fake_gmail.client_secret,
        "OUTREACH_GMAIL_REFRESH_TOKEN": fake_gmail.refresh_token,
        "OUTREACH_SENDER": fake_gmail.mailbox,
        "OUTREACH_OWNER": "seppo-puusa",
        "TASKBUDDY_URL": fake_taskbuddy.url,
        "TASKBUDDY_TOKEN": fake_taskbuddy.token,
    }
    for key, value in env.items():
        monkeypatch.setenv(key, value)
    monkeypatch.setattr(Gmail, "backoff", 0)
    monkeypatch.setattr(TaskBuddy, "backoff", 0)
    return load_settings(write_settings(tmp_path, "outreach.yaml", (
        "outreach:\n"
        f"  gmail: {{api_base: '{fake_gmail.url}', token_url: '{fake_gmail.url}/token'}}\n")))
