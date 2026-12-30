<?php
// Real multipart renderer and scorer, with local element data and no model calls.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','chemistry');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/stemstudio_symbol_probe.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('i',32)];
$checks=0;
function isotopeCheck(bool $ok,string $what): void {
    global $checks;
    if (!$ok) throw new RuntimeException($what);
    ++$checks;
}
function isotopeItem(string $answer,string $header='Isotope',string $prompt='Complete the table.'): array {
    return ['type'=>'table','points'=>3,'prompt'=>$prompt,'table'=>['rows'=>[
        ['Row',$header],['A',['answer'=>$answer]]]]];
}
function isotopeScore(array $item,array $right,array $wrong): void {
    global $DBH;
    $q=stemStudioCompileQuestion($item,true);
    $key=$item['table']['rows'][1][1]['answer'];
    isotopeCheck($q['points']===$item['points'] && str_contains($q['control'],'$anstypes = "string"') &&
        !str_contains($q['control'],'$stemmeaning'),'Closed string required for '.$key);
    $render=stemStudioRender($DBH,$q,7,true,false);
    isotopeCheck(empty($render['errors']) && !isset($render['jsparams']['ans']) &&
        !str_contains($render['html'],$key),'Private key exposed: '.$key);
    isotopeCheck(stemStudioCheckScoring($DBH,$item,$q)===1,'Full and blank check failed for '.$key);
    foreach ([1=>array_unique(array_merge([$key],$right)),0=>array_merge([''],$wrong)] as $expected=>$inputs) {
        foreach ($inputs as $input) {
            $_POST=['qn1000'=>$input];
            $score=stemStudioStandalone($DBH,$q,7,true)->scoreQuestion(0);
            $_POST=[];
            isotopeCheck(empty($score['errors']) && $score['raw'][0]==$expected,
                "Key $key, response $input, expected $expected, got ".json_encode($score));
        }
    }
}
foreach ($GLOBALS['chem_periodic_table'] as $z=>[$symbol,$name]) {
    $entry=stemStudioLetteredElement($symbol);
    isotopeCheck($entry['number']===$z && $entry['name']===$name && stemStudioLetteredElement($name)===$entry,
        'Element lookup at '.$z);
}
$chlorine=['Cl-36','36Cl','³⁶Cl','^36Cl','Chlorine-36','chlorine-36'];
$wrong=['36','Cl','36cl','cl-36','CL-36','³⁶cl','Cl-37','36Ca','³⁶₁₆Cl','^36_18Cl',
    'Cl36-','Cl^36-','Cl³⁶⁻','Cl₃₆','³⁶Cl⁻','^36Cl^-','36Cl-','36Cl2','3 6Cl','3 6 Cl','36 C l',
    '^3^6Cl','^3^6_1₇Cl','³6Cl','³⁶₁7Cl','^3⁶Cl'];
foreach ($chlorine as $answer) {
    isotopeScore(isotopeItem($answer),array_merge($chlorine,['³⁶₁₇Cl','^36_17Cl','^{36}_{17}Cl']),$wrong);
}
isotopeScore(isotopeItem('²³⁷U'),['U-237','^237U','237U','uranium-237','²³⁷₉₂U'],
    ['U','237','U-238','²³⁷₉₃U','237u','237Np','²³⁷u','U237-']);
isotopeScore(isotopeItem('²³⁷₉₂U','Isotope symbol'),['^237_92U','U-237','237U','^237U','²³⁷U'],
    ['^237_93U','U-238','237','uranium-237','237U+']);
isotopeScore(isotopeItem('²³⁷₉₂U','Nuclear notation'),['^237_92U','^{237}_{92}U','_92^237U'],
    ['U-237','237U','²³⁷₉₃U','^237_93U','^237_92u','23792U','U-237^-']);
isotopeScore(isotopeItem('³⁶₁₇Cl⁻','Isotope','Include the atomic number.'),['^36_17Cl-','^36_17Cl^-','^{36}_{17}Cl^{-}'],
    ['³⁶₁₇Cl','³⁶₁₇Cl⁺','^36_17Cl^2-','36Cl-','^36_16Cl-','^36_17cl-']);
