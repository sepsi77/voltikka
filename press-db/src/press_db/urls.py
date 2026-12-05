"""URL normalisation and outlet lookup."""

from __future__ import annotations

import re
from urllib.parse import urlsplit, urlunsplit

_HOST_PREFIXES = ("www.", "m.", "amp.", "mobile.")
_AMP_SUFFIX = re.compile(r"(/amp/?|\.amp)$")


def normalize_url(url: str) -> str:
    """One stable key per article URL.

    Drops the query string and fragment (Finnish outlets put no article identity there; tracking
    parameters live there), strips www/m/amp host prefixes and AMP path suffixes, and forces https.
    """
    parts = urlsplit(url.strip())
    host = parts.netloc.lower().split("@")[-1]
    host = host.split(":")[0]
    for prefix in _HOST_PREFIXES:
        if host.startswith(prefix):
            host = host[len(prefix):]
            break
    path = _AMP_SUFFIX.sub("", parts.path or "/")
    if len(path) > 1:
        path = path.rstrip("/")
    return urlunsplit(("https", host, path, "", ""))


def host_of(url: str) -> str:
    return urlsplit(normalize_url(url)).netloc


def slug_text(url: str) -> str:
    """The URL path as words, for keyword screening of slug URLs."""
    return re.sub(r"[/_\-.]+", " ", urlsplit(url).path)


class OutletIndex:
    """Maps a URL to an outlet row id using domains and optional per-domain path prefixes."""

    def __init__(self, rows):
        # (domain, prefix, outlet_id); longest prefix first
        self.entries: list[tuple[str, str, int]] = []
        for row in rows:
            prefixes = row["path_prefixes"] or {}
            for domain in row["domains"]:
                for prefix in prefixes.get(domain, [""]):
                    self.entries.append((domain.lower(), prefix, row["id"]))
        self.entries.sort(key=lambda e: (-len(e[1]), -len(e[0])))

    def find(self, url: str) -> int | None:
        parts = urlsplit(normalize_url(url))
        host, path = parts.netloc, parts.path
        for domain, prefix, outlet_id in self.entries:
            if (host == domain or host.endswith("." + domain)) and path.startswith(prefix):
                return outlet_id
        return None
