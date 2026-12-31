<?php
require_once __DIR__.'/worksheetresponseplan.php';
require_once __DIR__.'/worksheetplotmarks.php';
require_once __DIR__.'/worksheetflowlabels.php';
require_once __DIR__.'/worksheetflowovals.php';
require_once __DIR__.'/worksheetflowline.php';

// Consider only literal, single-name answers with an explicit convention.
// "Is eaten by" and "eats" use opposite arrows in different books. Never
// infer which convention applies from order, a species or a model answer.
function stemStudioFlowClaims(array $q): array {
    if (($q['type']??null)!=='multipart' || !is_array($q['parts']??null) ||
        !array_is_list($q['parts']) || count($q['parts'])>8 || stemStudioPrintedMarkDemand($q)!=='arrows') return [];
    $intro=stemStudioEvidenceText($q['prompt']??null);
    $food=preg_match('~\barrows? (?:point|go|run)s? from (?:the )?(?:food|prey|plant) to (?:the )?'.
        '(?:consumers?|predator|organism that (?:eats|consumes) it)\b~i',$intro);
    $single=preg_match('~\b(?:pass(?:es)?|travels?|moves?|flows?) once through (?:each|every)\b~i',$intro) &&
        preg_match('~\b(?:arrows?|arrowheads?) (?:give|show|mark|indicate)s? (?:the )?(?:flow direction|direction of (?:the )?flow)\b~i',$intro);
    // The order of the words or the positions of the stations never
    // determine direction. Require a printed instruction to trace arrows.
    $trace=preg_match('~\b(?:follow|trace|read) (?:the )?(?:direction of (?:the )?)?arrows?\b~i',$intro);
    if (($food && $single) || (!$food && !$single && !$trace) ||
        preg_match('~\b(?:except|either|opposite|reverse|inverted|change|backward|both|alternat\w+|may|branch\w*|cycle|loop|return|revers\w+)\b~i',$intro)) return [];
    $claims=[];
    foreach ($q['parts'] as $i=>$part) {
        if (!is_array($part) || ($part['type']??null)!=='string' ||
            (($q['responseLayout']['fields'][$i]['kind']??null)!=='label') ||
            !empty($part['blankalt1']) || !empty($part['blankalt2']) || !empty($part['casesensitive'])) continue;
        $answer=$part['blankanswer']??null;
        if (!is_string($answer) || !preg_match('/^[A-Za-z]{3,18}$/D',$answer)) continue;
        $prompt=stemStudioEvidenceText($part['prompt']??null);
        $prompt=preg_replace('~^(?:\([a-z0-9]{1,3}\)|[a-z0-9]{1,3}[.):])\s+~i','',$prompt);
        $prompt=trim(rtrim($prompt, " \t?:_."));
        if ($food) {
            if (preg_match('~^(?:name (?:the )?)?direct consumer of ([a-z]{3,18})$~iD',$prompt,$m))
                $claims[]=['relation'=>'next','word'=>$answer,'origin'=>$m[1]];
            elseif (preg_match('~^(?:(?:name (?:the )?)?direct (?:source of food|food source) (?:of|for)|'.
                '(?:plant|organism|food|species) (?:eaten|consumed) directly by) ([a-z]{3,18})$~iD',$prompt,$m))
                $claims[]=['relation'=>'next','word'=>$m[1],'origin'=>$answer];
        } elseif ($trace && preg_match('~^(?:(?:name|identify|give|write) (?:the )?)?'.
            '(first|starting|initial|last|final(?: receiving)?|ending|receiving) (?:station|node|stop|chamber|tank|compartment|box|location)$~iD',$prompt,$m)) {
            $claims[]=['relation'=>in_array(strtolower($m[1]),['first','starting','initial'],true)?'start':'end','word'=>$answer];
        } elseif ($single && preg_match('~^(?:chamber|compartment|station|tank|container|box|node) where '.
            '(?:it|(?:the )?(?:solution|fluid|water|liquid|gas|air|material)) (enters|leaves|exits) (?:the )?(?:system|chain|line)$~iD',$prompt,$m)) {
            $claims[]=['relation'=>strtolower($m[1])==='enters'?'start':'end','word'=>$answer];
        }
    }
    return $claims;
}

