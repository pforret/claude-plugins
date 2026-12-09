---
name: skip
description: '[this repo] Skip a docs/todo/ item (planned, plan or busy). Ask for the reason, record it in the item and move it to docs/todo/skipped/. Use when asked to "skip todo 3", "drop this item" or "won''t do B1".'
argument-hint: "[n|Pn|Bn]"
---

Helper: `bash "${CLAUDE_PLUGIN_ROOT}/scripts/fodo.sh"` (run from the repo root; below written as `fodo.sh`).
Read `${CLAUDE_PLUGIN_ROOT}/reference/conventions.md` first: layout, IDs, auto-init and rules.

Arguments (item id; empty = the current item): $ARGUMENTS

## SKIP

Empty id = current item. Any table is allowed.

1. **Ask the user for the reason** (AskUserQuestion, free text). Never guess or skip without one.
2. Resolve the item with `fodo.sh path <id>` and run `fodo.sh skip <path> <reason>`: it appends
   `## Skipped` with the reason and moves the item to `docs/todo/skipped/` (works for planned, plan
   or busy items; a question sidecar moves along). Report the new path it prints.
