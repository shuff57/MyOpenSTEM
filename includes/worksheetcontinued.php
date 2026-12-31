<?php
require_once __DIR__.'/stemstudiopdf.php';

// A page of numbered figures can have no instructions of its own. Look
// only inside the selected pages for an uninterrupted, numbered section.
// Selectable text proposes a heading. A separate reader must still see
// the original scans and confirm its scope for every exercise.
function stemStudioDrillContinuations(array $pages): array {
    if (count($pages)<2 || count($pages)>3 || !array_is_list($pages) ||
        !is_int($first=$pages[0]['number']??null)) return [];
    $out=[];
    $next=1;
    foreach ($pages as $offset=>$page) {
        if (($page['number']??null)!==$first+$offset || !is_string($page['text']??null) ||
            strlen($page['text'])>16000) break;
        $text=trim($page['text']);
        if (preg_match_all('/(?<!\S)([1-9]\d?)[.)](?=\s|$)/u',$text,$labels,PREG_OFFSET_CAPTURE)<2) break;
        $numbers=[];
        foreach ($labels[1] as [$label]) {
            if ((int)$label!==$next++) break 2;
            $numbers[]=(int)$label;
        }
        $prefix=trim(substr($text,0,$labels[0][0][1]));
        if (!$offset) {
            if (preg_match('/\b(?:show|justify|explain|write out|include (?:work|steps)|answers? only|'.
                'no calculator|use (?:the )?(?:formula|method)|significant figures?)\b/iu',$prefix)) break;
            // Capture only the instruction. Never forward the rest of
            // the PDF's text layer as directions or model instructions.
            $rule='(?:simplify(?: each expression)?[.](?: write "undefined" for expressions that are undefined[.])?'.
                '|(?:find|calculate) the volume of each (?:figure|solid)[.]'.
                    '(?: round (?:your )?answers to the nearest (?:tenth|hundredth)(?:,? if necessary)?[.])?'.
                '|(?:graph|sketch) the solution to each system of inequalities[.]'.
                '|(?:use (?:the )?examples in your notes to help you )?solve (?:for )?the (?:unknown|missing) '.
                    'values in the following circuits[.] (?:don[’\x27]t forget to |remember to )?'.
                    'include units (?:with|in) your answers[.]'.
                '|(?:state|determine) (?:if|whether) the triangles in each pair are similar[.] '.
                    'if so, state how you know they are similar and complete the similarity statement[.])';
            if (!preg_match('/(?:^|\n)\h*('.str_replace(' ','\s+',$rule).')$/iuD',$prefix,$m)) break;
            $heading=preg_replace('/\s+/u',' ',$m[1]);
            // On a continuation page, "Simplify" by itself does not
            // establish whether i is a variable or the imaginary unit.
            if (preg_match('/^simplify(?: each expression)?\.$/iD',$heading) &&
                preg_match('/^\h*((?:Operations with )?Complex Numbers)\h*(?:Date_+\h+Period_+)?\h*\R\s*Simplify(?: each expression)?\.$/imuD',$prefix,$topic))
                $heading=$topic[1].' '.$heading;
        } else {
            // Some matrices start a row of entries above the label.
            if ($prefix!=='' && !(stripos($heading,'undefined')!==false &&
                preg_match('/^[−\d\s-]+$/uD',$prefix))) break;
        }
        $body=substr($text,$labels[0][0][1]);
        $change=preg_split('/^\h*critical thinking questions?:\h*$/imu',$body,2);
        // A new direction before or between the drawings ends the run.
        if (preg_match('/^\h*(?:solve|find|evaluate|calculate|graph|sketch|simplify|round|state|write|show|'.
            'determine|use|explain|answer|draw|give|for each|part [a-z]|section)\b/imu',$change[0])) break;
        if ($offset) {
            $count=preg_match_all('/(?<!\S)[1-9]\d?[.)](?=\s|$)/u',$change[0]);
            if (!$count) break;
            $out[$offset]=['directions'=>$heading,'labels'=>$numbers,'through'=>$numbers[$count-1]];
        }
        if (count($change)>1) break;
    }
    return $out;
}

