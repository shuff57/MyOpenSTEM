<?php
// Inspect native student and teacher views of the same saved flower activity.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','flower3d');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';

$checks=0;
function flowerCheck(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}

function flowerQuestion(array $item): array {
    $q=stemStudioCompileQuestion($item,true);
    return ['id'=>1,'qtype'=>$q['type'],'control'=>$q['control'],'qtext'=>$q['text'],'answer'=>'','qcontrol'=>'',
        'solution'=>'','solutionopts'=>0,'extref'=>'','hasimg'=>0,'ownerid'=>1,'license'=>1,'userights'=>0,
        'deleted'=>0,'a11yalt'=>0,'a11yalttype'=>0,'avgtime'=>0,'broken'=>0,'lastmoddate'=>0];
}

function flowerReject(array $item): void {
    try { flowerQuestion($item); }
    catch (InvalidArgumentException $e) { flowerCheck(trim($e->getMessage())!=='','Empty validation message'); return; }
    throw new RuntimeException('Malformed flower activity accepted: '.json_encode($item,JSON_PARTIAL_OUTPUT_ON_ERROR));
}

function flowerPublic(array $item,?string $saved=null,bool $explore=false): array {
    $row=flowerQuestion($item);
    if ($explore) {
        $row['control']=implode("\n",['loadlibrary("flower3d")','$sim = flower3dsetup(null,$thisq,0)','$answer = "sample"']);
        $row['qtext']='$sim';
    }
    $disp=engineShow($row,912,$saved);
    $html=engineFiltered($disp);
    $js=engineScripts($disp);
    // The String harness appends its own field to a reading example.
    // Count zero keeps the model independent of that field.
    flowerCheck(empty($disp['errors']) && !isset($disp['jsparams']['ans']) && count($js)===1 &&
        substr_count($html,'id="qn0"')===1 && !str_contains($html,'<script'),'Invalid student controls');
    flowerCheck(preg_match('/id="(flower3d_[a-f0-9]+)"/',$html,$id)===1,'Missing flower mount');
    flowerCheck(preg_match('/plantcellStart\((\{.*\})\);\}\);$/D',$js[0],$m)===1,'Missing native model initialization');
    $config=json_decode($m[1],true,8,JSON_THROW_ON_ERROR);
    $expected=[];
    foreach (flower3dparts() as $i=>$part) {
        $shown=['id'=>'p'.($i+1),'color'=>$part['color'],'clue'=>$part['clue']];
        if ($explore) $shown+=['name'=>$part['name'],'description'=>$part['description']];
        $expected[]=$shown;
    }
    flowerCheck($config===['id'=>$id[1],'qn'=>0,'count'=>$explore?0:count($item['targets']),
        'parts'=>$expected,'saved'=>flower3dnumbers(flower3dinput($saved,null)),'flower'=>true],
        'Private grading data, missing clues or altered selection in model config');
    flowerCheck(str_contains($js[0],file_get_contents(__DIR__.'/../assessment/libs/flower3d/model.js')) &&
        str_contains($js[0],file_get_contents(__DIR__.'/../assessment/libs/plantcell/answer.js')),
        'Question filter changed the player scripts');
    if (!$explore) {
        foreach (flower3dparts() as $i=>$part) {
            flowerCheck(str_contains($html,'Part '.($i+1).'. ') && !str_contains($html,$part['description']),
                'Missing fallback clue or leaked description');
        }
        flowerCheck(!preg_match('/partWeights|flower3d(?:score|weighted|partial|key)|\$targets|"(?:targets|description|name)":/',
            $html.$js[0]),'Private grading data leaked into the learner content');
    }
    return ['html'=>$html,'js'=>$js,'payload'=>str_replace($id[1],'flower-id',json_encode($disp,JSON_THROW_ON_ERROR))];
}

$many=['type'=>'flower3d','points'=>10,'prompt'=>'Identify the requested structures.',
    'targets'=>['stalk','sepal'],'partial'=>true,'partWeights'=>['sepal'=>3,'stalk'=>7]];
$one=['type'=>'flower3d','points'=>2,'prompt'=>'Select the supporting structure.','targets'=>['stalk'],'partial'=>false];
if (in_array('--item',$argv,true)) {
    $source=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
    $out=flowerPublic($source['item']??$source,$source['saved']??null);
    unset($out['payload']);
    echo json_encode($out,JSON_THROW_ON_ERROR);
    exit;
}
if (in_array('--browser',$argv,true)) {
    $out=['many'=>flowerPublic($many,'10, 2'),'one'=>flowerPublic($one),'explore'=>flowerPublic($one,null,true)];
    // Exercise the real question numbering when both models share a page.
    $cell=flowerQuestion(['type'=>'plantcell','points'=>1,'prompt'=>'Select the highlighted structures.',
        'targets'=>['vacuole','nucleus'],'partial'=>true]);
    $cell['id']=2;
    $engine=new AssessStandalone($DBH);
    $engine->setQuestionData(2,$cell);
    $engine->setState(['seeds'=>[912,310],'qsid'=>[1,2],'stuanswers'=>[1=>'10, 2',2=>'3, 2']]);
    $disp=quiet(fn()=>$engine->displayQuestion(1));
    $out['cell']=['html'=>engineFiltered($disp),'js'=>engineScripts($disp)];
    flowerCheck(empty($disp['errors']) && str_contains($out['cell']['html'],'id="qn1"') &&
        !isset($disp['jsparams']['ans']) && count($out['cell']['js'])===1,'Missing cell beside flower');
    foreach ($out as &$case) unset($case['payload']);
    echo json_encode($out,JSON_THROW_ON_ERROR);
    exit;
}

