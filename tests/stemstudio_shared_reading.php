<?php
// Synthetic source material only. Each card has to work on its own, even
// if the teacher keeps only the last question or changes their order.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function readingCheck(bool $ok,string $message): void {
    global $checks;
    ++$checks;
    if (!$ok) throw new LogicException($message);
}

$heading='Base your answers to questions 6 through 8 on the following passage.';
$local='Base your answer on the following passage.';
$passage="Wetland survey\nStudents saw frogs in spring and herons in winter.";
$task='Which animals were observed in spring?';
$values=['frogs','herons','ducks','fish'];
$row=static fn(string $label,string $directions,string $prompt,array $options)=>[
    'label'=>$label,'directions'=>$directions,'prompt'=>$prompt."\n".implode("\n",array_map(
        static fn($i,$v)=>'('.($i+1).') '.$v,array_keys($options),$options)),
    'responses'=>[['kind'=>'value','box'=>[]]],'kind'=>'none','box'=>[],'owner'=>0,'parts'=>[],'settings'=>''];
$source=['version'=>1,'pageHash'=>str_repeat('a',64)];
$cards=[];
foreach (['8'=>'winter','6'=>'spring'] as $n=>$season) {
    $ask=str_replace('spring',$season,$task);
    $answer=$season==='spring'?'frogs':'herons';
    $q=stemStudioInventoryQuestion($row((string)$n,$heading,$passage."\n".$ask,$values),2,'Survey',null);
    readingCheck($q['title']==="Page 2 · $n" && !stemStudioDependsOnProblem($q),'Used assignment order as a label');
    readingCheck(!stemStudioInventoryChoices($q,$answer),'Skipped page review');
    $q['sourceCheck']=$source;
    stemStudioApplyInventoryResponse($q,'essay',$answer);
    readingCheck($q['type']==='choices' && $q['prompt']==="$local\n$passage\n$ask" && $q['correct']===$answer,
        'Changed the shared prose, task or answer');
    readingCheck(empty($q['verified']) && empty($q['approved']),'A writer alone cannot approve a key');
    stemStudioRecordCheck($q,'blind');
    readingCheck($q['verified'] && empty($q['approved']),'Lost independent answer evidence');
    $cards[]=$q;
}
$draft=stemStudioNormalizeDraft(['title'=>'Survey','questions'=>array_reverse($cards)]);
foreach ($draft['questions'] as $q) {
    $expected=$q['title']==='Page 2 · 6'?'frogs':'herons';
    $render=stemStudioRender($DBH,stemStudioCompileQuestion($q,true),7,true,false);
    readingCheck(substr_count($render['html'],'Students saw frogs')===1 && !str_contains($render['html'],'6 through 8'),
        'Student display lost or repeated the passage');
    preg_match_all('~<label for="qn0-([0-9]+)">(.*?)</label>~s',$render['html'],$matches);
    readingCheck(count($matches[2])===4 && !array_diff($values,$matches[2]),'Lost a radio option');
    foreach (array_combine($matches[2],$matches[1]) as $text=>$position)
        readingCheck(stemStudioTrial($DBH,$q,['qn0'=>$position],true)['parts'][0]['credit']==($text===$expected?1:0),
            'Scored against the other question or a printed position');
}
$edited=$cards[0];
$edited['prompt']=str_replace('winter','summer',$edited['prompt']);
stemStudioUpdateVerification($edited);
readingCheck(empty($edited['verified']),'Kept approval after an edit to the reading');

