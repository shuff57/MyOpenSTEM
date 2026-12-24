<?php
// Synthetic FigureSegments questions through the real native String engine.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';

$checks=0;
function segmentCheck(bool $ok,string $reason): void {
    global $checks;
    if (!$ok) throw new RuntimeException($reason);
    ++$checks;
}

function segmentRow(array $item): array {
    $q=stemStudioCompileQuestion($item,true);
    return ['id'=>1,'qtype'=>$q['type'],'control'=>$q['control'],'qtext'=>$q['text'],'answer'=>'','qcontrol'=>'',
        'solution'=>'','solutionopts'=>0,'extref'=>'','hasimg'=>0,'ownerid'=>1,'license'=>1,'userights'=>0,
        'deleted'=>0,'a11yalt'=>0,'a11yalttype'=>0,'avgtime'=>0,'broken'=>0,'lastmoddate'=>0];
}

function segmentPublic(array $item,?string $saved=null): array {
    $disp=engineShow(segmentRow($item),7,$saved);
    $html=engineFiltered($disp);
    $js=engineScripts($disp);
    $params=$disp['jsparams'][0];
    segmentCheck(empty($disp['errors']) && !isset($disp['jsparams']['ans']) &&
        substr_count($html,'id="qn0"')===1 && !str_contains($html,'<script'),'Missing response or exposed answer');
    segmentCheck($params['qtype']==='string' && $params['calcformat']==='figurepoints' &&
        str_contains($params['tip'],'segment') && !str_contains($params['longtip'],'x,y'),'Wrong native response type or tip');
    segmentCheck(preg_match('/id="(figuresegments_[a-f0-9]+)"/',$html,$id)===1,'Missing segment graph');
    segmentCheck(count($js)===1 && preg_match('/\nwindow\.figuresegmentsStart\.apply\(null,(\[.*\])\);\}\);$/D',$js[0],$m)===1,
        'Missing segment player call');
    $args=json_decode($m[1],true,8,JSON_THROW_ON_ERROR);
    $model=figuresegmentsmodel($item['labels'],$item['graph']);
    $expected=[$id[1],0,$item['labels'],$model['public']];
    segmentCheck(json_encode($args,JSON_THROW_ON_ERROR)===json_encode($expected,JSON_THROW_ON_ERROR),
        'The player received private data or mismatched coordinates');
    foreach (['figurelocks','figuresegments'] as $file) {
        $source=file_get_contents(__DIR__.'/../assessment/libs/'.$file.'.js');
        segmentCheck($source!=='' && str_contains($js[0],$source),'Native filter changed '.$file);
    }
    return ['html'=>$html,'js'=>$js,'payload'=>str_replace($id[1],'segment-id',json_encode($disp,JSON_THROW_ON_ERROR))];
}

if (in_array('--item',$argv,true)) {
    $request=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
    $out=segmentPublic($request['item']??$request,$request['saved']??null);
    unset($out['payload']);
    echo json_encode($out,JSON_THROW_ON_ERROR);
    exit;
}
if (in_array('--grade',$argv,true)) {
    $request=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
    $item=$request['item'];
    $post=$request['responses'];
    $trial=stemStudioTrial($DBH,$item,$post,true);
    echo json_encode(['native'=>engineScore(segmentRow($item),7,$post),
        'trial'=>$trial['parts'][0]['credit']],JSON_THROW_ON_ERROR);
    exit;
}

function segmentScores(array $item,array $cases): void {
    global $DBH;
    $check=stemStudioCheckDraft($DBH,['questions'=>[$item]],true)[0];
    segmentCheck(($check['scoredParts']??null)===1 && $check['seeds']===[7,99,4242],
        'Segment preview failed '.($check['error']??''));
    $row=segmentRow($item);
    foreach ($cases as $response=>$want) {
        $response=(string)$response;
        foreach (engineSeeds(3) as $seed) {
            $grade=engineScore($row,$seed,$response);
            segmentCheck(is_numeric($grade) && abs($grade-$want)<1e-8,
                'Wrong segment grade for '.json_encode([$response,$want,$grade]));
        }
        $parts=stemStudioTrial($DBH,$item,['qn0'=>$response],true)['parts'];
        segmentCheck(count($parts)===1 && $parts[0]['points']==$item['points'] &&
            is_numeric($parts[0]['credit']) && abs($parts[0]['credit']-$want)<1e-8,
            'Trial disagreed with native grade for '.json_encode($response));
    }
}