isotopeScore(isotopeItem('³⁶₁₇Cl⁻','Nuclear symbol'),['^36_17Cl^1-','[^36_17Cl]^-','{}^{36}_{17}Cl^{-}'],
    ['36_17Cl-','^3^6_1₇Cl⁻','^36_17Cl^1+','[^36_18Cl]^-']);
foreach (['Include the atomic number.'=>'isotopenuclear','Write the mass as a superscript.'=>'isotopesuper'] as $directions=>$format) {
    $question=stemStudioCompileQuestion(isotopeItem('³⁶₁₇Cl','Isotope',$directions),true);
    $params=stemStudioRender($DBH,$question,7,true,false)['jsparams'][1000];
    isotopeCheck($params['calcformat']===$format && str_contains($params['longtip'],'^') &&
        str_contains($params['longtip'],'_')===($format==='isotopenuclear') && !str_contains($params['longtip'],'Cl'),
        'Keyboard instructions must match the requested notation without revealing the key');
}
isotopeScore(isotopeItem('⁴⁰Ca²⁺'),['40Ca^2+','^40Ca^{2+}','^40_20Ca^2+','40Ca2+'],
    ['Ca','40Ca','40Ca+','40Ca^2-','^40_21Ca^2+','Ca²⁺','Ca-402+']);
isotopeScore(isotopeItem('⁴⁰₂₀Ca²⁺'),['40 Ca 2+','40 Ca2+','40Ca 2+','40 Ca ^2+','40  Ca  2+','40 20 Ca 2+'],
    ['4 0 Ca 2+','40 C a 2+','40 Ca 2 +','40 Ca 2-','40 Ca','40 ca 2+','40 Ca 3+','^40_21Ca 2+',
     '40 21 Ca 2+','40 2 0 Ca 2+','40 20 C a 2+','40 20 Ca 2-','20 40 Ca 2+','4020 Ca 2+']);
isotopeScore(isotopeItem('³⁶₁₇Cl⁻'),['36 Cl -','36 Cl 1-','36 Cl ^1-','36 17 Cl -','36 17 Cl 1-'],
    ['36 Cl +','36 cl -','3 6 Cl -','36 18 Cl 1-','36 17 Cl 1+','36 17 Cl']);
foreach (['F⁻'=>['F^1-','F¹⁻','F1-'],'Na⁺'=>['Na^1+','Na¹⁺','Na1+']] as $key=>$right) {
    [$valid,$invalid]=stemSymbolExamples($key,'Ion Symbol','Complete the table.');
    isotopeCheck(in_array($right[0],$valid,true),'Probe must exercise explicit monovalent charge');
    isotopeScore(isotopeItem($key,'Ion Symbol'),array_merge($right,$valid),$invalid);
}
$fromName=isotopeItem('³⁶₁₇Cl','Nuclear Symbol');
$fromName['table']['rows'][0][0]='Hyphen notation';
$fromName['table']['rows'][1][0]='Chlorine-36';
[$valid,$invalid]=stemSymbolExamples('³⁶₁₇Cl','Nuclear Symbol',$fromName['prompt'],...$fromName['table']['rows']);
isotopeCheck(in_array('36Cl',$valid,true) && in_array('36 17 Cl',$valid,true) && in_array('36 18 Cl',$invalid,true) &&
    in_array('Cl-36',$invalid,true),'Independent name-to-symbol controls');
