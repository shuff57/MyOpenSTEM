<?php
// Some packages print observed and expected counts on alternating lines
// without rulings. Use the PDF text layer for a proposed transcription,
// retaining every printed digit, suppression mark and the original crop.
// The usual independent page and solution reviews are still required.
final class StemStudioPrintout {
    public static function read(string $text,string $pdf,string $png,int $page): ?array {
        if (strlen($text)>16000 || !preg_match('/\bchi[- ]squared?\b/iu',$text) ||
            !preg_match('/\bd\.\h*f\.\h*=\h*\d/iu',$text) ||
            preg_match('/\b(?:answers?|worked solutions?|cont(?:inued)?\.?|previous page|next page|marks?|points?)\b|[<>|]/iu',$text) ||
            !($size=@getimagesize($png))) return null;
        require_once __DIR__.'/worksheettableproof.php';
        $words=stemStudioTablePageWords($pdf,$page,$size[0],$size[1]);
        if (!$words || !($image=@imagecreatefrompng($png))) return null;
        $groups=stemStudioTableGroups(stemStudioTableStrokes($image,false),stemStudioTableStrokes($image,true));
        return self::inventory($text,$words,$size[0],$size[1],$groups);
    }

    // Do not trust whitespace alone for table membership. The text read
    // with layout and a second pass over page coordinates must agree.
    private static function lines(string $text,array $words): ?array {
        usort($words,static fn($a,$b)=>($a[1]+$a[3])<=>($b[1]+$b[3]));
        $rows=[];
        $center=null;
        foreach ($words as $word) {
            if ($word[0]>=$word[2] || $word[1]>=$word[3]) return null;
            if ($center===null || $word[1]>=$center) {
                $rows[]=[];
                $center=($word[1]+$word[3])/2;
            }
            $rows[count($rows)-1][]=$word;
        }
        $lines=[];
        foreach (preg_split('/\R/u',$text) as $line)
            if (trim($line)!=='') $lines[]=preg_replace('/\h+/u',' ',trim($line));
        if (count($rows)!==count($lines)) return null;
        foreach ($rows as $i=>&$row) {
            usort($row,static fn($a,$b)=>$a[0]<=>$b[0]);
            if (str_replace(' ','',implode('',array_column($row,4)))!==str_replace(' ','',$lines[$i])) return null;
        }
        unset($row);
        return [$lines,$rows];
    }

    private static function table(array $lines,array $words,array $xs,array $ys): ?string {
        if (count($lines)<7 || !preg_match('/^[\pL ]{1,45}$/uD',$lines[0]) ||
            !preg_match('/^([\pL ]{1,35}?) ((?:\d+ ){2,7})(All|Total)$/iuD',$lines[1],$m)) return null;
        $numbers=explode(' ',trim($m[2]));
        if (array_map('strval',range(1,count($numbers)))!==$numbers) return null;
        $width=count($numbers)+1;
        $header=array_slice($words[1],-$width);
        $corner=count($words[1])-$width;
        if ($corner<1 || count($xs)!==$width+2 || array_column($header,4)!==[...$numbers,$m[3]]) return null;
        foreach ($words[0] as $word)
            if ($word[0]<$xs[0] || $word[2]>end($xs) || ($word[1]+$word[3])/2>=$ys[0]) return null;
        foreach ($words[1] as $i=>$word) {
            $column=max(0,$i-$corner+1);
            $center=($word[1]+$word[3])/2;
            if ($word[0]<$xs[$column] || $word[2]>$xs[$column+1] || $center<=$ys[0] || $center>=$ys[1])
                return null;
        }
        $grid=[[$m[1],...$numbers,$m[3]]];
        $totals=array_fill(0,$width,0);
        $labels=[];
        $end=false;
        for ($i=2;$i<count($lines);$i++) {
            $observed=$i%2===0;
            $cells=explode(' ',$lines[$i]);
            $label=$observed?array_shift($cells):'';
            if (count($cells)!==$width || count($words[$i])!==$width+(int)$observed ||
                (!$observed && $i===3 && !str_contains($lines[$i],'.'))) return null;
            $y=($words[$i][0][1]+$words[$i][0][3])/2;
            $r=count(array_filter($ys,static fn($v)=>$v<$y));
            if ($r<2 || $r>=count($ys) || ($observed && ($r!==count($grid)+1 ||
                $words[$i][0][0]<$xs[0] || $words[$i][0][2]>$xs[1]))) return null;
            $positions=array_slice($words[$i],-$width);
            foreach ($cells as $j=>$v) {
                $w=$positions[$j];
                if ($w[4]!==$v || $w[0]<$xs[$j+1] || $w[2]>$xs[$j+2] ||
                    ($w[1]+$w[3])/2<=$ys[$r-1] || ($w[1]+$w[3])/2>=$ys[$r] ||
                    !preg_match($observed?'/^(?:0|[1-9]\d{0,5})$/D':'/^(?:\d{1,6}(?:\.\d{1,5})?|\*{2})$/D',$v)) return null;
            }
            if ($observed) {
                if ($end || !preg_match('/^[\pL\d-]{1,16}$/uD',$label) || isset($labels[mb_strtolower($label)]) ||
                    array_sum(array_slice($cells,0,-1))!==(int)end($cells)) return null;
                $labels[mb_strtolower($label)]=true;
                if (strcasecmp($label,$m[3])===0) {
                    if (count($labels)<3 || array_map('intval',$cells)!==$totals || min($totals)<1) return null;
                    $end=true;
                } else foreach ($cells as $j=>$v) $totals[$j]+=(int)$v;
            } elseif ($end && array_map('floatval',$cells)!==array_map('floatval',$totals)) return null;
            if (!$observed && $r===count($grid)) {
                foreach ($cells as $j=>$v) $grid[$r-1][$j+1].=' '.$v;
            } elseif ($observed || ($end && $r===count($grid)+1)) $grid[]=[$label,...$cells];
            else return null;
        }
        if (!$end || count($grid)>18 || count($grid)+1!==count($ys)) return null;
        return $lines[0]."\n".implode("\n",array_map(static fn($row)=>implode(' | ',$row),$grid));
    }

