<?php
// An imported number field accepts the ordinary ways of writing its own key,
// decided by what that field asks for. Everything else stays wrong, and
// hand-authored questions grade exactly as they did.
if (PHP_SAPI !== 'cli') exit(2);
define('SIM_NAME', 'units');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';

$checks = 0;
function formCheck(bool $ok, string $description): void {
    global $checks;
    if (!$ok) throw new RuntimeException($description);
    ++$checks;
}
function formItem(string $prompt, string $number): array {
    return ['type'=>'number', 'points'=>1, 'worksheetImport'=>true, 'approved'=>true,
        'prompt'=>$prompt, 'number'=>$number, 'tolerance'=>'0'];
}
function formSet(string $shared, array $fields): array {
    $parts = [];
    foreach ($fields as [$prompt, $number])
        $parts[] = ['type'=>'number', 'points'=>1, 'prompt'=>$prompt, 'number'=>$number, 'tolerance'=>'0'];
    return ['type'=>'multipart', 'points'=>count($parts), 'worksheetImport'=>true, 'approved'=>true,
        'prompt'=>$shared, 'parts'=>$parts];
}
function formScore(array $compiled, array $post): array {
    global $DBH;
    $engine = stemStudioStandalone($DBH, $compiled, 7, true);
    $_POST = $post;
    try { $score = $engine->scoreQuestion(0); }
    finally { $_POST = []; }
    formCheck(empty($score['errors']), 'Scoring errors for '.json_encode($post));
    return [$score['raw'], $engine->getState()];
}
// Grade one box through the native engine and the teacher's trial.
function formGrade(array $item, int $part, string $answer, int $expected): void {
    global $DBH;
    $multi = $item['type'] === 'multipart';
    $name = $multi ? 'qn'.(1000+$part) : 'qn0';
    $label = json_encode([($multi ? $item['parts'][$part] : $item)['prompt'], $answer], JSON_UNESCAPED_UNICODE);
    [$raw] = formScore(stemStudioCompileQuestion($item, true), [$name=>$answer]);
    formCheck((float)$raw[$multi ? $part : 0] === (float)$expected, ($expected ? 'Rejected ' : 'Accepted ').$label);
    $trial = stemStudioTrial($DBH, $item, [$name=>$answer], true);
    formCheck((float)$trial['parts'][$multi ? $part : 0]['credit'] === (float)$expected, 'Trial grade for '.$label);
}
function formCases(array $item, array $cases): void {
    foreach ($cases as $part => [$right, $wrong]) {
        foreach ($right as $answer) formGrade($item, $part, $answer, 1);
        foreach ($wrong as $answer) formGrade($item, $part, $answer, 0);
    }
}

formCases(formItem("Angle R is supplementary to an 85 degree angle.\n∠R = ___", '95'), [[['∠R = 95°','m∠R = 95','m ∠ R=95 degrees','95'],
    ['∠S=95','∠r=95','R = 95','∠R = 95 radians','∠R=94°','∠R=∠S=95°']]]);
formCases(formItem("Triangle ABC is equilateral.\nm∠ABC = ___", '60'), [[['m∠ABC=60°','∠ABC = 60'],
    ['∠B=60','∠ACB=60','m∠ABC=61','∠ABC=60 radians']]]);

// Line quantities. Each field takes its own point and name, never another's.
$lines = formSet('Line A crosses both axes.', [['y-intercept: ___', '6'], ['x-intercept: ___', '-3'],
    ['Slope: ___', '2'], ['Slope: ___', '-0.5']]);
formCases($lines, [
    [['6', '6.0', '(0, 6)', '(0,6)', '( 0 , 6 )', '(0.0, 6)', '(-0, 6)', 'y = 6', 'y=6', 'Y = 6', 'b = 6',
            'y-intercept = 6'],
        ['(6, 0)', 'x = 6', '(0, 5)', '(0, -6)', '(1, 6)', '(0.001, 6)', 'y = 5', 'y = -6', 'm = 6', 'x-intercept = 6',
            'y = 6x', 'y = x + 6', '0, 6', '(0, 6', '0, 6)', '[0, 6]', '(0, 6), (-3, 0)', 'y = (0, 6)', '6°',
            '6 degrees', '6/1', '12/2', 'w = 6', 'y = 6 or 5', '(0, 6) or (0, 5)', 'y - 6', '-y = 6', '6 = y']],
    [['-3', '(-3, 0)', '(−3, 0)', '(-3,0.0)', 'x = -3', 'x=−3', 'X = -3', 'x-intercept = -3'],
        ['(0, -3)', 'y = -3', 'b = -3', 'm = -3', '(-3, 1)', '(3, 0)', 'x = 3', '-x = 3', 'x = -3y']],
    [['2', 'm = 2', 'M=2', 'slope = 2', 'Slope = 2', '2/1', 'm = 2/1'],
        ['-2', 'b = 2', 'y = 2', 'x = 2', '(0, 2)', '(2, 0)', '2x', '4/2', '2/-1', '1/2', '2/0', 'm = 1/2', '2°']],
    [['-0.5', '-1/2', '−1/2', 'm = -1/2', 'm = -0.5'],
        ['0.5', '1/2', '-1/-2', '-2/4', '-2/1', '-1/3', 'b = -0.5']],
]);

