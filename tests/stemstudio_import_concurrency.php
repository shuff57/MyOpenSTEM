<?php
// Two independent local sessions. Pause each at a read, claim or checkpoint
// to exercise the actual revision guards without timers or provider requests.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
const STEM_STUDIO_IMPORT_EXPIRY=2690;
final class ImportTestDb extends PDO {
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        return parent::prepare(str_replace('INSERT IGNORE INTO','INSERT OR IGNORE INTO',$query),$options);
    }
}

function importCheck(bool $ok,string $reason): void {
    if (!$ok) throw new LogicException($reason);
}
function blockedImport(callable $operation): void {
    try {
        $operation();
        throw new LogicException('A stale request accessed the import slot');
    } catch (StemStudioConflict $expected) {}
}

$fixtures=stemStudioWorkspace(static function ($dir) {
    global $CFG;
    $CFG['GEN']['filesigsecret']=[random_bytes(32)];
    $a=new ImportTestDb("sqlite:$dir/session.db");
    $b=new ImportTestDb("sqlite:$dir/session.db");
    $a->exec('CREATE TABLE imas_stemstudio(assessmentid INT,ownerid INT,kind TEXT,revision INT,document TEXT,
        modified INT,PRIMARY KEY(assessmentid,ownerid,kind))');
    $teacher=['title'=>'Teacher edits','questions'=>[['title'=>'Keep this edit','prompt'=>'Describe your observation.',
        'type'=>'essay','approved'=>true,'points'=>2]]];
    stemStudioSave($a,1,1,'draft',0,$teacher);
    $models=['draft'=>['model'=>'primary'],'hint'=>['model'=>'checker']];
    $hash=hash('sha256','Practice');
    $key=stemStudioImportDigest($hash,false,['firstPage'=>'1','lastPage'=>'2'],$models);
    $other=stemStudioImportDigest($hash,false,['firstPage'=>'3','lastPage'=>'3'],$models);
    $new=static fn($title,$fingerprint,$from,$to,$previous=null)=>stemStudioReserveSelection(
        stemStudioBeginImport($title,$fingerprint,null,['total'=>789,'partial'=>true],null),$from,$to,$previous);
    $read=static fn($db)=>stemStudioLoad($db,1,1,'lastImport')['document'];
    $save=static fn($db,$revision,$row)=>stemStudioSave($db,1,1,'lastImport',$revision,$row)['revision'];
    $reuse=static fn($job,$fields=[])=>stemStudioImportSelection($hash,false,$fields+
        ['reuse'=>'1','firstPage'=>'1','lastPage'=>'2'],$models,$job,3)['plan'];
    $question=static function ($page,$file) {
        $q=['worksheetImport'=>true,'type'=>'number','prompt'=>'Calculate. 8 + 4','number'=>'12','points'=>1,
            'title'=>'Saved exercise '.$page,'sourceLabel'=>$file,'sourcePage'=>$page,'tolerance'=>'0'];
        stemStudioUpdateVerification($q);
        return $q;
    };
    $draft=['title'=>'Practice.pdf','sourceLabel'=>'Practice.pdf','reviewNotes'=>'',
        'questions'=>[$question(1,'Practice.pdf'),$question(2,'Practice.pdf')]];

    // Both sessions see an empty slot. Neither the same file nor a different
    // upload may start after the other has reserved the first revision.
    $first=stemStudioAvailableImport($a,1,1);
    $otherReader=stemStudioAvailableImport($b,1,1);
    $running=$new('Practice.pdf',$key,1,2);
    $rev=$save($a,$first['revision'],$running);
    blockedImport(fn()=>$save($b,$otherReader['revision'],$running));
    blockedImport(fn()=>$save($b,$otherReader['revision'],$new('Other.pdf','different',3,3)));
    blockedImport(fn()=>stemStudioAvailableImport($b,1,1));
    importCheck(!stemStudioAvailableImport($b,2,1)['document'] && !stemStudioAvailableImport($b,1,2)['document'],
        'An unrelated assessment or teacher inherited the lock');

    // A recent checkpoint keeps an old but active worker in control.
    $running['started']=time()-STEM_STUDIO_IMPORT_EXPIRY-500;
    $next=stemStudioCheckpoint($running,'answers',$draft);
    stemStudioSaveImportCheckpoint($a,1,1,$rev,$running,$next);
    $record=$read($b);
    $live=stemStudioLatestImport($record,$dir);
    importCheck($live['usage']['running'] && $live['progress']['seconds']>STEM_STUDIO_IMPORT_EXPIRY &&
        $live['progress']['questions']===2 && !isset($live['conversion']['draft']) &&
        !isset($live['conversion']['checkpointAt']),'Fresh checkpoint expired, reset elapsed time, or leaked data');
    importCheck(stemStudioImportRunning(['state'=>'running','started'=>time(),'checkpointAt'=>1]) &&
        !stemStudioImportRunning(['state'=>'failed','started'=>time(),'checkpointAt'=>time()]),
        'An older timestamp expired a new job or revived a failed one');
    blockedImport(fn()=>stemStudioAvailableImport($b,1,1));
    $complete=['state'=>'ready','draft'=>$draft]+$running;
    unset($complete['stage'],$complete['keys'],$complete['checkpointAt']);
    $rev=$save($a,$rev,$complete);
    $prior=stemStudioAvailableImport($b,1,1);
    stemStudioConfirmImportRevision($b,1,1,$prior['revision']);
    importCheck($reuse($prior['document'])===[],'A finished matching upload was charged again');

    // A different range starts while a cache hit is being prepared.
    $replacement=$new('Practice.pdf',$other,3,3,$complete);
    $rev=$save($a,$rev,$replacement);
    blockedImport(fn()=>stemStudioConfirmImportRevision($b,1,1,$prior['revision']));
    $live=stemStudioLatestImport($read($b),null);
    importCheck($live['progress']['questions']===0 && !str_contains(json_encode($live),'Saved exercise') &&
        !isset($live['conversion']['before']) && !str_contains(json_encode($live),$key),
        'An in-flight replacement exposed its previous questions, progress, or private cache key');
    $replacement['state']='failed';
    $rev=$save($a,$rev,$replacement);
    $available=stemStudioAvailableImport($b,1,1)['document'];
    $restored=stemStudioLatestImport($read($b),$dir);
    importCheck($restored['conversion']['draft']===$draft && $restored['conversion']['selection']===['first'=>1,'last'=>2] &&
        $restored['conversion']['interruptedUpload']===['title'=>'Practice.pdf','selection'=>['first'=>3,'last'=>3]] &&
        $restored['usage']['total']===789 && $restored['usage']['partial'] && !str_contains(json_encode($restored),$key),
        'An early failure displaced the previous selection, exposed its cache key or reset the ledger');
    importCheck($reuse($available)===[] && $reuse($available,['firstPage'=>'3','lastPage'=>'3'])===null &&
        $reuse($available,['reuse'=>'0'])===null,'A recovered upload bypassed range or explicit reprocessing choices');
    $changed=$available;
    $changed['draft']['questions'][0]['number']='13';
    importCheck($reuse($changed)===null,'Recovery bypassed an invalidated answer');

    // A crashed redraw cannot strand an otherwise valid cache entry.
    $redraw=['state'=>'running','stage'=>'redraw','started'=>time()-3600]+$complete;
    $rev=$save($b,$rev,$redraw);
    importCheck(stemStudioLatestImport($read($a),null)['conversion']['state']==='ready' &&
        $reuse(stemStudioAvailableImport($a,1,1)['document'])===[],'Expired redraw appeared ready but could not be reused');

    // Only a real saved page should displace the fallback. If this upload
    // later stalls, the old worker must not write into its replacement.
    $lab=$new('Lab.pdf','lab',5,8,stemStudioAvailableImport($a,1,1)['document']);
    $rev=$save($a,$rev,$lab);
    $from=['first'=>5,'last'=>8,'through'=>4];
    stemStudioSaveImportCheckpoint($a,1,1,$rev,$lab,stemStudioPageCheckpoint($lab,$from,['questions'=>[]]));
    importCheck(isset($lab['before']) && !isset($lab['before']['before']),'Empty progress dropped or nested prior work');
    $tooLarge=static function ($db,&$revision,&$slot,$draft) use ($read) {
        $prior=$read($db);
        $current=$revision;
        $draft['reviewNotes']=str_repeat('x',2500001);
        blockedImport(static function () use ($db,&$revision,&$slot,$draft) {
            stemStudioSaveImportCheckpoint($db,1,1,$revision,$slot,stemStudioCheckpoint($slot,'answers',$draft));
        });
        importCheck($revision===$current && $slot===$prior && $read($db)===$prior,
            'An oversized checkpoint replaced or advanced the recoverable copy');
        return stemStudioLatestImport(['state'=>'failed']+$slot,null)['conversion'];
    };
    importCheck($tooLarge($a,$rev,$lab,$draft)['draft']===$draft,'An oversized first batch displaced a finished upload');
    $prefix=['title'=>'Lab.pdf','sourceLabel'=>'Lab.pdf','questions'=>[$question(5,'Lab.pdf'),$question(6,'Lab.pdf')]];
    $from['through']=6;
    stemStudioSaveImportCheckpoint($a,1,1,$rev,$lab,stemStudioPageCheckpoint($lab,$from,$prefix));
    importCheck(!isset($lab['before']) && $lab['partialPages']===$from,'A new saved prefix inherited another upload');
    $afterSize=$tooLarge($a,$rev,$lab,$draft);
    importCheck($afterSize['partialPages']===$from && $afterSize['draft']===$lab['draft'],
        'An oversized later batch displaced a saved prefix');
    $lab['started']=$lab['checkpointAt']=time()-3600;
    $rev=$save($a,$rev,$lab);
    $stale=$rev;
    $prior=stemStudioAvailableImport($b,1,1);
    $another=$new('Geometry <test>.pdf','graphics',2,3,$prior['document']);
    $another['started']=time()-3600;
    $rev=$save($b,$rev,$another);
    blockedImport(fn()=>$save($a,$stale,$complete));
    blockedImport(fn()=>stemStudioSaveImportCheckpoint($a,1,1,$stale,$lab,$next));
    $partial=stemStudioLatestImport($read($a),null);
    $copy=$partial['conversion'];
    importCheck($copy['state']==='failed' && $copy['title']==='Lab.pdf' && $copy['partialPages']===$from &&
        $copy['draft']===$lab['draft'] && !$copy['draft']['questions'][0]['approved'] &&
        !$copy['draft']['questions'][0]['verified'] && $copy['interruptedUpload']['title']==='Geometry <test>.pdf' &&
        $reuse(stemStudioAvailableImport($a,1,1)['document'])===null,'Stale work replaced, promoted, or mislabeled a partial draft');
    importCheck(stemStudioLoad($b,1,1,'draft')===['revision'=>1,'document'=>$teacher],'A retry reset the teacher draft');

    // A nearly full record must never block the next upload, even when its
    // contents do not compress. Padding isolates the DB envelope from the
    // individual question limits. Never print it in the browser fixture.
    $large=$complete;
    $large['draft']['padding']='';
    $large['draft']['padding']=substr(strtr(base64_encode(random_bytes(1875000)),'+/','-_'),0,
        2499992-strlen(json_encode($large)));
    importCheck(strlen(json_encode($large))===2499992,'Unexpected fixture size');
    $rev=$save($a,$rev,$large);
    $owner=$new('Other.pdf','other',1,2,$large);
    $a->exec("CREATE TRIGGER reject_carry BEFORE INSERT ON imas_stemstudio WHEN NEW.kind LIKE 'carry%'
        BEGIN SELECT RAISE(ABORT,'Simulated carry write failure'); END");
    try {
        stemStudioStoreImport($a,1,1,$rev,$owner);
        throw new LogicException('A simulated private copy failure did not roll back the new claim');
    } catch (PDOException $expected) {}
    $a->exec('DROP TRIGGER reject_carry');
    importCheck($read($b)===$large && !$a->inTransaction(),'A failed overflow save displaced the existing draft');
    $count=static fn()=>(int)$a->query("SELECT COUNT(*) FROM imas_stemstudio WHERE kind LIKE 'carry%'")->fetchColumn();
    $carry=null;
    for ($attempt=0;$attempt<3;$attempt++) {
        $rev=stemStudioStoreImport($a,1,1,$rev,$owner,$carry);
        $carry=stemStudioImportCarry($owner);
        $active=stemStudioLatestImport(stemStudioReadImport($b,1,1)['document'],null);
        importCheck($carry && $count()===1 && strlen(json_encode($active))<1000 &&
            !str_contains(json_encode($active),$carry) && !isset($active['conversion']['before']) &&
            !isset($active['conversion']['draft']),'Overflow copy accumulated or appeared during an active request');
        importCheck(!stemStudioLoad($b,1,2,$carry)['document'] && !stemStudioLoad($b,2,1,$carry)['document'],
            'Overflow data escaped the assessment or teacher');
        $stage=stemStudioCheckpoint($owner,'answers',$draft);
        blockedImport(fn()=>stemStudioStoreImport($b,1,1,$rev-1,$stage,$carry));
        importCheck($count()===1,'A late worker removed the current recovery record');
        if ($attempt===2) break;
        if ($attempt===0) $owner['state']='failed';
        else $owner['started']=time()-3600;
        $rev=$save($a,$rev,$owner);
        $last=stemStudioAvailableImport($b,1,1);
        importCheck($last['carry']===$carry && $last['document']['draft']===$large['draft'] &&
            $reuse($last['document'])===[],'Lost a large upload on failure or expiration');
        $owner=$new('Other.pdf','other',1,2,$last['document']);
    }
    stemStudioSaveImportCheckpoint($b,1,1,$rev,$owner,$stage);
    importCheck($count()===0 && !isset($read($a)['before']),'First real checkpoint retained an unused recovery record');
    return ['teacher'=>$teacher,'complete'=>$restored,'partial'=>$partial];
});
if (in_array('--fixture',$argv,true)) echo json_encode($fixtures,JSON_THROW_ON_ERROR);
else echo "Concurrent import claims, checkpoint activity, identity and recovery passed\n";
