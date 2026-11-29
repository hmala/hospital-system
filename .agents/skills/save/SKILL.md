---
name: save
description: Wrap up and save session progress. Updates Current Project State in hospital-memory.md and logs the session in AGENTS.md.
---

# Save Session Progress

Wrap up and save session progress. Updates Current Project State in `hospital-memory.md` and logs the session in `AGENTS.md`.

## Instructions

When `/save` or this skill is invoked:

1. Review all code changes, tests, and features implemented during the current session.
2. Update the `## 4. الحالة الحالية للمشروع (Current Project State)` section in `hospital-memory.md`.
3. Add a concise session entry under `## Session log` in `AGENTS.md`.
4. Run `python -m graphify update .` to ensure knowledge graph is synced.
5. Stage, commit, and push changes directly to GitHub on `main`:
   ```bash
   git add -A
   git commit -m "feat/fix: <clear summary of the session changes>"
   git push origin main
   ```
6. Provide a clear completion report to the user confirming everything is saved and pushed to GitHub.

