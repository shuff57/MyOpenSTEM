<?php
// Both Studio mass-review dialogs use the same student-facing convention.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require_once __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
$checks=0;
function massCheck(bool $ok,string $message): void {
    if (!$ok) throw new RuntimeException($message);
    ++$GLOBALS['checks'];
}
function massModes(array $item): array {
    return stemStudioTableModes(['questions'=>[$item]])[0]??[];
}
function massCredits(array $item,string $value,string $mass='12',string $neutrons='6'): array {
    global $DBH;
    $trial=stemStudioTrial($DBH,$item,['qn1000'=>$mass,'qn1001'=>$neutrons,'qn1002'=>$value],true);
    return array_column($trial['parts'],'credit');
}

$js=file_get_contents(__DIR__.'/../javascript/stemstudio-rounded-mass.js');
massCheck(preg_match("/export const instruction = '([^']+)';/u",$js,$match)===1,'Missing Studio convention');
$rule=$match[1];
$source=['type'=>'table','worksheetImport'=>true,'approved'=>true,'points'=>3,
    'prompt'=>'Use the periodic table to complete this chart.',
    'table'=>['rows'=>[['Symbol','Atomic number','Mass number','Neutrons','Atomic mass (u)'],
        ['C','6',['answer'=>'12'],['answer'=>'6'],['answer'=>'12.01']]]]];
$expected=['1.2'=>'exact','1.3'=>'exact','1.4'=>'rounded'];
massCheck(stemStudioMissingNeutronBasis($source['prompt'],$source['table']['rows']),'Missing convention went unnoticed');
// An imported atomic mass takes no allowance for another periodic table.
massCheck(massModes($source)===$expected && massCredits($source,'12.01')==[1,1,1] &&
    massCredits($source,'12.014')==[1,1,0],'Unexpected baseline grading');
foreach (['','Use this rule only for row 1 of this table. Count from 1 below the column headings. '] as $scope) {
    $item=$source;
    $item['prompt'].="\n".$scope.$rule;
    massCheck(massModes($item)===$expected,'Mass convention changed another column’s preview rule');
    massCheck(massCredits($item,'12.01')==[1,1,1] && massCredits($item,'12.014')==[1,1,0],
        'Mass convention changed decimal credit');
    massCheck(massCredits($item,'12.5','13','7')==[0,0,0],'Incorrect responses received credit');
    massCheck(!stemStudioMissingNeutronBasis($item['prompt'],$item['table']['rows']),'Lost neutron basis');
    $report=stemStudioCheckDraft($DBH,['questions'=>[$item]],true)[0];
    massCheck(($report['scoredParts']??0)===3 && str_contains($report['html'],$scope.$rule),'Student directions lost');

    $extra=$item;
    $extra['table']['rows'][0][4]='Reference density';
    $extra['table']['rows'][1][4]=['answer'=>'1.50','accept'=>['1.5']];
    // A reference density cannot be told exact or rounded: same credit, held.
    massCheck(massModes($extra)===array_replace($expected,['1.4'=>'unsure']) && massCredits($extra,'1.5')==[1,1,1],
        'Mass convention changed a decimal with an alternative into a written response');
    $extra['table']['rows'][1][4]=['answer'=>'1.50','grading'=>'number','tolerance'=>'0.25'];
    massCheck(!isset(massModes($extra)['1.4']) && massCredits($extra,'1.75')==[1,1,1] &&
        massCredits($extra,'1.751')==[1,1,0],'Teacher tolerance changed');

    $other=$item;
    $other['prompt']="Round all results.\n".$item['prompt'];
    $later=$item;
    $later['prompt'].="\nRound all results.";
    $header=$item;
    $header['table']['rows'][0][4]='Atomic mass (round to nearest hundredth)';
    $changed=$item;
    $changed['prompt']=str_replace('standard atomic weight','atomic mass',$item['prompt']);
    $unrelated=$item;
    $unrelated['table']['rows'][0][3]='Other quantity';
    foreach ([$other,$later,$header,$changed,$unrelated] as $control) {
        massCheck((massModes($control)['1.4']??'')==='exact' && massCredits($control,'12.014')==[1,1,0],
            'Ignored an independent rounding rule or unrelated chart');
    }
    $written=$item;
    $written['prompt'].="\nShow your work.";
    massCheck((massModes($written)['1.4']??'')==='review' && massCredits($written,'12.014')[2]===null,
        'Ignored printed work requirements');
}

// A proposal can predate format-aware scoring. It must never become a
// written response, an automatic grade or a key merely by reopening it.
$head='Element | Symbol | Atomic number | Mass number | Protons | Neutrons | Electrons';
$chem=['type'=>'essay','points'=>6,'worksheetImport'=>true,
    'prompt'=>"Use the periodic table to complete the chart.\n$head\nNeon | ___ | ___ | ___ | ___ | ___ | ___",
    'referenceKey'=>"$head\nNeon | Ne | 10 | ? | 10 | ? | 10"];
$legacy=stemStudioTableBlocks($chem)[0];
massCheck(isset($legacy['table']['roundedSource']) && !massModes($legacy),'Plain chart should offer estimates');
foreach (['Show your work.','Show your calculations.','Include units in every answer.','Use two sig figs.'] as $request) {
    $incoming=$chem;
    $incoming['prompt']=$request.' '.$chem['prompt'];
    $fresh=stemStudioTableBlocks($incoming)[0];
    massCheck(!isset($fresh['table']['roundedSource']) && $fresh['table']['rows'][1][3]===['answer'=>''] &&
        $fresh['table']['rows'][1][5]===['answer'=>''],'Incompatible estimates offered on import');
    $transfer=stemStudioTableTransfer($incoming);
    massCheck(!isset($transfer['blocks'][0]['table']['roundedSource']),'Transfer bypassed estimate check');
    $old=$legacy;
    $old['prompt']=$old['table']['roundedDirections']=$request.' '.$legacy['prompt'];
    $unchanged=$old;
    massCheck(massModes($old)===['1.3'=>'reviewEstimate','1.5'=>'reviewEstimate'],'Old proposals bypassed native rules');
    $summary=stemStudioImportSummary(['questions'=>[$old]]);
    massCheck($summary===['questions'=>1,'fields'=>6,'keyed'=>4,'missingTableKeys'=>2] && $old===$unchanged,
        'A proposed answer changed a draft or counted as a key or written response');
    $graded=$old;
    $graded['prompt'].="\n".$rule;
    foreach ([3,5] as $c) $graded['table']['rows'][1][$c]=['answer'=>'10'];
    $modes=massModes($graded);
    massCheck($modes['1.3']==='review' && $modes['1.5']==='review','Preview must reflect actual grading');
}
$work=$legacy;
$work['prompt']=$work['table']['roundedDirections']='Show your work. '.$work['prompt'];
$work['table']['rows'][0][]='Work';
$work['table']['rows'][1][]=['answer'=>'','grading'=>'written'];
$work['table']['roundedSource']=$work['table']['rows'];
massCheck(!massModes($work),'A separate written work cell already satisfies the directions');
$work['table']['rows'][1][7]=['answer'=>''];
$work['table']['roundedSource']=$work['table']['rows'];
massCheck(count(massModes($work))===2,'An unresolved work cell cannot satisfy the directions');
$work['prompt']=$work['table']['roundedDirections']=$legacy['prompt'];
massCheck(!massModes($work),'Unrelated blanks must not remove valid estimates');
echo "Mass convention and table precision: $checks checks passed.\n";
