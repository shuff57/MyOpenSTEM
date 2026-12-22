<?php
// Exercise a real assignment entirely in SQLite. --json and --check serve the offline browser test.
if (PHP_SAPI !== 'cli') exit(2);
define('SIM_NAME', 'figureangle');
require __DIR__ . '/sim_engine.php';
require_once __DIR__ . '/../includes/stemstudio.php';
require_once __DIR__ . '/../includes/stemstudioworksheet.php';

if (in_array('--check', $argv, true)) {
    $body = json_decode(stream_get_contents(STDIN), true, 32, JSON_THROW_ON_ERROR);
    $sheet = stemStudioValidateWorksheet($body['worksheet']);
    echo json_encode($body['output'] === 'docx' ? stemStudioWorksheetWithTex($sheet) : $sheet, JSON_THROW_ON_ERROR);
    exit;
}
$courseenddate=2000000000;
$checks=0;
function paperCheck(bool $condition,string $message): void {
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    ++$checks;
}

// Only the columns needed by AssessInfo and the standalone question engine.
$DBH->exec("CREATE TABLE imas_assessments (
    id INT, courseid INT, name TEXT, ver INT, eqnhelper INT, showtips INT, enddate INT, defattempts INT,
    defpenalty TEXT, defregenpenalty TEXT, displaymethod TEXT, submitby TEXT, defregens INT, showans TEXT,
    minscore INT, timelimit INT, overtime_grace INT, noprint INT, intro TEXT, extrefs TEXT, msgtoinstr INT,
    posttoforum INT, ptsposs INT, reviewdate INT, password TEXT, allowlate INT, LPcutoff INT, showwork INT,
    avail INT, shuffle INT, itemorder TEXT)");
$DBH->exec("CREATE TABLE imas_questions (
    id INT, assessmentid INT, questionsetid INT, points INT, attempts INT, penalty TEXT, regen INT,
    showans TEXT, showhints INT, showwork INT, partpoints TEXT)");
$DBH->exec("CREATE TABLE imas_questionset (
    id INT, description TEXT, qtype TEXT, qtext TEXT, control TEXT, qcontrol TEXT, answer TEXT, solution TEXT,
    solnopts INT, hasimg INT, a11yalttype INT, a11yalt INT, solutionopts INT, lastmoddate INT)");

function paperLoad(array $items): void {
    global $DBH;
    $DBH->exec('DELETE FROM imas_assessments; DELETE FROM imas_questions; DELETE FROM imas_questionset');
    $DBH->prepare("INSERT INTO imas_assessments VALUES (
        1,1,'Graph practice',2,0,0,2000000000,1,'0','0','full','by_question',1,'never',0,0,0,0,
        'Draw in pencil.','',0,0,10,0,'',0,0,0,0,6,?)")->execute([json_encode(range(1,count($items)))]);
    foreach ($items as $i=>$item) {
        $q=stemStudioCompileQuestion($item,true);
        $DBH->prepare("INSERT INTO imas_questions VALUES (?,1,?,?,1,'0',1,'N',0,0,NULL)")
            ->execute([$i+1,$i+1,$item['points']]);
        $DBH->prepare("INSERT INTO imas_questionset VALUES (?,?,?,?,?,'','','',0,0,0,0,0,0)")
            ->execute([$i+1,$q['description'],$q['type'],$q['text'],$q['control']]);
    }
}

function paperLabelImage(array $sheet, int $index): GdImage {
    $html = $sheet['questions'][$index]['html'];
    paperCheck(substr_count($html, '<img') === 1 &&
        preg_match('/src="#stem-worksheet-figure-([a-f0-9]{64})"/', $html, $matches), 'Missing image');
    $bytes = base64_decode($sheet['figures'][$matches[1]]['data'] ?? '', true);
    paperCheck($bytes && hash('sha256', $bytes) === $matches[1], 'Incorrect embedded bytes');
    return imagecreatefromstring($bytes);
}

$regular = ['type'=>'multipart', 'title'=>'PRIVATE TITLE', 'points'=>10, 'prompt'=>'Identify each location.',
    'diagram'=>['id'=>'coordinate-grid', 'alt'=>'Ten marked positions', 'labels'=>'Hill top, River, Valley'], 'parts'=>[]];
