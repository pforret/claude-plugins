#!/usr/bin/env bash
# Helper for the fodo Claude Code plugin (/fodo:* skills). The skills run it as
# bash "${CLAUDE_PLUGIN_ROOT}/scripts/fodo.sh" <command>; /fodo:cli also links it as `fodo` on your PATH.
#
# Commands:
#   fodo.sh init                 create docs/todo/{plan,busy,done,skipped,someday,decisions} + index files (idempotent)
#   fodo.sh list                 print planned items with reference numbers (+ plan/busy tables if non-empty)
#   fodo.sh reindex              rebuild every index.md from the files on disk
#   fodo.sh path <id>            print the file path of item <id> (1 / P1 / B1 / S1 / filename / "" = current)
#   fodo.sh current              print the file path of the item last moved to busy
#   fodo.sh move <id> <plan|busy|done|skipped|someday|planned>   move item <id> and reindex
#   fodo.sh move-file <file> <plan|busy|done|skipped|someday|planned>
#   fodo.sh set <file> <key> <value>               set/replace a frontmatter field and reindex
#   fodo.sh unset <file> <key>                     remove a frontmatter field and reindex
#   fodo.sh wait <file> <reason>                   mark a busy item as waiting (waiting_on + waiting_since)
#   fodo.sh resume <file>                          clear the waiting marker of an item
#   fodo.sh retype <file> <bug|change|feature>     correct the type of a quick item (size: unknown); renames it
#   fodo.sh edit <file>                            replace the item's body (below the frontmatter) with stdin
#   fodo.sh skip <file> [reason]                   record the reason (or stdin) under "## Skipped" and move to skipped/
#   fodo.sh ask <file> <round.json>                headless skills: store a round of questions in <name>.json (needs PHP)
#   fodo.sh answer <file> <id> [--pick <k>]… [--decide]   answer one question of the open round (free text on stdin)
#   fodo.sh send <file>                            close the open round once every question is answered
#   fodo.sh questions <file> [open|get <id>|json]  the rounds as text / open count (exit 1: none open) / one answer / raw
#   fodo.sh busy [--all]         busy + plan tables of this repo (or of all registered repos)
#   fodo.sh repos [prune]        print the registry / remove rows whose path has no docs/todo/ any more
#   fodo.sh stale [--planned <days>] [--busy <days>]   stale planned/plan/busy items (/fodo:review); read-only
#   fodo.sh decide <title> [--item <file>] [--by <skill>]   write a decision skeleton into decisions/ and print its path
#   fodo.sh gotcha <text>        append a dated line to decisions/gotchas.md ("path/to/file: text" ties it to a file)
#   fodo.sh session              busy items, decision count and the gotchas for files in the current diff (the skills run it first)
#   fodo.sh pick                 choose a backlog, plan or busy item (fzf or a number) and open Claude Code on it
# IDs: 1,2,.. = planned table   P1,P2,.. = plan table   B1,B2,.. = busy table   S1,S2,.. = someday table
#      D1,D2,.. = decisions table (docs/todo/decisions/, never moved)
#
# Environment: TODO_ROOT (default docs/todo, relative to the git toplevel),
#   TODO_REGISTRY_DIR (default ~/.claude/todo).
# Global registry: every repo that runs init/list/reindex/move is upserted into
#   $TODO_REGISTRY_DIR/repos.csv (default ~/.claude/todo/repos.csv), columns "path","name","registered","last_seen".
#   The older todo skill's ~/.claude/state/todo-projects.tsv (TODO_LEGACY_REGISTRY) is copied in once
#   (marker $TODO_REGISTRY_DIR/.legacy-imported).
# ROOT is reassigned on purpose inside the per-repo subshell of busy_all
# shellcheck disable=SC2030,SC2031
set -euo pipefail
# the real location of this script, also when it runs through the /fodo:cli links (<bin>/fodo -> ~/.claude/todo/fodo.sh -> here)
self="$0"
while [ -L "$self" ]; do
  link_t=$(readlink "$self")
  case "$link_t" in /*) self="$link_t" ;; *) self="$(dirname "$self")/$link_t" ;; esac
done
SELF_DIR="$(cd "$(dirname "$self")" && pwd)"
SELF="$SELF_DIR/$(basename "$self")"
ROOT="${TODO_ROOT:-docs/todo}"
# a relative ROOT is always taken from the repo root, so the command works from any subdirectory
case "$ROOT" in /*) ;; *) cd "$(git rev-parse --show-toplevel 2>/dev/null || pwd)" ;; esac

field() { # field <file> <key>  -> frontmatter value
  sed -n '/^---$/,/^---$/p' "$1" | grep -E "^$2:" | head -1 | sed -E "s/^$2:[[:space:]]*//; s/^\"(.*)\"$/\1/"
  return 0
}

item_files() { # item_files <dir>
  find "$1" -maxdepth 1 -type f -name '20*.md' 2>/dev/null | sort
}

