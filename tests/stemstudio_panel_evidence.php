<?php
// Scripted reader evidence only. No provider or persistent assessment.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$count=0;
function panelExpect(bool $ok,string $message): void {
    global $count;
    ++$count;
    if (!$ok) throw new LogicException($message);
}

$flags=['clean'=>true,'matches'=>true,'supported'=>true];
foreach ([
    'The picture on this card is circuit VX. The printed exercise names circuit XV.',
    'The attached image shows diagram J. The question asks for diagram K.',
    'The prompt refers to graph 3b whereas the cropped picture shows graph 3a.',
    'The original question requires panel 5, but this card shows panel 7.',
    'Only one web appears on this card. The other required web PW is absent.',
    "The required figure\u{00a0}A8 is still missing.",
    'The earlier label was corrected. The second required graph T3 is missing.'
] as $text) panelExpect(!stemStudioSourcePass(['evidence'=>$text]+$flags),'Accepted source contradiction '.$text);
foreach ([
    'The picture on this card is circuit XV. The printed exercise names circuit XV.',
    'The required figure was absent on the previous copy. The correct chart now matches.',
    'The earlier card shows graph 7. The repaired card now shows graph 5. The printed question names graph 5.',
    'The original card showed graph K. The card now shows graph L. The prompt uses graph L.',
    'The old image had a problem. The required figure T is no longer missing.',
    'The previously required model A is absent. The revised question uses model B.',
    'The prompt asks for panel K. The card shows panel K and panel M.',
    'The card shows graph A. The printed prompt refers to graph A and graph B.',
    'The question asks for the missing component. The circuit is intact.',
    'The prompt names graph B. The card shows station C.',
    'The distractor figure P is missing its final point by design.',
    'The wording asks students which graph is absent from the set.',
    'The corrected transcription includes the pupil diagram and the matching explanation.'
] as $text) {
    panelExpect(stemStudioSourcePass(['evidence'=>$text]+$flags),'Held valid source '.$text);
    panelExpect(!stemStudioSourcePass(['evidence'=>$text,'matches'=>false]+$flags),'Repaired by text alone');
}

function panelResult(string $question,string $claim,bool $check=true,string $kind='number',
                     string $answer='120',string $part='(a) Reading: ___ cm',bool $image=true): bool {
    $address=['field'=>1,'kind'=>$kind==='number'?'value':'label'];
    if ($check) $address+=['proposed'=>['type'=>$kind,'answer'=>$answer],'independent'=>$answer];
    $item=['index'=>0,'question'=>$question,'parts'=>[$part,'(b) Remaining capacity: ___ cm'],
        'imageRequired'=>$image,'requestedFields'=>[$address]];
    $field=['field'=>1]+($check?['check'=>$claim,'verdict'=>'agree']:['solution'=>$claim]);
    return !empty(stemStudioFieldResults(['results'=>[['index'=>0,'fields'=>[$field]]]],[$item],$check,[[1=>'cm']]));
}
foreach ([
    ['Use the pie chart Q1.','On the pie chart Q2 the larger slice is green.'],
    ['Study the food web BA.','In food web AB, the smaller animal eats the plant.'],
    ['Read table 14.',"According to table 16 the first reading is 5."],
    ['Read plot T2.',"In plot T7 the highest stack is here.\nFinal answer: 120"],
    ['Study the food web BA.','In web AB, the smaller animal eats the plant.'],
    ['Use figure G3.','From figure G4, the upper edge gives the height.'],
    ['Read graph X1.',"This maximum is shown in panel X10."],
    ['Describe the image in panel P.',"According to panel Q the leaf is yellow."],
    ['See the map 17.','As shown in map 18, the route heads north.']
] as [$question,$evidence]) {
    foreach ([true,false] as $check)
        panelExpect(!panelResult($question,$evidence,$check),'Wrong panel allowed '.$evidence);
}
foreach ([
    ['Read plot T2.','In plot T2 the highest point marks the maximum.'],
    ['Read panel T2.','In panel T7 the distractor has an additional value.'],
    ['Study the food web BA.','In panel AB the earlier crop hid an arrow. The corrected image is complete.'],
    ['Compare plot F and plot G.','In plot G the position has moved to the right.'],
    ['See plot A and B.','In plot B the gap is widest.'],
    ['Use the pie chart N4.','The value in chart N8 is a distractor.'],
    ['Read panel R7.','In panel S9 the earlier estimate was corrected.'],
    ['Study plot 5.','In plot 6 the values are not the requested ones.'],
    ['Analyze panel X.','In panel Y the options have been listed separately.'],
    ['Use the figure B.','In station Q the probe measures a depth.'],
    ['Count both diagrams.','From diagram U the remaining constraint follows.'],
    ['Use graph K.','The earlier label named graph H. The reply uses graph K.'],
    ['Read figure H.','The opening lies in the top left corner of the diagram.'],
    ['Work with scale 1:10.','On scale 2:20 the physical length is unchanged.'],
    ['Read map R.','From station S the path turns right.'],
    ['Read diagram M.','In diagram S the earlier mark was incorrect.'],
    ['Use panel T.','In panel T, bar D is taller than bar C.']
] as [$question,$evidence])
    panelExpect(panelResult($question,$evidence),'Spurious owner conflict '.$evidence);
panelExpect(panelResult('See plot H.','In plot Q the trend changes.',false,'number','120','Reading: ___ cm',false),'No image');

$prompt='Gauge D5 measures depth in centimetres.';
foreach (['The gauge reading is 130 cm. The remaining capacity is 120 cm.',
    'Reading: 1.3 m. The remaining capacity is 120 cm.',
    'Reading = 120 g. The other figure is 120 cm.'] as $check)
    panelExpect(!panelResult($prompt,$check),'Wrong reading accepted '.$check);
