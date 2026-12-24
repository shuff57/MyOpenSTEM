<?php
// Opt-in only. Run inside the disposable, internal-network studio fixture:
// podman exec -i -e STEM_STUDIO_DISPOSABLE_TEST=1 studio-structure-app php < tests/stemstudio_teacher_api.php
// Exercise real logins, permissions, request parsing and persistence. No API
// mocks, preloaded session state or external requests. One synthetic question
// is published to a disposable assignment and removed with the fixture.
if (PHP_SAPI !== 'cli' || getenv('STEM_STUDIO_DISPOSABLE_TEST') !== '1' ||
    getenv('IMATHAS_URL') !== 'http://localhost' || !is_file('/opt/imathas/bootstrap.php')) {
    exit(2);
}
if (!is_file('init_without_validate.php')) chdir(dirname(__DIR__));
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
require 'init_without_validate.php';
require_once 'includes/stemstudio.php';
require_once 'includes/stemstudioconversion.php';
require_once 'includes/stemstudioimportstatus.php';

class StudioApiFailure extends RuntimeException {}
function apiExpect(bool $ok, string $label): void {
    if (!$ok) throw new StudioApiFailure($label);
}
function fixtureQuery(string $sql, array $values): PDOStatement {
    global $DBH;
    $stmt = $DBH->prepare($sql);
    $stmt->execute($values);
    return $stmt;
}

// Use a loopback-only PHP server with an ephemeral port and the image's own
// app configuration. Do not inherit a proxy or follow any redirects.
function startFixtureServer(): void {
    global $server, $origin;
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    $origin = 'http://'.$address;
    $server = proc_open([PHP_BINARY, '-d', 'session.gc_probability=0', '-d', 'display_errors=0',
        '-S', $address, '-t', getcwd()], [['file','/dev/null','r'], ['file','/dev/null','w'],
        ['file','/dev/null','w']], $pipes);
    for ($i=0; $i<100 && proc_get_status($server)['running']; $i++) {
        $ready = @stream_socket_client('tcp://'.$address, $errno, $errstr, 0.1);
        if ($ready) {
            fclose($ready);
            return;
        }
        usleep(20000);
    }
    throw new StudioApiFailure('Local test server did not start');
}
function requestFixture(CurlHandle $client, string $path, string|array|null $post=null, array $headers=[]): array {
    global $origin, $sessions;
    $noStore = false;
    curl_setopt_array($client, [
        CURLOPT_URL=>$origin.$path, CURLOPT_HTTPHEADER=>['Host: localhost', ...$headers],
        CURLOPT_PROXY=>'', CURLOPT_PROTOCOLS=>CURLPROTO_HTTP, CURLOPT_FOLLOWLOCATION=>false,
        CURLOPT_TIMEOUT=>20, CURLOPT_RETURNTRANSFER=>true, CURLOPT_USERAGENT=>'Synthetic Studio API test',
        CURLOPT_HEADERFUNCTION=>function ($curl, $line) use (&$sessions, &$noStore) {
            if (preg_match('/^Set-Cookie: '.preg_quote(session_name(), '/').'=([a-zA-Z0-9,-]+);/i', $line, $m)) {
                $sessions[$m[1]] = true;
            }
            if (preg_match('/^Cache-Control: .*no-store/i', $line)) $noStore = true;
            return strlen($line);
        },
    ]);
    if ($post === null) curl_setopt($client, CURLOPT_HTTPGET, true);
    else curl_setopt($client, CURLOPT_POSTFIELDS, $post);
    $result = curl_exec($client);
    apiExpect(is_string($result), 'Loopback request failed');
    return [curl_getinfo($client, CURLINFO_RESPONSE_CODE), $result, $noStore];
}
function loginFixture(string $username, string $password, bool $teacher): array {
    global $route;
    $client = curl_init();
    curl_setopt($client, CURLOPT_COOKIEFILE, ''); // Memory-only cookies, one jar per login.
    [$status] = requestFixture($client, '/index.php', http_build_query([
        'username'=>$username, 'password'=>$password, 'tzname'=>'UTC', 'tzoffset'=>'0',
    ]), ['Content-Type: application/x-www-form-urlencoded']);
    apiExpect(in_array($status, [302,303], true), "Login returned HTTP $status");
    [$status, $page] = requestFixture($client, '/course/stemstudio.php?'.$route);
    $found = preg_match('/id="stem-studio"[^>]*data-token="([a-f0-9]{64})"/', $page, $match);
    apiExpect($teacher ? $status===200 && $found : $status===403 && !$found,
        "Unexpected studio access after login (HTTP $status)");
    return [$client, $match[1] ?? ''];
}
function fixtureApi(array $session, string $action, ?array $body=null, int $expected=200, string $view=''): array {
    global $route;
    [$client, $token] = $session;
    [$status, $text, $noStore] = requestFixture($client, '/course/stemstudio-api.php?'.$route.'&action='.$action.$view,
        $body===null ? null : json_encode($body, JSON_THROW_ON_ERROR),
        ['Content-Type: application/json', 'X-STEM-STUDIO: '.$token]);
    apiExpect($status===$expected, "$action expected HTTP $expected, received $status");
    $data = json_decode($text, true);
    apiExpect(is_array($data) && isset($data['error'])===($expected>=400), "$action returned an unexpected response");
    apiExpect($noStore, "$action omitted no-store");
    return $data;
}

