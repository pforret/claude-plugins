#!/usr/bin/env bats
# Tests for plugins/fodo/scripts/agent.sh (headless sessions for the dashboard), with a stub claude.

setup() {
  command -v php >/dev/null 2>&1 || skip "php not installed"
  T="$(cd "$(mktemp -d)" && pwd -P)"
  A="$BATS_TEST_DIRNAME/../plugins/fodo/scripts/agent.sh"
  PLUGIN="$(cd "$BATS_TEST_DIRNAME/../plugins/fodo" && pwd -P)"
  export TODO_REGISTRY_DIR="$T/reg"
  export CLAUDE_CONFIG_DIR="$T/cc"
  export FODO_CLAUDE_BIN="$T/bin/claude"
  mkdir -p "$T/bin" "$T/repo/docs/todo/plan" "$T/repo/docs/todo/busy" "$TODO_REGISTRY_DIR"
  sed "s|@T@|$T|g" "$BATS_TEST_DIRNAME/claude-stub.sh" > "$T/bin/claude"
  chmod +x "$T/bin/claude"
  ITEM=2026-01-01.feature.backlog-thing.md
  printf -- '---\ntitle: Backlog thing\ntype: feature\nsize: small\nstatus: planned\n---\n\n# Backlog thing\n' > "$T/repo/docs/todo/$ITEM"
}