// A shared illustration may be followed by a page break in the middle
// of the questions. Only propose a continuation for one consecutive
// list, with an explicit, numbered switch to a new diagram. The scans
// must still confirm the previous picture and the boundary independently.
function stemStudioDiagramSection(array $pages): array {
    if (count($pages)!==2 || !array_is_list($pages) || !is_int($pages[0]['number']??null) ||
        ($pages[1]['number']??null)!==$pages[0]['number']+1) return [];
    $figure='(?:[\pL-]+\h+){0,4}(?:diagram|graph)\h+to\h+answer\h+the\h+questions\h+below[.:]';
    $next=1;
    foreach ($pages as $offset=>$page) {
        $text=$page['text']??null;
        if (!is_string($text) || strlen($text)>16000 ||
            preg_match('/\b(?:answer key|worked solutions?|answers on|example|section|part [a-z])\b/iu',$text)) return [];
        $text=trim($text);
        if (preg_match_all('/(?<!\S)([1-9]\d?)[.)](?=\s|$)/u',$text,$labels,PREG_OFFSET_CAPTURE)<2) return [];
        $numbers=[];
        foreach ($labels[1] as [$label]) {
            if ((int)$label!==$next++) return [];
            $numbers[]=(int)$label;
        }
        $prefix=trim(substr($text,0,$labels[0][0][1]));
        if (!$offset) {
            if (!preg_match('/(?:^|\R)\h*(use\h+the\h+'.$figure.')$/iuD',$prefix,$m)) return [];
            $heading=preg_replace('/\h+/u',' ',$m[1]);
        } elseif ($prefix!=='') return [];
        foreach ($labels[0] as $i=>[$label,$start]) {
            $end=$labels[0][$i+1][1]??strlen($text);
            $task=trim(substr($text,$start+strlen($label),$end-$start-strlen($label)));
            if ($offset && $i && $i===count($numbers)-1 &&
                preg_match('/^use\h+the\h+following\h+'.$figure.'(?:\s|$)/iu',$task))
                return [1=>['directions'=>$heading,'labels'=>$numbers,'through'=>$numbers[$i-1],'sharedDiagram'=>true]];
            if (!preg_match('/^\pL[^\r\n]{1,500}[?.]$/uD',$task) ||
                preg_match('/\b(?:use|refer to|following|next page|previous page|diagram|graph|table)\b/iu',$task)) return [];
        }
    }
    return [];
}

// Reuse only one identical printed crop on EVERY preceding card. Never
// transfer answer positions, coordinates or generated drawings to a new
// page. Check again after any first-page repair, before checkpointing.
function stemStudioSharedReference(array $section,array $questions,bool $confirmed): ?array {
    if (count($questions)!==$section['labels'][0]-1 || !$questions) return null;
    $id=$questions[0]['diagram']['id']??null;
    if (!is_string($id) || $id==='') return null;
    foreach ($questions as $i=>$q) {
        if (($q['diagram']['id']??null)!==$id || isset($q['diagram']['source']) || !empty($q['sourceWarning']) ||
            ($confirmed && !stemStudioPageConfirmed($q)) ||
            !preg_match('/ · '.($i+1).'[.)]?$/D',$q['title']??'') ||
            !str_contains(preg_replace('/\s+/u',' ',$q['prompt']??''),$section['directions'])) return null;
    }
    return ['id'=>$id,'alt'=>_('Shared worksheet figure')];
}

