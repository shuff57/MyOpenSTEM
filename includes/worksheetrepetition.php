<?php
// A decoding puzzle can repeat every earlier answer blank as a letter map.
// Removing those rows can lose the only link between the clues and the puzzle.
function stemStudioReviewRepeatedClues(array &$q): void {
    if (($q['worksheetImport']??null)!==true || ($q['type']??null)!=='essay' ||
        !empty($q['approved']) || !empty($q['parts']) || !empty($q['variants']) ||
        !is_string($q['prompt']??null)) return;

    $sections=preg_split('/\bdecode\b/iu',$q['prompt'],2);
    if (count($sections)!==2 || !preg_match('/\bnumbered\h+(?:blanks|spaces|letters)\b/iu',$sections[1])) return;
    $slot='~_+\h*\(\h*(\d{1,3})\b~u';
    if (preg_match_all($slot,$sections[1],$destinations)<2) return;
    $clues=[];
    foreach (preg_split('/\R/u',$sections[0]) as $line) {
        if (!preg_match('/^\h*(\d{1,3})[.)]\h+/u',$line,$row)) continue;
        if (preg_match_all($slot,$line,$positions) && array_intersect($positions[1],$destinations[1]))
            $clues[$row[1]]=true;
    }
    if (count($clues)<2) return;

    $notice=_('These blanks may repeat earlier answers. Keep the numbered clues available and check that the directions and key ask for the decoded message only.');
    if (!str_contains($q['sourceWarning']??'',$notice))
        $q['sourceWarning']=trim(($q['sourceWarning']??'').' '.$notice);
    unset($q['answerCheck'],$q['answerSeal'],$q['sourceCheck']);
    stemStudioUpdateVerification($q);
}

// Repeated keys on different images can hide a missing phase. Keep the
// original key visible to the teacher. A missing word alone cannot tell us
// which drawing needs a correction.
function stemStudioCheckPhaseKeys(array &$questions): void {
    $groups=[];
    foreach ($questions as $i=>$q) {
        if (empty($q['worksheetImport']) || ($q['type']??'')!=='essay' ||
            !is_string($q['diagram']['id']??null) || $q['diagram']['id']==='' ||
            !is_string($q['referenceKey']??null) || !is_string($q['prompt']??null) ||
            !preg_match('/\blabel\h+each\h+phase\h+of\h+the\h+moon\b/iu',$q['prompt'])) continue;
        $key=mb_strtolower(trim($q['referenceKey']," \n\r\t."));
        if (!preg_match('/^(?:(?:new|full) moon|(?:first|third|last) quarter|(?:waning|waxing) (?:crescent|gibbous))(?: moon)?$/D',$key)) continue;
        $group=serialize([$q['sourceLabel']??null,$q['sourcePage']??null,trim($q['prompt']),$key]);
        $groups[$group][$i]=$q['diagram']['id'];
    }
    foreach ($groups as $images) {
        if (count(array_unique($images))<2) continue;
        foreach ($images as $i=>$id) {
            $q=&$questions[$i];
            if (empty($q['approved'])) {
                $notice=_('Different moon pictures have the same phase as their answer. Compare both pictures with the word bank. Check which side is lit and whether a phase is missing.');
                if (!str_contains($q['sourceWarning']??'',$notice))
                    $q['sourceWarning']=trim(($q['sourceWarning']??'').' '.$notice);
                unset($q['answerCheck'],$q['sourceCheck'],$q['answerSeal']);
                stemStudioUpdateVerification($q);
            }
            unset($q);
        }
    }
}
