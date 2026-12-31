<?php
// Run php tests/stemstudio_verified_guides.php. The readers are local
// doubles. Exercise the real proof, compilation and reload boundaries.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
$CFG['GEN']=['filesigsecret'=>[random_bytes(32)],'stem_worksheet_cheaper_key_file'=>'unused'];
StemStudioWorksheetModels::$active=true;
function stemStudioText($text,$limit,$required=false) {
    if (!is_string($text) || mb_strlen($text)>$limit || ($required && !trim($text))) throw new LogicException('Bad text');
    return trim($text);
}
function guideCheck(bool $ok,string $reason): void {
    if (!$ok) throw new LogicException($reason);
}
// A closed first row can be joined only with a complete ordered remainder.
$guideClass=new ReflectionClass(StemStudioGuideReview::class);
$solve=$guideClass->getConstant('SOLVE');
$audit=$guideClass->getConstant('AUDIT');
$tasks=['problems'=>[['index'=>1,'fields'=>[1]],['index'=>4,'fields'=>[1]]]];
$first='{"results":[{"index":1,"fields":[{"field":1,"status":"example","answer":"A","basis":"a"}]}]}';
$next=',{"index":4,"fields":[{"field":1,"status":"limited","answer":"B","basis":"b"}]}]}';
$repair=StemStudioGuideReview::completeRows($solve,$tasks,$first.$next);
guideCheck($repair===json_decode(substr($first,0,-2).$next,true),'Valid rows lost after premature closing pair');
guideCheck(!StemStudioGuideReview::completeRows($audit,$tasks,$first.$next),'Repaired a review verdict');
$third=str_replace('"index":4','"index":5',$next);
$three=['problems'=>[...$tasks['problems'],['index'=>5,'fields'=>[1]]]];
guideCheck(StemStudioGuideReview::completeRows($solve,$three,$first.$next.$third)===
    json_decode(substr($first,0,-2).substr($next,0,-2).$third,true),'Ordered rows lost after repeated closures');
guideCheck(!StemStudioGuideReview::completeRows($solve,$three,$first.$third.$next),'Accepted reordered rows');
foreach ([$first,$next,substr($first.$next,0,-1),$first.$next.'x',$first.$next.$next,
    str_replace('"index":4','"index":1',$first.$next),str_replace('"field":1','"field":2',$first.$next),
    str_replace('"answer":"A"','"answer":"X","answer":"A"',$first.$next),
    str_replace('"basis":"b"','"basis":null',$first.$next)] as $bad)
    guideCheck(!StemStudioGuideReview::completeRows($solve,$tasks,$bad),'Accepted an incomplete or contradictory reply');

