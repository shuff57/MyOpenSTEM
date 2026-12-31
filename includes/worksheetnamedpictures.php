<?php
require_once __DIR__.'/worksheetreading.php';
require_once __DIR__.'/worksheettableproof.php';

// Some PDFs put a question between a shared diagram and a row of named
// drawings. A rectangular crop then repeats a clipped question. Recover two
// source rectangles for the normal picture-options audit. No reconstructed
// pixels, guessed labels, or answer information enter either rectangle.
final class StemStudioNamedPictures {
    public static function regions(array $row,array $q,GdImage $scan,string $pdf,int $page,array $rows): ?array {
        $label=$row['label']??null;
        $heading=stemStudioSharedReadingHeading($row['directions']);
        if (!$heading || !$heading['graphic'] || !is_string($label) || !stemStudioReadingIncludes($heading,$label) ||
            isset($q['responseLayout']['cropId']) || !imageistruecolor($scan) ||
            $q['prompt']!==stemStudioLocalReading(trim($row['directions']."\n".$row['prompt']),$label,true)) return null;
        $lines=preg_split('/\R/u',trim($row['prompt']));
        $task=array_shift($lines);
        if (!preg_match('/^[^?]+\?$/uD',$task) || preg_match('/\b(?:label|figure|diagram|option|choice)s? \d/iu',$task) ||
            count($lines)<3 || count($lines)>6) return null;
        $names=[];
        foreach ($lines as $i=>$line) {
            if (!preg_match('/^\('.($i+1).'\)\h+(\pL[\pL-]{1,48})$/uD',$line,$m)) return null;
            $names[]=$m[1];
        }
        if (count(array_unique(array_map('mb_strtolower',$names)))!==count($names)) return null;

        // Require a separate sighting of just the upper artwork, at the
        // same position on the same page, under the same printed directions.
        $main=null;
        $outer=$row['box'];
        foreach ($rows as $other) {
            if (($other['directions']??null)!==$row['directions'] || ($other['kind']??null)!=='schematic' ||
                !is_string($other['label']??null) || $other['label']===$label ||
                !stemStudioReadingIncludes($heading,$other['label'])) continue;
            $box=$other['box']??null;
            if (!stemStudioSourceRect($box) || $box[1]!==$outer[1] || $box[0]<$outer[0] || $box[2]>$outer[2] ||
                $box[3]>=$outer[3] || ($main && $box!==$main)) return null;
            $main=$box;
        }
        if (!$main || !is_executable('/usr/bin/pdftotext') || !($crop=stemStudioTaskCrop($scan,$outer)) ||
            $q['diagram']['id']!=='studio-'.hash('sha256',stemStudioEncodePng($crop))) return null;
        try {
            $words=stemStudioTablePageWords($pdf,$page,imagesx($scan),imagesy($scan));
        } catch (RuntimeException|InvalidArgumentException $e) {
            return null;
        }
        if (!$words) return null;
        $strip=self::strip($scan,$outer,$main,$words,$label.' '.$task,$names);
        return $strip?[$main,$strip]:null;
    }

    private static function ink(GdImage $scan,int $left,int $top,int $right,int $bottom): bool {
        for ($y=$top;$y<$bottom;++$y) for ($x=$left;$x<$right;++$x)
            if (imagecolorat($scan,$x,$y)!==0xffffff) return true;
        return false;
    }

    // Words use page pixels. Require three isolated lines below the shared
    // figure: the complete task, the names, and their printed numbers. The
    // PDF can store "( 1 )" as three separate words, in column order.
    public static function strip(GdImage $scan,array $outer,array $main,array $words,string $task,array $names): ?array {
        $all=stemStudioTaskCropBounds($scan,$outer);
        $top=stemStudioTaskCropBounds($scan,$main);
        if (!$all || !$top || $all['width']>1800 || $all['height']>1800) return null;
        $start=$top['y']+$top['height'];
        $end=$all['y']+$all['height'];
        $lines=[];
        foreach ($words as $w) {
            if ($w[3]<=$start || $w[1]>=$end) continue;
            if ($w[1]<$start || $w[3]>$end || $w[3]-$w[1]<6 || $w[3]-$w[1]>64 ||
                $w[0]<0 || $w[2]>imagesx($scan) || $w[2]<=$w[0]) return null;
            $y=(int)round($w[1]);
            foreach (array_keys($lines) as $key) if (abs($key-$y)<=2) { $y=$key; break; }
            $lines[$y][]=$w;
            if (count($lines)>3) return null;
        }
        if (count($lines)!==3) return null;
        ksort($lines);
        foreach ($lines as &$line) usort($line,static fn($a,$b)=>$a[0]<=>$b[0]);
        unset($line);
        [$question,$labels,$numbers]=array_values($lines);
        if (implode(' ',array_column($question,4))!==$task || array_column($labels,4)!==$names) return null;
        $printed=array_fill(0,count($names),'');
        foreach ($numbers as [$x,,$right,,$word]) {
            foreach ($labels as $i=>$name) if ($x>=$name[0] && $right<=$name[2]) {
                $printed[$i].=$word;
                continue 2;
            }
            return null;
        }
        foreach ($printed as $i=>$value) if ($value!=='('.($i+1).')') return null;
        $above=max(array_column($question,3));
        $below=min(array_column($numbers,1));
        if (min(array_column($labels,1))-$above<45 || max(array_column($labels,3))>=$below) return null;
        foreach ([...$question,...$labels,...$numbers] as [$x,$y,$r,$b])
            if (!self::ink($scan,(int)$x,(int)$y,(int)ceil($r),(int)ceil($b))) return null;
        foreach ($labels as [$x,$y,$r])
            if (!self::ink($scan,(int)$x,(int)ceil($above)+8,(int)ceil($r),(int)$y-12)) return null;

        // Mask only on a scratch copy to account for discarded ink. Any
        // extra mark beside the shared diagram, prompt or numbers vetoes
        // the split. Always take the final crops from the untouched scan.
        if (!($scratch=imagecrop($scan,$all))) return null;
        $x0=$all['x'];
        $y0=$all['y'];
        imagefilledrectangle($scratch,$top['x']-$x0,0,$top['x']+$top['width']-$x0-1,$start-$y0-1,0xffffff);
        foreach ([...$question,...$numbers] as [$x,$y,$r,$b])
            imagefilledrectangle($scratch,(int)floor($x)-$x0-1,(int)floor($y)-$y0-1,
                (int)ceil($r)-$x0+1,(int)ceil($b)-$y0+1,0xffffff);
        $left=$all['width'];
        $first=$all['height'];
        $right=$last=-1;
        for ($y=0;$y<$all['height'];++$y) for ($x=0;$x<$all['width'];++$x) {
            if (imagecolorat($scratch,$x,$y)===0xffffff) continue;
            if ($y+$y0<=$above+6 || $y+$y0>=$below-2 || $x<2 || $x>=$all['width']-2) return null;
            $left=min($left,$x);
            $right=max($right,$x);
            $first=min($first,$y);
            $last=$y;
        }
        if ($first+$y0>min(array_column($labels,1))-32 || $last+$y0<max(array_column($labels,1)) ||
            $labels[0][0]<$x0 || end($labels)[2]>$x0+$all['width']) return null;
        $w=imagesx($scan);
        $h=imagesy($scan);
        return [max($outer[0],(int)floor(1000*($x0+$left-12)/$w)),
            (int)floor(1000*max($above+4,$y0+$first-12)/$h),
            min($outer[2],(int)ceil(1000*($x0+$right+13)/$w)),
            (int)ceil(1000*min($below-2,$y0+$last+10)/$h)];
    }
}
