<?php
// Run php tests/stemstudio_holdout_shapes.php with GD and pdo_sqlite.
// Original, post-transcription smoke cases. The model double below has no
// connection to a provider. A field is [prompt or cell address, kind, key].
// Cell rows below the heading and columns are both one-based. Grade marks
// are native student scores; -2 means a teacher must grade that response.
// "teacher" preserves a complete written reference, "approve" requires a
// teacher decision before publication, "clarify" also needs a prompt edit.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
loadlibrary('figuregrid,stemstudioquantity,units');
$CFG['GEN']=['filesigsecret'=>[random_bytes(32)],'stem_worksheet_cheaper_key_file'=>'unused',
    'stem_worksheet_sonnet'=>true,'stem_worksheet_parallel'=>false];
StemStudioWorksheetModels::$active=true;
$data=json_decode(file_get_contents(__DIR__.'/fixtures/stemstudio/holdout_shapes.json'),true,32,JSON_THROW_ON_ERROR);
$checks=0;
function shapeCheck(bool $ok,string $what): void {
    global $case,$mode,$checks;
    ++$checks;
    if (!$ok) throw new LogicException($case['id'].' / '.$mode.' — '.$what);
}
function stemStudioText($value,int $max,bool $required=false): string {
    if (!is_string($value) || mb_strlen($value)>$max || ($required && !trim($value)))
        throw new InvalidArgumentException('Invalid draft text');
    return trim($value);
}
function stemStudioModelReady($task='draft'): bool {return true;}
function stemStudioModelSettings(): array {return ['document'=>StemStudioWorksheetModels::models()];}

// Only the scripted reader knows the transcription. The writer and blind
// solver get separate replies. Return addressed rows in reverse order.
function stemStudioModel($prompt,$input,$role,$schema,$images): array {
    global $row,$case,$mode,$fault,$calls;
    $op=array_key_first($input);
    $calls[]=$op;
    $fields=$case['fields'];
    $n=count($fields);
    if ($op==='page' || $op==='repairs') return ['results'=>[$row]];
    $request=$input[$op][0];
    shapeCheck(count($input[$op])===1 && $request['index']===0,'Unexpected question or index');
    if ($op==='cards') return ['results'=>[['index'=>0,'matches'=>true,'supported'=>true,'clean'=>true,
        'responseCount'=>$mode==='undercount'?1:$n,'credit'=>$row['credit'],
        'evidence'=>$fault['source']??'All printed data, directions and positions agree with this worksheet.']]];
    if ($op==='questions') {
        $answers=$fault['proposed']??array_column($fields,2);
        if ($mode==='wrong') $answers[0]=$fields[0][1]==='label'?'brass':'91';
        $key=['index'=>0];
        $entries=[];
        if (isset($request['cellOrder'])) {
            foreach ($fields as $i=>[$position]) $entries[]=[...$position,$answers[$i]];
            $key+=['type'=>'table','answer'=>json_encode(array_reverse($entries))];
        } elseif (isset($request['requestedFields'])) {
            foreach ($request['requestedFields'] as $field) {
                $id=$field['field'];
                $type=['label'=>'label','value'=>'number','written'=>'essay'][$fields[$id-1][1]];
                $entries[]=['field'=>$id,'type'=>$type,'answer'=>$answers[$id-1]];
            }
            $key+=['type'=>'multipart','answer'=>'','fields'=>array_reverse($entries)];
        } else $key+=['type'=>'number','answer'=>$answers[0]];
        return ['keys'=>[$key]];
    }
    shapeCheck(in_array($op,['problems','pairs'],true) && isset($request['requestedFields']),'Unexpected verification pass');
    $blind=$op==='problems';
    if ($blind) shapeCheck(!preg_match('/"proposed"|"referenceKey"|"blankanswer"/',json_encode($input)),'Blind key leak');
    $target=$mode==='conflict'?2:1;
    $entries=[];
    foreach ($request['requestedFields'] as $field) {
        $id=$field['field'];
        $truth=$fault['solve'][$id-1]??$fields[$id-1][2];
        if ($blind && $mode==='missing' && $id===$n) continue;
        $reason=$id===$target && isset($fault['check'])?$fault['check']:'The independent result is '.$truth.'.';
        $entries[]=['field'=>$id]+($blind?['solution'=>$truth]:['verdict'=>'agree','check'=>$reason]);
    }
    if ($mode==='blind-extra' && $blind) $entries[]=['field'=>$n+1,'solution'=>'91'];
    if ($mode==='extra' && !$blind) $entries[]=['field'=>$n+1,'verdict'=>'agree','check'=>'The extra field agrees too.'];
    return ['results'=>[['index'=>0,'fields'=>array_reverse($entries)]]];
}

