<?php
// Real local source crops, editable renderings, student views and scores.
// Synthetic transcriptions stand in for the reader, writer and examiner.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
$CFG['GEN']=['filesigsecret'=>[random_bytes(32)],'stem_worksheet_cheaper_key_file'=>'unused'];
StemStudioWorksheetModels::$active=true;
$checks=0;
function guidedAssert(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new LogicException($why);
    ++$checks;
}
function stemStudioText($value,int $max,bool $required=false): string {
    if (!is_string($value) || mb_strlen($value)>$max || ($required && trim($value)===''))
        throw new InvalidArgumentException('Invalid fixture text');
    return trim($value);
}
function stemStudioModelReady($task='draft'): bool {return true;}
function stemStudioModelSettings(): array {return ['document'=>StemStudioWorksheetModels::models()];}
function stemStudioModel($instructions,$input,$task,$schema,$images): array {
    global $scenario,$calls,$entry;
    $op=array_key_first($input);
    $calls[]=$op;
    $value=$entry['kind']==='angles'?'72':'6';
    if ($op==='page') return ['results'=>[$entry+['credit'=>['total'=>'','parts'=>[]]]]];
    if ($op==='cards') {
        guidedAssert(count($images)>=3 && !str_contains(json_encode($input),'referenceKey'),'Student comparison omitted');
        return ['results'=>[['index'=>0,'supported'=>$scenario!=='reject','matches'=>$scenario!=='reject',
            'clean'=>true,'responseCount'=>1,'credit'=>['total'=>'','parts'=>[]],
            'angleSource'=>['label'=>'1','basis'=>$entry['kind']==='angles'?'square':'none','scope'=>'item','direction'=>''],
            'evidence'=>'Checked the original and all marked values.']]];
    }
    guidedAssert($images && !preg_match('/worksheetAngle|worksheetGraph|privateKey|originalCrop|answerSeal/i',json_encode($input)),
        'A solver saw hidden drawing instructions');
    if ($op==='questions') {
        guidedAssert($entry['kind']==='line-graph','Angle key requested from writer');
        return ['keys'=>[['index'=>0,'type'=>'number','answer'=>$value]]];
    }
    if ($op==='problems') {
        guidedAssert(!preg_match('/proposed|independent|referenceKey|blankanswer/i',json_encode($input)) &&
            !empty($input['problems'][0]['imageRequired']),'Blind solver saw a key or lost the image');
        $result=['solution'=>$scenario==='mismatch'?'71':$value];
    } else {
        guidedAssert($op==='pairs' && $input['pairs'][0]['requestedFields'][0]['independent']===$value,'Unexpected comparison');
        $result=['verdict'=>'agree','check'=>'Compared printed values and the original units.'];
    }
    return ['results'=>[['index'=>0,'fields'=>[['field'=>1]+$result]]]];
}
$angle=['kind'=>'right','givens'=>[18],'variable'=>'y','position'=>1,'start'=>0,'clockwise'=>false,'evidence'=>'square'];
$graph=['x'=>['label'=>'Time (s)','min'=>0,'max'=>5,'step'=>1],
    'y'=>['label'=>'Distance (m)','min'=>0,'max'=>10,'step'=>2],
    'grid'=>true,'markers'=>true,'points'=>[['x'=>0,'y'=>0],['x'=>3,'y'=>6],['x'=>5,'y'=>8]]];
function guidedEntry(string $kind,array $settings): array {
    $prompt=$kind==='angles'?'Find the missing angle y.':'Use the graph to find the distance at 3 s. ___ m';
    return ['index'=>0,'label'=>'1','kind'=>$kind,'prompt'=>$prompt,'parts'=>[],'owner'=>0,
        'directions'=>'','box'=>[10,10,990,990],'settings'=>json_encode($settings,JSON_THROW_ON_ERROR),
        'responses'=>[['kind'=>'value','box'=>[]]]];
}
$source=['prompt'=>'Find the missing angle y.','type'=>'essay','responseLayout'=>[
    'owner'=>0,'fields'=>[['kind'=>'value','box'=>[]]]]];
$three=['prompt'=>'The three angles form a right angle. Find y.']+$source;
guidedAssert(stemStudioInventoryAngles($angle,$three)===null,'Two sectors substituted for three');
guidedAssert((bool)stemStudioInventoryAngles(['givens'=>[21,32],'evidence'=>'printed']+$angle,$three),
    'Counted printed relationship and its two given angles should match');
$numeric=['worksheetImport'=>true,'diagram'=>['id'=>'crop'],'type'=>'number','number'=>'37',
    'prompt'=>"Find y.\nGive the angle in degrees as a number without the degree sign."];
