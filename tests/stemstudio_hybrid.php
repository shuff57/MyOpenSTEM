<?php
// No network or database. Exercise the live retry decisions with stubbed replies.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudiocost.php';
function hybridAssert($ok,$message) { if (!$ok) throw new RuntimeException($message); }
function stemStudioModelReady($task) {return true;}
function stemStudioModelSettings() {return ['document'=>StemStudioWorksheetModels::models()];}
function stemStudioModel($instruction,$data,$task,$schema,$images) {
    global $calls,$mode;
    $calls[]=$task;
    $rows=[];
    if (isset($data['pairs'])) {
        foreach ($data['pairs'] as $p) {
            $match=$p['index']===0 || ($mode==='resolved' && isset($p['second']));
            $rows[]=['index'=>$p['index'],'verdict'=>$match?'agree':'uncertain','check'=>'The independent calculation matches each step.'];
        }
    } else {
        hybridAssert(!str_contains(json_encode($data),'PRIVATE'),'Blind solver was sent teacher material');
        if ($task==='review') {
            StemStudioWorksheetModels::takeReview();
            hybridAssert(array_column($data['problems'],'index')===[1],'Re-sent a resolved exercise');
            if ($mode==='outage') throw new RuntimeException('Unavailable');
        }
        foreach ($data['problems'] as $p) $rows[]=['index'=>$p['index'],'solution'=>'An independently derived explanation'];
    }
    return ['results'=>$rows];
}
$CFG['GEN']=['filesigsecret'=>[random_bytes(32)],'stem_worksheet_cheaper_key_file'=>'unused','stem_worksheet_sonnet'=>true];
StemStudioWorksheetModels::$active=true;
$base=['prompt'=>'Explain the numerical trend.','type'=>'essay','points'=>1,'worksheetImport'=>true,
    'sourcePage'=>1,'title'=>'Label','referenceKey'=>'PRIVATE'];
foreach (['resolved','disagree','outage','disabled','exhausted'] as $mode) {
    $calls=[];
    $CFG['GEN']['stem_worksheet_sonnet']=$mode!=='disabled';
    StemStudioWorksheetModels::$reviewsLeft=$mode==='exhausted'?0:2;
    $draft=['questions'=>[$base,array_replace($base,['prompt'=>'Explain the pattern.'])]];
    stemStudioCheckImportedAnswers($draft,['pages'=>[]],[]);
    hybridAssert(count($calls)>=2,'No providers called');
    hybridAssert(array_slice($calls,0,2)===['draft','draft'],'Expected independent DeepSeek solution and comparison');
    hybridAssert(count(array_keys($calls,'review',true))===(int)!in_array($mode,['disabled','exhausted'],true),'Wrong escalation count');
    hybridAssert($draft['questions'][0]['verified'] && !empty($draft['questions'][1]['verified'])===($mode==='resolved'),'Review gate failed');
    if ($mode==='resolved') {
        $q=$draft['questions'][1];
        $q['referenceKey']='Changed';
        hybridAssert(stemStudioVerification($q)===null,'Edited key retained signature');
    }
}
$usage=['prompt_tokens'=>1200,'completion_tokens'=>450];
hybridAssert(stemStudioPriceCall('claude-sonnet-5.5',$usage+['cost'=>0.004321])['nano']===4321000,'Lost settled charge');
try {
    stemStudioPriceCall('claude-sonnet-5.5',$usage);
    throw new RuntimeException('Estimated an unknown charge');
} catch (UnexpectedValueException $expected) {}
echo "Hybrid review, signature and cost checks passed\n";
$grid=stemStudioBlankGridSpec(['allBlankUnitGrids'=>true,'numbered'=>false,'xHalf'=>8,'yHalf'=>8])['params'];
foreach (['y = 3x + 4'=>'(-4, -8) and (1, 7)','y = 2 - x'=>'(-6, 8) and (8, -6)',
          'x = 5'=>'(5, -8) and (5, 8)','y = -6'=>'(-8, -6) and (8, -6)',
          'y = -2x + 1'=>'(-3, 7) and (4, -7)','y = x - 3'=>'(-5, -8) and (8, 5)'] as $eq=>$points) {
    $item=['type'=>'essay','diagram'=>['source'=>'coordinate-grid','params'=>$grid],
        'prompt'=>"Graph each equation. Each square represents one unit on both axes.\n1) $eq"];
    hybridAssert(str_contains(stemStudioCalculatedReference($item)??'',$points),$eq);
}
foreach (['y = 2x + 90','y = x^2','x = -9','x = 2x','y = 3x for x > 1','y = 16x + 1'] as $eq) {
    hybridAssert(stemStudioGridLineReference("Graph the line $eq",$grid)===null,$eq);
}
hybridAssert(stemStudioGridLineReference('Graph the line y = x',array_replace($grid,['points'=>'1,1']))===null,'Marked grid');
echo "Bounded graph reference checks passed\n";
// Check the emitted coordinates against the original equations and viewport,
// including cases where the line never crosses two visible lattice points.
$tested=0;
foreach ([2,5,7,8,12,15] as $xLimit) foreach ([2,4,8,11,15] as $yLimit) {
    $grid=stemStudioBlankGridSpec(['allBlankUnitGrids'=>true,'numbered'=>false,
        'xHalf'=>$xLimit,'yHalf'=>$yLimit])['params'];
    for ($slope=-9;$slope<=9;$slope++) for ($offset=-18;$offset<=18;$offset++) {
        $equation=sprintf('y = %dx %+d',$slope,$offset);
        $key=stemStudioGridLineReference('Graph each equation. '.$equation,$grid);
        $visible=0;
        foreach (range(-$xLimit,$xLimit) as $x) if (abs($slope*$x+$offset)<=$yLimit) $visible++;
        hybridAssert(($key!==null)===($visible>=2),"Incorrect eligibility for $equation");
        if ($key!==null) {
            preg_match_all('/\((-?\d+), (-?\d+)\)/',$key,$points,PREG_SET_ORDER);
            hybridAssert(count($points)===2 && $points[0]!==$points[1],"Need distinct points for $equation");
            foreach ($points as [,$x,$y]) {
                hybridAssert(abs($x)<=$xLimit && abs($y)<=$yLimit && $slope*$x+$offset==(int)$y,
                    "Invalid or out-of-bounds point for $equation");
            }
        }
        $tested++;
    }
}
echo "$tested line and viewport combinations passed\n";