for ($i = 0; $i < 10; ++$i) {
    $regular['parts'][] = ['type'=>'string', 'prompt'=>'Location '.($i+1).' ___', 'blankanswer'=>'PrivateKey'.($i+1),
        'points'=>1, 'pin'=>['x'=>12+19*($i%5), 'y'=>17+61*intdiv($i,5), 'width'=>17]];
}
$dense = $regular;
$dense['prompt'] = 'Identify each member of the group.';
foreach ($dense['parts'] as $i=>&$part) $part['pin'] = ['x'=>42+4*($i%5), 'y'=>48+6*intdiv($i,5)];
unset($part);
$draw = ['type'=>'figureangle', 'title'=>'PRIVATE DRAWING', 'points'=>2, 'prompt'=>'Construct the requested angle.',
    'angle'=>['mode'=>'draw', 'start'=>0, 'side'=>'left', 'scale'=>'double', 'step'=>5, 'readout'=>false],
    'target'=>65, 'tolerance'=>0];
paperLoad([$regular, $dense, $draw]);
$sheet = stemStudioWorksheetSeed($DBH, 1, 1, 0);
if (in_array('--json', $argv, true)) {
    echo json_encode($sheet, JSON_THROW_ON_ERROR);
    exit;
}
paperCheck(count($sheet['figures'] ?? []) === 3, 'Expected two different figures and a starting ray');
paperCheck($sheet === stemStudioValidateWorksheet($sheet), 'Validation changed a seeded worksheet');
foreach ([$regular, $dense] as $i=>$task) {
    $image = paperLabelImage($sheet, $i);
    $question = $sheet['questions'][$i];
    $html = $question['html'];
    paperCheck(!preg_match('/PRIVATE|PrivateKey|studio-answer-pin|<(?:input|button|script)\b/', $html) &&
        substr_count($html, '__________') === 10 && substr_count($html, 'Word bank') === 1 &&
        str_contains($html, 'Hill top') && str_contains($html, 'Ten marked positions'), 'Lost field, word bank, alt or privacy');
    foreach ($task['parts'] as $index=>$part) {
        $n = $index + 1;
        paperCheck(substr_count($html, "Part $n. Location $n ") === 1 &&
            str_contains($question['key'], "Part $n. PrivateKey$n"), "Mismatched part $n");
        $x = 36 + (int)round((imagesx($image) - 73) * $part['pin']['x'] / 100);
        $y = 36 + (int)round((imagesy($image) - 73) * $part['pin']['y'] / 100);
        paperCheck(imagecolorat($image, $x, $y) === 0, "Lost original target $n");
    }
}
$angle = paperLabelImage($sheet, 2);
$question = $sheet['questions'][2];
paperCheck($question['key'] === '65°' && !preg_match('/PRIVATE|65°|border-bottom/', $question['html']) &&
    str_contains($question['html'], 'steps of 5°') && str_contains($question['html'], 'pointing left'), 'Angle prompt changed');
paperCheck(imagecolorat($angle, 240, 450) === 0 && imagecolorat($angle, 600, 457) === 0 &&
    imagecolorat($angle, 960, 450) === 0xffffff && imagecolorat($angle, 500, 230) === 0xffffff, 'Incorrect left ray');

$edited = $sheet;
$edited['questions'][0]['html'] = str_replace('Location 1 ', 'Edited caption ', $sheet['questions'][0]['html']);
$edited['questions'][2]['html'] = str_replace('Use a protractor', 'Work in pencil', $question['html']);
paperCheck($edited === stemStudioValidateWorksheet(stemStudioValidateWorksheet($edited)), 'Reopening overwrote a teacher edit');
$changed = $regular;
$changed['parts'][4]['blankanswer'] = 'RevisedKey';
$right = $draw;
$right['angle']['side'] = 'right';
$right['angle']['step'] = 1;
$measure = $right;
$measure['angle']['mode'] = 'measure';
$measure['targetImage'] = ['id'=>'triangle-centres', 'alt'=>'Triangle ABC'];
paperLoad([$changed, ['target'=>90] + $draw, $right, $measure]);
$other = stemStudioWorksheetSeed($DBH, 1, 1, 0);
foreach ([0=>0, 2=>1] as $before=>$after) {
    paperCheck($other['questions'][$after]['key'] !== $sheet['questions'][$before]['key'] &&
        $other['questions'][$after]['html'] === $sheet['questions'][$before]['html'], 'Private key changed student view');
}
$angle = paperLabelImage($other, 2);
paperCheck(imagecolorat($angle, 240, 450) === 0xffffff && imagecolorat($angle, 960, 450) === 0 &&
    !str_contains($other['questions'][2]['html'], 'steps of 5°'), 'Right ray was reversed');
