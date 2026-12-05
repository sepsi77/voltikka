"""Text helpers: ASCII folding, keyword screening, name normalisation."""

from __future__ import annotations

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


def similarity(a: str, b: str) -> float:
    from difflib import SequenceMatcher

    return SequenceMatcher(None, fold(a), fold(b)).ratio()
