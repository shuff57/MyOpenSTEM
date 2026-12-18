<?php
if (PHP_SAPI!=='cli') exit;
function stemStudioText($s,$length,$required=false) {return $s;}
require_once __DIR__.'/../includes/stemstudioconversion.php';
function inventoryAssert($ok,$label) {if (!$ok) throw new RuntimeException($label);}
function stemStudioModel($prompt,$input,$role,$schema,$images) {
    global $rows,$mode,$calls;
    $calls[]=$role;
    if (isset($input['page'])) return ['results'=>$rows];
    if (isset($input['repairs'])) {
        inventoryAssert(count($input['repairs'])===1 && $input['repairs'][0]['entry']['index']===1,'Wrong repair scope');
        $row=$rows[1];
        $row['prompt']='Corrected instruction';
        if ($mode==='swap') $row['index']=0;
        return ['results'=>[$row]];
    }
    inventoryAssert(count($images)>=3 && !str_contains(json_encode($input),'referenceKey'),'Missing visual or leak');
    $checks=[];
    foreach ($input['cards'] as $card) {
        $i=$card['index'];
        $checks[]=['index'=>$mode==='duplicate'?0:$i,'clean'=>true,'supported'=>$mode!=='missing',
            'matches'=>!$i || $mode==='ok' || ($mode==='repair' && $role==='draft' && str_contains($card['prompt'],'Corrected')),
            'evidence'=>'Compared the full response table and labels.'];
    }
    return ['results'=>$checks];
}
$CFG['GEN']=['stem_worksheet_cheaper_key_file'=>'unused','stem_worksheet_sonnet'=>true];
StemStudioWorksheetModels::$active=true;
StemStudioWorksheetModels::$reviewsLeft=2;
$path=__DIR__.'/../img/studio/spring.png';
$base=['directions'=>'Show work','responses'=>'two blanks','settings'=>''];
$rows=[['index'=>0,'label'=>'1','kind'=>'none','parts'=>['a. One','b. Two'],'prompt'=>'Calculate','box'=>[],'owner'=>0]+$base,
    ['index'=>1,'label'=>'2','kind'=>'table','parts'=>["a. Fill in the table\nMass | Distance\n___ | ___"],'prompt'=>'Fill','box'=>[10,10,960,960],'owner'=>1]+$base];
foreach (['ok','repair','swap','missing','duplicate','unresolved'] as $mode) {
    $calls=[];
    $draft=stemStudioInventoryPage($path,1,'Test');
    inventoryAssert((bool)$draft===in_array($mode,['ok','repair']),$mode);
    if ($mode==='repair') {
        inventoryAssert($calls===['hint','review','review','draft'],'Review boundary');
        [$one,$two]=$draft['questions'];
        inventoryAssert(count($one['parts'])===2 && isset($two['diagram']['source']) && $two['verified']===false,'Composition');
    }
}
foreach ([['owner'=>3],['box'=>[-1,3,90,90]],['kind'=>'none'],['label'=>'']] as $bad)
    inventoryAssert(!stemStudioInventoryQuestion($bad+$rows[1],1,'T',imagecreatefrompng($path)),'Invalid inventory');
echo "Inventory, diagram ownership, isolated repairs and recheck passed\n";
$mode='ok';
$checkpointCount=0;
$assembled=stemStudioInventoryDocument([$path,$path],3,'Test',static function ($stage,$draft) use (&$checkpointCount) {
    inventoryAssert(count($draft['questions'])===4 && $stage==='answers','Partial page saved');
    $checkpointCount++;
});
inventoryAssert($checkpointCount===1 && array_column($assembled['questions'],'sourcePage')===[3,3,4,4],'Wrong page binding');
$rows[0]['prompt']='Use the previous page';
inventoryAssert(!stemStudioInventoryDocument([$path],1,'Test',static function () {throw new Exception('Incomplete');}),'Continuation');
$oval=['edges'=>[[500,300,500,100,0,1],[500,700,500,900,0,1]],'labels'=>[['text'=>'2 kg','at'=>[500,500]]],
    'ellipses'=>[[500,500,140,200]]];
$spec=stemStudioInventorySchematic($oval);
inventoryAssert($spec && stemStudioRenderFigure($spec),'Oval not rendered');
$oval['ellipses'][0][2]=600;
inventoryAssert(!stemStudioInventorySchematic($oval),'Overflow');
$task=['worksheetImport'=>true,'type'=>'essay','prompt'=>'Draw a diagram showing both forces.'];
inventoryAssert(!stemStudioMissingSketch($task+['referenceKey'=>"Force diagram:\n450 N friction ← [cart] → 600 N push"]),'Force sketch');
inventoryAssert(stemStudioMissingSketch($task+['referenceKey'=>"Force diagram:\n450 N left and 600 N right"]),'Prose');
echo "Multi-page inventory, continuation fallback, oval and force checks passed\n";
$pending=stemStudioInventoryQuestion($rows[1],3,'Test',imagecreatefrompng($path));
inventoryAssert($pending['verified']===false && $pending['answerVerified']===false,'Missing initial verification');
$roundtrip=json_decode(json_encode($pending),true);
stemStudioUpdateVerification($roundtrip);
inventoryAssert($roundtrip['verified']===$pending['verified'],'Missing key changed approval during reload');
