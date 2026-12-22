<?php
// node --experimental-default-type=module tests/stemstudio_templates.mjs | php tests/stemstudio_paper_specimen.php
// Exercise the real starter values, native learner view, paper view and released keys.
if (PHP_SAPI !== 'cli') exit;
define('SIM_NAME', 'figureangle');
require __DIR__ . '/sim_engine.php';
require_once __DIR__ . '/../includes/stemstudio.php';
require_once __DIR__ . '/../includes/stemstudioworksheet.php';
require_once __DIR__ . '/../filter/graph/sscrtotext.php';

$catalog = array_column(json_decode(stream_get_contents(STDIN), true, 32, JSON_THROW_ON_ERROR), null, 'title');
$checks = 0;
function paperCheck(bool $ok, string $reason): void {
    global $checks;
    if (!$ok) throw new RuntimeException($reason);
    ++$checks;
}

function paperActivity(array $item, array $expected): string {
    global $DBH;
    $item['title'] = 'PRIVATE teacher title';
    $q = stemStudioCompileQuestion($item, true);
    $row = ['id'=>1, 'qtype'=>$q['type'], 'qtext'=>$q['text'], 'control'=>$q['control'], 'answer'=>'',
        'qcontrol'=>'', 'solution'=>'', 'solutionopts'=>0, 'hasimg'=>0, 'lastmoddate'=>0, 'a11yalt'=>0, 'a11yalttype'=>0];
    $_SESSION['graphdisp'] = 1;
    $figures = [];
    $paper = stemStudioPaperRender($DBH, $row, 7, $figures);
    $html = stemStudioWorksheetHtml(forcefiltergraph($paper['html']));
    $_SESSION['graphdisp'] = 0;
    $key = stemStudioRender($DBH, $row, 7);
    $_SESSION['graphdisp'] = 1;
    $online = stemStudioRender($DBH, $row, 7, false, false);
    paperCheck(empty($paper['errors']) && empty($key['errors']) && empty($online['errors']), 'Native render error');
    paperCheck(array_values($key['jsparams']['ans']) === $expected, 'Wrong teacher key for ' . $item['prompt']);
    paperCheck(!isset($online['jsparams']['ans']) && str_contains($online['html'], '<input') &&
        !str_contains($online['html'], 'Use a protractor to draw') && !str_contains($online['html'], 'Write 2 different'),
        'Paper controls replaced a live learner field');
    paperCheck(!preg_match('/<(input|button|textarea|select|script|canvas)\b|PRIVATE|studio-(?:angle-|specimen-|location)|drag a label|type their numbers|Select a part again|Rotate the model/i', $html),
        'Live instructions, keys or controls on paper');
    paperCheck(substr_count($html, '__________') === count($expected), 'Lost a paper response');
    paperCheck(stemStudioCheckScoring($DBH, $item, $q) === count($expected), 'Native grading changed');
    $saved = stemStudioValidateWorksheet(['title'=>'Practice', 'questions'=>[
        ['id'=>'0000000000000001', 'html'=>$html, 'points'=>$item['points'], 'key'=>implode(', ', $expected)]]]);
    $copy = $saved['questions'][0]['html'];
    paperCheck($html === $copy && stemStudioWorksheetHtml($copy) === $copy, 'Reopening changed the activity');
    return $html;
}

$examples = [];
foreach ([
    'Interactive 3D flower'=>'Part 3 (Anther), Part 4 (Filament)',
    'From flower to fruit'=>'Part 7 (Ovary), Part 8 (Ovule)',
    'Interactive 3D plant cell'=>'Part 3 (Nucleus), Part 2 (Chloroplast)',
    'Water pressure in a plant cell'=>'Part 1 (Central vacuole), Part 7 (Cell wall)',
    'Two energy transformations'=>'Part 2 (Chloroplast), Part 4 (Mitochondrion)'
] as $name=>$key) {
    $item = $catalog[$name];
    $html = $examples[$name] = paperActivity($item, [$key]);
    $count = $item['type'] === 'flower3d' ? 10 : 7;
    paperCheck(substr_count($html, '<li>Part ') === $count && str_contains($html, 'Write 2 different part numbers') &&
        !str_contains($html, '3D'), 'Missing model descriptions or paper instructions');
    paperCheck(!preg_match('/\b(petal|sepal|anther|filament|stigma|style|ovary|ovule|receptacle|stalk|vacuole|chloroplast|nucleus|mitochondrion|cytoplasm|membrane|cell wall)\b/i',
        strip_tags($html)), 'A private anatomy label reached students');
}
$one = ['targets'=>['stalk'], 'partial'=>false, 'prompt'=>'Compare the two sketches. Identify the narrow support.'] +
    $catalog['Interactive 3D flower'];
