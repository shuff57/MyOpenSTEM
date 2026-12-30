<?php
// Solve only from declared incidence, a square, opposite ports of the
// same straight line, or a complete labelled turn. Pixel lengths and
// slopes are never used as angles. The crop and page reviews still run.
function stemStudioPairEvidence(array $item): ?array {
    $fig=$item['diagram']??null;
    $prompt=$item['prompt']??null;
    if (($item['worksheetImport']??null)!==true || !is_string($prompt) ||
        ($fig['source']??null)!=='geometry-diagram' || empty($fig['originalCrop']['id']) ||
        !is_string($raw=$fig['params']['diagram']??null) || strlen($raw)>12000) return null;
    $g=json_decode($raw,true,12);
    if (!is_array($g) || array_diff(array_keys($g),['nodes','lines','segments','angles']) ||
        !is_array($g['nodes']['O']??null) || !is_array($g['lines']??null) || !is_array($g['segments']??null) ||
        !is_array($g['angles']??null) || count($g['angles'])<2 || count($g['angles'])>4) return null;
    $opposite=$rays=[];
    foreach ($g['lines'] as $line) {
        if (($line['through']??null)!=='O' || !is_string($id=$line['id']??null) ||
            !preg_match('/^axis[0-9]$/D',$id) || !is_string($toward=$line['toward']??null) ||
            !isset($g['nodes'][$toward]) || isset($rays[$id.':forward'])) return null;
        $a=$id.':forward';
        $b=$id.':back';
        $opposite[$a]=$b;
        $opposite[$b]=$a;
        $rays[$a]=$rays[$b]=true;
    }
    foreach ($g['segments'] as $segment) {
        if (($segment['from']??null)!=='O') continue;
        $id=$segment['to']??null;
        if (!is_string($id) || !preg_match('/^T[0-9]$/D',$id) || isset($rays[$id]) ||
            !isset($g['nodes'][$id])) return null;
        $rays[$id]=true;
    }
    if (count($rays)<3 || count($rays)>6) return null;
    $labels=$used=[];
    $square=$arc=null;
    foreach ($g['angles'] as $angle) {
        if (($angle['vertex']??null)!=='O' || !is_string($a=$angle['from']??null) ||
            !is_string($b=$angle['to']??null) || !isset($rays[$a],$rays[$b]) || $a===$b ||
            ($opposite[$a]??null)===$b) return null;
        if (($angle['right']??false)===true && !isset($angle['label']) && !$square && empty($angle['arcs'])) {
            $square=[$a,$b];
        } elseif (($angle['arcs']??null)===1 && !isset($angle['label']) && !$arc && ($angle['reflex']??null)===true) {
            $arc=[$a,$b];
        } else {
            $label=$angle['label']??null;
            if (!is_string($label) || isset($labels[$label]) || ($angle['arcs']??null)!==0 ||
                !is_bool($angle['reflex']??null) || isset($used[$a]) || in_array($b,$used,true)) return null;
            $used[$a]=$b;
            $labels[$label]=[$a,$b,$angle['reflex']];
        }
    }
    if (count($labels)===3 && $arc && !$square && count($rays)===3 && !array_diff(array_keys($rays),$used)) {
        $reflex=array_filter($labels,static fn($l)=>$l[2]);
        if (count($reflex)!==1 || array_diff($arc,array_slice(reset($reflex),0,2))) return null;
        $relation='full-turn';
    } elseif (count($labels)===2 && !$arc && !array_filter(array_column($labels,2))) {
        [[$a,$b],[$c,$d]]=array_values($labels);
        if (($opposite[$a]??null)===$c && ($opposite[$b]??null)===$d && !$square) $relation='vertical';
        else {
            if ($a===$d) [$a,$b,$c,$d]=[$c,$d,$a,$b];
            if ($b!==$c || $a===$d) return null;
            if ($square) {
                $first=[$a,$opposite[$a]??$a];
                $last=[$d,$opposite[$d]??$d];
                if (!array_intersect($square,$first) || !array_intersect($square,$last)) return null;
                $relation='complementary';
            } else $relation=($opposite[$a]??null)===$d?'linear pair':'adjacent';
        }
    } else return null;
    if (preg_match('/^Name the relationship:\h+(.+)\.$/iD',$prompt,$m)) {
        $options=preg_split('/,\h*(?:or\h+)?/i',$m[1]);
        if (count($options)!==4 || array_diff(['adjacent','linear pair','complementary','vertical'],$options) ||
            !isset($labels['a'],$labels['b']) || !in_array($relation,$options,true)) return null;
        return ['answer'=>$relation,'options'=>$options];
    }
    if (!preg_match('/^Find the (measure of angle b|value of x)\.$/iD',$prompt,$task) || $relation==='adjacent') return null;
    $measure=strtolower($task[1])==='measure of angle b';
    $known=0;
    $coefficient=$constant=null;
    foreach ($labels as $text=>[,, $reflex]) {
        if (preg_match('/^([1-9]\d{0,2})°$/uD',$text,$m)) {
            $value=(int)$m[1];
            if (($value>180)!==$reflex || $value===180 || $value>=360) return null;
            $known+=$value;
            continue;
        }
        if ($coefficient!==null || $reflex) return null;
        if ($measure && $text==='b') {
            $coefficient=1;
            $constant=0;
        } elseif (!$measure && preg_match('/^\((\d{0,2})x ([+-]) (\d{1,3})\)°$/uD',$text,$m)) {
            $coefficient=$m[1]===''?1:(int)$m[1];
            $constant=($m[2]==='-'?-1:1)*(int)$m[3];
        } elseif (!$measure && preg_match('/^\((\d{1,3}) \+ (\d{0,2})x\)°$/uD',$text,$m)) {
            $coefficient=$m[2]===''?1:(int)$m[2];
            $constant=(int)$m[1];
        } else return null;
    }
    if (!$coefficient) return null;
    [$basis,$angle]=match ($relation) {
        'vertical'=>['line',$known], 'linear pair'=>['line',180-$known],
        'complementary'=>['square',90-$known], 'full-turn'=>['full-turn',360-$known]
    };
    if ($angle<1 || $angle>=180 || ($angle-$constant)%$coefficient!==0) return null;
    return ['basis'=>$basis,'answer'=>(string)intdiv($angle-$constant,$coefficient)];
}

