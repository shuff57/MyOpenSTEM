<?php
// Recover an unblanked list of quantities without guessing missing answers.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudiorubrics.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('t',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
function quantityCheck(bool $ok,string $reason): void {
    if (!$ok) throw new RuntimeException($reason);
}
$intro='Determine the mass in grams for each sample.';
$rows=['a. 1 mol of H₂O','b. 1 mol of CO₂','c. 1 mol of NaCl','d. 1 mol of HCl',
    'e. 1 mol of CH₄','f. 1 mol of O₂','g. 1 mol of F₂'];
$keys=['a. 18.015 g','b. 44.009 g','c. 58.44 g','d. 36.458 g','e. 16.043 g','f. 31.998 g','g. 37.996 g'];
$item=['worksheetImport'=>true,'type'=>'essay','points'=>3,'sourcePage'=>4,'title'=>'Sample masses',
    'prompt'=>$intro."\n".implode("\n",$rows),'referenceKey'=>"Formula: mass = amount times molar mass\n\n".implode("\n",$keys),
    'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('d',64)]];
function recoveredQuantities(array $item): array {
    global $DBH;
    stemStudioRecordCheck($item,'blind');
    $draft=stemStudioRecoverWorksheetFields(['title'=>'Masses','questions'=>[$item]]);
    quantityCheck($draft===stemStudioRecoverWorksheetFields($draft),'Repeated recovery changed the split');
    $q=stemStudioNormalizeDraft(json_decode(json_encode($draft),true))['questions'][0];
    quantityCheck($q['type']==='multipart' && count($q['parts'])===7,'Expected seven separate tasks');
    quantityCheck($q['points']===$item['points'] && abs(array_sum(array_column($q['parts'],'points'))-$q['points'])<1e-8,
        'Question points changed');
    quantityCheck($q['referenceKey']===$item['referenceKey'] && $q['sourcePage']===$item['sourcePage'],
        'Reference or source changed');
    quantityCheck(!$q['verified'] && !$q['answerVerified'] && empty($q['approved']) && !empty($q['sourceWarning']) &&
        !isset($q['answerSeal']) && !isset($q['answerCheck']) && !isset($q['sourceCheck']),
        'Previous verification must not survive a structural change');
    quantityCheck(str_contains(stemStudioCheckDraft($DBH,['questions'=>[$q]],true)[0]['error']??'','approve'),
        'Teacher review is required');
    $compiled=stemStudioCompileQuestion(['approved'=>true]+$q,true);
    $student=stemStudioRender($DBH,$compiled,7,true,false);
    quantityCheck(empty($student['errors']) && count($student['weights'])===7 &&
        !preg_match('/amount times molar mass|18\.015|37\.996|99\.999/',json_encode($student)),'Invalid rendering or private key exposed');
    $numbers=count(array_filter($q['parts'],static fn($part)=>$part['type']==='number'));
    quantityCheck(stemStudioCheckScoring($DBH,$q,$compiled)===$numbers &&
        count(stemStudioWrittenParts($student))===7-$numbers,'Each entry needs its own graded or written field');
    return $q;
}
$recovered=recoveredQuantities($item);
quantityCheck($recovered['prompt']===$intro && array_column($recovered['parts'],'number')===
    ['18.015','44.009','58.44','36.458','16.043','31.998','37.996'],'Expected independently checked masses');
foreach ($rows as $i=>$row) quantityCheck(str_starts_with($recovered['parts'][$i]['prompt'],$row),'Source order changed');
$show=recoveredQuantities(['prompt'=>"Show your work.\n".$item['prompt']]+$item);
quantityCheck(array_column($show['parts'],'type')===array_fill(0,7,'essay'),'Never replace requested work with numeric fields');
$wrong=$item;
$wrong['referenceKey']=str_replace('37.996 g','99.999 g',$item['referenceKey']);
$manual=recoveredQuantities($wrong);
quantityCheck($manual['parts'][6]['type']==='essay' && $manual['parts'][6]['referenceKey']==='99.999 g' &&
    count(array_column($manual['parts'],'number'))===6,'A suspect calculation should stay private and written');

// Scientific notation, formulas, and worked answers must stay intact.
$work=$item;
$work['points']=1;
$instructions="Show your steps and respect significant figures.\n\nHow many moles correspond to each measurement?";
$entries=['a. $3.011 \\times 10^{23}$ atoms of Ar','b. $1.2044 \\times 10^{24}$ molecules of NH₃',
    'c. 44.009 g of CO₂','d. 21.996 g of Ne','e. 32.086 g of CH₄','f. 31.998 g of O₂','g. 36.030 g of H₂O'];
$worked=['a. 3.011 × 10²³ / (6.022 × 10²³) = 0.5000 mol Ar','b. 1.2044 × 10²⁴ / (6.022 × 10²³) = 2.000 mol NH₃',
    'c. 44.009 g / (44.009 g/mol) = 1.0000 mol CO₂','d. 21.996 g / (20.18 g/mol) = 1.090 mol Ne',
    'e. 32.086 g / (16.043 g/mol) = 2.0000 mol CH₄','f. 31.998 g / (31.998 g/mol) = 1.0000 mol O₂',
    'g. 36.030 g / (18.015 g/mol) = 2.0000 mol H₂O'];
$work['prompt']=$instructions."\n".implode("\n",$entries);
$work['referenceKey']="Use the relevant conversion factor.\n\n".implode("\n",$worked);
$written=recoveredQuantities($work);
quantityCheck(array_column($written['parts'],'type')===array_fill(0,7,'essay') &&
    array_column($written['parts'],'prompt')===$entries && $written['prompt']===$instructions &&
    array_column($written['parts'],'referenceKey')===array_map(static fn($s)=>substr($s,3),$worked),
    'Keep all written prompts, raw math and private work with the correct fields');
foreach ([
    ['approved'=>true],['bestOf'=>4],['points'=>0],['rubric'=>'Work | 1'],['worksheetImport'=>false],
    ['prompt'=>"Choose four tasks.\n".$work['prompt']],['prompt'=>"Skip the final row.\n".$work['prompt']],
    ['prompt'=>"Only three responses are required.\n".$work['prompt']],
    ['prompt'=>"Four of these tasks are required.\n".$work['prompt']],
    ['prompt'=>str_replace('each measurement','one measurement',$work['prompt'])],
    ['prompt'=>str_replace($entries[2],'c. 3 L of CO₂',$work['prompt'])],
    ['prompt'=>str_replace($entries[2],'c. 3 g of Zz',$work['prompt'])],
    ['prompt'=>str_replace($entries[2],'c. 3 g of CO₂ and 4 g of Ar',$work['prompt'])],
    ['prompt'=>str_replace($entries[2],'c. 21.996 g of Ne',$work['prompt'])],
    ['prompt'=>str_replace('c. ','d. ',$work['prompt'])],
    ['prompt'=>str_replace('g. ','h. ',$work['prompt']),'referenceKey'=>str_replace('g. ','h. ',$work['referenceKey'])],
    ['referenceKey'=>str_replace('g. ','f. ',$work['referenceKey'])],
    ['referenceKey'=>str_replace($worked[2],'c. [blank]',$work['referenceKey'])],
    ['referenceKey'=>str_replace($worked[2],'c. 11 mol NaCl',$work['referenceKey'])],
    ['referenceKey'=>str_replace($worked[2],'c. 11 g CO₂',$work['referenceKey'])],
    ['referenceKey'=>str_replace($worked[2],'c. extra d. answer = 1 mol CO₂',$work['referenceKey'])],
    ['referenceKey'=>str_replace($worked[2],'',$work['referenceKey'])],
    ['referenceKey'=>"Unknown grading note.\n".$work['referenceKey']],
] as $i=>$override) {
    $input=$override+$work;
    $copy=$input;
    stemStudioRecoverMergedParts($copy);
    quantityCheck($copy===$input,"Unexpected split on ambiguous or unsupported case $i");
}
echo "Merged quantities retained exact keys, work, point totals and review requirements\n";
