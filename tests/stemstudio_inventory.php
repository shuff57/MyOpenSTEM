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
        if (str_starts_with($mode,'recount')) {
            inventoryAssert($input['repairs'][0]['expectedCount']===3,'Missing source count');
            if ($mode!=='recount-drift') $row['parts']=["a. Fill in the table\nMass | Distance | Time\n___ | ___ | ___"];
        }
        if ($mode==='swap') $row['index']=0;
        return ['results'=>[$row]];
    }
    inventoryAssert(count($images)>=3 && !str_contains(json_encode($input),'referenceKey'),'Missing visual or leak');
    $checks=[];
    foreach ($input['cards'] as $card) {
        inventoryAssert(!isset($card['title']) && !isset($card['label']),'Private title used as a student instruction');
        $i=$card['index'];
        $recount=$i===1 && str_starts_with($mode,'recount');
        if ($recount && $role==='draft') inventoryAssert(count($input['cards'])===2,'Incomplete page recheck');
        $checks[]=['index'=>$mode==='duplicate'?0:$i,'clean'=>true,'supported'=>$mode!=='missing',
            'credit'=>['total'=>'','parts'=>[]],
            'matches'=>!$i || $mode==='ok' || (($mode==='repair' || $recount) && $role==='draft' && str_contains($card['prompt'],'Corrected')),
            'responseCount'=>$mode==='wrong-count'?1:($recount && ($role!=='draft' || $mode==='recount')?3:2),
            'evidence'=>$recount && $role!=='draft'?'Missing the third response column.':'Compared the full response table and labels.'];
    }
    return ['results'=>$checks];
}
$CFG['GEN']=['stem_worksheet_cheaper_key_file'=>'unused','stem_worksheet_sonnet'=>true];
StemStudioWorksheetModels::$active=true;
StemStudioWorksheetModels::$reviewsLeft=2;
$path=__DIR__.'/../img/studio/spring.png';
$base=['directions'=>'Show work','settings'=>'','credit'=>['total'=>'','parts'=>[]]];
$rows=[['index'=>0,'label'=>'1','kind'=>'none','responses'=>array_fill(0,2,['kind'=>'written','box'=>[]]),'parts'=>['a. One','b. Two'],'prompt'=>'Calculate','box'=>[],'owner'=>0]+$base,
    ['index'=>1,'label'=>'2','kind'=>'table','responses'=>[],'parts'=>["a. Fill in the table\nMass | Distance\n___ | ___"],'prompt'=>'Fill','box'=>[10,10,960,960],'owner'=>1]+$base];
foreach (['ok','repair','swap','missing','duplicate','unresolved','wrong-count','recount','recount-drift','recount-contradiction'] as $mode) {
    $calls=[];
    $draft=stemStudioInventoryPage($path,1,'Test');
    inventoryAssert((bool)$draft===in_array($mode,['ok','repair','recount']),$mode);
    if (str_starts_with($mode,'recount')) inventoryAssert($calls===['hint','review','review','draft'],'Unbounded count repair');
    if ($mode==='recount') inventoryAssert(count(stemStudioResponsePlan($draft['questions'][1]))===3,'Incomplete responses');
    if ($mode==='repair') {
        inventoryAssert($calls===['hint','review','review','draft'],'Review boundary');
        [$one,$two]=$draft['questions'];
        inventoryAssert(count($one['parts'])===2 && isset($two['diagram']['source']) && $two['verified']===false,'Composition');
    }
}
foreach ([['owner'=>3],['box'=>[-1,3,90,90]],['kind'=>'none'],['label'=>str_repeat('x',51)]] as $bad)
    inventoryAssert(!stemStudioInventoryQuestion($bad+$rows[1],1,'T',imagecreatefrompng($path)),'Invalid inventory');
