<?php
/**
 * fodo dashboard — overview of every repo registered by the fodo Claude Code plugin.
 * Served by /fodo:web (PHP built-in server on 127.0.0.1, see scripts/web.sh) or by Laravel Valet as fodo.test (/fodo:valet).
 * Styling: style.css (standalone, PipelinePro tokens, system fonts only); no CSS framework.
 * Reads ~/.claude/todo/repos.csv and each repo's docs/todo/{,plan,busy,done,skipped,someday}/20*.md as text;
 * docs/todo/decisions/20*.md (decision records, not items) are only counted.
 * Live Claude Code sessions (~/.claude/sessions/<pid>.json, process checked with signal 0) show as agent badges;
 * the overview reloads itself every minute (meta refresh, no JS network calls).
 * /config picks the header/body font (system fonts only) and the color scheme, stored in ~/.claude/todo/config.json.
 * /agents lists Claude Code sessions from `claude agents --json --all` (no shell, 5 s timeout) and, for the selected
 * session, peeks at the tail of its transcript (~/.claude/projects/<dir>/<id>.jsonl).
 *
 * The dashboard also changes things, always through POST /act: every item has buttons for its stage (plan, start, done,
 * edit, skip, someday, wait), a repo page can add an item, /diff shows the working tree and commits. Buttons that need
 * Claude start a detached headless session (scripts/agent.sh → `claude -p "/fodo:<cmd> …"`); /runs lists those sessions,
 * /run?id= shows one (its log from ~/.claude/todo/runs/<id>/out.jsonl, the open questions as a form, a message box),
 * /ask?repo=&item= answers an item's questions (scripts/questions.php, the item's <name>.json sidecar) without a run.
 * It executes exactly four programs, each as an argument array without a shell: the claude CLI, bash scripts/agent.sh,
 * bash scripts/fodo.sh (every item change; PHP never writes an item or index itself) and git (status and diff).
 * Guard: every request must be for this machine's host names (host_allowed: the defence against DNS rebinding), every POST
 * carries the secret token of ~/.claude/todo/token and is same-origin. Repos are addressed by registry index, items by
 * validated filename, runs by validated id; no request value is ever used as a path.
 * No dependencies; nothing from the registered repos is ever included or executed.
 */
declare(strict_types=1);

$home       = getenv('HOME') ?: (posix_getpwuid(posix_geteuid())['dir'] ?? '/Users/' . get_current_user());
$dataDir    = getenv('TODO_REGISTRY_DIR') ?: $home . '/.claude/todo';
$registry   = $dataDir . '/repos.csv';
$configFile = $dataDir . '/config.json';
$claudeDir  = getenv('CLAUDE_CONFIG_DIR') ?: $home . '/.claude';
$sessionDir = $claudeDir . '/sessions';
$claudeBin  = getenv('FODO_CLAUDE_BIN') ?: (stored_claude_bin($dataDir . '/claude-bin') ?: 'claude'); // Valet's PHP-FPM has no shell PATH
$version    = (string) (json_decode((string) @file_get_contents(dirname(__DIR__) . '/.claude-plugin/plugin.json'), true)['version'] ?? ''); // plugin version
$showAll    = isset($_GET['all']);
$tableView  = ($_GET['view'] ?? '') === 'table'; // repo detail page: tables instead of the kanban board
$repoView   = isset($_GET['repo']) && $_GET['repo'] !== '' ? (int) $_GET['repo'] : null;
$urlPath    = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$configView = rtrim($urlPath, '/') === '/config';
$agentsView = rtrim($urlPath, '/') === '/agents';
$faqView    = rtrim($urlPath, '/') === '/faq';
$runsView   = rtrim($urlPath, '/') === '/runs';  // every headless session started here
$runView    = rtrim($urlPath, '/') === '/run';   // one session: log, questions, message
$askView    = rtrim($urlPath, '/') === '/ask';   // an item's questions, without a run
$editView   = rtrim($urlPath, '/') === '/edit';  // an item's text
$diffView   = rtrim($urlPath, '/') === '/diff';  // a repo's working tree, commit
$actView    = rtrim($urlPath, '/') === '/act';   // POST only: every change
require_once dirname(__DIR__) . '/scripts/questions.php'; // q_*(): the question sidecars; reading only, writes go through fodo.sh

// before anything else: only this machine's host names are served (see host_allowed)
if (!host_allowed((string) ($_SERVER['HTTP_HOST'] ?? ''), $home)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('host not allowed');
}

/**
 * selectable fonts: key => [label, CSS font stack], grouped for the <select>. All are macOS fonts that every browser can use
 * (hidden system fonts like SF Pro Rounded, New York and SF Mono are Safari-only, so not listed); each stack falls back to a look-alike on Windows (Office/core fonts) and Linux (URW/Noto/DejaVu).
 */
const FONTS = [
    'Sans-serif' => [
        'system'    => ['System UI (SF Pro)', 'system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif'],
        'helvetica' => ['Helvetica Neue', '"Helvetica Neue", Helvetica, Arial, sans-serif'],
        'avenir'    => ['Avenir Next', '"Avenir Next", Avenir, system-ui, sans-serif'],
        'seravek'   => ['Seravek', 'Seravek, "Gill Sans", system-ui, sans-serif'],
        'gill'      => ['Gill Sans', '"Gill Sans", "Gill Sans MT", system-ui, sans-serif'],
        'futura'    => ['Futura', 'Futura, "Century Gothic", "URW Gothic", "Trebuchet MS", system-ui, sans-serif'],
        'optima'    => ['Optima', 'Optima, Candara, system-ui, sans-serif'],
        'verdana'   => ['Verdana', 'Verdana, Geneva, sans-serif'],
        'trebuchet' => ['Trebuchet MS', '"Trebuchet MS", system-ui, sans-serif'],
    ],
    'Serif' => [
        'charter'     => ['Charter', 'Charter, "Bitstream Charter", Georgia, serif'],
        'iowan'       => ['Iowan Old Style', '"Iowan Old Style", "Palatino Linotype", Georgia, serif'],
        'georgia'     => ['Georgia', 'Georgia, serif'],
        'palatino'    => ['Palatino', 'Palatino, "Palatino Linotype", "Book Antiqua", "URW Palladio L", P052, "TeX Gyre Pagella", Georgia, serif'],
        'baskerville' => ['Baskerville', 'Baskerville, "Baskerville Old Face", Georgia, serif'],
        'hoefler'     => ['Hoefler Text', '"Hoefler Text", Georgia, serif'],
        'athelas'     => ['Athelas', 'Athelas, Georgia, serif'],
        'didot'       => ['Didot', 'Didot, "Bodoni 72", Georgia, serif'],
    ],
    'Slab & typewriter' => [
        'rockwell'   => ['Rockwell', 'Rockwell, "Roboto Slab", Georgia, serif'],
        'clarendon'  => ['Superclarendon', 'Superclarendon, Rockwell, Georgia, serif'],
        'typewriter' => ['American Typewriter', '"American Typewriter", "Courier New", monospace'],
    ],
    'Monospace' => [
        'menlo'  => ['Menlo', 'Menlo, Monaco, monospace'],
    ],
];

/** color schemes: key => [label, theme-color]; the tokens live in style.css under [data-scheme="<key>"] */
const SCHEMES = [
    'light-colors' => ['Light Colors', '#4F46E5'],
    'light-mono'   => ['Light Monochrome', '#18181B'],
    'dark-colors'  => ['Dark Colors', '#18181B'],
    'dark-mono'    => ['Dark Monochrome', '#0F0F12'],
];

const CONFIG_DEFAULTS = ['scheme' => 'light-colors', 'font_head' => 'futura', 'font_body' => 'palatino'];


/** CSS font stack for a font key, or null for an unknown key */
function font_stack(string $key): ?string
{
    foreach (FONTS as $group) {
        if (isset($group[$key])) {
            return $group[$key][1];
        }
    }
    return null;
}

/** keep only known keys and values; anything else falls back to the default */
function clean_config(array $in): array
{
    $out = CONFIG_DEFAULTS;
    if (isset($in['scheme']) && is_string($in['scheme']) && isset(SCHEMES[$in['scheme']])) {
        $out['scheme'] = $in['scheme'];
    }
    foreach (['font_head', 'font_body'] as $k) {
        if (isset($in[$k]) && is_string($in[$k]) && font_stack($in[$k]) !== null) {
            $out[$k] = $in[$k];
        }
    }
    $out['runs'] = clean_runs($in); // model, permission mode and subagents per command the dashboard can start
    return $out;
}

function read_config(string $file): array
{
    $json = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
    return clean_config(is_array($json) ? $json : []);
}

/** @return list<array{path:string,name:string,registered:string,last_seen:string}> */
function read_registry(string $file): array
{
    if (!is_file($file)) {
        return [];
    }
    $rows = [];
    $h = fopen($file, 'r');
    if ($h === false) {
        return [];
    }
    $header = null;
    while (($row = fgetcsv($h, null, ',', '"', '')) !== false) {
        if ($row === [null] || $row === []) {
            continue;
        }
        if ($header === null) {
            $header = $row;
            continue;
        }
        $rows[] = [
            'path'       => (string) ($row[0] ?? ''),
            'name'       => (string) ($row[1] ?? ''),
            'registered' => (string) ($row[2] ?? ''),
            'last_seen'  => (string) ($row[3] ?? ''),
        ];
    }
    fclose($h);
    usort($rows, fn($a, $b) => strcmp($a['name'], $b['name']));
    return $rows;
}

/** Parse `key: value` lines between the first two `---` lines. YAML lists (files:) are ignored. */
function frontmatter(string $file): array
{
    $out = [];
    $fh = fopen($file, 'r');
    if ($fh === false) {
        return $out;
    }
    $inside = false;
    while (($line = fgets($fh)) !== false) {
        $line = rtrim($line, "\r\n");
        if ($line === '---') {
            if ($inside) {
                break;
            }
            $inside = true;
            continue;
        }
        if (!$inside || !preg_match('/^([A-Za-z_]+):\s*(.*)$/', $line, $m)) {
            continue;
        }
        $out[$m[1]] = trim($m[2], " \t\"'");
    }
    fclose($fh);
    return $out;
}

/** first paragraph of the item's "## Request" section, whitespace-collapsed, max 200 chars; '' when absent. Reads at most 60 lines. */
function request_peek(string $file): string
{
    $fh = fopen($file, 'r');
    if ($fh === false) {
        return '';
    }
    $in = false;
    $buf = [];
    $lines = 0;
    while (($line = fgets($fh)) !== false && ++$lines <= 60) {
        $line = trim($line);
        if (!$in) {
            $in = $line === '## Request';
            continue;
        }
        if (str_starts_with($line, '#') || ($line === '' && $buf !== [])) {
            break;
        }
        if ($line !== '') {
            $buf[] = $line;
        }
    }
    fclose($fh);
    return short((string) preg_replace('/\s+/', ' ', implode(' ', $buf)), 200);
}

/** markdown body of an item (max 200 KB) without its frontmatter and without the leading "# <title>" line */
function item_body(string $file): string
{
    $md = (string) @file_get_contents($file, false, null, 0, 204800);
    $md = str_replace("\r\n", "\n", $md);
    if (str_starts_with($md, "---\n") && ($end = strpos($md, "\n---\n", 3)) !== false) {
        $md = substr($md, $end + 5);
    }
    return (string) preg_replace('/^\s*# [^\n]*\n/', '', $md, 1);
}

/** inline markdown of one escaped-later line: `code`, **bold**, [text](http…) and [text](#anchor) */
function md_inline(string $s): string
{
    $parts = preg_split('/(`[^`]+`)/', $s, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$s];
    $h = '';
    foreach ($parts as $i => $part) {
        if ($i % 2 === 1) {
            $h .= '<code>' . e(substr($part, 1, -1)) . '</code>';
            continue;
        }
        $part = e($part);
        $part = (string) preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $part);
        // only http(s) and in-page #anchor targets become links; anything else (javascript:, file:) stays text
        $part = (string) preg_replace_callback('/\[([^\]]+)\]\(((?:[^()\s]|\([^()\s]*\))+)\)/', fn($m) => preg_match('#^(https?://|\#[a-z0-9-]+$)#i', html_entity_decode($m[2], ENT_QUOTES))
            ? '<a href="' . $m[2] . '" rel="noreferrer">' . $m[1] . '</a>'
            : $m[1], $part);
        $h .= $part;
    }
    return $h;
}

/** cells of one markdown table row: split on unescaped |, outer pipes dropped */
function md_cells(string $row): array
{
    $cells = preg_split('/(?<!\\\\)\|/', trim($row)) ?: [];
    if ($cells !== [] && trim($cells[0]) === '') {
        array_shift($cells);
    }
    if ($cells !== [] && trim(end($cells)) === '') {
        array_pop($cells);
    }
    return array_map(fn($c) => str_replace('\\|', '|', trim($c)), $cells);
}

/** a | table | block as <table> when its second row is a |---| separator, else as preformatted text */
function md_table(array $rows): string
{
    if (count($rows) < 2 || !preg_match('/^\|?\s*:?-+:?\s*(\|\s*:?-+:?\s*)*\|?$/', $rows[1])) {
        return '<pre>' . e(implode("\n", $rows)) . '</pre>';
    }
    $h = '<table class="md-table"><thead><tr>';
    foreach (md_cells($rows[0]) as $c) {
        $h .= '<th>' . md_inline($c) . '</th>';
    }
    $h .= '</tr></thead><tbody>';
    foreach (array_slice($rows, 2) as $row) {
        $h .= '<tr>';
        foreach (md_cells($row) as $c) {
            $h .= '<td>' . md_inline($c) . '</td>';
        }
        $h .= '</tr>';
    }
    return $h . '</tbody></table>';
}

/**
 * minimal markdown → HTML for item bodies and the FAQ: ## / ### headings, - / 1. lists (one level), - [x] checkboxes,
 * ``` fences as preformatted text, | tables | (with a |---| row), paragraphs. Everything is escaped; no raw HTML passes through.
 * $anchors gives headings a unique id (slug of their text) for in-page links; off for kanban panels, which repeat headings.
 */
function md_html(string $md, bool $anchors = false): string
{
    $h = '';
    $para = [];
    $list = null;   // 'ul' | 'ol' | null
    $fence = null;  // lines of an open ``` block
    $table = [];
    $slugs = [];
    $flush = function () use (&$h, &$para, &$list, &$table): void {
        if ($para !== []) {
            $h .= '<p>' . md_inline(implode(' ', $para)) . '</p>';
            $para = [];
        }
        if ($list !== null) {
            $h .= '</li></' . $list . '>';
            $list = null;
        }
        if ($table !== []) {
            $h .= md_table($table);
            $table = [];
        }
    };
    foreach (explode("\n", $md) as $line) {
        if ($fence !== null) {
            if (preg_match('/^\s*```/', $line)) {
                $h .= '<pre><code>' . e(implode("\n", $fence)) . '</code></pre>';
                $fence = null;
            } else {
                $fence[] = $line;
            }
            continue;
        }
        $t = trim($line);
        if (str_starts_with($t, '```')) {
            $flush();
            $fence = [];
        } elseif ($t === '') {
            $flush();
        } elseif (preg_match('/^(#{2,6})\s+(.*)$/', $t, $m)) {
            $flush();
            $tag = strlen($m[1]) === 2 ? 'h4' : 'h5';
            $id = '';
            if ($anchors) {
                $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($m[2])), '-') ?: 'section';
                $slugs[$slug] = ($slugs[$slug] ?? 0) + 1;
                $id = ' id="' . e($slugs[$slug] > 1 ? $slug . '-' . $slugs[$slug] : $slug) . '"';
            }
            $h .= '<' . $tag . $id . '>' . md_inline($m[2]) . '</' . $tag . '>';
        } elseif (str_starts_with($t, '|')) {
            if ($para !== [] || $list !== null) {
                $flush();
            }
            $table[] = $t;
        } elseif (preg_match('/^([-*]|\d+[.)])\s+(.*)$/', $t, $m)) {
            $type = ctype_digit($m[1][0]) ? 'ol' : 'ul';
            if ($para !== [] || $table !== [] || ($list !== null && $list !== $type)) {
                $flush();
            }
            $item = (string) preg_replace_callback('/^\[([ xX])\]\s+/', fn($c) => $c[1] === ' ' ? "\u{2610} " : "\u{2611} ", $m[2]);
            $h .= ($list === null ? '<' . $type . '><li>' : '</li><li>') . md_inline($item);
            $list = $type;
        } elseif ($list !== null && $line !== ltrim($line)) {
            $h .= ' ' . md_inline($t); // indented continuation of a list item
        } else {
            if ($list !== null || $table !== []) {
                $flush();
            }
            $para[] = $t;
        }
    }
    if ($fence !== null) {
        $h .= '<pre><code>' . e(implode("\n", $fence)) . '</code></pre>';
    }
    $flush();
    return $h;
}

