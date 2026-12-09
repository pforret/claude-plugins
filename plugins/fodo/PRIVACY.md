# Fodo privacy policy

Fodo is a Claude Code plugin by Peter Forret. It runs entirely on your own computer. It collects no
personal data, has no server, uses no analytics or tracking, and sends nothing to the author or to
anyone else.

## What Fodo reads and writes on your computer

- **Your repositories:** the todo items as markdown files in each repo's `docs/todo/` folder. Fodo
  creates, moves and edits these files when you run a `/fodo:` command. Only `/fodo:commit` makes a git
  commit (and a tag), in the repo you run it in and only when you run it; nothing in Fodo ever pushes.
  `/fodo:list`, `/fodo:add` and `/fodo:start` first read the items in `docs/todo/busy/` and the
  gotchas of the current repo and show them to Claude; that changes nothing. Fodo ships no hooks.
- **Registry:** `~/.claude/todo/repos.csv` lists the repos that used Fodo (path, folder name, first and
  last use date), so the dashboard can show them together. On first use, the repos in
  `~/.claude/state/todo-projects.tsv` (written by older versions of the `todo` skill) are copied into
  it once; that file itself is never changed.
- **Dashboard settings:** `~/.claude/todo/config.json` stores the fonts and color scheme you pick on
  the dashboard's settings page. The server's pid, port and log files are also kept in
  `~/.claude/todo/`.
- **Claude Code session files:** the dashboard reads `~/.claude/sessions/<pid>.json` to show which
  repos have a Claude Code session running. It uses only the working folder, session name and
  busy/idle status, and does not store them.
- **Claude Code agent list:** the dashboard's `/agents` page runs `claude agents --json --all` on your
  computer to list your sessions. It is your own locally installed Claude Code CLI; the dashboard
  never downloads or executes fetched code. When you open a session there, it reads the end of that session's
  transcript in `~/.claude/projects/` to show its title, your last prompt and Claude's last reply.
  This is shown only on the page on `127.0.0.1` and is not stored or sent anywhere.
- **Repo details for the dashboard:** the time of the last git activity from `.git/logs/HEAD` and the
  repo's favicon file, if it has one.
- **Actions from the dashboard:** when you click a button on a repo's page, the dashboard changes
  files in that repo and may start Claude Code for you:
  - *Edit, skip, someday, wait and answering questions* run fodo's own helper script
    (`scripts/fodo.sh`) in that repo, which changes files under `docs/todo/` only.
  - *Add, plan, start, done and commit* start your locally installed Claude Code CLI as a
    background session in that repo (`claude -p "/fodo:<command> …"`), with the model and the
    permission mode you set on the settings page (`acceptEdits` or `auto`; never
    `bypassPermissions`). That session works like one you start yourself: it reads and changes
    files in the repo and your conversation is processed by Claude. It runs under your own Claude
    Code login; the dashboard passes on no API keys.
  - *The changes page* runs `git status` and `git diff` in that repo and shows the result.
  These four programs (the `claude` CLI, two fodo scripts and `git`) are the only ones the
  dashboard runs, and nothing from a repo is ever executed by the dashboard itself.
- **Session logs:** each session started from the dashboard writes its output to
  `~/.claude/todo/runs/<id>/` on your computer (what Claude said and did, the prompts you sent).
  The dashboard shows these logs on its Runs pages; they are removed after 30 days.
- **Questions and answers:** when such a session asks you something, the questions, their options
  and your answers are stored in a `.json` file next to the item in the repo's `docs/todo/`. It is
  part of your repo, like the item.
- **Protection of these actions:** the dashboard only answers requests for your computer's own
  names (`127.0.0.1`, `localhost`, `fodo.test`), and every change needs a secret that only your
  dashboard pages carry (`~/.claude/todo/token`), so another website open in your browser cannot
  trigger them. `~/.claude/todo/path` keeps the PATH of the shell that started the dashboard, so
  the sessions find your tools.

The dashboard is served by PHP's built-in web server on `127.0.0.1` only, so other computers can't
reach it. With `/fodo:valet` it is served by your own Laravel Valet as `fodo.test`, which Valet also
binds to your computer only; fodo then keeps two symlinks and the path of `claude` in `~/.claude/todo/`
and one symlink in Valet's `Sites` folder. It loads no external fonts, scripts or images.

With `/fodo:cli`, fodo adds one symlink named `fodo` in the directory on your PATH that you choose,
plus a symlink and a one-line file (`cli-bin`) in `~/.claude/todo/`. It never uses `sudo` and never
changes your shell profile.

## Data shared with Anthropic

Fodo itself shares nothing. When you use it inside Claude Code, your conversation, including the
todo files and code that Claude reads, is processed by Claude under
[Anthropic's privacy policy](https://www.anthropic.com/legal/privacy), like any other Claude Code
session.

## Removing your data

Delete `~/.claude/todo/` to remove the registry and dashboard settings. Each repo's `docs/todo/`
folder holds only your own todo items; delete or keep it as you like.

## Contact

Questions or issues: https://github.com/pforret/claude-plugins/issues
