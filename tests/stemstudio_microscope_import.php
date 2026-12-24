<?php
// Synthetic page, scripted provider replies and disposable assessment/qimages.
// The inventory, key writer mapping and trial scorer use the production path.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';

$CFG['GEN']=['filesigsecret'=>[random_bytes(32)],'stem_worksheet_cheaper_key_file'=>'unused',
    'stem_worksheet_sonnet'=>true,'stem_ai_url'=>'http://127.0.0.1:1'];
$answers=['Fine adjustment knob','Ocular lens','Objective lenses','Eyepiece tube','Microscope slide',
    'Coarse adjustment knob','Iris diaphragm','Condenser','Power switch','Illuminator'];
$expected=['fine focus knob','eyepiece','objectives','ocular tube','slide','coarse focus knob',
    '','','on/off switch','light source'];
$checks=0;
function scopeCheck(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new LogicException($why);
    ++$checks;
}
function stemStudioText($text,int $limit,bool $required=false): string {
    scopeCheck(is_string($text) && mb_strlen($text)<=$limit && (!$required || trim($text)!==''),'Invalid text');
    return trim($text);
}
function stemStudioModelReady($task='draft'): bool {return true;}
function stemStudioModelSettings(): array {
    return ['document'=>array_fill_keys(['draft','hint'],['provider'=>'cheaper','model'=>'synthetic'])];
}
function stemStudioModel($instructions,$input,$role,$schema,$images): array {
    global $answers;
    $op=array_key_first($input);
    $credit=['total'=>'','parts'=>[]];
    $parts=$fields=$responses=[];
    foreach ($answers as $i=>$answer) {
        $top=90+$i*80;
        $parts[]='Label '.(10-$i).': [blank]';
        $responses[]=['kind'=>'label','box'=>[60,$top,200,$top+45]];
        $fields[]=['field'=>$i+1,'type'=>'label','answer'=>$answer];
    }
    if ($op==='page') return ['results'=>[['index'=>0,'label'=>'2','kind'=>'schematic','settings'=>'',
        'parts'=>$parts,'owner'=>0,'responses'=>$responses,'directions'=>'',
        'prompt'=>'Identify the parts of a compound microscope.','box'=>[10,10,990,990],'credit'=>$credit]]];
    if ($op==='cards') return ['results'=>[['index'=>0,'supported'=>true,'matches'=>true,'clean'=>true,
        'responseCount'=>count($answers),'credit'=>$credit,'evidence'=>'Each numbered arrow has one answer box.']]];
    if ($op==='questions') return ['keys'=>[['index'=>0,'type'=>'multipart','answer'=>'','fields'=>array_reverse($fields)]]];
    throw new LogicException('No extra request can establish a name: '.$op);
}

$img=imagecreatetruecolor(1000,1000);
imagefill($img,0,0,0xffffff);
foreach ($answers as $i=>$_) {
    $y=90+$i*80;
    imagestring($img,4,30,$y,(string)(10-$i),0);
    imagerectangle($img,60,$y,200,$y+45,0);
    imageline($img,200,$y+22,880,$y+22,0);
}
ob_start();
imagepng($img);
$png=ob_get_clean();
$before=null;
$draft=stemStudioConvertDocument(['type'=>'image','bytes'=>$png,
    'checkpoint'=>static function($stage,$copy) use (&$before) {
        if ($stage==='verification') $before=$copy;
    }],'Science');
$q=$draft['questions'][0];
scopeCheck(count($draft['questions'])===1 && count($q['parts'])===10,'Missing or duplicated locations');
scopeCheck(array_column($q['parts'],'blankanswer')===$answers,'Changed primary or moved a response');
scopeCheck(array_column($q['parts'],'blankalt1')===$expected,'Wrong alternate');
scopeCheck(!isset($q['answerCheck']) && !isset($q['answerSeal']) && !isset($q['sourceCheck']) &&
    !$q['verified'] && !$q['answerVerified'] && str_contains($q['sourceWarning'],'Alternate microscope names'),
    'The teacher must review every recovered alternate');
$untouched=$before['questions'][0];
scopeCheck(!array_filter(array_column($untouched['parts'],'blankalt1')),'Checkpoint key changed in place');
scopeCheck(stemStudioFreshMicroscopeTerms($draft)===$draft,'Repeated pass altered answers');
scopeCheck(stemStudioFreshMicroscopeTerms(['questions'=>[$untouched,$untouched]])['questions']===[$untouched,$untouched],
    'A repeated figure may have different labels');