files_of() { # files_of <file>  -> the paths of the "files:" list in the frontmatter, one per line
  sed -n '/^---$/,/^---$/p' "$1" | awk '
    /^files:/ { f=1; next }
    f && /^[[:space:]]*-[[:space:]]+/ { sub(/^[[:space:]]*-[[:space:]]+/, ""); sub(/[[:space:]]+#.*$/, ""); gsub(/^["`'"'"']+|["`'"'"']+$/, ""); if ($0 != "" && $0 != "(unknown)") print; next }
    f { exit }'
  return 0
}

epoch() { # epoch <yyyy-mm-dd>  -> seconds since 1970 (BSD date first, GNU fallback); empty when unparsable
  [ -n "${1:-}" ] || return 0
  date -j -f %Y-%m-%d "$1" +%s 2>/dev/null || date -d "$1" +%s 2>/dev/null || true
}

days_since() { # days_since <yyyy-mm-dd>  -> whole days between that date and today; empty when unparsable
  local past now
  past=$(epoch "${1:-}"); now=$(epoch "$(date +%Y-%m-%d)")
  [ -n "$past" ] && [ -n "$now" ] || return 0
  echo $(( (now - past) / 86400 ))
}

later() { # later <a> <b>  -> the later of two yyyy-mm-dd strings (either may be empty)
  if [ -z "${1:-}" ]; then echo "${2:-}"; elif [ -z "${2:-}" ]; then echo "$1"; elif [[ "$1" > "$2" ]]; then echo "$1"; else echo "$2"; fi
}

in_git() { git rev-parse --is-inside-work-tree >/dev/null 2>&1; }

last_commit() { # last_commit <file>  -> date of the last commit touching any of its files: paths; empty if none / no git
  local paths; paths=$(files_of "$1")
  [ -n "$paths" ] && in_git || return 0
  # shellcheck disable=SC2086
  git log -1 --format=%cs -- $paths 2>/dev/null || true
}

commits_after() { # commits_after <file> <yyyy-mm-dd>  -> number of commits to its files: paths after that day
  local paths; paths=$(files_of "$1")
  { [ -n "$paths" ] && [ -n "$2" ] && in_git; } || { echo 0; return 0; }
  # shellcheck disable=SC2086
  git log --oneline --after="$2 23:59:59" -- $paths 2>/dev/null | grep -c . || true
}

stale() { # stale [--planned <days>] [--busy <days>]  -> markdown table of stale items (never writes)
  local planned_max=30 busy_max=14 use="usage: fodo.sh stale [--planned <days>] [--busy <days>]"
  while [ $# -gt 0 ]; do
    case "$1" in
      --planned) [[ "${2:-}" =~ ^[0-9]+$ ]] || { echo "$use" >&2; exit 1; }; planned_max=$2; shift 2 ;;
      --busy)    [[ "${2:-}" =~ ^[0-9]+$ ]] || { echo "$use" >&2; exit 1; }; busy_max=$2; shift 2 ;;
      *) echo "$use" >&2; exit 1 ;;
    esac
  done
  [ -f "$ROOT/index.md" ] || init >/dev/null
  local rows="" n f base ref reviewed created since last d c why reason
  n=0
  while IFS= read -r f; do
    [ -z "$f" ] && continue; n=$((n+1)); base=$(basename "$f")
    created=$(field "$f" created); created=${created:-${base:0:10}}; reviewed=$(field "$f" reviewed)
    ref=$(later "$created" "$reviewed"); d=$(days_since "$ref")
    if [ -n "$d" ] && [ "$d" -gt "$planned_max" ]; then
      if [ -n "$reviewed" ] && [ "$ref" = "$reviewed" ]; then why="reviewed $d days ago"; else why="planned $d days ago"; fi
      rows+="| $n | planned | $why | $ROOT/$base |"$'\n'
    fi
  done <<< "$(item_files "$ROOT")"
  n=0
  while IFS= read -r f; do
    [ -z "$f" ] && continue; n=$((n+1)); base=$(basename "$f")
    since=$(field "$f" plan_at); [ -n "$since" ] || { since=$(field "$f" created); since=${since:-${base:0:10}}; }
    since=$(later "$since" "$(field "$f" reviewed)"); c=$(commits_after "$f" "$since")
    if [ "${c:-0}" -gt 0 ]; then
      rows+="| P$n | plan | $c commit$([ "$c" = 1 ] || echo s) to its files since $since | $ROOT/plan/$base |"$'\n'
    fi
  done <<< "$(item_files "$ROOT/plan")"
  n=0
  while IFS= read -r f; do
    [ -z "$f" ] && continue; n=$((n+1)); base=$(basename "$f")
    last=$(later "$(later "$(field "$f" busy_at)" "$(field "$f" reviewed)")" "$(last_commit "$f")")
    [ -n "$last" ] || last=$(field "$f" created); last=${last:-${base:0:10}}
    d=$(days_since "$last")
    if [ -n "$d" ] && [ "$d" -gt "$busy_max" ]; then
      why="no activity for $d days (last: $last)"
      reason=$(field "$f" waiting_on); [ -z "$reason" ] || why+=" — waiting on: ${reason//|/\\|}"
      rows+="| B$n | busy | $why | $ROOT/busy/$base |"$'\n'
    fi
  done <<< "$(item_files "$ROOT/busy")"
  if [ -z "$rows" ]; then echo "_Nothing stale._"; else
    echo "| ID | Stage | Why flagged | File |"; echo "|----|-------|-------------|------|"; printf '%s' "$rows"
  fi
}

dir_for() { # dir_for <planned|plan|busy|done|skipped|someday|decisions>
  case "$1" in planned|"") echo "$ROOT" ;; plan|busy|done|skipped|someday|decisions) echo "$ROOT/$1" ;; *) echo "bad dir: $1" >&2; exit 1 ;; esac
}

# ---------------------------------------------------------------- global registry

REG_DIR="${TODO_REGISTRY_DIR:-}"
[ -n "$REG_DIR" ] || REG_DIR="$HOME/.claude/todo"
REG="$REG_DIR/repos.csv"
REG_HEADER='"path","name","registered","last_seen"'
# older versions of the todo skill kept path<TAB>name<TAB>date lines here; converted once, never written
LEGACY_REG="${TODO_LEGACY_REGISTRY:-}"
[ -n "$LEGACY_REG" ] || LEGACY_REG="$HOME/.claude/state/todo-projects.tsv"
LEGACY_DONE="$REG_DIR/.legacy-imported"

reg_import_legacy() { # one-time: add legacy rows whose path is not registered yet and still exists
  local path name date added=""
  [ -f "$LEGACY_REG" ] && [ ! -f "$LEGACY_DONE" ] || return 0
  mkdir -p "$REG_DIR"
  [ -f "$REG" ] || echo "$REG_HEADER" > "$REG"
  while IFS=$'\t' read -r path name date _; do
    [ -n "$path" ] && [ -d "$path" ] || continue
    grep -q -F "\"$path\"," "$REG" && continue
    case "$added" in *$'\n'"$path"$'\n'*) continue ;; esac
    [ -n "$name" ] || name=$(basename "$path")
    [ -n "$date" ] || date=$(date +%Y-%m-%d)
    printf '"%s","%s","%s","%s"\n' "$path" "$name" "$date" "$date" >> "$REG"
    added="$added"$'\n'"$path"$'\n'
  done < "$LEGACY_REG"
  echo "$(date +%Y-%m-%d) imported $LEGACY_REG" > "$LEGACY_DONE"
}

refresh_dashboard_link() { # after a plugin update, re-point the /fodo:valet link at this version's dashboard
  local d
  [ -L "$REG_DIR/dashboard" ] || return 0
  d=$(cd "$SELF_DIR/../dashboard" 2>/dev/null && pwd) || return 0
  [ "$(readlink "$REG_DIR/dashboard")" = "$d" ] || ln -sfn "$d" "$REG_DIR/dashboard"
  return 0
}

