<?php
require_once __DIR__.'/stemstudiovector.php';

// Four line drawings printed as choices in a two-by-two grid. A shared
// editable panel keeps the printed letters attached to their drawings
// when the student's radio buttons are shuffled. No answer is inferred.
function stemStudioChoicePanel(string $pdf,int $page,string $text,string $scan): ?string {
    if (!preg_match('/^\h*A\.\h{3,}B\.\s+C\.\h{3,}D\.\h*$/mu',$text) ||
        !is_executable('/usr/bin/pdftocairo')) return null;
    try {
        $range=['-f',(string)$page,'-l',(string)$page];
        $svg=stemStudioPdfProcess(['/usr/bin/pdftocairo','-svg',...$range,$pdf,'-'],5000000);
        $bbox=stemStudioPdfProcess(['/usr/bin/pdftotext','-bbox',...$range,$pdf,'-'],262144);
        [$canvas,$paths,$words]=StemStudioPdfDrawing::linework($svg,$bbox);
        if (!($image=@imagecreatefrompng($scan))) return null;
        $panels=[];
        foreach ($words as $word) {
            if ($word[0]!=='A.') continue;
            $panel=stemStudioMeasurePanel($image,$word,$canvas,$paths,$words);
            if ($panel) $panels[]=$panel;
        }
        if (count($panels)!==1) return null;
        $data=json_encode($panels[0],JSON_THROW_ON_ERROR);
        return strlen($data)<=24000?$data:null;
    } catch (RuntimeException | InvalidArgumentException | JsonException | ValueError $e) {
        return null;
    }
}

// A round-ended black stroke consists of two parallel edges and two
// semicircles. A wedge, a curve, a symbol or a fill needs normal redraw.
function stemStudioPanelStroke(array $path): ?array {
    $d=$path['d'];
    if ($path['fill']!=='#000000' || $path['stroke']!==null ||
        !in_array(implode('',array_column($d,0)),['MLCCLCCZ','MLCCLCCZM'],true)) return null;
    $mid=static fn($p,$q)=>[($p[0]+$q[0])/2,($p[1]+$q[1])/2];
    $dist=static fn($p,$q)=>hypot($p[0]-$q[0],$p[1]-$q[1]);
    $v=array_map(static fn($p)=>array_slice($p,-2),$d);
    $a=$mid($v[0],$v[4]);
    $b=$mid($v[1],$v[3]);
    $width=$dist($v[0],$v[4]);
    $length=$dist($a,$b);
    if ($width<1.0 || $width>5 || $length<6*$width || $length>145 ||
        $dist($v[6],$v[0])>.08 || (isset($v[8]) && $dist($v[8],$v[0])>.08) ||
        abs($dist($v[1],$v[3])-$width)>.12 ||
        abs($dist($v[0],$v[3])-$dist($v[4],$v[1]))>.18 ||
        abs($dist($v[0],$v[1])-$dist($v[3],$v[4]))>.16) return null;
    foreach ([2=>$b,3=>$b,5=>$a,6=>$a] as $j=>$tip) {
        foreach (array_chunk(array_slice($d[$j],1),2) as $p)
            if ($dist($tip,$p)>$width*.68) return null;
        if (abs($dist($tip,$v[$j])-$width/2)>.15) return null;
    }
    return [$a,$b,$width];
}

function stemStudioMeasurePanel(GdImage $image,array $a,array $canvas,array $paths,array $words): ?array {
    [$w,$h]=$canvas;
    if ($w<1 || $h<1 || max($w,$h)!==2000 || count($paths)>1500 ||
        abs($w*.9-imagesx($image))>1.5 || abs($h*.9-imagesy($image))>1.5) return null;
    $top=$a[2]-5;
    $bottom=$h;
    $previous=null;
    foreach ($words as $word) {
        if (!preg_match('/^\d{1,3}[.)]$/D',$word[0]) || abs($word[1]-$a[1])>16) continue;
        if ($word[2]<$top && (!$previous || $word[2]>$previous[2])) $previous=$word;
        if ($word[2]>$a[2]) $bottom=min($bottom,$word[2]-3);
    }
    if (!$previous || $a[2]-$previous[2]>140 || $bottom-$top>500 || $bottom-$top<78) return null;
    $labels=[];
    foreach ($words as $word) {
        if ($word[4]<$top || $word[2]>=$bottom) continue;
        if (!in_array($word[0],['A.','B.','C.','D.'],true) || isset($labels[$word[0]])) return null;
        $labels[$word[0]]=$word;
    }
    if (count($labels)!==4) return null;
    $b=$labels['B.'];
    $c=$labels['C.'];
    $d=$labels['D.'];
    if ($b[1]-$a[1]<120 || $c[2]-$a[2]<45 ||
        max(abs($a[2]-$b[2]),abs($c[2]-$d[2]),abs($a[1]-$c[1]),abs($b[1]-$d[1]))>4) return null;
    $split=$c[2]-5;
    $letters=[$a,$b,$c,$d];
    $groups=[[],[],[],[]];
    $right=$b[3];
    $ymax=$d[4];
    foreach ($paths as $path) {
        $ys=[];
        foreach ($path['d'] as $cmd) for ($i=2;$i<count($cmd);$i+=2) $ys[]=$cmd[$i];
        if (!$ys || max($ys)<$top || min($ys)>$bottom) continue;
        if (min($ys)<$top || max($ys)>$bottom || (min($ys)<$split && max($ys)>=$split) ||
            !($stroke=stemStudioPanelStroke($path))) return null;
        $i=(min($ys)>=$split?2:0)+($stroke[0][0]>$b[3]?1:0);
        foreach ([$stroke[0],$stroke[1]] as [$x,$y]) {
            if ($x<$letters[$i][3]+5 || $x>=($i%2?$w:$b[1])-6) return null;
            $right=max($right,$x);
            $ymax=max($ymax,$y);
        }
        $groups[$i][]=$stroke;
    }
    $counts=array_map('count',$groups);
    if (min($counts)<2 || max($counts)>28 || array_sum($counts)>80) return null;
    $box=[(int)round($top/2),(int)floor(($a[1]-10)*1000/$w),
        (int)ceil(($ymax+7)/2),(int)ceil(($right+9)*1000/$w)];
    if (min($box)<0 || max($box)>1000 || $box[2]*2>$bottom || $box[3]-$box[1]>880) return null;
    return stemStudioPanelDiagram($image,$w,$box,$groups,$letters,rtrim($previous[0],'.)'));
}

