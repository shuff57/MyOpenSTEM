<?php
// Fresh page inventories only. An alternate is a spelling for the same
// named component, never evidence for an arrow, a position or a solution.
// Broader classroom choices stay in the teacher's microscope review panel.
// https://www.isu.edu/biology/biolab/instructor-training/technology/microscopes/
// https://pressbooks.hcfl.edu/microlabmanual/chapter/exercise-4-the-light-microscope/
// The student-visible task, not a title or an upload name.
function stemStudioMicroscopeCaption(string $prompt): bool {
    return (bool)preg_match('/^(?:(?:label|identify|name) (?:the )?)?(?:(?:parts|structures|components) of (?:a |the )?'.
        '(?:compound |light )?microscope|(?:compound |light )?microscope (?:parts|structures|components))'.
        '(?: worksheet| diagram)?[.!:]?$/iD',trim($prompt));
}

// $keys are lower-case primary answers, one per position. Returns up to two
// other names for a position when no other position could mean the same part.
function stemStudioMicroscopeTermSet(array $keys): array {
    // Keep singular/plural distinctions. Another related label (e.g. a
    // separate high-power objective) makes that family a teacher decision.
    $families=[
        '/\b(?:oculars?|eyepieces?)\b(?! tubes?\b)/'=>[['ocular lens','eyepiece'],['ocular lenses','eyepieces']],
        '/\b(?:ocular|eyepiece) tubes?\b/'=>[['ocular tube','eyepiece tube']],
        '/\bobjectives?\b/'=>[['objective lens','objective'],['objective lenses','objectives']],
        '/\b(?:nosepiece|turret)\b/'=>[['revolving nosepiece','nosepiece','turret']],
        '/\bcoarse\b/'=>[['coarse adjustment knob','coarse focus knob']],
        '/\bfine\b/'=>[['fine adjustment knob','fine focus knob']],
        '/\bslides?\b/'=>[['microscope slide','slide']],
        '/\b(?:illuminator|light source|lamp|mirror)\b/'=>[['illuminator','light source','lamp']],
        '/\bswitch\b/'=>[['power switch','on/off switch']],
    ];
    $alternates=[];
    foreach ($families as $pattern=>$groups) {
        $matches=preg_grep($pattern,$keys);
        if (count($matches)!==1) continue;
        $index=array_key_first($matches);
        foreach ($groups as $names)
            if (in_array($keys[$index],$names,true))
                $alternates[$index]=array_slice(array_values(array_diff($names,[$keys[$index]])),0,2);
    }
    return $alternates;
}

function stemStudioMicroscopeLabelAlternates(array $q): array {
    $parts=$q['parts']??null;
    $layout=$q['responseLayout']??null;
    if (($q['worksheetImport']??null)!==true || ($q['type']??null)!=='multipart' ||
        !empty($q['approved']) || !empty($q['verified']) || !empty($q['answerVerified']) ||
        array_intersect(array_keys($q),['qid','variants','pin','bestOf','rubric','answerSeal','answerCheck','sourceDetached']) ||
        !is_array($parts) || !array_is_list($parts) || count($parts)<2 || count($parts)>26 ||
        !is_string($q['prompt']??null) || !is_string($q['sourceWarning']??'') ||
        !stemStudioMicroscopeCaption($q['prompt']) ||
        !is_array($q['diagram']??null) || array_diff(array_keys($q['diagram']),['id','alt','kind','pdfObjects']) ||
        ($q['diagram']['kind']??'static-image')!=='static-image' || !stemStudioResponseCropId($q) ||
        ($layout['owner']??null)!==0 || !stemStudioSourceRect($layout['figureBox']??null) ||
        stemStudioResponseSpaces($q)===null) return [];

    $labels=$keys=[];
    foreach ($parts as $i=>$part) {
        if (($layout['fields'][$i]['kind']??null)!=='label' || ($part['type']??null)!=='string' ||
            array_diff(array_keys($part),['prompt','type','points','blankanswer','blankalt1','blankalt2','casesensitive']) ||
            !empty($part['casesensitive']) || ($part['blankalt1']??'')!=='' || ($part['blankalt2']??'')!=='' ||
            !is_string($part['prompt']??null) || !is_string($part['blankanswer']??null) ||
            !preg_match('/^(?:(?:label |#)?([a-z]|[1-9]\d?)|(left|right) (?:blank|box|label), '.
                '(first|second|third|[a-z-]+th) from top)[.):]?\h*___$/iD',trim($part['prompt']),$m)) return [];
        $marker=strtolower($m[1]!==''?$m[1]:$m[2].' '.$m[3]);
        $key=strtolower(trim(preg_replace('/ +/',' ',$part['blankanswer'])));
        if (!preg_match('/^[a-z]+(?:[ -][a-z]+)*$/D',$key) || !stemStudioFieldAnswer($key) ||
            preg_match('/\b(?:or|and|not|either|only|possibly|unclear|ambiguous)\b/',$key) ||
            isset($labels[$marker]) || in_array($key,$keys,true)) return [];
        $labels[$marker]=true;
        $keys[]=$key;
    }

    return stemStudioMicroscopeTermSet($keys);
}

function stemStudioFreshMicroscopeTerms(array $draft): array {
    if (!empty($draft['published']) || isset($draft['sourceLinks'])) return $draft;
    $images=[];
    foreach ($draft['questions'] as $q) {
        if ($id=stemStudioResponseCropId($q)) $images[$id]=1+($images[$id]??0);
    }
    foreach ($draft['questions'] as $i=>$q) {
        $id=stemStudioResponseCropId($q);
        if (!$id || $images[$id]!==1 || !($terms=stemStudioMicroscopeLabelAlternates($q))) continue;
        foreach ($terms as $index=>$names)
            foreach ($names as $n=>$name) $q['parts'][$index]['blankalt'.($n+1)]=$name;
        stemStudioHoldResponseLayout($q,_('Alternate microscope names added. Check each arrow, answer and alternate before approving.'));
        $draft['questions'][$i]=$q;
    }
    return $draft;
}
