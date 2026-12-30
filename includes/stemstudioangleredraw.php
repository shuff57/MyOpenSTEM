<?php
require_once __DIR__.'/worksheetanglecontext.php';
// The reader and editor need a name to redraw a ray. A total can disprove
// an answer even without a name. Both use the source audit's exact task.
function stemStudioAnglePrompt(string $prompt,bool $namedOnly=true): ?array {
    $task=stemStudioAngleTail($prompt,$letter);
    if (!$task || ($namedOnly && $letter===null)) return null;
    if ($task['prefix']==='') return [$letter,null];
    $prefix=stemStudioAnglePrefix($task['prefix']);
    $total=match ($prefix['kind']??null) {'right'=>90,'straight'=>180,'point'=>360,default=>null};
    if (!$total) return null;
    return $prefix['count']===null?[$letter,$total]:[$letter,$total,$prefix['count']];
}

// A separate written justification shares one angle figure. Return a
// parsing copy only. Keep the printed prompts, both keys and credit intact.
// Never treat the reason, a transcription of diagram labels, or a heading
// about another question as evidence for a geometric relationship.
function stemStudioReasonAnglePrompt(array $item): ?string {
    $layout=$item['responseLayout']??null;
    $parts=$item['parts']??null;
    if (($item['type']??null)!=='multipart' || !is_array($parts) || !array_is_list($parts) || count($parts)!==2 ||
        ($layout['owner']??null)!==0 || !is_array($layout['fields']??null) || count($layout['fields'])!==2 ||
        !is_string($item['prompt']??null) || !empty($item['referenceKey']) ||
        array_intersect(array_keys($item),['bestOf','variants','qid','pin'])) return null;
    foreach (['value','written'] as $i=>$kind) {
        $field=$layout['fields'][$i]??null;
        $part=$parts[$i];
        if (($field['kind']??null)!==$kind || ($field['box']??null)!==[] ||
            !is_string($part['prompt']??null) || !empty($part['pin']) || !empty($part['diagram']) ||
            !in_array($part['type']??null,$i?['essay']:['essay','number'],true)) return null;
    }
    $intro=trim($item['prompt']);
    if ($intro!==_('Complete each part.') &&
        !preg_match('/^(?:the )?(?:diagram|figure) (?:is )?not (?:drawn accurately|(?:drawn )?to scale)\.?$/iuD',$intro)) return null;
    $value=trim($parts[0]['prompt']);
    $reason=trim($parts[1]['prompt']);
    foreach (['(i)'=>'(ii)','(a)'=>'(b)','a)'=>'b)','a.'=>'b.'] as $a=>$b) {
        if (!str_starts_with($value,$a)) continue;
        if (!str_starts_with($reason,$b)) return null;
        $value=ltrim(substr($value,strlen($a)));
        $reason=ltrim(substr($reason,strlen($b)));
        break;
    }
    if (!preg_match('/^(?:(?:give|state|write|provide) (?:a|the) reason(?: for your answer)?|'.
        'explain your answer|justify your answer)[.:]?(?:\s*(?:_{2,}|\[blank\]))?$/iuD',$reason)) return null;
    $value=preg_replace('/\bangle (?:marked|labelled|labeled) ([a-z])\b/iu','angle $1',$value);
    $task=stemStudioAnglePrompt($value);
    return $task && $task[1]===null && preg_match('/\bangle\b|∠/iu',$value)?$value:null;
}

