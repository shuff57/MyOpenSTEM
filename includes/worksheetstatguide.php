<?php
// Contingency tables are used in several different tasks on the same
// page. Prove both margins and locate a requested cell by BOTH axes.
// Only exact expected counts and degrees of freedom become numeric keys.
final class StemStudioStatGuide {
    // Reconstruct four printed responses per interval (z, SE, lower,
    // upper). No exact-match grading for an unstated rounding convention.
    public static function intervals(array $question): ?array {
        $merged=_('Several worksheet blanks share one response field. Check which answers earn credit and split the field or approve it as written.');
        if (($question['sourceWarning']??'')!==$merged.' '.stemStudioLostFieldNotice() ||
            ($question['diagram']['source']??null)!=='geometry-diagram' ||
            !preg_match('/\bconfidence intervals? for percent/i',$question['prompt']) ||
            !preg_match('/\b(\d{1,3}(?:,\d{3})?|\d{4,6}) adults\b.*?\b(\d{1,2})% answered\b.*?'.
                '\b(?:the )?\1 adults were chosen as a simple random sample\b/isu',$question['prompt'],$givens) ||
            !is_array($question['parts']??null) || !array_is_list($question['parts']) ||
            count($question['parts'])<6 || count($question['parts'])>8) return null;
        $q=json_decode(json_encode($question,JSON_THROW_ON_ERROR),true,80,JSON_THROW_ON_ERROR);
        $parts=$q['parts'];
        $last=array_pop($parts);
        $n=(int)str_replace(',','',$givens[1]);
        $p=(int)$givens[2];
        if (min($p,100-$p)*$n<1000 || $p<=0 || $parts[0]['type']!=='number' ||
            array_diff(array_column([...array_slice($parts,1),$last],'type'),['essay']) ||
            !preg_match('/\b'.$p.'%.*\bSE was estimated to be about _+%/isu',$parts[0]['prompt']) ||
            !preg_match('/\b'.$p.'% ± _+%/u',$parts[1]['prompt']) ||
            !preg_match('/\bnormal curve\b.*\babout (\d{2})% sure\b.*\bhow many SE/isu',$parts[2]['prompt'],$about) ||
            !preg_match('/\bwhich of the following statements is true\b/iu',$last['prompt']) ||
            !isset($last['referenceKey']) || !str_contains($last['prompt'],$last['referenceKey'])) return null;
        foreach ([...$parts,$last] as $field)
            if (array_diff(array_keys($field),['type','points','prompt','referenceKey','number','tolerance']) ||
                !is_string($field['prompt']??null)) return null;
        $se=sqrt($p*(100-$p)/$n);
        $approx=round($se,1);
        if (!$approx || (string)$approx!==($parts[0]['number']??null) || ($parts[0]['tolerance']??null)!=='0' ||
            !($z=self::critical((int)$about[1]))) return null;
        $out=[];
        $add=static function ($prompt,$points,$answer) use (&$out) {
            $out[]=['type'=>'essay','prompt'=>trim($prompt),'points'=>$points,'referenceKey'=>$answer];
        };
        $add($parts[0]['prompt'],$parts[0]['points'],sprintf(
            _('SE = √(%1$d × %2$d / %3$d) ≈ %4$s percentage points, or about %5$s to one decimal place.'),
            $p,100-$p,$n,round($se,4),$approx));
        $add(str_replace(['***','**'],'',$parts[1]['prompt']),$parts[1]['points'],sprintf(
            _('This blank has no stated confidence level. The margin is the critical value times the SE. For example, one SE gives about %s percentage points at about 68%% confidence. Accept other consistent examples with the confidence level stated.'),$approx));
        $meaning=preg_replace('/\s*\**This means:\**\s*\[picture\]\s*$/iu','',$parts[2]['prompt']);
        if ($meaning===$parts[2]['prompt'] || !($shared=stemStudioShareCredit($parts[2]['points'],2))) return null;
        $add($meaning."\n"._('Number of standard errors on each side ___'),$shared[0],
            sprintf(_('About %1$s standard errors on each side. The central %2$d%% leaves %3$s%% in each tail.'),
                round($z,3),$about[1],(100-$about[1])/2));
        // The separate interpretation line beside the normal curve is
        // meaningful even though it does not contain an underline.
        $add(_('This means ___ (Use the normal curve.)'),$shared[1],sprintf(
            _('The middle %1$d%% of the normal curve lies between about −%2$s and +%2$s standard errors. For this estimate that gives about %3$s%% to %4$s%%. With repeated sampling, about %1$d%% of intervals made this way would contain the population percentage. Accept an equivalent interpretation of the central area.'),
            $about[1],round($z,2),round($p-$z*$se,1),round($p+$z*$se,1)));
        $levels=[];
        foreach (array_slice($parts,3) as $k=>$part) {
            if (!preg_match('/^([^\n]+)\n(\d{2})% confidence interval\h*=\h*'.$p.
                '%\h*±\h*_+\h*[*×]\h*_+%\h*=\h*\(_+%\h*[-–]\h*_+%\)$/iuD',$part['prompt'],$m) ||
                !($z=self::critical((int)$m[2])) || isset($levels[$m[2]]) ||
                ($k && $heading!==$m[1]) || !($points=stemStudioShareCredit($part['points'],4))) return null;
            $levels[$m[2]]=true;
            $heading=$m[1];
            $label=sprintf(_('%d%% confidence interval'),$m[2]);
            $common=match((int)$m[2]) {68=>1,90=>1.65,95=>2,default=>round($z,2)};
            $add(($k?'':$heading."\n").sprintf(_('%1$s for %2$d%%, multiplier of SE ___'),$label,$p),$points[0],
                sprintf(_('z ≈ %1$s. Allow the classroom approximation %2$s with consistent endpoints.'),round($z,4),$common));
            $add(sprintf(_('%s, SE ___%%'),$label),$points[1],
                sprintf(_('About %1$s percentage points. Accept the earlier rounded SE of %2$s.'),round($se,4),$approx));
            foreach ([-1,1] as $i=>$sign) {
                $add(sprintf($sign<0?_('%s, lower endpoint ___%%'):_('%s, upper endpoint ___%%'),$label),$points[$i+2],
                    sprintf(_('%1$d%% %2$s z × SE ≈ %3$s%% with unrounded inputs. Using %4$s and %5$s gives %6$s%%. Accept consistent rounding.'),
                        $p,$sign<0?'−':'+',round($p+$sign*$z*$se,2),$common,$approx,round($p+$sign*$common*$approx,2)));
            }
        }
        $add(str_replace('***','',$last['prompt'])."\n"._('Statement ___'),$last['points'],$last['referenceKey']);
        if (count($out)!==5+4*count($levels) || count($out)>18) return null;
        foreach ($out as $part) if (substr_count($part['prompt'],'___')!==1) return null;
        $q['parts']=$out;
        unset($q['sourceWarning']);
        return self::layout($q);
    }

