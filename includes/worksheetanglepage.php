<?php
require_once __DIR__.'/stemstudiovector.php';
require_once __DIR__.'/worksheettrianglepage.php';

// The page inventory treats printed option letters as part of a data
// cell, which triggers a second full read. Route a packet of selectors
// with aligned tabular alternatives directly to the document reader.
// Require every item on every page to have its own full A-D list.
function stemStudioTabularChoices(string $layout,int $first): array {
    if (!preg_match('/^\h*multiple choice\h*:?\h*$/im',$layout) || strlen($layout)>192000) return [];
    $pages=explode("\f",rtrim($layout,"\r\n \t\f"));
    if (count($pages)<2 || count($pages)>4) return [];
    $found=false;
    $printed=[];
    foreach ($pages as $offset=>$page) {
        $next=0;
        $head=$expected=[];
        foreach (preg_split('/\R/u',$page) as $line) {
            if (!trim($line)) continue;
            if (preg_match('/^\h*(\d{1,3})[.)]\h+(\S.*)$/uD',$line,$item)) {
                if ($next!==0) return [];
                $expected[]=['label'=>$item[1],'text'=>trim($item[2]),'fields'=>1];
                $next=1;
                $shape=[];
            } elseif (preg_match('/^\h*\(([A-Z])\)\h+(.+)$/uD',$line,$m)) {
                if (!$next || $m[1]!==chr(64+$next)) return [];
                $cells=preg_split('/\h{3,}/u',trim($m[2]),-1,PREG_SPLIT_OFFSET_CAPTURE);
                $shape[]=array_column($cells,1);
                $next=($next+1)%5;
                if (!$next && count($shape[0])>=2 && count($shape[0])<=4 &&
                    count(array_unique(array_map('count',$shape)))===1) {
                    // Offsets are relative to the start of each row's
                    // first value. Allow a few spaces for centering.
                    $aligned=true;
                    foreach (array_keys($shape[0]) as $i) {
                        $positions=array_column($shape,$i);
                        if (max($positions)-min($positions)>4) $aligned=false;
                    }
                    $found=$found || $aligned;
                }
            } elseif (!$expected) {
                $s=trim($line);
                if (count($head)>=6 || !preg_match('/^[\pL\pN][\pL\pN ,:.-]{0,95}$/uD',$s) ||
                    preg_match('/\b(?:name|date|teacher|student|period|answer|key|points?)\b/i',$s)) return [];
                $head[]=$s;
            } elseif ($next>=2 && !preg_match('/^\h*\d+\h*$/D',$line)) return [];
        }
        if (!$expected || $next || count($expected)>50) return [];
        $printed[$first+$offset]=['rows'=>count($expected),'lines'=>$head,'expected'=>$expected];
    }
    return $found?$printed:[];
}

// Read the selectable text once. A section can continue at the top
// of a page before the next instruction. An independent page inventory
// cannot see that direction. Preserve the document's actual context
// and still audit each proposed crop and answer.
function stemStudioDocumentFeatures(string $path,int $first,int $last,array &$tabular): array {
    $tabular=[];
    if ($first<1 || $first>=$last || $last-$first>=STEM_STUDIO_PDF_MAX_RANGE) return [];
    try {
        $raw=stemStudioPdfReadText($path,$first,$last,192000);
        $rows=stemStudioPdfTextPages($raw,$first,$last);
    } catch (RuntimeException | InvalidArgumentException $e) {
        return [];
    }
    if (count($rows)!==$last-$first+1) return [];
    $linked=false;
    foreach ($rows as $i=>$row) {
        if ($row['number']!==$first+$i) return [];
        if ($i && preg_match('/\bfind the measure of angle b\b/i',$rows[$i-1]['text']) &&
            preg_match('/^(.*?)\bfind the value of x\b/is',$row['text'],$m) &&
            preg_match_all('/(?<!\S)b(?!\S)/u',$m[1])>=2 && preg_match_all('/\d°/u',$m[1])>=2 &&
            !preg_match('/[a-z]{2}/i',$m[1])) $linked=true;
    }
    if (!$linked) {
        $tabular=stemStudioTabularChoices($raw,$first);
        return stemStudioTriangleSeries($path,$rows);
    }
    $env=[];
    foreach ($rows as $i=>$row) {
        $paths=stemStudioAnglePage($path,$row['number'],$row['text']);
        if ($paths===null) return [];
        $env['VERSHION_WORKSHEET_ANGLE_PATHS_'.($i+1)]=$paths;
    }
    return $env;
}

// Supply transient linework only for an angle drill. No page text,
// answers or coordinates survive in the draft outside the diagram.
function stemStudioAnglePage(string $path,int $page,string $text): ?string {
    if (!is_executable('/usr/bin/pdftocairo') ||
        !preg_match('/\b(?:name the relationship|measure of (?:each )?angle|find the value of x)\b/i',$text) ||
        preg_match_all('/(?<!\S)[ab](?!\S)|\d°/u',$text)<4) return null;
    try {
        $range=['-f',(string)$page,'-l',(string)$page];
        $svg=stemStudioPdfProcess(['/usr/bin/pdftocairo','-svg',...$range,$path,'-'],5000000);
        $boxes=stemStudioPdfProcess(['/usr/bin/pdftotext','-bbox',...$range,$path,'-'],262144);
        return stemStudioAnglePaths(...StemStudioPdfDrawing::linework($svg,$boxes));
    } catch (RuntimeException | InvalidArgumentException $e) {
        return null;
    }
}

