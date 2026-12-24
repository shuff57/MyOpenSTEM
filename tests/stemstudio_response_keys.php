<?php
if (PHP_SAPI!=='cli') exit;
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
function responseCheck($ok,$label) { if (!$ok) throw new RuntimeException($label); }
function finishExample(array $item) {
    $draft=['questions'=>[$item]];
    $result=stemStudioFinishTables($draft);
    responseCheck($result===stemStudioFinishTables($result),'Reopening should not change the scoring');
    return $result['questions'][0];
}
$table=['worksheetImport'=>true,'type'=>'essay','points'=>1,
    'prompt'=>"Use the periodic table to fill in the below chart.\n___ | Element | Symbol | Atomic Number | # of protons | # of electrons | Atomic Mass | Rounded Atomic Mass | (show work) # of Neutrons | Period\n1 | Oxygen | O | 8 | 8 | 8 | 15.999 | 16 | 16 - 8 = 8 | 2\n2 | Helium | ___ | ___ | ___ | ___ | ___ | ___ | ___ | ___\n3 | Hydrogen | ___ | ___ | ___ | ___ | ___ | ___ | ___ | ___",
    'referenceKey'=>"For neutral atoms, electrons equal protons.\n\nElement | Symbol | Atomic number | Protons | Electrons | Atomic mass | Rounded mass | Neutrons | Period\nHelium | He | 2 | 2 | 2 | 4.003 | 4 | 4 − 2 = 2 | 1\nHydrogen | H | 1 | 1 | 1 | 1.008 | 1 | 1 − 1 = 0 | 1"];
stemStudioRecordCheck($table,'blind');
$fields=finishExample($table);
responseCheck($fields['type']==='table' && !$fields['verified'] && count(stemStudioTableAnswerCells($fields))===16,'Numbered rows with an omitted example');
responseCheck($fields['table']['rows'][2][8]['answer']==='4 − 2 = 2','Preserve the work, including the minus sign');
$draw=stemStudioTableDrawing($table['prompt'],$matrix);
responseCheck($draw && count(stemStudioMatrix($matrix)[0])===10,'Wide source should retain every heading');
foreach (['Helium | He'=>'Hydrogen | He','Protons | Electrons'=>'Electrons | Protons','1.008 | 1'=>'1.008','4.003'=>'[blank]'] as $from=>$to) {
    $copy=$table;
    $copy['diagram']=['id'=>'periodic-table','source'=>'periodic-table','alt'=>'Periodic table','params'=>[]];
    $copy['referenceKey']=str_replace($from,$to,$copy['referenceKey']);
    stemStudioRecordCheck($copy,'blind');
    responseCheck(!$copy['verified'] && stemStudioSolutionEvidence($copy)!==null,
        'A signed solution cannot verify several blanks as one answer');
    $copy['verified']=$copy['answerVerified']=true; // Prior imports could carry these flags.
    $held=finishExample($copy);
    responseCheck($held['type']==='essay' && !$held['verified'] && !empty($held['sourceWarning']) &&
        $held['referenceKey']===$copy['referenceKey'] && !isset($held['answerSeal']),'Hold duplicate, shifted or incomplete keys for review');
    try {
        stemStudioCompileQuestion($held,true);
        throw new RuntimeException('Mismatched keys require approval');
    } catch (InvalidArgumentException $e) {
        responseCheck(str_contains($e->getMessage(),'approve'),'Require teacher approval of the ambiguous key');
    }
}
$parts=[];
foreach (range('a','d') as $label) $parts[]=['type'=>'essay','points'=>0.25,'prompt'=>$label.'. Sample mass'];
$input=['worksheetImport'=>true,'points'=>1,'type'=>'multipart','prompt'=>"Choose a minimum of 2 of the 4 a-d to complete for credit.\nCalculate each quantity.",'parts'=>$parts];
foreach (["a. 0.749 mol\nb. 0.0213 mol\nc. 1.13 × 10⁻⁵ mol\nd. 0.378 mol",
    "a. 764 g\nb. 4.88 × 10⁴ g\nc. 9.73 × 10⁻⁶ g\nd. 529 g",
    "a. 2.57 × 10²⁴ formula units\nb. 4.37 × 10²⁵ molecules\nc. 3.08 × 10¹⁷ molecules\nd. 5.96 × 10²³ molecules"] as $key) {
    $input['referenceKey']=$key;
    stemStudioRecordCheck($input,'blind');
    $result=finishExample($input);
    responseCheck(!$result['verified'] && !isset($result['referenceKey']) &&
        array_column($result['parts'],'type')===array_fill(0,4,'number'),'Every quantity has an editable key and requires teacher review');
    $result['approved']=true;
    $compiled=stemStudioCompileQuestion($result,true);
    responseCheck(stemStudioCheckScoring($DBH,$result,$compiled)===4,'Full credit and blanks checked separately');
    $_POST=[];
    foreach ($result['parts'] as $i=>$part) $_POST['qn'.(1000+$i)]=$i===2?'0':$part['number'];
    $scores=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0)['raw'];
    responseCheck(array_map('floatval',$scores)===[1.,1.,0.,1.],'A zero must not earn credit for a tiny nonzero answer');
    $_POST=[];
}
foreach (['Show your work.','Explain your answer.','Use two significant figures.'] as $instruction) {
    $written=$input;
    $written['parts'][1]['prompt'].=' '.$instruction;
    $held=finishExample($written);
    responseCheck($held['parts']===$written['parts'] && $held['referenceKey']===$written['referenceKey'],
        'A written requirement in one subpart must not become a number-only field');
}
$input['referenceKey']=str_replace('c.','b.',$key);
responseCheck(finishExample($input)['parts']===$parts,'Do not infer missing answers');
echo "Ten-column key mapping, geometry, numeric conversion and scoring passed\n";
