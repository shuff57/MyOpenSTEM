<?php
// Production HTTP path only inside a disposable network namespace. From the checkout:
// podman run --rm --pull=never --network none --add-host=worksheet-router:127.0.0.1 \
//   -v "$PWD:/work:ro" -w /work --entrypoint php localhost/stem-test-webp:latest \
//   tests/stemstudio_gateway_parallel.php --isolated
// Hosts enforcing SELinux can use --security-opt label=disable on this
// disposable run to avoid relabeling files shared with other checkouts.
if (PHP_SAPI!=='cli') exit(2);
if (($argv[1]??'')!=='--isolated') {
    echo "Skipped gateway exercise. Use the isolated Podman invocation in this file.\n";
    exit;
}
function gatewayCheck(bool $ok,string $why): void {
    if (!$ok) throw new LogicException($why);
}
if (!is_file('/run/.containerenv') || !function_exists('posix_kill') ||
    (isset($argv[2])?posix_getppid():getmypid())!==1 || array_keys(net_get_interfaces())!==['lo'] ||
    !preg_match('/^127\.0\.0\.1\s+.*\bworksheet-router\b/m',file_get_contents('/etc/hosts')) ||
    gethostbynamel('worksheet-router')!==['127.0.0.1']) {
    fwrite(STDERR,"Requires a disposable loopback-only container and the explicit hosts entry.\n");
    exit(2);
}
putenv('NO_PROXY=*');
putenv('no_proxy=*');
require_once __DIR__.'/../includes/stemstudiomodels.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
require_once __DIR__.'/../includes/stemstudiocost.php';

function gatewayValue(int $i,int $field): string { return (string)(100*($i+1)+$field); }

// Exercise the normal production model selection, HTTP, metering, packing,
// address validation and sealing. The subprocess has no site configuration.
function gatewayWorker(string $dir,string $case): void {
    global $CFG;
    $CFG['GEN']=['filesigsecret'=>[random_bytes(32)],'stem_worksheet_gateway'=>true,
        'stem_worksheet_cheaper_key_file'=>$dir.'/token'];
    $GLOBALS['stemStudioModelTimeoutCap']=5;
    StemStudioWorksheetModels::$active=true;
    $budget=StemStudioWorksheetModels::$importBudget=new StemStudioImportBudget();
    gatewayCheck(StemStudioParallel::enabled() && StemStudioWorksheetModels::ready() &&
        StemStudioWorksheetModels::base()==='http://worksheet-router:8080/v1','Incorrect test route');
    $meter=StemStudioUsage::$active=new StemStudioUsage($dir,'cheaper',$case.'.jsonl');
    $meter->write(['pages'=>1]);
    $meter->write(['route'=>'missing-keys']);
    $writing=str_starts_with($case,'writer');
    $meter->stage=$writing?'answers':'verification';
    $draft=['questions'=>[],'reviewNotes'=>''];
    foreach (range(0,23) as $i) {
        $q=stemStudioInventoryQuestion(['label'=>(string)($i+1),'directions'=>'','prompt'=>'Record the requested values.',
            'kind'=>'none','settings'=>'','box'=>[],'owner'=>0,'parts'=>['Trial 1 ___','Trial 2 ___'],
            'responses'=>array_fill(0,2,['kind'=>'value','box'=>[]])],1,'Offline test',null);
        if (!$writing) {
            foreach ([1,2] as $field) $q['parts'][$field-1]=['type'=>'number','prompt'=>'Trial '.$field,'points'=>1,
                'number'=>gatewayValue($i,$field),'tolerance'=>'0'];
            $q['type']='multipart';
            $q['points']=2;
        }
        $draft['questions'][]=$q;
    }
    $snapshots=[];
    $success=false;
    try {
        if ($writing) {
            stemStudioCompleteKeys($draft,false,static function ($stage,$draft) use (&$snapshots,$case) {
                gatewayCheck($stage==='answers','Wrong checkpoint stage');
                $snapshots[]=stemStudioImportSummary($draft)['keyed'];
                if ($case==='writer-conflict') throw new LogicException('Superseded');
            });
        } elseif ($case==='stop') {
            $work=static function ($i) {
                stemStudioModel('Synthetic group',['probe'=>$i],'draft');
                return stemStudioModel('Synthetic follow-up',['probe'=>$i+10],'draft');
            };
            try {
                iterator_to_array(StemStudioParallel::groups([0,1,2],$work));
                throw new LogicException('The gateway failure disappeared');
            } catch (StemStudioModelRetry $error) {
                gatewayCheck($error->throttled && $error->retryAfter===7,'Lost Retry-After or 429');
            }
        } else {
            stemStudioCheckImportedAnswers($draft,['pages'=>[]],[]);
        }
        $stopped=!in_array($case,['writer','writer-conflict','verify'],true);
        gatewayCheck($budget->stopped===$stopped,'Incorrect import-level throttle state');
        if ($stopped) {
            // The scheduler has already drained. Even a different stage
            // must not dispatch or meter a follow-up after the same 429.
            try {
                stemStudioModel('Synthetic late follow-up',['probe'=>99],'draft');
                throw new LogicException('New request escaped after the rate limit');
            } catch (StemStudioModelRetry $error) {
                gatewayCheck($error->throttled,'The follow-up lost the original throttle');
            }
        }
        $success=$case!=='stop';
    } catch (LogicException $error) {
        if ($case!=='writer-conflict' || $error->getMessage()!=='Superseded') throw $error;
    } finally {
        StemStudioWorksheetModels::$importBudget=null;
        StemStudioUsage::$active=null;
        $meter->write(['finished'=>time(),'success'=>$success,'questions'=>count($draft['questions'])]);
    }
    gatewayCheck(StemStudioParallel::enabled(),'Scheduler not reusable after cleanup');
    $completed=[];
    foreach ($draft['questions'] as $i=>$q) {
        if ($writing) {
            gatewayCheck(empty($q['verified']) && empty($q['approved']),'Writer self-approved');
            $keys=array_column($q['parts']??[],'number');
            if (!$keys) continue;
            gatewayCheck($keys===[gatewayValue($i,1),gatewayValue($i,2)],'Reordered response crossed fields or questions');
        } elseif (empty($q['verified'])) continue;
        else gatewayCheck(!empty($q['answerSeal']) && stemStudioVerification($q)!==null,'Missing valid verification seal');
        $completed[]=$i;
    }
    echo json_encode(compact('completed','snapshots'),JSON_THROW_ON_ERROR)."\n";
}

