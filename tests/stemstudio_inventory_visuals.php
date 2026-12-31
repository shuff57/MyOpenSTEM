<?php
// The source scan is always an independent first attachment. These tests
// cover the following student-side drawings and their per-task ownership.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudioconversion.php';

function visualInventoryCheck(bool $ok,string $message): void {
    if (!$ok) throw new LogicException($message);
}
function visualInventoryFixture(array $ids): array {
    $cards=$questions=[];
    foreach ($ids as $i=>$id) {
        $cards[]=['index'=>$i,'title'=>'PRIVATE '.$i,'prompt'=>'Describe this drawing.',
            'parts'=>['A','B'],'visual'=>$id?'schematic':'none'];
        $questions[$i]=['title'=>'PRIVATE '.$i,'referenceKey'=>'PRIVATE KEY','prompt'=>'Describe this drawing.'];
        if ($id) $questions[$i]['diagram']=['id'=>$id,'alt'=>'PRIVATE ALT'];
    }
    return [$cards,$questions];
}
function visualInventoryBytes(array $block): string {
    $image=$block['source'];
    $png=base64_decode($image['data'],true);
    visualInventoryCheck($block['type']==='image' && $image['media_type']==='image/png' &&
        $png && getimagesizefromstring($png)[2]===IMAGETYPE_PNG,'Expected PNG data');
    return $png;
}

[$cards,$questions]=visualInventoryFixture(array_fill(0,32,null));
visualInventoryCheck(!stemStudioInventorySheets($cards,$questions),'Repeated text as an image');
[$cards,$questions]=visualInventoryFixture(array_fill(0,12,'spring'));
$blocks=stemStudioInventorySheets($cards,$questions);
visualInventoryCheck(count($blocks)===2 && $blocks[0]['type']==='text' &&
    str_ends_with($blocks[0]['text'],implode(', ',range(0,11))),'Missing owner of shared artwork');
visualInventoryCheck(visualInventoryBytes($blocks[1])===file_get_contents(__DIR__.'/../img/studio/spring.png'),
    'Re-encoded a single drawing');
unset($questions[8]['diagram']);
try {
    stemStudioInventorySheets($cards,$questions);
    throw new LogicException('Missing visual silently passed');
} catch (RuntimeException $e) {
    visualInventoryCheck($e->getMessage()==='Missing audit visual','Unexpected failure');
}
[$cards,$questions]=visualInventoryFixture(['spring',null,'triangle','spring',null,'triangle','waves']);
$blocks=stemStudioInventorySheets($cards,$questions);
visualInventoryCheck(count($blocks)===6,'Missing or duplicate artwork');
foreach (['0, 3','2, 5','6'] as $k=>$indices) {
    visualInventoryCheck(str_ends_with($blocks[2*$k]['text'],'indices '.$indices),'Crossed figure associations');
    visualInventoryBytes($blocks[2*$k+1]);
}
[$cards,$questions]=visualInventoryFixture(['spring','triangle','coordinate-grid','ph-reading','bohr-model','spring','waves']);
$blocks=stemStudioInventorySheets($cards,$questions);
visualInventoryCheck($blocks && !str_contains(json_encode($blocks),'PRIVATE'),'Audit leaked a private value');
foreach ($blocks as $block) if ($block['type']==='image') visualInventoryBytes($block);
foreach ($cards as $i=>&$card) {
    $card['title']='Teacher-only edit';
    $questions[$i]['diagram']['alt']='Private description';
}
unset($card);
visualInventoryCheck(stemStudioInventorySheets($cards,$questions)===$blocks,'Private data changed the visual evidence');
$questions[5]['diagram']['id']='triangle';
visualInventoryCheck(stemStudioInventorySheets($cards,$questions)!==$blocks,'Changed ownership was invisible to comparison');
echo "Student image ownership, shared artwork, source coverage and private titles passed\n";
