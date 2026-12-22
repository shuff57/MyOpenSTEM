<?php
// Local native graph compiler, learner payload, grade and teacher trial.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';

$checks=0;
function graphCheck(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}

function graphQuestion(array $item): array {
    $q=stemStudioCompileQuestion($item,true);
    return ['id'=>1,'qtype'=>$q['type'],'control'=>$q['control'],'qtext'=>$q['text'],'answer'=>'','qcontrol'=>'',
        'solution'=>'','solutionopts'=>0,'extref'=>'','hasimg'=>0,'ownerid'=>1,'license'=>1,'userights'=>0,
        'deleted'=>0,'a11yalt'=>0,'a11yalttype'=>0,'avgtime'=>0,'broken'=>0,'lastmoddate'=>0];
}

function graphPublic(array $item,?string $saved=null): array {
    $disp=engineShow(graphQuestion($item),7,$saved);
    $html=engineFiltered($disp);
    $js=engineScripts($disp);
    graphCheck(empty($disp['errors']) && !isset($disp['jsparams']['ans']) && count($js)===1 &&
        substr_count($html,'id="qn0"')===1 && !str_contains($html,'<script'),'Invalid learner payload');
    graphCheck(preg_match('/id="(figurepoints_[a-f0-9]+)"/',$html,$id)===1,'Missing plotting area');
    graphCheck(preg_match('/\nwindow\.figurepointsStart\.apply\(null,(\[.*\])\);\}\);$/D',$js[0],$m)===1,'Missing player call');
    $args=json_decode($m[1],true,8,JSON_THROW_ON_ERROR);
    $model=figurepointsgraphmodel($item['graph']);
    // The JSON player sees 0 and 0.0 as the same number. Compare the
    // serialized public fields so decimal notation survives an import.
    $expected=[$id[1],0,$item['labels'],null,null,$model['public']];
    graphCheck(json_encode($args,JSON_THROW_ON_ERROR)===json_encode($expected,JSON_THROW_ON_ERROR),
        'Private data or changed graph settings in player');
    graphCheck(str_contains($js[0],file_get_contents(__DIR__.'/../assessment/libs/figurepoints.js')),
        'Native filter changed the plotting script');
    return ['html'=>$html,'js'=>$js,'payload'=>str_replace($id[1],'plot-id',json_encode($disp,JSON_THROW_ON_ERROR))];
}

if (in_array('--item',$argv,true)) {
    $item=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
    $out=graphPublic($item['item']??$item,$item['saved']??null);
    unset($out['payload']);
    echo json_encode($out,JSON_THROW_ON_ERROR);
    exit;
}
function graphReject(array $item): void {
    try { graphQuestion($item); }
    catch (InvalidArgumentException $e) { graphCheck($e->getMessage()!=='','No rejection reason'); return; }
    throw new RuntimeException('Malformed graph accepted: '.json_encode($item,JSON_PARTIAL_OUTPUT_ON_ERROR));
}

$x=['label'=>'Time (s)','min'=>0,'max'=>10,'step'=>1,'divisions'=>2];
$y=['label'=>'Height (m)','min'=>0,'max'=>20,'step'=>2,'divisions'=>2];
$graph=['x'=>$x,'y'=>$y,'locks'=>[[0,null],[null,null],[10,20]]];
$item=['type'=>'figurepoints','graph'=>$graph,'labels'=>'ABC','targets'=>[[0,5,1],[2,10,2],[10,20,100]],
    'scoring'=>'axis','points'=>3,'prompt'=>'Draw the path.'];
$other=['targets'=>[[0,12,100],[8,4,77],[10,20,42]],'scoring'=>'all']+$item;
graphPublic(['graph'=>['x'=>['min'=>0.0,'step'=>1.0]+$x,'locks'=>[[0.0,null],[null,null],[10.0,20.0]]]+$graph]+$item);
foreach ([null,'0,5;2,10;-','-;6.5,10;10,20','0,5;9,3;-','invalid'] as $saved) {
    $public=graphPublic($item,$saved);
    graphCheck($public['payload']===graphPublic($other,$saved)['payload'],'A hidden key or grading choice changed the learner payload');
    graphCheck(str_contains($public['html'],'A (0, y), B (x, y), C (10, 20)') &&
        str_contains($public['html'],'Time (s)') && str_contains($public['html'],'steps of 0.5'),
        'Text-only attempt missing axis information or fixed coordinates');
}

