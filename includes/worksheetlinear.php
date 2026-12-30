<?php
require_once __DIR__.'/stemstudiotemplatepage.php';
require_once __DIR__.'/worksheetpracticegrid.php';

// Validate everything around the equation. In particular, a second task,
// domain restriction or change of scale must not disappear in a version.
function stemStudioLinearDirections(string $template,bool $givens=false): ?bool {
    // The document reader can retain bold emphasis around an entire
    // instruction line. Remove only balanced line wrappers for parsing.
    $template=preg_replace('/^\h*\*\*([^*\r\n]+)\*\*\h*$/mu','$1',$template);
    if ($template===null) return null;
    $text=trim(preg_replace('/\s+/u',' ',strtr($template,[
        '‑'=>'-','‐'=>'-','\(y\)'=>'y'
    ])));
    $marker='{{equation}}';
    foreach ([['\(','\)'],['\[','\]'],['$','$']] as [$open,$close]) {
        $text=preg_replace('~'.preg_quote($open,'~').' *'.preg_quote($marker,'~').' *'.preg_quote($close,'~').'~',$marker,$text);
    }
    $number='[1-9]\d{0,2}[.)] *';
    if (preg_match("~^$number~",$text,$n)) {
        $text=substr($text,strlen($n[0]));
        $number='';
    }
    // Preserve a printed topic and repeated page directions on the card.
    // Match only a complete heading followed by an actual graphing task.
    $form='slope[- ]intercept';
    $topic='(?:Graphing (?:linear (?:equations|functions)|lines)(?: in '.$form.' form)?|'.
        'Graphing '.$form.' equations|'.$form.' form|Graphing (?:in )?y *= *m *x *\+ *b)';
    $intro='Graph (?:the )?lines (?:from|in) '.$form.' form';
    $text=preg_replace('~^(?:\d{1,2}[-–]\d{1,2} )?(?:skills )?practice +(?='.$topic.'[.:]? )~iuD','',$text);
    $text=preg_replace('~^'.$topic.'[.:]? +(?=(?:Graph|Plot|Draw|Sketch|Given) )~iD','',$text);
    $method='(?:the )?slope and (?:the )?y[- ]intercept';
    if ($givens) return preg_match('~^Given '.$method.',? graph (?:each|the) line[.:] +'.
        preg_quote($marker,'~').'\.?$~iD',$text)?true:null;
    if (preg_match('~^Graph (?:each|the) (?:line|equation) using '.$method.'[.:] +'.
        preg_quote($marker,'~').'\.?$~iD',$text)) return true;
    $text=preg_replace('~^'.$intro.'[.:] +(?=Graph )~iD','',$text);
    $graph='(?:Graph|'.$intro.'|Graph (?:a line|lines) for each (?:linear )?equation|'.
        'Graph (?:the following|these) (?:linear )?(?:equations|functions|lines)|(?:Graph|Draw|Sketch|Plot) (?:(?:each|the|this) )?(?:line|(?:linear )?(?:function|equation))'.
        '(?: on the (?:coordinate )?(?:grid|plane))?)';
    $units='(?:Each square represents one unit on both axes|One square is one unit on each axis)';
    $points='(?:the )?y[- ]intercept and (?:at least )?(?:one other|one more|one additional|another) point'.
        '(?: on the line)?(?:(?:,? |\. )(?:and |then )?draw (?:the|a) (?:straight )?line(?: through (?:them|the points))?)?';
    $plot='Plot '.$points;
    $by='by plotting '.$points;
    $slot=($number!==''?'(?:'.$number.')?':'').preg_quote($marker,'~');
    $separator='(?:[.:] *| )';
    $directions=$graph.$separator.'(?:'.$units.'\. )?';
    // The line board labels plotted intercepts with their coordinates.
    // An instruction to calculate or state a separate value still requires
    // a different response and must not be absorbed by this one.
    $mark='(?:Plot and label|Mark and label|Label|Mark) (?:the |its )?y[- ]intercept';
    if (preg_match('~^(?:'.$graph.'(?: and |[.:] )'.$mark.$separator.$slot.'|'.
        $directions.$slot.'\. '.$mark.')\.?$~iD',$text)) return true;
    if (preg_match('~^'.$directions.$slot.'\.?$~iD',$text)) return false;
    if (preg_match('~^(?:(?:(?:'.$directions.')?'.$plot.'|'.$graph.' '.$by.')'.$separator.$slot.
        '|'.$directions.$slot.'(?:\. '.$plot.'| '.$by.'))\.?$~iD',$text)) return true;
    return null;
}

