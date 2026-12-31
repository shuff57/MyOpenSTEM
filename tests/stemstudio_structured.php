<?php
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/stemstudioconversion.php';
function structuredAssert($ok) { if (!$ok) throw new RuntimeException('Structured import failed'); }
$image=imagecreatetruecolor(100,200);
structuredAssert(getimagesizefromstring(stemStudioTaskCrop($image,[100,100,500,500]))[1]===80);
foreach ([[],[1,1,2,2],[0,0,500,1001],[100,50,50,100],[0,0,'20',30]] as $box)
    structuredAssert(stemStudioTaskCrop($image,$box)===null);
$groups=stemStudioProblemGroups([['index'=>1,'figureRequired'=>true],['index'=>3],['index'=>7,'imageRequired'=>true]],8);
structuredAssert(array_column($groups[0],'index')===[3] && array_column($groups[1],'index')===[1,7]);
$d=['questions'=>[['prompt'=>"Sample Problem\nX"],['prompt'=>"Practice\nY"]]];
stemStudioExcludeExamples($d,"Sample Problem\nX");
structuredAssert(count($d['questions'])===2);
stemStudioExcludeExamples($d,"Sample Problem\nX\nPractice\nY");
structuredAssert(count($d['questions'])===1);
echo "Structured import checks passed\n";

function stemStudioModel($prompt,$data,$role,$schema,$images) {
    global $mode,$auditCount,$hasFeedback;
    if ($role==='hint') {
        $hasFeedback=!empty($data['auditNotes']);
        return ['results'=>[['index'=>0,'label'=>'1','prompt'=>'Complete the table','box'=>[50,50,500,500],
            'credit'=>['total'=>'3','parts'=>[]]]]];
    }
    structuredAssert($role==='review' && count($images)===3 && !isset($data['questions'][0]['credit']));
    $auditCount++;
    $entry=['index'=>0,'clean'=>true,'matches'=>$mode!=='clipped' && ($mode!=='repair' || $hasFeedback),'supported'=>$mode!=='missing',
        'evidence'=>'Table headings and all handwritten spaces checked.','credit'=>['total'=>'3','parts'=>[]]];
    return ['results'=>$mode==='duplicate'?[$entry,$entry]:[$entry]];
}
$CFG['GEN']=['stem_worksheet_cheaper_key_file'=>'unused','stem_worksheet_sonnet'=>true];
StemStudioWorksheetModels::$active=true;
StemStudioWorksheetModels::$reviewsLeft=1;
$png=tempnam(sys_get_temp_dir(),'structured');
imagepng($image,$png);
try {
    foreach (['clipped','missing','duplicate','good','repair'] as $mode) {
        $auditCount=0;
        $snapshots=[];
        $result=stemStudioStructuredPage('Isotope notation',$png,1,'Synthetic',[],static function ($stage,$draft) use (&$snapshots) {
            structuredAssert($stage==='answers' && isset($draft['questions'][0]['diagram']['id']));
            structuredAssert($draft['questions'][0]['points']===3 && empty($draft['questions'][0]['sourcePointsReview']));
            $snapshots[]=$draft;
        });
        structuredAssert(count($snapshots)===($result===null?0:1));
        structuredAssert($auditCount===(in_array($mode,['repair','clipped','missing'],true)?2:1));
        structuredAssert(in_array($mode,['good','repair'],true)?isset($result['questions'][0]['diagram']['id']):$result===null);
    }
} finally {
    unlink($png);
}
$q=['type'=>'essay','prompt'=>"Which?\nNa\nK\nCa\nCl\nboth A & C",'referenceKey'=>'both A & C'];
$draft=['questions'=>[$q]];
$mc=['kind'=>['Mc'=>['answers'=>array_map(fn($v)=>['text'=>$v],['Na','K','Ca','Cl','both A & C'])]]];
stemStudioRestoreChoices($draft,['pages'=>[['questions'=>[$mc]]]]);
structuredAssert(str_contains($draft['questions'][0]['prompt'],"A. Na\nB. K\nC. Ca") && !$draft['questions'][0]['verified']);
echo "Independent crop rejection and option labels passed\n";
// A question with a shared diagram becomes a choice question and keeps the
// diagram. Illustrated options or more than seven options stay held.
$fig=['id'=>'studio-'.str_repeat('a',64),'alt'=>'Worksheet figure'];
$caseOptions=['Case A','Case B','Both the same','Insufficient information'];
$draft=['questions'=>[['type'=>'essay','prompt'=>"In which case is the momentum change greatest?\n".implode("\n",$caseOptions),
    'referenceKey'=>'Case A','diagram'=>$fig]]];