// Saved images are public teaching artwork generated here from the local
// renderer. A different set of flags must never hide labels by assertion.
function fixtureStudentImage(array $teacher): string {
    if (!is_executable(STEM_STUDIO_ENGINE)) throw new StudioApiFailure('Mount the local verSHion engine.');
    $source='leaf-cross-section';
    $params=['show_answers'=>false,'stomata'=>'Closed'];
    $hidden=fixtureApi($teacher,'renderFigure',['id'=>$source,'params'=>$params]);
    $labelled=fixtureApi($teacher,'renderFigure',['id'=>$source,'params'=>['show_answers'=>true]+$params]);
    apiExpect(isset($hidden['id'],$labelled['id']) && $hidden['id']!==$labelled['id'],'Expected two distinct student and reference images');
    $item=['type'=>'string','title'=>'Leaf section','prompt'=>'Name the tissue indicated by 1. ___',
        'points'=>1,'blankanswer'=>'Epidermis','diagram'=>['id'=>$hidden['id'],'alt'=>'Numbered leaf section.',
            'source'=>$source,'params'=>array_reverse($params,true)]];
    $stale=$item;
    $stale['diagram']['id']=$labelled['id'];
    $reference=$stale;
    $reference['diagram']['params']['show_answers']=true;
    $reference['prompt']='Which tissue transports water? ___';
    $reference['blankanswer']='Xylem';
    $reference['diagram']['alt']='Labelled leaf section.';
    $draft=['title'=>'Checking student copies','questions'=>[$item,$stale,$reference]];
    $checks=fixtureApi($teacher,'check',compact('draft'))['checks'];
    apiExpect(str_contains($checks[0]['html']??'',$hidden['id']) && str_contains($checks[1]['error']??'','student copy') &&
        empty($checks[1]['html']) && str_contains($checks[2]['html']??'',$labelled['id']),
        'A stale labelled image passed or the legitimate reference was lost');
    apiExpect(str_contains(fixtureApi($teacher,'previewItem',['item'=>$stale])['check']['error']??'','student copy'),
        'A private preview released stale student artwork');
    fixtureApi($teacher,'trialItem',['item'=>$stale,'responses'=>['qn0'=>'Epidermis']],422);
    $exact=['type'=>'number','number'=>'1250','units'=>'mL','tolerance'=>'0','exactUnit'=>true,
        'prompt'=>'Enter a number followed by mL.','points'=>2];
    foreach (['1,250 mL'=>1,'1250 mL'=>1,'1250 ml'=>0,'1.25 L'=>0,'12,50 mL'=>0] as $text=>$want) {
        $trial=fixtureApi($teacher,'trialItem',['item'=>$exact,'responses'=>['qn0'=>$text]]);
        apiExpect(($trial['parts'][0]['credit']??null)===$want,'Trial credit changed with a literal unit');
    }
    return $hidden['id'];
}

