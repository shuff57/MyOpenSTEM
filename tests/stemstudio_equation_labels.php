<?php
// Offline regression cases for abstract word and formula rows in diagrams.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('t',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;
function equationCheck(bool $ok,string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    ++$checks;
}

function equationFixture(bool $reverse): array {
    $header='Sample Equation';
    $nodes=['base'=>[390,170],'tip'=>[400,180],'end'=>[390,190]];
    $paths=[['kind'=>'polyline','nodes'=>['base','tip','end','base']]];
    $labels=[['at'=>[360,25],'text'=>$header]];
    $segments=[];
    $stroke=static function($x,$end,$y) use (&$nodes,&$segments) {
        $n=count($segments);
        $nodes["p$n"]=[$x,$y];
        $nodes["q$n"]=[$end,$y];
        $segments[]=['from'=>"p$n",'to'=>"q$n"];
    };
    $stroke(330,390,180);
    $stroke(80,230,90);
    $stroke(490,650,90);
    $words=['Alpha + ___','___ + Delta + ___'];
    $formula=['___ + ___ Z₂','___ + W₂'];
    $wordKeys=['Alpha + beta','gamma + delta + epsilon'];
    $formulaKeys=['X + 2 Z₂','Q + 3 W₂'];
    $order=$reverse?[1,0]:[0,1];
    [$a,$b]=$order;
    foreach ($order as $i=>$row) {
        foreach ([$words[$row],$formula[$row]] as $j=>$line) {
            $y=$j===0?145:210;
            foreach (explode(' ',$line) as $k=>$token) {
                $x=30+420*$i+$k*52;
                if ($token==='___') $stroke($x,$x+40,$y);
                else $labels[]=['at'=>[$x,$y-2],'text'=>$token];
            }
        }
    }
    if ($reverse) $labels[]=['at'=>[360,150],'text'=>'Light'];
    $raw=json_encode(compact('nodes','paths','segments','labels'),JSON_THROW_ON_ERROR);
    return ['type'=>'essay','points'=>$reverse?5:1,'worksheetImport'=>true,'sourcePage'=>1,
        'sourceLabel'=>'Synthetic · Page 1','title'=>'Sample','sourceWarning'=>'Compare to source.',
        'diagram'=>['source'=>'geometry-diagram','id'=>'geometry-diagram','alt'=>'Sample equation',
            'params'=>['diagram'=>$raw]],
        'prompt'=>"Label the diagram and fill in the blanks below.\n**$header**\n___    ___\n".
            "$words[$a]\n$formula[$a]\n".($reverse?"Light\n":'')."→\n$words[$b]\n$formula[$b]",
        'referenceKey'=>"Labels: Start (left); Finish (right).\n\n$wordKeys[$a] → $wordKeys[$b]\n\n".
            "$formulaKeys[$a] → $formulaKeys[$b]".($reverse?' (light)':'').
            "\n\nAdd the coefficient 3 before W₂, although no blank is printed there."];
}

function equationReview(array $input): array {
    global $DBH;
    stemStudioRecordCheck($input,'blind');
    equationCheck(stemStudioVerification($input)===null,'A whole-item answer check cannot certify each field');
    $draft=stemStudioRecoverWorksheetFields(['questions'=>[$input]]);
    $saved=stemStudioNormalizeDraft(json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true));
    equationCheck($saved===stemStudioRecoverWorksheetFields($saved),'Replaying a cached draft is idempotent');
    $q=$saved['questions'][0];
    foreach (['diagram','prompt','referenceKey','sourceLabel','sourcePage','points'] as $field)
        equationCheck($q[$field]===$input[$field],"Retain $field");
    equationCheck(str_starts_with($q['sourceWarning'],$input['sourceWarning']) &&
        !array_intersect(array_keys($q),['sourceCheck','answerSeal','answerCheck']) &&
        !$q['verified'] && !$q['answerVerified'],'Clear old checks, keep review notes');
    equationCheck(isset(stemStudioCheckDraft($DBH,$saved,true)[0]['error']),'Teacher review required before assigning');
    return $q;
}

