"""Text helpers: ASCII folding, keyword screening, name normalisation."""

from __future__ import annotations

import hashlib
import re
import unicodedata

_FOLD = str.maketrans({"ä": "a", "ö": "o", "å": "a", "Ä": "a", "Ö": "o", "Å": "a"})


def fold(text: str) -> str:
    """Lowercase ASCII text with word separators collapsed to single spaces.

    Used for keyword matching on titles, descriptions and URL slugs alike, so that
    "Sähkön hinta" and "/sahkon-hinta-nousee/" match the same pattern.
    """
    text = (text or "").translate(_FOLD).lower()
    text = unicodedata.normalize("NFKD", text).encode("ascii", "ignore").decode()
    return re.sub(r"[^a-z0-9]+", " ", text).strip()


def ascii_name(part: str) -> str:
    """Finnish-aware ASCII for email local parts: ä→a, ö→o, å→a, é→e; keeps hyphens."""
    part = part.translate(_FOLD).lower()
    part = unicodedata.normalize("NFKD", part).encode("ascii", "ignore").decode()
    return re.sub(r"[^a-z\-]", "", part)


def screen(text: str, strong: list[re.Pattern], weak: list[re.Pattern]) -> str | None:
    folded = fold(text)
    if any(p.search(folded) for p in strong):
        return "strong"
    if any(p.search(folded) for p in weak):
        return "weak"
    return None


def name_key(name: str) -> str:
    return re.sub(r"\s+", " ", unicodedata.normalize("NFC", name)).strip().casefold()


def name_hash(name: str) -> str:
    return hashlib.sha256(name_key(name).encode()).hexdigest()


def similar(a: str, b: str, at_least: float) -> bool:
    """SequenceMatcher's ratio of the folded texts reaches at_least. Its two quick ratios are upper
    bounds, so they only skip the slow comparison of clearly different texts."""
    from difflib import SequenceMatcher

    m = SequenceMatcher(None, fold(a), fold(b))
    return m.real_quick_ratio() >= at_least and m.quick_ratio() >= at_least and m.ratio() >= at_least