// Sometimes the final chart occupies the bottom of the page, with ALL
// its questions following the page break. There is no earlier card from
// which to copy a verified picture. Check consecutive labels on both
// pages and explicit chart headings on each side of the break.
function stemStudioTrailingChart(array $pages): array {
    if (count($pages)!==2 || !array_is_list($pages) || !is_int($pages[0]['number']??null) ||
        ($pages[1]['number']??null)!==$pages[0]['number']+1) return [];
    $rule='/^\h*(?:[IVXLCDM]{1,8}[.]\h+)?(Answer (?:the following|the) questions[ -](?:using|based on) the '.
        '(?:(?:bar|line|circle|pie|picture) (?:graph|chart)|pictograph) below[.])\h*$/imu';
    $next=null;
    foreach ($pages as $offset=>$page) {
        $text=$page['text']??null;
        if (!is_string($text) || strlen($text)>16000 ||
            preg_match('/\b(?:answer key|solutions?|answers on|example|continued on)\b/iu',$text)) return [];
        $text=trim($text);
        $n=preg_match_all('/^\h*([1-9]\d?)[.)]\h+\pL/mu',$text,$m,PREG_OFFSET_CAPTURE);
        if ($n<2 || $n>16 || $n!==preg_match_all('/(?<!\S)[1-9]\d?[.)](?=\s|$)/u',$text) ||
            preg_match_all($rule,$text,$heads,PREG_OFFSET_CAPTURE)!==($offset?1:2)) return [];
        $next??=(int)$m[1][0][0];
        $numbers=[];
        foreach ($m[1] as [$label,$at]) {
            if ((int)$label!==$next++) return [];
            $numbers[]=(int)$label;
        }
        if (!$offset) {
            if ($heads[0][0][1]>$m[1][0][1] || $heads[0][1][1]<$m[1][$n-1][1]) return [];
            $heading=str_replace('-',' ',$heads[1][1][0]);
            $previous=$numbers;
        } else {
            if ($m[0][0][1]!==0) return [];
            $count=count(array_filter($m[1],static fn($v)=>$v[1]<$heads[0][0][1]));
            if ($count<2 || $count>$n-2) return [];
            return [1=>['directions'=>$heading,'labels'=>$numbers,'through'=>$numbers[$count-1],
                'previousLabels'=>$previous,'trailingChart'=>true]];
        }
    }
    return [];
}

// Accept a single unanimous earlier box, then discard its coordinates.
// A page-two question must never get page-one response positions.
function stemStudioTrailingChartReference(array &$rows,array $section,string $bytes): ?array {
    if (count($rows)!==count($section['labels'])) return null;
    $box=null;
    foreach ($rows as $i=>$r) {
        if ($section['labels'][$i]>$section['through']) break;
        if (($r['kind']??null)!=='schematic' || ($r['owner']??null)!==0 ||
            !in_array($r['settings']??null,['','{}'],true) || !stemStudioSourceRect($r['box']??null) ||
            ($box!==null && $r['box']!==$box)) return null;
        $box=$r['box'];
    }
    if (!$box || $box[1]<300 || !($scan=@imagecreatefromstring($bytes))) return null;
    $figures=new StemStudioPageFigures($scan);
    if (!($crop=$figures->crop($box))) return null;
    foreach ($section['labels'] as $i=>$label) {
        if ($label>$section['through']) break;
        $rows[$i]['kind']='none';
        $rows[$i]['settings']='';
        $rows[$i]['box']=[];
    }
    return $figures->diagram(null,$crop,_('Shared worksheet figure'));
}