// The missing-mark test is deliberately stricter about shaft shape. For
// a connected chain we can also read a hollow head if it has two straight
// tapered sides, a centered stem, and no other marks in the gap.
function stemStudioFlowHead(array $rows,array $a,array $b,int $u): ?string {
    $v=1-$u;
    $start=$a[$u]+$a[$u+2]+1;
    $stop=$b[$u]-1;
    $lo=min($a[$v],$b[$v]);
    $hi=max($a[$v]+$a[$v+2],$b[$v]+$b[$v+2]);
    $gap=$stop-$start;
    if ($gap<24 || $gap>600 || $hi-$lo>512) return null;
    $bands=[];
    for ($j=$start;$j<$stop;++$j) {
        if ($u) $line=substr($rows[$j],$lo,$hi-$lo);
        else {
            $line='';
            for ($i=$lo;$i<$hi;++$i) $line.=$rows[$i][$j];
        }
        $l=strpos($line,'#');
        if ($l===false) {
            if (substr_count($line,'+')>10) return null;
            continue;
        }
        $r=strrpos($line,'#');
        if (preg_match_all('/#+/',$line)>3) return null;
        $bands[$j]=[$l,$r,substr_count($line,'#'),strspn($line,'.'),strlen(rtrim($line,'.'))-1];
    }
    $count=count($bands);
    if ($count<max(20,.68*$gap) || array_key_last($bands)-array_key_first($bands)+1!==$count) return null;
    $bands=array_values($bands);
    $read=static function(array $bands) use($count,$lo,$hi): bool {
        [$l,$r]=$bands[intdiv($count,4)];
        $stem=$r-$l+1;
        $mid=($r+$l)/2;
        if ($stem>8 || $stem*6>$count || abs($mid-($hi-$lo)/2)>.15*($hi-$lo)) return false;
        // Different word widths can displace the next box slightly.
        // Require the entire connector to follow one straight centerline.
        $origin=($bands[0][0]+$bands[0][1])/2;
        $slope=(($bands[$count-1][0]+$bands[$count-1][1])/2-$origin)/($count-1);
        if (abs($slope)>.15) return false;
        $peak=0; $base=0;
        foreach ($bands as $i=>[$first,$last,$n]) {
            if (abs(($first+$last)/2-$origin-$slope*$i)>2) return false;
            if ($last-$first+1>$peak) {
                $peak=$last-$first+1;
                $base=$i;
            }
        }
        $head=$count-$base;
        if ($peak<max(3*$stem,7) || $base<.36*$count || $head<6 || $head>1.8*$peak ||
            $head<.4*$peak || $bands[$count-1][1]-$bands[$count-1][0]+1>max(2*$stem,3)) return false;
        foreach ($bands as $i=>[$first,$last,$n,$faintLeft,$faintRight]) {
            // At the back of an open head a sub-pixel portion of a wing
            // can survive next to the last strongly painted column.
            if (($faintLeft<$first-2 || $faintRight>$last+2) &&
                (abs($i-$base)>2 || $faintLeft<$bands[$base][0]-2 || $faintRight>$bands[$base][1]+2)) return false;
            $span=$last-$first+1;
            if ($i<$base-1) {
                if ($n!==$span || abs($span-$stem)>($i===0?2:1)) return false;
            } elseif ($i>=$base) {
                $expect=$peak*($count-$i)/$head;
                // A filled polygon can begin with one column containing
                // just the two corners and shaft. Its next column must
                // fill the entire head at the same width.
                $fringe=$i===$base && $n>=$stem+2 && $bands[$i+1][2]===$span;
                if (abs($span-$expect)>max(3,.15*$peak) || (!$fringe && $n<.30*$span)) return false;
                if ($i>$base && $span>$previous+1) return false;
                $previous=$span;
            }
        }
        return true;
    };
    $forward=$read($bands);
    $back=$read(array_reverse($bands));
    return $forward===$back?null:($forward?'forward':'reverse');
}

