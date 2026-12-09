#!/usr/bin/env bash
# Sandbox for trying the fodo dashboard's buttons with real Claude Code sessions, from this working copy.
# It has its own registry, port and throwaway repo, so your real dashboard, ~/.claude/todo/ and repos stay untouched.
#
# Usage:
#   bin/sandbox.sh [start]   create the scratch repo (once), start the dashboard and open http://127.0.0.1:7791/ in your browser
#   bin/sandbox.sh status    whether it runs, and the sessions started in it
#   bin/sandbox.sh stop      stop the dashboard (the scratch repo and the session logs stay)
#   bin/sandbox.sh clean     stop it and delete the scratch repo and its registry
#
# Environment: FODO_SANDBOX_DIR (default /tmp/fodo-sandbox: repo/ and reg/ inside), FODO_SANDBOX_PORT (default 7791).
# Every button defaults to the haiku model here, to keep the sessions cheap; change it per click or on /config.
# The sessions are real: they use your Claude Code login and show up in your Claude Code history.
set -euo pipefail

SCRIPTS="$(cd "$(dirname "$0")/../plugins/fodo/scripts" && pwd)"
BASE="${FODO_SANDBOX_DIR:-/tmp/fodo-sandbox}"
REPO="$BASE/repo"
export TODO_REGISTRY_DIR="$BASE/reg"
export TODO_WEB_PORT="${FODO_SANDBOX_PORT:-7791}"
# never the stub or config dir of a test run that happens to be exported in this shell
unset FODO_CLAUDE_BIN CLAUDE_CONFIG_DIR

seed() { # the scratch repo: one script, one commit, docs/todo/ with one backlog item to plan
  [ -d "$REPO/docs/todo" ] && return 0
  mkdir -p "$REPO" "$TODO_REGISTRY_DIR"
  cd "$REPO"
  git init -q
  git config user.email sandbox@example.com
  git config user.name "fodo sandbox"
  printf '#!/usr/bin/env bash\necho "hello"\n' > greet.sh
  git add greet.sh
  git commit -qm "init"
  bash "$SCRIPTS/fodo.sh" init >/dev/null
  cat > "docs/todo/$(date +%Y-%m-%d).feature.greet-by-name.md" <<EOF
---
title: Let greet.sh greet someone by name
type: feature
size: unknown
status: planned
created: $(date +%Y-%m-%d)
files:
  - (unknown)
---

# Let greet.sh greet someone by name

## Request
greet.sh should be able to greet someone by name. I have not decided how the name is passed, or what happens when no name is given.
EOF
  bash "$SCRIPTS/fodo.sh" reindex >/dev/null
  # cheap sessions by default; the dashboard fills in every other setting
  [ -f "$TODO_REGISTRY_DIR/config.json" ] || cat > "$TODO_REGISTRY_DIR/config.json" <<'EOF'
{"runs": {"add": {"model": "haiku"}, "plan": {"model": "haiku"}, "start": {"model": "haiku"}, "done": {"model": "haiku"}, "commit": {"model": "haiku"}}}
EOF
  echo "created the scratch repo $REPO"
}

start() {
  command -v claude >/dev/null 2>&1 || { echo "claude CLI not found on the PATH; the buttons need it" >&2; exit 1; }
  seed
  local out url="http://127.0.0.1:$TODO_WEB_PORT/"
  out=$(bash "$SCRIPTS/web.sh" start)
  echo "$out"
  # web.sh opens the browser when it starts the server; when it already ran, open the page here
  case "$out" in "already running"*)
    if command -v open >/dev/null 2>&1; then open "$url" >/dev/null 2>&1 || true
    elif command -v xdg-open >/dev/null 2>&1; then xdg-open "$url" >/dev/null 2>&1 || true
    fi ;;
  esac
  cat <<EOF

Try it (every button starts a real session with the haiku model):
  1. click "repo", then the card "Let greet.sh greet someone by name", then Plan
  2. answer the questions on the run page: Save keeps them, Send answers continues the session
  3. Start, then "Changes" for the diff, then Done, then Commit on the changes page
  4. "Runs" in the header lists every session; "Add item" on the repo page files a new one

Stop: bin/sandbox.sh stop     Remove everything: bin/sandbox.sh clean
EOF
}

status() {
  bash "$SCRIPTS/web.sh" status
  [ -d "$TODO_REGISTRY_DIR/runs" ] || { echo "no sessions yet"; return 0; }
  echo "sessions (id, state, command, item):"
  bash "$SCRIPTS/agent.sh" list | cut -f1-4
}

stop_runs() { # stop the sessions that still work; web.sh stop leaves them alone
  local id state
  [ -d "$TODO_REGISTRY_DIR/runs" ] || return 0
  while IFS=$'\t' read -r id state _; do
    [ "$state" = working ] && bash "$SCRIPTS/agent.sh" stop "$id" >/dev/null && echo "stopped session $id"
  done <<< "$(bash "$SCRIPTS/agent.sh" list)"
  return 0
}

cmd="${1:-start}"
case "$cmd" in
  start) start ;;
  status) status ;;
  stop) stop_runs; bash "$SCRIPTS/web.sh" stop ;;
  clean)
    stop_runs
    bash "$SCRIPTS/web.sh" stop >/dev/null
    case "$BASE" in /|"$HOME"|"") echo "refusing to delete $BASE" >&2; exit 1 ;; esac
    [ ! -e "$BASE" ] || [ -d "$BASE/reg" ] || [ -d "$BASE/repo" ] || { echo "$BASE is not a fodo sandbox; not deleting it" >&2; exit 1; }
    rm -rf "$BASE/repo" "$BASE/reg"
    rmdir "$BASE" 2>/dev/null || true
    echo "removed $BASE"
    ;;
  -h|--help|help) sed -n '2,13p' "$0" | sed 's/^# \{0,1\}//' ;;
  *) echo "unknown command: $cmd (use start, status, stop or clean)" >&2; exit 1 ;;
esac