function graphScoreCases(array $item,array $cases): void {
    global $DBH;
    foreach (['all','point','axis'] as $i=>$mode) {
        $item['scoring']=$mode;
        $row=graphQuestion($item);
        $preview=stemStudioCheckDraft($DBH,['questions'=>[$item]],true)[0];
        graphCheck(($preview['scoredParts']??null)===1,'Draft score check failed: '.($preview['error']??''));
        foreach ($cases as $answer=>$expected) {
            $want=is_array($expected)?$expected[$i]:$expected;
            foreach (engineSeeds(3) as $seed) {
                $score=engineScore($row,$seed,(string)$answer);
                graphCheck(abs($score-$want)<1e-8,$mode.' earned '.$score.' instead of '.$want.' for '.json_encode($answer));
            }
            $parts=stemStudioTrial($DBH,$item,['qn0'=>(string)$answer],true)['parts'];
            graphCheck(count($parts)===1 && abs($parts[0]['credit']-$want)<1e-8 &&
                $parts[0]['points']==$item['points'],'Teacher trial and native student score disagree');
        }
    }
}

graphScoreCases($item,[
    '0,5;2,10;10,20'=>1,'0,5;2,10;-'=>1,'+0.0,005.00; +2, 10.000 ; -'=>1,
    "0,5;\t2,10;-"=>1,"0,\u{00A0}5;\u{202F}2 ,\t10;\u{200B}-"=>1,
    "0,\t5;\u{2009}2,11;-"=>[0,1/3,2/3],"-;\u{FEFF}2,10;-"=>[0,2/3,2/3],
    "0,5;2,1\t0;-"=>0,"0,5;2,1\u{00A0}0;-"=>0,"0,5;2,10.\t0;-"=>0,
    "0,5;+\u{2009}2,10;-"=>0,"0,5;B\u{00A0}2,10;-"=>0,"0,5;2,10;\t-;-"=>0,
    '-;2,10;-'=>[0,2/3,2/3],'0,5;-;10,20'=>[0,1/3,1/3],'0,5;2,11;-'=>[0,1/3,2/3],
    '0,6;2.5,10;-'=>[0,0,1/3],'0,6;2.5,11;10,20'=>0,'0,6;-;-'=>0,'-;-;10,20'=>0,
    '0,5;2,10;10,19'=>0,'0.5,5;2,10;-'=>0,'0,5;2.1,10;-'=>0,'0,5;2,10.1;-'=>0,
    '0,5;2,21;-'=>0,'0,5;10.5,10;-'=>0,'0,5;-.5,10;-'=>0,'0,5;2,-1;-'=>0,
    '0,5;2,10.0000;-'=>0,'0,5;2,1e1;-'=>0,'0,5;02,010000;-'=>0,'0,5;2,;-'=>0,
    '0,5;2,10'=>0,'0,5;2,10;'=>0,'0,5;2,10;-;-'=>0,'0,5;2,10; - or 1'=>0,
    '0,5;(2,10);-'=>0,'0,5;2,10;0/0'=>0,'0,5;2,10;NaN'=>0,'0,5;2,10;0,INF'=>0,
    '0,5;2,10;10,20'.str_repeat(' ',513)=>0,'wrong'=>0,'WRONG'=>0,'incorrect'=>0,''=>0,
]);
// The same native scoring path also serves the labelled integer grid.
// Literal tabs are removed by the String comparison, but must never join
// two digits, or a sign and the following number, while parsing the pairs.
$ordinary=['type'=>'figurepoints','labels'=>'XZ','prompt'=>'Plot both points.','points'=>4,
    'min'=>-10,'max'=>10,'scoring'=>'axis','targets'=>[[-3,2,3],[4,-5,1]]];
