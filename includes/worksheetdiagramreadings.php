<?php

// Values are whole percentages. Match the renderer's USDA Soil Survey
// Manual limits, including which side of a shared line owns a sample.
function stemStudioSoilClass(int $sand,int $silt,int $clay): ?array {
    if (min($sand,$silt,$clay)<0 || $sand+$silt+$clay!==100) return null;
    return match (true) {
        2*$silt+3*$clay<30 => ['Sand','S'],
        $silt+2*$clay<30 => ['Loamy sand','LS'],
        ($clay>=7 && $clay<20 && $sand>52) || ($clay<7 && $silt<50) => ['Sandy loam','SL'],
        $clay>=7 && $clay<27 && $silt>=28 && $silt<50 && $sand<=52 => ['Loam','L'],
        $silt>=50 && (($clay>=12 && $clay<27) || ($silt<80 && $clay<12)) => ['Silt loam','SiL'],
        $silt>=80 && $clay<12 => ['Silt','Si'],
        $clay>=20 && $clay<35 && $silt<28 && $sand>45 => ['Sandy clay loam','SCL'],
        $clay>=27 && $clay<40 && $sand>20 && $sand<=45 => ['Clay loam','CL'],
        $clay>=27 && $clay<40 && $sand<=20 => ['Silty clay loam','SiCL'],
        $clay>=35 && $sand>45 => ['Sandy clay','SC'],
        $clay>=40 && $silt>=40 => ['Silty clay','SiC'],
        $clay>=40 && $sand<=45 && $silt<40 => ['Clay','C'],
        default => null,
    };
}

function stemStudioDiagramReading(array $q): ?array {
    $d=$q['diagram'];
    $p=$d['params']??[];
    if (($q['type']??'')==='essay' && !$p && empty($d['source'])) return stemStudioBalanceReading($q);
    if (($q['type']??'')!=='multipart' || ($p['show_answers']??null)!==false ||
        !is_array($q['parts']??null) || !array_is_list($q['parts']) ||
        stemStudioRequestsWork($q['prompt']) ||
        isset($q['referenceKey']) || isset($q['responseLayout']) || empty($q['parts'])) return null;
    foreach ($q['parts'] as $part) {
        if (($part['type']??'')!=='essay' || !stemStudioFieldAnswer($part['referenceKey']??null) ||
            array_diff(array_keys($part),['type','points','prompt','referenceKey']) || stemStudioRequestsWork($part['prompt'])) return null;
    }
    return match ($d['source']??'') {
        'soil-texture'=>stemStudioSoilReading($q,$p),
        'strata'=>stemStudioStrataReading($q,$p),
        default=>null,
    };
}

function stemStudioSoilReading(array $q,array $p): ?array {
    if (!empty($q['sourceWarning']) || ($p['task']??null)!=='Classify a sample' ||
        count($q['parts'])!==2 || !preg_match('/\bsoil texture triangle\b/i',$q['prompt'])) return null;
    $keys=[];
    foreach ($q['parts'] as $i=>$part) {
        if (!preg_match('/^(?:\([a-b]\)\h+)?Name the texture class of sample ([12])\h*'.
            '\(sand (\d{1,3})%, silt (\d{1,3})%, clay (\d{1,3})%\)\.?$/iD',$part['prompt'],$m) ||
            (int)$m[1]!==$i+1) return null;
        foreach (['sand','silt','clay'] as $k=>$name) {
            if (($p[$name.($i?'2':'')]??null)!==$m[$k+2]) return null;
        }
        $class=stemStudioSoilClass((int)$m[2],(int)$m[3],(int)$m[4]);
        if (!$class || !preg_match('/^'.$class[0].'(?: \('.$class[1].'\))?(?:\.|$)/iD',$part['referenceKey'])) return null;
        $keys[]=strtolower($class[0]);
        $q['parts'][$i]=['prompt'=>$part['prompt'].' ___','type'=>'string','points'=>$part['points'],
            'blankanswer'=>$class[0],'blankalt1'=>$class[1],'blankalt2'=>$class[0].' ('.$class[1].')'];
    }
    return ['mode'=>'soil','item'=>$q,'expected'=>$keys];
}