// An unnumbered exercise has no printed label and is still a task.
inventoryAssert(stemStudioInventoryQuestion(['label'=>'']+$rows[1],1,'T',imagecreatefrompng($path))['title']==='Page 1 · unnumbered (2)','Unnumbered exercise');
echo "Inventory, diagram ownership, isolated repairs and recheck passed\n";
$mode='ok';
$originalRows=$rows;
foreach ([[1,2],[1,1],[1,3],[2,1],['1','2']] as $indices) {
    $calls=[];
    foreach ($indices as $i=>$index) $rows[$i]['index']=$index;
    $draft=stemStudioInventoryPage($path,1,'Test');
    if ($indices===[1,2]) {
        inventoryAssert($calls===['hint','review'] && count($draft['questions'])===2 &&
            array_column($draft['questions'],'title')===['Page 1 · 1','Page 1 · 2'],'Index shift bypassed audit or changed labels');
    } else inventoryAssert(!$draft,'Repaired an ambiguous order');
}
$rows=$originalRows;
$checkpointCount=0;
$assembled=stemStudioInventoryDocument([$path,$path],3,'Test',static function ($stage,$draft) use (&$checkpointCount) {
    inventoryAssert(count($draft['questions'])===4 && $stage==='answers','Partial page saved');
    $checkpointCount++;
});
inventoryAssert($checkpointCount===1 && array_column($assembled['questions'],'sourcePage')===[3,3,4,4],'Wrong page binding');
$prefix=[];
$failed=stemStudioInventoryDocument([$path,$path],3,'Test',static function () {
    throw new Exception('Continued page became a complete document');
},static function ($range,$draft) use (&$prefix,&$rows) {
    $prefix[]=[array_column($draft['questions'],'sourcePage'),$range['through']];
    // The second page turns out to rely on the preceding exercise.
    if ($range['through']===3) $rows[1]['prompt']='Use the previous page';
});
inventoryAssert(!$failed && $prefix===[[[],2],[[3,3],3]],'Partial recovery included an incomplete or dependent page');
$rows[1]['prompt']='Fill';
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

// Only an explicit, whole grid is eligible for preserving unkeyed cells.
$page=new StemStudioPageFigures(imagecreatefrompng($path));
$body="Material | Start | End\nIron | 8 | ___\nWood | ___ | 2";
$grid=['label'=>'3','kind'=>'table','settings'=>'','directions'=>'Fill in the table.','prompt'=>$body,
    'responses'=>[],'parts'=>[],'owner'=>0,'box'=>[10,10,960,960]];
$unsigned=stemStudioInventoryQuestion($grid,3,'Test',$page);
inventoryAssert($unsigned && !isset($unsigned['sourceGridSeal']) && !stemStudioTableBlocks($unsigned),'No signer, no automatic transfer');
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$signed=stemStudioInventoryQuestion($grid,3,'Test',$page);
$copy=json_decode(json_encode($signed),true);
stemStudioUpdateVerification($copy);
foreach ([$signed,$copy] as $item) {
    $table=stemStudioTableBlocks($item)[0]??null;
    inventoryAssert($table && !isset($table['diagram']) &&
        stemStudioResponsePlan($table)===stemStudioResponsePlan($signed) && !$table['verified'],
        'Unsolved table lost its response coordinates or gained approval');
}
$reference=['prompt'=>"Experiment | Color\nA | Blue\nB | Red",'directions'=>'Which changed color?',
    'responses'=>[['kind'=>'value','box'=>[]]]]+$grid;
$chart=stemStudioInventoryQuestion($reference,3,'Test',$page);
inventoryAssert(isset($chart['diagram']['originalCrop']['id']) && !stemStudioTableBlocks($chart),
    'An editable reference chart lost the original or turned into answer cells');
foreach ([['parts'=>[$body],'prompt'=>'','owner'=>1],['settings'=>'{}']] as $variant) {
    $other=stemStudioInventoryQuestion($variant+$grid,3,'Test',$page);
    inventoryAssert($other && !isset($other['sourceGridSeal']) && !stemStudioTableBlocks($other),'Ambiguous table ownership');
}
