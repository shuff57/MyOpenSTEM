<?php
// Some figure-only exercises arrive as one written key with two named,
// ordered lists. Split them only on a new import with matching printed lines.
// The pixel test locates writing space. It cannot validate a leader's target.
require_once __DIR__.'/worksheetmicroscopeterms.php';

final class StemStudioRuledLabels {
    public static function recover(array &$q): bool {
        // A checked whole-list key is still one field. Splitting it removes
        // every check and holds the card, so only teacher decisions block it.
        if (($q['worksheetImport']??null)!==true || ($q['type']??null)!=='essay' || !empty($q['approved']) ||
            array_diff(array_keys($q),['type','title','prompt','points','referenceKey','diagram','worksheetImport',
                'sourcePage','sourceLabel','sourceWarning','answerVerified','verified','approved','verification',
                'responseLayout','sourceCheck','answerCheck','answerSeal']) ||
            !is_int($q['points']??null) || $q['points']<1 || $q['points']>9998 ||
            !is_string($q['referenceKey']??null) || !is_string($q['prompt']??null) ||
            !preg_match('/^(?:label|identify|name) (?:the )?(?:different )?(?:parts|structures) of '.
                '(?:a |an |the |this )?(?:compound light )?[a-z]+(?: [a-z]+)?[.!:]?$/iD',trim($q['prompt'])) ||
            !($id=stemStudioResponseCropId($q)) ||
            array_diff(array_keys($q['diagram']),['id','alt','kind','pdfObjects']) ||
            ($q['diagram']['kind']??'static-image')!=='static-image') return false;
        // The page reader describes a collapsed list as one written response.
        // Any other layout already addresses something this would discard.
        if (isset($q['responseLayout'])) {
            $layout=$q['responseLayout'];
            $fields=$layout['fields']??null;
            if (($layout['owner']??null)!==0 || !is_array($fields) || count($fields)!==1 ||
                ($fields[0]['kind']??null)!=='written' || ($layout['cropId']??$id)!==$id) return false;
        }
        $answers=$seen=[];
        foreach (preg_split('/\R/u',trim($q['referenceKey'])) as $line) {
            // The printed order must be stated; a bare list has no positions.
            if (!preg_match('/^(left|right)(?: side| column| labels)?(?:,| \()?\h*(?:from )?top to bottom\)?:\h+(.+?)\.?$/iD',
                trim($line),$m)) return false;
            $side=strtolower($m[1]);
            if (isset($answers[$side])) return false;
            foreach (preg_split('/\h*[,;]\h*/u',$m[2]) as $name) {
                $alternate='';
                // A parenthesis can be an explanation. Only keep an explicit
                // second name for the same structure in this known case.
                if (strtolower($name)==='flower stalk (stem)' && preg_match('/\bflower\b/i',$q['prompt'])) {
                    $name=substr($name,0,12);
                    $alternate='stem';
                }
                if (!preg_match('/^[a-z]+(?:[ -][a-z]+){0,3}$/iD',$name) || strlen($name)>60 ||
                    preg_match('/\b(?:and|or|not|unsure|unknown|possibly|maybe|missing|blank|unclear|left|right|none)\b/i',$name) ||
                    !stemStudioFieldAnswer($name)) return false;
                foreach (array_filter([$name,$alternate]) as $term) {
                    $key=strtolower($term);
                    if (isset($seen[$key])) return false;
                    $seen[$key]=true;
                }
                $answers[$side][]=[$name,$alternate];
            }
        }
        if (count($answers)!==2 || min(array_map('count',$answers))<2 ||
            ($count=array_sum(array_map('count',$answers)))>26) return false;
        $image=stemStudioLabelImage($id);
        if (!$image || !($rules=self::rules($image))) return false;
        // The same structure under its botanical name. Never a second target.
        if (preg_match('/\bflower\b/i',$q['prompt']) && !isset($seen['pedicel']))
            foreach ($answers as &$column) foreach ($column as &$entry)
                if (strtolower($entry[0])==='flower stalk') $entry[$entry[1]===''?1:2]='pedicel';
        unset($column,$entry);
        $parts=[];
        foreach (['left','right'] as $side) {
            $n=count($answers[$side]);
            if (count($rules[$side])!==$n) return false;
            foreach ($answers[$side] as $i=>$entry) {
                [$name,$alt]=$entry;
                $label=$side==='left'?_('Left side, %1$d of %2$d from the top'):_('Right side, %1$d of %2$d from the top');
                $part=['type'=>'string','prompt'=>sprintf($label,$i+1,$n).': ___',
                    'blankanswer'=>$name,'pin'=>$rules[$side][$i],
                    'points'=>stemStudioEvenCredit($q['points'],$count,count($parts))];
                if ($alt!=='') $part['blankalt1']=$alt;
                if (isset($entry[2])) $part['blankalt2']=$entry[2];
                $parts[]=$part;
            }
        }
        if (stemStudioMicroscopeCaption($q['prompt'])) {
            $keys=array_map(static fn($part)=>strtolower($part['blankanswer']),$parts);
            foreach (stemStudioMicroscopeTermSet($keys) as $i=>$names)
                foreach ($names as $n=>$name) $parts[$i]['blankalt'.($n+1)]=$name;
        }
        $q['type']='multipart';
        $q['parts']=$parts;
        unset($q['responseLayout']);
        if (array_column($parts,'blankalt1'))
            stemStudioHoldResponseLayout($q,_('Alternate names added. Check each arrow, answer and alternate before approving.'));
        stemStudioHoldResponseLayout($q,_('Check every pointer, answer and field position against the original image.'));
        stemStudioHoldPrintedCredit($q);
        return true;
    }