$ids=['petal','sepal','anther','filament','stigma','style','ovary','ovule','receptacle','stalk'];
flowerCheck(array_column(flower3dparts(),'id')===$ids,'Number order changed for persisted answers');
flowerCheck(stemStudioPlantTargets($many)===[10,2],'Teacher targets use the wrong part numbers');
$other=['targets'=>['anther','ovule'],'partWeights'=>['ovule'=>98,'anther'=>1]]+$many;
$strict=['partial'=>false]+array_diff_key($many,['partWeights'=>true]);
$equal=['partial'=>true]+$strict;
foreach ([null,'','10, 2','10','1,3','03','10,10','1e1','<tag>'] as $saved) {
    $view=flowerPublic($many,$saved);
    foreach ([$other,$strict,$equal] as $variant)
        flowerCheck($view['payload']===flowerPublic($variant,$saved)['payload'],
            'Targets, weights or credit policy changed the unreleased learner view');
}
$view=flowerPublic($many);
$policy='For full marks, choose all the correct parts. Any incorrect choice gives zero for the whole answer.';
flowerCheck(substr_count($view['html'],$policy)===1 && !str_contains(flowerPublic($one)['html'],$policy),
    'Missing, duplicate or misplaced multi-select guidance without JavaScript');
flowerCheck(!preg_match('/\b(?:petals?|sepals?|anthers?|filaments?|stigmas?|ovary|ovaries|ovules?|receptacles?|stalks?)\b/i',
    $view['html'].$view['js'][0]),'A botanical name escaped into the graded model');
flowerCheck(!preg_match('/[\x24\x60]|\/\//',$view['js'][0]),'Unsafe question script token');
$explore=flowerPublic($one,null,true);
foreach (flower3dparts() as $part)
    flowerCheck(str_contains($explore['html'],htmlspecialchars($part['name'],ENT_QUOTES,'UTF-8')),
        'A reading activity must identify its parts');
$normalized=stemStudioNormalizeDraft(['questions'=>[$one,$many,$equal,$strict]]);
flowerCheck($normalized['questions']===[$one,$many,$equal,$strict],'A draft lost a teacher setting');
foreach (stemStudioCheckDraft($DBH,$normalized,true) as $check)
    flowerCheck(($check['scoredParts']??null)===1 && $check['seeds']===[7,99,4242],
        'Draft failed scoring or seed check: '.($check['error']??''));
foreach (engineSeeds(4) as $seed) {
    $row=flowerQuestion($many);
    flowerCheck(AssessUtils::isGradedFigure($row),'3D flower lost exact completion');
    $released=engineShow($row,$seed,null,true)['jsparams']['ans'][0]??null;
    $parts=flower3dparts();
    flowerCheck($released==='Part 10 ('.$parts[9]['name'].'), Part 2 ('.$parts[1]['name'].')','Wrong released answer');
    foreach (['10,2'=>1,'  10,   2  '=>1,'2 , 10'=>1,'10'=>.7,'2'=>.3,'10,5'=>0,'2,10,1'=>0,
        '10,2,2'=>0,'10,10'=>0,'2.0'=>0,'010'=>0,'1e1'=>0,'+10'=>0,'-10'=>0,'10,'=>0,',2'=>0,
        '10,2,'=>0,'10 2'=>0,'102'=>0,'0'=>0,'11'=>0,'10 or 2'=>0,'10*or*2'=>0,'wrong'=>0,
        ' WRONG '=>0,'incorrect'=>0,'wrong or wrong'=>0,'<b>10</b>'=>0,''=>0] as $answer=>$score) {
        $actual=engineScore($row,$seed,(string)$answer);
        flowerCheck($actual==$score,"Native score for $answer was $actual instead of $score");
        $trial=stemStudioTrial($DBH,$many,['qn0'=>(string)$answer],true)['parts'];
        flowerCheck(count($trial)===1 && $trial[0]['credit']==$score && $trial[0]['points']==10,
            'Teacher trial disagrees for '.$answer);
    }
    flowerCheck(engineScore(flowerQuestion($one),$seed,'10')==1 &&
        engineScore(flowerQuestion($one),$seed,'1')==0 && engineScore(flowerQuestion($one),$seed,'10,1')==0,
        'Single target scored as a substring');
    flowerCheck(engineScore(flowerQuestion($strict),$seed,'10')==0 &&
        engineScore(flowerQuestion($strict),$seed,'2,10')==1,'Strict mode awarded partial credit');
    flowerCheck(engineScore(flowerQuestion($equal),$seed,'10')==.5,'Unweighted partial credit changed');
}

