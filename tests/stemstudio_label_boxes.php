<?php
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$checks=0;
function labelBoxCheck(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new LogicException($message);
    ++$checks;
}
function stackExample(string $defect=''): array {
    $image=imagecreatetruecolor(1000,500);
    imagefill($image,0,0,0xffffff);
    // Give each test process its own content address.
    imagesetpixel($image,500,20,random_int(1,0xfffffe));
    $fields=$parts=[];
    foreach (['first','second','third','fourth'] as $r=>$rank) {
        $top=50+$r*48;
        foreach (['Right'=>760,'Left'=>40] as $side=>$x) {
            imagerectangle($image,$x,$top,$x+200,$top+22,0);
            $parts[]=['prompt'=>"$side box, $rank from top: ___",'type'=>'string','points'=>1,
                'blankanswer'=>'secret'.count($parts)];
            $fields[]=['kind'=>'label','box'=>[$x,$top*2,$x+200,($top+22)*2]];
        }
    }
    if ($defect==='grey') imagerectangle($image,40,4,240,26,0x808080);
    if ($defect==='color') imagerectangle($image,40,4,240,26,0x0098aa);
    if ($defect==='shift') imagerectangle($image,185,4,340,26,0);
    if ($defect==='short') imagerectangle($image,40,4,210,26,0);
    if ($defect==='edge') imagestring($image,1,41,55,'1',0);
    if ($defect==='faint') imagestring($image,1,85,55,'1',0xc5c5c5);
    if ($defect==='extra') imagerectangle($image,40,400,240,422,0);
    if ($defect==='open') imageline($image,40,56,40,65,0xffffff);
    if ($defect==='gap') imageline($image,44,50,47,50,0xffffff);
    if ($defect==='ink') imagestring($image,3,880,55,'A',0);
    ob_start();
    imagepng($image);
    $id=stemStudioSaveImage(ob_get_clean());
    $file=__DIR__.'/../assessment/qimages/'.$id.'.png';
    register_shutdown_function(static function() use ($file) { if (is_file($file)) unlink($file); });
    return ['type'=>'multipart','points'=>8,'worksheetImport'=>true,'prompt'=>'Label the diagram.',
        'sourceWarning'=>'Check imported fields.','parts'=>$parts,'diagram'=>['id'=>$id,'alt'=>'Synthetic label exercise'],
        'responseLayout'=>['fields'=>$fields,'owner'=>0,'figureBox'=>[0,0,1000,1000],'cropId'=>$id]];
}
$source=stackExample();
$q=$source;
stemStudioPlaceResponseFields($q);
labelBoxCheck(!array_column($q['parts'],'pin'),'Normal clearance rule lost');
StemStudioLabelBoxes::place($q);
$q=stemStudioNormalizeDraft(['questions'=>[$q]])['questions'][0];
labelBoxCheck(empty($q['verified']) && empty($q['approved']) && str_contains($q['sourceWarning'],'printed boxes'),'Review not required');
foreach ($q['parts'] as $i=>$part) {
    labelBoxCheck($part['pin']['x']==($i%2?14:86) && abs($part['pin']['y']-(12.2+9.6*intdiv($i,2)))<.001 &&
        $part['pin']['width']==20 && $part['blankanswer']==='secret'.$i,'Shifted field');
}
$q['approved']=true;
$text=stemStudioCompileQuestion($q,true)['text'];
labelBoxCheck(substr_count($text,'studio-answer-pin')===8 && !str_contains($text,'secret'),'Student fields or private key');
// A vector PDF leaves redraw data on the crop. The boxes are still located.
$q=$source;
$q['diagram']['pdfObjects']=['paths'=>[],'labels'=>[]];
StemStudioLabelBoxes::place($q);
labelBoxCheck(count(array_filter(array_column($q['parts'],'pin')))===8 && empty($q['verified']) && empty($q['approved']),
    'Vector source lost the fields');
foreach (['grey','color','shift','short','edge','faint','gap','open','ink','extra','duplicate','missing','wrong order','moved','source','approved','pin',
    'redraw','signed','overlap','outside','value','empty','teacher','one side','partial'] as $case) {
    $q=in_array($case,['grey','color','shift','short','edge','faint','gap','open','ink','extra'],true)?stackExample($case):$source;
    switch ($case) {
        case 'duplicate': $q['parts'][0]['prompt']=$q['parts'][2]['prompt']; break;
        case 'missing': $q['parts'][0]['prompt']='___'; break;
        case 'wrong order': [$q['parts'][0],$q['parts'][2]]=[$q['parts'][2],$q['parts'][0]]; break;
        case 'moved': $q['responseLayout']['fields'][0]['box']=[760,115,960,144]; break;
        case 'source': unset($q['responseLayout']['cropId']); break;
        case 'approved': $q['approved']=true; break;
        case 'pin': $q['parts'][7]['pin']=['x'=>45,'y'=>90]; break;
        case 'redraw': $q['diagram']['source']='geometry-diagram'; break;
        case 'signed': $q['answerSeal']='previous'; break;
        case 'overlap': $q['responseLayout']['fields'][0]['box']=[760,100,960,205]; break;
        case 'outside': $q['responseLayout']['figureBox']=[0,0,900,1000]; break;
        case 'value': $q['responseLayout']['fields'][1]['kind']='value'; break;
        case 'empty': $q['responseLayout']['fields'][0]['box']=[]; break;
        case 'teacher': $q['qid']=4; break;
        case 'one side': $q['parts'][1]['prompt']='Right box, fifth from top: ___'; break;
        case 'partial': array_pop($q['parts']);array_pop($q['responseLayout']['fields']); break;
    }
    $original=$q;
    StemStudioLabelBoxes::place($q);
    labelBoxCheck($q===$original,'Unexpected placement for '.$case);
}
echo "$checks printed label box checks passed\n";