/** @return list<array<string,string>> items of one stage dir, sorted by filename (= by date) */
function items(string $dir): array
{
    if (!is_dir($dir)) {
        return [];
    }
    $files = glob($dir . '/20*.md') ?: [];
    sort($files);
    $list = [];
    foreach ($files as $f) {
        $base = basename($f);
        $parts = explode('.', $base);
        $fm = frontmatter($f);
        $list[] = [
            'file'  => $f,
            'base'  => $base,
            'date'  => substr($base, 0, 10),
            'type'  => $parts[1] ?? '?',
            'size'  => $fm['size'] ?? '?',
            'title' => $fm['title'] ?? preg_replace('/^.*?\..*?\./', '', substr($base, 0, -3)),
            'confidence' => $fm['confidence'] ?? '',
            'plan_at' => $fm['plan_at'] ?? '',
            'busy_at' => $fm['busy_at'] ?? '',
            'done_at' => $fm['done_at'] ?? '',
            'skipped_at' => $fm['skipped_at'] ?? '',
            'someday_at' => $fm['someday_at'] ?? '',
            'waiting_on' => $fm['waiting_on'] ?? '',
            'waiting_since' => $fm['waiting_since'] ?? '',
            'asking' => $fm['asking'] ?? '', // questions in the open round of its <name>.json (fodo.sh ask)
        ];
    }
    return $list;
}

/** "3 days ago" style relative time */
function ago(int $ts, ?int $now = null): string
{
    $d = max(0, ($now ?? time()) - $ts);
    foreach ([[31536000, 'year'], [2592000, 'month'], [604800, 'week'], [86400, 'day'], [3600, 'hour'], [60, 'minute']] as [$sec, $unit]) {
        if ($d >= $sec) {
            $n = intdiv($d, $sec);
            return $n . ' ' . $unit . ($n === 1 ? '' : 's') . ' ago';
        }
    }
    return 'just now';
}

/** timestamp of the repo's last git activity (commit, checkout, …) read from .git/logs/HEAD; git itself is never run */
function git_last_activity(string $repo): ?int
{
    $git = $repo . '/.git';
    if (is_file($git) && preg_match('/^gitdir:\s*(.+)$/m', (string) file_get_contents($git), $m)) {
        $git = str_starts_with($m[1], '/') ? trim($m[1]) : $repo . '/' . trim($m[1]); // worktree / submodule
    }
    $log = $git . '/logs/HEAD';
    if (!is_file($log) || ($size = filesize($log)) === 0) {
        return null;
    }
    $fh = fopen($log, 'r');
    if ($fh === false) {
        return null;
    }
    fseek($fh, max(0, $size - 4096));
    $tail = (string) stream_get_contents($fh);
    fclose($fh);
    $lines = array_values(array_filter(explode("\n", $tail)));
    // reflog line: <old> <new> <name> <email> <unix-ts> <tz>\t<message>
    return preg_match('/> (\d{9,11}) [+-]\d{4}\t/', (string) end($lines), $m) ? (int) $m[1] : null;
}

/**
 * last activity of a busy item: the latest of the item file's mtime, its busy_at date and the repo's last git activity
 * @return array{ts:int,why:string}
 */
function last_activity(array $item, ?int $gitTs): array
{
    $cands = ['item file edited' => (int) filemtime($item['file'])];
    if ($item['busy_at'] !== '' && ($t = strtotime($item['busy_at'])) !== false) {
        $cands['started'] = $t;
    }
    if ($gitTs !== null) {
        $cands['last git activity in repo'] = $gitTs;
    }
    arsort($cands);
    $why = [];
    foreach ($cands as $label => $t) {
        $why[] = $label . ': ' . date('Y-m-d H:i', $t);
    }
    return ['ts' => reset($cands), 'why' => implode(' · ', $why)];
}