// A digital direction field has short, separate strokes. Forward only
// their positions and visible axis labels to the renderer. Unknown text
// is an obstacle, not evidence for a tick. Do not pass page prose.
function stemStudioDirectionPage(string $path,int $page,string $text): ?string {
    if (!is_executable('/usr/bin/pdftocairo') || strlen($text)>32000 ||
        !preg_match('/\b(?:differential equations?|slope fields?|direction fields?)\b/i',$text)) return null;
    try {
        $range=['-f',(string)$page,'-l',(string)$page];
        $svg=stemStudioPdfProcess(['/usr/bin/pdftocairo','-svg',...$range,$path,'-'],5000000);
        $boxes=stemStudioPdfProcess(['/usr/bin/pdftotext','-bbox',...$range,$path,'-'],262144);
        return stemStudioAnglePaths(...StemStudioPdfDrawing::linework($svg,$boxes,true),field:true);
    } catch (RuntimeException | InvalidArgumentException | JsonException $e) {
        return null;
    }
}

function stemStudioAnglePaths(array $canvas,array $paths,array $words,bool $field=false): ?string {
    $ink=[];
    $arrow=null;
    $strokes=0;
    foreach ($paths as $path) {
        if (array_diff(array_keys($path),['d','stroke','fill','lineWidth','cap','join','rule'])) return null;
        $d=$path['d'];
        $ops=implode('',array_column($d,0));
        // An arrow is both a filled polygon and an identical outline.
        // A missing outline, unmatched fill or any other shape falls back.
        if ($arrow===null && $ops==='MLLLLL' && $path['fill']==='#000000' && $path['stroke']===null) {
            $arrow=$d;
            continue;
        }
        if ($field && !$arrow && $path['fill']===null && $ops==='ML') {
            if (in_array($path['stroke'],['#0000aa','#0000ff'],true) &&
                $path['lineWidth']>=1.5 && $path['lineWidth']<=3.5 && $path['cap']==='butt') {
                $ink[]=[$path['stroke'],[array_slice($d[0],1),array_slice($d[1],1)]];
                ++$strokes;
                continue;
            }
            if ($path['stroke']==='#3c3c3c' && $path['lineWidth']<=2) {
                $ink[]=['bar',[array_slice($d[0],1),array_slice($d[1],1)]];
                continue;
            }
        }
        if ($path['fill']!==null || !in_array($path['stroke'],$field?['#000000']:['#000000','#ff0000'],true) ||
            $path['lineWidth']<.8 || $path['lineWidth']>2) return null;
        $red=$path['stroke']==='#ff0000';
        if ($arrow!==null) {
            if ($red || $ops!=='MLLLLLZM' || $d!==[...$arrow,['Z'],$arrow[0]]) return null;
            $kind='arrow';
            $d=$arrow;
            $arrow=null;
        } elseif ($ops==='ML') $kind=$red?'mark':'line';
        elseif (!$red && preg_match('/^MC{1,4}$/D',$ops)) $kind='curve';
        else return null;
        $points=[];
        foreach ($d as $cmd) {
            for ($i=1;$i<count($cmd);$i+=2) $points[]=[$cmd[$i],$cmd[$i+1]];
        }
        $ink[]=[$kind,$points];
    }
    if ($arrow!==null || !$ink || ($field && $strokes<25)) return null;
    $labels=[];
    for ($i=0;$i<count($words);++$i) {
        [$token,$x,$y,$right,$bottom]=$words[$i];
        // A parenthesized linear expression may contain printed spaces.
        // Join exactly three adjacent runs on the same baseline.
        if ($field) {
            if (!preg_match('/^(?:[xyπ−-]|[−-]?[1-9]\d?)$/uD',$token)) $token='!';
        } elseif (str_starts_with($token,'(') && isset($words[$i+2])) {
            [$sign,$a,$b,$c,$d]=$words[$i+1];
            [$last,$e,$f,$g,$h]=$words[$i+2];
            $expr=$token.' '.strtr($sign,['−'=>'-']).' '.$last;
            if (max($b,$f,$y)-min($b,$f,$y)<.5 && max($d,$h,$bottom)-min($d,$h,$bottom)<.5 &&
                $a>=$right && $a-$right<8 && $e>=$c && $e-$c<8 &&
                preg_match('/^\((?:\d{0,2}x [+-] \d{1,3}|\d{1,3} [+-] \d{0,2}x)\)°$/uD',$expr)) {
                $token=$expr;
                $right=$g;
                $i+=2;
            } else $token='!';
        } elseif (!preg_match('/^(?:[ab]|[1-9]\d{0,2}°)$/uD',$token)) $token='!';
        $labels[]=[$token,[$x,$y],[$right,$bottom]];
    }
    $json=json_encode([$canvas,$ink,$labels],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    return strlen($json)<=64000?$json:null;
}
