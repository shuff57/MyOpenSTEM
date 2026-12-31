<?php
// A rectangular crop sometimes includes the ends of neighboring printed
// directions at its left edge. Intersect the crop with the PDF's own word
// bounds. Only exclude the clipped ends of independently reported words
// from a complete instruction, surrounded on the other three sides by
// white space. Keep the scan intact for the new full-page comparison.
function stemStudioCropInstructionEnds(GdImage $scan,array $box,array $words,string $instructions): ?string {
    $bounds=stemStudioTaskCropBounds($scan,$box);
    if (!$bounds || $bounds['width']<120 || $bounds['height']<120) return null;
    $x=$bounds['x'];
    $y=$bounds['y'];
    $edges=[];
    foreach ($words as $i=>[$l,$t,$r,$b,$word]) {
        if ($l>=$x || $r<=$x || $b<=$y || $t>=$y+$bounds['height']) continue;
        $before=$words[$i-1]??null;
        if (!$before || abs($t-$before[1])>2 || $before[2]>$l || $l-$before[2]>$b-$t ||
            !preg_match('/^\pL{2,16}$/uD',$word) || !preg_match('/^\pL{2,24}$/uD',$before[4]) ||
            !preg_match('/\b'.preg_quote($before[4].' '.$word,'/').'\b/u',$instructions) ||
            $b-$t<6 || $b-$t>60 || $l+2>$x || $r-$x<2 || count($edges)>=3) return null;
        $right=(int)ceil($r)+3;
        $top=(int)floor($t)-3;
        $bottom=(int)ceil($b)+3;
        if (($right-$x)*10>$bounds['width'] || $top<=$y || $bottom>=$y+$bounds['height']) return null;
        $ink=false;
        for ($py=$top;$py<=$bottom;++$py) for ($px=$x;$px<=$right;++$px) {
            $pixel=imagecolorat($scan,$px,$py);
            if ($pixel===0xffffff) continue;
            if ($py<=$top+1 || $py>=$bottom-1 || $px>=$right-1) return null;
            if ($px===$x && ($pixel&255)<150) $ink=true;
        }
        if (!$ink) return null;
        $edges[]=[$top-$y,$right-$x,$bottom-$y];
    }
    if (!$edges || !($piece=imagecrop($scan,$bounds))) return null;
    foreach ($edges as [$top,$right,$bottom]) imagefilledrectangle($piece,0,$top,$right,$bottom,0xffffff);
    ob_start();
    imagepng($piece);
    return ob_get_clean() ?: null;
}

function stemStudioSharedCropRepair(array &$questions,array $fix,array $checks,GdImage $image,string $pdf,int $page): bool {
    if (count($fix)<2) return false;
    $first=array_key_first($fix);
    $id=$questions[$first]['diagram']['id']??null;
    $box=$fix[$first]['entry']['box']??null;
    if (!$id || !stemStudioSourceRect($box)) return false;
    $prompts=[];
    foreach ($questions as $i=>$q) {
        if ((($q['diagram']['id']??null)===$id)!==isset($fix[$i])) return false;
        if (!isset($fix[$i])) continue;
        $r=$fix[$i]['entry'];
        $check=$checks[$i];
        $why=$check['evidence']??null;
        if (isset($q['diagram']['source']) || isset($q['diagram']['originalCrop']) ||
            ($r['box']??null)!==$box || ($r['kind']??null)!=='schematic' || ($r['settings']??null)!=='' ||
            ($r['owner']??null)!==0 || !is_array($r['responses']??null) ||
            ($check['clean']??null)!==true || ($check['supported']??null)!==true || ($check['matches']??null)!==false ||
            !is_string($why) || !preg_match('/\b(?:stray|clipped)\b/iu',$why) ||
            !preg_match('/\btext\b/iu',$why) || !preg_match('/\bleft (?:edge|margin)\b/iu',$why) ||
            !preg_match('/\b(?:directions?|instructions?|neighboring|neighbouring)\b/iu',$why)) return false;
        foreach ($r['responses'] as $field) if (($field['box']??null)!==[]) return false;
        $prompts[]=$q['prompt'];
    }
    require_once __DIR__.'/worksheettableproof.php';
    try {
        $words=stemStudioTablePageWords($pdf,$page,imagesx($image),imagesy($image));
    } catch (RuntimeException|InvalidArgumentException $e) {
        return false;
    }
    if (!$words || !($png=stemStudioCropInstructionEnds($image,$box,$words,
        preg_replace('/\s+/u',' ',implode(' · ',$prompts))))) return false;
    $new=stemStudioSaveImage($png);
    if (!$new || $new===$id) return false;
    foreach (array_keys($fix) as $i) {
        $questions[$i]['diagram']['id']=$new;
        if (isset($questions[$i]['responseLayout']['cropId'])) $questions[$i]['responseLayout']['cropId']=$new;
    }
    return true;
}