function e(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function short(string $title, int $max = 48): string
{
    $title = trim($title);
    if (mb_strlen($title) <= $max) {
        return $title;
    }
    return rtrim(mb_substr($title, 0, $max - 1)) . '…';
}

/** compact list of items: ID badge + shortened title, linking to the file */
/** "waiting on" note of a busy item marked with /fodo:wait, or '' */
function waiting_html(array $it): string
{
    if (($it['waiting_on'] ?? '') === '') {
        return '';
    }
    return ' <small class="waiting-on">⏸ waiting on: ' . e($it['waiting_on'])
        . ($it['waiting_since'] !== '' ? ' · since ' . e($it['waiting_since']) : '') . '</small>';
}

/** extra class for a waiting busy item ('' or ' item-waiting'; plain .waiting belongs to the agents page) */
function waiting_cls(array $it): string
{
    return ($it['waiting_on'] ?? '') !== '' ? ' item-waiting' : '';
}

function render_list(array $items, string $prefix, string $stage): string
{
    if ($items === []) {
        return '<p class="empty">none</p>';
    }
    $h = '<ul class="items">';
    $n = 0;
    foreach ($items as $it) {
        $n++;
        $w = $stage === 'busy' ? waiting_cls($it) : '';
        $h .= '<li class="' . e($stage) . $w . '"><mark class="stage-' . e($stage) . $w . '">' . e($prefix . $n) . '</mark> '
            . '<a href="file://' . e($it['file']) . '" title="' . e($it['title'] . ' — ' . $it['base']) . '">' . e(short($it['title'])) . '</a>'
            . ' <small class="type type-' . e($it['type']) . '">' . e($it['type']) . '</small>'
            . ($stage === 'busy' ? waiting_html($it) : '') . '</li>';
    }
    return $h . '</ul>';
}

/** full-width table of items for the repo detail page (full titles, size, dates) */
function render_table(array $items, string $prefix, string $stage): string
{
    if ($items === []) {
        return '<p class="empty">none</p>';
    }
    $extra = ['plan' => 'Confidence', 'busy' => 'Since', 'done' => 'Done', 'skipped' => 'Skipped', 'someday' => 'Parked'][$stage] ?? '';
    $h = '<table class="detail"><thead><tr><th class="c-id">ID</th><th class="c-date">Created</th><th class="c-type">Type</th><th class="c-size">Size</th>'
       . ($extra !== '' ? '<th class="c-extra">' . e($extra) . '</th>' : '')
       . '<th class="c-title">Title</th><th class="c-file">File</th></tr></thead><tbody>';
    $n = 0;
    foreach ($items as $it) {
        $n++;
        $val = match ($stage) {
            'plan'    => $it['confidence'] !== '' ? $it['confidence'] . '/10' : '?',
            'busy'    => $it['busy_at'],
            'done'    => $it['done_at'],
            'skipped' => $it['skipped_at'],
            'someday' => $it['someday_at'],
            default   => '',
        };
        $h .= '<tr class="' . e($stage) . '">'
            . '<td data-label="ID"><mark class="stage-' . e($stage) . '">' . e($prefix !== '' ? $prefix . $n : (string) $n) . '</mark></td>'
            . '<td data-label="Created">' . e($it['date']) . '</td>'
            . '<td data-label="Type"><small class="type type-' . e($it['type']) . '">' . e($it['type']) . '</small></td>'
            . '<td data-label="Size">' . e($it['size']) . '</td>'
            . ($extra !== '' ? '<td data-label="' . e($extra) . '">' . e($val) . '</td>' : '')
            . '<td data-label="Title"><a href="file://' . e($it['file']) . '">' . e($it['title']) . '</a>' . ($stage === 'busy' ? waiting_html($it) : '') . '</td>'
            . '<td data-label="File"><code>' . e($it['base']) . '</code></td></tr>';
    }
    return $h . '</tbody></table>';
}

/** side panel with one item's facts and rendered body; shown by CSS when its id is the URL fragment */
function render_item_detail(string $anchor, string $id, string $stage, array $it, array $facts, string $w, string $actions = ''): string
{
    try {
        $rounds = render_rounds(q_load($it['file']), true);
    } catch (QuestionError $e) {
        $rounds = '<p class="notice error">' . e($e->getMessage()) . '</p>';
    }
    $h = '<article class="card peek item-detail ' . e($stage) . $w . '" id="' . e($anchor) . '">'
       . '<div class="head"><h2><mark class="stage-' . e($stage) . $w . '">' . e($id) . '</mark>' . e($it['title']) . '</h2>'
       . '<a class="close" href="#" aria-label="Close">&times;</a>'
       . '<small>' . e($it['type']) . ' · ' . e($it['size']) . ($it['confidence'] !== '' ? ' · ' . e($it['confidence']) . '/10' : '') . '</small></div>'
       . '<div class="body"><dl class="peek-meta">';
    foreach ($facts as [$label, $html]) {
        $h .= '<dt>' . e($label) . '</dt><dd>' . $html . '</dd>';
    }
    return $h . '</dl>' . $actions . '<div class="md">' . md_html(item_body($it['file'])) . '</div>'
        . ($rounds !== '' ? '<div class="rounds"><h4>Questions</h4>' . $rounds . '</div>' : '') . '</div></article>';
}

/**
 * kanban board for the repo detail page: one column per stage in lifecycle order, compact cards linking to #<ID>;
 * the matching detail panel (facts, the action forms of its stage, rendered body, question rounds) opens beside the board.
 * Done/skipped show the 10 most recent. No drag and drop: items move through the buttons (POST /act).
 * @param array{idx:int,repo:string,config:array,working:?array} $ctx
 */
function render_kanban(array $data, array $stages, ?int $gitTs, string $tableUrl, array $ctx): string
{
    $dates = ['someday_at' => 'Parked', 'plan_at' => 'Planned', 'busy_at' => 'Started', 'done_at' => 'Done', 'skipped_at' => 'Skipped'];
    $h = '<div class="kanban">';
    $panels = '';
    foreach (['someday', 'planned', 'plan', 'busy', 'done', 'skipped'] as $stage) { // someday sits beside the backlog
        if (!isset($stages[$stage])) {
            continue;
        }
        $prefix = $stages[$stage]['prefix'];
        $all = $data[$stage];
        $list = [];
        foreach ($all as $i => $it) {
            $list[] = [$prefix . ($i + 1), $it]; // same positional IDs as render_table()
        }
        $hidden = 0;
        if ($stage === 'done' || $stage === 'skipped') {
            $hidden = max(0, count($list) - 10);
            $list = array_reverse(array_slice($list, -10));
        }
        $h .= '<section class="col ' . e($stage) . '"><h3 class="overline ' . e($stage) . '">' . e($stages[$stage]['label'])
            . ' <small>(' . count($all) . ')</small></h3>';
        if ($list === []) {
            $h .= '<p class="empty">none</p>';
        }
        foreach ($list as [$id, $it]) {
            // done and skipped IDs are bare numbers like the backlog's, so their anchors carry the stage
            $anchor = $prefix === '' && $stage !== 'planned' ? $stage . '-' . $id : $id;
            $w = $stage === 'busy' ? waiting_cls($it) : '';
            $facts = [['File', '<code>' . e($it['base']) . '</code>'], ['Created', e($it['date'])]];
            foreach ($dates as $key => $label) {
                if ($it[$key] !== '') {
                    $facts[] = [$label, e($it[$key])];
                }
            }
            if ($stage === 'busy') {
                $facts[] = ['Last activity', e(last_activity($it, $gitTs)['why'])];
                if ($w !== '') {
                    $facts[] = ['Waiting on', e($it['waiting_on'] . ($it['waiting_since'] !== '' ? ' since ' . $it['waiting_since'] : ''))];
                }
            }
            $panels .= render_item_detail($anchor, $id, $stage, $it, $facts, $w, item_actions($stage, $it, $ctx));
            $h .= '<article class="kcard ' . e($stage) . $w . '">'
                . '<div class="meta"><mark class="stage-' . e($stage) . $w . '">' . e($id) . '</mark>'
                . '<small class="type type-' . e($it['type']) . '">' . e($it['type']) . '</small>'
                . '<span class="size">' . e($it['size']) . '</span>'
                . ($it['confidence'] !== '' ? '<span class="conf">' . e($it['confidence']) . '/10</span>' : '')
                . '<time>' . e($it['date']) . '</time></div>'
                . '<a class="title" href="#' . e($anchor) . '">' . e($it['title']) . '</a>'
                . ($stage === 'busy' ? waiting_html($it) : '')
                . ($it['asking'] !== '' ? ' <small class="asking">needs your answer</small>' : '') . '</article>';
        }
        if ($hidden > 0) {
            $h .= '<p class="more"><a href="' . e($tableUrl) . '">+' . $hidden . ' older, see table view</a></p>';
        }
        $h .= '</section>';
    }
    return '<div class="board">' . $h . '</div><div class="item-details">' . $panels . '</div></div>';
}

/**
 * live Claude Code sessions: every ~/.claude/sessions/<pid>.json whose process still exists.
 * These files are Claude Code internals; anything unexpected is skipped, so a format change just hides the badges.
 * @return list<array{pid:int,cwd:string,name:string,status:string,updated:int}>
 */
function agent_sessions(string $dir): array
{
    if (!is_dir($dir) || !function_exists('posix_kill')) {
        return [];
    }
    $out = [];
    foreach (glob($dir . '/*.json') ?: [] as $f) {
        $j = json_decode((string) @file_get_contents($f), true);
        if (!is_array($j) || !is_int($j['pid'] ?? null) || !is_string($j['cwd'] ?? null)) {
            continue;
        }
        // signal 0 only checks that the process exists; EPERM (1) means it exists but belongs to someone else
        if (!posix_kill($j['pid'], 0) && posix_get_last_error() !== 1) {
            continue;
        }
        $out[] = [
            'pid'     => $j['pid'],
            'cwd'     => $j['cwd'],
            'name'    => is_string($j['name'] ?? null) ? $j['name'] : 'pid ' . $j['pid'],
            'status'  => ($j['status'] ?? '') === 'busy' ? 'working' : 'idle',
            'updated' => intdiv((int) ($j['statusUpdatedAt'] ?? $j['updatedAt'] ?? 0), 1000),
        ];
    }
    return $out;
}

/** agent badge for the sessions of one repo ('' when there are none): "working" if any session works, else "idle" */
function render_agents(array $sessions): string
{
    if ($sessions === []) {
        return '';
    }
    $working = array_filter($sessions, fn($s) => $s['status'] === 'working');
    $state = $working !== [] ? 'working' : 'idle';
    $tips = array_map(fn($s) => 'Claude Code "' . $s['name'] . '" ' . $s['status'] . ($s['updated'] > 0 ? ' since ' . ago($s['updated']) : '') . ' — ' . $s['cwd'], $sessions);
    $label = (count($sessions) > 1 ? count($sessions) . ' agents ' : 'agent ') . $state;
    return '<a href="/agents" class="agent ' . $state . '" title="' . e(implode("\n", $tips)) . '"><i></i>' . e($label) . '</a>';
}

/** agent view state groups, in display order */
const AGENT_GROUPS = ['input' => 'Needs input', 'working' => 'Working', 'idle' => 'Idle', 'completed' => 'Completed'];

/** state group of one `claude agents --json` entry; first match wins */
function agent_state(array $j): string
{
    $state  = is_string($j['state'] ?? null) ? $j['state'] : '';
    $status = is_string($j['status'] ?? null) ? $j['status'] : '';
    return match (true) {
        $state === 'blocked' || $status === 'waiting'              => 'input',
        $state === 'working' || $status === 'busy'                 => 'working',
        in_array($state, ['done', 'failed', 'stopped'], true)      => 'completed',
        default                                                    => 'idle',
    };
}

/**
 * the absolute path of the user's own Claude Code CLI that /fodo:valet stored, or '' when missing
 * Accepted only when it is an absolute path to an existing executable whose basename is `claude`
 * (or `claude.exe`): no other file is ever run as the claude CLI, and the dashboard never downloads code.
 */
function stored_claude_bin(string $file): string
{
    $bin = is_file($file) ? trim((string) @file_get_contents($file)) : '';
    if ($bin === '' || $bin[0] !== '/' || !is_executable($bin)) {
        return '';
    }
    return in_array(basename($bin), ['claude', 'claude.exe'], true) ? $bin : '';
}

/**
 * every Claude Code session, from `claude agents --json --all` (run without a shell, with a timeout)
 * $bin is the locally installed Claude Code CLI (FODO_CLAUDE_BIN, the path stored by /fodo:valet,
 * or `claude` on the PATH). Nothing is fetched from the network and no downloaded code is executed;
 * this command always has these fixed arguments.
 * @return array{sessions: list<array<string,mixed>>, error: ?string}
 */
function agents_cli(string $bin, int $timeout = 5): array
{
    $notFound = 'claude CLI not found (run /fodo:valet to store its path, put claude on the PATH of the dashboard server, or set FODO_CLAUDE_BIN).';
    // the child gets an allowlisted environment, not the server's: no API keys or tokens are forwarded
    $env = [];
    foreach (['HOME', 'PATH', 'TMPDIR', 'LANG', 'LC_ALL', 'CLAUDE_CONFIG_DIR'] as $k) {
        if (($v = getenv($k)) !== false) {
            $env[$k] = $v;
        }
    }
    $proc = @proc_open([$bin, 'agents', '--json', '--all'], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    if (!is_resource($proc)) {
        return ['sessions' => [], 'error' => $notFound];
    }
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);
    $out = $err = '';
    $deadline = microtime(true) + $timeout;
    while (true) {
        $out .= (string) stream_get_contents($pipes[1]);
        $err .= (string) stream_get_contents($pipes[2]);
        if (feof($pipes[1]) && feof($pipes[2])) {
            break;
        }
        if (microtime(true) > $deadline) {
            proc_terminate($proc);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($proc);
            return ['sessions' => [], 'error' => 'claude agents timed out after ' . $timeout . ' s.'];
        }
        usleep(20000);
    }
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($proc);
    if ($code === 127) {
        return ['sessions' => [], 'error' => $notFound];
    }
    if ($code !== 0) {
        $first = trim((string) strtok(trim($err), "\n"));
        return ['sessions' => [], 'error' => 'claude agents failed (exit ' . $code . ')' . ($first !== '' ? ': ' . $first : '.')];
    }
    $json = json_decode($out, true);
    if (!is_array($json) || !array_is_list($json)) {
        return ['sessions' => [], 'error' => 'claude agents returned unexpected output.'];
    }
    $sessions = [];
    foreach ($json as $j) {
        if (!is_array($j) || !is_string($j['cwd'] ?? null)) {
            continue;
        }
        $str = fn(string $k) => is_scalar($j[$k] ?? null) ? (string) $j[$k] : '';
        $name = $str('name') ?: ($str('id') ?: ($str('pid') !== '' ? 'pid ' . $str('pid') : basename($j['cwd'])));
        $sessions[] = [
            'sessionId'  => $str('sessionId'),
            'id'         => $str('id'),
            'name'       => $name,
            'cwd'        => $j['cwd'],
            'kind'       => $str('kind'),
            'state'      => $str('state'),
            'status'     => $str('status'),
            'waitingFor' => $str('waitingFor'),
            'started'    => intdiv((int) ($j['startedAt'] ?? 0), 1000),
            'group'      => agent_state($j),
            'sub'        => $str('state') ?: $str('status'),
        ];
    }
    usort($sessions, fn($a, $b) => $b['started'] <=> $a['started']);
    return ['sessions' => $sessions, 'error' => null];
}

/** the registered repo (block) that contains $cwd; the longest repo path wins */
function repo_for_cwd(array $blocks, string $cwd): ?array
{
    $cwd = realpath($cwd) ?: $cwd; // repo roots are realpaths (e.g. /var → /private/var on macOS)
    $best = null;
    foreach ($blocks as $b) {
        $root = dirname($b['todo'], 2);
        if (($cwd === $root || str_starts_with($cwd, $root . '/')) && ($best === null || strlen($root) > strlen(dirname($best['todo'], 2)))) {
            $best = $b;
        }
    }
    return $best;
}

/**
 * the busy item a repo is working on: docs/todo/.current if it is still busy, else the only busy item
 * @return ?array{id:string,title:string,file:string}
 */
function current_busy(array $block): ?array
{
    $busy = $block['data']['busy'];
    $cur = trim((string) @file_get_contents($block['todo'] . '/.current'));
    foreach ($busy as $n => $it) {
        if ($cur !== '' && $it['base'] === $cur) {
            return ['id' => 'B' . ($n + 1), 'title' => $it['title'], 'file' => $it['file']];
        }
    }
    return count($busy) === 1 ? ['id' => 'B1', 'title' => $busy[0]['title'], 'file' => $busy[0]['file']] : null;
}

/** cut long transcript text for display */
function clip(string $s, int $max = 2000): string
{
    $s = trim($s);
    return mb_strlen($s) > $max ? rtrim(mb_substr($s, 0, $max - 1)) . '…' : $s;
}

/**
 * transcript file of a session and the whole lines of its last 512 KB
 * @return array{file:?string,lines:list<string>}
 */
function transcript_tail(string $projectsDir, string $sessionId): array
{
    $file = (glob($projectsDir . '/*/' . $sessionId . '.jsonl') ?: [])[0] ?? null;
    if ($file === null || ($fh = @fopen($file, 'r')) === false) {
        return ['file' => null, 'lines' => []];
    }
    $size = (int) filesize($file);
    fseek($fh, max(0, $size - 524288));
    $tail = (string) stream_get_contents($fh);
    fclose($fh);
    $lines = explode("\n", $tail);
    if ($size > 524288) {
        array_shift($lines); // partial first line
    }
    return ['file' => $file, 'lines' => $lines];
}

/** last prompt of a session (only the last-prompt lines are decoded, so this is cheap enough per row), or null */
function last_prompt(string $projectsDir, string $sessionId): ?string
{
    $lines = transcript_tail($projectsDir, $sessionId)['lines'];
    for ($i = count($lines) - 1; $i >= 0; $i--) {
        if (!str_contains($lines[$i], '"last-prompt"')) {
            continue;
        }
        $j = json_decode($lines[$i], true);
        if (is_array($j) && ($j['type'] ?? null) === 'last-prompt' && is_string($j['lastPrompt'] ?? null)) {
            return $j['lastPrompt'];
        }
    }
    return null;
}

/**
 * AI title, last prompt and last assistant text reply of a session, from the last 512 KB of its transcript
 * @return array{title:?string,prompt:?string,reply:?string,file:?string}
 */
function transcript_peek(string $projectsDir, string $sessionId): array
{
    ['file' => $file, 'lines' => $lines] = transcript_tail($projectsDir, $sessionId);
    $peek = ['title' => null, 'prompt' => null, 'reply' => null, 'file' => $file];
    foreach ($lines as $line) {
        $j = json_decode($line, true);
        if (!is_array($j)) {
            continue;
        }
        $type = $j['type'] ?? null;
        if ($type === 'ai-title' && is_string($j['aiTitle'] ?? null)) {
            $peek['title'] = clip($j['aiTitle'], 200);
        } elseif ($type === 'last-prompt' && is_string($j['lastPrompt'] ?? null)) {
            $peek['prompt'] = clip($j['lastPrompt']);
        } elseif ($type === 'assistant' && is_array($j['message']['content'] ?? null)) {
            $text = [];
            foreach ($j['message']['content'] as $c) {
                if (is_array($c) && ($c['type'] ?? null) === 'text' && is_string($c['text'] ?? null)) {
                    $text[] = $c['text'];
                }
            }
            if ($text !== [] && trim(implode('', $text)) !== '') {
                $peek['reply'] = clip(implode("\n\n", $text));
            }
        }
    }
    return $peek;
}

/** one session row on /agents */
function render_agent_row(array $s, ?array $block, ?array $busy, bool $selected, string $by, ?string $prompt = null): string
{
    // the fodo logo marks sessions whose last prompt was a /fodo:* command
    $mark = $prompt !== null && str_starts_with(ltrim($prompt), '/fodo:')
          ? ' <img class="fodo-mark" src="icon.svg" alt="fodo" title="' . e(short(ltrim($prompt), 80)) . '" width="16" height="16">'
          : '';
    $h = '<li class="agent-row state-' . e($s['group']) . ' sub-' . e($s['sub']) . ($selected ? ' selected' : '') . '">'
       . '<i class="dot" title="' . e($s['sub'] !== '' ? $s['sub'] : $s['group']) . '"></i>'
       . ($s['sessionId'] !== ''
           ? '<a class="name" href="/agents?s=' . e($s['sessionId']) . $by . '">' . e($s['name']) . $mark . '</a>'
           : '<span class="name">' . e($s['name']) . '</span>');
    if ($block !== null) {
        $h .= '<a class="repo" href="./?repo=' . $block['idx'] . '" title="' . e($s['cwd']) . '">'
            . ($block['icon'] !== null ? '<img class="favicon" src="' . e($block['icon']) . '" alt="" width="16" height="16">' : '')
            . e($block['repo']['name']) . '</a>';
    } else {
        $h .= '<span class="repo other" title="' . e($s['cwd']) . '">' . e(basename($s['cwd'])) . '</span>';
    }
    if ($busy !== null) {
        $h .= '<span class="item"><mark class="stage-busy">' . e($busy['id']) . '</mark> <a href="file://' . e($busy['file']) . '">' . e(short($busy['title'], 60)) . '</a></span>';
    }
    if ($s['waitingFor'] !== '') {
        $h .= '<span class="waiting">' . e(short($s['waitingFor'], 80)) . '</span>';
    }
    if ($s['kind'] !== '') {
        $h .= '<small class="kind">' . e($s['kind']) . '</small>';
    }
    if ($s['started'] > 0) {
        $h .= '<time datetime="' . e(date('c', $s['started'])) . '" title="started ' . e(date('Y-m-d H:i', $s['started'])) . '">' . e(ago($s['started'])) . '</time>';
    }
    return $h . '</li>';
}

/** one repo card for the overview grid */
function render_card(array $b, bool $showAll): string
{
    $r = $b['repo'];
    $h = '<article class="card repo"><div class="head">'
       . '<h2 title="' . e($r['path']) . '"><a href="./?repo=' . $b['idx'] . ($showAll ? '&amp;all=1' : '') . '">'
       . ($b['icon'] !== null ? '<img class="favicon" src="' . e($b['icon']) . '" alt="" width="20" height="20">' : '')
       . e($r['name']) . '</a>'
       . ($b['ptype'] !== null ? ' ' . render_ptype($b['ptype'], 16) : '')
       . ' <span class="agent-slot" data-idx="' . $b['idx'] . '">' . render_agents($b['agents']) . '</span>'
       . (($w = run_working(dirname($b['todo'], 2))) !== null ? ' ' . run_badge($w) : '')
       . '</h2><small title="' . e($r['path']) . '">' . e($r['path']) . '</small></div><div class="body">';
    foreach (['busy' => ['B', 'Busy'], 'plan' => ['P', 'Plan']] as $stage => [$prefix, $label]) {
        if ($b['data'][$stage] !== []) {
            $h .= '<h3 class="overline ' . $stage . '">' . $label . ' <small>(' . count($b['data'][$stage]) . ')</small></h3>'
                . render_list($b['data'][$stage], $prefix, $stage);
        }
    }
    $h .= '<div class="totals"><span><strong>' . count($b['data']['planned']) . '</strong> in backlog</span>';
    if ($b['decisions'] > 0) {
        $h .= '<span title="docs/todo/decisions/"><strong>' . $b['decisions'] . '</strong> decision' . ($b['decisions'] === 1 ? '' : 's') . '</span>';
    }
    if ($showAll) {
        $h .= '<span><strong>' . count($b['data']['someday']) . '</strong> someday</span>'
            . '<span><strong>' . count($b['data']['done']) . '</strong> done</span>'
            . '<span><strong>' . count($b['data']['skipped']) . '</strong> skipped</span>';
    }
    return $h . '</div></div></article>';
}

/** first favicon-like file found in the repo (common web-app locations), or null */
function find_favicon(string $repo): ?string
{
    $candidates = [
        'public/favicon.ico', 'public/favicon.svg', 'public/favicon.png',
        'public/apple-touch-icon.png', 'public/images/favicon.ico', 'public/img/favicon.ico',
        'favicon.ico', 'favicon.svg', 'favicon.png',
        'static/favicon.ico', 'assets/favicon.ico', 'src/favicon.ico', 'docs/favicon.ico',
        'resources/favicon.ico', 'web/favicon.ico', 'www/favicon.ico', 'dist/favicon.ico',
    ];
    foreach ($candidates as $c) {
        $f = $repo . '/' . $c;
        if (is_file($f) && filesize($f) > 0) {
            return $f;
        }
    }
    return null;
}

/** project types by priority (most specific first): type => [label, root-relative marker files] */
const PROJECT_TYPES = [
    'claude'  => ['Claude marketplace', ['.claude-plugin/marketplace.json']],
    'laravel' => ['Laravel', ['artisan']],
    'flutter' => ['Flutter', ['pubspec.yaml', 'app/pubspec.yaml']],
    'ios'     => ['iOS', ['*.xcodeproj', '*.xcworkspace', 'ios/*.xcodeproj', 'ios/*.xcworkspace']],
    'android' => ['Android', ['AndroidManifest.xml', 'app/src/main/AndroidManifest.xml', 'android/app/src/main/AndroidManifest.xml']],
    'php'     => ['PHP', ['composer.json']],
    'node'    => ['Node', ['package.json']],
    'python'  => ['Python', ['pyproject.toml', 'requirements.txt', 'setup.py', 'Pipfile']],
    'java'    => ['Java', ['pom.xml', 'build.gradle', 'build.gradle.kts']],
    'go'      => ['Go', ['go.mod']],
    'rust'    => ['Rust', ['Cargo.toml']],
    'ruby'    => ['Ruby', ['Gemfile']],
    'bash'    => ['Bash', ['*.sh', 'bin/*.sh']],
];

/** the most specific project type of a repo (marker files in its root, a few known subfolders for Claude/Flutter/iOS/Android/Bash), or null */
function project_type(string $repo): ?array
{
    foreach (PROJECT_TYPES as $type => [$label, $markers]) {
        foreach ($markers as $m) {
            $found = str_contains($m, '*') ? (glob($repo . '/' . $m) ?: []) : (is_file($repo . '/' . $m) ? [$m] : []);
            if ($found !== []) {
                return ['type' => $type, 'label' => $label, 'marker' => str_contains($m, '*') ? $m : $found[0]];
            }
        }
    }
    return null;
}

/** the project type icon (icons/<type>.svg), or '' when the type is unknown */
function render_ptype(?array $t, int $size): string
{
    if ($t === null) {
        return '';
    }
    return '<img class="ptype" src="icons/' . $t['type'] . '.svg" alt="' . e($t['label']) . '" title="' . e($t['label'] . ' project (' . $t['marker'] . ' found)')
         . '" width="' . $size . '" height="' . $size . '">';
}

// ---------------------------------------------------------------- actions: guard, commands, runs, questions

/** commands the dashboard can start as a headless Claude Code session (scripts/agent.sh), with model, mode, subagents defaults */
const RUN_DEFAULTS = [
    'add'    => ['sonnet', 'acceptEdits', false],
    'plan'   => ['fable',  'acceptEdits', true],
    'start'  => ['opus',   'auto',        true],
    'done'   => ['sonnet', 'auto',        false],
    'commit' => ['sonnet', 'auto',        false],
];
const MODELS = ['fable', 'opus', 'sonnet', 'haiku'];
/** permission modes offered for headless sessions; bypassPermissions is never offered from a browser page */
const MODES = ['acceptEdits' => 'acceptEdits (file edits and the fodo helper; other commands are refused)', 'auto' => 'auto (Claude Code decides per command)'];
const BUMPS = ['as-proposed' => 'as proposed', 'patch' => 'patch', 'minor' => 'minor', 'major' => 'major', 'none' => 'no bump'];
const ITEM_RE = '/^20\d\d-\d\d-\d\d\.(bug|change|feature)\.[a-z0-9-]+\.md$/';
const RUN_RE  = '/^\d{14}-[0-9a-f]{4}$/';
const RUN_STATES = ['working' => 'Working', 'asking' => 'Needs your answer', 'failed' => 'Failed', 'stopped' => 'Stopped', 'ended' => 'Ended'];

/**
 * per-command run settings from config.json ("runs": {plan: {model, mode, subagents}}) or, with form_runs set, from the
 * flat /config form fields (model_plan, mode_plan, sub_plan); unknown values fall back to the default
 */
function clean_runs(array $in): array
{
    $out = [];
    foreach (RUN_DEFAULTS as $cmd => [$model, $mode, $sub]) {
        $r = is_array($in['runs'][$cmd] ?? null) ? $in['runs'][$cmd] : [];
        if (isset($in['form_runs'])) {
            $r = ['model' => $in['model_' . $cmd] ?? null, 'mode' => $in['mode_' . $cmd] ?? null, 'subagents' => isset($in['sub_' . $cmd])];
        }
        $out[$cmd] = [
            'model'     => in_array($r['model'] ?? null, MODELS, true) ? $r['model'] : $model,
            'mode'      => is_string($r['mode'] ?? null) && isset(MODES[$r['mode']]) ? $r['mode'] : $mode,
            'subagents' => is_bool($r['subagents'] ?? null) ? $r['subagents'] : $sub,
        ];
    }
    return $out;
}

/**
 * true when the Host header is this machine: 127.0.0.1, localhost, [::1] (any port) or fodo.<valet tld>.
 * Checked on every request: it is the defence against DNS rebinding (a rebound page is same-origin and could read the token).
 */
function host_allowed(string $host, string $home): bool
{
    $host = strtolower(trim($host));
    $name = (string) preg_replace('/:\d+$/', '', $host);
    if (in_array($name, ['127.0.0.1', 'localhost', '[::1]'], true)) {
        return true;
    }
    $tld = 'test';
    foreach (array_filter([getenv('FODO_VALET_HOME') ?: null, $home . '/.config/valet', $home . '/.valet']) as $dir) {
        if (is_file($dir . '/config.json')) {
            $cfg = json_decode((string) @file_get_contents($dir . '/config.json'), true);
            if (is_array($cfg) && is_string($cfg['tld'] ?? null) && preg_match('/^[a-z0-9-]+$/', $cfg['tld'])) {
                $tld = $cfg['tld'];
            }
            break;
        }
    }
    return $name === 'fodo.' . $tld;
}

/** the secret every POST must carry: ~/.claude/todo/token, 32 hex chars, created 0600 on first use */
function csrf_token(): string
{
    global $dataDir;
    static $token = null;
    if ($token !== null) {
        return $token;
    }
    $file = $dataDir . '/token';
    $token = is_file($file) ? trim((string) @file_get_contents($file)) : '';
    if (!preg_match('/^[0-9a-f]{32}$/', $token)) {
        $token = bin2hex(random_bytes(16));
        if (is_dir($dataDir) || @mkdir($dataDir, 0755, true)) {
            @file_put_contents($file, $token . "\n", LOCK_EX);
            @chmod($file, 0600);
        }
    }
    return $token;
}

function token_field(): string
{
    return '<input type="hidden" name="token" value="' . e(csrf_token()) . '">';
}

/** every POST: the token and a same-origin Origin/Referer (when the browser sends one), else 403 */
function post_guard(): void
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? '';
    if ($origin !== '' && parse_url($origin, PHP_URL_HOST) !== parse_url('//' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST)) {
        http_response_code(403);
        exit('cross-origin request refused');
    }
    if (!is_string($_POST['token'] ?? null) || !hash_equals(csrf_token(), $_POST['token'])) {
        http_response_code(403);
        exit('missing or wrong token; reload the page and try again');
    }
}

