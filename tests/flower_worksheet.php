<?php
// VERSHION_BIN=/path/to/vershion php tests/flower_worksheet.php
// Offline CLI only. Generated crops, render files and question images are
// disposable. There is no upload, external caller or site database.
if (PHP_SAPI!=='cli') exit(2);
$root=dirname(__DIR__);
$dir=sys_get_temp_dir().'/flower-worksheet-'.bin2hex(random_bytes(9));
if (!mkdir($dir,0700)) throw new RuntimeException('Cannot create a private fixture.');
register_shutdown_function(static function() use ($dir) {
    $walk=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($walk as $file) {
        if ($file->isLink() || !$file->isDir()) unlink($file->getPathname());
        else rmdir($file->getPathname());
    }
    rmdir($dir);
});
mkdir("$dir/assessment/qimages",0700,true);
mkdir("$dir/includes/vendor/vershion",0700,true);
copy("$root/includes/vendor/vershion/worksheet-package.php","$dir/includes/vendor/vershion/worksheet-package.php");
foreach (['img','filter','assess2','assessment/libs','assessment/DecimalComparison.php'] as $name)
    symlink("$root/$name","$dir/$name");
foreach (glob("$root/includes/*.php") as $file) {
    $name=basename($file,'.php');
    $to="$dir/includes/$name.php";
    if ($name==='stemstudioconversion') {
        $code=file_get_contents($file);
        if ($engine=getenv('VERSHION_BIN')) {
            $code=str_replace("'/opt/vershion/vershion'",var_export($engine,true),$code);
        }
        file_put_contents($to,$code);
    } elseif (in_array($name,['stemstudioauthor','stemstudiofigures','stemstudioverify','stemstudiotrial',
        'stemstudioworksheet','stemstudiopaperlabels','stemstudiorubrics','stemstudiotablepicture'],true)) copy($file,$to);
    else symlink($file,$to);
}

$_SERVER=['REQUEST_METHOD'=>'POST','HTTP_HOST'=>'localhost','REMOTE_ADDR'=>'127.0.0.1']+$_SERVER;
$CFG=['GEN'=>['filesigsecret'=>[bin2hex(random_bytes(16))]]];
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$userid=1;
$courseenddate=2000000000;
$imasroot='';
require_once "$dir/includes/sanitize.php";
require_once "$dir/includes/stemstudiotrial.php";
require_once "$dir/includes/stemstudioconversion.php";
require_once "$dir/includes/stemstudioworksheet.php";
require_once "$dir/includes/stemstudiosourcelinks.php";
require_once "$root/filter/filter.php";

