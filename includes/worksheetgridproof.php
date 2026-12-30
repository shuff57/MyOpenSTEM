<?php
// Additional evidence for mixed pages. This runs only on a
// complete, newly inventoried single-page file, after the answer checks.
// Never supply a key, grant approval or restore a lost source check here.

function stemStudioGridSignedCard(array $q,string $hash): bool {
    return ($q['worksheetImport']??null)===true && ($q['sourcePage']??null)===1 &&
        !isset($q['qid']) && !isset($q['sourceGrid']) && !isset($q['tableCells']) &&
        empty($q['approved']) && empty($q['sourceWarning']) &&
        empty($q['sourcePointsReview']) && empty($q['sourceDetached']) && !isset($q['compileHold']) &&
        stemStudioPageConfirmed($q) && $q['sourceCheck']['pageHash']===$hash &&
        ($q['answerCheck']??null)==='fields' && ($q['verified']??null)===true && ($q['answerVerified']??null)===true &&
        is_string($q['answerSeal']??null) && ($seal=stemStudioAnswerSeal($q))!==null &&
        hash_equals($seal,$q['answerSeal']);
}

// PDF word extraction flattens mass and charge. Both must actually be
// smaller, raised and contiguous with the element. A number on the baseline
// or a subscript is never equivalent to the same digits in superscript.
function stemStudioGridRaisedIon(array $words): ?string {
    if (count($words)!==3) return null;
    usort($words,static fn($a,$b)=>$a[0]<=>$b[0]);
    [$mass,$element,$charge]=$words;
    if (!preg_match('/^[1-9]\d{0,2}$/D',$mass[4]) || !preg_match('/^[A-Z][a-z]?$/D',$element[4]) ||
        !preg_match('/^[1-9]?[+−-]$/uD',$charge[4]) ||
        abs($mass[2]-$element[0])>2 || abs($charge[0]-$element[2])>2 ||
        abs($mass[1]-$charge[1])>1 || abs($mass[3]-$charge[3])>1) return null;
    $height=$element[3]-$element[1];
    if ($height<10) return null;
    foreach ([$mass,$charge] as $mark) {
        $size=($mark[3]-$mark[1])/$height;
        $rise=($element[3]-$mark[3])/$height;
        if ($size<.48 || $size>.8 || $rise<.25 || $rise>.7 || $mark[1]>=$element[1]) return null;
    }
    require_once __DIR__.'/worksheetatomic.php';
    $raise=STEM_STUDIO_SUPERSCRIPTS+['+'=>'⁺','−'=>'⁻','-'=>'⁻'];
    return strtr($mass[4],$raise).$element[4].strtr($charge[4],$raise);
}

// A final ion table can end level with the last line in the other column.
// Require both ends of the worksheet, the printed task number and exact
// instruction, and at least 15% clear paper below. An isolated closed
// table near the foot still needs review even on a one-page upload.
function stemStudioGridLastTask(array $questions,array $words,array $xs,array $ys,string $hash,GdImage $image): bool {
    $w=imagesx($image);
    $h=imagesy($image);
    $count=count($questions);
    if ($count<4 || $count>24 || $xs[0]<.5*$w || end($xs)-$xs[0]<.25*$w ||
        end($ys)<=.75*$h || end($ys)>.84*$h) return false;
    foreach ($questions as $i=>$item) {
        if (($item['sourcePage']??null)!==1 || !stemStudioPageConfirmed($item) ||
            $item['sourceCheck']['pageHash']!==$hash || !empty($item['approved']) || isset($item['qid']) ||
            !preg_match('/·\h*([1-9]\d?)[.)]?$/uD',$item['title']??'',$number) || (int)$number[1]!==$i+1) return false;
    }
    $last=[];
    $leftBottom=0;
    foreach ($words as [$x,$y,$u,$v,$text]) {
        if ($u<$xs[0] && preg_match('/\p{L}/u',$text)) $leftBottom=max($leftBottom,$v);
        if ($u>$xs[0] && $y>end($ys)) return false;
        if (abs($x-$xs[0])<=4 && preg_match('/^'.$count.'[.)]$/D',$text)) $last[]=[$x,$y];
    }
    if (count($last)!==1 || abs(end($ys)-$leftBottom)>.02*$h || $leftBottom>.84*$h) return false;
    [$left,$top]=$last[0];
    if ($ys[0]-$top<10 || $ys[0]-$top>.04*$h) return false;
    $heading=[];
    foreach ($words as [$x,$y,$u,$v,$text]) {
        if ($x>=$left-2 && $y>=$top-2 && $y<$ys[0]) $heading[]=[$x,$text];
    }
    sort($heading);
    $instruction=implode(' ',array_slice(array_column($heading,1),1));
    if (!preg_match('/^(?:complete|fill in) (?:the|this) (?:table|chart)(?: for (?:each|the following) ions?)?\.?$/iD',$instruction) ||
        !str_ends_with(trim(end($questions)['prompt']),$instruction)) return false;
    for ($y=(int)end($ys)+5;$y<$h;$y++) for ($x=$y<$leftBottom+5?(int)$xs[0]:0;$x<$w;$x++) {
        if (stemStudioTableInk(imagecolorat($image,$x,$y))) return false;
    }
    return true;
}