/** PATH for the programs the dashboard runs: the server's, then the one stored by web.sh/valet.sh (PHP-FPM has none), then the usual folders */
function tool_path(): string
{
    global $dataDir;
    $stored = is_file($dataDir . '/path') ? trim((string) @file_get_contents($dataDir . '/path')) : '';
    return implode(':', array_filter([getenv('PATH') ?: '', $stored, '/opt/homebrew/bin:/usr/local/bin:/usr/bin:/bin:/usr/sbin:/sbin']));
}

/** absolute path of a program on tool_path(), or null */
function find_bin(string $name): ?string
{
    foreach (array_unique(explode(':', tool_path())) as $dir) {
        if ($dir !== '' && $dir[0] === '/' && is_file($dir . '/' . $name) && is_executable($dir . '/' . $name)) {
            return $dir . '/' . $name;
        }
    }
    return null;
}

/**
 * run one program without a shell (argument array), with an allowlisted environment, optional stdin and a timeout.
 * The dashboard only ever runs: the claude CLI (agents_cli), bash scripts/agent.sh, bash scripts/fodo.sh and git.
 * @param list<string> $cmd
 * @return array{code:int,out:string,err:string}
 */
function run_cmd(array $cmd, ?string $stdin = null, ?string $cwd = null, int $timeout = 20): array
{
    $env = ['PATH' => tool_path()];
    foreach (['HOME', 'USER', 'TMPDIR', 'LANG', 'LC_ALL', 'CLAUDE_CONFIG_DIR', 'TODO_REGISTRY_DIR', 'FODO_CLAUDE_BIN'] as $k) {
        if (($v = getenv($k)) !== false) {
            $env[$k] = $v;
        }
    }
    // stdin comes from a temp file, so a long text can never block on a full pipe
    $in = tmpfile();
    if ($in === false) {
        return ['code' => 127, 'out' => '', 'err' => 'could not create a temp file'];
    }
    fwrite($in, (string) $stdin);
    rewind($in);
    $proc = @proc_open($cmd, [0 => $in, 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd, $env);
    if (!is_resource($proc)) {
        fclose($in);
        return ['code' => 127, 'out' => '', 'err' => 'could not run ' . basename($cmd[0])];
    }
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);
    $out = $err = '';
    $deadline = microtime(true) + $timeout;
    $code = -1;
    while (true) {
        $out .= (string) stream_get_contents($pipes[1]);
        $err .= (string) stream_get_contents($pipes[2]);
        $st = proc_get_status($proc);
        if (!$st['running']) {
            $code = $st['exitcode'];
            $out .= (string) stream_get_contents($pipes[1]);
            $err .= (string) stream_get_contents($pipes[2]);
            break;
        }
        if (microtime(true) > $deadline) {
            proc_terminate($proc);
            $err .= ($err !== '' ? "\n" : '') . basename($cmd[0]) . ' timed out after ' . $timeout . ' s';
            $code = 124;
            break;
        }
        usleep(20000);
    }
    fclose($pipes[1]);
    fclose($pipes[2]);
    fclose($in);
    proc_close($proc);
    return ['code' => $code, 'out' => $out, 'err' => trim($err)];
}

/** bash scripts/<script> <args>: fodo.sh (item changes, always from the repo root) and agent.sh (headless sessions) */
function script(string $script, array $args, ?string $stdin = null, ?string $cwd = null, int $timeout = 20): array
{
    $bash = find_bin('bash');
    if ($bash === null) {
        return ['code' => 127, 'out' => '', 'err' => 'bash not found'];
    }
    return run_cmd(array_merge([$bash, dirname(__DIR__) . '/scripts/' . $script], $args), $stdin, $cwd, $timeout);
}

/** the registered repo with this registry index, or null */
function find_block(array $blocks, string $idx): ?array
{
    if (!ctype_digit($idx)) {
        return null;
    }
    foreach ($blocks as $b) {
        if ($b['idx'] === (int) $idx) {
            return $b;
        }
    }
    return null;
}

/**
 * an item of a repo by its filename (never a path): validated against ITEM_RE and looked up in the stage folders
 * @return ?array{base:string,file:string,stage:string}
 */
function find_item(string $todo, string $base): ?array
{
    if (!preg_match(ITEM_RE, $base)) {
        return null;
    }
    foreach (['planned' => '', 'plan' => 'plan/', 'busy' => 'busy/', 'someday' => 'someday/', 'done' => 'done/', 'skipped' => 'skipped/'] as $stage => $dir) {
        if (is_file($todo . '/' . $dir . $base)) {
            return ['base' => $base, 'file' => $todo . '/' . $dir . $base, 'stage' => $stage];
        }
    }
    return null;
}