$body="\n$passage\n$task";
$topic="3.4 Comparing populations\nOne school or the entire district?\n";
$range="Use this information for questions 6 through 8.";
$singular="Use this information for this question.";
$instructions="Write both models. Show how you found the standard error.";
$data="Each school reports its enrollment. Twelve schools were chosen at random.";
foreach (['6.','7','8)'] as $label) {
    $text="$topic$range\n$instructions\n$data";
    readingCheck(stemStudioLocalReading($text,$label,false,true)==="$topic$singular\n$instructions\n$data",
        'Lost an interrogative subtitle, local calculation or shared data');
    $reading=['worksheetImport'=>true,'title'=>"Page 4 · $label",'prompt'=>$text];
    readingCheck(stemStudioReadingIssue($reading)===null,'A repeated comparison title is not a separate task');
    $rowForCheck=['directions'=>"$topic$range\n$instructions",'prompt'=>$data,'label'=>$label];
    $student=stemStudioLocalReading($text,$label,false,true);
    readingCheck(stemStudioReadingAuditRange($rowForCheck,$student)===
        ['label'=>$label,'heading'=>rtrim($range,'.')],'The independent reader lost the printed range');
    foreach ([$text,$student.' Extra.',str_replace($data,'',$student)] as $wrong)
        readingCheck(stemStudioReadingAuditRange($rowForCheck,$wrong)===null,'Attributed a different prompt to a range');
    readingCheck(stemStudioReadingAuditRange(['label'=>'5']+$rowForCheck,$student)===null,'Wrong printed label');
}
foreach (["$topic$range\n$instructions","$topic$range\nUse the mean you calculated.\n$data",
    "$topic$range\nShow how you found the mean in question 3.\n$data","$topic$range\nSee page 2.\n$data",
    "Who arrived?\n$range\n$data","3.4 Comparing populations\nA) One or both?\n$range\n$data",
    "3.4 Comparing populations\nWhich one?\n$range\n$data","$topic$range\n$instructions\n$data\nUse the answer you found."] as $text)
    readingCheck(stemStudioLocalReading($text,'6',false,true)===$text,'Removed a dependency or localized missing data');
readingCheck(stemStudioReadingIssue(['worksheetImport'=>true,'title'=>'Page 4 · 5.',
    'prompt'=>"$topic$range\n$data"])==='range','Extended the page subtitle to an unrelated label');
foreach ([
    ['Use the passage below to answer questions 6–8.','Use the passage below to answer this question.'],
    ['For questions 6 and 8, read the passage.','For this question, read the passage.'],
    ['Study the following passage for questions #6-#8:','Study the following passage for this question:'],
    ['Read the passage and answer questions 6 to 8.','Read the passage and answer this question.'],
    ['Read the passage below. Then answer questions 6–8.','Read the passage below. Then answer this question.'],
    ['Questions 6–8 refer to the following passage.',$local],
    ['Questions 6–8 are based on the following passage.',$local],
    ['Directions: '.$heading,'Directions: '.$local],
] as [$printed,$singular]) {
    foreach (['6','8.','(8)','6)'] as $label) {
        $out=stemStudioLocalReading($printed.$body,$label,false);
        readingCheck($out===$singular.$body && stemStudioLocalReading($out,$label,false)===$out,'Missed heading '.$printed);
    }
    $missing=['sourceCheck'=>$source]+stemStudioInventoryQuestion($row('6',$printed,$task,$values),2,'Survey',null);
    readingCheck(stemStudioReadingIssue($missing)==='passage' && !stemStudioInventoryChoices($missing,'frogs'),'Accepted missing text for '.$printed);
    $outside=['sourceCheck'=>$source]+stemStudioInventoryQuestion($row('9',$printed,$passage."\n".$task,$values),2,'Survey',null);
    readingCheck(stemStudioReadingIssue($outside)==='range' && !stemStudioInventoryChoices($outside,'frogs'),'Accepted the wrong range for '.$printed);
}
$parts=['parts'=>[$task,'Which animals were observed in winter?'],'responses'=>array_fill(0,2,['kind'=>'label','box'=>[]]),
    'prompt'=>$passage]+$row('8',$heading,'',[]);
$q=stemStudioInventoryQuestion($parts,2,'Survey',null);
readingCheck($q['type']==='multipart' && $q['prompt']===$local."\n".$passage && !stemStudioDependsOnProblem($q),
    'Lost a passage shared across parts');
