<?php
// Synthetic uploads only. Use the actual PDF page count and image decoder.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
const STEM_STUDIO_IMPORT_EXPIRY=2690;

function selectionCheck(bool $ok,string $reason): void {
    if (!$ok) throw new RuntimeException($reason);
}

function selectionPdf(int $count): string {
    $pages=[];
    for ($i=0;$i<$count;$i++) $pages[]=($i+3).' 0 R';
    $objects=['<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids ['.implode(' ',$pages)."] /Count $count >>"];
    foreach ($pages as $_) $objects[]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 100 100] >>';
    $data="%PDF-1.4\n";
    $size=count($objects)+1;
    $xref="xref\n0 $size\n0000000000 65535 f \n";
    foreach ($objects as $i=>$object) {
        $xref.=sprintf("%010d 00000 n \n",strlen($data));
        $data.=($i+1)." 0 obj\n$object\nendobj\n";
    }
    return $data.$xref."trailer\n<< /Size $size /Root 1 0 R >>\nstartxref\n".strlen($data)."\n%%EOF\n";
}

function selectionRetry(array $previous,array $selection): void {
    $db=new PDO('sqlite::memory:');
    $db->exec('CREATE TABLE imas_stemstudio(assessmentid INT, ownerid INT, kind TEXT, revision INT, document TEXT, modified INT)');
    $put=$db->prepare('INSERT INTO imas_stemstudio VALUES (1,1,?,1,?,0)');
    $edited=$previous['draft'];
    $edited['questions'][0]['prompt']='Teacher correction';
    $edited['questions'][0]['approved']=true;
    $put->execute(['draft',json_encode($edited)]);
    $put->execute(['lastImport',json_encode($previous)]);
    $original=stemStudioLoad($db,1,1,'lastImport')['document'];
    $key=$selection['fingerprint'];
    $prior=['total'=>12345,'partial'=>true];
    $retry=$original['draft'];
    $running=stemStudioBeginImport('Retry.pdf',$key,null,$prior,$retry);
    selectionCheck($retry===$original['draft'] && !empty($retry['questions'][0]['verified']) &&
        $running['previousNano']===12345 && $running['previousPartial'],'An initial checkpoint altered evidence or usage');
    selectionCheck(!isset(stemStudioBeginImport('New.pdf',$key,null,$prior,null)['draft']),'An unrelated import inherited a draft');
    $revision=stemStudioSave($db,1,1,'lastImport',1,$running)['revision'];
    $active=stemStudioLatestImport(stemStudioLoad($db,1,1,'lastImport')['document'],null);
    selectionCheck(!isset($active['conversion']['draft']) && $active['progress']['stage']==='answers' &&
        $active['progress']['questions']===4 && $active['progress']['keyed']===3,'Incorrect progress during a missing-key retry');
    foreach ([['state'=>'failed'],['started'=>time()-STEM_STUDIO_IMPORT_EXPIRY-1]] as $stop) {
        $revision=stemStudioSave($db,1,1,'lastImport',$revision,$stop+$running)['revision'];
        $stored=stemStudioLoad($db,1,1,'lastImport')['document'];
        $latest=stemStudioLatestImport($stored,null);
        $copy=$latest['conversion']['draft'];
        selectionCheck($latest['conversion']['state']==='failed' && $latest['progress']===null &&
            $latest['summary']===['questions'=>4,'fields'=>4,'keyed'=>3] && $copy['title']==='Retry.pdf' &&
            array_column($copy['questions'],'prompt')===array_column($retry['questions'],'prompt') &&
            array_column($copy['questions'],'number')===array_column($retry['questions'],'number') &&
            stemStudioImportRetryPlan($stored,$key)===null,'An interrupted retry lost its source or became reusable');
        foreach ($copy['questions'] as $q) {
            selectionCheck(!$q['approved'] && !$q['verified'] && !$q['answerVerified'] && !empty($q['sourceWarning']) &&
                !array_intersect(['answerCheck','answerSeal','sourceCheck'],array_keys($q)),'Recovery retained an approval or a check');
        }
    }
    $before=stemStudioLoad($db,1,1,'lastImport');
    $oversize=$retry;
    $oversize['reviewNotes']=str_repeat('x',2500000);
    try {
        stemStudioSave($db,1,1,'lastImport',$revision,stemStudioBeginImport('Large.pdf',$key,null,$prior,$oversize));
        throw new RuntimeException('An oversized retry replaced the last checkpoint');
    } catch (InvalidArgumentException $expected) {}
    selectionCheck(stemStudioLoad($db,1,1,'lastImport')===$before &&
        stemStudioLoad($db,1,1,'draft')===['revision'=>1,'document'=>$edited],'Recovery displaced a checkpoint or teacher edit');
}