$checks=0;
function verifyFlower(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}
function flowerExamples(): array {
    $process=proc_open(['node','--experimental-default-type=module',__DIR__.'/flower_worksheet.mjs'],
        [['file','/dev/null','r'],['pipe','w'],STDERR],$pipes,null,['PATH'=>getenv('PATH')]);
    if (!is_resource($process)) throw new RuntimeException('Cannot run the drawing model.');
    $json=stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    verifyFlower(proc_close($process)===0,'The flower model failed.');
    return json_decode($json,true,32,JSON_THROW_ON_ERROR);
}
function flowerImage(array $spec,array $centers): string {
    global $dir;
    $id=stemStudioRenderFigure(['id'=>$spec['source'],'params'=>$spec['params']]);
    $path=$dir.stemStudioFigurePath($id);
    verifyFlower(is_file($path) && 'studio-'.hash_file('sha256',$path)===$id,'Image is missing or incorrectly stored.');
    $im=imagecreatefrompng($path);
    verifyFlower($im && imagesx($im)===1230 && imagesy($im)===1170,'Unexpected native figure size.');
    // Check actual label ink after resampling to a narrow mobile display
    // and to the native 640-pixel column. The ring is outside this window.
    foreach ([320,640] as $w) {
        $scaled=imagescale($im,$w,-1,IMG_BILINEAR_FIXED);
        foreach ($centers as $xy) {
            [$x,$y]=array_map(fn($v)=>(int)round($v*$w/820),$xy);
            $r=(int)round(21*$w/820);
            $ink=0;
            for ($j=$y-$r;$j<=$y+$r;$j++) for ($i=$x-$r;$i<=$x+$r;$i++) {
                if (((imagecolorat($scaled,$i,$j)>>16)&255)<100) ++$ink;
            }
            verifyFlower($ink>10,'Number missing in the '.$w.'px image.');
        }
    }
    return $id;
}
function flowerCards(array $example): array {
    $crop=['id'=>flowerImage($example['crop'],$example['centers']),'alt'=>'Private original description'];
    $spec=$example['drawing'];
    $drawing=['id'=>flowerImage($spec,$example['centers']),'originalCrop'=>$crop,
        'flowerSet'=>bin2hex(random_bytes(16))]+$spec;
    verifyFlower($drawing['id']!==$crop['id'],'Visible changes did not produce a new image.');
    $stem='Identify the numbered parts of the flower in this diagram.';
    $base=['sourceLabel'=>'Private source','sourcePage'=>1,'worksheetImport'=>true,'approved'=>false];
    $original=$essays=$typed=$parts=[];
    foreach ($example['answers'] as $i=>$answer) {
        $n=$i+1;
        $points=($i%3)+1;
        $entry=['type'=>'essay','title'=>'Page 1 · '.$n,'prompt'=>$stem."\nLabel ".$n.': ___',
            'points'=>$points,'referenceKey'=>$answer]+$base;
        $original[]=['diagram'=>$crop]+$entry;
        $essays[]=['diagram'=>$drawing]+$entry;
        $typed[]=['type'=>'string','blankanswer'=>$answer,'diagram'=>$drawing]+$entry;
        $parts[]=['type'=>'string','blankanswer'=>$answer,'points'=>$points,'prompt'=>$n.' ___'];
    }
    $group=['type'=>'multipart','title'=>'Private group','prompt'=>$stem,'parts'=>$parts,
        'points'=>array_sum(array_column($parts,'points')),'diagram'=>$drawing]+$base;
    return [$original,$essays,$typed,$group];
}

function flowerApproval(array $cards): array {
    global $DBH;
    $draft=stemStudioNormalizeDraft(['title'=>'Independent practice','questions'=>$cards]);
    foreach ($draft['questions'] as $i=>$q) {
        verifyFlower($q['diagram']===$cards[$i]['diagram'] && empty($q['approved']) &&
            empty($q['verified']) && empty($q['answerVerified']),'An edit inherited approval or lost its original.');
        $held=false;
        try { stemStudioCompileQuestion($q,true); }
        catch (InvalidArgumentException $e) { $held=str_contains($e->getMessage(),'approve'); }
        verifyFlower($held,'Unreviewed replacement was assignable.');
        $draft['questions'][$i]['approved']=true;
    }
    $saved=stemStudioNormalizeDraft(json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true,64,JSON_THROW_ON_ERROR));
    verifyFlower($saved===stemStudioNormalizeDraft($saved),'Repeated normalization changed the drawing.');
    $review=stemStudioCheckDraft($DBH,$saved,true);
    foreach ($saved['questions'] as $i=>$q) {
        $parts=$q['type']==='essay'?0:count($q['parts']??[$q]);
        verifyFlower($q['approved']===true && $q['diagram']===$cards[$i]['diagram'] &&
            ($review[$i]['scoredParts']??null)===$parts && $review[$i]['points']===$q['points'],
            'Teacher approval failed or changed scoring: '.($review[$i]['error']??$q['type']));
    }
    return $saved['questions'];
}