foreach ([false,true] as $reverse) {
    $input=equationFixture($reverse);
    $q=equationReview($input);
    $expected=$reverse?['gamma','epsilon','Q','beta','X','2']:['beta','X','2','gamma','epsilon','Q'];
    equationCheck($q['type']==='multipart' && array_column($q['parts'],'referenceKey')===['Start','Finish',...$expected],
        'Only printed blanks in diagram order, no unprinted coefficient');
    equationCheck(array_column($q['parts'],'type')===array_fill(0,8,'essay') &&
        count(array_unique(array_column($q['parts'],'prompt')))===8 && !array_column($q['parts'],'pin'),
        'Distinct manual prompts without speculative pins');
    equationCheck(str_contains($q['sourceWarning'],'coefficient without a printed blank'),'Flag unprinted key entry');
    $q['approved']=true;
    $render=stemStudioRender($DBH,stemStudioCompileQuestion($q,true),7,true,false);
    equationCheck(empty($render['errors']) && !isset($render['jsparams']['ans']) &&
        substr_count($render['html'],'<textarea')===8 && substr_count($render['html'],'geometry-diagram.png')===1,
        'Native preview contains just one diagram and eight responses');
    $public=json_encode([$render['html'],$render['jsparams']??[]],JSON_THROW_ON_ERROR);
    foreach (['Finish','beta','gamma','epsilon','coefficient 3','no blank is printed'] as $private)
        equationCheck(!str_contains($public,$private),'No key or caveat in learner HTML or scripts');
    $weights=$render['weights'];
    equationCheck(count($weights)===8 && min($weights)>0 && max($weights)-min($weights)<.010001 &&
        abs(array_sum($weights)-$input['points'])<1e-8,'Keep the original question total');
}
$base=equationFixture(false);
$withoutNote=explode("\n\nAdd the coefficient",$base['referenceKey'])[0];
$normal=equationReview(['referenceKey'=>str_replace('3 W₂','W₂',$withoutNote)]+$base);
equationCheck($normal['type']==='multipart' && !str_contains($normal['sourceWarning'],'coefficient'),
    'Do not add a caveat when the fixed formula matches the reference');
foreach ([true,false] as $valid) {
    $long=['sourceWarning'=>str_repeat('é',540)]+$base;
    if (!$valid) $long['referenceKey'].="\nUnclear.";
    $saved=stemStudioRecoverWorksheetFields(['questions'=>[$long]]);
    $q=$saved['questions'][0];
    equationCheck($saved===stemStudioRecoverWorksheetFields($saved) &&
        mb_strlen($q['sourceWarning'])<=500 && str_starts_with($q['sourceWarning'],'é') &&
        str_contains($q['sourceWarning'],$valid?'coefficient without a printed blank':'Match both diagram labels') &&
        $q['referenceKey']===$long['referenceKey'],'Bound both warnings without duplicating or losing the action');
}
foreach ([
    ['referenceKey'=>$withoutNote],
    ['referenceKey'=>str_replace('Start',' ',$base['referenceKey'])],
    ['referenceKey'=>str_replace('(right)','(left)',$base['referenceKey'])],
    ['referenceKey'=>str_replace('Alpha','Omega',$base['referenceKey'])],
    ['referenceKey'=>str_replace('2 Z₂','3 J₂',$base['referenceKey'])],
    ['referenceKey'=>str_replace('3 before','9 before',$base['referenceKey'])],
    ['referenceKey'=>str_replace(' + epsilon','',$base['referenceKey'])],
    ['referenceKey'=>$base['referenceKey']."\nAnother possible key."],
    ['prompt'=>str_replace('Delta','Unknown',$base['prompt'])],
    ['prompt'=>str_replace('___ Z₂','___ ___ Z₂',$base['prompt'])],
    ['prompt'=>str_replace('→','←',$base['prompt'])],
    ['prompt'=>'Do not '.$base['prompt']],
] as $patch) {
    $q=equationReview($patch+$base);
    equationCheck($q['type']==='essay' && !isset($q['parts']) && str_contains($q['sourceWarning'],'Match both diagram labels'),
        'Uncertain references and placement must never produce a partial split');
}
foreach (['missing','moved','arrow','duplicate','broken'] as $case) {
    $q=$base;
    $d=json_decode($q['diagram']['params']['diagram'],true);
    if ($case==='missing') array_pop($d['segments']);
    if ($case==='moved') $d['nodes']['p3'][0]=560;
    if ($case==='arrow') $d['nodes']['tip'][0]=370;
    if ($case==='duplicate') $d['labels'][]=$d['labels'][2];
    $q['diagram']['params']['diagram']=$case==='broken'?'{':json_encode($d);
    equationCheck(!stemStudioRecoverEquationLabels($q) && !isset($q['parts']) &&
        str_contains($q['sourceWarning'],'Match both diagram labels'),'Unclear diagram stays on review');
}
foreach ([['approved'=>true],['worksheetImport'=>false],['parts'=>[['type'=>'essay']]],['points'=>0],
    ['diagram'=>null],['referenceKey'=>[]],['sourceWarning'=>[]],['rubric'=>'Teacher rubric'],['qid'=>43]] as $patch) {
    $q=$before=$patch+$base;
    equationCheck(!stemStudioRecoverEquationLabels($q) && $q===$before,'Protect existing teacher edits');
}
echo "Equation label checks passed: $checks\n";
