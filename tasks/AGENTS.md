# Task tracking system for AI coding agents (legacy)

**Legacy since 2026-12-01.** New work is tracked in Task Buddy (Space `voltikka`, keys `VOL-…`); see `## Task tracking` in the root `AGENTS.md`. Do not create new folders here. Existing folders remain historical records that context files cite. The format below describes how to read them.

A simple task tracking system for maintaining state on long-running agentic development tasks.

Components:
- Spec.md - Documents the overall task and requirements
- Tasks.json - Overall task broken into individual tasks. Each has (at most) name and status
- Decisions.md - Documents any decisions, reasoning and key points made during the development process. This helps future coding agents understand what was done and why.


How the old folders were kept (for reading them; new work uses Task Buddy):
- One folder per task with spec.md, tasks.json and decisions.md.
- Read a task's context files before reading or editing code it touches.

Reviews:
- Old review rounds hold their reports, `summary.md` and `actions.md` in `tasks/<slug>/reviews/<ts>/` (`<ts>` = `YYYY-MM-DDTHH-MM`, Helsinki time). New rounds are Task Buddy task documents (`tasks/<KEY>/reviews/<ts>/`); see `## Code review workflow` in the root `AGENTS.md`.
- Old `spec.md` files list requirements and "Done when" checks as separate items; old review reports number them `S1..Sn`.
