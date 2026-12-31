<?php
require_once __DIR__.'/stemstudiopdf.php';
require_once __DIR__.'/stemstudiovectordots.php';
require_once __DIR__.'/stemstudiovectorsamples.php';
require_once __DIR__.'/stemstudiovectormarkers.php';
require_once __DIR__.'/stemstudiovectorpaper.php';

// Extract a drawing from the page that the teacher selected. Poppler's
// intermediate SVG and text never enter the draft or the browser. The only
// output is a bounded list of numeric path commands, paint and word boxes.
final class StemStudioPdfDrawing {
    use StemStudioPdfDots;
    use StemStudioPdfMarkerRuns;
    use StemStudioPdfGraphPaper;
    private const NUMBER = '[-+]?(?:\d+(?:\.\d*)?|\.\d+)(?:[Ee][-+]?\d+)?';
    private const IDENTITY = [1,0,0,1,0,0];
    private array $paths = [];
    private array $labels = [];
    private array $glyphs = [];
    private array $glyphDefinitions = [];
    private array $inkBounds = [];
    private array $paintBounds = [];
    private array $strokeRadii = [];
    private array $clips = [];
    private array $marginRefs = [];
    private bool $hasMarginRules = false;
    private bool $whitePaper = false;
    private bool $extraPaper = false;
    private ?int $backing = null;
    private int $commands = 0;
    private int $dashBudget = 120000;
    private int $checks = 0;
    private int $pixelBudget = 2000000;
    private ?GdImage $raster = null;
    private float $scaleX;
    private float $scaleY;
    private float $svgLeft=0;
    private float $svgTop=0;
    private int $x;
    private int $y;
    private int $width;
    private int $height;
    private array $smallGlyphs = [];

    private int $pathLimit=400;

    public function __construct(private string $pdf='',private int $page=0) {}

    private static function unsupported(): never {
        throw new InvalidArgumentException(_('This area uses drawing features that Studio cannot edit. Try selecting just the diagram or use the image crop.'));
    }

    private static function limit(): never {
        throw new InvalidArgumentException(_('This drawing is too complex to edit here. Choose a smaller area or use the image crop.'));
    }

    private static function xml(string $data): DOMElement {
        // pdftotext -bbox includes a fixed XHTML public doctype. There
        // is no need to read a DTD, resolve entities or follow references.
        $data = preg_replace('~^<!DOCTYPE html PUBLIC "[^"]+" "[^"]+">\s*~D', '', $data, 1);
        if (stripos($data, '<!DOCTYPE') !== false || stripos($data, '<!ENTITY') !== false) self::unsupported();
        $doc = new DOMDocument();
        if (!$doc->loadXML($data, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NOBLANKS) ||
            !$doc->documentElement) self::unsupported();
        if ($doc->getElementsByTagName('*')->length > 30000) self::limit();
        return $doc->documentElement;
    }

    private static function num(string $s): float {
        if (strlen($s)>32 || !preg_match('~^'.self::NUMBER.'$~D', $s) || abs((float)$s)>1000000) self::unsupported();
        return (float)$s;
    }

    private static function matrix(DOMElement $node): array {
        $text=$node->getAttribute('transform');
        if ($text==='') return self::IDENTITY;
        if (!preg_match('/^matrix\(([^()]{1,200})\)$/D',$text,$m)) self::unsupported();
        $parts=preg_split('/[\s,]+/',trim($m[1]));
        if (count($parts)!==6) self::unsupported();
        return array_map([self::class,'num'],$parts);
    }

    private static function color(string $s): ?string {
        if ($s==='none') return null;
        if (preg_match('/^#[0-9a-f]{6}$/iD',$s)) return strtolower($s);
        if (!preg_match('/^rgb\(([^()]{1,72})\)$/D',$s,$m)) self::unsupported();
        $parts=explode(',',$m[1]);
        if (count($parts)!==3) self::unsupported();
        $color='#';
        foreach ($parts as $component) {
            $component=trim($component);
            $v=str_ends_with($component,'%') ? self::num(substr($component,0,-1))*255/100 : self::num($component);
            if ($v<0 || $v>255) self::unsupported();
            $color.=sprintf('%02x',(int)round($v));
        }
        return $color;
    }

    private static function style(DOMElement $node): array {
        $style=[];
        // Older Cairo uses inline declarations. Newer releases emit the
        // same properties as presentation attributes on paths and groups.
        foreach ($node->attributes as $attr) {
            if (in_array($attr->name,['id','d','style','transform','clip-path','clip-rule'],true)) continue;
            $style[$attr->name]=$attr->value;
        }
        foreach (explode(';',$node->getAttribute('style')) as $part) {
            if (trim($part)==='') continue;
            $pair=explode(':',trim($part),2);
            if (count($pair)!==2 || isset($style[$pair[0]])) self::unsupported();
            $style[$pair[0]]=trim($pair[1]);
        }
        return $style;
    }

    // Poppler emits absolute moves, lines and cubic Beziers in page order.
    // Apply its affine matrix without flattening curves into a polygon.
    private function commands(DOMElement $path): array {
        $raw=$path->getAttribute('d');
        if (strlen($raw)>200000) self::limit();
        [$a,$b,$c,$d,$tx,$ty]=self::matrix($path);
        $pattern='~\G[\s,]*([MLCZ]|'.self::NUMBER.')~';
        $result=[];
        $at=0;
        $geometry=false;
        $minX=$minY=INF;
        $maxX=$maxY=-INF;
        while (preg_match($pattern,$raw,$m,0,$at)) {
            $at+=strlen($m[0]);
            $op=$m[1];
            $pairs=match($op) {
                'M','L'=>1, 'C'=>3, 'Z'=>0, default=>self::unsupported()
            };
            if (!$result && $op!=='M') self::unsupported();
            $row=[$op];
            for ($i=0;$i<$pairs;$i++) {
                if (!preg_match($pattern,$raw,$m,0,$at)) self::unsupported();
                $u=self::num($m[1]);
                $at+=strlen($m[0]);
                if (!preg_match($pattern,$raw,$m,0,$at)) self::unsupported();
                $v=self::num($m[1]);
                $at+=strlen($m[0]);
                $x=round(($a*$u+$c*$v+$tx-$this->svgLeft)*$this->scaleX-$this->x,2);
                $y=round(($b*$u+$d*$v+$ty-$this->svgTop)*$this->scaleY-$this->y,2);
                $minX=min($minX,$x);
                $maxX=max($maxX,$x);
                $minY=min($minY,$y);
                $maxY=max($maxY,$y);
                $row[]=$x;
                $row[]=$y;
            }
            if ($op==='L' || $op==='C') $geometry=true;
            $result[]=$row;
            if (count($result)>6000) self::limit();
        }
        if (trim(substr($raw,$at))!=='') self::unsupported();
        return [$geometry?$result:[],[$minX,$minY,$maxX,$maxY]];
    }

    private function outside(array $bounds): bool {
        [$x,$y,$right,$bottom]=$bounds;
        return $right<0 || $bottom<0 || $x>$this->width || $y>$this->height;
    }

    private function contains(array $bounds): bool {
        [$x,$y,$right,$bottom]=$bounds;
        return $x>=-1 && $y>=-1 && $right<=$this->width+1 && $bottom<=$this->height+1;
    }

    private static function rectangular(array $d, array $b): bool {
        if (count($d)<4 || count($d)>6 || $d[0][0]!=='M') return false;
        $corners=[];
        foreach ($d as $i=>$op) {
            if ($op[0]==='Z' && $i>=4) continue;
            if ($i>=4) {
                if (!in_array($op[0],['M','L'],true) || $op[1]!==$d[0][1] || $op[2]!==$d[0][2]) return false;
                continue;
            }
            if ($i && ($op[0]!=='L' || ($op[1]!==$d[$i-1][1] && $op[2]!==$d[$i-1][2]))) return false;
            if (($op[1]!==$b[0] && $op[1]!==$b[2]) || ($op[2]!==$b[1] && $op[2]!==$b[3])) return false;
            $corners[$op[1].','.$op[2]]=true;
        }
        return count($corners)===4;
    }

    private function clip(string $url, ?array $inherited): ?array {
        if ($url==='') return $inherited;
        if (!preg_match('/^url\(#(clip-?\d+)\)$/D',$url,$m) || !isset($this->clips[$m[1]])) self::unsupported();
        $node=$this->clips[$m[1]];
        if ($node->childElementCount!==1 || $node->hasAttribute('transform')) self::unsupported();
        $path=$node->firstElementChild;
        if ($path->localName!=='path') self::unsupported();
        [$d,$b]=$this->commands($path);
        if (!self::rectangular($d,$b)) self::unsupported();
        if ($inherited) $b=[max($b[0],$inherited[0]),max($b[1],$inherited[1]),
            min($b[2],$inherited[2]),min($b[3],$inherited[3])];
        return $b;
    }

    // Poppler writes unitless dash lengths in the path's coordinate system.
    // Follow the path in its original direction, even after a reflection.
    // A shear or unequal scales need a separate transform for the stroke.
    private function dashes(array $style,array $path,float $sx,float $sy,float $dot): array {
        $raw=trim($style['stroke-dasharray']??'none');
        $shift=self::num(trim($style['stroke-dashoffset']??'0'));
        if ($raw==='none' && !$shift) return [];
        if (!$path['stroke'] || strlen($raw)>512 || abs($sx-$sy)>1e-6*max($sx,$sy) ||
            abs($dot)>1e-6*$sx*$sy) self::unsupported();
        $parts=preg_split('/\s*,\s*|\s+/',$raw);
        $n=count($parts);
        if ($n>16) self::limit();
        $dash=[];
        foreach ($parts as $i=>$part) {
            $v=self::num($part)*$sx;
            // A zero-length on interval with round caps is a printed dot.
            $dotMark=$v==0 && $path['cap']==='round' && $n%2===0 && $i%2===0;
            if (!$dotMark && ($v<0.5 || $v>8192)) self::unsupported();
            $dash[]=round($v,6);
        }
        $dashOffset=round($shift*$sx,6);
        if (abs($dashOffset)>8192) self::unsupported();
        // Bound the number of painted intervals, not just path commands.
        // The control polygon bounds a cubic; each move restarts the cycle.
        $length=0;
        foreach ($path['d'] as $op) {
            if ($op[0]==='M') {
                $x=$x0=$op[1];
                $y=$y0=$op[2];
                continue;
            }
            if ($op[0]==='Z') $op=['L',$x0,$y0];
            for ($i=1;$i<count($op);$i+=2) {
                $length+=abs($x-$op[$i])+abs($y-$op[$i+1]);
                $x=$op[$i];
                $y=$op[$i+1];
            }
        }
        $this->dashBudget-=$n*count($path['d'])+(int)ceil($length*$n/array_sum($dash));
        if ($this->dashBudget<0) self::limit();
        return compact('dash','dashOffset');
    }

    // A chart's own rectangular plotting window can hide the far ends of
    // a curve. Never treat the teacher's crop as that window. Where the
    // complete window fits, keep just the polyline within a stroke's reach
    // of it. Extra cut ends stay outside the clip, including antialiasing.
    private static function lineInterval(array $a,array $b,array $box): ?array {
        $start=0; $end=1;
        foreach ([0,1] as $i) {
            $span=$b[$i]-$a[$i];
            if (!$span) {
                if ($a[$i]<$box[$i] || $a[$i]>$box[$i+2]) return null;
                continue;
            }
            $u=($box[$i]-$a[$i])/$span;
            $v=($box[$i+2]-$a[$i])/$span;
            $start=max($start,min($u,$v));
            $end=min($end,max($u,$v));
            if ($start>$end) return null;
        }
        return [$start,$end];
    }

    private static function clippedLine(array $d,array $clip,float $pad): array {
        [$l,$t,$r,$b]=$clip;
        $edge=[$l-$pad,$t-$pad,$r+$pad,$b+$pad];
        $out=[];
        $join=false;
        foreach ($d as $op) {
            // For a solid round trace, a close is the return leg to the
            // last move. Its round end caps cover the same join.
            if ($op[0]==='M') $first=[$op[1],$op[2]];
            if ($op[0]==='Z') $op=['L',...$first];
            if (!in_array($op[0],['M','L'],true)) self::unsupported();
            $next=[$op[1],$op[2]];
            if ($op[0]==='M' || !($interval=self::lineInterval($at,$next,$edge))) {
                $join=false;
            } else {
                [$u,$v]=$interval;
                $point=static fn($op,$s)=>[$op,round($at[0]+$s*($next[0]-$at[0]),2),
                    round($at[1]+$s*($next[1]-$at[1]),2)];
                if (!$join || $u) $out[]=$point('M',$u);
                $out[]=$point('L',$v);
                $join=($v==1);
            }
            $at=$next;
        }
        return $out;
    }