    // Central normal quantile for whole percentages between 50% and
    // 99%. Integrate the density symmetrically with Simpson's rule.
    private static function critical(int $level): ?float {
        if ($level<50 || $level>99) return null;
        $low=0.0;
        $high=3.0;
        for ($k=0;$k<36;$k++) {
            $z=($low+$high)/2;
            $h=$z/128;
            $sum=1+exp(-$z*$z/2);
            for ($i=1;$i<128;$i++) $sum+=($i%2?4:2)*exp(-($i*$h)**2/2);
            if (2*$sum*$h/(3*sqrt(2*M_PI))<$level/100) $low=$z;
            else $high=$z;
        }
        return ($low+$high)/2;
    }

    // Reconstruct the same proposal from the student's table on every
    // reopen. A signed guide by itself is not proof of a numeric key.
    public static function proved(array $q): bool {
        if (($q['type']??null)!=='multipart' || !isset($q['responseLayout']) ||
            !str_contains($q['prompt']??'','Observed counts') ||
            !is_array($q['parts']??null) || !in_array('number',array_column($q['parts'],'type'),true) ||
            !($fields=stemStudioGuideFields($q))) return false;
        $base=json_decode(json_encode($q,JSON_THROW_ON_ERROR),true,80,JSON_THROW_ON_ERROR);
        unset($base['responseLayout']);
        if (!array_diff(array_column($q['parts'],'type'),['number'])) {
            foreach ($q['parts'] as $i=>$p) $base['parts'][$i]=['type'=>'essay','prompt'=>$p['prompt'],
                'points'=>$p['points'],'referenceKey'=>$p['number']];
        }
        $again=self::make($base);
        return $again && $again['responseLayout']===$q['responseLayout'] && stemStudioGuideFields($again)===$fields;
    }