refresh_cli_link() { # after a plugin update, re-point the /fodo:cli link at this version's fodo.sh
  [ -L "$REG_DIR/fodo.sh" ] || return 0
  [ "$(readlink "$REG_DIR/fodo.sh")" = "$SELF" ] || ln -sfn "$SELF" "$REG_DIR/fodo.sh"
  return 0
}

register_repo() { # upsert the current repo; never fails the caller
  local path name today old registered
  reg_import_legacy
  refresh_dashboard_link
  refresh_cli_link
  case "$ROOT" in /*) return 0 ;; esac     # custom absolute ROOT = not a repo
  path=$(git rev-parse --show-toplevel 2>/dev/null || pwd)
  name=$(basename "$path")
  today=$(date +%Y-%m-%d)
  mkdir -p "$REG_DIR"
  [ -f "$REG" ] || echo "$REG_HEADER" > "$REG"
  old=$(grep -F "\"$path\"," "$REG" 2>/dev/null | head -1 || true)
  registered=$today
  if [ -n "$old" ]; then
    registered=$(printf '%s' "$old" | sed -E 's/^"[^"]*","[^"]*","([^"]*)".*/\1/')
    [ -n "$registered" ] || registered=$today
  fi
  { echo "$REG_HEADER"; grep -v -F -e "$REG_HEADER" -e "\"$path\"," "$REG" 2>/dev/null || true
    printf '"%s","%s","%s","%s"\n' "$path" "$name" "$registered" "$today"; } > "$REG.tmp.$$" && mv "$REG.tmp.$$" "$REG"
}

reg_repos() { # prints: path<TAB>name  (one per registered repo)
  [ -f "$REG" ] || return 0
  grep -v -F "$REG_HEADER" "$REG" 2>/dev/null | sed -E 's/^"([^"]*)","([^"]*)".*/\1\t\2/' || true
}

reg_prune() { # drop rows whose path is gone or no longer has docs/todo/
  [ -f "$REG" ] || { echo "no registry at $REG"; return 0; }
  local path name
  { echo "$REG_HEADER"
    while IFS=$'\t' read -r path name; do
      [ -z "$path" ] && continue
      if [ -d "$path/docs/todo" ]; then grep -F "\"$path\"," "$REG" | head -1
      else echo "pruned: $path ($name)" >&2; fi
    done <<< "$(reg_repos)"
  } > "$REG.tmp.$$" && mv "$REG.tmp.$$" "$REG"
}

print_busy() { # busy + plan tables of $ROOT
  local any=0
  if [ -n "$(item_files "$ROOT/busy")" ]; then cat "$ROOT/busy/index.md"; any=1; fi
  if [ -n "$(item_files "$ROOT/plan")" ]; then [ $any = 1 ] && echo; cat "$ROOT/plan/index.md"; any=1; fi
  [ $any = 1 ] || echo "_No busy or plan items._"
}

busy_all() { # busy + plan tables of every registered repo
  local path name
  [ -f "$REG" ] || { echo "no registered repos yet (registry: $REG)"; return 0; }
  while IFS=$'\t' read -r path name; do
    [ -z "$path" ] && continue
    [ -d "$path/docs/todo" ] || { echo "⚠ missing: $path ($name) — run /fodo:repos prune to drop it" >&2; continue; }
    ( cd "$path" && ROOT=docs/todo
      if [ -n "$(item_files "$ROOT/busy")" ] || [ -n "$(item_files "$ROOT/plan")" ]; then
        echo "## $name  ($path)"; echo; print_busy; echo
      fi )
  done <<< "$(reg_repos)"
}

busy_cmd() { # busy + plan tables of this repo, or of every registered repo; the legend once when a table was shown
  local out
  if [ "${1:-}" = "--all" ] || [ "${1:-}" = "-a" ]; then reg_import_legacy; out=$(busy_all); else [ -f "$ROOT/index.md" ] || init >/dev/null; out=$(print_busy); fi
  [ -z "$out" ] || echo "$out"
  case "$out" in *"| ID | T | S |"*) echo; legend ;; esac
}
repos_cmd() { reg_import_legacy; case "${1:-}" in prune) reg_prune ;; *) [ -f "$REG" ] && cat "$REG" || echo "no registry at $REG" ;; esac; }

emoji_type() { # emoji_type <bug|change|feature>  -> its emoji, ❔ for anything else
  case "$1" in bug) echo "🐞" ;; change) echo "🔧" ;; feature) echo "✨" ;; *) echo "❔" ;; esac
}

emoji_size() { # emoji_size <small|medium|large>  -> its emoji, ❔ for unknown or anything else
  case "$1" in small) echo "🟢" ;; medium) echo "🟡" ;; large) echo "🔴" ;; *) echo "❔" ;; esac
}

legend() { # one line explaining the emojis of the item tables (printed by list and busy, not stored)
  echo "_🐞 bug · 🔧 change · ✨ feature — 🟢 small · 🟡 medium · 🔴 large · ❔ not sized_"
}

