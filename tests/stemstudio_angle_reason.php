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
function reasonAssert(bool $ok,string $why): void {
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
    global $entry,$scenario,$calls;
    $op=array_key_first($input);
    $calls[]=$op;
    $credit=['total'=>'3','parts'=>['1','2']];
    if ($op==='page') return ['results'=>[$entry+compact('credit')]];
    if ($op==='cards') {
        reasonAssert(count($images)>=3 && $input['cards'][0]['parts']===$entry['parts'],'Missing image or changed parts');
        return ['results'=>[['index'=>0,'supported'=>true,'matches'=>true,'clean'=>true,'responseCount'=>2,
            'credit'=>$credit,'angleSource'=>['label'=>'3','basis'=>$scenario==='square'?'square':'line',
            'scope'=>'item','direction'=>''],'evidence'=>'The two adjacent sectors share a continuous straight baseline.']]];
    }
    reasonAssert($images && !preg_match('/worksheetAngle|originalCrop|answerSeal/',json_encode($input)),'Solver saw hidden data');
    $reason='Adjacent angles on a straight line sum to 180 degrees.';
    $value=$scenario==='wrong'?'114':'113';
    if ($op==='questions') {
        reasonAssert(array_column($input['questions'][0]['requestedFields'],'field')===[1,2],'Wrong key addresses');
        return ['keys'=>[['index'=>0,'answer'=>'','type'=>'multipart','fields'=>[
            ['field'=>2,'type'=>'essay','answer'=>$reason],['field'=>1,'type'=>'number','answer'=>$value]]]]];
    }
    if ($op==='problems') {
        reasonAssert(!str_contains(json_encode($input),$reason),'Blind solver saw reason');
        $fields=[['field'=>1,'solution'=>$scenario==='disagree'?'115':$value],['field'=>2,'solution'=>$reason]];
    } else {
        reasonAssert($op==='pairs','Unexpected model stage');
        $fields=[['field'=>1,'verdict'=>'agree','check'=>'Compared the labelled angle and remaining value.'],
            ['field'=>2,'verdict'=>'agree','check'=>'Both explanations identify a straight line and its angle sum.']];
    }
    return ['results'=>[['index'=>0,'fields'=>$fields]]];
}
$settings=['kind'=>'straight','evidence'=>'line','variable'=>'p','position'=>0,'start'=>4,'clockwise'=>true,'givens'=>[67]];
$entry=['kind'=>'angles','index'=>0,'label'=>'3','box'=>[8,8,992,992],'owner'=>0,'directions'=>'',
    'prompt'=>'Diagram not drawn to scale.',
    'parts'=>['(i) Find the angle marked p. ___°','(ii) Give a reason for your answer. ___'],
    'responses'=>[['kind'=>'value','box'=>[]],['kind'=>'written','box'=>[]]],'settings'=>json_encode($settings)];
$source=['type'=>'essay','prompt'=>'Find angle p.','responseLayout'=>['owner'=>0,'fields'=>[$entry['responses'][0]]]];
$spec=stemStudioInventoryAngles($settings,$source);
$plan=['type'=>'multipart','prompt'=>'Diagram not drawn accurately','parts'=>stemStudioPlanWrittenParts($entry['parts'],3),
    'responseLayout'=>['fields'=>$entry['responses'],'owner'=>0]];
