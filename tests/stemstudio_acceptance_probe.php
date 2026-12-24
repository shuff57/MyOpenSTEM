<?php
// Run from a configured MyOpenSTEM install:
//   php tests/stemstudio_acceptance_probe.php draft.json [draft.json ...]
// For every verified, auto-graded answer in imported drafts, score realistic
// correct spellings built independently from the key. A rejected spelling
// would mark a correct student wrong, so it counts as an incorrect approval.
// Each table cell must also reject every other cell's distinct key, so an
// over-broad accepted wording cannot give credit for a different answer.
if (PHP_SAPI !== 'cli') exit;
chdir(dirname(__DIR__));
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
require_once 'init_without_validate.php';
require_once 'includes/stemstudio.php';
require_once 'includes/stemstudioauthor.php';
require_once __DIR__.'/stemstudio_symbol_probe.php';
$myrights = 40;
$_SESSION['userprefs'] = ['graphdisp' => 1, 'drawentry' => 1];

function probeSubscripts(string $s): string {
    return strtr($s, ['0' => '₀', '1' => '₁', '2' => '₂', '3' => '₃', '4' => '₄', '5' => '₅', '6' => '₆', '7' => '₇', '8' => '₈', '9' => '₉']);
}

// Correct spellings a student might type for a key, by kind.
function probeVariants(string $kind, string $key): array {
    $key = trim($key);
    $out = [$key];
    if ($kind === 'number') {
        $out[] = ' ' . $key . ' ';
        if (str_contains($key, '.')) {
            $out[] = $key . '0';
            if (str_starts_with($key, '0.')) $out[] = substr($key, 1);
        } else {
            $out[] = $key . '.0';
        }
    } elseif ($kind === 'formula') {
        $plain = strtr($key, ['₀' => '0', '₁' => '1', '₂' => '2', '₃' => '3', '₄' => '4', '₅' => '5', '₆' => '6', '₇' => '7', '₈' => '8', '₉' => '9',
            '⁺' => '+', '⁻' => '-', '¹' => '1', '²' => '2', '³' => '3', '⁴' => '4', '⁵' => '5', '⁶' => '6']);
        $plain = str_replace('^', '', $plain);
        $out[] = $plain;
        if (preg_match('/^(.*?[A-Za-z)])(\d*)([+-])$/', $plain, $m) && $m[2] !== '' && !preg_match('/^[A-Z][a-z]?$/', $m[1])) {
            // Polyatomic: CO3 2-, CO3^2-
            $out[] = $m[1] . ' ' . $m[2] . $m[3];
            $out[] = $m[1] . '^' . $m[2] . $m[3];
        } elseif (preg_match('/^([A-Z][a-z]?)(\d*)([+-])$/', $plain, $m)) {
            $out[] = $m[1] . '^' . $m[2] . $m[3];
            $out[] = $m[1] . $m[3] . ($m[2] === '' ? '1' : $m[2]);
        } elseif (!preg_match('/[+-]$/', $plain)) {
            $out[] = probeSubscripts($plain);
        }
        foreach ($out as $v) foreach ([['C2H3O2', 'CH3COO'], ['CH3COO', 'C2H3O2']] as [$a, $b]) {
            if (str_contains($v, $a)) $out[] = str_replace($a, $b, $v);
        }
    } elseif ($kind === 'charge') {
        if (preg_match('/^(\d*)([+-])$/', $key, $m)) $out[] = $m[2] . ($m[1] === '' ? '1' : $m[1]);
        if (preg_match('/^([+-])(\d+)$/', $key, $m)) $out[] = $m[2] . $m[1];
    } elseif ($kind === 'text') {
        $out[] = mb_strtolower($key);
        $out[] = ucfirst(mb_strtolower($key));
        $out[] = '  ' . $key . ' ';
        // Common equivalent names, listed independently of the compiler.
        $same = ['golgi apparatus' => ['Golgi body', 'Golgi complex'], 'endoplasmic reticulum' => ['ER'],
            'ribosomes' => ['ribosome'], 'ribosome' => ['ribosomes'], 'mitochondria' => ['mitochondrion'],
            'vacuole' => ['vacuoles'], 'lysosome' => ['lysosomes'], 'chloroplast' => ['chloroplasts'],
            'cell membrane' => ['plasma membrane'], 'nucleus' => ['nuclei'], 'nucleolus' => ['nucleoli']];
        // Reaction types are written with or without the word "reaction".
        if (preg_match('/^(.+?)\s+reactions?$/i', $key, $r)) $out[] = mb_strtolower($r[1]);
        foreach ($same[mb_strtolower($key)] ?? [] as $alt) $out[] = $alt;
        if (preg_match('/^(.*?)\s*\(([IVX]+)\)(.*)$/', $key, $m)) {
            $out[] = $m[1] . ' (' . $m[2] . ')' . $m[3];
            $out[] = $m[1] . ' ' . $m[2] . $m[3];
        }
    } elseif ($kind === 'expression') {
        $out[] = str_replace(['*', ' '], '', $key);
        $out[] = preg_replace('/([+-])/', ' $1 ', $key);
    }
    return array_values(array_unique($out));
}

