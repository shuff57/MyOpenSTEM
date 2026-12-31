<?php
// Unconnected XY observations on a blank first-quadrant grid. The printed
// table and a second, complete reading must agree, including repetitions.
// Only the plotted pairs are graded. A visual fit is a written response.
const STEM_STUDIO_SCATTER_AUDIT = <<<'AUDIT'
For scatterSource read ONLY the original page. For a task to construct a scatter plot on a blank linear first-quadrant grid with X horizontal and Y vertical, transcribe its exercise label and every X,Y observation in printed order (read down each mini-table, then the next table). Include every repeated observation. Write pairs as x,y separated by semicolons, no thousands separators. Set fit=true only if the task ALSO asks for the slope-intercept equation of a line of best fit. Set plain=true only for an unannotated grid with origin 0,0, no extra marks, no units, no other instructions such as required scale, rounding or fitting method, and only the table of X and Y observations. For all other tasks or any uncertainty return plain=false, fit=false and empty strings.
AUDIT;

function stemStudioScatterSchema(): array {
    $fields=array_fill_keys(['label','pairs'],['type'=>'string'])+
        array_fill_keys(['plain','fit'],['type'=>'boolean']);
    return ['type'=>'object','additionalProperties'=>false,'properties'=>$fields,'required'=>array_keys($fields)];
}

// Use integer thousandths throughout the grid and coordinate comparisons.
// Keep at most ten major intervals and at most ten exact entry steps each.
function stemStudioScatterAxis(array $values,string $label): ?array {
    $max=max($values);
    if ($max<=0 || $max>90000000) return null;
    foreach ([1,10,100,1000,10000,100000,1000000,10000000] as $base) {
        foreach ([1,2,5] as $multiple) {
            $step=$base*$multiple;
            $count=intdiv($max+$step-1,$step);
            if ($count>10) continue;
            if ($count*$step>99999000) return null;
            foreach ([1,2,5,10] as $divisions) {
                if ($step%$divisions) continue;
                $minor=intdiv($step,$divisions);
                foreach ($values as $v) if ($v%$minor) continue 2;
                return ['min'=>0,'max'=>$count*$step/1000,'step'=>$step/1000,
                    'divisions'=>$divisions,'label'=>$label];
            }
            return null;
        }
    }
    return null;
}

function stemStudioScatterPairs(string $table,bool $printed): ?array {
    if (strlen($table)>1000) return null;
    $n=$printed?'(?:[1-9]\d{0,1},\d{3}|[1-9]\d{0,4}|0)':'(?:[1-9]\d{0,4}|0)';
    $n.='(?:\.\d{1,3})?';
    $sep=$printed?'\h*\|\h*':'\h*,\h*';
    $pairs=[];
    foreach (preg_split($printed?'/\R\h*\R/u':'/;/D',trim($table)) as $group) {
        $lines=preg_split('/\R/u',trim($group));
        if ($printed && !preg_match('/^X\h*\|\h*Y$/iD',array_shift($lines))) return null;
        if (!$lines || (!$printed && count($lines)!==1)) return null;
        foreach ($lines as $line) {
            if (count($pairs)>=12 || !preg_match('/^('.$n.')'.$sep.'('.$n.')$/D',trim($line),$m)) return null;
            $pair=[];
            foreach ([$m[1],$m[2]] as $value) $pair[]=(int)round((float)str_replace(',','',$value)*1000);
            $pairs[]=$pair;
        }
    }
    return count($pairs)>=4?$pairs:null;
}

function stemStudioScatterFit(array $pairs): ?string {
    // Keep repeated points in the least-squares sums. For stability, center
    // both coordinates before computing the covariance and variance.
    $x=array_column($pairs,0);
    $y=array_column($pairs,1);
    $xm=array_sum($x)/count($x);
    $ym=array_sum($y)/count($y);
    $xx=$xy=0.0;
    foreach ($pairs as [$a,$b]) {
        $xx+=($a-$xm)**2;
        $xy+=($a-$xm)*($b-$ym);
    }
    if ($xx<=0) return null;
    $m=$xy/$xx;
    $b=($ym-$m*$xm)/1000;
    $format=static fn($v)=>rtrim(rtrim(number_format($v,8,'.',''),'0'),'.');
    if ((abs($m)>0 && abs($m)<1e-8) || (abs($b)>1e-10 && abs($b)<1e-8)) return null;
    if (abs($b)<1e-10) $b=0;
    $equation='y ≈ '.$format($m).'x '.($b<0?'−':'+').' '.$format(abs($b));
    return sprintf(_('Least-squares reference using all %d observations, including any repeats. %s. Accept a reasonable line of best fit from the graph.'),
        count($pairs),$equation);
}