$plan['parts'][0]['prompt']='(i) Work out the size of the angle marked p. ___°';
foreach ([['kind'=>'point','givens'=>[121,'square'],'evidence'=>'full-turn'],
    ['kind'=>'right','givens'=>[35],'evidence'=>'square'],[]] as $change) {
    $setting=$change+$settings;
    reasonAssert(stemStudioInventoryAngles($setting,$plan)===stemStudioInventoryAngles($setting,$source) &&
        stemStudioInventoryAngles($setting,$plan)!==null,'Two-part drawing differs from the same one-part fan');
    reasonAssert(!stemStudioInventoryAngles(['evidence'=>'printed']+$setting,$plan),'Disclaimer used as a premise');
}
foreach (['unknown','nested','second value','mark','disclaimer','units','scope','heading','owner','unmatched','position','givens'] as $case) {
    $bad=$plan;
    $setting=$settings;
    switch ($case) {
        case 'unknown': $bad['parts'][0]['prompt']='(i) Work out angle p and q.'; break;
        case 'nested': $bad['parts'][]=$bad['parts'][1]; break;
        case 'second value': $bad['responseLayout']['fields'][1]['kind']='value'; break;
        case 'mark': $setting['evidence']='square'; break;
        case 'disclaimer': $bad['prompt']='Diagram not drawn accurately. Assume that the rays are perpendicular.'; break;
        case 'units': $bad['parts'][0]['prompt']='(i) Find angle p in radians.'; break;
        case 'scope': $bad['parts'][1]['prompt']='(ii) Give a reason and calculate the other angle.'; break;
        case 'heading': $bad['prompt']='Angles on straight lines and around a point'; break;
        case 'owner': $bad['responseLayout']['owner']=1; break;
        case 'unmatched': $bad['parts'][1]['prompt']='(b) Explain your answer.'; break;
        case 'position': $bad['responseLayout']['fields'][0]['box']=[250,300,400,450]; break;
        case 'givens': $bad['prompt']='Diagram: 89°, p, straight line.'; break;
    }
    reasonAssert(!stemStudioInventoryAngles($setting,$bad),"Unsafe inventory: $case");
}
stemStudioWorkspace(function($dir) use ($settings,$spec) {
    global $entry,$calls,$scenario,$DBH;
    $path="$dir/original.png";
    file_put_contents($path,stemStudioRenderPng($spec));
    foreach (['square','disagree','wrong','success'] as $scenario) {
        $calls=[];
        $draft=stemStudioInventoryPage($path,1,'Angles',true);
        $q=$draft['questions'][0];
        if ($scenario==='square') {
            reasonAssert(!empty($q['sourceWarning']) && !isset($q['sourceCheck']) && !isset($q['diagram']['source']) &&
                !empty($q['diagram']['id']),'Audit conflict did not restore source crop');
            continue;
        }
        reasonAssert($q['diagram']['params']===$spec['params'] && !empty($q['diagram']['originalCrop']['id']) &&
            $q['sourceCheck']['angleBasis']==='line' && !stemStudioFillInventoryAngle($q),'Source or response plan changed');
        stemStudioCompleteKeys($draft);
        stemStudioCheckImportedAnswers($draft,['pages'=>[]],[1=>$path]);
        $q=stemStudioNormalizeDraft($draft)['questions'][0];
        reasonAssert(array_column($q['parts'],'type')===['number','essay'] &&
            array_column($q['parts'],'points')==[1,2] && $q['points']===3,'Grading or weights changed');
        if ($scenario!=='success') {
            reasonAssert(empty($q['verified']),'Inconsistent key verified');
            continue;
        }
        reasonAssert($q['verified'] && $calls===['page','cards','questions','problems','pairs'],'Independent verification failed');
        $compiled=stemStudioCompileQuestion($q,true);
        $student=stemStudioRender($DBH,$compiled,7,true,false);
        reasonAssert(!str_contains(json_encode($student),$q['diagram']['originalCrop']['id']) &&
            !str_contains(json_encode($student),$q['parts'][1]['referenceKey']),'Private data exposed');
        foreach (['113'=>1,'114'=>0] as $attempt=>$score) {
            $_POST=['qn1000'=>(string)$attempt,'qn1001'=>'My reason'];
            $result=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
            $_POST=[];
            reasonAssert(!$result['errors'] && $result['raw']==[$score,-2],'Changed scoring');
        }
        foreach (['value','letter','extra','reason','owner','basis','crop','ray'] as $change) {
            $bad=$q;
            switch ($change) {
                case 'value': $bad['parts'][0]['number']='114'; break;
                case 'letter': $bad['parts'][0]['prompt']='(i) Find angle q.'; break;
                case 'extra': $bad['parts'][]=$q['parts'][1]; break;
                case 'reason': $bad['parts'][1]['prompt']='(ii) Find the other angle.'; break;
                case 'owner': $bad['responseLayout']['owner']=1; break;
                case 'basis': $bad['sourceCheck']['angleBasis']='square'; break;
                case 'crop': unset($bad['diagram']['originalCrop']); break;
                case 'ray':
                    $drawing=json_decode($bad['diagram']['params']['diagram'],true);
                    $drawing['nodes']['ray1'][0]+=40;
                    $bad['diagram']['params']['diagram']=json_encode($drawing);
            }
            $bad['approved']=true;
            stemStudioUpdateVerification($bad);
            reasonAssert(empty($bad['approved']) && empty($bad['verified']),"Stale approval: $change");
            try { stemStudioCheckAngleRedraw($bad); throw new LogicException("Accepted $change"); }
            catch (InvalidArgumentException $e) {}
        }
    }
});
echo "$checks angle and written reason checks passed\n";