$removed=['approved'=>true,'prompt'=>$local."\n".$task]+$cards[1];
$submitted=['title'=>'Edited survey','questions'=>[$removed]];
$checked=stemStudioNormalizeDraft($submitted);
$q=$checked['questions'][0];
readingCheck(!$q['approved'] && !$q['verified'] && !isset($q['sourceCheck']) &&
    str_contains(stemStudioApprovalIssues($submitted,$checked)[0]['reason'],'passage'),'A removed reading retained approval');
try {
    stemStudioCompileQuestion($removed,true);
    readingCheck(false,'A removed reading reached a student');
} catch (InvalidArgumentException $e) {
    readingCheck(str_contains($e->getMessage(),'passage'),'The compiler did not identify the missing material');
}
$q['prompt']=$local.$body;
stemStudioUpdateVerification($q);
readingCheck(empty($q['sourceWarning']) && !$q['approved'],'Reattaching the passage kept a stale hold or granted approval');
foreach ([
    [$heading.$body,'5'],[$heading.$body,'9'],[$heading.$body,''],[$heading.$body,'6a'],
    [str_replace('through','and',$heading).$body,'7'],[str_replace('6 through 8','8–6',$heading).$body,'7'],
    ["Read the passage and answer questions 6 and 7 through 9.$body",'6'],
    ["$heading\n$task",'6'],["$heading\nChoose the correct answer.\n$task",'6'],
    ["$heading\n$task\nA. Some long option sentence.\nB. Another full sentence.",'6'],
    ["$heading\nUse your answer to question 5.$body",'6'],
    ["$heading\nUse the previous result.$body",'6'],
    ["$heading\nUse the value you calculated.$body",'6'],
    ["Base your answers to questions 6–8 on the passage on page 1.$body",'7'],
    ["Base your answers to questions 6–8 on the diagram and passage.$body",'7'],
    ["Base your answers to questions 6–8 on the results of the previous experiment.$body",'7'],
    ["$task\nA. $heading$body",'6']
] as [$text,$label]) readingCheck(stemStudioLocalReading($text,$label,false)===$text,'Suppressed a dependency in '.$text);
foreach ([$task,"$passage\nUse your answer to question 5.\n$task"] as $prompt) {
    $q=stemStudioInventoryQuestion($row('7',$heading,$prompt,$values),2,'Survey',null);
    $q['sourceCheck']=$source;
    readingCheck(stemStudioDependsOnProblem($q) && !stemStudioInventoryChoices($q,$values[0]),
        'A missing passage or earlier answer was treated as local');
}

// The other reader can repeat the heading, or leave it to be restored.
$kind=['Mc'=>['answers'=>array_map(static fn($v)=>['text'=>$v,'correct'=>$v==='frogs'],$values)]];
$page=['page'=>2,'warnings'=>[],'items'=>[['question_index'=>0,'label'=>'7']],
    'questions'=>[['stem'=>$heading.$body,'kind'=>$kind]]];
