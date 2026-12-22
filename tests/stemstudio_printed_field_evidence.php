<?php
// An independent reader may answer with the worksheet's own field caption.
// Exercise the real inventory, key application, comparison and learner scoring
// with an offline, deliberately overconfident comparison callback.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function captionCheck(bool $ok,string $what):void {
    global $checks;
    if (!$ok) throw new LogicException($what);
    ++$checks;
}
function captionQuestion(string $prompt,array $parts,array $answers,array $solutions,bool $accept,
        ?string $image=null,?array $attempt=null,bool $fromText=false): array {
    global $DBH;
    $row=compact('prompt','parts')+['kind'=>'none','box'=>[],'label'=>'1','owner'=>0,'directions'=>'','settings'=>'',
        'responses'=>array_fill(0,count($parts),['kind'=>'value','box'=>[]])];
    if ($fromText) {
        $source=['stem'=>$prompt."\n".implode('    ',$parts),'points'=>1,'kind'=>['Short'=>['sample'=>'']]];
        $doc=stemStudioConvertTrace(__DIR__,['pages'=>[['page'=>1,'warnings'=>[],'questions'=>[$source]]]],'Exercise');
        stemStudioPlanWorksheet($doc);
        $q=$doc['questions'][0];
        captionCheck(array_column($q['parts'],'prompt')===$parts &&
            array_column(stemStudioFieldRequests($q),'kind')===array_fill(0,count($parts),'response') &&
            !empty($q['sourceWarning']),'A pre-structured inventory masked a plain printed field');
        // Simulate a subsequent source audit confirming these boundaries only.
        unset($q['sourceWarning']);
    } else $q=stemStudioInventoryQuestion($row,1,'Exercise',null);
    if ($image) $q['diagram']=['id'=>$image,'alt'=>'Graph of position in metres against time in seconds.'];
    $q['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('d',64)];
    $fields=[];
    foreach ($answers as $i=>$answer) $fields[]=['field'=>$i+1,'type'=>'number','answer'=>$answer];
    stemStudioApplyFieldKeys($q,['type'=>'multipart','answer'=>'','fields'=>array_reverse($fields)],stemStudioPendingFields($q));
    captionCheck(array_column($q['parts'],'number')===$answers && !!stemStudioCheckableFields($q),'Not independent native fields');
    $plan=stemStudioBlindProblem($q,0);
    $plan['requestedFields']=stemStudioFieldRequests($q);
    captionCheck(!isset($plan['answers']) && ($plan['imageRequired']??false)===($image!==null),'Problem disclosure or missing art');
    $calls=0;
    $callback=static function(callable $unused) use ($plan,$solutions,&$calls):array {
        $compare=$calls++>0;
        $fields=[];
        foreach ($plan['requestedFields'] as $request) {
            $field=$request['field'];
            $fields[]=compact('field')+($compare?['verdict'=>'agree','check'=>'The numbers match the readings in each position.']:
                ['solution'=>$solutions[$field-1]]);
        }
        return stemStudioFieldResults(['results'=>[['index'=>0,'fields'=>array_reverse($fields)]]],[$plan],$compare);
    };
    $questions=[$q];
    stemStudioCheckFieldGroups($questions,[$plan],[],$callback);
    $doc=json_decode(json_encode(compact('questions'),JSON_THROW_ON_ERROR),true,32,JSON_THROW_ON_ERROR);
    $saved=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($doc))['questions'][0];
    $case=implode(' / ',$solutions);
    captionCheck($saved['parts']===$q['parts'] && $saved['verified']===$accept && $saved['answerVerified']===$accept &&
        isset($saved['answerSeal'])===$accept && $calls===($accept?2:1),'Unexpected approval or key change for '.$case);
    try { $compiled=stemStudioCompileQuestion($saved,true); }
    catch (InvalidArgumentException $e) {
        if ($accept || !str_contains($e->getMessage(),'approve')) throw $e;
        return $saved;
    }
    captionCheck($accept,'Unverified submission for '.$case);
    if ($image) {
        $render=stemStudioRender($DBH,$compiled,17,true,false);
        captionCheck(substr_count($render['html'],'/img/studio/'.$image.'.png')===1 &&
            !isset($render['jsparams']['ans']) && !str_contains($render['html'],$solutions[0]),'Figure or reference leak');
    }
    foreach ([$answers,...($attempt?[$attempt]:[])] as $posted) {
        foreach ($posted as $i=>$answer) $_POST['qn'.(1000+$i)]=$answer;
        try { $grade=stemStudioStandalone($DBH,$compiled,17,true)->scoreQuestion(0); }
        finally { $_POST=[]; }
        $expected=array_map(static fn($a,$b)=>(float)($a===$b),$answers,$posted);
        captionCheck(array_map('floatval',$grade['raw'])===$expected,'Incorrect native scores for '.$case);
    }
    return $saved;
}
$graph='Read the positions from the graph.';
$positions=['Position at 7 s: ____ m','Position at 10 s: [blank] m'];
$correct=['20','30'];
$blind=['Position at 7 s: 20 m','Position at 10 s: 30 m'];
$wrong=captionQuestion($graph,$positions,['30','30'],$blind,false,'motion-graphs');
$wrong['parts'][0]['number']='20';
$wrong['approved']=true;
captionCheck(stemStudioCompileQuestion($wrong,true)['points']===1,'Teacher cannot repair a held key');
captionQuestion($graph,$positions,$correct,$blind,true,'motion-graphs',['30','20']);
foreach ([
    'Position at 7 s = 2,000 cm'=>true,
    'Position at 7 s: 20 kg'=>false,
    'Position at 7 s: 20 cm'=>false,
    'Position at 7 s: 2.00 × 10^1 m'=>true,
    'Position at 7 s: 19.99 m'=>false,
    'Position at 7 s: (30 m)'=>false,
    'Position at 7 s: 20 m, read seven squares to the right.'=>true,
    'Position at 7 s: the graph rises to the 20 m mark.'=>true,
    'Position at 7 s: [blank]'=>false,
    'Position at 10 s: 20 m'=>false,
    'Position at 7 s: 20 m because the line intersects the grid there.'=>true,
    'Position at 7 s: 30 m because the line intersects the grid there.'=>false,
    'Position at 7 s: 30 m. That tick is above the axis.'=>false,
    'Position at 7 s: 30 m, from the y-axis.'=>false,
    'Position at 7 s: 30 m; read from the scale.'=>false,
    'Position at 7 s: 30 m (using the graph).'=>false,
    'Position at 7 s: 2,000 cm, from the plot.'=>true,
    'Position at 7 s: 2/100 km (same scale).'=>true,
    'Position at 7 s: 30 m − 10 m = 20 m'=>true,
    'Position at 7 s: 20 m because 30 − 10 = 20.'=>true,
    'Position at 10 s: 20 m because the line is here.'=>false,
    "Position at 7 s:\n30 m"=>false,
    "Position at 7 s:\n20 m"=>true,
    'position at 7 s: 30 m'=>false,
    'POSITION AT 7 S: 30 m'=>false,
    'POSITION AT 7 S: 20 m'=>true,
    'position at 10 s: 20 m'=>false,
    'Position at 7 s: 20 m (the next labelled tick is 25)'=>true,
    '**Position at 7 s:** 30 m'=>false,
    'Position  at  7 s : 30 m'=>false,
    'Position at 7 s = 0.02 km'=>true,
    'Position at 7 s = 2/100 km'=>true,
    'At seven seconds, the position is 20 m.'=>true,
    '20 m'=>true,
    '30 m'=>false
] as $reading=>$accept)
    captionQuestion($graph,$positions,$correct,[$reading,'30 m'],$accept,'motion-graphs');
