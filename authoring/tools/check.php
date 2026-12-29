<?php
// Run by check.sh in a throwaway container (no web server, no database). Renders every version of each
// question in the real engine, scores the keyed answer (must be full credit) and blank and wrong answers
// (must be zero).
//   php check.php <work dir> [--dump] [--blind] [--report] [ID or prefix ...]
// --blind writes review/blind.txt (questions without keys) and review/keys.txt for compare.py.
if (PHP_SAPI !== 'cli') {
    exit;
}
// The harness loads one library for every question, so give it an empty one and load stats by hand: a
// question may then use stats functions only if it asks for the library, as in the app.
define('SIM_NAME', 'sagecell');
require dirname(__DIR__, 2) . '/tests/sim_engine.php';
$coreMacros = $GLOBALS['allowedmacros'];
require_once dirname(__DIR__, 2) . '/assessment/libs/stats.php';
$statsMacros = $GLOBALS['allowedmacros'];
require __DIR__ . '/parse.php';
require __DIR__ . '/answer_check.php';
require __DIR__ . '/interactive.php';
require __DIR__ . '/chemistry.php';
$_SESSION['mathdisp'] = $_SESSION['userprefs']['mathdisp'] = 9;

$args = array_slice($argv, 1);
$work = rtrim((string)array_shift($args), '/');
seedRequirePreflight($work);
$dump = in_array('--dump', $args, true);
$reader = in_array('--reader', $args, true);
$blind = $reader || in_array('--blind', $args, true);
$report = !$reader && ($blind || in_array('--report', $args, true));
$only = array_values(array_diff($args, ['--dump', '--blind', '--report', '--reader']));
$responses = $reader ? json_decode(stream_get_contents(STDIN), true, 32, JSON_THROW_ON_ERROR) : [];
if (!is_array($responses) || ($reader && (!$responses || $dump))) {
    throw new RuntimeException('reader comparison needs independent response rows');
}
$readerScores = $teacherRefs = [];
$inputDigest = seedInputDigest($work);
$results = [];
$manifest = seedManifest($work);
$warnings = [];
set_error_handler(function ($no, $msg, $file, $line) use (&$warnings) {
    if (str_contains($file, "eval()'d")) {
        $warnings[] = "$msg (question code line $line)";
    }
    return true;
});

// strip_tags treats a less-than sign in AsciiMath as the start of a tag.
// Keep the inequality and everything after it in the independent reader's copy.
function protectInequalities(string $html): string {
    $html = preg_replace_callback('/`[^`\n]*`/', static function ($m) {
        return str_replace('<', '&lt;', $m[0]);
    }, $html);
    return preg_replace('/<(?=[=\d.\s+\-])/', '&lt;', $html);
}

function norm(string $html): string {
    $html = protectInequalities(visibleMarkup($html));
    $html = preg_replace('~<(br|/p|/li|/tr|/div|/caption|/h[1-6])\b[^>]*>~i', ' ', $html);
    return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8')));
}

// The interval editor and its linked sketch support only symmetric curves.
function validRulerCurve(DOMElement $graph): bool {
    if ($graph->getAttribute('data-kind') === 't') {
        return plotValue($graph, 'data-df') > 0;
    }
    $n = plotValue($graph, 'data-n', 1);
    return $graph->getAttribute('data-kind') === 'normal' && plotValue($graph, 'data-mean', 0) !== null
        && plotValue($graph, 'data-sd', 1) > 0 && $n >= 1 && floor($n) == $n;
}

// [name => [value => label]] for radios, checkboxes, pull-downs and matching rows.
function inputs(string $html): array {
    $html = visibleMarkup($html);
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>');
    $xp = new DOMXPath($dom);
    $out = [];
    foreach ($xp->query('//input[@type="radio" or @type="checkbox"]') as $in) {
        $name = preg_replace('/\[\d+\]$/', '', $in->getAttribute('name'));
        $label = $xp->query('//label[@for="' . $in->getAttribute('id') . '"]')->item(0);
        $out[$name][$in->getAttribute('value')] = $label ? norm($dom->saveHTML($label)) : '';
    }
    foreach ($xp->query('//select') as $sel) {
        foreach ($xp->query('.//option', $sel) as $o) {
            if ($o->getAttribute('value') !== '-' && $o->getAttribute('value') !== '') {
                $out[$sel->getAttribute('name')][$o->getAttribute('value')] = norm($dom->saveHTML($o));
            }
        }
    }
    // Every matching grid has its own lettered list, possibly split across columns.
    // Keep the choice text under the part name and the letters under the row names.
    foreach ($xp->query('//span[@class="matchletter"]') as $letter) {
        $group = $xp->query('ancestor::div[starts-with(@id, "qnwrap")][1]', $letter)->item(0);
        if (!$group) {
            continue;
        }
        $item = $letter->parentNode;
        $item->removeChild($letter);
        $out['qn' . substr($group->getAttribute('id'), 6)][] = norm($dom->saveHTML($item));
    }
    return $out;
}

// What a reader sees: graphs become their text alternative, so keys can be checked from text alone.
function textView(string $html, bool $numberBoxes = false): string {
    $html = visibleMarkup($html);
    // A program is evidence for the student. Preserve line breaks, spaces and
    // literal comparison operators. Don't carry UI or hidden scripts into a packet.
    $html = preg_replace('~<(script|style)\b[^>]*>.*?</\1>~is', '', $html);
    $code = [];
    $html = preg_replace_callback('~<pre\b[^>]*>(.*?)</pre>~is', static function ($m) use (&$code) {
        $key = "\x1d" . count($code) . "\x1d";
        $code[$key] = html_entity_decode(strip_tags(preg_replace('~<br\s*/?>~i', "\n", $m[1])), ENT_QUOTES, 'UTF-8');
        return "\n$key\n";
    }, $html);
    $html = protectInequalities($html);
    // Calculated answer boxes include a Preview button and a screen-reader label.
    $html = preg_replace('~<button\b[^>]*\bid="pbtn\d+"[^>]*>.*?</button>\s*(?:&nbsp;)?~is', ' ', $html);
    $html = preg_replace('~<img\b[^>]*\balt=(["\x27])(.*?)\1[^>]*>~is', ' [image: $2] ', $html);
    $html = preg_replace('~<embed\b.*?/>~is', ' [graph] ', $html);
    // Fields in tables may be presented in a different order than the graded parts.
    $html = preg_replace_callback('~<input[^>]*type="?text"?[^>]*>~i', static function ($m) use ($numberBoxes) {
        if ($numberBoxes && preg_match('/\bname="?qn1(\d{3})\b/', $m[0], $name)) {
            return ' [part ' . ((int)$name[1] + 1) . '] ____ ';
        }
        return ' ____ ';
    }, $html);
    $html = preg_replace('~<textarea\b.*?</textarea>~is', ' [written response] ', $html);
    $html = preg_replace('~<select\b.*?</select>~is', ' [pick] ', $html);
    $html = preg_replace('~<input[^>]*type="?radio"?[^>]*>~i', ' ( ) ', $html);
    $html = preg_replace('~<input[^>]*type="?checkbox"?[^>]*>~i', ' [ ] ', $html);
    $html = preg_replace('~</t[dh]>~i', ' | ', $html);
    $html = preg_replace('~<(br|/p|/li|/tr|/div|/caption|/table|/h[1-6])\b[^>]*>~i', "\n", $html);
    $text = html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8');
    return strtr(trim(preg_replace(['/[ \t]+/', '/\n\s*\n+/'], [' ', "\n"], $text)), $code);
}