md_link() { # md_link <text> <target>  -> [text](target), with | and ] escaped so the table row stays intact
  local t="$1"
  t=${t//|/\\|}; t=${t//]/\\]}
  printf '[%s](%s)' "$t" "$2"
}

write_index() { # write_index <dir> <heading> <status-word> [extra-column] [id-prefix]
  local dir="$1" heading="$2" status="$3" extra="${4:-}" prefix="${5:-}" n=0 f
  {
    echo "# $heading"
    echo
    if [ -z "$(item_files "$dir")" ]; then
      echo "_No $status items._"
    else
      if [ "$extra" = "confidence" ]; then
        echo "| ID | T | S | Conf | Title |"
        echo "|----|---|---|------|-------|"
      elif [ "$extra" = "decisions" ]; then
        echo "| ID | Status | Title |"
        echo "|----|--------|-------|"
      else
        echo "| ID | T | S | Title |"
        echo "|----|---|---|-------|"
      fi
      while IFS= read -r f; do
        [ -z "$f" ] && continue
        n=$((n+1))
        local id base type size title conf wait since dstatus by
        id="$prefix$(printf '%-2s' "$n")" # at least 2 digits wide, so the column does not shift from 9 to 10
        base=$(basename "$f")
        if [ "$extra" = "decisions" ]; then # <date>.<slug>.md: no type segment, title falls back to the slug
          dstatus=$(field "$f" status); dstatus=${dstatus:-accepted}
          by=$(field "$f" superseded_by); [ -z "$by" ] || dstatus="$dstatus → $by"
          title=$(field "$f" title); [ -n "$title" ] || { title=${base#*.}; title=${title%.md}; }
          echo "| $id | $dstatus | $(md_link "$title" "$base") |"
          continue
        fi
        type=$(emoji_type "$(echo "$base" | cut -d. -f2)")
        size=$(emoji_size "$(field "$f" size)")
        title=$(field "$f" title); [ -n "$title" ] || { title=${base#*.*.}; title=${title%.md}; } # .md only off the filename fallback
        if [ "$extra" = "confidence" ]; then
          conf=$(field "$f" confidence); conf=${conf:-?}
          echo "| $id | $type | $size | $conf/10 | $(md_link "$title" "$base") |"
        elif [ "$extra" = "waiting" ]; then
          wait=$(field "$f" waiting_on); since=$(field "$f" waiting_since)
          [ -z "$wait" ] || wait=" ⏸ ${wait//|/\\|}${since:+ (since $since)}"
          echo "| $id | $type | $size | $(md_link "$title" "$base")$wait |"
        else
          echo "| $id | $type | $size | $(md_link "$title" "$base") |"
        fi
      done <<< "$(item_files "$dir")"
    fi
  } > "$dir/index.md"
}

init() {
  mkdir -p "$ROOT/plan" "$ROOT/busy" "$ROOT/done" "$ROOT/skipped" "$ROOT/someday" "$ROOT/decisions"
  reindex
}

reindex() {
  mkdir -p "$ROOT/plan" "$ROOT/busy" "$ROOT/done" "$ROOT/skipped" "$ROOT/someday" "$ROOT/decisions" # a repo that lacks a stage folder gets it on its next reindex
  write_index "$ROOT" "Todo — planned" "planned"
  write_index "$ROOT/plan" "Todo — plan (PRP ready, waiting for execute; IDs P1, P2, …)" "plan" confidence P
  write_index "$ROOT/busy" "Todo — busy (in progress; IDs B1, B2, …)" "busy" waiting B
  write_index "$ROOT/done" "Todo — done" "done"
  write_index "$ROOT/skipped" "Todo — skipped" "skipped"
  write_index "$ROOT/someday" "Todo — someday (parked; IDs S1, S2, …)" "someday" "" S
  write_index "$ROOT/decisions" "Todo — decisions (why things are the way they are; IDs D1, D2, …)" "decision" decisions D
  register_repo || true
}

nth() { # nth <dir> <n>
  item_files "$1" | sed -n "${2}p"
}

list() {
  local tables=""
  [ -f "$ROOT/index.md" ] || init
  register_repo || true
  cat "$ROOT/index.md"
  [ -z "$(item_files "$ROOT")$(item_files "$ROOT/plan")$(item_files "$ROOT/busy")" ] || tables=1
  if [ -n "$(item_files "$ROOT/plan")" ]; then
    echo; cat "$ROOT/plan/index.md"
  fi
  if [ -n "$(item_files "$ROOT/busy")" ]; then
    echo; cat "$ROOT/busy/index.md"
  fi
  local parked; parked=$(item_files "$ROOT/someday" | grep -c . || true)
  if [ "$parked" -gt 0 ]; then
    echo; echo "_$parked item$([ "$parked" = 1 ] || echo s) in someday/ (/fodo:someday to list them)._"
  fi
  local decided; decided=$(item_files "$ROOT/decisions" | grep -c . || true)
  if [ "$decided" -gt 0 ]; then
    echo; echo "_$decided decision$([ "$decided" = 1 ] || echo s) in decisions/ (/fodo:decide to list them)._"
  fi
  [ -z "$tables" ] || { echo; legend; }
}

# ---------------------------------------------------------------- session
session() ( # session  -> busy items, decision count and the gotchas for files in the diff; empty when there is nothing (subshell: exit = return)
  set +e
  BUSY="$ROOT/busy"
  DEC="$ROOT/decisions"
  [ -d "$BUSY" ] || [ -d "$DEC" ] || exit 0


  # ---- decisions: one summary line, plus the gotchas that mention a file in the current diff
  decisions=$(find "$DEC" -maxdepth 1 -type f -name '20*.md' 2>/dev/null | sort)
  if [ -n "$decisions" ]; then
    n=$(printf '%s\n' "$decisions" | grep -c .)
    last=$(printf '%s\n' "$decisions" | tail -1)
    title=$(field "$last" title); [ -n "$title" ] || { title=$(basename "$last" .md); title=${title#*.}; }
    if [ "$n" = 1 ]; then echo "Fodo: 1 decision is recorded in $DEC/, last: $title ($(basename "$last" | cut -c1-10)); /fodo:show D1 prints it, /fodo:decide records a new one."
    else echo "Fodo: $n decisions are recorded in $DEC/, last: $title ($(basename "$last" | cut -c1-10)); /fodo:show D<n> prints one, /fodo:decide records a new one."; fi
  fi
  if [ -f "$DEC/gotchas.md" ]; then
    changed=$( { git diff --name-only HEAD 2>/dev/null; git status --porcelain 2>/dev/null | cut -c4- | sed 's/^.* -> //'; } | grep . | sort -u || true)
    if [ -n "$changed" ]; then
      hits=""
      while IFS= read -r line; do
        case "$line" in "- "*) ;; *) continue ;; esac
        gpath=$(printf '%s' "$line" | sed -nE 's/^- [0-9]{4}-[0-9]{2}-[0-9]{2} ([^: ]+):.*/\1/p')
        [ -n "$gpath" ] || continue
        if grep -qF -- "$gpath" <<< "$changed"; then hits="$hits$line"$'\n'; fi
      done < "$DEC/gotchas.md"
      if [ -n "$hits" ]; then
        echo "Gotchas for files in your current diff ($DEC/gotchas.md):"
        printf '%s' "$hits"
      fi
    fi
  fi

  # ---- busy items
  [ -d "$BUSY" ] || exit 0
  files=$(find "$BUSY" -maxdepth 1 -type f -name '20*.md' 2>/dev/null | sort)
  [ -n "$files" ] || exit 0

  current=""
  [ -f "$ROOT/.current" ] && current=$(cat "$ROOT/.current")

  n=0
  lines=""
  while IFS= read -r f; do
    n=$((n + 1))
    title=$(field "$f" title); [ -n "$title" ] || title=$(basename "$f" .md)
    since=$(field "$f" busy_at)
    waiting=$(field "$f" waiting_on)
    line="- B$n: $title"
    [ -n "$since" ] && line="$line (since $since"
    [ -n "$since" ] && [ -n "$waiting" ] && line="$line, waiting on: $waiting"
    [ -n "$since" ] && line="$line)"
    [ -z "$since" ] && [ -n "$waiting" ] && line="$line (waiting on: $waiting)"
    [ "$(basename "$f")" = "$current" ] && line="$line [current]"
    lines="$lines$line"$'\n'
  done <<< "$files"

  if [ "$n" = 1 ]; then echo "Fodo: 1 todo item is in progress in this repo ($BUSY/):"
  else echo "Fodo: $n todo items are in progress in this repo ($BUSY/):"; fi
  printf '%s' "$lines"
  echo "Mention it when relevant; /fodo:show B<n> prints an item, /fodo:done B<n> verifies and archives it."
  exit 0
)

# ---------------------------------------------------------------- decisions

slugify() { # slugify <text>  -> 2–6 lowercase hyphenated words (at least one)
  printf '%s' "$1" | tr '[:upper:]' '[:lower:]' | sed -E 's/[^a-z0-9]+/-/g; s/^-+//; s/-+$//' \
    | awk -F- '{ n = NF < 6 ? NF : 6; out = ""; for (i = 1; i <= n; i++) if ($i != "") out = out (out == "" ? "" : "-") $i; print out }'
}

flatten() { # flatten <text...>  -> one line, trimmed, double quotes made single (safe in frontmatter)
  printf '%s' "$*" | tr '\n\r' '  ' | tr '"' "'" | sed -E 's/^[[:space:]]+//; s/[[:space:]]+$//'
}

yaml_str() { # yaml_str <flattened text>  -> a double-quoted YAML string; a title with ": " or a leading [ { # & * ! | > @ ` stays valid
  # flatten already made every " a '; a backslash would start a YAML escape, so it becomes /. field() strips the quotes again.
  printf '"%s"' "${1//\\//}"
}

decide() { # decide <title> [--item <file>] [--by <skill>]  -> writes decisions/<today>.<slug>.md and prints its path
  local title="" item="" by="decide" use="usage: fodo.sh decide <title> [--item <file>] [--by <skill>]"
  while [ $# -gt 0 ]; do
    case "$1" in
      --item) [ -n "${2:-}" ] || { echo "$use" >&2; exit 1; }; item=$(basename "$2"); shift 2 ;;
      --by)   [ -n "${2:-}" ] || { echo "$use" >&2; exit 1; }; by=$2; shift 2 ;;
      *) title="${title:+$title }$1"; shift ;;
    esac
  done
  title=$(flatten "$title")
  [ -n "$title" ] || { echo "$use" >&2; exit 1; }
  local slug today f
  slug=$(slugify "$title"); [ -n "$slug" ] || slug=decision
  today=$(date +%Y-%m-%d)
  [ -f "$ROOT/index.md" ] || init >/dev/null
  mkdir -p "$ROOT/decisions"
  f="$ROOT/decisions/$today.$slug.md"
  [ -e "$f" ] && { echo "exists: $f (pick another title)" >&2; exit 1; }
  {
    echo "---"
    echo "title: $(yaml_str "$title")"
    echo "date: $today"
    echo "status: accepted"
    [ -z "$item" ] || echo "item: $item"
    echo "recorded_by: $by"
    echo "---"
    echo
    echo "# $title"
    echo
    echo "## Context"
    echo "<what made this decision necessary; the item, the constraint, the question that came up>"
    echo
    echo "## Options considered"
    echo "<one bullet per option, with its trade-off>"
    echo
    echo "## Decision"
    echo "$title"
    echo
    echo "## Consequences"
    echo "<what becomes easier or harder; what to remember when touching this area>"
  } > "$f"
  reindex
  echo "$f"
}

gotcha() { # gotcha <text...>  -> appends "- <today> <text>" to decisions/gotchas.md and prints the file path
  local text f
  text=$(flatten "$@")
  [ -n "$text" ] || { echo "usage: fodo.sh gotcha <text>  (start with path/to/file: to tie it to a file)" >&2; exit 1; }
  [ -f "$ROOT/index.md" ] || init >/dev/null
  mkdir -p "$ROOT/decisions"
  f="$ROOT/decisions/gotchas.md"
  # shellcheck disable=SC2016 # the backticks are markdown
  [ -f "$f" ] || printf '# Gotchas\n\nOne line each, newest last. Start a line with `path/to/file:` and the fodo commands show it when that file is in your diff.\n\n' > "$f"
  echo "- $(date +%Y-%m-%d) $text" >> "$f"
  echo "$f"
}

set_field() { # set_field <file> <key> <value>  (frontmatter only; key and value go through ENVIRON, so any text is safe)
  local f="$1" key="$2" value="$3"
  [ -f "$f" ] || { echo "not found: $f" >&2; exit 1; }
  if grep -qE "^${key}:" <<< "$(sed -n '/^---$/,/^---$/p' "$f")"; then
    K="$key" V="$value" awk 'BEGIN{k=ENVIRON["K"]":"} /^---$/{fm++} fm==1 && index($0,k)==1 && !d {print ENVIRON["K"] ": " ENVIRON["V"]; d=1; next} {print}' \
      "$f" > "$f.tmp" && mv "$f.tmp" "$f"
  else
    # a new key goes right after status:, or at the end of the frontmatter when the item has no status line
    K="$key" V="$value" awk '/^---$/{fm++; if (fm==2 && !d) {print ENVIRON["K"] ": " ENVIRON["V"]; d=1}} {print} fm==1 && /^status:/ && !d {print ENVIRON["K"] ": " ENVIRON["V"]; d=1}' \
      "$f" > "$f.tmp" && mv "$f.tmp" "$f"
  fi
}

unset_field() { # unset_field <file> <key>  drop the key from the frontmatter; a missing key is fine
  local f="$1"
  [ -f "$f" ] || { echo "not found: $f" >&2; exit 1; }
  K="$2" awk 'BEGIN{k=ENVIRON["K"]":"} /^---$/{fm++} fm==1 && index($0,k)==1 {next} {print}' "$f" > "$f.tmp" && mv "$f.tmp" "$f"
}

in_dir() { # in_dir <file> <dir>  true when the file sits directly in dir
  [ "$(cd "$(dirname "$1")" && pwd)" = "$(cd "$2" 2>/dev/null && pwd)" ]
}

wait_item() { # wait_item <file> <reason...>
  local f="$1"; shift
  [ -f "$f" ] || { echo "not found: $f" >&2; exit 1; }
  in_dir "$f" "$ROOT/busy" || { echo "only busy items can wait (move it to busy first: /fodo:start)" >&2; exit 1; }
  local reason="$*"
  reason=$(printf '%s' "$reason" | tr '\n\r' '  ' | tr '"' "'" | sed -E 's/^[[:space:]]+//; s/[[:space:]]+$//')
  [ -n "$reason" ] || { echo "usage: fodo.sh wait <file> <reason>" >&2; exit 1; }
  set_field "$f" waiting_since "$(date +%Y-%m-%d)" # new keys go right after status:, so set this one first
  set_field "$f" waiting_on "\"$reason\""
  reindex
  echo "$f"
}

resume_item() { # resume_item <file>
  unset_field "$1" waiting_on
  unset_field "$1" waiting_since
  reindex
  echo "$1"
}

mv_item() { # mv_item <from> <to>  git mv when that file is tracked, else mv (an item and its sidecar are checked separately)
  if git -C "$(dirname "$1")" rev-parse --is-inside-work-tree >/dev/null 2>&1 && git ls-files --error-unmatch "$1" >/dev/null 2>&1; then
    git mv "$1" "$2"
  else
    mv "$1" "$2"
  fi
}

move_file() { # move_file <file> <target>
  local f="$1" target="$2"
  [ -f "$f" ] || { echo "not found: $f" >&2; exit 1; }
  case "$target" in plan|busy|done|skipped|someday|planned) ;; *) echo "bad target: $target" >&2; exit 1;; esac
  local src root dest today
  src=$(cd "$(dirname "$f")" && pwd); root=$(cd "$ROOT" && pwd)
  if [ "$src" = "$root/decisions" ]; then
    echo "decisions are never moved (they are records, not items)" >&2; exit 1
  fi
  if [ "$target" = someday ] && [ "$src" != "$root" ] && [ "$src" != "$root/plan" ]; then
    echo "only planned or plan items can be parked in someday/" >&2; exit 1
  fi
  if [ "$target" = planned ] && [ "$src" != "$root/someday" ] && [ "$src" != "$root/plan" ]; then
    echo "only someday or plan items can go back to planned" >&2; exit 1
  fi
  today=$(date +%Y-%m-%d)
  dest=$(dir_for "$target")
  mkdir -p "$dest" # a repo from before this stage folder existed
  if [ "$src" = "$root/busy" ] && [ "$target" != busy ]; then # leaving busy: it is not waiting any more
    unset_field "$f" waiting_on
    unset_field "$f" waiting_since
  fi
  case "$target" in done|skipped) unset_field "$f" asking ;; esac # an open round stays unsent in the archive
  set_field "$f" status "$target"
  [ "$target" = planned ] || set_field "$f" "${target}_at" "$today" # no planned_at: it would read like plan_at
  mv_item "$f" "$dest/$(basename "$f")"
  [ ! -f "${f%.md}.json" ] || mv_item "${f%.md}.json" "$dest/$(basename "${f%.md}.json")" # question sidecar travels with the item
  reindex
  if [ "$target" = busy ]; then
    basename "$f" > "$ROOT/.current"
  elif [ -f "$ROOT/.current" ] && [ "$(cat "$ROOT/.current")" = "$(basename "$f")" ]; then
    rm -f "$ROOT/.current"
  fi
  echo "$dest/$(basename "$f")"
}

