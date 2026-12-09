#!/bin/sh
# Stub `claude` for the bats tests; setup() copies it to $T/bin/claude with @T@ replaced by the test's temp dir
# (baked in, because the dashboard hands its children an allowlisted environment).
#   claude agents …   prints @T@/agents.json
#   claude -p …       appends its arguments to @T@/claude.args (one per line, each call ends with a line "--end--"),
#                     creates the session's transcript so it can be resumed, runs @T@/claude.hook when it exists
#                     (a test uses that to store questions or to sleep) and prints two stream-json lines
T='@T@'
if [ "$1" = agents ]; then cat "$T/agents.json"; exit 0; fi
sid=""; prev=""
for a in "$@"; do
  printf '%s\n' "$a" >> "$T/claude.args"
  case "$prev" in --session-id|--resume) sid="$a" ;; esac
  prev="$a"
done
echo "--end--" >> "$T/claude.args"
pwd > "$T/claude.cwd"
if [ -n "$sid" ] && [ -n "${CLAUDE_CONFIG_DIR:-}" ]; then
  mkdir -p "$CLAUDE_CONFIG_DIR/projects/stub"
  : >> "$CLAUDE_CONFIG_DIR/projects/stub/$sid.jsonl"
fi
echo '{"type":"system","subtype":"init","session_id":"'"$sid"'","model":"stub"}'
[ ! -f "$T/claude.hook" ] || . "$T/claude.hook"
echo '{"type":"assistant","message":{"content":[{"type":"text","text":"stub says <b>hi</b>"},{"type":"tool_use","name":"Bash","input":{"command":"echo 1","description":"Say one"}}]}}'
echo '{"type":"result","subtype":"success","is_error":false,"result":"stub done","duration_ms":1200,"total_cost_usd":0.01,"permission_denials":[]}'
exit "${STUB_EXIT:-0}"