function flowerSourceBoundaries(array $original,array $edited): void {
    global $dir;
    $before=stemStudioNormalizeDraft(['questions'=>$original]);
    $hash=hash_file('sha256',$dir.stemStudioFigurePath($original[0]['diagram']['id']));
    $receipt=stemStudioIssueSourceLink($before,$hash,10,20);
    verifyFlower(is_array($receipt),'The original could not receive a synthetic source link.');
    $linked=stemStudioRetainSourceLinks($before,[$receipt]);
    $indices=array_keys($original);
    verifyFlower((stemStudioReconnectGroups($linked,10,20)[0]['indices']??[])===$indices,
        'Original file could not reconnect.');
    verifyFlower(stemStudioReconnectGroups($linked,11,20)===[] && stemStudioReconnectGroups($linked,10,21)===[],
        'A different assessment or teacher could reconnect.');
    $first=$linked;
    $first['questions'][0]=$edited[0];
    verifyFlower((stemStudioReconnectGroups($first,10,20)[0]['indices']??[])===array_slice($indices,1),
        'The changed drawing still looked like an untouched source.');
    $linked['questions']=$edited;
    verifyFlower(stemStudioReconnectGroups($linked,10,20)===[],'An editable copy was reattached to the upload.');
    $linked['sourceLinks'][0]['batch']=$edited[0]['diagram']['flowerSet'];
    verifyFlower(stemStudioReconnectGroups($linked,10,20)===[],'A private set identifier became a source receipt.');
    verifyFlower(stemStudioReconnectGroups(['questions'=>$edited],10,20)===[],'Drawing metadata granted source authority.');
}

function flowerVisibility(string $html,array $q,array $answers): void {
    $d=$q['diagram'];
    verifyFlower(substr_count($html,'<img')===1 && str_contains($html,$d['id'].'.png') &&
        str_contains($html,$d['alt']),'The learner lost the numbered figure or its description.');
    foreach (['Private','referenceKey','originalCrop','geometry-diagram','flowerSet',$d['flowerSet'],$d['originalCrop']['id']] as $text) {
        verifyFlower(!str_contains($html,$text),'The source, key or teacher settings reached student output.');
    }
    $plain=stemStudioPlain($html);
    foreach ($answers as $answer) {
        verifyFlower(!preg_match('/\b'.preg_quote($answer,'/').'\b/i',$plain),'Leaked a label answer.');
    }
    if ($q['type']==='multipart') {
        foreach ($q['parts'] as $index=>$part) {
            $n=$index+1;
            verifyFlower(preg_match('/\bPart '.$n.'\b.{0,26}?\b'.$n.'\b/',$plain)===1,'Printed part lost its number.');
        }
    } else {
        preg_match('/Label ([0-9]+):/',$q['prompt'],$m);
        verifyFlower(str_contains($plain,'Label '.$m[1].':'),'The student cannot identify this label.');
    }
}

function flowerScores(array $q,array $answers): void {
    global $DBH;
    $compiled=stemStudioCompileQuestion($q,true);
    $learner=stemStudioRender($DBH,$compiled,7,true,false);
    verifyFlower(empty($learner['errors']) && !isset($learner['jsparams']['ans']),'Learner preview leaked answers.');
    flowerVisibility($learner['html'],$q,$answers);
    $multi=$q['type']==='multipart';
    $parts=$q['parts']??[$q];
    foreach (['correct','wrong','blank','mixed'] as $mode) {
        $responses=[];
        $credits=[];
        foreach ($parts as $i=>$part) {
            $name='qn'.($multi?1000+$i:0);
            $right=$mode==='correct' || ($mode==='mixed' && $i%2===0);
            $answer=$part['blankanswer']??$part['referenceKey'];
            if ($mode!=='blank') $responses[$name]=$right?$answer:'Different structure';
            $credits[]=$part['type']==='essay'?null:(float)$right;
        }
        $trial=stemStudioTrial($DBH,$q,$responses,true);
        verifyFlower(count($trial['parts'])===count($parts),'Wrong number of responses.');
        foreach ($trial['parts'] as $i=>$row) {
            verifyFlower($row['credit']===$credits[$i] && abs($row['points']-$parts[$i]['points'])<1e-7,
                'Trial changed the teacher weights or the answer status.');
        }
        if ($q['type']==='essay') continue;
        $actual=stemStudioIsolatedCheck(static function() use ($DBH,$compiled,$responses): array {
            $_POST=$responses;
            return stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
        });
        verifyFlower(empty($actual['errors']) && array_map('floatval',$actual['raw'])===$credits,
            'Native response score did not agree with the trial.');
    }
}

