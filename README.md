[![Version](https://img.shields.io/github/v/tag/pforret/claude-plugins?label=version&sort=semver)](https://github.com/pforret/claude-plugins/tags) [![License: MIT](https://img.shields.io/github/license/pforret/claude-plugins)](LICENSE) [![Last commit](https://img.shields.io/github/last-commit/pforret/claude-plugins)](https://github.com/pforret/claude-plugins/commits/main) [![Issues](https://img.shields.io/github/issues/pforret/claude-plugins)](https://github.com/pforret/claude-plugins/issues) [![Stars](https://img.shields.io/github/stars/pforret/claude-plugins?style=flat)](https://github.com/pforret/claude-plugins/stargazers) [![Claude Code plugin](https://img.shields.io/badge/Claude_Code-plugin_marketplace-D97757)](https://code.claude.com/docs/en/plugin-marketplaces)

# claude-plugins

Peter Forret's Claude Code plugins. Add the marketplace **`pforret-claude`** once, then install the
plugins you want from it.

| Plugin | What it does |
|--------|--------------|
| [FODO](#plugin-fodo) | per-repo todo workflow in `docs/todo/`: add, plan, start, done, with a dashboard across all your repos |
| [FESIGN](#plugin-fesign) | app design rules in `docs/design/`, so every Claude session designs your app in one consistent style |

```text
/plugin marketplace add pforret/claude-plugins
```

To get new versions, run `/plugin marketplace update pforret-claude`, or turn on auto-update for the
marketplace in `/plugin`.

## Plugin: FODO

Per-repo todo workflow in `docs/todo/`: add items, plan them into PRPs, implement, verify and archive
them, with a local dashboard across all your repos.

FODO stands for *Fear Of Dozing Off*. The name was chosen to be quick to type: on a QWERTY keyboard,
`f-o-d-o` alternates hands (left, right, left, right) with very little finger travel.

One-page overview of every command and the happy path: [assets/fodo-cheatsheet.pdf](assets/fodo-cheatsheet.pdf).

![The fodo dashboard (/fodo:web): busy items and running Claude Code agents across all repos, then one card per repo](assets/dashboard.png)

### Install

```text
/plugin install fodo@pforret-claude
```

### Use

Run these inside a git repo. The first command creates `docs/todo/` if it isn't there yet.

```text
/fodo:add fix the login redirect after password reset    # Claude classifies, sizes and plans it
/fodo:list                                               # planned items 1, 2, … plus plan (P1…) and busy (B1…)
/fodo:plan 1                                             # research + clarifying questions → PRP, item becomes P1
/fodo:start P1                                           # implement it, item becomes B1
/fodo:done                                               # verify the acceptance criteria and archive it
/fodo:skip 2                                             # drop an item, with a reason
/fodo:review                                             # weekly review: go through what has gone stale
/fodo:commit                                             # commit everything with a generated message and a setver-style version bump
/fodo:web                                                # open the dashboard of all your repos
/fodo:valet                                              # or serve it permanently as http://fodo.test (Laravel Valet)
/fodo:cli                                                # put a `fodo` command on your PATH: `fodo list` in any terminal
```

Small items can skip planning: `/fodo:start 1`. Items are plain markdown files, so the todo list is
readable on GitHub too.

### All commands

**Once, after installing the plugin:** set up the dashboard, which shows all your repos. Pick one:

| Command | What it does |
|---------|--------------|
| `/fodo:web [stop\|status\|<port>]` | start, stop or check the local dashboard (`http://127.0.0.1:7787/`); the server keeps running until you stop it |
| `/fodo:valet [status\|unlink]` | or serve it permanently as `http://fodo.test` with Laravel Valet; nothing to start again |

Optionally, `/fodo:cli [status\|unlink\|<dir>]` puts a `fodo` command on your PATH, so `fodo list` or
`fodo busy --all` work in any terminal without Claude Code, and `fodo pick` lets you choose an item
(with fzf if installed) and opens Claude Code on it with `/fodo:plan` or `/fodo:start`.

**Once per repo:**

| Command | What it does |
|---------|--------------|
| `/fodo:help` | one-screen overview of every command, with the happy path and a link to the cheatsheet |
| `/fodo:init` | create `docs/todo/` and its folders. Optional: the first other fodo command in a new repo does it too |

**Day to day, in the current repo.** These only read and change the `docs/todo/` of the repo you are
in. IDs: `1`, `2`, … = backlog · `P1` = planned with a PRP · `B1` = busy · `S1` = someday ·
`D1` = decision. An empty id means the item you started last.

| Command | What it does |
|---------|--------------|
| `/fodo:add [--quick] <text>` | add a bug, change or feature; Claude classifies, sizes and plans it. `--quick` captures without research |
| `/fodo:list` | show the backlog, plus the plan and busy tables |
| `/fodo:show [id]` | print an item |
| `/fodo:plan <n>` | research the item, ask clarifying questions, write a PRP; it becomes `P<n>` |
| `/fodo:start <n\|Pn>` | implement the item (following its PRP if it has one); it becomes `B<n>` |
| `/fodo:done [Bn]` | verify the acceptance criteria, write the result, archive it |
| `/fodo:skip [id]` | drop an item, with a reason |
| `/fodo:someday [id [note] \| S<n> back]` | park an idea for later, list parked ideas, or bring one back |
| `/fodo:wait [Bn] <reason> \| [Bn] resume` | mark a busy item as blocked (waiting for a review, an answer, …), or clear it |
| `/fodo:decide [<decision> \| --gotcha <text>]` | record why you chose something (a small ADR in `decisions/`, `D1`…), a one-line gotcha, or list them |
| `/fodo:review [planned-days [busy-days]]` | weekly review: flag stale backlog, plan and busy items; keep, re-plan, park, skip or start each one |
| `/fodo:busy` | what is in progress and planned in this repo |
| `/fodo:changelog` | create `CHANGELOG.md` (Keep a Changelog) or add what changed since the last version, from commits and done items; never commits |
| `/fodo:commit [<message>]` | stage and commit with a short generated message (or yours); estimates patch/minor/major like setver, asks once, writes the version into `VERSION.md`, `composer.json`, `package.json`, `.env.example`, `plugin.json`, updates an existing `CHANGELOG.md`, tags `v<x.y.z>`; never pushes |

**Across all your repos.** fodo remembers every repo you use it in (in `~/.claude/todo/repos.csv`,
on this machine only):

| Command | What it does |
|---------|--------------|
| `/fodo:busy --all` | what is in progress and planned, in every repo |
| `/fodo:repos [prune]` | list all the repos fodo knows about, or drop the ones that are gone |

The dashboard (`/fodo:web` or `http://fodo.test`) shows the same overview of all repos in the browser.
From a repo's page you can also run the whole workflow there: add an item, plan it, answer Claude's
questions, start it, review the changes, finish and commit, without a terminal.

**In a terminal**, after `/fodo:cli`: the `fodo` command is the helper script the skills use
(`plugins/fodo/scripts/fodo.sh`). It works from any folder inside a repo; in a repo without
`docs/todo/` only `init`, `repos`, `busy --all` and `help` run.

| Command | What it does |
|---------|--------------|
| `fodo init` | create `docs/todo/` and its folders (idempotent) |
| `fodo list` | the backlog, plus the plan and busy tables and the emoji legend |
| `fodo busy [--all]` | busy and plan items of this repo, or of every registered repo |
| `fodo pick` | choose a backlog, plan or busy item (fzf or a number) and open Claude Code on it with `/fodo:plan` or `/fodo:start` |
| `fodo path <id>` | the file path of item `1` / `P1` / `B1` / `S1` / `D1` / a filename / `""` (the current item) |
| `fodo current` | the file path of the item last moved to busy |
| `fodo move <id> <stage>` | move an item to `plan`, `busy`, `done`, `skipped`, `someday` or `planned`, and reindex |
| `fodo move-file <file> <stage>` | the same, by file path |
| `fodo set <file> <key> <value>` | set a frontmatter field (e.g. `confidence`) and reindex |
| `fodo unset <file> <key>` | remove a frontmatter field and reindex |
| `fodo wait <file> <reason>` | mark a busy item as waiting for something |
| `fodo resume <file>` | clear the waiting marker |
| `fodo retype <file> <bug\|change\|feature>` | correct the type of a quick item (renames it, prints the new path) |
| `fodo edit <file>` | replace the item's text below the frontmatter with stdin; the `# heading` sets the title |
| `fodo skip <file> [reason]` | record the reason (or stdin) under `## Skipped` and move the item to `skipped/` |
| `fodo ask <file> <round.json>` | headless sessions: store a round of questions in the item's `<name>.json` (needs PHP) |
| `fodo answer <file> <id> [--pick <k>]… [--decide]` | answer one question of the open round; free text on stdin |
| `fodo send <file>` | close the open round once every question has an answer |
| `fodo questions <file> [open\|get <id>\|json]` | every round as text; `open`: number of open questions (exit 1 when no round is open); `get 1.2`: one answer |
| `fodo stale [--planned <days>] [--busy <days>]` | stale backlog, plan and busy items (used by `/fodo:review`); read-only |
| `fodo decide <title> [--item <file>] [--by <skill>]` | write a decision skeleton into `decisions/` and print its path |
| `fodo gotcha <text>` | append a dated line to `decisions/gotchas.md` |
| `fodo reindex` | rebuild every `index.md` from the files on disk |
| `fodo repos [prune]` | print the registry of repos, or drop the ones that are gone |
| `fodo help` | print this list |

The [fodo README](plugins/fodo/README.md) has the details: lifecycle, the dashboard (PHP 8.1+), and
what the plugin reads and writes.

## Plugin: FESIGN

App design rules in `docs/design/`, so every Claude session designs and redesigns your app in one
consistent style: `design.md` (colours, type, spacing, components, in Google's
[DESIGN.md](https://github.com/google-labs-code/design.md) format), `interactions.md` (toggles,
hold-to-confirm, skeletons), `email.md`, `brand.md` (names, logos, terminology) and `exports.md`
(PDF, CSV, Excel, images, SVG).

FESIGN is to design what FODO is to todo.

### Install

```text
/plugin install fesign@pforret-claude
```

### Use

```text
/fesign:init                                         # docs/design/ from templates + values and layout extracted from your code
/fesign:add toggles save immediately, no Save button # files the rule in the right file and section
/fesign:show brand                                   # print one rule file (or all)
/fesign:fix https://myapp.test/settings              # list where a page breaks the rules, pick the fixes
/fesign:autofix /invoices                            # apply the safe fixes without asking
/fesign:audit                                        # lint design.md with Google's validator, review the rest
```

### All commands

Run these inside the repo of your app. They read and change only its `docs/design/`.

| Command | What it does |
|---------|--------------|
| `/fesign:init [--no-extract]` | create `docs/design/` from the templates, offer to extract the colours, fonts, spacing, layout and names already in the code (Tailwind, CSS/Sass variables, theme files, design tokens, base layouts of JS, Python, Java, Ruby and PHP frameworks), then ask about what is still missing |
| `/fesign:add <rule>` | file a rule into the right file and section |
| `/fesign:show [file]` | print all rules, or one file (`design`, `interactions`, `email`, `brand`, `exports`) |
| `/fesign:fix <url\|route\|file>` | list where one page breaks the rules and let you choose which changes to apply |
| `/fesign:autofix <url\|route\|file>` | the same without questions: apply every safe change, list the ones that need a decision |
| `/fesign:audit [file]` | lint `design.md` with Google's validator (offers to install it) and review the other files for section order, broken references and leftover placeholders |

You don't need a command to use the rules: Claude reads `docs/design/` on its own before UI, copy,
email or export work, in any repo that has that folder. Details:
[plugins/fesign/README.md](plugins/fesign/README.md).

## License

MIT. Working on the plugins themselves: see [DEVELOP.md](DEVELOP.md).
