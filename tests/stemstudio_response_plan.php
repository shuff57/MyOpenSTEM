<?php
// Exercise the production reader, writer and verification code with synthetic
// pages and deliberately unordered providers. No credentials or network.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$tests=0;
function planCheck(bool $ok,string $reason): void {
    global $tests;
    if (!$ok) throw new LogicException($reason);
    $tests++;
}
class StemStudioModelRetry extends RuntimeException {public bool $throttled=true;}
function stemStudioModelReady(string $task): bool {return true;}
function stemStudioModelSettings(): array {
    global $mode;
    return ['document'=>['draft'=>['provider'=>'claude','model'=>'writer'],
        'hint'=>['provider'=>'claude','model'=>$mode==='same'?'writer':'solver']]];
}
function stemStudioModel($prompt,$input,$task,$schema,$images): array {
    global $runModel,$calls;
    $calls[]=[$input,$task];
    return $runModel($input,$task,$schema,$images,$prompt);
}
function planQuestion(array $replace=[]): array {
    $source=['label'=>'7','kind'=>'none','directions'=>'','prompt'=>'Refer to the measurements.',
        'settings'=>'','box'=>[],'owner'=>0,
        'parts'=>['b. Total number of samples','h. Identify the largest gas','v. Justify the result.'],
        'responses'=>[['kind'=>'value','box'=>[]],['kind'=>'label','box'=>[]],['kind'=>'written','box'=>[]]]];
    return stemStudioInventoryQuestion($replace+$source,3,'Sample',null)??[];
}
// The inventory can distinguish a single printed line asking for a pair
// from two independently marked blanks. Check both through the writer.
$pair=planQuestion(['prompt'=>'Consider two isotopes.',
    'parts'=>['a. How many protons and neutrons are in the first isotope? ___',
        'b. How many protons and neutrons are in the second isotope? ___'],
    'responses'=>array_fill(0,2,['kind'=>'written','box'=>[]])]);
$pending=stemStudioPendingFields($pair);
planCheck(array_column($pending,'field')===[1,2],'A single printed pair became two fields');
stemStudioApplyFieldKeys($pair,['type'=>'multipart','answer'=>'','fields'=>[
    ['field'=>2,'answer'=>'8 protons and 10 neutrons','type'=>'essay'],
    ['field'=>1,'answer'=>'8 protons and 8 neutrons','type'=>'essay']]],$pending);
planCheck(array_column($pair['parts'],'referenceKey')===['8 protons and 8 neutrons','8 protons and 10 neutrons'] &&
    array_column($pair['parts'],'type')===['essay','essay'],'Paired counts lost a value');
$separate=planQuestion(['prompt'=>'Complete the counts.',
    'parts'=>['a. Protons ___','b. Neutrons ___'],'responses'=>array_fill(0,2,['kind'=>'value','box'=>[]])]);
