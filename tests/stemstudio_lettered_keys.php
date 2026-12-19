<?php
// Ordered multipart imports through the Studio compiler, real renderer and scorer.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('l',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
function letterCheck(bool $ok,string $msg): void {
    if (!$ok) throw new RuntimeException($msg);
}
function letterQuestion(string $prompt,array $entries,array $answers): array {
    $q=['type'=>'multipart','worksheetImport'=>true,'points'=>1,'sourcePage'=>2,
        'sourceLabel'=>'Chemistry','sourceWarning'=>null,'prompt'=>$prompt,
        'referenceKey'=>implode("\n",$answers),'parts'=>[]];
    $weight=round(1/count($entries),2);
    foreach ($entries as $i=>$entry) $q['parts'][]=['type'=>'essay','prompt'=>$entry,
        'points'=>$i ? $weight : round(1-$weight*(count($entries)-1),2)];
    return $q;
}
function letterFinish(array $input,bool $sealed=true): array {
    if ($sealed) stemStudioRecordCheck($input,'blind');
    $draft=stemStudioFinishTables(['questions'=>[$input]]);
    $q=$draft['questions'][0];
    letterCheck($draft===stemStudioFinishTables($draft),'Import must be idempotent');
    foreach (['sourcePage','sourceLabel','sourceCheck','prompt','points','diagram','referenceKey'] as $key)
        letterCheck(($input[$key]??null)===($q[$key]??null),"Lost $key");
    letterCheck(array_column($input['parts'],'points')===array_column($q['parts'],'points'),'Weights changed');
    letterCheck(!$q['verified'] && !$q['answerVerified'] && !isset($q['answerSeal']) && !isset($q['answerCheck']) &&
        !empty($q['sourceWarning']),'Scoring changes require teacher review');
    try { stemStudioCompileQuestion($q,true); throw new RuntimeException('Assigned without approval'); }
    catch (InvalidArgumentException $e) { letterCheck(str_contains($e->getMessage(),'approve'),'Wrong review gate'); }
    return $q;
}
function letterScore(array $q,array $values,array $expected): void {
    global $DBH;
    $q['approved']=true;
    $compiled=stemStudioCompileQuestion($q,true);
    letterCheck(stemStudioCheckScoring($DBH,$q,$compiled)===count($values),'Expected one graded box per key');
    $_POST=[];
    foreach ($values as $i=>$v) $_POST['qn'.(1000+$i)]=$v;
    $result=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
    $_POST=[];
    letterCheck(empty($result['errors']) && array_map('floatval',$result['raw'])===$expected,
        'Incorrect scores '.json_encode([$values,$result['raw']]));
}
$intro="Directions: Answer the questions with the proper information using your notes, book, and the\nperiodic table.\n\n";
$symbols=letterQuestion($intro.'What is the symbol for the following elements?',
    ['a. Magnesium','b. Calcium','c. Oxygen','d. Sodium'],['a. Mg','b. Ca','c. O','d. Na']);
$symbols['diagram']=['id'=>'cell-diagram','source'=>'cell-diagram','alt'=>'Reference diagram','params'=>[]];
$matched=letterFinish($symbols);
letterCheck(array_column($matched['parts'],'blankanswer')===['Mg','Ca','O','Na'],'Missing exact symbols');
letterScore($matched,['mg','Ca','o','NA'],[0.,1.,0.,0.]);
$student=stemStudioRender($DBH,stemStudioCompileQuestion(['approved'=>true]+$matched,true),7,true,false);
letterCheck(empty($student['errors']) && substr_count($student['html'],'<input')===4 &&
    str_contains($student['html'],'cell-diagram.png') && !str_contains(json_encode($student),'a. Mg') &&
    !str_contains($student['html'],'Mg'),'Student view lost the image or revealed a key');
$names=letterFinish(letterQuestion($intro.'What are the names of the following elements?',
    ['a. C','b. He','c. Ne','d. N'],['a. Carbon','b. Helium','c. Neon','d. Nitrogen']));
letterScore($names,['carbon','HELIUM','Xenon','N'],[1.,1.,0.,0.]);
$periods=letterFinish(letterQuestion($intro.'What period are the following elements in?',
    ['a. He','b. Li','c. Cl','d. Ca'],['a. 1','b. 2','c. 3','d. 4']));
letterScore($periods,['1.0','2','0','4.001'],[1.,1.,0.,0.]);
$eight=letterQuestion($intro.'What period are the following elements in?',
    ['a. He','b. Li','c. Cl','d. Ca','e. Mg','f. Na','g. Kr','h. Xe'],
    ['a. 1','b. 2','c. 3','d. 4','e. 3','f. 3','g. 4','h. 5']);
