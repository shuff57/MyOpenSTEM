<?php
// A worksheet table that could not be redrawn keeps a crop of the printed page.
// Students then see the table twice: the picture and the table they answer in.
// Leave the picture out only when it is visibly nothing but that table. The
// stored question keeps the picture, so this changes no saved draft or check.

// Every doubt keeps the picture: a student must never lose something that only
// the picture shows.
function stemStudioPictureRepeatsTable(array $item): bool {
    static $seen=[];
    if (($item['type']??'')!=='table' || empty($item['worksheetImport'])) return false;
    $diagram=$item['diagram']??null;
    // A redraw, pins and figure settings all say more than a plain crop. So
    // does a description somebody wrote in place of the importer's own.
    if (!is_array($diagram) || array_diff(array_keys($diagram),['id','alt']) ||
        !is_string($diagram['id']??null) || !preg_match('/^studio-[0-9a-f]{64}$/D',$diagram['id']) ||
        !is_string($diagram['alt']??null) || !str_starts_with($diagram['alt'],_('Worksheet figure'))) return false;
    $rows=$item['table']['rows']??null;
    if (!is_array($rows) || count($rows)<2 || !array_is_list($rows)) return false;
    $text=is_string($item['prompt']??null)?$item['prompt']:'';
    foreach ($rows as $row) {
        if (!is_array($row) || !array_is_list($row) || count($row)!==count($rows[0])) return false;
        foreach ($row as $cell) if (is_string($cell)) $text.="\n".$cell;
    }
    if (preg_match('/\b(?:picture|photo|diagram|graph|figure|drawing|image|sketch|illustration|shown|shaded|'.
        'colou?r(?:ed)?|arrows?)\b/iu',$text)) return false;
    $path=__DIR__.'/../assessment/qimages/'.$diagram['id'].'.png';
    $key=$diagram['id'].hash('sha256',json_encode($rows,JSON_INVALID_UTF8_SUBSTITUTE));
    return $seen[$key]??=is_file($path) && stemStudioPictureIsTable($path,$rows);
}

// Dark pixels as one string per line, or null for colour or shading, which a
// typed table cannot repeat.
function stemStudioPictureInk(string $path): ?array {
    $size=@getimagesize($path);
    if (!$size || $size[0]<60 || $size[1]<40 || $size[0]*$size[1]>6000000) return null;
    $image=@imagecreatefrompng($path);
    if (!$image) return null;
    if (!imageistruecolor($image)) imagepalettetotruecolor($image);
    [$width,$height]=$size;
    $ink=[];
    $coloured=0;
    for ($y=0;$y<$height;$y++) {
        $line=str_repeat('0',$width);
        for ($x=0;$x<$width;$x++) {
            $c=imagecolorat($image,$x,$y);
            $show=1-(($c>>24)&127)/127;
            $r=255-(255-(($c>>16)&255))*$show;
            $g=255-(255-(($c>>8)&255))*$show;
            $b=255-(255-($c&255))*$show;
            if (max($r,$g,$b)-min($r,$g,$b)>48) $coloured++;
            $light=($r*299+$g*587+$b*114)/1000;
            if ($light<215) $line[$x]='1';
            elseif ($light<248) $line[$x]='2';
        }
        $ink[]=$line;
    }
    // Soft glyph edges are a pixel or two wide. A patch of pale tint is shading.
    $shaded=0;
    for ($y=1;$y<$height-1;$y++) for ($x=1;$x<$width-1;$x++) {
        if ($ink[$y][$x]==='2' && $ink[$y][$x-1]==='2' && $ink[$y][$x+1]==='2' &&
            $ink[$y-1][$x]==='2' && $ink[$y+1][$x]==='2') $shaded++;
    }
    $area=$width*$height;
    return $coloured>$area*.001 || $shaded>$area*.002 ? null : str_replace('2','0',$ink);
}

// Positions of the long rules, as [first, last, from, to] for each thick line.
function stemStudioPictureRules(array $lines,int $need): array {
    $rules=[];
    foreach ($lines as $at=>$line) {
        if (!preg_match_all('/1(?:0{0,2}1)*/',$line,$runs,PREG_OFFSET_CAPTURE)) continue;
        $best=null;
        foreach ($runs[0] as [$run,$from]) if (strlen($run)>=$need && (!$best || strlen($run)>$best[1]-$best[0]+1))
            $best=[$from,$from+strlen($run)-1];
        if (!$best) continue;
        $last=count($rules)-1;
        if ($last>=0 && $at-$rules[$last][1]<=2) {
            $rules[$last]=[$rules[$last][0],$at,min($rules[$last][2],$best[0]),max($rules[$last][3],$best[1])];
        } else $rules[]=[$at,$at,$best[0],$best[1]];
    }
    return $rules;
}

