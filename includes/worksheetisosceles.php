<?php
require_once __DIR__.'/stemstudiovector.php';
require_once __DIR__.'/worksheetflowovals.php';

// A faithful transcription of printed paths, never an angle solver. Keep the
// original orientation, two ticks, every arc and the exact printed symbols.
// No vertices, values or equalities are inferred from the proposed answer.
final class StemStudioIsosceles {
    public static function candidate(array $q): bool {
        $image=$q['diagram']??null;
        $layout=$q['responseLayout']??null;
        $source=$q['sourceCheck']??null;
        if (($q['worksheetImport']??null)!==true || !is_int($q['sourcePage']??null) || $q['sourcePage']<1 ||
            !in_array($q['type']??null,['number','essay','multipart'],true) ||
            !empty($q['approved']) || !empty($q['verified']) || !empty($q['answerVerified']) || !empty($q['verification']) ||
            array_intersect(array_keys($q),['pin','qid','sourceDetached','answerCheck','answerSeal','variants',
                'bestOf','figure','missingImage','tableCells','rubric','sketch']) ||
            !is_array($image) || array_diff(array_keys($image),['id','alt','pdfObjects']) || !stemStudioResponseCropId($q) ||
            !is_string($image['alt']??null) || ($source['version']??null)!==1 ||
            array_diff(array_keys($source),['version','pageHash']) || !is_string($source['pageHash']??null) ||
            ($layout['owner']??null)!==0 || !stemStudioSourceRect($layout['figureBox']??null) ||
            stemStudioResponseSpaces($q)!==[] || !is_string($q['prompt']??null)) return false;
        $text=$q['prompt'];
        foreach ($q['parts']??[] as $p) {
            if (!is_string($p['prompt']??null) || isset($p['pin']) || isset($p['diagram'])) return false;
            $text.=' '.$p['prompt'];
        }
        return preg_match('/\bangles?\b/i',$text) && !preg_match('/\b(?:draw|measure with|protractor|construct|sketch)\b/i',$text);
    }

    // Use the existing bounded reader, including its glyph, clip, opacity
    // and visibility checks. A control in some *other* question must not
    // break XML for the entire page. The replacement character is never an
    // allowed triangle label. A multiply operation on a reusable surface can
    // only pass read() if its entire clipped surface is outside this crop.
    private static function page(string $file,int $page): array {
        $range=['-f',(string)$page,'-l',(string)$page];
        $svg=stemStudioPdfProcess(['/usr/bin/pdftocairo','-svg',...$range,$file,'-'],5000000);
        $svg=preg_replace('/(<use xlink:href="#surface-?\d+") comp-op="multiply"(?= )/D','$1',$svg);
        $text=stemStudioPdfProcess(['/usr/bin/pdftotext','-bbox',...$range,$file,'-'],1800000);
        $text=str_replace("\x08","\u{FFFD}",$text);
        $printed=stemStudioPdfProcess(['/usr/bin/pdftohtml','-xml','-i','-q','-zoom','1','-nomerge','-noroundcoord',
            ...$range,'-stdout',$file],1800000);
        return [$svg,$text,StemStudioPdfDrawing::printedWords($text,$printed,$page,true)];
    }

    // A tick must cross one side well away from either vertex, with
    // substantial ink on both sides. Reject two ticks on the same edge.
    private static function edge(array $triangle,array $tick): ?int {
        [[,$x,$y],[,$u,$v]]=$tick;
        $dx=$u-$x;
        $dy=$v-$y;
        $size=hypot($dx,$dy);
        $edge=null;
        foreach ($triangle as $i=>[$a,$b]) {
            [$c,$d]=$triangle[($i+1)%3];
            $length=hypot($c-$a,$d-$b);
            if ($length<40 || $size<7 || $size>.35*$length) return null;
            $det=($c-$a)*$dy-($d-$b)*$dx;
            if (abs($det)<.5*$length*$size) continue;
            $t=(($x-$a)*$dy-($y-$b)*$dx)/$det;
            $s=(($x-$a)*($d-$b)-($y-$b)*($c-$a))/$det;
            if ($t<.2 || $t>.8 || $s<.2 || $s>.8) continue;
            if ($edge!==null) return null;
            $edge=$i;
        }
        return $edge;
    }