    // Trim one closed, fill-only polygon (for example, the shaded tail of
    // a distribution) with four half-plane intersections. Keep a one-pixel
    // guard outside the supplied clip so only the original edge antialiases.
    private static function clippedArea(array $d,array $clip): array {
        $last=array_pop($d);
        if ($last===$d[0]) $last=array_pop($d);
        if ($last!==['Z'] || count($d)<3) self::unsupported();
        foreach ($d as $i=>$op) {
            if ($op[0]!==($i?'L':'M')) self::unsupported();
        }
        foreach ([1,2,1,2] as $i=>$axis) {
            $sign=$i<2?1:-1;
            $edge=$clip[$i]-$sign;
            $out=[];
            $a=end($d);
            $inside=($a[$axis]-$edge)*$sign>=0;
            foreach ($d as $b) {
                $next=($b[$axis]-$edge)*$sign>=0;
                if ($inside!==$next) {
                    $s=($edge-$a[$axis])/($b[$axis]-$a[$axis]);
                    $out[]=['L',$a[1]+$s*($b[1]-$a[1]),$a[2]+$s*($b[2]-$a[2])];
                }
                if ($next) $out[]=$b;
                $a=$b;
                $inside=$next;
                if (count($out)>6000) self::limit();
            }
            if (count($out)<3) return [];
            $d=$out;
        }
        foreach ($d as $i=>$op) $d[$i]=[$i?'L':'M',round($op[1],2),round($op[2],2)];
        $d[]=['Z'];
        return $d;
    }

    // Some graph writers put a very light gray rectangle *over* all the
    // points. Preserve this separate wash in place. Require a complete
    // plot window, marks behind it and agreement with the printed page.
    private function plotShade(array $path,array $bounds,?array $clip,float $alpha): bool {
        if (!$this->raster || !$this->paths || $alpha<.03 || $alpha>.12 ||
            $path['fill']!=='#000000' || $path['stroke'] || $bounds!==$clip ||
            !self::rectangular($path['d'],$bounds)) return false;
        [$l,$t,$r,$b]=$bounds;
        if ($l<0 || $t<0 || $r>$this->width || $b>$this->height || $r-$l<48 || $b-$t<48) return false;
        $marked=false;
        foreach ($this->paintBounds as $i=>[$x,$y,$right,$bottom]) {
            if ($x>=$r || $right<=$l || $y>=$b || $bottom<=$t) continue;
            if (isset($this->markerBounds[$i]) && !$this->markerTouches($i,$bounds,true)) continue;
            if (isset($this->paths[$i]['plotShade'])) return false;
            if ($this->paths[$i]['stroke']) $marked=true;
        }
        if (!$marked) return false;
        $this->pixelBudget-=64;
        if ($this->pixelBudget<0) self::limit();
        $gray=round(255*(1-$alpha));
        $matches=0;
        for ($j=0;$j<8;$j++) for ($i=0;$i<8;$i++) {
            $x=$this->x+(int)($l+($r-$l)*($i+.5)/8);
            $y=$this->y+(int)($t+($b-$t)*($j+.5)/8);
            $pixel=imagecolorat($this->raster,$x,$y);
            if (max(abs(($pixel&255)-$gray),abs((($pixel>>8)&255)-$gray),abs((($pixel>>16)&255)-$gray))<=1) ++$matches;
        }
        return $matches>=52;
    }

    // Keep in step with printedTable in stemstudio-vector-drawing.js.
    // A narrow, faint fill may be a border, never a freestanding mark.
    // Require every edge, all the text, visible pixels in the actual
    // Poppler raster, and no paint other than the grid and cell paper.
    private function verifyTable(): void {
        if (!$this->raster) self::unsupported();
        $across=$down=$paper=$cells=[];
        $ink=null;
        foreach ($this->paths as $i=>&$path) {
            if (!$path['fill'] || $path['stroke'] || isset($path['moveClip']) ||
                isset($path['plotShade']) || isset($path['marks'])) self::unsupported();
            $d=$path['d'];
            $xs=array_column($d,1);
            $ys=array_column($d,2);
            $l=min($xs);
            $r=max($xs);
            $t=min($ys);
            $b=max($ys);
            [$x,$y,$w,$h]=$path['clip']??[0,0,$this->width,$this->height];
            if (!self::rectangular($d,[$l,$t,$r,$b]) || $l<max(0,$x) || $t<max(0,$y) ||
                $r>min($this->width,$x+$w)+1e-6 || $b>min($this->height,$y+$h)+1e-6) self::unsupported();
            // Keep only the four exact corners and close the filled rectangle.
            $path['d']=[['M',$l,$t],['L',$r,$t],['L',$r,$b],['L',$l,$b],['Z']];
            $rgb=array_map('hexdec',str_split(substr($path['fill'],1),2));
            $edge=compact('l','r','t','b','i');
            if (empty($path['tableRule'])) {
                if (isset($path['fillOpacity']) || min($rgb)<220 || min($r-$l,$b-$t)<16) self::unsupported();
                $paper[]=$edge;
                continue;
            }
            $paint=[$path['fill'],$path['fillOpacity']];
            $ink??=$paint;
            if ($paint!==$ink || max($rgb)!==min($rgb) || $rgb[0]>48 ||
                min($r-$l,$b-$t)<1.5 || min($r-$l,$b-$t)>6 || max($r-$l,$b-$t)<16) self::unsupported();
            if ($r-$l>$b-$t) $across[]=$edge;
            else $down[]=$edge;
        }
        unset($path);
        usort($across,static fn($a,$b)=>[$a['t'],$a['l']]<=>[$b['t'],$b['l']]);
        $bands=[];
        $k=-1;
        foreach ($across as $a) {
            if ($k<0 || abs($bands[$k]['t']-$a['t'])>.02) {
                if ($k>=0 && $a['t']<$bands[$k]['b']+16) self::unsupported();
                $bands[++$k]=$a+['x'=>[$a['l']]];
            }
            $xs=$bands[$k]['x'];
            if (abs(end($xs)-$a['l'])>.02 || abs($bands[$k]['b']-$a['b'])>.02) self::unsupported();
            $bands[$k]['x'][]=$a['r'];
            $bands[$k]['i']=min($bands[$k]['i'],$a['i']);
        }
        $used=$rows=0;
        foreach ($bands as $k=>$a) {
            $b=$bands[$k+1]??null;
            $row=array_values(array_filter($down,static fn($e)=>min(abs($e['t']-$a['t']),abs($e['t']-$a['b']))<=.02));
            if (!$row) {
                if ($rows<2) self::unsupported();
                $rows=0;
                continue;
            }
            if (!$b || count($row)<4 || count($row)!==count($a['x']) || count($row)!==count($b['x'])) self::unsupported();
            ++$rows;
            $used+=count($row);
            usort($row,static fn($e,$f)=>$e['l']<=>$f['l']);
            foreach ($row as $j=>$e) {
                $x=$a['x'][$j];
                if (abs($x-$b['x'][$j])>.02 || $x<$e['l']-.02 || $x>$e['r']+.02 ||
                    min(abs($e['b']-$b['t']),abs($e['b']-$b['b']))>.02) self::unsupported();
                if (!$j) continue;
                $previous=$row[$j-1];
                if ($e['l']-$previous['r']<16 || count($cells)>=64) self::unsupported();
                $cells[]=['l'=>$previous['r'],'r'=>$e['l'],'t'=>$a['b'],'b'=>$b['t'],
                    'i'=>min($a['i'],$b['i'],$previous['i'],$e['i'])];
            }
        }
        if ($used!==count($down) || !$cells) self::unsupported();
        foreach ($paper as $p) {
            foreach ($cells as $j=>$c) {
                if (max(abs($p['l']-$c['l']),abs($p['t']-$c['t']),abs($p['r']-$c['r']),abs($p['b']-$c['b']))>6.02)
                    continue;
                if (isset($c['paper']) || $p['i']>=$c['i']) self::unsupported();
                $cells[$j]['paper']=$p;
                continue 2;
            }
            self::unsupported();
        }
        $luminance=static function(string $color): float {
            $total=0;
            foreach ([.2126,.7152,.0722] as $i=>$weight) {
                $v=hexdec(substr($color,1+2*$i,2))/255;
                $total+=$weight*($v<=.04045?$v/12.92:(($v+.055)/1.055)**2.4);
            }
            return $total;
        };
        foreach ($this->labels as $label) {
            foreach ($cells as $j=>$c) {
                if ($label['x']-$label['width']/2>$c['l'] && $label['x']+$label['width']/2<$c['r'] &&
                    $label['y']-$label['height']/2>$c['t'] && $label['y']+$label['height']/2<$c['b']) {
                    $bg=isset($c['paper'])?$this->paths[$c['paper']['i']]['fill']:'#ffffff';
                    if (($luminance($bg)+.05)/($luminance($label['color'])+.05)<4.5) self::unsupported();
                    $cells[$j]['printed']=true;
                    continue 2;
                }
            }
            self::unsupported();
        }
        if (count(array_column($cells,'printed'))!==count($cells)) self::unsupported();
        // Every centreline sample between grid joins must show real ink.
        // A cream header or plain white page can never furnish the evidence
        // for its own border. Check the backing colour at each sample.
        foreach ([$across,$down] as $vertical=>$edges) foreach ($edges as $edge) {
            ['l'=>$l,'r'=>$r,'t'=>$t,'b'=>$b]=$edge;
            $from=(int)ceil($vertical?$t:$l)+6;
            $to=(int)floor($vertical?$b:$r)-6;
            $center=(int)floor(($vertical?$l+$r:$t+$b)/2);
            $this->pixelBudget-=$to-$from;
            if ($this->pixelBudget<0) self::limit();
            $background=[255,255,255];
            $x=$vertical?$center:(int)(($l+$r)/2);
            $y=$vertical?(int)(($t+$b)/2):$center;
            foreach ($paper as $p) {
                if ($x+.5>=$p['l'] && $x+.5<$p['r'] && $y+.5>=$p['t'] && $y+.5<$p['b']) {
                    $background=array_map('hexdec',str_split(substr($this->paths[$p['i']]['fill'],1),2));
                    break;
                }
            }
            $expected=array_map(static fn($v)=>$v*(1-$ink[1])+hexdec(substr($ink[0],1,2))*$ink[1],$background);
            for ($i=$from;$i<$to;++$i) {
                $pixel=imagecolorat($this->raster,$this->x+($vertical?$center:$i),$this->y+($vertical?$i:$center));
                foreach ($expected as $j=>$v) {
                    $channel=($pixel>>(16-8*$j))&255;
                    if (abs($channel-$v)>10 || $channel>238 || $channel<160) self::unsupported();
                }
            }
        }
    }

    // Prove the backdrop fills the entire crop evenly. Every
    // segment (including a cubic's controls) must lie beyond one edge.
    // Replacing each curve with its chord stays in that half-plane, so
    // it cannot change winding anywhere inside the crop. A horizontal
    // ray from the centre must cross exactly one chord on the right.
    private function surroundsCrop(array $d): bool {
        if (count($d)>64) return false;
        if (end($d)===$d[0]) array_pop($d); // Cairo's trailing move
        if (count($d)<4 || end($d)!==['Z']) return false;
        $start=$a=[$d[0][1],$d[0][2]];
        $hits=0;
        $mid=$this->height/2;
        for ($i=1;$i<count($d);++$i) {
            $op=$d[$i];
            if ($op[0]==='Z' && $i===count($d)-1) $op=['L',...$start];
            if ($op[0]!=='L' && $op[0]!=='C') return false;
            $xs=[$a[0]]; $ys=[$a[1]];
            for ($j=1;$j<count($op);$j+=2) {
                $xs[]=$op[$j];
                $ys[]=$op[$j+1];
            }
            $b=[end($xs),end($ys)];
            if (min($xs)>=$this->width+2) {
                if (($a[1]>$mid)!==($b[1]>$mid)) ++$hits;
            } elseif (max($xs)>-2 && max($ys)>-2 && min($ys)<$this->height+2) return false;
            $a=$b;
        }
        return $hits===1;
    }

