<?php
// Synthetic percent-composition sheets, checked through the native table scorer.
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
$checks=0;
function compositionCheck(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}

function compositionRecover(array $q): array {
    stemStudioRecordCheck($q,'blind');
    compositionCheck(!$q['verified'] && !$q['answerVerified'],'One checked essay cannot verify separate blanks');
    $draft=stemStudioRecoverWorksheetFields(['questions'=>[$q]]);
    compositionCheck(stemStudioRecoverWorksheetFields($draft)===$draft,'Recovery must be stable');
    $item=stemStudioNormalizeDraft(json_decode(json_encode($draft),true))['questions'][0];
    compositionCheck(!$item['verified'] && !$item['answerVerified'] && empty($item['approved']) &&
        !isset($item['answerSeal']) && !isset($item['answerCheck']) && !empty($item['sourceWarning']),
        'A checked essay must not release this question');
    compositionCheck($item['points']===$q['points'] && $item['sourcePage']===$q['sourcePage'] &&
        $item['title']===$q['title'] && $item['referenceKey']===$q['referenceKey'] &&
        str_contains($item['sourceWarning'],'Retain this note.'),'Lost source, points, reference or prior warning');
    try {
        stemStudioCompileQuestion($item,true);
        throw new RuntimeException('Missing review gate');
    } catch (InvalidArgumentException $e) {
        compositionCheck(str_contains($e->getMessage(),$q['points']===0?'positive':'approve'),'Wrong rejection');
    }
    return $item;
}

function compositionScore(array $q,array $expected): void {
    global $DBH;
    $item=compositionRecover($q);
    $n=count($expected);
    compositionCheck($item['type']==='table' && !isset($item['sourceCheck']) &&
        $item['prompt']===implode("\n",array_slice(preg_split('/\R/u',$q['prompt']),0,2)),'Lost context or stale source check');
    $cells=stemStudioTableAnswerCells($item);
    compositionCheck(count($cells)===$n+1 && $item['table']['rows'][$n+1][0]==='Show all work!' &&
        stemStudioTableCellKind($cells[$n])['kind']==='prose','Missing work field');
    $post=[];
    foreach (array_values($expected) as $i=>$answer) {
        $label=array_keys($expected)[$i];
        $kind=stemStudioTableCellKind($cells[$i]);
        compositionCheck($item['table']['rows'][$i+1]===[$label,['answer'=>$answer]] &&
            $kind['kind']===($i===0?'formula':'number'),'Incorrect blank or response type for '.$label);
        $post['qn'.(1000+$i)]=$kind['value']??$answer;
    }
    $approved=['approved'=>true]+$item;
    $compiled=stemStudioCompileQuestion($approved,true);
    $render=stemStudioRender($DBH,$compiled,7,true,false);
    compositionCheck(!$render['errors'] && $compiled['points']===$q['points'] && count($render['weights'])===$n+1 &&
        stemStudioWrittenParts($render)===[$n] && stemStudioCheckScoring($DBH,$approved,$compiled)===$n,
        'Native full, blank, or written scoring failed');
    $html=$render['html'];
    foreach (array_keys($expected) as $label) compositionCheck(str_contains($html,$label),'Lost printed label');
    compositionCheck(str_contains($html,'g/mol') && str_contains($html,'Show all work!') &&
        !str_contains($html,$cells[0]['answer']) && !str_contains($html,'Using atomic masses') &&
        !str_contains($html,'element mass') && !str_contains($html,explode(' ',$cells[1]['answer'])[0]),
        'Missing units, work instruction or leaked reference');
    $indices=array_fill(0,$n,true);
    $old=$_POST;
    foreach (array_keys($post) as $i=>$field) {
        $_POST=[$field=>$i===0?strtolower($cells[0]['answer']):'999999']+$post;
        $score=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0,$indices);
        foreach ($indices as $j=>$included) compositionCheck(empty($score['errors']) &&
            (float)($score['raw'][$j]??-1)===($i===$j?0.0:1.0),'One wrong blank affected another');
    }
    $_POST=$old;
}