if (isset($argv[2])) {
    gatewayCheck(preg_match('~^/tmp/stem-gateway-[0-9a-f]{24}$~D',$argv[2])===1 &&
        preg_match('/^[a-z-]+$/D',$argv[3]??'')===1,'Invalid child settings');
    gatewayWorker($argv[2],$argv[3]);
    exit;
}

function gatewayRead($client,string $token): array {
    stream_set_timeout($client,3);
    gatewayCheck(trim((string)fgets($client))==='POST /v1/chat/completions HTTP/1.1','Wrong endpoint');
    $headers=[];
    while (($line=fgets($client))!==false && trim($line)!=='') {
        [$name,$value]=explode(':',$line,2);
        $headers[strtolower($name)]=trim($value);
    }
    gatewayCheck(($headers['authorization']??'')==='Bearer '.$token,'Wrong test credential');
    $length=(int)($headers['content-length']??0);
    gatewayCheck($length>0 && $length<=100000,'Invalid request length');
    $request=json_decode(stream_get_contents($client,$length),true,32,JSON_THROW_ON_ERROR);
    $body=json_decode($request['messages'][1]['content'][0]['text'],true,32,JSON_THROW_ON_ERROR);
    $kind=match(array_key_first($body)) {
        'questions'=>'W','problems'=>'S','pairs'=>'C','probe'=>'P'
    };
    $model=$request['model'];
    gatewayCheck($model===($kind==='W'?StemStudioWorksheetModels::VISION:StemStudioWorksheetModels::DRAFT) &&
        $request['max_tokens']===8192 && $request['stream']===false,'Wrong production route or model limits');
    if ($kind==='P') return ['P'.$body['probe'],$model,['received'=>true]];
    $rows=reset($body);
    $tag=$kind.$rows[0]['index'];
    if ($kind==='S') gatewayCheck(!preg_match('/proposed|independent|referenceKey|answerSeal/i',json_encode($body)),
        'A key reached a blind request');
    $out=[];
    foreach ($rows as $row) {
        $i=$row['index'];
        $fields=[];
        foreach ($row['requestedFields'] as $entry) {
            $id=$entry['field'];
            $answer=gatewayValue($i,$id);
            if ($kind==='C') gatewayCheck($entry['proposed']['answer']===$answer && $entry['independent']===$answer,
                'A comparison contains a swapped key or solution');
            $fields[]=['field'=>$id]+match ($kind) {
                'W'=>['type'=>'number','answer'=>$answer],
                'S'=>['solution'=>$answer],
                'C'=>['verdict'=>'agree','check'=>'The two readings agree for this trial.']
            };
        }
        $out[]=['index'=>$i,'fields'=>array_reverse($fields)]+($kind==='W'?['type'=>'multipart','answer'=>'']:[]);
    }
    return [$tag,$model,[$kind==='W'?'keys':'results'=>array_reverse($out)]];
}