    public static function make(array $q): ?array {
        if ($q['type']!=='multipart' || isset($q['responseLayout']) || !is_array($q['parts']??null) ||
            ($q['diagram']['source']??null)!=='geometry-diagram' ||
            !is_string($q['diagram']['params']['diagram']??null) ||
            !preg_match('/χ²|\bchi[- ]square/i',$q['prompt'])) return null;
        $drawing=json_decode($q['diagram']['params']['diagram'],true,24);
        if (!is_array($drawing['labels']??null)) return null;
        $labels=array_column($drawing['labels'],'text');
        if (count(array_filter($labels,'is_string'))!==count($drawing['labels'])) return null;
        $paired=!preg_match('/^Observed counts\h*$/im',$q['prompt']);
        $rows=[];
        foreach (preg_split('/\R/u',$q['prompt']) as $line) {
            if (!str_contains($line,' | ')) {
                if ($rows) break;
                continue;
            }
            $rows[]=array_map('trim',explode('|',str_replace('**','',$line)));
        }
        if (!($table=self::counts($rows,$paired,$labels))) return null;
        if ($paired) return self::printout($q,$table);
        return self::inference($q,$table)??self::cells($q,$table);
    }

    private static function counts(array $rows,bool $paired,array $labels): ?array {
        if (count($rows)<4 || count($rows)>10 || count($rows[0])<4 || count($rows[0])>10) return null;
        $head=array_shift($rows);
        $width=count($head);
        $total=array_pop($head);
        $corner=array_shift($head);
        if (!in_array(strtolower($total),['total','all'],true) ||
            count(array_unique(array_map('strtolower',$head)))!==count($head) || in_array('',$head,true)) return null;
        $titles=array_column($rows,0);
        if (count(array_unique(array_map('strtolower',$titles)))!==count($rows) || in_array('',$titles,true) ||
            strcasecmp(array_pop($titles),$total)!==0) return null;
        $shown=array_values(array_filter([$corner,...$head,$total],static fn($s)=>$s!==''));
        $matrix=$given=[];
        foreach ($rows as $i=>$parts) {
            if (count($parts)!==$width) return null;
            $shown[]=array_shift($parts);
            foreach ($parts as $j=>$text) {
                if (!preg_match('/^(0|[1-9]\d{0,5})'.($paired?'\h+(\d{1,6}(?:\.\d{1,4})?)':'').'$/uD',$text,$m))
                    return null;
                $shown[]=$m[1];
                $matrix[$i][$j]=(int)$m[1];
                if ($paired) $shown[]=$given[$i][$j]=$m[2];
            }
        }
        // Reject detached drawings. The second reader must still check
        // the positions and the actual source pixels, including headers.
        $offset=array_search($shown[0],$labels,true);
        if ($offset===false || array_slice($labels,$offset,count($shown))!==$shown) return null;
        $cols=array_pop($matrix);
        $grand=array_pop($cols);
        if (!$grand || min($cols)<1 || $grand!==array_sum($cols)) return null;
        $entries=[];
        $sum=0;
        foreach ($matrix as $i=>$r) {
            $margin=array_pop($r);
            if (!$margin || array_sum($r)!==$margin) return null;
            foreach ($r as $j=>$obs) {
                $expected=$margin*$cols[$j]/$grand;
                if ($paired && !self::rounded($given[$i][$j],$expected)) return null;
                $value=($obs-$expected)**2/$expected;
                $entries[]=[$titles[$i],$head[$j],$obs,$expected,$value];
                $sum+=$value;
            }
            if ($paired && (float)$given[$i][$width-2]!==floatval($margin)) return null;
        }
        foreach ($cols as $j=>$col) {
            if ($col!==array_sum(array_column($matrix,$j))) return null;
            if ($paired && (float)$given[count($matrix)][$j]!==floatval($col)) return null;
        }
        if ($paired && (float)$given[count($matrix)][$width-2]!==floatval($grand)) return null;
        return ['entries'=>$entries,'df'=>(count($titles)-1)*(count($head)-1),'chi'=>$sum,
            'rows'=>$titles,'cols'=>$head];
    }

    private static function rounded(string $printed,float $value): bool {
        if (!preg_match('/^\d{1,6}(?:\.(\d{1,6}))?$/D',$printed,$m)) return false;
        return round($value,strlen($m[1]??''))===(float)$printed;
    }

    private static function layout(array $q): array {
        $q['responseLayout']=['owner'=>0,'figureBox'=>[],'fields'=>array_map(
            static fn($p)=>['kind'=>$p['type']==='number'?'value':'written','box'=>[]],$q['parts'])];
        return $q;
    }

