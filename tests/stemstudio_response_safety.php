<?php
// Exercise private references and scoring with no file upload or model.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('s',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
function safetyCheck(bool $ok,string $reason): void {
    if (!$ok) throw new RuntimeException($reason);
}
function safetyParts(string $prompt,string $first,string $second,string $key): array {
    $q=['type'=>'multipart','prompt'=>$prompt,'worksheetImport'=>true,'points'=>2,'referenceKey'=>$key,
        'parts'=>[['type'=>'essay','prompt'=>'a. '.$first,'points'=>1],
            ['type'=>'essay','prompt'=>'b. '.$second,'points'=>1]]];
    stemStudioRecordCheck($q,'blind');
    $draft=stemStudioRecoverWorksheetFields(['questions'=>[$q]]);
    safetyCheck($draft===stemStudioRecoverWorksheetFields($draft),'Unstable review or scoring');
    $item=stemStudioNormalizeDraft($draft)['questions'][0];
    safetyCheck(!$item['verified'] && !empty($item['sourceWarning']),'Unexpected automatic approval');
    return $item;
}
foreach ([
    ['What are the names of these elements?','O','Banana'],
    ['What are the names of these elements?','O','Nitrogen'],
    ['Give the symbols for the following elements.','Oxygen','Ca'],
    ['Give the symbols.','Oxygen','H₂O'],
    ['Calculate the number of formula units.','First sample','C'],
    ['What group are the following elements in?','He','Group 1'],
    ['What period are these elements in?','He','89'],
    ['Calculate the mass in grams.','1 mol of NaCl','6.022 × 10²³ formula units'],
    ['Calculate the number of particles.','1 mol of NaCl','6.022 × 10²³ molecules'],
    ['Calculate the number of particles.','1 mol of H₂O','6.022 × 10²³ formula units'],
    ['Calculate the number of particles.','1 mol of FePO₄','6.022 × 10²³ molecules'],
    ['Calculate the number of particles.','1 mol of SiO₂','6.022 × 10²³ molecules'],
    ['Calculate the mass in grams.','6.022 × 10²³ molecules of NaCl','58.44 g'],
    ['Find the quantity in kg.','Sample A','10 g'],
    ['What is the molar mass?','H₂O','18.015 g'],
    ['Compare both masses.','First sample','10 g'],
    ['Why does the reaction occur?','First experiment','I']
] as [$prompt,$entry,$key]) {
    $q=safetyParts($prompt,$entry,'Second sample',"a. $key\nb. Uncertain");
    safetyCheck($q['parts'][0]['type']==='essay' && $q['parts'][0]['referenceKey']===$key,
        'Unsafe conversion for '.$prompt.' '.$key);
}
$mixed=safetyParts('What are the names of these elements?','O','C',"a. Banana\nb. Carbon");
[$manual,$graded]=$mixed['parts'];
safetyCheck($manual['type']==='essay' && $graded['blankanswer']==='Carbon','Valid neighbor lost its key');
$compiled=stemStudioCompileQuestion(['approved'=>true]+$mixed,true);
$student=stemStudioRender($DBH,$compiled,7,true,false);
safetyCheck(empty($student['errors']) && !preg_match('/Banana|Carbon/i',json_encode($student)) &&
    stemStudioCheckScoring($DBH,$mixed,$compiled)===1,'Private key exposed or suspect field also scored');
foreach ([['Og',7,18],['He',1,18],['U',7,null],['La',6,null],['Mg',3,2]] as [$symbol,$period,$group]) {
    $element=stemStudioLetteredElement($symbol);
    safetyCheck($element['period']===$period && $element['group']===$group &&
        stemStudioLetteredElement($element['name'])===$element,'Periodic placement for '.$symbol);
}
$choice='Choose one of the two parts. Calculate the mass in grams.';
foreach (["a. 44 g\nb. 58.44 g","a. 18.015 g\nb. 6.022 × 10²³ formula units"] as $key) {
    $q=safetyParts($choice,'1 mol of H₂O','1 mol of NaCl',$key);
    safetyCheck($q['referenceKey']===$key && array_column($q['parts'],'type')===['essay','essay'],
        'Do not partially rewrite a suspect choice');
}
$optional=safetyParts($choice,'1 mol of H₂O','1 mol of NaCl',"a. 18.015 g\nb. 58.44 g");
safetyCheck(array_column($optional['parts'],'number')===['18.015','58.44'],'Valid mass conversion lost');
$integers=safetyParts('Choose one of the two parts. Find the quantity.','First','Second',"a. 2 g\nb. 3 g");
$compiled=stemStudioCompileQuestion(['approved'=>true,'bestOf'=>1]+$integers,true);
foreach ([['2.4','3.4',0],['2','3',1]] as [$a,$b,$expected]) {
    $_POST=['qn1000'=>$a,'qn1001'=>$b];
    $score=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
    safetyCheck(empty($score['errors']) && count($score['raw'])===1 && (float)$score['raw'][0]===$expected*1.0,
        'Optional integer tolerance or duplicate credit');
    $_POST=[];
}
foreach (['Write one of these answers.','Respond to two of the questions.',
    'Write a single paragraph covering the following questions.','Repeated text.'] as $intro) {
    $second=$intro==='Repeated text.'?'What is the mass?':'What is the volume?';
    $q=['worksheetImport'=>true,'type'=>'essay','points'=>2,'prompt'=>"$intro\na. What is the mass?\nb. $second",
        'referenceKey'=>"a. 2 g\nb. 3 mL"];
    $before=$q;
    stemStudioRecoverMergedParts($q);
    safetyCheck($before===$q,'Duplicate or ambiguous scoring for '.$intro);
}
echo "Worksheet key safety, private rendering and optional grading passed\n";
