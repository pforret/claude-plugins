<?php
/**
 * Question sidecars of the fodo plugin: <name>.json next to an item <name>.md holds every round of questions a
 * headless (dashboard-started) skill asked about that item, with the options and the answers taken.
 *
 * The one implementation for reading, validating, writing and querying them:
 *   - fodo.sh runs it as a command (ask, answer, send, questions) and keeps the item's `asking` field in step;
 *   - the dashboard includes it (require) and only reads; it writes through fodo.sh.
 *
 * Commands (php questions.php <command> <item.md> …):
 *   ask <item.md> <round.json>                  append the round as the next one, remove the round file
 *   answer <item.md> <id> [--pick <k>]… [--decide]   set/replace one answer of the open round (free text on stdin)
 *   send <item.md>                              close the open round (every question must have an answer)
 *   show <item.md>                              every round as readable text
 *   open <item.md>                              number of open questions; exit 0 while a round is open, else 1
 *   get <item.md> <id>                          the answer to one question; exit 1 when open or unknown
 *   json <item.md>                              the sidecar itself
 *   asking <item.md>                            number of questions in the open round (0 when none); for fodo.sh
 *   touch <item.md>                             rewrite the sidecar (after a rename of the item); no-op without one
 *
 * Format: {"item": "<name>.md", "rounds": [{"round": 1, "skill": "plan", "asked": "<date>", "sent": "<date>"|null,
 *   "questions": [{"id": "1.1", "kind": "one"|"many"|"text", "question": "…", "options": [{"label", "note",
 *   "recommended"}], "answer": null | {"picked": ["<label>"], "text": "…", "decide": false}}]}]}
 * A round is open while "sent" is null (at most one per item); a question is open while "answer" is null.
 */
declare(strict_types=1);

const Q_KINDS = ['one', 'many', 'text'];

/** thrown for everything the caller did wrong; the message is shown as is */
final class QuestionError extends RuntimeException
{
}

/** path of the sidecar of an item file */
function q_sidecar(string $item): string
{
    return (string) preg_replace('/\.md$/', '', $item) . '.json';
}

/**
 * the sidecar of an item, or null when it has none
 * @return array{item:string,rounds:list<array<string,mixed>>}|null
 */
function q_load(string $item): ?array
{
    $file = q_sidecar($item);
    if (!is_file($file)) {
        return null;
    }
    $doc = json_decode((string) file_get_contents($file), true);
    if (!is_array($doc) || !is_array($doc['rounds'] ?? null)) {
        throw new QuestionError('not a question file: ' . $file);
    }
    $doc['rounds'] = array_values(array_filter($doc['rounds'], fn($r) => is_array($r) && is_array($r['questions'] ?? null)));
    return $doc;
}

/** write the sidecar atomically (temp file + rename), pretty-printed so git diffs stay readable */
function q_save(string $item, array $doc): void
{
    $file = q_sidecar($item);
    $doc = ['item' => basename($item), 'rounds' => array_values($doc['rounds'])];
    $json = json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
    $tmp = $file . '.tmp.' . getmypid();
    if (file_put_contents($tmp, $json, LOCK_EX) === false || !rename($tmp, $file)) {
        @unlink($tmp);
        throw new QuestionError('could not write ' . $file);
    }
}

/** index of the open round (sent is null), or null */
function q_open_index(?array $doc): ?int
{
    foreach ($doc['rounds'] ?? [] as $i => $r) {
        if (($r['sent'] ?? null) === null) {
            return $i;
        }
    }
    return null;
}

/** the open round, or null */
function q_open_round(?array $doc): ?array
{
    $i = q_open_index($doc);
    return $i === null ? null : $doc['rounds'][$i];
}

/** number of questions of a round that have no answer yet */
function q_unanswered(array $round): int
{
    return count(array_filter($round['questions'], fn($q) => ($q['answer'] ?? null) === null));
}