// An explicit heading can disprove a candidate but cannot prove a key.
// Keep free-form rubrics and answers outside the single-value parser.
function stemStudioAngleDirectionConflict(array $item): bool {
    // Even matching solver answers cannot contradict the editable fan.
    if (($item['type']??null)==='multipart') {
        try { stemStudioValidateGuidedAngle($item); }
        catch (InvalidArgumentException $error) { return true; }
        return false;
    }
    if (empty($item['worksheetImport']) || empty($item['diagram']['id']) || !empty($item['diagram']['source']) ||
        !empty($item['variants']) || !in_array($item['type']??null,['essay','number'],true) ||
        !is_string($item['prompt']??null)) return false;
    $prompt=trim(preg_replace('/\s+/u',' ',$item['prompt']));
    if (!preg_match(STEM_STUDIO_ANGLE_HEADING,$prompt,$prefix)) return false;
    if (preg_match(STEM_STUDIO_ANGLE_HEADING,substr($prompt,strlen($prefix[0])))) return true;
    $task=stemStudioAnglePrompt($prompt,false);
    if (!$task || !$task[1]) return false;
    [$letter,$total]=$task;
    // A marked blank may already print the degree sign beside the input.
    // Restrict this check to one scalar, never a number inside a solution.
    $hasKey=is_string($item['referenceKey']??null) &&
        preg_match('/^(?:(?:m?\s*∠\s*|angle\s+)?([a-z])\s*=\s*)?([+-]?(?:\d+(?:\.\d*)?|\.\d+))\s*(°|degrees?)?\.?$/iuD',
            str_replace('−','-',trim($item['referenceKey'])),$key) && (!empty($key[3]) || empty($item['units']));
    if ($hasKey && (($letter!==null && $key[1]!=='' && $key[1]!==$letter) || (float)$key[2]<=0 || (float)$key[2]>=$total)) return true;
    if ($item['type']!=='number' || !empty($item['units'])) return false;
    $value=$item['number']??null;
    return !is_numeric($value) || !is_finite((float)$value) || (float)$value<=0 || (float)$value>=$total ||
        ($hasKey && (float)$value!==(float)$key[2]);
}

// Only the guided editor owns this vertex. Ordinary geometry questions,
// including calculation and proof questions, retain their own grading rules.
function stemStudioCheckAngleRedraw(array $item): void {
    if (($item['type']??null)!=='multipart' && stemStudioAngleDirectionConflict($item))
        throw new InvalidArgumentException(_('Check the printed angle direction, letter and answer before assigning.'));
    stemStudioValidateGuidedAngle($item);
}