// Accept only an implicit unit slope, a signed integer or a simple fraction.
// Never collapse spaces between digits or reinterpret a mixed number.
function stemStudioLinearCoefficient(string $term): ?array {
    $term=trim(str_replace('−','-',preg_replace('/\s+/u',' ',$term)));
    if ($term==='' || $term==='-') return [$term===''?1:-1,1];
    if (preg_match('~^(-?) *([1-9]\d?)$~D',$term,$m)) return [$m[1]==='-'?-(int)$m[2]:(int)$m[2],1];
    $term=preg_replace('~^\( *(-?[1-9]\d?) *\) */ *\( *([1-9]\d?) *\)$~D','$1/$2',$term);
    if (preg_match('~^(-?) *\( *([^()]+?) *\)$~D',$term,$m)) $term=$m[1].$m[2];
    if (preg_match('~^(-?) *\\\\[dt]?frac *\{ *(-?) *([1-9]\d?) *\} *\{ *([1-9]\d?) *\}$~D',$term,$m)) {
        if ($m[1]!=='' && $m[2]!=='') return null;
        $term=$m[1].$m[2].$m[3].'/'.$m[4];
    }
    if (!preg_match('~^(-?) *([1-9]\d?) */ *([1-9]\d?)$~D',$term,$m) || $m[3]==='1') return null;
    return [$m[1]==='-'?-(int)$m[2]:(int)$m[2],(int)$m[3]];
}

// Supply a draft key for a printed equation with two named blanks. This
// replaces only the writer. The blind field solver still has to read both
// blanks, and any source warnings still require their own comparison.
function stemStudioFillLineFields(array &$q): bool {
    if (($q['type']??null)!=='multipart' || empty($q['worksheetImport']) || !empty($q['approved']) ||
        !empty($q['sourceWarning']) || !is_string($q['prompt']??null) ||
        array_intersect(array_keys($q),['diagram','figure','missingImage','responseLayout','pin','tableCells',
            'referenceKey','rubric','variants','qid','answerCheck','answerSeal','tolerance','units','sigfigs',
            'sourcePointsReview','slopeConflict']) ||
        !is_array($q['parts']??null) || array_keys($q['parts'])!==[0,1]) return false;
    foreach ($q['parts'] as $part) {
        if (($part['type']??null)!=='essay' || !is_string($part['prompt']??null) ||
            array_diff(array_keys($part),['prompt','type','points'])) return false;
    }
    if (!preg_match('/^(\d{1,3}[.)] *)?slope$/iD',trim($q['parts'][0]['prompt']),$first) ||
        !preg_match('/^(\d{1,3}[.)] *)?y[- ]intercept$/iD',trim($q['parts'][1]['prompt']),$second) ||
        ($first[1]??'')!==($second[1]??'')) return false;
    $text=trim(preg_replace('/\s+/u',' ',str_replace('−','-',$q['prompt'])));
    $heading='(?:(?:(?:\d{1,2}[-–]\d{1,2} )?(?:skills )?practice )?slope[- ]intercept form[.:]? )?';
    if (!preg_match('~^'.$heading.'(?:state|find|identify) (?:the )?slope and (?:the )?y[- ]intercept '.
        '(?:of|for) (?:the graph of )?(?:each|the) (?:equation|line)[.:] (.{1,96})$~iuD',$text,$m)) return false;
    $eq=$m[1];
    if (str_starts_with($eq,'\(') && str_ends_with($eq,'\)')) $eq=trim(substr($eq,2,-2));
    if (preg_match('~^y *= *([^x=]*)x(?: *([+-]) *(\d{1,3}))?$~D',$eq,$m)) {
        if (!($slope=stemStudioLinearCoefficient($m[1]))) return false;
        [$n,$d]=$slope;
        $b=(($m[2]??'')==='-'?-1:1)*(int)($m[3]??0);
    } elseif (preg_match('~^(-?[1-9]\d?|-?) *x *([+-]) *([1-9]\d?)?y *= *(-?\d{1,3})$~D',$eq,$m)) {
        if (!($slope=stemStudioLinearCoefficient($m[1]))) return false;
        $sign=$m[2]==='-'?-1:1;
        $n=-$sign*$slope[0];
        $d=(int)($m[3]?:1);
        if ((int)$m[4]%$d) return false;
        $b=$sign*intdiv((int)$m[4],$d);
    } else return false;
    $g=stemStudioGcd(abs($n),$d);
    $n=intdiv($n,$g);
    $d=intdiv($d,$g);
    foreach ([$n,$b] as $i=>$number) {
        if ($i===0 && $d>1) $q['parts'][$i]['referenceKey']="$n/$d";
        else $q['parts'][$i]=array_replace($q['parts'][$i],['type'=>'number','number'=>(string)$number,'tolerance'=>'0']);
    }
    stemStudioUpdateVerification($q);
    return true;
}