    // Converting an inventory box from thousandths of a page to
    // whole pixels can round both edges outward. Admit that extra
    // space only on the 1800px page and only on verified blank paper.
    private function checkPaperEdge(array $edges): void {
        if (max(imagesx($this->raster),imagesy($this->raster))!==1800 || max($edges)>4 ||
            min($this->width,$this->height)<32) self::unsupported();
        $paper=[255,255,255];
        if ($this->backing===1) {
            $panel=$this->paths[0];
            $alpha=$panel['fillOpacity']??1;
            foreach (sscanf($panel['fill'],'#%02x%02x%02x') as $k=>$v)
                $paper[$k]=(int)round(255+($v-255)*$alpha);
        }
        $base=sscanf($this->paths[$this->backing]['fill'],'#%02x%02x%02x');
        $first=null;
        foreach ($edges as $side=>$gap) {
            $width=(int)ceil($gap);
            $along=$side%2 ? $this->width : $this->height;
            $this->pixelBudget-=$along*$width;
            if ($this->pixelBudget<0) self::limit();
            for ($n=0;$n<$width;++$n) {
                for ($i=0;$i<$along;++$i) {
                    $x=match ($side) {0=>$n,2=>$this->width-1-$n,default=>$i};
                    $y=match ($side) {1=>$n,3=>$this->height-1-$n,default=>$i};
                    $rgb=imagecolorat($this->raster,$this->x+$x,$this->y+$y);
                    if ($rgb>>24) self::unsupported();
                    // Test the centre of each border pixel against both
                    // rectangles, including the fractional corner seams.
                    $outside=$x+.5<$edges[0] || $y+.5<$edges[1] ||
                        $this->width-$x-.5<$edges[2] || $this->height-$y-.5<$edges[3];
                    if ($outside) {
                        $first??=$rgb;
                        if ($rgb!==$first) self::unsupported();
                    }
                    $expected=$outside ? $paper : $base;
                    $limit=$outside && !$this->backing ? 0 : 1;
                    foreach ([$rgb>>16,($rgb>>8)&255,$rgb&255] as $k=>$v) {
                        if (abs($v-$expected[$k])>$limit) self::unsupported();
                    }
                }
            }
        }
        if ($first===null) self::unsupported();
    }

    // The full-size opaque illustration must follow immediately. No
    // artwork, words or clipping inside the frame can be covered up.
    private function checkBacking(): void {
        $i=$this->backing;
        $p=$this->paths[$i]??null;
        if (count($this->paths)<$i+2 || !$p['fill'] || $p['stroke'] || isset($p['fillOpacity']) ||
            isset($p['marks']) || isset($p['moveClip']) || min(sscanf($p['fill'],'#%02x%02x%02x'))<220)
            self::unsupported();
        $xs=array_column($p['d'],1); $ys=array_column($p['d'],2);
        $b=[min($xs),min($ys),max($xs),max($ys)];
        if (!self::rectangular($p['d'],$b)) self::unsupported();
        [$l,$t,$r,$bottom]=$this->paintBounds[$i];
        $edges=[$l,$t,round($this->width-$r,2),round($this->height-$bottom,2)];
        if ($this->extraPaper || max($edges)>2) $this->checkPaperEdge($edges);
        foreach ($this->glyphs as [,,,$layer]) if ($layer<=$i) self::unsupported();
    }

    private function stroke(DOMElement $node,?array $clip): void {
        // A skipped stroke also separates two source runs.
        $floor=$this->markerFloor;
        $this->markerFloor=count($this->paths);
        [$d,$bounds]=$this->commands($node);
        if (!$d) return;
        $style=self::style($node);
        // A wide line can paint into the crop from a centre outside it.
        if ($this->outside($bounds) && ($style['stroke']??'none')==='none') return;
        if (array_diff(array_keys($style),['fill','fill-rule','fill-opacity','stroke','stroke-opacity','stroke-width',
            'stroke-miterlimit','stroke-linecap','stroke-linejoin','stroke-dasharray','stroke-dashoffset'])) self::unsupported();
        $fill=self::color($style['fill']??'#000000');
        $stroke=self::color($style['stroke']??'none');
        if (!$fill && !$stroke) return;
        [$a,$b,$c,$e]=self::matrix($node);
        $sx=hypot($a*$this->scaleX,$b*$this->scaleY);
        $sy=hypot($c*$this->scaleX,$e*$this->scaleY);
        if (!$sx || !$sy || ($stroke && max($sx,$sy)>1.15*min($sx,$sy))) self::unsupported();
        $weight=self::num($style['stroke-width']??'1');
        if ($weight<0) self::unsupported();
        $lineWidth=$stroke ? max(0.5,round($weight*($sx+$sy)/2,2)) : 0;
        $cap=$style['stroke-linecap']??'butt';
        $join=$style['stroke-linejoin']??'miter';
        // Bound both the source stroke and the Canvas stroke. A square
        // line cap can reach farther than half the width along either axis.
        $half=$stroke ? max($lineWidth,$weight*max($sx,$sy))/2 : 0;
        $radius=$half*($cap==='square'?sqrt(2):1);
        // Poppler writes SVG. Its implicit corner limit is 4. Canvas
        // and unmodified PDF graphics state both default to 10.
        $limit=self::num($style['stroke-miterlimit']??'4');
        if ($limit<1 || $limit>100) self::unsupported();
        $miter=$join==='miter' ? $half*$limit : 0;
        $pad=max($radius,count($d)>2?$miter:0);
        if ($this->raster && !$clip && $stroke && !$fill && $cap==='butt' && !$this->contains($bounds) &&
            !isset($style['stroke-dasharray']) && !isset($style['stroke-dashoffset']) &&
            $b==0 && $c==0 && abs($sx-$sy)<1e-6 && ($style['stroke-opacity']??'1')==='1' &&
            $this->paperRule($d,$bounds,$stroke,$weight*$sx)) {
            $lineWidth=1;
            $radius=$pad=0.5;
        }
        if ($this->outside([$bounds[0]-$pad,$bounds[1]-$pad,$bounds[2]+$pad,$bounds[3]+$pad])) return;
        $trimmed=false;
        if ($this->raster && !$stroke && $fill && !$this->glyphs && !$this->contains($bounds) &&
            (!$this->paths || $this->backing===count($this->paths)) && (!$clip || !$this->contains($clip))) {
            $full=!$clip || ($clip[0]<=-2 && $clip[1]<=-2 && $clip[2]>=$this->width+2 &&
                $clip[3]>=$this->height+2);
            [$l,$t,$r,$bottom]=$bounds;
            $inset=max($l,$t,$this->width-$r,$this->height-$bottom);
            if ($clip) $inset=max($inset,$clip[0],$clip[1],$this->width-$clip[2],$this->height-$clip[3]);
            if (!$this->paths && $fill==='#ffffff' && ($style['fill-opacity']??'1')==='1' && self::rectangular($d,$bounds) &&
                ($inset<=1 || ($inset<=4 && max(imagesx($this->raster),imagesy($this->raster))===1800))) {
                // An opaque sheet either surrounds the illustration or
                // starts right on its edge. White on blank paper adds no ink.
                if ($full && $l<=-2 && $t<=-2 && $r>=$this->width+2 && $bottom>=$this->height+2)
                    $this->whitePaper=true;
                elseif ($l>0 || $t>0 || $r<$this->width || $bottom<$this->height) {
                    $this->backing=0;
                    if ($inset>1) $this->extraPaper=true;
                }
                return;
            }
            if ($full && $this->whitePaper && ($this->backing===null || self::rectangular($d,$bounds)) &&
                min(sscanf($fill,'#%02x%02x%02x'))>=220 &&
                $this->surroundsCrop($d)) {
                // Keep the original colour, opacity and order. The new
                // rectangle records only the selected piece of the panel.
                $w=$this->width; $h=$this->height;
                $bounds=[0,0,$w,$h];
                $d=[['M',0,0],['L',$w,0],['L',$w,$h],['L',0,$h],['Z']];
                $clip=null;
                $this->backing??=1;
                $trimmed=true;
            }
        }
        if (!$this->contains($bounds) && $clip && $this->contains($clip)) {
            if ($fill && !$stroke && self::rectangular($d,$bounds)) {
                // Shading can extend thousands of pixels beyond a graph.
                $l=max($bounds[0],$clip[0]-1); $t=max($bounds[1],$clip[1]-1);
                $r=min($bounds[2],$clip[2]+1); $b=min($bounds[3],$clip[3]+1);
                if ($l>=$r || $t>=$b) return;
                $d=[['M',$l,$t],['L',$r,$t],['L',$r,$b],['L',$l,$b],['Z']];
                $bounds=[$l,$t,$r,$b];
                $trimmed=true;
            } elseif ($fill && !$stroke) {
                $d=self::clippedArea($d,$clip);
                if (!$d) return;
                $bounds=$clip;
                $trimmed=true;
            } elseif (!$fill && $stroke && $cap==='round' && $join==='round' &&
                !isset($style['stroke-dasharray']) && !isset($style['stroke-dashoffset'])) {
                $d=self::clippedLine($d,$clip,$pad+1);
                if (!$d) return;
                $bounds=$clip;
                $trimmed=true;
            }
        }
        if (!$this->contains($bounds)) {
            // A sheet background and an outline framing the whole page
            // have no ink inside this crop. Never trim an intersecting edge.
            // A rectangle's 90 degree joins do not reach farther into the
            // crop than the half-width of the stroke on each edge.
            if (self::rectangular($d,$bounds) && (!$fill || (!$this->paths && !$this->glyphs && $fill==='#ffffff')) &&
                $bounds[0]<=-$half && $bounds[1]<=-$half &&
                $bounds[2]>=$this->width+$half && $bounds[3]>=$this->height+$half) return;
            throw new InvalidArgumentException(_('A line crosses the edge of the selection. Include the whole drawing with a little space around it.'));
        }
        $rule=$style['fill-rule']??'nonzero';
        if ($lineWidth>256 || !in_array($cap,['butt','round','square'],true) ||
            !in_array($join,['miter','round','bevel'],true) || !in_array($rule,['nonzero','evenodd'],true)) self::unsupported();
        $path=compact('d','fill','stroke','lineWidth','cap','join','rule');
        if ($stroke && $join==='miter' && count($d)>2 && $limit!=10) $path['miterLimit']=$limit;
        // Shaded points are common in printed graphs. Keep the two paint
        // operations separate. Never turn a faint or invisible mark solid.
        foreach (['fill','stroke'] as $key) {
            $alpha=self::num($style[$key.'-opacity']??'1');
            if ($alpha>1 || ($alpha<1 && !$path[$key])) self::unsupported();
            if ($alpha<($this->raster?0.2:0.5)) {
                if ($key!=='fill' || $trimmed) self::unsupported();
                [$l,$t,$r,$b]=$bounds;
                if ($this->raster && !$stroke && $alpha>=.12 && $alpha<.2 && min($r-$l,$b-$t)<=6 &&
                    max($r-$l,$b-$t)>=16 && self::rectangular($d,$bounds)) {
                    // Only a provisional tag. Verify every row, column,
                    // visible label and printed border before returning.
                    $path['tableRule']=true;
                } elseif ($this->plotShade($path,$bounds,$clip,$alpha)) {
                    $path['plotShade']=true;
                } else self::unsupported();
                $path['d']=$d=[['M',$l,$t],['L',$r,$t],['L',$r,$b],['L',$l,$b],['Z']];
            }
            if ($alpha<1) $path[$key.'Opacity']=$alpha;
        }
        if (isset($style['stroke-dasharray']) || isset($style['stroke-dashoffset'])) {
            $path+=$this->dashes($style,$path,$sx,$sy,$a*$c*$this->scaleX**2+$b*$e*$this->scaleY**2);
        }
        if ($clip!==null) {
            $left=max(0,$clip[0]);
            $top=max(0,$clip[1]);
            $w=min($this->width,$clip[2])-$left;
            $h=min($this->height,$clip[3])-$top;
            if ($w<=0 || $h<=0) return;
            $path['clip']=[$left,$top,round($w,2),round($h,2)];
            // This bounded fragment and its crop must move together. A
            // fixed clipping window would expose the artificial cut ends.
            if ($trimmed) $path['moveClip']=true;
        }
        $paint=[max($bounds[0]-$pad,$clip[0]??0),max($bounds[1]-$pad,$clip[1]??0),
            min($bounds[2]+$pad,$clip[2]??$this->width),min($bounds[3]+$pad,$clip[3]??$this->height)];
        $this->markerFloor=$floor;
        if ($this->markerRun($path,[$radius,$miter],$paint)) return;
        $this->commands+=count($d);
        if (count($this->paths)>=$this->pathLimit) self::limit();
        $this->strokeRadii[]=[$radius,$miter];
        $this->paintBounds[]=$paint;
        if ($node===$this->nextDotStroke) {
            // Reserve this individual path for printedDots() before
            // any later marker can join or translate its outline.
            $this->markerFloor=count($this->paths)+1;
            $this->dotPairs[count($this->glyphs)-1]=true;
            $this->nextDotStroke=null;
        }
        $this->paths[]=$path;
        while ($this->commands>3000) {
            $saved=stemStudioSampledStrokeSavings($this->paths,$this->strokeRadii);
            if (!$saved) self::limit();
            $this->commands-=$saved;
        }
    }

