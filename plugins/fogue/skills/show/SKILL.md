---
name: show
description: '[this repo] Print the design rules in docs/design/: all six files, or one of design, interactions, email, brand, exports or personas. Use when asked to "show the design rules", "what are our colours", "show brand.md" or "how do we export CSV" or "who are our users".'
argument-hint: "[design|interactions|email|brand|exports|personas]"
---

Read `reference/conventions.md` of this plugin (two folders up from this skill's folder) first: layout.

The arguments are empty, or one file name without .md.

## SHOW

1. If `docs/design/` does not exist, say that `/fogue:init` creates it and stop.
2. With an argument, print `docs/design/<argument>.md` verbatim (accept it with or without `.md`;
   an unknown name lists the valid ones). Without an argument, print a short table first
   (file, number of sections, number of `<TODO: …>` and `# TODO` placeholders left), then each file
   verbatim, separated by its name as a heading.
3. When the user asked a question ("what are our colours"), answer it from the files after the
   printout, naming the key or section the answer comes from. Change nothing.
