---
name: add
description: '[this repo] File a design rule into the right docs/design/ file and section: a colour, font or spacing value (design.md), a behaviour such as toggles or hold-to-confirm (interactions.md), an email rule (email.md), a name, logo or term (brand.md), a PDF, CSV, Excel, image or SVG export rule (exports.md), or a user persona or role (personas.md). Use when asked to "add a design rule", "note that buttons are …", "from now on toggles …" or "remember the CSV delimiter is ;" or "our users are mostly on phones".'
argument-hint: "<the rule>"
---

Read `reference/conventions.md` of this plugin (two folders up from this skill's folder) first: file shapes and "Which file a rule belongs in".

The arguments are the rule, in the user's words.

## ADD

1. If `docs/design/` does not exist, say that `/fogue:init` creates it and stop. If the arguments
   are empty, ask for the rule in one line and stop.
2. **Place it.** Pick the file and section from the table in the conventions. Split a rule that
   holds both an exact value and a pattern: the value goes into the frontmatter (an existing key,
   or a new key next to related ones), the pattern into the section prose. A value that belongs in
   another file is referred to (`{design.…}`, `{brand.…}`), never copied.
3. **Check for conflicts.** Read the target section and frontmatter. If the new rule contradicts
   an existing one, show both and ask once with AskUserQuestion: "Replace the old rule
   (Recommended)", "Keep both, with the new one as an exception" or "Cancel".
4. **Edit** only that key and section, in the style of the file (short sentences, one rule per
   bullet or sentence). A design.md value must stay a valid token (see the conventions); check the edited part of
   design.md as audit does and fix any error.
5. **Report** in one line where it went (`docs/design/<file>`, section, key) and quote the new text.
   Do not commit.
