"""Load settings, topic and outlet config. Paths in settings.yaml are relative to that file."""

from __future__ import annotations

import os
import re
from dataclasses import dataclass, field
from pathlib import Path

import yaml
from dotenv import load_dotenv

PACKAGE_ROOT = Path(__file__).resolve().parents[2]
DEFAULT_SETTINGS = PACKAGE_ROOT / "config" / "settings.yaml"


@dataclass
class Topic:
    key: str
    name: str
    description: str
    queries: dict[str, list[str]]
    site_query: dict[str, str]
    strong: list[re.Pattern]
    weak: list[re.Pattern]
    angles: list[str]
    competitors: dict[str, list[str]]
    own_brand: list[str]
    agencies: list[str]
    archive_description: str = ""   # empty: the archive holds only what description covers
    broad_queries: dict[str, list[str]] = field(default_factory=dict)   # daily window only


@dataclass
class Settings:
    path: Path
    raw: dict
    topic: Topic
    outlets: list[dict]
    database: Path
    env: dict = field(default_factory=dict)

    def get(self, dotted: str, default=None):
        node = self.raw
        for part in dotted.split("."):
            if not isinstance(node, dict) or part not in node:
                return default
            node = node[part]
        return node

    def secret(self, name: str) -> str | None:
        return self.env.get(name) or None


def _merge(base: dict, override: dict) -> dict:
    out = dict(base)
    for key, value in override.items():
        if isinstance(value, dict) and isinstance(out.get(key), dict):
            out[key] = _merge(out[key], value)
        else:
            out[key] = value
    return out


def _load_yaml(path: Path) -> dict:
    with path.open() as fh:
        return yaml.safe_load(fh) or {}


_PATH_KEYS = ("extends", "database", "topic", "outlets")


def _absolute_paths(raw: dict, directory: Path) -> dict:
    for key in _PATH_KEYS:
        if raw.get(key):
            raw[key] = str((directory / raw[key]).resolve())
    return raw


def load_settings(path: str | Path | None = None) -> Settings:
    path = Path(path or os.environ.get("PRESS_DB_SETTINGS") or DEFAULT_SETTINGS).resolve()
    raw = _absolute_paths(_load_yaml(path), path.parent)
    # A test or local config can extend another settings file. Each file's relative paths resolve
    # against its own directory.
    if raw.get("extends"):
        base_path = Path(raw.pop("extends")).resolve()
        raw = _merge(_absolute_paths(_load_yaml(base_path), base_path.parent), raw)
    base = path.parent

    topic_raw = _load_yaml((base / raw["topic"]).resolve())
    outlets_raw = _load_yaml((base / raw["outlets"]).resolve())["outlets"]
    only = raw.get("only_outlets")
    if only:
        outlets_raw = [o for o in outlets_raw if o["key"] in only]

    load_dotenv(PACKAGE_ROOT / ".env")
    env = {k: v for k, v in os.environ.items() if k.isupper()}

    return Settings(
        path=path,
        raw=raw,
        topic=_topic(topic_raw, raw),
        outlets=outlets_raw,
        # Production (the Temporal worker) keeps the database on the shared storage volume.
        database=Path(env["PRESS_DB_DATABASE"]) if env.get("PRESS_DB_DATABASE") else (base / raw["database"]).resolve(),
        env=env,
    )


def _topic(t: dict, settings_raw: dict) -> Topic:
    limit = settings_raw.get("max_queries") or None

    def limited(queries: dict | None) -> dict[str, list[str]]:
        return {lang: qs[:limit] for lang, qs in (queries or {}).items()}

    return Topic(
        key=t["key"],
        name=t["name"],
        description=t["description"].strip(),
        queries=limited(t["queries"]),
        site_query=t.get("site_query", {}),
        strong=[re.compile(p) for p in t["keywords"]["strong"]],
        weak=[re.compile(p) for p in t["keywords"].get("weak", [])],
        angles=t["angles"],
        competitors=t.get("competitors", {}),
        own_brand=t.get("own_brand", []),
        agencies=t.get("agencies", []),
        archive_description=(t.get("archive_description") or "").strip(),
        broad_queries=limited(t.get("broad_queries")),
    )