// A stack of adjacent ray diagrams can be sliced through the tips of
// the mirrors. Locate each long principal axis from the actual pixels,
// then require a clear seam near every midpoint. Adjust only the first
// pass. The independent page reader still checks every resulting crop.
function stemStudioRayCropRows(GdImage $image,array $rows): array {
    $w=imagesx($image);
    $h=imagesy($image);
    $n=count($rows);
    if ($n<3 || $n>8 || !array_is_list($rows) || $h<900 || $h>2400 ||
        $w<600 || $w>2000 || !imageistruecolor($image)) return $rows;
    $axes=$ink=$faint=[];
    foreach ($rows as $i=>$r) {
        if (($r['kind']??null)!=='schematic' || ($r['owner']??null)!==0 || ($r['settings']??null)!=='' ||
            !is_array($r['responses']??null) || count($r['responses'])!==5 ||
            array_column($r['responses'],'kind')!==['drawing','written','written','written','written'] ||
            array_column($r['responses'],'box')!==array_fill(0,5,[]) ||
            !stemStudioSourceRect($r['box']??null)) return $rows;
        [$l,$t,$right,$b]=$r['box'];
        if ($right-$l<350 || $b-$t<90 || ($i && ($l!==$left || $right!==$end || $t!==$bottom))) return $rows;
        [$left,$end,$bottom]=[$l,$right,$b];
    }
    $x0=(int)floor($left*$w/1000);
    $x1=(int)ceil($end*$w/1000);
    $start=(int)floor($rows[0]['box'][1]*$h/1000);
    $stop=(int)ceil($bottom*$h/1000);
    for ($y=$start;$y<$stop;++$y) {
        $strong=$weak=0;
        for ($x=$x0;$x<$x1;++$x) {
            $rgb=imagecolorat($image,$x,$y);
            $shade=min($rgb&255,($rgb>>8)&255,($rgb>>16)&255);
            if ($shade<155) ++$strong;
            if ($shade<210) ++$weak;
        }
        $ink[$y]=$strong;
        $faint[$y]=$weak;
    }
    foreach ($rows as $i=>$r) {
        $top=(int)floor($r['box'][1]*$h/1000);
        $base=(int)ceil($r['box'][3]*$h/1000);
        $axis=[];
        for ($y=$top;$y<$base;++$y) if ($ink[$y]>.65*($x1-$x0)) $axis[]=$y;
        if (!$axis || end($axis)-$axis[0]+1!==count($axis) || count($axis)>.04*($base-$top)) return $rows;
        $axes[$i]=($axis[0]+end($axis))/2;
        if (abs($axes[$i]-($top+$base)/2)>.12*($base-$top)) return $rows;
    }
    $spacing=($axes[$n-1]-$axes[0])/($n-1);
    $updated=$rows;
    for ($i=1;$i<$n;++$i) {
        if (abs($axes[$i]-$axes[$i-1]-$spacing)>.03*$spacing) return $rows;
        $middle=($axes[$i]+$axes[$i-1])/2;
        $old=$rows[$i]['box'][1];
        $seam=null;
        $best=INF;
        for ($line=(int)ceil(($middle-.035*$spacing)*1000/$h);$line<=($middle+.035*$spacing)*1000/$h;++$line) {
            $y=(int)floor($line*$h/1000);
            if ($ink[$y-1]+$ink[$y]+$ink[$y+1]!==0) continue;
            $score=$faint[$y-1]+$faint[$y]+$faint[$y+1]+abs($middle-$y)/$spacing;
            if ($score<$best) { $best=$score; $seam=$line; }
        }
        if ($seam===null || $best>12 || abs($seam-$old)*$h/1000>.1*$spacing) return $rows;
        $updated[$i-1]['box'][3]=$updated[$i]['box'][1]=$seam;
    }
    // Never contract the outside edges. Add room for the first tip
    // only if that small strip begins with a clear row.
    $top=(int)floor(($axes[0]-$spacing/2)*1000/$h);
    if ($top<$rows[0]['box'][1]) {
        if ($top<0 || $start-$top*$h/1000>.1*$spacing) return $rows;
        $y=(int)floor($top*$h/1000);
        for ($x=$x0;$x<$x1;++$x) {
            $rgb=imagecolorat($image,$x,$y);
            if (min($rgb&255,($rgb>>8)&255,($rgb>>16)&255)<210) return $rows;
        }
        $updated[0]['box'][1]=$top;
    }
    return $updated;
}