// Connected marks inside one cell, as [left, top, right, bottom, pixels].
function stemStudioPictureMarks(array $ink,int $left,int $top,int $right,int $bottom): array {
    $marks=$done=[];
    for ($y=$top;$y<=$bottom;$y++) {
        for ($x=$left;$x<=$right;$x++) {
            if ($ink[$y][$x]!=='1' || isset($done[$y][$x])) continue;
            $mark=[$x,$y,$x,$y,0];
            $done[$y][$x]=true;
            $stack=[[$x,$y]];
            while ($stack) {
                [$cx,$cy]=array_pop($stack);
                $mark=[min($mark[0],$cx),min($mark[1],$cy),max($mark[2],$cx),max($mark[3],$cy),$mark[4]+1];
                for ($dy=-1;$dy<=1;$dy++) for ($dx=-1;$dx<=1;$dx++) {
                    $nx=$cx+$dx;
                    $ny=$cy+$dy;
                    if ($nx<$left || $nx>$right || $ny<$top || $ny>$bottom || $ink[$ny][$nx]!=='1' ||
                        isset($done[$ny][$nx])) continue;
                    $done[$ny][$nx]=true;
                    $stack[]=[$nx,$ny];
                }
            }
            $marks[]=$mark;
            if (count($marks)>600) return $marks;
        }
    }
    return $marks;
}

function stemStudioPictureIsTable(string $path,array $rows): bool {
    $ink=stemStudioPictureInk($path);
    if (!$ink) return false;
    $width=strlen($ink[0]);
    $across=stemStudioPictureRules($ink,(int)($width*.6));
    if (count($across)!==count($rows)+1) return false;
    $left=min(array_column($across,2));
    $right=max(array_column($across,3));
    foreach ($across as $rule) if ($rule[3]-$rule[2]<($right-$left)*.97) return false;
    $top=$across[0][0];
    $bottom=$across[count($across)-1][1];
    // Nothing may sit outside the table: a caption, key or drawing would.
    foreach ($ink as $y=>$line) {
        $outside=$y<$top-2 || $y>$bottom+2 ? $line
            : substr($line,0,max(0,$left-2)).substr($line,min($width,$right+3));
        if (str_contains($outside,'1')) return false;
    }
    $columns=[];
    for ($x=$left;$x<=$right;$x++) {
        $column='';
        for ($y=$top;$y<=$bottom;$y++) $column.=$ink[$y][$x];
        $columns[$x]=$column;
    }
    $down=stemStudioPictureRules($columns,(int)(($bottom-$top)*.95));
    if (count($down)!==count($rows[0])+1) return false;
    $cells=[];
    $heights=[];
    foreach ($rows as $r=>$row) foreach ($row as $c=>$cell) {
        $from=$down[$c][1]+2;
        $to=$down[$c+1][0]-2;
        $high=$across[$r][1]+2;
        $low=$across[$r+1][0]-2;
        if ($to<=$from || $low<=$high) return false;
        $marks=stemStudioPictureMarks($ink,$from,$high,$to,$low);
        if (count($marks)>600) return false;
        $cells[]=[$cell,$marks];
        if (is_string($cell)) foreach ($marks as $mark) {
            if ($mark[3]-$mark[1]>=4) $heights[]=$mark[3]-$mark[1]+1;
        }
    }
    if (!$heights) return false;
    sort($heights);
    $letter=$heights[intdiv(count($heights),2)];
    if ($letter<6) return false;
    $rule=max(3,$letter/5);
    foreach ($cells as [$cell,$marks]) {
        $typed=is_string($cell)?preg_replace('/[\s_]+/u','',str_replace(['**','\(','\)'],'',$cell)):null;
        $blank=is_string($cell) && str_contains($cell,'__');
        $words=[];
        foreach ($marks as [$x1,$y1,$x2,$y2,$pixels]) {
            $w=$x2-$x1+1;
            $h=$y2-$y1+1;
            // An answer cell may hold its printed blank and nothing else.
            if ($h<=$rule && ($typed===null || $blank)) continue;
            if ($typed===null || $typed==='') return false;
            if ($h>$letter*2.4 || $w>$letter*6 || ($h<=$rule && $w>$letter*2)) return false;
            // A solid block is a drawing, not a letter.
            if ($w>$letter*.7 && $h>$letter*.7 && $pixels>$w*$h*.8) return false;
            $words[]=[$x1,$y1,$x2,$y2];
        }
        if (!$words) continue;
        $length=mb_strlen($typed);
        // More marks, or a longer run of them, than the typed words explain.
        if (count($words)>$length*1.4+3) return false;
        usort($words,static fn($a,$b)=>$a[0]<=>$b[0]);
        $lines=[];
        foreach ($words as [$x1,$y1,$x2,$y2]) {
            $middle=($y1+$y2)/2;
            foreach ($lines as &$line) {
                if ($middle<$line[0]-$letter*.4 || $middle>$line[1]+$letter*.4) continue;
                $line=[min($line[0],$y1),max($line[1],$y2),$line[2]+max(0,min($x2-$x1+1,$x2-$line[3])),max($line[3],$x2)];
                continue 2;
            }
            unset($line);
            $lines[]=[$y1,$y2,$x2-$x1+1,$x2];
        }
        unset($line);
        if (array_sum(array_column($lines,2))>$letter*1.3*$length+$letter*2) return false;
    }
    return true;
}