// Independently recompute each requested entry. Both directions must be
// present: a printed isotope with missing counts, and counts with a missing
// isotope. Never assume neutrality or infer a mass by rounding a weight.
function stemStudioGridIonCounts(array $rows): bool {
    require_once __DIR__.'/worksheetatomic.php';
    if (!array_is_list($rows) || count($rows)>41 || !is_array($rows[0]??null) || !array_is_list($rows[0]) ||
        count($rows[0])!==4 || count(array_filter($rows[0],'is_string'))!==4) return false;
    $columns=array_map('stemStudioAtomicColumn',$rows[0]);
    if ($columns[0]!=='symbol' || array_diff(['p','n','e'],$columns)) return false;
    $given=$missing=0;
    foreach (array_slice($rows,1) as $row) {
        if (!is_array($row) || !array_is_list($row) || count($row)!==4) return false;
        $unknown=is_array($row[0]);
        if ($unknown) ++$missing;
        else ++$given;
        $symbol=$unknown?($row[0]['answer']??''):$row[0];
        if (!is_string($symbol) || !preg_match('/^[¹²³⁴⁵⁶⁷⁸⁹][⁰¹²³⁴⁵⁶⁷⁸⁹]{0,2}[A-Z][a-z]?[¹²³⁴⁵⁶⁷⁸⁹]?[⁺⁻]$/uD',$symbol) ||
            !($ion=stemStudioAtomicIdentity($symbol)) || !isset($ion[1],$ion[2])) return false;
        $z=$ion[0]['number'];
        $values=['p'=>$z,'e'=>$z-$ion[2],'n'=>$ion[1]-$z];
        if (min($values)<0) return false;
        foreach ($row as $i=>$cell) {
            if (is_array($cell) && array_keys($cell)!==['answer']) return false;
            if ($i && (is_array($cell)===$unknown || ($unknown?$cell:$cell['answer'])!==(string)$values[$columns[$i]])) return false;
        }
    }
    return $given>=2 && $missing>=1;
}

