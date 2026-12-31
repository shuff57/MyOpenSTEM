<?php
require_once __DIR__.'/worksheetblanks.php';

// Keep the printed sentence intact as the shared prompt. The only ordering
// evidence is a complete semicolon-separated key, so require teacher review.
function stemStudioRecoverProseBlanks(array &$q): bool {
    if (($q['worksheetImport']??null)!==true || ($q['type']??null)!=='essay' || !empty($q['approved']) ||
        !is_int($q['points']??null) || $q['points']<1 || $q['points']>9998 ||
        !is_string($q['prompt']??null) || mb_strlen($q['prompt'])>2000 ||
        !is_string($q['referenceKey']??null) || mb_strlen($q['referenceKey'])>1500 ||
        !is_string($q['sourceWarning']??'') ||
        array_intersect_key($q,array_flip(['diagram','figure','parts','rubric','variants','table','tableCells',
            'pin','bestOf','qid','hintNotes','number','tolerance','units','sigfigs','expression','equation',
            'blankanswer','blankalt1','blankalt2','casesensitive']))) return false;
    foreach (array_keys($q) as $field) if (preg_match('/^(?:correct|wrong)\d*$/D',$field)) return false;

    // Allow line wrapping, including a line break just after a blank. Exclude
    // lists, labelled fields, equations, work spaces and optional responses.
    $prompt=preg_replace('/\s+/u',' ',trim($q['prompt']));
    if (!preg_match('/^(?:Directions?: )?Fill in the blanks(?: to complete [\p{L} ,\x27’-]{1,300})?[.:] (.+)\.$/iuD',$prompt,$m) ||
        preg_match('/\b(?:choose|select|circle|pick|any|only|either|optional|bonus|credit|points?|marks?|word bank|'.
            'explain|justify|draw|sketch|show your work|at least|complete (?:one|two|three|four|five) of)\b/iu',$prompt) ||
        preg_match('/(?<!, )\bor\b/iu',$prompt)) return false;
    $fragments=preg_split(STEM_STUDIO_BLANK,$m[1]);
    $count=count($fragments)-1;
    if ($count<2 || $count>12 || !preg_match('/^\p{L}/u',$fragments[0])) return false;
    foreach ($fragments as $i=>$fragment) {
        if (!preg_match('/^[\p{L} ,\x27’-]*$/uD',$fragment) ||
            ($i>0 && $fragment!=='' && !preg_match('/^[ ,]/',$fragment)) ||
            ($i<$count && !str_ends_with($fragment,' '))) return false;
        if ($i<$count && !preg_match('/\b(?!(?:and|or)\b)\p{L}{2,}/iu',$fragment)) return false;
    }

    $terms=explode(';',$q['referenceKey']);
    if (count($terms)!==$count) return false;
    $parts=$seen=[];
    $cents=100*$q['points'];
    foreach ($terms as $i=>$term) {
        $answer=trim($term," \t");
        $key=mb_strtolower($answer);
        if (isset($seen[$key]) || mb_strlen($answer)>80 ||
            !preg_match('/^\p{L}+(?:[ \x27’-]\p{L}+){0,3}$/uD',$answer) ||
            preg_match('/\b(?:or|and|accept|either|also|answers?|alternatives?|unknown|varies|blank|none|review|missing)\b/iu',$answer)) return false;
        $seen[$key]=true;
        $parts[]=['type'=>'string','prompt'=>sprintf(_('Blank %d ___'),$i+1),'blankanswer'=>$answer,
            'points'=>(intdiv($cents,$count)+($i<$cents%$count?1:0))/100];
    }

    $old=_('Several worksheet blanks share one response field. Check which answers earn credit and split the field or approve it as written.');
    $notice=_('The answers were paired with the blanks in reading order. Check each match, accepted wording and point value before approving.');
    $warning=trim(str_replace($old,'',$q['sourceWarning']??''));
    if (!str_contains($warning,$notice)) $warning=trim($warning.' '.$notice);
    if (mb_strlen($warning)>500) return false;
    $q['type']='multipart';
    $q['parts']=$parts;
    $q['sourceWarning']=$warning;
    unset($q['answerCheck'],$q['answerSeal'],$q['sourceCheck']);
    stemStudioUpdateVerification($q);
    return true;
}