// Some optics sheets have only a name line and parenthesized exercise
// numbers after the first page. Pass on a complete printed instruction
// only for a single uninterrupted run. Never infer an optical setup or
// the object's position from the text layer.
function stemStudioRayDiagramSection(array $pages): array {
    if (count($pages)<2 || count($pages)>3 || !array_is_list($pages) ||
        !is_int($first=$pages[0]['number']??null)) return [];
    $next=1;
    $out=[];
    foreach ($pages as $offset=>$page) {
        if (($page['number']??null)!==$first+$offset || !is_string($page['text']??null) ||
            strlen($page['text'])>4000) return [];
        $text=trim(preg_replace('/\s+/u',' ',$page['text']));
        if (!$offset) {
            if (!preg_match('/^((?:concave|convex|converging|diverging) (?:mirrors?|lens(?:es)?) '.
                '(?:practice |ray diagram )?worksheet a[.)] draw a ray diagram for each to locate the image[.] '.
                'b[.)] state the (?:image )?characteristics \(LOST\)[.]'.
                '(?: ?[*]?note[-:] diagrams are not to scale[.]?)?) /i',$text,$m)) return [];
            $heading=$m[1];
            $text=substr($text,strlen($m[0]));
        } else {
            $text=preg_replace('/^Name:? _{2,100}(?: (?:No[.]?|Date|Period):? _{2,30}){0,2} /i','',$text);
        }
        if (!preg_match('/^\([1-9]\d?\)(?: \([1-9]\d?\)){0,11}$/D',$text)) return [];
        $numbers=[];
        foreach (explode(' ',$text) as $token) {
            if ($token!=='('.$next.')') return [];
            $numbers[]=$next++;
        }
        $out[$offset]=['rays'=>true,'labels'=>$numbers,'through'=>$next-1,'directions'=>$heading];
    }
    return $out;
}

function stemStudioDrillContext(array $paths,?string $pdf,int $first): array {
    if (!$pdf || count($paths)<2 || count($paths)>3) return [];
    try {
        $pages=stemStudioPdfSelectedPages($pdf,$first,$first+count($paths)-1);
    } catch (RuntimeException | InvalidArgumentException $error) {
        return [];
    }
    if (count($pages)!==count($paths) || $pages[0]['number']!==$first) return [];
    $sections=stemStudioDrillContinuations($pages) ?: stemStudioDiagramSection($pages) ?:
        stemStudioTrailingChart($pages) ?: stemStudioRayDiagramSection($pages);
    foreach ($sections as $offset=>&$section) $section['paths']=array_slice($paths,0,$offset);
    unset($section);
    return $sections;
}

function stemStudioDrillMatches(array $section,array $rows,array $checks): bool {
    if (count($section['labels'])!==count($rows) || count($checks)!==count($rows)) return false;
    foreach ($section['labels'] as $i=>$label) {
        $row=$rows[$i];
        $continues=$label<=$section['through'];
        if (($checks[$i]['continues']??null)!==$continues || !is_string($row['label']??null) ||
            !preg_match('/^'.$label.'[.)]?$/D',trim($row['label'])) || !is_string($row['directions']??null)) return false;
        $text=preg_replace('/\s+/u',' ',trim($row['directions']));
        if (!empty($section['rays'])) {
            // Some PDFs join a superscript footnote marker to the
            // preceding period. A scan can read the note on its own line.
            $note=static fn($s)=>preg_replace('/[.] ?(?=\*note[-:])/i','.',$s);
            if (!$continues || $note($text)!==$note($section['directions'])) return false;
            continue;
        }
        if ($continues !== str_contains($text,$section['directions'])) return false;
    }
    return true;
}

// A title that names one instrument cannot introduce a different
// instrument. A new task, a rounding rule or an additional quantity
// also requires its own reading of the instructions.
function stemStudioInstrumentHeading(string $title,string $task): ?string {
    if (!preg_match('/^(?:read|record|write|find|determine) the (mass|temperature|volume|length|reading)'.
        '(?: shown?| indicated| displayed)? (?:on|by|of|for|in) each '.
        '(?:triple[ -]beam |graduated )?(balance|thermometer|cylinder|ruler)[.]?'.
        '(?: (?:remember to )?include (?:both the value on the beams and )?(?:the )?(?:correct )?units?(?: of measurement)?[.]?)?$/iD',$task,$m))
        return null;
    $kind=strtolower($m[2]);
    if ($title!=='') {
        $prefix=match($kind) {
            'balance'=>'(?:triple[ -]beam )?',
            'cylinder'=>'(?:graduated )?',
            default=>'',
        };
        if (!preg_match('/^'.$prefix.$kind.'s?(?: practice| readings?| worksheet)?$/iD',$title)) return null;
    }
    if (($kind!=='balance' && preg_match('/\bbeams?\b/i',$task)) ||
        ($kind!=='cylinder' && stripos($task,'graduated')!==false)) return null;
    $measure=['balance'=>'mass','thermometer'=>'temperature','cylinder'=>'volume','ruler'=>'length'];
    return in_array(strtolower($m[1]),['reading',$measure[$kind]],true)?$kind:null;
}

