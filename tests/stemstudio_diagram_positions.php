<?php
// A diagram may share the question with ordinary answer fields. The printed
// part numbers, native input identifiers and scoring indices must still agree.
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioworksheet.php';
$DBH = new PDO('sqlite::memory:');
$myrights = 40;
$_SESSION = ['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$imasroot = '';
$checks = 0;

function positionCheck(bool $ok, string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}

function positionReject(array $item): void {
    try {
        stemStudioCompileQuestion($item,true);
    } catch (InvalidArgumentException $e) {
        positionCheck(true,'rejected');
        return;
    }
    throw new RuntimeException('Invalid diagram layout was accepted.');
}

$item = [
    'type'=>'multipart','prompt'=>'Use the drawing.','points'=>10,'worksheetImport'=>true,
    'diagram'=>['id'=>'cell-diagram','alt'=>'Plant cell','allowPartialPins'=>true],
    'parts'=>[
        ['type'=>'essay','prompt'=>'Explain the function.','points'=>4,'referenceKey'=>'Private explanation'],
        ['type'=>'number','prompt'=>'Length in cm','points'=>3,'number'=>'7','units'=>'cm',
            'pin'=>['x'=>0,'y'=>0,'width'=>30]],
        ['type'=>'string','prompt'=>'Name ___ in the diagram.','points'=>1,'blankanswer'=>'Private identification'],
        ['type'=>'string','prompt'=>'Mark ___','points'=>2,'blankanswer'=>'Private label',
            'pin'=>['x'=>100,'y'=>100,'width'=>60]],
    ],
];
positionReject($item);
$item['approved']=true;
$saved=stemStudioNormalizeDraft(json_decode(json_encode(['questions'=>[$item]]),true))['questions'][0];
positionCheck($saved['parts']===$item['parts'] && $saved['diagram']===$item['diagram'],'Lost placement on save');
$question=stemStudioCompileQuestion($saved,true);
$check=stemStudioCheckDraft($DBH,['questions'=>[$saved]],true)[0];
positionCheck(($check['scoredParts']??0)===3,'Check each automatically graded part');
$student=stemStudioRender($DBH,$question,7,true,false);
positionCheck(empty($student['errors']) && $student['weights']==[4,3,1,2], 'Part weights changed');
foreach ([$student['html'],$check['html']] as $html) {
    positionCheck(substr_count($html,'cell-diagram.png')===1 && substr_count($html,'studio-answer-pin')===2,
        'Missing diagram or wrong number of pinned fields');
    positionCheck(!str_contains($html,'Private'), 'A private response reached the student');
    foreach (['Use the drawing.','Explain the function.','Length in cm','in the diagram.','Mark'] as $prompt)
        positionCheck(substr_count($html,$prompt)===1,'Lost or duplicated '.$prompt);
    foreach ([0,1,2,3] as $i) positionCheck(substr_count($html,'name="qn'.(1000+$i).'"')===1,'Wrong input count');
    positionCheck(str_contains($html,'width:30%') && str_contains($html,'width:60%'),'Lost a width');
    positionCheck(str_contains($html,'<strong>2</strong>') && str_contains($html,'<strong>4</strong>'),
        'Pin numbers must match the original parts');
}
$printed=stemStudioWorksheetHtml($student['html']);
positionCheck(substr_count($printed,'__________')===4 && substr_count($printed,'cell-diagram.png')===1 &&
    !preg_match('/<(?:input|button|textarea)\b|Private/',$printed),'Print must contain four blanks and no answer key');
positionCheck(substr_count($printed,'studio-answer-pin')===2 &&
    str_contains($printed,'Length in cm') && str_contains($printed,'Explain the function.'),'Lost print layout');
$_POST=['qn1001'=>'7 cm','qn1002'=>'Private label','qn1003'=>'Private label'];
$result=stemStudioStandalone($DBH,$question,7,true)->scoreQuestion(0);
$_POST=[];
positionCheck(empty($result['errors']) && (float)$result['raw'][1]===1.0 && (float)$result['raw'][2]===0.0 &&
    (float)$result['raw'][3]===1.0 && (float)$result['scores'][1]===0.3 && (float)$result['scores'][3]===0.2,
    'Mixed placement changed the grading indices or partial credit');

// A word bank belongs to its own drawing, including text inputs below it.
// Check compiled assessment, sanitized preview and paper output separately.
foreach ([0,1,2] as $pins) {
    $bank=$item;
    $bank['diagram']['labels']='Wall, Cell membrane, 0, Zero & one';
    if ($pins<2) unset($bank['parts'][3]['pin']);
    if ($pins<1) unset($bank['parts'][1]['pin'],$bank['diagram']['allowPartialPins']);
    $bank['parts'][2]['blankanswer']='Wall';
    $bank['parts'][3]['blankanswer']='0';
    $native=stemStudioCompileQuestion($bank,true);
    $render=stemStudioRender($DBH,$native,7,true,false);
    $preview=stemStudioCheckDraft($DBH,['questions'=>[$bank]],true)[0];
    foreach ([$render['html'],$preview['html']] as $html) {
        positionCheck(substr_count($html,'class="studio-label"')===4 && str_contains($html,'>0</button>'),'Lost a word bank option');
        positionCheck(substr_count($html,'class="studio-label-scope"')===1 &&
            substr_count($html,'class="studio-label-other"')===($pins<2?2:1),'Wrong word bank scope');
        positionCheck(substr_count($html,'studio-answer-pin')===$pins,'Word bank changed a placement');
        positionCheck(!str_contains($html,'Private explanation'),'Reference key exposed with word bank');
        foreach (range(1000,1003) as $qn)
            positionCheck(substr_count($html,'name="qn'.$qn.'"')===1,'Word bank duplicated or lost a native input');
    }
    $printed=stemStudioWorksheetHtml($render['html']);
    positionCheck(str_contains($printed,'Cell membrane') && substr_count($printed,'__________')===4 &&
        !preg_match('/<(?:input|button|textarea)\b/',$printed),'Word bank missing or active controls in print');
    $_POST=['qn1001'=>'7 cm','qn1002'=>'Wall','qn1003'=>'0'];
    $score=stemStudioStandalone($DBH,$native,7,true)->scoreQuestion(0);
    $_POST=[];
    positionCheck(empty($score['errors']) && (float)$score['scores'][1]===0.3 &&
        (float)$score['scores'][2]===0.1 && (float)$score['scores'][3]===0.2,'Word bank changed a native score');
}
$single=['type'=>'string','prompt'=>'Label ___','blankanswer'=>'0','points'=>1,
    'diagram'=>['id'=>'cell-diagram','alt'=>'A plant cell','labels'=>'0']];
$plain=stemStudioCheckDraft($DBH,['questions'=>[$single]],true)[0]['html'];
positionCheck(substr_count($plain,'class="studio-label"')===1 && substr_count($plain,'name="qn0"')===1 &&
    str_contains($plain,'class="studio-label-other"') && !str_contains($plain,'studio-answer-layout'),
    'Single field lost its zero label or received unused position controls');

foreach ([false,'yes',1,null] as $flag) {
    $bad=$item;
    $bad['diagram']['allowPartialPins']=$flag;
    positionReject($bad);
}
foreach ([true,false,0,11.99,60.01,NAN,INF,'15%;height:90%',[],null] as $width) {
    $bad=$item;
    $bad['parts'][1]['pin']['width']=$width;
    positionReject($bad);
}
foreach ([true,false,[],null,'0%;color:red',-0.1,100.01] as $x) {
    $bad=$item;
    $bad['parts'][1]['pin']['x']=$x;
    positionReject($bad);
}
foreach ([[],false,'here',['x'=>10,'y'=>20]] as $pin) {
    $bad=$item;
    $bad['parts'][0]['pin']=$pin;
    positionReject($bad);
}
// In a shared expression prompt the compiler's variable instruction still
// matters after moving the input, including when the drawing comes last.
$item['parts'][1]=['type'=>'numfunc','expression'=>'x+2','variables'=>'x','prompt'=>'Write a formula.',
    'points'=>3,'pin'=>['x'=>20,'y'=>40,'width'=>12]];
$item['parts'][3]['prompt']='[AB1] $answerbox[0] /// ___';
$html=stemStudioRender($DBH,stemStudioCompileQuestion($item,true),7,true,false)['html'];
positionCheck(str_contains($html,'Write your answer using x.'),'Lost the expression variable instruction');
positionCheck(substr_count($html,'name="qn1001"')===1 && substr_count($html,'name="qn1000"')===1,
    'Literal prompt syntax duplicated an input');
echo "Diagram placement: $checks checks passed.\n";