guidedAssert(stemStudioBareAngleCrop($numeric),'Numeric directions do not establish the angle relationship');
guidedAssert(!stemStudioBareAngleCrop(['prompt'=>'The outer angle is a right angle. '.$numeric['prompt']]+$numeric),
    'The checked direction is already present');
foreach ([
    ['straight','line',['square',32],2,'58',0],
    ['straight','line',[32,'square'],0,'58',2],
    ['point','full-turn',[120,'square'],1,'150',2],
    ['point','full-turn',['square','square',37.5],2,'142.5',0],
] as [$kind,$evidence,$givens,$position,$answer,$slot]) {
    $spec=stemStudioInventoryAngles(compact('kind','evidence','givens','position')+$angle,$source);
    guidedAssert($spec && str_contains($spec['alt'],'a right angle marked with a square'),
        'Interior square missing from the accessible description');
    $drawing=json_decode($spec['params']['diagram'],true);
    $square=$drawing['angles'][$slot];
    guidedAssert(($square['right']??null)===true && !isset($square['label']) && !isset($square['arcs']),
        'Interior square replaced by a numeric hint');
    $task=$source+['worksheetImport'=>true,'points'=>1,'diagram'=>['id'=>'generated','source'=>$spec['id'],
        'params'=>$spec['params'],'originalCrop'=>['id'=>'original'],'alt'=>$spec['alt']]];
    guidedAssert(!stemStudioFillInventoryAngle($task),'A square is not source approval');
    $task['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('d',64)];
    $copy=$task;
    $drawing['angles'][$slot]['label']='90°';
    $copy['diagram']['params']['diagram']=json_encode($drawing);
    guidedAssert(!stemStudioFillInventoryAngle($copy),'Double-counted square accepted');
    guidedAssert(stemStudioFillInventoryAngle($task) && $task['number']===$answer && empty($task['verified']),
        'A marked sector must be subtracted once without bypassing verification');
}
guidedAssert(!stemStudioInventoryAngles(['givens'=>['square']]+$angle,$source),
    'Interior square leaves no positive angle inside a right angle');
foreach ([['evidence'=>'looks right'],['evidence'=>'printed'],['evidence'=>'line'],['answer'=>'72'],['id'=>'x'],
    ['variable'=>'Y'],['variable'=>'xy'],['kind'=>['right']],['kind'=>'straight'],['givens'=>[]],['givens'=>['18']],
    ['givens'=>[18,72]],['givens'=>[15.25]],['givens'=>[2]],['givens'=>[0]],['givens'=>[NAN]],
    ['givens'=>[INF]],['givens'=>[-1]],['start'=>8],['position'=>2],['clockwise'=>1]] as $invalid) {
    guidedAssert(stemStudioInventoryAngles($invalid+$angle,$source)===null,'Ineligible settings rendered');
}
foreach (['Find the angle x.','Find angles y and z.','Find y. Explain your answer.',
    'The angles lie on a straight line. Find y.','Find y in radians.'] as $prompt)
    guidedAssert(!stemStudioInventoryAngles($angle,['prompt'=>$prompt]+$source),'Incompatible task rendered');
guidedAssert((bool)stemStudioInventoryAngles(['evidence'=>'printed']+$angle,
    ['prompt'=>'The angles form a right angle. Find y.']+$source),'Explicit heading ignored');
foreach (['written','drawing','label'] as $kind) {
    $other=$source;
    $other['responseLayout']['fields'][0]['kind']=$kind;
    guidedAssert(!stemStudioInventoryAngles($angle,$other),'Non-numeric response inferred');
}
require_once __DIR__.'/../includes/worksheetlinegraph.php';
stemStudioWorkspace(function ($dir) use ($angle,$graph,$source) {
    global $DBH,$calls,$entry,$scenario;
    foreach (['angles'=>$angle,'line-graph'=>$graph] as $kind=>$settings) {
        $entry=guidedEntry($kind,$settings);
        $spec=$kind==='angles'?stemStudioInventoryAngles($settings,$source):stemStudioInventoryLineGraph($settings);
        $path=$dir.'/original.png';
        file_put_contents($path,stemStudioRenderPng($spec));
        $image=imagecreatefrompng($path);
        $bad=guidedEntry($kind,['answer'=>'privateKey']+$settings);
        $fallback=stemStudioInventoryQuestion($bad,1,'Test',$image);
        guidedAssert($fallback && !isset($fallback['diagram']['source']) &&
            !str_contains(json_encode($fallback),'privateKey'),'Unsupported settings escaped into a drawing');
        foreach (['reject','mismatch','success'] as $scenario) {
            $calls=[];
            $draft=stemStudioInventoryPage($path,1,'Test',true);
            if ($scenario==='reject') {
                guidedAssert(!$draft && $calls===['page','cards'],'Failed source audit accepted');
                continue;
            }
            $q=$draft['questions'][0];
            guidedAssert(!isset($q['referenceKey']) && empty($q['verified']) &&
                $q['diagram']['params']===$spec['params'] && $q['diagram']['source']===$spec['id'] &&
                $q['diagram']['originalCrop']===$fallback['diagram'] && $q['diagram']['alt']===$spec['alt'],
                'Editable figure or original crop lost');
            if ($kind==='angles') {
                $copy=$q;
                unset($copy['sourceCheck']);
                guidedAssert(!stemStudioFillInventoryAngle($copy),'Angle was solved before source comparison');
                $copy=$q;
                $g=json_decode($copy['diagram']['params']['diagram'],true);
                $g['nodes']['ray1'][0]+=40;
                $copy['diagram']['params']['diagram']=json_encode($g);
                guidedAssert(!stemStudioFillInventoryAngle($copy),'Changed angle accepted');
            }
            stemStudioCompleteKeys($draft);
            $keyed=$draft['questions'][0];
            $value=$kind==='angles'?'72':'6';
            guidedAssert($keyed['type']==='number' && $keyed['number']===$value && $keyed['tolerance']==='0' &&
                !$keyed['verified'] && !$keyed['answerVerified'],'Key bypassed comparison or lost numeric rule');
            stemStudioCheckImportedAnswers($draft,['pages'=>[]],[1=>$path]);
            $item=$draft['questions'][0];
            $expected=$kind==='angles'?['page','cards','problems']:['page','cards','questions','problems'];
            if ($scenario==='mismatch') {
                guidedAssert(!$item['verified'] && !$item['answerVerified'] && $calls===$expected,'Mismatch accepted');
                continue;
            }
            guidedAssert($item['verified'] && $item['answerCheck']==='fields' && $calls===[...$expected,'pairs'],
                'Missing independent verification');
            $stored=json_decode(json_encode($item,JSON_THROW_ON_ERROR),true,64,JSON_THROW_ON_ERROR);
            $job=['state'=>'ready','fingerprint'=>'sample','draft'=>['questions'=>[$stored,$stored]]];
            guidedAssert(stemStudioReusableImport($job,'sample'),'Valid shared asset blocked reuse');
            $broken=$stored;
            $broken['diagram']['originalCrop']['id']='studio-'.str_repeat('0',64);
            $broken['answerSeal']=stemStudioAnswerSeal($broken);
            $job['draft']['questions'][1]=$broken;
            guidedAssert(!stemStudioReusableImport($job,'sample'),'Missing original crop accepted for reuse');
            $compiled=stemStudioCompileQuestion($stored,true);
            $student=stemStudioRender($DBH,$compiled,7,true,false);
            guidedAssert(!str_contains(json_encode($student),$stored['diagram']['originalCrop']['id']) &&
                !preg_match('/worksheetAngle|worksheetGraph|originalCrop/',json_encode($student)) &&
                str_contains($student['html'],$stored['diagram']['id']),'Original drawing exposed in student view');
            foreach ([$value,'','71','9'] as $attempt) {
                $_POST=['qn0'=>$attempt];
                $score=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
                $_POST=[];
                guidedAssert(empty($score['errors']) && (float)$score['raw'][0]===($attempt===$value?1.:0.),'Score changed');
            }
        }
    }
});

// Both native figures below render the same pixels. An authoring identifier
// can encode a solution without changing the student image.
$diagram=['nodes'=>['O'=>[125,125],'t'=>[225,125]],'segments'=>[['from'=>'O','to'=>'t']],
    'ellipses'=>[['center'=>'O','rx'=>100,'ry'=>100]],'labels'=>[['at'=>[172,110],'text'=>'9.6 in']]];
$figure=['id'=>'geometry-diagram','params'=>['width'=>250,'height'=>250,'font'=>'Sans','diagram'=>json_encode($diagram)]];
$id=stemStudioRenderFigure($figure);
$figure['params']['diagram']=str_replace('"O"','"privateKey_radius_4_8_in"',$figure['params']['diagram']);
guidedAssert($id===stemStudioRenderFigure($figure),'Node rename changed the student image');
$q=['type'=>'essay','prompt'=>'Find the radius.','diagram'=>['source'=>$figure['id'],'id'=>$id,'params'=>$figure['params']]];
$requests=[stemStudioKeyRequest($q,0),stemStudioBlindProblem($q,0)];
guidedAssert(!str_contains(json_encode($requests),'privateKey') && $requests[0]['figureRequired'] &&
    $requests[1]['imageRequired'] && stemStudioKeyImages([$q],[$requests[0]])===stemStudioKeyImages([$q],[$requests[1]]),
    'A solver received a hidden name or lost the student figure');
echo "$checks guided angles, line graphs, verification, scoring and privacy checks passed\n";