function stemStudioStrataReading(array $q,array $p): ?array {
    $names=explode("\n",$p['layers']??'');
    $n=count($names);
    if ($n<2 || $n>6 || count(array_unique(array_map('mb_strtolower',$names)))!==$n) return null;
    foreach ($names as $name) if (!preg_match('/^[\pL][\pL -]{0,38}$/uD',$name)) return null;
    $labels=range('A',chr(64+$n));
    $order=array_reverse($labels);
    $oldest=$order[0];
    $parts=$q['parts'];
    if (($p['structure']??'')==='Faulted layers' && ($p['dyke']??null)===true) {
        // Four or more layers would reuse D for both a layer and the dyke.
        if ($n>=4 || count($parts)!==2 || !empty($q['sourceWarning']) ||
            !preg_match('/\bfault \(F\) and a dyke \(D\)/i',$q['prompt']) ||
            !preg_match('/^(?:\(a\)\h+)?List the layers and events from oldest to youngest\.?$/iD',$parts[0]['prompt']) ||
            !preg_match('/^(?:\(b\)\h+)?Which principle tells you the dyke is younger than the layers it cuts\?$/iD',$parts[1]['prompt']) ||
            !preg_match('/\bcross[- ]cutting\b/i',$parts[1]['referenceKey'])) return null;
        $q['parts'][0]['referenceKey']=implode(' → ',$order).' → F and D. '.
            _('Both the fault and the dyke cut all the layers. They do not intersect each other, so their relative age is undetermined. Accept either order for the last two events or an explicit statement that the diagram does not distinguish their ages.');
        $q['parts'][1]['referenceKey']=_('Cross-cutting relationships. An intrusion is younger than the layers it cuts.');
        return ['mode'=>'events','item'=>$q,'expected'=>[implode($order).'|D/F','cross-cutting relationships']];
    }
    if (($p['structure']??'')!=='Folded layers (anticline)' || ($p['dyke']??null)!==false ||
        count($parts)!==3 || ($q['sourceWarning']??'')!==stemStudioSpaceNotice() ||
        !preg_match('/\bthe oldest layer is ___\.?$/iD',$parts[0]['prompt']) ||
        !preg_match('/\bthe youngest layer is ___\.?$/iD',$parts[1]['prompt']) ||
        !preg_match('/\bList the (?:folded )?layers(?: from|\.) oldest to youngest\h*:\h*___$/iD',$parts[2]['prompt'])) return null;
    // A space correction may refer to the visible legend instead of
    // repeating its names in the stem. Never accept a conflicting legend.
    $plain=preg_match('/(?:^|\n)Use the (?:diagram of folded rock layers|folded rock layers diagram)\.?$/iD',$q['prompt'])
        && !preg_match('/\b[A-F] (?:is|stands for)\b/u',$q['prompt']);
    $key=[];
    foreach ($order as $letter) {
        $name=$names[ord($letter)-65];
        if (!$plain && !preg_match('/\b'.$letter.' is '.preg_quote($name,'/').'\b/iu',$q['prompt'])) return null;
        $key[]=strtolower($letter).' ('.mb_strtolower($name).')';
    }
    if (!in_array(mb_strtolower($parts[2]['referenceKey']),[implode(' → ',$key),implode(', ',$key)],true)) return null;
    foreach ([$oldest,'A'] as $i=>$letter) {
        $name=$names[ord($letter)-65];
        $part=$parts[$i];
        if (strcasecmp($part['referenceKey'],$name.' ('.$letter.')')!==0) return null;
        $q['parts'][$i]=['prompt'=>$part['prompt'].' '._('Enter the layer letter or rock name.'),'points'=>$part['points'],
            'type'=>'string','blankanswer'=>$letter,'blankalt1'=>$name,'blankalt2'=>$part['referenceKey']];
    }
    return ['mode'=>'fold','item'=>$q,'expected'=>[$oldest,'A',implode($order)]];
}

function stemStudioDiagramResult(array $entry,array $answers): ?array {
    if ($entry['mode']==='events' && count($answers)===2) {
        $answers[0]=preg_replace('/\|F\/D$/D','|D/F',$answers[0]);
        $answers[1]=preg_replace('/^cross[ -]cutting relationships?$/iD','cross-cutting relationships',$answers[1]);
    }
    if ($entry['mode']==='balance') {
        foreach ($answers as &$number) {
            if (!preg_match('/^(?:0|[1-9]\d{0,2})(?:\.\d)?$/D',$number)) return null;
            $number=(int)round((float)$number*10);
        }
        unset($number);
    }
    return $answers===$entry['expected']?$answers:null;
}

