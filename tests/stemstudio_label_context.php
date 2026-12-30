<?php
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('g',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
if (($argv[1]??'')==='--draft') {
    $draft=stemStudioNormalizeDraft(json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR));
    echo json_encode(stemStudioCheckDraft($DBH,$draft,true),JSON_THROW_ON_ERROR);
    exit;
}
$checks=0;
function contextCheck(bool $condition,string $message): void {
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    ++$checks;
}
$raw=[];
foreach ([4,2,3,1] as $n) {
    $raw[]=['worksheetImport'=>true,'type'=>'essay','title'=>"Page 1 · $n",'points'=>1,
        'prompt'=>"These structures are numbered.\nName each structure.\n\n[blank]"];
}
$raw[0]['referenceKey']="2. Leaf\n1. Root\n3. Petal\n4. Stem";
$raw[0]['diagram']=['id'=>'cell-diagram','alt'=>'Synthetic worksheet diagram'];
$draft=stemStudioRecoverWorksheetFields(['questions'=>$raw]);
foreach ($draft['questions'] as &$row) $row['approved']=true;
unset($row);
$copy=$draft;
$held=stemStudioCheckDraft($DBH,$draft,true);
contextCheck($copy===$draft,'The draft check must not mutate prompts, keys or approvals.');
foreach ($held as $i=>$result) {
    contextCheck(isset($result['error']) && str_contains($result['error'],$i?'drawing':'prompt'),
        'The unseen title and missing drawing must not survive as the only label identification.');
    contextCheck(!str_contains($result['error'],'Stem'),'Do not echo a private key in the review notice.');
}
foreach ($raw as &$row) {
    $row['sourcePage']=1;
    $row['sourceLabel']='Test page';
}
unset($row);
$restored=stemStudioRecoverWorksheetFields(['questions'=>$raw]);
foreach ($restored['questions'] as &$row) $row['approved']=true;
unset($row);
foreach (stemStudioCheckDraft($DBH,$restored,true) as $i=>$result) {
    $n=[4,2,3,1][$i];
    contextCheck(!isset($result['error']) && str_contains($result['html'],"Label $n"),'Student sees the explicit label.');
    contextCheck($result['scoredParts']===0,'Teacher keeps control of the written grade.');
}
$combined=$copy['questions'][0];
$combined['prompt']='List all four numbered structures in order in one response.';
contextCheck(!isset(stemStudioCheckDraft($DBH,['questions'=>[$combined]],true)[0]['error']),
    'An explicit combined response remains valid.');
$typed=[];
foreach ([1,2] as $n) {
    $typed[]=['type'=>'string','worksheetImport'=>true,'title'=>"Page 2 · $n",'points'=>1,'approved'=>true,
        'prompt'=>"The structures in this diagram are numbered. Name each structure.\n___",
        'blankanswer'=>"PRIVATE $n",'diagram'=>['id'=>'cell-diagram','alt'=>'Numbered structures.']];
}
foreach (['Page 2 · 1','Cell quiz',''] as $title) {
    $typed[0]['title']=$title;
    $held=stemStudioCheckDraft($DBH,stemStudioNormalizeDraft(['questions'=>$typed]),true);
    foreach ($held as $result) {
        contextCheck(str_contains($result['error']??'','student') || str_contains($result['error']??'','Students'),
            'Renaming or removing a title must not turn conflicting questions into gradable ones.');
    }
    contextCheck(!str_contains(json_encode($held),'PRIVATE'),'A context warning must never repeat a grading key.');
}
$duplicate=array_replace($typed[1],['title'=>'Cell quiz copy','points'=>4]);
foreach (stemStudioCheckDraft($DBH,['questions'=>[$typed[1],$duplicate]],true) as $result) {
    contextCheck(($result['scoredParts']??null)===1,'An intentional copy with the same key remains gradable.');
}
$lost=$restored;
unset($lost['questions'][1]['diagram']);
foreach (['essay','string'] as $type) {
    $lost['questions'][1]['type']=$type;
    if ($type==='string') $lost['questions'][1]['blankanswer']=$lost['questions'][1]['referenceKey'];
    foreach (stemStudioCheckDraft($DBH,stemStudioNormalizeDraft($lost),true) as $index=>$result) {
        contextCheck($index===1 ? str_contains($result['error']??'','drawing') : !isset($result['error']),
            'Removing the restored drawing must hold only its own question, including after a grading change.');
    }
}
$lost['questions'][1]['prompt']="Name a green plant organ.\n___";
contextCheck((stemStudioCheckDraft($DBH,stemStudioNormalizeDraft($lost),true)[1]['scoredParts']??null)===1,
    'A self-contained replacement question needs no diagram.');