planCheck(count(stemStudioPendingFields($separate))===2,'Independently marked counts merged');
$q=planQuestion();
planCheck($q['type']==='multipart' && count($q['parts'])===3 && array_sum(array_column($q['parts'],'points'))===1.0,'Lost a task or point');
planCheck(array_column(stemStudioResponsePlan($q),'field')===[1,2,3],'Not ordinal fields');
planCheck(array_column(stemStudioResponsePlan($q),'kind')===['value','label','written'],'Dropped field types');
$boxes=[['kind'=>'label','box'=>[205,200,295,300]],['kind'=>'value','box'=>[705,700,795,800]]];
foreach ([
    ['responses'=>[]], ['owner'=>1], ['parts'=>['one','one','three']], ['parts'=>['one','two']],
    ['parts'=>['___ and ___','second','third']], ['parts'=>array_map('strval',range(1,13))],
    ['responses'=>[$boxes[0],$boxes[0],$boxes[1]]],
    ['responses'=>[$boxes[0],$boxes[1],['kind'=>'essay','box'=>[]]]],
    ['responses'=>[$boxes[0],$boxes[1],['kind'=>'label','box'=>[],'answer'=>'bad']]],
    ['responses'=>[$boxes[0],$boxes[1],['kind'=>'label','box'=>[1,20,3,10]]]],
    ['responses'=>[$boxes[0],$boxes[1],['kind'=>'label','box'=>[1,2,3,1001]]]],
    ['responses'=>[$boxes[0],$boxes[1],['kind'=>'label','box'=>[1,2,3.0,4]]]]
] as $i=>$bad) planCheck(!planQuestion($bad),'Unsafe source layout '.$i);
$prompts=array_map(fn($i)=>'Task '.$i,range(1,12));
$twelve=planQuestion(['parts'=>$prompts,'responses'=>array_fill(0,12,['kind'=>'label','box'=>[]])]);
planCheck(count($twelve['parts'])===12 && abs(array_sum(array_column($twelve['parts'],'points'))-1)<1e-8,'Twelve parts');
planCheck(stemStudioKeyedPart($twelve['parts'][0],'value','number','2',$twelve)['type']==='essay','Incompatible 12-part mix');
$printed=['type'=>'essay','prompt'=>"Find each angle.\nm∠7 = ___   m∠4 = ___\nm∠11 = ___",'points'=>2,'worksheetImport'=>true];
$inferred=$printed;
stemStudioPlanPrintedFields($inferred);
planCheck($inferred['type']==='multipart' && array_column($inferred['parts'],'prompt')===['m∠7 = ___','m∠4 = ___','m∠11 = ___'],'Mixed line order');
planCheck(!stemStudioSourceReady($inferred),'Unconfirmed split must be held');
foreach ([
    ['approved'=>true],['referenceKey'=>'0'],['referenceKey'=>'supplied'],['qid'=>9],['pin'=>['x'=>20,'y'=>10]],
    ['prompt'=>"___\n___"],['prompt'=>"A ___\nA ___"],['prompt'=>"A ___\nDirections\nB ___"],
    ['prompt'=>'Balance ___ H₂ + ___ O₂ → ___ H₂O'],['prompt'=>"a) ___\nb) ___\nChoose one."],
    ['prompt'=>"Explain your work.\nx ___\ny ___"],['prompt'=>'Size ___ in ___ minutes'],['worksheetImport'=>false]
] as $i=>$changed) {
    $row=$original=$changed+$printed;
    stemStudioPlanPrintedFields($row);
    planCheck($row===$original,'Ambiguous/edited printed structure '.$i);
}
$static=['id'=>'sample-plot','alt'=>'Unlabelled plot'];
$two=planQuestion(['parts'=>['First item','Second item'],'responses'=>$boxes]);
$two['diagram']=$static;
$two['responseLayout']['figureBox']=[100,100,900,900];
$two['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('b',64)];
$reply=['index'=>0,'type'=>'multipart','answer'=>'','fields'=>[
    ['field'=>2,'answer'=>'0','type'=>'number'],['field'=>1,'answer'=>'Helium','type'=>'label']]];
$keyed=$two;
stemStudioApplyFieldKeys($keyed,$reply,stemStudioPendingFields($keyed));
planCheck($keyed['parts'][1]['number']==='0' && $keyed['parts'][1]['tolerance']==='0','Exact zero');
planCheck($keyed['parts'][0]['blankanswer']==='Helium' && $keyed['parts'][0]['prompt']==='First item ___','Named field');
planCheck(array_column($keyed['parts'],'pin')===[['x'=>18.75,'y'=>18.75],['x'=>81.25,'y'=>81.25]],'Original crop coordinates');
stemStudioRecordCheck($keyed,'blind');
planCheck(!$keyed['verified'] && !isset($keyed['sourceCheck']) && !stemStudioCheckableFields($keyed),'Machine pins need a teacher');
foreach (['overlap','outside','empty','redraw','owner','partial','pin','approved'] as $bad) {
    $row=$two;
    if ($bad==='overlap') $row['responseLayout']['fields'][1]['box']=[216,200,300,300];
    if ($bad==='outside') $row['responseLayout']['fields'][1]['box']=[20,25,60,75];
    if ($bad==='empty') $row['responseLayout']['fields'][1]['box']=[];
    if ($bad==='redraw') $row['diagram']['source']='geometry-diagram';
    if ($bad==='owner') $row['responseLayout']['owner']=2;
    if ($bad==='pin') $row['pin']=['x'=>1,'y'=>2];
    if ($bad==='approved') $row['approved']=true;
    $r=$reply;
    if ($bad==='partial') array_pop($r['fields']);
    stemStudioApplyFieldKeys($row,$r,stemStudioPendingFields($row));
    planCheck(!array_column($row['parts'],'pin'),'Unexpected automatic placement '.$bad);
}
foreach (['wrong','repeated','string','out-of-range','extra','malformed','unknown','combined','markup'] as $bad) {
    $row=$two;
    $r=$reply;
    switch ($bad) {
        case 'wrong': $r['type']='essay'; break;
        case 'repeated': $r['fields'][]=$r['fields'][0]; break;
        case 'string': $r['fields'][0]['field']='2'; break;
        case 'out-of-range': $r['fields'][1]['field']=3; break;
        case 'extra': $r['fields'][1]['approved']=true; break;
        case 'malformed': $r['fields'][1]='garbage'; break;
        case 'unknown': $r['fields'][1]['answer']='?'; break;
        case 'combined': $r['answer']='one key'; break;
        case 'markup': $r['fields'][1]['answer']='[{"kind":{},"stem":"bad"}]'; break;
    }
    stemStudioApplyFieldKeys($row,$r,stemStudioPendingFields($row));
    planCheck(stemStudioNeedsReference($row) && !isset($row['parts'][0]['pin']),'Malformed writer '.$bad);
}
$runModel=function($input,$task,$schema) {
    global $calls;
    planCheck($task==='draft' && in_array('fields',$schema['properties']['keys']['items']['required'],true),'Writer schema');
    planCheck(!str_contains(json_encode($input),'PRIVATE'),'Writer saw an existing key');
    $request=$input['questions'][0];
    planCheck(array_column($request['requestedFields'],'field')===(count($calls)===1?[1,3]:[3]),'Retry included a completed field');
    $fields=count($calls)===1 ? [['field'=>1,'answer'=>'0','type'=>'number']] :
        [['field'=>3,'answer'=>'PRIVATE evidence for the result','type'=>'essay']];
    return ['keys'=>[['index'=>0,'answer'=>'','type'=>'multipart','fields'=>$fields]]];
};
$calls=[];
$pending=$q;
$pending['parts'][1]['referenceKey']='PRIVATE given answer';
$draft=['questions'=>[$pending],'reviewNotes'=>''];
stemStudioCompleteKeys($draft);
$done=$draft['questions'][0];
planCheck(count($calls)===2 && !stemStudioNeedsReference($done) && !isset($done['referenceKey']),'Completion by address');
planCheck($done['parts'][1]['referenceKey']==='PRIVATE given answer' && $done['parts'][0]['number']==='0','Existing answer overwritten');
planCheck($draft['reviewNotes']==='' && stemStudioCheckableFields($done)!==null,'Good field eligibility');

$runModel=function($input,$task,$schema) {
    global $mode;
    $compare=$task==='draft';
    if ($mode==='timeout') throw new RuntimeException('Timed out');
    if ($mode==='throttle') throw new StemStudioModelRetry();
    planCheck(($schema['properties']['results']['items']['required']??[])===['index','fields'],'Field schema');
    if (!$compare) planCheck(!preg_match('/PRIVATE|answerSeal|sourceLabel|proposed|independent|rubric|solution/',json_encode($input)),'Blind input contained a key');
    $rows=[];
    foreach ($input[$compare?'pairs':'problems'] as $p) {
        $fields=[];
        foreach ($p['requestedFields'] as $slot) {
            $id=$slot['field'];
            // The mixed example has a zero in field 1. In the long
            // table the printed row number is also its answer.
            $solution=isset($slot['column'])?(string)$id:($id===1?'0':'Independent work for '.$id);
            if ($compare) {
                planCheck($slot['independent']===$solution && isset($slot['proposed']['answer']),'Evidence aligned to the wrong field');
                $fields[]=['field'=>$id,'verdict'=>'agree','check'=>'The stated facts match the given task and requested quantity.'];
            } else $fields[]=['field'=>$id,'solution'=>($mode==='no-result'?'Independent work for '.$id:$solution)];
        }
        if ($compare) {
            if ($mode==='conflict') $fields[0]['verdict']='disagree';
            if ($mode==='uncertain') $fields[0]['check']='The heading is unclear in this figure.';
            if ($mode==='thin') $fields[0]['check']='Looks good';
            if ($mode==='wrong-position') $fields[0]['field']=400;
            if ($mode==='one-missed' && $fields[0]['field']===17) array_pop($fields);
            if ($mode==='dup-compare') $fields[0]=$fields[1];
        } else {
            if ($mode==='duplicate') $fields[0]=$fields[1];
            if ($mode==='invalid') $fields[0]['field']='1';
            if ($mode==='incomplete') array_pop($fields);
            if ($mode==='unknown') $fields[1]['solution']='?';
            if ($mode==='extra') $fields[]=['field'=>999,'solution'=>'Independent work for 999'];
        }
        $rows[]=['index'=>$p['index'],'fields'=>array_reverse($fields)];
    }
    if ($mode==='extra-row') $rows[]=['index'=>700,'fields'=>[]];
    return ['results'=>array_reverse($rows)];
};
function auditPlans($questions) {
    global $calls;
    $calls=[];
    $draft=['questions'=>$questions];
    stemStudioCheckImportedAnswers($draft,['pages'=>[]],[]);
    return $draft['questions'];
}
foreach (['timeout','throttle','same','conflict','uncertain','thin','duplicate','invalid','incomplete','no-result',
    'wrong-position','extra','extra-row','dup-compare','unknown'] as $mode) {
    $result=auditPlans([$done]);
    planCheck(empty($result[0]['verified']) && !isset($result[0]['answerSeal']),'Unsafe approval '.$mode);
    if ($mode==='throttle' || $mode==='same') planCheck(count($calls)===($mode==='same'?0:1),'Unnecessary retry');
}
$mode='valid';
$warned=$done+['sourceWarning'=>'Check the prompt.'];
[$checked,$review]=auditPlans([$done,$warned]);
planCheck($checked['verified'] && $checked['answerCheck']==='fields' && !$review['verified'] && $review['answerVerified'],'Source and field results conflated');
planCheck(stemStudioVerification(json_decode(json_encode($checked),true))!==null,'Autosave signature lost');
planCheck(str_contains(stemStudioProposedKey($checked),'PRIVATE given answer'),'Source comparison missing checked fields');
foreach (['answer','order','prompt','layout','seal'] as $edit) {
    $item=$checked;
    if ($edit==='answer') $item['parts'][0]['number']='1';
    if ($edit==='order') $item['parts']=array_reverse($item['parts']);
    if ($edit==='prompt') $item['parts'][2]['prompt']='Edited';
    if ($edit==='layout') $item['responseLayout']['owner']=1;
    if ($edit==='seal') $item['answerSeal']='new';
    planCheck(!stemStudioVerification($item),'Edited check remained valid '.$edit);
}
foreach (['nested','optional','missing','combined','owner','drawing','accepted','tolerance','missing-figure','manual'] as $case) {
    $row=$done;
    if ($case==='nested') $row['parts'][0]['diagram']=$static;
    if ($case==='optional') $row['prompt']='Choose one of the following';
    if ($case==='missing') unset($row['parts'][2]['referenceKey']);
    if ($case==='combined') $row['referenceKey']='one shared reference';
    if ($case==='owner') $row['responseLayout']['owner']=4;
    if ($case==='drawing') $row['responseLayout']['fields'][0]['kind']='drawing';
    if ($case==='accepted') $row['approved']=true;
    if ($case==='tolerance') $row['parts'][0]['tolerance']='2';
    if ($case==='missing-figure') $row['responseLayout']['figureBox']=[1,2,3,4];
    if ($case==='manual') $row['parts'][1]['rubric']='manual';
    auditPlans([$row]);
    planCheck(!$calls,'Ineligible response sent to models '.$case);
}
$plan=$questions=[];
foreach (range(0,9) as $i) {
    $plan[]=['index'=>$i,'imageRequired'=>true];
    $questions[]=['diagram'=>['id'=>'sample-plot']];
}
planCheck(count(stemStudioProblemGroups($plan,10,$questions))===1,'A shared image was billed as ten different images');
planCheck(count(stemStudioProblemGroups($plan,10))===3,'Distinct image cap lost');
planCheck(count(stemStudioProblemGroups($plan,1,$questions))===10,'Singleton retry grouped');
$grid=['type'=>'essay','points'=>1,'worksheetImport'=>true,'prompt'=>"Complete the table.\nItem | Total\n".
    implode("\n",array_map(fn($i)=>"Task $i | ___",range(1,23))),'tableCells'=>array_map('strval',range(1,23))];
$table=stemStudioSourceResponseTable($grid['prompt']);
$grid['referenceKey']=stemStudioTableReference($table,$grid['tableCells']);
$mode='one-missed';
[$partial]=auditPlans([$grid]);
planCheck(!isset($partial['answerCheck']) && count($calls)===4,'Partial table approved');
$mode='valid';
[$full]=auditPlans([$grid]);
planCheck($full['verified'] && count($calls)===4 && count($calls[0][0]['problems'][0]['requestedFields'])===16,'Bounded field checks');
$draft=['questions'=>[$full]];
stemStudioApplyTableKeys($draft);
planCheck($draft['questions'][0]['verified'] && count(stemStudioTableAnswerCells($draft['questions'][0]))===23,'Cell check lost on table promotion');
function inventoryFixture(string $prompt,string $kind,array $box=[]): array {
    $row=['label'=>'3','directions'=>'','prompt'=>$prompt,'kind'=>'none','parts'=>[],
        'settings'=>'','owner'=>0,'box'=>[],'responses'=>[['kind'=>$kind,'box'=>$box]]];
    $q=stemStudioInventoryQuestion($row,4,'Private origin',null);
    $q['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('1',64)];
    if ($box) {
        $q['diagram']=['id'=>'cell-diagram','alt'=>'Cell'];
        $q['responseLayout']['figureBox']=[100,100,900,900];
    }
    return $q;
}
$single=inventoryFixture('Identify the indicated cell structure ___','label',[180,240,420,400]);
$calls=[];
$runModel=function($input,$task,$schema,$images,$prompt) {
    planCheck(isset($input['questions'][0]['response']) && str_contains($prompt,'type label'),'No label instructions');
    planCheck(in_array('label',$schema['properties']['keys']['items']['properties']['type']['enum'],true),'No label type');
    planCheck(!str_contains(json_encode($input),'Private origin') && count($images)===2,'Private source or missing crop');
    return ['keys'=>[['index'=>0,'type'=>'label','answer'=>'Nucleus']]];
};
$d=['questions'=>[$single],'reviewNotes'=>''];
stemStudioCompleteKeys($d);
$q=$d['questions'][0];
planCheck(count($calls)===1 && $q['type']==='string' && $q['blankanswer']==='Nucleus','Single label writer');
$number=inventoryFixture('Use the given information. Result ___','value');
stemStudioApplySingleResponse($number,'number','12');
$label=inventoryFixture('Name this chemical element. Write its chemical symbol ___','label');
stemStudioApplySingleResponse($label,'label','Co');
foreach ([[$number,'12.00',true],[$number,'12.01',false],[$label,'Co',true],[$label,'CO',false]] as [$candidate,$other,$pass]) {
    $calls=[];
    $runModel=function($input) use($other) {
        $compare=isset($input['pairs']);
        if (!$compare) planCheck(!preg_match('/blankanswer|Private origin|proposed|answerSeal|answerCheck/',json_encode($input)),'Blind leak');
        $entry=$compare ? ['verdict'=>'agree','check'=>'The requested quantity and the result agree exactly.'] : ['solution'=>$other];
        return ['results'=>[['index'=>0,'fields'=>[['field'=>1]+$entry]]]];
    };
    $d=['questions'=>[$candidate]];
    stemStudioCheckImportedAnswers($d,['pages'=>[]],[]);
    $checked=$d['questions'][0];
    planCheck(count($calls)===($pass?2:1) && !empty($checked['verified'])===$pass,'Independent mismatch veto');
    if ($pass) planCheck(!empty(stemStudioProposedKey($checked)),'Missing source audit key');
}
$prompts=['a. 7 + 5 = ___','b. -3 × 4 = ___','c. 0 ÷ 2 = ___','d. 7 − 3 = ___'];
$fields=array_fill(0,4,['kind'=>'value','box'=>[]]);
$base=stemStudioInventoryQuestion(['label'=>'5','prompt'=>'Calculate each.','directions'=>'','kind'=>'none','owner'=>0,
    'box'=>[],'settings'=>'','parts'=>$prompts,'responses'=>$fields],1,'Arithmetic',null);
$base['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('a',64)];
$calls=[];
$runModel=static function(){throw new LogicException('Unexpected model call for local arithmetic');};
$d=['questions'=>[$base],'reviewNotes'=>''];
stemStudioCompleteKeys($d);
stemStudioCheckImportedAnswers($d,['pages'=>[]],[]);
$arithmetic=$d['questions'][0];
planCheck(!$calls && $arithmetic['verified'] && $arithmetic['answerCheck']==='arithmetic-fields','Local arithmetic pass');
echo "$tests response planning, private field generation and blind verification checks passed\n";