// The reader double supplies text. Only the three genuine picture exercises
// need graphics. Keep each temporary source crop private to this test run.
function shapePage(string $figure): array {
    static $pages=[];
    if (isset($pages[$figure])) return $pages[$figure];
    $im=imagecreatetruecolor(320,160);
    imagefill($im,0,0,0xffffff);
    if ($figure==='axes') {
        for ($i=0;$i<=6;$i++) {
            imageline($im,50+20*$i,10,50+20*$i,130,0xaaaaaa);
            imageline($im,50,130-20*$i,170,130-20*$i,0xaaaaaa);
            imagestring($im,3,47+20*$i,136,(string)$i,0);
            imagestring($im,3,34,124-20*$i,(string)$i,0);
        }
        imagefilledellipse($im,90,30,7,7,0);
        imagestring($im,5,94,13,'C',0);
    } elseif ($figure==='tags') {
        imageellipse($im,50,65,72,72,0);
        imagepolygon($im,[150,29,114,101,186,101],0);
        imagerectangle($im,214,29,286,101,0);
        foreach (['AA','AB','BA'] as $i=>$tag) imagestring($im,5,41+100*$i,118,$tag,0);
    } elseif ($figure==='scale') {
        imagefilledrectangle($im,75,42,245,118,0xdee8de);
        imagestring($im,5,142,72,'79 g',0);
    }
    $page=tmpfile();
    $id=null;
    if ($figure!=='') {
        // An otherwise identical parallel run must not share the temporary asset.
        imagesetpixel($im,0,0,random_int(0,0xffffff));
        $crop=imagecreatefromstring(stemStudioTaskCrop($im,[0,0,1000,1000]));
        imagesavealpha($crop,true);
        ob_start();
        imagepng($crop);
        $png=ob_get_clean();
        $id='studio-'.hash('sha256',$png);
        $file=__DIR__.'/../assessment/qimages/'.$id.'.png';
        if (!is_file($file)) register_shutdown_function(static function() use ($file,$png) {
            if (is_file($file) && file_get_contents($file)===$png) unlink($file);
        });
    }
    imagepng($im,$page);
    fflush($page);
    return $pages[$figure]=[$page,$id];
}

function shapeInventory(string $path): ?array {
    global $case,$mode,$fault,$row;
    $fields=$case['fields'];
    $cells=$fields[0][1]==='cell';
    $parts=$cells?[]:array_column($fields,0);
    $responses=$cells?[]:array_map(fn($field)=>['kind'=>$field[1],'box'=>[]],$fields);
    $prompt=$fault['transcribe']??$case['prompt'];
    $owner=$case['owner']??0;
    $kind=str_contains($prompt,'|')?'table':(isset($case['figure'])?'schematic':'none');
    $box=$kind==='schematic'?[0,0,1000,1000]:[];
    if (in_array($mode,['collapsed','undercount'],true)) {
        $prompt=trim($prompt."\n".implode($case['separator']??"\n",$parts));
        $parts=[];
        $responses=[['kind'=>'value','box'=>[]]];
        $owner=0;
    }
    $row=compact('prompt','parts','responses','owner','kind','box')+
        ['index'=>0,'directions'=>'','label'=>'01','settings'=>'','credit'=>['total'=>'','parts'=>[]]];
    if ($kind!=='table') return stemStudioInventoryPage($path,1,'Practice');
    // A plain text grid already contains its exact cell matrix.
    // Exercise its layout directly, without requiring a drawing executable.
    $q=['type'=>'essay','worksheetImport'=>true,'prompt'=>trim($prompt."\n".implode("\n",$parts)),'points'=>1,'sourcePage'=>1];
    return stemStudioInventoryLayout($q,$row,$prompt)?['questions'=>[$q]]:null;
}

