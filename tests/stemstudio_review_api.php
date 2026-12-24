<?php
// Run by tests/stemstudio_review_api.sh inside its disposable app container.
if (PHP_SAPI!=='cli' || getenv('STEM_STUDIO_DISPOSABLE_TEST')!=='1' || getenv('IMATHAS_URL')!=='http://localhost' ||
    !is_file('/opt/imathas/bootstrap.php')) exit(2);
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
require 'init_without_validate.php';
require_once 'includes/stemstudio.php';
require_once 'includes/stemstudioimportrequest.php';
require_once 'includes/stemstudiocorrections.php';
set_exception_handler(static function (Throwable $error): void {
    fwrite(STDERR,'Review API test failed: '.$error->getMessage().' (line '.$error->getLine().')'.PHP_EOL);
    exit(1);
});

$checks=0;
function apiCheck(bool $ok,string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    ++$checks;
}
function query(string $sql,array $values): PDOStatement {
    global $DBH;
    $stmt=$DBH->prepare($sql);
    $stmt->execute($values);
    return $stmt;
}
function request(CurlHandle $client,string $path,$post=null,array $headers=[]): array {
    curl_setopt_array($client,[CURLOPT_URL=>'http://127.0.0.1'.$path,CURLOPT_HTTPHEADER=>['Host: localhost',...$headers],
        CURLOPT_PROXY=>'',CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>90,CURLOPT_RETURNTRANSFER=>true]);
    if ($post===null) curl_setopt($client,CURLOPT_HTTPGET,true);
    else curl_setopt($client,CURLOPT_POSTFIELDS,$post);
    $body=curl_exec($client);
    apiCheck(is_string($body),'Loopback request failed');
    return [curl_getinfo($client,CURLINFO_RESPONSE_CODE),$body];
}
function login(array $user,bool $teacher): array {
    global $route;
    $client=curl_init();
    curl_setopt($client,CURLOPT_COOKIEFILE,'');
    [$status]=request($client,'/index.php',http_build_query(['username'=>$user[1],'password'=>$user[2],
        'tzname'=>'UTC','tzoffset'=>'0']),['Content-Type: application/x-www-form-urlencoded']);
    apiCheck(in_array($status,[302,303],true),"Login returned HTTP $status");
    [,$page]=request($client,'/course/stemstudio.php?'.$route);
    $found=preg_match('/data-token="([a-f0-9]{64})"/',$page,$match);
    apiCheck((bool)$found===$teacher,'Unexpected studio access');
    if ($teacher) apiCheck(str_contains($page,'data-redraw="1"'),'The page does not offer the review tools');
    return [$client,$match[1]??''];
}
// A JSON body for drafts, or an array of fields for a multipart upload.
function api(array $session,string $action,$body=null,int $expected=200,bool $multipart=false): array {
    global $route;
    [$client,$token]=$session;
    $headers=['X-STEM-STUDIO: '.$token];
    if ($body!==null && !$multipart) {
        $headers[]='Content-Type: application/json';
        $body=json_encode($body,JSON_THROW_ON_ERROR);
    }
    [$status,$text]=request($client,'/course/stemstudio-api.php?'.$route.'&action='.$action,$body,$headers);
    apiCheck($status===$expected,"$action expected HTTP $expected, received $status: ".substr($text,0,300));
    return json_decode($text,true)??[];
}

