<?php
// Resume only an explicit, unchanged request for a missing-key repair.
// The private test DB, two-page PDF and converter are all synthetic.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
require_once __DIR__.'/../includes/stemstudioimportrequest.php';
require_once __DIR__.'/../includes/stemstudiosource.php';
const STEM_STUDIO_IMPORT_EXPIRY=2690;

function repairCheck(bool $ok,string $message): void {
    if (!$ok) throw new LogicException($message);
}
final class InterruptedRepair extends RuntimeException {}
final class RepairTestDatabase extends PDO {
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        return parent::prepare(str_replace('INSERT IGNORE INTO','INSERT OR IGNORE INTO',$query),$options);
    }
}

stemStudioWorkspace(static function ($dir) {
    global $CFG,$DBH;
    $CFG['GEN']=['stem_ai_url'=>'disabled://local','stem_ai_model'=>'synthetic','filesigsecret'=>[random_bytes(32)]];
    $db=$DBH=new RepairTestDatabase('sqlite::memory:');
    $db->exec('CREATE TABLE imas_stemstudio (assessmentid INT,ownerid INT,kind TEXT,revision INT,document TEXT,
        modified INT,PRIMARY KEY(assessmentid,ownerid,kind))');
    $pdf="%PDF-1.4\n";
    $page='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 100 100] >>';
    $xref="xref\n0 5\n0000000000 65535 f \n";
    foreach (['<< /Type /Catalog /Pages 2 0 R >>','<< /Type /Pages /Kids [3 0 R 4 0 R] /Count 2 >>',$page,$page] as $i=>$obj) {
        $xref.=sprintf("%010d 00000 n \n",strlen($pdf));
        $pdf.=($i+1)." 0 obj\n$obj\nendobj\n";
    }
    $pdf.=$xref."trailer\n<< /Size 5 /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
    $path="$dir/worksheet.pdf";
    file_put_contents($path,$pdf);
    $models=StemStudioWorksheetModels::models();
    $key=stemStudioImportFingerprint($path,false,[],$models);
    $verified=['worksheetImport'=>true,'type'=>'essay','prompt'=>'Name an inert gas.',
        'sourcePage'=>1,'referenceKey'=>'Argon','answerCheck'=>'blind'];
    $verified['answerSeal']=stemStudioAnswerSeal($verified);
    stemStudioUpdateVerification($verified);
    $missing=['worksheetImport'=>true,'sourcePage'=>2,'type'=>'essay','prompt'=>'Name an alkali metal.'];
    $draft=['title'=>'Original.pdf','sourceLabel'=>'Original.pdf','questions'=>array_merge(array_fill(0,4,$verified),[$missing]),
        'reviewNotes'=>'1 responses need a manual key or rubric.'];
    $ready=['state'=>'ready','fingerprint'=>$key,'draft'=>$draft,'started'=>time()-10,'title'=>'Original.pdf'];
    $read=static fn()=>stemStudioLoad($db,1,1,'lastImport');
    $install=static function ($document,$revision) use ($db) {
        $db->prepare("INSERT OR REPLACE INTO imas_stemstudio VALUES (1,1,'lastImport',?,?,0)")
            ->execute([$revision,json_encode($document,JSON_THROW_ON_ERROR)]);
    };
    $install($ready,1);
    $teacher=['title'=>'My edited question','questions'=>[['type'=>'essay','prompt'=>'Retain this edit.','approved'=>true]]];
    $db->prepare("INSERT INTO imas_stemstudio VALUES (1,1,'draft',2,?,0)")->execute([json_encode($teacher)]);
    $assertHeld=static function () use ($read,$db,$verified) {
        $raw=$read()['document'];
        foreach ([$raw,stemStudioReadImport($db,1,1)['document']] as $record) {
            $view=stemStudioLatestImport($record,null);
            $copy=$view['conversion'];
            repairCheck($copy['state']==='failed' && $view['progress']===null && count($copy['draft']['questions'])===5 &&
                !isset($copy['before']) && !str_contains(json_encode($view),$verified['answerSeal']) &&
                stemStudioImportRetryPlan($record,$record['fingerprint'])===null,'A recovery became trusted or exposed the baseline');
            foreach ($copy['draft']['questions'] as $q) {
                repairCheck(!$q['approved'] && !$q['verified'] && !$q['answerVerified'] && !empty($q['sourceWarning']) &&
                    !isset($q['answerCheck']) && !isset($q['answerSeal']),'A partial response inherited a check');
            }
        }
    };
    $attempt=static function ($expected,$fields=[],$mode='stop') use ($db,$path,$read,&$draft,$pdf) {
        $_SESSION=[];
        $calls=0;
        $convert=static function ($input,$title,$usage) use ($expected,$read,$draft,$mode,&$calls,&$active) {
            $calls++;
            $active=$read();
            repairCheck($input['retryIndices']===$expected && $input['retryDraft']===($expected?$draft:null),
                "Unexpected repair plan in $mode");
            $view=stemStudioLatestImport($active['document'],null);
            repairCheck($view['conversion']['state']==='running' && !isset($view['conversion']['draft']) &&
                !isset($view['conversion']['before']),'In-flight answers escaped');
            if ($mode==='changed') {
                $next=$draft;
                $next['questions'][4]['referenceKey']='Sodium';
                $input['checkpoint']('answers',$next);
            }
            if ($mode==='success') {
                $next=$draft;
                $next['title']=$title;
                $next['questions'][4]['referenceKey']='Sodium';
                return $next;
            }
            throw new InterruptedRepair();
        };
        try {
            if ($mode==='legacy') {
                stemStudioJsonImport($db,1,1,null,['filename'=>'Other name.pdf','data'=>base64_encode($pdf)],$convert);
            } else stemStudioSubmitImport($db,1,1,null,$path,'Retry.pdf',false,$fields+['reuse'=>'1'],$convert);
            repairCheck($mode==='success','An interrupted repair returned a cached result');
        } catch (InterruptedRepair $expectedError) {}
        repairCheck($calls===1 && array_sum($_SESSION['stem_model_calls']['worksheet'])===1,'Unexpected request count');
        return $active;
    };
    $running=$attempt([4]);
    $failed=$read();
    $assertHeld();
    $attempt([4],['firstPage'=>'1','lastPage'=>'2']);
    $attempt([4],[],'legacy');
    $assertHeld();
    $running['document']['started']=time()-STEM_STUDIO_IMPORT_EXPIRY-1;
    $install($running['document'],$running['revision']);
    $assertHeld();
    $attempt([4]);

    $reset=static fn()=>$install($failed['document'],$failed['revision']);
    foreach ([['reuse'=>'0'],['firstPage'=>'2'],['lastPage'=>'1']] as $fields) {
        $reset();
        $attempt(null,$fields,'new request');
    }
    foreach (['revision','held edit','seal','selection','new progress','identity','settings','file'] as $case) {
        $changed=$failed['document'];
        if ($case==='held edit') $changed['draft']['questions'][0]['prompt']='Updated wording';
        if ($case==='seal') $changed['before']['retry']['draft']['questions'][0]['answerSeal']='stale';
        if ($case==='selection') $changed['selection']['last']=1;
        if ($case==='new progress') $changed['checkpointAt']=time();
        if ($case==='identity') $changed['fingerprint']='changed';
        if ($case==='settings') $CFG['GEN']['stem_worksheet_terra_primary']=false;
        if ($case==='file') file_put_contents($path,$pdf."\n");
        $install($changed,$failed['revision']+(int)($case==='revision'));
        $attempt(null,[],$case);
        unset($CFG['GEN']['stem_worksheet_terra_primary']);
        file_put_contents($path,$pdf);
    }
    $reset();
    $attempt([4],[],'changed');
    $progress=$read()['document'];
    repairCheck(!isset($progress['before']) && $progress['draft']['questions'][4]['referenceKey']==='Sodium',
        'A real checkpoint retained the old baseline or lost the new answer');
    $attempt(null,[],'newer checkpoint');
    $reset();
    $attempt([4],[],'success');
    $finished=$read()['document'];
    repairCheck($finished['state']==='ready' && !isset($finished['before']) && !isset($finished['checkpointAt']) &&
        $finished['draft']['questions'][4]['referenceKey']==='Sodium','Finished repair retained stale evidence');
    // When the two copies exceed the shared document limit, only one
    // private carry row may exist. Success must retire that row as well.
    $draft['padding']=str_repeat('x',1300000);
    $ready['draft']=$draft;
    $install($ready,1);
    $count=static fn()=>(int)$db->query("SELECT COUNT(*) FROM imas_stemstudio WHERE kind LIKE 'carry%'")->fetchColumn();
    foreach ([1,2] as $attemptNo) {
        $attempt([4]);
        $assertHeld();
        repairCheck($count()===1 && stemStudioImportCarry($read()['document'])!==null,
            'A large interrupted repair lost or accumulated private copies');
    }
    $attempt([4],[],'success');
    repairCheck($count()===0,'A successful large repair leaked its private copy');
    repairCheck(stemStudioLoad($db,1,1,'draft')===['revision'=>2,'document'=>$teacher],'A repair changed teacher work');
});
echo "Explicit interrupted repairs, revision and source guards, held recovery and retirement passed\n";