retype() { # retype <file> <bug|change|feature>  correct the guessed type of a quick item (size: unknown) by renaming it
  local f="$1" type="$2" base old new dir
  [ -f "$f" ] || { echo "not found: $f" >&2; exit 1; }
  case "$type" in bug|change|feature) ;; *) echo "bad type: $type (use bug, change or feature)" >&2; exit 1 ;; esac
  [ "$(field "$f" size)" = unknown ] || { echo "only quick items (size: unknown) can be retyped" >&2; exit 1; }
  base=$(basename "$f"); dir=$(dirname "$f")
  old=$(echo "$base" | cut -d. -f2)
  if [ "$old" = "$type" ]; then echo "$f"; return 0; fi
  new="${base%%.*}.$type.${base#*.*.}"
  [ -e "$dir/$new" ] && { echo "exists: $dir/$new" >&2; exit 1; }
  [ ! -e "$dir/${new%.md}.json" ] || { echo "exists: $dir/${new%.md}.json" >&2; exit 1; }
  set_field "$f" type "$type"
  mv_item "$f" "$dir/$new"
  if [ -f "${f%.md}.json" ]; then
    mv_item "${f%.md}.json" "$dir/${new%.md}.json"
    set_field "$dir/$new" questions "${new%.md}.json"
    ! command -v php >/dev/null 2>&1 || php "$SELF_DIR/questions.php" touch "$dir/$new" || true # its "item" field follows the new name
  fi
  reindex
  if [ -f "$ROOT/.current" ] && [ "$(cat "$ROOT/.current")" = "$base" ]; then echo "$new" > "$ROOT/.current"; fi
  echo "$dir/$new"
}