/** key=value lines of a run's meta file */
function run_meta(string $dir): array
{
    $meta = [];
    foreach (@file($dir . '/meta', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        if (($p = strpos($line, '=')) !== false) {
            $meta[substr($line, 0, $p)] = substr($line, $p + 1);
        }
    }
    return $meta;
}

/**
 * every headless run on this machine, newest first; states come from `agent.sh list` (one call), the rest from the run folders
 * @return list<array<string,mixed>>
 */
function runs_all(): array
{
    global $dataDir;
    static $runs = null;
    if ($runs !== null) {
        return $runs;
    }
    $runs = [];
    if (!is_dir($dataDir . '/runs')) {
        return $runs;
    }
    $res = script('agent.sh', ['list']);
    foreach (explode("\n", $res['out']) as $line) {
        $f = explode("\t", $line);
        if (count($f) < 5 || !preg_match(RUN_RE, $f[0]) || !isset(RUN_STATES[$f[1]])) {
            continue;
        }
        $dir = $dataDir . '/runs/' . $f[0];
        $meta = run_meta($dir);
        $runs[] = [
            'id' => $f[0], 'state' => $f[1], 'cmd' => $f[2], 'item' => $f[3], 'repo' => $f[4], 'dir' => $dir,
            'model' => $meta['model'] ?? '', 'mode' => $meta['mode'] ?? '', 'subagents' => ($meta['subagents'] ?? '') === 'yes',
            'started' => (int) ($meta['started'] ?? 0), 'active' => (int) (@filemtime($dir . '/out.jsonl') ?: ($meta['started'] ?? 0)),
        ];
    }
    return $runs;
}

function run_get(string $id): ?array
{
    if (!preg_match(RUN_RE, $id)) {
        return null;
    }
    foreach (runs_all() as $r) {
        if ($r['id'] === $id) {
            return $r;
        }
    }
    return null;
}

/** the newest run of an item (runs_all() is newest first), or null */
function run_for_item(string $repo, string $base): ?array
{
    foreach (runs_all() as $r) {
        if ($r['repo'] === $repo && $r['item'] === $base) {
            return $r;
        }
    }
    return null;
}

/** the working run of a repo, or null (agent.sh allows one per repo) */
function run_working(string $repo): ?array
{
    foreach (runs_all() as $r) {
        if ($r['repo'] === $repo && $r['state'] === 'working') {
            return $r;
        }
    }
    return null;
}

function run_badge(array $run): string
{
    return '<a class="run-state state-' . e($run['state']) . '" href="/run?id=' . e($run['id']) . '"><i class="dot"></i>' . e(strtolower(RUN_STATES[$run['state']])) . '</a>';
}

/**
 * start a headless session; returns its run id, or null with $error set
 * @param array{model?:string,subagents?:bool,bump?:string} $opt
 */
function start_run(string $repo, string $cmd, string $item, array $config, array $opt, ?string $stdin, ?string &$error): ?string
{
    $r = $config['runs'][$cmd];
    $args = ['start', $repo, $cmd];
    if ($item !== '') {
        $args[] = $item;
    }
    array_push($args, '--model', in_array($opt['model'] ?? null, MODELS, true) ? $opt['model'] : $r['model'], '--mode', $r['mode']);
    if (!($opt['subagents'] ?? $r['subagents'])) {
        $args[] = '--no-subagents';
    }
    if (isset($opt['bump']) && isset(BUMPS[$opt['bump']])) {
        array_push($args, '--bump', $opt['bump']);
    }
    $res = script('agent.sh', $args, $stdin);
    $id = trim($res['out']);
    if ($res['code'] !== 0 || !preg_match(RUN_RE, $id)) {
        $error = $res['err'] !== '' ? $res['err'] : 'the session did not start';
        return null;
    }
    return $id;
}

/** model select and subagents checkbox of a Claude button, prefilled from /config */
function run_options(string $cmd, array $config): string
{
    $r = $config['runs'][$cmd];
    $h = '<label class="opt">model <select name="model">';
    foreach (MODELS as $m) {
        $h .= '<option' . ($m === $r['model'] ? ' selected' : '') . '>' . $m . '</option>';
    }
    return $h . '</select></label><label class="opt"><input type="checkbox" name="subagents" value="1"' . ($r['subagents'] ? ' checked' : '') . '> subagents</label>';
}

/** one POST form to /act: hidden token, repo, action and item, the extra fields, one button */
function act_form(string $do, string $label, int $idx, string $item = '', string $extra = '', string $btn = 'btn small'): string
{
    return '<form method="post" action="/act" class="act act-' . e($do) . '">' . token_field()
        . '<input type="hidden" name="repo" value="' . $idx . '"><input type="hidden" name="do" value="' . e($do) . '">'
        . ($item !== '' ? '<input type="hidden" name="item" value="' . e($item) . '">' : '')
        . $extra . '<button type="submit" class="' . e($btn) . '">' . e($label) . '</button></form>';
}

/**
 * the action forms of one item for its stage (kanban detail panel)
 * @param array{idx:int,repo:string,config:array,working:?array} $ctx
 */
function item_actions(string $stage, array $it, array $ctx): string
{
    $idx = $ctx['idx'];
    $base = $it['base'];
    if (!preg_match(ITEM_RE, $base)) {
        return ''; // an item file fodo did not name; the dashboard only acts on its own filenames
    }
    $q = 'repo=' . $idx . '&amp;item=' . e($base);
    $run = run_for_item($ctx['repo'], $base);
    $h = '<div class="item-actions">';
    $claude = '';
    if ($it['asking'] !== '') {
        $claude = '<p class="needs-answer"><a class="btn small" href="' . ($run !== null ? '/run?id=' . e($run['id']) : '/ask?' . $q) . '">Needs your answer</a> '
                . '<small>' . e($it['asking']) . ' question' . ($it['asking'] === '1' ? '' : 's') . ' asked; plan, start and done are off until they are sent</small></p>';
    } elseif ($ctx['working'] !== null) {
        $claude = '<p class="needs-answer"><small>A session is working in this repo: </small>' . run_badge($ctx['working']) . '</p>';
    } else {
        foreach (match ($stage) {
            'planned' => ['plan' => 'Plan', 'start' => 'Start'],
            // planning that stopped half-way (questions answered, the session gone) can be picked up again
            'plan'    => (str_contains(item_body($it['file']), "\n## PRP") ? [] : ['plan' => 'Continue planning']) + ['start' => 'Start'],
            'busy'    => ['done' => 'Done'],
            default   => [],
        } as $cmd => $label) {
            $claude .= act_form($cmd, $label, $idx, $base, run_options($cmd, $ctx['config']));
        }
    }
    $h .= $claude;
    $small = '';
    $reason = fn(string $ph) => '<input type="text" name="reason" required placeholder="' . e($ph) . '">';
    if ($stage === 'busy') {
        $small .= ($it['waiting_on'] ?? '') !== ''
            ? act_form('resume-wait', 'Resume (no longer waiting)', $idx, $base, '', 'btn-link')
            : act_form('wait', 'Wait', $idx, $base, $reason('waiting for…'), 'btn-link');
    }
    if ($stage === 'planned' || $stage === 'plan') {
        $small .= act_form('someday', 'Someday', $idx, $base, '', 'btn-link');
    }
    if ($stage === 'plan' || $stage === 'someday') {
        $small .= act_form('planned', 'Back to backlog', $idx, $base, '', 'btn-link');
    }
    if (in_array($stage, ['planned', 'plan', 'busy'], true)) {
        $small .= act_form('skip', 'Skip', $idx, $base, $reason('reason for skipping'), 'btn-link');
    }
    $links = in_array($stage, ['planned', 'plan', 'busy', 'someday'], true) ? '<a class="btn-link" href="/edit?' . $q . '">Edit</a>' : '';
    if ($stage === 'busy') {
        $links .= '<a class="btn-link" href="/diff?repo=' . $idx . '">Changes</a>';
    }
    if ($run !== null) {
        $links .= '<a class="btn-link" href="/run?id=' . e($run['id']) . '">Last session (' . e($run['cmd']) . ', ' . e(strtolower(RUN_STATES[$run['state']])) . ')</a>';
    }
    return $h . ($small . $links !== '' ? '<div class="item-moves">' . $links . $small . '</div>' : '') . '</div>';
}

/** rounds of an item's sidecar that were sent, read-only: every option, the taken ones marked */
function render_rounds(?array $doc, bool $withOpen = false): string
{
    $h = '';
    foreach ($doc['rounds'] ?? [] as $r) {
        $sent = ($r['sent'] ?? null) !== null;
        if (!$sent && !$withOpen) {
            continue;
        }
        $n = count($r['questions']);
        $h .= '<section class="round ' . ($sent ? 'sent' : 'open') . '"><h4 class="overline">Round ' . (int) $r['round'] . ' · ' . e((string) $r['skill']) . ' · asked ' . e((string) $r['asked'])
            . ' · ' . ($sent ? 'sent ' . e((string) $r['sent']) : 'open, ' . ($n - q_unanswered($r)) . ' of ' . $n . ' answered') . '</h4>';
        foreach ($r['questions'] as $q) {
            $a = is_array($q['answer'] ?? null) ? $q['answer'] : null;
            $h .= '<div class="question ' . ($a === null ? 'open' : 'answered') . '"><p class="q"><b>Q' . e((string) $q['id']) . '</b> ' . e((string) $q['question']) . '</p>';
            if ($q['options'] !== []) {
                $h .= '<ul class="options">';
                foreach ($q['options'] as $o) {
                    $taken = $a !== null && in_array($o['label'], $a['picked'] ?? [], true);
                    $h .= '<li class="' . ($taken ? 'taken' : 'not-taken') . '"><span class="box">' . ($taken ? "\u{2611}" : "\u{2610}") . '</span> <b>' . e((string) $o['label']) . '</b>'
                        . (isset($o['recommended']) ? ' <small class="rec">recommended</small>' : '') . (($o['note'] ?? '') !== '' ? ' <span class="note">' . e((string) $o['note']) . '</span>' : '') . '</li>';
                }
                $h .= '</ul>';
            }
            if ($a === null) {
                $h .= '<p class="answer open">not answered yet</p>';
            } elseif (($a['decide'] ?? false) === true) {
                $h .= '<p class="answer">You decide (Claude used its recommendation)</p>';
            } elseif (($a['text'] ?? '') !== '') {
                $h .= '<p class="answer">' . e((string) $a['text']) . '</p>';
            }
            $h .= '</div>';
        }
        $h .= '</section>';
    }
    return $h;
}

/** the open round of an item as a form: Save keeps it open, Send answers closes it and continues the session */
function render_question_form(int $idx, string $base, array $round): string
{
    $n = count($round['questions']);
    $done = $n - q_unanswered($round);
    $h = '<form method="post" action="/act" class="questions">' . token_field()
       . '<input type="hidden" name="repo" value="' . $idx . '"><input type="hidden" name="item" value="' . e($base) . '"><input type="hidden" name="do" value="answer">'
       . '<h4 class="overline">Round ' . (int) $round['round'] . ' · ' . e((string) $round['skill']) . ' · asked ' . e((string) $round['asked']) . ' · <span class="progress">' . $done . ' of ' . $n . ' answered</span></h4>';
    foreach ($round['questions'] as $q) {
        $a = is_array($q['answer'] ?? null) ? $q['answer'] : null;
        $name = 'q[' . e((string) $q['id']) . ']';
        $decide = $a !== null && ($a['decide'] ?? false) === true;
        $h .= '<fieldset class="question ' . ($a === null ? 'open' : 'answered') . '"><legend><b>Q' . e((string) $q['id']) . '</b> ' . e((string) $q['question'])
            . ' <small>' . ($a === null ? 'open' : 'answered') . '</small></legend>';
        $type = $q['kind'] === 'one' ? 'radio' : 'checkbox';
        foreach ($q['options'] as $k => $o) {
            $taken = $a !== null && in_array($o['label'], $a['picked'] ?? [], true);
            $h .= '<label class="option"><input type="' . $type . '" name="' . $name . '[pick][]" value="' . ($k + 1) . '"' . ($taken ? ' checked' : '') . '> <b>' . e((string) $o['label']) . '</b>'
                . (isset($o['recommended']) ? ' <small class="rec">recommended</small>' : '') . (($o['note'] ?? '') !== '' ? ' <span class="note">' . e((string) $o['note']) . '</span>' : '') . '</label>';
        }
        // "You decide" joins the radio group of a one question, so it cannot be combined with an option
        $h .= $q['kind'] === 'one'
            ? '<label class="option decide"><input type="radio" name="' . $name . '[pick][]" value="decide"' . ($decide ? ' checked' : '') . '> You decide <span class="note">Claude uses its recommendation</span></label>'
            : '<label class="option decide"><input type="checkbox" name="' . $name . '[decide]" value="1"' . ($decide ? ' checked' : '') . '> You decide <span class="note">Claude uses its recommendation</span></label>';
        $h .= '<input type="text" name="' . $name . '[text]" value="' . e((string) ($a['text'] ?? '')) . '" placeholder="' . ($q['kind'] === 'text' ? 'your answer' : 'other answer or remark (optional)') . '"></fieldset>';
    }
    return $h . '<div class="actions"><button type="submit" name="send" value="1" class="btn">Send answers</button>'
        . '<button type="submit" class="btn-link">Save, send later</button></div></form>';
}

/** text of a tool_result content (a string, or a list of text blocks) */
function result_text(mixed $content): string
{
    if (is_string($content)) {
        return $content;
    }
    $t = [];
    foreach (is_array($content) ? $content : [] as $c) {
        if (is_array($c) && is_string($c['text'] ?? null)) {
            $t[] = $c['text'];
        }
    }
    return implode("\n", $t);
}

/** the first lines of a long text, with a note of how much was cut */
function clip_lines(string $s, int $lines = 8, int $chars = 1200): string
{
    $s = trim($s);
    $all = explode("\n", $s);
    $cut = implode("\n", array_slice($all, 0, $lines));
    if (mb_strlen($cut) > $chars) {
        $cut = rtrim(mb_substr($cut, 0, $chars)) . '…';
    }
    return count($all) > $lines ? $cut . "\n… (" . (count($all) - $lines) . ' more lines)' : $cut;
}

/** one line that says what a tool call does: its description, command, file or pattern */
function tool_summary(array $input): string
{
    foreach (['description', 'command', 'file_path', 'pattern', 'query', 'url', 'skill', 'prompt'] as $k) {
        if (is_string($input[$k] ?? null) && trim($input[$k]) !== '') {
            return short((string) preg_replace('/\s+/', ' ', $input[$k]), 160);
        }
    }
    return '';
}

/**
 * the log of a run from the last 2 MB of its out.jsonl: one entry per stream line that matters, each with a class and a label
 * (say, think, tool, out, err, you, denied, end). Everything is escaped; lines that are not JSON or of an unknown type are skipped.
 * @return array{html:string,last:string}
 */
function render_run_log(string $dir): array
{
    $file = $dir . '/out.jsonl';
    $max = 2097152;
    $size = (int) @filesize($file);
    $lines = [];
    if ($size > 0 && ($fh = @fopen($file, 'r')) !== false) {
        fseek($fh, max(0, $size - $max));
        $lines = explode("\n", (string) stream_get_contents($fh));
        fclose($fh);
        if ($size > $max) {
            array_shift($lines); // partial first line
        }
    }
    $rows = [];
    foreach ($lines as $line) {
        $j = $line !== '' ? json_decode($line, true) : null;
        if (is_array($j)) {
            $rows[] = $j;
        }
    }
    // each turn starts with a system/init line; the prompt of that turn is prompt.<n>.txt (counted from the end when the log was cut)
    $prompts = glob($dir . '/prompt.*.txt') ?: [];
    natsort($prompts);
    $prompts = array_values($prompts);
    $inits = count(array_filter($rows, fn($j) => ($j['type'] ?? '') === 'system' && ($j['subtype'] ?? '') === 'init'));
    $turn = $size > $max ? count($prompts) - $inits : 0;
    $entry = fn(string $kind, string $label, string $body) => '<div class="log-entry log-' . $kind . '"><span class="log-label">' . e($label) . '</span><div class="log-body">' . $body . '</div></div>';
    $pre = fn(string $s) => '<pre>' . e($s) . '</pre>';
    $h = $size > $max ? '<p class="empty">… earlier output not shown</p>' : '';
    $turn = max(0, $turn);
    $you = function (bool $rest = false) use (&$turn, $prompts, $entry, $pre): string {
        $out = '';
        while (isset($prompts[$turn])) { // $rest: also the prompts of turns that have not printed anything yet
            $out .= $entry('you', 'you', $pre(clip((string) @file_get_contents($prompts[$turn]), 4000)));
            $turn++;
            if (!$rest) {
                break;
            }
        }
        return $out;
    };
    $think = 0;
    $last = '';
    $flushThink = function () use (&$think, $entry): string {
        if ($think === 0) {
            return '';
        }
        $out = $entry('think', 'thinking', '<small>about ' . $think . ' tokens; the thoughts themselves are not in the output</small>');
        $think = 0;
        return $out;
    };
    foreach ($rows as $j) {
        $type = $j['type'] ?? '';
        $sub = $j['subtype'] ?? '';
        if ($type === 'system' && $sub === 'init') {
            $h .= $flushThink() . $you();
        } elseif ($type === 'system' && $sub === 'thinking_tokens') {
            $think = max($think, (int) ($j['estimated_tokens'] ?? 0));
        } elseif ($type === 'system' && $sub === 'permission_denied') {
            $h .= $flushThink() . $entry('denied', 'refused', '<b>' . e((string) ($j['tool_name'] ?? 'tool')) . '</b> ' . e(short((string) ($j['message'] ?? ''), 300)));
        } elseif ($type === 'assistant' && is_array($j['message']['content'] ?? null)) {
            $subagent = ($j['parent_tool_use_id'] ?? null) !== null;
            foreach ($j['message']['content'] as $c) {
                if (!is_array($c)) {
                    continue;
                }
                if (($c['type'] ?? '') === 'text' && trim((string) ($c['text'] ?? '')) !== '') {
                    $h .= $flushThink() . $entry('say' . ($subagent ? ' sub' : ''), $subagent ? 'subagent' : 'claude', '<div class="md">' . md_html((string) $c['text']) . '</div>');
                    if (!$subagent) {
                        $last = (string) $c['text'];
                    }
                } elseif (($c['type'] ?? '') === 'tool_use') {
                    $name = (string) ($c['name'] ?? 'tool');
                    $isAgent = in_array($name, ['Agent', 'Task'], true);
                    $h .= $flushThink() . $entry('tool' . ($isAgent ? ' sub' : ''), $isAgent ? 'subagent' : 'tool', '<b>' . e($name) . '</b> ' . e(tool_summary(is_array($c['input'] ?? null) ? $c['input'] : [])));
                }
            }
        } elseif ($type === 'user' && is_array($j['message']['content'] ?? null)) {
            foreach ($j['message']['content'] as $c) {
                if (is_array($c) && ($c['type'] ?? '') === 'tool_result') {
                    $text = clip_lines(result_text($c['content'] ?? ''));
                    if ($text !== '') {
                        $bad = ($c['is_error'] ?? false) === true;
                        $h .= $entry($bad ? 'err' : 'out', $bad ? 'error' : 'output', $pre($text));
                    }
                }
            }
        } elseif ($type === 'result') {
            $denied = is_array($j['permission_denials'] ?? null) ? count($j['permission_denials']) : 0;
            $facts = array_filter([
                ($j['is_error'] ?? false) === true ? 'ended with an error' : 'turn ended',
                isset($j['duration_ms']) ? round(((int) $j['duration_ms']) / 1000) . ' s' : '',
                isset($j['total_cost_usd']) ? '$' . number_format((float) $j['total_cost_usd'], 2) : '',
                $denied > 0 ? $denied . ' tool call' . ($denied === 1 ? '' : 's') . ' refused' : '',
            ]);
            $h .= $flushThink() . $entry(($j['is_error'] ?? false) === true ? 'end err' : 'end', 'end', e(implode(' · ', $facts)));
        }
    }
    $h .= $flushThink() . $you(true);
    return ['html' => $h, 'last' => $last];
}

/** last line Claude wrote in a run (from the last 256 KB of its output), for the /runs list */
function run_last_text(string $dir): string
{
    $file = $dir . '/out.jsonl';
    $size = (int) @filesize($file);
    if ($size === 0 || ($fh = @fopen($file, 'r')) === false) {
        return '';
    }
    fseek($fh, max(0, $size - 262144));
    $lines = explode("\n", (string) stream_get_contents($fh));
    fclose($fh);
    for ($i = count($lines) - 1; $i >= 0; $i--) {
        if (!str_contains($lines[$i], '"assistant"')) {
            continue;
        }
        $j = json_decode($lines[$i], true);
        if (!is_array($j) || ($j['type'] ?? '') !== 'assistant' || ($j['parent_tool_use_id'] ?? null) !== null) {
            continue;
        }
        foreach (array_reverse(is_array($j['message']['content'] ?? null) ? $j['message']['content'] : []) as $c) {
            if (is_array($c) && ($c['type'] ?? '') === 'text' && trim((string) ($c['text'] ?? '')) !== '') {
                $text = explode("\n", trim((string) $c['text']));
                return short((string) end($text), 140);
            }
        }
    }
    return '';
}

/** unified diff as HTML: added, removed and header lines get their own class; everything escaped */
function render_diff(string $diff): string
{
    $h = '<pre class="diff">';
    foreach (explode("\n", $diff) as $line) {
        $cls = match (true) {
            str_starts_with($line, 'diff --git'), str_starts_with($line, '+++'), str_starts_with($line, '---'), str_starts_with($line, 'index ') => 'file',
            str_starts_with($line, '@@') => 'hunk',
            str_starts_with($line, '+')  => 'add',
            str_starts_with($line, '-')  => 'del',
            default => '',
        };
        $h .= ($cls !== '' ? '<span class="' . $cls . '">' . e($line) . '</span>' : e($line)) . "\n";
    }
    return $h . '</pre>';
}

/** redirect after a POST (303), optionally with a message shown on the next page */
function go(string $url, string $msg = '', bool $error = false): never
{
    if ($msg !== '') {
        $url .= (str_contains($url, '?') ? '&' : '?') . ($error ? 'err=' : 'msg=') . rawurlencode(short($msg, 300));
    }
    header('Location: ' . $url, true, 303);
    exit;
}

/** refuse a request that names something that does not exist (400, plain text) */
function refuse(string $why): never
{
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    exit($why);
}

$repos = read_registry($registry);

// ?icon=<n> streams the favicon of the n-th registered repo (only files found by find_favicon)
if (isset($_GET['icon'])) {
    $i = (int) $_GET['icon'];
    $real = isset($repos[$i]) ? realpath($repos[$i]['path']) : false;
    $icon = $real !== false ? find_favicon($real) : null;
    if ($icon === null || !str_starts_with(realpath($icon) ?: '', $real)) {
        http_response_code(404);
        exit;
    }
    $ext = strtolower(pathinfo($icon, PATHINFO_EXTENSION));
    $mime = ['ico' => 'image/x-icon', 'png' => 'image/png', 'svg' => 'image/svg+xml'][$ext] ?? 'application/octet-stream';
    $mtime = filemtime($icon) ?: 0;
    $etag  = '"' . $mtime . '-' . filesize($icon) . '"';
    // the URL carries ?v=<mtime>, so a changed file gets a new URL; still answer 304 when nothing changed
    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
        http_response_code(304);
        exit;
    }
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . (string) filesize($icon));
    header('ETag: ' . $etag);
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
    header('Cache-Control: private, no-cache');
    readfile($icon);
    exit;
}

// /config: GET shows the form, POST saves it (token + same origin) and redirects back
$config      = read_config($configFile);
$configError = null;
if ($configView && $urlPath !== '/config') {
    header('Location: /config', true, 301);
    exit;
}
if ($faqView && $urlPath !== '/faq') {
    header('Location: /faq', true, 301);
    exit;
}
if ($configView && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    post_guard();
    $new = clean_config(isset($_POST['reset']) ? [] : $_POST);
    if ((is_dir($dataDir) || @mkdir($dataDir, 0755, true))
        && @file_put_contents($configFile, json_encode($new, JSON_PRETTY_PRINT) . "\n", LOCK_EX) !== false) {
        header('Location: /config?saved=1', true, 303);
        exit;
    }
    $config      = $new;
    $configError = 'Could not write ' . $configFile . '.';
}

$stages = [
    'busy'    => ['label' => 'Busy',    'dir' => 'busy',    'prefix' => 'B', 'extra' => 'busy_at'],
    'plan'    => ['label' => 'Plan',    'dir' => 'plan',    'prefix' => 'P', 'extra' => 'confidence'],
    'planned' => ['label' => 'Backlog', 'dir' => '',        'prefix' => '',  'extra' => ''],
];
if ($showAll) {
    $stages['someday'] = ['label' => 'Someday', 'dir' => 'someday', 'prefix' => 'S', 'extra' => 'someday_at'];
    $stages['done']    = ['label' => 'Done',    'dir' => 'done',    'prefix' => '', 'extra' => 'done_at'];
    $stages['skipped'] = ['label' => 'Skipped', 'dir' => 'skipped', 'prefix' => '', 'extra' => 'skipped_at'];
}

$missing = [];
$blocks = [];
$totals = array_fill_keys(array_keys($stages), 0);
foreach ($repos as $idx => $r) {
    $real = realpath($r['path']);
    $todo = $real !== false ? $real . '/docs/todo' : false;
    if ($todo === false || !is_dir($todo)) {
        $missing[] = $r;
        continue;
    }
    $data = [];
    foreach ($stages as $key => $st) {
        $data[$key] = items($st['dir'] === '' ? $todo : $todo . '/' . $st['dir']);
        $totals[$key] += count($data[$key]);
    }
    $blocks[] = ['idx' => $idx, 'repo' => $r, 'todo' => $todo, 'data' => $data, 'decisions' => count(glob($todo . '/decisions/20*.md') ?: []), 'icon' => ($fav = find_favicon($real)) !== null ? './?icon=' . $idx . '&v=' . (filemtime($fav) ?: 0) : null,
                 'ptype' => project_type($real)];
}

