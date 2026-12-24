<?php
// Offline. Only the readers are replaced. Run in a disposable assessment/qimages
// store like stemstudio_inventory_guided.php. No live conversion service or DB.
if (PHP_SAPI!=='cli') exit(2);
const SIM_NAME='figuregrid';
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';

$CFG['GEN']=['filesigsecret'=>[random_bytes(32)],'stem_worksheet_cheaper_key_file'=>'unused',
    'stem_worksheet_sonnet'=>true];
StemStudioWorksheetModels::$active=true;
StemStudioWorksheetModels::$reviewsLeft=2;
$checks=0;
$failures=[];
function panelAssert(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new LogicException($message);
    ++$checks;
}
function stemStudioText($value,$max,$required=false): string {
    if (!is_string($value) || mb_strlen($value)>$max || ($required && trim($value)===''))
        throw new InvalidArgumentException('Invalid test text');
    return trim($value);
}
function stemStudioModelReady($task='draft'): bool { return true; }
function stemStudioModelSettings(): array { return ['document'=>StemStudioWorksheetModels::models()]; }

const PANEL_ANSWERS=[['3','1'],['2','5']];
function panelSheet(string $file,array $rows=[],array $headings=['Panel P','Panel Q']): void {
    $rows=$rows?:panelRows();
    $im=imagecreatetruecolor(1200,700);
    imagefill($im,0,0,0xffffff);
    $ink=0x1b3249;
    foreach (PANEL_ANSWERS as $i=>$counts) {
        $x=60+600*$i;
        imagestring($im,3,$x,45,($i+21).'. '.$rows[$i]['prompt'],$ink);
        imagerectangle($im,$x,125,$x+460,360,$ink);
        imagestring($im,5,$x+10,135,$headings[$i],$ink);
        if (str_starts_with($headings[$i],'Food web')) {
            foreach (range(0,$counts[1]-1) as $j) {
                $tx=$x+70+70*$j;
                $fx=$x+70+70*($j%$counts[0]);
                imageline($im,$fx,210,$tx,266,$ink);
                imagefilledpolygon($im,[$tx,267,$tx-5,258,$tx+5,258],$ink);
            }
            imagestring($im,3,$x+48,166,$i?'Clover':'Daisy',$ink);
            imagestring($im,3,$x+58,307,'Fly',$ink);
        } elseif (str_starts_with($headings[$i],'Circuit')) {
            imagerectangle($im,$x+70,192,$x+350,285,$ink);
            imagestring($im,3,$x+176,225,'Terminal map',$ink);
        } elseif (!str_starts_with($headings[$i],'Panel')) {
            imageline($im,$x+47,235,$x+410,235,$ink);
            for ($j=0;$j<=12;++$j) imageline($im,$x+48+30*$j,227,$x+48+30*$j,242,$ink);
            imagefilledpolygon($im,[$x+124,254,$x+138,236,$x+152,254],0xc03236);
        }
        for ($j=0;$j<$counts[0];++$j) imagefilledellipse($im,$x+70+$j*70,192,34,34,$ink);
        for ($j=0;$j<$counts[1];++$j) imageellipse($im,$x+70+$j*70,285,34,34,$ink);
        foreach ($rows[$i]['parts'] as $j=>$part)
            imagestring($im,3,$x,425+57*$j,$part.' ['.$rows[$i]['credit']['parts'][$j].' points]',$ink);
    }
    imagestring($im,5,35,645,'Teacher copy - sample strip',$ink);
    imagepng($im,$file);
}
function panelRows(): array {
    $rows=[];
    foreach (['P','Q'] as $i=>$name) {
        $rows[]=['index'=>$i,'label'=>(string)(21+$i),'kind'=>'schematic','settings'=>'','directions'=>'',
            'prompt'=>'Study panel '.$name.'. Count the symbols by type.',
            'box'=>[35+500*$i,150,450+500*$i,540],'owner'=>0,
            'parts'=>['(a) Solid circles: ___','(b) Open circles: ___'],
            'responses'=>array_fill(0,2,['kind'=>'value','box'=>[]]),
            'credit'=>['total'=>'5','parts'=>['2','3']]];
    }
    return $rows;
}
function panelAudit(int $i,bool $ok=true): array {
    return ['index'=>$i,'matches'=>$ok,'clean'=>true,'supported'=>true,'responseCount'=>2,
        'credit'=>['total'=>'5','parts'=>['2','3']],
        'evidence'=>$ok?'The two independent requests and their illustration match the printed page.':
            'The card shows panel '.($i?'P':'Q').' but the question requests panel '.($i?'Q':'P').'.'];
}
function panelPlan(int $bad=0,bool $missing=false): array {
    $rows=panelRows();
    $checks=[panelAudit(0),panelAudit(1)];
    $repair=[];
    if ($bad>=0) {
        $checks[$bad]=panelAudit($bad,false);
        $rows[$bad]['box']=$rows[1-$bad]['box'];
        if ($missing) {
            $rows[$bad]['box']=[];
            $rows[$bad]['kind']='none';
            $checks[$bad]['evidence']='The required panel '.($bad?'Q':'P').' is missing.';
        }
        $repair[]=$rows[$bad];
    }
    return ['rows'=>$rows,'checks'=>$checks,'again'=>$checks,'repair'=>$repair,'calls'=>[],'addressed'=>[]];
}
function stemStudioModel($instructions,$input,$role,$schema,$images): array {
    global $plan;
    $op=array_key_first($input);
    $plan['calls'][]=$op;
    if ($op==='page') return ['results'=>$plan['rows']];
    if ($op==='cards') {
        panelAssert(!preg_match('/referenceKey|blankanswer|answerSeal|verification/i',json_encode($input)),
            'Audit exposed keys');
        panelAssert(array_column($input['cards'],'index')===array_keys($plan['rows']),'Incomplete or reordered page audit');
        return ['results'=>array_reverse(in_array('repairs',$plan['calls'],true)?$plan['again']:$plan['checks'])];
    }
    if ($op==='repairs') {
        $plan['repairScope']=array_column(array_column($input['repairs'],'entry'),'index');
        return ['results'=>$plan['repair']];
    }
    panelAssert(in_array($op,['questions','problems','pairs'],true),'Unexpected reader request');
    $out=[];
    foreach ($input[$op] as $request) {
        $i=$request['index'];
        $plan['addressed'][$op][]=$i;
        if ($op==='problems') panelAssert(!preg_match('/referenceKey|blankanswer|independent|proposed|answerSeal/i',
            json_encode($input)),'Solver had access to a proposed answer');
        $fields=[];
        foreach ($request['requestedFields'] as $field) {
            $n=$field['field'];$answer=PANEL_ANSWERS[$i][$n-1];
            $fields[]=['field'=>$n]+match($op) {
                'questions'=>['type'=>'number','answer'=>$answer],
                'problems'=>['solution'=>'Final answer: '.$answer],
                'pairs'=>['verdict'=>'agree','check'=>'The marked count and the requested group agree. Final answer: '.$answer]
            };
        }
        $policy=$plan['policy']??'';
        if ($op==='questions') {
            if ($policy==='writer-abstains') $fields[0]=['field'=>1,'type'=>'review','answer'=>''];
            if ($policy==='absent') array_shift($fields);
            if ($policy==='extra-address') $fields[]=['field'=>9,'type'=>'number','answer'=>'4'];
            if ($policy==='duplicate-address') $fields[]=$fields[0];
            if ($policy==='swap-keys') {
                foreach ($fields as &$entry) $entry['answer']=PANEL_ANSWERS[$i][2-$entry['field']];
                unset($entry);
            }
        }
        if ($op==='problems' && $policy==='blank-proof') $fields[0]['solution']='';
        if ($op==='pairs' && $policy==='veto') $fields[0]['verdict']='disagree';
        $out[]=['index'=>$i,'fields'=>array_reverse($fields)]+($op==='questions'?['type'=>'multipart','answer'=>'']:[]);
    }
    return [$op==='questions'?'keys':'results'=>array_reverse($out)];
}
function panelCase(bool $ok,string $why): void {
    global $failures,$checks;
    ++$checks;
    if (!$ok) $failures[]=$why;
}
function panelInventory(string $file,array $scenario): ?array {
    global $plan;
    $plan=$scenario;
    $stages=[];
    $draft=stemStudioInventoryDocument([$file],1,'Practice',
        static function($stage,$draft) use (&$stages) {
            $stages[]=[$stage,count($draft['questions'])];
        });
    panelAssert($stages===($draft?[['answers',count($scenario['rows'])]]:[]),'Partial checkpoint');
    return $draft;
}
function panelConvert(string $file,array $scenario): array {
    global $plan;
    // Confirm the inventory route is available before running the actual image
    // converter. A declined inventory must not fall over to an outside reader.
    panelAssert((bool)panelInventory($file,$scenario),'Unexpected full document fallback');
    $plan=$scenario;
    $draft=stemStudioConvertDocument(['type'=>'image','bytes'=>file_get_contents($file)],'Practice');
    $saved=json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true,64,JSON_THROW_ON_ERROR);
    $d=stemStudioNormalizeDraft($saved);
    panelAssert(count($d['questions'])===2 && array_column($d['questions'],'sourcePage')===[1,1],'Question lost or duplicated');
    return $d;
}
function panelNative(array $q,int $i): void {
    global $DBH;
    $compiled=stemStudioCompileQuestion($q,true);
    $student=stemStudioRender($DBH,$compiled,5,true,false);
    panelAssert(str_contains($student['html'],$q['diagram']['id']) &&
        !preg_match('/referenceKey|answerSeal|sourceCheck|sourceWarning|Teacher copy/',json_encode($student)),
        'Wrong or private material in student view');
    [$x,$y]=PANEL_ANSWERS[$i];
    foreach ([[$x,$y,[1.,1.]],[$y,$x,[0.,0.]],['',$y,[0.,1.]],[$x,'',[1.,0.]]] as [$a,$b,$want]) {
        $_POST=['qn1000'=>$a,'qn1001'=>$b];
        $result=stemStudioStandalone($DBH,$compiled,5,true)->scoreQuestion(0);
        $_POST=[];
        panelAssert(empty($result['errors']) && array_map('floatval',$result['raw'])===$want &&
            array_map('intval',$result['answeights'])===[2,3],'Native field identity, credit or order');
    }
}
function panelDetached(array $q,int $i,?array $row=null): void {
    $row??=panelRows()[$i];
    panelAssert(!empty($q['missingImage']) && !empty($q['sourceWarning']) &&
        !array_intersect(array_keys($q),['diagram','figure','pin','referenceKey','sourceCheck','answerCheck','answerSeal']) &&
        empty($q['responseLayout']['cropId']) && empty($q['responseLayout']['figureBox']) &&
        empty($q['approved']) && empty($q['verified']) && empty($q['answerVerified']),'Disputed source survived repair');
    panelAssert($q['prompt']===$row['prompt'] && array_column($q['parts'],'prompt')===$row['parts'] &&
        array_map('intval',array_column($q['parts'],'points'))===[2,3] && $q['points']===5 &&
        count(stemStudioResponsePlan($q))===2 &&
        array_column($q['responseLayout']['fields'],'kind')===['value','value'],'Held fields changed');
    foreach ($q['parts'] as $part) {
        panelAssert($part['type']==='essay' &&
            !array_intersect(array_keys($part),['number','pin','diagram','blankanswer','referenceKey']),'Detached answer inferred');
    }
    $q['approved']=true;
    panelAssert(empty(stemStudioNormalizeDraft(['questions'=>[$q]])['questions'][0]['approved']),'Approval survived missing image');
    try {
        stemStudioCompileQuestion($q,true);
        throw new LogicException('Missing named picture accepted');
    } catch (InvalidArgumentException $error) {
        panelAssert(str_contains($error->getMessage(),'missing figure'),'Missing source diagnostic');
    }
}
stemStudioWorkspace(function($dir) {
    global $plan,$DBH;
    $file=$dir.'/page.png';
    panelSheet($file);
    $base=panelConvert($file,panelPlan(-1));
    $good=$base['questions'];
    panelAssert($good[0]['diagram']['id']!==$good[1]['diagram']['id'],'Two panels collapsed into one');
    $source=imagecreatefrompng($file);
    foreach ($good as $i=>$q) {
        $raw=stemStudioTaskCrop($source,panelRows()[$i]['box']);
        panelAssert($q['diagram']['id']==='studio-'.hash('sha256',stemStudioImagePng($raw)),'Original panel identity');
        panelAssert(stemStudioSourceReady($q) && $q['verified'] && $q['answerVerified'] &&
            array_column($q['parts'],'number')===PANEL_ANSWERS[$i],'Control did not finish independently');
        panelNative($q,$i);
    }
    foreach ([0,1] as $bad) foreach ([false,true] as $missing) {
        $keep=1-$bad;
        $scenario=panelPlan($bad,$missing);
        $d=panelInventory($file,$scenario);
        panelAssert($d && $plan['calls']===['page','cards','repairs','cards'] &&
            $plan['repairScope']===[$bad],'Wrong scope or retry count');
        panelDetached($d['questions'][$bad],$bad);
        $d=panelConvert($file,$scenario);
        $held=$d['questions'][$bad];
        $adjacent=$d['questions'][$keep];
        panelDetached($held,$bad);
        $checks=stemStudioCheckDraft($DBH,$d,true);
        panelAssert(isset($checks[$bad]['error']) && !isset($checks[$keep]['error']) &&
            $adjacent['verified'] && $adjacent['answerVerified'] && $adjacent['parts']===$good[$keep]['parts'] &&
            $adjacent['diagram']===$good[$keep]['diagram'],'Neighbor blocked or changed');
        panelAssert($plan['addressed']===['questions'=>[$keep],'problems'=>[$keep],'pairs'=>[$keep]],
            'Detached card sent for an answer or neighbor skipped');
        panelNative($adjacent,$keep);
        $calls=$plan['calls'];
        $retry=stemStudioRetryMissingKeys($d,[$bad],'Practice');
        panelDetached($retry['questions'][$bad],$bad);
        panelAssert($calls===$plan['calls'] && $retry['questions'][$keep]===$adjacent,
            'Retry guessed a disputed answer or repeated independent work');
        // Teacher replaces the drawing and explicitly enters both keys.
        $held['diagram']=$good[$bad]['diagram'];
        $held['parts']=$good[$bad]['parts'];
        $check=static fn($q)=>stemStudioCheckDraft($DBH,stemStudioNormalizeDraft(['questions'=>[$q]]),true);
        panelAssert(isset($check($held)[0]['error']),'Editing silently certified the card');
        $held['approved']=true;
        panelAssert(!isset($check($held)[0]['error']),'Teacher could not correct the card');
        panelNative($held,$bad);
        // A successful re-read is different from the two unresolved audits.
        $scenario['repair']=[panelRows()[$bad]];
        $scenario['again'][$bad]=panelAudit($bad);
        $d=panelConvert($file,$scenario);
        foreach ($d['questions'] as $i=>$q) {
            panelAssert($q['verified'] && $q['diagram']['id']===$good[$i]['diagram']['id'] &&
                empty($q['missingImage']),'Valid repair lost its own crop or still held');
        }
    }
    foreach (['writer-abstains','absent','duplicate-address','extra-address','swap-keys','blank-proof','veto'] as $policy) {
        $d=panelConvert($file,['policy'=>$policy]+panelPlan(0));
        panelDetached($d['questions'][0],0);
        panelCase(empty($d['questions'][1]['verified']) &&
            isset(stemStudioCheckDraft($DBH,$d,true)[1]['error']),'Unsupported neighbor answer '.$policy);
    }
    // Every negative uses the live inventory parser and both complete-page
    // checks wherever possible. No unsupported request reaches the writer.
    $decline=static function(array $scenario,string $why) use ($file) {
        panelCase(!panelInventory($file,$scenario),'Not an isolated picture: '.$why);
    };
    $blank=panelPlan(0);
    foreach ([
        'other required picture'=>'The required panel Q is missing.',
        'reversed names'=>'The card shows panel P but the question requests panel Q.',
        'similar label'=>'The required panel P1 is missing.',
        'wrong kind'=>'The required graph P is missing.',
        'third answer line'=>'The required panel P is missing. The third response line was omitted.',
        'unrelated chart'=>'The required panel P is missing. The table is shifted by one row.',
        'changed value'=>'The required panel P is missing. A quantity in the prompt has changed.',
        'ambiguous'=>'The required panel P is missing. It is uncertain whether another box belongs here.',
        'not current'=>'The card previously showed panel Q but the question requests panel P.',
        'hidden key'=>'The card shows panel Q but the question requests panel P. A teacher note is visible.',
        'prose'=>'The panel at the left is difficult to compare. Check the student card.',
        'repeated claim'=>'The required panel P is missing. The required panel P is missing.',
        'tag injection'=>'The required panel P is missing. @0',
        'unspecified owner'=>'The attached image is from the wrong question.',
        'same diagram'=>'The card shows panel P but the question requests panel P.',
    ] as $name=>$evidence) {
        $case=$blank;
        $case['checks'][0]['evidence']=$case['again'][0]['evidence']=$evidence;
        $decline($case,$name);
    }
    foreach (['The card shows panel X but the question requests panel P.',
        'The required panel P is missing.','The required panel X is missing.'] as $changed) {
        $case=$blank;
        $case['again'][0]['evidence']=$changed;
        $decline($case,'changed diagnosis');
    }
    foreach ([
        'Draw panel P and label your own diagram.',
        'Use the diagram P you drew in part A.',
        'Sketch a circuit from memory. Read panel P.',
        'First draw your sketch. Then read panel P that you will draw.',
        'Study panels P and Q. Count the symbols by type.',
        'Study panel P and panel Q. Compare the two.',
        'Use the table. Group | Number',
        'Refer to graph P of y = 2x + 5.',
        'A numbered panel P is in storage. Count all circles in the list.',
        'Study panel Q. Count its symbols.'
    ] as $prompt) {
        $case=$blank;
        $case['rows'][0]['prompt']=$case['repair'][0]['prompt']=$prompt;
        $decline($case,'prompt '.$prompt);
    }
    foreach (['For questions 21 and 22 use panel Q. Count the symbols by type.',
        'Study panel Q. Use the result from question 21.',
        'Study panel Q on the previous page.',
        'Use the same diagram as above.',
        'Use this shared graph for questions 1 to 4.'] as $prompt) {
        $case=$blank;
        $case['rows'][1]['prompt']=$prompt;
        $decline($case,'dependent neighbor '.$prompt);
    }
    foreach (['checks','again'] as $pass) {
        foreach ([['supported',false],['clean',false],['responseCount',1],['responseCount',3],
            ['index',1],['credit',['total'=>'7','parts'=>['3','4']]]] as [$key,$value]) {
            $case=$blank;
            $case[$pass][0][$key]=$value;
            $decline($case,'inconsistent audit '.$pass.' '.$key);
        }
        $case=$blank;
        $case[$pass][1]['matches']=false;
        $case[$pass][1]['evidence']='The required panel Q is missing.';
        $case['repair'][]=$case['rows'][1];
        $decline($case,'different damaged positions');
    }
    foreach ([
        'index'=>1,'label'=>'22','prompt'=>'Study panel P. Count in reverse.',
        'directions'=>'Give just the final result.','owner'=>1,
        'parts'=>array_reverse($blank['rows'][0]['parts']),
        'responses'=>[['kind'=>'value','box'=>[]],['kind'=>'label','box'=>[]]],
        'credit'=>['total'=>'5','parts'=>['3','2']]
    ] as $key=>$value) {
        $case=$blank;
        $case['repair'][0][$key]=$value;
        $decline($case,'changed field or assignment '.$key);
    }
    $case=$blank;
    $case['rows'][1]['label']='21';
    $decline($case,'duplicate printed label');
    $case=$blank;
    $case['rows']=array_reverse($case['rows']);
    $decline($case,'source order changed');
    $case=$blank;
    $case['rows'][1]['directions']='Share both panels with the other question.';
    $decline($case,'shared directions');
    $case=$blank;
    $case['repair'][0]['parts'][]='(c) Total: ___';
    $case['repair'][0]['responses'][]=['kind'=>'value','box'=>[]];
    $case['again'][0]['responseCount']=3;
    $decline($case,'new response in a picture repair');
    $case=$blank;
    $case['rows'][0]['responses'][0]['box']=$case['repair'][0]['responses'][0]['box']=[605,201,642,245];
    $decline($case,'fields printed on the disputed picture');
    $case=$blank;
    $case['checks'][1]=$case['again'][1]=panelAudit(1,false);
    $case['repair'][]=$case['rows'][1];
    $decline($case,'all pictures disputed');
    // A two-panel question is distinct from two dependent questions. Both
    // named parts and both missing-panel reports must refer to the same pair.
    $pair=$blank;
    $pair['repair'][0]['prompt']='Study panels P and Q. Count the symbols.';
    $pair['repair'][0]['parts']=['(a) In P, solid circles: ___','(b) In Q, open circles: ___'];
    $pair['rows'][0]=$pair['repair'][0];
    $pair['checks'][0]['evidence']=$pair['again'][0]['evidence']=
        'This card shows only panel Q. The other required panel P is missing.';
    $d=panelInventory($file,$pair);
    panelCase((bool)$d,'Both names independently witnessed');
    if ($d) {
        $d=panelConvert($file,$pair);
        panelDetached($d['questions'][0],0,$pair['rows'][0]);
        panelAssert($d['questions'][1]['verified'] && $d['questions'][1]['diagram']===$good[1]['diagram'],
            'Detached one named exercise and its independent neighbor');
        panelNative($d['questions'][1],1);
    }
    foreach (['The required panel P is missing.',
        'This card shows only panel P. The other required panel Q is missing.',
        'This card shows only panel Q. The other required panel R is missing.'] as $report) {
        $case=$pair;
        $case['again'][0]['evidence']=$report;
        $decline($case,'incomplete or conflicting dual evidence');
    }
    $case=$pair;
    $case['repair'][0]['parts'][1]=$case['rows'][0]['parts'][1]='(b) In P, open circles: ___';
    $decline($case,'not one field per panel');
    // Explicit paired reading plus a separate open response. The other card
    // can use the intact illustration in its own right.
    $triple=$pair;
    $printed=panelRows();
    $printed[0]['prompt']='Use food webs PN and NP. Arrows point to consumers.';
    $printed[0]['parts']=['(a) In PN, name the plant feeding Fly: ___',
        '(b) In NP, name the plant feeding Fly: ___','(c) Explain what changed and what stayed the same.'];
    $printed[0]['credit']=['total'=>'7','parts'=>['2','2','3']];
    $printed[0]['responses']=[['kind'=>'label','box'=>[]],['kind'=>'label','box'=>[]],['kind'=>'written','box'=>[]]];
    $printed[1]['prompt']='Study food web NP. Count the symbols by type.';
    $triple['rows']=$printed;
    $triple['rows'][0]['box']=$printed[1]['box'];
    $triple['repair'][0]=$triple['rows'][0];
    $triple['checks'][0]=['credit'=>$printed[0]['credit'],'responseCount'=>3,'evidence'=>
        'Only the food web NP appears on the card. The other required web PN is absent.']+$triple['checks'][0];
    $triple['again']=$triple['checks'];
    $sheet=$dir.'/webs.png';
    panelSheet($sheet,$printed,['Food web PN','Food web NP']);
    $d=panelInventory($sheet,$triple);
    panelCase((bool)$d,'Two named food webs plus an explanation');
    if ($d) {
        $d=panelConvert($sheet,$triple);
        [$task,$neighbor]=$d['questions'];
        panelAssert(!empty($task['missingImage']) && empty($task['diagram']) && !$task['verified'] &&
            array_column($task['parts'],'type')===['essay','essay','essay'] &&
            array_column($task['responseLayout']['fields'],'kind')===['label','label','written'] &&
            array_map('intval',array_column($task['parts'],'points'))===[2,2,3] &&
            array_column($task['parts'],'prompt')===$printed[0]['parts'] &&
            $neighbor['verified'] && $plan['addressed']['questions']===[1],'Dual ownership or mixed requests lost');
        panelNative($neighbor,1);
    }
    foreach ([
        ['Trace circuit ABC731. Count the symbols by type.',
            'The picture on this card is circuit ACB731. The printed exercise names circuit ABC731.',
            ['Circuit ABC731','Circuit ACB731']],
        ['Read the red index on instrument KT9.',
            'The probe image reads Fahrenheit although the requested panel KT9 reads Celsius.',
            ['Instrument KT9 Celsius','Instrument TK9 Fahrenheit']],
        ['Study scale M. Count its symbols.',
            'The image shows Kelvin but the original scale M displays Celsius.',
            ['Scale M Celsius','Scale N Kelvin']]
    ] as $index=>[$prompt,$evidence,$captions]) {
        $case=$blank;
        $case['rows'][0]['prompt']=$case['repair'][0]['prompt']=$prompt;
        if ($index===1) {
            $case['rows'][0]['parts']=$case['repair'][0]['parts']=
                ['(a) Intervals to its left: ___','(b) Intervals to its right: ___'];
        }
        $case['rows'][1]['prompt']='Count the solid and open circles in the illustration.';
        $case['checks'][0]['evidence']=$case['again'][0]['evidence']=$evidence;
        $sheet=$dir.'/named-'.$index.'.png';
        panelSheet($sheet,$case['rows'],$captions);
        $d=panelInventory($sheet,$case);
        panelCase((bool)$d,'Current named evidence '.$index);
        if (!$d) continue;
        $d=panelConvert($sheet,$case);
        panelDetached($d['questions'][0],0,$case['rows'][0]);
        panelAssert($d['questions'][1]['verified'] && $plan['addressed']['questions']===[1],
            'Missing instrument reassigned');
        panelNative($d['questions'][1],1);
    }
});
if ($failures) throw new LogicException(implode('; ',$failures));
echo "$checks isolated panel recovery checks passed.\n";