stemStudioWorkspace(static function ($dir) {
    global $CFG;
    $CFG['GEN']['filesigsecret']=[bin2hex(random_bytes(32))];
    $models=['draft'=>['provider'=>'a','model'=>'primary'],'hint'=>['provider'=>'b','model'=>'check']];
    $pdf="$dir/exercises.pdf";
    file_put_contents($pdf,selectionPdf(3));
    $ready=static function (array $fields,array $pages) use ($models,$pdf) {
        $draft=['questions'=>[]];
        foreach ($pages as $page) {
            $q=['worksheetImport'=>true,'type'=>'number','sourcePage'=>$page,'tolerance'=>'0',
                'prompt'=>'Calculate. 8 + 4','number'=>'12','points'=>1];
            stemStudioUpdateVerification($q);
            $draft['questions'][]=$q;
        }
        return ['state'=>'ready','draft'=>$draft,'fingerprint'=>stemStudioImportFingerprint($pdf,false,$fields,$models)];
    };
    $prepare=static fn($fields,$job,$settings=null)=>stemStudioPrepareImport(
        $pdf,false,$fields+['reuse'=>'1'],$settings??$models,$job);
    foreach ([
        [[1,2,3],[[],['lastPage'=>'3'],['firstPage'=>'1','lastPage'=>'3']]],
        [[1],[['firstPage'=>'1'],['lastPage'=>'1'],['firstPage'=>'1','lastPage'=>'1']]],
        [[2],[['firstPage'=>'2'],['firstPage'=>'2','lastPage'=>'2']]],
        [[1,2],[['lastPage'=>'2'],['firstPage'=>'1','lastPage'=>'2']]],
    ] as [$pages,$forms]) {
        $key=null;
        foreach ($forms as $old) foreach ($forms as $new) {
            $result=$prepare($new,$ready($old,$pages));
            $key??=$result['fingerprint'];
            selectionCheck($result['plan']===[] && $result['fingerprint']===$key &&
                range($result['first'],$result['last'])===$pages,'An equivalent page selection missed its signed result');
        }
    }
    $all=$ready([],[1,1,2,3]);
    selectionCheck($prepare([],$all)['plan']===[],'More than one exercise per page prevented reuse');
    foreach ([
        [['firstPage'=>'1'],$all],[['firstPage'=>'2'],$all],[['reuse'=>'0'],$all],
        [[],$ready(['firstPage'=>'1'],[1])],[[],$ready([],[1,3])],[[],$ready([],[1,2,3,4])],
        [[],['state'=>'failed']+$all],[[],null],
    ] as [$form,$job]) selectionCheck($prepare($form,$job)['plan']===null,'Reused an unrelated or incomplete selection');
    $revised=$all;
    $revised['draft']['questions'][0]['number']='11';
    selectionCheck($prepare(['lastPage'=>'3'],$revised)['plan']===null,'Changed answers bypassed verification');
    $pending=$all;
    $pending['draft']['questions'][2]=['worksheetImport'=>true,'sourcePage'=>2,'type'=>'essay','prompt'=>'Name an element.'];
    $pending['draft']['reviewNotes']='1 responses need a manual key or rubric.';
    $selection=$prepare(['lastPage'=>'3'],$pending);
    selectionCheck($selection['plan']===[2],'A missing-key retry would repeat unrelated questions');
    selectionRetry($pending,$selection);

    // Verify Word authorization against original bytes and independently
    // supply the rendered page count. Never invoke the document service.
    $word="$dir/exercises.docx";
    file_put_contents($word,'Synthetic original Word upload');
    $reuse=['reuse'=>'1','firstPage'=>'1','lastPage'=>'3'];
    $wordKey=stemStudioImportFingerprint($word,true,[],$models);
    $saved=['fingerprint'=>$wordKey]+$all;
    selectionCheck(stemStudioFreeWordPreview($word,$reuse,$models,$saved),'Matching Word selection lost its free preview');
    foreach ([[$word,[],$saved],[$pdf,$reuse,$saved],[$word,$reuse,$all],
        [$word,$reuse,['fingerprint'=>$wordKey]+$revised],[$word,$reuse,['fingerprint'=>$wordKey]+$pending],
        [$word,['reuse'=>'1','firstPage'=>'4'],$saved],[$word,$reuse,null]] as [$path,$request,$prior]) {
        selectionCheck(!stemStudioFreeWordPreview($path,$request,$models,$prior),'A new Word conversion bypassed its request budget');
    }
    $wordHash=hash_file('sha256',$word);
    selectionCheck(stemStudioImportSelection($wordHash,true,$reuse,$models,$saved,3)['plan']===[] &&
        stemStudioImportSelection($wordHash,true,$reuse,$models,$saved,4)['plan']===null &&
        stemStudioImportSelection($wordHash,true,['reuse'=>'1'],$models,$saved,4)['plan']===null,
        'A tentative Word preview overrode a different rendered page count');
    foreach ([['draft'=>['provider'=>'b','model'=>'primary']],['hint'=>['model'=>'different']],['review'=>['model'=>'third']]] as $change) {
        selectionCheck($prepare([],$all,$change+$models)['plan']===null,'Model settings did not invalidate reuse');
    }
    $CFG['GEN']['stem_worksheet_terra_primary']=false;
    selectionCheck($prepare([],$all)['plan']===null,'Changed processing route reused the prior result');
    unset($CFG['GEN']['stem_worksheet_terra_primary']);
    file_put_contents($pdf,"% altered\n",FILE_APPEND);
    selectionCheck($prepare([],$all)['plan']===null,'An unrelated document reused the saved answers');
    $invalid=static function (array $fields) use ($prepare,$all) {
        try {
            $prepare($fields,$all);
            throw new RuntimeException('Accepted an invalid input before replacing the last import');
        } catch (InvalidArgumentException $expected) {}
    };
    $invalid(['firstPage'=>'3','lastPage'=>'2']);
    $invalid(['lastPage'=>'4']);
    file_put_contents($pdf,selectionPdf(21));
    $invalid([]);
    selectionCheck($prepare(['firstPage'=>'2','lastPage'=>'21'],null)['last']===21,'A valid 20-page subset was rejected');
    file_put_contents($pdf,"%PDF-1.4\n");
    $invalid([]);
    file_put_contents($pdf,'unreadable');
    $invalid([]);
    imagepng(imagecreatetruecolor(3,2),$pdf);
    $invalid(['firstPage'=>'2']);
    $image=$prepare([],null);
    selectionCheck($image['mime']==='image/png' && $image['first']===1 && $image['last']===1,'Unexpected image bounds');
    file_put_contents($pdf,substr($image['data'],0,30));
    $invalid([]);
});
echo "Validated worksheet selections, cache isolation and legacy aliases passed\n";
