<?php
// Synthetic decay exercises run the offline worksheet and assignment path.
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
function decayCheck(bool $ok,string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    ++$checks;
}
function decayRoundTrip(array $input): void {
    global $DBH;
    $draft=stemStudioRecoverWorksheetFields(['questions'=>[$input]]);
    decayCheck($draft===stemStudioRecoverWorksheetFields($draft),'Stable cached import');
    $q=$draft['questions'][0];
    decayCheck($q['type']==='multipart' && $input['prompt']===$q['prompt'] &&
        $input['referenceKey']===$q['referenceKey'],'Preserve equation and teacher key');
    decayCheck(empty($q['verified']) && empty($q['answerVerified']) && !isset($q['answerSeal']) &&
        !isset($q['answerCheck']) && !isset($q['sourceCheck']) && !empty($q['sourceWarning']),
        'Remove stale checks and hold for teacher approval');
    $saved=stemStudioNormalizeDraft(json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true));
    decayCheck(isset(stemStudioCheckDraft($DBH,$saved,true)[0]['error']),'Cannot assign without review');
    $q=$saved['questions'][0];
    $keys=array_map('trim',explode(';',$input['referenceKey']));
    decayCheck(array_column($q['parts'],'type')===['essay','essay'] &&
        array_column($q['parts'],'referenceKey')===$keys,'Separate written answer keys survive reload');
    $q['approved']=true;
    $render=stemStudioRender($DBH,stemStudioCompileQuestion($q,true),7,true,false);
    decayCheck(empty($render['errors']) && !isset($render['jsparams']['ans']) &&
        !str_contains($render['html'],$keys[0]) && !str_contains($render['html'],$q['referenceKey']) &&
        !str_contains($render['html'],$q['sourceWarning']),'Keep teacher key and warning private');
    decayCheck(count($render['weights'])===2 && array_sum($render['weights'])==$input['points'] &&
        min($render['weights'])==$input['points']/2,'Preserve points in positive shares');
    foreach (['qn1000','qn1001'] as $field)
        decayCheck(substr_count($render['html'],'name="'.$field.'"')===1,'One native response per part');
}

$intro="Complete the reaction and state whether it is alpha or beta decay.\n";
$base=['type'=>'essay','worksheetImport'=>true,'points'=>3,'sourceWarning'=>'Check transcription.',
    'answerSeal'=>'obsolete','sourceCheck'=>'obsolete','answerCheck'=>'obsolete','verified'=>true];
foreach ([['²²⁶₈₈Ra','²²²₈₆Rn','⁴₂He','alpha'],['²⁸₁₃Al','²⁸₁₄Si','⁰₋₁e','beta']] as $reaction) {
    $type=array_pop($reaction);
    foreach ($reaction as $i=>$answer) {
        $terms=$reaction;
        $terms[$i]=$i===1?'[blank]':'___';
        decayRoundTrip($base+['prompt'=>$intro."$terms[0] → $terms[1] + $terms[2]",
            'referenceKey'=>"$answer; $type decay"]);
    }
}
$equation='²²⁶₈₈Ra → ___ + ⁴₂He';
$key='²²²₈₆Rn; alpha decay';
foreach ([
    [$equation,'²²¹₈₆Rn; alpha decay'],[$equation,'²²²₈₅At; alpha decay'],
    [$equation,'²²²₈₆Po; alpha decay'],[$equation,'²²²₈₆Rn; beta decay'],
    [$equation,'²²²₈₆Rn; gamma decay'],[$equation,'²²²₈₆Rn⁺; alpha decay'],
    [$equation,'²²²₈₆Rn'],[$equation,''],[$equation,$key.'; other'],
    ['²⁸₁₃Al → ²⁸₁₄Si + ___','⁰₊₁e; beta decay'],
    ['___ → ___ + ⁴₂He',$key],['²²⁶₈₈Ra → ___ + ⁴₂He + γ',$key],
    ['²²⁶₈₈Ra → ²²²₈₆Rn + ⁴₂He',$key],[$equation."\nExplain your answer.",$key]
] as [$line,$answer]) {
    $item=$base+['prompt'=>$intro.$line,'referenceKey'=>$answer];
    $q=stemStudioRecoverWorksheetFields(['questions'=>[$item]])['questions'][0];
    decayCheck($q['type']==='essay' && !isset($q['parts']) &&
        ($q['referenceKey']??'')===$answer,'Unsupported equation stays intact');
    if (str_contains($line,'___')) decayCheck(empty($q['verified']) &&
        str_contains($q['sourceWarning'],'Check transcription.'),'Keep prior warning and require review');
}
decayCheck(stemStudioDecayPair("Complete the reaction, name the daughter and state whether it is alpha or beta decay.\n".$equation,$key)===null,
    'Do not discard a third objective');
foreach ([['approved'=>true],['points'=>0],['rubric'=>'Criteria'],['diagram'=>[]],
    ['worksheetImport'=>false],['parts'=>[]],['correct'=>'answer']] as $change) {
    $q=$change+$base+['prompt'=>$intro.$equation,'referenceKey'=>$key];
    $old=$q;
    decayCheck(!stemStudioRecoverDecay($q) && $q===$old,'Never overwrite teacher settings');
}
echo "Decay recovery passed ($checks checks).\n";