// A leading note of where on the page the field sits changes nothing.
foreach (['Top left graph. ', 'Top right graph (red line). ', 'Graph 2: ', 'Line A. ', 'Bottom: ',
        'b) Upper graph, blue line: ', 'The second figure - '] as $where) {
    $placed = formSet('Find the intercepts and slope of each line from its graph.',
        [[$where.'y-intercept:', '4'], [$where.'x-intercept:', '4'], [$where.'Slope: ___', '-1']]);
    formCases($placed, [
        [['4', '(0, 4)', 'y = 4'], ['(4, 0)', 'x = 4', 'm = 4', '(0, -4)', 'y = -4']],
        [['4', '(4, 0)', 'x = 4'], ['(0, 4)', 'y = 4', 'b = 4', '(-4, 0)']],
        [['-1', 'm = -1', 'slope = -1'], ['1', 'm = 1', 'b = -1', 'y = -1', '(0, -1)']],
    ]);
}
// A quantity the note only mentions is not the one asked, and a note that is
// more than a place stays part of the request.
foreach (['Slope graph. Height: ___', 'Top left graph (find the slope). Height: ___',
        'Graph of the y-intercept: Height: ___', 'Top left graph. y-intercept minus 1:',
        'Top left graph. Point of the y-intercept and slope:'] as $prompt) {
    $item = formItem($prompt, '4');
    formCheck(stemStudioNumberFormToken($item, 0, $item) === '', 'No forms for '.$prompt);
    formCases($item, [[['4'], ['(0, 4)', 'y = 4', 'm = 4']]]);
}

// The quantity asked for decides, not every quantity the sentence mentions.
formCases(formItem('Find the y-intercept of a line that passes through (2, 1) and has a slope of -3.', '7'),
    [[['7', '(0, 7)', 'b = 7', 'y = 7'], ['(7, 0)', 'x = 7', 'm = 7', '(2, 7)', '-3']]]);
formCases(formItem('Find the x-intercept of the line y = 2x - 8.', '4'),
    [[['4', '(4, 0)', 'x = 4'], ['(0, 4)', 'y = 4', '(0, -8)', '-8']]]);
formCases(formItem('Find the slope of the line with y-intercept 4 through (1, 3).', '-1'),
    [[['-1', 'm = -1', '-1/1'], ['y = -1', '(0, -1)', 'b = -1', '-1/-1', '1/1']]]);
formCases(formItem('In y = a + bx, what is the y-intercept?', '4'), [[['4', '(0, 4)', 'y = 4'], ['b = 4']]]);
formCases(formItem('Find the y-intercept of the line y = x.', '0'),
    [[['0', '(0, 0)', 'y = 0'], ['x = 0', '(0, 1)', '(1, 0)']]]);
// Ordinary wordings of one request, including ones that give the other quantity.
formCases(formItem('Find the slope of the line which passes through (1, 2) and (3, 8).', '3'),
    [[['3', 'm = 3', '3/1'], ['y = 3', 'b = 3', '(0, 3)']]]);
formCases(formItem('Find the slope of the line with x-intercept 2 and y-intercept 4.', '-2'),
    [[['-2', 'm = -2', '-2/1'], ['x = -2', 'y = -2', 'b = -2', '(0, -2)', '(-2, 0)']]]);
formCases(formItem('What is the y-intercept of the line with slope 2 and x-intercept -3?', '6'),
    [[['6', '(0, 6)', 'y = 6'], ['(6, 0)', 'x = 6', 'm = 6']]]);
