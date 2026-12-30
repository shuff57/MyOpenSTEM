<?php
// Cell-for-cell proof that a card holds a whole printed table.
//
// The local grid reader only accepts a page that is one exercise, so on a
// mixed page it declines and every table card is held for review. This reader
// answers the narrower question the teacher was asked: does each heading,
// given value and blank on the card agree with a completely ruled table in
// the PDF? It can only withdraw that one warning. It never supplies a value
// or a key, and anything it cannot account for leaves the card held.

function stemStudioTableInk(int $rgb): bool {
    return 299*($rgb>>16)+587*(($rgb>>8)&255)+114*($rgb&255)<190000;
}

// Words of one PDF page as [left, top, right, bottom, text] in image pixels.
function stemStudioTablePageWords(string $pdf,int $page,int $width,int $height): ?array {
    $xml=stemStudioPdfProcess(['/usr/bin/pdftotext','-bbox','-f',(string)$page,'-l',(string)$page,$pdf,'-'],1800000);
    if (!preg_match('/<page width="([0-9.]+)" height="([0-9.]+)">/',$xml,$size) || (float)$size[1]<=0 || (float)$size[2]<=0) return null;
    $scale=$width/(float)$size[1];
    // A rotated or cropped page would put words in the wrong cells.
    if (abs($height/(float)$size[2]-$scale)>.01*$scale) return null;
    preg_match_all('~<word xMin="(-?[0-9.]+)" yMin="(-?[0-9.]+)" xMax="(-?[0-9.]+)" yMax="(-?[0-9.]+)">([^<]*)</word>~',
        $xml,$found,PREG_SET_ORDER);
    if (!$found || count($found)>2000) return null;
    $words=[];
    foreach ($found as $w) $words[]=[$w[1]*$scale,$w[2]*$scale,$w[3]*$scale,$w[4]*$scale,
        html_entity_decode($w[5],ENT_QUOTES|ENT_XML1,'UTF-8')];
    return $words;
}

// Long thin dark strokes, as [position, first, last] along one direction.
function stemStudioTableStrokes(GdImage $image,bool $vertical): array {
    $length=$vertical?imagesy($image):imagesx($image);
    $across=$vertical?imagesx($image):imagesy($image);
    $strokes=$open=[];
    for ($at=0;$at<=$across;$at++) {
        $runs=[];
        if ($at<$across) {
            $start=null;
            for ($i=0;$i<=$length;$i++) {
                $dark=$i<$length && stemStudioTableInk($vertical?imagecolorat($image,$at,$i):imagecolorat($image,$i,$at));
                if ($dark) $start??=$i;
                elseif ($start!==null) {
                    if ($i-$start>=28) $runs[]=[$start,$i-1];
                    $start=null;
                }
            }
        }
        $next=[];
        foreach ($runs as [$a,$b]) {
            foreach ($open as $key=>[$from,$to,$first,$last]) {
                if ($to!==$at-1 || abs($a-$first)>3 || abs($b-$last)>3) continue;
                unset($open[$key]);
                $next[]=[$from,$at,min($a,$first),max($b,$last)];
                continue 2;
            }
            $next[]=[$at,$at,$a,$b];
        }
        // A thick block is a filled shape, not a ruling.
        foreach ($open as [$from,$to,$first,$last]) if ($to-$from<8) $strokes[]=[($from+$to)/2,$first,$last];
        $open=$next;
        if (count($strokes)+count($open)>600) return [];
    }
    return $strokes;
}

// Strokes that touch one another form one candidate table.
function stemStudioTableGroups(array $horizontal,array $vertical,int $rules=3): array {
    $parent=range(0,count($horizontal)+count($vertical));
    $root=static function (int $i) use (&$parent): int {
        while ($parent[$i]!==$i) $i=$parent[$i]=$parent[$parent[$i]];
        return $i;
    };
    foreach ($horizontal as $h=>[$y,$a,$b]) foreach ($vertical as $v=>[$x,$top,$bottom]) {
        if ($x>=$a-5 && $x<=$b+5 && $y>=$top-5 && $y<=$bottom+5) $parent[$root($h)]=$root(count($horizontal)+$v);
    }
    $groups=[];
    foreach ($horizontal as $h=>$line) $groups[$root($h)][0][]=$line;
    foreach ($vertical as $v=>$line) $groups[$root(count($horizontal)+$v)][1][]=$line;
    return array_values(array_filter($groups,static fn($g)=>count($g[0]??[])>=$rules && count($g[1]??[])>=$rules));
}