$printed=[2=>['rows'=>1,'lines'=>[$heading],'expected'=>[['label'=>'7']]]];
foreach ([$heading.$body,trim($body)] as $stem) {
    $page['questions'][0]['stem']=$stem;
    $draft=stemStudioConvertTrace(__DIR__,['pages'=>[$page]],'Survey');
    stemStudioRestoreHeading($draft,$printed);
    $q=$draft['questions'][0];
    readingCheck($q['type']==='choices' && substr_count($q['prompt'],$local)===1 &&
        str_contains($q['prompt'],$passage) && !stemStudioDependsOnProblem($q),'Restored a duplicate numbered heading');
}
// The fallback can keep any subset of the common lines. Put back the
// missing ones in their printed order, including a title between paragraphs.
$shared=[$heading,'A class visited a pond.','Wetland survey','Students saw frogs in spring and herons in winter.'];
$printed[2]['lines']=$shared;
$wanted=implode("\n",[$local,...array_slice($shared,1),$task]);
foreach ([$heading,$local] as $first) {
    $shared[0]=$first;
    for ($mask=0;$mask<16;++$mask) {
        $kept=array_filter($shared,static fn($i)=>($mask & (1<<$i))!==0,ARRAY_FILTER_USE_KEY);
        $page['questions'][0]['stem']=implode("\n",[...$kept,$task]);
        $draft=stemStudioConvertTrace(__DIR__,['pages'=>[$page]],'Survey');
        stemStudioRestoreHeading($draft,$printed);
        $q=$draft['questions'][0];
        readingCheck(preg_replace('/\n+/u',"\n",$q['prompt'])===$wanted && !stemStudioDependsOnProblem($q),
            'Fallback lost, repeated or reordered shared lines for mask '.$mask);
        stemStudioRestoreHeading($draft,$printed);
        readingCheck($draft['questions'][0]===$q,'Restoring the same reading twice changed the question');
    }
}
$page['questions'][0]['stem']="Use your answer to question 4.\n".$task;
$draft=stemStudioConvertTrace(__DIR__,['pages'=>[$page]],'Survey');
stemStudioRestoreHeading($draft,$printed);
readingCheck(stemStudioDependsOnProblem($draft['questions'][0]) &&
    str_contains($draft['questions'][0]['prompt'],'Use your answer to question 4.'),'Restoring a passage removed a dependency');
$page['items'][0]['label']='9';
$page['questions'][0]['stem']=$task;
$draft=stemStudioConvertTrace(__DIR__,['pages'=>[$page]],'Survey');
stemStudioRestoreHeading($draft,$printed);
readingCheck(stemStudioReadingIssue($draft['questions'][0])==='range','Restored a reading to the wrong numbered question');
$page['items'][0]['label']='7';
$page['questions'][0]['stem']="Survey notes\n$local\n$passage\n$task";
$draft=stemStudioConvertTrace(__DIR__,['pages'=>[$page]],'Survey');
stemStudioRestoreHeading($draft,[2=>['rows'=>1,'lines'=>[$heading],'expected'=>[['label'=>'7']]]]);
readingCheck($draft['questions'][0]['prompt']===$page['questions'][0]['stem'],'Duplicated a heading after a separate title');
$page['items']=[];
$page['questions'][0]['stem']=str_replace('6 through 8','1–3',$heading).$body;
$q=stemStudioConvertTrace(__DIR__,['pages'=>[$page]],'Survey')['questions'][0];
readingCheck(stemStudioDependsOnProblem($q),'Inferred the printed number from the fallback order');

// A shared picture can supply a number that differs from the position
// of the option. The independent check must confirm the literal label.
$page=imagecreatetruecolor(600,400);
imagefill($page,0,0,0xffffff);
foreach (['6','7','8','9'] as $i=>$label) {
    imageellipse($page,100+110*$i,150,70,70,0x005544);
    imagestring($page,5,96+110*$i,142,$label,0);
}
$box=[70,200,875,560];
$id='studio-'.hash('sha256',stemStudioEncodePng(stemStudioTaskCrop($page,$box)));
$file=__DIR__.'/../assessment/qimages/'.$id.'.png';
if (!file_exists($file)) register_shutdown_function(static function() use ($file) {
    if (is_file($file)) unlink($file);
});
$figures=new StemStudioPageFigures($page);
$map='Base your answers to questions 6 and 8 on the diagrams below.';
$picture=['box'=>$box,'kind'=>'schematic'];
$direct="Use the following diagram to answer questions 6 to 8\nWhich site is farthest east?";
readingCheck(stemStudioLocalReading($direct,'8)',true)===$direct,'Changed a working picture-only instruction');
$numbered=$row('8',$map,'Which site is farthest east?',['7','9','6','8']);
$q=stemStudioInventoryQuestion($picture+$numbered,2,'Survey',$figures);
readingCheck($q['diagram']['id']===$id && str_starts_with($q['prompt'],'Base your answer on the diagrams below.'),
    'Lost or changed the shared picture');