    // A printed square must sit on both edges of the same corner. Check
    // the four actual points, allowing for the thickness of the strokes.
    private static function squareCorner(array $triangle,array $square): bool {
        foreach ($triangle as $i=>[$x,$y]) foreach ($square as $j=>[$a,$b]) {
            if (hypot($a-$x,$b-$y)>2) continue;
            [$c,$d]=$square[($j+1)%4];
            [$e,$f]=$square[($j+3)%4];
            [$g,$h]=$square[($j+2)%4];
            $length=hypot($c-$a,$d-$b);
            if ($length<7 || abs($length-hypot($e-$a,$f-$b))>1 ||
                abs(($c-$a)*($e-$a)+($d-$b)*($f-$b))>$length ||
                hypot($g+$a-$c-$e,$h+$b-$d-$f)>1) continue;
            $sides=[];
            foreach ([1,2] as $k) {
                [$u,$v]=$triangle[($i+$k)%3];
                $side=hypot($u-$x,$v-$y);
                if ($length>.3*$side) continue;
                $tx=$x+($u-$x)*$length/$side;
                $ty=$y+($v-$y)*$length/$side;
                if (hypot($c-$tx,$d-$ty)<=2) $sides[$k]=1;
                if (hypot($e-$tx,$f-$ty)<=2) $sides[$k]=2;
            }
            if (count(array_unique($sides))===2) return true;
        }
        return false;
    }