/** one line of text: newlines and tabs become spaces, trimmed */
function q_line(mixed $s): string
{
    return trim((string) preg_replace('/\s+/u', ' ', is_scalar($s) ? (string) $s : ''));
}

/**
 * check a round handed over by a skill and return its questions in stored form
 * @return array{skill:string,questions:list<array<string,mixed>>}
 */
function q_check_round(mixed $in): array
{
    if (!is_array($in) || !is_array($in['questions'] ?? null) || $in['questions'] === [] || !array_is_list($in['questions'])) {
        throw new QuestionError('bad round: expected {"skill": "<skill>", "questions": [ … ]} with at least one question');
    }
    $errors = [];
    $out = [];
    foreach ($in['questions'] as $i => $q) {
        $n = 'question ' . ($i + 1) . ': ';
        if (!is_array($q)) {
            $errors[] = $n . 'must be an object';
            continue;
        }
        $kind = is_string($q['kind'] ?? null) ? $q['kind'] : '';
        $text = q_line($q['question'] ?? '');
        $opts = $q['options'] ?? [];
        if (!in_array($kind, Q_KINDS, true)) {
            $errors[] = $n . 'kind must be one, many or text';
        }
        if ($text === '') {
            $errors[] = $n . 'question is empty';
        }
        if (!is_array($opts) || !array_is_list($opts)) {
            $errors[] = $n . 'options must be a list';
            continue;
        }
        $options = [];
        $recommended = 0;
        foreach ($opts as $o) {
            $label = is_array($o) ? q_line($o['label'] ?? '') : '';
            if ($label === '') {
                $errors[] = $n . 'every option needs a label';
                continue;
            }
            if (in_array($label, array_column($options, 'label'), true)) {
                $errors[] = $n . 'option "' . $label . '" appears twice';
                continue;
            }
            $opt = ['label' => $label, 'note' => q_line($o['note'] ?? '')];
            if (($o['recommended'] ?? false) === true) {
                $opt['recommended'] = true;
                $recommended++;
            }
            $options[] = $opt;
        }
        if ($kind === 'text' && $opts !== []) {
            $errors[] = $n . 'a text question has no options';
        }
        if (($kind === 'one' || $kind === 'many') && count($opts) < 2) {
            $errors[] = $n . 'a ' . $kind . ' question needs at least two options';
        }
        if ($recommended > 1) {
            $errors[] = $n . 'at most one option can be recommended';
        }
        usort($options, fn($a, $b) => (int) isset($b['recommended']) <=> (int) isset($a['recommended'])); // stable: recommended first
        $out[] = ['kind' => $kind, 'question' => $text, 'options' => $options];
    }
    if ($errors !== []) {
        throw new QuestionError(implode("\n", $errors));
    }
    return ['skill' => q_line($in['skill'] ?? ''), 'questions' => $out];
}

/** append the round in $roundFile to the item's sidecar and remove the round file; returns the number of questions */
function q_ask(string $item, string $roundFile): int
{
    if (!is_file($roundFile)) {
        throw new QuestionError('round file not found: ' . $roundFile);
    }
    $in = json_decode((string) file_get_contents($roundFile), true);
    if ($in === null) {
        throw new QuestionError('bad round: ' . $roundFile . ' is not valid JSON (' . json_last_error_msg() . ')');
    }
    $round = q_check_round($in);
    $doc = q_load($item) ?? ['rounds' => []];
    if (q_open_index($doc) !== null) {
        throw new QuestionError('a round is still open for this item; it must be answered and sent first');
    }
    $r = count($doc['rounds']) + 1;
    $questions = [];
    foreach ($round['questions'] as $i => $q) {
        $questions[] = ['id' => $r . '.' . ($i + 1)] + $q + ['answer' => null];
    }
    $doc['rounds'][] = ['round' => $r, 'skill' => $round['skill'], 'asked' => date('Y-m-d'), 'sent' => null, 'questions' => $questions];
    q_save($item, $doc);
    @unlink($roundFile);
    return count($questions);
}

/**
 * set or replace the answer of one question of the open round
 * @param list<int> $picks 1-based option numbers
 */