isotopeScore($fromName,array_merge($valid,['36 Cl','³⁶Cl','^36Cl']),array_merge($invalid,['Chlorine-36','³⁶₁₆Cl','36Cl-']));
foreach (['Show the atomic number.','Use subscripts.','Use full notation.','Use complete notation.','Use A and Z.',
    'Write the nuclear symbol.'] as $instruction) {
    $strict=['prompt'=>$instruction]+$fromName;
    [$valid,$invalid]=stemSymbolExamples('³⁶₁₇Cl','Nuclear Symbol',$instruction,...$strict['table']['rows']);
    isotopeCheck(in_array('36Cl',$invalid,true),'Full notation must reject a missing atomic number');
    isotopeScore($strict,$valid,array_merge($invalid,['36 Cl','³⁶Cl','^36Cl','³⁶₁₆Cl']));
}
isotopeScore(isotopeItem('³⁶₁₇Cl','Nuclear Symbol'),['^36_17Cl'],['36Cl','36 Cl','Cl-36']);
foreach (['Show the atomic number.','Include both atomic number and mass number.','Use a subscript.',
    'Show Z.','Use full notation.','Atomic number required.'] as $instruction) {
    isotopeScore(isotopeItem('³⁶₁₇Cl','Isotope symbol',$instruction),['^36_17Cl'],['36Cl','36 Cl','36 17 Cl','³⁶Cl','Cl-36']);
}
$fromName['table']['rows'][1][0]='Chlorine-37';
isotopeCheck(stemStudioIsotopeNeedsReview($fromName),'Conflicting printed isotope names require review');
isotopeScore(isotopeItem('⁸⁶₄₀Zr²⁺','Isotope symbol'),['86Zr2+','^86Zr^2+','^86_40Zr2+','Zr-86^2+'],
    ['86Zr','Zr-86','86Zr+','86Zr2-','86Zr3+','87Zr2+','^86_39Zr2+','Zr-862+','86zr2+']);
isotopeScore(isotopeItem('chlorine-36','Isotope name'),['Chlorine-36'],['Cl-36','36Cl','³⁶Cl']);
isotopeScore(isotopeItem('Cl-36','Isotope symbol'),['36Cl','³⁶Cl'],['chlorine-36','CL-36']);
isotopeScore(isotopeItem('Cl-36','Isotope','Use hyphen notation.'),['chlorine-36'],['36Cl','³⁶Cl']);
isotopeScore(isotopeItem('³⁶Cl','Isotope','Write the mass as a superscript.'),['^36Cl'],['36Cl','Cl-36']);
foreach (['³⁶₁₆Cl','³⁶₁₈Cl','cl-36','⁴Cl','36','Cl36-','Xx-36','36Cl or 37Cl','Cl-36 / Cl-37',
    '³6Cl','³⁶₁7Cl','¹₁H²⁺'] as $bad) {
    $item=isotopeItem($bad)+['worksheetImport'=>true];
    stemStudioRecordCheck($item,'blind');
    isotopeCheck(!$item['verified'] && !stemStudioPrepareResponseTable($item) && str_contains($item['sourceWarning'],'isotope'),
        'Unsafe key carried approval: '.$bad);
}
foreach ([['Isotope name','Cl-36'],['Isotope symbol','chlorine-36'],['Nuclear notation','²³⁷U'],
    ['Nuclear notation','36_17Cl']] as [$header,$answer]) {
    isotopeCheck(stemStudioIsotopeNeedsReview(isotopeItem($answer,$header)),'Conflicting format: '.$header);
}
$item=isotopeItem('Cl-36')+['worksheetImport'=>true];
stemStudioRecordCheck($item,'blind');
isotopeCheck($item['verified'],'A complete signed table must stay checked');
$item['table']['rows'][1][1]['accept']=['Cl-37'];
stemStudioRecordCheck($item,'blind');
isotopeCheck(!$item['verified'],'Conflicting model alternative must stay held');
$item['verified']=$item['answerVerified']=true;
$stale=stemStudioRecoverWorksheetFields(['questions'=>[$item]]);
isotopeCheck(!$stale['questions'][0]['verified'] && !$stale['questions'][0]['answerVerified'] &&
    !empty($stale['questions'][0]['sourceWarning']) && stemStudioRecoverWorksheetFields($stale)===$stale,
    'A stale approval must clear on reopening an unsafe table');