    // Called only with a successful StemStudioPdfDrawing::read result.
    public static function spec(array $objects): ?array {
        $w=$objects['width'];
        $h=$objects['height'];
        $panel=$objects['labels']===[];
        if (min($w,$h)<90 || max($w,$h)>($panel?700:520) || !in_array(count($objects['labels']),[0,2,3],true)) return null;
        $factor=min(3,(int)floor(1400/max($w,$h)));
        $xy=static fn($x,$y)=>[round($x*$factor,2),round($y*$factor,2)];
        $nodes=$segments=$paths=$labels=$triangles=$ticks=$squares=[];
        $arcs=0;
        foreach ($objects['paths'] as $path) {
            if (array_diff(array_keys($path),['d','fill','stroke','lineWidth','cap','join','rule','clip']) ||
                $path['fill']!==null || !$path['stroke'] || $path['lineWidth']<.7 || $path['lineWidth']>4) return null;
            $d=$path['d'];
            $ops=implode('',array_column($d,0));
            $style=['color'=>$path['stroke'],'width'=>round($factor*$path['lineWidth'],2)];
            [$x,$y,$width,$height]=$path['clip']??[0,0,$w,$h];
            foreach ($d as $cmd) for ($j=1;$j<count($cmd);$j+=2) {
                if ($cmd[$j]<$x || $cmd[$j]>$x+$width || $cmd[$j+1]<$y || $cmd[$j+1]>$y+$height) return null;
            }
            $square=$panel && ($ops==='MLLLZ' || ($ops==='MLLLZM' && $d[0]===$d[5]));
            if ($square || $ops==='MLLZ' || ($ops==='MLLZM' && $d[0]===$d[4])) {
                $n=$square?4:3;
                $index=$square?count($squares):count($triangles);
                if ($index>=($panel?6:1)) return null;
                $prefix=$square?'mark'.$index:($panel?'tri'.$index:'');
                $points=$ring=[];
                $joined=$panel && ($path['join']??null)==='miter';
                for ($i=0;$i<$n;$i++) {
                    $from=$prefix.chr(65+$i);
                    $to=$prefix.chr(65+(($i+1)%$n));
                    $points[]=[$d[$i][1],$d[$i][2]];
                    $nodes[$from]=$xy(...$points[$i]);
                    if ($joined) $ring[]=$from;
                    else $segments[]=compact('from','to')+$style;
                }
                if ($joined) $paths[]=['nodes'=>[...$ring,$ring[0]],'kind'=>'polyline']+$style;
                if ($square) $squares[]=$points;
                else {
                    // No shared vertices or overlapping triangle panels.
                    foreach ($triangles as $other) {
                        $separate=false;
                        foreach ([0,1] as $axis) {
                            $a=array_column($points,$axis);
                            $b=array_column($other,$axis);
                            if (max($a)<min($b) || max($b)<min($a)) $separate=true;
                        }
                        if (!$separate) return null;
                    }
                    $triangles[]=$points;
                }
            } elseif ($ops==='ML') {
                $ticks[]=[$d,$style];
            } elseif (in_array($ops,['MC','MCC'],true)) {
                // Keep the actual Bézier controls rather than fitting a
                // circular sector using an apparent or computed angle.
                $start='arc'.(++$arcs);
                $nodes[$start]=$xy($d[0][1],$d[0][2]);
                foreach (array_slice($d,1) as $curve) {
                    $chain=[$start];
                    for ($j=1;$j<7;$j+=2) {
                        $chain[]=$start='control'.count($nodes);
                        $nodes[$start]=$xy($curve[$j],$curve[$j+1]);
                    }
                    $paths[]=['nodes'=>$chain,'kind'=>'cubic']+$style;
                }
            } else return null;
        }
        if (count($triangles)<($panel?2:1) || count($ticks)!==2*count($triangles) ||
            $arcs!==count($objects['labels'])) return null;
        $marked=[];
        foreach ($squares as $square) {
            $owners=array_keys(array_filter($triangles,static fn($t)=>self::squareCorner($t,$square)));
            if (count($owners)!==1 || isset($marked[$owners[0]])) return null;
            $marked[$owners[0]]=true;
        }
        $edges=[];
        foreach ($ticks as $i=>[$d,$style]) {
            $owners=array_filter(array_map(static fn($t)=>self::edge($t,$d),$triangles),static fn($e)=>$e!==null);
            if (count($owners)!==1) return null;
            $owner=array_key_first($owners);
            $edge=$owners[$owner];
            if (isset($edges[$owner][$edge]) || count($edges[$owner]??[])>=2) return null;
            $edges[$owner][$edge]=true;
            $from='tick'.$i.'a';
            $to='tick'.$i.'b';
            $nodes[$from]=$xy($d[0][1],$d[0][2]);
            $nodes[$to]=$xy($d[1][1],$d[1][2]);
            $segments[]=compact('from','to')+$style;
        }
        $given=$unknown=false;
        $seen=[];
        foreach ($objects['labels'] as $label) {
            if (array_diff(array_keys($label),['text','x','y','width','height','color']) ||
                $label['height']<10 || $label['height']>32) return null;
            $text=$label['text'];
            if (preg_match('/^[a-z]$/iD',$text)) {
                $name=$text;
                if (isset($seen[$name])) return null;
                $seen[$name]=$unknown=true;
            } elseif (preg_match('/^([1-9]\d{0,2})°$/uD',$text,$m) && (int)$m[1]<180) $given=true;
            else return null;
            // PDF text uses box centres. Native text is placed on its baseline.
            $baseline=$label['y']+.28*$label['height'];
            $size=.87*$label['height'];
            if (str_ends_with($text,'°')) {
                // Estimate Sans advance from the digits and degree sign.
                // Some PDF fonts report a box shorter than the em size.
                $advance=.61*(strlen($text)-strlen('°'))+.38;
                $size=max($size,min(1.1*$label['height'],$label['width']/$advance));
            }
            $labels[]=['text'=>$text,'at'=>$xy($label['x'],$baseline),
                'size'=>min(64,round($size*$factor)),'color'=>$label['color']];
        }
        if (!$panel && (!$given || !$unknown)) return null;
        return ['id'=>'geometry-diagram','params'=>['width'=>$w*$factor,'height'=>$h*$factor,'font'=>'Sans',
            'diagram'=>json_encode(compact('nodes','segments','paths','labels'),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]];
    }

    // Reject missing ink in either direction, including a clipped mark, an
    // unexpected renderer error banner or a mismatched page transformation.
    public static function matches(GdImage $crop,string $png,array $labels): bool {
        $w=imagesx($crop);
        $h=imagesy($crop);
        $render=@imagecreatefromstring($png);
        if (!$render || abs(imagesx($render)*$h-imagesy($render)*$w)>max($w,$h) || imagesx($render)<$w) return false;
        $small=imagecreatetruecolor($w,$h);
        imagefill($small,0,0,0xffffff);
        imagecopyresampled($small,$render,0,0,0,0,$w,$h,imagesx($render),imagesy($render));
        $ink=static function($image,$x,$y) {
            $c=imagecolorat($image,$x,$y);
            if (($c>>24)>64 || min(($c>>16)&255,($c>>8)&255,$c&255)>165) return 0;
            return (($c>>16)&255)>(($c>>8)&255)+32 ? 2 : 1;
        };
        // Only an isolated single-letter component can have different
        // serifs or descenders. Require a matching component in each image
        // before allowing the extra two pixels. Never relax a number or arc.
        $letters=array_filter($labels,static fn($v)=>preg_match('/^[a-z]$/iD',$v['text']));
        $masks=[];
        foreach ([$crop,$small] as $im) {
            $rows=[];
            for ($y=0;$y<$h;$y++) {
                $row='';
                for ($x=0;$x<$w;$x++) $row.='.#+'[$ink($im,$x,$y)];
                $rows[]=$row;
            }
            if (!($parts=stemStudioFlowComponents($rows))) return false;
            foreach ($letters as $label) {
                $inside=array_filter($parts,static fn($p)=>
                    abs(($p['l']+$p['r'])/2-$label['x'])<=3 && abs(($p['t']+$p['b'])/2-$label['y'])<=4 &&
                    $p['r']-$p['l']<=$label['width']+4 && $p['b']-$p['t']<=$label['height'] &&
                    $p['b']-$p['t']>=$label['height']*.3 && $p['ink']>=10);
                if (count($inside)!==1) return false;
                foreach (reset($inside)['runs'] as [$y,$l,$r])
                    for ($x=$l;$x<=$r;$x++) $rows[$y][$x]='L';
            }
            $masks[]=$rows;
        }
        foreach ([$masks,array_reverse($masks)] as [$a,$b]) {
            $count=0;
            for ($y=0;$y<$h;$y++) for ($x=0;$x<$w;$x++) {
                $tone=$a[$y][$x];
                if ($tone==='.') continue;
                ++$count;
                $r=$tone==='L'?5:3;
                for ($j=max(0,$y-$r);$j<=min($h-1,$y+$r);$j++) {
                    for ($i=max(0,$x-$r);$i<=min($w-1,$x+$r);$i++) {
                        if ($b[$j][$i]===$tone) continue 3;
                    }
                }
                return false;
            }
            if ($count<100) return false;
        }
        return true;
    }

    public static function prepare(array &$draft,string $path,array $scans): void {
        if (!empty($draft['published']) || isset($draft['sourceLinks']) || !is_file($path) ||
            !is_executable(STEM_STUDIO_ENGINE) || !is_executable('/usr/bin/pdftocairo') ||
            !is_executable('/usr/bin/pdftohtml') || !is_executable('/usr/bin/pdftoppm')) return;
        $pages=[];
        foreach ($draft['questions'] as $i=>$q) {
            if (self::candidate($q) && isset($scans[$q['sourcePage']])) $pages[$q['sourcePage']][]=$i;
        }
        $end=hrtime(true)+8000000000;
        $room=2000000-strlen(json_encode($draft,JSON_INVALID_UTF8_SUBSTITUTE));
        $attempts=0;
        foreach ($pages as $page=>$indices) {
            if (hrtime(true)>$end || $room<8000) return;
            try {
                // Only the same unaltered 1800-pixel render can supply the
                // page geometry. No rescaling or deskewing of stored boxes.
                $file=$scans[$page];
                if (!is_string($file) || !is_file($file) || filesize($file)>13000000) continue;
                $hash=hash_file('sha256',$file);
                $scan=stemStudioPdfProcess(['/usr/bin/pdftoppm','-f',(string)$page,'-l',(string)$page,
                    '-scale-to','1800','-singlefile','-png',$path],13000000);
                if ($hash!==hash('sha256',$scan) || !($raster=@imagecreatefromstring($scan))) continue;
                $canvas=[imagesx($raster),imagesy($raster)];
                [$svg,$text,$words]=self::page($path,$page);
            } catch (RuntimeException | InvalidArgumentException | JsonException | ValueError $e) {
                continue;
            }
            foreach ($indices as $i) {
                if (hrtime(true)>$end || ++$attempts>16 || $room<8000) return;
                $q=$draft['questions'][$i];
                if ($hash!==$q['sourceCheck']['pageHash']) continue;
                try {
                    $bounds=stemStudioTaskCropBounds($raster,$q['responseLayout']['figureBox']);
                    if (!$bounds || !($crop=imagecrop($raster,$bounds))) continue;
                    imagesavealpha($crop,true);
                    ob_start();
                    imagepng($crop);
                    if ('studio-'.hash('sha256',ob_get_clean())!==$q['diagram']['id']) continue;
                    $drawing=(new StemStudioPdfDrawing($path,$page))->read($svg,$text,array_values($bounds),
                        $canvas,$raster,1800,$words);
                    if (isset($q['diagram']['pdfObjects'])) {
                        $old=$q['diagram']['pdfObjects'];
                        if (!is_array($old)) continue;
                        unset($old['cropCheck']);
                        if ($old!==$drawing) continue;
                    }
                    $spec=self::spec($drawing);
                    if (!$spec) continue;
                    $png=stemStudioRenderPng($spec);
                    if (!self::matches($crop,$png,$drawing['labels'])) continue;
                    $id=stemStudioSaveImage($png);
                    $q['diagram']=['id'=>$id,'source'=>$spec['id'],'params'=>$spec['params'],
                        'alt'=>$q['diagram']['alt'],'originalCrop'=>$q['diagram']];
                    stemStudioHoldResponseLayout($q,$drawing['labels']
                        ? _('Check the editable triangle, both side marks and all angle labels against the worksheet.')
                        : _('Check each editable triangle and all side and angle marks against the worksheet.'));
                    $room-=strlen(json_encode($q))-strlen(json_encode($draft['questions'][$i]));
                    if ($room>=0) $draft['questions'][$i]=$q;
                } catch (RuntimeException | InvalidArgumentException | JsonException | ValueError $e) {
                    continue;
                }
            }
        }
    }
}

function stemStudioPrepareIsosceles(array &$draft,string $path,array $scans): void {
    StemStudioIsosceles::prepare($draft,$path,$scans);
}