function segmentReject(array $item): void {
    try { segmentRow($item); }
    catch (InvalidArgumentException $error) {
        segmentCheck($error->getMessage()!=='','Rejected graph without a reason');
        return;
    }
    throw new RuntimeException('Malformed segment activity accepted '.json_encode($item,JSON_PARTIAL_OUTPUT_ON_ERROR));
}

$x=['label'=>'Time (s)','min'=>0,'max'=>10,'step'=>1,'divisions'=>2];
$y=['label'=>'Height (m)','min'=>0,'max'=>20,'step'=>2,'divisions'=>2];
$vertices=[[0,0],[2,2],[4,2],[6,4],[8,4],[10,10]];
$graph=['mode'=>'segments','pick'=>'many','x'=>$x,'y'=>$y,'vertices'=>$vertices];
$item=['type'=>'figurepoints','labels'=>'ABCDEF','graph'=>$graph,'targets'=>[[1,2],[3,1]],
    'scoring'=>'segment','points'=>3,'prompt'=>'Select the matching intervals.'];
$other=['targets'=>[[2,1],[4,1],[5,1]],'scoring'=>'all']+$item;
$one=['graph'=>['pick'=>'one']+$graph,'targets'=>[[3,1]],'scoring'=>'all']+$item;
$full='AB,CD';
segmentCheck(stemStudioSegmentAnswer($item)===$full && stemStudioSegmentAnswer($other)==='BC,DE,EF',
    'Preflight lost the private segment indexes');
foreach ([null,'AB,CD','CD','bad','ba,Dc','AB,BC','A B,CD'] as $saved) {
    $student=segmentPublic($item,$saved);
    segmentCheck($student['payload']===segmentPublic($other,$saved)['payload'],
        'Learner payload changed with the hidden targets, weights or grading rule');
    $html=$student['html'];
    segmentCheck(str_contains($html,'Time (s)') && str_contains($html,'Height (m)') &&
        str_contains($html,'steps of 0.5') && str_contains($html,'A (0, 0), B (2, 2), C (4, 2), D (6, 4), E (8, 4), F (10, 10)') &&
        str_contains($html,'Separate pairs with commas.') && str_contains($html,'Selected segments'),
        'Text-only response missing geometry, answer label or instructions');
    $answer=engineShow(segmentRow($item),7,$saved,true)['jsparams']['ans'][0]??null;
    segmentCheck($answer===$full,'A previous answer changed the displayed key');
}
$single=segmentPublic($one)['html'];
segmentCheck(str_contains($single,'Choose one segment') && str_contains($single,'One segment') &&
    !str_contains($single,'Separate pairs'),'Single segment fallback is ambiguous');

segmentScores($item,[
    'AB,CD'=>1,'CD,AB'=>1,'ba,Dc'=>1,'AB,dc'=>1," \tAB, \r\nDC "=>1,
    "\u{200B}dc\u{00A0},\u{202F}ba\u{FEFF}"=>1,"AB\u{2028},\u{2029}CD"=>1,
    'AB'=>2/3,'ba'=>2/3,'CD'=>1/3,' dc '=>1/3,
    'AB,BC'=>0,'BC,CD'=>0,'AB,CD,EF'=>0,'AB,CD,BC'=>0,'BA,AB'=>0,'AB,cd,DC'=>0,
    'AB,AC'=>0,'AB,ZD'=>0,'AC'=>0,'AA'=>0,'ABCD'=>0,'A'=>0,'CD,'=>0,',CD'=>0,'AB,,CD'=>0,
    'AB, ,CD'=>0,'AB;CD'=>0,'1,3'=>0,'AB or CD'=>0,'A B,CD'=>0,"A\tB,CD"=>0,
    "A\u{200B}B,CD"=>0,"A\u{00A0}B,CD"=>0,'ＡＢ,CD'=>0,'AB,CD.'=>0,'AB，CD'=>0,
    str_pad('AB,CD',200)=>1,str_pad('AB,CD',201)=>0,'AB,CD'.str_repeat("\u{202F}",66)=>0,
    'wrong'=>0,'WRONG'=>0,'incorrect'=>0,"w\trong"=>0,"wrong\f"=>0,''=>0,' '=>0
]);
segmentScores(['targets'=>[[1,1],[3,1]],'scoring'=>'all']+$item,[
    'cd,AB'=>1,'BA,DC'=>1,'AB'=>0,'CD'=>0,'AB,CD,DE'=>0,'AB,AB'=>0,''=>0
]);
segmentScores($one,[
    'CD'=>1,'dc'=>1,' CD '=>1,'AB,CD'=>0,'CD,CD'=>0,'C D'=>0,'BC'=>0,'1'=>0,''=>0
]);
segmentScores(['targets'=>[[1,100],[2,1],[5,75]],'points'=>7]+$item,[
    'AB'=>100/176,'bc'=>1/176,'fe,BA'=>175/176,'BC,EF,AB'=>1,'EF,CD'=>0,'AB,BC,CD,EF'=>0
]);
$decimal=['labels'=>'ZQK','graph'=>[
    'mode'=>'segments','pick'=>'many',
    'x'=>['label'=>'Time (ms)','min'=>-0.015,'max'=>0.005,'step'=>0.005,'divisions'=>5],
    'y'=>['label'=>'Speed (m/s)','min'=>-3,'max'=>3,'step'=>1,'divisions'=>4],
    'vertices'=>[[-0.015,-2.75],[-0.002,0.25],[0.005,0.25]]],
    'targets'=>[[1,2],[2,5]]] + $item;
