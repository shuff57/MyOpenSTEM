<?php
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function scatterCheck(bool $ok,string $name): void {
    global $checks;
    if (!$ok) throw new RuntimeException($name);
    ++$checks;
}

function scatterExample(bool $fit): array {
    $first='Construct a scatter plot.';
    $second='Find the slope-intercept form of the equation of the line that best fits the data.';
    $prompt=$first.($fit?' '.$second:'')."\nX | Y\n1 | 1\n2 | 3\n\nX | Y\n2 | 3\n4 | 4";
    $layout=['owner'=>$fit?1:0,'figureBox'=>[50,40,220,380],'fields'=>[['kind'=>'drawing','box'=>[]]]];
    $q=['type'=>$fit?'multipart':'essay','title'=>'A sample','points'=>2,'worksheetImport'=>true,'prompt'=>$prompt,
        'sourcePage'=>1,'sourceCheck'=>['version'=>1,'pageHash'=>hash('sha256','a test page')],
        'diagram'=>['id'=>'studio-'.hash('sha256','an empty graph'),'alt'=>'Blank grid']];
    if ($fit) {
        $layout['fields'][]=['kind'=>'value','box'=>[]];
        $q['parts']=array_map(static fn($text)=>['type'=>'essay','points'=>1,'prompt'=>$text],[$first,$second]);
    }
    $q['responseLayout']=$layout;
    return [$q,['label'=>'3)','kind'=>'schematic','settings'=>''],
        ['matches'=>true,'supported'=>true,'clean'=>true,'responseCount'=>$fit?2:1,'evidence'=>'Blank graph and four observations',
            'scatterSource'=>['plain'=>true,'fit'=>$fit,'label'=>'3','pairs'=>'1,1;2,3;2,3;4,4']]];
}

foreach ([false,true] as $fit) {
    [$fresh,$row,$audit]=scatterExample($fit);
    foreach ([['label','2'],['pairs','1,1;2,3;4,4'],['pairs','1,1;2,3;3,3;4,4'],['pairs','1,1;2,3;4,4;2,3'],
        ['plain',false],['pairs','1,1;2,3;2,3;4,4;'],['fit',!$fit]] as [$key,$value]) {
        $invalid=$fresh;
        $bad=$audit;
        $bad['scatterSource'][$key]=$value;
        stemStudioApplyScatterAudit($invalid,$row,$bad);
        scatterCheck($invalid===$fresh,'Accepted conflicting '.$key);
    }
    foreach (['supported','matches','clean','responseCount'] as $key) {
        $invalid=$fresh;
        stemStudioApplyScatterAudit($invalid,$row,array_replace($audit,[$key=>false]));
        scatterCheck($invalid===$fresh,'Accepted failed page check '.$key);
    }
    $q=$fresh;
    stemStudioApplyScatterAudit($q,$row,$audit);
    $plan=stemStudioScatterGradePlan($q);
    scatterCheck($plan && !empty($q['verified']) && !empty($q['answerVerified']) && empty($q['approved']),'Unverified plot');
    $built=stemStudioCompileQuestion($q,true);
    scatterCheck(str_contains($built['text'],'<table') && substr_count($built['text'],'<tr>')===5 &&
        !str_contains($built['text'],'Least-squares'),'Missing observations or exposed key');
    if ($fit) scatterCheck(str_contains($plan['line'],'0.89473684x + 0.73684211'),'Repeated observations omitted from fit');
    scatterCheck(stemStudioCheckScoring($DBH,$q,$built)===1,'Grade check failed');
    foreach (['1,1;2,3;2,3;4,4'=>1,'4,4;2,3;1,1;2,3'=>1,'4,4;2,3;1,1;-'=>.75,
        '2,3;2,3;2,3;2,3'=>.5,'1,1;1,1;1,1;1,1'=>.25,'4,4;2,3;1,1;4,0'=>.75,
        '4,4;2,3;1,1;4,5'=>0,'1,1;2,3;4,4'=>0,'1,1;2,3;2,3;4,4;1,1'=>0,
        'wrong'=>0,'-;-;-;-'=>0,'4,4;2,3;1,1;2.001,3'=>0] as $payload=>$want) {
        $input=$fit?['qn1000'=>$payload,'qn1001'=>'A written equation']:['qn0'=>$payload];
        $trial=stemStudioTrial($DBH,$q,$input,true);
        $expected=$fit?[(float)$want,null]:[(float)$want];
        scatterCheck(array_column($trial['parts'],'credit')===$expected,'Unexpected score for '.$payload);
    }
    $edited=$q;
    $edited['prompt']=str_replace('1 | 1','1 | 0',$q['prompt']);
    scatterCheck(stemStudioVerification($edited)===null && !stemStudioScatterGradePlan($edited),'Changed plot kept verification');
    $edited['approved']=true;
    scatterCheck(!stemStudioScatterGradePlan($edited),'Approved edit silently retained earlier points');
    $edited=$q;
    if ($fit) $edited['parts'][1]['referenceKey']='test';
    else $edited['referenceKey']='test';
    scatterCheck(stemStudioVerification($edited)===null,'Accepted edited key');
    $edited=$q;
    $edited['scatterGraph']=false;
    scatterCheck(!stemStudioScatterGradePlan($edited),'Disabled graph still has a grade');
}
scatterCheck(stemStudioScatterPairs("X | Y\n1,200 | 0.6\n1 | 2\n1 | 3\n1 | 4",true)[0]===[1200000,600],'Grouping and decimals');
foreach (["X | Y\n3 | 1\n4 | 5\n6 | 2\n7 | 3 | 8","X | Y\n3 | 1\n4 | 5\n6 | 2\n7 | 3.0001",
    "X | Y\n3 | 1\n4 | 5\n6 | 2\n7 | 3\nRound to tenths.","X | Y\n3 | 1\n4 | 5\n6 | 2\n7 | 0.3e3"] as $bad)
    scatterCheck(stemStudioScatterPairs($bad,true)===null,'An unsupported table was accepted');
$x=stemStudioScatterAxis([100,300,900,8500],'X');
scatterCheck($x && $x['divisions']===10,'Dense axis not represented');
$graph=['x'=>$x,'y'=>$x,'locks'=>[[null,null],[null,null]],'scatter'=>true,'connect'=>false];
scatterCheck(figurepointsgraphmodel($graph)!==null,'Invalid scatter axis');
foreach ([['connect'=>true],['scatter'=>false],['scatter'=>1],['locks'=>[[1,null],[null,null]]]] as $change)
    scatterCheck(figurepointsgraphmodel(array_replace($graph,$change))===null,'Leaked axis or scoring mode');
echo "$checks scatter plot checks passed\n";