// Actual multipart upload through the authenticated endpoint. Seed only the
// private last-import record. No configured model or live inference is needed.
function fixtureRepeatUpload(array $teacher,array $other): array {
    global $DBH,$aid,$owner,$route;
    apiExpect(!StemStudioWorksheetModels::ready(),'Repeat upload requires a fixture with models disabled');
    return stemStudioWorkspace(function ($dir) use ($teacher,$other,$DBH,$aid,$owner,$route) {
        $file=$dir.'/arithmetic.png';
        $page=imagecreatetruecolor(400,100);
        imagefill($page,0,0,0xffffff);
        imagestring($page,5,20,40,'Calculate. 8 + 4',0);
        imagepng($page,$file);
        $question=['type'=>'number','title'=>'Sum','prompt'=>'Calculate. 8 + 4','number'=>'12','points'=>1,
            'worksheetImport'=>true,'sourcePage'=>1,'sourceLabel'=>'Practice','tolerance'=>'0'];
        stemStudioUpdateVerification($question);
        $draft=['title'=>'Practice','questions'=>[$question],'reviewNotes'=>''];
        $job=['started'=>time(),'state'=>'running','usageFile'=>StemStudioUsage::filename(),
            'fingerprint'=>stemStudioImportFingerprint($file,false,[],StemStudioWorksheetModels::models())];
        $checkpoint=stemStudioCheckpoint($job,'verification',$draft);
        $rev=stemStudioSave($DBH,$aid,$owner,'lastImport',0,$checkpoint)['revision'];
        $status=fixtureApi($teacher,'lastImport');
        apiExpect($status['progress']['fields']===1 && $status['progress']['keyed']===1 &&
            !array_intersect(['draft','usageFile','fingerprint'],array_keys($status['conversion'])),
            'Running job leaked an interim draft or private usage metadata');
        apiExpect(fixtureApi($other,'lastImport')['conversion']===null,'Private import leaked to second teacher');
        $upload=static function (array $session,int $expected,array $selection=[]) use ($file,$route): array {
            [$code,$body,$noStore]=requestFixture($session[0],'/course/stemstudio-api.php?'.$route.'&action=convertWorksheet',
                $selection+['file'=>new CURLFile($file,'image/png','reopened.png'),'reuse'=>'1'],['X-STEM-STUDIO: '.$session[1]]);
            apiExpect($code===$expected && $noStore,"Repeat upload expected HTTP $expected, received $code");
            return json_decode($body,true,32,JSON_THROW_ON_ERROR);
        };
        $legacy=['filename'=>'reopened.png','data'=>base64_encode(file_get_contents($file))];
        $upload($teacher,409);
        fixtureApi($teacher,'convertWorksheet',$legacy,409);
        $range=['first'=>1,'last'=>3,'through'=>1];
        $prefix=stemStudioPageCheckpoint($job,$range,$draft);
        $rev=stemStudioSave($DBH,$aid,$owner,'lastImport',$rev,$prefix)['revision'];
        foreach (['load','lastImport','importCost'] as $action) {
            $active=fixtureApi($teacher,$action);
            apiExpect($active['progress']['partialPages']===$range && $active['progress']['stage']==='inventory' &&
                !str_contains(json_encode($active),'Calculate. 8 + 4'),'Reloaded progress missing or checkpoint visible');
            apiExpect(fixtureApi($other,$action)['progress']===null,'Page progress leaked to another teacher');
        }
        $prefix['started']=time()-3600;
        $rev=stemStudioSave($DBH,$aid,$owner,'lastImport',$rev,$prefix)['revision'];
        $recovery=fixtureApi($teacher,'lastImport')['conversion'];
        apiExpect($recovery['state']==='failed' && $recovery['partialPages']===$range &&
            count($recovery['draft']['questions'])===1 && !$recovery['draft']['questions'][0]['verified'] &&
            !$recovery['draft']['questions'][0]['approved'],'Incorrect partial recovery or unsafe ready status');
        $bad=$upload($teacher,422,['firstPage'=>'2']);
        apiExpect(str_contains($bad['error']??'','1 through 1') &&
            stemStudioLoad($DBH,$aid,$owner,'lastImport')===['revision'=>$rev,'document'=>$prefix],
            'A stale page selection replaced a recoverable checkpoint or failed to validate the range');
        $checkpoint['started']=time()-3600;
        $rev=stemStudioSave($DBH,$aid,$owner,'lastImport',$rev,$checkpoint)['revision'];
        $expired=fixtureApi($teacher,'lastImport');
        $recovered=$expired['conversion']['draft']['questions'][0];
        apiExpect($expired['conversion']['state']==='failed' && !$recovered['approved'] && !$recovered['verified'] &&
            !$recovered['answerVerified'] && !empty($recovered['sourceWarning']),'Expired job lost its review hold');
        $job['state']='ready';
        $job['draft']=$draft;
        unset($job['usageFile']);
        $rev=stemStudioSave($DBH,$aid,$owner,'lastImport',$rev,$job)['revision'];
        // Each successful upload gets a new private receipt, even on an
        // exact cache hit. Compare every other field as before.
        $seen=[];
        $sha=hash_file('sha256',$file);
        $receipt=static function(array $result) use (&$seen,$sha): array {
            $links=$result['draft']['sourceLinks']??[];
            $link=$links[0]??[];
            apiExpect(count($links)===1 && count($link['rows']??[])===1 &&
                !isset($seen[$link['batch']]) && $link['match']===hash('sha256','studio-source-v1:'.$link['batch'].':'.$sha) &&
                !str_contains(json_encode($result),$sha),'Missing, repeated or incorrect private upload receipt');
            $seen[$link['batch']]=true;
            unset($result['draft']['sourceLinks']);
            return $result;
        };
        $first=$upload($teacher,200);
        $reused=$receipt($first);
        apiExpect(($reused['reused']??false) && $reused['draft']['title']==='reopened.png' &&
            $reused['summary']===['questions'=>1,'fields'=>1,'keyed'=>1] &&
            $reused['draft']['questions'][0]['verified'] && ($reused['usage']['calls']??0)===0,
            'Exact reuse failed or miscounted the private upload');
        foreach ([['firstPage'=>'1'],['lastPage'=>'1'],['firstPage'=>'1','lastPage'=>'1']] as $selection) {
            $same=$receipt($upload($teacher,200,$selection));
            apiExpect($same===$reused,'A matching page-1 selection failed to return the same saved import');
        }
        apiExpect($receipt(fixtureApi($teacher,'convertWorksheet',$legacy))===$reused &&
            $receipt(fixtureApi($teacher,'convertWorksheet',$legacy+['firstPage'=>1,'lastPage'=>1]))===$reused,
            'A legacy JSON upload missed a verified multipart import');
        fixtureApi($teacher,'convertWorksheet',$legacy+['reuse'=>false],422);
        fixtureApi($teacher,'convertWorksheet',$legacy+['firstPage'=>2],422);
        fixtureApi($teacher,'convertWorksheet',['data'=>'!']+$legacy,422);
        $oversize=fixtureApi($teacher,'convertWorksheet',$legacy+['padding'=>str_repeat('x',2500000)],422);
        apiExpect($oversize['error']===_('Invalid request body.'),'JSON worksheet request exceeded the body limit');
        fixtureApi($other,'convertWorksheet',$legacy,422);
        $draftRevision=stemStudioLoad($DBH,$aid,$owner,'draft')['revision'];
        $append=['revision'=>$rev,'draftRevision'=>$draftRevision];
        apiExpect($reused['importRevision']===$rev && fixtureApi($teacher,'lastImport')['importRevision']===$rev &&
            fixtureApi($teacher,'confirmImportAppend',$append)===['confirmed'=>true],
            'Current import and draft were not confirmed');
        fixtureApi($teacher,'confirmImportAppend',['revision'=>$rev-1]+$append,409);
        fixtureApi($teacher,'confirmImportAppend',['draftRevision'=>$draftRevision+1]+$append,409);
        fixtureApi($teacher,'confirmImportAppend',['revision'=>$rev],422);
        fixtureApi($other,'confirmImportAppend',$append,409);
        fixtureApi($teacher,'convertWorksheet',$legacy+['draftRevision'=>$draftRevision+1],409);
        $upload($teacher,409,['draftRevision'=>(string)($draftRevision+1)]);
        apiExpect($receipt($upload($teacher,200,['draftRevision'=>(string)$draftRevision]))===$reused,
            'Current draft could not reuse the same upload');
        $upload($teacher,422,['reuse'=>'0']);
        $upload($teacher,422,['firstPage'=>'1','lastPage'=>'2']);
        apiExpect(stemStudioLoad($DBH,$aid,$owner,'lastImport')===['revision'=>$rev,'document'=>$job],
            'An invalid selection or a disabled fresh import displaced the last verified draft');
        $upload($other,422);

        // Use the real InnoDB table. A fresh checkpoint must outrank an old
        // start time, even in a second session with the identical upload.
        $checkpoint['checkpointAt']=time();
        $rev=stemStudioSave($DBH,$aid,$owner,'lastImport',$rev,$checkpoint)['revision'];
        $upload($teacher,409);
        apiExpect(!empty(fixtureApi($teacher,'lastImport')['progress']) &&
            stemStudioLoad($DBH,$aid,$owner,'lastImport')['revision']===$rev,
            'A new upload displaced a job with recent checkpoint activity');

        // Leave too little room to store the previous upload and the new
        // job together. Only the original owner can recover the former.
        $prior=$job+['title'=>'First.png','selection'=>['first'=>1,'last'=>1]];
        // A review note would deliberately disable automatic reuse. Pad
        // the storage envelope independently of the verification inputs.
        $prior['draft']['padding']='';
        $prior['draft']['padding']=str_repeat('x',2499990-strlen(json_encode($prior)));
        apiExpect(strlen(json_encode($prior))===2499990,'Wrong size for the upload recovery fixture');
        $rev=stemStudioSave($DBH,$aid,$owner,'lastImport',$rev,$prior)['revision'];
        $new=stemStudioBeginImport('Replacement.pdf',str_repeat('c',64),null,null,null);
        $running=stemStudioReserveSelection($new,2,4,$prior);
        $rev=stemStudioStoreImport($DBH,$aid,$owner,$rev,$running);
        $carry=stemStudioImportCarry($running);
        apiExpect($carry!==null && stemStudioLoad($DBH,$aid,$owner,$carry)['document']===$prior,
            'The private previous upload was not stored intact');
        $busy=fixtureApi($teacher,'lastImport');
        apiExpect(!isset($busy['conversion']['before']) && !str_contains(json_encode($busy),'First.png'),
            'The running request exposed the private backup');
        $running['state']='failed';
        $rev=stemStudioSave($DBH,$aid,$owner,'lastImport',$rev,$running)['revision'];
        $previous=fixtureApi($teacher,'lastImport')['conversion'];
        apiExpect($previous['title']==='First.png' && $previous['state']==='ready' &&
            $previous['interruptedUpload']===['title'=>'Replacement.pdf','selection'=>['first'=>2,'last'=>4]] &&
            $previous['draft']['questions'][0]['verified'] &&
            !array_intersect(['before','usageFile','fingerprint','checkpointAt'],array_keys($previous)) &&
            fixtureApi($other,'lastImport')['conversion']===null,
            'Failed replacement mixed the old and new upload or exposed its private record');
        apiExpect(!empty($upload($teacher,200)['reused']), 'Previous upload was lost on a failed replacement');
        $job['draft']['sourceLinks']=$first['draft']['sourceLinks'];
        $rev=stemStudioStoreImport($DBH,$aid,$owner,$rev,$job,$carry);
        apiExpect(stemStudioLoad($DBH,$aid,$owner,$carry)['document']===null,
            'Unused previous upload survived replacement');
        $link=$job['draft']['sourceLinks'][0];
        apiExpect(fixtureApi($teacher,'lastImport')['sourceGroups']===
            [['batch'=>$link['batch'],'match'=>$link['match'],'indices'=>[0]]],'Latest import lost its source group');

        $job['draft']['questions'][0]['number']='11';
        stemStudioSave($DBH,$aid,$owner,'lastImport',$rev,$job);
        $upload($teacher,422);
        $changed=fixtureApi($teacher,'lastImport');
        apiExpect($changed['sourceGroups']===[],'A changed answer kept the previous source group');
        $latest=$changed['conversion']['draft']['questions'][0];
        apiExpect(!$latest['verified'] && !$latest['answerVerified'] && $latest['number']==='11',
            'Stale verified status survived after the stored answer changed');
        apiExpect(fixtureApi($teacher,'load')['draft']['revision']===0,'Reuse or recovery edited the assignment');
        return $first['draft'];
    });
}

