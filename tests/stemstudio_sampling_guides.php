<?php
// Run php tests/stemstudio_sampling_guides.php. Synthetic questions,
// local readers, actual guide, seal, compilation and reload checks.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
$CFG['GEN']=['filesigsecret'=>[random_bytes(32)],'stem_worksheet_cheaper_key_file'=>'unused'];
StemStudioWorksheetModels::$active=true;
function check(bool $ok,string $message): void {
    if (!$ok) throw new LogicException($message);
}
function stemStudioText($text,$limit,$required=false) {
    if (!is_string($text) || mb_strlen($text)>$limit || ($required && !trim($text))) throw new LogicException('Bad text');
    return trim($text);
}
function stemStudioModelReady($role='draft'): bool { return true; }
function stemStudioModelSettings(): array { return ['document'=>StemStudioWorksheetModels::models()]; }
function stemStudioModel($instruction,$input,$role,$schema,$images=null): array {
    global $scenario,$pageHash,$calls,$answers;
    check(count($input['problems'])===1,'Unexpected batch');
    $q=$input['problems'][0];
    $audit=isset($q['blind']);
    check(++$calls===($audit?2:1),'Expected a blind solution followed by one page review');
    if (!$audit) {
        check(!$images && !preg_match('/answerSeal|referenceKey|alternates|"answer":/i',json_encode($q)),'Leaked key');
        if ($scenario==='unavailable') return [];
    } else {
        check(hash('sha256',base64_decode($images[1]['source']['data']))===$pageHash,'Wrong original');
    }
    $fields=[];
    foreach ($q['fields'] as $k=>$field) {
        $answer=$answers[$k];
        if (!$audit) {
            $fields[]=['field'=>$k+1,'status'=>'definite','answer'=>$answer,
                'basis'=>'The mean scales by the count and the standard deviation by its square root.'];
        } else {
            check($q['blind'][$k]['answer']===$answer,'Blind value changed');
            $fields[]=['field'=>$k+1,'verdict'=>$field['answer']===$answer?'agree':'disagree',
                'check'=>'The calculation agrees with the given population model and the stated units.'];
        }
    }
    if ($scenario==='short') array_pop($fields);
    return ['results'=>[['index'=>$q['index'],'fields'=>$fields,'source'=>$scenario==='wrong-page'?'disagree':'agree',
        'evidence'=>'All the given parameters and the requested fields match the printed exercise.']]];
}
function layout(string ...$kinds): array {
    return ['owner'=>0,'figureBox'=>[],'fields'=>array_map(fn($k)=>['kind'=>$k,'box'=>[]],$kinds)];
}
function runGuide(array $card,string $case,int $expected): array {
    global $file,$calls,$scenario;
    $scenario=$case;
    $calls=0;
    $budget=StemStudioWorksheetModels::$importBudget=new StemStudioImportBudget();
    if ($case==='low') $budget->checks=1;
    $reader=new StemStudioGuideReview();
    if ($case!=='no-scan') $reader->capture([$file],1);
    $draft=['questions'=>[$card]];
    $reader->finish($draft,[]);
    check($calls===$expected,"Wrong request count for $case ($calls)");
    $q=$draft['questions'][0];
    check(empty($q['approved']),"Created teacher approval on $case");
    if ($case!=='ok') {
        check(empty($q['verified']) && empty($q['answerSeal']),"Cleared an unresolved guide on $case");
    } else {
        check(!empty($q['verified']) && !empty($q['answerVerified']) && stemStudioGuideReceipt($q) &&
            stemStudioVerification($q)!==null && stemStudioImportCompileError($q)===null,'Unusable verified guide');
    }
    return json_decode(json_encode($q,JSON_THROW_ON_ERROR),true,64,JSON_THROW_ON_ERROR);
}

