<?php
require_once __DIR__.'/stemstudiovector.php';

// Some PDFs draw graph paper as hundreds of adjoining rectangles. Preserve
// the actual axes, trace, ticks and labels, including named stops and clock
// labels split into separate words. Never infer a value from the picture.
final class StemStudioPdfGridGraph {
    private array $nodes=[], $segments=[], $paths=[], $columns=[], $rows=[], $cells=[];

    private function point(array $xy): string {
        if (count($this->nodes)>=200) throw new InvalidArgumentException();
        $name='p'.count($this->nodes);
        $this->nodes[$name]=$xy;
        return $name;
    }

    // Poppler can report the same edge twice with a hundredth-pixel
    // difference. Merge only those duplicate boundaries, never missing cells.
    private function edge(array &$edges,float $value): int {
        foreach ($edges as $key=>$v) if (abs($v-$value)<=.03) return $key;
        $edges[]=$value;
        return count($edges)-1;
    }

    private function rectangles(array $d): bool {
        if (count($d)%5===1 && $d[count($d)-1]===$d[count($d)-6]) array_pop($d);
        if (count($d)%5) return false;
        foreach (array_chunk($d,5) as $cell) {
            if (implode('',array_column($cell,0))!=='MLLLZ' || count($this->cells)>=1600) return false;
            [[,$l,$t],[,$r,$y],[,$x,$b],[,$u,$v]]=$cell;
            if ($l!==$u || $r!==$x || $t!==$y || $b!==$v || abs($r-$l)<8 || abs($b-$t)<8) return false;
            if ($l>$r) [$l,$r]=[$r,$l];
            if ($t>$b) [$t,$b]=[$b,$t];
            $this->cells[]=[$this->edge($this->columns,$l),$this->edge($this->columns,$r),
                $this->edge($this->rows,$t),$this->edge($this->rows,$b)];
        }
        return true;
    }

    private function lattice(array $style): bool {
        $x=$this->columns;
        $y=$this->rows;
        asort($x);
        asort($y);
        $nx=count($x)-1;
        $ny=count($y)-1;
        if (min($nx,$ny)<4 || $nx*$ny!==count($this->cells) || $nx+$ny>70) return false;
        $ix=array_flip(array_keys($x));
        $iy=array_flip(array_keys($y));
        $seen=[];
        foreach ($this->cells as [$l,$r,$t,$b]) {
            if ($ix[$r]!==$ix[$l]+1 || $iy[$b]!==$iy[$t]+1 || isset($seen[$l][$t])) return false;
            $seen[$l][$t]=true;
        }
        foreach ($x as $v) $this->segments[]=['from'=>$this->point([$v,min($y)]),'to'=>$this->point([$v,max($y)])]+$style;
        foreach ($y as $v) $this->segments[]=['from'=>$this->point([min($x),$v]),'to'=>$this->point([max($x),$v])]+$style;
        return true;
    }

    // Other PDFs stroke each grid line once. Keep each original endpoint
    // and require both sets of lines to span the same complete rectangle.
    private function ruledGrid(array $lines): bool {
        $axes=[[],[]];
        foreach ($lines as [$a,$b]) {
            $axis=$a[1]===$b[1] ? 1 : 2;
            $other=3-$axis;
            if ($a[$axis]!==$b[$axis]) return false;
            $axes[$axis-1][]=[$a[$axis],min($a[$other],$b[$other]),max($a[$other],$b[$other])];
        }
        foreach ($axes as &$set) {
            if (count($set)<5) return false;
            sort($set);
        }
        unset($set);
        foreach ($axes as $i=>$set) {
            $cross=$axes[1-$i];
            $lo=$cross[0][0];
            $hi=end($cross)[0];
            foreach ($set as $j=>[$v,$start,$end]) {
                if (abs($lo-$start)>.03 || abs($hi-$end)>.03 ||
                    ($j && $v-$set[$j-1][0]<8)) return false;
            }
        }
        return true;
    }

