<?php
// Synthetic worksheet layouts. Exercise the cached importer and native scorer offline.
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
function punnettCheck(bool $ok,string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    ++$checks;
}

function punnettTest(array $input,array $expected): void {
    global $DBH;
    $draft=stemStudioRecoverWorksheetFields(['questions'=>[$input]]);
    $q=$draft['questions'][0];
    punnettCheck($q['type']==='multipart' && $q['diagram']===$input['diagram'] &&
        $q['referenceKey']===$input['referenceKey'] && $q['sourcePage']===$input['sourcePage'] &&
        $q['prompt']===implode("\n",array_slice(explode("\n",$input['prompt']),0,2)),
        'Preserve the original grid, key, page and instructions');
    punnettCheck($draft===stemStudioRecoverWorksheetFields($draft),'Repeat recovery must be stable');
    punnettCheck(!$q['verified'] && !$q['answerVerified'] && !isset($q['answerSeal']) && !isset($q['answerCheck']) &&
        !isset($q['sourceCheck']) && !stemStudioUnkeyedMultipart($q),'No stale approvals');
    punnettCheck(array_column($q['parts'],'type')===['essay','number','number','number'] &&
        array_column($q['parts'],'number')===$expected && array_sum(array_column($q['parts'],'points'))==$input['points'] &&
        str_starts_with($q['parts'][0]['referenceKey'],'Punnett square:') &&
        !str_contains($q['parts'][0]['referenceKey'],'%'),'Manual grid plus three checked percentages');
    // Anonymous replay IDs do not have corresponding PNGs in this checkout.
    // Substitute the local renderer fixture only after validating the original geometry.
    $q['diagram']['id']='punnett-square';
    $saved=stemStudioNormalizeDraft(json_decode(json_encode(['questions'=>[$q]],JSON_THROW_ON_ERROR),true));
    $item=$saved['questions'][0];
    punnettCheck(stemStudioPunnettNeedsReview($item) && isset(stemStudioCheckDraft($DBH,$saved,true)[0]['error']),
        'Approval still required after reload');
    $item['approved']=true;
    $check=stemStudioCheckDraft($DBH,['questions'=>[$item]],true,true)[0];
    punnettCheck(($check['scoredParts']??null)===3,'Check every assignment seed with a valid written rubric');
    $compiled=stemStudioCompileQuestion($item,true);
    $render=stemStudioRender($DBH,$compiled,7,true,false);
    punnettCheck(empty($render['errors']) && !isset($render['jsparams']['ans']) &&
        substr_count($render['html'],'punnett-square.png')===1 && !str_contains($render['html'],'Punnett square:') &&
        !preg_match('/\): (?:0|25|50|75|100)%/',strip_tags($render['html'])) && count($render['weights'])===4 &&
        array_sum($render['weights'])==$item['points'] && array_keys(stemStudioDraftRubricOverrides($item,true)['parts'])===[0],
        'Native learner view should hide the key and preserve the rubric and weights');
    punnettCheck(stemStudioCheckScoring($DBH,$item,$compiled)===3,'Three native scoring checks');
    $original=$_POST;
    try {
        foreach ([0,1,2,3] as $miss) {
            $_POST=[];
            $wanted=[];
            foreach ($expected as $i=>$answer) {
                $_POST['qn'.(1001+$i)]=$i+1===$miss?(string)((int)$answer+.01):$answer;
                $wanted[$i+1]=(int)($i+1!==$miss);
            }
            $score=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0,array_fill_keys([1,2,3],true));
            punnettCheck(empty($score['errors']) &&
                array_map('intval',array_intersect_key($score['raw'],$wanted))===$wanted,
                'Grade each percentage independently, including zero and 100');
        }
    } finally { $_POST=$original; }
}

$diagram=['nodes'=>['a'=>[20,20],'b'=>[80,20],'c'=>[80,80],'d'=>[20,80],
    'e'=>[50,20],'f'=>[50,80],'g'=>[20,50],'h'=>[80,50]],'segments'=>[],
    'labels'=>[['text'=>'R','at'=>[35,10]],['text'=>'r','at'=>[65,10]],
        ['text'=>'R','at'=>[10,35]],['text'=>'r','at'=>[10,65]]]];