$instructions='Calculate the percent composition of all elements in these compounds. Show all work!';
$item=['type'=>'essay','worksheetImport'=>true,'points'=>7,'title'=>'Practice salts','sourcePage'=>3,
    'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64)],'sourceWarning'=>'Retain this note.',
    'prompt'=>$instructions."\ncalcium chloride\nFormula ___  Mass of Ca ___   %Ca ___\nMolar mass ___  Mass of Cl ___   %Cl ___",
    'referenceKey'=>"Formula: CaCl2\nUsing atomic masses Ca = 40.08 and Cl = 35.45 g/mol:\n".
        "Masses per mole: Ca = 40.08 g; Cl = 2(35.45) = 70.90 g.\nMolar mass = 40.08 + 70.90 = 110.98 g/mol.\n".
        "% element = (element mass ÷ molar mass) × 100:\n%Ca = (40.08 ÷ 110.98) × 100 = 36.11%\n%Cl = (70.90 ÷ 110.98) × 100 = 63.89%"];
compositionScore($item,['Formula'=>'CaCl2','Mass of Ca'=>'40.08 g','%Ca'=>'36.11%',
    'Molar mass'=>'110.98 g/mol','Mass of Cl'=>'70.90 g','%Cl'=>'63.89%']);
$poly=['points'=>1,'prompt'=>$instructions."\r\nmagnesium hydroxide\r\nFormula ___  Mass of Mg ___   %Mg ___\r\n".
    "Molar mass ___  Mass of O ___   %O ___\r\nMass of H ___  %H ___",
    'referenceKey'=>"Formula: Mg(OH)2\nUsing atomic masses Mg = 24.31, O = 16.00, H = 1.008 g/mol:\n".
        "Masses per mole: Mg = 24.31 g; O = 2(16.00) = 32.00 g; H = 2(1.008) = 2.016 g.\n".
        "Molar mass = 24.31 + 32.00 + 2.016 = 58.326 g/mol.\n% element = (element mass ÷ molar mass) × 100:\n".
        "%Mg = (24.31 ÷ 58.326) × 100 = 41.68%\n%O = (32.00 ÷ 58.326) × 100 = 54.86%\n%H = (2.016 ÷ 58.326) × 100 = 3.46%"]+$item;
compositionScore($poly,['Formula'=>'Mg(OH)2','Mass of Mg'=>'24.31 g','%Mg'=>'41.68%',
    'Molar mass'=>'58.326 g/mol','Mass of O'=>'32.00 g','%O'=>'54.86%','Mass of H'=>'2.016 g','%H'=>'3.46%']);

foreach (['prompt'=>['calcium chloride'=>'calcium carbonate','%Ca ___'=>'%Cl ___','%Cl ___'=>'%Ca ___',
    'Mass of Cl'=>'Mass of Ca','Show all work!'=>'Show all work! Give a reason.','Formula ___'=>'Formula ___ ___'],
    'referenceKey'=>['CaCl2'=>'CaCl','Ca = 40.08 and'=>'Ca = 42.08 and','2(35.45)'=>'3(35.45)',
        '70.90 g.'=>'70.99 g.','40.08 + 70.90'=>'40.08 + 70.99','110.98 g/mol.'=>'110.97 g/mol.',
        '110.98 g/mol'=>'110.98 kg/mol','Ca = 40.08 g;'=>'Ca = 40.08 kg;','%Cl ='=>'%Ca =',
        '70.90 ÷'=>'70.09 ÷','36.11%'=>'36.12%','63.89%'=>'63.89','element mass ÷'=>'element mass ×']
    ] as $field=>$edits) foreach ($edits as $find=>$replacement) {
    $bad=$item;
    $bad[$field]=str_replace($find,$replacement,$bad[$field]);
    $held=compositionRecover($bad);
    compositionCheck($held['type']==='essay' && !isset($held['table']) && $held['prompt']===$bad['prompt'],
        'Unsafe recovery for '.$find);
}
foreach ([['rubric'=>'Keep this rubric'],['correct'=>'A'],['points'=>0],['referenceKey'=>'']] as $patch) {
    $held=compositionRecover($patch+$item);
    compositionCheck($held['type']==='essay' && !isset($held['table']),'Do not rewrite custom or incomplete work');
}
foreach ([['worksheetImport'=>false],['approved'=>true],['prompt'=>'Explain percent composition in your own words.']] as $patch) {
    $before=$untouched=$patch+$item;
    stemStudioRecoverComposition($untouched);
    compositionCheck($before===$untouched,'Unrelated or teacher-approved work changed');
}
echo "$checks composition recovery, grading, privacy and safety checks passed\n";