function fixtureSourceReopen(array $teacher,array $other,array $student,array $draft,int $revision): void {
    global $aid;
    $link=$draft['sourceLinks'][0];
    $group=[['batch'=>$link['batch'],'match'=>$link['match'],'indices'=>[0]]];
    $revision=fixtureApi($teacher,'autosave',compact('revision','draft'))['revision'];
    $loaded=fixtureApi($teacher,'load');
    apiExpect($loaded['sourceGroups']===$group && $loaded['draft']['document']['sourceLinks']===[$link],
        'Autosaved source did not reopen for its teacher');
    $bad=$draft;
    $bad['sourceLinks'][0]['rows'][0]='bad';
    foreach (['autosave','saveDraft'] as $action)
        fixtureApi($teacher,$action,['revision'=>$revision,'draft'=>$bad],422);
    apiExpect(fixtureApi($teacher,'load')['draft']===$loaded['draft'],'A malformed receipt displaced a valid draft');
    $bad=$draft;
    $bad['questions'][0]['number']='11';
    $bad['questions'][0]['approved']=false;
    $revision=fixtureApi($teacher,'autosave',['revision'=>$revision,'draft'=>$bad])['revision'];
    $changed=fixtureApi($teacher,'load');
    apiExpect($changed['sourceGroups']===[] && !$changed['draft']['document']['questions'][0]['verified'],
        'Source reattachment accepted a changed key');
    fixtureApi($teacher,'publish',['revision'=>$revision,'draft'=>$bad],422);
    $revision=fixtureApi($teacher,'saveDraft',compact('revision','draft'))['saved']['revision'];
    apiExpect(fixtureApi($teacher,'load')['sourceGroups']===$group,'Checked draft lost its source');
    $published=fixtureApi($teacher,'publish',compact('revision','draft'));
    $reopened=fixtureApi($teacher,'load');
    $recipient=fixtureApi($other,'load');
    $studentView=fixtureApi([$student[0],$teacher[1]],'load',null,403);
    $worksheet=fixtureApi($other,'worksheetSource',[])['worksheet'];
    $rows=fixtureQuery('SELECT q.*,s.*,a.* FROM imas_questions q JOIN imas_questionset s ON s.id=q.questionsetid
        JOIN imas_assessments a ON a.id=q.assessmentid WHERE q.assessmentid=?',[$aid])->fetchAll(PDO::FETCH_NUM);
    apiExpect(count($rows)===1 && count($worksheet['questions'])===1 &&
        count($published['saved']['document']['published']??[])===1 && $reopened['sourceGroups']===[] &&
        $recipient['sourceGroups']===[],'Publication lost a question or left a source group active');
    $id=$published['saved']['document']['published'][0];
    $menu=fixtureApi($teacher,'publishedQuestions',[])['questions'];
    $assigned=fixtureApi($teacher,'copyPublished',compact('id'))['question'];
    apiExpect(array_column($menu,'id')===[$id] && !array_diff(array_keys($menu[0]),['id','title','points']) &&
        $assigned['sourcePage']===1 && ($assigned['sourceDetached']??false)===true &&
        !isset($assigned['answerSeal']) && empty($assigned['verified']) && empty($assigned['approved']),
        'A published copy lost its page or inherited the original’s approval or file connection');
    apiExpect(fixtureApi($other,'publishedQuestions',[])['questions']===[],'A colleague received a private menu');
    fixtureApi($other,'copyPublished',compact('id'),422);
    fixtureApi([$student[0],$teacher[1]],'copyPublished',compact('id'),403);
    foreach ([null,true,false,-1,0,1.5,(string)$id,[$id],4294967296] as $badId)
        fixtureApi($teacher,'copyPublished',['id'=>$badId],422);
    $out=json_encode([$published,$reopened,$recipient,fixtureApi($other,'lastImport'),$studentView,$rows,$worksheet,$menu,$assigned],
        JSON_THROW_ON_ERROR);
    foreach (['sourceLinks',$link['batch'],$link['match'],$link['rows'][0]] as $private)
        apiExpect(!str_contains($out,$private),'A private source receipt escaped into a published question or worksheet');
    // A second teacher may save an editable copy but cannot reconnect it
    // with the first teacher's receipt, even on the same assessment.
    fixtureApi($other,'autosave',['revision'=>0,'draft'=>$draft]);
    $copy=fixtureApi($other,'load');
    apiExpect($copy['sourceGroups']===[] && $copy['draft']['document']['questions']===$loaded['draft']['document']['questions'],
        'Copied metadata linked another teacher or changed the copied question');
}

// Reopen a signed mixed import. The drawing and combined reference are on
// question zero. Two other cards were edited after import and a third was not.
function fixtureSignedLabels(array $teacher,array $other,array $student,string $image): void {
    global $aid,$owner;
    require_once 'includes/stemstudioimportrequest.php';
    fixtureApi($teacher,'confirmPrintedLabels',null,405);
    $bytes=file_get_contents('assessment/qimages/'.$image.'.png');
    apiExpect($image==='studio-'.hash('sha256',$bytes),'Wrong source artwork');
    $source=['worksheetImport'=>true,'sourcePage'=>1,'sourceLabel'=>'Practice'];
    $items=[];
    foreach ([2,1,3] as $n) {
        $items[]=$source+['type'=>'essay','title'=>"Page 1 · $n",'points'=>$n,
            'prompt'=>"Name each numbered part of the drawing.\n[blank]"];
    }
    $items[0]+=['diagram'=>['id'=>$image,'alt'=>'A numbered leaf cross section.'],
        'sourceCheck'=>['version'=>1,'pageHash'=>hash('sha256',$bytes)],
        'referenceKey'=>"1. Vein\n3. Cuticle\n2. Pore",'answerCheck'=>'blind'];
    $items[0]['answerSeal']=stemStudioAnswerSeal($items[0]);
    $items[]=$source+['type'=>'number','title'=>'Page 1 · 4','prompt'=>'Calculate. 4 + 5','number'=>'9','points'=>1];
    $items[]=$source+['type'=>'essay','title'=>'Page 1 · 5','prompt'=>'Summarize the example.','points'=>2];
    $items[]=$source+['type'=>'number','title'=>'Page 1 · 6','prompt'=>'Calculate. 21 - 5',
        'number'=>'16','points'=>1,'answerCheck'=>'blind','tolerance'=>'0'];
    $items[5]['answerSeal']=stemStudioAnswerSeal($items[5]);
    $draft=['title'=>'Practice','questions'=>$items];
    stemStudioRememberSource($draft,$bytes,false,1,1,$aid,$owner);
    $link=$draft['sourceLinks'][0];
    $save=static function(array $session,array $draft): array {
        $revision=fixtureApi($session,'load')['draft']['revision'];
        $next=fixtureApi($session,'autosave',compact('draft','revision'))['revision'];
        $loaded=fixtureApi($session,'load');
        apiExpect($next===$revision+1 && $loaded['draft']['revision']===$next,'Label draft revision');
        return $loaded;
    };
    $first=$save($teacher,$draft);
    apiExpect(($first['sourceGroups'][0]['indices']??[])===range(0,5),'Missing signed rows');
    // Reorder two markers and change two unrelated siblings. The printed
    // number determines the private answer, never the row offset.
    [$draft['questions'][1],$draft['questions'][2]]=[$items[2],$items[1]];
    $draft['questions'][3]['points']=3;
    $draft['questions'][4]['prompt']='Describe the second example.';
    $saved=$save($teacher,$draft);
    $draft=$saved['draft']['document'];
    apiExpect(($saved['sourceGroups'][0]['indices']??[])===[0,1,2,5],'Unexpected edited upload membership');
    $rows=[];
    foreach ([2=>'Pore',3=>'Cuticle',1=>'Vein'] as $number=>$answer)
        $rows[]=['question'=>$draft['questions'][count($rows)],'number'=>$number,'answer'=>$answer];
    $request=['revision'=>$saved['draft']['revision'],'start'=>0,'rows'=>$rows];
    $confirm=['grouping'=>true]+$request;
    fixtureApi([$student[0],$teacher[1]],'confirmPrintedLabels',$confirm,403);
    fixtureApi([$other[0],$teacher[1]],'confirmPrintedLabels',$confirm,403);
    fixtureApi($teacher,'confirmPrintedLabels',['revision'=>$first['draft']['revision']]+$confirm,409);
    apiExpect(fixtureApi($teacher,'confirmPrintedLabels',$request)===['confirmed'=>true],
        'Read-only review disclosed private data or issued a grouping link');
    foreach (['diagram'=>['id'=>'studio-'.hash('sha256','other')],'referenceKey'=>'Other answer',
            'sourceCheck'=>['version'=>1,'pageHash'=>hash('sha256','other')],'points'=>7] as $field=>$value) {
        $bad=$confirm;
        $bad['rows'][0]['question'][$field]=$value;
        apiExpect(fixtureApi($teacher,'confirmPrintedLabels',$bad)===['confirmed'=>false],
            'Replaced source, key or points authorized grouping');
    }
    $copy=$save($other,$draft);
    apiExpect(fixtureApi($other,'confirmPrintedLabels',['revision'=>$copy['draft']['revision']]+$confirm)===
        ['confirmed'=>false],'One teacher could use another teacher’s receipt');
    $approved=fixtureApi($teacher,'confirmPrintedLabels',$confirm);
    $group=$approved['labelLink']??[];
    apiExpect(!empty($approved['confirmed']) && ($group['batch']??'')===$link['batch'] &&
        ($group['match']??'')===$link['match'] && count($group['changes']??[])===3 &&
        fixtureApi($teacher,'load')['draft']===$saved['draft'],'Review changed the draft or lost its binding');
    // Mirror the explicit UI action, including editing the student description.
    $description='Three callouts around a cross section of a leaf.';
    stemStudioDistributeDiagramKeys($draft['questions']);
    foreach ([0,2,1] as $i=>$position) {
        $change=$group['changes'][$i];
        apiExpect($change['from']===$link['rows'][$position],'Receipt order used instead of the original card');
        $draft['sourceLinks'][0]['rows'][$position]=$change['to'];
        $draft['questions'][$i]['diagram']['alt']=$description;
        $draft['questions'][$i]['approved']=false;
    }
    $applied=$save($teacher,$draft);
    $actual=$applied['draft']['document'];
    apiExpect(($applied['sourceGroups'][0]['indices']??[])===[5] &&
        ($applied['reviewedLabelGroups'][0]['indices']??[])===[0,1,2] &&
        array_slice($actual['questions'],3)===array_slice($saved['draft']['document']['questions'],3) &&
        array_slice($actual['sourceLinks'][0]['rows'],3)===array_slice($link['rows'],3),
        'Grouping changed an unrelated edit, signature or original upload membership');
    foreach ($rows as $i=>$row) {
        $q=$actual['questions'][$i];
        apiExpect(empty($q['approved']) && !$q['verified'] && !$q['answerVerified'] &&
            !isset($q['answerSeal']) && $q['referenceKey']===$row['answer'] &&
            $q['diagram']['alt']===$description && $q['points']===$row['question']['points'],
            'Label restoration altered credit, answer, description or approval');
    }
    $view=fixtureApi($teacher,'previewItem',['item'=>$actual['questions'][0]])['check']['html']??'';
    apiExpect(str_contains($view,$description) && str_contains($view,'Label 2') && !str_contains($view,'Pore'),
        'Student preview lost a marker or exposed the private reference');
    $foreign=$save($other,$actual);
    apiExpect($foreign['sourceGroups']===[] && $foreign['reviewedLabelGroups']===[],
        'Grouping evidence carried to another teacher');
    $actual['questions'][0]['diagram']['id']='studio-'.hash('sha256','replacement image');
    $changed=$save($teacher,$actual);
    apiExpect(($changed['reviewedLabelGroups'][0]['indices']??[])===[1,2] &&
        ($changed['sourceGroups'][0]['indices']??[])===[5],'A replacement image inherited grouping permission');
}

$sessions = $users = [];
$success = false;
try {
    apiExpect($DBH->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql' &&
        str_starts_with($DBH->getAttribute(PDO::ATTR_CONNECTION_STATUS), 'db via') &&
        $DBH->query('SELECT DATABASE()')->fetchColumn()==='imathas', 'Wrong fixture database');
    $DBH->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    startFixtureServer();
    $DBH->beginTransaction();
    foreach ([40,40,10] as $rights) {
        $sid = 'studioapi'.bin2hex(random_bytes(8));
        $password = bin2hex(random_bytes(18)).'aA9!';
        fixtureQuery("INSERT INTO imas_users (SID,password,rights,FirstName,LastName,email,hideonpostswidget,jsondata,mfa)
            VALUES (?,?,?,'Synthetic','Fixture','','','{}','')", [$sid,password_hash($password,PASSWORD_DEFAULT),$rights]);
        $users[] = [(int)$DBH->lastInsertId(),$sid,$password];
    }
    $owner = $users[0][0];
    fixtureQuery("INSERT INTO imas_courses (name,ownerid,enrollkey,itemorder,outcomes,ancestors,ltisecret,jsondata,available,UIver,enddate)
        VALUES ('Studio API fixture',?,'','a:0:{}','','','','{}',0,2,?)", [$owner,time()+3600]);
    $cid = (int)$DBH->lastInsertId();
    fixtureQuery('INSERT INTO imas_teachers (courseid,userid) VALUES (?,?),(?,?)', [$cid,$owner,$cid,$users[1][0]]);
    fixtureQuery("INSERT INTO imas_students (courseid,userid,gbcomment,gbinstrcomment,custominfo) VALUES (?,?,'','','')",
        [$cid,$users[2][0]]);
    fixtureQuery("INSERT INTO imas_assessments (courseid,name,summary,intro,displaymethod,deffeedback,itemorder,password,ltisecret,
        endmsg,viddata,ancestors,extrefs,reqscorejson,drilljson,ver,submitby)
        VALUES (?,'Studio API fixture','','','full','','','','','','','','','{}','{}',2,'by_question')", [$cid]);
    $aid = (int)$DBH->lastInsertId();
    $DBH->commit();
    $created = true;
    $route = "cid=$cid&aid=$aid";
    [$status,$anonymous] = requestFixture(curl_init(), '/course/stemstudio-api.php?'.$route.'&action=load');
    apiExpect($status===200 && json_decode($anonymous,true)===['error'=>'no_session'], 'Anonymous draft access');
    $teacher = loginFixture($users[0][1], $users[0][2], true);
    $other = loginFixture($users[1][1], $users[1][2], true);
    $student = loginFixture($users[2][1], $users[2][2], false);
    apiExpect($teacher[1]!==$other[1], 'Teachers shared a token');
    $empty = ['revision'=>0,'document'=>null];
    apiExpect(fixtureApi($teacher,'load')['draft']===$empty, 'Unexpected initial draft');
    fixtureApi([$teacher[0],''], 'load', null, 403);
    fixtureApi($teacher, 'tableTransfer', null, 405);
    fixtureApi($teacher, 'trialItem', null, 405);
    fixtureApi($teacher, 'expressionOptions', null, 405);
    $expression=['item'=>['type'=>'numfunc','worksheetImport'=>true,'points'=>3,'variables'=>'x',
        'prompt'=>'Simplify 1/2 + 1/3','expression'=>'5/6']];
    $option=fixtureApi($teacher,'expressionOptions',$expression);
    apiExpect(($option['suggestion']['prompt']??'')==='Simplify 1/2 + 1/3. Enter a reduced fraction.' &&
        !str_contains(json_encode($option,JSON_UNESCAPED_SLASHES),'5/6') && fixtureApi($teacher,'load')['draft']===$empty,
        'Expression advice changed the worksheet or returned the answer');
    $expression['item']['expression']='3/5';
    apiExpect(fixtureApi($teacher,'expressionOptions',$expression)['suggestion']===null,'Offered an unsupported change');
    $expression['item']['type']='number';
    fixtureApi($teacher,'expressionOptions',$expression,422);
    fixtureApi($teacher, 'previewRequests', null, 405);
    $requests=['points'=>2,'prompt'=>"Use the graph.\n(a) What is the maximum?\n(b) Find the minimum.\n(c) Give the range."];
    $parts=fixtureApi($teacher,'previewRequests',$requests);
    apiExpect($parts['prompt']==='Use the graph.' && array_column($parts['parts'],'points')===[0.67,0.67,0.66] &&
        $parts['notice']===stemStudioDemandNotice() && fixtureApi($teacher,'load')['draft']===$empty,
        'Numbered part preview changed a draft or lost its points');
    fixtureApi($teacher,'previewRequests',['points'=>1.5]+$requests,422);
    fixtureApi($teacher,'previewRequests',['prompt'=>'Choose one. '.$requests['prompt']]+$requests,422);
    $imported=fixtureRepeatUpload($teacher,$other);
    $studentImage=fixtureStudentImage($teacher);

    $header = "Trial | Distance (m) | Time (s) | Speed (m/s)\n";
    $item = ['type'=>'essay','title'=>'Ramp speeds','points'=>2,'worksheetImport'=>true,
        'prompt'=>"Complete the table of speeds.\n".$header."Example | 6 | 2 | 3\nA | 16 | 4 | ___\nB | 48 | ___ | 8\nC | ___ | 3 | 7",
        'referenceKey'=>$header."B | 48 | 6 | 8\nC | 21 | 3 | 7\nA | 16 | 4 | 9",
        'sourcePage'=>2,'sourceLabel'=>'Ramp lab · Page 2','librarySection'=>'Motion',
        'diagram'=>['id'=>'motion-graphs','alt'=>'Position as a function of time.']];
    $proposal = fixtureApi($teacher, 'tableTransfer', ['item'=>$item]);
    fixtureApi($teacher, 'tableTransfer', ['item'=>['approved'=>true]+$item], 422);
    $block = $proposal['blocks'][0];
    $rows = $block['table']['rows'];
    apiExpect(count($proposal['blocks'])===1 && !$proposal['removeGrid'] && $block['points']===3 &&
        !array_diff(array_keys($block), ['title','points','prompt','table']) && $rows[1][3]==='3' &&
        [$rows[2][3]['answer'],$rows[3][2]['answer'],$rows[4][1]['answer']]===['9','6','21'],
        'Proposal lost a given or misaligned the shuffled references');
    // Mirror Apply, including correcting the deliberately wrong reference.
    $table = ['type'=>'table','approved'=>false,'verified'=>false,'answerVerified'=>false]+$block+$item;
    $table['table']['rows'][2][3]['answer'] = '4';
    $draft = ['title'=>'Ramp lab','questions'=>[$table]];
    $save = ['revision'=>0,'draft'=>$draft];
    $trial = ['item'=>$table,'responses'=>['qn1000'=>'4','qn1001'=>'6','qn1002'=>'21']];
    fixtureApi($teacher, 'load', null, 403, '&stuview=1');
    foreach (['load'=>null,'previewRequests'=>$requests,'tableTransfer'=>['item'=>$item],
        'trialItem'=>$trial,'autosave'=>$save] as $action=>$body) {
        // A valid studio token alone grants neither teacher privileges nor
        // access from a different authenticated teacher's session.
        fixtureApi($teacher, $action, $body, 403);
        fixtureApi([$student[0],$teacher[1]], $action, $body, 403);
        fixtureApi([$other[0],$teacher[1]], $action, $body, 403);
    }
    fixtureApi($teacher, 'load', null, 200, '&teachview=1');
    $check = fixtureApi($teacher, 'previewItem', ['item'=>$table])['check'];
    apiExpect(($check['scoredParts']??0)===3 && !str_contains($check['html'],'A | 16 | 4 | 9'),
        'Preview failed to score all cells or exposed the private reference');
    $full = ['parts'=>array_fill(0,3,['credit'=>1,'points'=>1])];
    apiExpect(fixtureApi($teacher, 'trialItem', $trial)==$full, 'Trial did not award the corrected key');
    // A teacher can compare the current answers to the changed drawing
    // before confirming them. Neither private operation releases the hold.
    $unconfirmed=$table;
    $unconfirmed['diagram']['bookReview']=true;
    $preview=fixtureApi($teacher,'previewItem',['item'=>$unconfirmed])['check'];
    apiExpect(($preview['scoredParts']??0)===3 && !str_contains($preview['html'],'bookReview') &&
        fixtureApi($teacher,'trialItem',['item'=>$unconfirmed]+$trial)==$full,
        'Teacher could not inspect the current key before confirming the picture');
    $blocked=fixtureApi($teacher,'check',['draft'=>['title'=>'Review the picture','questions'=>[$unconfirmed]]]);
    apiExpect(str_contains($blocked['checks'][0]['error']??'','textbook'),
        'Preview or trial bypassed textbook review for the draft');
    $invalid = $trial;
    $invalid['responses']['qn1003'] = 'extra';
    fixtureApi($teacher, 'trialItem', $invalid, 422);
    apiExpect(fixtureApi($teacher,'load')['draft']===$empty, 'Proposal, preview or trial wrote a draft');
    $modes=[['2.3'=>'exact','3.2'=>'exact','4.1'=>'exact']];
    apiExpect(fixtureApi($teacher,'autosave',$save)===['revision'=>1,'tableModes'=>$modes],
        'Initial save did not report the three numeric controls separately from the draft');
    $reload=fixtureApi($teacher,'load');
    apiExpect($reload['tableModes']===$modes && !isset($reload['draft']['document']['tableModes']),
        'Checking persisted a rule or lost the grading display');
    $saved = $reload['draft'];
    $loaded = $saved['document']['questions'][0];
    apiExpect($saved['revision']===1 && $loaded['table']===$table['table'] && $loaded['diagram']===$item['diagram'] &&
        $loaded['referenceKey']===$item['referenceKey'] && $loaded['sourcePage']===2 &&
        !$loaded['approved'] && !$loaded['verified'] && !$loaded['answerVerified'], 'Draft changed on reload');
    $trial['item'] = $loaded;
    $trial['responses']['qn1000'] = '9';
    $partial = $full;
    $partial['parts'][0]['credit'] = 0;
    apiExpect(fixtureApi($teacher,'trialItem',$trial)==$partial, 'Trial accepted the obsolete reference after reload');
    $unchecked=fixtureApi($teacher,'check',$save);
    apiExpect($unchecked['tableModes']===$modes && isset($unchecked['checks'][0]['error']),
        'An unapproved table passed review or did not describe its grading');
    $withUnits=$save;
    $withUnits['draft']['questions'][0]['prompt']='Include units with each answer.';
    $held=fixtureApi($teacher,'check',$withUnits);
    apiExpect($held['tableModes']===[['2.3'=>'review','3.2'=>'review','4.1'=>'review']] &&
        !isset($held['draft']), 'Check reused a stale grading decision or returned private answers');
    apiExpect(fixtureApi($other,'load')['draft']===$empty, 'Co-teacher could read a private draft');
    fixtureApi($other, 'autosave', ['revision'=>1,'draft'=>$draft], 409);
    fixtureApi($teacher, 'autosave', $save, 409);
    apiExpect(fixtureApi($teacher,'load')['draft']===$saved, 'Conflict or trial mutated stored content');
    $draft['questions'][0]['approved'] = true;
    $review = fixtureApi($teacher, 'saveDraft', ['revision'=>1,'draft'=>$draft]);
    apiExpect(($review['checks'][0]['scoredParts']??0)===3 && $review['saved']['revision']===2 &&
        $review['tableModes']===$modes &&
        fixtureApi($teacher,'load')['draft']['document']['questions'][0]['approved']===true,
        'Explicit teacher review did not persist');
    foreach (['imas_questions','imas_assessment_records'] as $name) {
        apiExpect((int)fixtureQuery("SELECT COUNT(*) FROM $name WHERE assessmentid=?", [$aid])->fetchColumn()===0,
            'Draft operations published a question or created a grade');
    }
    fixtureSourceReopen($teacher,$other,$student,$imported,$review['saved']['revision']);
    fixtureSignedLabels($teacher,$other,$student,$studentImage);
    $success = true;
} catch (Throwable $error) {
    // Never log a response, session, request body, generated password or SQL.
    $label = $error instanceof StudioApiFailure ? $error->getMessage() :
        get_class($error).' at line '.$error->getLine().' ('.$error->getCode().')';
    file_put_contents('php://stderr', "Studio API test failed: $label\n");
} finally {
    if (isset($server) && is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }
    if ($DBH->inTransaction()) $DBH->rollBack();
    if (!empty($created)) {
        $DBH->beginTransaction();
        $sessionCount = $rowCount = 0;
        foreach (array_keys($sessions) as $session) {
            $sessionCount += fixtureQuery('DELETE FROM php_sessions WHERE id=?', [$session])->rowCount();
        }
        $rowCount += fixtureQuery('DELETE FROM imas_stemstudio WHERE assessmentid=?', [$aid])->rowCount();
        $rowCount += fixtureQuery('DELETE FROM imas_questions WHERE assessmentid=?',[$aid])->rowCount();
        $rowCount += fixtureQuery('DELETE FROM imas_library_items WHERE ownerid=?',[$owner])->rowCount();
        $rowCount += fixtureQuery('DELETE FROM imas_questionset WHERE ownerid=?',[$owner])->rowCount();
        $rowCount += fixtureQuery('DELETE FROM imas_assessments WHERE id=? AND courseid=?', [$aid,$cid])->rowCount();
        foreach (['imas_teachers','imas_students','imas_login_log'] as $name) {
            $rowCount += fixtureQuery("DELETE FROM $name WHERE courseid=?", [$cid])->rowCount();
        }
        $rowCount += fixtureQuery('DELETE FROM imas_courses WHERE id=? AND ownerid=?', [$cid,$owner])->rowCount();
        foreach ($users as [$id,$sid]) {
            $rowCount += fixtureQuery('DELETE FROM imas_users WHERE id=? AND SID=?', [$id,$sid])->rowCount();
        }
        $DBH->commit();
        // Three users, three enrollments, one student login, one course,
        // one assessment, two drafts, one import, one private assigned
        // source, one question with its
        // question set and library entry, and three authenticated sessions.
        // SessionDBHandler skips the empty anonymous session.
        if ($success && ($sessionCount!==3 || $rowCount!==16)) {
            file_put_contents('php://stderr', "Unexpected cleanup counts ($sessionCount sessions, $rowCount rows)\n");
            $success = false;
        }
    }
}
if (!$success) exit(1);
echo "Studio teacher API passed (role and token checks, upload reuse and recovery, transfer, trial, review, drafts, conflicts, source reattachment and publication privacy)\n";