function stemStudioTablePositions(array $lines): array {
    $at=array_column($lines,0);
    sort($at);
    $result=[];
    foreach ($at as $value) if (!$result || $value-end($result)>6) $result[]=$value;
    return $result;
}

// Every border must run the whole way, with nothing sticking out of the
// table. Only the top-left corner may be left unruled, as is often printed.
function stemStudioTableFrame(array $lines,array $along,array $across): ?array {
    $spans=[];
    foreach ($lines as [$at,$a,$b]) {
        $i=null;
        foreach ($along as $k=>$value) if (abs($at-$value)<=6) $i=$k;
        $spans[$i][]=[$a,$b];
    }
    $open=[];
    foreach ($along as $i=>$unused) {
        $parts=$spans[$i]??[];
        sort($parts);
        if (!$parts) return null;
        [$start,$end]=array_shift($parts);
        foreach ($parts as [$a,$b]) {
            if ($a>$end+6) return null;
            $end=max($end,$b);
        }
        if (abs($end-end($across))>6) return null;
        if (abs($start-$across[0])<=6) continue;
        if ($i || abs($start-$across[1])>6) return null;
        $open[]=$i;
    }
    return $open;
}

// One closed lattice as rows of printed strings, '' for a blank cell.
// PDF text extraction can split (cm²) into "(cm", "2", ")".
// Rejoin only an inked, smaller digit raised between adjacent pieces of
// the same physical unit. Baseline digits and subscripts are distinct.
function stemStudioTableUnitPower(array $inside): ?string {
    if (count($inside)<3) return null;
    [$open,$digit,$close]=array_slice($inside,-3);
    if (!preg_match('~^\((?:[km]g/|g/)?(?:µ|μ|c|k|m)?m$~uD',$open[4]) ||
        !in_array($digit[4],['2','3'],true) || $close[4]!==')') return null;
    $height=$open[3]-$open[1];
    $size=$digit[3]-$digit[1];
    if ($height<8 || $size<$height*.4 || $size>$height*.8 ||
        abs($open[3]-$close[3])>2 || abs($open[1]-$close[1])>2 ||
        abs($digit[0]-$open[2])>2 || abs($close[0]-$digit[2])>2 ||
        $open[3]-$digit[3]<$height*.2 || $open[3]-$digit[3]>$height*.65) return null;
    $prefix=array_column(array_slice($inside,0,-3),4);
    $prefix[]=$open[4].($digit[4]==='2'?'²':'³').')';
    return implode(' ',$prefix);
}

