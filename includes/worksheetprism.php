<?php
// A prism's volume and surface area are independent answers even if the
// solver wrote both calculations under one reference.
function stemStudioPrismNeedsReview(array $item): bool {
    return !empty($item['worksheetImport']) && ($item['type']??'')==='essay' &&
        is_string($item['prompt']??null) &&
        preg_match('/\b(?:volume and (?:the )?surface area|surface area and (?:the )?volume)\b[^.\r\n]*\btriangular prisms?\b/iu',$item['prompt'])===1;
}

// Only recover a unique assignment of the printed measurements. No reading
// of the source pixels is implied. A teacher must compare the proposed faces.
function stemStudioPrismMeasures(string $prompt,string $reference): ?array {
    if (strlen($prompt)>2000 || strlen($reference)>6000) return null;
    $lines=preg_split('/\R/u',trim($prompt));
    if (!in_array(count($lines),[5,6],true) ||
        !preg_match('/^(?:find|calculate|determine) (?:the )?(?:volume and (?:the )?surface area|surface area and (?:the )?volume) (?:for|of) (?:each|the|this) triangular prism[.:]?$/iD',array_shift($lines))) return null;
    $number='(?:0|[1-9]\d{0,5})(?:\.\d{1,5})?';
    $lengths=[];
    foreach ($lines as $line) {
        if (!preg_match('/^('.$number.')\h*(mm|cm|m|km|in|ft|yd|mi)$/D',trim($line),$m) ||
            (float)$m[1]<=0 || (isset($unit) && $unit!==$m[2])) return null;
        $lengths[]=$m[1];
        $unit=$m[2];
    }
    $key=$work=[];
    $reference=trim($reference);
    $notes=[];
    while (preg_match('/^(Given|Base area):\h*([^\r\n]+)\R/u',$reference,$note)) {
        if (isset($notes[$note[1]])) return null;
        $notes[$note[1]]=trim($note[2]);
        $reference=substr($reference,strlen($note[0]));
    }
    foreach (preg_split('/[;\r\n]+/',$reference) as $line) {
        $line=trim($line);
        if (!preg_match('/^((?i:Volume|Surface area))\h*:\h*([a-zA-Z0-9().+ ×=*]+?=\h*)?('.$number.')\h*'.$unit.'(²|³|\^[23])\.?$/uD',$line,$m)) return null;
        $name=strtolower($m[1]);
        if (isset($key[$name]) || (float)$m[3]<=0 ||
            ($name==='volume')!==in_array($m[4],['³','^3'],true)) return null;
        $key[$name]=$m[3];
        if ($m[2]!=='') $work[$name]=trim($m[2]);
    }
    if (count($key)!==2) return null;
    $right=count($lengths)===4;
    $matches=[];
    foreach ($lengths as $i=>$length) foreach ($lengths as $j=>$base) {
        if ($i===$j) continue;
        foreach ($lengths as $k=>$height) {
            if ($i===$k || $j===$k || ($right && $base<$height)) continue;
            $sides=array_diff_key($lengths,array_flip([$i,$j,$k]));
            sort($sides,SORT_NUMERIC);
            [$left,$rightSide]=$right?[$height,$sides[0]]:$sides;
            if (min($base+$left-$rightSide,$base+$rightSide-$left,$left+$rightSide-$base)<=0 ||
                $height>min($left,$rightSide)+0.01) continue;
            $area=$base*$height/2;
            $perimeter=$base+$left+$rightSide;
            if ($right && abs(hypot($base,$height)-$rightSide)>.000001) continue;
            // A separately printed altitude can be rounded.
            $s=$perimeter/2;
            $geometric=sqrt(max(0,$s*($s-$base)*($s-$left)*($s-$rightSide)));
            if (abs($area-$geometric)>max(.01,$area*.03) ||
                abs($area*$length-$key['volume'])>.005001 ||
                abs(2*$area+$length*$perimeter-$key['surface area'])>.005001) continue;
            $data=compact('base','height','left','rightSide','length','unit','key','right');
            $matches[json_encode($data)]=$data;
        }
    }
    if (count($matches)!==1) return null;
    $shape=reset($matches);
    $sides=[$shape['base'],$shape['left'],$shape['rightSide']];
    sort($sides,SORT_NUMERIC);
    $area=$shape['base']*$shape['height']/2;
    if (isset($notes['Given'])) {
        $value='('.$number.') '.preg_quote($unit,'/');
        if (!preg_match('/^triangular base sides '.$value.', '.$value.', and '.$value.'; '.
            '(?:altitude to the '.$value.' side is '.$value.'; )?prism length '.$value.'\.?$/D',$notes['Given'],$m)) return null;
        $given=[$m[1],$m[2],$m[3]];
        sort($given,SORT_NUMERIC);
        if ($sides!==$given || $m[6]!==$shape['length'] ||
            (!$right && ($m[4]!==$shape['base'] || $m[5]!==$shape['height'])) ||
            ($right && $m[4]!=='')) return null;
    }
    if (isset($notes['Base area'])) {
        if (!preg_match('/^B = ½\(('.$number.')\)\(('.$number.')\) = ('.$number.') '.$unit.'²$/uD',$notes['Base area'],$m) ||
            abs($area-$m[3])>.000001) return null;
        $pair=[$m[1],$m[2]];
        if ($pair!==[$shape['base'],$shape['height']] &&
            (!$right || $pair!==[$shape['height'],$shape['base']])) return null;
    }
    if (isset($work['volume'])) {
        if (!preg_match('/^V = Bh = \(('.$number.')\)\(('.$number.')\) =$/D',$work['volume'],$m) ||
            abs($area-$m[1])>.000001 || $m[2]!==$shape['length']) return null;
    }
    if (isset($work['surface area'])) {
        if (!preg_match('/^SA = 2B \+ Ph = 2\(('.$number.')\) \+ \(('.$number.') \+ ('.$number.') \+ ('.$number.')\)\(('.$number.')\) =$/D',
            $work['surface area'],$m) || abs($area-$m[1])>.000001 || $m[5]!==$shape['length']) return null;
        $given=[$m[2],$m[3],$m[4]];
        sort($given,SORT_NUMERIC);
        if ($sides!==$given) return null;
    }
    return $shape;
}