edit_item() { # edit_item <file>  replace everything below the frontmatter with stdin; the "# " heading sets the title
  local f="$1" body heading title
  [ -f "$f" ] || { echo "not found: $f" >&2; exit 1; }
  [ "$(head -1 "$f")" = "---" ] || { echo "no frontmatter in $f" >&2; exit 1; }
  body=$(cat)
  heading=$(grep -m1 -E '^# ' <<< "$body" || true)
  [ -n "$heading" ] || { echo "the body needs a '# <title>' heading" >&2; exit 1; }
  title=$(flatten "${heading#\# }")
  [ -n "$title" ] || { echo "the body needs a '# <title>' heading" >&2; exit 1; }
  { awk '/^---$/ { c++; print; if (c == 2) exit; next } { print }' "$f"; echo; printf '%s\n' "$body"; } > "$f.tmp" && mv "$f.tmp" "$f"
  [ "$(field "$f" title)" = "$title" ] || set_field "$f" title "$(yaml_str "$title")"
  reindex
  echo "$f"
}

skip_item() { # skip_item <file> [reason...]  (reason from stdin when not given) -> "## Skipped" + move to skipped/
  local f="$1" reason; shift
  [ -f "$f" ] || { echo "not found: $f" >&2; exit 1; }
  if [ $# -gt 0 ]; then reason="$*"; else reason=$(cat); fi
  reason=$(printf '%s' "$reason" | sed -E 's/^[[:space:]]+//; s/[[:space:]]+$//')
  [ -n "$reason" ] || { echo "usage: fodo.sh skip <file> <reason>  (or the reason on stdin)" >&2; exit 1; }
  printf '\n## Skipped\n\n%s\n' "$reason" >> "$f"
  move_file "$f" skipped
}

# ---------------------------------------------------------------- questions (headless runs; scripts/questions.php)

questions_php() { # questions_php <command> <file> [args]  -> runs questions.php; the only helper commands that need PHP
  command -v php >/dev/null 2>&1 || { echo "questions need PHP 8.1+ (the dashboard needs it too)" >&2; exit 1; }
  php "$SELF_DIR/questions.php" "$@"
}

sync_asking() { # sync_asking <file>  -> asking: <questions in the open round>, or no asking field
  local n
  n=$(questions_php asking "$1")
  if [ "${n:-0}" -gt 0 ]; then set_field "$1" asking "$n"; else unset_field "$1" asking; fi
}

ask_item() { # ask_item <file> <round.json>
  [ -f "$1" ] || { echo "not found: $1" >&2; exit 1; }
  questions_php ask "$1" "$2"
  # the item names its sidecar from the moment it exists, so a reader of the .md knows there is one
  [ -n "$(field "$1" questions)" ] || set_field "$1" questions "$(basename "${1%.md}.json")"
  sync_asking "$1"
}

answer_item() { # answer_item <file> <id> [--pick <k>]... [--decide]   (free text on stdin)
  [ -f "$1" ] || { echo "not found: $1" >&2; exit 1; }
  questions_php answer "$@"
  sync_asking "$1"
  echo "$1"
}

send_item() { # send_item <file>
  [ -f "$1" ] || { echo "not found: $1" >&2; exit 1; }
  questions_php send "$1"
  sync_asking "$1"
  echo "$1"
}

questions_cmd() { # questions_cmd <file> [open|get <id>|json]
  local f="$1"; shift
  [ -f "$f" ] || { echo "not found: $f" >&2; exit 1; }
  case "${1:-}" in
    "")   questions_php show "$f" ;;
    open) questions_php open "$f" ;;
    json) questions_php json "$f" ;;
    get)  [ -n "${2:-}" ] || { echo "usage: fodo.sh questions <file> get <id>" >&2; exit 1; }
          questions_php get "$f" "$2" ;;
    *)    echo "usage: fodo.sh questions <file> [open|get <id>|json]" >&2; exit 1 ;;
  esac
}