stemStudioRestoreChoices($draft,['pages'=>[['questions'=>[['kind'=>['Mc'=>['answers'=>array_map(fn($v)=>['text'=>$v],$caseOptions)]]]]]]]);
$q=$draft['questions'][0];
structuredAssert($q['type']==='choices' && $q['correct']==='Case A' && $q['diagram']===$fig &&
    $q['prompt']==='In which case is the momentum change greatest?' && !str_contains($q['sourceWarning']??'','answer choices'));
$draft=['questions'=>[['type'=>'essay','prompt'=>"Which?\nA\nB",'referenceKey'=>'A','diagram'=>$fig]]];
stemStudioRestoreChoices($draft,['pages'=>[['questions'=>[['kind'=>['Mc'=>['answers'=>[['text'=>'A','image'=>'x.png'],['text'=>'B']]]]]]]]]);
structuredAssert($draft['questions'][0]['type']==='essay' && str_contains($draft['questions'][0]['sourceWarning'],'answer choices'));
$six=['0','800','3200','4000','7200','Not enough information'];
$draft=['questions'=>[['type'=>'number','prompt'=>"Impulse?\n".implode("\n",$six),'number'=>'7200','diagram'=>$fig]]];
stemStudioRestoreChoices($draft,['pages'=>[['questions'=>[['kind'=>['Mc'=>['answers'=>array_map(fn($v)=>['text'=>$v],$six)]]]]]]]);
$q=$draft['questions'][0];
structuredAssert($q['type']==='choices' && $q['choiceSlots']===5 && $q['correct']==='7200' && $q['diagram']===$fig &&
    $q['wrong5']==='Not enough information' && !isset($q['number']));
$eight=['0','800','3200','4000','7200','8000','9000','Not enough information'];
$draft=['questions'=>[['type'=>'number','prompt'=>"Impulse?\n".implode("\n",$eight),'number'=>'7200','diagram'=>$fig]]];
stemStudioRestoreChoices($draft,['pages'=>[['questions'=>[['kind'=>['Mc'=>['answers'=>array_map(fn($v)=>['text'=>$v],$eight)]]]]]]]);
structuredAssert($draft['questions'][0]['type']==='number' && str_contains($draft['questions'][0]['sourceWarning'],'answer choices'));
echo "Choice restoration with shared diagrams passed\n";
$d=['questions'=>[['prompt'=>"Sample Problem\nX"],['prompt'=>"Practice\nY"],['prompt'=>"Practice\nZ"]]];
stemStudioExcludeExamples($d,"Sample Problem\n1. Solve\n2. Check\n1. New\n2. Another");
structuredAssert(count($d['questions'])===2 && $d['questions'][0]['prompt']==="Practice\nY");


$image=imagecreatetruecolor(1000,1000);
imagefill($image,0,0,0xffffff);
$proposal=[110,112,785,389];
function checkRule($expected) {
    global $image,$proposal;
    $got=stemStudioTableBounds($image,$proposal);
    if ($expected!==$got) throw new Exception(json_encode($got));
}
checkRule($proposal);
foreach ([100,200,300] as $y) imageline($image,100,$y,800,$y,0);
checkRule($proposal);
imageline($image,100,400,800,400,0);
checkRule([96,96,804,404]);
imageline($image,140,375,800,375,0);
checkRule($proposal);
echo "Rule alignment passed\n";