$single = paperActivity($one, ['Part 10 (Flower stalk)']);
paperCheck(str_contains($single, $one['prompt']) && str_contains($single, 'Write one part number.'), 'Lost a custom prompt');
$edited = str_replace('Write one part number.', 'Circle one numbered description.', $single);
paperCheck(stemStudioWorksheetHtml($edited) === $edited, 'Reopening overwrote the teacher edit');
$study = stemStudioWorksheetHtml(flower3dsetup(null, 1, 0));
paperCheck(str_contains($study, 'Read about the parts') && str_contains($study, 'Anther.') &&
    !str_contains($study, 'Rotate the model'), 'Ungraded reading lost its explanations');

$right = $examples['right'] = paperActivity($catalog['Draw an angle'], ['60°']);
$left = $examples['left'] = paperActivity($catalog['Supplementary angles'], ['65°']);
paperCheck(str_contains($right, 'Use a protractor to draw') && str_contains($right, 'left:-4px') &&
    !str_contains($right, 'steps of 5°'), 'Rightward starting ray');
paperCheck(str_contains($left, 'steps of 5°') && str_contains($left, 'right:-4px') &&
    str_contains($left, '115°') && !str_contains($left, '65°'), 'Supplementary angle leaked or lost the given');
$measure = ['type'=>'figureangle', 'points'=>2, 'prompt'=>'Measure angle BAC to the nearest degree.',
    'angle'=>['mode'=>'measure', 'start'=>0, 'side'=>'right', 'scale'=>'double', 'step'=>1, 'readout'=>false],
    'targetImage'=>['id'=>'triangle-centres', 'alt'=>'Triangle A (1,1), B (9,2), C (3,8).'],
    'target'=>67, 'tolerance'=>1, 'near'=>['tolerance'=>5, 'percent'=>50]];
$read = $examples['measure'] = paperActivity($measure, ['67° (66° to 68°)']);
paperCheck(str_contains($read, 'triangle-centres.png') && str_contains($read, $measure['targetImage']['alt']) &&
    str_contains($read, 'protractor on the diagram') && !preg_match('/(?:66|67|68)°|50%|border-bottom/', $read),
    'The measurement needs its image, without a construction ray or scoring values');
$different = ['target'=>90, 'tolerance'=>0, 'near'=>['tolerance'=>3, 'percent'=>75]] + $measure;
paperCheck(paperActivity($different, ['90°']) === $read, 'Changing a private measurement key changed the printed activity');

foreach (['Find the first trough'=>'43% across, 71% down', 'Mark the nucleus'=>'50% across, 50% down',
    'Read the liquid level'=>'83% across, 39% down'] as $name=>$key) {
    $item = $catalog[$name];
    $html = $examples[$name] = paperActivity($item, [$key]);
    paperCheck(str_contains($html, $item['targetImage']['id'] . '.png') && str_contains($html, 'point with an X') &&
        str_contains($html, 'top left') && !str_contains($html, $key), 'Missing image or marker instructions');
    $band = ['zones'=>[['x'=>50,'y'=>35,'rx'=>50,'ry'=>3,'credit'=>100,'shape'=>'rectangle']]] + $item;
    paperCheck(paperActivity($band, ['35% down, any horizontal position']) === $html, 'Private target regions changed the printout');
}

$cross = $catalog['Complete a Punnett square'];
$bank = $examples['bank'] = paperActivity($cross, ['TT','Tt, tT','Tt, tT','tt']);
paperCheck(str_contains($bank, 'A choice may be used more than once') &&
    str_contains(stemStudioPlain($bank), 'Tt · tt · TT') && substr_count($bank, 'studio-answer-pin') === 4,
    'The genetic cross needs separate choices and four positions');
$labels = ['type'=>'string','prompt'=>'Name the boundary ___.','blankanswer'=>'Cell membrane','points'=>1,
    'diagram'=>['id'=>'cell-diagram','alt'=>'Plant cell','labels'=>'Cell wall, Cell membrane, 0, A & B']];
$plain = paperActivity($labels, ['Cell membrane']);
paperCheck(str_contains(stemStudioPlain($plain), 'Cell wall · Cell membrane · 0 · A & B') &&
    str_contains($plain, 'A &amp; B'), 'Multiword or escaped label lost');
paperCheck(!preg_match('/Caught error|Warning|Notice|Deprecated/', $engineNoise), 'Native engine warning');
if (in_array('--browser', $argv, true)) echo json_encode($examples, JSON_THROW_ON_ERROR);
else echo "$checks static plant, flower, protractor, location and word bank checks passed\n";