// A read-only, shared chart can be a raster inside a ruled border. The
// signed source comparison supplies the text, not this pixel test. Reject
// a crop with a lost edge, an extra mark, a missing row or column, or word
// spacing that disagrees with the independently compared transcriptions.
function stemStudioGridChartShape(GdImage $image,array $bounds,array $xs,array $ys,array $rows): bool {
    ['x'=>$x0,'y'=>$y0,'width'=>$width,'height'=>$height]=$bounds;
    $x1=$x0+$width;
    $y1=$y0+$height;
    $margin=[$xs[0]-$x0,$ys[0]-$y0,$x1-end($xs),$y1-end($ys)];
    if (min($margin)<4 || max($margin)>24 || $width>800 || $height>1000) return false;
    $middle=($xs[0]+end($xs))/2;
    $bands=$tops=[];
    $previous=-1;
    $r=-1;
    for ($y=$y0;$y<$y1;$y++) for ($x=$x0;$x<$x1;$x++) {
        if (!stemStudioTableInk(imagecolorat($image,$x,$y))) continue;
        $inset=min($x-$xs[0],end($xs)-$x,$y-$ys[0],end($ys)-$y);
        if ($inset < -3) return false;
        if ($inset<5) continue;
        if (abs($x-$middle)<4) return false;
        if ($y>$previous+1) {
            if (++$r>=count($rows)) return false;
            $tops[$r]=$y;
        }
        $previous=$y;
        $bands[$r][(int)($x>$middle)][$x]=$y;
    }
    if (count($bands)!==count($rows)) return false;
    $starts=$widths=[];
    foreach ($rows as $i=>$row) foreach ($row as $j=>$cell) {
        $ink=$bands[$i][$j]??[];
        if (!$ink || max($ink)-$tops[$i]<5 || count($ink)<2*mb_strlen($cell) ||
            !preg_match('/^\p{L}+(?: \p{L}+)*$/uD',$cell)) return false;
        ksort($ink);
        $start=array_key_first($ink);
        $starts[$j]??=$start;
        if (abs($start-$starts[$j])>10) return false;
        // Underlining can join all the words of a heading.
        if (!$i) continue;
        $spans=[];
        $last=$start;
        foreach ($ink as $x=>$unused) {
            if ($x>$last+4) {
                $spans[]=$last-$start+1;
                $start=$x;
            }
            $last=$x;
        }
        $spans[]=$last-$start+1;
        $words=explode(' ',$cell);
        if (count($spans)!==count($words)) return false;
        foreach ($words as $k=>$word) {
            $widths[$j][$word]??=$spans[$k];
            if (abs($widths[$j][$word]-$spans[$k])>4) return false;
        }
    }
    return true;
}

// A shared reference rewritten by stemStudioSharedChartHeadings.
function stemStudioSharedChartPrompt(array $q): bool {
    return preg_match('/^Use the attached (?:chart|table) to answer this question\.\R/u',$q['prompt']??'')===1;
}

// Only a separate, shared reference on a page whose actual response grid
// was accounted for. Require distinct audited written tasks with the same
// complete drawing, original crop, source image and ordered cell contents.
function stemStudioGridSharedChart(array $questions,array $printed,array $layout,GdImage $image): array {
    $tables=array_filter($questions,static fn($q)=>($q['type']??null)==='table');
    if (count($tables)!==1 || count($printed)!==1 || (reset($tables)['sourcePage']??null)!==1 ||
        !stemStudioCardTablesProven(reset($tables),$printed)) return [];
    $signed=$tasks=[];
    $reference=null;
    foreach ($questions as $i=>$q) {
        if (!stemStudioSharedChartPrompt($q)) continue;
        $plan=$q['responseLayout']??[];
        $figure=$q['diagram']??[];
        $box=$plan['figureBox']??[];
        if (($q['sourcePage']??null)!==1 || !stemStudioPageConfirmed($q) ||
            $q['sourceCheck']['pageHash']!==$layout['hash'] || !stemStudioSourceRect($box) ||
            ($plan['owner']??null)!==0 || ($figure['source']??null)!=='geometry-diagram' ||
            !($drawing=stemStudioTableDrawing($q['prompt'],$rows)) || count($rows[0])!==2 || count($rows)<3 ||
            $drawing['params']!==($figure['params']??null) || count(stemStudioCardTables($q))!==1) return [];
        $identity=[$box,$rows,$figure['id']??null,$figure['originalCrop']['id']??null];
        $reference??=$identity;
        if ($reference!==$identity) return [];
        if (!stemStudioGridSignedCard($q,$layout['hash'])) continue;
        $parts=$q['type']==='multipart'?($q['parts']??[]):[$q];
        if (!is_array($parts) || !$parts || !is_array($plan['fields']??null) || count($parts)!==count($plan['fields'])) return [];
        foreach ($parts as $j=>$part) {
            if (($part['type']??null)!=='essay' || ($plan['fields'][$j]['box']??null)!==[]) return [];
        }
        $task=serialize([$q['prompt'],array_column($parts,'prompt')]);
        if (empty($q['title']) || isset($tasks[$task]) || isset($signed[$q['title']])) return [];
        $tasks[$task]=true;
        $signed[$q['title']]=$i;
    }
    if (count($signed)<2) return [];
    [$box,$rows,$id,$original]=$reference;
    if (!is_string($id) || !preg_match('/^studio-[a-f0-9]{64}$/D',$id) ||
        !($bounds=stemStudioTaskCropBounds($image,$box))) return [];
    foreach ($layout['words'] as [$x,$y,$u,$v]) {
        if ($u>$bounds['x'] && $v>$bounds['y'] && $x<$bounds['x']+$bounds['width'] &&
            $y<$bounds['y']+$bounds['height']) return [];
    }
    foreach ($layout['frames'] as [$xs,$ys]) {
        if (count($xs)!==2 || count($ys)!==2 || !stemStudioGridChartShape($image,$bounds,$xs,$ys,$rows)) continue;
        $crop=stemStudioTaskCrop($image,$box);
        if ($crop && $original==='studio-'.hash('sha256',stemStudioEncodePng($crop))) {
            return array_fill_keys($signed,true);
        }
    }
    return [];
}