function show(array $row, int $seed, bool $keys = true): array {
    global $DBH;
    $a = new AssessStandalone($DBH);
    $a->setQuestionData(1, $row);
    $a->setState(engineState($seed));
    return [$a, $a->displayQuestion(0, ['printformat' => true, 'hideans' => true, 'includeans' => $keys,
        'showallparts' => true, 'showhints' => 0])];
}

// Keep the blind rendering separate. Render help through the same release
// settings a student encounters on the initial try and two subsequent tries.
function checkPracticeHelp(array $row, int $seed, int $help, array $wrong): void {
    global $DBH;
    $a = new AssessStandalone($DBH);
    $a->setQuestionData(1, $row);
    $a->setState(engineState($seed));
    $tries = ($help & 1) ? 2 : 0;
    for ($i = 0; $i <= $tries; $i++) {
        if ($i > 0) {
            $_POST = [];
            foreach ($wrong as $posts) {
                $_POST += $posts[0];
            }
            $score = $a->scoreQuestion(0);
            $_POST = [];
            if (!empty($score['errors'])) {
                throw new RuntimeException("error scoring practice try $i: " . json_encode($score['errors']));
            }
        }
        $out = $a->displayQuestion(0, ['showhints' => $help, 'showans' => false]);
        $try = $i + 1;
        if (!empty($out['errors'])) {
            throw new RuntimeException("error rendering try $try: " . json_encode($out['errors']));
        }
        if (str_contains($out['html'], 'class="dsbtn"') || str_contains($out['html'], 'stem-walkthrough')) {
            throw new RuntimeException("detailed solution visible before answer release on try $try");
        }
        if (preg_match('/\$[A-Za-z_]\w*|Invalid variable/', norm($out['html']), $bad)) {
            throw new RuntimeException("unresolved variable on try $try: {$bad[0]}");
        }
    }
    if ($row['solution'] !== '') {
        $out = $a->displayQuestion(0, ['showhints' => 0, 'showans' => true]);
        $solution = $a->getQuestion()->getSolutionContent();
        if (!empty($out['errors']) || !str_contains($out['html'], 'class="dsbtn"') || norm($solution) === ''
            || preg_match('/\$[A-Za-z_]\w*|Invalid variable/', norm($solution))) {
            throw new RuntimeException('SOLUTION did not render with the released answers');
        }
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?><div>' . $solution . '</div>');
        $xp = new DOMXPath($dom);
        if ($xp->query('//input | //select | //textarea | //button | //form | //script')->length) {
            throw new RuntimeException('SOLUTION must be read-only after variable substitution');
        }
        foreach ($xp->query('//div[contains(concat(" ", normalize-space(@class), " "), " stem-curve-pair ")]') as $pair) {
            if (!validCurvePair($xp, $pair)) {
                throw new RuntimeException('SOLUTION needs two labeled normal curves with valid scales, cuts and alternative text');
            }
        }
    }
}

