<?php
// Imported worksheets accept the ordinary ways of writing a right answer:
// measurements without units the question never asked for, small counts as
// words or with the counted noun, ratios as n:1, unwritten coefficients of 1
// and block headings that are not cross-references. Each has its must-fail
// list. Hand-authored questions grade as before.
if (PHP_SAPI !== 'cli') exit(2);
define('SIM_NAME', 'units');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';

$checks = 0;
function answerCheck(bool $ok, string $description): void {
    global $checks;
    if (!$ok) throw new RuntimeException($description);
    ++$checks;
}
function answerScore(array $compiled, array $post): array {
    global $DBH;
    $_POST = $post;
    try { $score = stemStudioStandalone($DBH, $compiled, 7, true)->scoreQuestion(0); }
    finally { $_POST = []; }
    answerCheck(empty($score['errors']), 'Scoring errors for '.json_encode($post));
    return array_map('floatval', $score['raw']);
}
function answerCases(array $item, array $cases, string $label): void {
    $compiled = stemStudioCompileQuestion($item, true);
    foreach ($cases as $part => [$right, $wrong]) {
        $name = $item['type'] === 'multipart' ? 'qn'.(1000+$part) : 'qn0';
        foreach ([[$right, 1.0], [$wrong, 0.0]] as [$answers, $expected])
            foreach ($answers as $answer) answerCheck(answerScore($compiled, [$name=>$answer])[$part] === $expected,
                ($expected ? 'Rejected ' : 'Accepted ').$label.' part '.$part.': '.json_encode($answer, JSON_UNESCAPED_UNICODE));
    }
}

// Measurements.
function measured(string $prompt, array $keys, array $extra = []): array {
    $parts = [];
    foreach ($keys as $i=>$key) $parts[] = ['type'=>'string', 'points'=>1, 'prompt'=>chr(97+$i).' ___',
        'blankanswer'=>$key, 'blankalt1'=>'', 'blankalt2'=>'',
        'quantityAnswer'=>stemStudioQuantityKind($key), 'quantityUnit'=>''];
    return ['type'=>'multipart', 'points'=>count($parts), 'worksheetImport'=>true, 'approved'=>true,
        'prompt'=>$prompt, 'parts'=>$parts] + $extra;
}
$figure = ['diagram'=>['id'=>'cell-diagram', 'alt'=>'Graph']];
$graph = measured('Use the velocity-time graph. What is the acceleration of the car in each section?',
    ['3 m/s²', '0 m/s²', '−3 m/s²', '1 m/s²'], $figure);
answerCases($graph, [
    [['3', '3.0', '3.00', '3 m/s²', '3 m/s^2', '3 m/s/s'],
        ['3.004', '3.004 m/s²', '-3', '4', '30', '2.96', '3.04', '3.04 m/s²', '3 m/s', '3 m', '3 kg', '3 km/s²', '3 apples', 'three',
            '3 or 4', '']],
    [['0', 'zero', 'Zero', '0 m/s²', '0.0'], ['1', '0.001', '-1', '0 kg', '0 m/s', 'zero m', 'none', 'nothing', '']],
    [['-3', '−3', '-3 m/s²', '-3 m/s/s'], ['3', '-2.96', '-3.04 m/s²', '3 m/s²', '-3 m/s', '']],
    [['1', '1 m/s²', '1.0'], ['1.001', '0.96', '1.04 m/s²', '-1', '1 s', '']],
], 'graph reading');
$distance = measured('How far does the car travel in each section?', ['60 m', '0 m']);
answerCases($distance, [
    [['60', '60 m', '60.0'], ['60.05', '60.4', '59.6 m', '60 km', '60 cm', '60 s', '6', '-60', '']],
    [['0', 'zero', '0 m'], ['0.05', '0 kg', '']],
], 'exact distance');
$rounded = measured('How much kinetic energy does each ball have?', ['7.72 J']);
$rounded['parts'][0]['quantityNear'] = true;
$rounded['parts'][] = $rounded['parts'][0];
$rounded['points'] = 2;
unset($rounded['parts'][1]['quantityNear']);
answerCases($rounded, [
    // Working that rounds is not a tolerance anyone stated: both are exact.
    [['7.72', '7.72 J'], ['7.729', '7.713 J', '7.75', '7.7', '77.2', '7.72 W', '-7.72']],
    [['7.72'], ['7.729', '7.713 J']],
], 'rounded value');
$time = measured('How long does each trip take?', ['90 min', '2 h 30 min']);
answerCases($time, [
    [['90', '90 min', '1.5 h'], ['1.5', '91', '90 h', '90 m', '']],
    [['2 h 30 min', '150 min'], ['150', '2', '2.5', '230']],
], 'duration');
foreach (['What is the speed of each runner? Include units in your answers.',
        'What is the speed of each runner? Label your answers.',
        'What is the speed of each runner in SI units?'] as $prompt) {
    $item = measured($prompt, ['3 m/s', '0 m/s']);
    answerCases($item, [[['3 m/s'], ['3', '3 m/s²']], [['0 m/s'], ['0', 'zero']]], $prompt);
}
// A course heading is not a request for units, and a conversion keeps them.
answerCases(measured("Physics Unit 6: Energy Review\nWhat is the speed of each cart?", ['3 m/s', '4 m/s']),
    [[['3', '3 m/s'], ['4', '3 m']]], 'unit heading');
