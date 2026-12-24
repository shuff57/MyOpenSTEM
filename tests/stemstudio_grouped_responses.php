<?php
// Synthetic inputs only. Exercise stale approvals, native grading and learner privacy.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudiorubrics.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/worksheetdrawing.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('j',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;
function groupCheck(bool $ok,string $reason): void {
    global $checks;
    if (!$ok) throw new RuntimeException($reason);
    ++$checks;
}
function groupHeld(array $item): array {
    global $DBH;
    $item+=['answerCheck'=>'blind','verified'=>true,'answerVerified'=>true,'verification'=>'Verified',
        'sourceWarning'=>'Inspect the page.','sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('b',64)]];
    $item['answerSeal']=stemStudioAnswerSeal($item);
    groupCheck(!stemStudioVerifiedArithmetic($item),'A signed essay cannot certify the response fields');
    $draft=stemStudioRecoverWorksheetFields(['questions'=>[$item]]);
    groupCheck($draft===stemStudioRecoverWorksheetFields($draft),'Recovery must be stable on repeated reads');
    $draft=stemStudioNormalizeDraft(json_decode(json_encode($draft),true));
    $result=$draft['questions'][0];
    groupCheck(!$result['verified'] && !$result['answerVerified'] && $result['verification']==='' &&
        !isset($result['answerCheck']) && !isset($result['answerSeal']) && !isset($result['sourceCheck']) &&
        str_contains($result['sourceWarning'],'Inspect the page.') && $result['points']===$item['points'] &&
        $result['title']===$item['title'] && $result['sourcePage']===$item['sourcePage'],'Stale check or lost source');
    groupCheck(str_contains(stemStudioCheckDraft($DBH,$draft,true)[0]['error']??'','approve'),'Review required');
    $approved=['approved'=>true]+$item;
    groupCheck(stemStudioRecoverWorksheetFields(['questions'=>[$approved]])['questions'][0]===$approved,
        'Do not change a teacher-approved original');
    return $result;
}

$base=['type'=>'essay','worksheetImport'=>true,'sourcePage'=>3,'points'=>1];
$heading='Complete the isotope table.';
$columns='Atomic Number | Mass Number | Protons | Electrons | Neutrons | Isotope Name';
$prompt=$heading."\nIsotope Symbol | ".$columns;
$reference=strtolower($columns);
$answers=[];
foreach ([
    ['¹²₆C',6,12,'carbon'],['¹⁴₆C',6,14,'carbon'],['¹⁴₇N',7,14,'nitrogen'],
    ['²⁰₁₀Ne',10,20,'neon'],['²⁴₁₂Mg',12,24,'magnesium'],['³²₁₆S',16,32,'sulfur']
] as [$symbol,$z,$a,$name]) {
    $prompt.="\n".$symbol.str_repeat(' | ___',6);
    $values=[$z,$a,$z,$z,$a-$z,$name.'-'.$a];
    $reference.="\n".implode(' | ',$values);
    array_push($answers,...$values);
}
$diagram=['id'=>'cell-diagram','alt'=>'Source table','source'=>'geometry-diagram',
    'params'=>stemStudioTableDrawing($prompt)['params']];
$grid=$base+['title'=>'Isotopes','prompt'=>$prompt,'referenceKey'=>$reference,'diagram'=>$diagram];
$table=groupHeld($grid);
groupCheck($table['type']==='table' && $table['prompt']===$heading && !isset($table['diagram']) &&
    array_column(stemStudioTableAnswerCells($table),'answer')===array_map('strval',$answers),'Every answer mapped once');
$other=$diagram;
$other['params']['extra']='annotation';
groupCheck(groupHeld(['diagram'=>$other]+$grid)['diagram']===$other,'A different diagram must stay');
$table['approved']=true;
$compiled=stemStudioCompileQuestion($table,true);
$render=stemStudioRender($DBH,$compiled,7,true,false);
groupCheck(empty($render['errors']) && !isset($render['jsparams']['ans']) &&
    substr_count($render['html'],'<table')===1 && !str_contains(strtolower(json_encode($render)),'carbon-14') &&
    stemStudioCheckScoring($DBH,$table,$compiled)===36,'Scored 36 private fields in one table');
foreach ($answers as $i=>$answer) $_POST['qn'.(1000+$i)]=(string)$answer;
$_POST['qn1004']='5';
$_POST['qn1011']='Nitrogen-14';
$_POST['qn1035']='Sulfur-32';
$result=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
$_POST=[];
groupCheck(empty($result['errors']) && count($result['raw'])===36,'Scoring request failed');
foreach ($result['raw'] as $index=>$raw) {
    groupCheck((float)$raw===(in_array($index,[4,11],true)?0.0:1.0),'Unexpected credit in cell '.$index);
}

foreach ([
    ['referenceKey'=>null],
    ['referenceKey'=>substr($reference,0,strrpos($reference,"\n"))],
    ['referenceKey'=>str_replace('carbon-14','carbon-13',$reference)],
    ['referenceKey'=>str_replace('protons | electrons','electrons | protons',$reference)],
    ['referenceKey'=>str_replace('6 | 14 | 6 | 6 | 8','6 | 14 | 6 | 7 | 8',$reference)],
    ['referenceKey'=>str_replace('6 | 14 | 6 | 6 | 8','6 | 14 | 6 | 6 | 9',$reference)],
    ['prompt'=>str_replace('¹⁴₆C','¹⁴₇C',$prompt)],
    ['prompt'=>str_replace('¹⁴₆C','¹⁴₆C⁻',$prompt)],
    ['prompt'=>str_replace('¹⁴₆C','¹⁴C',$prompt)],
    ['prompt'=>str_replace('¹⁴₆C','¹²₆C',$prompt),'referenceKey'=>str_replace('6 | 14 | 6 | 6 | 8 | carbon-14',
        '6 | 12 | 6 | 6 | 6 | carbon-12',$reference)],
    ['prompt'=>str_replace('¹²₆C | ___','¹²₆C | 6',$prompt)],
    ['prompt'=>"Choose any two rows.\n".$prompt]
] as $patch) {
    $wrong=$patch+$grid;
    $held=groupHeld($wrong);
    groupCheck($held['type']==='essay' && $held['prompt']===$wrong['prompt'] &&
        $held['referenceKey']===$wrong['referenceKey'] && $held['diagram']===$diagram &&
        str_contains($held['sourceWarning'],'could not all be matched'),'Do not map a questionable grid');
}

$rows=['d. 12 000 molecules of H₂O','e. 3.45 g of NaCl','f. \(9.3 \times 10^{21}\) atoms of Fe','g. 16 kg of Ca(OH)₂'];
$continuation=$base+['title'=>'Page 3 · Continued','prompt'=>implode("\n",$rows)];
$manual=groupHeld($continuation);
groupCheck($manual['type']==='multipart' && $manual['prompt']==='' &&
    array_column($manual['parts'],'prompt')===$rows && !array_column($manual['parts'],'referenceKey') &&
    array_column($manual['parts'],'points')===array_fill(0,4,0.25) && str_contains($manual['sourceWarning'],'missing directions') &&
    str_contains($manual['sourceWarning'],'manual grading'),'Preserve all quantities and require teacher directions');
$manual['approved']=true;
$written=stemStudioRender($DBH,stemStudioCompileQuestion($manual,true),7,true,false);
groupCheck(empty($written['errors']) && stemStudioWrittenParts($written)===[0,1,2,3] &&
    !str_contains($written['html'],'missing directions'),'Four separate written responses');
$three=groupHeld(['prompt'=>implode("\n",array_slice($rows,0,3))]+$continuation);
groupCheck(array_column($three['parts'],'points')===[0.34,0.33,0.33],'One point preserved to the cent');
foreach ([
    ['referenceKey'=>'Partial reference'],
    ['prompt'=>str_replace('f.','e.',$continuation['prompt'])],
    ['prompt'=>str_replace('12 000','1 20 00',$continuation['prompt'])],
    ['prompt'=>str_replace('g.','h.',$continuation['prompt'])],
    ['prompt'=>str_replace('NaCl','Xx',$continuation['prompt'])],
    ['prompt'=>str_replace($rows[1],'e. 12000 molecules of H₂O',$continuation['prompt'])],
    ['prompt'=>$continuation['prompt']."\nSelect a single answer."]
] as $patch) {
    $held=groupHeld($patch+$continuation);
    groupCheck($held['type']==='essay' && !isset($held['parts']),'Do not split ambiguous or duplicate quantities');
}
foreach ([
    ['worksheetImport'=>false], ['title'=>'Option list'], ['rubric'=>'Work | 1'], ['correct'=>'D'], ['pin'=>[]],
    ['prompt'=>"d. A history of writing\ne. A history of law\nf. A history of printing"],
    ['prompt'=>"Choose one of these.\n".$continuation['prompt']]
] as $patch) {
    $before=$after=$patch+$continuation;
    stemStudioRecoverMergedParts($after);
    groupCheck($before===$after,'Unrelated or authored work changed');
}
echo "$checks imported isotope and continuation checks passed\n";
