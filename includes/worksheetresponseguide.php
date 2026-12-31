<?php
require_once __DIR__.'/worksheetfieldkeys.php';
require_once __DIR__.'/worksheetdrawingresponse.php';

// A guide verifies what the teacher will see, not the student's work.
// Keep the entire contract small enough to verify in one piece. Additional
// grading rules, bank items and teacher-edited questions are out of scope.
function stemStudioGuideFields(array $q): ?array {
    if (($q['worksheetImport']??false)!==true || !is_int($q['sourcePage']??null) || $q['sourcePage']<1 ||
        !is_int($q['points']??null) || $q['points']<1 || $q['points']>9998 ||
        !is_string($q['prompt']??null) || !trim($q['prompt']) || strlen($q['prompt'])>3200 ||
        !is_string($q['title']??null) || !trim($q['title']) ||
        array_diff(array_keys($q),['title','sourcePage','sourceLabel','sourceCheck','sourceWarning','worksheetImport',
            'answerSeal','answerCheck','answerVerified','verification','verified','approved','type','prompt','diagram',
            'points','referenceKey','sketch','parts','responseLayout','blankanswer','blankalt1','blankalt2','table']))
        return null;
    if (isset($q['diagram']) && (!is_string($q['diagram']['id']??null) ||
        !preg_match('/^studio-[0-9a-f]{64}$/D',$q['diagram']['id']) ||
        !is_string($q['diagram']['alt']??null) || !trim($q['diagram']['alt']))) return null;
    if (($q['type']??null)==='table') return stemStudioGuideExamples($q);
    $multi=($q['type']??null)==='multipart';
    if (isset($q['table']) || $multi!==isset($q['parts']) ||
        ($multi && array_intersect(array_keys($q),['blankanswer','blankalt1','blankalt2','sketch','referenceKey']))) return null;
    $parts=$multi?$q['parts']:[$q];
    if (!is_array($parts) || !array_is_list($parts) || count($parts)<($multi?2:1) || count($parts)>20) return null;
    $layout=$q['responseLayout']??null;
    if ($layout!==null && (!is_array($layout) || ($layout['owner']??null)!==0 ||
        !is_array($layout['fields']??null) || !array_is_list($layout['fields']) ||
        count($layout['fields'])!==count($parts) || ($spaces=stemStudioResponseSpaces($q))===null ||
        ($spaces && (isset($q['diagram']['source']) || !isset($layout['cropId']) ||
            $layout['cropId']!==stemStudioResponseCropId($q))))) return null;
    $fields=[];
    foreach ($parts as $i=>$part) {
        if (!is_array($part) || !is_string($part['prompt']??null) || !trim($part['prompt']) ||
            (!is_int($part['points']??null) && !is_float($part['points']??null)) ||
            !is_finite($part['points']) || $part['points']<=0) return null;
        $type=$part['type']??null;
        $allowed=match ($type) {
            'essay'=>['referenceKey','sketch'],
            'string'=>['blankanswer','blankalt1','blankalt2','casesensitive'],
            'number'=>['number','tolerance'],
            default=>null
        };
        if (!$allowed || ($multi && array_diff(array_keys($part),['type','prompt','points',...$allowed])) ||
            (!$multi && array_diff(array_intersect(array_keys($q),
                ['blankanswer','blankalt1','blankalt2','sketch','referenceKey']),$allowed))) return null;
        $kind=$layout['fields'][$i]['kind']??null;
        $answer=$part[$allowed[0]]??null;
        if (!stemStudioFieldAnswer($answer) || mb_strlen($answer)>2000 ||
            ($layout!==null && !in_array($kind,['written','value','label','drawing'],true))) return null;
        $alternates=[];
        if ($type==='number') {
            if ($kind!=='value' || ($part['tolerance']??null)!=='0' || !stemStudioLosslessNumber($answer)) return null;
        } elseif ($type==='string') {
            if ($kind!=='label') return null;
            if (array_key_exists('casesensitive',$part) && ($part['casesensitive']!=='1' ||
                empty($spaces[$i+1]) || !preg_match('/\bsymbol\b/iu',$part['prompt']) ||
                !preg_match('/^[A-Z][a-z]?$/D',$answer) || !empty($part['blankalt1']) || !empty($part['blankalt2'])))
                return null;
            foreach (['blankalt1','blankalt2'] as $key) {
                if (!isset($part[$key]) || $part[$key]==='') continue;
                if (!stemStudioFieldAnswer($part[$key])) return null;
                $alternates[]=$part[$key];
            }
        } elseif ($kind==='drawing') {
            if (($part['sketch']??null)!==['mode'=>'freehand'] || !stemStudioStudentDrawing($part['prompt'])) return null;
            $type='sketch';
        } elseif (isset($part['sketch'])) return null;
        $fields[]=['field'=>$i+1,'task'=>$multi?$part['prompt']:'','format'=>$type,
            'points'=>$part['points'],'answer'=>$answer,'alternates'=>$alternates];
        if (isset($part['casesensitive'])) $fields[$i]['caseSensitive']=true;
        // The original positions are evidence for a reader. These mixed
        // responses have no student overlay pins to collide or misplace.
        if (isset($spaces[$i+1])) $fields[$i]['pageBox']=$spaces[$i+1];
    }
    if (abs(array_sum(array_column($fields,'points'))-$q['points'])>1e-8) return null;
    return $fields;
}