graphScoreCases($ordinary,[
    "−3,2;\t4,-5"=>1,"-3,\u{00A0}2;\u{202F}4,\u{2009}−5"=>1,
    "-3,2;\u{200B}4,\t0"=>[0,.75,.875],"\t-3,2;\t-"=>[0,.75,.75],
    "-3,2;4,-\t5"=>0,"-3,2;4,\u{200B}-\u{200B}5"=>0,"-3,2;1\t0,-5"=>0,
    "-3,2;Z\u{00A0}4,-5"=>0,"-3,2;4,\u{2009}-5;-"=>0,"-3,2;4,-5".str_repeat("\u{00A0}",99)=>0,
    "w\trong"=>0,"wrong\f"=>0,
]);

// Use the actual saved answer, not the original test input, for a repeat
// submission. A generic math cleanup can otherwise turn a rejected split
// number into a different valid point on resume.
function plotResume(array $item,string $raw,float $expected,?string $saved=null): void {
    global $DBH;
    $row=graphQuestion($item);
    $result=quiet(function() use ($DBH,$row,$raw) {
        $before=$_POST;
        try {
            $_POST=['qn0'=>$raw];
            $engine=new AssessStandalone($DBH);
            $engine->setQuestionData(1,$row);
            $engine->setState(engineState(7));
            $score=$engine->scoreQuestion(0)['scores'][0];
            return [$score,$engine->getState()['stuanswers'][1]];
        } finally {
            $_POST=$before;
        }
    });
    [$score,$stored]=$result;
    graphCheck($stored===($saved??$raw),'Changed saved text for '.json_encode($raw));
    graphCheck(abs($score-$expected)<1e-8 && engineScore($row,7,$stored)==$score,
        'Changed credit after resume for '.json_encode($raw));
    $trial=stemStudioTrial($DBH,$item,['qn0'=>$stored],true)['parts'][0];
    graphCheck(abs($trial['credit']-$score)<1e-8,'Changed trial credit for '.json_encode($raw));
}
plotResume($ordinary,"−3,\u{00A0}2;\t4,\u{202F}−5",1);
plotResume($ordinary,"−3,\t2;\r\n4,0",.875);
plotResume($ordinary,"−\t3,2;4,-5",0);
plotResume($ordinary,"−3,2;1\t0,-5",0);
plotResume($item,"0,5;\t2,1\t0;-",0);
plotResume($item,"0,5;2,10.\t0;-",0);
plotResume($item,"0,\u{2009}5;2,\t11;-",2/3);
// Ordinary String answers retain their pre-existing math normalization.
plotResume(['type'=>'string','prompt'=>'Label ___','points'=>1,'blankanswer'=>'H_2O'],'H₂O',1,'H_2O');
plotResume(['type'=>'string','prompt'=>'Label ___','points'=>1,'blankanswer'=>'-3,2'],"−3,\t2",1,'-3,2');
$key=engineShow(graphQuestion($item),7,null,true)['jsparams']['ans'][0]??null;
graphCheck($key==='A (0, 5), B (2, 10), C (10, 20)','Wrong released key');

// Non-monotonic X, nonzero minima, fractional unit scales and an axis locked
// in the opposite direction. A fixed axis never earns a free half credit.
$decimal=['labels'=>'ZXW','graph'=>[
    'x'=>['label'=>'Time (ms)','min'=>-0.015,'max'=>0.005,'step'=>0.005,'divisions'=>5],
    'y'=>['label'=>'Temperature (°C)','min'=>-1.25,'max'=>1.25,'step'=>0.25,'divisions'=>2],
    'locks'=>[[null,-0.125],[-0.002,null],[null,null]]],
    'targets'=>[[0.001,-0.125,1],[-0.002,0.375,2],[-0.009,1.25,5]],'points'=>8]+$item;
