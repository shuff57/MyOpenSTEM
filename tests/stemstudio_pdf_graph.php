<?php
// Complete synthetic vector graph, from a PDF through the student-card
// comparison. No provider, uploaded source material or teacher approvals.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/studio_vector_page.inc.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/worksheetpdfgraph.php';
function stemStudioText($s,$max,$required=false) {return $s;}
function pdfGraphCheck(bool $ok,string $why): void {
    if (!$ok) throw new LogicException($why);
}
function stemStudioModel($instruction,$input,$role,$schema,$images) {
    global $row,$audit;
    if (isset($input['page'])) return ['results'=>[$row]];
    pdfGraphCheck(isset($input['cards']) && $role==='review' && count($images)===4,'Expected a visual comparison');
    $audit=base64_decode($images[3]['source']['data']);
    return ['results'=>[['index'=>0,'matches'=>true,'clean'=>true,'supported'=>true,
        'credit'=>['total'=>'','parts'=>[]],'responseCount'=>2,'evidence'=>'Compared both fields and the grid.']]];
}
$CFG['GEN']=['stem_worksheet_cheaper_key_file'=>'unused','stem_worksheet_sonnet'=>true];
StemStudioWorksheetModels::$active=true;
StemStudioWorksheetModels::$reviewsLeft=2;

stemStudioWorkspace(function($dir) {
    global $row,$audit;
    $pdf="$dir/synthetic.pdf";
    $content="0 G 0.4 w\n";
    for ($i=0;$i<10;$i++) for ($j=0;$j<6;$j++) $content.=(300+20*$i).' '.(300+20*$j)." 20 20 re\n";
    $content.="S\n1.5 w 300 420 m 300 300 l 500 300 l S\n300 300 m 380 380 l 440 380 l 500 320 l S\n";
    foreach (['Time','8:00','8:30','9:00','km','0','6'] as $i=>$word) {
        [$x,$y]=[[410,250],[290,280],[390,280],[490,280],[260,440],[278,297],[278,417]][$i];
        $content.="BT /F1 11 Tf $x $y Td ($word) Tj ET\n";
    }
    file_put_contents($pdf,studioVectorPage($content));
    $png=stemStudioPdfProcess(['/usr/bin/pdftoppm','-scale-to','1800','-singlefile','-png',$pdf],13000000);
    file_put_contents($file="$dir/scan.png",$png);
    $page=imagecreatefromstring($png);
    $box=[260,470,600,740];
    $row=['index'=>0,'label'=>'1','prompt'=>'Read the journey graph.','directions'=>'','parts'=>['Distance','Stopping time'],
        'kind'=>'schematic','settings'=>'','box'=>$box,'owner'=>0,'credit'=>['total'=>'','parts'=>[]],
        'responses'=>array_fill(0,2,['kind'=>'value','box'=>[]])];
    $original=stemStudioInventoryQuestion($row,1,'Synthetic',$page);
    $draft=stemStudioInventoryPage($file,1,'Synthetic',false,$pdf);
    $q=$draft['questions'][0];
    $d=$q['diagram'];
    pdfGraphCheck(($d['originalCrop']??null)===$original['diagram'] && $d['source']==='geometry-diagram' &&
        !$q['verified'] && !$q['answerVerified'] && !isset($q['approved']) &&
        $q['sourceCheck']['pageHash']===hash('sha256',$png),'Original, source check or approval changed');
    $drawing=json_decode($d['params']['diagram'],true);
    pdfGraphCheck(count($drawing['segments'])===23 && count($drawing['labels'])===7 &&
        in_array('8:30',array_column($drawing['labels'],'text'),true),'Grid, trace or printed label changed');
    pdfGraphCheck($audit===file_get_contents(__DIR__.'/../assessment/qimages/'.$d['id'].'.png'),
        'Comparison saw a different image');
    $bounds=stemStudioTaskCropBounds($page,$box);
    [$svg,$text,$words]=stemStudioPdfDrawingPage($pdf,1);
    $objects=(new StemStudioPdfDrawing($pdf,1))->read($svg,$text,array_values($bounds),[1800,1800],$page,1800,$words);
    foreach (['gap','duplicate','clip','dash','label','foreground'] as $case) {
        $broken=$objects;
        switch ($case) {
            case 'gap': array_splice($broken['paths'][0]['d'],0,5);break;
            case 'duplicate': array_splice($broken['paths'][0]['d'],0,5,array_slice($broken['paths'][0]['d'],5,5));break;
            case 'clip': $broken['paths'][0]['clip']=[1,1,100,100];break;
            case 'dash': $broken['paths'][0]['dash']=[3,4];break;
            case 'label': $broken['labels'][0]['text']='?';break;
            case 'foreground': array_pop($broken['paths']);break;
        }
        pdfGraphCheck(!(new StemStudioPdfGridGraph())->build($broken),'Unsafe translation of '.$case);
    }
    // Re-export the same figure using individually stroked grid lines.
    $lines="0 G 0.4 w\n";
    for ($x=300;$x<=500;$x+=20) $lines.="$x 300 m $x 420 l S\n";
    for ($y=420;$y>=300;$y-=20) $lines.="300 $y m 500 $y l\n";
    file_put_contents($pdf,studioVectorPage($lines.substr($content,strpos($content,"S\n1.5 w"))));
    $ruled=imagecreatefromstring(stemStudioPdfProcess(['/usr/bin/pdftoppm','-scale-to','1800','-singlefile','-png',$pdf],13000000));
    [$svg,$text,$words]=stemStudioPdfDrawingPage($pdf,1);
    $strokes=(new StemStudioPdfDrawing($pdf,1))->read($svg,$text,array_values($bounds),[1800,1800],$ruled,1800,$words);
    $spec=(new StemStudioPdfGridGraph())->build($strokes);
    $new=json_decode($spec['params']['diagram']??'null',true);
    pdfGraphCheck(count($new['segments']??[])===23 && $new['labels']===$drawing['labels'] &&
        $spec["params"]===$d["params"],'Individual strokes changed the grid or the trace');
    foreach (['short','diagonal','duplicate','late'] as $case) {
        $broken=$strokes;
        switch ($case) {
            case 'short': $broken['paths'][0]['d'][1][2]+=2;break;
            case 'diagonal': $broken['paths'][0]['d'][1][1]+=2;break;
            case 'duplicate': $broken['paths'][1]=$broken['paths'][0];break;
            case 'late': $broken['paths'][]=array_shift($broken['paths']);break;
        }
        pdfGraphCheck(!(new StemStudioPdfGridGraph())->build($broken),'Unsafe stroked grid '.$case);
    }
    file_put_contents($pdf,studioVectorPage($content));
    $other=$original;
    $other['diagram']['id']='studio-'.str_repeat('a',64);
    $cards=[$other,$original,$original];
    stemStudioInventoryPdfGraphs($cards,[$row,$row,$row],$pdf,1,$page);
    pdfGraphCheck($cards[0]===$other && $cards[1]['diagram']===$d && $cards[2]['diagram']===$d,
        'Mismatched crop or inconsistent shared rendering');
    foreach ([['approved'=>true],['verified'=>true],['answerSeal'=>'existing'],['sourceCheck'=>[]],['sourcePage'=>2]] as $change) {
        $cards=$before=[$change+$original];
        stemStudioInventoryPdfGraphs($cards,[$row],$pdf,1,$page);
        pdfGraphCheck($cards===$before,'Replaced existing or unrelated content');
    }
});
echo "PDF graph, independent image audit, original crop and unsupported paths passed.\n";
