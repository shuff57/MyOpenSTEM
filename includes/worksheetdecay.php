<?php
require_once __DIR__.'/worksheetisotope.php';

// A classification and a missing term need independent responses. Recognize
// the request even when the proposed key is incomplete or contradictory.
function stemStudioDecayNeedsReview(array $q): bool {
    if (($q['worksheetImport']??null)!==true || ($q['type']??null)!=='essay' ||
        !is_string($q['prompt']??null)) return false;
    $text=preg_replace('/\s+/u',' ',trim($q['prompt']));
    return preg_match('/\b(?:fill|complete|balance)\b.{1,250}\b(?:alpha or beta|beta or alpha) decay\b/iu',$text) &&
        preg_match('/_{2,}|\[blank\]/iu',$text);
}

// Require both printed indices. Never supply an omitted atomic number or
// reinterpret an ionic charge. The isotope parser checks the element too.
function stemStudioDecayTerm(string $term): ?array {
    if ($term==='⁰₋₁e') return [0,-1];
    if (!preg_match('/^[¹²³⁴⁵⁶⁷⁸⁹][⁰¹²³⁴⁵⁶⁷⁸⁹]{0,2}[₁-₉][₀-₉]{0,2}[A-Z][a-z]?$/uD',$term)) return null;
    $parsed=stemStudioIsotopeKey($term);
    if (!$parsed || $parsed['number']===null || $parsed['charge']!=='') return null;
    return [$parsed['mass'],$parsed['number']];
}

// Support a single declared gap in a two-product alpha or beta-minus
// equation. The key supplies the term and classification. Check both, and
// leave other conventions (including additional products) for the teacher.
function stemStudioDecayPair(string $prompt,string $key): ?array {
    $lines=preg_split('/\R/u',trim($prompt));
    $equation=trim(array_pop($lines));
    $request=preg_replace('/\s+/u',' ',trim(implode(' ',$lines)));
    if (!preg_match('/^(?:fill in|complete|balance) ([a-z ,]{1,190})\band (?:also )?(?:state|identify|indicate) '.
        '(?:whether (?:it|this) is )?(?:alpha or beta|beta or alpha) decay[.?:]?$/iD',$request,$directions) ||
        // Admit only instructions about the gap and reaction. An extra
        // request, such as naming the daughter, would need another field.
        preg_match('/\b(?!(?:a|an|the|blank|gap|in|each|of|following|with|correct|missing|particle|or|nucleus|'.
            'decayed|daughter|that|will|to|balance|nuclear|decay|reactions?|equations?|term|symbol)\b)[a-z]+/i',$directions[1]) ||
        !preg_match('/^(\S+)\h*(?:→|->)\h*(\S+)\h*\+\h*(\S+)$/uD',$equation,$terms) ||
        !preg_match('/^(\S+)\h*;\h*((?i:alpha|beta)(?:\h+(?i:decay))?)\.?$/uD',trim($key),$answer)) return null;
    $missing=0;
    $values=[];
    foreach (array_slice($terms,1) as $term) {
        if (preg_match('/^(?:_{2,}|\[blank\])$/iD',$term)) {
            ++$missing;
            $term=$answer[1];
        }
        $value=stemStudioDecayTerm($term);
        if (!$value) return null;
        $values[]=$value;
    }
    [$parent,$one,$two]=$values;
    if ($missing!==1 || $parent[1]<1 || $parent[0]!==$one[0]+$two[0] ||
        $parent[1]!==$one[1]+$two[1]) return null;
    $particle=strtolower($answer[2][0])==='a'?[4,2]:[0,-1];
    if (($one===$particle)===($two===$particle) || ($one===$particle?$two:$one)[1]<1) return null;
    return [$answer[1],$answer[2]];
}

function stemStudioRecoverDecay(array &$q): bool {
    if (!stemStudioDecayNeedsReview($q) || !empty($q['approved']) ||
        !is_int($q['points']??null) || $q['points']<1 || $q['points']>9998 ||
        array_intersect_key($q,array_flip(['parts','rubric','pin','diagram','figure','variants','table','tableCells',
            'bestOf','qid','blankanswer','number','equation','expression','hintNotes']))) return false;
    foreach (array_keys($q) as $field) if (preg_match('/^(?:correct|wrong)\d*$/D',$field)) return false;
    $key=$q['referenceKey']??null;
    $pair=is_string($key) && mb_strlen($key)<=100 && mb_strlen($q['prompt'])<=2000 ?
        stemStudioDecayPair($q['prompt'],$key) : null;
    if ($pair) {
        $q['type']='multipart';
        // Written fields allow equivalent keyboard and typeset notation.
        $q['parts']=[
            ['type'=>'essay','prompt'=>_('Missing particle or nucleus'),'referenceKey'=>$pair[0],'points'=>$q['points']/2],
            ['type'=>'essay','prompt'=>_('Type of decay'),'referenceKey'=>$pair[1],'points'=>$q['points']/2]
        ];
        $notice=_('Check both written answers, the accepted notation and the points for each part before assigning.');
    } else {
        $notice=_('Check the missing term and the type of decay. The two answers could not be separated safely.');
    }
    if (!str_contains($q['sourceWarning']??'',$notice))
        $q['sourceWarning']=trim(($q['sourceWarning']??'').' '.$notice);
    unset($q['answerCheck'],$q['answerSeal'],$q['sourceCheck']);
    stemStudioUpdateVerification($q);
    return $pair!==null;
}
