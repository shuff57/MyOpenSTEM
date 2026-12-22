<?php
// Hand-authored number questions. Exercise the scorer directly and through
// the question interpreter with synthetic answers and an in-memory database.
use IMathAS\assess2\questions\models\ScoreQuestionParams;
use IMathAS\assess2\questions\scorepart\NumberScorePart;

if (PHP_SAPI !== 'cli') exit(2);
define('SIM_NAME', 'units');
require __DIR__.'/sim_engine.php';

$checks = 0;
function isolationCheck(bool $ok, string $why): void {
    global $checks;
    if (!$ok) throw new RuntimeException($why);
    ++$checks;
}

function isolationScore(string $type, string $control, array $post, array $expected,
    bool $expectError = false, ?array $previous = null): array {
    global $DBH;
    $qn = $previous === null ? 0 : 1;
    $state = $previous ?? engineState(7);
    $state['qsid'][$qn] = $qn + 1;
    $state['seeds'][$qn] = 7 + $qn;
    $engine = new AssessStandalone($DBH);
    $engine->setQuestionData($qn + 1, [
        'id'=>$qn + 1, 'qtype'=>$type, 'control'=>$control, 'qtext'=>'Enter each answer.', 'qcontrol'=>'',
        'answer'=>'', 'solution'=>'', 'solutionopts'=>0, 'extref'=>'', 'hasimg'=>0, 'ownerid'=>1,
        'license'=>1, 'userights'=>0, 'deleted'=>0, 'a11yalt'=>0, 'a11yalttype'=>0,
        'avgtime'=>0, 'broken'=>0, 'lastmoddate'=>0
    ]);
    $engine->setState($state);
    $_POST = $post;
    try {
        $result = quiet(fn() => $engine->scoreQuestion($qn));
    } finally {
        $_POST = [];
    }
    isolationCheck($result['raw'] == $expected && !in_array(null, $result['raw'], true)
        && count($result['errors']) === (int)$expectError,
        'Unexpected grade for '.json_encode([$control, $post, $result]));
    return $engine->getState();
}

function isolationNumber(array $options, array $examples, array $expressions = []): void {
    global $RND;
    $control = '';
    foreach ($options as $name => $value) {
        $control .= '$'.$name.' = '.($expressions[$name] ?? json_encode($value, JSON_UNESCAPED_SLASHES))."\n";
    }
    foreach ($examples as $given => $expected) {
        $saved = null;
        if (is_array($expected)) [$expected, $saved] = $expected;
        $params = (new ScoreQuestionParams())->setQuestionNumber(0)->setQuestionPartNumber(0)
            ->setIsMultiPartQuestion(false)->setRandWrapper($RND)->setVarsForScorePart($options)
            ->setGivenAnswer((string)$given);
        $result = (new NumberScorePart($params))->getResult();
        $raw = $result->getRawScore();
        isolationCheck(is_numeric($raw) && $raw == $expected,
            'Unexpected direct grade for '.json_encode([$options, $given, $raw]));
        $state = isolationScore('number', $control, ['qn0'=>(string)$given], [$expected]);
        if ($saved !== null) {
            isolationCheck($result->getLastAnswerAsNumber() === $saved && $state['stuanswersval'][1] === $saved,
                'Unexpected saved number for '.json_encode([$options, $given, $saved, $state['stuanswersval'][1]]));
        }
    }
}

// Zero with a trailing decimal point must be a clean miss. Removing leading
// zeroes when counting significant digits leaves "." in these responses.
isolationNumber(['answer'=>'1 m', 'answerformat'=>'units', 'reqsigfigs'=>2], [
    '0. m'=>0, '-0. m'=>0, '+0. m'=>0, '00. m'=>0, '0.00 m'=>0,
    '1 m'=>0, '1.0 m'=>1, '100 cm'=>1, '-1.0 m'=>0
]);
$multi = <<<'CONTROL'
$anstypes = "number,number,number"
$answer[0] = 3
$answer[1] = "1 m"
$answerformat[1] = "units"
$reqsigfigs[1] = 2
$answer[2] = 2
CONTROL;
foreach ([['3','0. m',1,0], ['4','0. m',0,0], ['3','1.0 m',1,1]] as [$first, $middle, $a, $b]) {
    $state = isolationScore('multipart', $multi, ['qn1000'=>$first, 'qn1001'=>$middle, 'qn1002'=>'2'], [$a,$b,1]);
    isolationCheck($state['stuanswers'][1] === [$first,$middle,'2'], 'A saved answer crossed part boundaries');
}

// Trigger a real factory error independently of the decimal handling above.
// A missing scorer should record one error and no credit or saved response.
$state = isolationScore('multipart', str_replace('number,number,number', 'number,absentpart,number', $multi),
    ['qn1000'=>'3', 'qn1001'=>'1.0 m', 'qn1002'=>'2'], [1,0,1], true);