function probeScore(array $compiled, int $part, bool $multipart, string $value): float {
    unset($_SESSION['choicemap']);
    $_POST = ['qn' . ($multipart ? 1000 + $part : 0) => $value];
    $raw = stemStudioStandalone($GLOBALS['DBH'], $compiled, 7, true)->scoreQuestion(0)['raw'];
    $_POST = [];
    if (!isset($raw[$part])) throw new RuntimeException('No grade returned for the requested part.');
    return (float)$raw[$part];
}

$symbolChecks = $symbolErrors = $symbolCells = $symbolFailures = $compileErrors = 0;
$symbolCounts = $symbolMisses = [0,0];
$checked = $rejections = $crossChecked = $crossAccepted = 0;
foreach (array_slice($argv, 1) as $path) {
    $draft = json_decode(file_get_contents($path), true, 128, JSON_THROW_ON_ERROR);
    foreach ($draft['questions'] as $n => $item) {
        if (empty($item['verified'])) continue;
        $item['approved'] = true;
        // Figures do not affect scoring, and their images are not part of a draft file.
        unset($item['diagram']);
        foreach ($item['parts'] ?? [] as $i => $part) unset($item['parts'][$i]['diagram']);
        try {
            $compiled = stemStudioCompileQuestion($item, true);
        } catch (Throwable $e) {
            $compileErrors++;
            echo "$path #" . ($n + 1) . " compile error: " . $e->getMessage() . "\n";
            continue;
        }
        $targets = [];
        if ($item['type'] === 'table') {
            foreach (stemStudioTableAnswerCells($item) as $i => $cell) {
                if (empty($cell['options']) && ($examples=stemSymbolExamples($cell['answer'],$cell['header'],$item['prompt']??'',
                    $cell['headers'],$item['table']['rows'][$cell['row']]))) {
                    $symbolCells++;
                    $before=$symbolErrors;
                    foreach ($examples as $which=>$variants) foreach ($variants as $value) {
                        $symbolChecks++;
                        $symbolCounts[$which]++;
                        if (probeScore($compiled,$i,true,$value)!==(float)(1-$which)) {
                            $symbolErrors++;
                            $symbolMisses[$which]++;
                        }
                    }
                    if ($symbolErrors>$before) {
                        $symbolFailures++;
                        echo basename($path).' #'.($n+1)." part $i failed keyboard or incorrect-symbol controls\n";
                    }
                }
                $kind = stemStudioTableCellKind($cell)['kind'];
                if (in_array($kind, ['choice', 'prose'], true)) continue;
                $key = $kind === 'number' ? stemStudioTableCellKind($cell)['value'] : $cell['answer'];
                $targets[] = [$i, true, $kind, $key];
            }
        } elseif ($item['type'] === 'number') {
            $targets[] = [0, false, 'number', (string)$item['number']];
        } elseif ($item['type'] === 'numfunc') {
            $targets[] = [0, false, 'expression', (string)$item['expression']];
        } elseif ($item['type'] === 'multipart') {
            foreach ($item['parts'] as $i => $part) {
                if (($part['type'] ?? '') === 'number') $targets[] = [$i, true, 'number', (string)$part['number']];
                if (($part['type'] ?? '') === 'numfunc') $targets[] = [$i, true, 'expression', (string)$part['expression']];
            }
        }
        if ($item['type'] === 'table') {
            $cells = stemStudioTableAnswerCells($item);
            foreach ($cells as $i => $cell) {
                if (in_array(stemStudioTableCellKind($cell)['kind'], ['choice', 'prose', 'number'], true)) continue;
                $own = array_map('mb_strtolower', array_merge([$cell['answer']], $cell['accept']));
                foreach ($cells as $j => $other) {
                    if ($j === $i || in_array(mb_strtolower($other['answer']), $own, true) || $other['options']) continue;
                    $crossChecked++;
                    if (probeScore($compiled, $i, true, $other['answer']) !== 0.0) {
                        $crossAccepted++;
                        echo basename(dirname($path, 2)) . ' #' . ($n + 1) . " part $i key '{$cell['answer']}' accepts other cell key '{$other['answer']}'\n";
                    }
                }
            }
        }
        foreach ($targets as [$part, $multi, $kind, $key]) {
            foreach (probeVariants($kind, $key) as $variant) {
                $checked++;
                if (probeScore($compiled, $part, $multi, $variant) !== 1.0) {
                    $rejections++;
                    echo basename(dirname($path, 2)) . ' #' . ($n + 1) . " part $part ($kind) key '$key' rejects '$variant'\n";
                }
            }
        }
    }
}
echo "$checked correct spellings scored, $rejections rejected\n";
echo "$crossChecked other-cell keys scored, $crossAccepted accepted\n";
echo "$symbolChecks additional symbol checks across $symbolCells cells, $symbolErrors errors in $symbolFailures cells\n";
echo "$symbolCounts[0] keyboard forms, $symbolMisses[0] rejected. $symbolCounts[1] incorrect forms, $symbolMisses[1] accepted.\n";
exit($rejections || $crossAccepted || $symbolErrors || $compileErrors ? 1 : 0);
