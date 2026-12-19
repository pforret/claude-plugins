#!/usr/bin/env bash
# Headless Claude Code sessions for the fodo dashboard: starts a detached `claude -p "/fodo:<cmd> …"` in a repo,
# resumes it with an answer or a message, stops it and lists the runs. The dashboard calls it; nothing waits on it.
#
# Usage:
#   agent.sh start <repo> <add|plan|start|done|commit> [<item.md>] [--model <m>] [--mode <acceptEdits|auto>]
#                  [--no-subagents] [--bump <as-proposed|patch|minor|major|none>]
#                                  start a run (extra prompt text on stdin: the new item's text, the commit subject);
#                                  prints the run id. One working run per repo.
#   agent.sh resume <run-id>       continue the same session with the message on stdin (exit 4: session is gone)
#   agent.sh stop <run-id>         stop a working run
#   agent.sh status <run-id>       working | asking | stopped | failed | ended
#   agent.sh list                  every run, newest first: id, state, command, item, repo (tab-separated)
#   agent.sh prune                 remove runs older than 30 days that are not working (start does this too)
#
# State lives next to the registry in ${TODO_REGISTRY_DIR:-~/.claude/todo}/runs/<run-id>/: meta (key=value),
# prompt.<turn>.txt, out.jsonl (the session's stream-json output, every turn appended), err.log, pid, exit, stop.
# Questions are not here: a skill stores them in the item's <name>.json (fodo.sh ask) and ends its turn.

# PATH first, with builtins only: under PHP-FPM (Valet) there is no PATH at all. The stored one comes from the
# user's shell (web.sh start, valet.sh link); the session needs it for git, php, bats, node and friends.
STATE="${TODO_REGISTRY_DIR:-}"
[ -n "$STATE" ] || STATE="${HOME:-}/.claude/todo"
stored_path=""
[ -r "$STATE/path" ] && read -r stored_path < "$STATE/path"
claude_bin_file=""
[ -r "$STATE/claude-bin" ] && read -r claude_bin_file < "$STATE/claude-bin"
PATH="${PATH:+$PATH:}${stored_path:+$stored_path:}${claude_bin_file:+${claude_bin_file%/*}:}/opt/homebrew/bin:/usr/local/bin:/usr/bin:/bin:/usr/sbin:/sbin"
export PATH
set -euo pipefail

SCRIPTS="$(cd "$(dirname "$0")" && pwd -P)"
PLUGIN="$(cd "$SCRIPTS/.." && pwd -P)"
RUNS="$STATE/runs"
KEEP_DAYS=30

die() { echo "$*" >&2; exit 1; }

claude_bin() { # FODO_CLAUDE_BIN, else the path stored by /fodo:valet, else claude on the PATH
  if [ -n "${FODO_CLAUDE_BIN:-}" ]; then echo "$FODO_CLAUDE_BIN"; return 0; fi
  case "$claude_bin_file" in /*) [ -x "$claude_bin_file" ] && { echo "$claude_bin_file"; return 0; } ;; esac
  command -v claude 2>/dev/null || die "claude CLI not found (put it on the PATH, run /fodo:valet or set FODO_CLAUDE_BIN)"
}

meta() { # meta <run-dir> <key>  -> value
  local line
  while IFS= read -r line; do
    case "$line" in "$2="*) printf '%s\n' "${line#*=}"; return 0 ;; esac
  done < "$1/meta"
  return 0
}

run_dir() { # run_dir <run-id>  -> its folder; refuses anything that is not a run id
  [[ "${1:-}" =~ ^[0-9]{14}-[0-9a-f]{4}$ ]] || die "bad run id: ${1:-}"
  [ -f "$RUNS/$1/meta" ] || die "no run $1"
  echo "$RUNS/$1"
}

working() { # working <run-dir>  true while its claude process lives
  local pid
  [ -f "$1/pid" ] || return 1
  pid=$(cat "$1/pid" 2>/dev/null || true)
  [ -n "$pid" ] && kill -0 "$pid" 2>/dev/null
}

item_path() { # item_path <repo> <item.md>  -> its file in a stage folder of that repo, or nothing
  local d
  for d in "" plan/ busy/ done/ skipped/ someday/; do
    if [ -f "$1/docs/todo/$d$2" ]; then echo "$1/docs/todo/$d$2"; return 0; fi
  done
  return 0
}

asking() { # asking <run-dir>  true when the run's item has an open round of questions and this is the item's latest run
  local repo item f d
  repo=$(meta "$1" repo); item=$(meta "$1" item)
  [ -n "$item" ] || return 1
  for d in "$RUNS"/*/; do # run ids sort by start time
    [ -f "${d}meta" ] && [[ "${d%/}" > "$1" ]] || continue
    if [ "$(meta "${d%/}" item)" = "$item" ] && [ "$(meta "${d%/}" repo)" = "$repo" ]; then return 1; fi
  done
  f=$(item_path "$repo" "$item")
  [ -n "$f" ] || return 1
  grep -qE '^asking:' <<< "$(sed -n '/^---$/,/^---$/p' "$f")"
}