// Cost is synthetic. Exercise both the gateway's pico estimate and a
// settled charge, and a throttle that omits usage entirely.
function gatewayReply($client,string $tag,string $model,array $result,int $n,int $status,bool $priced): void {
    $usage=['prompt_tokens'=>20+$n,'completion_tokens'=>3,'prompt_tokens_details'=>['cached_tokens'=>2],
        'total_tokens'=>23+$n,'cost'=>$n/1000000];
    if ($model===StemStudioWorksheetModels::VISION) $usage['studio_estimate_pico']=$n*1000000+550;
    $reply=$status===429?['error'=>['message'=>'Local throttle']]:
        ['choices'=>[['finish_reason'=>'stop','message'=>['content'=>json_encode($result,JSON_THROW_ON_ERROR)]]]];
    if ($priced) $reply+=['id'=>$tag,'model'=>$model,'usage'=>$usage];
    $body=json_encode($reply,JSON_THROW_ON_ERROR);
    $line=$status===429?"429 Too Many Requests\r\nRetry-After: 7":"200 OK";
    $wire="HTTP/1.1 $line\r\nContent-Type: application/json\r\nConnection: close\r\nContent-Length: ".strlen($body)."\r\n\r\n".$body;
    gatewayCheck(fwrite($client,$wire)===strlen($wire),'Short synthetic reply');
    fclose($client);
}

// Put both replies in the worker's receive buffers before a single
// curl_multi_exec turn. Only the child created here is ever paused.
function gatewayTogether($process,callable $reply): void {
    $pid=proc_get_status($process)['pid'];
    gatewayCheck($pid>1,'Expected a disposable test worker');
    $wait=static function (string $state) use ($pid) {
        $limit=microtime(true)+2;
        while (!preg_match('/^State:\s+'.$state.'/m',file_get_contents("/proc/$pid/status"))) {
            gatewayCheck(microtime(true)<$limit,'Worker did not reach the transport barrier');
            usleep(1000);
        }
    };
    // The second request can arrive midway through a multi_exec pass.
    // Wait for the worker's blocking poll before delivering either reply.
    $wait('S');
    gatewayCheck(posix_kill($pid,19),'Cannot synchronize the isolated test worker');
    try {
        $wait('T');
        $reply();
    } finally {
        posix_kill($pid,18);
    }
}

// Hold a sibling's socket until the client actually records the first
// response. HTTP writes on different connections can otherwise race.
function gatewayRecorded(string $path,string $tag): void {
    $deadline=microtime(true)+2;
    while (!str_contains(file_get_contents($path),'"id":"'.$tag.'"')) {
        gatewayCheck(microtime(true)<$deadline,'Missing response receipt for '.$tag);
        usleep(1000);
    }
}