    // Look for isolated horizontal strokes with clear writing space above.
    private static function rules(GdImage $image): ?array {
        $w=imagesx($image);
        $h=imagesy($image);
        if ($w<320 || $h<200) return null;
        $sides=['left'=>[],'right'=>[]];
        $lengths=$columns=[];
        for ($y=0;$y<$h;$y++) {
            $start=null;
            for ($x=0;$x<=$w;$x++) {
                if ($x<$w) {
                    $c=imagecolorat($image,$x,$y);
                    if (($c>>24)<16 && max(($c>>16)&255,($c>>8)&255,$c&255)<150) {
                        $start??=$x;
                        continue;
                    }
                }
                if ($start===null) continue;
                $l=$start;
                $start=null;
                $len=$x-$l;
                if ($len<$w*.09 || ($l<$w*.51 && $x>$w*.49)) continue;
                $side=$x<=$w*.49?'left':'right';
                $last=count($sides[$side])-1;
                if ($last>=0 && $sides[$side][$last][3]===$y-1 &&
                    min($x,$sides[$side][$last][1])>max($l,$sides[$side][$last][0])) {
                    if ($len>$sides[$side][$last][1]-$sides[$side][$last][0]) {
                        $sides[$side][$last][0]=$l;
                        $sides[$side][$last][1]=$x;
                    }
                    $sides[$side][$last][3]=$y;
                } else {
                    if ($last>=64) return null;
                    $sides[$side][]=[$l,$x,$y,$y];
                }
            }
        }
        $pins=['left'=>[],'right'=>[]];
        $gap=max(10,(int)round(.03*$h));
        foreach ($sides as $side=>$lines) {
            $previous=-$h;
            foreach ($lines as [$l,$r,$top,$bottom]) {
                // Large solid regions belong to the picture itself.
                if ($bottom-$top>max(4,$h*.009)) continue;
                $len=$r-$l;
                // An oblique shaded edge can briefly reach line length.
                // Ignore a run embedded in a solid region on both sides.
                if ($top>=3 && $bottom+3<$h) {
                    $solid=0;
                    foreach ([$top-2,$bottom+2] as $y) {
                        $ink=0;
                        for ($x=$l;$x<$r;$x++) {
                            $c=imagecolorat($image,$x,$y);
                            if (max(($c>>16)&255,($c>>8)&255,$c&255)<195) ++$ink;
                        }
                        if ($ink>.6*$len) ++$solid;
                    }
                    if ($solid===2) continue;
                }
                if ($len<.12*$w || $len>.34*$w || $top<$gap || $top-$previous<$gap+3 ||
                    $l<2 || $r>$w-2) return null;
                for ($x=$l+4;$x<$r-4;$x++) for ($y=$top-$gap;$y<=$top-3;$y++) {
                    $c=imagecolorat($image,$x,$y);
                    if (($c>>24)>16 || min(($c>>16)&255,($c>>8)&255,$c&255)<196) return null;
                }
                $lengths[]=$len;
                $columns[$side][]=[$l,$r,$top];
                $previous=$bottom;
                $pins[$side][]=['x'=>round(50*($l+$r)/$w,2),
                    'y'=>round(100*($top-$gap/2)/$h,2),'width'=>round(100*$len/$w,2)];
            }
        }
        if (!$lengths || count($columns)!==2) return null;
        if (min($lengths)>=.94*max($lengths)) return $pins;

        // Different widths across the picture require two aligned stacks.
        // Look for a thin pointer beyond every inner edge. Do not infer the
        // name or target from the pointer; those still need teacher review.
        $tolerance=max(2,(int)round(.003*$w));
        foreach ($columns as $side=>$column) {
            if (count($column)<2) return null;
            foreach ([0,1] as $edge) {
                $edges=array_column($column,$edge);
                if (max($edges)-min($edges)>$tolerance) return null;
            }
            foreach ($column as [$l,$r,$top]) {
                $left=$side==='left';
                if ($left ? $r>.40*$w : $l<.60*$w) return null;
                $prior=null;
                for ($d=(int)ceil(.015*$w);$d<=.03*$w;$d++) {
                    $x=$left?$r+$d:$l-$d;
                    $ink=[];
                    for ($y=max(0,$top-2*$gap);$y<=min($h-1,$top+$gap);$y++) {
                        $c=imagecolorat($image,$x,$y);
                        if (($c>>24)<16 && max(($c>>16)&255,($c>>8)&255,$c&255)<150) $ink[]=$y;
                    }
                    if (!$ink || max($ink)-min($ink)>max(2,.004*$h) ||
                        ($prior===null ? ($ink[0]<$top-$gap || $ink[0]>$top) : abs($prior-$ink[0])>2)) return null;
                    $prior=$ink[0];
                }
            }
        }
        return $pins;
    }
}