    // Cairo may collect a masked footer into a reusable group. Its
    // rectangular clip bounds *all* its ink. Never interpret the contents
    // of the group or infer those bounds from a mask or a child's path.
    private function clippedMargin(string $ref): ?DOMElement {
        $group=$this->marginRefs[$ref]??null;
        if (!$group || $group->localName!=='g' || $group->parentNode->localName!=='defs' ||
            $group->attributes->length!==2 ||
            !preg_match('/^url\(#(clip-?\d+)\)$/D',$group->getAttribute('clip-path'),$match)) return null;
        $clip=$this->marginRefs['#'.$match[1]]??null;
        if (!$clip || $clip->localName!=='clipPath' || $clip->parentNode->localName!=='defs' ||
            $clip->attributes->length!==1 || $clip->childElementCount!==1 ||
            $clip->firstElementChild->localName!=='rect') return null;
        return $clip->firstElementChild;
    }

    // Poppler sometimes wraps a margin icon in a soft mask. A mask can
    // remove pixels, never extend the painted image. Prove the entire image
    // is outside the crop first. Only a simple, untranslated image definition
    // and a single scale + translation at the use site are supported.
    private function imageOutside(DOMElement $use): bool {
        if ($use->localName!=='use' || $use->childElementCount) return false;
        foreach ($use->attributes as $attr) {
            // Poppler 22.12 can put the soft mask directly on the use.
            // Ignore its clipping effect and test the full painted bounds.
            if ($attr->name==='mask' && !$attr->namespaceURI &&
                preg_match('/^url\((#mask-?\d+)\)$/D',$attr->value,$m) &&
                ($this->marginRefs[$m[1]]->localName??null)==='mask') continue;
            if ($attr->name==='href' && $attr->namespaceURI==='http://www.w3.org/1999/xlink') continue;
            if ($attr->namespaceURI || !in_array($attr->name,['id','transform'],true)) return false;
        }
        $ref=$use->getAttributeNS('http://www.w3.org/1999/xlink','href');
        $surface=str_starts_with($ref,'#surface');
        $bounds=$surface?$this->clippedMargin($ref):($this->marginRefs[$ref]??null);
        if (!$bounds || $bounds->childElementCount ||
            (!$surface && ($bounds->localName!=='image' || $bounds->parentNode->localName!=='defs'))) return false;
        foreach ($bounds->attributes as $attr) {
            if (!$surface && $attr->name==='href' && $attr->namespaceURI==='http://www.w3.org/1999/xlink') continue;
            if ($attr->namespaceURI || !in_array($attr->name,['id','x','y','width','height'],true)) return false;
        }
        // SVG defaults an omitted image origin to zero. An explicit empty
        // value or displacement still needs review.
        foreach (['x','y'] as $axis)
            if ($bounds->hasAttribute($axis) && $bounds->getAttribute($axis)!=='0') return false;
        $w=self::num($bounds->getAttribute('width'));
        $h=self::num($bounds->getAttribute('height'));
        [$a,$b,$c,$e,$tx,$ty]=self::matrix($use);
        if ($a<=0 || $e<=0 || $b || $c || $w<=0 || $h<=0) return false;
        return $this->outside([$tx*$this->scaleX-$this->x-2,$ty*$this->scaleY-$this->y-2,
            ($tx+$a*$w)*$this->scaleX-$this->x+2,($ty+$e*$h)*$this->scaleY-$this->y+2]);
    }

    // Cairo can put a page-sized transparency wrapper around thin rules
    // belonging to a separate item. Inspect every raw fill *before* clips
    // or the mask. Only a translated, entirely off-crop set of rectangles
    // qualifies. This proof is restricted to otherwise complete tables.
    private function marginRules(DOMElement $group): bool {
        if (!$this->raster || $this->hasMarginRules ||
            !preg_match('/^url\((#mask-?\d+)\)$/D',$group->getAttribute('mask'),$m) ||
            ($this->marginRefs[$m[1]]->localName??null)!=='mask') return false;
        $use=$group->firstElementChild;
        if ($use->localName!=='use' || $use->childElementCount || $use->attributes->length!==2 ||
            !$use->hasAttribute('transform')) return false;
        $ref=$use->getAttributeNS('http://www.w3.org/1999/xlink','href');
        if (!preg_match('/^#source-?\d+$/D',$ref) || !$this->clippedMargin($ref)) return false;
        [$a,$b,$c,$e,$x,$y]=self::matrix($use);
        if ($a!=1 || $b!=0 || $c!=0 || $e!=1) return false;
        $x*=$this->scaleX;
        $y*=$this->scaleY;
        $source=$this->marginRefs[$ref];
        if (!$source->childElementCount || $source->childElementCount>16) return false;
        foreach ($source->childNodes as $node) {
            if (!$node instanceof DOMElement) continue;
            if ($node->localName==='g') {
                if ($node->attributes->length!==1 || $node->childElementCount!==1 ||
                    !preg_match('/^url\(#clip-?\d+\)$/D',$node->getAttribute('clip-path'))) return false;
                $node=$node->firstElementChild;
            }
            if ($node->localName!=='path' || $node->childElementCount) return false;
            foreach ($node->attributes as $attr) {
                if ($attr->namespaceURI || !in_array($attr->name,['fill','fill-rule','fill-opacity','d'],true))
                    return false;
            }
            if (!self::color($node->getAttribute('fill')) || $node->getAttribute('fill-opacity')!=='1' ||
                $node->getAttribute('fill-rule')!=='nonzero' || strlen($node->getAttribute('d'))>384) return false;
            [$d,$bounds]=$this->commands($node);
            if (!self::rectangular($d,$bounds)) return false;
            [$l,$t,$r,$bottom]=$bounds;
            if (!$this->outside([$l+$x-2,$t+$y-2,$r+$x+2,$bottom+$y+2])) return false;
        }
        $this->hasMarginRules=true;
        return true;
    }

    private function walk(DOMElement $group,int $depth=0,?array $clip=null): void {
        if ($depth>12) self::limit();
        if ($group->hasAttribute('transform')) self::unsupported();
        if ($group->hasAttribute('mask')) {
            if ($depth && $group->attributes->length===1 && $group->childElementCount===1 &&
                preg_match('/^url\(#mask-?\d+\)$/D',$group->getAttribute('mask')) &&
                ($this->imageOutside($group->firstElementChild) || $this->marginRules($group))) {
                $this->markerFloor=count($this->paths);
                return;
            }
            self::unsupported();
        }
        $style=self::style($group);
        if ($depth===0) {
            if (array_diff(array_keys($style),['xmlns','xmlns:xlink','width','height','viewBox','version'])) self::unsupported();
        } elseif (array_diff(array_keys($style),['fill','fill-opacity']) || ($style['fill-opacity']??'1')!=='1') {
            self::unsupported();
        }
        foreach ($group->childNodes as $node) {
            if (!$node instanceof DOMElement || $node->localName==='defs') continue;
            $region=$this->clip($node->getAttribute('clip-path'),$clip);
            if ($region && ($this->outside($region) || $region[0]>=$region[2] || $region[1]>=$region[3])) {
                $this->markerFloor=count($this->paths);
                continue;
            }
            switch ($node->localName) {
                case 'g':
                    if ($depth && $style) self::unsupported();
                    $this->walk($node,$depth+1,$region);
                    break;
                case 'path':
                    if (($depth && $style) || $node->hasAttribute('mask')) self::unsupported();
                    $this->stroke($node,$region);
                    break;
                case 'rect':
                    // Cairo can use an SVG rect for the white back of a
                    // plot. Convert only square corners to ordinary lines.
                    if (($depth && $style) || $node->hasAttribute('mask')) self::unsupported();
                    $x=$node->hasAttribute('x')?self::num($node->getAttribute('x')):0;
                    $y=$node->hasAttribute('y')?self::num($node->getAttribute('y')):0;
                    $w=self::num($node->getAttribute('width'));
                    $h=self::num($node->getAttribute('height'));
                    if ($w<=0 || $h<=0 || $node->hasAttribute('d') || $node->childElementCount) self::unsupported();
                    $rect=$node->cloneNode(false);
                    foreach (['x','y','width','height'] as $attr) $rect->removeAttribute($attr);
                    $r=$x+$w; $b=$y+$h;
                    $rect->setAttribute('d',"M$x $y L$r $y L$r $b L$x $b Z");
                    $this->stroke($rect,$region);
                    break;
                case 'use':
                    $this->markerFloor=count($this->paths);
                    $ref=$node->getAttributeNS('http://www.w3.org/1999/xlink','href');
                    if (!preg_match('/^#glyph-?\d+-\d+$/D',$ref)) {
                        if ($this->imageOutside($node)) break;
                        self::unsupported();
                    }
                    foreach ($node->attributes as $attr) {
                        if (!in_array($attr->name,['x','y','href','id'],true)) self::unsupported();
                    }
                    $x=(self::num($node->getAttribute('x'))-$this->svgLeft)*$this->scaleX-$this->x;
                    $y=(self::num($node->getAttribute('y'))-$this->svgTop)*$this->scaleY-$this->y;
                    if ($this->outside([$x,$y,$x,$y])) {
                        $this->checkOmittedGlyph(substr($ref,1),$x,$y);
                        break;
                    }
                    if (!($ink=self::color($style['fill']??'#000000'))) self::unsupported();
                    if (count($this->glyphs)>2500) self::limit();
                    $this->glyphs[]=[$x,$y,$ink,count($this->paths),substr($ref,1),$region];
                    $this->nextDotStroke=$this->dotOutlineAfter($group,$region);
                    break;
                default:
                    self::unsupported();
            }
        }
    }

    // Subdivide the control polygon. Each subcurve lies inside the box
    // of its own control points. If a close call remains at the depth
    // limit we keep the bitmap instead of guessing from a few samples.
    private function reaches(array $points,array $box,int $depth=0): bool {
        if (++$this->checks>200000) self::limit();
        [$l,$t,$r,$b]=$box;
        $xs=array_column($points,0);
        $ys=array_column($points,1);
        if (max($xs)<$l || min($xs)>$r || max($ys)<$t || min($ys)>$b) return false;
        if (count($points)===2) {
            return self::lineInterval($points[0],$points[1],$box)!==null;
        }
        if ($depth>=8) return true;
        $left=[$points[0]];
        $right=[$points[3]];
        for ($size=3;$size>0;$size--) {
            for ($i=0;$i<$size;$i++) {
                $points[$i]=[($points[$i][0]+$points[$i+1][0])/2,($points[$i][1]+$points[$i+1][1])/2];
            }
            $left[]=$points[0];
            $right[]=$points[$size-1];
        }
        return $this->reaches($left,$box,$depth+1) || $this->reaches(array_reverse($right),$box,$depth+1);
    }

    private function couldCover(int $index,array $box): bool {
        [$l,$t,$r,$b]=$this->paintBounds[$index];
        if ($l>$box[2] || $t>$box[3] || $r<$box[0] || $b<$box[1]) return false;
        if (isset($this->markerBounds[$index])) return $this->markerTouches($index,$box);
        $path=$this->paths[$index];
        if ($path['fill']) return true;
        return $this->strokeCovers($index,$box,$path['d']);
    }

    private function strokeCovers(int $index,array $box,array $d): bool {
        [$radius,$miter]=$this->strokeRadii[$index];
        [$l,$t,$r,$b]=$box;
        $expanded=[$l-$radius,$t-$radius,$r+$radius,$b+$radius];
        $joint=static fn($p)=>$miter && $p[0]>=$l-$miter && $p[0]<=$r+$miter &&
            $p[1]>=$t-$miter && $p[1]<=$b+$miter;
        foreach ($d as $op) {
            if ($op[0]==='M') {
                $at=$first=[$op[1],$op[2]];
                $join=false;
                continue;
            }
            if ($join && $joint($at)) return true;
            if ($op[0]==='Z' && $joint($first)) return true;
            $points=[$at];
            if ($op[0]==='Z') $points[]=$first;
            else for ($i=1;$i<count($op);$i+=2) $points[]=[$op[$i],$op[$i+1]];
            if ($this->reaches($points,$expanded)) return true;
            $at=end($points);
            $join=$op[0]!=='Z';
        }
        return false;
    }

    // The advance box can include blank space around a glyph. A nearby
    // leader ending there is harmless. Only refine that box when Cairo
    // supplied a simple, untransformed outline at the same origin.
    private function glyphBox(string $ref,float $gx,float $gy,array $fallback): array {
        $symbol=$this->glyphDefinitions[$ref]??null;
        if (!$symbol || $symbol->childElementCount!==1 || $symbol->hasAttribute('transform') ||
            $symbol->firstElementChild->localName!=='path') return $fallback;
        if (!isset($this->inkBounds[$ref])) {
            [$d,$b]=$this->commands($symbol->firstElementChild);
            if (!$d) self::unsupported();
            $this->inkBounds[$ref]=$b;
        }
        [$l,$t,$r,$b]=$this->inkBounds[$ref];
        // Outline coordinates were scaled relative to the crop. Put them
        // back at the glyph origin, with a pixel for edge antialiasing.
        return [$gx+$l+$this->x-1,$gy+$t+$this->y-1,$gx+$r+$this->x+1,$gy+$b+$this->y+1];
    }