// live agent sessions, matched to the registered repo that contains their working directory (longest path wins)
$agentsByIdx = [];
$agentsElsewhere = [];
foreach (agent_sessions($sessionDir) as $sess) {
    $best = repo_for_cwd($blocks, $sess['cwd']);
    if ($best !== null) {
        $agentsByIdx[$best['idx']][] = $sess;
    } else {
        $agentsElsewhere[] = $sess;
    }
}
foreach ($blocks as $i => $b) {
    $blocks[$i]['agents'] = $agentsByIdx[$b['idx']] ?? [];
}
$agentCount = count($agentsElsewhere) + array_sum(array_map('count', $agentsByIdx));

// ---------------------------------------------------------------- /act: every change the dashboard makes (POST only, token + same origin)
$notice = is_string($_GET['msg'] ?? null) && $_GET['msg'] !== '' ? $_GET['msg'] : null;
$noticeError = is_string($_GET['err'] ?? null) && $_GET['err'] !== '' ? $_GET['err'] : null;
$editState = null; // set when a refused save has to show the edit form again with the text that was sent
if ($actView) {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        header('Location: /', true, 303);
        exit;
    }
    post_guard();
    $p = fn(string $k): string => is_string($_POST[$k] ?? null) ? trim(str_replace("\r\n", "\n", $_POST[$k])) : '';
    $do = $p('do');
    $resumeText = 'The answers to your questions are stored. Read them with the helper and continue.';

    // actions on a run: stop it, or send a message to a session that has ended
    if ($do === 'stop' || $do === 'message') {
        $run = run_get($p('id')) ?? refuse('no such run');
        $url = '/run?id=' . $run['id'];
        if ($do === 'stop') {
            script('agent.sh', ['stop', $run['id']]);
            go($url);
        }
        if ($p('text') === '') {
            go($url, 'Type a message first.', true);
        }
        $res = script('agent.sh', ['resume', $run['id']], $p('text'));
        if ($res['code'] === 4) {
            go($url, 'This session can no longer be resumed; start the command again from the item.', true);
        }
        go($url, $res['code'] === 0 ? '' : ($res['err'] ?: 'could not resume the session'), $res['code'] !== 0);
    }

    $block = find_block($blocks, $p('repo')) ?? refuse('no such repo');
    $root = dirname($block['todo'], 2);
    $repoUrl = './?repo=' . $block['idx'];

    // actions on the repo: add an item, commit
    if ($do === 'add') {
        if ($p('text') === '') {
            go($repoUrl, 'Type the new item first.', true);
        }
        $id = start_run($root, 'add', '', $config, ['model' => $p('model'), 'subagents' => isset($_POST['subagents'])], (isset($_POST['quick']) ? '--quick ' : '') . $p('text'), $error);
        go($id !== null ? '/run?id=' . $id : $repoUrl, (string) $error, true);
    }
    if ($do === 'commit') {
        $id = start_run($root, 'commit', '', $config, ['model' => $p('model'), 'subagents' => isset($_POST['subagents']), 'bump' => $p('bump')], (string) preg_replace('/\s+/', ' ', $p('subject')), $error);
        go($id !== null ? '/run?id=' . $id : '/diff?repo=' . $block['idx'], (string) $error, true);
    }

    // actions on one item, always by filename
    $item = find_item($block['todo'], $p('item')) ?? refuse('no such item');
    $itemUrl = 'repo=' . $block['idx'] . '&item=' . $item['base'];
    $fm = frontmatter($item['file']);
    switch ($do) {
        case 'plan':
        case 'start':
        case 'done':
            if (($fm['asking'] ?? '') !== '') {
                go('/ask?' . $itemUrl, 'Answer and send the open questions first.', true);
            }
            $id = start_run($root, $do, $item['base'], $config, ['model' => $p('model'), 'subagents' => isset($_POST['subagents'])], null, $error);
            go($id !== null ? '/run?id=' . $id : $repoUrl, (string) $error, true);

        case 'answer':
            $round = q_open_round(q_load($item['file']));
            if ($round === null) {
                go('/ask?' . $itemUrl, 'There is no open round for this item.', true);
            }
            $errors = [];
            foreach ($round['questions'] as $q) {
                $in = is_array($_POST['q'][$q['id']] ?? null) ? $_POST['q'][$q['id']] : [];
                $picks = array_values(array_filter(is_array($in['pick'] ?? null) ? $in['pick'] : [], 'is_string'));
                $decide = isset($in['decide']) || in_array('decide', $picks, true);
                $picks = array_values(array_filter($picks, 'ctype_digit'));
                $text = is_string($in['text'] ?? null) ? trim($in['text']) : '';
                if (!$decide && $picks === [] && $text === '') {
                    continue; // nothing entered for this one: it stays as it is
                }
                $args = ['answer', $item['file'], (string) $q['id']];
                foreach ($decide ? [] : $picks as $k) {
                    array_push($args, '--pick', $k);
                }
                if ($decide) {
                    $args[] = '--decide';
                }
                $res = script('fodo.sh', $args, $decide ? '' : $text, $root);
                if ($res['code'] !== 0) {
                    $errors[] = $res['err'];
                }
            }
            if ($errors !== []) {
                go('/ask?' . $itemUrl, implode(' ', $errors), true);
            }
            if (!isset($_POST['send'])) {
                go('/ask?' . $itemUrl, 'Saved. The session continues when you send the answers.');
            }
            $res = script('fodo.sh', ['send', $item['file']], null, $root);
            if ($res['code'] !== 0) {
                go('/ask?' . $itemUrl, $res['err'] ?: 'could not send the answers', true);
            }
            // continue the session that asked; when it is gone (other machine, cleaned runs, lost transcript) start the round's skill again
            $run = run_for_item($root, $item['base']);
            if ($run !== null && $run['state'] !== 'working') {
                $res = script('agent.sh', ['resume', $run['id']], $resumeText);
                if ($res['code'] === 0) {
                    go('/run?id=' . $run['id']);
                }
            }
            $cmd = in_array($round['skill'], ['plan', 'start', 'done'], true) ? $round['skill'] : ($item['stage'] === 'busy' ? 'start' : 'plan');
            $id = start_run($root, $cmd, $item['base'], $config, [], null, $error);
            go($id !== null ? '/run?id=' . $id : $repoUrl, $id !== null ? '' : 'The answers are sent, but no session could be started: ' . $error, true);

        case 'edit':
            $body = is_string($_POST['body'] ?? null) ? str_replace("\r\n", "\n", $_POST['body']) : '';
            $error = null;
            if (run_working($root) !== null) {
                $error = 'A session is working in this repo; save again when it has ended.';
            } elseif (!hash_equals(sha1((string) @file_get_contents($item['file'])), $p('hash'))) {
                $error = 'The item changed on disk since you opened it. Your text is below; reload to see the new version.';
            } else {
                $res = script('fodo.sh', ['edit', $item['file']], rtrim($body) . "\n", $root);
                $error = $res['code'] === 0 ? null : ($res['err'] ?: 'could not save the item');
            }
            if ($error === null) {
                go($repoUrl, 'Saved ' . $item['base'] . '.');
            }
            $editState = ['block' => $block, 'item' => $item, 'body' => $body, 'hash' => $p('hash'), 'error' => $error];
            break;

        case 'skip':
            $res = $p('reason') === '' ? ['code' => 1, 'err' => 'Give a reason for skipping.'] : script('fodo.sh', ['skip', $item['file']], $p('reason'), $root);
            go($repoUrl, $res['code'] === 0 ? 'Skipped ' . $item['base'] . '.' : $res['err'], $res['code'] !== 0);

        case 'someday':
        case 'planned':
            $res = script('fodo.sh', ['move-file', $item['file'], $do], null, $root);
            go($repoUrl, $res['code'] === 0 ? ($do === 'someday' ? 'Parked ' : 'Back in the backlog: ') . $item['base'] . '.' : $res['err'], $res['code'] !== 0);

        case 'wait':
            $res = $p('reason') === '' ? ['code' => 1, 'err' => 'Say what the item waits for.'] : script('fodo.sh', ['wait', $item['file'], (string) preg_replace('/\s+/', ' ', $p('reason'))], null, $root);
            go($repoUrl, $res['code'] === 0 ? 'Marked as waiting.' : $res['err'], $res['code'] !== 0);

        case 'resume-wait':
            $res = script('fodo.sh', ['resume', $item['file']], null, $root);
            go($repoUrl, $res['code'] === 0 ? 'No longer waiting.' : $res['err'], $res['code'] !== 0);

        default:
            refuse('unknown action');
    }
}

// /run, /runs, /ask, /edit, /diff: what each page needs
$runs = ($configView || $faqView || $agentsView) ? [] : runs_all();
$runsWorking = count(array_filter($runs, fn($r) => $r['state'] === 'working'));
$run = null;
$runLog = null;
$runBlock = null;
$runItem = null;
if ($runView) {
    $run = run_get(is_string($_GET['id'] ?? null) ? $_GET['id'] : '') ?? refuse('no such run');
    $runLog = render_run_log($run['dir']);
    foreach ($blocks as $b) {
        if (dirname($b['todo'], 2) === $run['repo']) {
            $runBlock = $b;
            $runItem = $run['item'] !== '' ? find_item($b['todo'], $run['item']) : null;
        }
    }
}
$pageBlock = null;
$pageItem = null;
if ($askView || $editView || $diffView) {
    $pageBlock = find_block($blocks, is_string($_GET['repo'] ?? null) ? $_GET['repo'] : '') ?? refuse('no such repo');
    if (!$diffView) {
        $pageItem = find_item($pageBlock['todo'], is_string($_GET['item'] ?? null) ? $_GET['item'] : '') ?? refuse('no such item');
    }
}
if ($editState !== null) {
    $editView = true;
    $actView = false;
    $pageBlock = $editState['block'];
    $pageItem = $editState['item'];
}
$diffStatus = $diffText = '';
$diffCut = false;
if ($diffView) {
    $git = find_bin('git');
    $root = dirname($pageBlock['todo'], 2);
    if ($git !== null) {
        // nothing configured in the repo may run: no fsmonitor hook, no external diff, no textconv filter
        $git = [$git, '-c', 'core.fsmonitor=false', '-C', $root];
        $diffArgs = ['diff', '--no-ext-diff', '--no-textconv'];
        $diffStatus = run_cmd(array_merge($git, ['status', '--short']), null, $root)['out'];
        $res = run_cmd(array_merge($git, $diffArgs, ['HEAD']), null, $root, 30);
        $diffText = $res['code'] === 0 ? $res['out'] : run_cmd(array_merge($git, $diffArgs), null, $root, 30)['out']; // no commit yet: HEAD does not exist
        if (strlen($diffText) > 409600) {
            $diffText = substr($diffText, 0, (int) strrpos(substr($diffText, 0, 409600), "\n"));
            $diffCut = true;
        }
    }
}

// /agents: every session from the claude CLI, grouped by state (or by repo with ?by=repo); ?s=<sessionId> opens the peek panel
$agentGroups = [];
$agentCounts = array_fill_keys(array_keys(AGENT_GROUPS), 0);
$agentsError = null;
$peekSession = null;
$peek        = null;
$byRepo      = ($_GET['by'] ?? '') === 'repo';
$byParam     = $byRepo ? '&amp;by=repo' : '';
if ($agentsView) {
    if ($urlPath !== '/agents') {
        header('Location: /agents' . (($q = (string) ($_SERVER['QUERY_STRING'] ?? '')) !== '' ? '?' . $q : ''), true, 301);
        exit;
    }
    $res = agents_cli($claudeBin);
    $agentsError = $res['error'];
    $want = is_string($_GET['s'] ?? null) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $_GET['s']) ? $_GET['s'] : null;
    $byKey = [];
    foreach ($res['sessions'] as $s) {
        $block = repo_for_cwd($blocks, $s['cwd']);
        $row = ['s' => $s, 'block' => $block, 'busy' => $block !== null ? current_busy($block) : null,
                'prompt' => $s['sessionId'] !== '' ? last_prompt($claudeDir . '/projects', $s['sessionId']) : null];
        $agentCounts[$s['group']]++;
        if ($want !== null && $s['sessionId'] === $want) {
            $peekSession = $row;
        }
        if ($byRepo) {
            $key = $block !== null ? $block['repo']['name'] : "\u{10FFFF}"; // sessions outside registered repos go last
            $byKey[$key][] = $row;
        } else {
            $byKey[$s['group']][] = $row;
        }
    }
    if ($byRepo) {
        ksort($byKey, SORT_NATURAL | SORT_FLAG_CASE);
        foreach ($byKey as $key => $rows) {
            $agentGroups[] = ['label' => $key === "\u{10FFFF}" ? 'Other folders' : $key, 'rows' => $rows];
        }
    } else {
        foreach (AGENT_GROUPS as $key => $label) {
            if (isset($byKey[$key])) {
                $agentGroups[] = ['label' => $label, 'key' => $key, 'rows' => $byKey[$key]];
            }
        }
    }
    // only sessions the CLI just listed can be peeked at, so ?s= never opens an arbitrary file
    if ($peekSession !== null) {
        $peek = transcript_peek($claudeDir . '/projects', $peekSession['s']['sessionId']);
    }
}

// every busy item over all repos, most recently active first
$busyAll = [];
foreach ($blocks as $b) {
    $gitTs = git_last_activity(dirname($b['todo'], 2));
    foreach ($b['data']['busy'] as $n => $it) {
        $busyAll[] = $it + ['id' => 'B' . ($n + 1), 'block' => $b, 'activity' => last_activity($it, $gitTs)];
    }
}
// waiting items (/fodo:wait) after the active ones, each group most recently active first
usort($busyAll, fn($a, $b) => [$a['waiting_on'] !== '', $b['activity']['ts']] <=> [$b['waiting_on'] !== '', $a['activity']['ts']]);

// repo detail page (?repo=<n>)
$detail = null;
if ($repoView !== null) {
    foreach ($blocks as $b) {
        if ($b['idx'] === $repoView) {
            $detail = $b;
            break;
        }
    }
}
$toggleBase = $detail !== null ? './?repo=' . $detail['idx'] . ($tableView ? '&view=table' : '') : './';
$toggleAll  = $detail !== null ? $toggleBase . '&all=1' : './?all=1';

// repos with at least one busy or plan item come first, then repos with only backlog (planned) items after a divider;
// repos with nothing in backlog (planned), plan or busy are hidden behind a "show" button
$active = array_values(array_filter($blocks, fn($b) => $b['data']['busy'] !== [] || $b['data']['plan'] !== []));
$idle   = array_values(array_filter($blocks, fn($b) => $b['data']['busy'] === [] && $b['data']['plan'] === [] && $b['data']['planned'] !== []));
$empty  = array_values(array_filter($blocks, fn($b) => $b['data']['busy'] === [] && $b['data']['plan'] === [] && $b['data']['planned'] === []));
?>
<!doctype html>
<html lang="en" data-scheme="<?= e($config['scheme']) ?>" style="--font:<?= e((string) font_stack($config['font_body'])) ?>; --font-head:<?= e((string) font_stack($config['font_head'])) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php
  // reload: a working run every 5 s, /agents and /runs every 15 s, the overview every minute (counts, busy panel, badges).
  // Never a page with a form on it (repo page, questions, edit, diff, an ended run): a reload would wipe what was typed.
  $refresh = match (true) {
      $runView => $run['state'] === 'working' ? 5 : 0,
      $agentsView, $runsView => 15,
      $configView, $faqView, $askView, $editView, $diffView, $detail !== null => 0,
      default => 60,
  };
?>
<?php if ($refresh > 0): ?><meta http-equiv="refresh" content="<?= $refresh ?>"><?php endif; ?>
<title>fodo &bull; <?= e(preg_replace('/\.local$/', '', php_uname('n'))) ?><?= match (true) { $configView => ' &bull; config', $faqView => ' &bull; faq', $agentsView => ' &bull; agents', $runsView => ' &bull; runs', $runView => ' &bull; run',
    $askView => ' &bull; questions', $editView => ' &bull; edit', $diffView => ' &bull; changes', $detail !== null => ' &bull; ' . e($detail['repo']['name']), default => '' } ?></title>