$q['sourceCheck']=$source;
readingCheck(!stemStudioInventoryChoices($q,'2') && stemStudioInventoryChoices($q,'9'),'Used option position instead of diagram label');
$reason='Label 9 marks the eastern pool used by birds of either sex: 9.';
readingCheck(!stemStudioChoiceNeedsReview($q,'9',$reason),'Misread a description as competing labels');
foreach (['Label 9 or label 8 is correct.', 'Label 9 marks either the pond or the river: 9.',
    'Label 8 is correct.','Label 8 marks the water: 9.','Label 9 is incorrect.',
    'Label 9 probably marks the site for either sex: 9.',str_replace(': 9.',': 6.',$reason),
    str_replace('Label 9','Label 8',$reason), str_replace('marks','maybe marks',$reason)] as $doubt)
    readingCheck(stemStudioChoiceNeedsReview($q,'9',$doubt),'Ignored a disputed choice '.$doubt);
readingCheck(stemStudioChoiceNeedsReview($q,'6',$reason),'Replaced a conflicting blind answer');
$detached=['approved'=>true,'missingImage'=>true]+$q;
unset($detached['diagram']);
readingCheck(stemStudioRequiresSourceFigure($detached) && !stemStudioSourceReady($detached),'Detached diagram retained readiness');
try {
    stemStudioCompileQuestion($detached,true);
    readingCheck(false,'A picture question was assignable after removing its picture');
} catch (InvalidArgumentException $e) {
    readingCheck(str_contains($e->getMessage(),'figure'),'The compiler did not identify the missing picture');
}
$missing=stemStudioInventoryQuestion($numbered,2,'Survey',null);
readingCheck(stemStudioDependsOnProblem($missing),'Resolved a picture heading without the picture');
$mixed=str_replace('diagrams','passage and diagrams',$map);
$missing=stemStudioInventoryQuestion($picture+['directions'=>$mixed]+$numbered,2,'Survey',$figures);
readingCheck(stemStudioDependsOnProblem($missing),'Counted a diagram as the missing passage');

// One selection may name a pair. Real multi-select tasks and repeated,
// incomplete or position-dependent alternatives stay held.
$pairs=['cedar and ash','pine and fir','elm and oak','birch and beech'];
$ask='Which two trees grow near the water?';
$pairCard=static function($task,$options) use ($row,$picture,$map,$source,$figures) {
    return ['sourceCheck'=>$source]+stemStudioInventoryQuestion($picture+$row('6',$map,$task,$options),2,'Survey',$figures);
};
$q=$pairCard($ask,$pairs);
readingCheck($q['diagram']['id']===$id && !stemStudioInventoryChoices($q,'pine') && stemStudioInventoryChoices($q,$pairs[1]) &&
    $q['correct']===$pairs[1] && count(stemStudioChoiceOptions($q))===4,'Lost the complete pair');
foreach ([[$ask,$values],[$ask,['pine and fir','fir and pine','oak and ash']],
    [$ask,['pine and fir','elm','oak and ash']],[$ask,['pine and pine','oak and elm','beech and fir']],
    ['Which two pairs grow near the water?',$pairs],['Which two of these are trees?',$pairs],
    ["Choose exactly two options. $ask",$pairs],["Select two. $ask",$pairs],["Pick 2. $ask",$pairs],
    ["Select all that apply. $ask",$pairs],["$ask Explain your choice.",$pairs]] as [$task,$options]) {
    $q=$pairCard($task,$options);
    readingCheck(!stemStudioInventoryChoices($q,$options[0]),'Treated multiple selections as one answer for '.$task);
}

echo "$checks shared-reading checks passed\n";
