<?php
// The former whole-answer checker could succeed without comparing the
// native answers. Exercise historical seals with local synthetic keys.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function sealCheck(bool $ok,string $why): void {
    global $checks;
    ++$checks;
    if (!$ok) throw new RuntimeException($why);
}
function sealHistorical(array $q,string $method): array {
    $q+=['worksheetImport'=>true,'sourcePage'=>1,'title'=>'1','verified'=>true,'answerVerified'=>true,
        'verification'=>'Verified','answerCheck'=>$method];
    $q['answerSeal']=stemStudioAnswerSeal($q);
    return $q;
}
function sealPair(string $a,string $b,string $type,string $reference,bool $swapped=false,string $slot=''): array {
    $key=['number'=>'number','string'=>'blankanswer','essay'=>'referenceKey'][$type];
    if ($type==='string' && $slot==='') $slot=' ___';
    return ['type'=>'multipart','points'=>2,'prompt'=>'Use the measurements.','referenceKey'=>$reference,
        'parts'=>[
            ['type'=>$type,'points'=>1,'prompt'=>"$a Length AB$slot",$key=>$swapped?'12':'5'],
            ['type'=>$type,'points'=>1,'prompt'=>"$b Length CD$slot",$key=>$swapped?'5':'12'],
        ]];
}
function sealCheckItem(array $q,bool $accept,string $method='blind'): void {
    global $DBH;
    $old=sealHistorical($q,$method);
    $why=$method.' '.($q['referenceKey']??$q['prompt']);
    $job=['state'=>'ready','fingerprint'=>'synthetic','draft'=>['title'=>'Review','questions'=>[$old]]];
    $restored=stemStudioLatestImport($job,null)['conversion']['draft']['questions'][0];
    $saved=stemStudioNormalizeDraft(['questions'=>[$restored]])['questions'][0];
    foreach ([$old,$restored,$saved] as $i=>$item) {
        $assigned=false;
        try { stemStudioCompileQuestion($item,true); $assigned=true; }
        catch (InvalidArgumentException $e) { sealCheck(str_contains($e->getMessage(),'approve'),'Unexpected compiler failure: '.$e->getMessage()); }
        sealCheck($assigned===$accept && (stemStudioVerification($item)!==null)===$accept,
            "Wrong native assignment gate at stage $i: ".$why);
        if ($i) sealCheck($item['verified']===$accept && $item['answerVerified']===$accept,'Cached flag mismatch: '.$why);
        if (isset($old['parts'])) sealCheck($item['parts']===$old['parts'],'Changed a saved key: '.$why);
    }
    if ($accept && ($q['parts'][0]['type']??'')==='number') {
        $score=stemStudioTrial($DBH,$saved,['qn1000'=>'5','qn1001'=>'12'],true);
        sealCheck(array_column($score['parts'],'credit')===[1.0,1.0],'Correctly labelled measurement did not receive both points');
    }
    $teacher=['approved'=>true]+$old;
    sealCheck(stemStudioRecoverWorksheetFields(['questions'=>[$teacher]])['questions'][0]===$teacher &&
        stemStudioCompileQuestion($teacher,true)['points']===$q['points'],'An explicit teacher review was blocked or changed: '.$why);
}

foreach (['blind','reconciled','calculation'] as $method) {
    foreach ([['(i)','(ii)'],['(II)','(I)'],['a.','c.'],['2.','1.'],['(a)','(c)'],['a.','b.']] as [$a,$b]) {
        foreach (['number','string','essay'] as $type) {
            sealCheckItem(sealPair($a,$b,$type,"$b 12\n$a 5"),true,$method);
            sealCheckItem(sealPair($a,$b,$type,"$a 5\n$b 12",true),false,$method);
        }
        sealCheckItem(sealPair($a,$b,'number',"$b 12.0 cm; $a 5 cm",false,' = ___ cm'),true,$method);
        sealCheckItem(sealPair($a,$b,'number',"$b 12.0 cm; $a 5 cm",true,' = ___ cm'),false,$method);
    }
    foreach ([
        ['a.','a.',"a. 5\na. 12"],['a.','b.',"a. 5\na. 12"],['a.','b.',"a. 5\nc. 12"],
        ['(i)','(ii)',"(i) 5"],['a.','b.',"a. 5\nb. 12\nc. 13"],['a.','b.',"a. 5\nb. ?"],
    ] as [$a,$b,$ref]) sealCheckItem(sealPair($a,$b,'number',$ref),false,$method);
    foreach (['number','string'] as $type) {
        $field=['type'=>$type,'points'=>1,($type==='number'?'number':'blankanswer')=>'5'];
        sealCheckItem($field+['prompt'=>'Include units in every answer. Height = ___ cm'],false,$method);
        sealCheckItem($field+['prompt'=>'Enter only a number. Height = ___ cm'],$type==='number',$method);
    }
}
$measurement=['type'=>'number','number'=>'5','points'=>1];
foreach (['Use two significant figures.','Give the answer to two decimal places.',
    'Write the response in scientific notation.','Explain your reasoning.','Round to the nearest tenth.'] as $direction) {
    sealCheckItem($measurement+['prompt'=>$direction.' Length AB = ___ cm'],false);
    $group=sealPair('(i)','(ii)','number',"(i) 5\n(ii) 12");
    $group['prompt']=$direction;
    sealCheckItem($group,false);
}
sealCheckItem($measurement+['prompt'=>'How many significant figures are in 1.2345?'],true);
sealCheckItem($measurement+['prompt'=>'Use two significant figures. Length AB = ___ cm','sigfigs'=>'2'],true);
sealCheckItem($measurement+['prompt'=>'Give the result in cm. Length AB = ___ cm'],true);
$valid=sealPair('a.','b.','essay','a. Gold b. 79');
$valid['parts'][0]['referenceKey']='Gold';
$valid['parts'][1]['referenceKey']='79';
sealCheckItem($valid,true);
$valid['referenceKey']="a. Growth was absent.\nb. Escherichia coli.";
$valid['parts'][0]['referenceKey']='No. There was no growth here.';
$valid['parts'][1]['referenceKey']='E. coli grew on the plate.';
sealCheckItem($valid,true);
$valid['referenceKey']="(ii) 12\n(i) 5";
$valid['parts'][0]=['type'=>'essay','prompt'=>'(i) Length AB','points'=>1,'referenceKey'=>'(ii) 12'];
$valid['parts'][1]=['type'=>'essay','prompt'=>'(ii) Length CD','points'=>1,'referenceKey'=>'(i) 5'];
sealCheckItem($valid,false);
echo "$checks historical label and measurement assignment checks passed\n";
