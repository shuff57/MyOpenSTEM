<?php
// This exception is narrower than identifying a source conflict. Require
// the *whole* audit to name the same picture as the question. The returned
// tuple also makes the two passes agree on which picture was misplaced.
function stemStudioLocalPictureFinding(array $q,string $evidence): ?array {
    $source=stemStudioInventoryGraphicDemand($q);
    if (!$source || mb_strlen($evidence)<20 || mb_strlen($evidence)>500 ||
        stemStudioWithheldEvidence($evidence)) return null;
    $tag=STEM_STUDIO_GRAPHIC_TAG;
    if (str_contains($evidence,'@')) return null;
    // Preserve case in identifiers even when the grammar is case insensitive.
    $c=[];
    $evidence=preg_replace_callback('~'.$tag.'~u',static function($item)use(&$c) {
        $c[]=$item;
        return '@'.(count($c)-1);
    },$evidence);
    $refs=count($c);
    if (!$refs || $refs>2) return null;
    $kind=strtolower($c[0]['kind']);
    $seen=$c[0]['tag'];
    if (!empty($source['shared'])) {
        // A single card can compare two explicitly named pictures. Require
        // one part addressed to each, and an explicit account of BOTH.
        $intro=stemStudioEvidenceText($q['prompt']??null);
        if ($refs!==2 || $kind!==strtolower($c[1]['kind']) || $c[1]['tag']===$seen ||
            !preg_match('~^(?:only (?:the )?@0 (?:appears|is shown) on (?:this|the) card|'.
                '(?:this|the) card (?:shows|includes) only (?:the )?@0)[.,] '.
                '(?:the )?other required @1 (?:is|remains) (?:missing|absent|omitted)\.?$~iD',$evidence) ||
            !preg_match('~^(?i:use|study|read|compare) (?i:(?:the )?(?:food |dot |line |bar )?'.
                preg_quote($kind,'~').'s) ([A-Z0-9]{1,5}) and ([A-Z0-9]{1,5})[.:](?: |$)~u',$intro,$m) ||
            !in_array($seen,[$m[1],$m[2]],true) || !in_array($c[1]['tag'],[$m[1],$m[2]],true) ||
            preg_match('~'.$tag.'~u',$intro)) return null;
        $links=[];
        foreach ($q['parts']??[] as $part) {
            $text=stemStudioEvidenceText($part['prompt']??null);
            if (preg_match('~'.$tag.'~u',$text)) return null;
            if (preg_match('~^(?:\([a-z0-9]{1,3}\) )?(?i:in|on|for|from) ([A-Z0-9]{1,5})[, :]~u',$text,$m))
                $links[$m[1]]=true;
        }
        return count($links)===2 && isset($links[$seen],$links[$c[1]['tag']])?
            ['partial',$kind,$seen,$c[1]['tag']]:null;
    }
    $wanted=$source['tag'];
    if ($refs===1 && $seen===$wanted) {
        if ($kind===$source['kind'] &&
            preg_match('~^(?:the )?required @0 (?:is|remains) (?:still )?(?:absent|missing|omitted|not included)\.?$~iD',$evidence))
            return ['missing',$kind,$seen];
        $device='(?:meter|instrument|probe|gauge|thermometer|scale)';
        $reading='(?:reads|uses|shows|displays)';
        if (preg_match('~^'.$device.'$~iD',$source['kind']) && in_array($kind,[$source['kind'],'panel','instrument','scale'],true) &&
            preg_match('~^(?:the )?(?:'.$device.' )?(?:image|crop|picture|diagram|figure) '.$reading.' ([\pL°%]+) '.
                '(?:although|but|while|whereas) (?:the )?(?:requested|printed|original) @0 '.
                $reading.' ([\pL°%]+)\.?$~iuD',$evidence,$m) && strcasecmp($m[1],$m[2])!==0)
            return ['units',$seen,mb_strtolower($m[1]),mb_strtolower($m[2])];
    }
    if ($refs===2 && $kind===$source['kind'] && $kind===strtolower($c[1]['kind']) &&
        $seen!==$wanted && $c[1]['tag']===$wanted &&
        preg_match('~^(?:the |this )?(?:(?:picture|graphic|image|diagram|figure) on (?:this|the) card|'.
            '(?:attached |student |rendered |cropped )?(?:card|image|picture|diagram|figure|crop)) '.
            '(?:now |still )?(?:is|uses|depicts|shows) (?:the )?@0(?:[.;] |,? (?:but|whereas|while) )'.
            '(?:the |this )?(?:printed |original |source )?(?:exercise|question|prompt|instruction|task|worksheet) '.
            '(?:names|requests|calls for|refers to|asks for|requires|uses) (?:the )?@1\.?$~iD',$evidence))
        return ['wrong',$kind,$seen,$wanted];
    return null;
}