    // A word can start outside the crop and still leave part of a tick,
    // descender or vertical label inside. Check the printed outline, not
    // only its origin. Its one-pixel margin may overlap empty paper.
    private function checkOmittedGlyph(string $ref,float $x,float $y): void {
        if (!$this->raster) return;
        $definition=$this->glyphDefinitions[$ref]??null;
        if ($definition && !isset($this->inkBounds[$ref]) && self::spaceGlyph($definition)) return;
        $box=$this->glyphBox($ref,$x,$y,[]);
        if (!$box) self::unsupported();
        if ($this->outside($box)) return;
        $l=max(0,(int)floor($box[0]));
        $t=max(0,(int)floor($box[1]));
        $r=min($this->width,(int)ceil($box[2]));
        $b=min($this->height,(int)ceil($box[3]));
        $this->pixelBudget-=($r-$l)*($b-$t);
        if ($this->pixelBudget<0) self::limit();
        for ($j=$t;$j<$b;++$j) {
            for ($i=$l;$i<$r;++$i) {
                if ((imagecolorat($this->raster,$this->x+$i,$this->y+$j)&0xffffff)!==0xffffff)
                    throw new InvalidArgumentException(_('A printed label is cut off. Include the whole label before editing.'));
            }
        }
        // A white character could itself be hiding part of a shape.
        foreach ($this->paths as $i=>$_) {
            if (++$this->checks>200000) self::limit();
            if ($this->couldCover($i,$box)) self::unsupported();
        }
    }

    // A pie slice can miss a label even when their rectangles overlap.
    // Every straight edge and the whole fill lie between the extrema of
    // x+y and x-y at the vertices. Permit a detail check only if one of
    // those intervals is strictly separate from the glyph and its margin.
    private function separateFill(int $index,array $box): bool {
        $path=$this->paths[$index];
        if (isset($path['marks']) || isset($path['clip'])) return false;
        [$l,$t,$r,$b]=$box;
        // Include the stroke, caps and joins, sample rounding and pixel
        // edges. The projected margin is the sum of both axis margins.
        $pad=2*(max($this->strokeRadii[$index])+3);
        $minSum=$minDiff=INF;
        $maxSum=$maxDiff=-INF;
        foreach ($path['d'] as $op) {
            if (++$this->checks>200000) self::limit();
            if ($op[0]==='Z') continue;
            if ($op[0]!=='M' && $op[0]!=='L') return false;
            $sum=$op[1]+$op[2];
            $diff=$op[1]-$op[2];
            $minSum=min($minSum,$sum);
            $maxSum=max($maxSum,$sum);
            $minDiff=min($minDiff,$diff);
            $maxDiff=max($maxDiff,$diff);
        }
        if (!is_finite($minSum)) return false;
        return $maxSum<$l+$t-$pad || $minSum>$r+$b+$pad ||
            $maxDiff<$l-$b-$pad || $minDiff>$r-$t+$pad;
    }

    // A PDF can paint real text in the background colour. Checking just
    // the word box also accepts, for example, a white word above a rule.
    // Require ink of the claimed colour next to a contrasting pixel across
    // each individual glyph's width and height in the actual page bitmap.
    private function checkPrintedGlyph(array $box,string $ink,?int $layer=null,?GdImage $detail=null,bool $word=false): void {
        [$left,$top,$right,$bottom]=$box;
        if (!$this->contains($box)) self::unsupported();
        $image=$detail??$this->raster;
        $ox=$detail?0:$this->x;
        $oy=$detail?0:$this->y;
        if ($detail) {
            // Double the actual outline, keeping its one-pixel margin.
            $left=2*$left+1; $top=2*$top+1;
            $right=2*$right-1; $bottom=2*$bottom-1;
        }
        $x0=max(0,(int)floor($left));
        $x1=min(($detail?2:1)*$this->width-1,(int)ceil($right));
        $y0=max(0,(int)floor($top));
        $y1=min(($detail?2:1)*$this->height-1,(int)ceil($bottom));
        $this->pixelBudget-=($x1-$x0+1)*($y1-$y0+1);
        if ($this->pixelBudget<0) self::limit();
        $rgb=hexdec(substr($ink,1));
        $r=$rgb>>16;
        $g=($rgb>>8)&255;
        $b=$rgb&255;
        $minX=$minY=INF;
        $maxX=$maxY=-INF;
        $support=0;
        $light=false;
        // A narrow stem can share its ink between two adjacent pixels.
        // For a neutral word on paper require at least half the expected
        // contrast, and still require the full edge proof at double scale.
        $neutral=$word && $r===$g && $g===$b && $r<=128;
        $near=$neutral?min(110,(255-$r)*.5):96;
        $far=$neutral?min(160,(255-$r)*.85):160;
        $previous=[];
        for ($y=$y0;$y<=$y1;++$y) {
            $last=null;
            for ($x=$x0;$x<=$x1;++$x) {
                $pixel=imagecolorat($image,$ox+$x,$oy+$y);
                $distance=max(abs($r-(($pixel>>16)&255)),abs($g-(($pixel>>8)&255)),abs($b-($pixel&255)));
                if ($distance<=$near) ++$support;
                if ($distance>=$far) $light=true;
                // Differences in rasterizers and hinting can move an edge
                // by a pixel. Count both polarities, including white lettering.
                if (($last!==null && min($last,$distance)<64 && abs($last-$distance)>40) ||
                    (isset($previous[$x]) && min($previous[$x],$distance)<64 && abs($previous[$x]-$distance)>40)) {
                    $minX=min($minX,$x);
                    $maxX=max($maxX,$x);
                    $minY=min($minY,$y);
                    $maxY=max($maxY,$y);
                }
                $previous[$x]=$last=$distance;
            }
        }
        // A dark line can also supply the missing horizontal edge of a
        // thin stem. Check the surrounding ink even if it gave us a pass.
        $w=$right-$left-2;
        $h=$bottom-$top-2;
        $clear=$maxX-$minX>=max(1,round($w)*.5) && $maxY-$minY>=max(1,round($h)*.5);
        if ($clear && !($neutral && $layer && $w<=4 && $h<=20)) return;
        // Only reconsider small printed words or signed integer ticks.
        // Never retry absent, low-contrast or obscured ink.
        if (!$clear && ($layer===null || !$this->pdf || $this->page<1 || count($this->smallGlyphs)>=64 ||
            $support<max(3,max($w,$h)*.5) || !$light || (!$neutral && ($word || max($r,$g,$b)>96)) || min($w,$h)<.8 ||
            min($w,$h)>8 || max($w,$h)<3 || max($w,$h)>20)) self::unsupported();
        // Only light rules can precede the glyph. A dark line or area
        // underneath is not independent evidence of a printed character.
        for ($i=0;$i<$layer;++$i) {
            if (!$this->couldCover($i,$box)) continue;
            $path=$this->paths[$i];
            if ($path['fill'] && ($clear || ($neutral && $this->separateFill($i,$box)))) continue;
            if ($path['fill'] || !$path['stroke'] || min(sscanf($path['stroke'],'#%02x%02x%02x'))<160)
                self::unsupported();
        }
        if (!$clear) $this->smallGlyphs[]=[$box,$ink];
    }

    // At most one additional render, strictly confined to this crop and
    // only after every word, clip and later covering path has been checked.
    private function verifySmallGlyphs(int $scale): void {
        if ($this->width*$this->height>1000000) self::limit();
        $page=(string)$this->page;
        $png=stemStudioPdfProcess(['/usr/bin/pdftoppm','-f',$page,'-l',$page,
            '-scale-to',(string)(2*$scale),'-x',(string)(2*$this->x),'-y',(string)(2*$this->y),
            '-W',(string)(2*$this->width),'-H',(string)(2*$this->height),'-png','-singlefile',$this->pdf],13000000);
        $detail=@imagecreatefromstring($png);
        if (!$detail || !imageistruecolor($detail) || imagesx($detail)!==2*$this->width ||
            imagesy($detail)!==2*$this->height) self::unsupported();
        foreach ($this->smallGlyphs as [$box,$ink]) $this->checkPrintedGlyph($box,$ink,null,$detail);
    }

    // Some PDFs give a space its own glyph origin. Poppler leaves spaces
    // out of word boxes. Only disregard definitions that cannot paint ink,
    // never infer a space from the character ID, size, or distance to a word.
    private static function spaceGlyph(DOMElement $definition): bool {
        $parent=$definition->parentNode;
        if ($parent?->localName==='g' && !$parent->hasAttributes()) $parent=$parent->parentNode;
        if ($parent?->localName!=='defs' || trim($definition->textContent)!=='') return false;
        foreach ($definition->attributes as $attr) {
            if ($attr->name==='id' || ($attr->name==='overflow' && $attr->value==='visible')) continue;
            return false;
        }
        if (!$definition->childElementCount) return true;
        // Older Cairo versions emit either an explicitly empty path
        // or a single move in an otherwise empty symbol.
        $path=$definition->firstElementChild;
        if ($path->localName!=='path' || $definition->childElementCount!==1 ||
            $path->hasChildNodes() || $path->attributes->length!==2 ||
            !$path->hasAttribute('d') || $path->getAttribute('style')!=='stroke:none;') return false;
        $d=trim($path->getAttribute('d'));
        return $d==='' || preg_match('/^M\s+0\s+0$/D',$d)===1;
    }

    // Infer a reading direction only from printed baselines. A tall box
    // can just be a narrow upright letter. Poppler supplies glyphs in
    // paint order and the coordinates already use the Canvas y direction.
    private static function labelRotation(array $origins,array $bounds): int {
        [$left,$top,$right,$bottom]=$bounds;
        [$x,$y]=$origins[0];
        $angle=null;
        $previous=0;
        foreach (array_slice($origins,1) as [$u,$v]) {
            $dx=$u-$x;
            $dy=$v-$y;
            if (abs($dy)<=.01 && $dx>.01) $direction=0;
            elseif (abs($dx)<=.01 && abs($dy)>.01) $direction=$dy>0?90:-90;
            else self::unclearDirection();
            $advance=$direction===0?$dx:abs($dy);
            if (($angle!==null && $angle!==$direction) || $advance<=$previous) self::unclearDirection();
            $angle=$direction;
            $previous=$advance;
        }
        if ($angle===null && abs($x-$left)>1) self::unclearDirection();
        if ($angle===90 && (abs($y-$top)>1 || $x>=($left+$right)/2)) self::unclearDirection();
        if ($angle===-90 && (abs($y-$bottom)>1 || $x<=($left+$right)/2)) self::unclearDirection();
        return $angle??0;
    }

    private static function unclearDirection(): never {
        throw new InvalidArgumentException(_('A printed label is angled or its reading direction is unclear. Use the image crop to keep the lettering as printed.'));
    }