function stemStudioModelReady($role='draft'): bool { return true; }
function stemStudioModelSettings(): array { return ['document'=>StemStudioWorksheetModels::models()]; }
function stemStudioModel($instruction,$input,$role,$schema,$images=null): array {
    global $case,$calls,$pageHash,$draft,$active,$peak,$spellings;
    if (str_starts_with($case,'overlap')) {
        $peak=max($peak,++$active);
        $curl=curl_init('file://'.__FILE__);
        curl_setopt($curl,CURLOPT_RETURNTRANSFER,true);
        guideCheck(StemStudioParallel::send($curl)===file_get_contents(__FILE__),'Wrong local response');
        --$active;
        if (isset($input['cells'])) {
            ++$spellings;
            if ($case==='overlap-change') $draft['questions'][0]['prompt']='Draw a square.';
            return ['results'=>[['index'=>0,'variants'=>[]]]];
        }
    }
    $q=$input['problems'][0];
    $calls++;
    $audit=isset($q['blind']);
    guideCheck($calls===($audit?2:1) && count($input['problems'])===1,'Unexpected request');
    if (!$audit) {
        guideCheck(!$images && !preg_match('/private|referenceKey|alternates|answerSeal/i',json_encode($q)),
            'Sent private key or scanned page to blind solver');
    } else {
        guideCheck(hash('sha256',base64_decode($images[1]['source']['data']))===$pageHash &&
            str_contains($q['fields'][0]['answer'],'PRIVATE') && isset($q['blind'][0]['basis']),
            'Auditor missing page, proposed key or independent work');
    }
    $fields=[];
    foreach ($q['fields'] as $i=>$part) {
        $field=['field'=>$i+1];
        if ($audit) {
            $field+=['verdict'=>'agree','check'=>'The sketch shows three sides with the requested labels.'];
            if ($case==='different') $field['verdict']='disagree';
            if ($case==='vague') $field['check']='yes';
            if ($case==='unclear') $field['check']='The printed diagram is unclear.';
            if ($case==='reordered') $field['field']++;
        } else {
            $field+=['status'=>'example','answer'=>'Draw three connected segments and label the corners.',
                'basis'=>'A triangle has three edges and three vertices.'];
            if ($case==='missing' || $case==='overlap-failed') continue;
            if ($case==='empty') $field['basis']='';
        }
        $fields[]=$field;
    }
    return ['results'=>[['index'=>$q['index'],'fields'=>$fields,'source'=>$case==='page'?'disagree':'agree',
        'evidence'=>'The triangle task and all requested labels are on this page.']]];
}
function guideLayout(string ...$kinds): array {
    return ['owner'=>0,'figureBox'=>[],'fields'=>array_map(fn($k)=>['kind'=>$k,'box'=>[]],$kinds)];
}
$file=tempnam(sys_get_temp_dir(),'guide-');
try {
    $img=imagecreatetruecolor(200,150);
    imagefill($img,0,0,imagecolorallocate($img,255,255,255));
    imagestring($img,3,10,10,'Draw a triangle.',0);
    imagepng($img,$file);
    $pageHash=hash_file('sha256',$file);
    $base=['worksheetImport'=>true,'title'=>'Question 1','sourcePage'=>1,'sourceLabel'=>'Practice',
        'sourceCheck'=>['version'=>1,'pageHash'=>$pageHash],'points'=>3];
    $draw=$base+['type'=>'essay','prompt'=>'Draw a triangle.','referenceKey'=>'PRIVATE: three straight sides.',
        'responseLayout'=>guideLayout('drawing')];
    foreach (['Describe the diagram.','Explain your answer. Draw a triangle.',
        'Draw a diagram and write an equation.','Do not draw a triangle.','Use the graph to find a point.',
        'Sketch a curve or calculate the intercept.'] as $text)
        guideCheck(!stemStudioStudentDrawing($text),'Lost a written task');
    foreach (['approved'=>true,'verified'=>true,'answerVerified'=>true,'answerSeal'=>'old','qid'=>5] as $k=>$v) {
        $q=$draw+[$k=>$v];
        stemStudioFreshDrawingResponses($q);
        guideCheck(!isset($q['sketch']),'Rewrote an existing draft');
    }
    stemStudioFreshDrawingResponses($draw);
    guideCheck(($draw['sketch']??null)===['mode'=>'freehand'] && stemStudioGuideFields($draw)[0]['format']==='sketch',
        'No student sketch or incorrect field plan');
    foreach (['success'=>2,'different'=>2,'vague'=>2,'page'=>2,'unclear'=>2,'reordered'=>2,'missing'=>1,
        'empty'=>1,'changed'=>0,'small'=>0,'stopped'=>0,'expired'=>0,'replay'=>0] as $case=>$expected) {
        $budget=StemStudioWorksheetModels::$importBudget=new StemStudioImportBudget();
        $calls=0;
        $reader=new StemStudioGuideReview();
        if ($case!=='replay') $reader->capture([$file],1);
        $draft=['questions'=>[$draw]];
        if ($case==='changed') $draft['questions'][0]['sourceCheck']['pageHash']=str_repeat('b',64);
        if ($case==='small') $budget->checks=1;
        if ($case==='expired') $budget->deadline=microtime(true)-1;
        if ($case==='stopped') $budget->stopped=true;
        $before=$draft;
        $room=$budget->checks;
        $reader->finish($draft,[]);
        guideCheck($calls===$expected && $room-$budget->checks===$calls,"Wrong request count on $case ($calls)");
        if ($case!=='success') {
            guideCheck($draft===$before,"Accepted incomplete or conflicting evidence on $case");
            continue;
        }
        $q=json_decode(json_encode($draft['questions'][0],JSON_THROW_ON_ERROR),true);
        guideCheck(!empty($q['verified']) && !empty($q['answerVerified']) && empty($q['approved']) &&
            stemStudioGuideReceipt($q) && stemStudioVerification($q)!==null,'Failed to verify the teacher guide');
        foreach (['type'=>'string','prompt'=>'Draw a square.','referenceKey'=>'Different guide','sourcePage'=>2,
            'points'=>4,'sketch'=>[],'responseLayout'=>guideLayout('written'),'sourceCheck'=>[]] as $key=>$value) {
            $edit=array_replace($q,[$key=>$value]);
            guideCheck(!stemStudioGuideReceipt($edit) && stemStudioVerification($edit)===null,"Stale $key");
        }
    }
    foreach (['overlap','overlap-change','overlap-failed'] as $case) {
        $budget=StemStudioWorksheetModels::$importBudget=new StemStudioImportBudget();
        $budget->checks=3;
        $budget->deadline=microtime(true)+400;
        $peak=$active=$calls=$spellings=0;
        $reader=new StemStudioGuideReview();
        $reader->capture([$file],1);
        $draft=['questions'=>[$draw,$base+['type'=>'string','prompt'=>'Name the plant organ that absorbs water. ___',
            'blankanswer'=>'root','responseLayout'=>guideLayout('label')]]];
        $reader->finish($draft,[]);
        guideCheck($peak===2 && !$active && $spellings===1 && $budget->writers===11,'No spelling overlap: '.$case);
        guideCheck($calls===($case==='overlap'?2:1) && $budget->checks===3-$calls,'Repeated blind request: '.$case);
        guideCheck(stemStudioGuideReceipt($draft['questions'][0])===($case==='overlap'),'Wrong verdict: '.$case);
    }
    // A packet of sketches can compare its already transcribed pages
    // alongside the blind guide read. A page pending a separate source
    // audit must wait. Neither path may run the same solve twice.
    foreach ([false,true] as $pending) {
        $case='overlap-packet';
        $budget=StemStudioWorksheetModels::$importBudget=new StemStudioImportBudget();
        $budget->deadline=microtime(true)+400;
        $peak=$active=$calls=$spellings=0;
        $reader=new StemStudioGuideReview();
        $reader->capture([$file,$file],1);
        $draft=['questions'=>[$draw]];
        $tasks=$observed=[];
        foreach ([1,2] as $page) $tasks[]=static function() use ($page,&$observed,&$active) {
            $observed[$page]=$active;
        };
        $solved=null;
        $receipts=[];
        $trace=['pages'=>$pending?[['items'=>[],'questions'=>[$draw]]]:[]];
        stemStudioCheckImportedAnswers($draft,$trace,[1=>$file,2=>$file],
            $solved,null,$tasks,$receipts,$reader);
        guideCheck($pending?$observed===[]:$observed===[1=>1,2=>1],'Unexpected sketch page schedule: '.json_encode($observed));
        $reader->finish($draft,[]);
        guideCheck($calls===2 && !$active && stemStudioGuideReceipt($draft['questions'][0]),'Repeated or lost packet guide');
    }
} finally {
    unlink($file);
}
$sheet=$draw;
$comparison=['points'=>2]+$base+['type'=>'multipart','prompt'=>'Use the graph. Show your work.','parts'=>[
    ['type'=>'essay','prompt'=>'What is the current in amperes?','points'=>1,'referenceKey'=>'40 A'],
    ['type'=>'essay','prompt'=>'Classify the point.','points'=>1,'referenceKey'=>'Outside']]];
