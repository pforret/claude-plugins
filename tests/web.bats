#!/usr/bin/env bats
# Tests for plugins/fodo/scripts/web.sh (needs php and curl).

setup() {
  command -v php >/dev/null 2>&1 || skip "php not installed"
  T="$(mktemp -d)"   # own temp dir: works on old bats without BATS_TEST_TMPDIR
  WEB="$BATS_TEST_DIRNAME/../plugins/fodo/scripts/web.sh"
  export TODO_REGISTRY_DIR="$T/reg"
  export TODO_WEB_PORT=$((20000 + RANDOM % 20000))
  # stub the browser openers so no window pops up
  mkdir -p "$T/bin"
  printf '#!/bin/sh\nexit 0\n' > "$T/bin/open"
  cp "$T/bin/open" "$T/bin/xdg-open"
  chmod +x "$T/bin/open" "$T/bin/xdg-open"
  export PATH="$T/bin:$PATH"
  # a stub claude CLI (tests/claude-stub.sh): `agents` prints $T/agents.json, `-p` records its arguments and prints a
  # canned session; and a private Claude config dir for transcripts
  export FODO_CLAUDE_BIN="$T/bin/claude"
  export CLAUDE_CONFIG_DIR="$T/cc"
  sed "s|@T@|$T|g" "$BATS_TEST_DIRNAME/claude-stub.sh" > "$T/bin/claude"
  chmod +x "$T/bin/claude"
  echo '[]' > "$T/agents.json"
  U="http://127.0.0.1:$TODO_WEB_PORT"
  TMP="$T"
  ITEM=2026-01-01.feature.backlog-thing.md
  FODO="$BATS_TEST_DIRNAME/../plugins/fodo/scripts/fodo.sh"
}