    // Kerning in a PDF can split direct text inside a single word.
    // Join only consecutive plain runs with identical font and baseline.
    // At every split the exact prefix must end inside a word, and the
    // next printed origin must independently lie inside that same box.
    private static function verticalFragments(DOMElement $run,array $column,array $possible,
            float $left,float $right,float $x,bool $down,int &$budget): ?array {
        // Both readers report six decimal places. Permit rounding of
        // sums and differences only so neighbouring baselines stay distinct.
        $epsilon=.00001;
        if ($run->parentNode->localName!=='page' || !preg_match('/^\d+$/D',$run->getAttribute('font')) ||
            abs($right-$left-self::num($run->getAttribute('height')))>$epsilon) return null;
        $offset=$down?$right-$x:$x-$left;
        $y=static fn($node)=>($down?1:-1)*(self::num($node->getAttribute('top'))+$offset);
        $origin=$last=$column[0][0];
        if (abs($y($run)-$origin)>$epsilon) return null;
        $pieces=[];
        $direct='';
        for ($piece=$run;$piece && count($pieces)<8;$piece=$piece->nextElementSibling) {
            if ($piece->localName!=='text' || $piece->childElementCount ||
                $piece->attributes->length!==5 || !$piece->hasAttribute('top')) return null;
            foreach (['font','width','height','left'] as $key)
                if ($piece->getAttribute($key)!==$run->getAttribute($key)) return null;
            $part=$piece->textContent;
            if ($part==='' || strlen($direct)+strlen($part)>512 || preg_match('/\p{C}|^\s|\s$|  /u',$part)) return null;
            $pieces[]=$piece;
            $direct.=$part;
            $n=substr_count($direct,' ')+1;
            if ($n>16 || $n>count($column)) return null;
            $line=array_slice($column,0,$n);
            $expected=implode(' ',array_column($line,2));
            [$start,$end]=$line[$n-1];
            if ($direct===$expected) {
                if (count($pieces)<2) return null;
                $indices=array_column($line,3);
                foreach ($possible as [$l,$r,$t,$b,,$i]) {
                    if (--$budget<0) self::limit();
                    if (($down?$t:-$b)>=$end || ($down?$b:-$t)<=$origin) continue;
                    if (abs($l-$left)>$epsilon || abs($r-$right)>$epsilon || !in_array($i,$indices,true)) return null;
                }
                // An extra overprint can start mid-word and therefore
                // have no independent word match. Still reject it.
                foreach ($run->parentNode->getElementsByTagName('text') as $other) {
                    if (--$budget<0) self::limit();
                    if (in_array($other,$pieces,true)) continue;
                    $otherX=self::num($other->getAttribute('left'));
                    if ($otherX<$left-.25 || $otherX>$right+.25) continue;
                    $pos=$y($other);
                    if ($pos>=$origin-.25 && $pos<=$end+.25) return null;
                }
                return $line;
            }
            if (!str_starts_with($expected,$direct) || !$piece->nextElementSibling ||
                $piece->nextElementSibling->localName!=='text') return null;
            $pos=$y($piece->nextElementSibling);
            if ($pos<=$last+.25 || $pos<=$start+.25 || $pos>=$end-.25) return null;
            $last=$pos;
        }
        return null;
    }

    // For a quarter turn pdftohtml gives the baseline x, the unrotated
    // top of the first glyph, and zero horizontal advance. Recover the
    // baseline y from the ascent in the word box. Require one possible
    // origin and one continuous column in printed reading order. The
    // glyphs must independently establish the same direction in words().
    private static function verticalRun(DOMElement $run,array $columns,float $x,float $top,float $size,string $text,
            array &$matches,int &$budget): void {
        if ($size<=0 || $text==='') return;
        $possible=$starts=[];
        for ($bucket=(int)floor($size-.25);$bucket<=floor($size+.25);$bucket++) {
            foreach ($columns[$bucket]??[] as $word) {
                if (--$budget<0) self::limit();
                [$l,$r,$t,$b]=$word;
                if ($x<=$l || $x>=$r || abs(($r-$l)-$size)>.25) continue;
                $possible[]=$word;
                if ($x<($l+$r)/2 && abs($t-($top+$r-$x))<=.25) $starts[]=[$word,90];
                if ($x>($l+$r)/2 && abs($b-($top+$x-$l))<=.25) $starts[]=[$word,-90];
            }
        }
        if (count($starts)!==1) {
            foreach ($starts as [$word]) $matches[$word[5]]=false;
            return;
        }
        [[$left,$right,$y1,$y2,,$first],$rotation]=$starts[0];
        $down=$rotation===90;
        $origin=$down?$y1:-$y2;
        $column=[];
        foreach ($possible as [$l,$r,$t,$b,$label,$index]) {
            if (abs($l-$left)>.25 || abs($r-$right)>.25) continue;
            [$start,$end]=$down?[$t,$b]:[-$b,-$t];
            if ($end>$origin) $column[]=[$start,$end,$label,$index];
        }
        sort($column);
        $count=substr_count($text,' ')+1;
        $line=array_slice($column,0,$count);
        $same=count($line)===$count && ($line[0][3]??null)===$first &&
            implode(' ',array_column($line,2))===$text;
        if (!$same && ($line[0][3]??null)===$first) {
            $joined=self::verticalFragments($run,$column,$possible,$left,$right,$x,$down,$budget);
            if ($joined!==null) {
                $line=$joined;
                $same=true;
            }
        }
        $last=$origin;
        foreach ($line as [$start,$end]) {
            if ($start<$last-.01 || $start-$last>$size || $end<=$start) $same=false;
            $last=$end;
        }
        foreach ($line as [,,,$index]) $matches[$index]=$same && !isset($matches[$index])?$rotation:false;
    }

    // -nomerge sometimes includes one trailing ASCII space in a text
    // run's width. -bbox excludes that space. Never enlarge the tolerance
    // for an inked word. Defer this whole run until its real glyphs and
    // the empty advance can be checked within the selected crop.
    private static function trailingRun(DOMElement $run,array $line,float $left,float $right,
            float $top,float $bottom): array|false {
        $raw=$run->textContent;
        if (!$line) return false;
        $size=$bottom-$top;
        $end=end($line)[1];
        $gap=$right-$end;
        if ($run->parentNode->localName!=='page' || !preg_match('/^\d+$/D',$run->getAttribute('font')) ||
            strlen($raw)>384 || !preg_match('/^[\p{L}0-9°?.]+(?: {1,2}[\p{L}0-9°?.]+)* $/uD',$raw) ||
            count($line)>32 || abs($line[0][0]-$left)>.02 ||
            implode(' ',array_column($line,4))!==rtrim(str_replace('  ',' ',$raw)) ||
            $size<=0 || $gap<$size*.1 || $gap>$size*.4) return false;
        $previous=null;
        foreach ($line as [$a,$b,$y,$z,$word]) {
            if ($b<=$a || ($previous!==null && $a<$previous+.02) ||
                abs($line[0][2]-$y)>.02 || abs($line[0][3]-$z)>.02 || mb_strlen($word)>32) return false;
            $previous=$b;
        }
        return compact('line','right');
    }

    // Axis-aligned bounds can touch on a kerned pair. A separating line
    // through the gap must put every control point of one glyph to one
    // side and every control point of the other to the opposite side.
    // A Bezier stays inside its control hull. No sampling or tolerance for
    // overlapping ink is needed. Close calls stay on the source image.
    private function disjointLetters(array $one,array $two): bool {
        $outlines=[];
        foreach ([$one,$two] as [,,,,$x,$y,$ref]) {
            [$ops]=$this->commands($this->glyphDefinitions[$ref]->firstElementChild);
            $points=[];
            foreach ($ops as $op) for ($j=1;$j<count($op);$j+=2)
                $points[]=[$x+$op[$j],$y+$op[$j+1]];
            $outlines[]=$points;
        }
        foreach ([.125,-.125,.25,-.25,.5,-.5] as $slope) {
            $a=-INF;
            $b=INF;
            $this->checks+=count($outlines[0])+count($outlines[1]);
            if ($this->checks>200000) self::limit();
            foreach ($outlines[0] as [$x,$y]) $a=max($a,$x+$slope*$y);
            foreach ($outlines[1] as [$x,$y]) $b=min($b,$x+$slope*$y);
            if ($a+.02<$b) return true;
        }
        return false;
    }

    private function separateLetters(): void {
        $boxes=[];
        foreach ($this->glyphs as [$x,$y,,,$ref]) {
            $ink=$this->glyphBox($ref,$x,$y,[]);
            if (!$ink) self::unsupported();
            $boxes[]=[$ink[0]+1,$ink[1]+1,$ink[2]-1,$ink[3]-1,$x,$y,$ref];
        }
        sort($boxes);
        $size=count($boxes);
        foreach ($boxes as $i=>$a) for ($j=$i+1;$j<$size && $boxes[$j][0]<=$a[2]+.02;++$j) {
            if (++$this->checks>200000) self::limit();
            $b=$boxes[$j];
            if ($b[1]>$a[3]+.02 || $a[1]>$b[3]+.02) continue;
            if (!$this->disjointLetters($a,$b)) self::unsupported();
        }
    }

    private function tableBorders(): bool {
        $horizontal=$vertical=0;
        foreach ($this->paths as $path) {
            if (!$path['fill'] || $path['stroke'] || isset($path['marks']) || isset($path['moveClip'])) return false;
            $d=$path['d'];
            $xs=array_column($d,1);
            $ys=array_column($d,2);
            $box=[min($xs),min($ys),max($xs),max($ys)];
            $w=$box[2]-$box[0];
            $h=$box[3]-$box[1];
            if (!self::rectangular($d,$box)) {
                // Some table writers bevel the joins between perpendicular
                // rules. Recognize the two long parallel sides and bounded
                // insets only. Retain the original corners unchanged.
                if (min($w,$h)<1 || min($w,$h)>6 || max($w,$h)<32 ||
                    !in_array(array_column($d,0),[['M','L','L','L','Z'],['M','L','L','L','Z','M']],true) ||
                    (isset($d[5]) && $d[5]!==$d[0])) return false;
                $axis=$w>$h?1:2;
                $across=3-$axis;
                if ($d[0][$across]!==$d[1][$across] || $d[2][$across]!==$d[3][$across] ||
                    ($d[0][$axis]-$d[1][$axis])*($d[3][$axis]-$d[2][$axis])<=0 ||
                    max(abs($d[0][$axis]-$d[3][$axis]),abs($d[1][$axis]-$d[2][$axis]))>min($w,$h)+.02) return false;
            }
            if ($w>=32 && $h>=1 && $h<=6) ++$horizontal;
            if ($h>=32 && $w>=1 && $w<=6) ++$vertical;
        }
        return $horizontal>=2 && $vertical>=2;
    }

    private function checkSpaces(array &$printed,array $spaces): bool {
        $recovered=false;
        $table=null;
        foreach ($printed as $index=>$proof) {
            if (!is_array($proof) || !is_array($printed[$index])) continue;
            if (!isset($proof['line'],$proof['right']) || !$proof['line']) self::unsupported();
            $line=$proof['line'];
            $indices=array_column($line,5);
            $unique=true;
            foreach ($indices as $j) {
                if (($printed[$j]??null)!==$proof) $unique=false;
                $printed[$j]=false;
            }
            if (!$unique || !$this->raster || !($table??=$this->tableBorders())) continue;
            $left=$line[0][0]*$this->scaleX-$this->x;
            $top=$line[0][2]*$this->scaleY-$this->y;
            $bottom=$line[0][3]*$this->scaleY-$this->y;
            $right=$proof['right']*$this->scaleX-$this->x;
            if ($left<0 || $top<0 || $right>$this->width || $bottom>$this->height) continue;
            $end=end($line)[1]*$this->scaleX-$this->x;
            $eps=.02*$this->scaleX;
            $baseline=$font=null;
            $last=-INF;
            $found=$expected=$blanks=$neighbours=0;
            $interior=[];
            foreach ($line as $k=>$w) {
                $expected+=mb_strlen($w[4]);
                if ($k && abs(($w[0]-$line[$k-1][1])*$this->scaleX-($right-$end))<=$eps)
                    $interior[]=$w[0]*$this->scaleX-$this->x;
            }
            $witness=false;
            foreach ($this->glyphs as [$x,$y,,,$ref]) {
                if (++$this->checks>200000) self::limit();
                if ($y<$top || $y>$bottom || $x<$left-$eps || $x>$right+$eps) continue;
                $baseline??=$y;
                if (abs($y-$baseline)>.01 || $x<=$last+.01) continue 2;
                $last=$x;
                if (abs($x-$right)<=$eps && !$spaces[$ref]) {
                    ++$neighbours;
                    continue;
                }
                $family=substr($ref,0,strrpos($ref,'-'));
                $font??=$family;
                if ($family!==$font) continue 2;
                if ($spaces[$ref]) {
                    if (abs($x-$end)<=$eps) ++$blanks;
                    elseif ($x>$end) continue 2;
                    continue;
                }
                if ($x>=$end-$eps) continue 2;
                foreach ($interior as $pos) if (abs($x-$pos)<=$eps) $witness=true;
                ++$found;
            }
            // Cairo may omit a trailing empty glyph before switching fonts.
            // Then require the identical advance at a space inside this
            // same line, with a glyph directly at the next word's origin
            // and another directly at the run end. Never infer a letter.
            if ($found!==$expected || $blanks>1 || $neighbours>1 ||
                (!$blanks && (!$witness || !$neighbours))) continue;
            foreach ($indices as $j) $printed[$j]=true;
            $recovered=true;
        }
        return $recovered;
    }