current() { # path of the item last moved to busy; falls back to the only busy item
  local base
  if [ -f "$ROOT/.current" ]; then
    base=$(cat "$ROOT/.current")
    [ -f "$ROOT/busy/$base" ] && { echo "$ROOT/busy/$base"; return 0; }
  fi
  if [ "$(item_files "$ROOT/busy" | wc -l | tr -d ' ')" = 1 ]; then
    item_files "$ROOT/busy"; return 0
  fi
  echo "no current item (nothing in busy, or several; use B<n>)" >&2; return 1
}

resolve() { # resolve <id>  -> file path. 1 = planned, P1 = plan, B1 = busy, S1 = someday, D1 = decision, filename, or empty = current
  local spec="${1:-}" f
  spec="${spec#\#}"
  case "$spec" in
    "")            current; return $? ;;
    *.md)          f=$(find "$ROOT" -name "$(basename "$spec")" -type f | head -1) ;;
    [Pp][0-9]*)    f=$(nth "$ROOT/plan" "${spec#[Pp]}") ;;
    [Bb][0-9]*)    f=$(nth "$ROOT/busy" "${spec#[Bb]}") ;;
    [Ss][0-9]*)    f=$(nth "$ROOT/someday" "${spec#[Ss]}") ;;
    [Dd][0-9]*)    f=$(nth "$ROOT/decisions" "${spec#[Dd]}") ;;
    [0-9]*)        f=$(nth "$ROOT" "$spec") ;;
    *)             echo "bad id: $spec (use 1, P1, B1, S1, D1 or a filename)" >&2; return 1 ;;
  esac
  [ -n "$f" ] || { echo "no item $spec" >&2; return 1; }
  echo "$f"
}

pick_rows() { # one tab-separated row per backlog, plan and busy item: ID, type, size, extra, title, relative path
  local dir prefix n f base type size extra title wait
  for dir in "$ROOT" "$ROOT/plan" "$ROOT/busy"; do
    case "$dir" in */plan) prefix=P ;; */busy) prefix=B ;; *) prefix="" ;; esac
    n=0
    while IFS= read -r f; do
      [ -z "$f" ] && continue
      n=$((n+1))
      base=$(basename "$f")
      type=$(echo "$base" | cut -d. -f2)
      size=$(field "$f" size); size=${size:-?}
      title=$(field "$f" title); [ -n "$title" ] || { title=${base#*.*.}; title=${title%.md}; }
      extra=""
      if [ "$prefix" = P ]; then
        extra="$(field "$f" confidence)"; extra="${extra:-?}/10"
      elif [ "$prefix" = B ]; then
        wait=$(field "$f" waiting_on); [ -z "$wait" ] || extra="⏸ $wait"
      fi
      printf '%s\t%s\t%s\t%s\t%s\t%s\n' "$prefix$n" "$type" "$size" "$extra" "$title" "$f"
    done <<< "$(item_files "$dir")"
  done
}

pick_one() { # pick_one <prompt> <rows>  -> the chosen row on stdout, nothing on cancel; list and prompt on stderr
  local prompt="$1" rows="$2" n=0 row id rest answer
  if [ -n "$PICK_FZF" ]; then
    printf '%s\n' "$rows" | fzf --prompt "$prompt > " --delimiter '\t' --with-nth 1..-2 --height 60% --reverse \
      --preview 'sed -n 1,60p {-1}' --preview-window 'right,55%,wrap' || true
    return 0
  fi
  while IFS= read -r row; do
    n=$((n+1)); id=${row%%$'\t'*}; rest=${row#*$'\t'}; rest=${rest%$'\t'*}
    printf '%3d) %-4s %s\n' "$n" "$id" "$(printf '%s' "$rest" | tr '\t' ' ' | tr -s ' ')" >&2
  done <<< "$rows"
  printf '%s (number, empty = cancel): ' "$prompt" >&2
  read -r answer || answer=""
  [ -t 0 ] || echo >&2
  case "$answer" in ''|q|Q) return 0 ;; *[!0-9]*) echo "not a number: $answer" >&2; return 0 ;; esac
  row=$(printf '%s\n' "$rows" | sed -n "${answer}p")
  [ -n "$row" ] || { echo "no item $answer" >&2; return 0; }
  printf '%s\n' "$row"
}