// Smallest tables read by AssessInfo and the V2 worksheet path.
$DBH->exec("CREATE TABLE imas_assessments (
    id INT, courseid INT, name TEXT, ver INT, eqnhelper INT, showtips INT, enddate INT, defattempts INT,
    defpenalty TEXT, defregenpenalty TEXT, displaymethod TEXT, submitby TEXT, defregens INT, showans TEXT,
    minscore INT, timelimit INT, overtime_grace INT, noprint INT, intro TEXT, extrefs TEXT, msgtoinstr INT,
    posttoforum INT, ptsposs INT, reviewdate INT, password TEXT, allowlate INT, LPcutoff INT, showwork INT,
    avail INT, shuffle INT, itemorder TEXT);
    CREATE TABLE imas_questions (
    id INT, assessmentid INT, questionsetid INT, points INT, attempts INT, penalty TEXT, regen INT,
    showans TEXT, showhints INT, showwork INT, partpoints TEXT);
    CREATE TABLE imas_questionset (
    id INT, description TEXT, qtype TEXT, qtext TEXT, control TEXT, qcontrol TEXT, answer TEXT, solution TEXT,
    solnopts INT, hasimg INT, a11yalttype INT, a11yalt INT, solutionopts INT, lastmoddate INT)");

function flowerPaper(array $questions,array $answers): void {
    global $DBH;
    $DBH->exec('DELETE FROM imas_assessments; DELETE FROM imas_questions; DELETE FROM imas_questionset');
    $DBH->prepare("INSERT INTO imas_assessments VALUES (
        1,1,'Flower practice',2,0,0,2000000000,1,'0','0','full','by_question',1,'never',0,0,0,0,
        'Use the numbered lines.','',0,0,10,0,'',0,0,0,0,6,?)")->execute([json_encode(range(1,count($questions)))]);
    foreach ($questions as $i=>$q) {
        $item=stemStudioCompileQuestion($q,true);
        $DBH->prepare("INSERT INTO imas_questions VALUES (?,1,?,?,1,'0',1,'N',0,0,NULL)")
            ->execute([$i+1,$i+1,$q['points']]);
        $DBH->prepare("INSERT INTO imas_questionset VALUES (?,?,?,?,?,'','','',0,0,0,0,0,0)")
            ->execute([$i+1,'Private '.$item['description'],$item['type'],$item['text'],$item['control']]);
    }
    $sheet=stemStudioWorksheetSeed($DBH,1,1,0);
    $sheet=stemStudioValidateWorksheet($sheet);
    verifyFlower(count($sheet['questions'])===count($questions),'Incomplete worksheet.');
    foreach ($sheet['questions'] as $i=>$entry) {
        $q=$questions[$i];
        flowerVisibility($entry['html'],$q,$answers);
        verifyFlower($entry['title']==='' && !preg_match('/<(?:input|button|textarea|script)\b/i',$entry['html']),
            'Teacher title or interactive controls leaked to paper.');
        if ($q['type']==='multipart') {
            verifyFlower(array_map('floatval',array_column($q['parts'],'points'))===array_map('floatval',$entry['parts']),
                'Printed part weights changed.');
            $key=[];
            foreach ($answers as $j=>$term) $key[]='Part '.($j+1).'. '.$term;
            $key=implode("\n",$key);
        } else {
            $key=$q['blankanswer']??'Teacher review';
        }
        verifyFlower($entry['key']===$key,'Teacher solution omitted or reassigned an answer.');
    }
    $portable=stemStudioPortableWorksheet($sheet);
    $reopened=stemStudioValidateWorksheet(json_decode(json_encode($portable,JSON_THROW_ON_ERROR),true,64,JSON_THROW_ON_ERROR));
    $id=substr($questions[0]['diagram']['id'],7);
    verifyFlower(array_keys($reopened['figures'])===[$id] &&
        hash('sha256',base64_decode($reopened['figures'][$id]['data'],true))===$id,
        'Portable sheet did not retain the one current drawing.');
    foreach ($reopened['questions'] as $i=>$q) {
        verifyFlower(substr_count($q['html'],'#stem-worksheet-figure-'.$id)===1 &&
            $q['key']===$sheet['questions'][$i]['key'],'The printed solution or its figure changed on reopen.');
    }
}