<link rel="icon" type="image/svg+xml" href="icon.svg">
<meta name="theme-color" content="<?= e(SCHEMES[$config['scheme']][1]) ?>">
<link rel="stylesheet" href="style.css?v=<?= e((string) (filemtime(__DIR__ . '/style.css') ?: 0)) ?>">
</head>
<body>
<header class="topbar">
  <a href="./" class="logo"><img src="icon.svg" alt="" width="24" height="24">fodo</a>
  <span class="counts">
    <?php foreach ($stages as $key => $st): ?>
      <mark class="stage-<?= e($key) ?>"><?= e($st['label']) ?> <?= $totals[$key] ?></mark>
    <?php endforeach; ?>
  </span>
  <?php if ($showAll): ?>
    <a href="<?= e($toggleBase) ?>" class="btn">Hide someday / done / skipped</a>
  <?php else: ?>
    <a href="<?= e($toggleAll) ?>" class="btn">Show someday / done / skipped</a>
  <?php endif; ?>
  <a href="/agents" class="btn agents-link" title="Claude Code sessions on this machine"<?= $agentsView ? ' aria-current="page"' : '' ?>>Agents<?= $agentCount > 0 ? ' <small>' . $agentCount . '</small>' : '' ?></a>
  <a href="/runs" class="btn runs-link" title="Claude Code sessions started from this dashboard"<?= $runsView || $runView ? ' aria-current="page"' : '' ?>>Runs<?= $runsWorking > 0 ? ' <small>' . $runsWorking . '</small>' : '' ?></a>
  <a href="/faq" class="settings" title="FAQ: why docs/todo/, the happy path, every command" aria-label="FAQ"<?= $faqView ? ' aria-current="page"' : '' ?>>
    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg>
  </a>
  <a href="/config" class="settings" title="Fonts and color scheme" aria-label="Settings"<?= $configView ? ' aria-current="page"' : '' ?>>
    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
  </a>
</header>

<main class="container">
<?php if ($noticeError !== null): ?><p class="notice error"><?= e($noticeError) ?></p><?php elseif ($notice !== null): ?><p class="notice"><?= e($notice) ?></p><?php endif; ?>
<?php if ($configView): ?>
  <p class="crumbs"><a href="/">&larr; all repos</a></p>
  <?php if ($configError !== null): ?>
    <p class="notice error"><?= e($configError) ?></p>
  <?php elseif (isset($_GET['saved'])): ?>
    <p class="notice">Saved to <code><?= e($configFile) ?></code>.</p>
  <?php endif; ?>
  <form method="post" action="/config" class="config"><?= token_field() ?><input type="hidden" name="form_runs" value="1">
    <p class="config-meta">Registry: <code><?= e($registry) ?></code></p>
    <article class="card">
      <div class="head"><h2>Fonts</h2><small>macOS system fonts, nothing is loaded from the web. On Windows and Linux each falls back to a similar font. Default: Futura for headers, Palatino for body text.</small></div>
      <div class="body">
        <div class="fonts">
          <?php foreach (['font_head' => ['Header font', '--font-head'], 'font_body' => ['Body font', '--font']] as $field => [$label, $var]): ?>
            <div>
              <label class="overline" for="<?= $field ?>"><?= e($label) ?></label>
              <select id="<?= $field ?>" name="<?= $field ?>" data-var="<?= $var ?>">
                <?php foreach (FONTS as $group => $fonts): ?>
                  <optgroup label="<?= e($group) ?>">
                    <?php foreach ($fonts as $key => [$name, $stack]): ?>
                      <option value="<?= e($key) ?>" data-stack="<?= e($stack) ?>"<?= $config[$field] === $key ? ' selected' : '' ?>><?= e($name) ?></option>
                    <?php endforeach; ?>
                  </optgroup>
                <?php endforeach; ?>
              </select>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="font-sample">
          <h3>Busy — all repos</h3>
          <p>The quick brown fox jumps over the lazy dog. Items live in <code>docs/todo/</code> and move from backlog to plan, busy and done.</p>
        </div>
      </div>
    </article>
    <article class="card">
      <div class="head"><h2>Color scheme</h2><small>Light Colors is the default.</small></div>
      <div class="body">
        <div class="schemes">
          <?php foreach (SCHEMES as $key => [$name]): ?>
            <label class="scheme" data-scheme="<?= e($key) ?>">
              <input type="radio" name="scheme" value="<?= e($key) ?>"<?= $config['scheme'] === $key ? ' checked' : '' ?>>
              <span class="scheme-name"><?= e($name) ?></span>
              <span class="scheme-sample">
                <span class="chip">Button</span>
                <mark class="stage-busy">B1</mark><mark class="stage-plan">P1</mark><mark class="stage-planned">3</mark><mark class="stage-done">done</mark><mark class="stage-skipped">skip</mark>
                <small class="type type-bug">bug</small><small class="type type-feature">feature</small><small class="type type-change">change</small><small class="type type-chore">chore</small>
              </span>
            </label>
          <?php endforeach; ?>
        </div>
      </div>
    </article>
    <article class="card">
      <div class="head"><h2>Claude sessions</h2><small>What each button starts with. Model and subagents can still be changed per click; the permission mode is set here only.</small></div>
      <div class="body">
        <table class="detail run-config"><thead><tr><th>Command</th><th>Model</th><th>Permission mode</th><th>Subagents</th></tr></thead><tbody>
          <?php foreach ($config['runs'] as $cmd => $r): ?>
            <tr>
              <td data-label="Command"><code>/fodo:<?= e($cmd) ?></code></td>
              <td data-label="Model"><select name="model_<?= e($cmd) ?>"><?php foreach (MODELS as $m): ?><option<?= $m === $r['model'] ? ' selected' : '' ?>><?= e($m) ?></option><?php endforeach; ?></select></td>
              <td data-label="Permission mode"><select name="mode_<?= e($cmd) ?>"><?php foreach (MODES as $m => $label): ?><option value="<?= e($m) ?>"<?= $m === $r['mode'] ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></td>
              <td data-label="Subagents"><input type="checkbox" name="sub_<?= e($cmd) ?>" value="1"<?= $r['subagents'] ? ' checked' : '' ?>></td>
            </tr>
          <?php endforeach; ?>
        </tbody></table>
      </div>
    </article>
    <div class="actions">
      <button type="submit" class="btn">Save</button>
      <button type="submit" name="reset" value="1" class="btn-link">Reset to defaults</button>
    </div>
  </form>
  <script>
    // live preview before saving: fonts via the CSS variables on <html>, scheme via its data-scheme attribute
    const root = document.documentElement;
    document.querySelectorAll('.config select[data-var]').forEach(sel =>
      sel.addEventListener('change', () => root.style.setProperty(sel.dataset.var, sel.selectedOptions[0].dataset.stack)));
    document.querySelectorAll('.config input[name="scheme"]').forEach(radio =>
      radio.addEventListener('change', () => { root.dataset.scheme = radio.value; }));
  </script>
<?php elseif ($faqView): ?>
  <p class="crumbs"><a href="/">&larr; all repos</a></p>
  <article class="card faq">
    <div class="head"><h2>Frequently asked questions</h2></div>
    <div class="body md"><?= is_readable($faqFile = __DIR__ . '/faq.md') ? md_html(item_body($faqFile), true) : '<p class="notice error">faq.md not found next to index.php.</p>' ?></div>
  </article>
<?php elseif ($agentsView): ?>
  <p class="crumbs"><a href="/">&larr; all repos</a></p>
  <div class="agents-head">
    <h2>Agents</h2>
    <span class="counts">
      <?php foreach (AGENT_GROUPS as $key => $label): ?>
        <span class="count state-<?= e($key) ?>"><i class="dot"></i><?= $agentCounts[$key] ?> <?= e(strtolower($label)) ?></span>
      <?php endforeach; ?>
    </span>
    <a class="btn-link" href="/agents<?= $byRepo ? '' : '?by=repo' ?>"><?= $byRepo ? 'Group by state' : 'Group by repo' ?></a>
  </div>
  <?php if ($agentsError !== null): ?>
    <p class="notice error">Could not list sessions: <?= e($agentsError) ?></p>
  <?php elseif ($agentGroups === []): ?>
    <article class="card"><div class="body"><p class="empty">No Claude Code sessions running.</p></div></article>
  <?php else: ?>
    <div class="agents-layout<?= $peekSession !== null ? ' with-peek' : '' ?>">
      <article class="card agents-list"><div class="body">
        <?php foreach ($agentGroups as $g): ?>
          <h3 class="overline<?= isset($g['key']) ? ' state-' . e($g['key']) : '' ?>"><?= e($g['label']) ?> <small>(<?= count($g['rows']) ?>)</small></h3>
          <ul class="agents">
            <?php foreach ($g['rows'] as $row) echo render_agent_row($row['s'], $row['block'], $row['busy'], $peekSession !== null && $row['s']['sessionId'] === $peekSession['s']['sessionId'], $byParam, $row['prompt']); ?>
          </ul>
        <?php endforeach; ?>
      </div></article>
      <?php if ($peekSession !== null): ?>
        <?php $ps = $peekSession['s']; $attach = $ps['id'] !== '' ? $ps['id'] : $ps['name']; ?>
        <article class="card peek">
          <div class="head">
            <h2><i class="dot state-<?= e($ps['group']) ?> sub-<?= e($ps['sub']) ?>"></i><?= e($ps['name']) ?></h2>
            <a class="close" href="/agents<?= $byRepo ? '?by=repo' : '' ?>" aria-label="Close">&times;</a>
            <small><?= e($ps['sub'] !== '' ? $ps['sub'] : $ps['group']) ?><?= $ps['kind'] !== '' ? ' · ' . e($ps['kind']) : '' ?><?= $ps['started'] > 0 ? ' · started ' . e(ago($ps['started'])) : '' ?></small>
          </div>
          <div class="body">
            <?php if ($peek['title'] !== null): ?><h3 class="peek-title"><?= e($peek['title']) ?></h3><?php endif; ?>
            <?php if ($ps['waitingFor'] !== ''): ?><p class="waiting">Waiting for: <?= e($ps['waitingFor']) ?></p><?php endif; ?>
            <?php if ($peekSession['busy'] !== null): ?>
              <p class="peek-item"><mark class="stage-busy"><?= e($peekSession['busy']['id']) ?></mark> <a href="file://<?= e($peekSession['busy']['file']) ?>"><?= e($peekSession['busy']['title']) ?></a></p>
            <?php endif; ?>
            <h4 class="overline">Last prompt</h4>
            <?= $peek['prompt'] !== null ? '<pre class="peek-text">' . e($peek['prompt']) . '</pre>' : '<p class="empty">none found</p>' ?>
            <h4 class="overline">Last reply</h4>
            <?= $peek['reply'] !== null ? '<pre class="peek-text">' . e($peek['reply']) . '</pre>' : '<p class="empty">none found</p>' ?>
            <dl class="peek-meta">
              <dt>Folder</dt><dd><code><?= e($ps['cwd']) ?></code></dd>
              <dt>Session</dt><dd><code><?= e($ps['sessionId']) ?></code></dd>
              <?php if ($peek['file'] === null): ?><dt>Transcript</dt><dd>not found</dd><?php endif; ?>
            </dl>
            <?php if ($ps['kind'] === 'interactive'): ?>
              <p class="hint">Running in a terminal; switch to that window to continue it.</p>
            <?php else: ?>
              <p class="attach"><code id="attach-cmd">claude attach <?= e($attach) ?></code>
                <button type="button" class="btn-link" id="copy-attach">Copy</button></p>
              <script>
                // copy the attach command; the page has no other script
                document.getElementById('copy-attach').addEventListener('click', e => {
                  try { navigator.clipboard.writeText(document.getElementById('attach-cmd').textContent).then(() => { e.target.textContent = 'Copied'; }); } catch (err) {}
                });
              </script>
            <?php endif; ?>
          </div>
        </article>
      <?php endif; ?>
    </div>
  <?php endif; ?>
<?php elseif ($runsView): ?>
  <p class="crumbs"><a href="/">&larr; all repos</a></p>
  <div class="agents-head">
    <h2>Runs</h2>
    <span class="counts">
      <?php foreach (['working', 'asking'] as $key): ?>
        <span class="count state-<?= $key ?>"><i class="dot"></i><?= count(array_filter($runs, fn($r) => $r['state'] === $key)) ?> <?= e(strtolower(RUN_STATES[$key])) ?></span>
      <?php endforeach; ?>
    </span>
    <small class="hint">Headless Claude Code sessions started from this dashboard; each writes its output to <code><?= e($dataDir) ?>/runs/&lt;id&gt;/out.jsonl</code>.</small>
  </div>
  <?php if ($runs === []): ?>
    <article class="card"><div class="body"><p class="empty">No sessions started from the dashboard yet. Open a repo and use plan, start or done on an item.</p></div></article>
  <?php else: ?>
    <?php
      // three chapters of cards, six to a row: on top the sessions that wait for your answer, then the working ones,
      // then the ended ones.
      // Within a chapter the runs of one item sit together in the order they happened (plan, start, done), each
      // command in its own colour; the item with the latest output comes first.
      $chapters = ['asking' => ['label' => RUN_STATES['asking'], 'groups' => []], 'working' => ['label' => RUN_STATES['working'], 'groups' => []], 'ended' => ['label' => 'Ended', 'groups' => []]];
      foreach ($runs as $r) {
          $ch = isset($chapters[$r['state']]) ? $r['state'] : 'ended'; // failed and stopped runs are ended too
          $key = $r['item'] !== '' ? $r['repo'] . '|' . $r['item'] : 'run|' . $r['id'];
          $chapters[$ch]['groups'][$key]['runs'][] = $r;
          $chapters[$ch]['groups'][$key]['active'] = max($chapters[$ch]['groups'][$key]['active'] ?? 0, $r['active']);
      }
    ?>
    <?php foreach ($chapters as $chKey => $chapter): ?>
    <?php
      $groups = $chapter['groups'];
      if ($groups === []) {
          continue;
      }
      uasort($groups, fn($a, $b) => $b['active'] <=> $a['active']);
    ?>
    <h3 class="overline run-chapter <?= $chKey ?>"><?= e($chapter['label']) ?> <small>(<?= array_sum(array_map(fn($g) => count($g['runs']), $groups)) ?>)</small></h3>
    <div class="run-grid">
      <?php foreach ($groups as $g): ?>
        <?php foreach (array_reverse($g['runs']) as $r): ?>
          <?php
            $rb = null;
            foreach ($blocks as $b) {
                if (dirname($b['todo'], 2) === $r['repo']) {
                    $rb = $b;
                }
            }
            $ri = $rb !== null && $r['item'] !== '' ? find_item($rb['todo'], $r['item']) : null;
            $title = $ri !== null ? (frontmatter($ri['file'])['title'] ?? $r['item']) : ($r['item'] !== '' ? $r['item'] : '/fodo:' . $r['cmd']);
          ?>
          <article class="card run-card cmd-<?= e($r['cmd']) ?> state-<?= e($r['state']) ?>">
            <div class="run-repo" title="<?= e($r['repo']) ?>">
              <?php if ($rb !== null): ?><a href="./?repo=<?= $rb['idx'] ?>"><?php if ($rb['icon'] !== null): ?><img class="favicon" src="<?= e($rb['icon']) ?>" alt="" width="16" height="16"><?php endif; ?><?= e($rb['repo']['name']) ?></a><?php else: ?><span><?= e(basename($r['repo'])) ?></span><?php endif; ?>
            </div>
            <div class="run-meta"><mark class="cmd"><?= e($r['cmd']) ?></mark><span class="run-state state-<?= e($r['state']) ?>"><i class="dot"></i><?= e(strtolower(RUN_STATES[$r['state']])) ?></span></div>
            <a class="title" href="/run?id=<?= e($r['id']) ?>"><?= e(short($title, 90)) ?></a>
            <p class="last"><?= e(run_last_text($r['dir'])) ?></p>
            <div class="run-foot"><span><?= e($r['model']) ?></span><time datetime="<?= e(date('c', $r['active'])) ?>" title="started <?= e(date('Y-m-d H:i', $r['started'])) ?>, last output <?= e(date('Y-m-d H:i', $r['active'])) ?>"><?= e(ago($r['active'])) ?></time></div>
          </article>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
  <?php endif; ?>