    // pdftotext honors accessibility replacements (/ActualText), which can
    // have the same length and position as a different printed label. The
    // HTML output device reports the text runs that Poppler paints. Match a
    // whole run at its own coordinates, never a substring elsewhere on the
    // page. An unrelated discrepancy outside the crop need not block it.
    // Only the PDF extraction entry point requests deferred space proofs.
    // Its per-crop read() resolves every pending entry before words().
    public static function printedWords(string $bbox,string $printed,int $page,bool $defer=false): array {
        $printed=preg_replace('~\A(?:<\?xml [^?]+\?>\s*)?<!DOCTYPE pdf2xml SYSTEM "pdf2xml\.dtd">\s*~D','',$printed,1);
        $root=self::xml($printed);
        $pages=$root->getElementsByTagName('page');
        if ($root->localName!=='pdf2xml' || $pages->length!==1 ||
            $pages->item(0)->getAttribute('number')!==(string)$page) self::unsupported();
        $words=self::xml($bbox)->getElementsByTagName('word');
        $runs=$pages->item(0)->getElementsByTagName('text');
        if ($words->length>6000 || $runs->length>6000) self::limit();
        $rows=$columns=$matches=[];
        foreach ($words as $i=>$word) {
            $y=self::num($word->getAttribute('yMin'));
            $box=[self::num($word->getAttribute('xMin')),self::num($word->getAttribute('xMax')),
                $y,self::num($word->getAttribute('yMax')),trim($word->textContent),$i];
            $rows[(int)floor($y)][]=$box;
            $columns[(int)floor($box[1]-$box[0])][]=$box;
        }
        $budget=200000;
        foreach ($runs as $run) {
            $top=self::num($run->getAttribute('top'));
            $bottom=$top+self::num($run->getAttribute('height'));
            $left=self::num($run->getAttribute('left'));
            $right=$left+self::num($run->getAttribute('width'));
            $text=trim(preg_replace('/[\h\v]+/u',' ',$run->textContent));
            if ($right===$left) {
                self::verticalRun($run,$columns,$left,$top,$bottom-$top,$text,$matches,$budget);
                continue;
            }
            $line=[];
            // With -noroundcoord both devices output PDF points. Allow
            // small rounding differences but reject an ambiguous overlap.
            for ($row=(int)floor($top-.25);$row<=floor($top+.25);$row++) {
                foreach ($rows[$row]??[] as $word) {
                    if (--$budget<0) self::limit();
                    if (abs($word[2]-$top)<=.25 && abs($word[3]-$bottom)<=.25 &&
                        $word[0]>=$left-.25 && $word[1]<=$right+.25) $line[]=$word;
                }
            }
            if (!$line) continue;
            sort($line);
            $same=abs($line[0][0]-$left)<=.25 && abs(end($line)[1]-$right)<=.25 &&
                implode(' ',array_column($line,4))===$text;
            $proof=$same || !$defer ? $same : self::trailingRun($run,$line,$left,$right,$top,$bottom);
            foreach ($line as [,,,,,$i]) $matches[$i]=isset($matches[$i])?false:$proof;
        }
        return $matches;
    }

    private function words(DOMElement $sheet,array $printed,bool $fitDigits,bool $responseGrid): void {
        $dots=$this->printedDots($sheet,$printed);
        foreach ($sheet->getElementsByTagName('word') as $index=>$word) {
            $x1=self::num($word->getAttribute('xMin'))*$this->scaleX-$this->x;
            $x2=self::num($word->getAttribute('xMax'))*$this->scaleX-$this->x;
            $y1=self::num($word->getAttribute('yMin'))*$this->scaleY-$this->y;
            $y2=self::num($word->getAttribute('yMax'))*$this->scaleY-$this->y;
            $bounds=[$x1,$y1,$x2,$y2];
            if ($this->outside($bounds)) continue;
            // A cropped caption cannot supply a label. Reject clipped words
            // centered in the diagram rather than adding unseen letters.
            $x=round(($x1+$x2)/2,2);
            $y=round(($y1+$y2)/2,2);
            if ($this->outside([$x,$y,$x,$y])) {
                // Never copy a cropped word or silently remove its visible tail.
                foreach ($this->glyphs as $i=>[$gx,$gy,,,$ref]) {
                    if ($gx>=$x1-1 && $gx<$x2 && $gy>=$y1-1 && $gy<=$y2+1) {
                        $this->checkOmittedGlyph($ref,$gx,$gy);
                        unset($this->glyphs[$i]);
                    }
                }
                continue;
            }
            if (!$this->contains($bounds))
                throw new InvalidArgumentException(_('A printed label is cut off. Include the whole label before editing.'));
            if ($this->raster && empty($printed[$index]))
                throw new InvalidArgumentException(_('A PDF label could not be matched to the printed drawing. Use the original image crop.'));
            $text=trim($word->textContent);
            if ($text==='' || mb_strlen($text)>32 || preg_match('~[\p{C}<>]|://~u',$text)) self::unsupported();
            $width=round($x2-$x1,2);
            $height=round($y2-$y1,2);
            if ($width<=0 || $height<=0) self::unsupported();
            // Text extraction alone can include invisible OCR or a hidden
            // layer. Match the printed glyph origins in the painted page.
            $colors=$origins=[];
            $mathAxis=null;
            $number=$responseGrid && preg_match('/\d/u',$text);
            $lastInk=null;
            $inkTop=INF;
            $outlined=true;
            foreach ($this->glyphs as $i=>[$gx,$gy,$ink,$layer,$ref,$region]) {
                if ($gx<$x1-1 || $gx>=$x2 || $gy<$y1-1 || $gy>$y2+1) continue;
                $colors[]=$ink;
                $origins[]=[$gx,$gy];
                // Canvas paints editable labels last. Do not move covered
                // text in front of a later stroke, fill or whiteout.
                if ($region || $this->raster || $layer<count($this->paths)) {
                    $inkBox=$this->glyphBox($ref,$gx,$gy,$bounds);
                    if ($number) {
                        // A negative text advance can paint the next digit
                        // on top of a decimal point while all text readers
                        // still agree. Compare the actual outlines, without
                        // the one-pixel anti-alias margins on either side.
                        if (!isset($this->inkBounds[$ref]) ||
                            ($lastInk!==null && $inkBox[0]+1<=$lastInk)) self::unsupported();
                        $lastInk=$inkBox[2]-1;
                    }
                    if (!isset($this->inkBounds[$ref])) $outlined=false;
                    $inkTop=min($inkTop,$inkBox[1]+1);
                    // The editable word will no longer be clipped. Require
                    // the actual outline of every letter to fit the window.
                    if ($region && (!$this->raster || !isset($this->inkBounds[$ref]) ||
                        $inkBox[0]+1<$region[0] || $inkBox[1]+1<$region[1] ||
                        $inkBox[2]-1>$region[2] || $inkBox[3]-1>$region[3])) self::unsupported();
                    if ($this->raster) {
                        $letters=(bool)preg_match('~^\p{L}[\p{L}.,/-]*$~uD',$text);
                        $retry=isset($this->inkBounds[$ref]) && ($letters || preg_match('/^[-−]?[0-9]{1,4}$/uD',$text));
                        $this->checkPrintedGlyph($inkBox,$ink,$retry?$layer:null,null,$letters);
                        // A single math symbol can sit off the normal text baseline.
                        // Retain its printed axis in thousandths of the word height
                        // only when we measured its own unobscured outline.
                        if (isset($this->inkBounds[$ref]) && in_array($text,['−','+','=','×','÷','→','←','↔'],true)) {
                            $axis=(int)round(1000*(($inkBox[1]+$inkBox[3])/2-$y1)/($y2-$y1));
                            if ($axis>=250 && $axis<=750) $mathAxis=$axis;
                        }
                    }
                    if (isset($dots[$index][$i])) {
                        // A verified marker keeps its own stroke at this layer.
                        // Check later ink against the actual painted extent.
                        $inkBox=$this->paintBounds[$layer];
                        $layer++;
                    }
                    for ($k=$layer;$k<count($this->paths);$k++) {
                        if ($this->couldCover($k,$inkBox)) self::unsupported();
                    }
                }
                unset($this->glyphs[$i]);
            }
            if (count($colors)!==mb_strlen($text) || count(array_unique($colors))!==1) self::unsupported();
            if (isset($dots[$index])) continue;
            $color=$colors[0];
            // These table fonts can reserve much more leading than the
            // nominal digit size. Fit the alphabetic baseline and measured
            // digit tops to a 72% ascent and wordLayout's 27% baseline offset.
            if ($fitDigits && preg_match('/^[0-9]{1,4}$/D',$text)) {
                $em=($origins[0][1]-$inkTop)/.72;
                if ($em>=.6*$height && $em<.9*$height) {
                    $height=round($em,2);
                    $y=round($origins[0][1]-.27*$height,2);
                }
            }
            // A printed card's line box can contain generous leading.
            // For upright words with a measured top and a single verified
            // baseline, fit the matching ascender, capital or x-height.
            if ($this->backing!==null && !$fitDigits && $outlined && ($printed[$index]??null)===true &&
                count(array_unique(array_column($origins,1)))===1 &&
                preg_match('/^[A-Za-z0-9.,:!?%()₀-₉\/-]+$/uD',$text) && preg_match('/[A-Za-z0-9]/',$text)) {
                // Proportions of the generic sans-serif face, in em.
                $ratio=match (true) {
                    (bool)preg_match('/[bdfhijkl]/',$text) => .76,
                    (bool)preg_match('/[A-Z0-9]/',$text) => .73,
                    str_contains($text,'t') => .7,
                    default => .56
                };
                $em=($origins[0][1]-$inkTop)/$ratio;
                if ($em>=.7*$height && $em<.97*$height) {
                    $height=round($em,2);
                    $y=round($origins[0][1]-.27*$height,2);
                }
            }
            $label=compact('text','x','y','width','height','color');
            $rotation=self::labelRotation($origins,$bounds);
            if ($this->raster && ($rotation?:true)!==$printed[$index]) self::unclearDirection();
            if ($rotation) $label['rotation']=$rotation;
            elseif ($mathAxis!==null) {
                // Old drawings can retain a dormant mathAxis when a teacher
                // replaces a sign. Never reinterpret those historical arrows.
                $key=in_array($text,['→','←','↔'],true)?'arrowAxis':'mathAxis';
                $label[$key]=$mathAxis;
            }
            $this->labels[]=$label;
            if (count($this->labels)>($responseGrid?512:64)) self::limit();
        }
    }

    // Page linework for the crop recognizer only. This is not a complete
    // diagram. The recognizer must separately match printed text and ink.
    public static function linework(string $svg,string $text,bool $directionFields=false): array {
        if (strlen($svg)>5000000 || strlen($text)>262144) self::limit();
        $sheet=self::xml($text)->getElementsByTagName('page')->item(0);
        if (!$sheet) self::unsupported();
        $w=self::num($sheet->getAttribute('width'));
        $h=self::num($sheet->getAttribute('height'));
        if (min($w,$h)<1) self::unsupported();
        $scale=2000/max($w,$h);
        $canvas=[(int)round($w*$scale),(int)round($h*$scale)];
        $page=new self();
        // A pair of direction fields commonly has >500 distinct strokes.
        // These never enter an editor payload. Retain the editor's cap.
        if ($directionFields) $page->pathLimit=900;
        $page->readPaths($svg,$text,[0,0,...$canvas],$canvas,null,2000,false);
        $words=[];
        foreach ($sheet->getElementsByTagName('word') as $word) {
            if (count($words)>=512) self::limit();
            $rect=[];
            foreach (['xMin','yMin','xMax','yMax'] as $name)
                $rect[]=round(self::num($word->getAttribute($name))*$scale,2);
            [$x,$y,$r,$b]=$rect;
            if ($x<0 || $y<0 || $x>=$r || $y>=$b || $r>$canvas[0]+5 || $b>$canvas[1]+5) self::unsupported();
            $text=$word->textContent;
            // Do not use a search layer over a raster, white text or
            // duplicate/invisible glyphs to name an angle.
            $count=0;
            foreach ($page->glyphs as [$a,$v,$colour,,$ref,$clip]) {
                if ($a<$x-.5 || $a>=$r || $v<$y || $v>$b) continue;
                $darkGrey=$directionFields && preg_match('/^#([0-5][0-9a-f])\1\1$/iD',$colour);
                if ((!$darkGrey && $colour!=='#000000') || $clip!==null || !isset($page->glyphDefinitions[$ref])) {
                    $count=-1;
                    break;
                }
                if (!self::spaceGlyph($page->glyphDefinitions[$ref])) ++$count;
            }
            $words[]=[$count===mb_strlen($text)?$text:'!',...$rect];
        }
        return [$canvas,$page->paths,$words];
    }

