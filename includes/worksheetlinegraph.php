<?php
// Mirror stemstudio-graph-redraw-model.js. The editor verifies the *exact*
// serialized geometry on reopen. Never import arbitrary geometry, asset IDs
// or a model-supplied answer. An uncertain trace keeps the original crop.
function stemStudioInventoryLineGraph(array $settings): ?array {
    try {
        return StemStudioInventoryGraph::spec($settings);
    } catch (InvalidArgumentException | JsonException $e) {
        return null;
    }
}

final class StemStudioInventoryGraph {
    private const WIDTH=960, HEIGHT=636, LEFT=156, RIGHT=884, TOP=74, BOTTOM=536;
    private const INK='#20364b', LINE='#12569b';

    private static function fields($row,array $required,array $defaults=[]): array {
        $keys=array_flip($required);
        if (!is_array($row) || count($row)>count($required)+count($defaults) ||
            array_diff_key($keys,$row) || array_diff_key($row,$keys,$defaults)) throw new InvalidArgumentException();
        return $row+$defaults;
    }

    // All coordinate and tick arithmetic except pixel placement uses exact
    // thousandths. Never round a source coordinate onto the nearest tick.
    private static function number($value): int {
        if (is_string($value)) {
            if (strlen($value)>32 || !preg_match('/^ *([+−-]?(?:[0-9]{1,5}(?:\.[0-9]{1,3})?|\.[0-9]{1,3})) *$/uD',$value,$m))
                throw new InvalidArgumentException();
            $value=(float)str_replace('−','-',$m[1]);
        }
        if ((!is_int($value) && !is_float($value)) || !is_finite($value) || abs($value)>=100000)
            throw new InvalidArgumentException();
        $milli=(int)round($value*1000);
        if ($value!=$milli/1000) throw new InvalidArgumentException();
        return $milli;
    }

    private static function caption($raw,int $limit,bool $required=false): string {
        if (!is_string($raw) || strlen($raw)>256 || preg_match('/[\p{C}\p{Zl}\p{Zp}<>]/u',$raw)!==0)
            throw new InvalidArgumentException();
        $text=preg_replace('/^\s+|\s+$/u','',$raw);
        // JS string lengths count UTF-16 code units.
        if (($required && $text==='') || strlen(mb_convert_encoding($text,'UTF-16LE','UTF-8'))>2*$limit ||
            preg_match('/^(?:[?_]+|\[blank\]|unknown|unclear|unreadable)$/iuD',$text)) throw new InvalidArgumentException();
        return preg_replace('/\s+/u',' ',$text);
    }

    private static function axis($raw,int $maxIntervals): array {
        $axis=self::fields($raw,['label','min','max','step'],['divisions'=>1]);
        $label=self::caption($axis['label'],26,true);
        $min=self::number($axis['min']);
        $max=self::number($axis['max']);
        $step=self::number($axis['step']);
        $divisions=self::number($axis['divisions']);
        if ($min>=$max || $step<=0 || ($max-$min)%$step || $divisions%1000 ||
            $divisions<1000 || $divisions>10000) throw new InvalidArgumentException();
        $divisions=intdiv($divisions,1000);
        $count=intdiv($max-$min,$step);
        if ($count>$maxIntervals || $count*$divisions>40 || $step%$divisions) throw new InvalidArgumentException();
        return compact('label','min','max','step','divisions','count');
    }

    private static function pixel(array $axis,int $value,bool $horizontal): float {
        $min=$axis['min']/1000;
        $fraction=($value/1000-$min)/($axis['max']/1000-$min);
        $pos=$horizontal ? self::LEFT+$fraction*(self::RIGHT-self::LEFT) :
            self::BOTTOM+$fraction*(self::TOP-self::BOTTOM);
        // Number.toFixed(8) uses the actual binary value and rounds exact
        // positive ties up. Every exact half at eight places is a multiple
        // of 1/512. PHP round() alone also changes values just below a tie.
        if (floor($pos*512)===$pos*512) return round($pos,8);
        return (float)sprintf('%.8F',$pos);
    }

    private static function tickText(int $value): string {
        $abs=abs($value);
        $fraction=rtrim(sprintf('%03d',$abs%1000),'0');
        return ($value<0?'−':'').intdiv($abs,1000).($fraction!==''?'.'.$fraction:'');
    }