state() { # state <run-dir>  -> working | asking | stopped | failed | ended   (derived, never stored)
  local code last
  if working "$1"; then echo working; return 0; fi
  if [ -f "$1/stop" ]; then echo stopped; return 0; fi
  code=$(cat "$1/exit" 2>/dev/null || echo "?")
  last=$(tail -n 1 "$1/out.jsonl" 2>/dev/null || true)
  if [ "$code" != 0 ]; then echo failed; return 0; fi
  case "$last" in *'"is_error":true'*) echo failed; return 0 ;; esac
  if asking "$1"; then echo asking; else echo ended; fi
}

notice() { # the system prompt that tells a skill it runs headless (same rule as reference/conventions.md, "Headless runs")
  local helper="bash \"$PLUGIN/scripts/fodo.sh\"" bump="$1"
  cat <<EOF
This session was started headless by the fodo dashboard. No user is at a terminal and AskUserQuestion does not exist. Follow "Headless runs (dashboard)" in the fodo conventions:
- Run every helper call as a single command, with nothing else on the line (no &&, ;, pipe or heredoc): the permission allowlist only matches the whole command.
- At the start, when the command is about an item, run: $helper questions <item .md path>. Rounds marked "sent" are answers the user already gave; never ask those again.
- Whenever a fodo skill tells you to ask the user about an item with AskUserQuestion: with the Write tool, write the questions of that step as one round to a new file next to the item, named like the item but ending in .round.json (docs/todo/plan/x.md gives docs/todo/plan/x.round.json), with this content:
{"skill": "<skill name>", "questions": [
  {"kind": "one", "question": "<question>", "options": [
    {"label": "<label>", "note": "<trade-off>", "recommended": true},
    {"label": "<label>", "note": "<trade-off>"}]},
  {"kind": "text", "question": "<question>", "options": []}
]}
  kind is "one" (exactly one option is taken), "many" (several may be taken) or "text" (free text, options empty); put the recommended option first. Then run: $helper ask <item .md path> <round file path>. On an error fix the file and run it again. Then end your turn with one line saying how many questions wait. Do not continue the skill past the asking step in this turn, never pick an answer yourself, and never write or edit the item's .json file.
- When you are resumed after questions, run: $helper questions <item .md path>, take the newly sent round as the user's reply ("you decide" = use your recommendation and record it as a default) and continue the step that asked.
- The stage rules do not stop a dashboard run that takes over from a session that is gone: /fodo:plan on an item that is already in plan/ but has no "## PRP" yet continues the planning from the sent rounds, and /fodo:start on an item that is already busy continues it from its Steps and Notes.
- A question that is not about an item is not asked: use the value given in the prompt or below, else the skill's recommended option, and say so in your final message. /fodo:add makes no two-minute offer.
EOF
  case "$bump" in
    ""|as-proposed) ;;
    none) echo "- For /fodo:commit: the user chose \"No bump\"; the version stays." ;;
    *) echo "- For /fodo:commit: the user chose the bump level \"$bump\"; use it instead of your estimate." ;;
  esac
}

