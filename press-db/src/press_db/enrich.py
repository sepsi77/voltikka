"""One LLM call per article: price relevance and archive inclusion, angles, summary, quoted sources,
competitor mentions, and (only when structured markup has no byline) the byline names. Every name the model returns must
appear in the article text it was shown, or it is dropped."""

from __future__ import annotations

import re

from .bylines import parse
from .text import fold

SYSTEM = """You analyse one Finnish or Swedish-language news article for a media-monitoring database.

Topic: {topic}
{archive_topic}
Return JSON with exactly these keys:
- "is_relevant": true only when the topic is a main subject of the article, not a passing mention.
{archive_rule}- "angles": list from {angles}. Use "other" only when none fits. Empty list when {no_angles}.
- "summary_fi": 2-3 sentences in Finnish, written in your own words (never copy sentences), saying what the article reports.
- "quoted_sources": list of {{"organisation": str|null, "person_name": str|null, "person_title": str|null}} for every person or organisation the article quotes or cites as a source, exactly as the article names them. Use only names and titles that appear in the text. Empty list when none.
- "competitors_mentioned": names from {competitors} that the article mentions.
- "mentions_voltikka": true when the article mentions Voltikka.
{byline_rule}"""

# Only for a topic with an archive_description.
ARCHIVE_TOPIC = "\nArchive topic (wider): {description}\n"
ARCHIVE_RULE = ('- "in_archive": true when the archive topic is a main subject of the article, not a passing mention. '
                'Decide it separately: a story can belong to the archive topic without substantial coverage of the '
                'topic, and then "is_relevant" is false. Always true when "is_relevant" is true.\n')

BYLINE_RULE = ('- "byline_names": the names of the article\'s authors as printed in its byline (usually at the start '
               'or end of the text), exactly as written. Empty list when the text shows no byline. Never guess.')


def build_prompt(settings, *, outlet: str, title: str | None, description: str | None,
                 published: str | None, url: str, tags: list[str], body: str | None,
                 want_byline: bool) -> tuple[str, str]:
    topic = settings.topic
    system = SYSTEM.format(
        topic=topic.description,
        archive_topic=ARCHIVE_TOPIC.format(description=topic.archive_description) if topic.archive_description else "",
        archive_rule=ARCHIVE_RULE if topic.archive_description else "",
        no_angles='both "is_relevant" and "in_archive" are false' if topic.archive_description else "not relevant",
        angles=", ".join(topic.angles),
        competitors=", ".join(topic.competitors), byline_rule=BYLINE_RULE if want_byline else "",
    )
    parts = [f"Outlet: {outlet}", f"URL: {url}", f"Published: {published or 'unknown'}",
             f"Title: {title or ''}", f"Description: {description or ''}"]
    if tags:
        parts.append("Tags: " + ", ".join(tags[:20]))
    if body:
        parts.append("Article text:\n" + body)
    else:
        parts.append("Article text: not available (only the page head was read). Judge from the title, "
                     "description and tags.")
    return system, "\n".join(parts)


_JSON_TYPES = {str: "string", int: "number", float: "number", list: "array", dict: "object", type(None): "null"}


def _flag(result: dict, key: str) -> bool:
    """A classification must be a JSON boolean. Anything else ("false", 1, null, missing) is no answer:
    the article fails and the next run tries it again. The error is stored, so it names only the type:
    the value is model output and can hold a person's name or article text."""
    value = result.get(key)
    if not isinstance(value, bool):
        found = _JSON_TYPES[type(value)] if key in result else "missing"
        raise ValueError(f"LLM answer: {key} must be a boolean, got: {found}")
    return value


def clean(settings, result: dict, *, shown_text: str, byline_text: str, agency_names: list[str]) -> dict:
    """Validate the model output against the configured lists and the text it saw."""
    topic = settings.topic
    folded = fold(shown_text)

    def present(value: str | None) -> bool:
        return bool(value) and fold(value) in folded

    relevant = _flag(result, "is_relevant")
    in_archive = relevant
    if topic.archive_description:
        in_archive = _flag(result, "in_archive") or relevant   # a price story is always in the archive
    angles = [a for a in result.get("angles") or [] if a in topic.angles]
    if in_archive and not angles:
        angles = ["other"]
    quotes = []
    for q in result.get("quoted_sources") or []:
        if not isinstance(q, dict):
            continue
        person = q.get("person_name") if present(q.get("person_name")) else None
        org = q.get("organisation") if present(q.get("organisation")) else None
        title = q.get("person_title") if person and present(q.get("person_title")) else None
        if person or org:
            quotes.append({"organisation": org, "person_name": person, "person_title": title})
    # Competitor names are checked in the text itself; the model's list is not trusted alone.
    competitors = set(mentioned_competitors(topic, shown_text))
    # The alias match alone is kept apart (voltikka_alias_match): outreach trusts it, not the model flag.
    alias = any(re.search(rf"\b{re.escape(fold(b))}", folded) for b in topic.own_brand)
    voltikka = bool(result.get("mentions_voltikka")) or alias

    people: list[str] = []
    agencies: list[str] = []
    byline_folded = fold(byline_text)
    for name in result.get("byline_names") or []:
        if isinstance(name, str) and fold(name) and fold(name) in byline_folded:
            parsed = parse(name, agency_names)
            people += [p for p in parsed.people if p not in people]
            agencies += [a for a in parsed.agencies if a not in agencies]
    summary = (result.get("summary_fi") or "").strip() or None
    return {
        "is_relevant": relevant, "in_archive": in_archive, "angles": angles if in_archive else [],
        "summary_fi": summary,
        "quoted_sources": quotes, "competitors_mentioned": sorted(competitors),
        "mentions_voltikka": voltikka, "voltikka_alias_match": alias, "byline_people": people, "byline_agencies": agencies,
    }


def mentioned_competitors(topic, text: str) -> list[str]:
    folded = fold(text)
    found = []
    for name, aliases in topic.competitors.items():
        for alias in aliases:
            # Finnish case endings (Fortumin, Helenille) follow the alias directly.
            if re.search(rf"\b{re.escape(fold(alias))}(n|lle|lta|sta|ssa|in|ille|ilta|ista|issa|ia)?\b", folded):
                found.append(name)
                break
    return found