    public static function inventory(string $text,array $words,int $width,int $height,array $groups): ?array {
        if (!$words || $width<=0 || $height<=0 || !($read=self::lines($text,$words))) return null;
        [$lines,$rows]=$read;
        $starts=[];
        foreach ($lines as $i=>$line)
            if (preg_match('/^(\d+)[.)] \pL/u',$line,$m)) {
                if ($m[1]!==strval(count($starts)+1)) return null;
                $starts[]=$i;
            }
        if (!$starts || count($starts)>8 || $starts[0]>2 || count($starts)!==count($groups)) return null;
        usort($groups,static fn($a,$b)=>min(array_column($a[0],0))<=>min(array_column($b[0],0)));
        $heading=implode("\n",array_slice($lines,0,$starts[0]));
        $end=count($lines);
        if (preg_match('/^\d{1,3}$/D',end($lines)) && $rows[$end-1][0][1]>$height*.85) --$end;
        $tasks=[];
        foreach ($starts as $index=>$first) {
            $stop=$starts[$index+1]??$end;
            $body=array_slice($lines,$first,$stop-$first,true);
            $headers=preg_grep('/^[\pL ]+ 1 2 (?:\d+ )*(?:All|Total)$/iuD',$body);
            if (count($headers)!==1 || ($top=array_key_first($headers)-1)<=$first) return null;
            $bottom=$top+2;
            while ($bottom<$stop && preg_match('/^(?:\d+|\pL+|\*{2}|\d+\.\d+) (?:\d|\*)/uD',$lines[$bottom])) ++$bottom;
            [$horizontal,$vertical]=$groups[$index];
            $xs=stemStudioTablePositions($vertical);
            $ys=stemStudioTablePositions($horizontal);
            if (count($xs)<5 || count($ys)<5 || stemStudioTableFrame($horizontal,$ys,$xs)!==[] ||
                stemStudioTableFrame($vertical,$xs,$ys)!==[] ||
                !($table=self::table(array_slice($lines,$top,$bottom-$top),array_slice($rows,$top,$bottom-$top),$xs,$ys))) return null;
            $start=preg_replace('/^\d+[.)] /u','',$lines[$first]);
            $prompt=trim($start."\n".implode("\n",array_slice($lines,$first+1,$top-$first-1)))."\n".$table;
            if ($bottom<$stop && preg_match('/^chi[- ]square = \d+(?:\.\d+)? with d\. *f\. = \d+$/iD',$lines[$bottom]))
                $prompt.="\n".$lines[$bottom++];
            $parts=[];
            for ($i=$bottom;$i<$stop;$i++) {
                if (preg_match('/^\(([a-z])\) \S/u',$lines[$i],$m)) {
                    if (ord($m[1])!==97+count($parts)) return null;
                    $parts[]=$lines[$i];
                } elseif (!$parts || !preg_match('/^[\pL“‘]/u',$lines[$i])) return null;
                else $parts[count($parts)-1].="\n".$lines[$i];
            }
            if (!$parts || count($parts)>8 || !preg_match('/\bchi[- ]squared?\b/iu',$prompt."\n".implode("\n",$parts))) return null;
            $box=[(int)floor($xs[0]*1000/$width)-2,
                (int)floor(min(array_column($rows[$top],1))*1000/$height)-1,
                (int)ceil(end($xs)*1000/$width)+2,
                (int)ceil(end($ys)*1000/$height)+1];
            if (!stemStudioSourceRect($box)) return null;
            $captions[$index]=$lines[$top];
            $tasks[]=['index'=>$index,'label'=>(string)($index+1),'prompt'=>$prompt,'directions'=>$heading,
                'parts'=>count($parts)>1?$parts:[],'responses'=>array_fill(0,count($parts),['kind'=>'written','box'=>[]]),
                'owner'=>0,'kind'=>'table','settings'=>'','box'=>$box,'credit'=>['total'=>'','parts'=>[]]];
            if (count($parts)===1) $tasks[$index]['prompt'].="\n".$parts[0];
        }
        return ['count'=>count($tasks),'columns'=>1,'printout'=>$tasks,'captions'=>$captions];
    }
}