letterScore(letterFinish($eight),['1','2','3','4','3','3','4','6'],[1.,1.,1.,1.,1.,1.,1.,0.]);
$nine=$eight;
$nine['parts'][]=['type'=>'essay','prompt'=>'i. Rn','points'=>0.1];
$nine['referenceKey'].="\ni. 6";
stemStudioRecoverResponseKeys($nine);
letterCheck(array_column($nine['parts'],'type')===array_fill(0,9,'essay'),'Never truncate a nine-part key');
$optional=$eight;
$optional['prompt']='Answer any two of the following parts.';
$optional['referenceKey']=preg_replace('/(\d)$/m','$1 mol',$eight['referenceKey']);
stemStudioRecoverResponseKeys($optional);
letterCheck($optional['parts']===$eight['parts'],'Optional numeric recovery still stops at six parts');
$groups=letterFinish(letterQuestion($intro.'What group are the following elements?',
    ['a. Sulfur','b. Oxygen','c. Lithium','d. Argon'],['a. Group 16','b. Group 16','c. Group 1','d. Group 18']));
letterScore($groups,['16','group 16','Group 2','18'],[1.,1.,0.,1.]);
$formulas=letterFinish(letterQuestion('Give the chemical formula for each compound.',
    ['a. Water','b. Carbon dioxide'],['a. H₂O','b. CO2']));
letterScore($formulas,['H2O','CO₂'],[1.,1.]);
letterScore($formulas,['h2o','Co2'],[0.,0.]);
$worked=letterQuestion('Calculate the number of particles in each of the following masses:',
    ['a. 285 g of iron(III) phosphate, FePO₄','b. 18.015 g of H₂O','c. 58.44 g of NaCl'],
    ['Use N = (mass ÷ molar mass)(6.022 × 10²³ mol⁻¹).',
    'a. (285 g ÷ 150.82 g/mol)(6.022 × 10²³ mol⁻¹) = 1.14 × 10²⁴ formula units',
    'b. (18.015 g ÷ 18.015 g/mol)(6.022 × 10²³ mol⁻¹) = 6.022 × 10²³ molecules',
    'c. (58.44 g ÷ 58.44 g/mol)(6.022 × 10²³ mol⁻¹) = 6.022 × 10^23 formula units']);
$worked['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('f',64)];
$quantities=letterFinish($worked);
letterCheck(array_column($quantities['parts'],'number')===['1.14e24','6.022e23','6.022e23'] &&
    str_contains($quantities['parts'][0]['prompt'],'formula units'),'Lost units or magnitude');
letterScore($quantities,['1.14e24','6.022e23','0'],[1.,1.,0.]);
$fluorine=letterQuestion('Calculate the mass in each of the following quantities:',
    ['a. 8.39 × 10²³ molecules of fluorine, F₂','b. 6.022 × 10²³ molecules of H₂O','c. 1 mol of NaCl'],
    ['a. (8.39 × 10²³ ÷ 6.022 × 10²³ mol⁻¹)(32.00 g/mol) = 44.6 g F₂',
    'b. (6.022 × 10²³ ÷ 6.022 × 10²³ mol⁻¹)(18.015 g/mol) = 18.015 g H₂O',
    'c. (1 mol)(58.44 g/mol) = 58.44 g NaCl']);
foreach ([true,false] as $sealed) {
    $mixed=letterFinish($fluorine,$sealed);
    letterCheck(array_column($mixed['parts'],'type')===['essay','number','number'] &&
        str_contains($mixed['parts'][0]['referenceKey'],'32.00 g/mol') &&
        !isset($mixed['parts'][0]['number']) && str_contains($mixed['sourceWarning'],'(a)'),
        'Never use an oxygen mass for F₂');
    $mixed['approved']=true;
    $compiled=stemStudioCompileQuestion($mixed,true);
    letterCheck(stemStudioCheckScoring($DBH,$mixed,$compiled)===2 && !str_contains($compiled['text'],'44.6'),
        'The suspect key stays private while the other two answers are scored');
}
foreach (['b. Ca'=>'a. Ca','b. Ca'=>'d. Ca','b. Ca'=>'b. [blank]',"\nb. Ca"=>'',"\nd. Na"=>"\nd. Na\ne. C"] as $from=>$to) {
    $bad=$symbols;
    $bad['referenceKey']=str_replace($from,$to,$bad['referenceKey']);
    letterCheck(letterFinish($bad)['parts']===$symbols['parts'],'Do not shift a gapped, repeated or malformed key');
}
$written=$symbols;
$written['prompt'].=' Explain each answer.';
$manual=letterFinish($written);
letterCheck(array_column($manual['parts'],'referenceKey')===['Mg','Ca','O','Na'],'Written grading lost per-part references');
foreach ([['approved'=>true],['variants'=>'a,1']] as $overrides) {
    $q=$overrides+$symbols;
    stemStudioRecoverResponseKeys($q);
    letterCheck($q===$overrides+$symbols,'Do not rewrite teacher-approved or variant grading');
}
echo "Lettered multipart import, private answers, teacher confirmation and standalone grading passed\n";