launch() { # launch <run-dir> <new|resume>  -> starts one turn of the session, detached; returns at once
  local dir="$1" how="$2" bin repo cmd model mode session turn prompt
  local -a args
  bin=$(claude_bin)
  repo=$(meta "$dir" repo); cmd=$(meta "$dir" cmd); model=$(meta "$dir" model); mode=$(meta "$dir" mode)
  session=$(meta "$dir" session)
  turn=$(find "$dir" -maxdepth 1 -name 'prompt.*.txt' | grep -c . || true)
  prompt=$(cat "$dir/prompt.$turn.txt")
  if [ "$how" = new ]; then args=(--session-id "$session"); else args=(--resume "$session"); fi
  args+=(--plugin-dir "$PLUGIN" --model "$model" --permission-mode "$mode" --allowedTools
    "Bash(bash \"$PLUGIN/scripts/fodo.sh\" *)" "Bash(bash $PLUGIN/scripts/fodo.sh *)"
    "Bash(bash \"$PLUGIN/scripts/semver.sh\" *)" "Bash(bash $PLUGIN/scripts/semver.sh *)"
    "Read(/$PLUGIN/**)")
  [ "$cmd" != plan ] || args+=(WebFetch WebSearch)
  [ "$(meta "$dir" subagents)" = yes ] || args+=(--disallowedTools Agent)
  args+=(--append-system-prompt "$(notice "$(meta "$dir" bump)")" --output-format stream-json --verbose)
  rm -f "$dir/exit" "$dir/stop"
  cd "$repo"
  # never nohup: under PHP-FPM it cannot detach. A subshell that ignores HUP outlives the web request;
  # fd 3 is closed for bats, which would otherwise wait for the background process.
  (
    trap '' HUP
    rc=0
    "$bin" -p "${args[@]}" -- "$prompt" & # after "--": a message may start with a dash and must never be read as an option
    echo $! > "$dir/pid"
    wait $! || rc=$?
    echo "$rc" > "$dir/exit"
    rm -f "$dir/pid"
  ) </dev/null >>"$dir/out.jsonl" 2>>"$dir/err.log" 3>&- &
  # the pid file is written by the subshell; wait for it so a state check right after start says "working"
  local i=0
  while [ ! -f "$dir/pid" ] && [ ! -f "$dir/exit" ] && [ $i -lt 50 ]; do sleep 0.1; i=$((i + 1)); done
}

new_uuid() {
  if command -v uuidgen >/dev/null 2>&1; then uuidgen | tr '[:upper:]' '[:lower:]'
  elif [ -r /proc/sys/kernel/random/uuid ]; then cat /proc/sys/kernel/random/uuid
  else # shellcheck disable=SC2016 # PHP code, not shell
    php -r '$b = random_bytes(16); $b[6] = chr(ord($b[6]) & 0x0f | 0x40); $b[8] = chr(ord($b[8]) & 0x3f | 0x80); echo vsprintf("%s%s-%s-%s-%s-%s%s%s", str_split(bin2hex($b), 4)), "\n";'
  fi
}

prune() { # remove run folders older than KEEP_DAYS that are not working
  local cutoff d id
  [ -d "$RUNS" ] || return 0
  cutoff=$(date -v-"$KEEP_DAYS"d +%Y%m%d 2>/dev/null || date -d "$KEEP_DAYS days ago" +%Y%m%d 2>/dev/null || true)
  [ -n "$cutoff" ] || return 0
  for d in "$RUNS"/*/; do
    [ -d "$d" ] || continue
    id=$(basename "$d")
    [[ "$id" =~ ^[0-9]{14}-[0-9a-f]{4}$ ]] || continue
    [ "${id:0:8}" -lt "$cutoff" ] || continue
    working "${d%/}" || rm -rf "${d%/}"
  done
}

start() {
  local use="usage: agent.sh start <repo> <add|plan|start|done|commit> [<item.md>] [--model <m>] [--mode <acceptEdits|auto>] [--no-subagents] [--bump <level>]"
  local repo="${1:-}" cmd="${2:-}" item="" model="" mode="" subagents=yes bump="" text="" prompt id dir d
  [ -n "$repo" ] && [ -n "$cmd" ] || die "$use"
  shift 2
  case "${1:-}" in ""|--*) ;; *) item="$1"; shift ;; esac
  while [ $# -gt 0 ]; do
    case "$1" in
      --model) model="${2:-}"; shift 2 || die "$use" ;;
      --mode) mode="${2:-}"; shift 2 || die "$use" ;;
      --bump) bump="${2:-}"; shift 2 || die "$use" ;;
      --no-subagents) subagents=no; shift ;;
      *) die "$use" ;;
    esac
  done
  case "$cmd" in add|plan|start|done|commit) ;; *) die "bad command: $cmd (use add, plan, start, done or commit)" ;; esac
  case "$cmd" in add) : "${mode:=acceptEdits}" ;; *) : "${mode:=auto}" ;; esac # plan: auto, so it can run code and tests while researching
  case "$cmd" in plan) : "${model:=fable}" ;; start) : "${model:=opus}" ;; *) : "${model:=sonnet}" ;; esac
  case "$model" in fable|opus|sonnet|haiku) ;; *) die "bad model: $model (use fable, opus, sonnet or haiku)" ;; esac
  case "$mode" in acceptEdits|auto) ;; *) die "bad mode: $mode (use acceptEdits or auto)" ;; esac
  case "$bump" in ""|as-proposed|patch|minor|major|none) ;; *) die "bad bump: $bump" ;; esac
  [ -d "$repo/docs/todo" ] || die "no docs/todo/ in $repo"
  repo=$(cd "$repo" && pwd -P)
  case "$repo" in *$'\n'*) die "bad repo path" ;; esac
  case "$cmd" in
    plan|start|done)
      [[ "$item" =~ ^20[0-9]{2}-[0-9]{2}-[0-9]{2}\.(bug|change|feature)\.[a-z0-9-]+\.md$ ]] || die "bad item: $item"
      [ -n "$(item_path "$repo" "$item")" ] || die "no item $item in $repo"
      ;;
    *) [ -z "$item" ] || die "$cmd takes no item" ;;
  esac
  command -v php >/dev/null 2>&1 || die "php not found on the PATH of the session; fodo questions need PHP 8.1+"
  claude_bin >/dev/null
  [ -t 0 ] || text=$(cat)
  text=$(printf '%s' "$text" | sed -E 's/^[[:space:]]+//; s/[[:space:]]+$//')
  case "$cmd" in
    add) [ -n "$text" ] || die "add needs the item text on stdin"; prompt="/fodo:add $text" ;;
    commit) prompt="/fodo:commit${text:+ $text}" ;;
    *) prompt="/fodo:$cmd $item" ;;
  esac
  mkdir -p "$RUNS"
  prune || true
  for d in "$RUNS"/*/; do
    [ -f "${d}meta" ] || continue
    if [ "$(meta "${d%/}" repo)" = "$repo" ] && working "${d%/}"; then
      echo "a run is already working in this repo: $(basename "$d")" >&2; exit 3
    fi
  done
  # run ids sort by start time (asking() relies on it): never two in the same second
  while compgen -G "$RUNS/$(date +%Y%m%d%H%M%S)-*" >/dev/null; do sleep 0.2; done
  id="$(date +%Y%m%d%H%M%S)-$(printf '%04x' $((RANDOM % 65536)))"
  dir="$RUNS/$id"
  mkdir "$dir"
  {
    echo "repo=$repo"; echo "item=$item"; echo "cmd=$cmd"; echo "model=$model"; echo "mode=$mode"
    echo "subagents=$subagents"; echo "bump=$bump"; echo "session=$(new_uuid)"; echo "started=$(date +%s)"
  } > "$dir/meta"
  printf '%s\n' "$prompt" > "$dir/prompt.1.txt"
  launch "$dir" new
  echo "$id"
}