function shapeScore(array $native,array $values): array {
    global $DBH;
    $_POST=[];
    foreach ($values as $i=>$value) $_POST['qn'.(1000+$i)]=$value;
    try {
        $result=quiet(fn()=>stemStudioStandalone($DBH,$native,7,true)->scoreQuestion(0));
        shapeCheck(empty($result['errors']),'Native scoring error');
        return array_map('floatval',$result['raw']);
    } finally {$_POST=[];}
}
function shapeNative(array $q,array $native): void {
    global $case,$DBH;
    $fields=$case['fields'];
    $teacher=in_array($case['review']??'', ['teacher','approve'],true);
    $cells=$fields[0][1]==='cell';
    if ($cells) {
        $rows=[];
        foreach (explode("\n",$case['prompt']) as $line)
            if (str_contains($line,'|')) $rows[]=array_map('trim',explode('|',$line));
        foreach ($fields as [[$r,$c],,$answer]) $rows[$r][$c-1]=['answer'=>$answer];
        shapeCheck($q['type']==='table' && $q['table']['rows']===$rows,'Cell moved, given changed or key lost');
    } else {
        shapeCheck($q['type']==='multipart' && $q['prompt']===$case['prompt'] &&
            array_column($q['parts'],'prompt')===array_column($fields,0),'Lost or reordered a task');
        foreach ($q['parts'] as $i=>$part)
            shapeCheck(($part['number']??$part['blankanswer']??$part['referenceKey']??null)===$fields[$i][2],'Key moved');
    }
    if (isset($case['figure'])) shapeCheck(isset($q['diagram']) && $q['responseLayout']['owner']===$case['owner'] &&
        (!$case['owner'] || str_contains($native['text'],'Figure for Part '.$case['owner'])),'Figure owner changed');
    $view=stemStudioRender($DBH,$native,7,true,false);
    preg_match_all('~\bname=["\x27](qn\d+)["\x27]~',$view['html'],$m);
    shapeCheck(empty($view['errors']) && $m[1]===array_map(fn($i)=>'qn'.(1000+$i),array_keys($fields)),
        'Unexpected controls in student view');
    foreach ($case['literals']??[] as $literal)
        shapeCheck(str_contains($view['html'],$literal),'Quoted reference became an input');
    $values=array_column($fields,2);
    $marks=array_map(fn($f)=>$teacher || $f[1]==='written'?-2.0:1.0,$fields);
    shapeCheck(shapeScore($native,$values)===$marks,'Correct or teacher-graded response changed');
    foreach ($case['faults']??[] as $fault) {
        $expected=array_map(fn($actual,$wrong)=>(float)($actual===$wrong),$values,$fault['proposed']);
        shapeCheck(shapeScore($native,$fault['proposed'])===$expected,'Wrong proposal earns credit on the original');
    }
    $values[0]='91';
    if (!$teacher) $marks[0]=0.0;
    shapeCheck(shapeScore($native,$values)===$marks,'Wrong first response changed another grade');
    if (isset($case['negative'])) shapeCheck(shapeScore($native,$case['negative'])===
        array_fill(0,count($fields),$teacher?-2.0:0.0),'Invalid format earned credit');
}

// A missing reading and a writing space can have the same typography.
// The alternative reader must keep the keys for an explicit teacher edit.
function shapeClarify(array $fixture): void {
    $parts=array_map(fn($f)=>['stem'=>$f[0],'kind'=>['Short'=>['sample'=>$f[2]]]],$fixture['fields']);
    $card=['stem'=>$fixture['prompt'],'kind'=>['Multipart'=>['parts'=>$parts]]];
    $d=stemStudioConvertTrace(__DIR__.'/..',['pages'=>[['page'=>1,'warnings'=>[],'questions'=>[$card]]]],'Practice');
    stemStudioPlanWorksheet($d);
    $q=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($d))['questions'][0];
    shapeCheck(empty($q['verified']) && stemStudioUnassignedPrompt($q) && $q['prompt']===$fixture['prompt'] &&
        array_column($q['parts'],'number')===array_column($fixture['fields'],2),'Lost missing-value review or keys');
    $q['approved']=true;
    try {
        stemStudioCompileQuestion($q,true);
        shapeCheck(false,'Approval resolved an ambiguous data marker');
    } catch (InvalidArgumentException $e) {
        shapeCheck(str_contains($e->getMessage(),'blank'),'Unexpected reason for refusing a shared blank');
    }
    $q['prompt']=str_replace('___','—',$q['prompt']);
    shapeCheck(shapeScore(stemStudioCompileQuestion($q,true),array_column($fixture['fields'],2))===[1.0,1.0],
        'Clarifying the data lost a grade');
}

