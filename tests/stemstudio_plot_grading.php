<?php
// Native V2 publication, attempts, review and printable keys on synthetic plots.
if (PHP_SAPI!=='cli') exit(2);
function plotPacket(string $mode,string $rows,bool $typed=true): string {
    if ($rows==='') return '';
    $fields=array_fill(0,5,'');
    $tag=['dot'=>1,'line'=>5,'lineseg'=>5.3,'vector'=>5.4][$mode];
    $pixels=$inputs=[];
    foreach (explode(';',$rows) as $row) {
        $values=explode(',',$row);
        $tuple=$mode==='dot'?[]:[$tag];
        foreach ($values as $i=>$v) $tuple[]=(int)round(225+($i%2?-22:22)*(float)$v);
        $pixels[]='('.implode(',',$tuple).')';
        $inputs[]=json_encode([$tag,'('.implode('),(',array_map(static fn($p)=>implode(',',$p),array_chunk($values,2))).')']);
    }
    $fields[$mode==='dot'?1:3]=implode(',',$pixels);
    if ($typed) $fields[]=implode(',',$inputs);
    return implode(';;',$fields);
}
$plots=$responses=$expected=$names=[];
$case=static function(string $name,string $mode,string $key,string $response,float $credit,?array $policy,bool $typed=true)
    use (&$plots,&$responses,&$expected,&$names): void {
    $q=['type'=>'plot','plotMode'=>$mode,'coordinates'=>$key,'points'=>4,'prompt'=>'Construct the requested figure.'];
    if ($policy!==null) $q['plotGrading']=$policy;
    $plots[]=$q;
    $names[]="$mode $name";
    $responses[]=plotPacket($mode,$response,$typed);
    $expected[]=$credit;
};
$per=['scoring'=>'mark','tolerance'=>0];
$all=['scoring'=>'all','tolerance'=>0];
$weighted=['weights'=>[1,3]]+$per;
$near=['tolerance'=>.5]+$per;
foreach (['dot','line','lineseg','vector'] as $mode) {
    $dot=$mode==='dot';
    $key=$dot?'-5,-3':'-5,-3,-1,5';
    $other=$dot?'1,-4':'1,-4,4,5';
    $decimal=$dot?'-5.1,-3.1':'-5.1,-3.1,-1.1,4.9';
    $samePixel=$dot?'-5.01,-3.01':'-5.01,-3.01,-1.01,4.99';
    $case('legacy',$mode,$key,$decimal,1,null);
    $case('strict',$mode,$key,$decimal,0,$per);
    $case('subpixel',$mode,$key,$samePixel,0,$all);
    $case('near',$mode,$key,$decimal,1,['tolerance'=>.15]+$all);
    $case('pointer',$mode,$key,$key,1,$all,false);
    $case('duplicate',$mode,$key,"$key;$key",.5,$per);
    $case('all plus extra',$mode,$key,"$key;$other",0,$all);
    $case('incomplete',$mode,"$key;$other",$key,0,$all);
    $case('blank',$mode,"$key;$other",'',0,$per);
    $case('equal',$mode,"$key;$other",$other,.5,$per);
    $case('weighted',$mode,"$key;$other",$other,.75,$weighted);
    $case('swapped order',$mode,"$key;$other","$other;$key",1,$weighted);
    $case('extra',$mode,"$key;$other","$other;$other;$other",.5,$weighted);
    if (!$dot) {
        $case('reversed',$mode,$key,'-1,5,-5,-3',$mode==='vector'?0:1,$all);
        $case('alternative',$mode,$key,'-4,-1,-3,1',$mode==='line'?1:0,$all);
        $case('vertical',$mode,'-3,2,-3,-6','-3,4,-3,8',$mode==='line'?1:0,$all);
        $case('tilted short',$mode,$key,'-4,-1,-3.9,-0.9',0,$near);
        $case('zero length',$mode,$key,'-5,-3,-5,-3',0,$near);
        $case('translated',$mode,$key,'-4,-1,0,7',$mode==='line'?1:0,$all);
    }
}
$case('inclusive distance','dot','−5,−3','-4.7,-3.4',1,$near);
$case('outside radius','dot','-5,-3','-4.69,-3.4',0,$near);
$case('reverse one end outside','lineseg','1,1,4,5','4.3,5.4,1.31,1.4',0,$near);
$case('tip on boundary','vector','1,1,4,5','1,1,4.3,5.4',1,$near);
$case('parallel on boundary','line','1,-1,1,4','1.5,-2,1.5,5',1,$near);
$case('parallel outside','line','1,-1,1,4','1.51,-2,1.51,5',0,$near);
$case('across grid','line','-2,1,2,1','-1,1.1,1,.9',0,$near);
$case('short exact diagonal','line','0,-9,1,-8','-0.96,-9.96,-0.95,-9.95',1,$all);
$case('short moved diagonal','line','0,-9,1,-8','-0.96,-9.96,-0.95,-9.950001',0,$all);
$case('tiny translation','line','0,-9,1,-8','0,-8.999999999,1,-7.999999999',0,$all);
$case('equal reversed vertical segment','lineseg','-3,2,-3,-6','-3,-6,-3,2',1,$all);
$case('no double credit','dot','0,0;1,0','.5,0;.5,0',.75,['weights'=>[1,3]]+$near);
$case('assign heavier first','dot','0,0;1,0','.5,0',.75,['weights'=>[1,3]]+$near);
$case('reassign match','dot','0,0;1,0','.5,0;1,0',1,['weights'=>[1,3]]+$near);
$case('reassign strict','dot','0,0;1,0','.5,0;0,0',1,['tolerance'=>.5]+$all);
$case('no repeated shared line','line','0,0,0,1;1,0,1,1','.5,0,.5,1;.5,-1,.5,2',0,['tolerance'=>.5]+$all);
$marks=implode(';',array_map(fn($x)=>$x.',4',range(-5,5)));
$tiny=count($plots);
$case('small weight','dot',"$marks;6,4",$marks,1100/1101,
    ['weights'=>[...array_fill(0,11,100),1]]+$per);

