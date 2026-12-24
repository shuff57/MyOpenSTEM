<?php
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figureline');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioworksheet.php';
require_once __DIR__.'/../includes/worksheetpractice.php';

function lineOptions($labelStride,$subdivisions,$openFrame): string {
    $args=[];
    if ($labelStride!==null || $subdivisions===2 || $openFrame===1) $args[]=$labelStride??'null';
    if ($subdivisions===2 || $openFrame===1) $args[]=$subdivisions;
    if ($openFrame===1) $args[]=$openFrame;
    return $args?','.implode(',',$args):'';
}
function lineRow($m=2,$d=1,$b=2,$required=1,$x=15,$y=10,$labelStride=null,$subdivisions=1,$openFrame=0): array {
    $options=lineOptions($labelStride,$subdivisions,$openFrame);
    $grading=[$x,$y,$m,$d,$b,$required];
    if ($subdivisions===2) $grading[]=$subdivisions;
    $control=implode("\n",['loadlibrary("figurepoints")','loadlibrary("figureline")','$answerformat = "figurepoints"',
        '$response = $stuanswers[$thisq]','$sim = figurelinesetup($thisq,'.$x.','.$y.$options.')',
        '$credit = figurelinecredit($response,'.implode(',',$grading).')',
        '$answer = figurepointsscore($response,$credit)','$showanswer = "private answer"']);
    return ['id'=>1,'qtype'=>'string','control'=>$control,'qtext'=>'$sim <p>Coordinates $answerbox</p>','answer'=>'','qcontrol'=>'',
        'solution'=>'','solutionopts'=>0,'extref'=>'','hasimg'=>0,'ownerid'=>1,'license'=>1,'userights'=>0,
        'deleted'=>0,'a11yalt'=>0,'a11yalttype'=>0,'avgtime'=>0,'broken'=>0,'lastmoddate'=>0];
}
$checks=0;
function lineCheck(bool $ok,string $name): void {
    global $checks;
    if (!$ok) throw new RuntimeException($name);
    ++$checks;
}
function lineDisplay(array $row,?string $saved=null,?int $labelStride=null,int $subdivisions=1,int $openFrame=0): array {
    $options=lineOptions($labelStride,$subdivisions,$openFrame);
    $disp=engineShow($row,17,$saved);
    $html=engineFiltered($disp);
    $js=engineScripts($disp);
    lineCheck(empty($disp['errors']) && !isset($disp['jsparams']['ans']) && count($js)===1 &&
        !str_contains($html,'private answer') && substr_count($html,'id="qn0"')===1,'Native String input');
    lineCheck(preg_match('/id="(figureline_[a-f0-9]+)"/',$html,$id)===1 &&
        str_contains($js[0],'window.figurelineStart.apply(null,["'.$id[1].'",0,15,10'.$options.'])'),'Public setup');
    return ['html'=>$html,'js'=>$js,'payload'=>str_replace($id[1],'plot-id',json_encode($disp,JSON_THROW_ON_ERROR))];
}
$row=lineRow();
if (($argv[1]??null)==='--item') {
    $stride=isset($argv[3]) && $argv[3]!=='null'?(int)$argv[3]:null;
    $subdivisions=(int)($argv[4]??1);
    $openFrame=(int)($argv[5]??0);
    $row=$subdivisions===2?lineRow(11,4,-2,labelStride:$stride,subdivisions:2,openFrame:$openFrame):
        lineRow(labelStride:$stride,openFrame:$openFrame);
    $result=lineDisplay($row,$argv[2]??null,$stride,$subdivisions,$openFrame);
    unset($result['payload']);
    echo json_encode($result,JSON_THROW_ON_ERROR);
    exit;
}
foreach ([null,'0,2;-','0,2;1,4','bad'] as $saved)
    lineCheck(lineDisplay($row,$saved)['payload']===lineDisplay(lineRow(-3,2,-1,0),$saved)['payload'],'Grading leak');
foreach (['0,2;1,4'=>1,'1,4;0,2'=>1,'−6,−10; +0, 2'=>1,"0,2;\t4,\u{00a0}10"=>1,
    '0,2;0,2'=>0,'-;0,2'=>0,'1,4;2,6'=>0,'0,2;1,5'=>0,'0,2;5,12'=>0,'0,2;0,4'=>0,'0,2;1,4;'=>0,
    '0,2;1.5,5'=>0,'0,2;2,6.0'=>0,"0,2;4,1\t0"=>0,'0,2;1,4 or 0'=>0,'wrong'=>0,"w\trong"=>0,
    'WRONG'=>0,'incorrect'=>0,''=>0] as $response=>$credit) {
    lineCheck(figurelinecredit($response,15,10,2,1,2,true)===$credit,'Macro '.$response);
    lineCheck(engineScore($row,17,$response)==$credit,'Native score '.$response);
}
foreach ([[0,1,5,0,'-15,5;15,5',1],[-3,2,-1,1,'2,-4;0,-1',1],[-3,2,-1,0,'-2,2;2,-4',1],
          [-3,2,-1,1,'-2,2;2,-4',0],[-3,2,-1,0,'-2,2;3,-5',0],[0,1,0,0,'-16,0;5,0',0]] as [$m,$d,$b,$r,$response,$credit])
    lineCheck(engineScore(lineRow($m,$d,$b,$r),17,$response)==$credit,'Exact rational slope '.$response);
