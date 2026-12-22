<?php
// Synthetic callouts. The shared reference must never become an ordered key.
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
function seedCheck(bool $ok,string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    ++$checks;
}
$raw=json_encode(['nodes'=>['a'=>[10,10],'b'=>[90,80]],'segments'=>[['from'=>'a','to'=>'b']]],JSON_THROW_ON_ERROR);
$prompt="Label the parts of a machine.\nDIAL | SHAFT | GEAR\nWIRE | PUSH BUTTON\nLEVER";
$key="- Lower right: push button\n- Top left, behind the housing: dial\n- Middle right and lower left: lever and gear. Confirm the pair.\n- Middle left: wire\n- Upper right: shaft";
$input=['type'=>'essay','worksheetImport'=>true,'prompt'=>$prompt,'points'=>1,'title'=>'Example',
    'referenceKey'=>$key,'diagram'=>['id'=>'geometry-diagram','source'=>'geometry-diagram',
        'alt'=>'Drawing','params'=>['diagram'=>$raw]],'sourceWarning'=>'Earlier note.'];
foreach ([false,true] as $reverse) {
    $original=$input;
    if ($reverse) {
        $original['referenceKey']=implode("\n",array_reverse(explode("\n",str_replace('lever and gear','gear and lever',$key))));
        $original['points']=5;
        stemStudioRecordCheck($original,'blind');
    }
    $q=stemStudioRecoverWorksheetFields(['questions'=>[$original]])['questions'][0];
    seedCheck($q['type']==='multipart' && count($q['parts'])===6,'Recover separate fields');
    seedCheck(array_column($q['parts'],'prompt')===['Top left','Upper right','Middle left','Middle right','Lower left','Lower right'],
        'Read spatial names only, independent of key and word bank order');
    seedCheck(array_column($q['parts'],'type')===array_fill(0,6,'essay') && !array_column($q['parts'],'pin'),
        'No guessed coordinates or automatic grading');
    seedCheck($q['parts'][3]['referenceKey']===$q['parts'][4]['referenceKey'] &&
        str_contains($q['parts'][3]['referenceKey'],'Confirm the pair.'),'Do not assign individual terms in a pair');
    foreach (['points','referenceKey','prompt','diagram'] as $field)
        seedCheck($original[$field]===$q[$field],"Preserve $field");
    seedCheck(!$q['verified'] && !$q['answerVerified'] && empty($q['approved']) &&
        !array_intersect(array_keys($q),['sourceCheck','answerSeal','answerCheck']) &&
        str_contains($q['sourceWarning'],'manually') && str_contains($q['sourceWarning'],'Earlier note.'),'Teacher review required');
    $draft=stemStudioNormalizeDraft(json_decode(json_encode(['questions'=>[$q]],JSON_THROW_ON_ERROR),true));
    seedCheck(stemStudioRecoverWorksheetFields($draft)===$draft,'Saved fields survive repeated import');
    $q=$draft['questions'][0];
    seedCheck(!empty(stemStudioCheckDraft($DBH,$draft,true)[0]['error']),'No automatic approval');
    $q['approved']=true;
    $check=stemStudioCheckDraft($DBH,['questions'=>[$q]],true)[0];
    seedCheck(empty($check['error']) && $check['scoredParts']===0,$check['error']??'Manual responses only');
    $render=stemStudioRender($DBH,stemStudioCompileQuestion($q,true),7,true,false);
    seedCheck(empty($render['errors']) && !isset($render['jsparams']['ans']) &&
        substr_count($render['html'],'<textarea')===6 && substr_count($render['html'],'geometry-diagram.png')===1,
        'Share one drawing across all responses');
    $public=json_encode([$render['html'],$render['jsparams']??[]],JSON_THROW_ON_ERROR);
    foreach (['Confirm the pair','behind the housing','Shared reference','Earlier note','Suggested label'] as $secret)
        seedCheck(!str_contains($public,$secret),'Private references stay hidden');
    $weights=$render['weights'];
    seedCheck(count($weights)===6 && min($weights)>0 && max($weights)-min($weights)<.010001 &&
        abs(array_sum($weights)-$original['points'])<1e-8,'Preserve total with cent rounding');
}
foreach ([['worksheetImport'=>false],['approved'=>true],['points'=>0],['qid'=>1],['rubric'=>'Keep'],
    ['parts'=>[['type'=>'essay']]],['diagram'=>null],['diagram'=>['id'=>'missing','source'=>'geometry-diagram']],
    ['prompt'=>str_replace('WIRE','GEAR',$prompt)],['prompt'=>str_replace('Label','Explain',$prompt)],
    ['referenceKey'=>str_replace('Upper right','Upper left',$key)],
    ['referenceKey'=>str_replace('shaft','dial',$key)],
    ['referenceKey'=>str_replace(' and gear','',$key)],
    ['referenceKey'=>str_replace('Middle right','Near the dial',$key)],
    ['referenceKey'=>str_replace(' and lower left','',$key)],
    ['referenceKey'=>str_replace('push button','cable',$key)]] as $diff) {
    $original=$diff+$input;
    seedCheck(stemStudioRecoverSeedFields($original)===$original,'Keep ambiguous or protected imports intact');
}
echo "$checks diagram word bank checks passed\n";
