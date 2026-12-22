<?php
// Actual native and teacher trial scores. No configured model service or DB.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','units');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function fractionAssert(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}
function fractionScores(array $item,array $cases): void {
    global $DBH;
    $draft=stemStudioNormalizeDraft(['questions'=>[$item]]);
    $item=$draft['questions'][0];
    $compiled=stemStudioCompileQuestion($item,true);
    $check=stemStudioCheckDraft($DBH,$draft,true)[0];
    fractionAssert(($check['scoredParts']??0)===count($item['parts']??[$item]),$check['error']??'Missing grade');
    foreach ($cases as [$input,$expected]) {
        $answers=[];
        foreach ((array)$input as $i=>$text) $answers['qn'.(isset($item['parts'])?1000+$i:0)]=$text;
        $expected=array_map('floatval',(array)$expected);
        $_POST=$answers;
        $result=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
        $_POST=[];
        fractionAssert(empty($result['errors']) && array_map('floatval',$result['raw'])===$expected,
            'Unexpected student score for '.json_encode([$item['prompt'],$input,$result['raw']]));
        $trial=stemStudioTrial($DBH,$item,$answers,true);
        fractionAssert(array_map('floatval',array_column($trial['parts'],'credit'))===$expected,
            'Unexpected teacher trial for '.json_encode($input));
    }
}
function fractionSource(string $prompt): array {
    return stemStudioInventoryQuestion(['label'=>'5','directions'=>'','prompt'=>$prompt,'parts'=>[],
        'kind'=>'none','box'=>[],'owner'=>0,'settings'=>'','responses'=>[['kind'=>'value','box'=>[]]]],1,'Lab',null);
}
foreach ([
    ['Write each as a fraction. 35%','7/20',[
        ['7/20',1],['35/100',1],['(7)/(20)',1],['(14/40)',1],['7 / 20',1],
        ['0.35',0],['.35',0],['0.35/1',0],['35%',0],['7/(2*10)',0],['1/4+1/10',0],
        ['350000000001/1000000000000',0],['7/21',0],['7/0',0],['7/',0],['',0]]],
    ['Write each as a fraction. −35%','-7/20',[
        ['-7/20',1],['−35/100',1],['-(7/20)',1],['7/(-20)',1],['(-7)/(20)',1],['-0.35',0],['7/20',0]]],
    ['Write 0% as a fraction.','0/1',[['0/1',1],['0/100',1],['0',0],['0.00',0],['0/0',0]]],
    ['Convert 100% to a fraction.','1/1',[['1/1',1],['100/100',1],['1',0],['1.0',0],['0/1',0]]],
    ['Write each as a fraction. -100%','-1/1',[['-1/1',1],['100/−100',1],['-1',0],['1/1',0]]],
    ['Write each as a fraction. 125%','5/4',[['5/4',1],['125/100',1],['1.25',0],['4/5',0]]],
] as [$prompt,$key,$cases]) {
    $draft=['questions'=>[fractionSource($prompt)]];
    stemStudioCompleteKeys($draft);
    $item=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($draft))['questions'][0];
    fractionAssert($item['prompt']===$prompt && ($item['expression']??'')===$key &&
        !empty($item['verified']) && empty($item['approved']),'Missing exact source key for '.$prompt);
    fractionScores($item,$cases);
}
// Keep individual format rules on the intended part. Ordinary arithmetic
// and unrelated teachers' expression fields still accept equivalent decimals.
$expr=['type'=>'numfunc','variables'=>'x','points'=>1];
$part=['prompt'=>'Write each as a fraction. 35%','expression'=>'7/20']+$expr;
$ordinary=['prompt'=>'1/4 + 1/2','expression'=>'3/4']+$expr;
$import=['worksheetImport'=>true,'approved'=>true];
fractionScores($ordinary+['worksheetImport'=>true],[['0.75',1],['3/4',1],['0.751',0]]);
fractionScores($part,[['0.35',1],['7/20',1]]);
$legacy=stemStudioConvertKind($part['prompt'],['Short'=>['sample'=>'35/100']],1)+$import;
fractionAssert($legacy['expression']==='35/100' && $legacy['referenceKey']==='35/100','Original key spelling changed');
fractionScores($legacy,[['35/100',1],['7/20',1],['0.35',0]]);
fractionScores($part+$import+['tolerance'=>'0.01'],[['0.35',1],['0.349',1],['0.30',0]]);
fractionScores(['type'=>'multipart','points'=>2,'prompt'=>'Write each as a fraction.','parts'=>[
    ['prompt'=>'a) 35%','expression'=>'7/20']+$expr,['prompt'=>'b) −20%','expression'=>'-1/5']+$expr]]+$import,[
    [['35/100','−1/5'],[1,1]],[['7/20','-0.2'],[1,0]],[['0.35','-20/100'],[0,1]]]);
$ordered=stemStudioConvertKind('Give the heterozygous genotype, dominant allele first ___',
    ['Blank'=>['accept'=>[['Pp']]]],1);
$open=stemStudioConvertKind('Write a heterozygous genotype ___',['Blank'=>['accept'=>[['Tt']]]],1);
fractionScores(['type'=>'multipart','points'=>4,'prompt'=>'Complete each part.','parts'=>[
    $part,$ordered,$open,$ordinary]]+$import,[
    [['0.35','pP','TT','0.75'],[0,0,0,1]],[['35/100','Pp','tT','3/4'],[1,1,1,1]]]);

foreach (['Write 35% as a fraction in lowest terms.','Express 35% as a simplified fraction.','Write 35% in fraction form.'] as $prompt) {
    $q=fractionSource($prompt);
    stemStudioApplySingleResponse($q,'number','0.35');
    $held=stemStudioRecoverWorksheetFields(['questions'=>[$q]])['questions'][0];
    fractionAssert($held['type']==='essay' && ($held['referenceKey']??null)==='0.35' &&
        empty($held['verified']) && str_contains($held['sourceWarning']??'','fraction') &&
        stemStudioCheckableFields($held)===null,'An ungradeable form became a bare number');
    $old=['prompt'=>$prompt]+$part+['worksheetImport'=>true];
    stemStudioRecordCheck($old,'blind');
    fractionAssert(stemStudioVerification($old)===null,'A legacy check bypassed the requested form');
}
$conflict=stemStudioConvertKind('Write 35% as a simplified fraction ___',
    ['Blank'=>['accept'=>[['7/20','35/100']]]],1)+$import;
fractionAssert($conflict['type']==='essay' && $conflict['referenceKey']==="7/20\n35/100" &&
    !empty($conflict['sourceWarning']),'An incompatible alternative was erased or kept for automatic scoring');
$trial=stemStudioTrial($DBH,$conflict,['qn0'=>'35/100'],true);
fractionAssert($trial['parts'][0]['credit']===null,'A conflicting alternative earned automatic credit');
echo "$checks fraction format, native grading and teacher trial checks passed\n";