function q_answer(string $item, string $id, array $picks, bool $decide, string $text): void
{
    $doc = q_load($item);
    $id = ltrim($id, 'Qq');
    foreach ($doc['rounds'] ?? [] as $ri => $round) {
        foreach ($round['questions'] as $qi => $q) {
            if (($q['id'] ?? '') !== $id) {
                continue;
            }
            if (($round['sent'] ?? null) !== null) {
                throw new QuestionError('question ' . $id . ' belongs to a round that was already sent');
            }
            $kind = $q['kind'];
            $text = q_line($text);
            $picks = array_values(array_unique($picks));
            $labels = [];
            foreach ($picks as $k) {
                if (!isset($q['options'][$k - 1])) {
                    throw new QuestionError('question ' . $id . ' has no option ' . $k);
                }
                $labels[] = $q['options'][$k - 1]['label'];
            }
            if ($decide) {
                $labels = [];
                $text = '';
            } elseif ($kind === 'text' && $labels !== []) {
                throw new QuestionError('question ' . $id . ' is a text question: no option can be picked');
            } elseif ($kind === 'one' && count($labels) > 1) {
                throw new QuestionError('question ' . $id . ' takes exactly one option');
            } elseif ($labels === [] && $text === '') {
                throw new QuestionError('question ' . $id . ': give a pick, a text or --decide');
            }
            $doc['rounds'][$ri]['questions'][$qi]['answer'] = ['picked' => $labels, 'text' => $text, 'decide' => $decide];
            q_save($item, $doc);
            return;
        }
    }
    throw new QuestionError('no question ' . $id . ' for this item');
}

/** close the open round; every question must have an answer */
function q_send(string $item): void
{
    $doc = q_load($item);
    $i = q_open_index($doc);
    if ($i === null) {
        throw new QuestionError('no open round for this item');
    }
    $open = q_unanswered($doc['rounds'][$i]);
    if ($open > 0) {
        throw new QuestionError($open . ' question' . ($open === 1 ? ' is' : 's are') . ' still open in round ' . $doc['rounds'][$i]['round']);
    }
    $doc['rounds'][$i]['sent'] = date('Y-m-d');
    q_save($item, $doc);
}

/** the answer of a question as text lines: picked labels, then the free text, or "you decide" */
function q_answer_lines(array $q): array
{
    $a = $q['answer'] ?? null;
    if (!is_array($a)) {
        return [];
    }
    if (($a['decide'] ?? false) === true) {
        return ['you decide'];
    }
    $lines = array_values(array_filter($a['picked'] ?? [], 'is_string'));
    if (($a['text'] ?? '') !== '') {
        $lines[] = (string) $a['text'];
    }
    return $lines;
}

/** every round as readable text (what a resumed skill reads) */
function q_text(?array $doc): string
{
    if ($doc === null || $doc['rounds'] === []) {
        return "no questions\n";
    }
    $out = '';
    foreach ($doc['rounds'] as $r) {
        $n = count($r['questions']);
        $state = ($r['sent'] ?? null) !== null ? 'sent ' . $r['sent'] : 'open, ' . ($n - q_unanswered($r)) . ' of ' . $n . ' answered';
        $out .= 'Round ' . $r['round'] . ' (' . ($r['skill'] ?: '?') . ', asked ' . $r['asked'] . '): ' . $state . "\n";
        foreach ($r['questions'] as $q) {
            $a = $q['answer'] ?? null;
            $out .= '  Q' . $q['id'] . ' (' . $q['kind'] . '): ' . $q['question'] . "\n";
            foreach ($q['options'] as $o) {
                $taken = is_array($a) && in_array($o['label'], $a['picked'] ?? [], true);
                $out .= '    [' . ($taken ? 'x' : ' ') . '] ' . $o['label'] . (isset($o['recommended']) ? ' (Recommended)' : '') . ($o['note'] !== '' ? ': ' . $o['note'] : '') . "\n";
            }
            if (!is_array($a)) {
                $out .= "    answer: (open)\n";
            } elseif (($a['decide'] ?? false) === true) {
                $out .= "    answer: you decide (use your recommendation and record it as a default)\n";
            } else {
                $out .= '    answer: ' . implode(', ', $a['picked'] ?? []) . (($a['text'] ?? '') !== '' ? (($a['picked'] ?? []) !== [] ? ' | text: ' : '') . $a['text'] : '') . "\n";
            }
        }
    }
    return $out;
}

