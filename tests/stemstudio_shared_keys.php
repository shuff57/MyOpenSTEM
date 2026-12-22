<?php
// Synthetic word-bank layouts exercise the cached import and native scorer offline.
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
function bankCheck(bool $ok,string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    ++$checks;
}
$rows=[];
foreach ([1,4,2] as $n) {
    $rows[]=['title'=>"Page 1 · $n",'sourcePage'=>1,'sourceLabel'=>'Trial · Page 1','worksheetImport'=>true,
        'prompt'=>"Label the parts using the word bank.\nWord list:\nLeaf | Root | Stem\n**There is no #3!**\n\n[blank]",
        'type'=>'essay','points'=>$n,'verified'=>false,'answerVerified'=>false,'sourceWarning'=>'Check crop.'];
}
$rows[0]['diagram']=['id'=>'cell-diagram','alt'=>'Drawing'];
$rows[0]['referenceKey']="4. Private root\n1. Private leaf\n2. Private stem";
$rows[0]['answerCheck']='blind';
$rows[0]['answerVerified']=true;
$rows[0]['answerSeal']=stemStudioAnswerSeal($rows[0]);
$pending=$rows;
$pending[0]['diagram']['pdfObjects']=['version'=>1,'cropCheck'=>'12345678'];
$shared=stemStudioRecoverWorksheetFields(['questions'=>$pending])['questions'];
foreach ($shared as $i=>$question) {
    bankCheck($question['diagram']===($i ? $rows[0]['diagram'] : $pending[0]['diagram']) &&
        str_contains($question['prompt'],'Label ') && empty($question['verified']),
        'Share only the visible image, keep the drawing proposal on the original carrier');
}
$other=['type'=>'essay','points'=>1,'title'=>'Page 1 · 5','prompt'=>'Other exercise.','referenceKey'=>'Other reference'];
$draft=stemStudioRecoverWorksheetFields(['questions'=>[$other,...$rows]]);
bankCheck($draft['questions'][0]===$other,'Unrelated question');
bankCheck($draft===stemStudioRecoverWorksheetFields($draft),'Idempotent recovery');
foreach (['leaf','root','stem'] as $i=>$key) {
    $q=$draft['questions'][$i+1];
    $n=$rows[$i]['points'];
    bankCheck($q['diagram']===$rows[0]['diagram'] && $q['referenceKey']==='Private '.$key &&
        $q['points']===$n && str_ends_with($q['prompt'],"Label $n: ___"),'Numbered reference and image');
    bankCheck(str_contains($q['sourceWarning'],'Check crop.') &&
        str_contains($q['sourceWarning'],'Shared diagram restored by printed number. Labels: 1, 2, 4.'),'Warning');
    bankCheck(!$q['verified'] && !$q['answerVerified'] && !isset($q['answerSeal']) &&
        !empty(stemStudioCheckDraft($DBH,['questions'=>[$q]],true)[0]['error']),'Must be reviewed');
    $q['approved']=true;
    $result=stemStudioRender($DBH,stemStudioCompileQuestion($q,true),7,true,false);
    bankCheck(empty($result['errors']) && str_contains($result['html'],"Label $n:") &&
        !str_contains($result['html'],'Private'),'Public student view');
}
function keepRows(array $rows): void {
    $old=$rows;
    stemStudioDistributeDiagramKeys($rows);
    bankCheck($old===$rows,'Ambiguous or edited group must not change');
}
foreach (['referenceKey'=>'Teacher','title'=>'Page 1 · 1','diagram'=>['id'=>'new'],'sourcePage'=>2,'sourceLabel'=>'Other',
    'prompt'=>'Different','approved'=>true,'type'=>'number','verified'=>true,'rubric'=>'Edited','points'=>0,
    'answerSeal'=>'Other','pin'=>['x'=>12,'y'=>30]] as $field=>$value) {
    $bad=$rows;
    $bad[1][$field]=$value;
    keepRows($bad);
}
foreach (["1. a\n1. b\n4. c","1. a\n2. b","1. a\n2. b\n3. c","1. a\n2. b\n4. c\n5. d","1. a\n2. b\n4. [blank]"] as $key) {
    $bad=$rows;
    $bad[0]['referenceKey']=$key;
    keepRows($bad);
}
keepRows(array_slice($rows,0,2));
keepRows([...$rows,...$rows]);
// A successful check of a full numbered key cannot approve an incomplete
// import with a single unlabeled essay. Exercise fresh and pre-upgrade seals.
$leader=$rows[0];
$leader['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('b',64)];
stemStudioRecordCheck($leader,'blind');
bankCheck(stemStudioSolutionEvidence($leader)!==null && !$leader['verified'] && !$leader['answerVerified'] &&
    !empty(stemStudioCheckDraft($DBH,['questions'=>[$leader]],true)[0]['error']),'Hold fresh combined check');
$leader['answerVerified']=$leader['verified']=true;
$leader['verification']='Verified';
bankCheck(!empty(stemStudioCheckDraft($DBH,['questions'=>[$leader]],true)[0]['error']),'Reject old seal before recovery');
$cached=['questions'=>[$leader,$rows[1]]];
$held=stemStudioRecoverWorksheetFields($cached);
$q=$held['questions'][0];
bankCheck(!$q['verified'] && !$q['answerVerified'] && $q['verification']==='' &&
    !isset($q['answerSeal']) && !isset($q['answerCheck']) && !isset($q['sourceCheck']) &&
    str_contains($q['sourceWarning'],'Check crop.') && str_contains($q['sourceWarning'],'Several numbered answers') &&
    $held===stemStudioRecoverWorksheetFields($held),'Retire stale combined check once');
foreach (['prompt','diagram','points','referenceKey','title'] as $field)
    bankCheck($q[$field]===$leader[$field],'Keep original '.$field);
bankCheck($held['questions'][1]===$rows[1],'Do not fill a partial group');
$q['approved']=true;
$manual=['questions'=>[$q]];
$result=stemStudioCheckDraft($DBH,$manual,true)[0];
bankCheck(stemStudioRecoverWorksheetFields($manual)===$manual && empty($result['error']) &&
    !str_contains($result['html'],'Private') && !str_contains($result['html'],'Several numbered answers'),
    'Honor manual approval without disclosing key or review notice');
foreach (['worksheetImport'=>false,'prompt'=>"Name the parts.\n[blank]",'referenceKey'=>'1. Private leaf'] as $field=>$value) {
    $control=$leader;
    $control[$field]=$value;
    stemStudioRecordCheck($control,'blind');
    bankCheck($control['verified'],'Do not hold unrelated '.$field);
}
foreach ($rows as &$row) $row['prompt']=str_replace('**There is no #3!**','',$row['prompt']);
unset($row);
keepRows($rows);

// A drawing without a word bank. The source order, the callout order and
// the solution order deliberately differ. Only a printed number joins them.
function drawingRows(bool $named): array {
    $rows=[];
    foreach ([7,4,2,10,1,6,8,5,9,3] as $n) {
        $line=($named?"$n. ":'').($n%2 ? '[blank]' : '___');
        $rows[]=['title'=>"Page 4 · $n",'sourcePage'=>4,'sourceLabel'=>'Drawing · Page 4','worksheetImport'=>true,
            'type'=>'essay','points'=>$n,'prompt'=>"Name each numbered part of the drawing.\n".$line,
            'sourceWarning'=>'Check the original.'];
    }
    $rows[2]['diagram']=['id'=>'cell-diagram','alt'=>'Drawing','kind'=>'static-image'];
    return $rows;
}
function drawingKey(array $positions): string {
    return implode("\n",array_map(fn($n)=>"$n. Term $n",$positions));
}
foreach ([true,false] as $named) {
    $full=drawingRows($named);
    $full[2]['referenceKey']=drawingKey(range(10,1));
    $result=stemStudioRecoverWorksheetFields(['questions'=>$full]);
    bankCheck(stemStudioRecoverWorksheetFields($result)===$result,'No-bank recovery must be idempotent');
    foreach ($result['questions'] as $i=>$q) {
        $n=$full[$i]['points'];
        bankCheck($q['title']===$full[$i]['title'] && $q['points']===$n && $q['diagram']===$full[2]['diagram'] &&
            $q['referenceKey']==="Term $n" && str_ends_with($q['prompt'],"Label $n: ___"),'Position and weight for '.$n);
        bankCheck(!stemStudioVerifiedArithmetic($q) && !$q['verified'] && !$q['answerVerified'],'Unsigned recovery held');
    }
}
$partial=drawingRows(true);
$partial[2]['referenceKey']=drawingKey([10,3,4,6,7,2,1])."\n8. ___";
$partial[7]['referenceKey']='5. Teacher term'; // preserve the teacher's original numbering
$partialDraft=stemStudioRecoverWorksheetFields(['questions'=>$partial]);
bankCheck($partialDraft===stemStudioRecoverWorksheetFields($partialDraft),'Partial cache replay');
foreach ($partialDraft['questions'] as $i=>$q) {
    $n=$partial[$i]['points'];
    if ($n===8 || $n===9)
        bankCheck(!isset($q['referenceKey']) && str_contains($q['sourceWarning'],'missing answer'),'Explicit missing field');
    else bankCheck($q['referenceKey']===($n===5?'5. Teacher term':"Term $n"),'Preserve existing answers and holes');
}
$spaced=drawingRows(true);
$spaced[2]['referenceKey']="10. Last\n\n3.\n2) Second\n(8) [blank]";
foreach (stemStudioRecoverWorksheetFields(['questions'=>$spaced])['questions'] as $q) {
    $wanted=[10=>'Last',2=>'Second'][$q['points']]??null;
    bankCheck(stemStudioRestoredDrawingLabel($q) && ($q['referenceKey']??null)===$wanted &&
        ($wanted!==null || str_contains($q['sourceWarning'],'missing answer')),'Empty numbered lines leave a hole');
}

// A live run restores the drawing before the solver, while a cached one
// must never trigger a solve. A later signed check is still not approval.
$fresh=['questions'=>drawingRows(false)];
stemStudioPlanWorksheet($fresh);
foreach ($fresh['questions'] as $i=>&$row) {
    $n=$row['points'];
    bankCheck(stemStudioNeedsReference($row) && str_ends_with($row['prompt'],"Label $n: ___") &&
        $row['diagram']['id']==='cell-diagram','Live problem gets a distinct position and the shared crop');
    if ($n===6) continue;
    $row['referenceKey']="Term $n";
    $row['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('c',64)];
    stemStudioRecordCheck($row,'blind');
    bankCheck(stemStudioSolutionEvidence($row)!==null && !$row['verified'] && !$row['answerVerified'] &&
        !stemStudioVerifiedArithmetic($row),'Signed single suggestion cannot approve its recovered position');
    $row['verified']=$row['answerVerified']=true; // pre-upgrade data
    $row['verification']='Verified';
}
unset($row);
$restored=stemStudioRecoverWorksheetFields($fresh);
bankCheck($restored===stemStudioRecoverWorksheetFields($restored),'No second live recovery');
foreach ($restored['questions'] as $q) {
    bankCheck(!$q['verified'] && !$q['answerVerified'] && $q['verification']==='' &&
        !array_intersect(array_keys($q),['answerCheck','answerSeal','sourceCheck']) &&
        !empty(stemStudioCheckDraft($DBH,['questions'=>[$q]],true)[0]['error']),'Drop pre-upgrade approval data');
    bankCheck(($q['referenceKey']??null)===($q['points']===6?null:'Term '.$q['points']),'Retain each solved term');
}
$teacher=$restored['questions'][0];
$teacher['approved']=true;
$teacher['referenceKey']='Teacher change';
bankCheck(stemStudioRecoverWorksheetFields(['questions'=>[$teacher]])['questions'][0]===$teacher,'Keep reviewed edits');

$named=drawingRows(true);
$named[2]['referenceKey']=drawingKey(range(1,10));
foreach (['referenceKey'=>'Teacher term','diagram'=>['id'=>'other'],'approved'=>true,'pin'=>['x'=>2,'y'=>4],
    'title'=>'Page 4 · 9','sourceLabel'=>'Different upload','sourcePage'=>7,'points'=>0,'type'=>'string',
    'hintNotes'=>'Teacher note','rubric'=>'Check manually','responseLayout'=>['owner'=>1],'otherSetting'=>true,
    'prompt'=>"Name each numbered part of the drawing.\n10. ___"] as $field=>$value) {
    $bad=$named;
    $bad[1][$field]=$value;
    keepRows($bad);
}
foreach (["2. Stem\n2. Leaf","2. Stem\n11. Leaf","3. Term","1. Stem\n2. Leaf\nextra",
          "1. Stem\n2. Root or leaf","1. Stem 2. Leaf","1. Stem\n2. Root; 3. Leaf","2. Stem,3.Leaf",
          "2. 1. Nested marker","No cell diagram was supplied.","Cannot determine the answer."] as $reference) {
    $bad=$named;
    $bad[2]['referenceKey']=$reference;
    keepRows($bad);
}
foreach (['Label each part of speech.','Name each numbered part and explain its function.',
          'Identify any two numbered regions of the drawing.','Label each numbered part 1–12.',
          'Name the 11 numbered parts of the drawing.','Label each numbered part 1–10 and 12–13.',
          'Name each numbered part of the drawing except the last one.',
          'Name each numbered part of the drawing. Bonus.','Name each numbered part of the equation.'] as $intro) {
    $bad=$named;
    foreach ($bad as &$row) $row['prompt']=$intro."\n".$row['points'].'. ___';
    unset($row);
    keepRows($bad);
}
// A changed or malformed last row is not evidence for a smaller drawing.
$prefix=drawingRows(true);
usort($prefix,fn($a,$b)=>$a['points']<=>$b['points']);
foreach ([['prompt'=>"Name each numbered part of the drawing.\n10. ___ ___"],
          ['sourceLabel'=>'Other upload'],['prompt'=>"Name each numbered part of the figure.\n10. ___"]] as $patch) {
    $bad=$prefix;
    $bad[9]=array_replace($bad[9],$patch);
    keepRows($bad);
}
$damaged=$named[2];
$damaged['title']='Edited heading';
$damaged['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('d',64)];
stemStudioRecordCheck($damaged,'blind');
bankCheck(stemStudioSolutionEvidence($damaged)!==null && !$damaged['verified'] &&
    !$damaged['answerVerified'],'A renamed row must not inherit combined approval');
$damaged=$named;
$damaged[3]['title']='Page 4 · 5';
$rejected=stemStudioRecoverWorksheetFields(['questions'=>$damaged]);
foreach ($rejected['questions'] as $i=>$q)
    bankCheck(($q['referenceKey']??null)===($damaged[$i]['referenceKey']??null) &&
        ($q['diagram']??null)===($damaged[$i]['diagram']??null) && !$q['verified'] &&
        !stemStudioRestoredDrawingLabel($q),'Ambiguity must not attach answers or figures');
echo "$checks shared diagram checks passed\n";