    // A small solid axis arrowhead can be drawn as a closed polygon using
    // its original curve endpoints. Reject large or strongly curved fills.
    private function head(array $d,string $color): bool {
        if (implode('',array_column($d,0))!=='MCLCCC' || count($this->paths)>=2) return false;
        $vertices=[];
        foreach ($d as $cmd) {
            [$x,$y]=array_slice($cmd,-2);
            if ($cmd[0]==='C') {
                [$a,$b]=end($vertices);
                $len=hypot($x-$a,$y-$b);
                if ($len<1 || $len>20) return false;
                foreach ([1,3] as $k) {
                    $u=$cmd[$k]-$a;
                    $v=$cmd[$k+1]-$b;
                    $pos=($u*($x-$a)+$v*($y-$b))/$len;
                    if ($pos<0 || $pos>$len || abs($u*($y-$b)-$v*($x-$a))>$len) return false;
                }
            }
            $vertices[]=[$x,$y];
        }
        if (array_pop($vertices)!==$vertices[0]) return false;
        $ids=array_map($this->point(...),$vertices);
        $this->paths[]=['nodes'=>[...$ids,$ids[0]],'color'=>$color,'fill'=>$color,'width'=>.3];
        return true;
    }

    // Accept only checked objects returned by StemStudioPdfDrawing::read.
    public function build(array $drawing): ?array {
        $width=$drawing['width'];
        $height=$drawing['height'];
        if (min($width,$height)<240 || max($width,$height)>1500 || count($drawing['labels'])<4) return null;
        $grid=null;
        $trace=false;
        $lines=[];
        foreach ($drawing['paths'] as $p) {
            if (array_diff(array_keys($p),['d','fill','stroke','lineWidth','cap','join','rule','miterLimit'])) return null;
            $d=$p['d'];
            if ($p['fill']!==null) {
                if (!$grid || $p['stroke']!==null || !$this->head($d,$p['fill'])) return null;
                continue;
            }
            if (!$p['stroke'] || $p['lineWidth']<.4 || $p['lineWidth']>5) return null;
            $style=['color'=>$p['stroke'],'width'=>$p['lineWidth']];
            $ops=implode('',array_column($d,0));
            if (str_starts_with($ops,'MLLLZ')) {
                if ($lines || $this->segments || $this->paths || ($grid && $style!==$grid) || !$this->rectangles($d)) return null;
                $grid=$style;
                continue;
            }
            if (!$this->cells && !$this->paths && (!$grid || $style===$grid) && preg_match('/^(?:ML)+$/D',$ops)) {
                if ($this->segments || count($lines)+count($d)/2>72) return null;
                array_push($lines,...array_chunk($d,2));
                $grid=$style;
                continue;
            }
            if (!$grid || $style['width']<=$grid['width'] || !preg_match('/^(?:ML+)+$/D',$ops)) return null;
            foreach ($d as [$op,$x,$y]) {
                $id=$this->point([$x,$y]);
                if ($op==='L') {
                    [$u,$v]=$this->nodes[$last];
                    if (abs($x-$u)>2 && abs($y-$v)>2) $trace=true;
                    $this->segments[]=['from'=>$last,'to'=>$id]+$style;
                }
                $last=$id;
            }
        }
        $foreground=$this->segments;
        $this->segments=[];
        if (!$trace) return null;
        if ($lines) {
            if ($this->cells || !$this->ruledGrid($lines)) return null;
            foreach ($lines as [$a,$b]) {
                if ($a[1]>$b[1] || $a[2]>$b[2]) [$a,$b]=[$b,$a];
                $this->segments[]=['from'=>$this->point(array_slice($a,1)),'to'=>$this->point(array_slice($b,1))]+$grid;
            }
        } elseif (!$this->lattice($grid)) return null;
        $segments=[...$this->segments,...$foreground];
        $labels=[];
        foreach ($drawing['labels'] as $word) {
            if (array_diff(array_keys($word),['text','x','y','width','height','color']) ||
                !preg_match("~^[a-zA-Z0-9:()'./+%−-]+$~uD",$word['text'])) return null;
            $size=round(.85*$word['height']);
            if ($size<12 || $size>36) return null;
            $labels[]=['text'=>$word['text'],'at'=>[$word['x'],round($word['y']+.3*$word['height'],2)],
                'size'=>$size,'color'=>$word['color']];
        }
        $diagram=json_encode(['nodes'=>$this->nodes,'segments'=>$segments,'paths'=>$this->paths,'labels'=>$labels],
            JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        if (strlen($diagram)>24000) return null;
        return ['id'=>'geometry-diagram','params'=>compact('width','height','diagram')+['font'=>'Sans']];
    }
}

// Run only on new inventory crops, before the independent page comparison.
// An unsupported trace or a failed render must leave the original untouched.
// A repair pass can still return to the source if the reviewer objects.
function stemStudioInventoryPdfGraphs(array &$questions,array $rows,string $pdf,int $page,GdImage $image): void {
    if (!is_file($pdf) || max(imagesx($image),imagesy($image))!==1800) return;
    $cache=[];
    $source=null;
    $end=hrtime(true)+6000000000;
    $room=240000;
    foreach ($questions as $i=>$q) {
        $d=$q['diagram']??null;
        if (!is_array($d) || array_diff(array_keys($d),['id','alt']) || !stemStudioResponseCropId($q) ||
            !in_array($rows[$i]['kind']??null,['line-graph','schematic'],true) ||
            ($q['sourcePage']??null)!==$page || empty($q['worksheetImport']) || !empty($q['approved']) ||
            !empty($q['verified']) || !empty($q['answerVerified']) || isset($q['sourceCheck']) ||
            isset($q['answerSeal']) || isset($q['qid']) || stemStudioResponseSpaces($q)!==[] ||
            !preg_match('/\b(?:graph|journey|speed|distance|velocity|time)\b/i',
                $q['prompt']."\n".implode("\n",array_column($q['parts']??[],'prompt')))) continue;
        $box=$q['responseLayout']['figureBox']??[];
        $bounds=stemStudioTaskCropBounds($image,$box);
        if (!$bounds || min($bounds['width'],$bounds['height'])<240) continue;
        $key=$d['id'].':'.implode(',',$box);
        if (!array_key_exists($key,$cache)) {
            if (count($cache)>=4 || hrtime(true)>$end) continue;
            $cache[$key]=null;
            try {
                $crop=stemStudioTaskCrop($image,$box);
                if (!$crop || $d['id']!=='studio-'.hash('sha256',stemStudioEncodePng($crop))) continue;
                $source??=stemStudioPdfDrawingPage($pdf,$page);
                $drawing=(new StemStudioPdfDrawing($pdf,$page))->read($source[0],$source[1],array_values($bounds),
                    [imagesx($image),imagesy($image)],$image,1800,$source[2]);
                $spec=(new StemStudioPdfGridGraph())->build($drawing);
                if (!$spec) continue;
                $png=stemStudioRenderPng($spec);
                if (!($size=getimagesizefromstring($png))) continue;
                [$w,$h]=$size;
                if (abs($w*$bounds['height']-$h*$bounds['width'])>max($w,$h)) continue;
                $cache[$key]=['id'=>stemStudioSaveImage($png),'source'=>$spec['id'],'params'=>$spec['params']];
            } catch (InvalidArgumentException | RuntimeException | JsonException | ValueError $e) {
                if (!$source) return;
                continue;
            }
        }
        if (!$cache[$key] || $cache[$key]['id']===$d['id']) continue;
        $size=strlen(json_encode($cache[$key]));
        if ($size>$room) continue;
        $room-=$size;
        $questions[$i]['diagram']=$cache[$key]+['alt'=>$d['alt'],'originalCrop'=>$d];
    }
}