// A raster chart can contain a framed two-column key, with a name
// beside each outlined blank. Check the original crop, both printed
// borders, the header, and the number and position of all the blanks.
// This proves coverage only. The page and every answer must still be
// checked visually. No text or grading key is inferred from the pixels.
function stemStudioGridLabelColumn(array $q,array $layout,GdImage $image): bool {
    if (($q['type']??null)!=='multipart' || ($q['worksheetImport']??null)!==true ||
        ($q['sourcePage']??null)!==1 || !empty($q['approved']) || isset($q['qid']) ||
        isset($q['diagram']['source']) || isset($q['answerSeal']) || isset($q['answerCheck']) ||
        ($q['responseLayout']['owner']??null)!==0 || !($id=stemStudioResponseCropId($q)) ||
        ($q['responseLayout']['cropId']??null)!==$id || !isset($layout['details'][$id]) ||
        !($boxes=stemStudioResponseSpaces($q)) || count($boxes)<3 || count($boxes)>12 ||
        array_keys($boxes)!==range(1,count($boxes)) || !preg_match('/\btable\b/iu',$q['prompt']??'') ||
        str_contains($q['prompt'],' | ') || !($box=$q['responseLayout']['figureBox']) ||
        !($crop=stemStudioTaskCrop($image,$box)) ||
        $layout['details'][$id]!==[$layout['hash'],$box,'studio-'.hash('sha256',stemStudioEncodePng($crop))]) return false;
    $w=imagesx($image)/1000;
    $h=imagesy($image)/1000;
    $n=count($boxes);
    $found=false;
    foreach ($layout['grids'] as [$horizontal,$vertical]) {
        if (count($vertical)<2 || count($horizontal)<3) continue;
        [$left,$top,$bottom]=$vertical[0];
        $right=end($vertical)[0];
        if ($right<$box[0]*$w || $left>$box[2]*$w || $bottom<$box[1]*$h || $top>$box[3]*$h) continue;
        if ($found || count($vertical)!==2 || min($left-$box[0]*$w,$box[2]*$w-$right,
            $top-$box[1]*$h,$box[3]*$h-$bottom)<3 || $right-$left<70 ||
            stemStudioTableFrame($vertical,[$left,$right],[$top,$bottom])!==[] ||
            stemStudioTableFrame($horizontal,[$top,$bottom],[$left,$right])!==[]) return false;
        $step=($bottom-$top)/($n+1);
        if ($step<11 || $step>60 || abs($horizontal[1][0]-$top-$step)>2 ||
            abs($horizontal[1][1]-$left)>2 || abs($horizontal[1][2]-$right)>2) return false;
        $start=$end=null;
        foreach ($boxes as $r=>[$a,$b,$c,$d]) {
            if (($q['responseLayout']['fields'][$r-1]['kind']??null)!=='label' ||
                ($q['parts'][$r-1]['type']??null)!=='string') return false;
            $x=(int)round($a*$w);
            $y=(int)round($b*$h);
            $u=(int)round($c*$w);
            $v=(int)round($d*$h);
            $start??=$x;
            $end??=$u;
            if (abs($x-$start)>2 || abs($u-$end)>2 || $x-$left<26 || $u>$right ||
                $right-$u>7 || $u-$x<24 || $v-$y<8 ||
                abs($y-($top+$r*$step+2))>2 || abs($v-($top+($r+1)*$step-2))>2) return false;
            $ink=$border=0;
            for ($j=$y+2;$j<=$v-2;++$j) {
                for ($i=(int)$left+3;$i<$x-4;++$i) $ink+=(int)stemStudioTableInk(imagecolorat($image,$i,$j));
                for ($i=$x-3;$i<=$u-3;++$i) {
                    if (!stemStudioTableInk(imagecolorat($image,$i,$j))) continue;
                    if ($i>$x+2) return false;
                    ++$border;
                }
            }
            if ($ink<5 || $border<$v-$y-4) return false;
        }
        $found=true;
    }
    return $found;
}

