<?php
// The logged cases whose "after" can be taken as right: a fix that was added to
// an assessment as proposed, or a teacher's own added edit, and neither changed
// since. Accepting alone confirms nothing: the card can still be edited or
// removed before it is added.
function correctionTruth(string $dir): array {
    if (!is_dir("$dir/cases")) throw new InvalidArgumentException("No cases folder in $dir");
    $cases=[];
    foreach (glob("$dir/cases/*.json")?:[] as $path) {
        $case=json_decode((string)file_get_contents($path),true,64);
        if (!is_array($case) || !is_array($case['after']??null) || !is_array($case['before']??null)) continue;
        $confirmed=!isset($case['superseded']) && (($case['kind']??null)==='manual' ||
            (($case['kind']??null)==='fix' && ($case['decision']??null)==='accepted' && isset($case['published'])));
        if ($confirmed) $cases[]=$case;
    }
    usort($cases,static fn($a,$b)=>[$a['created']??0,$a['id']??'']<=>[$b['created']??0,$b['id']??'']);
    return $cases;
}

// Figures a card uses that exist only as server-made files.
function correctionFigureIds(array $item): array {
    $ids=[];
    array_walk_recursive($item,static function ($value) use (&$ids) {
        if (is_string($value) && preg_match('/^studio-[a-f0-9]{64}$/D',$value)) $ids[$value]=true;
    });
    return array_keys($ids);
}