function shapeRun(array $fixture,string $scenario,array $changes=[]): void {
    global $case,$mode,$fault,$calls;
    $case=$fixture;
    $mode=$scenario;
    $fault=$changes;
    $calls=[];
    StemStudioWorksheetModels::$reviewsLeft=3;
    [$page,$asset]=shapePage($case['figure']??'');
    $path=stream_get_meta_data($page)['uri'];
    $draft=shapeInventory($path);
    $expected=$mode==='complete' || ($mode==='collapsed' && !empty($case['restore']));
    if (($case['review']??'')==='clarify') {
        shapeCheck(!$draft,'Ambiguous missing data silently treated as an input');
        return;
    }
    if (!$draft) {
        shapeCheck(!$expected && (isset($fault['source']) || in_array($mode,['undercount','collapsed'],true)),
            'Unexpected source refusal');
        if (isset($fault['source'])) shapeCheck(in_array('cards',$calls,true),'Source was not independently audited');
        return;
    }
    shapeCheck(count($draft['questions'])===1,'Question count changed');
    shapeCheck(($draft['questions'][0]['diagram']['id']??null)===$asset,'Unexpected or missing crop');
    $plan=stemStudioResponsePlan($draft['questions'][0]);
    if ($expected) {
        shapeCheck(array_column($plan,'kind')===array_column($case['fields'],1),'Wrong response plan');
        if ($case['fields'][0][1]==='cell') shapeCheck(array_map(fn($p)=>[$p['row'],$p['column']],$plan)===
            array_column($case['fields'],0),'Wrong table addresses before solving');
    }
    stemStudioCompleteKeys($draft);
    stemStudioCheckImportedAnswers($draft,['pages'=>[]],[1=>$path]);
    if (($case['review']??'')!=='approve') {
        if (in_array($mode,['missing','blind-extra'],true))
            shapeCheck(in_array('problems',$calls,true) && !in_array('pairs',$calls,true),'Invalid blind reply reached comparison');
        if ($expected || in_array($mode,['conflict','extra'],true))
            shapeCheck(in_array('pairs',$calls,true),'Missing comparison step');
    }
    $copy=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields(json_decode(json_encode($draft),true)));
    shapeCheck(count($copy['questions'])===1,'Recovery changed question count');
    $q=$copy['questions'][0];
    $release=$expected && ($case['review']??'')!=='approve';
    shapeCheck(empty($q['approved']) && !empty($q['verified'])===$release,'Unexpected automatic verification');
    try {
        $native=stemStudioCompileQuestion($q,true);
        shapeCheck($release,'Unapproved question could enter an assignment');
    } catch (InvalidArgumentException $e) {
        shapeCheck(!$release,'Unexpected hold: '.$e->getMessage());
        if (!$expected) return;
        $q['approved']=true;
        $native=stemStudioCompileQuestion($q,true);
    }
    shapeNative($q,$native);
}
foreach ($data['shapes'] as $i=>$fixture) {
    shapeRun($fixture,'complete');
    if (($fixture['review']??'')==='clarify') {
        shapeClarify($fixture);
        unset($fixture['review']);
        $fixture['prompt']=str_replace('___','—',$fixture['prompt']);
        shapeRun($fixture,'complete');
        continue;
    }
    // Both collapsed cases start with one reader field. Only "undercount"
    // also tells the independent audit to report a single answer.
    foreach (['collapsed','undercount','missing','blind-extra','extra','wrong'] as $scenario) shapeRun($fixture,$scenario);
    if (!str_contains($fixture['prompt'],'|'))
        shapeRun($fixture,'source',['source'=>$data['sourceConflicts'][$i%count($data['sourceConflicts'])]]);
    shapeRun($fixture,'conflict',['check'=>$data['answerConflicts'][$i%count($data['answerConflicts'])]]);
}
foreach ($data['directed'] as $fixture) {
    shapeRun($fixture,'complete');
    foreach ($fixture['faults'] as $i=>$changes) shapeRun($fixture,'fault '.($i+1),$changes);
}
echo "$checks worksheet shape, approval, native field and grading checks passed\n";
