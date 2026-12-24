<?php
// Imported blanks use the real assignment compiler and student scorer.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$count=0;
function symbolCheck(bool $ok,string $reason): void {
    global $count;
    if (!$ok) throw new RuntimeException($reason);
    ++$count;
}
function symbolImport(string $stem,array $kind): array {
    $trace=['pages'=>[['page'=>1,'warnings'=>[],'questions'=>[compact('stem','kind')]]]];
    return stemStudioConvertTrace(__DIR__,$trace,'Test worksheet')['questions'][0];
}
function symbolScore(array $item,array $inputs,array $expected): void {
    global $DBH;
    $item['approved']=true;
    $saved=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields(
        json_decode(json_encode(['questions'=>[$item]]),true)));
    $check=stemStudioCheckDraft($DBH,$saved,true)[0];
    symbolCheck(($check['scoredParts']??null)===count($inputs),$check['error']??'Missing response');
    $compiled=stemStudioCompileQuestion($saved['questions'][0],true);
    $_POST=[];
    foreach ($inputs as $i=>$answer) $_POST['qn'.(count($inputs)>1?1000+$i:0)]=$answer;
    $score=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
    $_POST=[];
    symbolCheck(empty($score['errors']) && array_map('floatval',$score['raw'])===$expected,
        'Incorrect score for '.json_encode($inputs));
}
$blank=static fn(...$keys)=>['Blank'=>['accept'=>[$keys]]];
$cobalt=symbolImport('Use the periodic table to write the chemical symbol for cobalt: ___',$blank('Co'));
symbolScore($cobalt,['Co'],[1.0]);
symbolScore($cobalt,['CO'],[0.0]);
symbolScore($cobalt,['co'],[0.0]);
// A teacher can deliberately relax this question after import.
symbolScore(['casesensitive'=>'']+$cobalt,['CO'],[1.0]);
symbolScore(['blankalt1'=>'co']+$cobalt,['co'],[1.0]);
$gas=symbolImport('Write the formula for carbon monoxide: ___',$blank('CO','Co'));
symbolCheck(!empty($gas['sourceWarning']) && $gas['blankalt1']==='' && empty($gas['verified']),
    'Case-only alias should be flagged for review');
symbolScore($gas,['Co'],[0.0]);
symbolScore($gas,['CO'],[1.0]);
$water=symbolImport('Write the formula for water: ___',$blank('H2O','H₂O','h2o'));
symbolCheck(!empty($water['sourceWarning']) && $water['blankalt2']==='','Flag a lowercase alternate');
symbolScore($water,['H₂O'],[1.0]);
symbolScore($water,['h2o'],[0.0]);
symbolScore(['casesensitive'=>'']+$water,['h2o'],[1.0]);
$ion=symbolImport('Write the symbol of the sodium ion: ___',$blank('Na+','Na⁺','na^+'));
symbolCheck(!empty($ion['sourceWarning']) && $ion['blankalt2']==='','Flag a charge-format case conflict');
symbolScore($ion,['Na+'],[1.0]);
symbolScore($ion,['Na⁺'],[1.0]);
symbolScore($ion,['na+'],[0.0]);
symbolScore($ion,['na^+'],[0.0]);
symbolScore(['blankalt2'=>'na+']+$ion,['na+'],[1.0]);
$anion=symbolImport('Write the symbol for the chloride anion: ___',$blank('Cl−','cl−'));
symbolCheck(!empty($anion['sourceWarning']) && $anion['blankalt1']==='','Reject a lowercase Unicode-minus variant');
symbolScore($anion,['Cl−'],[1.0]);
symbolScore($anion,['cl−'],[0.0]);
$ions=symbolImport('Give the symbols for these ions.',['Multipart'=>['parts'=>[
    ['stem'=>'Magnesium ___','kind'=>$blank('Mg²⁺','Mg2+')],['stem'=>'Chloride ___','kind'=>$blank('Cl-')]
]]]);
symbolScore($ions,['Mg2+','Cl-'],[1.0,1.0]);
symbolScore($ions,['mg²⁺','cl-'],[0.0,0.0]);
$multi=symbolImport('Write the symbols for these elements.',['Multipart'=>['parts'=>[
    ['stem'=>'Cobalt ___','kind'=>$blank('Co')],['stem'=>'Nobelium ___','kind'=>$blank('No','NO')]
]]]);
symbolCheck(!empty($multi['sourceWarning']),'Part warning missing from parent');
symbolScore($multi,['CO','NO'],[0.0,0.0]);
symbolScore($multi,['Co','No'],[1.0,1.0]);
$lines=symbolImport("Give the symbols for these elements. Cobalt ___\nNobelium ___",
    ['Blank'=>['accept'=>[['Co'],['No']]]]);
symbolScore($lines,['CO','NO'],[0.0,0.0]);
symbolScore($lines,['Co','No'],[1.0,1.0]);
$mixed=symbolImport("Molecular formula of water ___\nName a plant organ ___",
    ['Blank'=>['accept'=>[['H₂O','H2O','h2o'],['Root']]]]);
symbolScore($mixed,['H2O','root'],[1.0,1.0]);
symbolScore($mixed,['h2o','ROOT'],[0.0,1.0]);
foreach ([
    ['Name the element with symbol Co: ___','Cobalt'],
    ['What is the symbol for the top leaf? ___','C'],
    ['Is this a chemical symbol? Yes or no: ___','No'],
    ['How many formula units? ___','N'],
    ['In the area formula, the constant is ___','PI'],
    ['Use the formula for water pressure. The variable for height is ___','H'],
    ['Use this formula to find the height of water. The base is ___','BH2'],
    ['Give the formula for the volume of the box: ___','BH2'],
    ['Give the symbol for this ion: ___','C'],
    ['Give the symbol for an ion ___','Xx+'],
    ['Write the chemical formula ___','XxYy']
] as [$prompt,$answer]) {
    $item=symbolImport($prompt,$blank($answer));
    symbolCheck(!isset($item['casesensitive']) && !isset($item['sourceWarning']),'Changed unrelated answer '.$answer);
}
$chart=symbolImport('Give the symbol for this ion on the chart: ___',$blank('C'));
symbolCheck(!isset($chart['casesensitive']) && stemStudioPageReferenceKind($chart)==='local' &&
    str_contains($chart['sourceWarning']??'','referenced figure'),'Missing chart changed the case rule or went unreported');
echo "$count imported symbol and formula checks passed\n";
