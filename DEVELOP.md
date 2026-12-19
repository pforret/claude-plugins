# Developing claude-plugins

How to work on the plugins in this repository (`pforret/claude-plugins`, marketplace `pforret-claude`).
For how to use them, see [README.md](README.md).

## Setup

```bash
git clone git@github.com:pforret/claude-plugins.git && cd claude-plugins
```

You need `bats`, `shellcheck` and `php` (8.1+) for the tests, and the `claude` CLI for loading
and validating the plugins.

## Work on fodo

```bash
claude --plugin-dir plugins/fodo          # load the working copy for one session (/reload-plugins after edits)
bats tests/                               # helper (fodo.sh, semver.sh), sessions (agent.sh), release and dashboard tests
shellcheck plugins/fodo/scripts/*.sh
php -l plugins/fodo/dashboard/index.php && php -l plugins/fodo/scripts/questions.php
claude plugin validate --strict plugins/fodo
claude plugin validate --strict .         # marketplace.json
```

The tests never start a real Claude session: `tests/claude-stub.sh` stands in for the `claude` CLI
(`agents` prints a fixture, `-p` records its arguments and prints a canned session). To try the
dashboard's buttons with real sessions, use the sandbox: its own registry, port and throwaway repo,
so your own dashboard, `~/.claude/todo/` and repos stay untouched.

```bash
bin/sandbox.sh            # scratch repo with one backlog item, dashboard on http://127.0.0.1:7791/, haiku by default
bin/sandbox.sh status     # is it running, which sessions were started
bin/sandbox.sh stop       # stop the dashboard and any working session
bin/sandbox.sh clean      # stop and delete /tmp/fodo-sandbox
```

The cheatsheet PDF is rendered from `assets/cheatsheet.html` (edit the HTML, then re-render):

```bash
"/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" --headless=new --disable-gpu --no-pdf-header-footer \
  --print-to-pdf="$PWD/assets/fodo-cheatsheet.pdf" "file://$PWD/assets/cheatsheet.html"
```

Release with `bin/release.sh [patch|minor|major]`: it keeps `VERSION.md` and every `plugin.json`
version equal, runs the checks, tags and pushes. Details and directory-submission steps:
[docs/publishing.md](docs/publishing.md).

## Work on fesign

```bash
claude --plugin-dir plugins/fesign        # load the working copy (skills and templates only: no scripts, no hooks)
claude plugin validate --strict plugins/fesign
npx -p @google/design.md designmd lint plugins/fesign/reference/design.md   # the design.md template: 0 errors, 0 warnings
```

Fesign has no code of its own to test: the skills are prompts and the templates are markdown. Keep
`reference/design.md` clean under Google's linter, and keep the section lists in
`reference/conventions.md` in step with the templates. Try the skills in a scratch repo with a
`tailwind.config.js` and some CSS variables (for init's extraction).

## Add a plugin

1. Create `plugins/<name>/` with its own `.claude-plugin/plugin.json` (name, version, description,
   author, license), a `README.md` of at least 40 words and a `LICENSE`.
2. Add an entry to `.claude-plugin/marketplace.json`:
   `{"name": "<name>", "source": "./plugins/<name>", "description": "…", "category": "…"}`.
   Keep the version out of `marketplace.json`; `bin/release.sh` sets it in `plugin.json`.
3. Add a `## Plugin: <NAME>` chapter to `README.md`, before `## License`, in the same shape as
   the FODO chapter: a short description, `### Install` (`/plugin install <name>@pforret-claude`)
   and `### Use` with example commands and a link to `plugins/<name>/README.md`. README images go in
   `assets/`.
4. Run `claude plugin validate --strict plugins/<name>` and `claude plugin validate --strict .`.

## Layout

```text
.claude-plugin/marketplace.json   marketplace "pforret-claude": one entry per plugin
plugins/fodo/                     the fodo plugin (manifest, skills, scripts, reference, dashboard)
plugins/fesign/                   the fesign plugin (manifest, skills, reference templates; no scripts)
bin/release.sh                    bump VERSION.md + plugin.json, check, tag, push
bin/sandbox.sh                    try the dashboard's buttons with real sessions, away from your own setup
tests/                            bats tests
assets/                           README images (not part of any plugin)
docs/                             project docs (mkdocs), publishing steps, this repo's own docs/todo items
```