graphPublic($decimal);
graphScoreCases($decimal,[
    '.001,−.125;-.002,+.375;−.009,1.25'=>1,
    '0.001,-0.125; -0.002, 0.375; -0.009,1.250'=>1,
    '0.001,-0.125;-.002,.375;-'=>[0,3/8,3/8],
    '-.001,-.125;-.002,.375;-.009,1.25'=>[0,7/8,7/8],
    '.001,-.125;-.002,.25;-.009,.75'=>[0,1/8,3.5/8],
    '.001,-.125;-.002,.375;-.008,1.25'=>[0,3/8,5.5/8],
    '.001,-.125;-.002,.375;-.009,1.249'=>0,
    '.001,-.125;-.002,.375;-.009,1.2501'=>0,
    '.001,-.125;-.003,.375;-.009,1.25'=>0,
    '.001,.125;-.002,.375;-.009,1.25'=>0,
    '.001,-.125;-.002,.375;-.009,1.375'=>0,
    '.001,-.125;-.002,.375;-.016,1.250'=>0,
]);
$key=engineShow(graphQuestion($decimal),7,null,true)['jsparams']['ans'][0]??null;
graphCheck($key==='Z (0.001, -0.125), X (-0.002, 0.375), W (-0.009, 1.25)','Decimal key changed in the interpreter');

// Maximal magnitudes, long labels, 12 letters, 40 spaces and an almost
// perfect answer. Native point scores use four places, including in trials.
$long=['labels'=>'ABCDEFGHIJKL','graph'=>[
    'x'=>['label'=>str_repeat('時',26),'min'=>99999.959,'max'=>99999.999,'step'=>0.002,'divisions'=>2],
    'y'=>['label'=>str_repeat('🌿',13),'min'=>-99999.999,'max'=>-99999.959,'step'=>0.004,'divisions'=>4],
    'locks'=>array_fill(0,12,[null,null])],
    'targets'=>array_map(static fn($i)=>[99999.999,-99999.999,$i===0?1:100],range(0,11))]+$item;
graphPublic($long);
$best=array_fill(0,12,'99999.999,-99999.999');
$near=$best;
$near[0]='99999.998,-99999.999';
graphScoreCases($long,[implode(';',$best)=>1,implode(';',$near)=>[0,1100/1101,2201/2202]]);

// Axis labels are data. The control interpreter, HTML fallback, script
// filter and startup call must preserve punctuation without evaluating it.
$quoted=$item;
$quoted['graph']['x']['label']=' Mass  (kg) & $answer  ';
$quoted['graph']['y']['label']='He said "A" '.chr(96).'x'.chr(96)." 'Y'";
$public=graphPublic($quoted);
graphCheck(!str_contains(graphQuestion($quoted)['control'],'Mass') &&
    !str_contains($public['js'][0],'Mass (kg) & $answer') &&
    !str_contains($public['html'],'"A"') && !str_contains($public['html'],chr(96)),
    'Axis labels bypassed text encoding');
graphCheck(engineScore(graphQuestion($quoted),7,'0,5;2,10;-')==1,'Axis text changed grading');

foreach (['labels','targets','scoring','graph','prompt'] as $field) {
    $bad=$item;
    unset($bad[$field]);
    graphReject($bad);
}
foreach ([null,[],['x'=>$x,'y'=>$y],['extra'=>'value']+$graph,['targets'=>$item['targets']]+$graph,
    ['x'=>$x+['answer'=>1]]+$graph,['y'=>false]+$graph,['x'=>[]]+$graph] as $bad)
    graphReject(['graph'=>$bad]+$item);
foreach (['min'=>0,'max'=>10,'variants'=>'x,2','diagram'=>['id'=>'circle'],'pin'=>true,
    'figure'=>'bad','prompt'=>' ','worksheetImport'=>true,'bestOf'=>1,'scoring'=>'free'] as $name=>$value)
    graphReject([$name=>$value]+$item);
