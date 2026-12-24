<?php
// A loopback-only responder deliberately waits for a different group to
// finish. No model, database, credential or external connection is used.
if (PHP_SAPI !== 'cli') exit(2);
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']=['stem_worksheet_cheaper_key_file'=>'unused'];
StemStudioWorksheetModels::$active=true;

function queueCheck(bool $ok,string $message): void {
    if (!$ok) throw new LogicException($message);
}

function queueResponder(): void {
    $server=stream_socket_server('tcp://127.0.0.1:0');
    echo stream_socket_get_name($server,false)."\n";
    $reply=static function ($client,string $path) {
        $response="HTTP/1.1 200 OK\r\nConnection: close\r\nContent-Length: ".strlen($path)."\r\n\r\n".$path;
        fwrite($client,$response);
        fclose($client);
    };
    $slow=null;
    for ($i=0;$i<5;$i++) {
        $conn=stream_socket_accept($server,6);
        if (!$conn) exit(3);
        stream_set_timeout($conn,3);
        $path=explode(' ',fgets($conn))[1];
        while (($line=fgets($conn))!==false && trim($line)!=='') {}
        if ($path==='/slow') {
            $slow=$conn;
            continue;
        }
        $reply($conn,$path);
        if ($path==='/third') {
            $reply($slow,'/slow');
            $slow=null;
        }
    }
    fclose($server);
}

if (($argv[1]??'')==='--respond') {
    queueResponder();
    exit;
}

$process=proc_open([PHP_BINARY,__FILE__,'--respond'],[0=>['file','/dev/null','r'],1=>['pipe','w'],2=>STDERR],$pipes);
queueCheck(is_resource($process),'Could not open the isolated responder');
try {
    $address=trim(fgets($pipes[1]));
    queueCheck((bool)preg_match('/^127\.0\.0\.1:[0-9]+$/D',$address),'Unexpected test address');
    $events=[];
    $inFlight=$peak=0;
    $work=static function ($group) use ($address,&$events,&$inFlight,&$peak) {
        foreach ($group as $path) {
            $h=curl_init('http://'.$address.$path);
            curl_setopt_array($h,[CURLOPT_PROXY=>'',CURLOPT_TIMEOUT=>4,CURLOPT_RETURNTRANSFER=>true]);
            $events[]='start '.$path;
            $peak=max($peak,++$inFlight);
            $response=StemStudioParallel::send($h);
            --$inFlight;
            queueCheck($response===$path,'A slow sibling blocked the next request or received the wrong answer');
            $events[]='end '.$path;
        }
        return $path;
    };
    $groups=[['/slow','/slow-check'],['/fast','/fast-check'],['/third']];
    $values=iterator_to_array(StemStudioParallel::groups($groups,$work));
    queueCheck($values===['/slow-check','/fast-check','/third'],'Lost source order');
    queueCheck(array_search('start /third',$events)<array_search('end /slow',$events),'Idle worker');
    queueCheck($inFlight===0 && $peak===2,'Concurrency limit');
} finally {
    fclose($pipes[1]);
    proc_terminate($process);
    proc_close($process);
}

// If one worker fails, drain the other response for usage accounting.
// No request for a follow-up comparison or a third group may be sent.
$started=$ended=[];
$work=static function ($i) use (&$started,&$ended) {
    for ($step=1;$step<=2;$step++) {
        $h=curl_init('file://'.__FILE__);
        curl_setopt($h,CURLOPT_RETURNTRANSFER,true);
        $data=StemStudioParallel::send($h,static function () use (&$started,$i,$step) {
            $started[]="$i.$step";
        });
        queueCheck($data===file_get_contents(__FILE__),'Lost response during cleanup');
        $ended[]="$i.$step";
        if ($i===1) throw new RuntimeException('First worker failed');
    }
    return $i;
};
try {
    iterator_to_array(StemStudioParallel::groups([1,2,3],$work));
    throw new LogicException('Worker failure disappeared');
} catch (RuntimeException $e) {
    queueCheck($e->getMessage()==='First worker failed','Unexpected failure');
}
queueCheck($started===['1.1','2.1'] && $ended===$started,'Unaccounted or unsent request');
$h=curl_init('file://'.__FILE__.'.absent');
curl_setopt($h,CURLOPT_RETURNTRANSFER,true);
$failure=iterator_to_array(StemStudioParallel::groups([0,1],fn($n)=>$n?'local':StemStudioParallel::send($h)));
queueCheck($failure===[false,'local'],'A failed transfer is not an answer');
$CFG['GEN']['stem_worksheet_parallel']=false;
$started=$ended=[];
queueCheck(iterator_to_array(StemStudioParallel::groups([2,3],$work))===[2,3] &&
    $started===['2.1','2.2','3.1','3.2'] && $started===$ended,'Serial usage accounting');
echo "Parallel progress, ordering, concurrency, errors and usage accounting passed\n";