$file=tempnam(sys_get_temp_dir(),'population-');
try {
    $image=imagecreatetruecolor(240,120);
    imagepng($image,$file);
    $pageHash=hash_file('sha256',$file);
    $base=['worksheetImport'=>true,'title'=>'Page 1 · 2','sourcePage'=>1,'sourceLabel'=>'Practice',
        'sourceCheck'=>['version'=>1,'pageHash'=>$pageHash],'points'=>2];
    $given='A population has mean 11 and standard deviation 3. Let S be the sum of 36 independent draws.';
    $answers=['396','18'];
    $q=$base+['type'=>'multipart','prompt'=>$given,'responseLayout'=>layout('value','value'),
        'parts'=>[['type'=>'essay','points'=>1,'prompt'=>'Find the mean of S.','referenceKey'=>'396'],
            ['type'=>'essay','points'=>1,'prompt'=>'Find the standard deviation of S.','referenceKey'=>'18']]];
    check(stemStudioSamplingGuide($q) && !stemStudioCalculationConflict($q) && !stemStudioVerification($q),
        'A supplied distribution is neither a data list nor a solution');
    foreach (['short'=>1,'unavailable'=>1,'wrong-page'=>2,'no-scan'=>0,'low'=>0] as $case=>$count) runGuide($q,$case,$count);
    $wrong=$q;
    $wrong['parts'][1]['referenceKey']='108';
    runGuide($wrong,'wrong-spread',1);
    $wrong=$q;
    $wrong['parts'][0]['referenceKey']='396 kg';
    runGuide($wrong,'wrong-units',2);
    $wrong=$q;
    $wrong['sourceCheck']['pageHash']=str_repeat('d',64);
    runGuide($wrong,'stale-page',0);
    $good=runGuide($q,'ok',2);
    foreach (['number','task','points','page','model'] as $change) {
        $edited=$good;
        if ($change==='number') $edited['parts'][0]['referenceKey']='399';
        if ($change==='task') $edited['parts'][1]['prompt']='Find the sample standard deviation.';
        if ($change==='points') $edited['parts'][1]['points']=2;
        if ($change==='page') $edited['sourceCheck']['pageHash']=str_repeat('b',64);
        if ($change==='model') $edited['prompt']=str_replace('36','25',$given);
        stemStudioUpdateVerification($edited);
        check(!stemStudioGuideReceipt($edited) && empty($edited['verified']),"Stale seal after editing $change");
    }
    foreach ([' Use the observations 2, 8 and 10.',' Find the sample standard deviation.',
        ' Find the mean of these values 5, 9, 11.',' Find the range.',' Use 3 | 1 | 2 | 4.',
        ' Estimate the standard deviation of one draw.',' The second population has mean 20 and standard deviation 5.'] as $extra) {
        $mixed=$q;
        $mixed['prompt'].=$extra;
        check(!stemStudioSamplingGuide($mixed) && stemStudioCalculationConflict($mixed),"Skipped a real conflict $extra");
        $mixed=$q;
        $mixed['parts'][1]['prompt'].=$extra;
        check(!stemStudioSamplingGuide($mixed) && stemStudioCalculationConflict($mixed),"Ignored child task $extra");
    }
    $answers=['0.6827'];
    $single=$base+['type'=>'essay','responseLayout'=>layout('value'),'referenceKey'=>$answers[0],
        'prompt'=>'Under a normal approximation for a total, find the probability that the z-score lies between −1 and 1.'];
    runGuide($single,'ok',2);
    $model=$single;
    $model['prompt']='Use N(mean, standard deviation). Waiting times follow N(20, 5). For 25 independent'.
        ' samples, give the probability the sample mean is between 19 and 21.';
    check(stemStudioSamplingGuide($model),'Did not recognize a stated parameter convention');
    $model['prompt']=substr($model['prompt'],strpos($model['prompt'],'Waiting'));
    check(!stemStudioSamplingGuide($model),'Assumed a convention for the second parameter');
    check(stemStudioSamplingNotation('Model: Y ~ N(2,500, (200√9)²). Report the cutoff.')===
        'Using N(mean, standard deviation), Y ~ N(2,500, 200√9). Report the cutoff.',
        'Did not explain which spread parameter is used');
    foreach (['N(18,2)','Model: X ~ N(64, 25).','Model: X ~ N(20, (-5)²). More.'] as $key)
        check(stemStudioSamplingNotation($key)===$key,'Guessed a variance convention');
    $plot=['prompt'=>'Choose 9 independent boxes. The weight is normal with mean 20 grams and standard deviation 3 grams.',
        'parts'=>[['prompt'=>'Find the probability that one box is between 17 and 23 grams.','referenceKey'=>'0.6827'],
            ['prompt'=>'Draw the curve and shade the region.','sketch'=>['mode'=>'freehand']]]];
    $blind=[['status'=>'definite','answer'=>'0.6827'],['status'=>'definite']];
    $singlePlot=StemStudioNormalSketch::propose($plot,$blind);
    check(str_contains($singlePlot,'Individual value (grams)') && str_contains($singlePlot,'L = 17') &&
        str_contains($singlePlot,'U = 23'),'Individual bounds missing');
    $plot['parts'][0]['prompt']='Find the probability the mean is between 17 and 23 grams.';
    check(StemStudioNormalSketch::propose($plot,$blind)===false,'Used the population spread for a sample mean');
    $plot['parts'][0]['referenceKey']=$blind[0]['answer']='0.9973';
    $samplePlot=StemStudioNormalSketch::propose($plot,$blind);
    check(str_contains($samplePlot,'Standard deviation = 1.') &&
        substr_count($samplePlot,'█')>substr_count($singlePlot,'█'),'Shading did not change for the mean');
    $plot['prompt']='Use N(mean, standard deviation). Weights in grams are independent and follow N(20, 3).';
    $plot['parts'][0]=['prompt'=>'Find the 90th percentile of the mean of 9 boxes.','referenceKey'=>'About 21.28 grams.'];
    $plot['parts'][1]['prompt']='Sketch the curve and shade the area below the cutoff.';
    $blind[0]['answer']='21.28 grams';
    check(str_contains(StemStudioNormalSketch::propose($plot,$blind),'left of K ≈ 21.28'),'Lost cutoff or shaded the wrong tail');
    $blind[0]['answer']='21.29 grams';
    $plot['parts'][0]['referenceKey']='21.29 grams';
    check(StemStudioNormalSketch::propose($plot,$blind)===false,'Accepted a wrong rounded cutoff');
    $events=static fn($first,$second)=>stemStudioRepeatsPartSentence(['type'=>'multipart',
        'parts'=>[['prompt'=>"Find P(T $first 85)."],['prompt'=>"Find P(T $second 85)."]]]);
    check(!$events('=','>') && !$events('<','≥') && $events('=','=') && $events('<=','≤'),'Mixed up events');
    check(!stemStudioMeasureRequest('What do 1,200 and 0.6 mean?') &&
        !stemStudioMeasureRequest('What does 1,200 mean?') &&
        stemStudioMeasureRequest('What do 1,200 and 0.6 mean? Find the mean of 1, 2, 6.'),'Lost a request for a mean');
    $pick=$base+['type'=>'choices','prompt'=>"2.5 Distributions\nExplain and apply the formula\n".
        "Use N(mean, standard deviation).\nWhich statement about a normal curve is true? Choose one answer.",
        'correct'=>'It is symmetric.','wrong1'=>'Its total area is two.'];
    check(stemStudioProposedKey($pick)===$pick['correct'] && !stemStudioCalculationConflict($pick),
        'Treated a chapter heading or convention as another response');
    foreach (["Explain and apply the formula\nWhich graph? Choose one answer.",
        str_replace('Choose one','Explain your choice. Choose one',$pick['prompt']),
        str_replace('Choose one answer.','Show your work.',$pick['prompt'])] as $text) {
        $other=$pick;
        $other['prompt']=$text;
        check(stemStudioProposedKey($other)===null,'Lost a real written requirement');
    }
} finally {
    unlink($file);
}
echo "Sampling guides require an independent solution, an original page and unchanged fields.\n";