    private static function textWidth(string $text,int $size): int {
        $em=0;
        foreach (mb_str_split($text) as $c) {
            $em+=preg_match('/[0-9]/',$c)?0.64:(str_contains(" .,'il",$c)?0.34:
                (preg_match('/[a-z]/',$c) && $c!=='m' && $c!=='w'?0.66:1.03));
        }
        return (int)ceil($em*$size);
    }

    private static function titleSize(string $text,int $length): int {
        for ($size=29;$size>=22;$size--) if (self::textWidth($text,$size)<=$length) return $size;
        throw new InvalidArgumentException();
    }

    // Clip the segment against both intervals of the proposed label box.
    private static function crosses(array $a,array $b,array $box): bool {
        $lo=0;
        $hi=1;
        foreach ([0,1] as $axis) {
            $delta=$b[$axis]-$a[$axis];
            $start=$a[$axis];
            [$min,$max]=$box[$axis];
            if ($delta==0) {
                if ($start<$min || $start>$max) return false;
                continue;
            }
            $i=($min-$start)/$delta;
            $j=($max-$start)/$delta;
            $lo=max($lo,min($i,$j));
            $hi=min($hi,max($i,$j));
        }
        return $lo<=$hi;
    }

    private static function labelOffset(array $positions,int $index,string $text,array &$placed): array {
        [$x,$y]=$positions[$index];
        $half=self::textWidth($text,24)/2+6;
        $options=[[0,-31],[0,31],[$half+14,0],[-$half-14,0],[0,54],[0,-54]];
        foreach ([1,-1] as $side) foreach ([-1,1] as $up) {
            $options[]=[$side*($half+8),$up*29];
            $options[]=[$side*($half+8),$up*65];
            $options[]=[$side*($half+46),$up*24];
        }
        foreach ($options as [$dx,$dy]) {
            $l=$x+$dx-$half;
            $r=$x+$dx+$half;
            $t=$y+$dy-17;
            $b=$y+$dy+17;
            if ($l<self::LEFT+5 || $r>self::WIDTH-8 || $t<self::TOP-14 || $b>self::BOTTOM-5) continue;
            foreach ($placed as [[$left,$right],[$top,$bottom]])
                if ($left<$r && $right>$l && $top<$b && $bottom>$t) continue 2;
            $box=[[$l,$r],[$t,$b]];
            foreach ($positions as $i=>[$u,$v]) {
                if (($u+10>$l && $u-10<$r && $v+10>$t && $v-10<$b) ||
                    ($i && self::crosses($positions[$i-1],$positions[$i],$box))) continue 2;
            }
            $placed[]=$box;
            return [$dx,$dy+8];
        }
        throw new InvalidArgumentException();
    }

