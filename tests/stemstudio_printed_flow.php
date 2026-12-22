<?php
// Run in the disposable native image store with GD and FreeType.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/worksheetreadingreview.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function flowExpect(bool $test,string $reason): void {
    global $checks;
    ++$checks;
    if (!$test) throw new LogicException($reason);
}
function flowGraphic(bool $reverse,bool $vertical,bool $hollow,bool $duplicate=false): GdImage {
    $font=__DIR__.'/../katex/fonts/KaTeX_SansSerif-Regular.ttf';
    $page=imagecreatetruecolor($vertical?220:940,$vertical?630:200);
    imagefill($page,0,0,0xffffff);
    foreach (['Port','Gate','Mall',$duplicate?'Port':'Fork'] as $i=>$label) {
        [$x,$y]=$vertical?[34,34+160*$i]:[30+240*$i,62];
        imagerectangle($page,$x,$y,$x+150,$y+70,0x1c3324);
        $box=imagettfbbox(25,0,$font,$label);
        imagettftext($page,25,0,$x+75-intdiv($box[2]+$box[0],2),$y+35-intdiv($box[1]+$box[7],2),0x112222,$font,$label);
        if ($i===3) break;
        $point=static function(int $along,int $side)use($x,$y,$reverse,$vertical) {
            if ($reverse) $along=90-$along;
            return $vertical?[$x+75+$side,$y+70+$along]:[$x+150+$along,$y+35+$side];
        };
        $stroke=static function(int $a,int $s,int $b,int $t)use($page,$point) {
            [$x,$y]=$point($a,$s);
            [$u,$v]=$point($b,$t);
            imageline($page,$x,$y,$u,$v,0x0a2031);
        };
        imagesetthickness($page,3);
        $stroke(6,0,83,0);
        if ($hollow) {
            $stroke(64,-10,83,0);
            $stroke(64,10,83,0);
        } else imagefilledpolygon($page,[...$point(64,-11),...$point(64,11),...$point(83,0)],0x0a2031);
        imagesetthickness($page,1);
    }
    return $page;
}
function flowCard(GdImage $im,string $from,string $to,string $hash): array {
    $credit=['total'=>'5','parts'=>['2','3']];
    $source=['kind'=>'schematic','label'=>'F','settings'=>'','owner'=>0,'directions'=>'','box'=>[0,0,1000,1000],
        'prompt'=>'Follow the arrows. Study the flow diagram. Water travels once through each station. Arrows show the direction of flow.',
        'parts'=>['(a) Station where water enters the system: ___','(b) Station where water exits the system: ___'],
        'responses'=>[['kind'=>'label','box'=>[]],['kind'=>'label','box'=>[]]],'credit'=>$credit];
    $item=stemStudioInventoryQuestion($source,1,'Flow through stations',$im);
    stemStudioApplyPrintedCredit($item,$source,['credit'=>$credit]);
    $item['sourceCheck']=['version'=>1,'pageHash'=>$hash];
    stemStudioApplyFieldKeys($item,['type'=>'multipart','answer'=>'','fields'=>[
        ['field'=>1,'type'=>'label','answer'=>$from],['field'=>2,'type'=>'label','answer'=>$to]
    ]],stemStudioPendingFields($item));
    stemStudioRecordCheck($item,'fields');
    return $item;
}
function flowTestPage(GdImage $page,callable $test): void {
    $file=tempnam(sys_get_temp_dir(),'flow-check-');
    try {
        if (!imagepng($page,$file)) throw new RuntimeException('Cannot save disposable picture');
        $test($file,hash_file('sha256',$file));
    } finally {
        unlink($file);
    }
}
$bool=[false,true];
foreach ($bool as $reverse) foreach ($bool as $vertical) foreach ($bool as $hollow) {
    $im=flowGraphic($reverse,$vertical,$hollow);
    $b=['x'=>0,'y'=>0,'width'=>imagesx($im),'height'=>imagesy($im)];
    $g=stemStudioArrowGeometry($im,$b);
    flowExpect($g && count($g['boxes'])===4,'Missing diagram');
    $links=stemStudioFlowConnections($im,$b,$g);
    flowExpect($links && array_values($links['out'])===($reverse?[0,1,2]:[1,2,3]),'Arrow direction');
    $words=stemStudioFlowLocations($im,$g['boxes'],['Port','Gate','Fork']);
    flowExpect($words===['Port'=>0,'Gate'=>1,'Fork'=>3],'Misread label positions');
    [$first,$last]=$reverse?['Fork','Port']:['Port','Fork'];
    flowTestPage($im,static function($path,$hash)use($im,$first,$last,$reverse,$hollow,$vertical,$b) {
        global $DBH;
        $correct=flowCard($im,$first,$last,$hash);
        $wrong=flowCard($im,$last,$first,$hash);
        flowExpect(!empty($wrong['verified']) && count(stemStudioFlowClaims($wrong))===2,'Fresh contradictory receipt');
        $items=[$correct,$wrong,$correct];
        stemStudioReviewSourceReadings($items,[1=>$path]);
        flowExpect($items[0]===$correct && $items[2]===$correct,'Adjacent correct answer changed');
        $held=$items[1];
        flowExpect(empty($held['verified']) && empty($held['answerVerified']) && !isset($held['sourceCheck'],$held['answerSeal']) &&
            str_contains($held['sourceWarning']??'','different label'),'Swapped endpoints retained');
        flowExpect($held['parts']===$wrong['parts'] && $held['diagram']===$wrong['diagram'] && $held['points']===5,
            'Reading check rewrote the source, weights or answers');
        $keep=[];
        foreach ([['approved'=>true],['qid'=>49],['sourceCheck'=>null],['sourcePage'=>3],['worksheetImport'=>false],
            ['sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('2',64)]],
            ['diagram'=>['id'=>'studio-'.str_repeat('8',64),'alt'=>'Copy']],
            ['diagram'=>['source'=>'manual','originalCrop'=>$wrong['diagram']]+$wrong['diagram']]] as $other)
            $keep[]=$other+$wrong;
        $before=$keep;
        stemStudioReviewSourceReadings($keep,[1=>$path]);
        flowExpect($keep===$before,'Touched unrelated, revised or teacher-approved cards');
        $food=$correct;
        $food['prompt']='Study the food web. Arrows go from food to consumer. Write a name in each blank.';
        $foods=$reverse?['Fork','Mall','Gate']:['Port','Gate','Mall'];
        $food['parts'][0]['prompt']='Direct consumer of '.$foods[0].': ___';
        $food['parts'][0]['blankanswer']=$foods[1];
        $food['parts'][1]['prompt']='Direct source of food for '.$foods[2].': ___';
        $food['parts'][1]['blankanswer']=$foods[1];
        $claims=stemStudioFlowClaims($food);
        flowExpect(count($claims)===2,'Explicit feeding convention');
        $copy=$food;
        stemStudioReviewFlowAnswers($copy,$im,$b,$claims);
        flowExpect($copy===$food,'Correct feeding links');
        $copy['parts'][0]['blankanswer']=$foods[2];
        stemStudioReviewFlowAnswers($copy,$im,$b,stemStudioFlowClaims($copy));
        flowExpect(!isset($copy['answerSeal']),'Indirect consumer accepted');
        if ($reverse || $hollow || $vertical) return;
        foreach (['Draw a food web. Arrows point from food to consumer.',
            'Study the food web. Arrows point from consumer to food.',
            'Study the food web. Arrows point from food to consumer except for decomposers.',
            'Study the food web. Arrows point from food to consumer. The drawing may be blank.'] as $text) {
            $copy=$food;
            $copy['prompt']=$text;
            flowExpect(!stemStudioFlowClaims($copy),'Assumed an ambiguous relationship');
        }
        $copy=$food;
        $copy['parts'][0]['blankalt1']='Gate';
        $copy['parts'][1]['blankanswer']='Lake trout';
        flowExpect(!stemStudioFlowClaims($copy),'Alternative or multiword name');
        $normalize=static fn($q)=>stemStudioNormalizeDraft(json_decode(json_encode(['questions'=>[$q]],JSON_THROW_ON_ERROR),true));
        $gate=static fn($q)=>stemStudioCheckDraft($DBH,$normalize($q),true)[0];
        flowExpect(isset($gate($held)['error']),'Reopened conflicting answer was ready');
        $held['parts']=$correct['parts'];
        flowExpect(isset($gate($held)['error']),'Editing silently approved the answer');
        $held['approved']=true;
        $again=$normalize($held)['questions'][0];
        flowExpect(!isset($gate($again)['error']),'Teacher could not resolve the review');
        $score=static fn($a,$b)=>stemStudioTrial($DBH,$again,['qn1000'=>$a,'qn1001'=>$b],true)['parts'];
        flowExpect(array_column($score('Port','Fork'),'credit')===[1.,1.] &&
            array_column($score('Fork','Port'),'credit')===[0.,0.] &&
            array_column($score('Port','Gate'),'credit')===[1.,0.] &&
            array_map('floatval',array_column($score('Port','Gate'),'points'))===[2.,3.],
            'Corrected native score or teacher weights changed');
    });
}
$im=flowGraphic(false,false,false,true);
$boxes=stemStudioArrowGeometry($im,['x'=>0,'y'=>0,'width'=>940,'height'=>200])['boxes'];
flowExpect(stemStudioFlowLocations($im,$boxes,['Port'])===null,'Used repeated label');
flowExpect(stemStudioFlowLocations($im,$boxes,['Port','123'])===null,'Untrusted word');
$plot=['type'=>'multipart','prompt'=>'Read the plot. Each dot records one score.',
    'parts'=>[['prompt'=>'Most common score: ___'],['prompt'=>'Count at zero: ___']],
    'responseLayout'=>['owner'=>0,'fields'=>[['kind'=>'value'],['kind'=>'value']]]];
flowExpect(stemStudioPrintedMarkDemand($plot)==='plot','Zero tick confused with no data');
$im=imagecreatetruecolor(600,380);
imagefill($im,0,0,0xffffff);
imagerectangle($im,4,4,595,375,0x151515);
imagefilledrectangle($im,30,248,568,250,0);
for ($x=50;$x<=550;$x+=100) imagefilledrectangle($im,$x-1,240,$x+1,258,0);
imagesetpixel($im,153,246,0xf5f5f5);
$b=['x'=>0,'y'=>0,'width'=>600,'height'=>380];
flowExpect(stemStudioBarePlot($im,$b),'Framed scale or isolated tick halo');
imageellipse($im,151,220,6,6,0xeeeeee);
flowExpect(!stemStudioBarePlot($im,$b),'Faint observation discarded');
// A bent path has no global reading direction. Form the stations and
// arrows independently of both their extraction geometry and the answers.
function flowBends(bool $backward,bool $flip,string $defect=''): GdImage {
    $page=imagecreatetruecolor(1140,620);
    imagefill($page,0,0,0xffffff);
    $font=__DIR__.'/../katex/fonts/KaTeX_SansSerif-Bold.ttf';
    $nodes=[[142,434],[424,150],[717,388],[1001,193]];
    foreach (['Salt','Lake','Silo',$defect==='same'?'Salt':'Dock'] as $i=>$label) {
        [$x,$y]=$nodes[$i];
        if ($flip) $nodes[$i][0]=$x=1140-$x;
        imagefilledellipse($page,$x,$y,209,133,0x174368);
        imagefilledellipse($page,$x,$y,199,123,0xeef7fc);
        $bb=imagettfbbox(20,0,$font,$label);
        imagettftext($page,20,0,$x-intdiv($bb[0]+$bb[2],2),$y-intdiv($bb[1]+$bb[7],2),0x142334,$font,$label);
    }
    for ($i=1;$i<4;$i++) {
        if ($i===2 && $defect==='absent') continue;
        [$x,$y]=$nodes[$i-1];
        [$u,$v]=$nodes[$i];
        $d=hypot($u-$x,$v-$y);
        $a=($u-$x)/$d;
        $b=($v-$y)/$d;
        $p=static function(float $t,float $s=0)use($x,$y,$d,$a,$b,$backward) {
            if ($backward) $t=$d-$t;
            return [(int)round($x+$t*$a-$s*$b),(int)round($y+$t*$b+$s*$a)];
        };
        imagefilledpolygon($page,[...$p(104,2),...$p($d-104,2),...$p($d-104,-2),...$p(104,-2)],0x213c2e);
        if ($i!==2 || $defect!=='plain')
            imagefilledpolygon($page,[...$p($d-132,-13),...$p($d-132,13),...$p($d-104)],0x213c2e);
        if ($i===2 && $defect==='both')
            imagefilledpolygon($page,[...$p(132,-13),...$p(132,13),...$p(104)],0x213c2e);
    }
    if ($defect==='gap') imagefilledrectangle($page,125,363,155,383,0xffffff);
    if ($defect==='extra') imagefilledellipse($page,300,135,16,16,0);
    return $page;
}
foreach ($bool as $reverse) foreach ($bool as $flip) {
    $im=flowBends($reverse,$flip);
    flowTestPage($im,static function($path,$hash)use($im,$reverse,$flip) {
        [$head,$tail]=$reverse?['Dock','Salt']:['Salt','Dock'];
        $ok=flowCard($im,$head,$tail,$hash);
        $ok['prompt']='Study diagram Y3. Follow the arrows to identify the stations.';
        $ok['parts'][0]['prompt']='(a) First station: ___';
        $ok['parts'][1]['prompt']='(b) Last station: ___';
        $bad=$ok;
        $bad['parts'][0]['blankanswer']=$tail;
        $bad['parts'][1]['blankanswer']=$head;
        $rows=[$ok,$bad];
        stemStudioReviewSourceReadings($rows,[1=>$path]);
        flowExpect(count(stemStudioFlowClaims($ok))===2,"Path request $reverse/$flip");
        flowExpect($rows[0]===$ok,"Correct oval path $reverse/$flip");
        flowExpect(str_contains($rows[1]['sourceWarning']??'','different label') && empty($rows[1]['verified']) &&
            $rows[1]['parts']===$bad['parts'],'Read order used as arrow direction');
    });
}
foreach (['absent','both','plain','gap','extra','same'] as $defect) {
    $im=flowBends(false,false,$defect);
    flowTestPage($im,static function($path,$hash)use($im,$defect) {
        $card=flowCard($im,'Salt','Dock',$hash);
        $rows=[$card];
        stemStudioReviewSourceReadings($rows,[1=>$path]);
        flowExpect(empty($rows[0]['verified']) && !isset($rows[0]['answerSeal']) &&
            $rows[0]['diagram']===$card['diagram'],'Unexplained oval path released: '.$defect);
    });
}
$im=flowGraphic(false,false,false);
flowTestPage($im,static function($path,$hash)use($im) {
    $item=flowCard($im,'Port','Fork',$hash);
    $item['prompt']='Read diagram M. Where two names are shown, either is acceptable.';
    $items=[$item];
    stemStudioReviewSourceReadings($items,[1=>$path]);
    flowExpect(str_contains($items[0]['sourceWarning']??'','1, 2') && empty($items[0]['verified']) &&
        $items[0]['parts']===$item['parts'],'Missing printed aliases passed unchecked');
    $item['parts'][0]['blankalt1']='Port';
    $item['parts'][1]['blankalt2']='Junction';
    flowExpect(stemStudioMissingPrintedNames($item)===[1],'Repeated name counted twice');
    $item['parts'][0]['blankalt1']='Harbor';
    $items=[$item];
    stemStudioReviewSourceReadings($items,[1=>$path]);
    flowExpect($items===[$item],'Supplied alternatives changed');
    $item=flowCard($im,'Port','Fork',$hash);
    $item['prompt']='Enter one word per blank.';
    flowExpect(!stemStudioMissingPrintedNames($item),'One word needs only one name');
    $item['parts'][1]['prompt']='Last station. You can use either printed name.';
    flowExpect(stemStudioMissingPrintedNames($item)===[2],'Part-level alias was lost');
    $item['parts'][1]['prompt']='Do not use either name on the second diagram.';
    flowExpect(!stemStudioMissingPrintedNames($item),'Negated choice demanded aliases');
});
echo "$checks printed direction, label, diagram recovery and native grading checks passed.\n";