isolationCheck($state['stuanswers'][1] === ['3','','2'] && $state['stuanswersval'][1] === ['3','','2']
    && $state['scoreiscorrect'][1] === [1,0,1], 'A failed part inherited a sibling result');
$state = isolationScore('absentpart', '$answer = 5', ['qn0'=>'5'], [0], true);
isolationCheck($state['stuanswers'][1] === '' && $state['stuanswersval'][1] === '', 'Failed single part saved a result');

// Preserve established signed currency and percentage forms while rejecting
// pasted pairs of separate numbers or a dollar sign embedded between digits.
isolationNumber(['answer'=>-1234.5], [
    '-$1 234.50'=>1, '$-1 234.50'=>1, '$ -1 234.50'=>1, '-$ 1 234.50'=>1,
    '−$1 234.50'=>1, '-$1,234.50'=>1, '-1 234.50 $'=>1, '$1 234.50'=>0, '-1$234.50'=>0, '-12 34.50'=>0
]);
isolationNumber(['answer'=>1234], ['$ 1 234'=>1, '+$1 234'=>1, '12 34'=>0, '1 $ 234'=>0]);
isolationNumber(['answer'=>1234], [
    "1\t234"=>[0,''], "1\n234"=>[0,''], "1\r\n234"=>[0,''], "1\0"."234"=>[0,''],
    "1\u{202F}234"=>[1,'1234'], "1\u{A0}234"=>[1,'1234'], '1 234'=>[1,'1234']
]);
isolationNumber(['answer'=>'1234,56', 'answerformat'=>'orderedlist'], [
    "1\t234,56"=>[.5,',56'], "1 234,56"=>[1,'1234,56']
]);
isolationNumber(['answer'=>-1234.5, 'answerformat'=>'percent'], [
    '-1 234.50 %'=>1, '-1 234.50%'=>1, '1 234.50 %'=>0, '-1 234.50'=>0, '-12 34.50 %'=>0
]);

// Each pair gives the grade and the number available for follow-through.
// Invalid tokens stay empty without shifting the positions of valid siblings.
isolationNumber(['answer'=>12], [
    '1 2'=>[0,''], '1$2'=>[0,''], "1\t2"=>[0,''], "1\u{202f}2"=>[0,''], '1 2e0'=>[0,''],
    '12'=>[1,'12'], '13'=>[0,'13'], '-$1 234.50'=>[0,'-1234.50'], '1,234'=>[0,'1234']
]);
isolationNumber(['answer'=>12, 'answerformat'=>'percent'], [
    '1 2%'=>[0,''], '1$2%'=>[0,''], '12 %'=>[1,'12'], '1 234 %'=>[0,'1234']
]);
// Accounting notation keeps both outside digits and any precision zero.
isolationNumber(['answer'=>'-1234.50', 'answerformat'=>'parenneg', 'reqdecimals'=>'=2'], [
    '(1,234.50)'=>[1,'-1234.50'], '($1 234.50)'=>[1,'-1234.50'], '(1234.50)'=>[1,'-1234.50'],
    '(1234.5)'=>[0,'-1234.5'], '(-1234.50)'=>[0,''], '(12 34.50)'=>[0,''], '-1234.50'=>[1,'-1234.50']
]);
isolationNumber(['answer'=>-12, 'answerformat'=>'parenneg'], ['(12)'=>[1,'-12'], '(0123)'=>[0,'-0123']]);
isolationNumber(['answer'=>-12], ['(12)'=>[0,'']]);
// A malformed comma used to be replaced by eight nines before grading.
isolationNumber(['answer'=>1999999992], ['1,2'=>[0,''], '1,999,999,992'=>[1,'1999999992']]);
foreach (['list','orderedlist','exactlist'] as $format) {
    isolationNumber(['answer'=>'12,34', 'answerformat'=>$format], [
        '1 2,34'=>[.5,',34'], '12,3$4'=>[.5,'12,'], '1$2,3$4'=>[0,','],
        '12, 34'=>[1,'12,34'], '-$1 234.50, 34'=>[.5,'-1234.50,34']
    ]);
}
isolationNumber(['answer'=>'{12,34}', 'answerformat'=>'set'], [
    '{1 2,34}'=>[.5,',34'], '{12,3$4}'=>[.5,'12,'], '{12, 34}'=>[1,'12,34']
]);