paperCheck(str_contains($other['questions'][3]['html'], 'triangle-centres.png') &&
    !str_contains($other['questions'][3]['html'], 'Starting ray'), 'Measurement image replaced with a ray');

$partial = ['type'=>'multipart', 'points'=>3, 'prompt'=>'Refer to the diagram.', 'worksheetImport'=>true, 'approved'=>true,
    'diagram'=>['id'=>'native-punnett', 'alt'=>'Shared square', 'allowPartialPins'=>true],
    'parts'=>[
        ['type'=>'number', 'prompt'=>'How many?', 'number'=>'3', 'points'=>1, 'pin'=>['x'=>0,'y'=>0]],
        ['type'=>'string', 'prompt'=>'Explain ___', 'blankanswer'=>'Middle', 'points'=>1],
        ['type'=>'numfunc', 'prompt'=>'Write a formula.', 'expression'=>'x+2', 'variables'=>'x', 'points'=>1,
            'pin'=>['x'=>100,'y'=>100,'width'=>30]],
    ]];
$native = stemStudioRender($DBH, stemStudioCompileQuestion($partial, true), 7, true, false)['html'];
$media = [];
$html = stemStudioWorksheetHtml($native, false, $media);
paperCheck(count($media) === 1 && substr_count($html, '__________') === 3 &&
    str_contains($html, 'Part 1') && str_contains($html, 'Part 3') && str_contains($html, '<strong>Part 2</strong>') &&
    str_contains($html, 'Write your answer using x.') && str_contains($html, 'Explain'), 'Mixed layout lost a part');
$owned=$partial;
$owned['responseLayout']=['owner'=>3,'fields'=>[
    ['kind'=>'value','box'=>[]],['kind'=>'label','box'=>[]],['kind'=>'value','box'=>[]]
],'figureBox'=>[]];
foreach ([true,false] as $twoPins) {
    $conflict=$owned;
    if (!$twoPins) unset($conflict['parts'][2]['pin']);
    paperCheck(stemStudioConflictingPin($conflict)===1 && !stemStudioSourceReady($conflict),
        'A figure caption excluded an active answer position');
    try {
        stemStudioCompileQuestion($conflict,true);
        throw new LogicException('A teacher approval hid an inconsistent figure caption');
    } catch (InvalidArgumentException $e) {
        paperCheck(str_contains($e->getMessage(),'Part 1') && str_contains($e->getMessage(),'Figure applies to'),
            'No correction offered for the misplaced answer pin');
    }
    stemStudioUpdateVerification($conflict);
    paperCheck(!$conflict['approved'] && !$conflict['verified'],'A conflicting pin kept its clearance');
    $conflict['responseLayout']['owner']=0;
    $conflict['approved']=true;
    paperCheck(!str_contains(stemStudioCompileQuestion($conflict,true)['text'],'Figure for Part'),
        'A repaired shared image retained a restricted caption');
}
unset($owned['parts'][0]['pin']);
foreach ([true,false] as $withPin) {
    if (!$withPin) unset($owned['parts'][2]['pin']);
    paperLoad([$owned]);
    $scope=stemStudioValidateWorksheet(stemStudioWorksheetSeed($DBH,1,1,0));
    $body=$scope['questions'][0]['html'];
    paperCheck(substr_count($body,'Figure for Part 3')===1 && substr_count($body,'<img')===1 &&
        substr_count($body,'__________')===3 && !str_contains($body,'Middle'),
        'Worksheet lost the figure owner, changed the answer count or disclosed an answer');
}
$owned['responseLayout']['owner']=0;
$shared=stemStudioRender($DBH,stemStudioCompileQuestion($owned,true),7,true,false)['html'];
paperCheck(!str_contains($shared,'Figure for Part'),'Shared picture is restricted to one part');
$edges = imagecreatefromstring(base64_decode(reset($media)['data']));
paperCheck(imagecolorat($edges, 36, 36) === 0 &&
    imagecolorat($edges, imagesx($edges)-37, imagesy($edges)-37) === 0, 'Cropped an edge target');