// Check both directions. Each visible mark in the panel must belong
// to a supplied stroke or letter, and every stroke must have ink along
// its length. PDF text and vector paths alone cannot prove visibility.
function stemStudioPanelDiagram(GdImage $image,int $w,array $box,array $groups,array $letters,string $number): ?array {
    [$y0,$x0,$y1,$x1]=[$box[0]*2,$box[1]*$w/1000,$box[2]*2,$box[3]*$w/1000];
    $left=(int)floor($x0*.9);
    $top=(int)floor($y0*.9);
    $width=(int)ceil($x1*.9)-$left;
    $height=(int)ceil($y1*.9)-$top;
    if ($left<0 || $top<0 || $left+$width>imagesx($image) || $top+$height>imagesy($image) ||
        $width<120 || $width>1300 || $height<60 || $height>500) return null;
    $mask=imagecreatetruecolor($width,$height);
    $at=static fn($p)=>[(int)floor($p[0]*.9)-$left,(int)floor($p[1]*.9)-$top];
    $ink=static function (int $x,int $y) use ($image,$left,$top,$width,$height): bool {
        if ($x<0 || $x>=$width || $y<0 || $y>=$height) return false;
        $color=imagecolorat($image,$x+$left,$y+$top);
        if (!imageistruecolor($image)) {
            $rgb=imagecolorsforindex($image,$color);
            return max($rgb['red'],$rgb['green'],$rgb['blue'])<170;
        }
        return max(($color>>16)&255,($color>>8)&255,$color&255)<170;
    };
    $nodes=$segments=$labels=$regions=[];
    $pad=22;
    $point=static fn($p)=>[round($p[0]-$x0+$pad,2),round($p[1]-$y0+$pad,2)];
    foreach ($letters as $i=>[$label,$l,$t,$r,$b]) {
        [$x,$y]=$at([$l,$t]);
        [$xx,$yy]=$at([$r,$b]);
        $dark=0;
        for ($u=$x;$u<=$xx;$u++) for ($v=$y;$v<=$yy;$v++) if ($ink($u,$v)) ++$dark;
        if ($dark<18) return null;
        imagefilledrectangle($mask,$x-2,$y-4,$xx+2,$yy+4,1);
        $labels[]=['text'=>$label,'at'=>$point([($l+$r)/2,($t+$b)/2]),'size'=>23];
        $xs=$ys=[];
        $first=count($nodes);
        foreach ($groups[$i] as [$u,$v,$pen]) {
            $names=[];
            foreach ([$u,$v] as $p) {
                $xs[]=$p[0];
                $ys[]=$p[1];
                $xy=$point($p);
                // Merge coincident ends into one editable vertex.
                $node=null;
                for ($j=$first;$j<count($nodes);$j++) {
                    $q=$nodes['v'.$j];
                    if (hypot($q[0]-$xy[0],$q[1]-$xy[1])<.45) {$node='v'.$j;break;}
                }
                if (!$node) {
                    $node='v'.count($nodes);
                    $nodes[$node]=$xy;
                }
                $names[]=$node;
            }
            $segments[]=['from'=>$names[0],'to'=>$names[1],'width'=>round($pen,2)];
            [$x,$y]=$at($u);
            [$xx,$yy]=$at($v);
            imagesetthickness($mask,(int)ceil($pen)+4);
            imageline($mask,$x,$y,$xx,$yy,1);
            foreach ([[$x,$y],[$xx,$yy]] as [$cx,$cy]) imagefilledellipse($mask,$cx,$cy,8,8,1);
            $steps=max(abs($x-$xx),abs($y-$yy));
            if ($steps<4) return null;
            for ($k=0;$k<=$steps;$k++) {
                $mx=(int)round($x+($xx-$x)*$k/$steps);
                $my=(int)round($y+($yy-$y)*$k/$steps);
                $seen=false;
                for ($sx=$mx-1;$sx<=$mx+1;$sx++) for ($sy=$my-1;$sy<=$my+1;$sy++)
                    if ($ink($sx,$sy)) {$seen=true;break 2;}
                if (!$seen) return null;
            }
        }
        $regions[]=[(int)floor(min($ys)/2),(int)floor(min($xs)*1000/$w),
            (int)ceil(max($ys)/2),(int)ceil(max($xs)*1000/$w)];
    }
    for ($v=0;$v<$height;$v++) for ($u=0;$u<$width;$u++) {
        if (!$ink($u,$v)) continue;
        if (!$u || !$v || $u===$width-1 || $v===$height-1 || !imagecolorat($mask,$u,$v)) return null;
    }
    $params=['diagram'=>json_encode(compact('nodes','segments','labels'),JSON_THROW_ON_ERROR),
        'width'=>(int)ceil($x1-$x0+2*$pad),'height'=>(int)ceil($y1-$y0+2*$pad),'font'=>'Sans'];
    return compact('number','box','regions','params');
}