// A subsequent hand-authored question can award follow-through for a valid
// but incorrect first answer. A pair of pasted digits cannot supply a value.
$follow = <<<'CONTROL'
$v = getstuans($stuanswersval,1)
$answer = 0
$answer = 2*$v if ($v!="")
CONTROL;
foreach ([['1 2','24',0], ['1$2','24',0], ['13','26',1], ['-$1 234.50','-2469',1]] as [$first,$second,$credit]) {
    $state = isolationScore('number', '$answer = 12', ['qn0'=>$first], [0]);
    isolationScore('number', $follow, ['qn1'=>$second], [$credit], false, $state);
}

// A computed decimal limit must retain its inclusive endpoints. Preserve
// explicit decimal strings, including the last digit of a student's answer.
$expr = ['abstolerance'=>'0.3 - 0.2'];
foreach ([1=>['0.9','1.1','0.89999999999999999','1.10000000000000001'],
    -1=>['-1.1','-0.9','-1.10000000000000001','-0.89999999999999999'],
    0=>['-0.1','0.1','-0.10000000000000001','0.10000000000000001']] as $key => [$lo,$hi,$under,$over]) {
    isolationNumber(['answer'=>$key, 'abstolerance'=>0.3 - 0.2], [$lo=>1, $hi=>1, $under=>0, $over=>0], $expr);
}
isolationNumber(['answer'=>'1 m', 'answerformat'=>'units', 'abstolerance'=>0.3 - 0.2], [
    '90 cm'=>1, '110 cm'=>1, '89.999999999999999 cm'=>0, '110.000000000000001 cm'=>0
], $expr);
isolationNumber(['answer'=>1, 'abstolerance'=>'0.09999999999999998'], ['0.9'=>0, '1.1'=>0, '1.09999999999999998'=>1]);
// Calculated partial keys must behave like the same primary answer.
foreach (['0.1+0.2'=>[0.1+0.2,'0.3'], '0.3-0.2'=>[0.3-0.2,'0.1'], '-0.1-0.2'=>[-0.1-0.2,'-0.3']] as $expr=>[$key,$text]) {
    isolationNumber(['answer'=>2, 'abstolerance'=>0, 'partialcredit'=>[$key,0.5]],
        [$text=>.5, $text.'00000000000000001'=>0, '2'=>1], ['partialcredit'=>"array($expr,0.5)"]);
}
isolationNumber(['answer'=>2, 'abstolerance'=>0, 'partialcredit'=>['0.30000000000000004',0.5]],
    ['0.3'=>0, '0.30000000000000004'=>.5], ['partialcredit'=>'array("0.30000000000000004",0.5)']);

// Hand-authored conditional questions may call the units macro directly.
// A failed parse on each side must never count as a matching dimension.
foreach ([
    ['1 m^2.', '1 m^2', null, 1], ['1 m^2.', '10000 cm^2.', null, 1],
    ['1 m^2.', '5 s^2.', null, 0], ['1 m^2.', 'nonsense', null, 0],
    ['1 m/s^2.', '1 m s^-2.', null, 1], ['1 m^2.', '1 m^2.5', null, 0],
    ['not a unit', 'also invalid', null, 0], ['2 invalid^0 m', '2 invalid^0 m', null, 0],
    ['100 m', '100.05 metres', null, 1], ['100 m', '100.2 meters', null, 0],
    ['-0.0001 m', '-0.0001 m', null, 1], ['-0.0001 m', '-0.1 mm', null, 1],
    ['-0.1 mm', '-0.0001 m', null, 1], ['-0.0001 m', '0.0001 m', null, 0],
    ['1 pm', '1E-12 m', '|0', 1], ['1 pm', '1.1 pm', '|0', 0],
    ['0 m', '0.1 pm', '|0', 0], ['-0.1 pm', '0 m', '|0', 0],
    ['1 m/s', '3.6 km/h', '|0', 1], ['1 m/s', '3.6 km', '|0', 0],
    // The macro's absolute tolerance is expressed in base units.
    ['3 cm', '4 cm', '|0.01', 1], ['3 cm', '4.001 cm', '|0.01', 0]
] as [$key, $given, $tol, $credit]) {
    $direct = $tol === null ? comparenumberswithunits($key, $given) : comparenumberswithunits($key, $given, $tol);
    isolationCheck((int)$direct === $credit, 'Unexpected conditional grade for '.json_encode([$key,$given,$tol,$direct]));
    $control = '$anstypes = "number"'."\n".'$student = getstuans($stuanswers,$thisq,0)'."\n"
        .'$answer = comparenumberswithunits("'.$key.'",$student'.($tol === null ? '' : ',"'.$tol.'"').')';
    isolationScore('conditional', $control, ['qn1000'=>$given], [$credit]);
}

isolationCheck(trim($engineNoise) === '', 'Unexpected engine output '.substr($engineNoise,0,300));
echo "$checks direct and standalone grading checks passed\n";
