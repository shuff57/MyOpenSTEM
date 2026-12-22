<?php
// Reader evidence and printed references used by both the inventory
// worker and the independent review. Neither needs a loaded course.
// Normalize a copy for the review only. Keep the actual solution intact.
function stemStudioEvidenceText($value): string {
    if (!is_string($value)) return '';
    $text=strtr($value,['’'=>"'",'‘'=>"'",'*'=>'',"\x60"=>'']);
    return trim(preg_replace(['/\p{Cf}/u','/[\s\p{Z}]+/u'],['',' '],$text)??'');
}

// Only a named graphic identifies a source reference.
// Match short printed tags as whole tokens. Do not read "a graph" or the
// first digit of a scale (e.g. 1.5 or 1:10) as a graphic identifier.
const STEM_STUDIO_GRAPHIC_TAG = '\b(?i:(?:dot|line|bar|scatter|pie|food) )?(?<kind>(?i:panel|figure|fig\.?|diagram|image|drawing|chart|plot|graph|map|table|'.
    'circuit|apparatus|instrument|probe|scale|gauge|meter|thermometer|web|model|tank|station))\h+'.
    '(?<tag>[A-Z]{1,3}\d{0,3}|\d{1,3}[A-Za-z]?)(?![\pL\pN_-]|[.:]\d)';

// Only a fresh, named reading task can trigger this review. Keep comparison
// questions eligible for a shared picture. Do not infer missing diagrams
// from a letter, an ordinary story problem, or a drawing the learner makes.
function stemStudioInventoryGraphicDemand(array $q): ?array {
    $text=stemStudioEvidenceText($q['prompt']??null);
    foreach ($q['parts']??[] as $part) $text.=' '.stemStudioEvidenceText($part['prompt']??null);
    if (preg_match('~^(?:(?:first|then|next|now),? )?(?:draw|sketch|construct|create|plot|make your own)\b|\b(?:you (?:will |are (?:going )?to |must |should |can )?(?:draw|make|plot|sketch|construct|create)|you drew|you made|you plotted|to be drawn|'.
        'you constructed|your own|from memory|suppose|imagine)\b|\||\b(?:of |where )?(?:[yf]|f\(x\)) *= *[^_ ]~iu',$text)) return null;
    $tag=STEM_STUDIO_GRAPHIC_TAG;
    $direct='(?i:\b(?:read|use|using|study|consult|observe|inspect|examine|refer to|see|look at|trace|'.
        'from|according to|shown in|shown on|displayed on|read the (?:red )?(?:index|mark|value|reading) on) '.
        '(?:the )?(?:(?:given|printed|supplied|shared) )?)';
    $plural='(?i:(?:(?:food|dot|line|bar|scatter|pie) )?(?:panels|figures|diagrams|graphs|charts|plots|webs|circuits)) '.
        '[A-Z0-9]{1,4}(?:, | and )[A-Z0-9]{1,4}\b';
    if (preg_match('~'.$direct.$plural.'~u',$text)) return ['shared'=>true];
    if (!preg_match('~'.$direct.$tag.'~u',$text,$m)) {
        // “Meter R ... Reading: ___ cm” is different from “Meter R reads
        // 12 cm”. A supplied measurement can make the problem self-contained.
        if (!preg_match('~'.$tag.'~u',$text,$m) ||
            !preg_match('/^(?:gauge|instrument|meter|scale|probe|thermometer)$/iD',$m['kind']) ||
            !preg_match('/\b(?:read the (?:red )?(?:index|mark)|(?:reading|display) *: *_+)/iu',$text) ||
            preg_match('/\b(?:reads?|displays?|measures?|is|shows?) (?:a )?[+\-−]?\d/iu',$text)) return null;
    }
    $shared=preg_match_all('~'.$tag.'~u',$text)!==1 ||
        preg_match('/\b(?:shared|same (?:image|chart|graph|drawing|figure)|compare|both|between|versus)\b/iu',$text) ||
        preg_match('~'.$tag.'(?:\h*(?:[,/&+]|(?i:and|or|to|vs\.?)\b)\h*)[A-Z0-9]{1,4}\b~u',$text);
    return ['shared'=>(bool)$shared,'kind'=>strtolower($m['kind']),'tag'=>$m['tag']];
}

// Only a single, explicit citation can contradict a single requested
// source. A comparison can legitimately use other panels on the page.
function stemStudioFieldGraphicConflict(array $problem,string $report): bool {
    if (empty($problem['imageRequired']) || !is_array($problem['parts']??[])) return false;
    $text=stemStudioEvidenceText($problem['question']??null);
    foreach ($problem['parts']??[] as $part) $text.=' '.stemStudioEvidenceText($part);
    $tag=STEM_STUDIO_GRAPHIC_TAG;
    if (preg_match_all("~$tag~u",$text,$own)!==1 ||
        preg_match('~\b(?:compare|both|between|versus|panels|figures|diagrams|plots|graphs|charts)\b~iu',$text) ||
        preg_match('~'.$tag.'(?:\h*(?:[,/&+]|(?i:and|or|to|vs\.?)\b)\h*)[A-Z0-9]{1,4}\b~u',$text)) return false;
    $report=stemStudioEvidenceText($report);
    if (preg_match_all("~$tag~u",$report,$given)!==1 || $given['tag'][0]===$own['tag'][0] ||
        preg_match('~\b(?:distractor|example|previous|earlier|instead|unlike|rather than|incorrect|wrong|'.
            'repaired|corrected|before|initially|originally|would|could|if|except|not|never|options?|choices?)\b~iu',$report)) return false;
    if (strcasecmp($own['kind'][0],$given['kind'][0])!==0 &&
        !preg_match('~^(?:panel|figure|fig\.?)$~iD',$given['kind'][0])) return false;
    return (bool)preg_match('~(?:^(?i:in|on|from|using|according to|as shown in)|'.
        '\b(?i:is|are) (?i:shown|seen|marked|visible|plotted) (?i:in|on)) (?i:the )?'.$tag.'~u',$report);
}

// Compare explicit statements about the current card and the requested
// graphic only. Do not compare two unrelated givens on the source page.
function stemStudioPictureConflict(string $evidence): bool {
    $tag=STEM_STUDIO_GRAPHIC_TAG;
    $roles=[
        'card'=>'(?:(?:picture|graphic|image|diagram|figure) on (?:this|the) card|'.
            '(?:attached |student |rendered |cropped )?(?:card|image|picture|diagram|figure|crop))',
        'requested'=>'(?:printed |original |source )?(?:exercise|question|prompt|instruction|task|worksheet)'
    ];
    $claims=[];
    foreach (preg_split('/[.;] |,? (?:but|whereas|while) /iu',$evidence) as $sentence) {
        $sentence=rtrim(trim($sentence),'.');
        if (preg_match('~^(?i:(?:the )?(?:(?:other|second|first) )?required )'.$tag.
            '(?i: (?:is|remains) (?:still )?(?:absent|missing|omitted|not included))$~uD',$sentence)) return true;
        foreach ($roles as $role=>$noun) {
            if (preg_match('~^(?i:(?:the |this )?'.$noun.' (?:now |still )?'.
                '(?:is|uses|depicts|shows|names|requests|calls for|refers to|asks for|requires) (?:the )?)'.
                $tag.'$~uD',$sentence,$m)) $claims[$role][strtolower($m['kind'])][$m['tag']]=true;
        }
    }
    foreach ($claims['card']??[] as $kind=>$display) {
        $wanted=$claims['requested'][$kind]??[];
        if (count($display)===1 && count($wanted)===1 && $display!==$wanted) return true;
    }
    return false;
}