function stemStudioScatterPlan(array $q): ?array {
    $fit=($q['type']??null)==='multipart';
    if (($q['worksheetImport']??null)!==true || (!$fit && ($q['type']??null)!=='essay') ||
        !is_string($q['prompt']??null) || strlen($q['prompt'])>1200 ||
        !empty($q['sourceWarning']) || !empty($q['sourcePointsReview']) ||
        array_intersect(array_keys($q),['figure','variants','qid','pin','table','tableCells','bestOf','sketch',
            'units','tolerance','sigfigs','rubric','missingImage','regionGraph','linePractice','numericPractice','sourceDetached']) ||
        !is_string($q['diagram']['id']??null) || !preg_match('/^studio-[0-9a-f]{64}$/D',$q['diagram']['id']) ||
        array_diff(array_keys($q['diagram']),['id','alt']) ||
        !preg_match('/^((?:Construct|Draw|Make) a scatter plot\.)(?: (Find the slope-intercept form of the equation of the line that best fits the data\.))?\R(.+)$/isD',
            trim($q['prompt']),$m) || $fit!==($m[2]!=='') || !($data=stemStudioScatterPairs($m[3],true))) return null;
    $layout=$q['responseLayout']??null;
    if (($layout['owner']??null)!==($fit?1:0) || !stemStudioSourceRect($layout['figureBox']??null) ||
        !is_array($layout['fields']??null) || count($layout['fields'])!==($fit?2:1) ||
        ($layout['fields'][0]['kind']??null)!=='drawing' || ($layout['fields'][0]['box']??null)!==[] ||
        stemStudioResponseSpaces($q)!==[]) return null;
    if (!$fit && array_key_exists('parts',$q)) return null;
    if ($fit) {
        if (!is_array($q['parts']??null) || !array_is_list($q['parts']) || count($q['parts'])!==2 ||
            ($layout['fields'][1]['kind']??null)!=='value' || ($layout['fields'][1]['box']??null)!==[]) return null;
        foreach ($q['parts'] as $k=>$part) if (($part['type']??null)!=='essay' || ($part['prompt']??null)!==$m[$k+1] ||
            array_diff(array_keys($part),['type','prompt','points','referenceKey'])) return null;
    }
    $graph=['connect'=>false,'scatter'=>true,'locks'=>array_fill(0,count($data),[null,null])];
    foreach (['x','y'] as $k=>$name) {
        $axis=stemStudioScatterAxis(array_column($data,$k),strtoupper($name));
        if (!$axis) return null;
        $graph[$name]=$axis;
    }
    $targets=$texts=[];
    foreach ($data as [$x,$y]) {
        $targets[]=[$x/1000,$y/1000,1];
        $texts[]=($x/1000).','.($y/1000);
    }
    $reference=_('Plot the points without connecting them.').' ('.implode('), (',$texts).').';
    $line=$fit?stemStudioScatterFit($data):null;
    if ($fit && !$line) return null;
    return ['graph'=>$graph,'labels'=>substr('ABCDEFGHIJKL',0,count($data)),'targets'=>$targets,
        'pairs'=>$data,'texts'=>$texts,'reference'=>$reference,'line'=>$line,'heading'=>$m[1]];
}

function stemStudioApplyScatterAudit(array &$q,array $r,array $check): void {
    $audit=$check['scatterSource']??null;
    if (($audit['plain']??null)!==true || ($r['kind']??null)!=='schematic' || ($r['settings']??null)!=='' ||
        !is_string($audit['label']??null) || !is_string($r['label']??null) || !is_string($audit['pairs']??null) ||
        !preg_match('/^[1-9]\d?[.)]?$/D',trim($r['label'])) ||
        rtrim(trim($r['label']),'.)')!==rtrim(trim($audit['label']),'.)') ||
        !stemStudioSourcePass($check) || !stemStudioPageConfirmed($q) || !stemStudioSourceReady($q) ||
        array_intersect(array_keys($q),['approved','answerSeal','answerCheck','referenceKey']) ||
        !($plan=stemStudioScatterPlan($q)) || ($audit['fit']??null)!==($plan['line']!==null) ||
        ($check['responseCount']??null)!==($plan['line']?2:1) ||
        stemStudioScatterPairs($audit['pairs'],false)!==$plan['pairs']) return;
    $trial=$q;
    if ($plan['line']) {
        foreach ($q['parts'] as $part) if (isset($part['referenceKey'])) return;
        $trial['parts'][0]['referenceKey']=$plan['reference'];
        $trial['parts'][1]['referenceKey']=$plan['line'];
    } else $trial['referenceKey']=$plan['reference'];
    $trial['scatterGraph']=true;
    $trial['answerCheck']='scatter-points';
    $trial['answerSeal']=stemStudioAnswerSeal($trial);
    if (!is_string($trial['answerSeal'])) return;
    stemStudioUpdateVerification($trial);
    if (!empty($trial['verified'])) $q=$trial;
}