    private function readPaths(string $svg,string $text,array $box,array $canvas,?GdImage $raster,int $scale,
            bool $responseGrid): DOMElement {
        $this->raster=$raster;
        if (!in_array($scale,[1800,2000],true) || ($scale===1800 && !$raster) ||
            ($raster && (!imageistruecolor($raster) || $canvas!==[imagesx($raster),imagesy($raster)]))) self::unsupported();
        if (!array_is_list($box) || count($box)!==4 || !array_is_list($canvas) || count($canvas)!==2 ||
            count(array_filter([...$box,...$canvas],static fn($n)=>is_int($n) && $n>=0 && $n<=2000))!==6 ||
            max($canvas)!==$scale || min($box[2],$box[3])<8 || $box[0]+$box[2]>$canvas[0] || $box[1]+$box[3]>$canvas[1])
            throw new InvalidArgumentException(_('Select a drawing within the displayed page.'));
        // Only the complete 1800-pixel import render can supply a printed
        // response grid. All editable drawings retain their 64-label cap.
        if ($responseGrid && ($scale!==1800 || !$raster || $box!==[0,0,...$canvas])) self::unsupported();
        [$this->x,$this->y,$this->width,$this->height]=$box;
        $root=self::xml($svg);
        $pages=self::xml($text)->getElementsByTagName('page');
        $sheet=$pages->item(0);
        $view=preg_split('/\s+/',trim($root->getAttribute('viewBox')));
        if ($root->localName!=='svg' || $pages->length!==1 || count($view)!==4 ||
            self::num($view[0])!=0 || self::num($view[1])!=0) self::unsupported();
        $w=self::num($view[2]);
        $h=self::num($view[3]);
        if (min($w,$h)<1 || abs($w-self::num($sheet->getAttribute('width')))>0.1 ||
            abs($h-self::num($sheet->getAttribute('height')))>0.1 ||
            abs($w*$scale/max($w,$h)-$canvas[0])>1 || abs($h*$scale/max($w,$h)-$canvas[1])>1) self::unsupported();
        $this->scaleX=$this->scaleY=$scale/max($w,$h);
        $this->paperSize=[$w*$this->scaleX,$h*$this->scaleY];
        foreach (['symbol','g'] as $tag) {
            foreach ($root->getElementsByTagName($tag) as $node) {
                $id=$node->getAttribute('id');
                if (!preg_match('/^glyph-?\d+-\d+$/D',$id)) continue;
                if (isset($this->glyphDefinitions[$id])) self::unsupported();
                $this->glyphDefinitions[$id]=$node;
            }
        }
        foreach ($root->getElementsByTagName('clipPath') as $clip) {
            $id=$clip->getAttribute('id');
            if (isset($this->clips[$id])) self::unsupported();
            $this->clips[$id]=$clip;
        }
        foreach ($root->getElementsByTagName('*') as $element) {
            if (!$element->hasAttribute('id')) continue;
            $ref='#'.$element->getAttribute('id');
            if (!preg_match('/^#(?:source|image|surface|mask|clip)-?\d+$/D',$ref)) continue;
            if (isset($this->marginRefs[$ref])) self::unsupported();
            $this->marginRefs[$ref]=$element;
        }
        // Cairo fits a whole-point surface into fractional PDF dimensions
        // (e.g. A4). Undo that fit only for page coordinates and only when
        // a ruling actually carries the expected transform. Word boxes
        // from pdftotext are already in the original coordinate system.
        if ($responseGrid && ($fit=min($w/ceil($w),$h/ceil($h)))<1 && $fit>.995) {
            $dx=($w-ceil($w)*$fit)/2;
            $dy=($h-ceil($h)*$fit)/2;
            foreach ($root->getElementsByTagName('path') as $path) {
                if (!$path->hasAttribute('transform')) continue;
                [$a,$b,$c,$d,$tx,$ty]=self::matrix($path);
                if ($b==0 && $c==0 && abs($a-$fit)<.000001 && abs($d+$fit)<.000001 &&
                    abs($tx-$dx)<.001 && abs($ty-($h*$fit+$dy))<.001) {
                    $this->svgLeft=$dx;
                    $this->svgTop=$dy;
                    $this->scaleX=$this->scaleY=$this->scaleX/$fit;
                    break;
                }
            }
        }
        $this->walk($root);
        $this->svgLeft=$this->svgTop=0;
        $this->scaleX=$this->scaleY=$scale/max($w,$h);
        if ($this->backing!==null) $this->checkBacking();
        if ($this->hasMarginRules && !array_column($this->paths,'tableRule')) self::unsupported();
        if (!$this->paths) throw new InvalidArgumentException(_('No editable lines were found here. For a scan, use the image crop and add marks or answer boxes.'));

        return $sheet;
    }

    public function read(string $svg,string $text,array $box,array $canvas,?GdImage $raster=null,int $scale=2000,
            array $printed=[],bool $responseGrid=false): array {
        $sheet=$this->readPaths($svg,$text,$box,$canvas,$raster,$scale,$responseGrid);
        // Count spaces toward the page limit first. They cannot establish
        // that a character reported by text extraction is actually visible.
        $spaces=[];
        foreach ($this->glyphs as $i=>[,,,,$ref]) {
            $spaces[$ref]??=isset($this->glyphDefinitions[$ref]) && self::spaceGlyph($this->glyphDefinitions[$ref]);
        }
        $recovered=$this->checkSpaces($printed,$spaces);
        foreach ($this->glyphs as $i=>[,,,,$ref]) {
            if ($spaces[$ref]) unset($this->glyphs[$i]);
        }
        // A card crop can repair a trailing space. An answer grid
        // requires an unambiguous match for every printed word.
        if ($responseGrid && ($recovered || $this->backing!==null || $this->hasMarginRules)) self::unsupported();
        if ($recovered) $this->separateLetters();
        $this->words($sheet,$printed,$recovered && array_column($this->paths,'tableRule'),$responseGrid);
        if ($this->glyphs || ($this->backing!==null && !$this->labels)) self::unsupported();
        if ($this->paperLines) $this->verifyPaper();
        if (array_column($this->paths,'tableRule')) $this->verifyTable();
        $result=['version'=>1,'width'=>$this->width,'height'=>$this->height,'paths'=>$this->paths,'labels'=>$this->labels];
        if (strlen(json_encode($result,JSON_THROW_ON_ERROR))>220000) self::limit();
        if ($this->smallGlyphs) $this->verifySmallGlyphs($scale);
        return $result;
    }
}

function stemStudioPdfDrawingPage(string $path,int $page): array {
    if (!is_executable('/usr/bin/pdftocairo') || !is_executable('/usr/bin/pdftohtml'))
        throw new RuntimeException(_('The PDF drawing editor is unavailable. Use the image crop instead.'));
    $range=['-f',(string)$page,'-l',(string)$page];
    $svg=stemStudioPdfProcess(['/usr/bin/pdftocairo','-svg',...$range,$path,'-'],5000000);
    $text=stemStudioPdfProcess(['/usr/bin/pdftotext','-bbox',...$range,$path,'-'],1800000);
    $printed=stemStudioPdfProcess(['/usr/bin/pdftohtml','-xml','-i','-q','-zoom','1','-nomerge','-noroundcoord',
        ...$range,'-stdout',$path],1800000);
    return [$svg,$text,StemStudioPdfDrawing::printedWords($text,$printed,$page,true)];
}

function stemStudioPdfDrawing(string $path,int $page,array $box,array $canvas): array {
    $preview=stemStudioCropPreview($path,$page);
    $raster=@imagecreatefromstring(base64_decode($preview['png'],true));
    if (!$raster) throw new InvalidArgumentException(_('Could not check the printed labels. Use the original image crop.'));
    [$svg,$text,$printed]=stemStudioPdfDrawingPage($path,$page);
    return (new StemStudioPdfDrawing($path,$page))->read($svg,$text,$box,$canvas,$raster,2000,$printed);
}

// Only an unmodified, independently audited inventory crop can borrow the
// source page's coordinates. The public image remains byte-for-byte the
// same. These optional objects are private editor data, never a new grade,
// verified redraw, replacement image or request to the model.
function stemStudioPreparePdfDrawings(array &$draft,string $path,array $scans,?array $audited=null): void {
    if (!is_executable('/usr/bin/pdftocairo') || !is_executable('/usr/bin/pdftohtml') ||
        !is_file($path) || !$scans) return;
    $groups=[];
    foreach ($draft['questions']??[] as $i=>$item) {
        $page=$item['sourcePage']??null;
        $diagram=$item['diagram']??null;
        // Structured pages check the crop without planning response fields.
        // Only the original indexed question may use that transient evidence.
        // Never borrow it for a redraw, replacement, or conflicted layout.
        if ($audited!==null && (!is_array($item) || array_key_exists('responseLayout',$item) ||
            ($audited[$i]['question']??null)!==$item)) continue;
        $crop=$audited===null ? ($item['responseLayout']['figureBox']??null) : ($audited[$i]['box']??null);
        $check=$item['sourceCheck']??null;
        if (!is_int($page) || $page<1 || !isset($scans[$page]) || ($item['worksheetImport']??null)!==true ||
            !empty($item['sourceDetached']) || !empty($item['approved']) || !empty($item['verified']) ||
            !empty($item['answerVerified']) || isset($item['answerSeal']) || isset($item['answerCheck']) ||
            !is_array($diagram) || array_diff(array_keys($diagram),['id','alt']) || !stemStudioResponseCropId($item) ||
            ($check['version']??null)!==1 || !is_string($check['pageHash']??null) ||
            !stemStudioSourceRect($crop) || stemStudioResponseSpaces($item)===null) continue;
        $groups[$page][implode(',',$crop)][]=$i;
    }
    if (!$groups) return;
    // Allow space for keys, review notes and the private import checkpoint.
    // Count escaped PHP storage bytes, including every shared copy.
    $room=min(480000,2000000-strlen(json_encode($draft,JSON_INVALID_UTF8_SUBSTITUTE)));
    if ($room<=0) return;
    $end=hrtime(true)+8000000000;
    $attempts=0;
    // Use the existing 1800-pixel scan for both identity and label checks.
    // Never reuse objects on a different page or rectangle merely because
    // its visible pixels match. Invisible content can differ.
    foreach ($groups as $page=>$boxes) {
        if (hrtime(true)>$end || $room<=0) break;
        $file=$scans[$page];
        if (!is_string($file) || !is_file($file) || filesize($file)>13000000) continue;
        $info=@getimagesize($file);
        if (!$info || $info[2]!==IMAGETYPE_PNG || max($info[0],$info[1])!==1800) continue;
        $hash=hash_file('sha256',$file);
        $raster=@imagecreatefrompng($file);
        if (!$raster) continue;
        $source=null;
        foreach ($boxes as $indices) {
            if ($attempts>=48 || hrtime(true)>$end || $room<=0) return;
            $first=$indices[0];
            $crop=$audited===null ? $draft['questions'][$first]['responseLayout']['figureBox'] : $audited[$first]['box'];
            $bounds=stemStudioTaskCropBounds($raster,$crop);
            if (!$bounds || !($piece=imagecrop($raster,$bounds))) continue;
            // Mirror stemStudioSaveImage's normalized PNG without writing
            // a new file or trusting a caller-supplied image ID.
            imagesavealpha($piece,true);
            ob_start();
            imagepng($piece);
            $id='studio-'.hash('sha256',ob_get_clean());
            unset($piece);
            $indices=array_filter($indices,static fn($i)=>
                $draft['questions'][$i]['sourceCheck']['pageHash']===$hash &&
                $draft['questions'][$i]['diagram']['id']===$id);
            if (!$indices) continue;
            if (!$source) {
                try {
                    $source=stemStudioPdfDrawingPage($path,$page);
                } catch (RuntimeException | InvalidArgumentException $e) {
                    break;
                }
            }
            ++$attempts;
            try {
                $objects=(new StemStudioPdfDrawing($path,$page))->read($source[0],$source[1],array_values($bounds),
                    [$info[0],$info[1]],$raster,1800,$source[2]);
            } catch (RuntimeException | InvalidArgumentException | JsonException | ValueError $e) {
                continue;
            }
            // Catch a stale crop pairing or transposed label even when the
            // two words occupy similar pixels. This checksum is a local
            // consistency check only. The answer seal covers the full item.
            $labels=array_map(static fn($v)=>[$v['text'],(int)round(100*$v['x']),(int)round(100*$v['y']),
                ...(isset($v['mathAxis'])?[$v['mathAxis']]:[]),
                ...(isset($v['arrowAxis'])?['arrow'.$v['arrowAxis']]:[])],$objects['labels']);
            $objects['cropCheck']=hash('crc32b',json_encode([$id,count($objects['paths']),$labels],
                JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
            $bytes=(strlen(json_encode($objects))+strlen(',"pdfObjects":'))*count($indices);
            if ($bytes>$room) continue;
            $room-=$bytes;
            foreach ($indices as $i) {
                $draft['questions'][$i]['diagram']['pdfObjects']=$objects;
                if ($audited===null && ($draft['questions'][$i]['sourceCheck']['panelReview']??null)==='shared' &&
                    function_exists('stemStudioReviewPrintedPanel'))
                    stemStudioReviewPrintedPanel($draft['questions'][$i],$objects['labels']);
            }
        }
        unset($source,$raster);
    }
}