// A reduced slope m/d has its nearest other lattice crossings exactly d
// columns and |m| rows from the intercept. Check both directions in integers.
function stemStudioLinearFamily(array $item): ?array {
    $diagram=$item['diagram']??null;
    $prompt=$item['prompt']??null;
    if (($item['worksheetImport']??null)!==true || ($item['type']??null)!=='essay' ||
        !is_string($prompt) || strlen($prompt)>1500 || str_contains($prompt,chr(0)) || str_contains($prompt,'{{equation}}') ||
        array_intersect(array_keys($item),['parts','pin','figure','table','tableCells','variants','missingImage','bestOf','qid']) ||
        (array_key_exists('rubric',$item) && (!is_string($item['rubric']) || trim($item['rubric'])!=='')) ||
        !is_array($diagram) || ($diagram['source']??null)!=='coordinate-grid' ||
        array_diff(array_keys($diagram),['id','alt','source','params','originalCrop']) || !is_array($diagram['params']??null)) return null;
    if (array_key_exists('responseLayout',$item)) {
        $layout=$item['responseLayout'];
        $fields=$layout['fields']??null;
        if (!is_array($layout) || ($layout['owner']??null)!==0 || !is_array($fields) ||
            count($fields)!==1 || ($fields[0]['kind']??null)!=='drawing') return null;
    }
    if (array_key_exists('originalCrop',$diagram)) {
        $crop=$diagram['originalCrop'];
        if (!is_array($crop) || count($crop)!==2 || !is_string($crop['alt']??null) ||
            !is_string($crop['id']??null) || !preg_match('/^studio-[0-9a-f]{64}$/D',$crop['id'])) return null;
    }
    $params=$diagram['params'];
    $x=$params['xmax']??null;
    $y=$params['ymax']??null;
    $stride=array_search($params['xnum']??null,[0=>'No numbers',1=>'Every line',2=>'Every 2nd line',
        5=>'Every 5th line',10=>'Every 10th line'],true);
    if ($stride===false) return null;
    $blank=stemStudioBlankGridSpec(['allBlankUnitGrids'=>true,'numbered'=>$stride!==0,
        'numberEvery'=>$stride?:1,'xHalf'=>$x,'yHalf'=>$y]);
    if (!$blank || count($params)!==count($blank['params'])) return null;
    foreach ($blank['params'] as $key=>$value) if (($params[$key]??null)!==$value) return null;

    $bounds=['xmin'=>-$x,'xmax'=>$x,'ymin'=>-$y,'ymax'=>$y];
    if (array_key_exists('sketch',$item)) {
        $sketch=$item['sketch'];
        if (!is_array($sketch) || ($sketch['mode']??null)!=='line' || count($sketch)!==5 || max($x,$y)>12) return null;
        foreach ($bounds as $k=>$value) if (($sketch[$k]??null)!==$value) return null;
    }
    // Keep the variable in the numerator when that is how the paper
    // presents the fraction. A sum, product or mixed number is not x/d.
    $variableFraction='(?|x\s*/\s*([1-9]\d?)|\(x\)\s*/\s*\(([1-9]\d?)\)|'.
        '\\\\[dt]?frac\s*\{\s*x\s*\}\s*\{\s*([1-9]\d?)\})';
    $offsetPattern='(?:\s*([+−-])\s*([1-9]\d?))?';
    $divided=preg_match('~\by\s*=\s*([−-]?)\s*'.$variableFraction.$offsetPattern.'~u',$prompt,$match,PREG_OFFSET_CAPTURE);
    $horizontal=false;
    // Some exercises print m and b separately. Keep those givens separate
    // in every version, so graphing never supplies the equation as a hint.
    $givens=preg_match('~\bslope\h*=\h*([^,\r\n]{1,48})\h*,\s*y[- ]intercept\h*=\h*([^,\r\n]{1,24})\h*$~iuD',
        $prompt,$values,PREG_OFFSET_CAPTURE)===1;
    if ($givens) {
        $unwrap=static function (string $value): string {
            $value=trim($value);
            return str_starts_with($value,'\(') && str_ends_with($value,'\)')?trim(substr($value,2,-2)):$value;
        };
        $coefficient=$unwrap($values[1][0]);
        $intercept=$unwrap($values[2][0]);
        if (!preg_match('/\d/',$coefficient) || !preg_match('/^(?:[−-]?[1-9]\d?|0)$/uD',$intercept)) return null;
        $slope=stemStudioLinearCoefficient($coefficient);
        $offset=(int)str_replace('−','-',$intercept);
        $match=$values;
        $divided=false;
    } elseif ($divided) {
        $den=(int)$match[2][0];
        if ($den<2) return null;
        $slope=[$match[1][0]===''?1:-1,$den];
        $signIndex=3;
    } elseif (preg_match('~\by\s*=\s*(?!\s*m\s*x\s*\+\s*b\b)([^x=]{0,80}?)x'.$offsetPattern.'~u',$prompt,$match,PREG_OFFSET_CAPTURE)) {
        $slope=stemStudioLinearCoefficient($match[1][0]);
        $signIndex=2;
    } elseif (preg_match('~\by\s*=\s*([+−-]?)\s*([1-9]\d?)~u',$prompt,$match,PREG_OFFSET_CAPTURE)) {
        $slope=[0,1];
        $horizontal=true;
        $signIndex=1;
    } else return null;
    $template=substr_replace($prompt,'{{equation}}',$match[0][1],strlen($match[0][0]));
    $requireIntercept=stemStudioLinearDirections($template,$givens);
    if ($requireIntercept===null || !$slope) return null;
    [$numerator,$denominator]=$slope;
    if (!$givens) $offset=isset($match[$signIndex+1])?(in_array($match[$signIndex][0],['','+'],true)?1:-1)*(int)$match[$signIndex+1][0]:0;
    if ($denominator>$x || abs($offset)>$y) return null;
    // A steep reduced fraction can leave only the intercept at a whole
    // intersection. Its nearest half-unit crossing is (d/2, b + m/2)
    // or its reflection. Keep the same precision in every variation.
    $subdivisions=abs($numerator)>$y+abs($offset)?2:1;
    if ($subdivisions===2 && ($denominator===1 || abs($numerator)>2*($y+abs($offset)))) return null;

    // Keep the original signs, one- or two-digit terms, presence of an
    // intercept, unit numerator, and proper vs improper fraction. Rank small
    // changes first. Never substitute a different family for a lone example.
    $near=static function(int $v,int $limit,bool $unit): array {
        $a=abs($v);
        if (!$a || ($unit && $a===1)) return [$v];
        $list=range($a>=10?10:($unit?2:1),min($a>=10?$limit:9,$limit));
        if ($v<0) $list=array_map(static fn($n)=>-$n,$list);
        usort($list,static fn($p,$q)=>abs($p-$v)<=>abs($q-$v));
        return $list;
    };
    $numerators=$near($numerator,2*$subdivisions*$y,true);
    $denominators=$near($denominator,$x,true);
    $offsets=$near($offset,$y,false);
    $rows=[];
    foreach ($denominators as $d) foreach ($numerators as $m) {
        if ((abs($m)<=>$d)!==(abs($numerator)<=>$denominator)) continue;
        $u=abs($m);
        $v=$d;
        while ($v) [$u,$v]=[$v,$u%$v];
        if ($u!==1) {
            if ($m===$numerator && $d===$denominator) return null;
            continue;
        }
        foreach ($offsets as $b) {
            if ((abs($m)>$y+abs($b)?2:1)!==$subdivisions || abs($m)>$subdivisions*($y+abs($b))) continue;
            $coefficient=$d>1?"$m/$d":match($m) {1=>'',-1=>'-',default=>(string)$m};
            $term=$divided?($m<0?'-':'').'x/'.$d:$coefficient.'x';
            $equation='y = '.$term.($b===0?'':($b<0?' - ':' + ').abs($b));
            if ($horizontal) $equation='y = '.($match[1][0]==='+'?'+':'').$b;
            if ($givens) $equation='slope = '.($d>1?"$m/$d":$m).', y-intercept = '.$b;
            $rows[]=compact('m','d','b','equation');
            if (count($rows)===8) break 3;
        }
    }
    if (count($rows)<2) return null;
    $family=$bounds+['labelStride'=>$stride]+compact('requireIntercept','template','rows','subdivisions');
    if (stemStudioPracticeOpenMargin($diagram)) $family['openFrame']=true;
    return $family;
}