function stemStudioScatterGradePlan(array $q): ?array {
    if (($q['scatterGraph']??null)!==true || !($plan=stemStudioScatterPlan($q))) return null;
    if (($q['approved']??false)!==true && (($q['answerCheck']??null)!=='scatter-points' ||
        !is_string($q['answerSeal']??null) || !stemStudioPageConfirmed($q) || !stemStudioSourceReady($q) ||
        stemStudioAnswerSeal($q)!==$q['answerSeal'])) return null;
    $part=$plan['line']?$q['parts'][0]:$q;
    if (($part['referenceKey']??null)!==$plan['reference'] ||
        ($plan['line'] && ($q['parts'][1]['referenceKey']??null)!==$plan['line'])) return null;
    return $plan;
}

function stemStudioScatterQuestion(array $q,array $plan,int $points): array {
    $multi=$plan['line']!==null;
    $at=$multi?'[0]':'';
    $box=$multi?'$thisq*1000+1':'$thisq';
    $graph=strtr(base64_encode(json_encode($plan['graph'],JSON_THROW_ON_ERROR)),'+/','-_');
    $labels=$plan['labels'];
    $goals=[];
    foreach ($plan['targets'] as $pair) $goals[]='array('.implode(',',$pair).')';
    $control=[];
    if ($multi) {
        [$weights,$total]=parseQuestionPartPoints(array_map(static fn($p)=>(string)($p['points']??''),$q['parts']));
        if ($total!==$points) throw new InvalidArgumentException(_('The part points must add up to the question total.'));
        $control=['$anstypes = "string,essay"','$answeights = '.json_encode($weights,JSON_THROW_ON_ERROR)];
    }
    $control=array_merge($control,['loadlibrary("figurepoints")',
        '$answerformat'.$at.' = "figurepoints"',
        '$response = $stuanswers[$thisq]'.$at,
        '$sim = figurepointsgraphsetup('.$box.',"'.$labels.'","'.$graph.'")',
        '$goal = array('.implode(',',$goals).')',
        '$credit = figurepointsgraphcredit($response,"'.$graph.'",$goal,"point")',
        '$answer'.$at.' = figurepointsscore($response,$credit)',
        '$partialcredit'.$at.' = figurepointspartial($response,$credit)',
        '$showanswer'.$at.' = figurepointskey("'.$labels.'",$goal)']);
    $table='<div style="display:flex;flex-wrap:wrap;gap:0.75em;align-items:flex-start">';
    foreach (array_chunk($plan['targets'],5) as $chunk) {
        $table.='<table class="gridded"><thead><tr><th scope="col">X</th><th scope="col">Y</th></tr></thead><tbody>';
        foreach ($chunk as [$x,$y]) $table.='<tr><td>'.$x.'</td><td>'.$y.'</td></tr>';
        $table.='</tbody></table>';
    }
    $text=encodeQuickQuestionText($plan['heading']).$table."</div>\n".
        '<p>'.encodeQuickQuestionText(_('Place one point per row in any order. Include repeated points.')).'</p>'."\n".
        '$sim'."\n".'<p>Point coordinates $answerbox'.$at.'</p>';
    if ($multi) $text.="\n\n".'<p>'.encodeQuickQuestionText($q['parts'][1]['prompt']).'</p>'."\n".'$answerbox[1]';
    return ['type'=>$multi?'multipart':'string','description'=>mb_substr(Sanitize::stripHtmlTags($q['prompt']),0,254),
        'text'=>$text,'control'=>implode("\n",$control),'points'=>$points];
}

function stemStudioScatterAttempts(array $plan): array {
    $pairs=$plan['texts'];
    $reversed=implode(';',array_reverse($pairs));
    $pairs[0]='-';
    return [[$reversed,1],[implode(';',$pairs),1-1/count($pairs)],['wrong',0]];
}
