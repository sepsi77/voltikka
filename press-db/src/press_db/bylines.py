"""Byline parsing: split multi-author bylines, separate agencies from people, validate names."""

from __future__ import annotations

import re

from .text import fold

_SPLIT = re.compile(r"\s*(?:,|;|&|\+|/|\||\s[–—-]\s|\bja\b|\boch\b|\band\b|\bsekä\b)\s*", re.I)
_ENTRY = re.compile(r"\s*(?:;|&|\+|/|\||\s[–—-]\s|\bja\b|\boch\b|\band\b|\bsekä\b)\s*", re.I)   # _SPLIT without the comma
_PHOTO = re.compile(r"\b(kuvat?|valokuvat?|foto|bild|video|grafiikka|grafik)\s*:.*$", re.I)
_PREFIX = re.compile(r"^(teksti|text|toimittaja|kirjoittaja|kirjoittanut|by|av|written by)\s*:?\s+", re.I)
_EMAIL = re.compile(r"\S+@\S+")
_TOKEN = re.compile(r"^(?:[A-ZÅÄÖÜÉ][\w'’\-]*\.?|[A-ZÅÄÖÜÉ]\.|von|af|van|de|der|la|le)$")
_PARTICLES = {"von", "af", "van", "de", "der", "la", "le"}
# Words that make a capitalised byline a newsroom or team, not a person.
_NOT_PERSON = {"team", "editorial", "editors", "news", "staff", "desk", "redaktion", "redaktionen",
               "toimitus", "uutiset", "uutistoimitus", "nyheter", "media", "lehti", "radio", "tv",
               "oy", "oyj", "ab", "ltd", "inc", "group", "verkkotoimitus", "kotimaa", "talous"}


class Byline:
    def __init__(self):
        self.people: list[str] = []
        self.agencies: list[str] = []

    def add(self, other: "Byline") -> None:
        for name in other.people:
            if name not in self.people:
                self.people.append(name)
        for name in other.agencies:
            if name not in self.agencies:
                self.agencies.append(name)


def parts(raw: str) -> list[str]:
    """The raw byline split between names, without e-mail addresses. evidence.py searches the same parts."""
    return [_EMAIL.sub("", part) for part in _SPLIT.split(raw)]


def surname_first(raw: str) -> list[str]:
    """"Anna Virtanen" for each entry that is exactly "Virtanen, Anna". parse splits at the comma and finds
    nobody there; evidence.py looks for removed people in these."""
    names = []
    photo = _PHOTO.search(raw)
    for text in (_PHOTO.sub("", raw), photo.group().partition(":")[2] if photo else ""):
        for entry in _ENTRY.split(_EMAIL.sub("", text)):
            entry = _PREFIX.sub("", entry.strip(" \t\n-–—:·|"))
            surname, comma, given = entry.partition(",")
            if comma and surname.strip() and given.strip():
                names.append(f"{given} {surname}")
    return names


def parse(raw: str, agency_names: list[str]) -> Byline:
    """Split one raw byline string into people and agency/newsroom names."""
    out = Byline()
    agency_keys = {fold(a): a for a in agency_names}
    for part in parts(_PHOTO.sub("", raw or "")):
        part = _PREFIX.sub("", part.strip(" \t\n-–—:·|"))
        part = re.sub(r"\s+", " ", part).strip(" -–—:")
        if not part:
            continue
        # "Anni Lassila HS": a trailing newsroom code is an agency, the rest is the person.
        tail = re.match(r"^(.*\S)\s+([A-ZÅÄÖ]{2,6})$", part)
        if tail and is_person_name(tail.group(1)):
            out.people.append(tail.group(1))
            out.agencies.append(agency_keys.get(fold(tail.group(2)), tail.group(2)))
            continue
        key = fold(part)
        if key in agency_keys:
            out.agencies.append(agency_keys[key])
        elif re.fullmatch(r"[A-ZÅÄÖ]{2,6}", part):
            out.agencies.append(part)   # newsroom code such as ESS, HS, KL, MT
        elif is_person_name(part):
            out.people.append(part)
    return out


def is_person_name(name: str) -> bool:
    if len(name) > 60 or any(ch.isdigit() for ch in name):
        return False
    tokens = name.split()
    if not 2 <= len(tokens) <= 5:
        return False
    if any(t.lower().strip(".,") in _NOT_PERSON for t in tokens):
        return False
    if not all(_TOKEN.match(t) for t in tokens):
        return False
    real = [t for t in tokens if t.lower() not in _PARTICLES and not re.fullmatch(r"[A-ZÅÄÖ]\.", t)]
    if len(real) < 2 and not (len(real) == 1 and len(tokens) >= 2):
        return False
    # All-caps words are headings or acronyms, not names.
    return not any(len(t) > 2 and t.isupper() for t in tokens)


def first_last(name: str) -> tuple[str, str]:
    tokens = [t for t in name.split() if not re.fullmatch(r"[A-ZÅÄÖ]\.", t)]
    return tokens[0], tokens[-1]