// An example is a reference for a person. Check each row/column
// explicitly, and require written grading even after export and reload.
function stemStudioGuideExamples(array $q): ?array {
    $rows=$q['table']['rows']??null;
    if (array_intersect(array_keys($q),['parts','referenceKey','sketch','blankanswer','blankalt1','blankalt2','responseLayout']) ||
        !is_array($rows) || !array_is_list($rows) || count($rows)!==2 ||
        !is_array($rows[0]) || !is_array($rows[1]) || !array_is_list($rows[0]) || !array_is_list($rows[1]) ||
        count($rows[0])!==count($rows[1]) || count($rows[0])<3 || count($rows[0])>17 ||
        !is_string($rows[1][0]) || !preg_match('/^examples?\h*:?$/iD',trim($rows[1][0])) ||
        !preg_match('/\b(?:give|write|supply|name|provide|list)\h+(?:an?|one)\h+example\b/iu',$q['prompt'])) return null;
    $out=[];
    foreach ($rows[1] as $i=>$cell) {
        if (!$i) continue;
        $name=$rows[0][$i];
        if (!is_string($name) || !trim($name) || !is_array($cell) ||
            array_diff(array_keys($cell),['answer','grading']) || ($cell['grading']??'written')!=='written' ||
            !stemStudioFieldAnswer($cell['answer']??null)) return null;
        $out[]=['field'=>$i,'task'=>$rows[1][0].' / '.$name,'format'=>'example','row'=>1,'column'=>$i+1,
            'answer'=>$cell['answer'],'alternates'=>[]];
    }
    return $out;
}

function stemStudioGuideReceipt(array $q): bool {
    if (($q['answerCheck']??null)!=='response-guide' || !is_string($q['answerSeal']??null) ||
        !stemStudioPageConfirmed($q) || array_diff(array_keys($q['sourceCheck']),['version','pageHash']) ||
        ($seal=stemStudioAnswerSeal($q))===null || !hash_equals($seal,$q['answerSeal']) ||
        !stemStudioGuideFields($q)) return false;
    if ($q['type']==='table') {
        foreach ($q['table']['rows'][1] as $col=>$cell)
            if ($col && ($cell['grading']??null)!=='written') return false;
    }
    return true;
}

// Only a fully written answer can include work, units and explanations
// in the response itself. Never excuse a short, automatically graded box.
function stemStudioWrittenGuide(array $q): bool {
    foreach ($q['parts']??[$q] as $part) if (($part['type']??null)!=='essay') return false;
    return true;
}