// A saved mismatch must remain editable, but checking the approval box
// again cannot make the current printed number and answer agree.
function flowerHold(array $q,string $why): void {
    $q['approved']=$q['answerVerified']=$q['verified']=true;
    $saved=stemStudioNormalizeDraft(['questions'=>[$q]])['questions'][0];
    verifyFlower(empty($saved['approved']) && empty($saved['answerVerified']) && empty($saved['verified']) &&
        $saved['diagram']===$q['diagram'] && $saved['prompt']===$q['prompt'] &&
        ($saved['parts']??null)===($q['parts']??null),'Review status or edit lost: '.$why);
    $issue=stemStudioFlowerIssue($q);
    $held=false;
    try { stemStudioCompileQuestion($q,true); }
    catch (InvalidArgumentException $e) { $held=$issue!=='' && $e->getMessage()===$issue; }
    verifyFlower($held,'Approval bypassed the printed drawing: '.$why);
}

function flowerMismatches(array $written,array $typed,array $group): void {
    $last=count($typed);
    $outside=$last+1;
    $q=$typed[$last-1];
    $q['prompt']=str_replace("Label $last:","Label $outside:",$q['prompt']);
    flowerHold($q,'individual label '.$outside.' is not printed');
    $q=$group;
    $q['parts'][$last-1]['prompt']=$outside.' ___';
    flowerHold($q,'group label '.$outside.' is not printed');
    $q=$group;
    $q['parts'][$last-1]['prompt']='1 ___';
    flowerHold($q,'duplicate response number');
    $q=$group;
    $q['points']-=array_pop($q['parts'])['points'];
    flowerHold($q,'one response removed');
    $q=$group;
    $q['parts'][1]['blankanswer']='Ovary';
    flowerHold($q,'the grouped answer names a different structure');
    $q=$written[1];
    $q['referenceKey']='(2) Ovary';
    flowerHold($q,'the written reference names a different structure');
    foreach (['blankanswer','blankalt1','blankalt2'] as $field) {
        $q=$typed[1];
        $q[$field]='Ovary';
        flowerHold($q,'the active '.$field.' names a different structure');
    }
    $q=$group;
    $q['diagram']['originalCrop']['pdfObjects']=['version'=>1,'labels'=>[]];
    flowerHold($q,'private extraction cannot follow a replacement into its source');
    unset($q['diagram']['originalCrop']);
    flowerHold($q,'the private drawing association has no original');
    $q=$group;
    $q['diagram']['flowerSet']='invalid';
    flowerHold($q,'malformed drawing association');
    $marks=json_decode($group['diagram']['params']['diagram'],true,40,JSON_THROW_ON_ERROR);
    foreach (['removed','duplicate','moved','swapped'] as $change) {
        $g=$marks;
        if ($change==='removed') array_pop($g['labels']);
        if ($change==='duplicate') $g['labels'][0]['text']=$g['labels'][1]['text'];
        if ($change==='moved') $g['labels'][0]['node']=$g['labels'][1]['node'];
        $q=$group;
        if ($change==='swapped') {
            [$g['labels'][0]['text'],$g['labels'][1]['text']]=[$g['labels'][1]['text'],$g['labels'][0]['text']];
        }
        $q['diagram']['params']['diagram']=json_encode($g,JSON_THROW_ON_ERROR);
        flowerHold($q,'printed marker '.$change);
    }
    // The printed number matters even when the teacher reorders the rows.
    $q=$group;
    $q['parts']=array_reverse($q['parts']);
    $saved=stemStudioNormalizeDraft(['questions'=>[$q]])['questions'][0];
    verifyFlower($saved['approved']===true && stemStudioCompileQuestion($saved,true)['type']==='multipart',
        'The order of the fields was mistaken for the order on the drawing.');
    // Teachers can change the wording, translate an answer or use a
    // non-flower illustration without inheriting the flower checklist.
    $q=$written[1];
    $q['prompt']="Name the part indicated by the printed line.\nLabel 2: ___";
    foreach (['2. Petal','(2) Petal','Pétale'] as $answer) {
        $q['referenceKey']=$answer;
        $saved=stemStudioNormalizeDraft(['questions'=>[$q]])['questions'][0];
        verifyFlower($saved['approved']===true && stemStudioCompileQuestion($saved,true)['type']==='essay',
            'Teacher wording or translated reference could not be kept.');
    }
    $q=$typed[1];
    $q['diagram']=['id'=>'native-wave','alt'=>'A wave with a line at the midpoint.'];
    $q['prompt']='The height from the middle to the crest is called ___.';
    $q['blankanswer']='amplitude';
    unset($q['referenceKey']);
    $saved=stemStudioNormalizeDraft(['questions'=>[$q]])['questions'][0];
    verifyFlower($saved['approved']===true && stemStudioCompileQuestion($saved,true)['type']==='string',
        'The flower checks affected an ordinary figure.');
}