segmentPublic($decimal);
segmentScores($decimal,['ZQ,QK'=>1,'KQ,QZ'=>1,'kq'=>5/7,'qz'=>2/7,'ZK'=>0,'ZQ,ZK'=>0]);
$letters='MNBVCXZLKJHG';
$long=['labels'=>$letters,'graph'=>['vertices'=>array_map(static fn($i)=>[$i/2,10-$i%4],range(0,11))]+$graph,
    'targets'=>array_map(static fn($i)=>[$i,1],range(1,11))]+$item;
segmentScores($long,['MN,NB,BV,VC,CX,XZ,ZL,LK,KJ,JH,HG'=>1,'gh,nm'=>2/11,'HG'=>1/11,'HZ'=>0]);
segmentPublic($long);

// Serialize the native state after each edit. Regrade from that state,
// including transitions from a formerly correct answer to a blank or a
// malformed response. Previous credit may never satisfy the next check.
function segmentResume(array $item): void {
    global $DBH;
    $row=segmentRow($item);
    $state=engineState(7);
    $prior=$_POST;
    try {
        foreach ([['AB,CD',1],['BC',0],['ba',2/3],['cd,ba',1],['AB,BC',0],['AB,CD',1],
            ["A\tB,CD",0],["CD,\u{202F}AB",1],['',0],['CD',1/3],['B A,DC',0]] as [$text,$expected]) {
            $_POST=['qn0'=>$text];
            $engine=new AssessStandalone($DBH);
            $engine->setQuestionData(1,$row);
            $engine->setState($state);
            $score=$engine->scoreQuestion(0);
            segmentCheck(empty($score['errors']) && is_numeric($score['scores'][0]) &&
                abs($score['scores'][0]-$expected)<1e-8,'Stale grade after an edit');
            $state=json_decode(json_encode($engine->getState(),JSON_THROW_ON_ERROR),true,32,JSON_THROW_ON_ERROR);
            segmentCheck(($state['stuanswers'][1]??null)===$text,'Saved response changed');
            $_POST=[];
            $reader=new AssessStandalone($DBH);
            $reader->setQuestionData(1,$row);
            $reader->setState($state);
            $view=$reader->displayQuestion(0,['includeans'=>false,'showans'=>false]);
            segmentCheck(!isset($view['jsparams']['ans']) &&
                preg_match('/<input [^>]*value="([^"]*)"/',$view['html'],$m) &&
                html_entity_decode($m[1],ENT_QUOTES,'UTF-8')===$text,'Reopened response changed');
            segmentCheck(engineScore($row,7,$state['stuanswers'][1])===$score['scores'][0],
                'A repeated saved response earned a different score');
        }
    } finally { $_POST=$prior; }
}
segmentResume($item);
$draft=stemStudioNormalizeDraft(json_decode(json_encode(['questions'=>[$item]],JSON_THROW_ON_ERROR),true));
segmentCheck($draft['questions'][0]===$item,'A draft round trip changed the assignment');
segmentScores($draft['questions'][0],['AB,CD'=>1,'BC,DE,EF'=>0]);
segmentScores($other,['AB,CD'=>0,'BC,DE,EF'=>1]);
segmentReject(['worksheetImport'=>true,'approved'=>false]+$item);
segmentScores(['worksheetImport'=>true,'approved'=>true,'sourceLabel'=>'Synthetic graph','sourcePage'=>2]+$item,
    ['ab,cd'=>1,'AB'=>2/3,'EF'=>0]);

// Punctuation in axis labels is data. The graph setup must survive the
// native AsciiMath filter and must not interpolate a teacher variable.
$punctuated=$item;
$punctuated['graph']['x']['label']='Time $thisq & '.chr(96).'s'.chr(96);
$punctuated['graph']['y']['label']='  Speed   "m/s" ';
$view=segmentPublic($punctuated);
segmentCheck(!str_contains($view['html'],'Time 1') && str_contains($view['html'],'Speed'),
    'An axis became executable question text');
