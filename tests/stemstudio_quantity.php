<?php
// The standalone learner engine must load the macro itself, as on the server.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudiorubrics.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;
function quantityCheck(bool $ok,string $reason): void {
    global $checks;
    if (!$ok) throw new RuntimeException($reason);
    $checks++;
}
function quantityScore(array $compiled,array $answers,array $expected): void {
    global $DBH;
    $_POST=[];
    foreach ($answers as $i=>$s) $_POST['qn'.(1000+$i)]=$s;
    $result=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
    $_POST=[];
    quantityCheck(empty($result['errors']) && array_map('floatval',$result['raw'])===array_map('floatval',$expected),
        json_encode([$answers,$expected,$result['raw'],$result['errors']??[]]));
}
$q=['type'=>'multipart','worksheetImport'=>true,'points'=>2,
    'prompt'=>'Calculate the number of particles in each of the following masses:',
    'parts'=>[['type'=>'essay','points'=>1,'prompt'=>'a. 285 g of iron(III) phosphate, FePO₄'],
        ['type'=>'essay','points'=>1,'prompt'=>'b. 18.015 g of H₂O']],
    'referenceKey'=>"a. (285 g ÷ 150.82 g/mol)(6.022 × 10²³ mol⁻¹) = 1.14 × 10²⁴ formula units\nb. 6.022 × 10²³ molecules"];
stemStudioRecoverResponseKeys($q);
quantityCheck(array_column($q['parts'],'scientificInput')===[true,true],'Recovered keys lost notation policy');
$q['approved']=true;
$q=stemStudioNormalizeDraft(json_decode(json_encode(['questions'=>[$q]]),true))['questions'][0];
$compiled=stemStudioCompileQuestion($q,true);
quantityCheck(!function_exists('stemstudioquantityscore'),'Macro unexpectedly preloaded');
$view=stemStudioRender($DBH,$compiled,7,true,false);
quantityCheck(empty($view['errors']) && function_exists('stemstudioquantityscore') &&
    substr_count($view['html'],'2.4 × 10^-3')===2 && str_contains($view['html'],'in formula units.') &&
    str_contains($view['html'],'in molecules.') && !preg_match('/stemstudioquantity|1\.14|6\.022|150\.82/i',json_encode($view)),
    'Student view lost the unit or printed notation, or disclosed the key');
quantityCheck($view['jsparams'][1000]['qtype']==='number' && $view['jsparams'][1001]['qtype']==='number' &&
    stemStudioCheckScoring($DBH,$q,$compiled)===2,'Recovered boxes are still numeric');
foreach (['1.14e24','1.14E+24','1.14 × 10^24','1.14 * 10^24','1.14 x 10^24','1.14×10²⁴',
    '1140000000000000000000000','1,140,000,000,000,000,000,000,000'] as $answer)
    quantityScore($compiled,[$answer,'6.022 × 10^23'],[1,1]);
// No tolerance was stated, so half a printed place is not accepted.
foreach (['','0','1.136 × 10^24','1.145E24','1.134 × 10^24','1.146E24','1.1450000000000001E24','-1.14E24','1.14 × 10^−24','1.14 × 10^23','1.14 × 10^25',
    '1.14E24 kg','1.14 × 10^24 g','1.14 × 10^24 + 0','1.14E24/1','1.14 * 100^12','1.14e24*1',
    '1.14 × 10^24^1','1.14 × 10^^24','1.14 × 10^','1.14E999','1.14E-999','1.14e24e0','1.14 10^24'] as $answer)
    quantityScore($compiled,[$answer,'6.022E23'],[0,1]);
$wide=$q;
$wide['parts'][0]['tolerance']='5e21';
quantityScore(stemStudioCompileQuestion($wide,true),['1.136 × 10^24','6.022e23'],[1,1]);
$legacy=$q;
foreach ($legacy['parts'] as $i=>$part) unset($legacy['parts'][$i]['scientificInput']);
quantityScore(stemStudioCompileQuestion($legacy,true),['1.14 × 10^24','6.022e23'],[1,1]);
$signed=$q;
$signed['parts'][0]['number']='-1.13e-5';
$signed['parts'][0]['tolerance']='0';
$signed['parts'][1]=['type'=>'number','prompt'=>'Ordinary count','number'=>'2','points'=>1,'tolerance'=>'0'];
$mixed=stemStudioCompileQuestion($signed,true);
quantityScore($mixed,['−1.13 × 10^−5','2'],[1,1]);
quantityScore($mixed,['-1.13×10⁻⁵','2 × 10^0'],[1,0]);
quantityScore($mixed,['-0.0000113','2.1'],[1,0]);
quantityScore($mixed,['-1.1300000000000000001e-5','2'],[0,1]);
$exact=$signed;
$exact['parts'][0]['number']='3e0';
$exact['parts'][1]['number']='0';
foreach ([false,true] as $optional) {
    $compiledExact=stemStudioCompileQuestion(($optional?['bestOf'=>1]:[])+$exact,true);
    foreach ([
        ['3 × 10^0','1e-13',1,0], ['3.0000000000005','1e-13',0,0],
        ['3.00000000000000000001e0','0.0',0,1], ['3e-1','1e-999',0,0],
        ['3 × 10⁰','0',1,1], ['3.000000000000000001 × 10⁰','',0,0],
        ['3e0 m','0 × 10^2',0,0], ['','',0,0]
    ] as [$a,$b,$c,$d]) quantityScore($compiledExact,[$a,$b],$optional?[max($c,$d)]:[$c,$d]);
}
foreach (['1.13 × 10^-5','-1.13 × 10^5','-1.13001 × 10^-5','-1.13 × 10^-6'] as $answer)
    quantityScore($mixed,[$answer,'2'],[0,1]);
foreach ([['sigfigs'=>'3'],['units'=>'mol'],['prompt'=>'Report in scientific notation.'],
    ['prompt'=>'Use two decimal places.'],['prompt'=>'Report to three significant figures.']] as $change) {
    $custom=$signed;
    $custom['parts'][0]=$change+$custom['parts'][0];
    quantityCheck(!str_contains(stemStudioCompileQuestion($custom,true)['control'],'stemstudioquantityscore'),
        'Teacher format was overridden');
}
$ordinary=$signed;
unset($ordinary['worksheetImport']);
quantityCheck(!str_contains(stemStudioCompileQuestion($ordinary,true)['control'],'stemstudioquantity'),
    'Ordinary Studio question affected');
$pool=stemStudioCompileQuestion(['bestOf'=>1]+$q,true);
quantityScore($pool,['1.14 × 10^24',''],[1]);
quantityScore($pool,['1.14 × 10^24','6.022 × 10^23'],[1]);
quantityScore($pool,['1.14 × 10^-24','6.022E23 g'],[0]);
$variant=['qtype'=>'conditional','control'=>$pool['control'],'qcontrol'=>'','answer'=>''];
quantityCheck(stemStudioIsNumericBestOf($variant),'Native numeric choice should not require a written rubric');
foreach (['loadlibrary("stemstudioquantity")','stemstudioquantityscore','getstuans($stuanswers,$thisq,1)'] as $invalid) {
    $bad=$variant;
    $bad['control']=str_replace($invalid,'other',$variant['control']);
    quantityCheck(!stemStudioIsNumericBestOf($bad),'Do not exempt a modified control from rubric review');
}
echo "$checks scientific quantity rendering, notation and grading checks passed\n";