foreach (flowerExamples() as $example) {
    [$original,$written,$typed,$group]=flowerCards($example);
    $answers=$example['answers'];
    // A numbered inventory can keep a compound reference for written
    // grading. The illustration edit must preserve that distinction.
    $inventory=$group;
    $inventory['responseLayout']=['owner'=>0,'figureBox'=>[15,20,960,990],
        'fields'=>array_fill(0,count($answers),['kind'=>'label','box'=>[]])];
    $writtenIndex=array_search('Pistil',$answers,true);
    $inventory['parts'][$writtenIndex]=['type'=>'essay','prompt'=>'Label '.($writtenIndex+1).': [blank]',
        'points'=>$group['parts'][$writtenIndex]['points'],'referenceKey'=>'Pistil (carpel)'];
    $before=stemStudioNormalizeDraft(['questions'=>[$inventory]])['questions'][0];
    verifyFlower(!$before['approved'] && !$before['verified'] && $before['responseLayout']===$inventory['responseLayout'],
        'Response layout lost or auto-approved on redraw.');
    $before['approved']=true;
    $checked=stemStudioCheckDraft($DBH,['questions'=>[$before]],true)[0];
    verifyFlower(($checked['scoredParts']??null)===count($answers)-1,'Compound label must remain written: '.($checked['error']??''));
    $trial=stemStudioTrial($DBH,$before,['qn'.(1000+$writtenIndex)=>'Pistil','qn1000'=>$answers[0]],true);
    verifyFlower($trial['parts'][$writtenIndex]['credit']===null && $trial['parts'][0]['credit']===1.0,
        'Illustration changed grading of a numbered part.');
    $before['parts'][$writtenIndex]['referenceKey']='Stigma';
    flowerHold($before,'the written part references a different printed structure');
    $written=flowerApproval($written);
    $typed=flowerApproval($typed);
    $group=flowerApproval([$group])[0];
    flowerMismatches($written,$typed,$group);
    flowerSourceBoundaries($original,$written);
    foreach ([...$written,...$typed,$group] as $q) flowerScores($q,$answers);
    // Changing the answer mode must never silently grade a written task.
    $check=stemStudioCheckDraft($DBH,['questions'=>[$written[0]]],true,true);
    verifyFlower(isset($check[0]['error']),'A required written rubric was missing.');
    $written[0]['rubric']='Names the numbered structure | 1';
    $check=stemStudioCheckDraft($DBH,['questions'=>[$written[0]]],true,true);
    verifyFlower(($check[0]['scoredParts']??null)===0,'The teacher rubric did not remain manual.');
    flowerPaper([$written[0],...$typed,$group],$answers);
    // A different reference spelling earns nothing until the teacher adds it.
    $alias=$typed[array_search('Pistil',$answers,true)];
    verifyFlower(stemStudioTrial($DBH,$alias,['qn0'=>'Carpel'],true)['parts'][0]['credit']===0.0,
        'Unrequested alias was accepted.');
    $alias['blankalt1']='Carpel';
    verifyFlower(stemStudioTrial($DBH,$alias,['qn0'=>'Carpel'],true)['parts'][0]['credit']===1.0,
        'Teacher alternate answer was lost.');
}
echo "$checks flower worksheet checks passed\n";