$equal=['Left tray: ___ g','Right tray: ___ g'];
captionQuestion('Weigh the two trays.',$equal,['6','6'],['Left tray: 6 g','Right tray: 6 g'],true);
captionQuestion('Weigh the two trays.',$equal,['6','6'],['Right tray: 6 g','Left tray: 6 g'],false);
$lengths=['Actual length: ____ mm','Actual length: ____ μm'];
captionQuestion('Report both measurements.',$lengths,['0.2','200'],['Actual length: 200 μm','Actual length: 0.2 mm'],true);
captionQuestion('Report both measurements.',$lengths,['200','200'],['Actual length: 200 μm','Actual length: 0.2 mm'],false);
$triangle=['Interior angle C = ___°','exterior angle C = ____°'];
captionQuestion('Calculate both angles.',$triangle,['66','114'],['Interior angle C = 66°','exterior angle C = 114°'],true);
captionQuestion('Calculate both angles.',$triangle,['114','66'],['Interior angle C = 66°','exterior angle C = 114°'],false);
$flow=['Average speed: ___ m/s','Final speed: ___ m/s'];
captionQuestion('Calculate both rates.',$flow,['6','12'],['Average speed: 21.6 km/h','Final speed: 12 m/s'],true);
captionQuestion('Calculate both rates.',$flow,['6','12'],['Average speed: 12 km/h','Final speed: 12 m/s'],false);
// Preserve the original case of symbols that differ only by capitalization.
$letters=['Q = ___ mL','q = ___ mL'];
captionQuestion('Record the two volumes.',$letters,['3','3'],['Q: 3 mL','q: 3 mL'],true);
captionQuestion('Record the two volumes.',$letters,['3','3'],['q: 3 mL','Q: 3 mL'],false);
// A printed split has generic response addresses until a teacher changes it.
captionQuestion($graph,$positions,['30','30'],$blind,false,'motion-graphs',null,true);
captionQuestion($graph,$positions,$correct,['Position at 7 s: 2,000 cm','30 m'],true,'motion-graphs',['30','20'],true);
captionQuestion('Weigh the two trays.',$equal,['6','6'],['Right tray: 6 g','Left tray: 6 g'],false,null,null,true);
captionQuestion('Weigh the two trays.',$equal,['6','6'],['Left tray: 6 g','Right tray: 6 g'],true,null,null,true);
captionQuestion('Calculate both angles.',$triangle,['114','66'],['Interior angle C = 66°','exterior angle C = 114°'],false,null,null,true);
captionQuestion('Calculate both angles.',$triangle,['66','114'],['Interior angle C = 66°','exterior angle C = 114°'],true,null,null,true);
echo "$checks printed caption, independent owner, unit conversion, approval and native scoring checks passed\n";
