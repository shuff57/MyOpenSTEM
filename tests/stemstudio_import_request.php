<?php
// Real upload validation, revision checks and ledger. Only the actual
// converter is replaced, and no live service or persistent DB is needed.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
require_once __DIR__.'/../includes/stemstudioimportrequest.php';
require_once __DIR__.'/../includes/stemstudiosource.php';
const STEM_STUDIO_IMPORT_EXPIRY=2690;

class RequestFixtureDb extends PDO {
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        return parent::prepare(str_replace('INSERT IGNORE INTO','INSERT OR IGNORE INTO',$query),$options);
    }
}

function requestCheck(bool $ok,string $message): void {
    if (!$ok) throw new LogicException($message);
}
function requestRefused(string $exception,callable $submit): void {
    try {
        $submit();
        throw new LogicException('Expected the request to be refused');
    } catch (Throwable $error) {
        if (!$error instanceof $exception) throw $error;
    }
}

stemStudioWorkspace(static function ($dir) {
    global $CFG,$DBH;
    $CFG['GEN']=['stem_ai_url'=>'disabled://local','stem_ai_model'=>'synthetic','filesigsecret'=>[random_bytes(32)]];
    $_SESSION=[];
    $db=$DBH=new RequestFixtureDb('sqlite::memory:');
    $db->exec('CREATE TABLE imas_stemstudio (assessmentid INT,ownerid INT,kind TEXT,revision INT,document TEXT,
        modified INT,PRIMARY KEY(assessmentid,ownerid,kind))');
    $path="$dir/exercise.png";
    imagepng(imagecreatetruecolor(12,12),$path);
    $bytes=file_get_contents($path);
    $body=['filename'=>'Practice.png','data'=>base64_encode($bytes)];
    $read=static fn()=>stemStudioLoad($db,1,1,'lastImport');
    $noDispatch=static fn()=>throw new LogicException('Unexpected dispatch');
    $json=static fn($request)=>stemStudioJsonImport($db,1,1,$dir,$request,$noDispatch);
    $form=static fn()=>stemStudioSubmitImport($db,1,1,$dir,$path,'Copy.png',false,['reuse'=>'1'],$noDispatch);
    $calls=0;
    $convert=static function ($input,$title,$file) use (&$calls,$dir,$read,$json,$form,$body,$bytes) {
        $calls++;
        $active=$read()['document'];
        requestCheck($input['bytes']===$bytes && $input['type']==='image' && $input['firstPage']===1 &&
            $input['lastPage']===1 && $input['fullConversion']===($calls>1) && $input['reuseFigures']===($calls===1),
            'Wrong bytes, selection or explicit conversion policy');
        requestCheck($active['state']==='running' && $active['usageFile']===$file &&
            $active['selection']===['first'=>1,'last'=>1] && is_callable($input['pageProgress']),
            'A request ran without a reservation');
        requestRefused(StemStudioConflict::class,fn()=>$json($body));
        requestRefused(StemStudioConflict::class,fn()=>$json(['reuse'=>false]+$body));
        requestRefused(StemStudioConflict::class,$form);
        $meter=new StemStudioUsage($dir,'claude',$file);
        $meter->write(['pages'=>1]);
        $meter->write(['start'=>1,'model'=>'claude-haiku-5-5','stage'=>'conversion']);
        $meter->write(['end'=>1,'status'=>200,'usage'=>['input_tokens'=>10,'output_tokens'=>1]]);
        $q=['worksheetImport'=>true,'type'=>'number','sourcePage'=>1,'prompt'=>'Calculate. 8 + 4',
            'number'=>'12','points'=>1,'tolerance'=>'0'];
        stemStudioUpdateVerification($q);
        $draft=['title'=>$title,'sourceLabel'=>$title,'questions'=>[$q],'reviewNotes'=>''];
        $input['checkpoint']('answers',$draft);
        $progress=stemStudioLatestImport($read()['document'],$dir);
        requestCheck($progress['usage']['calls']===1 && $progress['usage']['running'] &&
            $progress['progress']['keyed']===1 && !isset($progress['conversion']['draft']) &&
            !str_contains(json_encode($progress),$file),'Missing progress or private data exposed');
        $meter->write(['finished'=>time(),'questions'=>1,'success'=>true]);
        return $draft;
    };
    $first=stemStudioJsonImport($db,1,1,$dir,$body+['draftRevision'=>0],$convert);
    $ready=$read();
    $initialLink=$first['draft']['sourceLinks'][0]??null;
    requestCheck($initialLink && hash_equals(hash('sha256','studio-source-v1:'.$initialLink['batch'].':'.hash('sha256',$bytes)),
        $initialLink['match']) && $first['draft']['sourceLinks']===$ready['document']['draft']['sourceLinks'] &&
        !str_contains(json_encode($initialLink),$body['data']),'The ready draft did not retain a private source link.');
    $reopened=stemStudioLatestImport($ready['document'],$dir)['conversion']['draft'];
    requestCheck((stemStudioReconnectGroups($reopened,1,1)[0]['indices']??[])===[0] &&
        !stemStudioReconnectGroups($reopened+['published'=>[9]],1,1),'The original must reopen only while editable.');
    $noRoom=$reopened;
    unset($noRoom['sourceLinks']);
    $noRoom['notes']=str_repeat('Z',2499970-strlen(json_encode($noRoom)));
    requestCheck(stemStudioRetainSourceLinks($noRoom,[$initialLink])===$noRoom,'Source matching crowded out the draft.');
    $partial=stemStudioCheckpoint([], 'answers', $reopened);
    requestCheck(!isset($partial['draft']['sourceLinks']),'An unverified retry retained the last upload links.');
    foreach ([[true,1,1],[false,2,2],[false,1,2],[false,0,1]] as [$word,$firstPage,$lastPage]) {
        $candidate=$reopened;
        stemStudioRememberSource($candidate,$bytes,$word,$firstPage,$lastPage,1,1);
        requestCheck(!isset($candidate['sourceLinks']),'An incomplete selection or Word preview acquired a link.');
    }
    requestCheck($ready['revision']===3 && $first['importRevision']===3 && $ready['document']['state']==='ready' &&
        $first['usage']['calls']===1 && !$first['usage']['partial'] && $first['usage']['total']>0 &&
        !str_contains(json_encode($first),$ready['document']['usageFile']),'First result was not metered exactly once');
    foreach ([$form(),$json($body),$json($body+['firstPage'=>1,'lastPage'=>'1'])] as $repeat) {
        requestCheck((stemStudioReconnectGroups($repeat['draft'],1,1)[0]['indices']??[])===[0] &&
            $initialLink['batch']!==$repeat['draft']['sourceLinks'][0]['batch'],'Repeated uploads must not share an identity.');
        requestCheck($repeat['reused'] && $repeat['importRevision']===3 && $repeat['usage']===$first['usage'] &&
            $repeat['draft']['questions']===$first['draft']['questions'],'Cross-format reuse failed');
    }
    requestRefused(StemStudioImportDraftConflict::class,fn()=>$json($body+['draftRevision'=>1]));
    requestRefused(StemStudioImportDraftConflict::class,fn()=>$json($body+['draftRevision'=>1,'reuse'=>false]));
    requestRefused(StemStudioImportDraftConflict::class,fn()=>stemStudioSubmitImport($db,1,1,$dir,$path,'Copy.png',
        false,['draftRevision'=>'1'],$noDispatch));
    requestRefused(StemStudioConflict::class,fn()=>stemStudioConfirmImportRevision($db,1,1,$ready['revision']-1));
    foreach ([['draftRevision'=>null],['draftRevision'=>true],['draftRevision'=>-1],['draftRevision'=>[]],
        ['data'=>[]],['data'=>'!'],['data'=>base64_encode('not a worksheet')],
        ['filename'=>''],['firstPage'=>2],['lastPage'=>true],['reuse'=>[]],['reuse'=>'unknown']] as $bad) {
        requestRefused(InvalidArgumentException::class,fn()=>$json($bad+$body));
    }
    requestRefused(InvalidArgumentException::class,fn()=>$json([
        'data'=>str_repeat('A',4*intdiv(STEM_STUDIO_SOURCE_MAX_BYTES+2,3)+1)]+$body));
    requestCheck($read()===$ready && $calls===1 && array_sum($_SESSION['stem_model_calls']['worksheet'])===1 &&
        count(glob("$dir/*.jsonl"))===1,'A rejected or repeated upload displaced the result or spent another request');
    foreach ([false,'0'] as $force) {
        $fresh=stemStudioJsonImport($db,1,1,$dir,$body+['reuse'=>$force],$convert);
        requestCheck($fresh['usage']['total']===$calls*$first['usage']['total'] &&
            ($fresh['reused']??false)===false,'Fresh request skipped dispatch or miscounted prior costs');
    }
    $fresh=stemStudioSubmitImport($db,1,1,$dir,$path,'Form.png',false,[],$convert);
    requestCheck($calls===4 && $json($body)['usage']===$fresh['usage'] && count(glob("$dir/*.jsonl"))===4,
        'JSON repeat did not reuse a completed multipart form');
    // A different tab publishes after the import starts. The completed
    // conversion is recoverable without reprocessing or editing the saved draft.
    $published=['title'=>'Newly published','questions'=>$first['draft']['questions'],'published'=>[9]];
    $publish=static function ($input,$title,$file) use ($db,$published,$convert) {
        $result=$convert($input,$title,$file);
        stemStudioSave($db,1,1,'draft',0,$published);
        return $result;
    };
    requestRefused(StemStudioImportDraftConflict::class,fn()=>stemStudioSubmitImport($db,1,1,$dir,$path,'Delayed.png',
        false,['draftRevision'=>'0'],$publish));
    $latest=$read();
    $recovered=$json($body+['draftRevision'=>1]);
    requestCheck($latest['document']['state']==='ready' && $latest['document']['title']==='Delayed.png' &&
        $recovered['reused'] && $recovered['importRevision']===$latest['revision'] &&
        $recovered['usage']['total']===5*$first['usage']['total'] &&
        stemStudioLoad($db,1,1,'draft')===['revision'=>1,'document'=>$published],
        'Delayed completion overwrote a publication, lost questions or charged a repeat');
    $_SESSION['stem_model_calls']['worksheet']=[intdiv(time(),900)=>12];
    $before=$read();
    requestRefused(StemStudioModelBudgetExceeded::class,fn()=>$json($body+['reuse'=>false]));
    requestCheck($json($body)['reused'] && $read()===$before && $calls===5,
        'Exhausted budget bypass or refusal of a free exact repeat');
});
echo "Shared JSON and multipart claim, retries, cache, progress, ledger and limits passed\n";