pick() { # pick a backlog, plan or busy item and hand it to Claude Code (/fodo:plan or /fodo:start)
  local rows row id cmd answer tty=""
  # decided here, not inside $(…) where stdout is never a terminal
  [ -t 0 ] && [ -t 1 ] && tty=1
  PICK_FZF=""; [ -z "$tty" ] || ! command -v fzf >/dev/null 2>&1 || PICK_FZF=1
  rows=$(pick_rows)
  [ -n "$rows" ] || { echo "nothing to pick: no backlog, plan or busy items"; return 0; }
  row=$(pick_one "Pick an item" "$rows")
  [ -n "$row" ] || { echo "cancelled"; return 0; }
  id=${row%%$'\t'*}
  case "$id" in
    P*|B*) cmd="/fodo:start $id" ;;
    *)
      if [ -n "$PICK_FZF" ]; then
        answer=$(printf 'plan\nstart\n' | fzf --prompt "Item $id > " --height 5 --reverse || true)
      else
        printf 'Item %s: [p]lan or [s]tart? ' "$id" >&2
        read -r answer || answer=""
        [ -t 0 ] || echo >&2
      fi
      case "$answer" in p|plan) cmd="/fodo:plan $id" ;; s|start) cmd="/fodo:start $id" ;; *) echo "cancelled"; return 0 ;; esac
      ;;
  esac
  if [ -n "$tty" ] && command -v claude >/dev/null 2>&1; then
    echo "Running $cmd in Claude Code…"
    exec claude "$cmd"
  fi
  echo "Run in Claude Code: $cmd"
}

version() { # the plugin version from .claude-plugin/plugin.json next to scripts/; empty when it cannot be read
  sed -n 's/^[[:space:]]*"version"[[:space:]]*:[[:space:]]*"\([^"]*\)".*/\1/p' "$SELF_DIR/../.claude-plugin/plugin.json" 2>/dev/null | head -1
}

usage() {
  local v; v=$(version)
  echo "fodo${v:+ $v}"
  echo
  sed -n '5,30p' "$SELF" | sed 's/^# \{0,1\}//'
}

# ---------------------------------------------------------------- dispatch

cmd="${1:-}"; shift || true
# run as `fodo` (/fodo:cli), never create docs/todo/ by accident; the skills (fodo.sh) keep auto-init
if [ "$(basename "$0")" = fodo ] && [ ! -f "$ROOT/index.md" ]; then
  case "$cmd" in
    init|repos|""|-h|--help|help) ;;
    busy) case "${1:-}" in --all|-a) ;; *) cli_no_root=1 ;; esac ;;
    *) cli_no_root=1 ;;
  esac
  if [ -n "${cli_no_root:-}" ]; then
    echo "no docs/todo/ in $(pwd); run 'fodo init' (or /fodo:init in Claude Code) first" >&2
    exit 1
  fi
fi
case "$cmd" in
  init) init ;;
  list) list ;;
  reindex) reindex ;;
  path|resolve) resolve "${1:-}" ;;
  current) current ;;
  move) [ $# -ge 2 ] || { echo "usage: fodo.sh move <id> <plan|busy|done|skipped|someday|planned>" >&2; exit 1; }
        f=$(resolve "$1"); move_file "$f" "$2" ;;
  move-file) [ $# -ge 2 ] || { echo "usage: fodo.sh move-file <file> <plan|busy|done|skipped|someday|planned>" >&2; exit 1; }
        move_file "$1" "$2" ;;
  set) [ $# -ge 3 ] || { echo "usage: fodo.sh set <file> <key> <value>" >&2; exit 1; }
       set_field "$1" "$2" "$3" && reindex ;; # the tables show size and confidence, so keep them current
  unset) [ $# -ge 2 ] || { echo "usage: fodo.sh unset <file> <key>" >&2; exit 1; }
         unset_field "$1" "$2" && reindex ;;
  wait) [ $# -ge 2 ] || { echo "usage: fodo.sh wait <file> <reason>" >&2; exit 1; }
        wait_item "$@" ;;
  resume) [ $# -ge 1 ] || { echo "usage: fodo.sh resume <file>" >&2; exit 1; }
          [ -f "$1" ] || { echo "not found: $1" >&2; exit 1; }
          resume_item "$1" ;;
  retype) [ $# -ge 2 ] || { echo "usage: fodo.sh retype <file> <bug|change|feature>" >&2; exit 1; }
          retype "$1" "$2" ;;
  edit) [ $# -ge 1 ] || { echo "usage: fodo.sh edit <file>  (new body on stdin)" >&2; exit 1; }
        edit_item "$1" ;;
  skip) [ $# -ge 1 ] || { echo "usage: fodo.sh skip <file> <reason>  (or the reason on stdin)" >&2; exit 1; }
        skip_item "$@" ;;
  ask) [ $# -ge 2 ] || { echo "usage: fodo.sh ask <file> <round.json>" >&2; exit 1; }
       ask_item "$1" "$2" ;;
  answer) [ $# -ge 2 ] || { echo "usage: fodo.sh answer <file> <id> [--pick <k>]... [--decide]  (free text on stdin)" >&2; exit 1; }
          answer_item "$@" ;;
  send) [ $# -ge 1 ] || { echo "usage: fodo.sh send <file>" >&2; exit 1; }
        send_item "$1" ;;
  questions) [ $# -ge 1 ] || { echo "usage: fodo.sh questions <file> [open|get <id>|json]" >&2; exit 1; }
             questions_cmd "$@" ;;
  busy) busy_cmd "${1:-}" ;;
  repos) repos_cmd "${1:-}" ;;
  stale) stale "$@" ;;
  decide) decide "$@" ;;
  gotcha) gotcha "$@" ;;
  session) session ;;
  pick) pick ;;
  ""|-h|--help|help) usage ;;
  *) echo "unknown command: $cmd" >&2; usage >&2; exit 1 ;;
esac
