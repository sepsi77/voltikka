from voltikka_orchestration.settings import Settings


def test_sentry_environment_wins_over_app_env(monkeypatch):
    monkeypatch.setenv("APP_ENV", "production")
    monkeypatch.setenv("SENTRY_ENVIRONMENT", "vps-test")
    assert Settings.from_env().environment == "vps-test"


def test_app_env_is_the_fallback(monkeypatch):
    monkeypatch.setenv("APP_ENV", "production")
    monkeypatch.delenv("SENTRY_ENVIRONMENT", raising=False)
    assert Settings.from_env().environment == "production"


def test_an_image_without_a_source_commit_has_no_release(monkeypatch):
    monkeypatch.setenv("SENTRY_RELEASE", "")
    assert Settings.from_env().sentry_release is None
