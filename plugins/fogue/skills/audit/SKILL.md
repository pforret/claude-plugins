---
name: audit
description: '[this repo] Check the design rules in docs/design/: check design.md against Google''s DESIGN.md format, and review interactions.md, email.md, brand.md, exports.md and personas.md for section order, broken references and leftover placeholders. Use when asked to "audit the design rules", "lint design.md", "check docs/design" or "is our design.md valid".'
argument-hint: "[design|interactions|email|brand|exports|personas]"
---

Read `reference/conventions.md` of this plugin (two folders up from this skill's folder) first: file shapes, "How audit reports" and
"What audit checks".

The arguments are empty (all rule files) or one file name.

## AUDIT

1. If `docs/design/` does not exist, say that `/fogue:init` creates it and stop.
2. **Check design.md** (when it is audited) against "What audit checks" in the conventions: read
   the file, parse its frontmatter, and note each finding with its line.
3. **Review the other files** (and design.md's prose) against the conventions: known `##`
   sections in the fixed order (and the `###` order inside `## PDF` in exports.md), no duplicate
   headings, frontmatter that parses as YAML, every `{design.…}` and `{brand.…}` reference
   pointing at an existing key, animation timing (a transition's duration or easing) only in
   design.md `motion`, the personas.md checks (unique `id`, a `###` per `id`, `routes` starting
   with `/`), and the `<TODO: …>` and `# TODO` placeholders left. Read the files; there is no script for this.
4. **Report** as the conventions describe: findings grouped by file, `<file>:<line> <severity>
   <rule>: <message>`, then `N errors, N warnings, N infos`. Offer to fix the errors and warnings; fix only after a yes.
   Do not commit.
