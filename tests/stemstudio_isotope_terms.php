<?php
// Synthetic isotope lists, real worksheet normalization, approval and native grading.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','chemistry');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function isotopeTermCheck(bool $ok,string $what): void {
    global $checks;
    if (!$ok) throw new RuntimeException($what);
    ++$checks;
}
function isotopeTermField(string $prompt,string $key): array {
    return ['type'=>'string','prompt'=>$prompt,'points'=>1,'blankanswer'=>$key,'blankalt1'=>'','blankalt2'=>''];
}
$q=['type'=>'multipart','points'=>3,'title'=>'Reading nuclear symbols','worksheetImport'=>true,
    'approved'=>false,'verified'=>false,'answerVerified'=>false,
    'sourceWarning'=>'Check the printed numbers.','sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64)],
    'prompt'=>"Complete the following:\nHere are three isotopes of an element: ¹⁶₈O ¹⁷₈O ¹⁸₈O",
    'responseLayout'=>['owner'=>0,'figureBox'=>[],'fields'=>array_fill(0,3,['kind'=>'label','box'=>[]])],
    'parts'=>[isotopeTermField('a. The element is: ___','oxygen'),
        isotopeTermField('b. The number 8 refers to the ___','atomic number'),
        isotopeTermField('c. The numbers 16, 17, and 18 refer to the ___','mass numbers')]];
$draft=['title'=>'Atoms','questions'=>[$q]];
$changed=stemStudioFreshIsotopeTerms($draft);
$result=$changed['questions'][0];
isotopeTermCheck(array_column($result['parts'],'blankalt1')===['O','number of protons','numbers of nucleons'] &&
    array_column($result['parts'],'blankalt2')===['','','numbers of protons plus neutrons'],'Missing or misplaced aliases');
isotopeTermCheck(!isset($result['sourceCheck']) && !$result['verified'] && !$result['answerVerified'] &&
    !$result['approved'] && str_contains($result['sourceWarning'],$q['sourceWarning']) &&
    str_contains($result['sourceWarning'],'Alternate isotope answers'),'Reused a stale check or lost the warning');
isotopeTermCheck(stemStudioFreshIsotopeTerms($changed)===$changed,'Repeated pass changed a key');
$stored=stemStudioNormalizeDraft($changed);
$held=false;
try { stemStudioCompileQuestion($stored['questions'][0],true); }
catch (InvalidArgumentException $e) { $held=str_contains($e->getMessage(),'approve'); }
isotopeTermCheck($held && !$stored['questions'][0]['verified'],'Bypassed teacher approval');
$compiled=stemStudioCompileQuestion(['approved'=>true]+$stored['questions'][0],true);
$student=stemStudioRender($DBH,$compiled,7,true,false);
isotopeTermCheck(empty($student['errors']) && !preg_match('/nucleons|protons|mass numbers|oxygen/i',$student['html']),
    'Private terms visible to students');
foreach ([
    [1,['oxygen','atomic number','mass numbers']],
    [1,['O','number of protons','numbers of nucleons']],
    [1,['Oxygen','atomic number','numbers of protons plus neutrons']],
    [0,['N','number of neutrons','atomic masses']],
    [0,['O2','number of electrons','numbers of neutrons']],
    [0,['mass numbers','O','number of protons']],
    [0,['','','']]
] as [$score,$values]) {
    $_POST=array_combine(['qn1000','qn1001','qn1002'],$values);
    $graded=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
    $_POST=[];
    isotopeTermCheck(empty($graded['errors']) && array_map('floatval',$graded['raw'])===array_fill(0,3,(float)$score),
        'Unexpected native score for '.implode(', ',$values));
}
$teacher=$stored;
$teacher['questions'][0]['parts'][0]['blankalt1']='';
$again=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($teacher));
isotopeTermCheck($again['questions'][0]['parts']===$teacher['questions'][0]['parts'],'Reopening rewrote teacher choices');

$other=$q;
$other['prompt']='Consider two isotopes of the same element: ^{10}_{5}B and ^{11}_{5}B.';
$other['parts']=[isotopeTermField('The numbers 10 and 11 represent the ___','numbers of nucleons'),
    isotopeTermField('Identify the element: ___','B'),isotopeTermField('The number 5 represents ___','number of protons')];
$other['parts'][]=['type'=>'essay','points'=>1,'prompt'=>'How many protons and neutrons are in the second isotope? ___',
    'referenceKey'=>'5 protons and 6 neutrons'];
$other['responseLayout']['fields'][]=['kind'=>'written','box'=>[]];
$other['points']=4;
$reordered=stemStudioFreshIsotopeTerms(['questions'=>[$other]])['questions'][0];
isotopeTermCheck(array_column($reordered['parts'],'blankalt1')===['mass numbers','Boron','atomic number'] &&
    $reordered['parts'][3]===$other['parts'][3] && $reordered['responseLayout']===$other['responseLayout'],
    'Position-dependent aliases or changes to an unrelated counting field');

