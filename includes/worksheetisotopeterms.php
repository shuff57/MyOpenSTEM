<?php
require_once __DIR__.'/worksheetisotope.php';
require_once __DIR__.'/worksheetresponseplan.php';
require_once __DIR__.'/worksheetparticlecounts.php';

// Read the nuclides from the shared prompt. Require explicit atomic and
// mass numbers for every symbol and one consistent element across the list.
function stemStudioIsotopeTermFacts(string $prompt): ?array {
    $text=preg_replace('/\s+/u',' ',trim($prompt));
    if (!$text || !preg_match('/^(?:Complete the following: )?(?:Here are |These are |Consider (?:the following )?)?'.
        '(?:(two|three|four|five|six|[2-6]) )?isotopes of (?:an|the same|one) element: (.+)$/iD',$text,$m)) return null;
    $tokens=preg_split('/(?:, ?(?:and )?| (?:and )?)/i',rtrim($m[2],'.'));
    $count=count($tokens);
    $numbers=['two'=>2,'three'=>3,'four'=>4,'five'=>5,'six'=>6];
    if ($count<2 || $count>6 || ($m[1]!=='' && ($numbers[strtolower($m[1])]??(int)$m[1])!==$count)) return null;
    $element=null;
    $masses=[];
    foreach ($tokens as $token) {
        $atom=stemStudioIsotopeKey($token);
        if (!$atom || $atom['style']!=='superscript' || $atom['number']===null || $atom['charge']!=='' ||
            ($element && $atom['element']!==$element) || in_array($atom['mass'],$masses,true)) return null;
        $element=$atom['element'];
        $masses[]=$atom['mass'];
    }
    return [$element,$masses];
}

// Only neutral wording permits interchangeable terms. A request for a name,
// symbol, exact spelling or word-bank answer must keep its original grading.
function stemStudioIsotopeTermAlternates(array $q): array {
    $layout=$q['responseLayout']??null;
    $parts=$q['parts']??null;
    if (($q['worksheetImport']??null)!==true || ($q['type']??null)!=='multipart' ||
        !empty($q['approved']) || !empty($q['verified']) || !empty($q['answerVerified']) ||
        array_intersect(array_keys($q),['qid','variants','pin','bestOf','rubric','answerSeal','answerCheck',
            'diagram','figure','sourceDetached','referenceKey','wordBank','table','directions']) ||
        !is_string($q['prompt']??null) || !is_string($q['sourceWarning']??'') ||
        ($q['sourceCheck']['version']??null)!==1 || !empty($q['sourceCheck']['panelReview']) ||
        !is_string($q['sourceCheck']['pageHash']??null) || !preg_match('/^[a-f0-9]{64}$/D',$q['sourceCheck']['pageHash']) ||
        !is_array($parts) || !array_is_list($parts) || count($parts)<2 || count($parts)>12 ||
        ($layout['owner']??null)!==0 || ($layout['figureBox']??null)!==[] ||
        stemStudioResponseSpaces($q)!==[] || !($facts=stemStudioIsotopeTermFacts($q['prompt']))) return [];

    [$element,$masses]=$facts;
    $aliases=$seen=[];
    foreach ($parts as $i=>$part) {
        if (!is_array($part) || !is_string($part['prompt']??null)) return [];
        $prompt=preg_replace('/^(?:[a-z]|\d{1,2})[.)] */i','',trim($part['prompt']));
        $kind=$layout['fields'][$i]['kind']??null;
        // Leave separate counting questions and their response layout alone.
        if (in_array($kind,['value','written'],true) && in_array($part['type']??null,['essay','number'],true) &&
            preg_match('/^How many protons and neutrons are in the (?:first|second|third|fourth|fifth|sixth) isotope\?'.
                '(?: (?:_{3,}|\[blank\])(?: \((?:protons|neutrons)\))?)?$/iD',$prompt)) continue;
        if ($kind!=='label' || ($part['type']??null)!=='string' || !is_string($part['blankanswer']??null) ||
            array_diff(array_keys($part),['type','prompt','points','blankanswer','blankalt1','blankalt2','casesensitive']) ||
            !empty($part['casesensitive']) || ($part['blankalt1']??'')!=='' || ($part['blankalt2']??'')!=='') return [];
        $answer=trim($part['blankanswer']);
        if (preg_match('/^(?:The element is|Identify the element|What is the element)[:?]? _{3,}\.?$/iD',$prompt)) {
            $term='element';
            if ($answer===$element['symbol']) $options=[$element['name']];
            elseif (strcasecmp($answer,$element['name'])===0) {
                // A case-insensitive two-letter key could also accept a formula (Co vs CO).
                $options=strlen($element['symbol'])===1?[$element['symbol']]:[];
            } else return [];
        } elseif (preg_match('/^(?:The )?number ([1-9]\d{0,2}) (?:refers to|represents) (?:the )?_{3,}\.?$/iD',$prompt,$m)) {
            // A value printed as both a mass and an atomic number is ambiguous.
            if ((int)$m[1]!==$element['number'] || in_array($element['number'],$masses,true)) return [];
            $term='atomic';
            $options=['atomic number','number of protons'];
        } elseif (preg_match('/^(?:The )?numbers (.+) (?:refer to|represent) (?:the )?_{3,}\.?$/iD',$prompt,$m)) {
            if (preg_split('/(?:, ?(?:and )?| and )/i',$m[1])!==array_map('strval',$masses)) return [];
            $term='mass';
            $options=['mass numbers','numbers of nucleons','numbers of protons plus neutrons'];
        } else return [];
        if (isset($seen[$term])) return [];
        $seen[$term]=true;
        if ($term!=='element') {
            $current=array_search(strtolower($answer),$options,true);
            if ($current===false) return [];
            unset($options[$current]);
        }
        if ($options) $aliases[$i]=array_values($options);
    }
    return $aliases;
}

function stemStudioFreshIsotopeTerms(array $draft): array {
    if (!empty($draft['published']) || isset($draft['sourceLinks'])) return $draft;
    foreach ($draft['questions'] as $i=>$q) {
        if ($count=stemStudioFreshParticleCount($q)) {
            $draft['questions'][$i]=$count;
            continue;
        }
        if (!($aliases=stemStudioIsotopeTermAlternates($q))) continue;
        foreach ($aliases as $index=>$words) {
            foreach ($words as $j=>$word) $q['parts'][$index]['blankalt'.($j+1)]=$word;
        }
        stemStudioHoldResponseLayout($q,_('Alternate isotope answers added. Check the names and numbers before approving.'));
        $draft['questions'][$i]=$q;
    }
    return $draft;
}