function stemStudioRecoverPrism(array &$q): void {
    if (!stemStudioPrismNeedsReview($q) || !empty($q['approved']) || !empty($q['variants']) ||
        !empty($q['parts']) || array_intersect(array_keys($q),['rubric','pin','table','tableCells','bestOf','tolerance','sigfigs','units','number','figure']) ||
        !is_int($q['points']??null) || $q['points']<1 || $q['points']>9998 ||
        preg_grep('/^(?:correct|wrong)\d*$/D',array_keys($q))) return;
    $measure=!empty($q['diagram']) && is_array($q['diagram']) && is_string($q['referenceKey']??null) ?
        stemStudioPrismMeasures($q['prompt'],$q['referenceKey']) : null;
    $warning=_('Check the prism diagram, measurements and separate keys for volume and surface area.');
    if ($measure) {
        $q['type']='multipart';
        $q['parts']=[];
        foreach (['volume'=>'³','surface area'=>'²'] as $name=>$power) {
            $q['parts'][]=['type'=>'number','points'=>$q['points']/2,
                'prompt'=>ucfirst($name).' ('.$measure['unit'].$power.'). Enter the number only.',
                'number'=>$measure['key'][$name],'tolerance'=>'0.005'];
        }
        $warning.=' '._('Check the points for each measurement, absolute tolerances and rounding before assigning.');
    }
    if (!str_contains($q['sourceWarning']??'',$warning))
        $q['sourceWarning']=trim(($q['sourceWarning']??'').' '.$warning);
    unset($q['answerCheck'],$q['answerSeal'],$q['sourceCheck']);
    stemStudioUpdateVerification($q);
}

// Create a teacher proposal, never an automatic replacement. The schematic
// dimensions are printed givens only. Do not serialize any answer values.
function stemStudioPrismDrawing(string $prompt,string $reference): ?array {
    $m=stemStudioPrismMeasures($prompt,$reference);
    if (!$m) return null;
    $right=$m['right'];
    $apex=$right?90:218;
    $nodes=['A'=>[90,345],'B'=>[410,345],'C'=>[$apex,122]];
    foreach (['A'=>'D','B'=>'E','C'=>'F'] as $a=>$b)
        $nodes[$b]=[$nodes[$a][0]+($right?155:205),$nodes[$a][1]-78];
    $segments=[];
    $edge=static function(string $from,string $to,?string $field=null,int $offset=0,bool $hidden=false)
        use (&$segments,$m): void {
        $s=compact('from','to');
        if ($field!==null) {
            $s['label']=$m[$field].' '.$m['unit'];
            $s['label_offset']=$offset;
        }
        if ($hidden) $s['style']='dashed';
        $segments[]=$s;
    };
    $edge('A','B','base',23);
    $edge('C','A','left',40);
    $edge('B','C');
    $edge('B','E','length',28);
    $edge('F','E','rightSide',-42);
    $edge('C','F');
    $edge('A','D',null,0,true);
    $edge('D','F',null,0,true);
    $edge('D','E',null,0,true);
    if (!$right) {
        $nodes['H']=[$apex,345];
        $edge('C','H','height',-36,true);
    }
    $angles=[['from'=>'C','vertex'=>$right?'A':'H','to'=>'B','right'=>true,'radius'=>14]];
    $diagram=json_encode(compact('nodes','segments','angles'),JSON_THROW_ON_ERROR);
    $unit=$m['unit'];
    $alt=sprintf(_('Triangular prism with a triangular base of sides %s, %s and %s %s. The altitude to the first side is %s %s. The prism length is %s %s. Sketch not to scale.'),
        $m['base'],$m['left'],$m['rightSide'],$unit,$m['height'],$unit,$m['length'],$unit);
    return ['source'=>'geometry-diagram','params'=>['width'=>$right?620:675,'height'=>396,'font'=>'Sans','diagram'=>$diagram],'alt'=>$alt];
}
