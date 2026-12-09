# Fodo

Fodo is a Claude Code plugin that keeps a todo list for each repo as plain markdown files in
`docs/todo/`, and walks every item through a fixed lifecycle: you add it, Claude plans it into a
PRP (Product Requirements Prompt) by researching the code and asking you clarifying questions until
it is 9/10 confident, then implements it, verifies it against its acceptance criteria and archives
it. A local dashboard shows the items of all your repos on one page.

FODO stands for *Fear Of Dozing Off*. The name was chosen to be quick to type: on a QWERTY keyboard,
`f-o-d-o` alternates hands (left, right, left, right) with very little finger travel.

## Install

```text
/plugin marketplace add pforret/claude-plugins
/plugin install fodo@pforret-claude
```

Once it is listed, you can also add Fodo from the Claude plugin directory.

Supported surface: **Claude Code** (terminal, IDE, desktop Code tab). Fodo works on files in your
local repository with bash and git, so it does nothing useful in claude.ai chat.
The dashboard additionally needs PHP 8.1 or newer.

## Commands

Printed one-pager: [fodo-cheatsheet.pdf](https://github.com/pforret/claude-plugins/blob/main/assets/fodo-cheatsheet.pdf) (source `assets/cheatsheet.html`, rendered with headless Chrome; see DEVELOP.md).

| Command | What it does |
|---------|--------------|
| `/fodo:help` | one-screen overview of every command, grouped, with the happy path and a link to the cheatsheet |
| `/fodo:init` | create `docs/todo/` with `plan/`, `busy/`, `done/`, `skipped/`, `someday/`, `decisions/` and their index files |
| `/fodo:list` | show the planned items (IDs `1`, `2`, …) plus the plan (`P1`…) and busy (`B1`…) tables |
| `/fodo:add [--quick] <text>` | add a bug, change or feature; Claude classifies it, sizes it from the code and writes a plan, and offers to do trivial items right away. `--quick` or several lines capture items without research, to clarify later |
| `/fodo:plan <n>` | research item `n`, ask clarifying questions, write a PRP, move it to `plan/` |
| `/fodo:start <n\|Pn>` | move the item to `busy/` and implement it (following the PRP when there is one) |
| `/fodo:done [Bn]` | verify the acceptance criteria, append a Result section, move it to `done/` |
| `/fodo:skip [id]` | ask for the reason, record it, move the item to `skipped/` |
| `/fodo:someday [id [note] \| S<n> back]` | park an idea in `someday/` (GTD someday/maybe), list parked items (`S1`…), or bring one back to the backlog |
| `/fodo:commit [<message>]` | stage everything, write a short conventional-commit message (or use yours), estimate patch/minor/major like setver, ask once, write the version into VERSION.md, composer.json, package.json, .env.example and plugin.json, update an existing CHANGELOG.md, commit and tag `v<x.y.z>`; never pushes |
| `/fodo:changelog` | create `CHANGELOG.md` (Keep a Changelog 1.1.0) or add the changes since the last version under `[Unreleased]`, grouped, from the commits and the `done/` items in range; optionally release them as a version heading; never commits |
| `/fodo:decide [<decision> \| --gotcha <text>]` | record a decision (why we chose this) in `decisions/` (`D1`…), or a one-line gotcha in `decisions/gotchas.md`, or list them |
| `/fodo:show [id]` | print an item, or a decision (`D<n>`) |
| `/fodo:busy [--all]` | items in progress and planned items, for this repo or every registered repo |
| `/fodo:wait [Bn] <reason> \| [Bn] resume` | mark a busy item as waiting for something (GTD waiting for), or clear it; the busy table and the dashboard show the reason |
| `/fodo:review [planned-days [busy-days]]` | weekly review (GTD): flag backlog items older than 30 days, busy items with no commits to their files for 14 days and PRPs whose code changed since planning, then keep, re-plan, park, skip or start each one |
| `/fodo:repos [prune]` | list the registered repos, or drop the ones that no longer have `docs/todo/` |
| `/fodo:web [stop\|status\|port]` | start, stop or check the dashboard |
| `/fodo:valet [status\|unlink]` | serve the dashboard permanently as `http://fodo.test` with Laravel Valet |
| `/fodo:cli [status\|unlink\|<dir>]` | put a `fodo` command on your PATH, so `fodo list` works in any terminal |

An empty id in `done`, `skip` and `show` means the item you started last. Claude can also run
these commands by itself when you ask in plain words, such as "add this to the todo list".

### Terminal commands (`fodo` / `fodo.sh`)

The skills do their bookkeeping with the helper `scripts/fodo.sh`. After `/fodo:cli` it is on your
PATH as `fodo`; without it, run `bash <plugin>/scripts/fodo.sh <command>`. It works from any folder
inside a repo. Run as `fodo`, it never creates `docs/todo/` by itself: in a repo without it only
`init`, `repos`, `busy --all` and `help` run.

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
| `fodo session` | busy items, decision count and the gotchas whose file is in your diff; `/fodo:list`, `/fodo:add` and `/fodo:start` run it first; read-only |
| `fodo decide <title> [--item <file>] [--by <skill>]` | write a decision skeleton into `decisions/` and print its path |
| `fodo gotcha <text>` | append a dated line to `decisions/gotchas.md` |
| `fodo reindex` | rebuild every `index.md` from the files on disk |
| `fodo repos [prune]` | print the registry of repos, or drop the ones that are gone |
| `fodo help` | print this list |

`/fodo:commit` uses a second helper, `scripts/semver.sh`, for everything that touches a version number:

| Command | What it does |
|---------|--------------|
| `semver.sh current` | the current version: `VERSION.md`, else the highest `v?x.y.z` tag, else `composer.json`, `package.json`, a root `*.sh`; `0.0.0` when none |
| `semver.sh next <patch\|minor\|major> [current]` | the bumped version (minor and major reset the lower parts) |
| `semver.sh files` | the version files present in this repo |
| `semver.sh set <x.y.z>` | write the version into every version file (only the existing `"version"` line of a json file, so its formatting stays) |
| `semver.sh tag <x.y.z>` | create the annotated tag `v<x.y.z>`; refuses when it exists |

`/fodo:list`, `/fodo:add` and `/fodo:start` begin with `fodo.sh session`, which tells Claude which
items are in progress (ID, title, since when, what they wait on), how many decisions are recorded
and the gotchas whose file is in your current diff, so it can pick up where you left off. It prints
nothing in repos without busy items, decisions or gotchas. Fodo ships no hooks: nothing runs
without you typing a command.

### Decisions and gotchas

Items record *what* is done; `docs/todo/decisions/` records *why*. `/fodo:decide <decision>`
writes one small ADR-style file (context, options considered, decision, consequences) linked to
the item you are working on, and `/fodo:decide --gotcha <text>` appends a one-liner to
`decisions/gotchas.md` (start it with `path/to/file:` and `fodo.sh session` shows it whenever that
file is in your diff). The other commands feed the same folder: `/fodo:plan` offers the
choices made during its clarifying questions, `/fodo:done` offers deviations from the spec and
surprising discoveries, `/fodo:add` and `/fodo:start` record a decision you state in plain words,
and `/fodo:review` walks the decisions to keep, supersede or turn into a rule or test. The
dashboard shows the count per repo. The third memory file is the root `CHANGELOG.md`:
`/fodo:changelog` creates or fills it from the commits and the done items since the last version
(Keep a Changelog format, see `reference/changelog.md`), and `/fodo:commit` adds a line per commit.

## Lifecycle and files

`planned → plan (optional) → busy → done | skipped`, with `someday/` on the side for parked ideas
(planned or plan items go there and come back to planned). A busy item that is blocked can be marked
as waiting with `/fodo:wait` (`waiting_on` + `waiting_since` in its frontmatter); it keeps its `B<n>` ID and
loses the marker when it leaves busy. `/fodo:review` walks the stale items; keeping one sets `reviewed`
in its frontmatter, which restarts its age clock, and re-planning sends a plan item back to planned.
Every item is one markdown file named
`<yyyy-mm-dd>.<bug|change|feature>.<slug>.md`, with frontmatter (title, type, size, status, dates,
confidence) and sections for the request, analysis, plan, acceptance criteria, PRP and result.
Each folder has an `index.md` table that the plugin rebuilds from the files, so you can browse the
list on GitHub or in any markdown viewer.

## Dashboard

`/fodo:web` serves a page at `http://127.0.0.1:7787/` with the planned, plan and busy items of
every registered repo; `?all=1` adds someday, done and skipped items. Pass another port as the argument or set
`TODO_WEB_PORT`. The server keeps running after the session ends; stop it with `/fodo:web stop`.

With [Laravel Valet](https://laravel.com/docs/valet) on macOS, `/fodo:valet` serves the same
dashboard permanently as `http://fodo.test`, with no server to start. It keeps working after plugin
updates: every fodo command points the site at the current version. For https, run
`valet secure fodo` yourself (it asks for your password). `/fodo:valet unlink` removes the site.

`/fodo:cli` asks which directory on your PATH to use (such as `~/.local/bin`) and links `fodo` there,
so `fodo list`, `fodo busy --all` or `fodo path 3` work in any terminal, from any subfolder of a
repo. It follows plugin updates like the Valet site. In a repo without `docs/todo/`, `fodo` does not
create it; run `fodo init` there first. `/fodo:cli unlink` removes the command.

`fodo pick` lists the backlog, plan and busy items of the repo (in `fzf` with a preview of the item
when it is installed, otherwise as a numbered list) and opens Claude Code on the one you choose: a
backlog item asks whether to plan or start it, a plan or busy item is started (`/fodo:start`).
Without `claude` on the PATH it prints the command to run instead.

- Busy items get a spinning marker; waiting items (`/fodo:wait`) get a grey pause marker and their reason,
  and are listed after the active ones in the busy panel. Each repo card shows a badge for the Claude Code sessions running
  in that repo ("agent working" or "agent idle"). The busy panel also lists sessions in repos that
  have no busy item. The overview reloads itself every minute; the `/config` page does not.
- A repo's page (click its name) shows its items as a kanban board: Backlog → Plan → Busy
  (with `?all=1` also Someday on the left, and Done → Skipped, the 10 latest of each). Click a card to open its details beside the board
  (`?repo=1#B1`): file, dates, the buttons of its stage and the whole item, rendered.
  `Table view` switches to the full tables.
- **Work from the dashboard, without a terminal.** The buttons run the same skills you would type:
  - *Plan*, *Start* and *Done* on an item, *Add item* on the repo's page and *Commit* on its
    changes page start a Claude Code session in the background (`/fodo:plan`, `/fodo:start`,
    `/fodo:done`, `/fodo:add`, `/fodo:commit`). Each button has a model select and a subagents
    checkbox; the defaults and the permission mode per command are on `/config` (plan and add:
    `acceptEdits`, the others `auto`; proposed models: fable for plan, opus for start, sonnet for the rest).
  - *Edit*, *Skip*, *Someday*, *Back to backlog*, *Wait* and *Resume* change the item directly.
  - One session works per repo at a time.
- **Questions.** A background session cannot show Claude's question dialog. It stores its questions
  next to the item, in `<item>.json`, and stops; the item then shows "needs your answer". Answer
  on the session's page: pick options, type a text, or choose "You decide" to take Claude's
  recommendation. *Save* keeps the round open, so you can come back later; *Send answers* closes
  it and the session continues. The file keeps every round with its options and your answers:
  `fodo questions <item> open` tells whether something is open, `fodo questions <item> get 1.2`
  prints one answer.
- `/runs` (the Runs button) lists the sessions started from the dashboard, of all repos: working,
  waiting for your answer, ended. Click one to follow it: what Claude says, each tool call and its
  output, refused tool calls, your own prompts, each in its own colour. Claude's thinking is not in
  the output; the log only shows that it thought and for how many tokens. A working session
  reloads every 5 seconds and can be stopped; an ended one takes a message that continues the
  same conversation.
- *Changes & commit* on a repo's page shows `git status` and `git diff` of its working tree, so
  you can review what a session did before you click Done or Commit.
- The `?` icon in the top bar opens `/faq`: why the list lives in `docs/todo/`, the happy path, the
  ID forms and every command in detail.
- `/agents` (the Agents button) is a web version of `claude agents`: every Claude Code session on
  this machine, grouped by state (needs input, working, idle, completed) or by repo, with the busy
  item of the session's repo. Click a session to see its title, last prompt and last reply. The page
  only shows them and reloads itself every 15 seconds.
- Repos with nothing in backlog, plan or busy are hidden behind a "Show n empty repos" button.
- `/config` (the gear icon) sets the header font, the body font and the color scheme: Light Colors,
  Light Monochrome, Dark Colors or Dark Monochrome. The fonts are system fonts, with Futura for
  headers and Palatino for body text by default.

## What this plugin runs and writes

- **Bash helper** `scripts/fodo.sh`, run by Claude in your repo: creates and moves files under
  `docs/todo/` (with `git mv` when the file is tracked) and rewrites the `index.md` files. Its
  question commands (`ask`, `answer`, `send`, `questions`) run `scripts/questions.php`, which
  reads and writes the `<item>.json` files; they are the only helper commands that need PHP. For
  `/fodo:review` it reads `git log` of the files an item lists. Only `/fodo:commit` commits and tags, and only when you run it; nothing in fodo ever pushes.
- **No hooks.** `fodo.sh session` (run by `/fodo:list`, `/fodo:add` and `/fodo:start`) reads
  `docs/todo/busy/`, `docs/todo/.current`, `decisions/` and `git status` of the current repo and
  prints a few lines; it writes nothing. Earlier versions ran it as a SessionStart hook; the plugin
  directory only accepts command hooks from verified organizations, so it is a command now.
- **Registry** `~/.claude/todo/repos.csv`: one line per repo that used the plugin (path, name, first
  and last use). Change the folder with `TODO_REGISTRY_DIR`. On first use the plugin copies in, once,
  the repos listed in `~/.claude/state/todo-projects.tsv` (the file of older versions of the `todo`
  skill) whose folder still exists, and writes a `.legacy-imported` marker. That file is only read.
- **Dashboard server** `scripts/web.sh`: starts `php -S 127.0.0.1:<port>` on the plugin's
  `dashboard/` folder, bound to localhost only, writes `web.pid`, `web.port` and `web.log` next to
  the registry, and opens the page in your browser. The page reads the registry, the markdown files
  in each registered repo's `docs/todo/`, the tail of `.git/logs/HEAD` (last activity time) and
  the repo's favicon file if there is one. It executes nothing from those repos. It also reads
  the Claude Code session files `~/.claude/sessions/<pid>.json` (working folder, name, busy/idle)
  and checks with signal 0 that each process is still alive. That check sends no signal. If
  `CLAUDE_CONFIG_DIR` is set, the files are read from there instead of `~/.claude`.
- **Valet site** `scripts/valet.sh` (`/fodo:valet`): never runs `valet` or `sudo`. It creates the
  symlinks `~/.config/valet/Sites/fodo` → `~/.claude/todo/dashboard` → the plugin's `dashboard/`
  (the same link `valet link fodo` makes) and writes the absolute path of `claude` to
  `~/.claude/todo/claude-bin` and your shell's PATH to `~/.claude/todo/path`. The other helpers re-point
  `~/.claude/todo/dashboard` at the current plugin version when it exists. `unlink` removes all three;
  `unlink-todolist` removes an old `todolist` Valet link into `~/.claude/skills/todo` after you confirm.
- **Command link** `scripts/cli.sh` (`/fodo:cli`): never runs `sudo` and never edits your shell
  profile. It creates the symlinks `<chosen dir>/fodo` → `~/.claude/todo/fodo.sh` → the plugin's
  `scripts/fodo.sh` and writes the installed path to `~/.claude/todo/cli-bin`. It refuses to replace
  a `fodo` it did not make. `unlink` removes all three.
- **Agents page** `/agents`: runs `claude agents --json --all` each time the page
  loads (no shell, 5-second timeout; point it at another binary with `FODO_CLAUDE_BIN`).
  The binary is your locally installed Claude Code CLI: the
  path stored in `~/.claude/todo/claude-bin` is used only when it is an absolute path to an
  executable named `claude`. Nothing is downloaded and no fetched code is ever executed. When you open a session, it reads the last 512 KB of that
  session's transcript under `~/.claude/projects/` to show its title, last prompt and last reply.
  Nothing is stored.
- **Dashboard actions** (POST `/act`): the buttons run exactly four programs, each as an argument
  list without a shell: `bash scripts/fodo.sh` (every item change: edit, skip, moves, wait,
  answers), `bash scripts/agent.sh` (starts, resumes and stops sessions), the `claude` CLI that
  `agent.sh` launches, and `git` (`status --short` and `diff HEAD` for the changes page). Nothing
  from a registered repo is included or executed by the dashboard itself. What you type (item
  text, answers, messages, a commit subject) never passes through a shell.
- **Sessions** `scripts/agent.sh`: runs `claude -p "/fodo:<command> <item>"` detached in the repo,
  with `--plugin-dir` pointing at this plugin, your chosen model, the permission mode from
  `/config` (`acceptEdits` or `auto`; `bypassPermissions` is never offered) and an allowlist for
  this plugin's own scripts and files. It writes `~/.claude/todo/runs/<run-id>/` (`meta`, the
  prompts, `out.jsonl` with the session's output, `err.log`) and removes runs older than 30 days.
  Stopping the dashboard does not stop a session; the Stop button on its page does.
- **Guard**: every request must name this machine (`127.0.0.1`, `localhost`, `[::1]` or
  `fodo.<your Valet tld>`); anything else gets a 403, which stops DNS-rebinding pages. Every POST
  must carry the secret of `~/.claude/todo/token` (created on first use, mode 600) and come from
  the dashboard's own origin. Repos are addressed by their registry index, items by a validated
  filename, sessions by a validated id; no request value is used as a path.
- **PATH for sessions** `~/.claude/todo/path`: written by `/fodo:web` and `/fodo:valet` with the
  PATH of your shell, because Valet's PHP has none. Run `/fodo:valet` once more after updating to
  this version (and whenever your PATH changes); without the file, sessions started from
  `fodo.test` only find the tools in the usual system and Homebrew folders.
- **Dashboard settings** `~/.claude/todo/config.json`: written by `/config` when you save (scheme,
  fonts, and the model, permission mode and subagents default per command). Saves need the token
  and the dashboard's own origin. The browser keeps
  the "show empty repos" choice in local storage.
- **No network access**: the plugin and the dashboard send nothing anywhere and load no external
  fonts, scripts or images.

## Your data stays yours

Items are plain markdown files in your repo, readable and editable without the plugin. Any other
tool that follows the same `docs/todo/` layout can work on the same repos. Uninstalling the plugin
leaves your `docs/todo/` items and the registry in place. Privacy policy: [PRIVACY.md](PRIVACY.md).
Questions and bug reports: [GitHub issues](https://github.com/pforret/claude-plugins/issues).

## License

MIT, see [LICENSE](LICENSE).