$half=lineRow(11,4,-2,subdivisions:2);
foreach (['0,-2;2,3.5'=>1,'-2,-7.5;-.0,-2.00'=>1,'−0, −2; +2.0, 3.50'=>1,
    '0,-2;2,3.5000000000000001'=>0,'0,-2;2,3.49'=>0,'0,-2;2,3 .5'=>0,'0,-2;2,35e-1'=>0,
    '0,-2;2,3.5;'=>0,'0,-2;0,-2.0'=>0,'-2,-7.5;2,3.5'=>0,'0,-2;-6,-18.5'=>0,
    '0,-2;2,9223372036854775808.5'=>0,'0,-2;-'=>0] as $response=>$credit) {
    lineCheck(figurelinecredit($response,15,10,11,4,-2,true,2)===$credit,'Half-unit macro '.$response);
    lineCheck(engineScore($half,17,$response)==$credit,'Native half-unit score '.$response);
}
lineCheck(figurelinecredit('0,-2;2,3.5',15,10,11,4,-2,true)===0,'Whole-unit default');
lineCheck(engineScore(lineRow(11,4,-2),17,'0,-2;2,3.5')==0,'Native whole-unit default');
lineCheck(engineScore(lineRow(11,4,-2,y:5,subdivisions:2),17,'0,-2;2,3.5')==1,'Midpoint fits a short grid');
lineCheck(engineScore(lineRow(-11,4,-2,subdivisions:2),17,'0,-2;-2,3.5')==1,'Negative steep slope');
lineCheck(engineScore(lineRow(2,1,0,subdivisions:2),17,'0,0;-.5,-1')==1,'Negative half-unit x');
lineCheck(engineScore(lineRow(1,1,0,0,subdivisions:2),17,'-.5,-.5;.5,.5')==1,'Two half-unit coordinates');
lineCheck(figurelinecredit('0,0;2,2',15,10,PHP_INT_MAX,PHP_INT_MAX,0,true,2)===0,'Scaled product overflow');
lineCheck(figurelinecredit('0,0;2,2',15,10,1,1,PHP_INT_MAX,true,2)===0,'Scaled intercept overflow');
lineCheck(figurelinecredit('0,0;2,2',15,10,1,1,intdiv(PHP_INT_MIN,2),true,2)===0,'Scaled offset overflow');
foreach ([null,0,1,2,5,10] as $stride) {
    lineDisplay(lineRow(11,4,-2,labelStride:$stride,subdivisions:2),'0,-2;2,3.5',$stride,2);
    lineDisplay(lineRow(labelStride:$stride,openFrame:1),'0,2;1,4',$stride,1,1);
    lineDisplay(lineRow(11,4,-2,labelStride:$stride,subdivisions:2,openFrame:1),'0,-2;2,3.5',$stride,2,1);
}
foreach ([1,16,null,2.5,'5',false] as $limit)
    lineCheck(figurelinesetup(1,$limit,10)==='' && !figurelinecredit('0,2;1,4',10,$limit,2,1,2,0),'Invalid bounds');
foreach ([0,1,2,5,10] as $stride) {
    $numbered=lineRow(labelStride:$stride);
    lineDisplay($numbered,'0,2;1,4',$stride);
    lineCheck(engineScore($numbered,17,'0,2;1,4')==1,'Unnumbered coordinates remain gradable');
    $grid=stemStudioBlankGridSpec(['allBlankUnitGrids'=>true,'numbered'=>$stride!==0,
        'numberEvery'=>$stride?:1,'xHalf'=>15,'yHalf'=>10]);
    $question=stemStudioLinePractice(['type'=>'essay','worksheetImport'=>true,'linePractice'=>true,
        'prompt'=>'Graph y = 2x + 2','diagram'=>['source'=>$grid['id'],'params'=>$grid['params']]]);
    lineDisplay(['control'=>$question['control'],'qtext'=>$question['text']]+$row,null,$stride);
}
foreach ([-1,3,2.0,'5',false] as $stride)
    lineCheck(figurelinesetup(1,15,10,$stride)==='','Invalid label stride');
foreach ([-1,0,3,2.0,'2',true,null] as $subdivisions)
    lineCheck(figurelinesetup(1,15,10,null,$subdivisions)==='' &&
        figurelinecredit('0,2;1,4',15,10,2,1,2,true,$subdivisions)===0,'Invalid subdivision');
foreach ([-1,2,1.0,'1',true,null] as $openFrame)
    lineCheck(figurelinesetup(1,15,10,null,1,$openFrame)==='','Invalid open frame');
foreach ([[1,0,0,0],[-1,-1,0,0],[1,1,0,''],[1.0,1,0,0],[PHP_INT_MAX,PHP_INT_MAX,0,0]] as $args)
    lineCheck(!figurelinecredit('2,2;3,3',15,10,...$args),'Malformed or overflowing key');
$paper=$GLOBALS['stemStudioPaperGraph']=new StemStudioPaperGraph([]);
$html=figurelinesetup(1,15,2);
unset($GLOBALS['stemStudioPaperGraph']);
lineCheck(count($paper->figures)===1 && str_contains($html,'#stem-worksheet-figure-') &&
    str_contains($html,'-15 to 15') && !str_contains($html,'<script'),'Paper grid');
$paper=$GLOBALS['stemStudioPaperGraph']=new StemStudioPaperGraph([]);
foreach ([0,1,2,5,10] as $stride) {
    $printed=figurelinesetup(1,15,10,$stride);
    lineCheck(str_contains($printed,'#stem-worksheet-figure-') &&
        str_contains($printed,'Each square is one unit') && !str_contains($printed,'<script'),'Paper label stride '.$stride);
}
$printed=figurelinesetup(1,15,10,1,2);
lineCheck(str_contains($printed,'whole- or half-unit coordinates'),'Paper midpoint instruction');
unset($GLOBALS['stemStudioPaperGraph']);
lineCheck(count($paper->figures)===5,'Paper produces a distinct grid for each numbering style');
lineCheck(!trim($engineNoise),$engineNoise);
echo "$checks native line checks passed\n";