foreach ([['36 C','Temperature','number'],['36Cl','Measurement','number'],['Mg2+','Ion','formula'],
    ['SO₄²⁻','Formula','formula'],['1-','Charge','charge'],['36','Mass number','number'],
    ['Cl','Symbol','formula'],['Chlorine','Element','text'],['35.96','Isotopic mass','number'],
    ['2+','Isotope charge','charge']] as [$answer,$header,$kind]) {
    isotopeCheck(stemStudioTableCellKind(compact('answer','header'))['kind']===$kind,'Unrelated '.$header);
}
$chart=['type'=>'table','points'=>4,'prompt'=>'Fill the missing symbol.','table'=>['rows'=>[
    ['Atomic #','Symbol','Mass #','Charge'],
    ['26',['answer'=>'⁵⁶₂₆Fe³⁺','accept'=>['[⁵⁶Fe]³⁺','[⁵⁶₂₆Fe]³⁺','^{56}Fe^{3+}']],'56','+3']]]];
isotopeScore($chart,['56Fe3+','[⁵⁶Fe]³⁺','[⁵⁶₂₆Fe]³⁺','^{56}Fe^{3+}'],
    ['56Fe2+','56FE3+','56Fe3-','^56_27Fe3+','56Fe']);
$ions=$chart+['worksheetImport'=>true];
$ions['table']['rows']=[
    ['Atomic #','Symbol','Mass #','Charge','# of Protons','Electrons','Neutrons','Isotope Name','Element','Atomic mass'],
    ['1) 26',['answer'=>'⁵⁶₂₆Fe³⁺'],'56','+3',['answer'=>'26'],'23','30',['answer'=>'Iron-56'],'Fe','55.845'],
    ['17','³⁶₁₇Cl⁻','36','1−','17',['answer'=>'18'],'19','Chlorine-36','Chlorine','35.45'],
];
stemStudioRecordCheck($ions,'blind');
isotopeCheck($ions['verified'] && stemStudioPrepareResponseTable($ions),'Consistent mixed ion rows must verify');
foreach (['1) 27',['answer'=>'⁵⁶₂₆Fe'],'54','3-',['answer'=>'27'],'26','31',['answer'=>'Iron-57'],'Co'] as $c=>$value) {
    $conflict=$ions;
    $conflict['table']['rows'][1][$c]=$value;
    stemStudioRecordCheck($conflict,'blind');
    isotopeCheck(!$conflict['verified'] && !stemStudioPrepareResponseTable($conflict) && !empty($conflict['sourceWarning']),
        'A contradictory '.$ions['table']['rows'][0][$c].' must hold the table');
}
$conflict=$ions;
$conflict['table']['rows'][2][5]=['answer'=>'16','options'=>['16','18']];
isotopeCheck(stemStudioIsotopeNeedsReview($conflict),'A wrong dropdown answer must conflict with the printed negative ion');
isotopeCheck(stemStudioIsotopeRowConflict(['Isotope Name','Electrons','Charge'],['Iron-56',['answer'=>'26'],'3+']) &&
    !stemStudioIsotopeRowConflict(['Isotope Name','Electrons','Charge'],['Iron-56',['answer'=>'23'],'3+']),
    'An isotope name can use a separate charge to check the electron count');
isotopeCheck(stemStudioIsotopeRowConflict(['Isotope Symbol','Mass #'],['³⁶₁₆Cl',['answer'=>'36']]),
    'A misprinted atomic number needs review even when the mass matches');
$chargeCell=$chart;
$chargeCell['table']['rows'][1]=['26','⁵⁶₂₆Fe³⁺','56',['answer'=>'+3','accept'=>['3+','³⁺']]];
isotopeCheck(!stemStudioIsotopeNeedsReview($chargeCell),'Equivalent ion charges should verify');
$chargeCell['table']['rows'][1][3]['accept'][]='3-';
isotopeCheck(stemStudioIsotopeNeedsReview($chargeCell),'The opposite charge cannot be an accepted alias');
try {
    stemStudioCompileQuestion($chargeCell,true);
    isotopeCheck(false,'A conflicting alternate charge must not score');
} catch (InvalidArgumentException $e) {
    isotopeCheck(str_contains($e->getMessage(),'charge'),'Expected an actionable charge warning');
}
isotopeScore(isotopeItem('[⁵⁶₂₆Fe]³⁺'),['56Fe3+'],['56Fe2+','[⁵⁶₂₅Fe]³⁺']);
isotopeScore(isotopeItem('⁵⁶₂₆Fe⁰'),['56Fe','Fe-56'],['56Fe+','56Fe0+']);
isotopeScore(isotopeItem('⁵⁶₂₆Fe','Isotope symbol','Write it with the atomic number.'),
    ['^56_26Fe'],['56Fe','Fe-56','^56_25Fe']);