$left=array_replace($typed[0],['prompt'=>"Name each numbered part of the drawing.\nLabel 1: ___"]);
$right=array_replace($typed[1],['prompt'=>"Name each numbered part of the drawing.\n1. ___"]);
$third=array_replace($right,['prompt'=>"Name each numbered part of the drawing.\n2. ___"]);
$rows=[$left,$third,$right];
$checksBefore=stemStudioCheckDraft($DBH,stemStudioNormalizeDraft(['questions'=>$rows]),true);
contextCheck(($checksBefore[1]['scoredParts']??0)===1,'A different printed label stays gradable.');
foreach ([0=>3,2=>1] as $index=>$number) {
    $error=$checksBefore[$index]['error']??'';
    contextCheck(str_contains($error,"Question $number ") && !str_contains($error,'PRIVATE'),
        'Conflicting labels identify the other row, keeping grading references private.');
}
$rows[2]['blankalt2']=mb_strtolower($left['blankanswer']);
foreach (stemStudioCheckDraft($DBH,stemStudioNormalizeDraft(['questions'=>$rows]),true) as $result)
    contextCheck(($result['scoredParts']??0)===1,'An accepted alternative releases the two matching labels.');
$pins=[['pin'=>['x'=>41,'y'=>53]]+$typed[0],['pin'=>['x'=>41,'y'=>53]]+$typed[1]];
foreach (stemStudioCheckDraft($DBH,['questions'=>$pins],true) as $result)
    contextCheck(str_contains($result['error']??'','same position'),'Equal answer anchors cannot grade disjoint text.');
$pins[1]['pin']['y']=67;
foreach (stemStudioCheckDraft($DBH,['questions'=>$pins],true) as $result)
    contextCheck(($result['scoredParts']??0)===1,'Separate answer anchors on a reused drawing remain gradable.');
foreach (['.',' ?','!'] as $suffix) {
    $changed=array_replace($right,['prompt'=>$right['prompt'].$suffix]);
    foreach (stemStudioCheckDraft($DBH,['questions'=>[$left,$changed]],true) as $result)
        contextCheck(str_contains($result['error']??'','same position'),'Sentence punctuation does not move a printed label.');
    unset($changed['diagram']);
    $result=stemStudioCheckDraft($DBH,['questions'=>[$changed]],true)[0];
    contextCheck(str_contains($result['error']??'','drawing'),'The numbered task still needs the drawing.');
}
$multi=['type'=>'multipart','worksheetImport'=>true,'points'=>2,'approved'=>true,'diagram'=>$left['diagram'],
    'prompt'=>'Use the drawing to name each numbered structure.','parts'=>[
        ['type'=>'string','points'=>1,'prompt'=>'1 ___','blankanswer'=>'PRIVATE A'],
        ['type'=>'string','points'=>1,'prompt'=>'Label 2: ___.','blankanswer'=>'PRIVATE B']]];
$repeat=$multi;
$repeat['parts'][1]['prompt']='#1) ___';
$held=stemStudioCheckDraft($DBH,['questions'=>[$repeat]],true)[0];
contextCheck(str_contains($held['error']??'','same printed label') && !str_contains($held['error'],'Question 1') &&
    !str_contains($held['error'],'PRIVATE'),'Conflicting parts need a local message without a self-reference.');
$repeat['parts'][1]['blankalt1']='PRIVATE A';
contextCheck((stemStudioCheckDraft($DBH,['questions'=>[$repeat]],true)[0]['scoredParts']??0)===2,
    'A legitimate shared spelling remains valid on the same question.');
$duplicate=$multi;
$duplicate['parts']=array_reverse($multi['parts']);
$duplicate['parts'][0]['blankanswer']='PRIVATE C';
$pair=stemStudioNormalizeDraft(['questions'=>[$multi,$duplicate]]);
foreach (stemStudioCheckDraft($DBH,$pair,true) as $result)
    contextCheck(str_contains($result['error']??'','same position') && !str_contains($result['error'],'PRIVATE'),
        'The same printed number is protected after reordering a duplicate.');
$duplicate['parts'][0]['blankalt1']='PRIVATE B';
foreach (stemStudioCheckDraft($DBH,['questions'=>[$multi,$duplicate]],true) as $result)
    contextCheck(($result['scoredParts']??0)===2,'A compatible alternate releases the grouped labels.');
unset($duplicate['diagram']);
$result=stemStudioCheckDraft($DBH,['questions'=>[$duplicate]],true)[0];
contextCheck(str_contains($result['error']??'','drawing'),'Grouped labels lose approval when the drawing is removed.');
echo "$checks student label context checks passed.\n";
