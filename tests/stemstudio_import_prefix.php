<?php
// The current attempt may have reread fewer pages than the previous one.
// Exercise both failure paths through the real upload and checkpoint code.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
require_once __DIR__.'/../includes/stemstudioimportrequest.php';
const STEM_STUDIO_IMPORT_EXPIRY=2690;

final class PrefixDatabase extends PDO {
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        return parent::prepare(str_replace('INSERT IGNORE INTO','INSERT OR IGNORE INTO',$query),$options);
    }
}
final class PrefixStopped extends RuntimeException {}

function prefixCheck(bool $ok,string $message): void {
    if (!$ok) throw new LogicException($message);
}

$fixture=stemStudioWorkspace(static function ($dir) {
    global $DBH,$CFG;
    $CFG['GEN']=['stem_ai_url'=>'disabled://local','stem_ai_model'=>'synthetic','filesigsecret'=>[random_bytes(32)]];
    $db=$DBH=new PrefixDatabase('sqlite::memory:');
    $db->exec('CREATE TABLE imas_stemstudio (assessmentid INT,ownerid INT,kind TEXT,revision INT,document TEXT,
        modified INT,PRIMARY KEY(assessmentid,ownerid,kind))');
    // Six visually identical pages. A range always refers to actual page numbers.
    $path="$dir/workbook.pdf";
    $pdf="%PDF-1.4\n";
    $objects=['<< /Type /Catalog /Pages 2 0 R >>','<< /Type /Pages /Kids [3 0 R 4 0 R 5 0 R 6 0 R 7 0 R 8 0 R] /Count 6 >>',
        ...array_fill(0,6,'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 100 100] >>')];
    $xref="xref\n0 9\n0000000000 65535 f \n";
    foreach ($objects as $i=>$object) {
        $xref.=sprintf("%010d 00000 n \n",strlen($pdf));
        $pdf.=($i+1)." 0 obj\n$object\nendobj\n";
    }
    $pdf.=$xref."trailer\n<< /Size 9 /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
    file_put_contents($path,$pdf);
    $read=static fn()=>stemStudioLoad($db,1,1,'lastImport');
    $view=static fn()=>stemStudioLatestImport(stemStudioReadImport($db,1,1)['document'],$dir);
    $carryCount=static fn()=>(int)$db->query("SELECT COUNT(*) FROM imas_stemstudio WHERE kind LIKE 'carry%'")->fetchColumn();
    $attempt=static function (int $through,string $name,int $first=2,int $last=6,string $mode='stop')
            use ($db,$path,$dir,$view,$read) {
        $_SESSION=[];
        $convert=static function ($input,$title,$usage) use ($first,$last,$through,$mode,$view,$dir,&$abandoned,$read) {
            prefixCheck($input['firstPage']===$first && $input['lastPage']===$last &&
                $input['retryDraft']===null && $input['retryIndices']===null,'An incomplete prefix was promoted into a cache hit');
            $meter=new StemStudioUsage($dir,'claude',$usage);
            $meter->write(['pages'=>$last-$first+1]);
            $draft=['title'=>$title,'sourceLabel'=>$title,'questions'=>[]];
            if ($mode==='large') $draft['padding']=str_repeat('x',1300000);
            for ($page=$first-1;$page<=$through;$page++) {
                if ($page>=$first) {
                    $meter->write(['start'=>$page,'model'=>'claude-haiku-5-5','stage'=>'source']);
                    $meter->write(['end'=>$page,'status'=>200,'usage'=>['input_tokens'=>10,'output_tokens'=>1]]);
                    $draft['questions'][]=['worksheetImport'=>true,'sourcePage'=>$page,'sourceLabel'=>$title,
                        'title'=>'Page '.$page,'prompt'=>'Describe the observation.','type'=>'essay','points'=>1];
                }
                $range=['first'=>$first,'last'=>$last,'through'=>$page];
                $input['pageProgress']($range,$draft);
                $active=$view();
                prefixCheck($active['progress']['partialPages']===$range &&
                    $active['progress']['questions']===count($draft['questions']) &&
                    !array_intersect(['draft','before','savedThrough','interruptedUpload'],array_keys($active['conversion'])),
                    'The live retry inherited or exposed the earlier progress');
            }
            if ($mode==='fallback') $input['pageProgress'](null,[]);
            if (in_array($mode,['complete','success'],true)) {
                for ($page=$through+1;$page<=$last;$page++) {
                    $draft['questions'][]=['sourcePage'=>$page]+$draft['questions'][0];
                }
                if ($mode==='success') return $draft;
                $input['checkpoint']('answers',$draft);
            }
            $abandoned=$read()['document'];
            $meter->write(['finished'=>time(),'success'=>false]);
            throw new PrefixStopped();
        };
        try {
            stemStudioSubmitImport($db,1,1,$dir,$path,$name,false,[
                'reuse'=>'1','firstPage'=>(string)$first,'lastPage'=>(string)$last],$convert);
            if ($mode!=='success') throw new LogicException('Unexpected success');
        } catch (PrefixStopped $expected) {}
        if ($mode==='abandoned') {
            $abandoned['started']=$abandoned['checkpointAt']=time()-STEM_STUDIO_IMPORT_EXPIRY-1;
            stemStudioSave($db,1,1,'lastImport',$read()['revision'],$abandoned);
        }
        return $view();
    };
    $initial=$attempt(4,'Workbook.pdf');
    $saved=$initial['conversion']['draft'];
    prefixCheck(array_column($saved['questions'],'sourcePage')===[2,3,4],'Expected three original pages');
    $shorter=$attempt(2,'Retry <copy>.pdf');
    prefixCheck($shorter['usage']['calls']===1 && $shorter['usage']['total']===
        $initial['usage']['total']+$shorter['usage']['latest'],'Restoring a prefix lost charges or counted it twice');
    foreach ([$shorter,$attempt(3,'Retry.pdf',mode:'fallback'),$attempt(2,'Retry.pdf',mode:'abandoned')] as $i=>$latest) {
        $copy=$latest['conversion'];
        prefixCheck($copy['state']==='failed' && $copy['draft']===$saved && $copy['partialPages']['through']===4 &&
            $copy['interruptedUpload']['through']===($i===1?3:2) && $latest['summary']['questions']===3 &&
            !isset($copy['before']) && !isset($copy['savedThrough']),'Mixed, promoted or shortened an older prefix');
        foreach ($copy['draft']['questions'] as $q) {
            prefixCheck(!$q['approved'] && !$q['verified'] && !$q['answerVerified'],'An incomplete upload became trusted');
        }
    }
    foreach (['file','settings','end','start','equal','longer','complete'] as $case) {
        $attempt(4,'Workbook.pdf');
        if ($case==='file') file_put_contents($path,str_replace('100 100','120 120',$pdf));
        if ($case==='settings') $CFG['GEN']['stem_worksheet_terra_primary']=false;
        $first=$case==='start'?3:2;
        $last=$case==='end'?5:6;
        $through=match($case){'equal'=>4,'longer'=>5,default=>$first};
        $copy=$attempt($through,'Workbook.pdf',$first,$last,$case==='complete'?'complete':'stop')['conversion'];
        prefixCheck(!isset($copy['interruptedUpload']) && !isset($read()['document']['before']) &&
            array_column($copy['draft']['questions'],'sourcePage')===range($first,$case==='complete'?6:$through),
            "Incorrect restoration for $case");
        unset($CFG['GEN']['stem_worksheet_terra_primary']);
        file_put_contents($path,$pdf);
    }
    $attempt(4,'Workbook.pdf');
    $complete=$attempt(2,'Retry.pdf',mode:'success');
    prefixCheck($complete['conversion']['state']==='ready' && $complete['summary']['questions']===5 &&
        !array_intersect(['before','savedThrough','partialPages'],array_keys($read()['document'])),
        'A completed replacement retained a recovery boundary');
    $large=$attempt(4,'Workbook.pdf',mode:'large');
    $retry=$attempt(2,'Retry.pdf',mode:'large');
    prefixCheck($retry['conversion']['draft']===$large['conversion']['draft'] && $carryCount()===1,
        'Two valid large checkpoints could not fit or accumulated copies');
    $new=$attempt(5,'Longer.pdf',mode:'large');
    prefixCheck($new['conversion']['title']==='Longer.pdf' && $carryCount()===0,'A longer prefix did not retire the earlier copy');
    return $shorter;
});
if (in_array('--fixture',$argv,true)) echo json_encode($fixture,JSON_THROW_ON_ERROR);
else echo "Longest held prefix, progress, recovery, range and source isolation passed\n";