    public static function spec(array $settings): array {
        $raw=self::fields($settings,['x','y','grid','markers','points'],['title'=>'']);
        $x=self::axis($raw['x'],20);
        $y=self::axis($raw['y'],14);
        $title=self::caption($raw['title'],42);
        $grid=$raw['grid'];
        $markers=$raw['markers'];
        if (!is_bool($grid) || !is_bool($markers) || !is_array($raw['points']) || !array_is_list($raw['points']) ||
            count($raw['points'])<2 || count($raw['points'])>20) throw new InvalidArgumentException();
        $positions=$names=$guides=[];
        foreach ($raw['points'] as $i=>$p) {
            $p=self::fields($p,['x','y'],['label'=>'','guide'=>'']);
            $a=self::number($p['x']);
            $b=self::number($p['y']);
            $guide=$p['guide'];
            if ($a<$x['min'] || $a>$x['max'] || $b<$y['min'] || $b>$y['max'] || ($i && $a<=$lastX) ||
                !in_array($guide,['','x','y','both'],true) ||
                ($a===$x['min'] && in_array($guide,['y','both'],true)) ||
                ($b===$y['min'] && in_array($guide,['x','both'],true))) throw new InvalidArgumentException();
            $lastX=$a;
            $names[]=self::caption($p['label'],8);
            $guides[]=$guide;
            $pos=[self::pixel($x,$a,true),self::pixel($y,$b,false)];
            foreach ($positions as [$u,$v]) if (hypot($pos[0]-$u,$pos[1]-$v)<17) throw new InvalidArgumentException();
            $positions[]=$pos;
        }

        // Property and insertion order are part of the graph editor contract.
        $nodes=['worksheetGraphX'=>[(self::LEFT+self::RIGHT)/2,self::HEIGHT-20],
            'worksheetGraphY'=>[33,(self::TOP+self::BOTTOM)/2]];
        $segments=$points=$placed=[];
        $labels=[
            ['node'=>'worksheetGraphX','text'=>$x['label'],'size'=>self::titleSize($x['label'],self::RIGHT-self::LEFT),'color'=>self::INK],
            ['node'=>'worksheetGraphY','text'=>$y['label'],'size'=>self::titleSize($y['label'],self::BOTTOM-self::TOP),'color'=>self::INK,'rotate'=>-90]
        ];
        if ($title!=='') $labels[]=['at'=>[self::WIDTH/2,39],'text'=>$title,'size'=>self::titleSize($title,self::WIDTH-44),
            'weight'=>'bold','color'=>self::INK];
        $lastTick=[];
        foreach (['x'=>$x,'y'=>$y] as $key=>$axis) {
            $horizontal=$key==='x';
            $inc=intdiv($axis['step'],$axis['divisions']);
            $lastEdge=-INF;
            $lastTick[$key]=$axis['count']*$axis['divisions'];
            for ($i=0;$i<=$lastTick[$key];$i++) {
                $value=$axis['min']+$inc*$i;
                $major=$i%$axis['divisions']===0;
                $pos=self::pixel($axis,$value,$horizontal);
                $id=$key.$i;
                $tick=$major?9:5;
                $nodes[$id]=$horizontal?[$pos,self::BOTTOM+$tick]:[self::LEFT-$tick,$pos];
                $nodes[$id.'e']=$horizontal?[$pos,$grid?self::TOP:self::BOTTOM]:[$grid?self::RIGHT:self::LEFT,$pos];
                $segments[]=['from'=>$id,'to'=>$id.'e','color'=>!$i || !$grid?self::INK:($major?'#a6bacb':'#d9e3eb'),
                    'width'=>!$i?2.5:($major?1.5:1)];
                if (!$major) continue;
                $text=self::tickText($value);
                $w=self::textWidth($text,23);
                if (($horizontal && ($pos-$w/2<$lastEdge+9 || $pos+$w/2>self::WIDTH-6)) ||
                    (!$horizontal && $w>96)) throw new InvalidArgumentException();
                $lastEdge=$pos+$w/2;
                $labels[]=['node'=>$id,'text'=>$text,'offset'=>$horizontal?[0,30]:[-($w/2+10),8],'size'=>23,'color'=>self::INK];
            }
        }
        if (!$grid) foreach ($lastTick as $axis=>$last) {
            $segments[]=['from'=>$axis.'0e','to'=>$axis.$last.'e','color'=>self::INK,'width'=>2.5];
        }
        // Draw only the explicitly printed projections, behind the data.
        foreach ($positions as $i=>[$a,$b]) foreach (['x','y'] as $axis) {
            if ($guides[$i]!=='both' && $guides[$i]!==$axis) continue;
            $id='g'.$axis.$i;
            $nodes[$id]=$axis==='x'?[$a,self::BOTTOM]:[self::LEFT,$b];
            $segments[]=['from'=>$id,'to'=>'p'.$i,'color'=>'#486079','width'=>2,'style'=>'dashed'];
        }
        foreach ($positions as $i=>$position) {
            $id='p'.$i;
            $nodes[$id]=$position;
            if ($i) $segments[]=['from'=>'p'.($i-1),'to'=>$id,'color'=>self::LINE,'width'=>5];
            if ($markers) $points[]=['node'=>$id,'radius'=>7,'color'=>self::LINE];
            if ($names[$i]!=='') $labels[]=['node'=>$id,'text'=>$names[$i],
                'offset'=>self::labelOffset($positions,$i,$names[$i],$placed),'color'=>self::INK,'size'=>24,'halo'=>true,'weight'=>'bold'];
        }
        if (count($nodes)>200) throw new InvalidArgumentException();
        $diagram=json_encode(compact('nodes','segments','labels','points'),
            JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        $params=['width'=>self::WIDTH,'height'=>self::HEIGHT,'font'=>'Sans','diagram'=>$diagram];
        if (strlen(mb_convert_encoding($diagram,'UTF-16LE','UTF-8'))>48000 ||
            strlen(json_encode($params,JSON_THROW_ON_ERROR))>60000) throw new InvalidArgumentException();
        return ['id'=>'geometry-diagram','params'=>$params,'alt'=>'Line graph of '.$y['label'].' against '.$x['label'].'.'];
    }
}