function stemStudioTableCells(GdImage $image,array $words,array $xs,array $ys,bool $ions=false,bool $emptyMarks=false): ?array {
    $cells=[];
    foreach ($words as $word) {
        [$x,$y,$u,$v]=$word;
        $cx=($x+$u)/2;
        $cy=($y+$v)/2;
        if ($cx<=$xs[0] || $cx>=end($xs) || $cy<=$ys[0] || $cy>=end($ys)) continue;
        for ($r=0;$cy>$ys[$r+1];$r++);
        for ($c=0;$cx>$xs[$c+1];$c++);
        // Font boxes overlap a close ruling slightly. A word across two cells does not.
        if ($x<$xs[$c]-4 || $u>$xs[$c+1]+4 || $y<$ys[$r]-7 || $v>$ys[$r+1]+7) return null;
        $cells[$r][$c][]=$word;
    }
    $rows=[];
    for ($r=0;$r<count($ys)-1;$r++) for ($c=0;$c<count($xs)-1;$c++) {
        $inside=$cells[$r][$c]??[];
        // Some PDF writers leave a zero-width space in an empty cell.
        // Discard only that single marker. The same white-cell test below
        // must still reject any ink or shading, including inside its box.
        $margin=6;
        if ($emptyMarks && count($inside)===1 && $inside[0][4]==="\u{200B}") {
            [$x,$y,$u,$v]=$inside[0];
            if ($x<$xs[$c]+4 || $u>$xs[$c+1]-4 || $y<$ys[$r]+4 || $v>$ys[$r+1]-4) return null;
            $inside=[];
            $margin=4;
        }
        usort($inside,static function ($a,$b) {
            $line=($a[1]+$a[3])/2-($b[1]+$b[3])/2;
            return abs($line)>($a[3]-$a[1])*.4 ? $line<=>0 : $a[0]<=>$b[0];
        });
        $text=trim(implode(' ',array_column($inside,4)));
        $blank=$text==='' || preg_match('/^_+$/D',$text);
        $marked=array_fill(0,count($inside),0);
        for ($y=(int)$ys[$r]+$margin;$y<=(int)$ys[$r+1]-$margin;$y++) for ($x=(int)$xs[$c]+$margin;$x<=(int)$xs[$c+1]-$margin;$x++) {
            $rgb=imagecolorat($image,$x,$y);
            $ink=stemStudioTableInk($rgb);
            // Shading can mean "leave this one out", so a blank must be white.
            if (!$inside && ($ink || min($rgb>>16,($rgb>>8)&255,$rgb&255)<235)) return null;
            if (!$ink) continue;
            foreach ($inside as $i=>[$a,$b,$d,$e]) {
                if ($x<$a-4 || $x>$d+4 || $y<$b-6 || $y>$e+4) continue;
                $marked[$i]++;
                continue 2;
            }
            // A drawing, a handwritten value or anything the PDF text does not name.
            return null;
        }
        // Text that leaves no ink is hidden, painted over or white.
        foreach ($inside as $i=>$word) {
            if ($marked[$i]<3 && (($ions && $r && !$c) || preg_match('/[\p{L}\p{N}]/u',$word[4]))) return null;
        }
        if ($ions && $r && !$c && !$blank) {
            $text=stemStudioGridRaisedIon($inside);
            if ($text===null) return null;
        }
        if (!$blank && (!$r || !$c)) $text=stemStudioTableUnitPower($inside)??$text;
        $rows[$r][$c]=$blank?'':$text;
    }
    return $rows;
}

// A font which is not in the file but carries its own character map can show
// one digit and report another, and nothing here could tell.
function stemStudioTableFonts(string $pdf,int $page): bool {
    if (!is_executable('/usr/bin/pdffonts')) return false;
    $lines=preg_split('/\R/',trim(stemStudioPdfProcess(['/usr/bin/pdffonts','-f',(string)$page,'-l',(string)$page,$pdf],32768)));
    if (count($lines)<3 || !preg_match('/^[- ]+$/D',$lines[1])) return false;
    foreach (array_slice($lines,2) as $font) {
        // The last columns are encoding, embedded, subset, mapped and object ID.
        if (!preg_match('/\h(\S+)\h+(yes|no)\h+(?:yes|no)\h+(yes|no)\h+\d+\h+\d+\h*$/D',$font,$m)) return false;
        if ($m[2]==='no' && ($m[3]==='yes' || !in_array($m[1],['Standard','WinAnsi','MacRoman'],true))) return false;
    }
    return true;
}

function stemStudioTableSameSizes(array $a,array $b): bool {
    if (count($a)!==count($b)) return false;
    foreach ($a as $i=>$at) if (abs($b[$i]-$b[0]-($at-$a[0]))>6) return false;
    return true;
}