$chart['table']['rows'][1]=['26',['answer'=>'⁵⁶₂₆Fe','accept'=>['⁵⁶₂₆Fe⁰']],'56','0'];
isotopeScore($chart,['56Fe','⁵⁶₂₆Fe⁰'],['56Fe2+','56FE','56Fe3-','^56_27Fe']);
foreach (['²⁴₁₂Mg'=>false,'²⁴₁₁Mg'=>true,'Mg'=>true] as $given=>$missing) {
    isotopeCheck(stemStudioMissingNeutronBasis('Complete the table.',[['Element','Neutrons'],[$given,['answer'=>'12']]])===$missing,
        'Neutron count basis for '.$given);
}

// A printed prefix plus a blank suffix is one more answer per row. Keep
// the existing total and require review of the new distribution of credit.
$item=['type'=>'table','points'=>10,'worksheetImport'=>true,'prompt'=>'Complete the element names and isotope symbols.',
    'table'=>['rows'=>[
        ['Element Name','Neutrons','Protons','Electrons','Mass Number','Atomic Number','Isotope Symbol'],
        ['Magnesium-___','12',['answer'=>'12'],['answer'=>'12'],['answer'=>'24'],['answer'=>'12'],['answer'=>'²⁴₁₂Mg']],
        ['Potassium-___','20',['answer'=>'19'],['answer'=>'19'],['answer'=>'39'],['answer'=>'19'],['answer'=>'³⁹₁₉K']],
    ]]];
stemStudioRecordCheck($item,'blind');
isotopeCheck(!$item['verified'],'A signed table with unfinished names must stay held');
$draft=stemStudioRecoverWorksheetFields(['questions'=>[$item]]);
$fixed=$draft['questions'][0];
isotopeCheck(count(stemStudioTableAnswerCells($fixed))===12 && $fixed['points']===$item['points'] &&
    $fixed['table']['rows'][1][0]===['label'=>'Magnesium-','answer'=>'24'] &&
    $fixed['table']['rows'][2][0]===['label'=>'Potassium-','answer'=>'39'],'Missing mass suffixes');
isotopeCheck(!$fixed['verified'] && !isset($fixed['answerSeal']) && !isset($fixed['answerCheck']) &&
    !isset($fixed['sourceCheck']) && !empty($fixed['sourceWarning']),'Changed table requires a fresh check');
isotopeCheck(stemStudioRecoverWorksheetFields($draft)===$draft,'Added blanks must not repeat on reload');
$approved=['approved'=>true]+$fixed;
$q=stemStudioCompileQuestion($approved,true);
$render=stemStudioRender($DBH,$q,7,true,false);
isotopeCheck(empty($render['errors']) && str_contains($render['html'],'Magnesium-') &&
    str_contains($render['html'],'Potassium-') && !str_contains($render['html'],'²⁴₁₂Mg') &&
    stemStudioCheckScoring($DBH,$approved,$q)===12,'Native grade and render after approval');
foreach (['21', '19'] as $neutrons) {
    $changed=$item;
    $changed['table']['rows'][2][1]=$neutrons;
    $unsafe=stemStudioRecoverWorksheetFields(['questions'=>[$changed]])['questions'][0];
    isotopeCheck($unsafe['table']===$changed['table'] && !empty($unsafe['sourceWarning']) && !$unsafe['verified'],
        'Conflicting givens must hold every row');
}
$edited=['approved'=>true]+$item;
isotopeCheck(!stemStudioRecoverIsotopeNames($edited) && $edited['table']===$item['table'],'Preserve teacher edits');
echo "$checks isotope grading, review, privacy and element checks passed\n";