// A continuation made entirely of numbered blanks cannot tell a student
// what to read or which units to give. Use the selectable text only to
// propose directions. The independent image audit sees both originals.
function stemStudioInstrumentSequence(array $pages,array $rows): ?string {
    if (count($pages)!==2 || !array_is_list($pages) || !$rows || !array_is_list($rows) ||
        !is_int($pages[0]['number']??null) || ($pages[1]['number']??0)!==$pages[0]['number']+1) return null;
    $header=[];
    $numbers=[[],[]];
    $next=1;
    foreach ($pages as $i=>$page) {
        if (!is_string($page['text']??null) || strlen($page['text'])>8192) return null;
        foreach (preg_split('/\R/u',$page['text']) ?: [] as $line) {
            $line=trim($line);
            if ($line==='') continue;
            if (preg_match('/^([1-9]\d?)[.)]\h*_{3,}$/D',$line,$m)) {
                if ((int)$m[1]!==$next++) return null;
                $numbers[$i][]=$m[1];
            } elseif ($i || $numbers[0] || count($header)>=4) return null;
            else $header[]=$line;
        }
    }
    if (count($numbers[0])<2 || count($numbers[1])!==count($rows) || !$header) return null;
    foreach ($rows as $i=>$r) {
        if (($r['label']??null)!==$numbers[1][$i] || ($r['directions']??null)!=='' ||
            ($r['prompt']??null)!=='___' || ($r['kind']??null)!=='schematic' ||
            ($r['owner']??null)!==0 || ($r['parts']??null)!==[] || ($r['settings']??null)!=='' ||
            !is_array($r['responses']??null) || count($r['responses'])!==1 ||
            ($r['responses'][0]['kind']??null)!=='value' || ($r['responses'][0]['box']??null)!==[]) return null;
    }
    $task=implode(' ',$header);
    if (stemStudioInstrumentHeading('',$task)) return $task;
    $title=array_shift($header);
    $task=implode(' ',$header);
    return stemStudioInstrumentHeading($title,$task)?$title."\n".$task:null;
}

function stemStudioContinueInstruments(array &$rows,int $page,string $pdf,string $previous): ?array {
    if (!$rows || ($rows[0]['prompt']??null)!=='___' || $page<2 ||
        !is_file($previous) || filesize($previous)>3500000) return null;
    try {
        $pages=stemStudioPdfSelectedPages($pdf,$page-1,$page);
    } catch (RuntimeException | InvalidArgumentException $error) {
        return null;
    }
    $directions=stemStudioInstrumentSequence($pages,$rows);
    if ($directions===null || !($bytes=file_get_contents($previous))) return null;
    foreach ($rows as &$row) $row['directions']=$directions;
    unset($row);
    return ['type'=>'image','source'=>['type'=>'base64','media_type'=>'image/png','data'=>base64_encode($bytes)]];
}