foreach (['What is the slope of the line in the graph?'=>'slope;frac', 'Find the y-intercept of the graph.'=>'yint',
        'Use the graph below. Find the x-intercept.'=>'xint', 'Find the x–intercept.'=>'xint'] as $prompt=>$forms) {
    $item = formItem($prompt, '3');
    formCheck(stemStudioNumberFormToken($item, 0, $item) === 'studioform='.$forms, 'Forms for '.$prompt);
}
foreach (['Find the slope, then use it to predict y when x = 4.', 'Find the slope. Add 3 to it.',
        'Graph the line and find the slope.', 'Find the slope of the line and the y-intercept of 3x + 4y = 12.',
        'Find the slope of the line and the y-intercept of 2x + y = 5.',
        'Find the slope and the y-intercept of 3 - 2x = y.'] as $prompt) {
    $item = formItem($prompt, '3');
    formCheck(stemStudioNumberFormToken($item, 0, $item) === '', 'No forms for '.$prompt);
}
// Degrees of heat are not an angle.
foreach (['How many degrees did the water cool?', 'The water cooled by ___°.', 'The thermometer reads ___°.'] as $prompt)
    formCases(formItem($prompt, '12'), [[['12'], ['12°', '12 degrees', '12degree']]]);
formCases(formItem('How many degrees is each angle of an equilateral triangle?', '60'),
    [[['60', '60°', '60 degrees'], ['x = 60']]]);
// A letter the sentence only mentions is not the blank's name.
formCases(formItem('When a = 14, half of a = ___', '7'), [[['7'], ['a = 7', '7°']]]);
// A rounded or decimal key is not silently matched by its fraction.
formCases(formItem('Find the slope of the line 3y = x.', '0.33'), [[['0.33', 'm = 0.33'], ['1/3', 'm = 1/3']]]);

// Degrees belong to angles, and only the field's own name can be equated.
$angles = formSet('Determine the measures of the unknown angles.', [['a°', '53'], ['b = ___°', '127'], ['c', '39']]);
formCases($angles, [
    [['53', '53°', '53 °', '53degree', '53 degrees', '53 deg', '53º', 'a = 53', 'a=53°', 'a = 53degree'],
        ['b = 53', 'c = 53', 'A = 53', 'x = 53', '53°C', '53degreeC', '53°F', '53 radians', '53°°', '53 m', '54°',
            '-53°', '(0, 53)', '53/1', 'a = 53 = b', '53° + 1', 'a = b = 53']],
    [['127°', 'b = 127°', '127degree'], ['a = 127', '53°', '127°C', '(127, 0)']],
]);
formCases(formItem('Find the measure of the angle supplementary to 140 degrees.', '40'),
    [[['40', '40°', '40 degrees'], ['B = 41', '40 radians', '(0, 40)']]]);
formCases(formItem('Solve for n: 3n + 2 = 17', '5'),
    [[['5', 'n = 5', 'n=5'], ['N = 5', 'x = 5', 'm = 5', '5°', '5/1', '(0, 5)', '3n = 5']]]);
formCases(formItem('v = ___', '12'), [[['12', 'v = 12'], ['u = 12', '12°', 't = 12']]]);

// No extra form where the field asks for something else, two things, or a bare number.
foreach ([
    ['Find the degree of the polynomial x^5 + 1.', '5'],
    ['The temperature rose to what value in degrees?', '40'],
    ['Water freezes at ___ degrees.', '32'],
    ['Find the angle in radians divided by pi.', '2'],
    ['Give the angle in degrees as a number without the degree sign. Find the missing angle.', '53'],
    ['Find the x- and y-intercepts of y = x - 4.', '4'],
    ['Find the slope and y-intercept of y = 2x + 4.', '4'],
    ['Find the y-coordinate of the y-intercept.', '4'],
    ['Find the slope, y-intercept of y = 2x + 4.', '4'],
    ['Find the slope or the y-intercept of y = 4x + 4.', '4'],
    ['Find the y-intercept, then double it.', '8'],
    ['What is twice the y-intercept of y = x + 4?', '8'],
    ['Add 1 to the y-intercept of y = x + 4.', '5'],
    ['What is 12 divided by 4?', '3'],
    ['Find the slope of the line through (1, 2) and (3, 8). Give only the number.', '3'],
] as [$prompt, $number]) {
    $item = formItem($prompt, $number);
    formCheck(stemStudioNumberFormToken($item, 0, $item) === '', 'No forms for '.$prompt);
    formCases($item, [[[$number], ["(0, $number)", "($number, 0)", "y = $number", "x = $number", "m = $number",
        $number.'°', $number.'/1']]]);
}
// A small count can be spelled out or carry the noun the question counts.
formCases(formItem('How many angles does a hexagon have?', '6'),
    [[['6', 'six', 'Six', 'six.', '6 angles', 'six angles', '6 Angles'],
        ['seven', '7 angles', '6 sides', 'six sides', '6 angle', 'angles', 'a half dozen', '6°', '(0, 6)', 'y = 6',
            '6:1', '6 angles 6', 'sixty', 'about six', '']]]);
