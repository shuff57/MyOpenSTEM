<?php
// Synthetic coordinate and measurement exercises exercise the cached import and native scorer offline.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('t',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;
function coordinateCheck(bool $ok,string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    ++$checks;
}
function checkRecovery(array $row,string $type,int $count): array {
    global $DBH;
    $row+=['type'=>'essay','title'=>'Read the diagram','worksheetImport'=>true,'points'=>1,
        'sourcePage'=>1,'sourceLabel'=>'Example','sourceWarning'=>'Check against source.',
        'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('b',64)]];
    stemStudioRecordCheck($row,'blind');
    coordinateCheck(stemStudioVerification($row)===null,'Blind check cannot verify the whole task');
    $row['verified']=$row['answerVerified']=true;
    $draft=stemStudioRecoverWorksheetFields(['questions'=>[$row]]);
    coordinateCheck($draft===stemStudioRecoverWorksheetFields($draft),'Repeat reads');
    $q=$draft['questions'][0];
    coordinateCheck($q['type']===$type && !$q['verified'] && !$q['answerVerified'] &&
        !isset($q['answerSeal']) && $q['points']===$row['points'] &&
        ($q['diagram']??null)===($row['diagram']??null),'Keep original details and retire approval');
    coordinateCheck(!empty(stemStudioCheckDraft($DBH,$draft,true)[0]['error']),'Hold before approval');
    $q['approved']=true;
    $ready=stemStudioNormalizeDraft(['questions'=>[$q]]);
    $question=stemStudioCompileQuestion($ready['questions'][0],true);
    if ($count) {
        coordinateCheck(stemStudioCheckScoring($DBH,$q,$question)===$count,'Score each new field');
        $view=stemStudioRender($DBH,$question,7,true,false);
        coordinateCheck(empty($view['errors']) && !str_contains($view['html'],$row['referenceKey']),'Preview');
    }
    return $q;
}

$coords=['prompt'=>'Write down the coordinates of the points A, B and C.',
    'diagram'=>['id'=>'coordinate-grid','alt'=>'Three points on an axis grid.'],
    'referenceKey'=>'B (2, 0); A (−4, 1); C (0, -3).'];
$result=checkRecovery($coords,'table',6);
coordinateCheck($result['table']['exact'] && array_column($result['table']['rows'],0)===['Point','A','B','C'] &&
    $result['table']['rows'][1][1]['answer']==='-4','Join by printed letter');
foreach (['B (2, 0); A (3, 4)','B (2, 0); A (3, 4); D (2, 1)','A (1, 0); B (2, 0); A (3, 4)',
    'A (0, 1); B (0, 0); C (x, y)'] as $bad)
    checkRecovery(['referenceKey'=>$bad]+$coords,'essay',0);
checkRecovery(['prompt'=>'Copy the grid, then plot the following points A (1, 1) and B (2, 2).',
    'referenceKey'=>"y\n · B\n A ·\n 1 2 x"]+$coords,'essay',0);
$approved=['approved'=>true,'worksheetImport'=>true,'type'=>'essay']+$coords;
$row=$approved;
stemStudioRecoverCoordinates($row);
coordinateCheck($row===$approved,'Protect intentional approval');
$block=['prompt'=>'A block of wood has a mass of 48 g. It is 4 cm long, 3 cm wide, and 2 cm thick. What is its volume and density?',
    'referenceKey'=>"Given: m = 48 g; dimensions = 4 cm × 3 cm × 2 cm.\n".
        "V = length × width × thickness = (4)(3)(2) = 24 cm³.\nD = m/V = 48 g ÷ 24 cm³ = 2 g/cm³."];
checkRecovery($block,'table',2);
foreach (['24 cm³'=>'25 cm³','48 g'=>'47 g','2 g/cm³'=>'1 g/cm³','(3)'=>'(4)'] as $a=>$b)
    checkRecovery(['referenceKey'=>str_replace($a,$b,$block['referenceKey'])]+$block,'essay',0);
echo "$checks plotting, coordinate and block measurement checks passed\n";