teardown() {
  # no run may outlive its test
  if [ -n "${T:-}" ] && [ -d "$T/reg/runs" ]; then
    for p in "$T"/reg/runs/*/pid; do [ -f "$p" ] && kill "$(cat "$p")" 2>/dev/null || true; done
  fi
  [ -n "${T:-}" ] && rm -rf "$T" || true
}

wait_ended() { # wait_ended <run-id>  until the run is no longer working (max 5 s)
  local i=0
  while [ "$(bash "$A" status "$1")" = working ] && [ $i -lt 50 ]; do sleep 0.1; i=$((i + 1)); done
}

args() { cat "$T/claude.args"; }

@test "start writes the run folder and passes the session, plugin, model, mode, allowlist and prompt" {
  run bash "$A" start "$T/repo" plan "$ITEM" --model haiku < /dev/null
  [ "$status" -eq 0 ]
  [[ "$output" =~ ^[0-9]{14}-[0-9a-f]{4}$ ]]
  id="$output"; d="$TODO_REGISTRY_DIR/runs/$id"
  wait_ended "$id"
  grep -qx "repo=$T/repo" "$d/meta"
  grep -qx "item=$ITEM" "$d/meta"
  grep -qx "cmd=plan" "$d/meta"
  grep -qx "mode=acceptEdits" "$d/meta"
  [ "$(cat "$d/prompt.1.txt")" = "/fodo:plan $ITEM" ]
  [ "$(cat "$d/exit")" = 0 ]
  [ "$(cat "$T/claude.cwd")" = "$T/repo" ]
  grep -q '"stub done"' "$d/out.jsonl"
  session=$(sed -n 's/^session=//p' "$d/meta")
  a="$(args)"
  [[ "$a" == "-p"$'\n'"--session-id"$'\n'"$session"$'\n'*$'\n'"--"$'\n'"/fodo:plan $ITEM"$'\n'"--end--" ]]   # the prompt comes last, after "--"
  [[ "$a" == *"--plugin-dir"$'\n'"$PLUGIN"$'\n'* ]]
  [[ "$a" == *"--model"$'\n'"haiku"$'\n'* ]]
  [[ "$a" == *"--permission-mode"$'\n'"acceptEdits"$'\n'* ]]
  [[ "$a" == *"Bash(bash \"$PLUGIN/scripts/fodo.sh\" *)"$'\n'"Bash(bash $PLUGIN/scripts/fodo.sh *)"$'\n'* ]]
  [[ "$a" == *$'\n'"Read(/$PLUGIN/**)"$'\n'"WebFetch"$'\n'"WebSearch"$'\n'* ]]
  [[ "$a" == *"--append-system-prompt"$'\n'"This session was started headless by the fodo dashboard."* ]]
  [[ "$a" == *"--output-format"$'\n'"stream-json"$'\n'"--verbose"$'\n'* ]]
  [[ "$a" != *"--disallowedTools"* ]]
  [ "$(bash "$A" status "$id")" = ended ]
}

@test "defaults per command, --no-subagents, and web tools only for plan" {
  run bash "$A" start "$T/repo" start "$ITEM" --no-subagents < /dev/null
  [ "$status" -eq 0 ]
  wait_ended "$output"
  a="$(args)"
  [[ "$a" == *"--model"$'\n'"opus"$'\n'* ]]
  [[ "$a" == *"--permission-mode"$'\n'"auto"$'\n'* ]]
  [[ "$a" == *"--disallowedTools"$'\n'"Agent"$'\n'* ]]
  [[ "$a" != *"WebFetch"* ]]
}

@test "an unknown command, model, mode, item or repo is refused and starts nothing" {
  run bash "$A" start "$T/repo" deploy "$ITEM" < /dev/null
  [ "$status" -ne 0 ]
  run bash "$A" start "$T/repo" plan "$ITEM" --model gpt < /dev/null
  [ "$status" -ne 0 ]
  run bash "$A" start "$T/repo" plan "$ITEM" --mode bypassPermissions < /dev/null
  [ "$status" -ne 0 ]
  run bash "$A" start "$T/repo" plan "../../etc/passwd" < /dev/null
  [ "$status" -ne 0 ]
  run bash "$A" start "$T/repo" plan 2026-01-09.feature.missing.md < /dev/null
  [ "$status" -ne 0 ]
  run bash "$A" start "$T/nowhere" plan "$ITEM" < /dev/null
  [ "$status" -ne 0 ]
  run bash "$A" start "$T/repo" plan < /dev/null
  [ "$status" -ne 0 ]
  run bash "$A" status 'x;id'
  [ "$status" -ne 0 ]
  [ ! -f "$T/claude.args" ]
}

@test "one working run per repo; another is allowed once it ended" {
  echo 'sleep 30' > "$T/claude.hook"
  run bash "$A" start "$T/repo" plan "$ITEM" < /dev/null
  [ "$status" -eq 0 ]
  id="$output"
  [ "$(bash "$A" status "$id")" = working ]
  run bash "$A" start "$T/repo" start "$ITEM" < /dev/null
  [ "$status" -eq 3 ]
  [[ "$output" == *"already working"*"$id"* ]]
  run bash "$A" stop "$id"
  [ "$output" = stopped ]
  [ "$(bash "$A" status "$id")" = stopped ]
  rm "$T/claude.hook"
  run bash "$A" start "$T/repo" start "$ITEM" < /dev/null
  [ "$status" -eq 0 ]
  wait_ended "$output"
}

@test "resume continues the same session and appends to the log; a lost session exits 4" {
  id=$(bash "$A" start "$T/repo" plan "$ITEM" < /dev/null)
  wait_ended "$id"
  d="$TODO_REGISTRY_DIR/runs/$id"
  session=$(sed -n 's/^session=//p' "$d/meta")
  run bash "$A" resume "$id" < /dev/null
  [ "$status" -ne 0 ]                              # no message
  run bash -c 'printf "go on\n" | bash "$0" resume "$1"' "$A" "$id"
  [ "$status" -eq 0 ]
  wait_ended "$id"
  [ "$(cat "$d/prompt.2.txt")" = "go on" ]
  [ "$(grep -c '"stub done"' "$d/out.jsonl")" = 2 ]
  [[ "$(args)" == *"--end--"$'\n'"-p"$'\n'"--resume"$'\n'"$session"$'\n'*$'\n'"--"$'\n'"go on"$'\n'"--end--" ]]
  # a message that looks like an option is still only a message
  run bash -c 'printf "%s\n" "--model x; -p rm" | bash "$0" resume "$1"' "$A" "$id"
  [ "$status" -eq 0 ]
  wait_ended "$id"
  [[ "$(args)" == *$'\n'"--"$'\n'"--model x; -p rm"$'\n'"--end--" ]]
  [ "$(grep -c '"stub done"' "$d/out.jsonl")" = 3 ]   # three turns appended to one log
  rm -rf "$CLAUDE_CONFIG_DIR/projects"
  run bash -c 'printf "again\n" | bash "$0" resume "$1"' "$A" "$id"
  [ "$status" -eq 4 ]
  [ ! -f "$d/prompt.4.txt" ]
}

@test "text with quotes, substitutions and newlines reaches claude unchanged and runs nothing" {
  text=$'fix "the" $(touch '"$T"$'/pwned) `touch '"$T"$'/pwned2` thing\nsecond; rm -rf line'
  run bash -c 'printf "%s" "$2" | bash "$0" start "$1" add' "$A" "$T/repo" "$text"
  [ "$status" -eq 0 ]
  wait_ended "$output"
  [ ! -e "$T/pwned" ] && [ ! -e "$T/pwned2" ]
  [[ "$(args)" == "-p"$'\n'"--session-id"*$'\n'"--"$'\n'"/fodo:add $text"$'\n'"--end--" ]]
  run bash "$A" start "$T/repo" add < /dev/null      # add without text
  [ "$status" -ne 0 ]
}

@test "commit passes the subject and the chosen bump" {
  run bash -c 'printf "feat: add x" | bash "$0" start "$1" commit --bump minor' "$A" "$T/repo"
  [ "$status" -eq 0 ]
  wait_ended "$output"
  a="$(args)"
  [[ "$a" == *$'\n'"--"$'\n'"/fodo:commit feat: add x"$'\n'"--end--" ]]
  [[ "$a" == *'the user chose the bump level "minor"'* ]]
  run bash "$A" start "$T/repo" commit --bump huge < /dev/null
  [ "$status" -ne 0 ]
}

@test "a failing session is failed, an item with an open round is asking" {
  echo 'exit 2' > "$T/claude.hook"
  id=$(bash "$A" start "$T/repo" plan "$ITEM" < /dev/null)
  wait_ended "$id"
  [ "$(bash "$A" status "$id")" = failed ]
  printf -- '---\ntitle: Backlog thing\nstatus: planned\nasking: 2\n---\n' > "$T/repo/docs/todo/$ITEM"
  rm "$T/claude.hook"
  id2=$(bash "$A" start "$T/repo" plan "$ITEM" < /dev/null)
  wait_ended "$id2"
  [ "$(bash "$A" status "$id2")" = asking ]
  run bash "$A" list
  [[ "$output" == *"$id2"$'\t'"asking"$'\t'"plan"$'\t'"$ITEM"$'\t'"$T/repo"* ]]
  [[ "$output" == *"$id"$'\t'"failed"* ]]
  id3=$(bash "$A" start "$T/repo" plan "$ITEM" < /dev/null)
  wait_ended "$id3"
  [ "$(bash "$A" status "$id3")" = asking ]            # a later run for the same item takes over the "asking" state
  [ "$(bash "$A" status "$id2")" = ended ]
}

@test "works without a PATH when the stored path names what the session needs" {
  ln -s "$(command -v php)" "$T/bin/php"
  printf '%s\n' "$T/bin" > "$TODO_REGISTRY_DIR/path"
  unset FODO_CLAUDE_BIN
  run env -i HOME="$T" TODO_REGISTRY_DIR="$TODO_REGISTRY_DIR" CLAUDE_CONFIG_DIR="$CLAUDE_CONFIG_DIR" /bin/bash "$A" start "$T/repo" plan "$ITEM" < /dev/null
  [ "$status" -eq 0 ]
  export FODO_CLAUDE_BIN="$T/bin/claude"
  wait_ended "$output"
  [[ "$(args)" == *$'\n'"--"$'\n'"/fodo:plan $ITEM"$'\n'"--end--" ]]
}

@test "prune removes an old ended run and keeps a recent and a working one" {
  old="$TODO_REGISTRY_DIR/runs/20200101000000-abcd"
  mkdir -p "$old"; printf 'repo=%s\ncmd=plan\n' "$T/repo" > "$old/meta"
  oldbusy="$TODO_REGISTRY_DIR/runs/20200102000000-abcd"
  mkdir -p "$oldbusy"; printf 'repo=%s\ncmd=plan\n' "$T/other" > "$oldbusy/meta"
  sleep 30 & echo $! > "$oldbusy/pid"
  id=$(bash "$A" start "$T/repo" plan "$ITEM" < /dev/null)
  wait_ended "$id"
  [ ! -d "$old" ]
  [ -d "$oldbusy" ]
  [ -d "$TODO_REGISTRY_DIR/runs/$id" ]
  kill "$(cat "$oldbusy/pid")"
}
