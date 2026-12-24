<?php
// Offline consumer for the direct picker tests. Pass --json with one authored exercise.
// STDIN JSON: {item: <author question>, attempts: [[v1,v2,...], ...]}. Attempts
// can instead be native FormData objects keyed by qn0 or qn1000, qn1001, etc.
// Output 'item' and 'scores' are private test records. Only 'html' is for students.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioworksheet.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
$json=in_array("--json",$argv,true);
$input=$json?json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR):[
    "item"=>["title"=>"Wave reading","type"=>"number","points"=>1,"number"=>"4","tolerance"=>"0",
        "prompt"=>"Find the wavelength in meters.","pin"=>["x"=>48,"y"=>18],
        "diagram"=>["id"=>"waves","alt"=>"Crests at one and five meters."]],
    "attempts"=>[["4"],["3"],[]]];
function requirePinCheck(bool $value,string $message): void {
    if (!$value) throw new RuntimeException($message);
}
function pinRun(PDO $db,array $input): array {
    $item=$input['item']??$input;
    $multi=$item['type']==='multipart';
    $n=$multi?count($item['parts']):1;
    $parts=$multi?$item['parts']:[$item];
    if (!$n || $n>studioMultipartPartLimit($item) || !isset($item['diagram']['id'])) throw new InvalidArgumentException('Expected 1–8 mixed pins or 1–26 text labels and a diagram.');
    $names=[];
    $points=[];
    foreach ($parts as $i=>$part) {
        if (!is_array($part['pin']??null) || !in_array($part['type']??'', ['string','number','numfunc'],true))
            throw new InvalidArgumentException('Expected a number, text or expression pin in every part.');
        $names[]='qn'.($multi?1000+$i:0);
        $points[]=(float)($part['points']??0);
    }
    $draft=stemStudioNormalizeDraft(['title'=>'Pin exercise','questions'=>[$item]]);
    $compiled=stemStudioCompileQuestion($draft['questions'][0],true);
    $db->exec("CREATE TABLE imas_stemstudio (
      assessmentid INTEGER, ownerid INTEGER, kind TEXT, revision INTEGER, document TEXT, modified INTEGER);
      INSERT INTO imas_stemstudio VALUES (3,5,'draft',1,'{}',0)");
    stemStudioSave($db,3,5,'draft',1,$draft);
    $saved=stemStudioLoad($db,3,5,'draft');
    requirePinCheck($saved['revision']===2 && $saved['document']===$draft,'SQLite changed the draft');
    $reopened=$saved['document']['questions'][0];
    // Check again without relying on a rendering receipt from the first open.
    unset($_SESSION['stem_student_renders']);
    $question=stemStudioCompileQuestion($reopened,true);
    requirePinCheck($question===$compiled,'Changed compilation after reload');
    $check=stemStudioCheckDraft($db,$saved['document'],true)[0];
    if (isset($check['error'])) throw new InvalidArgumentException($check['error']);
    requirePinCheck($check['scoredParts']===$n,'Not every field passed native grading preflight');
    $view=stemStudioRender($db,$question,7,true,false);
    requirePinCheck(empty($view['errors']) && !isset($view['jsparams']['ans']),'Student render failed or contains answer data');
    $params=[];
    foreach ($names as $i=>$name) {
        $data=$view['jsparams'][(int)substr($name,2)]??[];
        requirePinCheck((($data['calcformat']??'')==='figurelabel')===($parts[$i]['type']==='string'),
            'Only text pins should prepare a diagram label.');
        $params[substr($name,2)]=array_intersect_key($data,['qtype'=>true,'calcformat'=>true]);
    }
    $html=$view['html'];
    $doc=new DOMDocument();
    $doc->loadHTML('<meta charset="utf-8">'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
    $xp=new DOMXPath($doc);
    $pins=$xp->query('//*[contains(concat(" ",normalize-space(@class)," ")," studio-answer-pin ")]');
    requirePinCheck($pins->length===$n,'Unexpected pin count');
    foreach ($pins as $i=>$pin) {
        $field=$xp->query('.//input[@name="'.$names[$i].'"]',$pin);
        requirePinCheck($field->length===1 && $field->item(0)->getAttribute('value')==='','Missing, duplicate or filled answer field');
        requirePinCheck(trim($xp->evaluate('string(.//strong[1])',$pin))===(string)($i+1),'Incorrect answer position label');
    }
    $nativeWeights=$view['weights'];
    $sum=array_sum($nativeWeights);
    requirePinCheck(count($nativeWeights)===$n && $sum>0,'Missing native weights');
    foreach ($nativeWeights as $i=>$weight)
        requirePinCheck(abs($weight*$question['points']/$sum-$points[$i])<1e-7,'Changed native weight');
    $scores=$earned=[];
    foreach ($input['attempts']??[] as $values) {
        if (!is_array($values) && $n===1) $values=[$values];
        if (array_is_list($values)) {
            if ($values===[]) $values=array_fill(0,$n,'');
            if (count($values)!==$n) throw new InvalidArgumentException('Provide exactly one response per input.');
            $values=array_combine($names,$values);
        }
        $values=array_map('strval',$values);
        $trial=stemStudioTrial($db,$reopened,$values,true)['parts'];
        $post=array_replace(array_fill_keys($names,''),$values);
        $_POST=$post;
        $result=stemStudioStandalone($db,$question,7,true)->scoreQuestion(0);
        $_POST=[];
        requirePinCheck(empty($result['errors']) && count($result['raw'])===$n,'Native scoring failed');
        $score=array_map('floatval',array_values($result['raw']));
        requirePinCheck(count($trial)===$n,'Missing teacher trial score');
        $total=0;
        foreach ($trial as $i=>$row) {
            requirePinCheck(abs($row['credit']-$score[$i])<1e-9 && abs($row['points']-$points[$i])<1e-7,'Teacher trial disagrees with learner credit');
            $total+=$points[$i]*$score[$i];
        }
        $scores[]=$score;
        $earned[]=$total;
    }
    return (empty($input['withParams'])?[]:['params'=>(object)$params]) +
        ['item'=>$reopened,'html'=>$html,'weights'=>$points,'names'=>$names,'scores'=>$scores,'earned'=>$earned,
        'points'=>$question['points'],'seeds'=>$check['seeds'],'scoredParts'=>$check['scoredParts'],'revision'=>$saved['revision']];
}
try {
    $out=quiet(static fn()=>pinRun($GLOBALS['DBH'],$GLOBALS['input']));
    requirePinCheck(!preg_match('/Caught error|Warning|Notice|Deprecated/',$engineNoise),'Unexpected engine diagnostics');
} catch (InvalidArgumentException $e) {
    while (ob_get_level()) ob_end_clean();
    $out=['error'=>$e->getMessage()];
}
if ($json) echo json_encode($out,JSON_THROW_ON_ERROR);
else {
    requirePinCheck(($out["scores"]??null)==[[1],[0],[0]],"Check figure scoring");
    echo "Figure question saved, reopened and scored with native and trial responses.\n";
}