foreach (['min','max','diagram','pin','variants','figure','solution','number','answer','parts','locks','vertices'] as $key)
    segmentReject([$key=>null]+$item);
foreach (['type','mode','pick','x','y','vertices','locks','connect','target','targets','scoring','weights'] as $key)
    segmentReject(['graph'=>[$key=>null]+$graph]+$item);
foreach (['mode','pick','x','y','vertices'] as $key) {
    $bad=$item;
    unset($bad['graph'][$key]);
    segmentReject($bad);
}
foreach (['','AB','ABC','ABCDEE','abcDEF','ABCD1F','ABCDEF ','ABCDEF'."\n",'ÅBCDEF','ABCDEFGHIJKLM',false,null,[]] as $labels)
    segmentReject(['labels'=>$labels]+$item);
foreach (['all','single','multi',0,true,[],false] as $pick)
    segmentReject(['graph'=>['pick'=>$pick]+$graph]+$item);
foreach (['point','axis','segments','',null,true,[]] as $score) segmentReject(['scoring'=>$score]+$item);
segmentReject(['graph'=>['pick'=>'one']+$graph]+$item);
segmentReject(['scoring'=>'all']+$item);
foreach ([[],null,true,[1,1],[[1]],[[1,1,1]],[[0,1]],[[-1,1]],[[6,1]],[[2.0,1]],[['1',1]],
    [[1,0]],[[1,101]],[[1,1.5]],[[1,false]],[[1,'1']],[[1,1],[1,1]],[[2,1],[1,1]],
    [2=>[1,1]],[['n'=>1,'weight'=>1]]] as $targets) {
    segmentReject(['targets'=>$targets]+$item);
}
foreach ([[],null,0,array_slice($vertices,1),[1=>[0,0]]+$vertices] as $points)
    segmentReject(['graph'=>['vertices'=>$points]+$graph]+$item);
foreach ([[0,1],[4,2],[-1,2],[2.1,2],[2,2.01],[2,21],[2,-1],[2,null],[2,'3'],[INF,0],[2,NAN],
    [true,1],[1.0001,1],[1],[2,2,2],[],false,null,['x'=>2,'y'=>2]] as $pair) {
    $bad=$item;
    $bad['graph']['vertices'][1]=$pair;
    segmentReject($bad);
}
foreach (['x','y'] as $name) {
    foreach ([['other'=>1],['label'=>''],['label'=>"\u{202E}"],['label'=>str_repeat('n',27)],['label'=>'<script>'],
        ['label'=>str_repeat('🌿',14)],['step'=>0],['step'=>-1],['step'=>0.0001],['step'=>'1'],['min'=>false],
        ['max'=>100000],['max'=>-2],['divisions'=>0],['divisions'=>1.5],['divisions'=>3],['divisions'=>11]] as $change) {
        $bad=$item;
        $bad['graph'][$name]=$change+$graph[$name];
        segmentReject($bad);
    }
}

$packet=strtr(base64_encode(json_encode($graph,JSON_THROW_ON_ERROR)),'+/','-_');
foreach ([null,true,[],['AB'],1,"AB\0,CD","\x80AB,CD",str_pad($full,201)] as $bad)
    segmentCheck(figuresegmentscredit($bad,'ABCDEF',$packet,$item['targets'],'segment')===0,'Invalid raw input accepted');
foreach (['',null,[],str_repeat('A',2049),base64_encode('{"mode":"segments"}')] as $bad) {
    segmentCheck(figuresegmentssetup(1,'ABCDEF',$bad)==='','Rendered a malformed graph');
    segmentCheck(figuresegmentscredit($full,'ABCDEF',$bad,$item['targets'],'segment')===0,'Malformed model got credit');
}
segmentCheck(figuresegmentscredit($full,'ABCDEF',$packet,[[1,1],[3,101]],'segment')===0,'Bad weight got credit');
segmentCheck(figuresegmentscredit($full,'ABCDEF',$packet,$item['targets'],'point')===0,'Invalid policy got credit');
segmentCheck(figuresegmentsparse(" \u{200B}\t",'ABCDEF','many')===[] &&
    figuresegmentsparse('dc,ba','ABCDEF','many')===[1,3] &&
    figuresegmentsparse('dc,cd','ABCDEF','many')===null,'Raw parser mismatch');
segmentCheck(!preg_match('/Caught error|Warning|Notice|Deprecated/',$engineNoise),substr($engineNoise,0,300));
echo "$checks native segment preview, privacy, state, partial grading and teacher-trial checks passed\n";