answerCases(measured('Convert the speed of each cart.', ['3 m/s', '4 m/s']), [[['3 m/s'], ['3']]], 'conversion');
// Controls written before these rules keep their own.
quiet(static fn() => loadlibrary('stemstudioquantity'));
answerCheck(stemstudiowrittenquantity('3', '3 m/s²', 'measure') === 0 &&
    stemstudiowrittenquantity('zero', '0 m', 'measure') === 0 &&
    stemstudiowrittenquantity('3 m/s²', '3 m/s²', 'measure') === 1, 'Earlier control changed');
// The reader's rounded working marks the key as rounded.
foreach (['150/19.4 = 7.7319… ≈ 7.73 J'."\nFinal answer: 7.73 J"=>true, 'Final answer: 7.73 J'=>false] as $work=>$near) {
    $upgraded = ['type'=>'essay', 'points'=>1, 'worksheetImport'=>true, 'prompt'=>'What is the energy of the ball? ___',
        'referenceKey'=>'7.73 J', 'sourceCheck'=>['version'=>1, 'pageHash'=>str_repeat('a', 64)],
        'responseLayout'=>['fields'=>[['kind'=>'value', 'box'=>[]]], 'owner'=>0, 'figureBox'=>[]]];
    stemStudioUpgradeQuantities($upgraded, [1=>$work]);
    answerCheck(($upgraded['type'] ?? '') === 'string' && !empty($upgraded['quantityNear']) === $near,
        'Rounded mark for '.$work);
}

// Balancing: an empty box counts as 1 once the rest is written.
function balanced(string $equation, array $keys): array {
    $parts = [];
    foreach ($keys as $i=>$key)
        $parts[] = ['type'=>'number', 'points'=>1, 'prompt'=>'Blank '.($i+1).' [blank]', 'number'=>$key, 'tolerance'=>'0'];
    return ['type'=>'multipart', 'points'=>count($keys), 'worksheetImport'=>true, 'approved'=>true,
        'prompt'=>"Balance the following chemical equations.\n".$equation, 'parts'=>$parts];
}
function balancedScore(array $item, array $boxes): array {
    $post = [];
    foreach ($boxes as $i=>$value) $post['qn'.(1000+$i)] = $value;
    return answerScore(stemStudioCompileQuestion($item, true), $post);
}
$bromide = balanced('[1] Al(OH)₃ + [2] HBr → [3] AlBr₃ + [4] H₂O', ['1', '3', '1', '3']);
foreach ([
    [['', '3', '', '3'], [1., 1., 1., 1.]], [['1', '3', '1', '3'], [1., 1., 1., 1.]],
    [['', '3', '1', '3'], [1., 1., 1., 1.]], [[' ', '3', "\t", '3'], [1., 1., 1., 1.]],
    [['', '', '', ''], [0., 0., 0., 0.]], [[' ', ' ', ' ', ' '], [0., 0., 0., 0.]],
    [['', '3', '', ''], [0., 1., 0., 0.]], [['', '3', '', 'x'], [0., 1., 0., 0.]],
    [['', '3', '', '0'], [0., 1., 0., 0.]], [['0', '3', '', '3'], [0., 1., 1., 1.]],
    [['2', '3', '', '3'], [0., 1., 1., 1.]], [['1', '', '1', ''], [1., 0., 1., 0.]],
] as [$boxes, $expected])
    answerCheck(balancedScore($bromide, $boxes) === $expected, 'Coefficients '.json_encode($boxes));