formCases(formItem('a. How many students participated in the survey?', '68'),
    [[['68', '68 students'], ['86 students', '68 people', '68 dogs', '68 student', 'sixty-eight', 'students 68',
        '68 students and 2', '68%', '']]]);
formCases(formItem('e. How many people over 60 are against increasing the minimum wage?', '20'),
    [[['20', 'twenty', '20 people', 'twenty people'], ['20 students', '60', '60 people', '20 wages', 'thirty']]]);
formCases(formItem('How many female are there?', '8'),
    [[['8', 'eight', '8 female', '8 females'], ['8 males', '8 male', 'nine']]]);
formCases(formItem('How many children did the couple in row III have?', '1'),
    [[['1', 'one', '1 child', 'one children'], ['1 couple', '1 row', 'two', '1 childs']]]);
formCases(formItem('How many sports teams are there?', '3'), [[['3 teams', '3 sports teams'], ['3 sports', '3 sport']]]);
formCases(formItem('How many students ride bikes?', '4'), [[['4 students', 'four'], ['4 bikes', '4 ride']]]);
formCases(formItem('How many have the disease?', '1'), [[['1', 'one'], ['two', '1 disease', '1 have']]]);
foreach ([
    ['How many angles does a hexagon have? Write your answer in words.', '6'],
    ['How many degrees is each angle of an equilateral triangle?', '60'],
    ['How many hundreds are in 500?', '5'],
    ['How many square feet is the rug?', '12'],
    ['How many miles per hour is the car going?', '12'],
    ['How many students are there, and what percent are absent?', '12'],
    ['How many boxes are there? Then find the total mass.', '12'],
    ['How many boxes are there if each box holds 2.5 kg?', '2.5'],
    ['What is 12 divided by 4?', '3'],
] as [$prompt, $number]) {
    $item = formItem($prompt, $number);
    formCheck(!preg_match('/words|noun:/', stemStudioNumberFormToken($item, 0, $item)), 'Count forms for '.$prompt);
}

// Ratio notation only where the question asks for a ratio, and only n:1.
formCases(formItem("Energy Review\nWhat is the ideal mechanical advantage of a pulley with 5 supporting ropes?", '5'),
    [[['5', '5:1', '5 : 1', '5 to 1'], ['1:5', '5:2', '10:2', '6:1', 'five:1', '5:1:1', '-5:1', 'five', '5 ropes']]]);
formCases(formItem('What is the ratio of boys to girls?', '3'), [[['3', '3:1'], ['1:3', '2:1', '3:2', '6:2']]]);
foreach (['How long is a ramp whose ideal mechanical advantage is 5?', 'If the ratio is 5, find x.',
        'What is the common ratio of the sequence?', 'What is the ratio as a decimal?',
        'What is the force needed if the mechanical advantage is 2?'] as $prompt) {
    $item = formItem($prompt, '5');
    formCheck(!str_contains(stemStudioNumberFormToken($item, 0, $item), 'ratio'), 'Ratio form for '.$prompt);
    formCases($item, [[['5'], ['5:1']]]);
}
$counted = formItem('How many angles does a hexagon have?', '6');
unset($counted['worksheetImport']);
foreach (['six', '6 angles'] as $answer) formGrade($counted, 0, $answer, 0);

$item = formItem('Find the slope of y = 2x. Round your answer to the nearest tenth.', '2');
formCheck(!str_contains(stemStudioNumberFormToken($item+['sourceRoundPlaces'=>1], 0, $item+['sourceRoundPlaces'=>1]), 'frac'), 'No fraction for a rounded slope');
$item = formItem('Write the slope of y = 2x as a decimal or integer.', '2');
formCases($item, [[['2', 'm = 2'], ['2/1']]]);