function stemStudioValidateGuidedAngle(array $item): void {
    $figure=$item['diagram']??null;
    if (empty($item['worksheetImport']) || ($figure['source']??null)!=='geometry-diagram') return;
    $raw=$figure['params']['diagram']??null;
    if (!is_string($raw) || !str_contains($raw,'worksheetAngle')) return;
    $drawing=json_decode($raw,true);
    $invalid=_('Check the angle drawing, printed values, unknown letter and answer before assigning.');
    if (!is_array($drawing)) throw new InvalidArgumentException($invalid);
    $nodes=$drawing['nodes']??null;
    if (!is_array($nodes) || !array_key_exists('worksheetAngle',$nodes)) return;
    $basis=null;
    if (($item['type']??null)==='multipart') {
        $prompt=stemStudioReasonAnglePrompt($item);
        if (!$prompt || !empty($item['figure']) || empty($figure['originalCrop']['id']) ||
            ($item['parts'][0]['type']??null)!=='number') throw new InvalidArgumentException($invalid);
        $basis=$item['sourceCheck']['angleBasis']??null;
        $item=['prompt'=>$prompt]+$item['parts'][0];
    }
    $type=$item['type']??null;
    if (!in_array($type,['essay','number'],true) || !empty($item['parts']) || !empty($item['variants']) ||
        !empty($item['figure']) || !empty($figure['labels']) || !empty($figure['markup']) ||
        !is_string($item['prompt']??null)) throw new InvalidArgumentException($invalid);
    $task=stemStudioAnglePrompt($item['prompt']);
    if (!$task) throw new InvalidArgumentException($invalid);
    [$letter,$condition]=$task;
    $key=null;
    if ($type==='number') {
        $number=$item['number']??null;
        if ((!is_string($number) && !is_int($number) && !is_float($number)) ||
            !preg_match('/^\d{1,3}(?:\.\d+)?$/D',trim((string)$number)) ||
            stemStudioText($item['units']??'',60)!=='') throw new InvalidArgumentException($invalid);
        $key=(float)$number;
    }
    $ref=$item['referenceKey']??'';
    if ($ref!=='') {
        if (!is_string($ref) || !preg_match('/^(?:([a-z])\s*=\s*)?(\d{1,3}(?:\.\d+)?)\s*(?:°|degrees?)\.?$/iuD',trim($ref),$m) ||
            ($m[1]!=='' && $m[1]!==$letter) || ($key!==null && $key!==(float)$m[2]))
            throw new InvalidArgumentException($invalid);
        $key=(float)$m[2];
    }

    // Independently measure the directed sectors. A moved ray, a changed
    // right-angle mark or a relabelled given must not leave a stale key.
    $angles=$drawing['angles']??null;
    $segments=$drawing['segments']??null;
    if ($key===null || $key<=0 || $key>=360 || !is_array($angles) || !array_is_list($angles) ||
        count($angles)<2 || count($angles)>5 || !is_array($segments) || !array_is_list($segments) ||
        array_diff(array_keys($drawing),['nodes','segments','angles']))
        throw new InvalidArgumentException($invalid);
    $last=$angles[count($angles)-1];
    // Only a square spanning the whole fan is a separate outer mark.
    // A square between neighbouring rays counts as one of the givens,
    // including when it is the last sector before the fan closes.
    $right=($last['right']??null)===true && ($last['from']??null)==='ray0';
    $round=!$right && ($last['to']??null)==='ray0';
    if ($right) array_pop($angles);
    $n=count($angles);
    if (isset($task[2]) && $task[2]!==$n) throw new InvalidArgumentException($invalid);
    $rays=$n+($round?0:1);
    if ($n<2 || $n>4 || count($segments)!==$rays || count($nodes)!==$rays+1 ||
        ($right && (($last['from']??null)!=='ray0' || ($last['to']??null)!=='ray'.$n ||
            ($last['vertex']??null)!=='worksheetAngle' || !empty($last['label']))))
        throw new InvalidArgumentException($invalid);
    $finite=static fn($v)=>(is_int($v)||is_float($v)) && is_finite($v);
    foreach ($nodes as $p) {
        if (!is_array($p) || !array_is_list($p) || count($p)!==2 || !$finite($p[0]) || !$finite($p[1]))
            throw new InvalidArgumentException($invalid);
    }
    [$cx,$cy]=$nodes['worksheetAngle'];
    $bearings=[];
    foreach ($segments as $i=>$segment) {
        $ray='ray'.$i;
        if (($segment['from']??null)!=='worksheetAngle' || ($segment['to']??null)!==$ray ||
            !empty($segment['label']) || !isset($nodes[$ray])) throw new InvalidArgumentException($invalid);
        [$x,$y]=$nodes[$ray];
        if (hypot($x-$cx,$y-$cy)<1) throw new InvalidArgumentException($invalid);
        $bearings[]=rad2deg(atan2($y-$cy,$x-$cx));
    }
    $total=$right?90:($round?360:180);
    if ($basis!==null && $basis!==($right?'square':($round?'full-turn':'line'))) throw new InvalidArgumentException($invalid);
    if ($condition!==null && $condition!==$total) throw new InvalidArgumentException($invalid);
    $direction=0;
    $unknown=0;
    $tenths=0;
    foreach ($angles as $i=>$angle) {
        $next=($i+1)%$rays;
        $label=$angle['label']??null;
        if (($angle['vertex']??null)!=='worksheetAngle' || ($angle['from']??null)!=='ray'.$i ||
            ($angle['to']??null)!=='ray'.$next) throw new InvalidArgumentException($invalid);
        $square=($angle['right']??null)===true;
        if ($square) {
            if ($right || ($angle['radius']??null)!==23 ||
                array_diff(array_keys($angle),['vertex','from','to','right','radius','color']))
                throw new InvalidArgumentException($invalid);
            $value=90.0;
        } elseif (!empty($angle['right']) || !is_string($label) || !is_bool($angle['reflex']??null) ||
                ($angle['arcs']??null)!==($label===$letter.'°'?1:0)) {
            throw new InvalidArgumentException($invalid);
        } elseif ($label===$letter.'°') {
            ++$unknown;
            $value=$key;
        } elseif (preg_match('/^(\d{1,3}(?:\.\d)?)°$/uD',$label,$m)) {
            $value=(float)$m[1];
        } else throw new InvalidArgumentException($invalid);
        $turn=fmod($bearings[$next]-$bearings[$i]+540,360)-180;
        if (!$square && $angle['reflex']) $turn+=$turn<0?360:-360;
        if ($turn*$direction<0 || $value<=0 || $value>=360 || $value==180 ||
            round(10*$value)/10!==$value || abs(abs($turn)-$value)>0.001)
            throw new InvalidArgumentException($invalid);
        $direction=$turn;
        $tenths+=(int)round(10*$value);
    }
    if ($unknown!==1 || $tenths!==10*$total) throw new InvalidArgumentException($invalid);
}