$answers=[['field'=>1,'status'=>'definite','answer'=>'40 A','basis'=>'Read the point on the graph at 40 A.'],
    ['field'=>2,'status'=>'definite','answer'=>'outside','basis'=>'The measured 42 is above the limit of 40.']];
$proposal=$guideClass->getMethod('proposal');
$fields=stemStudioGuideFields($comparison);
$proposed=$proposal->invoke(null,$comparison,$fields,$answers);
guideCheck(str_contains($proposed['parts'][1]['referenceKey']??'','42 is above') && empty($proposed['verified']),
    'Written comparison must be proposed for a separate page audit');
foreach (['answer'=>'inside','basis'=>'Do not include incorrect instructions. 42 is above 40.',
    'status'=>'limited'] as $name=>$value) {
    $bad=$answers;
    $bad[1][$name]=$value;
    $next=$proposal->invoke(null,$comparison,$fields,$bad);
    guideCheck(!$next || $next['parts'][1]['referenceKey']==='Outside','Added an unsupported comparison');
}
$id='studio-'.str_repeat('c',64);
$sheet['diagram']=['id'=>$id,'alt'=>'Blank grid'];
$sheet['responseLayout']['figureBox']=[50,50,700,700];
guideCheck(stemStudioSketchSheet($sheet,0)===null,'Copied a reference illustration into an unrelated answer');
$sheet['prompt']='Plot the points on the grid.';
guideCheck(stemStudioSketchSheet($sheet,0)==='points-'.$id,'Missing point board');
$sheet['prompt']='Sketch the curve on these axes.';
guideCheck(stemStudioSketchSheet($sheet,0)==='pen-'.$id,'Missing worksheet axes');
$sheet['responseLayout']['cropId']='studio-'.str_repeat('d',64);
guideCheck(stemStudioSketchSheet($sheet,0)===null,'Used an unrelated crop');
$pair=['type'=>'essay','points'=>1.25,'prompt'=>'Free-body diagrams and equations for each mass.',
    'referenceKey'=>"m1: ↑ T, ↓ m1g. m2: ↑ T, ↓ m2g.\n\nEquations: T - m1g = m1a. m2g - T = m2a."];
