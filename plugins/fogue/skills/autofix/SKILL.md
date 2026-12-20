---
name: autofix
description: '[this repo] Like /fogue:fix, but without questions: investigate one page, route, controller or component (by URL, route path or file), apply every safe change that brings it in line with the design rules and personas in docs/design/, and list the changes that need a decision instead of making them. Use when asked to "autofix the design of /settings", "just make this page follow our design", or for unattended runs.'
argument-hint: "<url | route path | file>"
---

Read `reference/conventions.md` of this plugin (two folders up from this skill's folder) first, especially "Fixing a page".

The arguments are the target.

## AUTOFIX

Ask nothing at any point: this command must also work in a session where nobody answers.

1. If `docs/design/` does not exist, say that `/fogue:init` creates it and stop. If the arguments
   are empty, say that a target is needed (`/fogue:autofix <url | route path | file>`) and stop.
2. **Investigate** as "Fixing a page" steps 1–3 describe and write the numbered findings with their
   class. When it is unclear which code serves the target (two candidate routes or components),
   take none of them: report the candidates and stop.
3. **Apply every safe finding** as "Fixing a page" step 4 describes. Never apply a finding that
   needs a decision, however likely the answer seems; when a safe change turns out to need one
   halfway (it would touch a shared component, or a token is missing), undo that change and move it
   to the decision list.
4. **Report** as step 5 describes: the changes made (file and finding numbers), the checks that ran
   and their result, then **"Needs a decision"**: each finding left, with its alternatives, ready
   for `/fogue:fix <same target>`. Do not commit.