function gatewayExercise($server,string $dir,string $case): void {
    $token=file_get_contents($dir.'/token');
    $process=proc_open([PHP_BINARY,__FILE__,'--isolated',$dir,$case],
        [0=>['file','/dev/null','r'],1=>['pipe','w'],2=>STDERR],$pipes);
    gatewayCheck(is_resource($process),'Cannot start test worker');
    $pending=$requests=$statuses=[];
    $path=$dir.'/'.$case.'.jsonl';
    $send=static function (string $tag,int $status=200) use (&$pending,&$statuses,$case) {
        [$client,$model,$result,$ordinal]=$pending[$tag];
        unset($pending[$tag]);
        $priced=($status===200 || $case==='verify-partial');
        gatewayReply($client,$tag,$model,$result,$ordinal,$status,$priced);
        $statuses[$tag]=[$status,$priced];
    };
    try {
        while (true) {
            $read=[$server,$pipes[1]];
            $other=null;
            gatewayCheck(stream_select($read,$other,$other,6)>0,'Worker timeout');
            if (in_array($pipes[1],$read,true)) {
                $line=fgets($pipes[1]);
                gatewayCheck($line!==false,'Worker failed');
                $actual=json_decode($line,true,32,JSON_THROW_ON_ERROR);
                break;
            }
            $client=stream_socket_accept($server,2);
            gatewayCheck(is_resource($client),'No request');
            [$tag,$model,$result]=gatewayRead($client,$token);
            gatewayCheck(!isset($requests[$tag]),'Unexpected duplicate request '.$tag);
            $requests[$tag]=$model;
            $pending[$tag]=[$client,$model,$result,count($requests)];
            gatewayCheck(count($pending)<=2,'More than two requests in flight: '.implode(',',array_keys($pending)));
            if (str_starts_with($case,'writer')) {
                if ($tag==='W16') $send($tag);
                elseif (isset($pending['W0'],$pending['W8'])) {
                    $send('W8');
                    gatewayRecorded($path,'W8');
                    $send('W0',$case==='writer-throttle'?429:200);
                }
            } elseif ($case==='stop' || $case==='together') {
                if ($tag==='C0') $send($tag);
                elseif (count($pending)===2) gatewayTogether($process,static function () use ($send,$case) {
                    if ($case==='stop') {
                        $send('P0',429);
                        $send('P1');
                    } else {
                        $send('S0');
                        $send('S8',429);
                    }
                });
            } elseif ($tag==='S0' || $tag==='S8') {
                if (isset($pending['S0'],$pending['S8'])) $send('S8');
            } elseif (str_starts_with($case,'compare-')) {
                // S8 has finished first. Hold its comparison while S0
                // finishes, then deliver both verdicts in one multi turn.
                if ($tag==='C8') $send('S0');
                elseif ($tag==='C0') gatewayTogether($process,static function () use ($send,$case) {
                    $first=$case==='compare-first';
                    $send('C8',$first?429:200);
                    $send('C0',$first?200:429);
                });
                else $send($tag);
            } else {
                if ($case==='verify-partial' && $tag==='C8') {
                    $send('S0',429);
                    gatewayRecorded($path,'S0');
                    $send($tag);
                } else {
                    $send($tag);
                    // A slow first group can finish only after the third
                    // has progressed through its independent solve.
                    if ($tag==='C16') $send('S0');
                }
            }
        }
        gatewayCheck(!$pending,'Worker exited with unanswered requests');
    } finally {
        if (!isset($actual)) proc_terminate($process);
        foreach ($pending as [$client]) if (is_resource($client)) fclose($client);
        fclose($pipes[1]);
        $rc=proc_close($process);
    }
    gatewayCheck($rc===0,'Worker did not exit normally');
    [$expected,$completed,$snapshots]=match($case) {
        'writer'=>[['W0','W8','W16'],range(0,23),[16,32,48]],
        'writer-throttle'=>[['W0','W8'],range(8,15),[16]],
        'writer-conflict'=>[['W0','W8'],range(0,7),[16]],
        'verify'=>[['S0','S8','C8','S16','C16','C0'],range(0,23),[]],
        'verify-partial'=>[['S0','S8','C8'],range(8,15),[]],
        'compare-first'=>[['S0','S8','C8','C0'],range(0,7),[]],
        'compare-second'=>[['S0','S8','C8','C0'],range(8,15),[]],
        'together'=>[['S0','S8'],[],[]],
        'stop'=>[['P0','P1'],[],[]],
    };
    $ledger=file_get_contents($path);
    gatewayCheck(!str_contains($ledger,$token) && !str_contains($ledger,'Trial '),'Private data in ledger');
    $events=array_map(fn($l)=>json_decode($l,true,32,JSON_THROW_ON_ERROR),file($path));
    $starts=$ends=$issued=[];
    $blocked=false;
    $writing=str_starts_with($case,'writer');
    $stage=$writing?'answers':'verification';
    foreach ($events as $event) {
        if (isset($event['start'])) {
            gatewayCheck(!$blocked,'New request started after a recorded throttle: '.$case.' '.implode(',',array_keys($requests)));
            $id=$event['start'];
            gatewayCheck(!isset($starts[$id]) && $event['stage']===$stage,'Duplicate request ID or incorrect stage');
            $starts[$id]=$issued[$id]=$event['model'];
            gatewayCheck(count($issued)<=2,'More than two requests charged at once');
        } elseif (isset($event['end'])) {
            $id=$event['end'];
            gatewayCheck(isset($issued[$id]) && !isset($ends[$id]),'Orphaned or duplicate finish');
            $blocked=$blocked || $event['status']===429;
            $ends[$id]=$event;
            unset($issued[$id]);
        }
    }
    gatewayCheck(!$issued && count($starts)===count($requests) && count($ends)===count($requests),'Unissued or unfinished charge');
    foreach ($expected as $index=>$tag) {
        $id='php-'.($index+1);
        gatewayCheck(isset($requests[$tag],$statuses[$tag],$ends[$id]) && $starts[$id]===$requests[$tag] &&
            $ends[$id]['status']===$statuses[$tag][0] && $ends[$id]['id']===($statuses[$tag][1]?$tag:null),
            'Mismatched request, response or attempt ID for '.$case.' '.$tag);
    }
    $observed=array_keys($requests);
    sort($observed);
    sort($expected);
    gatewayCheck($observed===$expected,"Incorrect requests for $case: ".implode(',',$observed));
    gatewayCheck($actual===compact('completed','snapshots'),"Wrong checkpoint or applied results for $case: ".json_encode($actual));
    $known=$nano=$input=$out=$read=0;
    $http=[];
    foreach ($requests as $tag=>$model) {
        [$code,$priced]=$statuses[$tag];
        $http[$code]=($http[$code]??0)+1;
        if (!$priced) continue;
        $known++;
        $n=array_search($tag,array_keys($requests),true)+1;
        $nano+=$n*1000+($writing?1:0);
        $input+=18+$n;
        $out+=3;
        $read+=2;
        $matches=array_filter($ends,fn($event)=>$event['id']===$tag);
        gatewayCheck(count($matches)===1,'Lost or repeated response ID');
        $receipt=reset($matches);
        gatewayCheck($starts[$receipt['end']]===$model && $receipt['model']===$model && $receipt['status']===$code &&
            $receipt['usage']['prompt_tokens']===20+$n,'Mixed-up model, status or usage');
    }
    $cost=stemStudioImportCost($path);
    gatewayCheck($cost['issues']===($known===count($requests)?[]:['missing usage']) && $cost['http']==$http &&
        $cost['attempts']===count($requests) && $cost['calls']===$known && $cost['nano']===$nano && $cost['input']===$input &&
        $cost['out']===$out && $cost['read']===$read && $cost['stages'][$stage]===$nano &&
        $cost['success']===!in_array($case,['writer-conflict','stop'],true),"Ledger mismatch for $case: ".json_encode($cost));
    echo "$case: ".count($requests)." starts and finishes, $known priced, $nano synthetic nanodollars\n";
}

$dir='/tmp/stem-gateway-'.bin2hex(random_bytes(12));
gatewayCheck(mkdir($dir,0700),'Cannot create private scratch directory');
try {
    gatewayCheck(file_put_contents($dir.'/token',bin2hex(random_bytes(32)))===64,'Cannot initialize test credential');
    $server=stream_socket_server('tcp://127.0.0.1:8080');
    gatewayCheck(is_resource($server),'Local responder unavailable');
    foreach (['writer','writer-throttle','writer-conflict','verify','verify-partial','stop','together',
        'compare-first','compare-second'] as $case)
        gatewayExercise($server,$dir,$case);
} finally {
    if (is_resource($server??null)) fclose($server);
    foreach (glob($dir.'/*') as $path) unlink($path);
    rmdir($dir);
}