foreach (['ab','bc','cd','da','ef','gh'] as $pair) $diagram['segments'][]=['from'=>$pair[0],'to'=>$pair[1]];
$base=['type'=>'essay','worksheetImport'=>true,'points'=>3,'sourcePage'=>1,'title'=>'Cross',
    'diagram'=>['source'=>'geometry-diagram','params'=>['diagram'=>json_encode($diagram),'width'=>100,'height'=>100],
        'id'=>'punnett-square','alt'=>'A two by two square.'],
    'prompt'=>"Possible traits are dominant red coat (RR), hybrid red coat (Rr), and recessive pale coat (rr).\n".
        "Complete the Punnett square for two parents with the hybrid red coat allele.\n".
        "___ % chance of a hybrid red coat offspring\n___ % chance of a recessive pale coat offspring\n".
        "___ % chance of a dominant red coat offspring",
    'referenceKey'=>"Punnett square:\nR r\nR RR Rr\nr Rr rr\nRecessive pale (rr): 25%\n".
        "Dominant red (RR): 25%\nHybrid red (Rr): 50%",
    'answerSeal'=>'stale','answerCheck'=>['version'=>1],'sourceCheck'=>['version'=>1],
    'verified'=>true,'answerVerified'=>true];
punnettTest($base,['50','25','25']);
$unrelated=$base;
$unrelated['prompt']='Would the Punnett square predict a 25% or a 50% chance?';
punnettCheck(!stemStudioPunnettNeedsReview($unrelated),'Keep unrelated percentage questions separate');
$shuffled=$diagram;
$shuffled['labels']=array_reverse($shuffled['labels']);
$shuffled['segments']=array_reverse($shuffled['segments']);
$second=$base;
$second['diagram']['params']['diagram']=json_encode($shuffled);
punnettCheck(stemStudioPunnettFields($second)===stemStudioPunnettFields($base),'Use heading positions independently of storage order');
foreach (['approved'=>true,'worksheetImport'=>false,'rubric'=>'Teacher notes','bestOf'=>1,'pin'=>[20,30],
    'hintNotes'=>'Teacher hint','parts'=>[['type'=>'essay']],'correct1'=>'Prior key'] as $field=>$value) {
    $q=$old=[$field=>$value]+$base;
    punnettCheck(!stemStudioRecoverPunnett($q) && $old===$q,'Leave teacher edits intact');
}
$invalid=[];
$invalid[]=['referenceKey'=>"Punnett square:\nR r\nR RR Rr\nr Rr rr\nRecessive pale (rr): 50%\n".
    "Dominant red (RR): 25%\nHybrid red (Rr): 25%"]+$base;
$invalid[]=['diagram'=>['id'=>'punnett-square']]+$base;
$invalid[]=['diagram'=>['id'=>'punnett-square','source'=>'geometry-diagram','params'=>['diagram'=>'{']]]+$base;
foreach (['50%'=>'25%','R RR Rr'=>'R RR rr','R r'=>'R R','Dominant red (RR)'=>'Recessive pale (rr)',
    'Hybrid red (Rr)'=>'Hybrid red (RR)','25%'=>'25% maybe'] as $before=>$after)
    $invalid[]=['referenceKey'=>str_replace($before,$after,$base['referenceKey'])]+$base;
foreach (['two parents with the hybrid'=>'two parents with the dominant',
    'hybrid red coat offspring'=>'dominant red coat offspring','(Rr)'=>'(rr)'] as $before=>$after)
    $invalid[]=['prompt'=>str_replace($before,$after,$base['prompt'])]+$base;
foreach ([['text','R'],['at',[35,10]]] as [$key,$value]) {
    $copy=$diagram;
    $copy['labels'][1][$key]=$value;
    $q=$base;
    $q['diagram']['params']['diagram']=json_encode($copy);
    $invalid[]=$q;
}
$copy=$diagram;
array_pop($copy['segments']);
$q=$base;
$q['diagram']['params']['diagram']=json_encode($copy);
$invalid[]=$q;
foreach ($invalid as $bad) {
    $after=stemStudioRecoverWorksheetFields(['questions'=>[$bad]]);
    $q=$after['questions'][0];
    punnettCheck($q['type']==='essay' && !$q['verified'] && !$q['answerVerified'] && !isset($q['answerSeal']) &&
        $q['referenceKey']===$bad['referenceKey'] && $q['prompt']===$bad['prompt'] &&
        $after===stemStudioRecoverWorksheetFields($after),'Ambiguous evidence stays in review');
}
if (isset($argv[1])) {
    $rows=json_decode(file_get_contents($argv[1]),true,64,JSON_THROW_ON_ERROR)['2923'];
    $keys=[['50','50','0'],['25','50','25'],['0','50','50'],['0','100','0']];
    punnettCheck(count($rows)===count($keys),'Expected four imported squares');
    foreach ($rows as $i=>$input) punnettTest($input,$keys[$i]);
}
echo "$checks Punnett checks passed\n";