define('GRADEBOOK_FIXTURE_ITEMS',$plots);
require __DIR__.'/stemstudio_gradebook.php';
$DBH->exec('UPDATE imas_questions SET attempts=2');
$controls=$DBH->query('SELECT control FROM imas_questionset ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
foreach ($plots as $i=>$plot) {
    $q=stemStudioCompileQuestion($plot,true);
    gradebookCheck($q['control']===$controls[$i],'Publishing changed the grading control.');
    $source=['qtype'=>'draw','control'=>str_replace("\n","\r\n",$q['control'])];
    gradebookCheck(AssessUtils::studioPlotMode($source)===$plot['plotMode'],'Lost native tool on reload.');
    if (!isset($plot['plotGrading'])) {
        gradebookCheck(substr_count($q['control'],"\n")===3 && !AssessUtils::isGradedFigure($source) &&
            !str_contains($q['text'],'earns credit'),'Legacy control changed.');
        continue;
    }
    $rule=AssessUtils::studioPlotRules($source);
    gradebookCheck($rule && $rule->control()===$q['control'] && AssessUtils::isGradedFigure($source),
        'An authored plot did not round-trip.');
    gradebookCheck(stemStudioCheckScoring($DBH,$plot,$q)===1,'Skipped the native key and blank check.');
}
$control=$controls[$tiny];
foreach ([$control."\n".'$answers = ["0,0"]',str_replace('twopoint,dot','twopoint,line',$control),
    str_replace('mark:0:','mark:51:',$control),str_replace('"6,4"','"6,5"',$control)] as $bad) {
    gradebookCheck(StudioPlotGrading::fromControl($bad)===null,'Mismatched generated policy accepted.');
}
// The second item is an exact dot. A dropped policy marker would otherwise
// turn this near miss into full credit under native drawing defaults.
$strict=stemStudioCompileQuestion($plots[1],true);
foreach ([
    str_replace('$scoremethod = "studioplot1"'. "\n",'',$strict['control']),
    str_replace('studioplot1','studioplot2',$strict['control']),
    preg_replace('/\n\$plotgrading = .*/','',$strict['control']),
    str_replace('mark:0:', 'mark:51:', $strict['control']),
] as $broken) {
    $score=stemStudioIsolatedCheck(static function() use ($DBH,$strict,$broken,$responses) {
        $_POST=['qn0'=>$responses[1]];
        return stemStudioStandalone($DBH,['control'=>$broken]+$strict,7,true)->scoreQuestion(0);
    });
    gradebookCheck(!empty($score['errors']) && (float)$score['raw'][0]===0.0,
        'Damaged grading controls silently awarded default credit.');
}
$badCases=[null,false,[],['scoring'=>'other']+$per,['tolerance'=>-.01]+$per,['tolerance'=>.51]+$per,
    ['tolerance'=>.001]+$per,['tolerance'=>'0']+$per,['tolerance'=>false]+$per,['key'=>[]]+$per,
    ['weights'=>[1,3]]+$all,['weights'=>[2]]+$per,['weights'=>[1,1.1]]+$per,['weights'=>[true,1]]+$per,
    ['weights'=>[1,0]]+$per,['weights'=>[1,101]]+$per,['weights'=>['a'=>1,'b'=>2]]+$per];
function rejectPlot(array $item): void {
    try { stemStudioCompileQuestion($item,true); }
    catch (InvalidArgumentException $error) {
        gradebookCheck($error->getMessage()!=='','Missing author correction.');
        return;
    }
    throw new RuntimeException('Unexpected grading policy accepted.');
}
foreach ($badCases as $policy) rejectPlot(['plotGrading'=>$policy,'coordinates'=>'1,1;2,2']+$plots[0]);
rejectPlot(['plotGrading'=>['weights'=>[1]]+$per]+$plots[0]);
rejectPlot(['type'=>'number','number'=>'3','plotGrading'=>$per]+$plots[0]);
foreach (['dot'=>'1,2;01,2','line'=>'1,1,2,2;3,3,0,0','lineseg'=>'1,1,2,2;2,2,1,1',
    'vector'=>'-1,0,2,3;-1,0,2,3'] as $mode=>$duplicate)
    rejectPlot(['plotMode'=>$mode,'coordinates'=>$duplicate,'plotGrading'=>$per]+$plots[0]);

$start=gradebookRequest('startassess',200,200);
$public=json_encode($start);
gradebookCheck(!preg_match('/studioplot1|plotgrading|weight 100|mark:0:|\\$answers|-5,-3|"matched"/i',$public),
    'Grading metadata or answers reached the learner.');
foreach ($start['questions'] as $i=>$question) {
    $policy=$plots[$i]['plotGrading']??null;
    gradebookCheck(($question['exact_completion']??false)===(bool)$policy &&
        ($question['jsparams'][$i]['studioPlot']??'')===$plots[$i]['plotMode'],'Lost player or precision.');
    if ($policy) gradebookCheck(str_contains($question['html'],$policy['scoring']==='mark'?'earns credit':'include no extras'),
        'Student did not get the scoring rule.');
}
$reply=gradebookSubmit(200,$responses);
gradebookCheck(empty($reply['error']) && count($reply['questions'])===count($plots),'Failed native plot attempt.');
$saved=json_decode(gzuncompress($DBH->query('SELECT scoreddata FROM imas_assessment_records')->fetchColumn()),true);
foreach ($saved['assess_versions'][0]['questions'] as $i=>$q) {
    $version=$q['question_versions'][0];
    $try=$version['tries'][0][0];
    gradebookCheck((float)$try['raw']===$expected[$i],$names[$i].' got '.$try['raw'].' expected '.$expected[$i]);
    if ($responses[$i]!=='') gradebookCheck($try['stuans']===$responses[$i],'Changed the submitted drawing for '.$names[$i]);
    gradebookCheck(!isset($reply['questions'][$i]['rawscore']) && !str_contains(json_encode($reply['questions'][$i]),'"matched"'),
        'Hidden review returned a teacher match or grade.');
}
$hidden=gradebookRequest('gbloadquestionver',200,200,[],$tiny);
$teacher=gradebookRequest('gbloadquestionver',80,200,[],$tiny);
gradebookCheck(!isset($hidden['score']) && !isset($hidden['rawscore']) && $teacher['status']==='partial' &&
    $teacher['rawscore']===.9991 && $teacher['other_tries'][0][0][0]==='draw' && array_column($teacher['other_tries'][0],1)===[$responses[$tiny]],'Weighted credit was lost on reload.');
$correction=plotPacket('dot',"$marks;6,4");
$retry=gradebookSubmit(200,[$tiny=>$correction],[$tiny=>1]);
gradebookCheck(!isset($retry['error']) && $retry['questions'][$tiny]['try']===2,'A tiny miss blocked a retry.');
gradebookRequest('gbsave',80,200,['scores'=>'{}','feedback'=>'{}','releasescore'=>1]);
$released=gradebookRequest('gbloadquestionver',200,200,[],$tiny);
gradebookCheck($released['rawscore']===1 && array_column($released['other_tries'][0],1)===[$responses[$tiny],$correction] &&
    !preg_match('/plotgrading|studioplot1|weight 100|"matched"/i',json_encode($released)),
    'Released response lost attempts or exposed private metadata.');

// The printable grid gets only the public rule. The private copy retains
// each teacher mark and its assigned weight through save and reopen.
copy("$root/includes/stemstudioworksheet.php","$dir/includes/stemstudioworksheet.php");
foreach (['stemstudiopapergraph','stemstudiopaperspecimen','stemstudiopaperlabels'] as $file)
    symlink("$root/includes/$file.php","$dir/includes/$file.php");
symlink("$root/filter","$dir/filter");
require_once "$dir/includes/stemstudioworksheet.php";
if (!in_array('partpoints',array_column($DBH->query('PRAGMA table_info(imas_questions)')->fetchAll(),'name'),true))
    $DBH->exec('ALTER TABLE imas_questions ADD COLUMN partpoints TEXT');
require_once "$root/filter/graph/asciisvgimg.php";
$AS=new AStoIMG;
$filterdir=$dir.'/paper-cache';
mkdir($filterdir.'/graph/imgs',0700,true);
$sheet=stemStudioWorksheetSeed($DBH,$cid,$aid,0);
$reopen=stemStudioValidateWorksheet(json_decode(json_encode($sheet,JSON_THROW_ON_ERROR),true));
$grid=getgraphfilename($sheet['questions'][0]['html']);
gradebookCheck($grid!=='' && (is_file($filterdir.'/graph/imgs/'.$grid) || is_file($root.'/filter/graph/imgs/'.$grid)),
    'Missing printed grid.');
foreach ($sheet['questions'] as $i=>$page) {
    gradebookCheck(getgraphfilename($page['html'])===$grid &&
        !preg_match('/studioplot1|plotgrading|weight [0-9]|\\$answers|-5,-3/i',$page['html']),'Teacher data reached print.');
    gradebookCheck($page['key']===$reopen['questions'][$i]['key'],'Lost worksheet key on reopen.');
    if (isset($plots[$i]['plotGrading']['weights'])) gradebookCheck(
        substr_count($page['key'],'weight ')===count($plots[$i]['plotGrading']['weights']),'Lost private teacher weights.');
}
echo "$checks native plot policy, grading, privacy, retry and print checks passed\n";