$split=$q;
foreach (['protons'=>'8','neutrons'=>'9'] as $label=>$key) {
    $split['parts'][]=['type'=>'essay','points'=>1,'referenceKey'=>$key,
        'prompt'=>"d. How many protons and neutrons are in the second isotope? ___ ($label)"];
    $split['responseLayout']['fields'][]=['kind'=>'value','box'=>[]];
}
$split['points']=5;
$kept=stemStudioFreshIsotopeTerms(['questions'=>[$split]])['questions'][0];
isotopeTermCheck(array_slice($kept['parts'],0,3)===$result['parts'] &&
    array_slice($kept['parts'],3)===array_slice($split['parts'],3) &&
    $kept['responseLayout']===$split['responseLayout'],'Changed separate particle fields or their keys');

$metal=$q;
$metal['prompt']='Isotopes of an element: ⁵⁸₂₇Co, ⁵⁹₂₇Co, ⁶⁰₂₇Co';
$metal['parts']=[isotopeTermField('The element is ___','cobalt'),
    isotopeTermField('The number 27 represents the ___','atomic number'),
    isotopeTermField('The numbers 58, 59, 60 represent the ___','mass numbers')];
isotopeTermCheck(array_keys(stemStudioIsotopeTermAlternates($metal))===[1,2],'A formula could match a two-letter symbol');

foreach (['published'=>true,'sourceLinks'=>[]] as $field=>$value) {
    $prior=[$field=>$value]+$draft;
    isotopeTermCheck(stemStudioFreshIsotopeTerms($prior)===$prior,'Rewrote '.$field);
}
foreach (['approved','verified','answerVerified','answerSeal','answerCheck','sourceDetached','variants','qid','wordBank','directions'] as $field)
    isotopeTermCheck(!stemStudioIsotopeTermAlternates([$field=>true]+$q),'Changed '.$field);
foreach (['Name the element: ___','The element symbol is ___','The element is ___ (name only)',
    'The element is ___ ___.','Use only the words in the bank. The element is ___'] as $prompt) {
    $bad=$q;
    $bad['parts'][0]['prompt']=$prompt;
    isotopeTermCheck(!stemStudioIsotopeTermAlternates($bad),'Explicit form or extra blank');
}
foreach (['blankanswer'=>'nitrogen','blankalt1'=>'Existing','blankalt2'=>'Chosen','casesensitive'=>'1','type'=>'essay'] as $key=>$value) {
    $bad=$q;
    $bad['parts'][0][$key]=$value;
    isotopeTermCheck(!stemStudioIsotopeTermAlternates($bad),'Replaced '.$key);
}
foreach (['¹⁶₈O ¹⁷₈O ¹⁸₈O. Use exact wording.','¹⁶₈O ¹⁷₇O ¹⁸₈O','¹⁶₈O ¹⁷₈O ¹⁸₉F','¹⁶₈O ¹⁷₈O ¹⁸₈O⁻',
    '¹⁶₈O ¹⁷₈O ¹⁷₈O','¹⁶₈O ¹⁷₈O','¹⁶O ¹⁷O ¹⁸O','¹⁶₈O ¹⁷₈O ¹⁹₈O'] as $list) {
    $bad=$q;
    $bad['prompt']='Here are three isotopes of an element: '.$list;
    isotopeTermCheck(!stemStudioIsotopeTermAlternates($bad),'Accepted inconsistent list '.$list);
}
foreach (['number','mass','layout','source','pending','hash','duplicate'] as $case) {
    $bad=$q;
    switch ($case) {
        case 'number': $bad['parts'][1]['prompt']='The number 9 represents the ___'; break;
        case 'mass': $bad['parts'][2]['blankanswer']='atomic masses'; break;
        case 'layout': $bad['responseLayout']['fields'][1]['kind']='written'; break;
        case 'source': unset($bad['sourceCheck']); break;
        case 'pending': $bad['sourceCheck']['panelReview']='shared'; break;
        case 'hash': $bad['sourceCheck']['pageHash']=''; break;
        case 'duplicate': $bad['parts'][0]=$bad['parts'][1]; break;
    }
    isotopeTermCheck(!stemStudioIsotopeTermAlternates($bad),'Ignored '.$case);
}
$ambiguous=$q;
$ambiguous['prompt']='Isotopes of an element: ¹₁H, ²₁H, ³₁H';
$ambiguous['parts']=[isotopeTermField('The element is ___','hydrogen'),
    isotopeTermField('The number 1 represents ___','atomic number'),
    isotopeTermField('The numbers 1, 2 and 3 represent the ___','mass numbers')];
isotopeTermCheck(!stemStudioIsotopeTermAlternates($ambiguous),'Ambiguous shared number');
echo "$checks isotope term checks passed\n";