function stemStudioPairBasis(array $item): ?string {
    if (($item['type']??null)!=='number' || ($item['tolerance']??null)!=='0' ||
        ($item['diagram']['source']??null)!=='geometry-diagram' || empty($item['diagram']['originalCrop']['id'])) return null;
    $proof=stemStudioPairEvidence($item);
    return isset($proof['basis']) && $proof['answer']===($item['number']??null)?$proof['basis']:null;
}

// Only a new, measured run, still identical to the trace and attached
// to its one original question, may propose a key. In particular, a
// figure without the section's direction stays unresolved.
function stemStudioProposePairs(array &$draft,array $trace): void {
    $offset=0;
    foreach ($trace['pages'] as $page) {
        $base=$offset;
        $offset+=count($page['questions']);
        $items=array_column($page['items']??[],null,'question_index');
        if (count($items)!==count($page['items']??[])) continue;
        foreach ($page['figure_runs']??[] as $run) {
            $pos=$run['question_index']??null;
            if (!is_int($pos) || !isset($items[$pos]) || isset($run['choice']) || ($run['accepted']??null)!==true ||
                ($run['steps']??null)!==[] || ($run['executions']??null)!==[] ||
                isset($run['error']) || isset($run['failure']) || isset($run['review']) ||
                ($run['spec']['id']??null)!=='geometry-diagram' ||
                ($page['questions'][$pos]['figure']??null)!==$run['spec']) continue;
            $owner=$items[$pos];
            $i=$base+$pos;
            $q=$draft['questions'][$i]??null;
            if (!in_array($owner['status']??'',['saved','saved_figure_only'],true) || ($owner['figure']??'')!=='attached' ||
                !empty($owner['reason']) || !empty($owner['figure_review']) || empty($owner['label']) ||
                ($q['type']??null)!=='essay' || !empty($q['approved']) || !empty($q['verified']) ||
                !empty($q['answerVerified']) || !empty($q['sourceWarning']) || empty($q['diagram']['id']) ||
                array_intersect(array_keys($q),['qid','pin','variants','answerSeal','answerCheck','sourceCheck',
                    'number','referenceKey','parts','responseLayout','units','tolerance','rubric','sourcePointsReview']) ||
                ($q['sourcePage']??null)!==($page['page']??null) || ($q['prompt']??null)!==$page['questions'][$pos]['stem'] ||
                ($q['diagram']['params']??null)!==($run['spec']['params']??null) ||
                !($proof=stemStudioPairEvidence($q))) continue;
            $q['sourceWarning']=_('Check the section directions against the original page.');
            if (isset($proof['basis'])) {
                $q['type']='number';
                $q['number']=$proof['answer'];
                $q['tolerance']='0';
            } elseif (in_array($proof['answer'],['linear pair','complementary'],true)) {
                // Both of these are also adjacent in this figure. Keep
                // the more specific name as a written reference.
                $q['referenceKey']=$proof['answer'];
            } else {
                $q['type']='choices';
                $q['correct']=$proof['answer'];
                $n=1;
                foreach ($proof['options'] as $value) if ($value!==$q['correct']) $q['wrong'.$n++]=$value;
                $q['sourceWarning']=stemStudioChoiceDrawingNotice();
            }
            stemStudioUpdateVerification($q);
            $draft['questions'][$i]=$q;
        }
    }
}