resume() {
  local dir text turn session cfg
  dir=$(run_dir "${1:-}")
  working "$dir" && { echo "run $1 is still working" >&2; exit 3; }
  text=""
  [ -t 0 ] || text=$(cat)
  [ -n "$(printf '%s' "$text" | tr -d '[:space:]')" ] || die "resume needs the message on stdin"
  # a session whose transcript is gone cannot be resumed; the caller then starts a new run instead
  session=$(meta "$dir" session)
  cfg="${CLAUDE_CONFIG_DIR:-${HOME:-}/.claude}"
  compgen -G "$cfg/projects/*/$session.jsonl" >/dev/null || { echo "session $session can no longer be resumed" >&2; exit 4; }
  turn=$(find "$dir" -maxdepth 1 -name 'prompt.*.txt' | grep -c . || true)
  printf '%s\n' "$text" > "$dir/prompt.$((turn + 1)).txt"
  launch "$dir" resume
  echo "$1"
}

stop() {
  local dir pid
  dir=$(run_dir "${1:-}")
  if working "$dir"; then
    pid=$(cat "$dir/pid")
    touch "$dir/stop"
    kill "$pid" 2>/dev/null || true
    local i=0
    while working "$dir" && [ $i -lt 30 ]; do sleep 0.1; i=$((i + 1)); done
    echo "stopped"
  else
    echo "not working"
  fi
}

list() {
  local d
  [ -d "$RUNS" ] || return 0
  while IFS= read -r d; do
    [ -f "$d/meta" ] || continue
    printf '%s\t%s\t%s\t%s\t%s\n' "$(basename "$d")" "$(state "$d")" "$(meta "$d" cmd)" "$(meta "$d" item)" "$(meta "$d" repo)"
  done <<< "$(find "$RUNS" -mindepth 1 -maxdepth 1 -type d | sort -r)"
}

cmd="${1:-}"; shift || true
case "$cmd" in
  start) start "$@" ;;
  resume) resume "${1:-}" ;;
  stop) stop "${1:-}" ;;
  status) d=$(run_dir "${1:-}"); state "$d" ;;
  list) list ;;
  prune) prune ;;
  -h|--help|help|"") sed -n '5,16p' "$0" | sed 's/^# \{0,1\}//' ;;
  *) die "unknown command: $cmd (use start, resume, stop, status, list or prune)" ;;
esac