graphReject(['min'=>null]+$item);
graphReject(['max'=>null]+$item);
foreach (['ABC ',null,true,'ABCX','AAB','AZ1','aBc',['ABC'],'AB',''] as $labels) graphReject(['labels'=>$labels]+$item);
foreach ([1,13] as $n) {
    $bad=$item;
    $bad['labels']=substr('ABCDEFGHIJKLM',0,$n);
    $bad['graph']['locks']=array_fill(0,$n,[null,null]);
    $bad['targets']=array_fill(0,$n,[2,4,1]);
    graphReject($bad);
}
foreach (['x','y'] as $axis) {
    foreach (['label','min','max','step','divisions'] as $field) {
        $bad=$item;
        unset($bad['graph'][$axis][$field]);
        graphReject($bad);
    }
    foreach (['','    ',"\n",str_repeat('x',27),str_repeat('🌿',14),null,[],4,"\x80",'Label <tag>',
        '</script>',"a\0b","line\nbreak","a\u{2028}b","a\u{202e}b"] as $label) {
        $bad=$item;
        $bad['graph'][$axis]['label']=$label;
        graphReject($bad);
    }
    foreach (['min','max','step','divisions'] as $field) {
        foreach ([null,true,'1',false,[],INF,-INF,NAN,100000,-100000,0.0001] as $v) {
            $bad=$item;
            $bad['graph'][$axis][$field]=$v;
            graphReject($bad);
        }
    }
}
foreach ([['step'=>0],['step'=>-1],['step'=>3],['min'=>10],['min'=>20],['divisions'=>0],
    ['divisions'=>11],['divisions'=>1.5],['divisions'=>3],['divisions'=>5],['step'=>0.25,'divisions'=>1]] as $change)
    graphReject(['graph'=>['x'=>$change+$x]+$graph]+$item);
graphReject(['graph'=>['y'=>['step'=>1]+$y]+$graph]+$item);
foreach ([null,[],[[null,null]],[[0,null],[null,null],[10,20],[]],[[0,5],[2,10],[10,20]]] as $locks)
    graphReject(['graph'=>['locks'=>$locks]+$graph]+$item);
foreach ([null,[0],[null,null,1],['x'=>0,'y'=>null],[true,null],['0',null],[1,null],
    [0,4],[0,21],[null,0.0001],[-1,null],[0,5.5]] as $lock) {
    $bad=$item;
    $bad['graph']['locks'][0]=$lock;
    graphReject($bad);
}
foreach ([null,[0,5],[0,5,1,2],['x'=>0,'y'=>5,'weight'=>1],['0',5,1],[false,5,1],[0,INF,1],
    [0,NAN,1],[0,5.01,1],[0,5.0001,1],[0,21,1],[1,5,1],[0,5,'1'],[0,5,1.2],[0,5,0],[0,5,101],[0,5,true]] as $target)
    graphReject(['targets'=>[$target,$item['targets'][1],$item['targets'][2]]]+$item);

$packet=strtr(base64_encode(json_encode($graph,JSON_THROW_ON_ERROR)),'+/','-_');
foreach (['0,5;2,10;-'."\0",'0,5;2,10;-'.str_repeat(' ',503),false,[],null] as $response)
    graphCheck(figurepointsgraphcredit($response,$packet,$item['targets'],'axis')===0,'Invalid raw response earned credit');
graphCheck(figurepointsgraphcredit(str_pad('0,5;2,10;-',512),$packet,$item['targets'],'axis')==1,'Rejected answer at byte limit');
foreach ([null,'?','',[],str_repeat('A',2049),base64_encode('{"x":1}')] as $invalid) {
    graphCheck(figurepointsgraphsetup(1,'ABC',$invalid)==='','Invalid public model rendered');
    graphCheck(figurepointsgraphcredit('0,5;2,10;-',$invalid,$item['targets'],'axis')===0,'Invalid public model earned credit');
}
foreach ([null,'ABC"','ABC;','XXX','AX','ABCD','</script>'] as $invalid)
    graphCheck(figurepointsgraphsetup(1,$invalid,$packet)==='','Invalid letter list rendered');
graphCheck(figurepointsgraphcredit('0,5;2,10;-',$packet,$item['targets'],'other')===0,'Unknown policy awarded credit');
graphCheck(figurepointsgraphcredit('0,5;2,10;-',$packet,[[0,5,1],[2,10,2],[10,20,0]],'axis')===0,'Invalid weight awarded credit');
graphCheck(!preg_match('/Caught error|Warning|Notice|Deprecated/',$engineNoise),substr($engineNoise,0,300));
echo "$checks native graph grading, teacher trial, bounds and learner privacy checks passed\n";