teardown() {
  # no session started by a test may outlive it
  if [ -n "${T:-}" ] && [ -d "$T/reg/runs" ]; then
    for p in "$T"/reg/runs/*/pid; do [ -f "$p" ] && kill "$(cat "$p")" 2>/dev/null || true; done
  fi
  [ -n "${WEB:-}" ] && bash "$WEB" stop >/dev/null 2>&1 || true
  [ -n "${T:-}" ] && rm -rf "$T" || true
}

code() { curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$TODO_WEB_PORT/$1" || true; }

tok() { # the secret every POST needs; a page with a form creates it
  [ -f "$TODO_REGISTRY_DIR/token" ] || curl -s -o /dev/null "$U/config"
  cat "$TODO_REGISTRY_DIR/token"
}

act() { # act <field=value>...  POST /act with the token, same origin; prints "<http code> <redirect target>"; the body goes to $T/act.out
  # $TMP, not $T: bats' run() has a local T of its own, so a function called through `run` sees T=1
  local args=() f
  for f in "$@"; do args+=(--data-urlencode "$f"); done
  curl -s -o "$TMP/act.out" -w '%{http_code} %{redirect_url}' -H "Origin: $U" --data-urlencode "token=$(tok)" "${args[@]}" "$U/act"
}

run_id() { sed -E 's/.*run\?id=([0-9]{14}-[0-9a-f]{4}).*/\1/' <<< "$1"; }

wait_run() { # wait_run <run-id>  until its page no longer says it is working (max 6 s)
  local i=0
  while curl -s "$U/run?id=$1" | grep -q 'http-equiv="refresh"' && [ $i -lt 60 ]; do sleep 0.1; i=$((i + 1)); done
}

ask_hook() { # the next stub session stores a round of two questions about $ITEM (wherever it is), once
  cat > "$T/round.json" <<'JSON'
{"skill": "plan", "questions": [
  {"kind": "one", "question": "Which <store>?", "options": [
    {"label": "SQLite", "note": "one file", "recommended": true}, {"label": "Redis & co", "note": "fast"}]},
  {"kind": "text", "question": "Folder name?", "options": []}
]}
JSON
  cat > "$T/claude.hook" <<HOOK
bash "$FODO" ask "\$(bash "$FODO" path "$ITEM")" "$T/round.json" >/dev/null
rm -f "$T/claude.hook"
HOOK
}

@test "start serves the dashboard and its stylesheet" {
  run bash "$WEB"
  [ "$status" -eq 0 ]
  [ "$output" = "running: http://127.0.0.1:$TODO_WEB_PORT/" ]
  [ "$(code)" = 200 ]
  [ "$(code style.css)" = 200 ]
  [ -f "$TODO_REGISTRY_DIR/web.pid" ]
  [ "$(cat "$TODO_REGISTRY_DIR/path")" = "$PATH" ]   # for the sessions the dashboard starts
}

@test "dashboard makes no external requests" {
  bash "$WEB" >/dev/null
  run curl -s "http://127.0.0.1:$TODO_WEB_PORT/"
  [[ "$output" != *"googleapis"* ]]
  [[ "$output" != *"gstatic"* ]]
}

@test "a second start reuses the running server" {
  bash "$WEB" >/dev/null
  run bash "$WEB" start
  [ "$status" -eq 0 ]
  [[ "$output" == "already running: http://127.0.0.1:$TODO_WEB_PORT/" ]]
}

@test "status reports running and not running" {
  run bash "$WEB" status
  [ "$output" = "not running" ]
  bash "$WEB" >/dev/null
  run bash "$WEB" status
  [[ "$output" == "running: http://127.0.0.1:$TODO_WEB_PORT/ (pid "* ]]
}

@test "stop stops the server and removes the pidfile" {
  bash "$WEB" >/dev/null
  run bash "$WEB" stop
  [ "$output" = "stopped" ]
  [ ! -f "$TODO_REGISTRY_DIR/web.pid" ]
  [ "$(code)" != 200 ]
  run bash "$WEB" stop
  [ "$output" = "not running" ]
}

@test "a numeric argument starts on that port" {
  port=$((TODO_WEB_PORT + 1))
  run bash "$WEB" "$port"
  [ "$output" = "running: http://127.0.0.1:$port/" ]
}

@test "a bad argument is rejected" {
  run bash "$WEB" frobnicate
  [ "$status" -eq 1 ]
}

@test "start refuses a port another server already answers on" {
  mkdir -p "$T/other" && echo other > "$T/other/index.html"
  php -S "127.0.0.1:$TODO_WEB_PORT" -t "$T/other" >/dev/null 2>&1 &
  blocker=$!
  curl -s -o /dev/null --retry 10 --retry-connrefused --retry-delay 1 "http://127.0.0.1:$TODO_WEB_PORT/"
  run bash "$WEB"
  kill "$blocker" 2>/dev/null || true
  [ "$status" -eq 1 ]
  [[ "$output" == *"port $TODO_WEB_PORT is already in use"* ]]
  [ ! -f "$TODO_REGISTRY_DIR/web.pid" ]
}

@test "config page saves scheme and fonts, refuses other origins" {
  bash "$WEB" >/dev/null
  u="http://127.0.0.1:$TODO_WEB_PORT"
  [ "$(code config)" = 200 ]
  run curl -s -o /dev/null -w '%{http_code}' -X POST -H "Origin: http://evil.example" -d "token=$(tok)" -d scheme=dark-mono "$u/config"
  [ "$output" = 403 ]
  run curl -s -o /dev/null -w '%{http_code}' -X POST -H "Origin: $u" -d scheme=dark-mono "$u/config"   # no token
  [ "$output" = 403 ]
  [ ! -f "$TODO_REGISTRY_DIR/config.json" ]
  run curl -s -o /dev/null -w '%{http_code}' -X POST -H "Origin: $u" -d "token=$(tok)" -d 'scheme=dark-mono&font_head=avenir&font_body=bogus' "$u/config"
  [ "$output" = 303 ]
  grep -q '"scheme": "dark-mono"' "$TODO_REGISTRY_DIR/config.json"
  grep -q '"font_head": "avenir"' "$TODO_REGISTRY_DIR/config.json"
  grep -q '"font_body": "palatino"' "$TODO_REGISTRY_DIR/config.json"
  run curl -s "$u/"
  [[ "$output" == *'data-scheme="dark-mono"'* ]]
}

@test "footer shows the plugin version" {
  bash "$WEB" >/dev/null
  v=$(sed -n 's/.*"version": *"\([^"]*\)".*/\1/p' "$BATS_TEST_DIRNAME/../plugins/fodo/.claude-plugin/plugin.json")
  run curl -s "http://127.0.0.1:$TODO_WEB_PORT/"
  [[ "$output" == *"fodo v$v"* ]]
}

SID1=11111111-1111-4111-8111-111111111111
SID2=22222222-2222-4222-8222-222222222222
SID3=33333333-3333-4333-8333-333333333333

agents_fixture() { # three sessions: interactive busy, background blocked, background done
  cat > "$T/agents.json" <<JSON
[
  {"pid":1,"cwd":"$T/repo","kind":"interactive","startedAt":1700000000000,"sessionId":"$SID1","name":"alpha-busy","status":"busy"},
  {"id":"bg2","cwd":"$T/elsewhere","kind":"bg","startedAt":1700000100000,"sessionId":"$SID2","name":"beta-blocked","state":"blocked","status":"waiting","waitingFor":"permission: Bash"},
  {"id":"bg3","cwd":"$T/elsewhere","kind":"bg","startedAt":1700000200000,"sessionId":"$SID3","name":"gamma-done","state":"done","status":"idle"}
]
JSON
}

@test "agents page lists sessions grouped by state" {
  agents_fixture
  bash "$WEB" >/dev/null
  run curl -s "http://127.0.0.1:$TODO_WEB_PORT/agents"
  [[ "$output" == *"alpha-busy"* ]]
  [[ "$output" == *"beta-blocked"* ]]
  [[ "$output" == *"gamma-done"* ]]
  [[ "$output" == *"Needs input"* ]]
  [[ "$output" == *"Working"* ]]
  [[ "$output" == *"Completed"* ]]
  [[ "$output" == *"permission: Bash"* ]]
  [ "$(code agents/)" = 301 ]
}

@test "agents page peeks at a transcript, escaped" {
  agents_fixture
  mkdir -p "$T/cc/projects/-x"
  cat > "$T/cc/projects/-x/$SID2.jsonl" <<'JSONL'
{"type":"ai-title","aiTitle":"Fix the flaky test","sessionId":"x"}
{"type":"last-prompt","lastPrompt":"why does test 3 fail?","sessionId":"x"}
{"type":"assistant","message":{"role":"assistant","content":[{"type":"text","text":"It races on <b>startup</b>."},{"type":"tool_use","name":"Bash"}]}}
JSONL
  bash "$WEB" >/dev/null
  run curl -s "http://127.0.0.1:$TODO_WEB_PORT/agents?s=$SID2"
  [[ "$output" == *'class="card peek"'* ]]
  [[ "$output" == *"Fix the flaky test"* ]]
  [[ "$output" == *"why does test 3 fail?"* ]]
  [[ "$output" == *"It races on &lt;b&gt;startup&lt;/b&gt;."* ]]
  [[ "$output" == *"claude attach bg2"* ]]
}

@test "agents page marks sessions whose last prompt was a /fodo: command" {
  agents_fixture
  mkdir -p "$T/cc/projects/-x"
  cat > "$T/cc/projects/-x/$SID1.jsonl" <<'JSONL'
{"type":"last-prompt","lastPrompt":"fix the tests","sessionId":"x"}
{"type":"last-prompt","lastPrompt":"/fodo:start 3","sessionId":"x"}
JSONL
  cat > "$T/cc/projects/-x/$SID2.jsonl" <<'JSONL'
{"type":"last-prompt","lastPrompt":"/fodo:list","sessionId":"x"}
{"type":"last-prompt","lastPrompt":"why does test 3 fail?","sessionId":"x"}
JSONL
  bash "$WEB" >/dev/null
  run curl -s "http://127.0.0.1:$TODO_WEB_PORT/agents"
  [[ "$output" == *'alpha-busy <img class="fodo-mark" src="icon.svg" alt="fodo" title="/fodo:start 3"'* ]]
  [[ "$output" != *'beta-blocked <img class="fodo-mark"'* ]]
  [[ "$output" != *'gamma-done <img class="fodo-mark"'* ]]
}

@test "agents page survives a missing, failing or garbled claude" {
  bash "$WEB" >/dev/null
  u="http://127.0.0.1:$TODO_WEB_PORT/agents"
  [ "$(code agents)" = 200 ]
  run curl -s "$u"
  [[ "$output" == *"No Claude Code sessions running."* ]]
  printf '#!/bin/sh\necho boom >&2\nexit 1\n' > "$T/bin/claude"
  run curl -s "$u"
  [[ "$output" == *"claude agents failed (exit 1): boom"* ]]
  printf '#!/bin/sh\necho garbage\n' > "$T/bin/claude"
  run curl -s "$u"
  [[ "$output" == *"unexpected output"* ]]
  rm "$T/bin/claude"
  run curl -s "$u"
  [[ "$output" == *"claude CLI not found"* ]]
  [[ "$output" != *"Warning:"* ]]
}

@test "agents page ignores a bad or unknown session id" {
  agents_fixture
  bash "$WEB" >/dev/null
  run curl -s "http://127.0.0.1:$TODO_WEB_PORT/agents?s=../../etc/passwd"
  [[ "$output" == *"alpha-busy"* ]]
  [[ "$output" != *'class="card peek"'* ]]
  [[ "$output" != *"Warning:"* ]]
  run curl -s "http://127.0.0.1:$TODO_WEB_PORT/agents?s=44444444-4444-4444-8444-444444444444"
  [[ "$output" != *'class="card peek"'* ]]
}

@test "agents page groups by repo and shows the busy item" {
  agents_fixture
  mkdir -p "$T/repo/docs/todo/busy" "$TODO_REGISTRY_DIR"
  printf -- '---\ntitle: Ship the widget\nstatus: busy\n---\n' > "$T/repo/docs/todo/busy/2026-01-01.feature.ship-widget.md"
  echo "2026-01-01.feature.ship-widget.md" > "$T/repo/docs/todo/.current"
  printf '"path","name","registered","last_seen"\n"%s","widgetrepo","2026-01-01","2026-01-01"\n' "$T/repo" > "$TODO_REGISTRY_DIR/repos.csv"
  bash "$WEB" >/dev/null
  run curl -s "http://127.0.0.1:$TODO_WEB_PORT/agents?by=repo"
  [[ "$output" == *"widgetrepo"* ]]
  [[ "$output" == *"Ship the widget"* ]]
  [[ "$output" == *"Other folders"* ]]
}

@test "agents page uses the claude path stored by /fodo:valet when FODO_CLAUDE_BIN is unset" {
  agents_fixture
  mkdir -p "$T/stored" && mv "$T/bin/claude" "$T/stored/claude"   # not on PATH any more; basename must stay "claude"
  mkdir -p "$TODO_REGISTRY_DIR" && echo "$T/stored/claude" > "$TODO_REGISTRY_DIR/claude-bin"
  FODO_CLAUDE_BIN= bash "$WEB" >/dev/null
  run curl -s "http://127.0.0.1:$TODO_WEB_PORT/agents"
  [[ "$output" == *"alpha-busy"* ]]
  bash "$WEB" stop >/dev/null
  cp "$T/stored/claude" "$T/stored/not-claude"       # executable, but the basename is not "claude": refused
  echo "$T/stored/not-claude" > "$TODO_REGISTRY_DIR/claude-bin"
  ln -s "$(command -v php)" "$T/bin/php"              # php stays reachable on the reduced PATH below
  FODO_CLAUDE_BIN= PATH="$T/bin:/usr/bin:/bin" bash "$WEB" >/dev/null
  run curl -s "http://127.0.0.1:$TODO_WEB_PORT/agents"
  [[ "$output" == *"claude CLI not found"* ]]
  bash "$WEB" stop >/dev/null
  echo "$T/nope" > "$TODO_REGISTRY_DIR/claude-bin"   # stale path: falls back to a PATH without claude
  FODO_CLAUDE_BIN= PATH="$T/bin:/usr/bin:/bin" bash "$WEB" >/dev/null
  run curl -s "http://127.0.0.1:$TODO_WEB_PORT/agents"
  [[ "$output" == *"claude CLI not found"*"/fodo:valet"* ]]
}

kanban_fixture() { # one backlog, plan and busy item plus 12 done items in $T/repo, registered as ?repo=0
  local d="$T/repo/docs/todo" n
  mkdir -p "$d/plan" "$d/busy" "$d/done" "$d/someday" "$TODO_REGISTRY_DIR"
  printf -- '---\ntitle: Someday thing\nsize: small\nsomeday_at: 2026-01-06\n---\n' > "$d/someday/2026-01-05.feature.someday-thing.md"
  printf -- '---\ntitle: Backlog thing\nsize: small\n---\n\n# Backlog thing\n\n## Request\nPlease do the <backlog> thing.\n\n## Analysis\nnot shown\n' > "$d/2026-01-01.feature.backlog-thing.md"
  printf -- '---\ntitle: Plan thing\nsize: medium\nconfidence: 9\nplan_at: 2026-01-03\n---\n' > "$d/plan/2026-01-02.change.plan-thing.md"
  printf -- '---\ntitle: Busy thing\nsize: small\nbusy_at: 2026-01-04\n---\n' > "$d/busy/2026-01-03.bug.busy-thing.md"
  # B1, waiting (/fodo:wait); filename sorts before the active one, so the busy panel has to move it down
  printf -- '---\ntitle: Blocked thing\nsize: small\nbusy_at: 2026-01-09\nwaiting_on: "PR <12> review"\nwaiting_since: 2026-01-05\n---\n' > "$d/busy/2026-01-02.bug.blocked-thing.md"
  for n in 01 02 03 04 05 06 07 08 09 10 11 12; do
    printf -- '---\ntitle: Done %s\nsize: small\ndone_at: 2026-02-%s\n---\n' "$n" "$n" > "$d/done/2026-02-$n.feature.done-$n.md"
  done
  printf '"path","name","registered","last_seen"\n"%s","kanbanrepo","2026-01-01","2026-01-01"\n' "$T/repo" > "$TODO_REGISTRY_DIR/repos.csv"
}

@test "repo page shows the kanban with the action forms of each stage" {
  kanban_fixture
  bash "$WEB" >/dev/null
  run curl -s "http://127.0.0.1:$TODO_WEB_PORT/?repo=0"
  [[ "$output" == *'class="kanban"'* ]]
  [[ "$output" == *'class="overline planned">Backlog'*'class="overline plan">Plan'*'class="overline busy">Busy'* ]]
  [[ "$output" == *'>P1</mark>'* ]]
  [[ "$output" == *'>B1</mark>'* ]]
  [[ "$output" == *'9/10'* ]]
  [[ "$output" != *'class="kcard planned" title='* ]]   # no tooltip; details live in the panels
  [[ "$output" == *'<a class="title" href="#1">Backlog thing</a>'* ]]
  [[ "$output" == *'href="#P1"'* ]]
  [[ "$output" == *'href="#B2"'* ]]
  [[ "$output" == *'id="1"'*'<code>2026-01-01.feature.backlog-thing.md</code>'* ]]
  [[ "$output" == *'<p>Please do the &lt;backlog&gt; thing.</p>'* ]]
  [[ "$output" == *'<h4>Analysis</h4><p>not shown</p>'* ]]
  # the next step of each stage is a button now (POST /act), every form carries the token and names the item by filename
  t=$(tok)
  panel() { local rest="${output#*id=\"$1\"}"; printf '%s' "${rest%%</article>*}"; }
  [[ "$(panel 1)" == *'name="do" value="plan"><input type="hidden" name="item" value="2026-01-01.feature.backlog-thing.md">'*'>Plan</button>'*'name="do" value="start"'*'>Start</button>'* ]]
  [[ "$(panel 1)" == *'<option selected>fable</option>'*'name="subagents" value="1" checked'* ]]
  [[ "$(panel 1)" == *'value="someday"'*'value="skip"'*'name="reason" required'* ]]
  [[ "$(panel 1)" == *'href="/edit?repo=0&amp;item=2026-01-01.feature.backlog-thing.md">Edit</a>'* ]]
  [[ "$(panel 1)" != *'value="done"'* ]]
  [[ "$(panel P1)" == *'name="do" value="start"'*'<option selected>opus</option>'*'value="planned"'*'Back to backlog'* ]]
  [[ "$(panel P1)" == *'name="do" value="plan"'*'>Continue planning</button>'* ]]   # in plan/ without a PRP: planning can be picked up
  printf '\n# Plan thing\n\n## PRP\n\n### Goal\nx\n' >> "$T/repo/docs/todo/plan/2026-01-02.change.plan-thing.md"
  out=$(curl -s "http://127.0.0.1:$TODO_WEB_PORT/?repo=0"); out="${out#*id=\"P1\"}"; out="${out%%</article>*}"
  [[ "$out" == *'name="do" value="start"'* ]] && [[ "$out" != *'name="do" value="plan"'* ]]
  [[ "$(panel B2)" == *'name="do" value="done"'*'<option selected>sonnet</option>'*'href="/diff?repo=0">Changes</a>'*'value="wait"'* ]]
  [[ "$(panel B1)" == *'value="resume-wait"'* ]]
  [ "$(grep -o '<form method="post" action="/act"' <<< "$output" | wc -l)" -eq "$(grep -o "name=\"token\" value=\"$t\"" <<< "$output" | wc -l)" ]
  [[ "$output" == *'name="do" value="add"'*'placeholder="new item'*'>Add item</button>'* ]]
  [[ "$output" == *'Table view'* ]]
  [[ "$output" != *'draggable'* ]]
  [[ "$output" != *'http-equiv="refresh"'* ]]   # a reload would wipe what was typed into the forms
  [[ "$output" != *'Done 12'* ]]   # done column only with ?all=1
}

@test "item detail panel renders markdown safely" {
  kanban_fixture
  cat > "$T/repo/docs/todo/2026-01-01.feature.backlog-thing.md" <<'MD'
---
title: Backlog thing
size: small
---

# Backlog thing

## Request
Make **it** work with `x<y>` and [docs](https://example.com/a?b=1&c=2), not [bad](javascript:alert(1)).

### Steps
- [x] first
- second
1. one
2. two

```bash
# not a heading
<script>alert(1)</script>
```

| a | b |
<img src=x onerror=alert(1)>

| Cmd | What |
|-----|:----:|
| `/fodo:start <n\|Pn>` | **go** <i> |
MD
  bash "$WEB" >/dev/null
  run curl -s "http://127.0.0.1:$TODO_WEB_PORT/?repo=0"
  [[ "$output" == *'<h4>Request</h4><p>Make <strong>it</strong> work with <code>x&lt;y&gt;</code> and <a href="https://example.com/a?b=1&amp;c=2" rel="noreferrer">docs</a>, not bad.</p>'* ]]
  [[ "$output" == *'<h5>Steps</h5><ul><li>☑ first</li><li>second</li></ul><ol><li>one</li><li>two</li></ol>'* ]]
  [[ "$output" == *'<pre><code># not a heading'$'\n''&lt;script&gt;alert(1)&lt;/script&gt;</code></pre>'* ]]
  [[ "$output" == *'<pre>| a | b |</pre><p>&lt;img src=x onerror=alert(1)&gt;</p>'* ]]
  [[ "$output" != *'href="javascript'* ]]
  [[ "$output" != *'<script>alert'* ]]
  [[ "$output" != *'<h4>not a heading'* ]]
  [[ "$output" == *'<table class="md-table"><thead><tr><th>Cmd</th><th>What</th></tr></thead><tbody><tr><td><code>/fodo:start &lt;n|Pn&gt;</code></td><td><strong>go</strong> &lt;i&gt;</td></tr></tbody></table>'* ]]
  [[ "$output" != *'<h4 id='* ]]   # no heading anchors in kanban panels (they repeat headings)
}

@test "faq page renders the FAQ" {
  bash "$WEB" >/dev/null
  [ "$(code faq)" = 200 ]
  [ "$(code faq/)" = 301 ]
  run curl -s "http://127.0.0.1:$TODO_WEB_PORT/faq"
  [[ "$output" == *'Frequently asked questions'* ]]
  [[ "$output" == *'<h4 id="why-keep-the-todo-list-in-docs-todo-inside-each-repo">'* ]]
  [[ "$output" == *'<h4 id="what-is-the-happy-path">'* ]]
  [[ "$output" == *'<h5 id="fodo-add">/fodo:add</h5>'* ]]
  [[ "$output" == *'href="#fodo-add"'* ]]
  [[ "$output" == *'<table class="md-table">'* ]]
  [[ "$output" == *'href="/faq" class="settings"'*'aria-current="page"'* ]]
  [[ "$output" != *'http-equiv="refresh"'* ]]
  run curl -s "http://127.0.0.1:$TODO_WEB_PORT/"
  [[ "$output" == *'href="/faq"'* ]]
}

@test "faq covers every command" {
  faq="$BATS_TEST_DIRNAME/../plugins/fodo/dashboard/faq.md"
  for d in "$BATS_TEST_DIRNAME"/../plugins/fodo/skills/*/; do
    n=$(basename "$d")
    grep -q "^### /fodo:$n\$" "$faq" || { echo "faq.md has no '### /fodo:$n' section"; return 1; }
    grep -q "(#fodo-$n)" "$faq" || { echo "faq.md does not link #fodo-$n"; return 1; }
  done
}

@test "card and detail page show the decisions count, cards without decisions do not" {
  kanban_fixture
  bash "$WEB" >/dev/null
  run curl -s "http://127.0.0.1:$TODO_WEB_PORT/"
  [[ "$output" != *"decision"* ]]
  mkdir -p "$T/repo/docs/todo/decisions"
  printf -- '---\ntitle: One\n---\n' > "$T/repo/docs/todo/decisions/2026-01-01.one.md"
  printf -- '---\ntitle: Two\n---\n' > "$T/repo/docs/todo/decisions/2026-01-02.two.md"
  echo "- 2026-01-01 x: y" > "$T/repo/docs/todo/decisions/gotchas.md"
  run curl -s "http://127.0.0.1:$TODO_WEB_PORT/"
  [[ "$output" == *"<strong>2</strong> decisions</span>"* ]]
  run curl -s "http://127.0.0.1:$TODO_WEB_PORT/?repo=0"
  [[ "$output" == *"2 decisions in <code>docs/todo/decisions/</code>"* ]]
}

@test "kanban caps done at 10 and links to the table" {
  kanban_fixture
  bash "$WEB" >/dev/null
  run curl -s "http://127.0.0.1:$TODO_WEB_PORT/?repo=0&all=1"
  [[ "$output" == *'class="overline done">Done <small>(12)</small>'* ]]
  [[ "$output" == *'>Done 12<'*'>Done 03<'* ]]   # newest first
  [[ "$output" != *'>Done 01<'* ]]
  [[ "$output" != *'>Done 02<'* ]]
  [[ "$output" == *'>12</mark>'* ]]               # positional ID of the newest item, as in the table view
  [[ "$output" == *'+2 older, see table view'* ]]
  [[ "$output" == *'href="#done-12"'*'id="done-12"'* ]]   # done IDs are bare numbers: anchors carry the stage
  [[ "$output" != *'id="done-1"'* ]]                      # no panels for hidden cards
  [[ "$output" == *'view=table&amp;all=1'* ]]
}

@test "view=table keeps the tables and the toggle" {
  kanban_fixture
  bash "$WEB" >/dev/null
  run curl -s "http://127.0.0.1:$TODO_WEB_PORT/?repo=0&view=table"
  [[ "$output" == *'class="detail"'* ]]
  [[ "$output" == *'<code>2026-01-01.feature.backlog-thing.md</code>'* ]]
  [[ "$output" != *'class="kanban"'* ]]
  [[ "$output" == *'Kanban view'* ]]
  [[ "$output" == *'href="./?repo=0&amp;view=table&amp;all=1" class="btn">Show someday / done / skipped'* ]]
}

@test "someday shows only with all=1, as its own column" {
  kanban_fixture
  bash "$WEB" >/dev/null
  run curl -s "http://127.0.0.1:$TODO_WEB_PORT/?repo=0"
  [[ "$output" != *'Someday thing'* ]]
  [[ "$output" == *'Show someday / done / skipped'* ]]
  run curl -s "http://127.0.0.1:$TODO_WEB_PORT/?repo=0&all=1"
  [[ "$output" == *'class="overline someday">Someday <small>(1)</small>'* ]]
  [[ "$output" == *'>S1</mark>'* ]]
  [[ "$output" == *'name="do" value="planned"><input type="hidden" name="item" value="2026-01-05.feature.someday-thing.md">'*'Back to backlog'* ]]
  [[ "$output" == *'<dt>Parked</dt><dd>2026-01-06</dd>'* ]]
  run curl -s "http://127.0.0.1:$TODO_WEB_PORT/?repo=0&all=1&view=table"
  [[ "$output" == *'class="overline someday">Someday'* ]]
  [[ "$output" == *'<code>2026-01-05.feature.someday-thing.md</code>'* ]]
}

@test "waiting items are marked, escaped and sorted after active ones" {
  kanban_fixture
  bash "$WEB" >/dev/null
  run curl -s "http://127.0.0.1:$TODO_WEB_PORT/"
  [[ "$output" == *'class="stage-busy item-waiting"'* ]]
  [[ "$output" == *'waiting on: PR &lt;12&gt; review · since 2026-01-05'* ]]
  [[ "$output" != *'PR <12> review'* ]]
  # busy panel: the active item first, although the waiting one is newer and sorts first by filename
  panel="${output#*<ul class=\"busy-all\">}"; panel="${panel%%</ul>*}"
  [[ "$panel" == *'Busy thing'*'Blocked thing'* ]]
  [[ "$panel" != *'Blocked thing'*'Busy thing'* ]]
  run curl -s "http://127.0.0.1:$TODO_WEB_PORT/?repo=0"
  [[ "$output" == *'class="kcard busy item-waiting"'* ]]
  [[ "$output" == *'name="do" value="resume-wait"><input type="hidden" name="item" value="2026-01-02.bug.blocked-thing.md">'* ]]
  [[ "$output" == *'<dt>Waiting on</dt><dd>PR &lt;12&gt; review since 2026-01-05</dd>'* ]]
  run curl -s "http://127.0.0.1:$TODO_WEB_PORT/?repo=0&view=table"
  [[ "$output" == *'waiting on: PR &lt;12&gt; review'* ]]
}

ptype_fixture() { # repos: laravel (with php/node markers too), node, bash (bin/), go, iOS (React Native layout), android (gradle too), flutter (in app/, with ios/ and android/), claude marketplace (with composer.json and *.sh), none; each with one busy item
  local name
  mkdir -p "$TODO_REGISTRY_DIR"
  printf '"path","name","registered","last_seen"\n' > "$TODO_REGISTRY_DIR/repos.csv"
  for name in larav nodey bashy gopher rnapp droid flut market plain; do
    mkdir -p "$T/$name/docs/todo/busy"
    printf -- '---\ntitle: Work in %s\nsize: small\nbusy_at: 2026-01-04\n---\n' "$name" > "$T/$name/docs/todo/busy/2026-01-03.bug.work.md"
    printf '"%s","%s","2026-01-01","2026-01-01"\n' "$T/$name" "$name" >> "$TODO_REGISTRY_DIR/repos.csv"
  done
  touch "$T/larav/artisan" "$T/larav/composer.json" "$T/larav/package.json" "$T/nodey/package.json" "$T/gopher/go.mod"
  mkdir -p "$T/bashy/bin" && touch "$T/bashy/bin/run.sh"
  mkdir -p "$T/rnapp/ios/App.xcodeproj" && touch "$T/rnapp/package.json"
  mkdir -p "$T/droid/app/src/main" && touch "$T/droid/build.gradle" "$T/droid/app/src/main/AndroidManifest.xml"
  mkdir -p "$T/market/.claude-plugin" && touch "$T/market/.claude-plugin/marketplace.json" "$T/market/composer.json" "$T/market/run.sh"
  mkdir -p "$T/flut/app/ios/Runner.xcodeproj" "$T/flut/app/android/app/src/main" && touch "$T/flut/app/pubspec.yaml" "$T/flut/app/android/app/src/main/AndroidManifest.xml"
}

@test "repos show one project type icon, the most specific, and none without a marker" {
  ptype_fixture
  bash "$WEB" >/dev/null
  run curl -s "http://127.0.0.1:$TODO_WEB_PORT/"
  [[ "$output" == *'src="icons/laravel.svg" alt="Laravel" title="Laravel project (artisan found)"'* ]]
  [[ "$output" != *'icons/php.svg'* ]]
  [[ "$output" == *'src="icons/node.svg" alt="Node" title="Node project (package.json found)"'* ]]
  [[ "$output" == *'src="icons/bash.svg" alt="Bash" title="Bash project (bin/*.sh found)"'* ]]
  [[ "$output" == *'src="icons/go.svg"'* ]]
  # mobile apps win over the Node/Java markers they also carry
  [[ "$output" == *'rnapp</a> <img class="ptype" src="icons/ios.svg" alt="iOS" title="iOS project (ios/*.xcodeproj found)"'* ]]
  [[ "$output" == *'droid</a> <img class="ptype" src="icons/android.svg" alt="Android" title="Android project (app/src/main/AndroidManifest.xml found)"'* ]]
  [[ "$output" == *'flut</a> <img class="ptype" src="icons/flutter.svg" alt="Flutter" title="Flutter project (app/pubspec.yaml found)"'* ]]
  [[ "$output" != *'icons/java.svg'* ]]
  [[ "$output" == *'market</a> <img class="ptype" src="icons/claude.svg" alt="Claude marketplace" title="Claude marketplace project (.claude-plugin/marketplace.json found)"'* ]]
  # overview card (16) and busy list (14) both carry the icon
  [ "$(grep -o 'icons/node.svg[^>]*width="16"' <<<"$output" | wc -l)" -ge 1 ]
  [ "$(grep -o 'icons/node.svg[^>]*width="14"' <<<"$output" | wc -l)" -ge 1 ]
  # the plain repo has no icon, neither on its card nor in the busy list
  [[ "$output" == *'>plain</a> <span class="agent-slot"'* ]]
  [[ "$output" != *'plain<img class="ptype"'* ]]
  # detail pages (18); repo indexes are looked up from the card links
  idx() { grep -o "?repo=[0-9]*\">$1<" <<<"$output" | head -1 | tr -dc 0-9; }
  node=$(idx nodey); plain=$(idx plain)
  [ -n "$node" ] && [ -n "$plain" ]
  run curl -s "http://127.0.0.1:$TODO_WEB_PORT/?repo=$node"
  [[ "$output" == *'<h2>nodey <img class="ptype" src="icons/node.svg"'*'width="18"'* ]]
  run curl -s "http://127.0.0.1:$TODO_WEB_PORT/?repo=$plain"
  [[ "$output" != *'class="ptype"'* ]]
}

@test "project type icons are served from icons/ and not from the dashboard root" {
  bash "$WEB" >/dev/null
  for t in claude laravel flutter ios android php node python java go rust ruby bash; do
    [ "$(code "icons/$t.svg")" = 200 ] || { echo "icons/$t.svg not served"; return 1; }
  done
  # the built-in server answers unknown paths with index.php, so check the file itself
  dash="$BATS_TEST_DIRNAME/../plugins/fodo/dashboard"
  [ ! -e "$dash/laravel.svg" ]
  [ "$(cd "$dash" && ls *.svg)" = icon.svg ]
}

# ---------------------------------------------------------------- actions: guard, sessions, questions, edit, diff

@test "only this machine's host names are served" {
  bash "$WEB" >/dev/null
  run curl -s -o /dev/null -w '%{http_code}' -H 'Host: evil.example' "$U/"
  [ "$output" = 403 ]
  run curl -s -o /dev/null -w '%{http_code}' -H 'Host: evil.example' -d "token=$(tok)" -d do=add "$U/act"
  [ "$output" = 403 ]
  run curl -s -o /dev/null -w '%{http_code}' -H "Host: fodo.test.evil.example" "$U/runs"
  [ "$output" = 403 ]
  run curl -s -o /dev/null -w '%{http_code}' -H 'Host: fodo.test' "$U/"
  [ "$output" = 200 ]
  run curl -s -o /dev/null -w '%{http_code}' -H "Host: localhost:$TODO_WEB_PORT" "$U/"
  [ "$output" = 200 ]
  # the Valet tld comes from its config
  mkdir -p "$T/valet" && echo '{"tld": "localdev"}' > "$T/valet/config.json"
  bash "$WEB" stop >/dev/null
  FODO_VALET_HOME="$T/valet" bash "$WEB" >/dev/null
  run curl -s -o /dev/null -w '%{http_code}' -H 'Host: fodo.localdev' "$U/"
  [ "$output" = 200 ]
  run curl -s -o /dev/null -w '%{http_code}' -H 'Host: fodo.test' "$U/"
  [ "$output" = 403 ]
}

@test "every change needs the token and the same origin; bad repos, items and runs start nothing" {
  kanban_fixture
  bash "$WEB" >/dev/null
  t=$(tok)
  [ "$(stat -f %Lp "$TODO_REGISTRY_DIR/token" 2>/dev/null || stat -c %a "$TODO_REGISTRY_DIR/token")" = 600 ]
  post() { curl -s -o /dev/null -w '%{http_code}' "$@" "$U/act"; }
  [ "$(post -d repo=0 -d do=plan -d "item=$ITEM")" = 403 ]                                     # no token
  [ "$(post -d token=00000000000000000000000000000000 -d repo=0 -d do=plan -d "item=$ITEM")" = 403 ]
  [ "$(post -H 'Origin: http://evil.example' -d "token=$t" -d repo=0 -d do=plan -d "item=$ITEM")" = 403 ]
  [ "$(post -d "token=$t" -d repo=9 -d do=plan -d "item=$ITEM")" = 400 ]
  [ "$(post -d "token=$t" -d repo=0 -d do=plan --data-urlencode 'item=../../etc/passwd')" = 400 ]
  [ "$(post -d "token=$t" -d repo=0 -d do=plan -d 'item=2026-01-09.feature.missing.md')" = 400 ]
  [ "$(post -d "token=$t" -d repo=0 -d do=explode -d "item=$ITEM")" = 400 ]
  [ "$(post -d "token=$t" -d do=stop --data-urlencode 'id=../../x')" = 400 ]
  [ "$(post -d "token=$t" -d do=message -d id=20200101000000-abcd -d text=hi)" = 400 ]
  [ "$(code 'run?id=nope')" = 400 ]
  [ "$(code "edit?repo=0&item=..%2F..%2Fx.md")" = 400 ]
  [ "$(code 'diff?repo=7')" = 400 ]
  [ "$(curl -s -o /dev/null -w '%{http_code}' "$U/act")" = 303 ]                               # GET changes nothing
  [ ! -f "$T/claude.args" ]
  [ ! -d "$TODO_REGISTRY_DIR/runs" ] || [ -z "$(ls "$TODO_REGISTRY_DIR/runs")" ]
}

@test "plan starts a session with the chosen model; the run page shows its log by kind, escaped" {
  kanban_fixture
  bash "$WEB" >/dev/null
  run act repo=0 do=plan "item=$ITEM" model=haiku
  [[ "$output" == "303 $U/run?id="* ]]
  id=$(run_id "$output")
  wait_run "$id"
  a=$(cat "$T/claude.args")
  [[ "$a" == *$'\n'"--"$'\n'"/fodo:plan $ITEM"$'\n'"--end--" ]]
  [[ "$a" == *"--model"$'\n'"haiku"$'\n'"--permission-mode"$'\n'"acceptEdits"* ]]
  [[ "$a" == *"--disallowedTools"$'\n'"Agent"* ]]             # the subagents box was not ticked
  run curl -s "$U/run?id=$id"
  [[ "$output" == *"/fodo:plan · Backlog thing"* ]]
  [[ "$output" == *'class="log-entry log-you"><span class="log-label">you</span>'*"/fodo:plan $ITEM"* ]]
  [[ "$output" == *'class="log-entry log-say"><span class="log-label">claude</span>'*'stub says &lt;b&gt;hi&lt;/b&gt;'* ]]
  [[ "$output" != *'<b>hi</b>'* ]]
  [[ "$output" == *'class="log-entry log-tool"><span class="log-label">tool</span>'*'<b>Bash</b> Say one'* ]]
  [[ "$output" == *'class="log-entry log-end"'*'turn ended · 1 s · $0.01'* ]]
  [[ "$output" == *'Ended'*'model haiku · permissions acceptEdits · subagents off'* ]]
  [[ "$output" != *'http-equiv="refresh"'* ]]
  [[ "$output" == *'name="do" value="message"'*'<textarea id="msg" name="text"'* ]]
}

@test "the log tells every kind apart and skips garbage" {
  kanban_fixture
  bash "$WEB" >/dev/null
  run act repo=0 do=plan "item=$ITEM"
  id=$(run_id "$output"); wait_run "$id"
  d="$TODO_REGISTRY_DIR/runs/$id"
  cat > "$d/out.jsonl" <<'JSONL'
{"type":"system","subtype":"init","session_id":"x"}
not json at all
{"type":"system","subtype":"thinking_tokens","estimated_tokens":50}
{"type":"system","subtype":"thinking_tokens","estimated_tokens":120}
{"type":"assistant","message":{"content":[{"type":"thinking","thinking":""},{"type":"text","text":"Reading the **item**."},{"type":"tool_use","name":"Agent","input":{"description":"Explore <the> code","prompt":"x"}}]}}
{"type":"assistant","parent_tool_use_id":"t1","message":{"content":[{"type":"text","text":"sub text"}]}}
{"type":"user","message":{"content":[{"type":"tool_result","content":"l1\nl2\nl3\nl4\nl5\nl6\nl7\nl8\nl9\nl10 <script>"}]}}
{"type":"user","message":{"content":[{"type":"tool_result","is_error":true,"content":[{"type":"text","text":"boom <b>"}]}]}}
{"type":"system","subtype":"permission_denied","tool_name":"Bash","message":"This Bash command contains <multiple> operations."}
{"type":"weird","x":1}
{"type":"result","subtype":"success","is_error":false,"duration_ms":61000,"total_cost_usd":1.234,"permission_denials":[{"tool_name":"Bash"}]}
JSONL
  run curl -s "$U/run?id=$id"
  [[ "$output" == *'log-think"><span class="log-label">thinking</span>'*'about 120 tokens'* ]]
  [ "$(grep -o 'log-think"' <<< "$output" | wc -l)" -eq 1 ]
  [[ "$output" == *'log-say"><span class="log-label">claude</span>'*'Reading the <strong>item</strong>.'* ]]
  [[ "$output" == *'log-tool sub"><span class="log-label">subagent</span>'*'<b>Agent</b> Explore &lt;the&gt; code'* ]]
  [[ "$output" == *'log-say sub"><span class="log-label">subagent</span>'*'sub text'* ]]
  [[ "$output" == *'log-out"><span class="log-label">output</span>'*'l8'*'… (2 more lines)'* ]]
  [[ "$output" != *'l10'* ]]
  [[ "$output" == *'log-err"><span class="log-label">error</span>'*'boom &lt;b&gt;'* ]]
  [[ "$output" == *'log-denied"><span class="log-label">refused</span>'*'<b>Bash</b> This Bash command contains &lt;multiple&gt; operations.'* ]]
  [[ "$output" == *'log-end"'*'turn ended · 61 s · $1.23 · 1 tool call refused'* ]]
  [[ "$output" != *'not json'* ]] && [[ "$output" != *'weird'* ]] && [[ "$output" != *'<script>'* ]]
}

@test "a working session reloads, can be stopped, and blocks a second one in the repo" {
  kanban_fixture
  bash "$WEB" >/dev/null
  echo 'sleep 30' > "$T/claude.hook"
  run act repo=0 do=plan "item=$ITEM"
  id=$(run_id "$output")
  run curl -s "$U/run?id=$id"
  [[ "$output" == *'<meta http-equiv="refresh" content="5">'* ]]
  [[ "$output" == *'name="do" value="stop"'*'Stop this session'* ]]
  [[ "$output" != *'name="do" value="message"'* ]]
  run curl -s "$U/?repo=0"
  [[ "$output" == *'A session is working in this repo'*"href=\"/run?id=$id\""* ]]
  [[ "$output" != *'>Plan</button>'* ]] && [[ "$output" != *'>Add item</button>'* ]]
  run curl -s "$U/"
  [[ "$output" == *'Runs <small>1</small>'* ]]
  [[ "$output" == *"class=\"run-state state-working\" href=\"/run?id=$id\""* ]]
  run act repo=0 do=start "item=$ITEM"                                  # agent.sh refuses a second session in the repo
  [[ "$output" == "303 $U/?repo=0&err="*"already%20working"* ]]
  run act do=stop "id=$id"
  [[ "$output" == "303 $U/run?id=$id" ]]
  run curl -s "$U/run?id=$id"
  [[ "$output" == *'Stopped'* ]]
  [[ "$output" != *'http-equiv="refresh"'* ]]
}

@test "questions: save keeps the round open, send closes it and resumes the session" {
  kanban_fixture
  bash "$WEB" >/dev/null
  ask_hook
  run act repo=0 do=plan "item=$ITEM"
  id=$(run_id "$output"); wait_run "$id"
  f="$T/repo/docs/todo/$ITEM"; j="${f%.md}.json"
  grep -qx 'asking: 2' "$f"
  run curl -s "$U/run?id=$id"
  [[ "$output" == *'Needs your answer'* ]]
  [[ "$output" != *'http-equiv="refresh"'* ]]
  [[ "$output" == *'Claude needs your answer'*'0 of 2 answered'* ]]
  [[ "$output" == *'<b>Q1.1</b> Which &lt;store&gt;?'* ]]
  [[ "$output" == *'type="radio" name="q[1.1][pick][]" value="1"> <b>SQLite</b> <small class="rec">recommended</small> <span class="note">one file</span>'* ]]
  [[ "$output" == *'value="2"> <b>Redis &amp; co</b>'* ]]
  [[ "$output" == *'name="q[1.1][pick][]" value="decide"'* ]]
  [[ "$output" == *'name="q[1.2][decide]"'*'name="q[1.2][text]"'* ]]
  [[ "$output" == *'>Send answers</button>'*'Save, send later'* ]]
  [[ "$output" != *'name="do" value="message"'* ]]
  # the item: marked on the board, plan/start/done off, and they refuse while the round is open
  run curl -s "$U/?repo=0"
  [[ "$output" == *'<small class="asking">needs your answer</small>'* ]]
  [[ "$output" == *"href=\"/run?id=$id\">Needs your answer</a>"* ]]
  [[ "$output" != *'>Plan</button>'* ]]
  run act repo=0 do=start "item=$ITEM"
  [[ "$output" == "303 $U/ask?repo=0&item=$ITEM&err="* ]]
  calls=$(grep -c -- '--end--' "$T/claude.args")
  # save one of two: stored, not sent, nothing resumed
  run act repo=0 do=answer "item=$ITEM" 'q[1.1][pick][]=2' 'q[1.1][text]=only for <prod>'
  [[ "$output" == "303 $U/ask?repo=0&item=$ITEM&msg=Saved"* ]]
  [ "$(bash "$FODO" questions "$f" get 1.1)" = $'Redis & co\nonly for <prod>' ]
  grep -qx 'asking: 2' "$f"
  [ "$(grep -c -- '--end--' "$T/claude.args")" = "$calls" ]
  run curl -s "$U/ask?repo=0&item=$ITEM"
  [[ "$output" == *'1 of 2 answered'* ]]
  [[ "$output" == *'name="q[1.1][pick][]" value="2" checked'*'value="only for &lt;prod&gt;"'* ]]
  # send with one still open is refused
  run act repo=0 do=answer "item=$ITEM" send=1
  [[ "$output" == "303 $U/ask?repo=0&item=$ITEM&err="*"still%20open"* ]]
  grep -q '"sent": null' "$j"
  # answer the last one with "you decide" and send: the round closes and the same session is resumed
  run act repo=0 do=answer "item=$ITEM" 'q[1.2][decide]=1' send=1
  [[ "$output" == "303 $U/run?id=$id" ]]
  wait_run "$id"
  ! grep -q '^asking' "$f"
  ! grep -q '"sent": null' "$j"
  [ "$(bash "$FODO" questions "$f" get 1.2)" = "you decide" ]
  session=$(sed -n 's/^session=//p' "$TODO_REGISTRY_DIR/runs/$id/meta")
  [[ "$(cat "$T/claude.args")" == *"--end--"$'\n'"-p"$'\n'"--resume"$'\n'"$session"$'\n'*$'\n'"--"$'\n'"The answers to your questions are stored."*"--end--" ]]
  run curl -s "$U/run?id=$id"
  [[ "$output" == *'log-you'*'/fodo:plan'*'log-you'*'The answers to your questions are stored.'* ]]
  # the sent round stays readable, with the taken option marked
  run curl -s "$U/ask?repo=0&item=$ITEM"
  [[ "$output" == *'Round 1 · plan · asked '*' · sent '* ]]
  [[ "$output" == *'<li class="not-taken">'*'<b>SQLite</b>'*'<li class="taken">'*'<b>Redis &amp; co</b>'* ]]
  [[ "$output" == *'You decide (Claude used its recommendation)'* ]]
  [[ "$output" == *'No open questions.'* ]]
  run curl -s "$U/?repo=0"
  [[ "$output" == *'<div class="rounds"><h4>Questions</h4>'*'Round 1 · plan'* ]]
}

@test "an open round without a run on this machine can be answered; sending starts a new session" {
  kanban_fixture
  bash "$WEB" >/dev/null
  f="$T/repo/docs/todo/$ITEM"
  ask_hook; ( cd "$T/repo" && sh "$T/claude.hook" )                 # as if another machine had asked
  grep -qx 'asking: 2' "$f"
  [ ! -d "$TODO_REGISTRY_DIR/runs" ]
  run curl -s "$U/?repo=0"
  [[ "$output" == *"href=\"/ask?repo=0&amp;item=$ITEM\">Needs your answer</a>"* ]]
  run act repo=0 do=answer "item=$ITEM" 'q[1.1][pick][]=decide' 'q[1.2][text]=cache' send=1
  [[ "$output" == "303 $U/run?id="* ]]
  id=$(run_id "$output"); wait_run "$id"
  [[ "$(cat "$T/claude.args")" == "-p"$'\n'"--session-id"*$'\n'"--"$'\n'"/fodo:plan $ITEM"$'\n'"--end--" ]]
  [[ "$(cat "$T/claude.args")" == *"--model"$'\n'"fable"$'\n'* ]]      # config defaults
  # a session whose transcript is gone cannot take a message, and a later round then starts a new session too
  rm -rf "$CLAUDE_CONFIG_DIR/projects"
  run act do=message "id=$id" text=hello
  [[ "$output" == "303 $U/run?id=$id&err="*"no%20longer%20be%20resumed"* ]]
  ask_hook; ( cd "$T/repo" && sh "$T/claude.hook" )
  run act repo=0 do=answer "item=$ITEM" 'q[2.1][pick][]=1' 'q[2.2][decide]=1' send=1
  [[ "$output" == "303 $U/run?id="* ]]
  [ "$(run_id "$output")" != "$id" ]
  wait_run "$(run_id "$output")"
}

@test "a message resumes an ended session; /runs lists the sessions of every repo" {
  kanban_fixture
  mkdir -p "$T/other/docs/todo"
  printf -- '---\ntitle: Other thing\nsize: small\n---\n\n# Other thing\n' > "$T/other/docs/todo/2026-01-07.bug.other-thing.md"
  printf '"%s","otherrepo","2026-01-01","2026-01-01"\n' "$T/other" >> "$TODO_REGISTRY_DIR/repos.csv"
  bash "$WEB" >/dev/null
  run curl -s "$U/runs"
  [[ "$output" == *'No sessions started from the dashboard yet.'* ]]
  k=$(curl -s "$U/" | sed -n "s/.*?repo=\([0-9]*\)'*\"*>*kanbanrepo.*/\1/p" | head -1); [ -n "$k" ] || k=0
  o=$((1 - k))
  run act "repo=$k" do=plan "item=$ITEM"
  id=$(run_id "$output"); wait_run "$id"
  run act do=message "id=$id" 'text=also rename "that" $(touch '"$T"'/pwned)'
  [[ "$output" == "303 $U/run?id=$id" ]]
  wait_run "$id"
  [ ! -e "$T/pwned" ]
  [[ "$(cat "$T/claude.args")" == *"--resume"*$'\n'"--"$'\n''also rename "that" $(touch '"$T"'/pwned)'$'\n'"--end--" ]]
  run act do=message "id=$id" 'text=--model x -p'                       # looks like options, is only a message
  [[ "$output" == "303 $U/run?id=$id" ]]
  wait_run "$id"
  [[ "$(cat "$T/claude.args")" == *$'\n'"--"$'\n'"--model x -p"$'\n'"--end--" ]]
  run act do=message "id=$id" 'text=  '
  [[ "$output" == *"&err="* ]]
  echo 'sleep 30' > "$T/claude.hook"
  run act "repo=$o" do=start item=2026-01-07.bug.other-thing.md
  id2=$(run_id "$output")
  run curl -s "$U/runs"
  [[ "$output" == *'<meta http-equiv="refresh" content="15">'* ]]
  [[ "$output" == *'1 working'* ]]
  # cards in chapters, working above ended; the repo name on every card; the command sets the card's colour class
  [[ "$output" == *'run-chapter working">Working <small>(1)</small>'*'class="run-grid"'*'class="card run-card cmd-start state-working"'*'otherrepo</a>'*'<mark class="cmd">start</mark>'*"href=\"/run?id=$id2\">Other thing</a>"*'run-chapter ended">Ended <small>(1)</small>'*'class="card run-card cmd-plan state-ended"'*'kanbanrepo</a>'*'<mark class="cmd">plan</mark>'*"href=\"/run?id=$id\">Backlog thing</a>"*'stub says'* ]]
  [ "$(grep -o 'class="run-repo"' <<< "$output" | wc -l)" -eq 2 ]
  run curl -s "$U/"
  [[ "$output" == *'Runs <small>1</small>'* ]]
  # the plan and start runs of one item sit together, plan first, although another item's run came in between
  run act do=stop "id=$id2"
  rm -f "$T/claude.hook"
  run act "repo=$k" do=start "item=$ITEM"
  id3=$(run_id "$output"); wait_run "$id3"
  run curl -s "$U/runs"
  [[ "$output" == *"href=\"/run?id=$id\">Backlog thing</a>"*"href=\"/run?id=$id3\">Backlog thing</a>"*"href=\"/run?id=$id2\">Other thing</a>"* ]]
  [[ "$output" == *'cmd-plan state-ended'*'cmd-start state-ended'*'cmd-start state-stopped'* ]]
  [[ "$output" != *'run-chapter working'* ]] && [[ "$output" == *'Ended <small>(3)</small>'* ]]
}

@test "runs page: sessions that wait for your answer come first, then working, then ended" {
  kanban_fixture
  mkdir -p "$T/other/docs/todo"
  printf -- '---\ntitle: Other thing\nsize: small\n---\n\n# Other thing\n' > "$T/other/docs/todo/2026-01-07.bug.other-thing.md"
  printf '"%s","otherrepo","2026-01-01","2026-01-01"\n' "$T/other" >> "$TODO_REGISTRY_DIR/repos.csv"
  bash "$WEB" >/dev/null
  k=$(curl -s "$U/" | sed -n "s/.*?repo=\([0-9]*\)'*\"*>*kanbanrepo.*/\1/p" | head -1); [ -n "$k" ] || k=0
  o=$((1 - k))
  run act "repo=$k" do=done item=2026-01-03.bug.busy-thing.md           # ends
  wait_run "$(run_id "$output")"
  ask_hook
  run act "repo=$k" do=plan "item=$ITEM"                                 # asks, the oldest of the two below
  id=$(run_id "$output"); wait_run "$id"
  echo 'sleep 30' > "$T/claude.hook"
  run act "repo=$o" do=start item=2026-01-07.bug.other-thing.md          # works, the newest
  run curl -s "$U/runs"
  [[ "$output" == *'1 working'*'1 needs your answer'* ]]
  [[ "$output" == *'run-chapter asking">Needs your answer <small>(1)</small>'*'cmd-plan state-asking'*'Backlog thing'*'run-chapter working">Working <small>(1)</small>'*'cmd-start state-working'*'Other thing'*'run-chapter ended">Ended <small>(1)</small>'*'cmd-done state-ended'*'Busy thing'* ]]
}

@test "edit saves through the helper, refuses a stale copy and keeps the text" {
  kanban_fixture
  bash "$WEB" >/dev/null
  f="$T/repo/docs/todo/$ITEM"
  run curl -s "$U/edit?repo=0&item=$ITEM"
  [[ "$output" == *'<textarea name="body"'*'# Backlog thing'*'Please do the &lt;backlog&gt; thing.'* ]]
  [[ "$output" != *'size: small'* ]]
  [[ "$output" != *'http-equiv="refresh"'* ]]
  hash=$(sed -n 's/.*name="hash" value="\([0-9a-f]*\)".*/\1/p' <<< "$output")
  [ "$hash" = "$(shasum "$f" | cut -d' ' -f1)" ]
  run act repo=0 do=edit "item=$ITEM" "hash=$hash" $'body=# Renamed <thing>\r\n\r\n## Request\r\nNew text with $(touch '"$T"$'/pwned) and "quotes".\r\n'
  [[ "$output" == "303 $U/?repo=0&msg=Saved"* ]]
  [ ! -e "$T/pwned" ]
  grep -qx 'title: Renamed <thing>' "$f"
  grep -qx 'size: small' "$f"
  grep -qxF 'New text with $(touch '"$T"'/pwned) and "quotes".' "$f"
  ! grep -q $'\r' "$f"
  grep -qF '[Renamed <thing>](2026-01-01.feature.backlog-thing.md)' "$T/repo/docs/todo/index.md"
  # the old hash is stale now: nothing is written and the form comes back with the text that was sent
  run act repo=0 do=edit "item=$ITEM" "hash=$hash" $'body=# Lost?\n\nmy long text'
  [[ "$output" == "200 " ]]
  grep -q 'changed on disk' "$T/act.out"
  grep -q 'my long text' "$T/act.out"
  grep -qx 'title: Renamed <thing>' "$f"
  run act repo=0 do=edit "item=$ITEM" "hash=$(shasum "$f" | cut -d' ' -f1)" 'body=no heading'
  [[ "$output" == "200 " ]]
  grep -q 'needs a .*# &lt;title&gt;.* heading' "$T/act.out"
}

@test "skip, someday, back to backlog, wait and resume go through the helper" {
  kanban_fixture
  bash "$WEB" >/dev/null
  d="$T/repo/docs/todo"
  run act repo=0 do=someday "item=$ITEM"
  [[ "$output" == "303 $U/?repo=0&msg=Parked"* ]]
  [ -f "$d/someday/$ITEM" ]
  run act repo=0 do=planned "item=$ITEM"
  [ -f "$d/$ITEM" ]
  run act repo=0 do=skip "item=$ITEM" 'reason='
  [[ "$output" == *"&err="* ]]
  [ -f "$d/$ITEM" ]
  run act repo=0 do=skip "item=$ITEM" 'reason=not <needed> any more'
  [[ "$output" == "303 $U/?repo=0&msg=Skipped"* ]]
  [ "$(tail -1 "$d/skipped/$ITEM")" = "not <needed> any more" ]
  grep -q '^| 1  |.*backlog-thing' "$d/skipped/index.md"
  run act repo=0 do=wait item=2026-01-03.bug.busy-thing.md 'reason=the "client"'
  grep -qx "waiting_on: \"the 'client'\"" "$d/busy/2026-01-03.bug.busy-thing.md"
  run act repo=0 do=resume-wait item=2026-01-03.bug.busy-thing.md
  ! grep -q '^waiting_on' "$d/busy/2026-01-03.bug.busy-thing.md"
  run act repo=0 do=someday item=2026-01-03.bug.busy-thing.md        # the helper's stage rules still hold
  [[ "$output" == *"&err="*"only%20planned%20or%20plan"* ]]
  [ ! -f "$T/claude.args" ]
}

@test "add, done and commit start their commands; /diff shows the working tree, escaped" {
  kanban_fixture
  ( cd "$T/repo" && git init -q && git config user.email t@example.com && git config user.name t && echo 'old <line>' > a.txt && git add a.txt && git commit -qm init && echo 'new <line>' > a.txt && echo x > untracked.txt )
  bash "$WEB" >/dev/null
  run curl -s "$U/diff?repo=0"
  [[ "$output" == *'<pre class="status">'*' M a.txt'*'?? untracked.txt'* ]]
  [[ "$output" == *'<span class="del">-old &lt;line&gt;</span>'*'<span class="add">+new &lt;line&gt;</span>'* ]]
  [[ "$output" == *'<span class="file">diff --git a/a.txt b/a.txt</span>'* ]]
  [[ "$output" == *'name="do" value="commit"'*'name="subject"'*'<option value="as-proposed">as proposed</option>'*'<option value="none">no bump</option>'* ]]
  [[ "$output" != *'http-equiv="refresh"'* ]]
  run act repo=0 do=commit 'subject=feat: add  x' bump=minor
  id=$(run_id "$output"); wait_run "$id"
  a=$(cat "$T/claude.args")
  [[ "$a" == *$'\n'"--"$'\n'"/fodo:commit feat: add x"$'\n'"--end--" ]]
  [[ "$a" == *'the user chose the bump level "minor"'* ]]
  [[ "$a" == *"--permission-mode"$'\n'"auto"* ]]
  rm "$T/claude.args"
  run act repo=0 do=add 'text=the login page is "slow"' quick=1 model=opus subagents=1
  id=$(run_id "$output"); wait_run "$id"
  a=$(cat "$T/claude.args")
  [[ "$a" == *$'\n'"--"$'\n''/fodo:add --quick the login page is "slow"'$'\n'"--end--" ]]
  [[ "$a" == *"--model"$'\n'"opus"* ]] && [[ "$a" != *"--disallowedTools"* ]]
  run act repo=0 do=add 'text='
  [[ "$output" == *"&err="* ]]
  rm "$T/claude.args"
  run act repo=0 do=done item=2026-01-03.bug.busy-thing.md
  id=$(run_id "$output"); wait_run "$id"
  [[ "$(cat "$T/claude.args")" == *$'\n'"--"$'\n'"/fodo:done 2026-01-03.bug.busy-thing.md"$'\n'"--end--" ]]
  # a repo without changes
  ( cd "$T/repo" && git add -A && git commit -qm all )
  run curl -s "$U/diff?repo=0"
  [[ "$output" == *'Nothing changed since the last commit.'* ]]
  [[ "$output" != *'name="do" value="commit"'* ]]
}

@test "config stores model, mode and subagents per command and rejects unknown values" {
  kanban_fixture
  bash "$WEB" >/dev/null
  run curl -s "$U/config"
  [[ "$output" == *'<code>/fodo:plan</code>'*'name="model_plan"'*'<option selected>fable</option>'*'name="mode_plan"'*'value="acceptEdits" selected'*'name="sub_plan" value="1" checked'* ]]
  [[ "$output" != *'bypassPermissions'* ]]
  run curl -s -o /dev/null -w '%{http_code}' -H "Origin: $U" -d "token=$(tok)" -d form_runs=1 \
    -d 'model_plan=opus&mode_plan=auto&model_start=gpt&mode_start=bypassPermissions&sub_start=1&sub_done=1' "$U/config"
  [ "$output" = 303 ]
  run php -r '$c = json_decode(file_get_contents($argv[1]), true)["runs"]; echo json_encode([$c["plan"], $c["start"], $c["done"]]);' "$TODO_REGISTRY_DIR/config.json"
  [ "$output" = '[{"model":"opus","mode":"auto","subagents":false},{"model":"opus","mode":"auto","subagents":true},{"model":"sonnet","mode":"auto","subagents":true}]' ]
  run curl -s "$U/?repo=0"
  [[ "$output" == *'name="do" value="plan"'*'<option selected>opus</option>'* ]]
  run act repo=0 do=plan "item=$ITEM"
  wait_run "$(run_id "$output")"
  [[ "$(cat "$T/claude.args")" == *"--model"$'\n'"opus"$'\n'"--permission-mode"$'\n'"auto"* ]]
  [[ "$(cat "$T/claude.args")" == *"--disallowedTools"$'\n'"Agent"* ]]
}

@test "docs no longer say the dashboard is read-only or runs one command" {
  root="$BATS_TEST_DIRNAME/.."
  ! grep -rn 'only command the dashboard runs' "$root/plugins/fodo/PRIVACY.md" "$root/plugins/fodo/README.md" "$root/plugins/fodo/dashboard/index.php"
  ! grep -n 'read-only kanban' "$root/plugins/fodo/README.md" "$root/plugins/fodo/dashboard/index.php"
  ! grep -n 'The dashboard only reads files' "$root/plugins/fodo/dashboard/faq.md"
}