$stored=stemStudioNormalizeDraft($draft);
scopeCheck(!$stored['questions'][0]['verified'] && !$stored['questions'][0]['answerVerified'],'Saved as verified');
$held=false;
try { stemStudioCompileQuestion($stored['questions'][0],true); }
catch (InvalidArgumentException $e) { $held=str_contains($e->getMessage(),'approve'); }
scopeCheck($held,'Alternate bypassed teacher review');
$compiled=stemStudioCompileQuestion(['approved'=>true]+$stored['questions'][0],true);
$html=stemStudioRender($DBH,$compiled,7,true,false)['html'];
foreach (array_filter($expected) as $alias) scopeCheck(!str_contains(strtolower($html),$alias),'Private answer visible');
$other=array_map(static fn($alias,$name)=>$alias?:$name,$expected,$answers);
foreach ([$answers,$other] as $values) {
    for ($shift=0;$shift<count($values);$shift++) {
        $input=array_merge(array_slice($values,$shift),array_slice($values,0,$shift));
        $_POST=array_combine(array_map(static fn($i)=>'qn'.(1000+$i),array_keys($input)),$input);
        $scored=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
        scopeCheck(empty($scored['errors']) && array_map('floatval',$scored['raw'])===
            array_fill(0,count($input),$shift?0.0:1.0),'Native alternate or wrong-position credit');
    }
}
$_POST=[];
$teacher=$stored;
$teacher['questions'][0]['parts'][0]['blankalt1']='';
$teacher['questions'][0]['parts'][1]['blankalt1']='Teacher name';
$again=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($teacher))['questions'][0];
scopeCheck($again['parts']===$teacher['questions'][0]['parts'],'Reopening overwrote a teacher edit');

foreach ([
    'prompt'=>'Use the word bank to label the parts of a microscope.',
    'caption'=>'Label the parts of the drawing.',
    'exact'=>'Microscope parts. Use the exact spellings provided.',
    'comparison'=>'Compare the parts of a microscope and a telescope.'
] as $name=>$prompt) {
    $bad=$untouched;
    $bad['title']='Microscope parts';
    $bad['prompt']=$prompt;
    scopeCheck(!stemStudioMicroscopeLabelAlternates($bad),$name);
}
foreach (['verified','answerVerified','approved','answerCheck','answerSeal','qid','bestOf'] as $field) {
    $bad=$untouched;
    $bad[$field]=true;
    scopeCheck(!stemStudioMicroscopeLabelAlternates($bad),'Rewrote '.$field);
}
foreach (['blankalt1'=>'Saved','blankalt2'=>'Other','casesensitive'=>'1','type'=>'essay',
          'prompt'=>'Label 9: ___','pin'=>['x'=>20,'y'=>30],
          'referenceKey'=>'Manual','blankanswer'=>'?'] as $field=>$value) {
    $bad=$untouched;
    $bad['parts'][0][$field]=$value;
    scopeCheck(!stemStudioMicroscopeLabelAlternates($bad),'Replaced '.$field);
}
foreach (['','10x objective lens','unknown','words or alternatives'] as $word) {
    $bad=$untouched;
    $bad['parts'][9]['blankanswer']=$word;
    scopeCheck(!stemStudioMicroscopeLabelAlternates($bad),'Unclear or missing answer');
}
foreach (['objective','high power objective lens','ocular lenses','ocular','slide holder','fine focus knob'] as $other) {
    $bad=$untouched;
    $bad['parts'][9]['blankanswer']=$other;
    scopeCheck(count(stemStudioMicroscopeLabelAlternates($bad))===6,'Ignored a conflicting position: '.$other);
}
foreach (['owner','key','overlap','moved','wordbank'] as $case) {
    $bad=$untouched;
    switch ($case) {
        case 'owner': $bad['responseLayout']['owner']=1; break;
        case 'key': $bad['responseLayout']['fields'][1]['kind']='written'; break;
        case 'overlap': $bad['responseLayout']['fields'][2]=$bad['responseLayout']['fields'][1]; break;
        case 'moved': $bad['responseLayout']['cropId']='other'; break;
        case 'wordbank': $bad['diagram']['labels']='ocular lens, slide'; break;
    }
    scopeCheck(!stemStudioMicroscopeLabelAlternates($bad),$case);
}
echo "$checks fresh microscope naming and grading checks passed\n";