$salt = balanced('[1] NaOH + [2] HCl → [3] NaCl + [4] H₂O', ['1', '1', '1', '1']);
answerCheck(balancedScore($salt, ['', '', '', '']) === [0., 0., 0., 0.], 'A blank equation of 1s earned credit');
answerCheck(balancedScore($salt, ['1', '', '', '']) === [1., 1., 1., 1.], 'A started equation of 1s');
// The importer's own card for a balancing line, every coefficient 1.
$imported = ['type'=>'essay', 'points'=>4, 'worksheetImport'=>true,
    'prompt'=>"Balancing Practice\nBalance the following chemical equations.\n___ NaOH + ___ HCl → ___ NaCl + ___ H₂O",
    'responseLayout'=>['owner'=>0, 'fields'=>[['kind'=>'written', 'box'=>[]]]]];
stemStudioNumberedBalanceCard($imported);
answerCheck($imported['type'] === 'multipart' && count($imported['parts']) === 4, 'The importer did not split the line');
foreach ($imported['parts'] as $i=>$part)
    $imported['parts'][$i] = ['type'=>'number', 'number'=>'1', 'tolerance'=>'0'] + $part;
$imported['approved'] = true;
foreach ([['', '', '', ''], [' ', ' ', ' ', ' ']] as $empty)
    answerCheck(balancedScore($imported, $empty) === [0., 0., 0., 0.], 'A blank imported equation earned credit');
answerCheck(answerScore(stemStudioCompileQuestion($imported, true), []) === [0., 0., 0., 0.],
    'An imported equation with nothing sent earned credit');
answerCheck(balancedScore($imported, ['', '', '1', '']) === [1., 1., 1., 1.], 'A started imported equation of 1s');
// Nothing changes for hand-authored cards, unbalanced keys or other prompts.
$authored = $bromide;
unset($authored['worksheetImport']);
$unbalanced = balanced('[1] Al(OH)₃ + [2] HBr → [3] AlBr₃ + [4] H₂O', ['1', '3', '1', '2']);
$other = ['prompt'=>'Count the [1] apples → [2] pears.'] + balanced('', ['1', '3']);
foreach ([$authored, $unbalanced, $other] as $item)
    answerCheck(!str_contains(stemStudioCompileQuestion($item, true)['control'], 'stemstudioblankcoefficient'),
        'Rule added to '.$item['prompt']);
answerCheck(balancedScore($authored, ['', '3', '', '3']) === [0., 1., 0., 1.], 'Hand-authored blanks');

// A block heading names the card's own range.
$arc = "Practice A\nIn Exercises 1–8, identify the given arc. Then find the measure of the arc.\n⌒AB";
foreach ([
    [false, 'Page 1 · 1', $arc], [false, 'Page 1 · 8', $arc], [false, 'Page 1 · 3a', $arc],
    [false, 'Page 2 · 4', 'For Problems 3 - 6, solve each equation.'],
    [false, 'Page 2 · 4', 'In Questions 3 through 6 find x.'],
    [false, 'Page 2 · 4', 'In exercises 3 to 6, use the figure to name each arc.'],
    [true, 'Page 1 · 9', $arc], [true, 'Page 1 · Warm-up', $arc], [true, '', $arc],
    [true, 'Page 1 · 8', 'Use your answers to Exercises 1–8.'],
    [true, 'Page 1 · 3', 'In Exercises 1–8, use the graph from Exercise 2.'],
    [true, 'Page 1 · 3', 'In Exercises 1–8, compare with your previous answer.'],
    [true, 'Page 1 · 3', 'In Exercises 1–8, use what you found to finish.'],
    [true, 'Page 1 · 3', 'In Exercises 1–8 you measured arcs. Add them.'],
    [true, 'Page 1 · 3', 'Using your answer to Exercise 3, find x.'],
    [true, 'Page 1 · 5', 'In Exercises 5–8, find x using the table in Exercises 1–4.'],
    [true, 'Page 1 · 3', 'Use the graph from Exercises 1–8, then find x.'],
] as [$held, $title, $prompt]) {
    $item = ['worksheetImport'=>true, 'title'=>$title, 'type'=>'essay', 'prompt'=>$prompt];
    answerCheck(stemStudioDependsOnProblem($item) === $held, ($held ? 'Released ' : 'Held ').$title.' '.$prompt);
    $parent = ['type'=>'multipart', 'parts'=>[['prompt'=>$prompt]], 'prompt'=>'Answer both.'] + $item;
    answerCheck(stemStudioDependsOnProblem($parent) === $held, 'Part of '.$prompt);
}
answerCheck(!preg_match('/Caught error|Warning|Notice|Deprecated/', $engineNoise), 'Native diagnostics');
echo "$checks forgiving answer checks passed\n";