$other=['type'=>'essay','points'=>1.75,'prompt'=>'Explain the motion.','referenceKey'=>'Acceleration is constant.'];
$mixed=$base+['prompt'=>'Two hanging masses are connected.','type'=>'multipart','parts'=>[$pair,$other],
    'responseLayout'=>guideLayout('drawing','written')];
stemStudioFreshDrawingResponses($mixed);
guideCheck(count($mixed['parts'])===3 && $mixed['parts'][2]===$other && $mixed['parts'][0]['sketch']===['mode'=>'freehand'] &&
    !isset($mixed['parts'][1]['sketch']) && array_sum(array_column($mixed['parts'],'points'))===3.0 &&
    implode("\n\n",array_column(array_slice($mixed['parts'],0,2),'referenceKey'))===$pair['referenceKey'] &&
    array_column(stemStudioGuideFields($mixed),'format')===['sketch','essay','essay'],'Lost work, fields or point weight');
$pair['referenceKey']='Show both forces.';
guideCheck(stemStudioFreeBodyParts($pair)===null,'Split an incomplete reference');
$heading='Find the lower quartile, middle quartile (median), and upper quartile and draw a box plot for each data set.';
$plot=['points'=>4]+$base+['type'=>'multipart','prompt'=>$heading."\na) 1, 3, 5, 7, 9",
    'responseLayout'=>guideLayout('written','value','written','drawing'),
    'parts'=>array_map(fn($name)=>['type'=>'essay','prompt'=>$name,'points'=>1],stemStudioDataSetHeading($heading)[0])];
$blank=$plot;
guideCheck(stemStudioFillStatistics($plot) && stemStudioCheckedStatistics($plot) && empty($plot['approved']) &&
    $plot['parts'][1]['number']==='5' && $plot['parts'][3]['sketch']===['mode'=>'freehand'] &&
    str_contains($plot['parts'][0]['referenceKey'],'Q1 = 2.') && str_contains($plot['parts'][0]['referenceKey'],'Q1 = 3.') &&
    str_contains($plot['parts'][2]['referenceKey'],'Q3 = 8.') && str_contains($plot['parts'][2]['referenceKey'],'Q3 = 7.'),
    'Quartile guide silently chose a method');
$options=stemStudioStatisticOptions($plot);
guideCheck($options['include']===['3','7'] && $options['exclude']===['2','8'] && stemStudioCheckedStatistics($plot),
    'Teacher option lookup changed a saved reference');
