<?php
// Run php tests/stemstudio_inventory_recovery.php. Exercise the real
// writer cache, fallback plan, second solution and original-page check.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
$CFG['GEN']=['filesigsecret'=>[random_bytes(32)],'stem_worksheet_cheaper_key_file'=>'unused'];
StemStudioWorksheetModels::$active=true;
function verify(bool $ok,string $message): void {
    if (!$ok) throw new LogicException($message);
}
function stemStudioText($text,$limit,$required=false) {
    if (!is_string($text) || mb_strlen($text)>$limit || ($required && !trim($text))) throw new LogicException('Bad text');
    return trim($text);
}
function stemStudioModelReady($role='draft'): bool { return true; }
function stemStudioModelSettings(): array { return ['document'=>StemStudioWorksheetModels::models()]; }
function stemStudioModel($instruction,$input,$role,$schema,$images=null): array {
    global $case,$calls,$file;
    $answers=['6','48','2'];
    if (isset($input['questions'])) {
        $calls[]='write';
        $fields=[];
        foreach ($answers as $i=>$answer) $fields[]=['field'=>$i+1,'type'=>'essay','answer'=>'The result is '.$answer.'.'];
        if ($case==='missing-key') array_pop($fields);
        if ($case==='duplicate-key') $fields[1]['field']=1;
        return ['keys'=>[['index'=>0,'type'=>'multipart','answer'=>'','fields'=>$fields]]];
    }
    $q=$input['problems'][0];
    $audit=isset($q['blind']);
    $calls[]=$audit?'audit':'solve';
    verify($q['index']===0 && count($q['fields'])===3,'Lost original fields');
    verify(str_contains($q['prompt'],'(First missing term), 12, 24, (Second missing term), 96'),'Unassigned gaps');
    if (!$audit) {
        verify(!$images && !str_contains(json_encode($q),'The result is'),'Blind solver saw worksheet or answers');
        if ($case==='no-solution') return [];
    } else {
        verify(base64_decode($images[1]['source']['data'])===file_get_contents($file),'Original page missing');
        if ($case==='no-comparison') return [];
    }
    $fields=[];
    foreach ($answers as $i=>$answer) {
        if ($audit) {
            verify($q['fields'][$i]['answer']==='The result is '.$answer.'.' && $q['blind'][$i]['answer']===$answer,
                'Wrong writer or solution');
            $fields[]=['field'=>$i+1,'verdict'=>($case==='wrong-answer' && $i===1)?'disagree':'agree',
                'check'=>'The value follows by doubling or halving adjacent terms.'];
        } else {
            $fields[]=['field'=>$i+1,'status'=>'definite','answer'=>$answer,'basis'=>'Consecutive terms have ratio two.'];
        }
    }
    return ['results'=>[['index'=>0,'fields'=>$fields,'source'=>$case==='wrong-page'?'disagree':'agree',
        'evidence'=>'The original exercise contains two gaps and a separate ratio.']]];
}
$file=tempnam(sys_get_temp_dir(),'sequence-');
try {
    $img=imagecreatetruecolor(240,100);
    imagepng($img,$file);
    $common=['worksheetImport'=>true,'title'=>'Page 1 · 9','points'=>3,'sourcePage'=>1,'sourceLabel'=>'Practice',
        'prompt'=>"Find both missing terms and the common ratio in this geometric sequence.\n___, 12, 24, ___, 96",
        'answerVerified'=>false,'verified'=>false];
    $tasks=['First missing term, before 12','Second missing term, after 24','Common ratio'];
    $first=$common+['type'=>'multipart','parts'=>stemStudioPlanWrittenParts($tasks,3),
        'sourceWarning'=>stemStudioHeldCardNotice()];
    $fallback=$common+['type'=>'essay','referenceKey'=>'The two values are 6 and 48 with a common ratio of 2.'];
    $printed=['text'=>implode("\n",$tasks),'label'=>'9.','fields'=>3];
    foreach (['ok'=>3,'no-solution'=>2,'no-comparison'=>3,'wrong-answer'=>3,'wrong-page'=>3,
        'duplicate-label'=>1,'changed-count'=>1,'missing-key'=>1,'duplicate-key'=>1,
        'wrong-number'=>1,'unrelated'=>1,'credit'=>1,'approved'=>1,'other-hold'=>1,'no-page'=>1] as $case=>$expected) {
        $calls=[];
        $budget=StemStudioWorksheetModels::$importBudget=new StemStudioImportBudget();
        $writer=new StemStudioPageWriters();
        $queue=new ArrayObject();
        $writer->collect(0,1,$queue,[$first],[['visual'=>'none']]);
        foreach ($queue as $job) $job();
        $reader=new StemStudioGuideReview();
        if ($case!=='no-page') $reader->capture([$file],1);
        $inventory=[1=>['expected'=>[$printed]]];
        if ($case==='changed-count') $inventory[1]['expected'][0]['fields']=4;
        if ($case==='duplicate-label') $inventory[1]['expected'][]=$printed;
        $reader->offerInventory($writer,$inventory);
        $card=$fallback;
        if ($case==='wrong-number') $card['title']='Page 1 · 10';
        if ($case==='unrelated') $card['prompt']='Draw and label a quadrilateral.';
        if ($case==='credit') $card['points']=5;
        if ($case==='approved') $card['approved']=true;
        if ($case==='other-hold') $card['sourceWarning']='A row is unreadable.';
        $draft=['questions'=>[$card]];
        $reader->finish($draft,$inventory);
        $q=$draft['questions'][0];
        verify(count($calls)===$expected && $calls===array_slice(['write','solve','audit'],0,$expected),
            'Unexpected requests on '.$case.' '.implode(',',$calls));
        if ($case!=='ok') {
            verify($q['type']==='essay' && $q['referenceKey']===$fallback['referenceKey'] &&
                empty($q['verified']) && empty($q['answerSeal']),'Replaced fallback on '.$case);
            continue;
        }
        verify(stemStudioGuideReceipt($q) && $q['verified'] && empty($q['approved']) &&
            count($q['parts'])===3 && array_sum(array_column($q['parts'],'points'))===3 &&
            !stemStudioUnassignedPrompt($q),'Did not restore separate verified responses');
        $q['parts']=array_reverse($q['parts']);
        stemStudioUpdateVerification($q);
        verify(!$q['verified'] && !stemStudioGuideReceipt($q),'Kept a signature after swapping parts');
    }
} finally {
    unlink($file);
}
echo "Fallback field recovery, separate writer and blind evidence, page comparison and stale keys passed.\n";