$DBH->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$users=[];
foreach ([40,40,10] as $rights) {
    $sid='reviewapi'.bin2hex(random_bytes(8));
    $password=bin2hex(random_bytes(18)).'aA9!';
    query("INSERT INTO imas_users (SID,password,rights,FirstName,LastName,email,hideonpostswidget,jsondata,mfa)
        VALUES (?,?,?,'Synthetic','Fixture','','','{}','')",[$sid,password_hash($password,PASSWORD_DEFAULT),$rights]);
    $users[]=[(int)$DBH->lastInsertId(),$sid,$password];
}
$owner=$users[0][0];
query("INSERT INTO imas_courses (name,ownerid,enrollkey,itemorder,outcomes,ancestors,ltisecret,jsondata,available,UIver,enddate)
    VALUES ('Review API fixture',?,'','a:0:{}','','','','{}',0,2,?)",[$owner,time()+3600]);
$cid=(int)$DBH->lastInsertId();
query('INSERT INTO imas_teachers (courseid,userid) VALUES (?,?),(?,?)',[$cid,$owner,$cid,$users[1][0]]);
query("INSERT INTO imas_students (courseid,userid,gbcomment,gbinstrcomment,custominfo) VALUES (?,?,'','','')",[$cid,$users[2][0]]);
query("INSERT INTO imas_assessments (courseid,name,summary,intro,displaymethod,deffeedback,itemorder,password,ltisecret,
    endmsg,viddata,ancestors,extrefs,reqscorejson,drilljson,ver,submitby)
    VALUES (?,'Review API fixture','','','full','','','','','','','','','{}','{}',2,'by_question')",[$cid]);
$aid=(int)$DBH->lastInsertId();
$route="cid=$cid&aid=$aid";

$png="/tmp/page-$aid.png";
$image=imagecreatetruecolor(600,200);
imagefill($image,0,0,0xffffff);
imagestring($image,5,30,60,'1. Calculate. 8 + 5',0);
imagepng($image,$png);
$pdf="/tmp/page-$aid.pdf";
$objects=['<< /Type /Catalog /Pages 2 0 R >>','<< /Type /Pages /Kids [3 0 R 4 0 R] /Count 2 >>',
    '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 200 200] >>','<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 300] >>'];
$bytes="%PDF-1.4\n";
$offsets=[];
foreach ($objects as $n=>$object) {
    $offsets[]=strlen($bytes);
    $bytes.=($n+1)." 0 obj\n$object\nendobj\n";
}
$xref=strlen($bytes);
$bytes.="xref\n0 5\n0000000000 65535 f \n";
foreach ($offsets as $offset) $bytes.=sprintf("%010d 00000 n \n",$offset);
file_put_contents($pdf,$bytes."trailer\n<< /Size 5 /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n");
$upload=static fn()=>new CURLFile($png,'image/png','scan.png');

$question=['type'=>'number','title'=>'Page 1 · 1','prompt'=>'Calculate. 8 + 4','number'=>'12','points'=>1,
    'tolerance'=>'0','worksheetImport'=>true,'sourcePage'=>1,'sourceLabel'=>'Practice · Page 1','approved'=>false];
$document=['title'=>'Practice','questions'=>[$question],'reviewNotes'=>''];
stemStudioRememberSource($document,file_get_contents($png),false,1,1,$aid,$owner);
apiCheck(!empty($document['sourceLinks']),'Fixture source link');
stemStudioSave($DBH,$aid,$owner,'lastImport',0,['started'=>time(),'state'=>'ready','draft'=>$document]);

$fields=['revision'=>'1','page'=>'1','index'=>'0','note'=>'It should be 8 + 5.'];
[,$anonymous]=request(curl_init(),'/course/stemstudio-api.php?'.$route.'&action=fixQuestion',$fields+['file'=>$upload()]);
apiCheck(json_decode($anonymous,true)===['error'=>'no_session'],'Anonymous request: '.substr($anonymous,0,200));
$teacher=login($users[0],true);
$other=login($users[1],true);
$student=login($users[2],false);
apiCheck(api($teacher,'autosave',['revision'=>0,'draft'=>$document])['revision']===1,'Draft saved');
$load=static fn()=>api($teacher,'load')['draft'];
$stored=$load();

api([$teacher[0],''],'fixQuestion',$fields+['file'=>$upload()],403,true);
api([$student[0],$teacher[1]],'fixQuestion',$fields+['file'=>$upload()],403,true);
api($teacher,'fixQuestion',null,405);
api($other,'fixQuestion',$fields+['file'=>$upload()],409,true);
api($other,'parityCheck',['revision'=>'1','page'=>'1','indices'=>'[0]','file'=>$upload()],409,true);
api($teacher,'fixQuestion',['revision'=>'7']+$fields+['file'=>$upload()],409,true);
api($teacher,'fixQuestion',$fields,422,true);
api($teacher,'fixQuestion',['page'=>'2']+$fields+['file'=>$upload()],409,true);

$fix=api($teacher,'fixQuestion',$fields+['file'=>$upload()],200,true);
apiCheck($fix['after']['number']==='13' && $fix['after']['approved']===false && $fix['cost']['calls']===1 && $fix['cost']['nano']===2000000 &&
    is_string($fix['caseId']) && str_contains($fix['afterView']['html'],'8 + 5') && $fix['beforeView']['error']===null,
    'Fix over HTTP: '.json_encode($fix['cost']));
apiCheck($load()===$stored,'A proposal changed the stored draft');
$fromPdf=api($teacher,'fixQuestion',$fields+['file'=>new CURLFile($pdf,'application/pdf','scan.pdf')],200,true);
$kept=stemStudioCorrectionRead($fromPdf['caseId'],$owner,$aid);
apiCheck($kept['page']['replayable'] && str_ends_with($kept['page']['file'],'.pdf') &&
    stemStudioPdfPageCount(stemStudioCorrectionDir().'/pages/'.$kept['page']['file'])===1,'One PDF page kept');

$parity=api($teacher,'parityCheck',['revision'=>'1','page'=>'1','indices'=>'[0]','file'=>$upload()],200,true);
apiCheck($parity['results'][0]['status']==='match' && $parity['cost']['calls']===1,'Check over HTTP: '.json_encode($parity));
apiCheck($load()===$stored,'A check changed the stored draft');

apiCheck(api($other,'fixDecision',['caseId'=>$fix['caseId'],'accepted'=>'1'],200,true)===['logged'=>false],'Foreign decision');
apiCheck(api($teacher,'fixDecision',['caseId'=>$fix['caseId'],'accepted'=>'1'],200,true)===['logged'=>true] &&
    stemStudioCorrectionRead($fix['caseId'],$owner,$aid)['decision']==='accepted','Decision kept');
$dir=stemStudioCorrectionDir();
apiCheck($dir==='/var/www/html/privfilestore/worksheet-corrections','Log folder: '.$dir);
[$status,$text]=request(curl_init(),'/privfilestore/worksheet-corrections/cases/'.$fix['caseId'].'.json');
apiCheck($status===403 && !str_contains($text,'8 + 4'),"The log is readable over the web (HTTP $status)");
$usage=glob($CFG['GEN']['stem_import_usage_dir'].'/*.jsonl');
apiCheck(count($usage)===3,'Each run is metered: '.count($usage));
foreach ($usage as $file) apiCheck(!stemStudioImportCost($file)['issues'],'The cost reader rejects a run: '.
    json_encode(stemStudioImportCost($file)).' '.substr((string)file_get_contents($file),0,600));

// A log that cannot be written leaves the fix working.
rename($dir,"$dir.kept");
file_put_contents($dir,'blocked');
$blocked=api($teacher,'fixQuestion',$fields+['file'=>$upload()],200,true);
apiCheck($blocked['after']['number']==='13' && $blocked['caseId']===null,'A log failure blocked the fix');
unlink($dir);
rename("$dir.kept",$dir);

// A manual edit, then publication: one case, and its page attached afterwards.
$edited=$document;
$edited['questions'][0]=['prompt'=>'Calculate. 8 + 6','number'=>'14','approved'=>true]+$question;
apiCheck(api($teacher,'autosave',['revision'=>1,'draft'=>$edited])['revision']===2,'Edit saved');
$published=api($teacher,'publish',['revision'=>2,'draft'=>$edited]);
$settledCase=stemStudioCorrectionRead($fix['caseId'],$owner,$aid);
apiCheck(isset($settledCase['superseded']) && !isset($settledCase['published']),'An edited fix is superseded');
apiCheck(!empty($published['saved']['document']['published']),'Not published: '.json_encode($published));
apiCheck(count($published['corrections']??[])===1 && $published['corrections'][0]['index']===0,
    'Manual edit not captured: '.json_encode($published['corrections']??null));
$manual=$published['corrections'][0]['caseId'];
$case=stemStudioCorrectionRead($manual,$owner,$aid);
apiCheck($case['kind']==='manual' && $case['before']['number']==='12' && $case['after']['number']==='14' &&
    $case['page']['replayable'],'A hand edit of a fixed card keeps the page of that fix');
// One logged without a page gets it from the teacher's browser.
$manual=stemStudioCorrectionSave(['page'=>['replayable'=>false]]+array_diff_key($case,['id'=>1]));
apiCheck(api($other,'correctionPage',['caseId'=>$manual,'file'=>$upload()],200,true)===['logged'=>false],'Foreign page');
apiCheck(api($teacher,'correctionPage',['caseId'=>$manual,'file'=>$upload()],200,true)===['logged'=>true] &&
    stemStudioCorrectionRead($manual,$owner,$aid)['page']['replayable'],'Page attached');
// A fix published exactly as proposed is confirmed, not logged a second time.
query("INSERT INTO imas_assessments (courseid,name,summary,intro,displaymethod,deffeedback,itemorder,password,ltisecret,
    endmsg,viddata,ancestors,extrefs,reqscorejson,drilljson,ver,submitby)
    VALUES (?,'Second','','','full','','','','','','','','','{}','{}',2,'by_question')",[$cid]);
$second=(int)$DBH->lastInsertId();
$first=$route;
$route="cid=$cid&aid=$second";
$fresh=$document;
unset($fresh['sourceLinks']);
stemStudioRememberSource($fresh,file_get_contents($png),false,1,1,$second,$owner);
stemStudioSave($DBH,$second,$owner,'lastImport',0,['started'=>time(),'state'=>'ready','draft'=>$fresh]);
api($teacher,'autosave',['revision'=>0,'draft'=>$fresh]);
$again=api($teacher,'fixQuestion',$fields+['file'=>$upload()],200,true);
$accepted=$fresh;
$accepted['questions'][0]=['approved'=>true]+$again['after'];
api($teacher,'autosave',['revision'=>1,'draft'=>$accepted]);
$done=api($teacher,'publish',['revision'=>2,'draft'=>$accepted]);
$settledCase=stemStudioCorrectionRead($again['caseId'],$owner,$second);
apiCheck(!empty($done['saved']['document']['published']) && empty($done['corrections']) && isset($settledCase['published']) &&
    $settledCase['decision']==='accepted','An accepted fix was logged twice or not confirmed: '.json_encode($done['corrections']??null));
$route=$first;

// An added question is never fixed in place.
api($teacher,'fixQuestion',['revision'=>(string)$published['saved']['revision']]+$fields+['file'=>$upload()],409,true);

// 3: requests sent together cannot all pass the limit. Each teacher counts alone.
$route=$first;
api($other,'autosave',['revision'=>0,'draft'=>$document]);
$together=static function (array $session,string $action,Closure $post,int $count) use (&$route): array {
    [$client,$token]=$session;
    $multi=curl_multi_init();
    $clients=[];
    $cookies=curl_getinfo($client,CURLINFO_COOKIELIST);
    for ($i=0;$i<$count;++$i) {
        $one=curl_init('http://127.0.0.1/course/stemstudio-api.php?'.$route.'&action='.$action);
        curl_setopt_array($one,[CURLOPT_HTTPHEADER=>['Host: localhost','X-STEM-STUDIO: '.$token],CURLOPT_PROXY=>'',
            CURLOPT_POSTFIELDS=>$post(),CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>180,CURLOPT_COOKIEFILE=>'']);
        foreach ($cookies as $cookie) curl_setopt($one,CURLOPT_COOKIELIST,$cookie);
        curl_multi_add_handle($multi,$one);
        $clients[]=$one;
    }
    do {
        curl_multi_exec($multi,$running);
        if ($running) curl_multi_select($multi,1.0);
    } while ($running);
    $seen=[];
    foreach ($clients as $one) {
        $status=curl_getinfo($one,CURLINFO_RESPONSE_CODE);
        $seen[$status]=($seen[$status]??0)+1;
        curl_multi_remove_handle($multi,$one);
    }
    return $seen;
};
foreach ([['fixQuestion',$fields,12,30],['parityCheck',['revision'=>'1','page'=>'1','indices'=>'[0]'],60,70]] as [$action,$post,$limit,$count]) {
    $slot=intdiv(time(),900);
    $seen=$together($other,$action,static fn()=>$post+['file'=>$upload()],$count);
    if (intdiv(time(),900)!==$slot) continue;
    apiCheck(($seen[200]??0)===$limit && ($seen[429]??0)===$count-$limit,"$action in parallel: ".json_encode($seen));
}

echo "$checks review API checks passed (real login and upload, ownership, fix, check, decision, private log, publish capture)\n";
