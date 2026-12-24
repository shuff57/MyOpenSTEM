<?php
// Local Studio diagram exercises through the native renderer and scorer.
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
$GLOBALS['CFG']['GEN']['filesigsecret'] = [str_repeat('d',32)];
$DBH = new PDO('sqlite::memory:');
$myrights = 40;
$_SESSION = ['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$imasroot = '';
$checks = 0;

function diagramCheck(bool $ok, string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}

function diagramLabels(int $count, bool $pin = false): array {
    $parts = [];
    for ($i = 0; $i < $count; ++$i) {
        $label = $pin ? chr(65+$i) : (string)($i+1);
        $part = ['type'=>'string', 'prompt'=>$label.' ___', 'points'=>$i+1,
            'blankanswer'=>'PrivateKey'.$i, 'blankalt1'=>'PrivateSynonym'.$i];
        if ($pin) $part['pin'] = ['x'=>10+20*($i%5), 'y'=>10+30*intdiv($i,5)];
        $parts[] = $part;
    }
    return ['type'=>'multipart','points'=>array_sum(array_column($parts,'points')),
        'diagram'=>['id'=>'cell-diagram','alt'=>'Structures in a cell'],
        'prompt'=>'Name each marked structure.', 'parts'=>$parts,
        'worksheetImport'=>true, 'referenceKey'=>'PrivateTeacherReference'];
}

function diagramReject(array $item, string $expected, bool $quick = false): void {
    try {
        if ($quick) buildQuickAssessmentQuestion($item, true);
        else stemStudioCompileQuestion($item, true);
        throw new RuntimeException('Expected rejection for '.$expected);
    } catch (InvalidArgumentException $e) {
        diagramCheck(str_contains($e->getMessage(),$expected), 'Wrong rejection: '.$e->getMessage());
    }
}

foreach ([[13,false], [13,true], [26,false]] as [$count,$pinned]) {
    $input = diagramLabels($count,$pinned);
    $draft = stemStudioNormalizeDraft(json_decode(json_encode(['questions'=>[$input]]),true));
    $item = $draft['questions'][0];
    diagramCheck($item['parts'] === $input['parts'], 'Preserve labels, positions and weights through reload');
    diagramCheck(count(stemStudioDraftModelItem($item)['parts']) === $count, 'Draft handoff truncated labels');
    diagramReject($item,'approve');
    $item['approved'] = true;
    $compiled = stemStudioCompileQuestion($item,true);
    diagramCheck($compiled['points'] === $item['points'], 'Changed total');
    $check = stemStudioCheckDraft($DBH,['questions'=>[$item]],true)[0];
    diagramCheck(($check['scoredParts'] ?? 0) === $count, 'Correct and blank checks must cover all fields');
    $render = stemStudioRender($DBH,$compiled,7,true,false);
    $html = $render['html'];
    diagramCheck(empty($render['errors']) && substr_count($html,'cell-diagram.png') === 1, 'Render shared image once');
    diagramCheck(!str_contains(json_encode($render),'Private'), 'Private key or alternative exposed to learner');
    diagramCheck(substr_count($html,'studio-answer-pin') === ($pinned ? $count : 0), 'Lost pin positions');
    diagramCheck(substr_count($html,'<input') === $count, 'Missing or duplicate learner inputs');
    diagramCheck(strpos($html,'cell-diagram.png') < strpos($html,'<input'), 'Image should precede learner inputs');
    diagramCheck($render['weights'] == range(1,$count), 'Weights changed or reordered');
    $answers = stemStudioRender($DBH,$compiled,7,true,true)['jsparams']['ans'];

    $expected = [];
    $_POST = [];
    foreach ($item['parts'] as $i=>$part) {
        $name = 'qn'.(1000+$i);
        diagramCheck(substr_count($html,'name="'.$name.'"') === 1, 'Missing or duplicated '.$name);
        diagramCheck($answers[$i] === $part['blankanswer'].', '.$part['blankalt1'], 'Mismatched answer for '.$name);
        $wrong = $i === 0 || $i === $count-1;
        $_POST[$name] = $wrong ? $item['parts'][1]['blankanswer'] : $part[$i%2 ? 'blankalt1' : 'blankanswer'];
        $expected[] = $wrong ? 0.0 : 1.0;
    }
    $result = stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
    $_POST = [];
    diagramCheck(empty($result['errors']) && array_map('floatval',$result['raw']) === $expected,
        'The first and last answers belong to a different field. All other answers and synonyms should earn credit.');
    foreach ($expected as $i=>$fraction) {
        $weighted = $fraction * $item['parts'][$i]['points'] / $item['points'];
        diagramCheck(abs($result['scores'][$i] - $weighted) < 0.000051, 'Incorrect weighted score for label '.($i+1));
    }
}

$nine = ['approved'=>true] + diagramLabels(9);
// Written parts without a diagram allow 12 fields (one per printed blank), not 26.
$plain = $nine;
unset($plain['diagram']);
diagramCheck(studioMultipartPartLimit($plain)===12, 'Nine written parts fit the 12-field limit');
$plain = ['approved'=>true] + diagramLabels(13);
unset($plain['diagram']);
diagramReject($plain,'12 parts');
$mixed = $nine;
$mixed['parts'][8] = ['type'=>'number','prompt'=>'Count the cells.','number'=>'5','points'=>9];
diagramReject($mixed,'eight parts');
diagramReject(['bestOf'=>3]+$nine,'eight parts');
diagramReject(['approved'=>true]+diagramLabels(27),'26 labels');
diagramReject(diagramLabels(7),'six parts',true);
$invalidImage = $nine;
$invalidImage['diagram']['id'] = 'missing-figure-for-long-label-test';
diagramReject($invalidImage,'available figure');
$partialPins = ['approved'=>true]+diagramLabels(13,true);
unset($partialPins['parts'][12]['pin']);
diagramReject($partialPins,'Place every answer');
echo "Long diagram labels: $checks checks passed.\n";
