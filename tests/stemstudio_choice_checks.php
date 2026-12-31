<?php
// Offline native preview and score checks. Derive the expected submissions
// from student-visible labels and field names, independently of the maps.
if (PHP_SAPI !== 'cli') exit(2);
define('SIM_NAME', 'units');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
$checks = 0;
function selectionCheck(bool $ok, string $why): void {
    global $checks;
    if (!$ok) throw new RuntimeException($why);
    ++$checks;
}

function selectionState(): array {
    $keys = ['_SESSION', '_POST', 'capturechoices', 'capturechoiceslivepoll', 'inline_choicemap',
        'choicesdata', 'curqsetid', 'questionmanualgrade', 'stemStudioLiveScoring'];
    return [array_intersect_key($GLOBALS, array_flip($keys)), $GLOBALS['RND'], serialize($GLOBALS['RND'])];
}

function selectionFields(DOMXPath $xp, int $box, string $type): array {
    $base = "//*[@id='qnwrap$box']";
    $name = "qn$box";
    $correct = $blank = [];
    if ($type === 'matching') {
        $pairs = ['Zero'=>'0', 'Pair'=>'2', 'Trio'=>'3'];
        $answers = [];
        foreach ($xp->query("$base//ul[contains(@class,'matchans')]/li") as $row) {
            $answers[] = trim($row->lastChild->textContent);
        }
        foreach ($xp->query("$base//select") as $row => $select) {
            $field = $select->getAttribute('name');
            $label = $xp->query("$base//label[@for='$field']")->item(0)->textContent;
            $options = [];
            foreach ($xp->query("option[@value!='-']", $select) as $i => $option) {
                $value = $answers[$i] ?? $option->textContent;
                $options[$value] = $option->getAttribute('value');
            }
            selectionCheck($field === "$name-$row" && isset($options[$pairs[$label]]), 'Missing matching prompt or option');
            $correct[$field] = $options[$pairs[$label]];
            $blank[$field] = '-';
        }
        selectionCheck(count($correct) === 3, 'Expected three printed pairs');
    } else {
        $multi = $type === 'multans';
        $labels = [];
        // The player adds a hidden field for an empty multi-select submission.
        foreach ($xp->query("$base//input[not(@type='hidden')]") as $input) {
            $id = $input->getAttribute('id');
            $value = $input->getAttribute('value');
            $label = $xp->query("$base//label[@for='$id']")->item(0)->textContent;
            $labels[] = $label;
            selectionCheck($input->getAttribute('name') === ($multi ? $name."[$value]" : $name) &&
                $input->getAttribute('type') === ($multi ? 'checkbox' : 'radio'), 'Unexpected POST field');
            if ($multi && in_array($label, ['0','2'], true)) $correct[$name][$value] = $value;
            if (!$multi && $label === '0') $correct[$name] = $value;
        }
        sort($labels, SORT_STRING);
        selectionCheck($labels === ($multi ? ['0','2','3','7'] : ['-1','0','1']), 'A zero or sparse option was lost');
    }
    return [$correct, $blank];
}

$one = ['type'=>'choices', 'points'=>1, 'prompt'=>'Choose zero.', 'correct'=>'0', 'wrong1'=>'1', 'wrong3'=>'-1'];
$many = ['type'=>'multans', 'points'=>2, 'prompt'=>'Select the even numbers.',
    'correct2'=>'0', 'correct6'=>'2', 'wrong3'=>'3', 'wrong6'=>'7'];
$pairs = ['type'=>'matching', 'points'=>3, 'prompt'=>'Match each group to its size.',
    'item1'=>'Zero', 'match1'=>'0', 'item3'=>'Pair', 'match3'=>'2', 'item4'=>'Trio', 'match4'=>'3'];
$manual = ['type'=>'essay', 'prompt'=>'Explain your choices.', 'points'=>1, 'referenceKey'=>'Private explanation'];
$number = ['type'=>'number', 'prompt'=>'How many items remain?', 'number'=>'591', 'points'=>1];
$mixed = ['type'=>'multipart', 'points'=>8, 'prompt'=>'Use the counts.',
    'parts'=>[$one, $manual, $many, $number, $pairs]];
$zeroWrong = ['correct'=>'1', 'wrong1'=>0] + $one;
// A restored choice map must not turn subsequent numeric zeroes into
// shuffled indices. The rounded version render must leave it intact too.
$optional = ['type'=>'multipart', 'points'=>1, 'prompt'=>'Do either.', 'bestOf'=>1,
    'parts'=>[['number'=>'0'] + $number, ['number'=>'1'] + $number]];
$variant = ['type'=>'number', 'points'=>1, 'prompt'=>'Read {{value}}.',
    'variants'=>"5,3.141\n6,4.321", 'sigfigs'=>'3'];