// On a conventional 0–10 g fine beam, identify the 11 long ticks, then
// check for a single pointer crossing the gap between adjacent short ticks.
// This is only corroboration of a bracket, never a hundredths measurement.
function stemStudioFineBeamGap(string $path): ?int {
    $size=getimagesize($path);
    if (!$size || $size[0]<800 || $size[0]>3200 || $size[1]<180 || $size[1]>$size[0]*.65 ||
        $size[2]!==IMAGETYPE_PNG || !($im=imagecreatefrompng($path))) return null;
    if (!imageistruecolor($im) && !imagepalettetotruecolor($im)) return null;
    [$width,$height]=$size;
    $dark=static function (int $x,int $y,int $limit) use ($im): bool {
        $v=imagecolorat($im,$x,$y);
        return ($v>>24)===0 && (299*(($v>>16)&255)+587*(($v>>8)&255)+114*($v&255))<$limit*1000;
    };
    $marks=null;
    for ($y=(int)($height*.6);$y<$height*.9;++$y) {
        $spans=[];
        $start=null;
        for ($x=0;$x<$width;++$x) {
            if ($dark($x,$y,120)) $start??=$x;
            elseif ($start!==null) {
                if ($x-$start<=$width/200) $spans[]=($start+$x-1)/2;
                $start=null;
            }
        }
        if (count($spans)>15) continue;
        for ($k=0;$k+10<count($spans);++$k) {
            $zero=$spans[$k];
            $step=($spans[$k+10]-$zero)/100;
            if ($step<max(6,$width/200) || $zero<2 || $spans[$k+10]>=$width-2) continue;
            for ($j=1;$j<10;++$j)
                if (abs($spans[$k+$j]-$zero-$step*$j*10)>$step*.24) continue 2;
            if ($marks && (abs($marks[1]-$zero)>$step/3 || abs($marks[2]-$step)>.04)) return null;
            $marks=[$y,$zero,$step];
        }
    }
    if (!$marks) return null;
    [$base,$zero,$step]=$marks;
    $crossings=[];
    for ($y=max(0,$base-(int)round(3.5*$step));$y<$base;++$y) {
        $ticks=0;
        $gaps=[];
        for ($j=0;$j<=100;++$j) {
            $x=(int)round($zero+$j*$step);
            if ($dark($x,$y,136) || $dark($x-1,$y,136) || $dark($x+1,$y,136)) ++$ticks;
            if ($j<100 && $dark((int)round($zero+($j+.5)*$step),$y,150)) $gaps[]=$j;
        }
        if ($ticks<96 || count($gaps)>2) continue;
        foreach ($gaps as $gap) $crossings[$gap]=($crossings[$gap]??0)+1;
    }
    if (count($crossings)!==1 || max($crossings)<max(3,$step*.4)) return null;
    return array_key_first($crossings);
}

function stemStudioBalanceReading(array $q): ?array {
    $layout=$q['responseLayout']??[];
    if (!empty($q['sourceWarning']) || !stemStudioPageConfirmed($q) ||
        ($layout['fields']??[])!==[['kind'=>'value','box'=>[]]] || ($layout['owner']??null)!==0 ||
        count($layout['figureBox']??[])!==4 || !preg_match('/\btriple[- ]beam balance\b/i',$q['prompt']) ||
        !preg_match('/\bmass\b/i',$q['prompt']) || !preg_match('/\bunit\b/i',$q['prompt']) ||
        preg_match('/\b(?:round|nearest|precision|significant|convert|decimal places?)\b/i',$q['prompt']) ||
        !preg_match('/^(\d{1,3})\.(\d)5\h*g\b/i',$q['referenceKey']??'',$m) ||
        !($path=stemStudioReadingImage($q['diagram']['id']??''))) return null;
    $hundreds=intdiv((int)$m[1],100)*100;
    $tens=intdiv((int)$m[1]%100,10)*10;
    $gap=((int)$m[1]%10)*10+(int)$m[2];
    if ($hundreds>500 || stemStudioFineBeamGap($path)!==$gap) return null;
    $base=($hundreds+$tens)*10+$gap;
    $q['referenceKey']=sprintf(_('About %1$.2F g. The large riders show %2$d g and %3$d g. The fine pointer lies between %4$.1F g and %5$.1F g. Accept a reading consistent with that interval, including %6$.1F g to the nearest marked division. Require grams.'),
        ($base+.5)/10,$hundreds,$tens,$gap/10,($gap+1)/10,($base+1)/10);
    return ['mode'=>'balance','item'=>$q,'expected'=>[$hundreds*10,$tens*10,$gap,$gap+1]];
}