function stemStudioFlowConnections(GdImage $page,array $bounds,array $geometry): ?array {
    $nodes=$geometry['boxes'];
    $incoming=$outgoing=[];
    $u=(int)($geometry['axis']==='y');
    foreach ($geometry['paths'] as $path) {
        ['from'=>$a,'to'=>$b,'mark'=>$mark]=$path;
        if ($mark==='unknown') {
            $rows??=stemStudioMarkRows($page,$bounds);
            if (!$rows) return null;
            $local=static fn($box)=>[$box[0]-$bounds['x'],$box[1]-$bounds['y'],$box[2],$box[3]];
            $mark=stemStudioFlowHead($rows,$local($nodes[$a]),$local($nodes[$b]),$u);
        }
        if ($mark==='reverse') [$a,$b]=[$b,$a];
        elseif ($mark!=='forward') return null;
        if (isset($outgoing[$a]) || isset($incoming[$b])) return null;
        $outgoing[$a]=$b;
        $incoming[$b]=$a;
    }
    return ['in'=>$incoming,'out'=>$outgoing];
}

function stemStudioReviewFlowAnswers(array &$q,GdImage $page,array $bounds,array $claims): void {
    if (!$claims) return;
    $endpoint=(bool)array_diff(array_column($claims,'relation'),['next']);
    // A direct food-source question also relies on arrow direction.
    // Reader agreement cannot supply a missing or unreadable arrowhead.
    $geometry=stemStudioArrowGeometry($page,$bounds)??stemStudioOvalGeometry($page,$bounds)??
        stemStudioOvalLineGeometry($page,$bounds);
    if (!$geometry) {
        stemStudioHoldResponseLayout($q,$endpoint?
            _('Check the arrows on the original worksheet. The printed path from start to finish could not be confirmed.'):
            _('Compare the feeding links with the original diagram. The direction of the arrows could not be confirmed.'));
        return;
    }
    $terms=array_unique(array_merge(array_column($claims,'origin'),array_column($claims,'word')));
    $edges=stemStudioFlowConnections($page,$bounds,$geometry);
    // Edge count alone does not rule out a detached cycle. For endpoint
    // questions, follow a single route visiting every printed station.
    if ($endpoint && $edges) {
        $starts=array_diff_key($geometry['boxes'],$edges['in']);
        $at=count($starts)===1?array_key_first($starts):null;
        $seen=[];
        while ($at!==null && !isset($seen[$at])) {
            $seen[$at]=true;
            $at=$edges['out'][$at]??null;
        }
        if ($at!==null || count($seen)!==count($geometry['boxes'])) $edges=null;
    }
    $locations=$edges?stemStudioFlowLocations($page,$geometry['boxes'],$terms):null;
    foreach ($claims as $claim) {
        $node=$locations[$claim['word']]??null;
        if ($node===null || ($claim['relation']!=='next' && count($edges['out'])!==count($geometry['boxes'])-1)) {
            stemStudioHoldResponseLayout($q,
                _('Check the names and arrowheads in this diagram. The path could not be confirmed from the printed labels.'));
            return;
        }
        $match=match ($claim['relation']) {
            'next'=>($edges['out'][$locations[$claim['origin']]]??null)===$node,
            'start'=>!isset($edges['in'][$node]),
            'end'=>!isset($edges['out'][$node])
        };
        if (!$match) {
            stemStudioHoldResponseLayout($q,
                _('Check the diagram and answer key. A printed arrow appears to lead to a different label. Follow each arrow from its tail to its tip before approving.'));
            return;
        }
    }
}