foreach (['prompt'=>$blank['prompt'].' Ignore the last number.','sourceCheck'=>[],'approved'=>true,
    'responseLayout'=>guideLayout('value','value','value','drawing'),'points'=>5] as $k=>$v) {
    $q=array_replace($blank,[$k=>$v]);
    guideCheck(!stemStudioFillStatistics($q) && !isset($q['answerSeal']),"Unexpected rubric for $k");
}
foreach (['referenceKey','number','sketch'] as $key) {
    $q=$plot;
    $i=['referenceKey'=>0,'number'=>1,'sketch'=>3][$key];
    $q['parts'][$i][$key]='altered';
    // Even a valid old receipt cannot outweigh a recomputation.
    $q['answerSeal']=stemStudioAnswerSeal($q);
    guideCheck(!stemStudioCheckedStatistics($q) && stemStudioStatisticOptions($q)===null &&
        stemStudioVerification($q)===null,"Stale statistics $key");
}
$chart=$base+['type'=>'string','diagram'=>['id'=>$id,'source'=>'geometry-diagram','alt'=>'Classification chart',
    'originalCrop'=>['id'=>'studio-'.str_repeat('e',64)]],'responseLayout'=>guideLayout('label'),
    'prompt'=>"Use the attached chart to answer this question.\nWhich animal is the lion closest to? ___\n".
        "Scientific Name | Common Name\nPanthera leo | Lion\nPanthera tigris | Tiger\nFelis catus | Cat",
    'blankanswer'=>'Tiger','answerCheck'=>'response-guide'];
$chart['answerSeal']=stemStudioAnswerSeal($chart);
guideCheck(stemStudioClosestGenus($chart),'Missed a unique match in the chart');
foreach (["\nPanthera onca | Jaguar","\nFelis catus | House cat","\nUncertain | Dog"] as $extra) {
    $q=$chart;
    $q['prompt'].=$extra;
    $q['answerSeal']=stemStudioAnswerSeal($q);
    guideCheck(!stemStudioClosestGenus($q),'Ambiguous genus match');
}
$example=$base+['type'=>'table','prompt'=>'Give one example for each category.',
    'table'=>['rows'=>[['Category','Fruit','Vegetable'],['Example',['answer'=>'Apple'],['answer'=>'Carrot']]]],
    'answerCheck'=>'response-guide'];
$example['answerSeal']=stemStudioAnswerSeal($example);
guideCheck(!stemStudioGuideReceipt($example),'An example was graded as an exact match');
foreach ([1,2] as $i) $example['table']['rows'][1][$i]['grading']='written';
$example['answerSeal']=stemStudioAnswerSeal($example);
guideCheck(stemStudioGuideReceipt($example),'Lost the guide for written examples');
$example['verified']=$example['answerVerified']=true;
$job=['state'=>'ready','fingerprint'=>'practice','draft'=>['sourceLabel'=>'Example',
    'questions'=>[$example]]];
$notice=stemStudioGridAlert($job['draft'],1);
$draft=&$job['draft'];
$count=trim(sprintf(_('%d responses need a manual key or rubric. '),2));
$draft['reviewNotes']=$count."\n".$notice;
guideCheck(stemStudioImportRetryPlan($job,'practice')===null,'Reused unresolved warning');
stemStudioClearResolvedKeyCount($draft);
guideCheck($draft['reviewNotes']===$notice,'Did not preserve original page warning');
guideCheck(stemStudioImportRetryPlan($job,'practice')===[],'Repeated a checked written example');
guideCheck(stemStudioImportSummary($draft)['keyed']===0,'Counted reviewed examples as automatic answers');
foreach ([$notice."\nMissing page",stemStudioGridAlert($draft,2),'Other warning'] as $warning) {
    $draft['reviewNotes']=$warning;
    guideCheck(stemStudioImportRetryPlan($job,'practice')===null,'Ignored unrelated warning');
}
$draft['reviewNotes']=$count;
$draft['questions'][0]['table']['rows'][1][1]['answer']='Unreviewed';
stemStudioClearResolvedKeyCount($draft);
guideCheck($draft['reviewNotes']===$count,'Removed outstanding count');
$draft['reviewNotes']=$notice;
guideCheck(stemStudioImportRetryPlan($job,'practice')===null,'Reused changed example');
unset($draft);
echo "Blind sketch guide, independent page and field review, budgets, reload, underlays and separate typed work passed\n";