/** the question with this id, or null */
function q_find(?array $doc, string $id): ?array
{
    $id = ltrim($id, 'Qq');
    foreach ($doc['rounds'] ?? [] as $r) {
        foreach ($r['questions'] as $q) {
            if (($q['id'] ?? '') === $id) {
                return $q;
            }
        }
    }
    return null;
}

/** command line entry; returns the exit code */
function q_main(array $argv): int
{
    $cmd = $argv[1] ?? '';
    $item = $argv[2] ?? '';
    $usage = "usage: questions.php ask <item.md> <round.json> | answer <item.md> <id> [--pick <k>]… [--decide] | send|show|open|json|asking|touch <item.md> | get <item.md> <id>\n";
    if ($cmd === '' || $item === '') {
        fwrite(STDERR, $usage);
        return 1;
    }
    if (!is_file($item) || !str_ends_with($item, '.md')) {
        fwrite(STDERR, 'not an item file: ' . $item . "\n");
        return 1;
    }
    try {
        switch ($cmd) {
            case 'ask':
                $n = q_ask($item, $argv[3] ?? '');
                echo $n . ' question' . ($n === 1 ? '' : 's') . ' stored in ' . q_sidecar($item) . "; end your turn now, the user answers in the dashboard\n";
                return 0;
            case 'answer':
                $id = $argv[3] ?? '';
                $picks = [];
                $decide = false;
                for ($i = 4; $i < count($argv); $i++) {
                    if ($argv[$i] === '--decide') {
                        $decide = true;
                    } elseif ($argv[$i] === '--pick' && ctype_digit($argv[$i + 1] ?? '')) {
                        $picks[] = (int) $argv[++$i];
                    } else {
                        fwrite(STDERR, $usage);
                        return 1;
                    }
                }
                $text = function_exists('posix_isatty') && posix_isatty(STDIN) ? '' : (string) stream_get_contents(STDIN);
                q_answer($item, $id, $picks, $decide, $text);
                return 0;
            case 'send':
                q_send($item);
                return 0;
            case 'show':
                echo q_text(q_load($item));
                return 0;
            case 'json':
                $file = q_sidecar($item);
                echo is_file($file) ? (string) file_get_contents($file) : "{}\n";
                return 0;
            case 'open':
                $round = q_open_round(q_load($item));
                echo($round === null ? 0 : q_unanswered($round)), "\n";
                return $round === null ? 1 : 0;
            case 'asking':
                $round = q_open_round(q_load($item));
                echo($round === null ? 0 : count($round['questions'])), "\n";
                return 0;
            case 'get':
                $q = q_find(q_load($item), $argv[3] ?? '');
                if ($q === null) {
                    fwrite(STDERR, 'no question ' . ($argv[3] ?? '') . " for this item\n");
                    return 1;
                }
                $lines = q_answer_lines($q);
                if ($lines === []) {
                    fwrite(STDERR, 'question ' . $q['id'] . " is still open\n");
                    return 1;
                }
                echo implode("\n", $lines), "\n";
                return 0;
            case 'touch':
                $doc = q_load($item);
                if ($doc !== null) {
                    q_save($item, $doc);
                }
                return 0;
        }
    } catch (QuestionError | JsonException $e) {
        fwrite(STDERR, $e->getMessage() . "\n");
        return 1;
    }
    fwrite(STDERR, $usage);
    return 1;
}

// run only as a command; the dashboard includes this file for the functions
if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    exit(q_main($argv));
}