// A table printed as two grids looks whole in either half. A grid with the same
// columns or the same rows directly above, below or beside this one, with no
// wording between them, may be the rest of it. Two side by side are separate
// tables only when each has its own line of wording above it.
function stemStudioTableSplit(array $xs,array $ys,array $grids,array $words,int $height): bool {
    // Height of the nearest line of wording just above a grid.
    $line=static function (array $xs,float $top) use ($words,$height): ?float {
        $at=null;
        foreach ($words as [$x,$y,$u,$v]) {
            $cx=($x+$u)/2;
            $cy=($y+$v)/2;
            if ($cx>$xs[0] && $cx<end($xs) && $cy<$top && $cy>$top-.045*$height) $at=max($at??$cy,$cy);
        }
        return $at;
    };
    foreach ($grids as [$horizontal,$vertical]) {
        $otherXs=stemStudioTablePositions($vertical);
        $otherYs=stemStudioTablePositions($horizontal);
        if (!stemStudioTableSameSizes($xs,$otherXs) && !stemStudioTableSameSizes($ys,$otherYs)) continue;
        $shift=$otherXs[0]-$xs[0];
        if (abs($shift)<=6 && (end($ys)<$otherYs[0] || end($otherYs)<$ys[0])) {
            [$from,$to]=end($ys)<$otherYs[0]?[end($ys),$otherYs[0]]:[end($otherYs),$ys[0]];
            foreach ($words as [$x,$y,$u,$v]) {
                if (($y+$v)/2>$from && ($y+$v)/2<$to && $u>$xs[0] && $x<end($xs)) continue 2;
            }
            return true;
        }
        if (abs($otherYs[0]-$ys[0])>6 || (end($xs)>=$otherXs[0] && end($otherXs)>=$xs[0])) continue;
        [$from,$to]=end($xs)<$otherXs[0]?[end($xs),$otherXs[0]]:[end($otherXs),$xs[0]];
        // A number or label printed between them.
        foreach ($words as [$x,$y,$u,$v]) {
            if (($x+$u)/2>$from && ($x+$u)/2<$to && ($y+$v)/2>$ys[0] && ($y+$v)/2<max(end($ys),end($otherYs))) continue 2;
        }
        $own=[$line($xs,$ys[0]),$line($otherXs,$otherYs[0])];
        if (in_array(null,$own,true)) return true;
        // One sentence running across both introduces them together.
        foreach ($words as [$x,$y,$u,$v]) foreach ($own as $at) {
            if (abs(($y+$v)/2-$at)<8 && $u>$from && $x<$to) return true;
        }
    }
    return false;
}

// Every fully ruled table of one page. A page with no text layer has none.
// Pass an empty layout only for a complete single-page document. A page
// selection keeps the original, conservative treatment of invisible text.
function stemStudioPrintedTables(string $pdf,string $png,int $page,?array &$layout=null): array {
    $layout=$layout!==null && $page===1 ? [] : null;
    try {
        $image=@imagecreatefrompng($png);
        if (!$image || !imageistruecolor($image) || max(imagesx($image),imagesy($image))>2000) return [];
        $w=imagesx($image);
        $h=imagesy($image);
        $words=stemStudioTablePageWords($pdf,$page,$w,$h);
        if (!$words || !stemStudioTableFonts($pdf,$page)) return [];
    } catch (RuntimeException | InvalidArgumentException | ValueError $e) {
        return [];
    }
    // A printed "continued" means this page does not show everything.
    foreach ($words as $word) if (preg_match('/^\W*(?:continued|cont[\x27’]d)\b/iu',$word[4])) return [];
    // Running heads and footers are not the worksheet's own wording.
    $between=static fn($from,$to)=>(bool)array_filter($words,static fn($x)=>$x[1]>=$from-2 && $x[3]<=$to);
    $tables=[];
    // Down to one row or column, so that the rest of a split table is seen.
    $grids=stemStudioTableGroups(stemStudioTableStrokes($image,false),stemStudioTableStrokes($image,true),2);
    // For the fresh, single-page inventory only. Keep page evidence local
    // to the converter, never in the draft, browser or recovery checkpoint.
    if ($layout!==null && $grids) $layout=['words'=>$words,'grids'=>$grids,'hash'=>hash_file('sha256',$png)];
    foreach ($grids as [$horizontal,$vertical]) {
        $xs=stemStudioTablePositions($vertical);
        $ys=stemStudioTablePositions($horizontal);
        if (count($xs)<3 || count($ys)<3 || count($xs)>13 || count($ys)>43) continue;
        // A table reaching the edge of the page may continue beyond it.
        if ($xs[0]<.02*$w || end($xs)>.98*$w || $ys[0]<.03*$h || end($ys)>.96*$h) continue;
        // So may one that is the last thing near the foot, or one that starts
        // near the head with no wording of its own above it. A one-page file
        // is no exception: it can be one sheet of a longer scan.
        if (end($ys)>.75*$h && !$between(end($ys),.92*$h)) continue;
        if ($ys[0]<.25*$h && !$between(.08*$h,$ys[0])) continue;
        if (stemStudioTableSplit($xs,$ys,$grids,$words,$h)) continue;
        $left=stemStudioTableFrame($vertical,$xs,$ys);
        $top=stemStudioTableFrame($horizontal,$ys,$xs);
        if ($left===null || $top===null || $left!==$top) continue;
        $rows=stemStudioTableCells($image,$words,$xs,$ys,emptyMarks:$layout!==null);
        if ($rows && (!$left || $rows[0][0]==='')) $tables[]=$rows;
    }
    return $tables;
}

