<?php
// A short table can be the first written part of a larger exercise.
// Link only explicit blanks on a fresh trace. Leave unaligned references,
// printed shares, teacher edits and unmarked whitespace alone.
function stemStudioLinkTablePart(array &$q,array $nodes): void {
    if (($q['type']??'')!=='multipart' || !isset($q['parts'][1]) || count($nodes)!==count($q['parts']) ||
        !empty($q['sourceWarning']) || !empty($q['approved']) || !empty($q['verified']) ||
        array_intersect_key($q,array_flip(['diagram','sharedResponses','responseLayout','bestOf','qid','referenceKey','sourceCheck'])) ||
        stemStudioTracePrintedShares($nodes)!==[] || !str_contains($q['parts'][0]['prompt'],'|') ||
        !stemStudioWholeSharedTable($q['prompt']) ||
        preg_match(STEM_STUDIO_BLANK,$q['prompt'])) return;
    foreach ($q['parts'] as $i=>$part) {
        if ($part['type']!=='essay' || isset($nodes[$i]['kind']['Multipart']) ||
            ($i && str_contains($part['prompt'],'|'))) return;
    }
    $first=$q['parts'][0];
    $directions=$q['prompt']."\n".implode("\n",array_column(array_slice($q['parts'],1),'prompt'));
    if (isset($first['rubric']) ||
        preg_match('/\b(?:parts?\h+[(]?(?:\d+|[a-z]|[ivx]+)\b|response [a-z]|skip|optional|omit|only|leave|ignore|except|shaded|every other|'.
            'bonus|points?|marks?|choose|credit|do not|example|teacher|workspace|alternate|ungraded|unmarked|exclude|excluded|rows?|columns?|graded|score|grading)\b/iu',
            $q['prompt']."\n".implode("\n",array_column($q['parts'],'prompt')))) return;
    $table=stemStudioPromptTable($first['prompt'],2,13-count($q['parts']));
    if (!$table || $table['directions']!=='' || empty($table['rows'][0]) ||
        !stemStudioGridData($table['rows'])) return;
    $rows=$table['rows'];
    $header=$rows[0];
    if (in_array('',$header,true)) return;
    $reference=trim($first['referenceKey']??'');
    if ($reference!=='') {
        $answers=stemStudioSharedParticleCounts($rows,$reference);
        if (!$answers || stemStudioAtomicNeutrality($directions,false)===null || preg_match('/\b(?:ions?|ionized|charged|charge|cations?|anions?)\b/iu',$directions)) return;
    }
    $fields=$names=[];
    $count=count($table['blanks']);
    $share=(int)round($first['points']*100);
    if ($share<$count || $count+count($q['parts'])-1>studioMultipartPartLimit($q)) return;
    foreach ($table['blanks'] as $i=>[$r,$c]) {
        if ($rows[$r][$c]!=='___' || $header[$c]==='' || !array_diff($table['rows'][$r],['___'])) return;
        $name='Response '.chr(65+$i);
        $names[]=$name;
        $rows[$r][$c]='('.$name.')';
        $fields[$i]=['type'=>'essay','prompt'=>$name.'. '.sprintf(_('Row %d, %s'),$r,$header[$c]),
            'points'=>(intdiv($share,$count)+($i<$share%$count?1:0))/100];
        if (isset($answers)) $fields[$i]['referenceKey']=$answers[$r][$c];
    }
    $text=$q['prompt']."\n".implode("\n",array_map(static fn($row)=>implode(' | ',$row),$rows));
    if (mb_strlen($text)>2000 || preg_match(STEM_STUDIO_BLANK,$text)) return;
    if ($reference!=='') $q['referenceKey']=$reference;
    $q['prompt']=$text;
    $q['parts']=array_merge($fields,array_slice($q['parts'],1));
    $q['sharedResponses']=$names;
    stemStudioHoldResponseLayout($q,_('Check each response against its row and column. The table shares this question with the following written work.'));
    stemStudioHoldPrintedCredit($q);
}

// A first-part split changes the number of graded positions. Accept a
// whole-table instruction, optionally followed by a separate writing task.
// Introductory links can be retained, but free-form conditions cannot.
function stemStudioWholeSharedTable(string $prompt): bool {
    $lines=preg_split('/\R/u',trim($prompt),-1,PREG_SPLIT_NO_EMPTY);
    $command=trim(array_pop($lines)??'');
    if (!preg_match('/^(?:complete|fill in|fill out) (?:the |this |the following )?(?:table|chart|grid)'.
        '(?:[.] answer the question(?: below)?| and (?:give a definition|(?:the )?sentences below'.
        '(?: about isotopes of [a-z]+)?))?[.:]?$/iuD',$command)) return false;
    $reading=false;
    foreach ($lines as $line) {
        $line=trim($line);
        if (preg_match('/^questions?[.:]?$/iD',$line)) continue;
        if (preg_match('/^(?:look at|read|see)[.:]?$/iD',$line)) continue;
        if (preg_match('/^https?:\/\/\S+$/iD',$line)) {
            $reading=true;
            continue;
        }
        if (!$reading || !preg_match('/^to revise this topic(?:\h*[-–—]\h*pages \d+\h*-\h*\d+ are most relevant)?[.]?$/iuD',$line))
            return false;
    }
    return true;
}

// A private key may name each isotope and its counts in a different order
// from the question. Keep its neutrality assumption visible to the teacher.
// Require every count, including zero, to agree with the printed Z and A.
function stemStudioSharedParticleCounts(array $rows,string $reference): ?array {
    $columns=array_map('stemStudioAtomicColumn',$rows[0]);
    if (count($columns)!==6 || array_diff(['name','z','a','p','n','e'],$columns)) return null;
    $index=array_flip($columns);
    $lines=preg_split('/\R/u',$reference);
    if (count($lines)!==count($rows) || !preg_match('/^for neutral atoms:$/iD',array_shift($lines))) return null;
    $keys=[];
    foreach ($lines as $line) {
        if (!preg_match('/^([a-z]+-[1-9]\d{0,2}):\h+(.+)$/iD',$line,$m)) return null;
        $id=strtolower($m[1]);
        if (isset($keys[$id])) return null;
        foreach (preg_split('/,\h*/u',$m[2]) as $entry) {
            if (!preg_match('/^(0|[1-9]\d{0,2})\h+(protons?|neutrons?|electrons?)$/iD',$entry,$match)) return null;
            $kind=stemStudioAtomicColumn($match[2]);
            if (isset($keys[$id][$kind])) return null;
            $keys[$id][$kind]=$match[1];
        }
    }
    $answers=[];
    foreach (array_slice($rows,1,null,true) as $r=>$row) {
        $name=strtolower($row[$index['name']]);
        $z=$row[$index['z']];
        $mass=$row[$index['a']];
        $id=$name.'-'.$mass;
        if (!isset($keys[$id]) || !($element=stemStudioLetteredElement($name)) ||
            (string)$element['number']!==$z || (int)$mass<(int)$z) return null;
        foreach (['p'=>$z,'n'=>(string)($mass-$z),'e'=>$z] as $kind=>$value) {
            $c=$index[$kind];
            if ($row[$c]!=='___' || ($keys[$id][$kind]??null)!==$value) return null;
            $answers[$r][$c]=$value;
        }
        unset($keys[$id]);
    }
    return $keys?null:$answers;
}