// Every non-empty set of teacher choices must be reachable in any order.
for ($mask=1;$mask<1024;$mask++) {
    $targets=$numbers=[];
    $wrong=null;
    foreach ($ids as $i=>$id) {
        if ($mask & (1<<$i)) { $targets[]=$id; $numbers[]=$i+1; }
        else $wrong=$i+1;
    }
    $question=flowerQuestion(['targets'=>$targets]+$equal);
    $full=implode(',',array_reverse($numbers));
    flowerCheck(engineScore($question,7,$full)==1,'Unreachable target set '.$mask);
    if ($wrong) flowerCheck(engineScore($question,7,$full.','.$wrong)==0,'Extra selection scored on set '.$mask);
    $subset=implode(',',array_slice($numbers,1));
    flowerCheck(engineScore($question,7,$subset)==(count($numbers)-1)/count($numbers),
        'Incorrect partial score on set '.$mask);
}

// Exercise every possible learner selection with unequal weights and several
// distractors, including a high-value two-digit part.
$weighted=['targets'=>['stalk','petal','style','ovule'],
    'partWeights'=>['petal'=>1,'ovule'=>4,'stalk'=>9,'style'=>2]]+$many;
$question=flowerQuestion($weighted);
for ($mask=0;$mask<1024;$mask++) {
    $selected=[];
    $earned=0;
    $extra=false;
    foreach ($ids as $i=>$key) if ($mask & (1<<$i)) {
        $selected[]=$i+1;
        if (!isset($weighted['partWeights'][$key])) $extra=true;
        else $earned+=$weighted['partWeights'][$key];
    }
    $score=engineScore($question,99,implode(',',$selected));
    flowerCheck($score==($extra?0:$earned/16),'Weighted selection disagreed on '.$mask);
}

foreach ([null,[],['petal','petal'],['bad'],['Petal'],['nucleus'],['chloroplast'],['p1'],['1'],
    [1],['stalk',null],['style',''],['stalk','stalk'],array_merge($ids,['stalk']),
    ['one'=>'petal'],['"); $answer = 42;'],[['petal']]] as $bad)
    flowerReject(['targets'=>$bad]+$strict);
foreach ([null,'true',1,[]] as $bad) flowerReject(['partial'=>$bad]+$many);
foreach ([['prompt'=>' '],['variants'=>'a,2'],['pin'=>true],['worksheetImport'=>true],
    ['partial'=>false],['partWeights'=>['stalk'=>1],'targets'=>['stalk']]] as $bad)
    flowerReject($bad+$many);
foreach ([null,[],[7,3],['stalk'=>1],['other'=>4,'stalk'=>3],['sepal'=>5,'stalk'=>5,'other'=>1],
    ['stalk'=>true,'sepal'=>3],['sepal'=>0,'stalk'=>7],['stalk'=>1.5,'sepal'=>3],
    ['stalk'=>101,'sepal'=>3],['stalk'=>'7','sepal'=>3]] as $bad)
    flowerReject(['partWeights'=>$bad]+$many);
flowerCheck(flower3dscore(['10','3'],['stalk'],0)==='10' && flower3dscore(['10','3'],['anther'],1)==='3' &&
    flower3dscore(['10','3'],['stalk'])!=='10','Read the wrong answer in multipart mode');
flowerCheck(flower3dpartial(['1','10'],['stalk','sepal'],1)===['10',.5],'Multipart partial credit');
flowerCheck(flower3dweighted(['1','10'],['sepal','stalk'],[3,7],1)===['10',.7],'Multipart weighted credit');
flowerCheck(flower3dscore('10',['stalk','stalk'])!=='10' && flower3dscore('10',['wall'])!=='10',
    'Duplicate or foreign target accepted by native macro');
flowerCheck(flower3dscore("10\0",['stalk'])==='wrong' && !flower3dpartial("10\0",['stalk','petal']) &&
    !flower3dpartial('10'.str_repeat(' ',511),['stalk','petal']),'Bad raw response awarded partial credit');
foreach ([-1,11,false,null,'abc',[],0.1] as $count)
    flowerCheck(flower3dsetup(null,1,$count)==='','Invalid part count exposed reading data');
foreach ([[],[0,1],[-1,2],[1.5,2],[101,1],[1,2,3],['k'=>1,2]] as $shares)
    flowerCheck(!flower3dweighted('10',['stalk','sepal'],$shares),'Malformed weights accepted by native macro');
$part=flower3dsetup(['10','3'],2,1,1);
flowerCheck(str_contains($part,'"qn":2001') && str_contains($part,'"saved":[3]'),'Multipart mount missed the selected part');
flowerCheck(!preg_match('/Caught error|Warning|Notice|Deprecated/',$engineNoise),substr($engineNoise,0,400));
echo "$checks flower grading, privacy, teacher trial and native engine checks passed\n";
