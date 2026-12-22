<?php
// Commas in a scalar can group thousands, but cannot silently join answers.
if (PHP_SAPI !== 'cli') exit(2);
define('SIM_NAME', 'units');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';

$checks = 0;
function commaCheck(bool $ok, string $description): void {
    global $checks;
    if (!$ok) throw new RuntimeException($description);
    ++$checks;
}
function commaItem(string $number, string $units = ''): array {
    return ['type'=>'number', 'points'=>1, 'worksheetImport'=>true, 'approved'=>true,
        'prompt'=>'Enter the reading.', 'number'=>$number, 'units'=>$units, 'tolerance'=>'0'];
}
function commaGrade(array $compiled, array $answers, array $expected, ?array $item = null): array {
    global $DBH;
    $engine = stemStudioStandalone($DBH, $compiled, 7, true);
    $_POST = $answers;
    try { $score = $engine->scoreQuestion(0); }
    finally { $_POST = []; }
    $label = json_encode($answers);
    commaCheck(empty($score['errors']) && !in_array(null, $score['raw'], true) &&
        $score['raw'] == $expected, 'Native grade for '.$label);
    if ($item !== null) {
        $trial = stemStudioTrial($DBH, $item, $answers, true);
        $credit = array_column($trial['parts'], 'credit');
        commaCheck(!in_array(null, $credit, true) && $credit == $expected, 'Trial grade for '.$label);
    }
    return $engine->getState();
}

// Compile only after reopening the approved synthetic draft.
$DBH->exec('CREATE TABLE imas_stemstudio (assessmentid INTEGER, ownerid INTEGER, kind TEXT,
    revision INTEGER, document TEXT, modified INTEGER)');
$DBH->exec("INSERT INTO imas_stemstudio VALUES (1,1,'draft',1,'{}',0)");
$cases = [
    [commaItem('7'), ['7', '7.0', '7e0'], [',7', ',,7', '7,', ',7,', ', 7', '7,,', '0,007', '0,007.0']],
    [commaItem('7', 'm'), ['7m', '700 cm', '7e0 m'], [',7 m', ',,7 m', '7 m,', '7, m', '0,007 m']],
    [commaItem('1234'), ['1,234', '1,234.0', '1 234', '1,234e0'], ['1,,234', '12,34', '123,4', '1,234,']],
    [commaItem('1234', 'm'), ['1,234 m', '1,234m', '1,234e0 m', '1.234 km'], ['1,,234 m', '12,34 m', '1,234 m,']],
    [commaItem('1234567'), ['1,234,567', '1 234 567'], ['1234,567', '1,23,4567']],
    [commaItem('1.2345'), ['1.2345'], ['1.2,345']],
    [commaItem('1000'), ['1,000', '1e3', '1,000E+0'], ['1e0,003']],
    [commaItem('-1234.5'), ['-1,234.5', '-1,234.50e0'], ['-,1234.5', '-1.234,5']],
];
$draft = stemStudioNormalizeDraft(['questions'=>array_column($cases, 0)]);
stemStudioSave($DBH, 1, 1, 'draft', 1, $draft);
$items = stemStudioLoad($DBH, 1, 1, 'draft')['document']['questions'];
foreach ($items as $i => $item) {
    $compiled = stemStudioCompileQuestion($item, true);
    foreach ([1=>$cases[$i][1], 0=>$cases[$i][2]] as $expected => $inputs) {
        foreach ($inputs as $input) {
            $state = commaGrade($compiled, ['qn0'=>$input], [$expected], $item);
            commaCheck($state['stuanswers'][1] === $input, 'Saved spelling for '.$input);
            if ($item['units'] === '') {
                $value = $state['stuanswersval'][1];
                commaCheck($expected ? is_numeric($value) && (float)$value === (float)$item['number'] :
                    $value === '', 'Value for dependent questions for '.$input);
            }
            $resume = stemStudioStandalone($DBH, $compiled, 7, true);
            $resume->setState(json_decode(json_encode($state), true));
            $view = $resume->displayQuestion(0, ['showhints'=>0, 'showans'=>false, 'includeans'=>false]);
            commaCheck(empty($view['errors']) && str_contains(filter($view['html']), 'value="'.$input.'"'),
                'Resumed answer for '.$input);
        }
    }
}
$mixed = ['type'=>'multipart', 'points'=>2, 'prompt'=>'Enter your results.', 'parts'=>[$items[0], $items[3]]];
$compiled = stemStudioCompileQuestion($mixed, true);
commaGrade($compiled, ['qn1000'=>',7', 'qn1001'=>'1,234 m'], [0, 1], $mixed);
commaGrade($compiled, ['qn1000'=>'7', 'qn1001'=>',1234 m'], [1, 0], $mixed);

$CFG['nocommathousandsseparator'] = true;
foreach ([2=>'1,234', 3=>'1,234 m'] as $i => $grouped) {
    $compiled = stemStudioCompileQuestion($items[$i], true);
    commaGrade($compiled, ['qn0'=>$grouped], [0], $items[$i]);
    commaGrade($compiled, ['qn0'=>str_replace(',', '', $grouped)], [1], $items[$i]);
}
unset($CFG['nocommathousandsseparator']);

// Commas still separate entries in hand-authored native formats.
$compiled = stemStudioCompileQuestion($items[0], true);
foreach ([
    ['orderedlist', '7,3', ['7,3'=>1, '3,7'=>0, '7,4'=>.5]],
    ['exactlist', '7,3', ['3,7'=>1, '7,4'=>.5]],
    ['orderedlist', '1,234', ['1,234'=>1, '234,1'=>0]],
    ['units,orderedlist', '7 m,3 s', ['700 cm,3 s'=>1, '7 m,3 m'=>.5]],
    ['units,exactlist', '7 m,3 s', ['3000 ms,7 m'=>1, '3 s,7 s'=>.5]],
    ['set', '7,3', ['{3,7}'=>1, '{7,3}'=>1]],
    ['percent', '7', ['7%'=>1, ',7%'=>0, '7%,'=>0]],
    ['percent', '1234', ['1,234%'=>1, '1,23,4%'=>0]],
] as [$format, $key, $examples]) {
    $compiled['control'] = '$answer = "'.$key.'"'."\n".'$answerformat = "'.$format.'"'."\n".'$abstolerance = 0';
    foreach ($examples as $input => $expected) commaGrade($compiled, ['qn0'=>$input], [$expected]);
}
commaCheck(!preg_match('/Caught error|Warning|Notice|Deprecated/', $engineNoise), 'Native diagnostics');
echo "$checks Studio scalar punctuation, saved response, trial and list checks passed\n";
