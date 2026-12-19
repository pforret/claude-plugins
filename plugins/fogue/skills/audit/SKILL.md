---
name: audit
description: '[this repo] Check the design rules in docs/design/: lint design.md with Google''s official design.md validator when it is installed, and review interactions.md, email.md, brand.md and exports.md for section order, broken references and leftover placeholders. Use when asked to "audit the design rules", "lint design.md", "check docs/design" or "is our design.md valid".'
argument-hint: "[design|interactions|email|brand|exports]"
---

Read `${CLAUDE_PLUGIN_ROOT}/reference/conventions.md` first: file shapes, "How audit reports" and
"The validator".

Arguments (empty = all five files, or one file name): $ARGUMENTS

## AUDIT

1. If `docs/design/` does not exist, say that `/fogue:init` creates it and stop.
2. **Find the validator** (only when design.md is audited). Run `command -v designmd`.
   - Found: use it.
   - Not found: skip the lint and go to step 4. Do not install or download it, and do not run it
     through npx or any other package runner; say in the report that Google's validator
     (`designmd`) is not installed, so only the review ran.
3. **Lint design.md**: `designmd lint docs/design/design.md`. It prints JSON
   (`findings[]` with `severity`, `path`, `message`; `summary`); exit code 1 means errors. Map each
   finding's `path` to a line in the file where you can.
4. **Review the other files** (and design.md's prose) against the conventions: known `##`
   sections in the fixed order (and the `###` order inside `## PDF` in exports.md), no duplicate
   headings, frontmatter that parses as YAML, every `{design.…}` and `{brand.…}` reference
   pointing at an existing key, animation timing (a transition's duration or easing) only in
   design.md `motion`, and the `<TODO: …>` and `# TODO` placeholders left. Read the files; there is no script for this.
5. **Report** as the conventions describe: findings grouped by file, `<file>:<line> <severity>
   <rule>: <message>`, then `N errors, N warnings, N infos`, and say whether the lint ran or was
   skipped (and why). Offer to fix the errors and warnings; fix only after a yes.
   Do not commit.