// A statement can depend on the transactions on the preceding page.
// Propose only the printed opening balance and numbered events. The
// image audit must check both pages, including all dates and amounts.
function stemStudioLedgerSequence(array $pages,array $rows): ?string {
    if (count($pages)!==2 || !array_is_list($pages) || !is_int($pages[0]['number']??null) ||
        ($pages[1]['number']??0)!==$pages[0]['number']+1 || !is_string($pages[0]['text']??null) ||
        !is_string($pages[1]['text']??null) || strlen($pages[0]['text'])>6000 ||
        !$rows || !array_is_list($rows) || !is_string($directions=$rows[0]['directions']??null) ||
        !preg_match('/\bUse ([A-Z][A-Za-z]+)[’\x27]s ([A-Z][a-z]+) ledger from page '.$pages[0]['number'].'\./u',
            $directions,$ref) || substr_count($directions,$ref[0])!==1 ||
        !str_contains(preg_replace('/\s+/u',' ',$pages[1]['text']),preg_replace('/\s+/u',' ',trim($directions)))) return null;
    $text=trim($pages[0]['text']);
    if (preg_match('/\b(?:solutions?|answer key|worked example|net income|ending balance|instructions?|ignore)\b/iu',$text)) return null;
    $blocks=preg_split('/^\h*([1-9]\d?)[.)]\h+/mu',$text,-1,PREG_SPLIT_DELIM_CAPTURE);
    if (count($blocks)<5 || count($blocks)>21) return null;
    $header=preg_replace('/\s+/u',' ',array_shift($blocks));
    if (!preg_match('/\b'.$ref[1].'(?: [A-Za-z, ]{1,48}\.?)? starts '.$ref[2].' with zero balances\./D',$header,$opening) ||
        !preg_match('/\brunning balance\b/i',$header) || str_contains($header,'$')) return null;
    $lines=[$opening[0]];
    $next=1;
    $day=0;
    for ($i=0;$i<count($blocks);$i+=2) {
        if ($blocks[$i]!==strval($next++)) return null;
        $entry=preg_replace('/\s+/u',' ',trim($blocks[$i+1]));
        // A footer and follow-up requests are never student data.
        $parts=preg_split('/(?<=\.) (?=Which |What |Decide |Update |Show |Explain |Post |Record |Check |Identify )/',
            $entry,2);
        if (count($parts)!==2 || !str_contains($parts[0],'$') || str_contains($parts[1],'$') ||
            preg_match('/[?<>_]|(?:https?:|[{}])/', $parts[0]) ||
            !preg_match('/^On '.$ref[2].' \d{1,2}\b/',$parts[0]) ||
            !preg_match_all('/\bOn ([A-Z][a-z]+) (\d{1,2})\b/',$parts[0],$dates,PREG_SET_ORDER)) return null;
        foreach ($dates as [,$month,$d]) {
            if ($month!==$ref[2] || (int)$d<=$day || (int)$d>31) return null;
            $day=(int)$d;
        }
        $lines[]=$parts[0];
    }
    foreach ($rows as $row) {
        if (($row['directions']??null)!==$directions || ($row['label']??null)!==(string)$next++ ||
            ($row['kind']??null)!=='none' || ($row['box']??null)!==[] ||
            !is_string($row['prompt']??null) || !preg_match('/\b(?:statement|balance sheet)\b/i',$row['prompt'])) return null;
    }
    $setup=str_replace($ref[0].' ',implode("\n",$lines)."\n",$directions);
    if ($setup===$directions) return null;
    return mb_strlen($setup)<=1400?$setup:null;
}

function stemStudioContinueLedger(array &$rows,int $page,string $pdf,string $previous): ?array {
    if ($page<2 || !is_string($rows[0]['directions']??null) ||
        !str_contains($rows[0]['directions'],'ledger from page ') ||
        !is_file($previous) || filesize($previous)>3500000) return null;
    try {
        $pages=stemStudioPdfSelectedPages($pdf,$page-1,$page);
    } catch (RuntimeException | InvalidArgumentException $error) {
        return null;
    }
    $directions=stemStudioLedgerSequence($pages,$rows);
    if ($directions===null || !($bytes=file_get_contents($previous))) return null;
    foreach ($rows as &$row) $row['directions']=$directions;
    unset($row);
    return ['type'=>'image','source'=>['type'=>'base64','media_type'=>'image/png','data'=>base64_encode($bytes)]];
}

function stemStudioBareInstrument(array $q): bool {
    return !empty($q['worksheetImport']) && ($q['type']??null)==='essay' && !empty($q['diagram']['id']) &&
        empty($q['parts']) && ($q['responseLayout']['fields'][0]['kind']??null)==='value' &&
        is_string($q['prompt']??null) && preg_match('/^\s*_{2,}\s*$/D',$q['prompt']);
}
