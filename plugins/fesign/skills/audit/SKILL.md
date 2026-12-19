---
name: audit
description: '[this repo] Check the design rules in docs/design/: lint design.md with Google''s official design.md validator (offers to install it the first time), and review interactions.md, email.md, brand.md and exports.md for section order, broken references and leftover placeholders. Use when asked to "audit the design rules", "lint design.md", "check docs/design" or "is our design.md valid".'
argument-hint: "[design|interactions|email|brand|exports]"
---

Read `${CLAUDE_PLUGIN_ROOT}/reference/conventions.md` first: file shapes, "How audit reports" and
"The validator".

Arguments (empty = all five files, or one file name): $ARGUMENTS

## AUDIT

1. If `docs/design/` does not exist, say that `/fesign:init` creates it and stop.
2. **Find the validator** (only when design.md is audited). Run `command -v designmd`.
   - Found: use `designmd`.
   - Not found: check Node with `node --version` (18 or newer needed).
     - No Node, or too old: say that the lint needs Node 18+ and is skipped, and go to step 4.
     - Node is fine: ask once with AskUserQuestion: "design.md is checked with Google's validator
       (@google/design.md, npm). Install it?", options:
       "Install globally (Recommended)" (runs `npm install -g @google/design.md`; later audits use it directly),
       "Run it with npx this time" (no install; `npx -p @google/design.md designmd`, downloads it on first use) and
       "Skip the lint" (review only).
       Never install without this answer. After "Install globally", run the install and then
       `command -v designmd`; if the install fails, show its error and use the npx form instead.
3. **Lint design.md**: `designmd lint docs/design/design.md` (or the npx form). It prints JSON
   (`findings[]` with `severity`, `path`, `message`; `summary`); exit code 1 means errors. Map each
   finding's `path` to a line in the file where you can.
4. **Review the other files** (and design.md's prose) against the conventions: known `##`
   sections in the fixed order (and the `###` order inside `## PDF` in exports.md), no duplicate
   headings, frontmatter that parses as YAML, every `{design.…}` and `{brand.…}` reference
   pointing at an existing key, animation timing (a transition's duration or easing) only in
   design.md `motion`, and the `<TODO: …>` and `# TODO` placeholders left. Read the files; there is no script for this.
5. **Report** as the conventions describe: findings grouped by file, `<file>:<line> <severity>
   <rule>: <message>`, then `N errors, N warnings, N infos`, and say whether the lint ran, ran
   through npx or was skipped (and why). Offer to fix the errors and warnings; fix only after a yes.
   Do not commit.