    private static function inference(array $q,array $table): ?array {
        if (array_column($q['parts'],'type')!==['essay','number','number'] ||
            !preg_match('/\b(?:state|write)\b.*(?:H₀|hypotheses)/iu',$q['parts'][0]['prompt']) ||
            !preg_match('/\bexpected (?:count|frequency)\b/i',$q['parts'][1]['prompt']) ||
            !preg_match('/\bdegrees of freedom\b/i',$q['parts'][2]['prompt']) ||
            (string)$table['df']!==$q['parts'][2]['number']) return null;
        $requested=$q['parts'][1]['prompt'];
        $matches=[];
        foreach ($table['entries'] as [$row,$col,,$expected]) {
            if (preg_match('/\b'.preg_quote($row,'/').'\b/iu',$requested) &&
                (preg_match('/\b'.preg_quote($col,'/').'\b/iu',$requested) ||
                 (preg_match('/\b(\pL+) \('.preg_quote($col,'/').'\)/iu',$q['prompt'],$m) &&
                  preg_match('/\b'.preg_quote($m[1],'/').'\b/iu',$requested)))) $matches[]=$expected;
        }
        if (count($matches)!==1 || floor($matches[0])!==(float)$matches[0] ||
            (string)$matches[0]!==$q['parts'][1]['number']) return null;
        return self::layout($q);
    }

    private static function cells(array $q,array $table): ?array {
        if (count($table['entries'])!==count($q['parts']) || count($q['parts'])>8 ||
            array_diff(array_column($q['parts'],'type'),['essay'])) return null;
        $expected=str_contains($q['prompt'],"\nExpected counts\n");
        $name=$expected?'Expected counts':'Contribution of each cell';
        $grid=explode("\n".$name."\n",$q['prompt']);
        if (count($grid)!==2) return null;
        $lines=explode("\n",$grid[1]);
        if (array_map('trim',explode('|',array_shift($lines)))!==['',...$table['cols']]) return null;
        foreach ($table['rows'] as $row) {
            if (!$lines || array_map('trim',explode('|',array_shift($lines)))!==[$row,...array_fill(0,count($table['cols']),'')])
                return null;
        }
        if (count($lines)!==1) return null;
        foreach ($table['entries'] as $i=>[$row,$col,$obs,$e,$contribution]) {
            $p=$q['parts'][$i];
            if (!preg_match('/^(?:Question \d+, )?'.preg_quote($name.' table, '.$row.' row, '.$col.' column: ','/').
                '_+$/iuD',$p['prompt']) || floor($e)!==(float)$e) return null;
            if ($expected) {
                if ((string)$e!==($p['referenceKey']??null)) return null;
                $q['parts'][$i]=['type'=>'number','prompt'=>$p['prompt'],'points'=>$p['points'],
                    'number'=>(string)$e,'tolerance'=>'0'];
            } else {
                $key=$p['referenceKey']??'';
                if (!self::rounded($key,$contribution)) return null;
                $q['parts'][$i]['referenceKey']=sprintf(
                    _('(%1$d − %2$d)² / %2$d ≈ %3$s. Accept the exact value or a consistently rounded result.'),$obs,$e,$key);
            }
        }
        return self::layout($q);
    }

    // For even degrees of freedom the upper-tail probability is a
    // finite sum. Check the proposed rounded critical value by bracketing
    // alpha at the two rounding boundaries, without a lookup table.
    private static function tail(float $x,int $df): float {
        $term=$sum=1.0;
        for ($i=1;$i<$df/2;$i++) $sum+=$term*=$x/(2*$i);
        return exp(-$x/2)*$sum;
    }

    private static function printout(array $q,array $table): ?array {
        $df=$table['df'];
        if ($df%2 || !preg_match('/\bchi[- ]square\s*=\s*(\d+\.\d+)\s+with\s+d\.\s*f\.\s*=\s*(\d+)\s*$/iuD',
                $q['prompt'],$summary) || (string)$df!==$summary[2] || !self::rounded($summary[1],$table['chi']) ||
            array_column($q['parts'],'type')!==['number','essay','essay','essay'] ||
            !preg_match('/\bcritical value\b.*α\h*=\h*(0\.\d{1,5})/iu',$q['parts'][0]['prompt'],$m) ||
            !preg_match('/\bconclusion\b/i',$q['parts'][1]['prompt']) ||
            !preg_match('/\bcontribution\b/i',$q['parts'][3]['prompt'])) return null;
        $key=$q['parts'][0]['number']??'';
        if (!preg_match('/^\d{1,4}\.(\d{2,6})$/D',$key,$digits)) return null;
        $radius=0.5*10**-strlen($digits[1]);
        if ($m[1]<=0 || self::tail($key-$radius,$df)<$m[1] || self::tail($key+$radius,$df)>$m[1]) return null;
        $p=$q['parts'][0];
        $q['parts'][0]=['type'=>'essay','prompt'=>$p['prompt'],'points'=>$p['points'],
            'referenceKey'=>sprintf(_('Approximately %1$s, using the upper tail at α = %2$s with %3$d degrees of freedom. Accept equivalent rounding from a table or calculator.'),$key,$m[1],$df)];
        return self::layout($q);
    }
}