// Hand-authored questions compile and grade as before.
foreach ([[$lines, 0, ['(0, 6)', 'y = 6', 'b = 6']], [$lines, 2, ['m = 2', '2/1']],
        [$angles, 0, ['53°', '53degree', 'a = 53']],
        [formItem('Find the x-intercept of the line y = 2x - 8.', '4'), 0, ['(4, 0)', 'x = 4']]] as [$item, $part, $forms]) {
    unset($item['worksheetImport']);
    $compiled = stemStudioCompileQuestion($item, true);
    formCheck(!str_contains($compiled['control'], 'studioform'), 'Hand-authored control');
    foreach ($forms as $answer) formGrade($item, $part, $answer, 0);
    $multi = $item['type'] === 'multipart';
    formGrade($item, $part, $multi ? $item['parts'][$part]['number'] : $item['number'], 1);
}

// The saved response stays as typed; later questions read the bare number.
$compiled = stemStudioCompileQuestion($lines, true);
[$raw, $state] = formScore($compiled, ['qn1000'=>'(0, 6)', 'qn1001'=>'x = -3', 'qn1002'=>'m = 2/1', 'qn1003'=>'-1/2']);
formCheck(array_map('floatval', $raw) === [1.0, 1.0, 1.0, 1.0], 'All parts together');
formCheck($state['stuanswers'][1][0] === '(0, 6)' && $state['stuanswers'][1][2] === 'm = 2/1', 'Saved spelling');
formCheck((float)$state['stuanswersval'][1][0] === 6.0 && (float)$state['stuanswersval'][1][3] === -0.5,
    'Value for dependent questions');

// A printed probability distribution fixes x exactly. No fraction is
// required to be reduced and no rounded value should earn credit.
$chance = formSet("A spinner has two outcomes.\nThe probability of 1 is x.\nThe probability of 2 is 4x.",
    [['(a) Calculate the value of x', '0.2'], ['(b) How many outcomes are even?', '1']]);
formCases($chance, [
    [['1/5','2/10','x = 3/15','.2','0.2000','(1/5)','1 ⁄ 5'],
        ['0.199999999999999999','0.20000000000000001','2/11','1/0','y = 1/5','1/5 m','2 0/100','1/5 + 0']],
    [['1'],['1/1','x = 1','1/5']]
]);
[$raw,$state] = formScore(stemStudioCompileQuestion($chance, true), ['qn1000'=>'x = 3/15','qn1001'=>'1']);
formCheck($state['stuanswers'][1][0]==='x = 3/15', 'Probability fraction lost on save');
formCheck((float)$state['stuanswersval'][1][0]===0.2, 'Probability value lost for dependent work');
foreach (['key','margin','rounding','ask','outcome','source','manual'] as $edit) {
    $changed=$chance;
    if ($edit==='key') $changed['parts'][0]['number']='0.4';
    if ($edit==='margin') $changed['parts'][0]['tolerance']='0.01';
    if ($edit==='rounding') $changed['prompt'].="\nRound to two decimal places.";
    if ($edit==='ask') $changed['parts'][0]['prompt']='Find the value of y.';
    if ($edit==='outcome') $changed['prompt'].="\nThe probability of 1 is x.";
    if ($edit==='source') $changed['parts'][0]['sourceRoundPlaces']=2;
    if ($edit==='manual') unset($changed['worksheetImport']);
    formCheck(!str_contains(stemStudioNumberFormToken($changed,0,$changed['parts'][0]),'exactfrac'),
        'Inherited probability rule after changing '.$edit);
}

// Units, significant figures and variants keep their own strict rules.
foreach (['units'=>'m', 'sigfigs'=>'2', 'variants'=>'1,6'] as $field => $value) {
    $item = formItem('y-intercept: ___', '6') + [];
    $item[$field] = $value;
    formCheck(stemStudioNumberFormToken($item, 0, $item) === '', 'No forms with '.$field);
}
// The reducer returns the typed text whenever the whole response is not a form.
foreach (['', 'DNE', 'oo', '6 7', 'y = six', 'y =', '(0, )', '(0, 6)x', 'x = 6 degrees'] as $given)
    formCheck(stemStudioReduceNumberForm($given, 'studioform=yint') === $given, 'Unchanged '.$given);
formCheck(!preg_match('/Caught error|Warning|Notice|Deprecated/', $engineNoise), 'Native diagnostics');
echo "$checks imported number form, native scoring, trial and hand-authored checks passed\n";