function stemStudioTableText(string $text): string {
    // The micro sign and Greek mu denote the same SI prefix. Restrict
    // the comparison to parenthesized metric units, never variable names.
    $text=preg_replace('/\(µ(?=m[²³]?\))/u','(μ',$text);
    $text=str_replace(["\u{2212}","\u{2013}","\u{2014}","\u{2010}","\u{2011}","\u{2019}","\u{201C}","\u{201D}"],
        ['-','-','-','-','-',"'",'"','"'],$text);
    return trim(preg_replace('/[\s\x{00A0}]+/u',' ',$text));
}

// The card's own tables: its response table, or pipe rows in its wording.
function stemStudioCardTables(array $q): array {
    $tables=[];
    if (($q['type']??'')==='table') {
        $rows=[];
        foreach ($q['table']['rows']??[] as $row) {
            $rows[]=array_map(static fn($cell)=>is_array($cell)?null:(string)$cell,$row);
        }
        $tables[]=$rows;
    }
    $block=[];
    foreach ([...preg_split('/\R/u',(string)($q['prompt']??'')),''] as $line) {
        if (str_contains($line,'|')) {
            $block[]=array_map(static fn($cell)=>preg_match('/^\s*(?:_{2,}|\(blank\)|\[blank\])?\s*$/iD',$cell)?null:$cell,
                explode('|',$line));
        } elseif ($block) {
            $tables[]=$block;
            $block=[];
        }
    }
    return $tables;
}

// A blank on the card must be empty in print, and every other cell must read
// the same. Only the corner may be an empty heading.
function stemStudioSameTable(array $card,array $printed): bool {
    if (count($card)!==count($printed)) return false;
    foreach ($card as $r=>$row) {
        if (count($row)!==count($printed[$r])) return false;
        foreach ($row as $c=>$cell) {
            $print=stemStudioTableText($printed[$r][$c]);
            if ($cell===null || (!$r && !$c && trim($cell)==='')) {
                if ($print!=='') return false;
            } elseif ($print==='' || stemStudioTableText($cell)!==$print) return false;
        }
    }
    return true;
}

// The same words and numbers can mean something different in another
// row or column. Regenerate the drawing and compare positions too.
function stemStudioTableDrawingAgrees(array $q,array $matched): bool {
    $diagram=$q['diagram']??[];
    if (($diagram['source']??null)===null) return true;
    if ($diagram['source']!=='geometry-diagram') return false;
    require_once __DIR__.'/worksheetdrawing.php';
    $drawing=stemStudioTableDrawing($q['prompt']??'',$rows);
    if (!$drawing || $drawing['params']!==($diagram['params']??null)) return false;
    foreach ($rows as $r=>$row) foreach ($row as $c=>$cell) if ($cell==='') $rows[$r][$c]=null;
    foreach ($matched as $table) if (stemStudioSameTable($rows,$table)) return true;
    return false;
}

function stemStudioCardTablesProven(array $q,array $printed): bool {
    $tables=stemStudioCardTables($q);
    if (!$tables || !$printed) return false;
    $matched=[];
    foreach ($tables as $card) {
        foreach ($printed as $table) {
            if (!stemStudioSameTable($card,$table)) continue;
            $matched[]=$table;
            continue 2;
        }
        return false;
    }
    return stemStudioTableDrawingAgrees($q,$matched);
}