function stemStudioMixedGridCards(array $draft,array $printed,array $layout): array {
    $questions=$draft['questions']??[];
    $hash=$layout['hash']??'';
    $scan=$layout['scan']??'';
    if (!$questions || !array_is_list($questions) || !$scan || !$hash || empty($layout['grids']) ||
        empty($layout['words']) || hash('sha256',$scan)!==$hash) return [];
    $last=end($questions);
    $ions=($layout['twoColumnCount']??0)===count($questions) && ($last['type']??null)==='table' &&
        !isset($last['diagram']) && stemStudioGridSignedCard($last,$hash) &&
        stemStudioGridIonCounts($last['table']['rows']??[]) && stemStudioAtomicTableNotice($last)==='' &&
        count($cards=stemStudioCardTables($last))===1;
    $labels=($layout['twoColumnCount']??0)===count($questions) && !empty($layout['details']);
    if (!$ions && !$labels && (!$printed || count(array_filter($questions,'stemStudioSharedChartPrompt'))<2)) return [];
    $size=@getimagesizefromstring($scan);
    if (!$size || $size[2]!==IMAGETYPE_PNG || max($size[0],$size[1])>2000 ||
        !($image=@imagecreatefromstring($scan)) || !imageistruecolor($image)) return [];
    $layout['frames']=[];
    $covered=[];
    if ($labels) foreach ($questions as $i=>$q)
        if (stemStudioGridLabelColumn($q,$layout,$image)) $covered[$i]=true;
    foreach ($layout['grids'] as [$horizontal,$vertical]) {
        $xs=stemStudioTablePositions($vertical);
        $ys=stemStudioTablePositions($horizontal);
        $frame=count($xs)===2 && count($ys)===2;
        if (!$frame && (!$ions || count($xs)!==5 || count($ys)!==count($cards[0])+1)) continue;
        if ($xs[0]<.02*$size[0] || end($xs)>.98*$size[0] || $ys[0]<.03*$size[1] || end($ys)>.96*$size[1] ||
            stemStudioTableFrame($vertical,$xs,$ys)!==[] || stemStudioTableFrame($horizontal,$ys,$xs)!==[] ||
            stemStudioTableSplit($xs,$ys,$layout['grids'],$layout['words'],$size[1])) continue;
        if ($frame) {
            $layout['frames'][]=[$xs,$ys];
            continue;
        }
        if (!stemStudioGridLastTask($questions,$layout['words'],$xs,$ys,$hash,$image)) continue;
        $source=stemStudioTableCells($image,$layout['words'],$xs,$ys,ions:true);
        if ($source && stemStudioSameTable($cards[0],$source)) return $covered+[array_key_last($questions)=>true];
    }
    return $covered+($layout['frames']?stemStudioGridSharedChart($questions,$printed,$layout,$image):[]);
}