<?php elseif ($runView): ?>
  <p class="crumbs"><a href="/runs">&larr; all runs</a><?php if ($runBlock !== null): ?> · <a href="./?repo=<?= $runBlock['idx'] ?>"><?= e($runBlock['repo']['name']) ?></a><?php endif; ?></p>
  <?php $runTitle = $runItem !== null ? (frontmatter($runItem['file'])['title'] ?? $run['item']) : ($run['item'] !== '' ? $run['item'] : ''); ?>
  <article class="card run state-<?= e($run['state']) ?>">
    <div class="head">
      <h2><i class="dot state-<?= e($run['state']) ?>"></i>/fodo:<?= e($run['cmd']) ?><?= $runTitle !== '' ? ' · ' . e($runTitle) : '' ?></h2>
      <small><b class="run-state-label"><?= e(RUN_STATES[$run['state']]) ?></b> · model <?= e($run['model']) ?> · permissions <?= e($run['mode']) ?> · subagents <?= $run['subagents'] ? 'on' : 'off' ?> · started <?= e(ago($run['started'])) ?> · <code><?= e($run['dir']) ?>/out.jsonl</code></small>
    </div>
    <div class="body">
      <div class="run-log"><?= $runLog['html'] !== '' ? $runLog['html'] : '<p class="empty">no output yet</p>' ?></div>
      <?php if ($run['state'] === 'working'): ?>
        <p class="run-working"><span class="spinner"></span> Claude is working; this page reloads every 5 seconds.</p>
        <form method="post" action="/act" class="act"><?= token_field() ?><input type="hidden" name="do" value="stop"><input type="hidden" name="id" value="<?= e($run['id']) ?>"><button type="submit" class="btn-link">Stop this session</button></form>
      <?php else: ?>
        <?php $runRound = $runItem !== null ? q_open_round(q_load($runItem['file'])) : null; ?>
        <?php if ($run['state'] === 'asking' && $runRound !== null && $runBlock !== null): ?>
          <h3 class="overline">Claude needs your answer</h3>
          <?= render_rounds(q_load($runItem['file'])) ?>
          <?= render_question_form($runBlock['idx'], $runItem['base'], $runRound) ?>
        <?php else: ?>
          <?php if ($run['state'] === 'failed'): ?><p class="notice error">The session ended with an error.<?php $errTail = trim((string) @file_get_contents($run['dir'] . '/err.log', false, null, max(0, (int) @filesize($run['dir'] . '/err.log') - 600))); if ($errTail !== ''): ?> <code><?= e($errTail) ?></code><?php endif; ?></p><?php endif; ?>
          <form method="post" action="/act" class="message"><?= token_field() ?><input type="hidden" name="do" value="message"><input type="hidden" name="id" value="<?= e($run['id']) ?>">
            <label class="overline" for="msg">Send a message to this session</label>
            <textarea id="msg" name="text" rows="3" required placeholder="It continues the same conversation, for example: also rename that function"></textarea>
            <div class="actions"><button type="submit" class="btn">Send</button>
              <?php if ($runBlock !== null): ?><a class="btn-link" href="/diff?repo=<?= $runBlock['idx'] ?>">Changes in the working tree</a><?php endif; ?></div>
          </form>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </article>
<?php elseif ($askView): ?>
  <p class="crumbs"><a href="./?repo=<?= $pageBlock['idx'] ?>">&larr; <?= e($pageBlock['repo']['name']) ?></a></p>
  <?php $askDoc = q_load($pageItem['file']); $askRound = q_open_round($askDoc); ?>
  <article class="card ask">
    <div class="head"><h2>Questions · <?= e(frontmatter($pageItem['file'])['title'] ?? $pageItem['base']) ?></h2><small><code><?= e(q_sidecar($pageItem['base'])) ?></code> next to the item holds every round</small></div>
    <div class="body">
      <?= render_rounds($askDoc) ?>
      <?php if ($askRound !== null): ?>
        <?= render_question_form($pageBlock['idx'], $pageItem['base'], $askRound) ?>
      <?php elseif ($askDoc === null || $askDoc['rounds'] === []): ?>
        <p class="empty">No questions were asked about this item.</p>
      <?php else: ?>
        <p class="empty">No open questions.</p>
      <?php endif; ?>
    </div>
  </article>
<?php elseif ($editView): ?>
  <p class="crumbs"><a href="./?repo=<?= $pageBlock['idx'] ?>">&larr; <?= e($pageBlock['repo']['name']) ?></a></p>
  <?php
    $raw = str_replace("\r\n", "\n", (string) @file_get_contents($pageItem['file']));
    $editBody = $editState !== null ? $editState['body'] : (str_starts_with($raw, "---\n") && ($end = strpos($raw, "\n---\n", 3)) !== false ? ltrim(substr($raw, $end + 5), "\n") : $raw);
  ?>
  <?php if ($editState !== null): ?><p class="notice error"><?= e($editState['error']) ?></p><?php endif; ?>
  <article class="card edit">
    <div class="head"><h2>Edit · <?= e(frontmatter($pageItem['file'])['title'] ?? $pageItem['base']) ?></h2><small><code><?= e($pageItem['base']) ?></code> · the text below the frontmatter; the <code># heading</code> is the title</small></div>
    <div class="body">
      <form method="post" action="/act" class="edit"><?= token_field() ?>
        <input type="hidden" name="repo" value="<?= $pageBlock['idx'] ?>"><input type="hidden" name="item" value="<?= e($pageItem['base']) ?>"><input type="hidden" name="do" value="edit">
        <input type="hidden" name="hash" value="<?= e($editState !== null ? $editState['hash'] : sha1($raw)) ?>">
        <textarea name="body" rows="30" spellcheck="false" required><?= e($editBody) ?></textarea>
        <div class="actions"><button type="submit" class="btn">Save</button><a class="btn-link" href="./?repo=<?= $pageBlock['idx'] ?>">Cancel</a></div>
      </form>
    </div>
  </article>
<?php elseif ($diffView): ?>
  <p class="crumbs"><a href="./?repo=<?= $pageBlock['idx'] ?>">&larr; <?= e($pageBlock['repo']['name']) ?></a></p>
  <?php $diffWorking = run_working(dirname($pageBlock['todo'], 2)); ?>
  <article class="card diff">
    <div class="head"><h2>Changes · <?= e($pageBlock['repo']['name']) ?></h2><small>the working tree against the last commit (<code>git status --short</code>, <code>git diff HEAD</code>); read-only</small></div>
    <div class="body">
      <?php if (trim($diffStatus) === ''): ?>
        <p class="empty">Nothing changed since the last commit.</p>
      <?php else: ?>
        <h3 class="overline">Changed files</h3>
        <pre class="status"><?= e(rtrim($diffStatus)) ?></pre>
        <?php if ($diffWorking !== null): ?>
          <p class="needs-answer"><small>A session is working in this repo: </small><?= run_badge($diffWorking) ?></p>
        <?php else: ?>
          <form method="post" action="/act" class="act commit"><?= token_field() ?><input type="hidden" name="repo" value="<?= $pageBlock['idx'] ?>"><input type="hidden" name="do" value="commit">
            <input type="text" name="subject" placeholder="commit subject (empty: Claude writes one)">
            <label class="opt">version bump <select name="bump"><?php foreach (BUMPS as $key => $label): ?><option value="<?= e($key) ?>"><?= e($label) ?></option><?php endforeach; ?></select></label>
            <?= run_options('commit', $config) ?>
            <button type="submit" class="btn small">Commit</button>
          </form>
          <p class="hint">Runs <code>/fodo:commit</code>: stages everything, commits and tags; it never pushes.</p>
        <?php endif; ?>
        <h3 class="overline">Diff</h3>
        <?= trim($diffText) !== '' ? render_diff($diffText) : '<p class="empty">Only new, untracked files (listed above); they have no diff yet.</p>' ?>
        <?php if ($diffCut): ?><p class="empty">… the diff is longer than 400 KB; the rest is not shown.</p><?php endif; ?>
      <?php endif; ?>
    </div>
  </article>
<?php elseif ($detail !== null): ?>
  <p class="crumbs"><a href="<?= e($showAll ? './?all=1' : './') ?>">&larr; all repos</a></p>
  <article class="card repo-detail">
    <div class="head">
      <h2><?php if ($detail['icon'] !== null): ?><img class="favicon" src="<?= e($detail['icon']) ?>" alt="" width="24" height="24"><?php endif; ?><?= e($detail['repo']['name']) ?><?php if ($detail['ptype'] !== null): ?> <?= render_ptype($detail['ptype'], 18) ?><?php endif; ?> <span class="agent-slot" data-idx="<?= $detail['idx'] ?>"><?= render_agents($detail['agents']) ?></span></h2>
      <small><code><?= e($detail['repo']['path']) ?></code> · registered <?= e($detail['repo']['registered']) ?> · last seen <?= e($detail['repo']['last_seen']) ?><?php if ($detail['decisions'] > 0): ?> · <?= $detail['decisions'] ?> decision<?= $detail['decisions'] === 1 ? '' : 's' ?> in <code>docs/todo/decisions/</code><?php endif; ?></small>
      <p class="view-toggle"><?php $repoUrl = './?repo=' . $detail['idx']; $allParam = $showAll ? '&all=1' : ''; ?>
        <?php if ($tableView): ?><a href="<?= e($repoUrl . $allParam) ?>">Kanban view</a><?php else: ?><a href="<?= e($repoUrl . '&view=table' . $allParam) ?>">Table view</a><?php endif; ?></p>
    </div>
    <div class="body">
      <?php if ($tableView): ?>
        <?php foreach (['busy' => 'B', 'plan' => 'P', 'planned' => ''] + ($showAll ? ['someday' => 'S', 'done' => '', 'skipped' => ''] : []) as $stage => $prefix): ?>
          <h3 class="overline <?= e($stage) ?>"><?= e($stages[$stage]['label']) ?> <small>(<?= count($detail['data'][$stage]) ?>)</small></h3>
          <?= render_table($detail['data'][$stage], $prefix, $stage) ?>
        <?php endforeach; ?>
      <?php else: ?>
        <?php $detailRoot = dirname($detail['todo'], 2); $detailWorking = run_working($detailRoot); ?>
        <div class="repo-actions">
          <?php if ($detailWorking !== null): ?>
            <p class="needs-answer"><small>A session is working in this repo: </small><?= run_badge($detailWorking) ?></p>
          <?php else: ?>
            <form method="post" action="/act" class="act add"><?= token_field() ?><input type="hidden" name="repo" value="<?= $detail['idx'] ?>"><input type="hidden" name="do" value="add">
              <input type="text" name="text" required placeholder="new item: what should change, in your own words">
              <label class="opt" title="capture it without research; plan or start fills in the rest"><input type="checkbox" name="quick" value="1"> quick</label>
              <?= run_options('add', $config) ?>
              <button type="submit" class="btn small">Add item</button>
            </form>
          <?php endif; ?>
          <a class="btn-link" href="/diff?repo=<?= $detail['idx'] ?>">Changes &amp; commit</a>
        </div>
        <?= render_kanban($detail['data'], $stages, git_last_activity($detailRoot), $repoUrl . '&view=table&all=1', ['idx' => $detail['idx'], 'repo' => $detailRoot, 'config' => $config, 'working' => $detailWorking]) ?>
      <?php endif; ?>
    </div>
  </article>
<?php else: ?>
  <?php if ($blocks === []): ?>
    <article class="card"><div class="body">
      <p>No registered repos yet. Run <code>/fodo:list</code> inside a repo that uses <code>docs/todo/</code>.</p>
    </div></article>
  <?php else: ?>
    <?php
      // agents in repos without a busy item (or outside any registered repo) get their own rows
      $busyIdx = array_unique(array_map(fn($it) => $it['block']['idx'], $busyAll));
      $agentRows = [];
      foreach ($blocks as $b) {
          if ($b['agents'] !== [] && !in_array($b['idx'], $busyIdx, true)) {
              $agentRows[] = ['block' => $b, 'agents' => $b['agents'], 'label' => $b['repo']['name']];
          }
      }
      foreach ($agentsElsewhere as $sess) {
          $agentRows[] = ['block' => null, 'agents' => [$sess], 'label' => basename($sess['cwd'])];
      }
    ?>
    <article class="card busy-all" id="busy-all">
      <div class="body">
        <h3 class="overline busy">Busy — all repos <small>(<?= count($busyAll) ?>)</small>
          <?php if ($agentCount > 0): ?><small class="agent-count"><?= $agentCount ?> agent<?= $agentCount === 1 ? '' : 's' ?> running</small><?php endif; ?></h3>
        <?php if ($busyAll === [] && $agentRows === []): ?>
          <p class="empty">nothing in progress</p>
        <?php else: ?>
          <ul class="busy-all">
            <?php foreach ($busyAll as $it): ?>
              <li<?= waiting_cls($it) !== '' ? ' class="item-waiting"' : '' ?>>
                <a class="repo" href="./?repo=<?= $it['block']['idx'] ?>"><?php if ($it['block']['icon'] !== null): ?><img class="favicon" src="<?= e($it['block']['icon']) ?>" alt="" width="16" height="16"><?php endif; ?><?= e($it['block']['repo']['name']) ?><?= render_ptype($it['block']['ptype'], 14) ?></a>
                <?= render_agents($it['block']['agents']) ?>
                <mark class="stage-busy<?= waiting_cls($it) ?>"><?= e($it['id']) ?></mark>
                <a class="title" href="file://<?= e($it['file']) ?>" title="<?= e($it['title'] . ' — ' . $it['base']) ?>"><?= e(short($it['title'], 80)) ?></a><?= waiting_html($it) ?>
                <small class="type type-<?= e($it['type']) ?>"><?= e($it['type']) ?></small>
                <time datetime="<?= e(date('c', $it['activity']['ts'])) ?>" title="<?= e($it['activity']['why']) ?>"><?= e(ago($it['activity']['ts'])) ?></time>
              </li>
            <?php endforeach; ?>
            <?php foreach ($agentRows as $row): ?>
              <li class="agent-only">
                <?php if ($row['block'] !== null): ?>
                  <a class="repo" href="./?repo=<?= $row['block']['idx'] ?>"><?php if ($row['block']['icon'] !== null): ?><img class="favicon" src="<?= e($row['block']['icon']) ?>" alt="" width="16" height="16"><?php endif; ?><?= e($row['label']) ?></a>
                <?php else: ?>
                  <span class="repo" title="<?= e($row['agents'][0]['cwd']) ?>"><?= e($row['label']) ?></span>
                <?php endif; ?>
                <?= render_agents($row['agents']) ?>
                <span class="title"><?= $row['block'] !== null ? 'no busy item' : 'not a registered repo' ?></span>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    </article>
  <?php endif; ?>

  <?php if ($active !== []): ?>
    <section class="grid active">
      <?php foreach ($active as $b) echo render_card($b, $showAll); ?>
    </section>
  <?php endif; ?>
  <?php if ($active !== [] && ($idle !== [] || $empty !== [])): ?>
    <hr class="group-divider" title="repos without busy or plan items">
  <?php endif; ?>
  <?php if ($idle !== []): ?>
    <section class="grid idle">
      <?php foreach ($idle as $b) echo render_card($b, $showAll); ?>
    </section>
  <?php endif; ?>
  <?php if ($empty !== []): ?>
    <?php $emptyLabel = count($empty) . ' empty repo' . (count($empty) === 1 ? '' : 's'); ?>
    <p class="empty-toggle">
      <button type="button" class="btn-link" id="toggle-empty" aria-expanded="false" aria-controls="empty-repos"
              data-show="Show <?= e($emptyLabel) ?>" data-hide="Hide <?= e($emptyLabel) ?>">Show <?= e($emptyLabel) ?></button>
    </p>
    <section class="grid idle" id="empty-repos" title="repos with nothing in backlog, plan or busy" hidden>
      <?php foreach ($empty as $b) echo render_card($b, $showAll); ?>
    </section>
    <script>
      // show/hide the empty repos; the choice is remembered per browser
      (() => {
        const btn = document.getElementById('toggle-empty'), grid = document.getElementById('empty-repos');
        const set = open => {
          grid.hidden = !open;
          btn.setAttribute('aria-expanded', String(open));
          btn.textContent = open ? btn.dataset.hide : btn.dataset.show;
          try { localStorage.setItem('fodo.showEmpty', open ? '1' : '0'); } catch (e) {}
        };
        try { if (localStorage.getItem('fodo.showEmpty') === '1') set(true); } catch (e) {}
        btn.addEventListener('click', () => set(grid.hidden));
      })();
    </script>
  <?php endif; ?>

  <?php if ($missing !== []): ?>
    <article class="card warning"><div class="body">
      <h3 class="overline">Missing</h3>
      <p>Registered, but <code>docs/todo/</code> was not found. Run <code>/fodo:repos prune</code> to drop them.</p>
      <ul>
        <?php foreach ($missing as $m): ?>
          <li><?= e($m['name']) ?> — <code><?= e($m['path']) ?></code></li>
        <?php endforeach; ?>
      </ul>
    </div></article>
  <?php endif; ?>
<?php endif; ?>
</main>

<footer>
  fodo<?= $version !== '' ? ' v' . e($version) : '' ?> · <?= e(function_exists('posix_getpwuid') ? (posix_getpwuid(posix_geteuid())['name'] ?? get_current_user()) : get_current_user()) ?> @ <?= e(preg_replace('/\.local$/', '', php_uname('n'))) ?> · <?= count($blocks) ?> repo<?= count($blocks) === 1 ? '' : 's' ?> · generated <?= e(date('Y-m-d H:i')) ?>
</footer>
</body>
</html>
