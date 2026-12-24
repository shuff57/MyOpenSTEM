<?php
require_once __DIR__.'/stemstudioangleredraw.php';

// Render only a literal fan of adjacent angles. No guessing from pixel
// distances. Keep the same geometry as angleRedrawSpec so a teacher can
// reopen a new import in the existing angle editor. No key is stored here.
function stemStudioInventoryAngles(array $settings,array $q): ?array {
    if (($q['type']??null)==='multipart') {
        $prompt=stemStudioReasonAnglePrompt($q);
        if (!$prompt || $q['parts'][0]['type']!=='essay' || !empty($q['parts'][0]['referenceKey']) ||
            !empty($q['parts'][1]['referenceKey'])) return null;
        // Apply the same marked fan checks as a single value, with no
        // independent task or marking information taken from the reason.
        $q=['type'=>'essay','prompt'=>$prompt,'responseLayout'=>['owner'=>0,'fields'=>[$q['responseLayout']['fields'][0]]]];
    }
    $task=stemStudioAnglePrompt($q['prompt']??'');
    $layout=$q['responseLayout']??[];
    $field=$layout['fields'][0]??null;
    if (!$task || ($q['type']??'')!=='essay' || isset($q['parts']) || ($layout['owner']??null)!==0 ||
        count($layout['fields']??[])!==1 || ($field['kind']??null)!=='value' || ($field['box']??null)!==[] ||
        !stemStudioBareNumberAllowed($q['prompt']) ||
        array_diff(array_keys($settings),['kind','givens','variable','position','start','clockwise','evidence'])) return null;
    [$letter,$condition]=$task;
    $kind=$settings['kind']??null;
    $total=match ($kind) {'right'=>90, 'straight'=>180, 'point'=>360, default=>null};
    $evidence=$settings['evidence']??null;
    $position=$settings['position']??null;
    $start=$settings['start']??null;
    $clockwise=$settings['clockwise']??null;
    $givens=$settings['givens']??null;
    if (!$total || ($condition!==null && $condition!==$total) ||
        ($evidence==='printed' ? $condition!==$total :
            $evidence!==['right'=>'square','straight'=>'line','point'=>'full-turn'][$kind]) ||
        !preg_match('/^[a-z]$/iD',$letter) || ($settings['variable']??null)!==$letter ||
        !is_array($givens) || !array_is_list($givens) || count($givens)<1 || count($givens)>3 ||
        (isset($task[2]) && $task[2]!==count($givens)+1) ||
        !is_int($position) || $position<0 || $position>count($givens) || !is_bool($clockwise) ||
        !is_int($start) || $start<0 || $start>7) return null;
    $remaining=$total*10;
    foreach ($givens as $value) {
        // Preserve an interior square as a mark. A printed 90° is a
        // distinct given, even though it has the same numerical value.
        if ($value==='square' && $kind!=='right') {
            $remaining-=900;
            continue;
        }
        if ((!is_int($value) && !is_float($value)) || !is_finite($value) || $value<=0 || $value>=360 ||
            round(10*$value)/10!==(float)$value) return null;
        $remaining-=(int)round(10*$value);
    }
    // Half-turn arcs have two indistinguishable orientations.
    if ($remaining<=0 || $remaining===1800 || in_array(180,$givens)) return null;
    $spans=$givens;
    array_splice($spans,$position,0,[$remaining/10]);
    $ink='#20364b';
    $accent='#0a5c9c';
    $vertex='worksheetAngle';
    $unit=static fn($angle)=>[cos(deg2rad($angle)),sin(deg2rad($angle))];
    $labels=$angles=$rays=[];
    $bounds=[[0,0]];
    $sign=$clockwise?1:-1;
    $bearing=$start*45;
    $length=228;
    foreach ($spans as $i=>$span) {
        $from=$unit($bearing);
        $rays[]=$from;
        $close=$kind==='point' && $i===count($givens);
        if ($span==='square') {
            $labels[]='a right angle marked with a square';
            $angles[]=['vertex'=>$vertex,'from'=>'ray'.$i,'to'=>$close?'ray0':'ray'.($i+1),
                'right'=>true,'radius'=>23,'color'=>$ink];
            $bearing+=$sign*90;
            continue;
        }
        $to=$unit($bearing+$sign*$span);
        $label=($i===$position?$letter:$span).'°';
        $labels[]=$label;
        $size=mb_strlen($label)>4?24:27;
        $w=$size*0.35*mb_strlen($label)+3;
        $h=$size*0.75;
        $clearance=static fn($p)=>abs($p[1])*$w+abs($p[0])*$h+5;
        $radius=$span>=180?122:max(122,(int)ceil(max($clearance($from),$clearance($to))/sin(deg2rad($span/2))));
        if ($radius>400) return null;
        $length=max($length,$radius+48);
        [$x,$y]=$unit($bearing+$sign*$span/2);
        $bounds[]=[$x*$radius-$w,$y*$radius-$h];
        $bounds[]=[$x*$radius+$w,$y*$radius+$h];
        if ($i===$position) {
            for ($j=0;$j<=16;$j++) {
                [$x,$y]=$unit($bearing+$sign*$span*$j/16);
                $bounds[]=[$x*64,$y*64];
            }
        }
        $angles[]=['vertex'=>$vertex,'from'=>'ray'.$i,'to'=>$close?'ray0':'ray'.($i+1),
            'arcs'=>$i===$position?1:0,'radius'=>64,'reflex'=>$span>180,'color'=>$accent,
            'label'=>$label,'label_size'=>$size,'label_radius'=>$radius,'label_color'=>$i===$position?$accent:$ink];
        $bearing+=$sign*$span;
    }
    if ($kind!=='point') $rays[]=$unit($bearing);
    if ($kind==='right') $angles[]=['vertex'=>$vertex,'from'=>'ray0','to'=>'ray'.count($spans),
        'right'=>true,'radius'=>23,'color'=>$ink];
    $ends=array_map(static fn($ray)=>[$ray[0]*$length,$ray[1]*$length],$rays);
    $origin=$size=[];
    foreach ([0,1] as $axis) {
        $range=array_column(array_merge($bounds,$ends),$axis);
        $origin[$axis]=22-(int)floor(min($range)+1e-6);
        $size[$axis]=$origin[$axis]+(int)ceil(max($range)-1e-6)+22;
        if ($size[$axis]<100 || $size[$axis]>1600) return null;
    }
    $nodes=[$vertex=>$origin];
    $segments=[];
    foreach ($ends as $i=>$end) {
        $nodes['ray'.$i]=[round($origin[0]+$end[0],4),round($origin[1]+$end[1],4)];
        $segments[]=['from'=>$vertex,'to'=>'ray'.$i,'color'=>$ink,'width'=>3];
    }
    $description=['right'=>'A right angle marked with a square','straight'=>'A straight line',
        'point'=>'A full turn around a point'][$kind];
    $direction=['right','lower right','down','lower left','left','upper left','up','upper right'][$start];
    $alt=$description.'. Starting with the ray pointing '.$direction.' and moving '.
        ($clockwise?'clockwise':'counterclockwise').', the adjacent angles are '.implode(', ',$labels).'.';
    return ['id'=>'geometry-diagram','alt'=>$alt,'params'=>['width'=>$size[0],'height'=>$size[1],'font'=>'Sans',
        'diagram'=>json_encode(compact('nodes','segments','angles'),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]];
}

// Only after the source and the actual rendered figure passed comparison,
// compute a candidate from printed labels. Check it against the directions
// of all saved rays. Independent field verification is still required.
function stemStudioFillInventoryAngle(array &$q): bool {
    if (empty($q['worksheetImport']) || ($q['type']??null)!=='essay' || !empty($q['approved']) ||
        ($q['diagram']['source']??null)!=='geometry-diagram' || !isset($q['diagram']['originalCrop']['id']) ||
        ($q['sourceCheck']['version']??null)!==1 || !preg_match('/^[0-9a-f]{64}$/D',$q['sourceCheck']['pageHash']??'') ||
        !empty($q['sourceWarning']) || !empty($q['referenceKey']) ||
        array_intersect(array_keys($q),['qid','variants','pin','rubric','parts','figure','tolerance','sigfigs','units']) ||
        count($q['responseLayout']['fields']??[])!==1 || ($q['responseLayout']['fields'][0]['kind']??null)!=='value' ||
        ($q['responseLayout']['fields'][0]['box']??null)!==[] || !stemStudioBareNumberAllowed($q['prompt'])) return false;
    $raw=$q['diagram']['params']['diagram']??null;
    if (!is_string($raw) || !str_contains($raw,'worksheetAngle')) return false;
    $drawing=json_decode($raw,true,32);
    $angles=$drawing['angles']??null;
    if (!isset($drawing['nodes']['worksheetAngle']) || !is_array($angles) || !$angles || !array_is_list($angles)) return false;
    $last=end($angles);
    $outer=($last['right']??null)===true && ($last['from']??null)==='ray0';
    $remaining=$outer?900:((($last['to']??null)==='ray0')?3600:1800);
    if ($outer) array_pop($angles);
    foreach ($angles as $angle) {
        if (($angle['right']??null)===true) {
            $remaining-=900;
            continue;
        }
        $label=$angle['label']??null;
        if (is_string($label) && preg_match('/^(\d{1,3}(?:\.\d)?)°$/uD',$label,$m))
            $remaining-=(int)round(10*$m[1]);
    }
    $candidate=['type'=>'number','number'=>(string)($remaining/10),'tolerance'=>'0']+$q;
    try { stemStudioCheckAngleRedraw($candidate); }
    catch (InvalidArgumentException $error) { return false; }
    unset($candidate['referenceKey'],$candidate['answerSeal'],$candidate['answerCheck']);
    stemStudioUpdateVerification($candidate);
    $q=$candidate;
    return true;
}