foreach (['The gauge reading is 1.2 m. The remaining capacity is 120 cm.',
    'The gauge reading is +1.20 m. The diagram and result agree.',
    'The gauge reading is 1200 mm. The reading fits the scale.',
    'The reading is 120 cm. The angle is acute.',
    'The previous reading is 12 cm. The current reading is 120 cm.',
    'The distractor reading is 130 cm. The true reading is 120 cm.',
    'The maximum depth is 250 cm. The remaining capacity is 120 cm.',
    'The reading is 100 + 20 cm. The result is 120 cm.'] as $check)
    panelExpect(panelResult($prompt,$check),'Valid reading held '.$check);
$food='Use the wetland diagram D.';
$part='(a) Plant eaten directly by Snail: ___';
foreach (['The direct food source of Snail is Moss. Reed feeds Beetle.',
    'Plant eaten directly by Snail: Moss. Reed is eaten by Beetle.'] as $check)
    panelExpect(!panelResult($food,$check,true,'string','Reed',$part),'Wrong name accepted '.$check);
foreach (['The direct food source of Snail is Reed. Beetle consumes Moss.',
    'The direct food source of Snail is REED. The two names agree.',
    'The direct food source of Beetle is Moss. Snail consumes Reed.',
    'The direct consumer of Snail is Heron. Reed feeds Snail.',
    'The direct food source of Snail is a reed. The name is correct.',
    'The earlier diagram said Moss. The required food source is Reed.'] as $check)
    panelExpect(panelResult($food,$check,true,'string','Reed',$part),'Valid relationship held '.$check);

// The new veto cannot interpret an unrelated quantity or a duplicate caption.
$number=['type'=>'number','answer'=>'120'];
$review=['question'=>$prompt,'parts'=>['(a) Reading: ___ cm','(b) Reading: ___ cm']];
panelExpect(!stemStudioReviewClaimConflict($review,1,$number,'The reading is 130 cm.', 'cm'),'Ambiguous caption');
$review['parts'][1]='(b) Capacity: ___ cm';
panelExpect(!stemStudioReviewClaimConflict($review,1,$number,'The total is 250 cm. The remaining capacity is 120 cm.','cm'),'Unrelated quantity');
panelExpect(!stemStudioReviewClaimConflict($review,1,$number,'The reading is 1.2 m.',null),'No stated destination unit');
panelExpect(!stemStudioReviewClaimConflict($review,1,$number,'The reading is 1200 mm.','cm'),'Unit conversion');
panelExpect(stemStudioReviewClaimConflict($review,1,$number,'The reading is 1201 mm.','cm'),'Off by one millimetre');
panelExpect(stemStudioReviewClaimConflict($review,1,$number,'The reading is −1.20 m.','cm'),'Sign ignored');

// Exercise an actual two-part import, round-trip, automatic hold, later
// teacher approval and native score. Never rewrite one answer into another.
foreach ([false,true] as $correct) {
    $q=stemStudioInventoryQuestion(['prompt'=>'Read gauge C5.','kind'=>'none','label'=>'25','box'=>[],
        'settings'=>'','directions'=>'','owner'=>0,'parts'=>['(a) Reading: ___ cm','(b) Remaining capacity: ___ cm'],
        'responses'=>array_fill(0,2,['kind'=>'value','box'=>[]])],1,'Calibration',null);
    $q['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('b',64)];
    stemStudioApplyFieldKeys($q,['type'=>'multipart','answer'=>'','fields'=>[
        ['field'=>2,'type'=>'number','answer'=>'40'],['field'=>1,'type'=>'number','answer'=>'120']
    ]],stemStudioPendingFields($q));
    $items=[$q];
    $problem=stemStudioBlindProblem($q,0);
    $problem['requestedFields']=stemStudioFieldRequests($q);
    $keys=stemStudioCheckableFields($q);
    $calls=0;
    stemStudioCheckFieldGroups($items,[$problem],[],static function ($unused) use ($problem,$correct,$keys,&$calls) {
        $compare=++$calls===2;
        if ($compare) foreach ($problem['requestedFields'] as $i=>$request)
            $problem['requestedFields'][$i]['proposed']=$keys[$request['field']];
        $check=$correct?'The gauge reading is 1.2 m. The mark is clear.':'The gauge reading is 40 cm. The remaining capacity is 120 cm.';
        $fields=$compare?[['field'=>2,'check'=>'The remaining capacity is 40 cm.','verdict'=>'agree'],
            ['field'=>1,'check'=>$check,'verdict'=>'agree']]:
            [['field'=>2,'solution'=>'40 cm'],['field'=>1,'solution'=>'1.2 m']];
        return stemStudioFieldResults(['results'=>[['index'=>0,'fields'=>$fields]]],[$problem],$compare,[[1=>'cm',2=>'cm']]);
    });
    $saved=stemStudioNormalizeDraft(json_decode(json_encode(['questions'=>$items],JSON_THROW_ON_ERROR),true));
    $item=$saved['questions'][0];
    $gate=stemStudioCheckDraft($DBH,$saved,true)[0];
    panelExpect($calls===2 && !empty($item['verified'])===$correct && isset($item['answerSeal'])===$correct &&
        !isset($gate['error'])===$correct && empty($item['approved']),'Unexpected gate '.json_encode($gate));
    panelExpect(array_column($item['parts'],'number')===['120','40'],'Proposed answer was changed');
    if (!$correct) $item['approved']=true;
    $trial=stemStudioTrial($DBH,$item,['qn1000'=>'120','qn1001'=>'40'],true);
    panelExpect(array_column($trial['parts'],'credit')===[1.,1.],'Teacher could not confirm and score');
}
echo "$count panel evidence checks passed\n";
