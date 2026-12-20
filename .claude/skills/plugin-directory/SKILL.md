---
name: plugin-directory
description: 'Prepare a plugin in this repo (plugins/*) for the Anthropic Claude Plugin Directory, or fix a directory refusal. Scans a plugin folder for everything the directory''s automated policy has refused before (file types, images, command hooks, shell commands and install steps in text, variables, package and secrets-file names, names close to existing plugins, unquoted YAML) and maps each finding or code (AUTO_REFUSED, LOCAL_CODE_FILE_TYPE, LOCAL_CODE_HOOK_COMMAND, MCP_FORWARDS_CREDENTIAL_ENV, RUNTIME_FETCH_EXEC, REACH_UNKNOWN, UNREAD_ASSET_REFERENCED, NAME_CONFUSABLE, UNKNOWN_KEY) to its known fix. Use when asked to "fix the plugin directory refusal", "check fogue before submitting", "why did the directory refuse X", or when a screenshot of a directory check is pasted.'
argument-hint: "[plugin folder name, e.g. fogue]"
---

# Plugin directory: refusals and fixes

What the Claude Plugin Directory's automated check refused for this repo's plugins (fodo,
fesign/fogue, 2026-10 to 2026-12), why, and what fixed it. Submission steps and the portal itself
are in `docs/publishing.md`; this skill covers the policy findings.

## How to use

1. **Which plugin.** Take the argument, or ask. Work only in `plugins/<name>/`; the directory
   submission is one folder (`pforret/claude-plugins` + `plugins/<name>`), fixed for good.
2. **New or update?** A plugin that was never published is held to stricter text rules than an
   update, but an update must not change its images, or add web addresses outside the README,
   changelog, license and link fields. Ask if unknown.
3. **Screenshot pasted?** Transcribe each finding (title, file, code), look it up in the catalogue
   below, and fix all findings of that round in one go. The check stops at the first blocking
   category, so a fix often reveals the next one: expect several rounds and scan for *every*
   category below before pushing, not only the one shown.
4. **No screenshot?** Run the scan (next section) and fix what it finds.
5. Validate locally (`claude plugin validate --strict plugins/<name>`), report what changed and
   what is left for an appeal. Do not commit or push unless asked; the user pushes and re-runs the
   directory check (each check is per commit; 10 submissions per organization per 24 h).

## Scan

Run from the repo root, with `P=plugins/<name>`:

```bash
P=plugins/<name>
# 1. File types: only Markdown, text, JSON, YAML and PNG/JPEG/GIF/WebP/ICO pass for non-Verified orgs
find "$P" -type f ! -name '*.md' ! -name '*.txt' ! -name '*.json' ! -name '*.yml' ! -name '*.yaml' \
  ! -name '*.png' ! -name '*.jpg' ! -name '*.jpeg' ! -name '*.gif' ! -name '*.webp' ! -name '*.ico' ! -name LICENSE
grep -rlI '^#!' "$P"                                  # no file may start with #!
find "$P" -type f ! -name '*.png' ! -name '*.jpg' ! -name '*.jpeg' ! -name '*.gif' ! -name '*.webp' ! -name '*.ico' \
  -exec cat {} + | wc -c                              # non-image total must stay under 500 KiB
find "$P" -name .DS_Store -o -type l                  # litter and symlinks
# 2. Images: in a new plugin only the icon, and no text may name an image or font file
find "$P" -type f \( -iname '*.png' -o -iname '*.jp*g' -o -iname '*.gif' -o -iname '*.webp' -o -iname '*.svg' -o -iname '*.ico' -o -iname '*.woff*' -o -iname '*.ttf' -o -iname '*.otf' \)
grep -rnIiE '[a-z0-9_-]+\.(png|jpe?g|gif|webp|svg|ico|woff2?|ttf|otf|eot|avif)\b' "$P" | grep -v '"icon":'
# 3. Hooks
ls "$P"/hooks 2>/dev/null; grep -rn '"type": *"command"' "$P"
# 4. Words the text check matches (every file, README and plugin.json included)
grep -rnIiE 'instal|download|npm|npx|yarn|pnpm|pip |brew|composer|gem |bundle|cargo|curl|wget|command -v|git [a-z]|artisan|manage\.py|bin/rails|`grep|`find|find \.' "$P" | grep -v LICENSE
grep -rnIE '\$[A-Za-z_{(]|\$\{|(^|[ `(])--[a-z]' "$P"  # $VARS, ${CLAUDE_PLUGIN_ROOT}, $ARGUMENTS, ${user_config.x}, --options
grep -rnIiE '\.env\b|\.env\.|settings\.(json|py)|\.mcp\.json|CLAUDE\.md|AGENTS\.md|credentials|SessionStart|PreToolUse|allowedTools|node_modules|venv|vendor/|@[a-z-]+/[a-z*]' "$P"
grep -rnIE '&#?[a-z0-9]+;|window\.top|\]\([^)]* [^)]*\)' "$P"   # character codes, address-like code, links with spaces
grep -rnIE 'https?://' "$P" | grep -v plugin.json      # fine in a new plugin, blocks an update outside README/CHANGELOG/LICENSE
# 5. Skill frontmatter must be strict YAML (a value starting with [ is a flow sequence)
for f in "$P"/skills/*/SKILL.md; do ruby -ryaml -e 'YAML.safe_load(File.read(ARGV[0]).split(/^---$/)[1])' "$f" || echo "BAD $f"; done
```

The text check matches words, not meaning: "never install it" is flagged like `npm install`.
Remove the word, do not explain around it.

## Catalogue of findings (blocking first)

### Images or fonts that can't be checked (AUTO_REFUSED)
"In a new plugin, remove every image and font other than the icon. The icon counts too if a skill
or other text names an image file or points to the icon." In an update, keep every image as it is
in the live version, or remove them all.
- fogue, 2026-12-19: `reference/brand.md` (a template) had example paths `public/img/logo.svg`,
  `public/favicon.ico`, `public/apple-touch-icon.png` and "a PNG at 2x". Fix: placeholders in
  words ("path to the main logo file", "a bitmap logo at 2x"). The `"icon": "./.claude-plugin/icon.png"`
  field in plugin.json itself is fine.
- fodo, 2026-10-23 (UNREAD_ASSET_REFERENCED): `index.php` named favicon/apple-touch-icon PNGs and a
  PWA `manifest.json` named icon PNGs. Fix: delete them, use SVGs only. Code must not name
  PNG/JPG/font files.

### Needs a person's approval (AUTO_REFUSED)
"Send data elsewhere, send the user's key to a second domain, fetch instructions from a server, run
a little-known package, have Claude or the user install another plugin, or make a lasting change to
the user's machine."
- fogue, 2026-12-19: `/fogue:audit` offered `npm install -g @google/design.md` or
  `npx -p @google/design.md designmd`. Fix: no installing, no package runners. (Keeping "use it only
  if already installed" then failed the text check below; the validator was dropped entirely and
  audit became Claude's own check.)
- Also suspect: telling Claude to fetch a URL (`curl` of a local page was removed from fogue too),
  telling the user to add a marketplace or install another plugin.

### Commands in the plugin's text / Files with commands or web addresses (AUTO_REFUSED)
"Remove install steps, download and shell commands, package manager names such as npm, variables
such as $TOKEN, and names of settings or credentials files such as .mcp.json from every file,
including the README and plugin.json." Also flagged: hook names (SessionStart), agent files
(CLAUDE.md), Claude Code options (`--allowedTools`), steps that start another AI agent,
`${user_config.name}` in skill text, character codes (`&#39;`), address-like code (`window.top`),
links that aren't plain `[text](target)`. The finding lists files with a reason in brackets
(install, shell command, variable, character code); other files may have it too.

What fogue had to change (2026-12-19, two rounds):
| Flagged text | Replaced with |
|---|---|
| README `## Install` with `/plugin marketplace add`, `/plugin install` | removed; install steps live in the repo's top-level README only |
| "needs Node.js 18", `npm`, `npx`, "install", "download(s/ed)" | removed or reworded ("data files", "third-party packages") |
| `designmd lint …`, `command -v`, `git rev-parse --show-toplevel`, `` `find`/`grep` `` | "check it as audit does", "work from the top of the repo", "a quick search" |
| `php artisan route:list`, `python manage.py show_urls`, `bin/rails routes`, `flask routes`, `curl -s` | read the route files (`routes/web.php`, `urls.py`, `config/routes.rb`); "work from the source files only" |
| `$ARGUMENTS` | "The arguments are …" (Claude Code appends the arguments when the placeholder is absent) |
| `${CLAUDE_PLUGIN_ROOT}/reference/x.md` | "`reference/x.md` of this plugin (two folders up from this skill's folder)" |
| `--no-extract` option | plain argument `no-extract` |
| Sass `$primary`, `$grid-breakpoints`, Remix `$param`, `darken($primary, 10%)` | "the primary colour", "Bootstrap's grid breakpoints", "dynamic segments", "`darken()`" |
| CSS `--lumo-primary-color`, `var(--x)` | "lumo-primary-color", "a CSS `var()`" |
| `.env`, `.env.example`, `settings.py`, "key, password, token" | "files that hold secrets", "framework configuration" |
| `package.json`, `composer.json`, `Gemfile`, `pom.xml`, `build.gradle` as detection hints | "`rails` dependency", "the project manifest" |
| `node_modules/`, `vendor/`, `.venv/`, `venv/` (flagged as "install") | "the folders that hold third-party packages, virtual environments, caches, build output" |
| `@remix-run/*`, `@react-router/*`, `@fontsource`, `laravel/framework` | "Remix or React Router dependency", "self-hosted font packages", "Laravel framework dependency" |

fogue 0.3.7 update, 2026-12-20, "Text changed in a plugin with commands": re-adding a README
`## Install` section (`/plugin install`, `/plugin marketplace add`) made the check list every file
with address-like text: PRIVACY.md (issues URL), conventions.md (DESIGN.md spec URL,
`https://app.test/…` example), design.md (`` `@brand.md` ``, `@brand.md#terminology` sibling
references, "links"), email.md ("link", "URLs", heading "Buttons & Links"). Fix: README install
section dropped again; contact URL → "open an issue in the repository named in the plugin listing";
sibling references written as plain `` `brand.md` `` / "the Terminology section of `brand.md`";
link/URL wording reworded ("clickable text", "unsubscribe option", heading "Buttons"). Install
steps never go in a plugin's own README.

Web addresses do not stop a new plugin. In an update they stop it unless they are only in the
top-level README, changelog, license or link fields (homepage etc.) and no other text names them.

### Files outside the allowed list (LOCAL_CODE_FILE_TYPE)
Non-Verified organizations: only Markdown, text, JSON, YAML and PNG/JPEG/GIF/WebP/ICO; no file
starting with `#!`; non-image files at most 500 KiB together. `.sh`, `.php`, `.css`, `.svg`, `.js`
are refused. There is no way to apply for Verified status.
- fodo, 2026-12-19: every skill runs `scripts/fodo.sh`, the dashboard is PHP/CSS/SVG. Decision
  (`docs/todo/decisions/2026-12-19.fodo-is-distributed-only-through-the.md`): fodo stays
  marketplace-only, not stripped or split. Plugins meant for the directory must be Markdown-only
  from the start (fogue is).

### Hooks of type command (LOCAL_CODE_HOOK_COMMAND)
Refused for non-Verified organizations; `type: prompt` hooks may stay.
- fodo, 2026-11-06: dropped the SessionStart hook; the skills print the same reminder
  (`fodo.sh session`). Decision: `docs/todo/decisions/2026-11-06.drop-the-sessionstart-command-hook-the.md`.

### Name resembles another (NAME_CONFUSABLE, "Will be refused")
A plugin `name` within one or two characters of an existing directory plugin is refused.
- fesign vs Anthropic's `design` → renamed to `fogue` before the first release. fodo vs
  "Nodo"/"Qodo" was only a hold for the reviewer. Check new names against the directory first; the
  name is permanent once submitted (change `displayName` instead).

### May use a credential from the user's machine (MCP_FORWARDS_CREDENTIAL_ENV)
Fires on structure, not on real key handling: reading under `~/.claude/` plus anything that could
send data (`fetch`, `XMLHttpRequest`, `http://` literals, serving HTTP, `proc_open` inheriting the
environment), even shell syntax like `${x:-$y}` or `IFS=$'\t'`. Was a hold (left for the reviewer)
until 2026-12, then blocking together with LOCAL_CODE_FILE_TYPE. Mitigations used in fodo: env
allowlist for child processes, no `fetch`/`http://` in the dashboard, a README/PRIVACY section on
what runs. In a Markdown-only plugin: do not mention API keys, tokens or credential folders.

### Download-and-run (RUNTIME_FETCH_EXEC)
A binary path read at runtime and executed looks like download-and-run. fodo: `proc_open` of the
local `claude` CLI; hardened with an absolute-path + basename `claude` check and a comment. Warning,
not a block.

### Couldn't confirm what the plugin runs (REACH_UNKNOWN)
A part could not be parsed. fodo, 2026-10-28: unquoted `description: [this repo] …` in every
SKILL.md is a YAML flow sequence. Quote every frontmatter value that starts with `[`, `<`, `{` or
contains `: ` (single quotes, double the inner `'`).

### Warnings that need no change
- **Unrecognized field in plugin.json** (UNKNOWN_KEY ×4): `displayName`, `documentationUrl`,
  `supportUrl`, `privacyPolicyUrl`, `termsOfServiceUrl` are directory listing fields; keep them.
- **Field from another tool's manifest** (`icon`): the directory reads it; keep it.
- **Images and fonts passed without a code check** (`icon.png`): note only.
- **Uses hooks** (USES_HOOKS): information only.

## Appeal instead of fixing
Appeal (in the portal, on the finding) when the flagged text is needed and harmless: say what the
text is (a template placeholder, a description of the user's own tool), that the plugin runs
nothing itself, and point at PRIVACY.md. Use it for: a feature that cannot be expressed without a
command, the `…` character if it is ever flagged as a character code, MCP_FORWARDS_CREDENTIAL_ENV
false positives.

## After fixing
- Record a new kind of refusal in this skill's catalogue (finding, file, fix, date).
- Record a non-obvious constraint as a gotcha (`/fodo:decide`) keyed on the file that tripped.