$bytes = file_get_contents(__DIR__.'/../img/quickscience/punnett-square.png');
$hash = hash('sha256', $bytes);
$source = '/img/quickscience/punnett-square.png';
$fromHash = str_replace($source, '#stem-worksheet-figure-'.$hash, $native);
$loaded = stemStudioValidateWorksheet(['title'=>'Practice', 'questions'=>[
    ['id'=>'1000000000000001', 'points'=>3, 'html'=>$fromHash]], 'figures'=>[$hash=>['data'=>base64_encode($bytes)]]]);
paperCheck($loaded['figures'] === $media && $loaded['questions'][0]['html'] === $html &&
    stemStudioValidateWorksheet($loaded) === $loaded, 'Re-embedded or lost a by-hash diagram');
$imasroot = '/practice';
$rootMedia = [];
$rootHtml = stemStudioWorksheetHtml(str_replace($source, $imasroot.$source, $native), false, $rootMedia);
paperCheck($rootHtml === $html && $rootMedia === $media, 'Missed a course mounted under a subdirectory');
$imasroot = '';
foreach (['https://invalid.test'.$source, '//invalid.test'.$source, '/img/studio/../quickscience/punnett-square.png',
    '/img/studio/not-on-the-list.png', $source.'?untrusted=1', '#stem-worksheet-figure-'.$hash] as $path) {
    $assets = [];
    $raw = str_replace($source, $path, $native);
    paperCheck(stemStudioWorksheetHtml($raw, false, $assets) === stemStudioWorksheetHtml($raw) && !$assets,
        'Processed an untrusted or missing source');
}
foreach (['left:101%;', 'left:-1%;', 'left:4%;left:10%;'] as $invalid) {
    $assets = [];
    $raw = str_replace('left:0%;', $invalid, $native);
    paperCheck(stemStudioWorksheetHtml($raw, false, $assets) === stemStudioWorksheetHtml($raw) && !$assets,
        'Accepted malformed geometry');
}
$full = array_fill(0, 150, ['data'=>'']);
$plain = stemStudioWorksheetHtml($native, false, $full);
paperCheck(count($full) === 150 && str_contains($plain, '100% across, 100% down') &&
    str_contains($plain, '0% across, 0% down') && substr_count($plain, '__________') === 3, 'Budget fallback lost a position');
$assets = [];
$near = stemStudioWorksheetHtml(str_replace('left:100%;top:100%;', 'left:0.2%;top:0.2%;', $native), false, $assets);
paperCheck(!$assets && str_contains($near, '0.2% across') && substr_count($near, '__________') === 3,
    'Indistinguishable dots need explicit coordinates');
$swapped = str_replace('qn1002', 'qn1001', $native);
paperCheck(stemStudioWorksheetHtml($swapped, false, $assets) === stemStudioWorksheetHtml($swapped) && !$assets,
    'Assigned a mismatched native field to a caption');
$single = ['type'=>'string', 'prompt'=>'Label the island ___', 'points'=>1, 'blankanswer'=>'PrivateLabel',
    'diagram'=>['id'=>'coordinate-grid', 'alt'=>'Pin map'], 'pin'=>['x'=>95.7,'y'=>23.75,'width'=>20]];
$one = stemStudioRender($DBH, stemStudioCompileQuestion($single, true), 7, true, false)['html'];
$first = stemStudioWorksheetHtml($one, false, $assets);
paperCheck(count($assets) === 1 && substr_count($first, '__________') === 1 && str_contains($first, 'Part 1') &&
    !str_contains($first, 'PrivateLabel') && stemStudioWorksheetHtml($one, false, $assets) === $first &&
    count($assets) === 1, 'A single answer or repeated figure was lost');
$rawAngle = stemStudioRender($DBH, stemStudioCompileQuestion($draw, true), 7, true, false)['html'];
$fallback = stemStudioWorksheetHtml($rawAngle, false, $full);
paperCheck(count($full) === 150 && str_contains($fallback, 'pointing left') && str_contains($fallback, 'border-bottom') &&
    !str_contains($fallback, '65°') && stemStudioWorksheetHtml($fallback, false, $full) === $fallback,
    'Budget fallback lost the ray, revealed the angle or duplicated directions');
$unknown = str_replace('studio-angle-draw-left-5', 'studio-angle-draw-unknown-5', $rawAngle);
$safe = stemStudioWorksheetHtml($unknown, false, $assets);
paperCheck(!str_contains($safe, 'Starting ray') && !str_contains($safe, '<img') && count($assets) === 1,
    'Guessed starting geometry from the prompt');
echo "$checks worksheet diagram and neutral angle checks passed\n";