$letter = fn(int $i) => chr(97 + $i);
$files = glob("$work/q/*.q");
$positions = array_flip(array_keys($manifest));
usort($files, static function ($a, $b) use ($positions) {
    $x = $positions[basename($a, '.q')] ?? PHP_INT_MAX;
    $y = $positions[basename($b, '.q')] ?? PHP_INT_MAX;
    return ($x <=> $y) ?: strnatcmp($a, $b);
});
$unmatched = array_fill_keys($only, true);
$failed = $warned = $checked = 0;
$blindText = $keyFile = '';
foreach ($files as $file) {
    $id = basename($file, '.q');
    $matches = array_filter($only, fn($p) => str_starts_with($id, $p));
    if ($only && !$matches) {
        continue;
    }
    foreach ($matches as $prefix) unset($unmatched[$prefix]);
    $checked++;
    $errors = $notes = $byPart = $longest = $seen = $tests = [];
    try {
        $q = seedParse($file, $manifest);
    } catch (RuntimeException $e) {
        echo "FAIL $id: {$e->getMessage()}\n";
        $results[$id] = ['errors' => [$e->getMessage()], 'warnings' => [], 'tests' => []];
        $failed++;
        continue;
    }
    $GLOBALS['allowedmacros'] = preg_match('/loadlibrary\s*\(\s*["\']stats/', $q['CONTROL']) ? $statsMacros : $coreMacros;
    if ($dump) {
        echo "\n######## $id · {$q['TITLE']} ({$q['TYPE']}, {$q['versions']} versions)\n";
    }
    for ($v = 0; $v < $q['versions']; $v++) {
        $control = preg_replace('/^\s*\$v\s*=\s*rand\([^)]*\).*$/m', '$v = ' . $v, $q['CONTROL']);
        $row = ['id' => 1, 'qtype' => $q['TYPE'], 'qtext' => $q['QTEXT'], 'control' => $control, 'qcontrol' => '',
            'answer' => '', 'solution' => $q['SOLUTION'], 'solutionopts' => $q['solutionopts'], 'extref' => $q['extref'], 'hasimg' => 0, 'ownerid' => 1,
            'license' => 1, 'userights' => 0, 'deleted' => 0, 'a11yalt' => 0, 'a11yalttype' => 0, 'avgtime' => 0,
            'broken' => 0, 'lastmoddate' => 0, 'description' => $q['TITLE']];
        foreach ([11, 4242] as $seed) {
            $at = "version $v seed $seed";
            $warnings = [];
            $_POST = [];
            try {
                ob_start();
                [$engine, $r] = show($row, $seed);
                $noise = trim(ob_get_clean());
            } catch (Throwable $e) {
                ob_get_level() && ob_end_clean();
                $errors[] = "$at: " . $e->getMessage();
                break 2;
            }
            $html = (string)($r['html'] ?? '');
            foreach (array_merge((array)($r['errors'] ?? []), $engine->getQuestion()->getErrors(), $warnings, $noise ? [$noise] : []) as $e) {
                $errors[] = "$at: " . trim(strip_tags(is_string($e) ? $e : json_encode($e)));
            }
            $view = textView($html);
            // A leftover variable name; money is written as \$ in the source and shows as "$12".
            if (preg_match('/\$[A-Za-z_]\w*|\{\$/', $view, $m)) {
                $errors[] = "$at: unresolved variable {$m[0]}";
            }
            if (str_contains($view, 'Invalid variable')) {
                $errors[] = "$at: the engine printed Invalid variable in the question";
            }
            $ans = $r['jsparams']['ans'] ?? [];
            try {
                $types = renderedParts($q, $r['jsparams'] ?? [], $html);
            } catch (RuntimeException $e) {
                $errors[] = "$at: " . $e->getMessage();
                break 2;
            }
            $opts = inputs($html);
            $key = $wrong = $keyText = $blindKey = $choicesShown = $numeric = $manual = [];
            if (!$types || array_diff($types, SEED_PART_TYPES)) {
                $errors[] = "$at: missing or unsupported part types";
                break 2;
            }
            foreach ($types as $i => $type) {
                $name = 'qn' . ($q['TYPE'] === 'multipart' ? 1000 + $i : 0);
                if (!str_contains($html, $name)) {
                    $errors[] = "$at: part " . ($i + 1) . " has no answer box in the question text";
                    continue;
                }
                if ($type === 'essay') {
                    $keyText[$i] = 'teacher-graded';
                    $manual[$i] = $name;
                    continue;
                }
                $a = $ans[$i] ?? null;
                if ($a === null || $a === '') {
                    $errors[] = "$at: part " . ($i + 1) . " has no keyed answer";
                    continue;
                }
                $labels = $opts[$name] ?? [];
                if ($type === 'choices' || $type === 'multans') {
                    if (count($labels) < 2 || count(array_unique($labels)) !== count($labels) || in_array('', $labels, true)) {
                        $errors[] = "$at: part " . ($i + 1) . " options empty or duplicated: " . json_encode(array_values($labels), JSON_UNESCAPED_UNICODE);
                        continue;
                    }
                    $choicesShown[$i] = array_values($labels);
                }
                if ($type === 'choices') {
                    $want = norm(preg_replace('/^\s*[A-Z]{1,2}:\s*/', '', (string)$a));
                    $val = array_search($want, $labels, true);
                    if ($val === false) {
                        $errors[] = "$at: part " . ($i + 1) . " cannot find keyed option '$want'";
                        continue;
                    }
                    $key[$i] = [$name => (string)$val];
                    $keyText[$i] = $want;
                    $blindKey[$i] = $letter(array_search((string)$val, array_map('strval', array_keys($labels)), true));
                    $others = array_diff_key($labels, [$val => true]);
                    $next = max(array_map('mb_strlen', $others));
                    if (mb_strlen($want) > 1.3 * $next && mb_strlen($want) - $next > 15) {
                        $longest[$i] = ($longest[$i] ?? 0) + 1;
                    }
                    foreach (array_keys($others) as $other) {
                        $wrong[$i][] = [$name => (string)$other];
                    }
                } elseif ($type === 'multans') {
                    // Zero is a valid outcome, including when it is the only one selected.
                    $want = array_values(array_filter(array_map('norm', preg_split('~<br\s*/?>~i', (string)$a)), 'strlen'));
                    $sel = [];
                    foreach ($want as $w) {
                        $val = array_search($w, $labels, true);
                        if ($val === false) {
                            $errors[] = "$at: part " . ($i + 1) . " cannot find keyed option '$w'";
                        } else {
                            $sel[$val] = (string)$val;
                        }
                    }
                    $key[$i] = [$name => $sel];
                    sort($want);
                    $keyText[$i] = implode(' + ', $want);
                    $picked = [];
                    foreach (array_keys(array_values($labels)) as $n) {
                        if (isset($sel[array_keys($labels)[$n]])) {
                            $picked[] = $letter($n);
                        }
                    }
                    $blindKey[$i] = implode(',', $picked);
                    // Invert every checkbox, so even a partial-credit scorer must award zero.
                    $opposite = array_diff_key($labels, $sel);
                    if ($opposite) {
                        $wrong[$i][] = [$name => array_combine(array_keys($opposite), array_map('strval', array_keys($opposite)))];
                    } else {
                        $errors[] = "$at: select-all needs at least one distractor";
                    }
                } elseif ($type === 'matching') {
                    $letters = preg_split('/\s+/', trim(strip_tags((string)$a)));
                    $post = $rot = $shown = $inOrder = [];
                    $n = 0;
                    preg_match_all('~<label for="' . $name . '-(\d+)">(.*?)</label>~s', $html, $rows);
                    foreach ($letters as $rowNumber => $l) {
                        $val = ord($l) - 97;
                        $post["$name-$rowNumber"] = (string)$val;
                        $n = max($n, count($opts["$name-$rowNumber"] ?? []));
                        $pos = array_search((string)$rowNumber, $rows[1], true);
                        $shown[] = norm($rows[2][$pos] ?? '?') . ' -> ' . ($labels[$val] ?? $l);
                        $inOrder[$pos === false ? $rowNumber : $pos] = $l;
                    }
                    ksort($inOrder);
                    foreach ($post as $k => $val) {
                        $rot[$k] = (string)(($val + 1) % max(1, $n));
                    }
                    $key[$i] = $post;
                    sort($shown);
                    $keyText[$i] = implode('; ', $shown);
                    $blindKey[$i] = implode(',', $inOrder);
                    $wrong[$i][] = $rot;
                } elseif (in_array($type, ['numfunc', 'interval', 'calcinterval', 'chemeqn'], true)) {
                    // The engine adds AsciiMath delimiters, and renders interval U as uu.
                    // Decode entities *after* removing markup so '<' in a relation survives.
                    $value = trim(norm((string)$a), " \t\n\r\x60");
                    if ($type === 'calcinterval') $value = str_replace('uu', 'U', $value);
                    $keyText[$i] = $blindKey[$i] = $value;
                    $key[$i] = [$name => $value];
                    $bad = alternativeProbe($type, $value);
                    $wrong[$i][] = [$name => $bad];
                } else {
                    $value = html_entity_decode(strip_tags((string)$a), ENT_QUOTES, 'UTF-8');
                    $first = trim(preg_split('/\s+(?:or|\*or\*)\s+/', $value)[0]);
                    // prettyreal() inserts thousands separators and preserves
                    // trailing zeros needed by exact reqdecimals/reqsigfigs.
                    if ($type === 'number' && preg_match('/^[+-]?\d{1,3}(?:,\d{3})+(?:\.\d+)?$/D', $first)) {
                        $first = str_replace(',', '', $first);
                    }
                    $key[$i] = [$name => $first];
                    $keyText[$i] = $blindKey[$i] = $value;
                    if ($type !== 'string') {
                        $numeric[$i] = [$name, $first];
                    }
                    if ($type === 'string') {
                        $wrong[$i][] = [$name => alternativeProbe('string', $value)];
                    } else {
                        $num = is_numeric(str_replace(',', '', $first)) ? (float)str_replace(',', '', $first) : null;
                        $wrong[$i][] = [$name => $num === null ? '987654' : (string)($num + max(1, abs($num) * 0.2))];
                        if ($num !== null && $num != 0) {
                            $wrong[$i][] = [$name => (string)(-$num)];
                        }
                    }
                }
            }
            if ($q['showhints'] || $q['solutionopts']) {
                $warnings = [];
                ob_start();
                try {
                    checkPracticeHelp($row, $seed, $q['showhints'], $wrong);
                } catch (Throwable $e) {
                    $errors[] = "$at: " . $e->getMessage();
                } finally {
                    $noise = trim(ob_get_clean());
                    $_POST = [];
                }
                if ($noise !== '') {
                    $errors[] = "$at: " . trim(strip_tags($noise));
                }
                foreach ($warnings as $warning) {
                    $errors[] = "$at: $warning";
                }
            }
            $score = function (int $i, array $post) use ($DBH, $row, $seed, &$errors, &$warnings, $at) {
                $_POST = $post;
                $warnings = [];
                $level = ob_get_level();
                try {
                    $engine = new AssessStandalone($DBH);
                    $engine->setQuestionData(1, $row);
                    $engine->setState(engineState($seed));
                    ob_start();
                    $res = $engine->scoreQuestion(0, [$i => true]);
                    $noise = trim(ob_get_clean());
                    if ($noise !== '' || $warnings || !empty($res['errors'])) {
                        throw new RuntimeException(trim(strip_tags($noise)) . ' ' . implode(' ', $warnings) .
                            ' ' . json_encode($res['errors'] ?? []));
                    }
                    if (!isset($res['raw'][$i]) || !is_numeric($res['raw'][$i]) || !is_finite((float)$res['raw'][$i])) {
                        throw new RuntimeException('engine did not return a finite raw score');
                    }
                } catch (Throwable $e) {
                    $errors[] = "$at: scoring part " . ($i + 1) . ': ' . $e->getMessage();
                    return null;
                } finally {
                    while (ob_get_level() > $level) ob_end_clean();
                    $_POST = [];
                }
                return (float)$res['raw'][$i];
            };
            // A graph the widget cannot draw leaves plain boxes and no message, so look for that here.
            $dom = new DOMDocument();
            @$dom->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>');
            $xp = new DOMXPath($dom);
            foreach ($xp->query('//*[contains(concat(" ", normalize-space(@class), " "), " stem-chem ")]') as $model) {
                if (($issue = chemistryError($xp, $model, $types, $key, $score)) !== null) {
                    $errors[] = "$at: $issue";
                }
            }
            foreach ($xp->query('//*[contains(concat(" ", normalize-space(@class), " "), " stem-entry ")]') as $entry) {
                if (($issue = entryError($xp, $entry, $types, $key, $score)) !== null) {
                    $errors[] = "$at: $issue";
                }
            }
            foreach ($xp->query('//div[contains(@class, "stem-")]') as $g) {
                $classes = preg_split('/\s+/', $g->getAttribute('class'));
                if (in_array('stem-events', $classes, true)) {
                    if (!validEventPlot($xp, $g, $opts)) {
                        $errors[] = "$at: invalid event view, multans options or linked fields";
                    }
                    continue;
                }
                if (in_array('stem-bins', $classes, true)) {
                    if (!validBins($g) || $xp->query('.//input | .//textarea | .//select', $g)->length) {
                        $errors[] = "$at: histogram highlights need equal-width bins, whole counts and no answer fields";
                    }
                    continue;
                }
                if (in_array('stem-coverage', $classes, true)) {
                    $level = $g->getAttribute('data-level');
                    if (!is_numeric($level) || !in_array((float)$level, [90.0, 95.0, 98.0, 99.0], true)
                            || $xp->query('.//input | .//select | .//textarea', $g)->length) {
                        $errors[] = "$at: coverage needs a level of 90, 95, 98 or 99 and no answer boxes";
                    }
                    continue;
                }
                if (in_array('stem-density', $classes, true) && $g->hasAttribute('data-bounds')) {
                    $bounds = $g->getAttribute('data-bounds');
                    $matches = 0;
                    foreach ($xp->query('//div[@data-bounds and contains(concat(" ", normalize-space(@class), " "), " stem-interval ")]') as $other) {
                        if ($other->getAttribute('data-bounds') === $bounds && !$other->hasAttribute('data-mode')
                                && $xp->query('.//input[@type="text"]', $other)->length === 2) {
                            $matches++;
                        }
                    }
                    if ($bounds === '' || $matches !== 1 || $g->hasAttribute('data-cuts') || !validRulerCurve($g)) {
                        $errors[] = "$at: linked sketch needs one matching interval, a normal or t curve and no fixed cuts";
                    }
                    continue;
                }
                $markers = in_array('stem-marks', $classes, true);
                $series = in_array('stem-series', $classes, true);
                $sampling = in_array('stem-sampling', $classes, true);
                $observations = in_array('stem-observations', $classes, true);
                $refit = in_array('stem-scatter', $classes, true) && $g->hasAttribute('data-refit');
                $axis = $markers || in_array('stem-axis', $classes, true);
                $interval = in_array('stem-interval', $classes, true)
                    && ($g->hasAttribute('data-min') || $g->hasAttribute('data-max') || $g->hasAttribute('data-step') || $g->hasAttribute('data-mode'));
                $precision = $interval || $markers || $series || $sampling || $observations || $refit
                    || ($axis && $g->hasAttribute('data-precision'));
                $place = in_array('stem-scatter', $classes, true) && !$g->hasAttribute('data-y');
                if (!$axis && !$precision && !$place && !in_array('stem-graph', $classes, true)) {
                    continue;
                }
                $type = $axis ? 'axis' : ($interval ? 'interval' : ($place ? 'scatter' : $g->getAttribute('data-type')));
                $names = plotInputs($xp, $g);
                $list = fn(string $a) => $g->hasAttribute($a) ? explode('|', $g->getAttribute($a)) : [];
                $edges = $list('data-edges');
                if (($g->hasAttribute('data-input') && (!$axis || $markers)) || ($g->hasAttribute('data-inputs') && !$markers)
                        || ($markers && in_array('', $list('data-labels'), true))) {
                    $errors[] = "$at: invalid labels or linked inputs on $type";
                    continue;
                }
                if ($sampling) {
                    $type = 'sampling';
                    $range = samplingRange($g);
                    if (!$range) {
                        $errors[] = "$at: invalid sampling population, size or step";
                        continue;
                    }
                } elseif ($observations) {
                    $type = 'observations';
                    $points = plotNumbers($g, 'data-points', ',');
                    if (count($points) < 2 || count($points) > 200 || min($points) === max($points)) {
                        $errors[] = "$at: selecting observations needs 2 to 200 numbers with at least two distinct values";
                        continue;
                    }
                } elseif ($refit) {
                    $type = 'refit';
                    if ($g->getAttribute('data-refit') !== '1' || !validFitData($xp, $g)
                            || plotValue($g, 'data-slope') === null || plotValue($g, 'data-intercept') === null
                            || !(plotValue($g, 'data-step') > 0)) {
                        $errors[] = "$at: refitting needs paired observations, the original line, a step and two numeric fields";
                        continue;
                    }
                }
                if ($place) {
                    $xs = $list('data-x');
                    if (count($xs) < 2 || count($xs) > 12 || count(array_filter($xs, 'is_numeric')) !== count($xs)
                            || count(array_unique($xs, SORT_NUMERIC)) !== count($xs)) {
                        $errors[] = "$at: a scatter plot to complete needs 2 to 12 distinct numeric x values";
                        continue;
                    }
                }
                $want = $series ? seriesCount($xp, $g, $names) : match ($type) {
                    'axis' => $markers ? count($list('data-labels')) : 1,
                    'interval' => 2,
                    'sampling' => $g->getAttribute('data-center') === '1' ? 2 : 1,
                    'observations' => 1,
                    'refit' => 2,
                    'scatter' => count($list('data-x')),
                    'bars' => $edges ? count($edges) - 1 : count($list('data-labels')),
                    'line', 'dots' => count($list('data-labels')),
                    'stem' => count($list('data-stems')),
                    'box' => 5,
                    default => 0,
                };
                if ($series && !$want) {
                    $errors[] = "$at: use 2 to 12 labels or x fields for a series. Check the bar or step type and any observed or cumulative values";
                    continue;
                }
                if (!$want || count($names) !== $want || ($markers && ($want < 2 || $want > 5))) {
                    $errors[] = "$at: $type graph needs $want boxes, has " . count($names);
                    continue;
                }
                if ($type === 'stem') {
                    continue;
                }
                $lo = $g->getAttribute($place ? 'data-ymin' : 'data-min');
                $hi = $g->getAttribute($place ? 'data-ymax' : 'data-max');
                if ($series) {
                    $lo = 0;
                } elseif (!$axis && !$interval && !$place) {
                    $lo = $g->hasAttribute('data-min') ? $lo : '0';
                    $hi = $g->hasAttribute('data-max') ? $hi : '10';
                }
                $step = $g->hasAttribute('data-step') || $place || $precision ? $g->getAttribute('data-step') : '1';
                if ($sampling) {
                    [$lo, $hi, $step] = $range;
                } elseif ($observations) {
                    [$lo, $hi, $step] = [0, count($points), 1];
                } elseif ($refit) {
                    // Coefficients can move beyond the plot. They snap to multiples of the step.
                    [$lo, $hi] = [-INF, INF];
                }
                if (!is_numeric($lo) || !is_numeric($hi) || !is_numeric($step) || $hi <= $lo || $step <= 0
                        || (!$refit && !is_finite($hi - $lo)) || !is_finite((float)$step)) {
                    $errors[] = "$at: $type graph has a bad range: min $lo, max $hi, step $step";
                    continue;
                }
                if ($precision && $g->hasAttribute('data-marker')) {
                    $marker = $g->getAttribute('data-marker');
                    if (!is_numeric($marker) || $marker < $lo || $marker > $hi) {
                        $errors[] = "$at: $type needs a numeric reference marker within the scale";
                    }
                }
                if ($axis && ($issue = scaleSetupError($xp, $g, $names, $precision)) !== null) {
                    $errors[] = "$at: $issue";
                }
                if ($axis || $interval || $place || $series || $sampling) {
                    $maxSteps = $precision ? 10000000 : ($place ? 100 : 200);
                    $steps = ($hi - $lo) / $step;
                    if (!is_finite($steps) || round($steps) < 1 || round($steps) > $maxSteps || abs($steps - round($steps)) >= 1e-6) {
                        $errors[] = "$at: $type range must divide into 1 to $maxSteps whole steps";
                        continue;
                    }
                }
                $mode = $precision ? $g->getAttribute('data-mode') : '';
                if ($sampling) {
                    $radius = $want - 1;
                } elseif ($mode === 'estimate' && $interval && !$g->hasAttribute('data-marker')) {
                    // The graph limits are givens. The two responses use different origins.
                    $radius = 1;
                } elseif ($mode === 'distance' && $axis && is_numeric($g->getAttribute('data-marker'))
                        && abs(($marker - $lo) / $step - $steps / 2) < 1e-6 && (int)round($steps) % 2 === 0) {
                    $radius = 0;
                } elseif ($mode === '') {
                    $radius = -1;
                } else {
                    $errors[] = "$at: invalid $type mode or center";
                    continue;
                }
                if ($precision && ($g->hasAttribute('data-kind') || $g->hasAttribute('data-shade'))
                        && ($mode === 'estimate' || ($axis && $mode === '' && !$markers
                            ? !validAxisModel($xp, $g, $names)
                            : $g->hasAttribute('data-shade') || !validRulerCurve($g)))) {
                    $errors[] = "$at: invalid curve or sampling parameters for $type";
                }
                if (($axis || $interval) && $g->hasAttribute('data-points')) {
                    $dots = plotList($g, 'data-points', ',');
                    if (count($dots) > 200 || count(array_filter($dots, 'is_numeric')) !== count($dots)
                            || min($dots) < $lo || max($dots) > $hi) {
                        $errors[] = "$at: dot strip needs 1 to 200 numbers within the scale";
                    }
                }
                $values = [];
                foreach ($names as $position => $name) {
                    $i = $name === 'qn0' ? 0 : (int)substr($name, 2) - 1000;
                    if ($precision && ($types[$i] ?? '') !== 'number') {
                        $errors[] = "$at: $type needs number parts for precise entry";
                        continue;
                    }
                    $value = $key[$i][$name] ?? null;
                    if (!is_numeric($value)) {
                        $errors[] = "$at: graph box " . ($i + 1) . ' has no number for its answer';
                        continue;
                    }
                    $values[] = (float)$value;
                    $min = $position === $radius ? 0 : $lo;
                    $max = $position === $radius ? ($hi - $lo) / ($axis || ($sampling && $want === 1) ? 2 : 1) : $hi;
                    if ($value < $min - 1e-9 || $value > $max + 1e-9) {
                        $errors[] = "$at: part " . ($i + 1) . " answer $value is off the graph ($min to $max)";
                        continue;
                    }
                    // Number lines and scatter plots snap relative to the lower bound, which need not be a multiple of the step.
                    if ($axis || $precision || $place) {
                        $origin = $refit ? 0 : $min;
                        $stop = $origin + round(($value - $origin) / $step) * $step;
                        $fine = $place || $precision;
                        $snapped = sprintf($fine ? '%.12g' : '%.10g', abs($stop) < $step * ($fine ? 1e-8 : 1e-6) ? 0 : $stop);
                    } else {
                        $snapped = (string)round(($type === 'dots' ? round($value) : round($value / $step) * $step), 3);
                    }
                    if (($score($i, [$name => $snapped]) ?? 0) < 0.999) {
                        $errors[] = "$at: part " . ($i + 1) . " answer $value cannot be dragged to (nearest stop $snapped is marked wrong)";
                    }
                }
                if ($interval && $mode === '' && count($values) === 2 && $values[0] > $values[1]) {
                    $errors[] = "$at: interval boxes must be in lower, upper order";
                }
                // A CDF necessarily reaches one at its last step.
                if ($values && $type !== 'dots' && !($series && $type === 'steps' && $hi == 1)
                        && (abs(max($values) - $hi) < 1e-9 || ($type === 'box' && abs(min($values) - $lo) < 1e-9))) {
                    $notes['axis'] = 'a graph axis ends exactly on an answer in some version';
                }
                if (!$precision && $type !== 'dots' && ($hi - $lo) / $step > 200) {
                    $notes['steps'] = 'a graph has more than 200 stops, too fine to drag';
                }
            }
            foreach ($manual as $i => $name) {
                // A nonblank essay must create a manual grading task. It has no automatic key.
                $submitted = $score($i, [$name => 'A sample response.']);
                $blank = $score($i, []);
                if ($submitted !== -2.0 || $blank !== 0.0) {
                    $errors[] = "$at: part " . ($i + 1) . ' requires teacher scoring for a response and zero for blank';
                }
                $tests[] = ['version' => $v, 'seed' => $seed, 'part' => $i + 1, 'type' => 'essay',
                    'manual' => $submitted, 'blank' => $blank];
            }
            foreach ($key as $i => $post) {
                $got = $score($i, $post);
                if ($got !== null && abs($got - 1) > 0.000001) {
                    $errors[] = "$at: part " . ($i + 1) . " keyed answer scores $got: " . json_encode($post, JSON_UNESCAPED_UNICODE);
                }
                $blank = $score($i, []);
                if ($blank !== null && abs($blank) > 0.000001) {
                    $errors[] = "$at: part " . ($i + 1) . ' blank answer earns credit';
                }
                $probes = [];
                if (empty($wrong[$i])) {
                    $errors[] = "$at: part " . ($i + 1) . ' has no wrong-answer test';
                }
                foreach ($wrong[$i] ?? [] as $bad) {
                    $probe = $score($i, $bad);
                    $probes[] = $probe;
                    if ($probe !== null && abs($probe) > 0.000001) {
                        $errors[] = "$at: part " . ($i + 1) . " wrong answer scores $probe: " . json_encode($bad);
                    }
                }
                $tests[] = ['version' => $v, 'seed' => $seed, 'part' => $i + 1, 'type' => $types[$i],
                    'keyed' => $got, 'wrong' => $probes, 'blank' => $blank];
            }
            // Rounding: the answer rounded as the prompt asks must pass; one step off must not.
            foreach ($numeric as $i => [$name, $text]) {
                if (!is_numeric($text)) {
                    continue;
                }
                $value = (float)$text;
                $segments = preg_split('/\$answerbox(?:\[\d+\])?/', $q['QTEXT']);
                $at_part = $q['TYPE'] === 'multipart' ? $i : 0;
                preg_match('/\$answerbox\[' . $at_part . '\]/', $q['QTEXT'], $box, PREG_OFFSET_CAPTURE);
                $before = $box ? substr($q['QTEXT'], 0, $box[0][1]) : ($segments[0] ?? '');
                $segment = preg_split('/\$answerbox\[\d+\]/', $before);
                $after = $box ? substr($q['QTEXT'], $box[0][1] + strlen($box[0][0])) : ($segments[1] ?? '');
                $segment = end($segment) . ' ' . preg_split('~\$answerbox|</(?:p|div|td|li)>|\n~i', $after, 2)[0];
                $tip = $r['jsparams'][(int)substr($name, 2)]['tip'] ?? '';
                // The first box can follow a whole table of results with different
                // rounding rules. Prefer a visible instruction on the individual
                // field, retaining explicit significant-figure requirements.
                if ($q['TYPE'] === 'multipart' && str_contains($segment, 'stem-responses')
                        && !preg_match('/\b(?:exactly|at least)\s+\w+\s+sig/i', $segment . ' ' . $tip)) {
                    $container = $xp->query('//input[@name="' . $name . '"]/ancestor::div['
                        . 'contains(concat(" ",normalize-space(@class)," "), " stem-work ") or '
                        . 'contains(concat(" ",normalize-space(@class)," "), " stem-axis ")][1]')->item(0);
                    if ($container && $xp->query('.//input[@type="text"]', $container)->length === 1) {
                        $local = textView($dom->saveHTML($container));
                        if (preg_match('/\b(?:\w+\s+decimal places?|nearest (?:tenth|hundredth|thousandth|whole))\b/i', $local)) {
                            $segment = $local;
                        }
                    }
                }
                if (!preg_match('/\b(?:places?|nearest|whole|significant|sig)\b/i', $segment)
                        && preg_match('/\bexactly \d+ significant figures\b/i', $tip, $precision)) {
                    $segment .= ' ' . $precision[0];
                }
                $places = null;
                $significant = null;
                if (preg_match('/\b(\d+|one|two|three|four|five|six|seven|eight|nine)\s+'
                        . '((?:decimal\s+)?places?|significant\s+(?:figures?|digits?)|sig\.?\s*figs?)\b/i', $segment, $m)) {
                    $count = ['one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5,
                              'six' => 6, 'seven' => 7, 'eight' => 8, 'nine' => 9][strtolower($m[1])] ?? (int)$m[1];
                    if ($count > 15) {
                        $errors[] = "$at: part " . ($i + 1) . ' precision exceeds numeric probe limits';
                        continue;
                    }
                    if (stripos($m[2], 'sig') === 0) {
                        if (!$count || !$value) {
                            $errors[] = "$at: part " . ($i + 1) . ' cannot verify significant figures for zero';
                            continue;
                        }
                        $significant = $count;
                        $places = $count - 1 - (int)floor(log10(abs($value)));
                    } else {
                        $places = $count;
                    }
                } else if (preg_match('/nearest (tenth|hundredth|thousandth|whole)/i', $segment, $m)) {
                    $places = ['whole' => 0, 'tenth' => 1, 'hundredth' => 2, 'thousandth' => 3][strtolower($m[1])];
                } else if (preg_match('/whole (number|percent)/i', $segment)) {
                    $places = 0;
                }
                $exact = 0;
                while ($exact < 7 && abs(round($value, $exact) - $value) > 1e-9) {
                    $exact++;
                }
                // A measurement can be integral and still require a decimal
                // point and trailing zeros. An explicit prompt takes precedence,
                // so a conflict between its precision and the scorer still fails.
                if ($places === null && $types[$i] === 'number'
                        && preg_match('/^[+-]?\d+\.(\d+)$/D', $text, $decimal)
                        && (str_ends_with($text, '0') || preg_match('/\$req(?:decimals|sigfigs)\b/', $q['CONTROL']))) {
                    $places = strlen($decimal[1]);
                }
                if ($places === null) {
                    if ($exact > 4) {
                        $errors[] = "$at: part " . ($i + 1) . " answer $value is not exact and the prompt states no rounding";
                        continue;
                    }
                    $places = $exact;
                }
                $good = roundedProbe($value, $places, $significant);
                if (($score($i, [$name => $good]) ?? 1) < 0.999) {
                    $errors[] = "$at: part " . ($i + 1) . " rejects the correctly rounded answer $good (key $text)";
                }
                // Changing the last digit probes value, not a requirement to
                // report significant zeros. Also submit the same value with
                // the wrong precision, without inferring a rule from CONTROL.
                if ($significant !== null && $types[$i] === 'number') {
                    $precisionProbes = [];
                    $extra = $good . (str_contains($good, '.') ? '0' : '.0');
                    if ($places < 0) {
                        // Plain integers do not say which final zeros count.
                        // An integer coefficient makes each probe exactly one
                        // figure off, including for integer-only controls.
                        $power = strlen(ltrim($good, '-')) - $significant;
                        $digits = substr($good, 0, -$power);
                        $extra = $digits . '0E' . ($power - 1);
                        if (str_ends_with($digits, '0')) {
                            $precisionProbes[] = substr($digits, 0, -1) . 'E' . ($power + 1);
                        }
                    } elseif (str_contains($good, '.') && str_ends_with($good, '0')) {
                        $precisionProbes[] = rtrim(substr($good, 0, -1), '.');
                    }
                    if (!preg_match('/\bat least\b/i', $segment)) {
                        $precisionProbes[] = $extra;
                    }
                    foreach ($precisionProbes as $probe) {
                        if (($score($i, [$name => $probe]) ?? 0) > 0.999) {
                            $errors[] = "$at: part " . ($i + 1) . " accepts $probe with the wrong number of significant figures";
                        }
                    }
                }
                foreach ([1, -1] as $dir) {
                    $near = roundedProbe((float)$good + $dir * 10 ** -$places, $places, $significant);
                    if (($score($i, [$name => $near]) ?? 0) > 0.999) {
                        $errors[] = "$at: part " . ($i + 1) . " accepts the near miss $near (key $text)";
                    }
                }
                // An unreduced fraction, where the box takes fractions.
                if ($types[$i] === 'calculated') {
                    for ($d = 2; $d <= 1000 && $exact > 0; $d++) {
                        if (abs(round($value * $d) / $d - $value) < 1e-9) {
                            $fraction = (2 * (int)round($value * $d)) . '/' . (2 * $d);
                            if (stripos($segment, 'fraction') !== false && ($score($i, [$name => $fraction]) ?? 1) < 0.999) {
                                $errors[] = "$at: part " . ($i + 1) . " rejects the fraction $fraction (key $text)";
                            }
                            break;
                        }
                    }
                }
            }
            if ($seed === 11) {
                ksort($keyText);
                $seen[] = $view . json_encode($keyText);
                foreach ($keyText as $i => $t) {
                    $byPart[$i][] = $t;
                }
                if ($dump) {
                    echo "\n--- version $v" . ($v === 0 ? " (book's own values)" : '') . "\n$view\n";
                    foreach ($keyText as $i => $t) {
                        echo '  KEY part ' . ($i + 1) . ': ' . $t . "\n";
                    }
                }
                if ($blind) {
                    // Render again without answers. Never serialize the teacher's JS parameters.
                    ob_start();
                    try {
                        [$studentEngine, $student] = show($row, $seed, false);
                        $studentHtml = (string)($student['html'] ?? '');
                        if (!empty($student['errors']) || !empty($student['jsparams']['ans'])
                                || $studentEngine->getQuestion()->getErrors() || !$studentHtml
                                || inputs($studentHtml) !== $opts || textView($studentHtml) !== $view) {
                            throw new RuntimeException('student view failed or changed when keys were removed');
                        }
                    } catch (Throwable $e) {
                        $errors[] = "$at: blind render: " . $e->getMessage();
                    } finally {
                        if (trim(ob_get_clean()) !== '') $errors[] = "$at: output during blind render";
                    }
                    $blindText .= "\n## $id version $v\n" . textView($studentHtml ?? '', true) . "\n";
                    foreach ($choicesShown as $i => $list) {
                        $blindText .= 'Part ' . ($i + 1) . ' options: '
                            . implode('  ', array_map(fn($n, $o) => $letter($n) . ') ' . $o, array_keys($list), $list)) . "\n";
                    }
                    ksort($blindKey);
                    foreach ($blindKey as $i => $k) {
                        if (strpbrk($k, "\r\n") !== false) {
                            $errors[] = "$at: part " . ($i + 1) . ' key cannot fit the comparison format';
                            continue;
                        }
                        $ref = "$id|$v|" . ($i + 1);
                        $keyFile .= "$ref|{$types[$i]}|$k\n";
                        $blindText .= "Answer as: $ref|\n";
                        if ($reader) {
                            $name = 'qn' . ($q['TYPE'] === 'multipart' ? 1000 + $i : 0);
                            if (!is_string($responses[$ref] ?? null) || trim($responses[$ref]) === '') {
                                $errors[] = "$at: missing reader response for $ref";
                            } else {
                                $readerScores[$ref] = readerScore($responses[$ref], $types[$i], $name, $i, $opts, $k, $score);
                            }
                        }
                    }
                    foreach ($manual as $i => $name) {
                        $teacherRefs[] = "$id|$v|" . ($i + 1);
                        $blindText .= 'Part ' . ($i + 1) . " needs a written response for teacher review.\n";
                    }
                }
            }
        }
    }
    if ($q['versions'] > 1 && count(array_unique($seen)) < 2) {
        $errors[] = 'every version renders the same';
    }
    foreach ($byPart as $i => $keys) {
        if (count($keys) > 2 && count(array_unique($keys)) === 1 && $keys[0] !== 'teacher-graded') {
            $notes[] = 'part ' . ($i + 1) . ' has the same keyed answer in every version';
        }
    }
    foreach ($longest as $i => $n) {
        // Counted once per seed.
        if ($n >= $q['versions']) {
            $notes[] = 'part ' . ($i + 1) . ': the right option is clearly the longest in half the versions or more';
        }
    }
    if ($errors) {
        $failed++;
        echo "FAIL $id\n  " . implode("\n  ", array_slice(array_values(array_unique($errors)), 0, 8)) . "\n";
    }
    if ($notes) {
        $warned++;
        echo "WARN $id\n  " . implode("\n  ", $notes) . "\n";
    }
    $results[$id] = ['versions' => $q['versions'], 'errors' => array_values(array_unique($errors)),
        'warnings' => array_values($notes), 'tests' => $tests];
}
restore_error_handler();
if ($unmatched) {
    echo "FAIL no question files matched: " . implode(' ', array_keys($unmatched)) . "\n";
    $failed++;
}
function writeReviewFile(string $file, string $text): void {
    if (!is_dir(dirname($file)) && !mkdir(dirname($file), 0700)) {
        throw new RuntimeException('cannot create private review directory');
    }
    $tmp = tempnam(dirname($file), '.check-');
    try {
        if ($tmp === false || file_put_contents($tmp, $text) !== strlen($text) || !rename($tmp, $file)) {
            throw new RuntimeException('could not write review output');
        }
    } finally {
        if ($tmp && file_exists($tmp)) unlink($tmp);
    }
}
if ($inputDigest !== seedInputDigest($work)) {
    throw new RuntimeException('inputs changed while checking');
}
if ($report) {
    writeReviewFile("$work/review/check.json", json_encode(['checked' => $checked, 'failed' => $failed,
        'input_sha256' => $inputDigest, 'requested' => $only,
        'warned' => $warned, 'unmatched' => array_keys($unmatched), 'questions' => (object)$results],
        JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n");
}
if ($blind && !$failed && $checked) {
    $body = "Copy the Packet line into your reply. Answer each 'Answer as:' line after the last |.\n"
        . "Choices: the option letter. Select all: letters joined by commas. Matching: the option letter for each row, "
        . "top to bottom, joined by commas. Otherwise enter the requested value, expression or term.\n" . $blindText;
    // An opaque ID is safe for the reader. Only the private receipt knows
    // whether the visible content, full scoring inputs and requested scope are unchanged.
    $priorFile = "$work/review/previous-packet.json";
    $prior = is_file($priorFile) ? json_decode(file_get_contents($priorFile), true) : [];
    $same = is_array($prior) && preg_match('/^[a-f0-9]{64}$/D', $prior['packet'] ?? '')
        && ($prior['input_sha256'] ?? null) === $inputDigest
        && ($prior['body_sha256'] ?? $prior['packet']) === hash('sha256', $body)
        && ($prior['keys_sha256'] ?? null) === hash('sha256', $keyFile)
        && ($prior['requested'] ?? null) === $only;
    $token = $same ? $prior['packet'] : bin2hex(random_bytes(32));
    $packet = ['schema' => 1, 'packet' => $token, 'input_sha256' => $inputDigest, 'requested' => $only,
        'ids' => array_map('strval', array_keys($results)), 'teacher' => $teacherRefs];
    if ($reader) {
        echo 'READER ' . json_encode($packet + ['scores' => (object)$readerScores], JSON_THROW_ON_ERROR) . "\n";
    } else {
        $studentText = "Packet: $token\n" . $body;
        writeReviewFile("$work/review/keys.txt", $keyFile);
        writeReviewFile("$work/review/blind.txt", $studentText);
        writeReviewFile("$work/review/packet.json", json_encode($packet + [
            'body_sha256' => hash('sha256', $body), 'blind_sha256' => hash('sha256', $studentText),
            'keys_sha256' => hash('sha256', $keyFile),
            'key_count' => substr_count($keyFile, "\n")], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . "\n");
    }
}
echo "\nchecked $checked, failed $failed, warned $warned\n";
exit($failed || !$checked ? 1 : 0);