// Recovery is possible only after both audits saw the same complete
// inventory. A single student's card may be missing its own graphic even
// when the neighboring question needs (and has) exactly that graphic.
// Keep the whole ordered page, never a subset or a splice from another run.
function stemStudioIsolatedPictureDefects(array $before,array $rows,array $questions,array $previous,
    array $checks,array $fix): bool {
    if (!$fix || count($fix)>=count($rows) || count($fix)>4 || !array_is_list($rows) ||
        count($before)!==count($rows) || count($checks)!==count($rows) ||
        count($previous)!==count($rows) || count($questions)!==count($rows)) return false;
    foreach ($rows as $i=>$r) {
        $old=$before[$i]??null;
        $q=$questions[$i]??null;
        if (!is_array($q) || !is_array($old) || ($r['index']??null)!==$i ||
            trim($r['directions']??'')!=='' || stemStudioExternalPageReference($q) ||
            stemStudioDependsOnProblem($q) || !empty($q['sourceDetached']) ||
            !empty($q['approved']) || isset($q['qid']) || !empty($q['variants'])) return false;
        // A correction of a label, direction, request, address, printed
        // weight or field order needs the ordinary document route.
        foreach (['index','label','directions','prompt','parts','responses','owner','credit'] as $key)
            if (!array_key_exists($key,$r) || ($old[$key]??null)!==$r[$key]) return false;
        $text=stemStudioEvidenceText($r['prompt'].' '.implode(' ',$r['parts']));
        $text=preg_replace('~\b(?:degrees?|units?|marks?) (?:above|below) (?:the )?(?:alarm|target|threshold|limit|level)\b~iu','',$text);
        if (preg_match('~\b(?:above|below|preceding|previous|following (?:questions?|exercises?)|'.
            'shared|both questions|same (?:data|image|diagram|graph|figure)|'.
            '(?:questions?|exercises?|problems?|items?) (?:no\.? |numbers? |#)?[0-9]+[a-z]?)\b~iu',$text))
            return false;
        $planned=count(stemStudioResponsePlan($q));
        $credit=stemStudioPrintedCredit($r['credit']);
        if (!$planned || !$credit) return false;
        $bad=isset($fix[$i]);
        if ($bad) {
            // No uncertain boxes on an answer, generated redraw, table,
            // or per-part image. A source crop can be replaced independently.
            if (!in_array($r['kind'],['none','schematic'],true) || $r['owner']!==0 ||
                !empty($q['diagram']['source']) || !empty($q['diagram']['drawing']) ||
                !empty($q['figure']) || !stemStudioInventoryGraphicDemand($q)) return false;
            foreach ($r['responses'] as $field)
                if (!empty($field['box']) || ($field['kind']??null)==='drawing') return false;
        }
        $finding=null;
        foreach ([$previous[$i]??null,$checks[$i]??null] as $audit) {
            if (!is_array($audit) || ($audit['clean']??null)!==true || ($audit['supported']??null)!==true ||
                ($audit['responseCount']??null)!==$planned ||
                stemStudioPrintedCredit($audit['credit']??null)!==$credit) return false;
            if (!$bad) {
                if (!stemStudioSourcePass($audit)) return false;
                continue;
            }
            $evidence=stemStudioEvidenceText($audit['evidence']??null);
            if (stemStudioSourcePass($audit) || !($proof=stemStudioLocalPictureFinding($q,$evidence)) ||
                ($finding!==null && $finding!==$proof)) return false;
            $finding=$proof;
        }
    }
    return true;
}

function stemStudioDetachDisputedPicture(array &$q): void {
    // No part of the rejected crop, its anchors, a proposed answer or a
    // prior approval can be reused. The page and field addresses survive.
    unset($q['diagram'],$q['figure'],$q['pin'],$q['referenceKey'],$q['sourceGridSeal'],
        $q['responseLayout']['cropId'],$q['responseLayout']['figureBox']);
    $q['missingImage']=true;
    $q['approved']=false;
    stemStudioHoldResponseLayout($q,
        _('The picture did not match this question. Check the original page and attach the correct figure or include the missing information. Review the answers before approving.'));
}
