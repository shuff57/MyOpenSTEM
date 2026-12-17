<?php
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudioresponselines.php';
function checkLines($ok) { if (!$ok) throw new RuntimeException('Response line mismatch'); }
$graph=['diagram'=>['id'=>'graph'],'sourcePage'=>1];
$parent=$graph+['type'=>'multipart','verified'=>true,'prompt'=>"Tell a story.\n\nGraph questions:",
    'parts'=>[['prompt'=>'A) Describe the motion.'],['prompt'=>'B) Find the speed.']],
    'referenceKey'=>"A) Wait five seconds.\nB) Zero."];
$line=$graph+['type'=>'essay','prompt'=>"Tell a story.\n\nDescribe the motion.\n[blank]",'referenceKey'=>'Wait five seconds.'];
$next=['prompt'=>'Find the mass.','type'=>'essay'];
$lines=array_map(fn($n)=>['title'=>'Page 1 · '.$n]+$line,range(1,4));
$d=['questions'=>[$parent,...$lines,$next],'reviewNotes'=>'Other note'];
stemStudioCollapseResponseLines($d,array_fill_keys([1,2,3,4],true));
checkLines($d['questions']===[$parent,$next] && str_contains($d['reviewNotes'],'Other note') && str_contains($d['reviewNotes'],'4'));
$before=$d;
stemStudioCollapseResponseLines($d,array_fill_keys([1,2,3,4],true));
checkLines($d===$before);
foreach ([['sourcePage'=>2],['diagram'=>['id'=>'other']],['title'=>'Page 1 · 7'],
    ['prompt'=>'Describe the motion.'],['prompt'=>"Compare both graphs.\nDescribe the motion.\n[blank]"],
    ['prompt'=>"Find the speed.\n[blank]"],['variants'=>[1]]] as $change) {
    $row=$change+$line;
    $d=$before=['questions'=>[$parent,$row+$lines[0],$row+$lines[1],$next]];
    stemStudioCollapseResponseLines($d,array_fill_keys([1,2,3,4],true));
    checkLines($d===$before);
}
foreach ([[$parent,$line,$next],[['verified'=>false]+$parent,$line,$line],[$parent,$line,$next,$line]] as $qs) {
    $d=['questions'=>$qs];
    stemStudioCollapseResponseLines($d,array_fill_keys([1,2,3,4],true));
    checkLines($d['questions']===$qs);
}
$generated=['verified'=>true,'referenceKey'=>'An alternate example.']+$line;
$d=['questions'=>[$parent,['title'=>'Page 1 · 1']+$generated,['title'=>'Page 1 · 2']+$generated]];
$before=$d;
stemStudioCollapseResponseLines($d,[1=>true]);
checkLines($d===$before);
stemStudioCollapseResponseLines($d,[1=>true,2=>true]);
checkLines($d['questions']===[$parent]);
foreach (array_slice($argv,1) as $path) {
    $d=json_decode(file_get_contents($path),true,80,JSON_THROW_ON_ERROR);
    $original=$d['questions'];
    stemStudioCollapseResponseLines($d,array_fill_keys([1,2,3,4],true));
    checkLines($d['questions']===[$original[0],$original[5]] && count($d['questions'][0]['parts'])===6);
}
echo "Response lines passed\n";