$twelve = ['type'=>'multans', 'points'=>1, 'prompt'=>'Select the even numbers.'];
for ($i = 1; $i <= 6; ++$i) {
    $twelve['correct'.($i === 1 ? '' : $i)] = (string)(2*$i);
    $twelve['wrong'.$i] = (string)(2*$i - 1);
}
$both = ['type'=>'multipart', 'points'=>6, 'prompt'=>'Match the groups.', 'parts'=>[
    ['item1'=>'', 'match1'=>''] + $pairs, ['item2'=>'One', 'match2'=>'1'] + $pairs,
]];
$items = [$one, $many, $pairs, $mixed, $optional, $variant, $zeroWrong, $manual, $twelve, $both];
$counts = [1, 1, 1, 4, 2, 1, 1, 0, 1, 2];
$_SESSION['choicemap'] = [0=>[0=>[15,16], 1000=>[0,2,1], 1001=>[1,0,2], 1002=>['old']], 75=>[0=>[8]]];
$_POST = ['qn0'=>'unrelated', 'qn1002'=>['0'], 'qn1004-0'=>'2'];
$inline_choicemap = 'unrelated';
$capturechoices = true;
$capturechoiceslivepoll = false;
$choicesdata = ['unrelated'];
$curqsetid = 23;
$questionmanualgrade = 'unrelated';
$stemStudioLiveScoring = true;
$prior = selectionState();
ob_start();
$reports = stemStudioCheckDraft($DBH, ['questions'=>$items], true);
selectionCheck(selectionState() === $prior, 'The preview replaced request state');
foreach ($items as $i => $item) {
    $report = $reports[$i];
    selectionCheck(($report['scoredParts'] ?? -1) === $counts[$i] && $report['seeds'] === [7,99,4242],
        $report['error'] ?? 'Wrong number of native score groups');
    selectionCheck(array_keys($report) === ['index','points','html','seeds','scoredParts'] &&
        !preg_match('/\bchecked\b|ansgrn|ansred|choicemap|unrelated|591|Private explanation/i', $report['html']),
        'Answers or private shuffle data reached the preview');
    $compiled = stemStudioCompileQuestion($item, true);
    selectionCheck(stemStudioCheckScoring($DBH, $item, $compiled) === $counts[$i] && selectionState() === $prior,
        'Direct check disagrees or leaked request state');
}
// Each defect must fail even if a correct answer alone would still score 1.
foreach ([[$one, '$answer = "0 or 1"'], [$one, '$overridescore = 1'],
    [$many, '$scoremethod = "answers"'], [$pairs, '$scoremethod = "allornothing"'],
    [$mixed, '$answer[0] = 2'], [$mixed, '$scoremethod[4] = "allornothing"']] as [$item, $change]) {
    $broken = stemStudioCompileQuestion($item, true);
    $broken['control'] .= "\n".$change;
    try {
        stemStudioCheckScoring($DBH, $item, $broken);
        throw new RuntimeException('An incorrect scoring rule passed the native checks');
    } catch (InvalidArgumentException $e) {
        selectionCheck(str_contains($e->getMessage(), 'part ') && selectionState() === $prior,
            'Failure exposed an answer or did not restore state');
    }
}
// A successful report needs complete, fresh permutations at every seed.
$maps = stemStudioCheckPreviewMaps($DBH, stemStudioCompileQuestion($one, true));
foreach ([[], array_diff_key($maps, [4242=>true]), [99=>[0=>[0,1,1]]] + $maps] as $badMaps) {
    try {
        stemStudioCheckScoring($DBH, $one, stemStudioCompileQuestion($one, true), $badMaps);
        throw new RuntimeException('A missing or invalid map bypassed the native check');
    } catch (InvalidArgumentException $e) {
        selectionCheck(selectionState() === $prior, 'A broken map leaked into the session');
    }
}
selectionCheck(ob_get_clean() === '', 'Renderer output escaped a scoring check');
unset($_SESSION['choicemap'], $inline_choicemap, $capturechoices, $capturechoiceslivepoll, $choicesdata,
    $stemStudioLiveScoring, $curqsetid, $questionmanualgrade);
$_POST = [];
$prior = selectionState();
stemStudioCheckDraft($DBH, ['questions'=>[$one]], true);
selectionCheck(selectionState() === $prior, 'Created a map or capture flag for an unrelated request');

foreach ([$one, $many, $pairs, $mixed] as $item) {
    $compiled = stemStudioCompileQuestion($item, true);
    foreach ([7,99,4242] as $seed) {
        $render = stemStudioRender($DBH, $compiled, $seed, true, false);
        $doc = new DOMDocument();
        $doc->loadHTML('<meta charset="utf-8">'.$render['html'], LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
        $xp = new DOMXPath($doc);
        foreach ($item['parts'] ?? [$item] as $i => $part) {
            if (!in_array($part['type'], ['choices','multans','matching'], true)) continue;
            $box = isset($item['parts']) ? 1000+$i : 0;
            [$correct, $blank] = selectionFields($xp, $box, $part['type']);
            $tests = stemStudioChoiceAttempts($part, $box, $_SESSION['choicemap'][0][$box]);
            selectionCheck($tests[0][0] == $correct && $tests[1][0] === $blank, 'The visible fields and preview check disagree');
            foreach ($tests as $n => [$post, $expected]) {
                $_POST = $post;
                $score = stemStudioStandalone($DBH, $compiled, $seed, true)->scoreQuestion(0, [$i=>true]);
                $credit = $n === 0 ? 1 : ($part['type'] === 'matching' && $n > 2 ? ($box ? 0.67 : 0.667) : 0);
                selectionCheck(empty($score['errors']) && (float)$score['raw'][$i] === (float)$credit && $expected === $credit,
                    'Wrong native full, empty, partial or distractor score');
            }
            $_POST = [];
        }
    }
}
echo "$checks native selection, matching, preview and isolation checks passed.\n";
