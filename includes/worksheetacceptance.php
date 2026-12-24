<?php
// What an imported card will accept, in the teacher's words. Settings are read
// from the compiled question and every example is scored by the native scorer,
// so nothing here decides a grade. A new rule in the compiler or the scorer
// shows up in the examples without being repeated here.
require_once __DIR__.'/stemstudiotrial.php';
require_once __DIR__.'/worksheetmeaning.php';
require_once __DIR__.'/worksheetprecision.php';
require_once __DIR__.'/worksheetroundingrules.php';
require_once __DIR__.'/stemstudiomodels.php';
require_once __DIR__.'/../assess2/questions/answerboxhelpers.php';
require_once __DIR__.'/../assess2/questions/scorepart/ScorePart.php';
require_once __DIR__.'/../assess2/questions/scorepart/NumberScorePart.php';
require_once __DIR__.'/../assess2/questions/scorepart/CalculatedScorePart.php';

const STEM_STUDIO_ACCEPTANCE_SEED=7;
const STEM_STUDIO_ACCEPTANCE_SHOWN=6;

// $extra, for comparing two versions of a card: answers per box to try as well.
// Each field then also lists every answer tried, under 'graded'.
function stemStudioAcceptance(PDO $db,array $item,bool $canGradeAxes,?array $extra=null): array {
    $failed=_('The answers for this question could not be listed. Use Check and preview to see why.');
    return stemStudioTrialSandbox($failed,static function () use ($db,$item,$canGradeAxes,$extra): array {
        // As for a preview: approval is what the teacher is deciding.
        $item=stemStudioPrivatePreviewItem($item);
        $question=stemStudioCompileQuestion($item,$canGradeAxes);
        $seed=STEM_STUDIO_ACCEPTANCE_SEED;
        // Loads the scoring engine and its libraries.
        stemStudioRender($db,$question,$seed,true,false);
        $values=stemStudioControlValues($question,$seed);
        // Examples show the fixed rules alone: no model call, no saved verdict.
        $fixed=$question;
        $fixed['control']=preg_replace('/^\$stemmeaning\[\d+\] = .*$/m','',$question['control']);
        $notes=[];
        if (!empty($item['variants']) || !empty($item['linePractice']) || !empty($item['numericPractice']))
            $notes[]=_('Values change between students. These are the answers for one version.');
        if (array_key_exists('bestOf',$item)) {
            $notes[]=sprintf(_('Any %d correct answers earn full credit. Each follows the key on its own part; use Try an answer to check them.'),
                (int)$item['bestOf']);
            return ['fields'=>[],'notes'=>$notes];
        }
        $multi=$question['type']==='multipart';
        $types=$multi?($values['anstypes']??[]):[$question['type']];
        if (!is_array($types)) $types=explode(',',(string)$types);
        $types=array_values(array_map('trim',$types));
        $labels=stemStudioAcceptanceLabels($item,count($types));
        $margins=stemStudioMarginBoxes($item);
        $fields=[];
        $candidates=[];
        foreach ($types as $i=>$type) {
            $field=stemStudioAcceptanceRounding(stemStudioAcceptanceField($question,$values,$item,$i,$type,$multi),
                stemStudioRoundingAnswers($item)[$i]??null);
            if (isset($margins[$i])) $field=stemStudioAcceptanceMargin($field,stemStudioMarginOffer($margins[$i]));
            if (preg_match('/\bstemstudiowordform\(getstuans\(\$stuanswers,\$thisq'.($multi?",$i(?:,0)?":'(?:,0)?').
                '\),array\(.*\),(true|false)\)\) \{$/m',$question['control'],$word))
                // Before the line that says what happens to any other answer.
                array_splice($field['rules'],-1,0,[$word[1]==='true' ?
                    _('A period at the end, or “a”, “an” or “the” in front, is also accepted.') :
                    _('A period at the end, or “the” in front, is also accepted. “a” or “an” is not, because it can reverse this word.')]);
            $candidates[$i]=$field['candidates'];
            // Choice, essay and drawing boxes try nothing: there is nothing to type.
            if ($extra!==null && $candidates[$i]) $candidates[$i]=array_values(array_unique(array_merge($candidates[$i],
                array_filter(array_map('strval',[$field['key'],...$field['also'],...$field['added']]),'strlen'),
                $extra[$i]??[])));
            unset($field['candidates']);
            $fields[$i]=['label'=>$labels[$i]]+$field;
        }
        // One scoring pass tries the same numbered example in every box.
        $rounds=max([0,...array_map('count',$candidates)]);
        for ($round=0;$round<$rounds;++$round) {
            $_POST=[];
            foreach ($candidates as $i=>$list)
                if ($list) $_POST['qn'.($multi?1000+$i:0)]=$list[$round]??$list[0];
            $_SESSION['choicemap']=[];
            $result=stemStudioStandalone($db,$fixed,$seed,true)->scoreQuestion(0);
            if (!empty($result['errors'])) throw new RuntimeException('Scoring failed.');
            foreach ($candidates as $i=>$list) {
                if (!isset($list[$round])) continue;
                $side=(float)($result['raw'][$i]??0)===1.0?'accepted':'rejected';
                $fields[$i]['tried'][$side][]=$list[$round];
            }
        }
        foreach ($fields as &$field) {
            $tried=($field['tried']??[])+['accepted'=>[],'rejected'=>[]];
            unset($field['tried']);
            if ($extra!==null) $field['graded']=$tried;
            $listed=array_merge([$field['key']],$field['also'],$field['added']);
            $case=$field['case']??null;
            unset($field['case']);
            $repeats=$case && !array_diff($case,$tried['accepted'],$listed);
            $fold=$repeats?'mb_strtolower':'strval';
            $known=array_map($fold,$listed);
            $field['accepted']=array_values(array_filter($tried['accepted'],
                static fn($text)=>!in_array($fold($text),$known,true)));
            $field['rejected']=array_slice($tried['rejected'],0,STEM_STUDIO_ACCEPTANCE_SHOWN);
            if (array_intersect($tried['rejected'],[$field['key']]))
                array_unshift($field['rules'],_('Warning: the grader does not accept this key as written. Fix it before approving.'));
            if ($case) array_unshift($field['rules'],$repeats ?
                _('Capital letters do not matter.') : _('Capital letters matter.'));
        }
        unset($field);
        return ['fields'=>array_values($fields),'notes'=>$notes];
    });
}

// The variables the control code leaves for the scorer, as it evaluates them.
function stemStudioControlValues(array $question,int $seed): array {
    $GLOBALS['RND']->srand($seed);
    $stuanswers=[1=>[]];
    $stuanswersval=[1=>[]];
    $thisq=1;
    $attemptn=0;
    $qnidx=0;
    $currentseed=$seed;
    eval(interpret('control',$question['type'],$question['control']));
    return get_defined_vars();
}

function stemStudioAcceptanceLabels(array $item,int $count): array {
    $short=static function (string $text): string {
        $text=trim(preg_replace('/\s+/u',' ',str_replace('___','____',$text)));
        return mb_strlen($text)>70?mb_substr($text,0,69).'…':$text;
    };
    $labels=[];
    if (($item['type']??null)==='multipart') {
        foreach ($item['parts'] as $i=>$part)
            $labels[]=sprintf(_('Part %d'),$i+1).(trim((string)($part['prompt']??''))===''?'':' · '.$short((string)$part['prompt']));
    } elseif (($item['type']??null)==='table') {
        $rows=$item['table']['rows'];
        foreach ($rows as $r=>$row) {
            foreach ($row as $c=>$cell) {
                if (!$r || !is_array($cell)) continue;
                $name=trim((string)(is_string($row[0]??null)?$row[0]:''));
                $head=trim((string)(is_string($rows[0][$c]??null)?$rows[0][$c]:''));
                $labels[]=$short(sprintf(_('Row %1$d, column %2$d'),$r,$c+1).
                    ($name.$head===''?'':' · '.implode(', ',array_filter([$name,$head],'strlen'))));
            }
        }
    } else $labels[]='';
    if (count($labels)===$count) return $labels;
    return array_map(static fn($i)=>$count===1?'':sprintf(_('Answer %d'),$i+1),range(0,$count-1));
}

function stemStudioAcceptanceCell(array $item,int $i): array {
    $cells=[];
    foreach ($item['table']['rows'] as $r=>$row) foreach ($row as $cell) if ($r && is_array($cell)) $cells[]=$cell;
    return $cells[$i]??[];
}

// The margin the teacher may turn on, or has.
function stemStudioAcceptanceMargin(array $field,array $offer): array {
    if ($offer['rules']) {
        // These say that nothing near the key counts.
        $exact=[stemStudioAcceptanceTolerance(null,'0','','NumberScorePart',[]),
            stemStudioAcceptanceTolerance(null,'0','','NumberScorePart',['tolerance'=>'0']),
            _('To accept close answers, choose Number for this cell, keep only the number in the key and enter a tolerance.'),
            _('To accept close answers, enter an absolute tolerance.'),
            _('Only the key’s value is accepted: equivalent expressions count, and a close value or a short decimal does not.'),
            _('To allow a margin, write it into the question, for example “Accept answers within 0.01.”')];
        $field['rules']=array_values(array_diff($field['rules'],$exact));
        array_unshift($field['rules'],...[...$offer['rules'],_('Every other value is marked wrong.')]);
    }
    // Tried right after the key, so the list shows them.
    $first=array_slice($field['candidates'],0,1);
    $field['candidates']=array_values(array_unique([...$first,...$offer['examples'],...$field['candidates']]));
    unset($offer['rules'],$offer['examples']);
    return $field+['offer'=>$offer];
}

// One answer box: its key, the rules set on it and the examples to try.
function stemStudioAcceptanceRounding(array $field,?array $rounding): array {
    if ($rounding===null) return $field;
    if ($rounding['state']==='hold') {
        array_unshift($field['rules'],$rounding['reason']);
        return $field;
    }
    $other=$rounding['prefix'].$rounding['shown'].$rounding['suffix'];
    foreach (['also','candidates'] as $list)
        if (!in_array($other,$field[$list],true)) $field[$list][]=$other;
    array_unshift($field['rules'],sprintf(_('The worksheet asks for %1$s, so %2$s is accepted as well as %3$s. No other rounding earns credit.'),
        $rounding['label']??'',$other,$rounding['key']));
    return $field;
}

function stemStudioAcceptanceField(array $question,array $values,array $item,int $i,string $type,bool $multi): array {
    $option=static fn(string $name,int $arrays=0)=>
        getOptionVal([$name=>$values[$name]??null],$name,$multi,$i,$arrays);
    $part=match ($item['type']??null) {
        'multipart'=>$item['parts'][$i]??[],
        'table'=>[],
        default=>$item,
    };
    $field=['key'=>'','also'=>[],'added'=>[],'rules'=>[],'candidates'=>[]];
    if ($type==='essay') {
        $key=$part['referenceKey']??'';
        $field['key']=is_string($key)?trim($key):'';
        $field['rules'][]=($part['sketch']??null)!==null ? _('You score this drawing. It is never graded automatically.') :
            _('You score this response. It is never graded automatically. AI grading, if you turn it on, only suggests a score for you to apply.');
        return $field;
    }
    if (in_array($type,['choices','multans','matching'],true)) {
        $questions=$option('questions',2);
        $answers=$type==='choices'?$option('answer'):$option('answers',2);
        $text=static fn($index)=>is_array($questions) && isset($questions[(int)$index]) ?
            stemStudioPlain((string)$questions[(int)$index]) : '';
        if ($type==='choices') {
            $field['key']=implode(', ',array_filter(array_map($text,preg_split('/\s+or\s+|,/',(string)$answers)),'strlen'));
            $field['rules'][]=_('Only this choice earns credit.');
        } elseif ($type==='multans') {
            $picked=is_array($answers)?$answers:explode(',',(string)$answers);
            $field['key']=implode('; ',array_filter(array_map($text,$picked),'strlen'));
            $field['rules'][]=_('The correct choices are these. A missed or extra choice loses credit.');
        } else {
            $pairs=[];
            for ($n=1;$n<=4;$n++) {
                if (trim((string)($part['item'.$n]??''))!=='') $pairs[]=$part['item'.$n].' → '.($part['match'.$n]??'');
            }
            $field['key']=implode('; ',$pairs);
            $field['rules'][]=_('Each item must be matched as shown.');
        }
        return $field;
    }
    $rounding=stemStudioRoundingAnswers($item)[$i]??null;
    $answer=$option('answer');
    // The panel lists the rounded value on its own, after the other spellings.
    if (($rounding['state']??null)==='accept' && is_string($answer)) {
        $rounded=[];
        foreach ([$rounding['value'],$rounding['shown']] as $value) array_push($rounded,$value,
            $value.$rounding['suffix'],$rounding['prefix'].$value.$rounding['suffix'],
            $value.' '.trim((string)($part['units']??'')));
        $keys=preg_split('/( \*or\* | or )/',$answer,-1,PREG_SPLIT_DELIM_CAPTURE);
        // It was added last, as one spelling or two.
        for ($added=$rounding['value']===$rounding['shown']?1:2;
            $added && count($keys)>2 && in_array(end($keys),$rounded,true);--$added) array_splice($keys,-2);
        $answer=implode('',$keys);
    }
    $format=(string)(is_array($option('answerformat'))?'':$option('answerformat'));
    $override=$option('overridescore')!=='' && $option('overridescore')!==null;
    $checker='';
    if ($override) {
        $slot=$multi?'\['.$i.'\]':'';
        preg_match('/^\$overridescore(?:'.$slot.')? = (\w+)\(/m',$question['control'],$m);
        $checker=$m[1]??'other';
    }
    if ($type==='string') return stemStudioAcceptanceWords($field,$values,$question,$part,$item,$i,(string)$answer,$option,$checker);
    if ($type==='number' || $type==='calculated') {
        $cell=($item['type']??null)==='table'?stemStudioAcceptanceCell($item,$i):null;
        $typed=$cell!==null?(string)($cell['answer']??''):(string)($part['number']??'');
        // What the scorer's own tolerance came from: the teacher or the page.
        $stated=$cell!==null?($cell['tolerance']??''):
            (!empty($item['worksheetImport'])?stemStudioImportTolerance($item,$part,$multi):($part['tolerance']??''));
        $result=stemStudioAcceptanceNumber($field,$cell??$part,$type,(string)$answer,$format,$option,$checker,trim($typed),
            trim(is_scalar($stated)?(string)$stated:''),
            empty($item['worksheetImport'])?'':($cell!==null?'cell':'field'));
        [$rule,$ai]=stemStudioAcceptanceMeaning($values,$i);
        if ($ai) {
            $result['rules'][]=$rule;
            $result['ai']=true;
        }
        return $result;
    }
    if ($type==='numfunc' || $type==='chemeqn') {
        $key=(string)$answer;
        $field['key']=$key;
        $field['candidates']=[$key];
        if ($type==='chemeqn') {
            $field['rules'][]=_('The equation must match the key.');
            $field['candidates'][]='2 '.$key;
        } else {
            $exact=$option('stemexact')!=='';
            if ($option('scoremethod')==='studiopolynomial') {
                $field['rules'][]=_('Any equivalent polynomial with exact coefficients is accepted.');
            } elseif ($exact) {
                $field['rules'][]=_('Only the key’s value is accepted: equivalent expressions count, and a close value or a short decimal does not.');
                $field['rules'][]=_('The form is not checked. A decimal that agrees with the value to about ten digits also counts.');
                $field['rules'][]=_('To allow a margin, write it into the question, for example “Accept answers within 0.01.”');
                $field['candidates'][]='('.$key.')*1.00001';
                $checker='';
            } else {
                $field['rules'][]=_('An equivalent expression is accepted. Its value is compared with the key’s at sample points.');
                $field['rules'][]=stemStudioAcceptanceTolerance(null,$option('abstolerance'),$option('reltolerance'),
                    'CalculatedScorePart',$part);
            }
            if ($format!=='') $field['rules'][]=_('It must also be written in the requested form.');
            array_push($field['candidates'],'('.$key.')+0','1*('.$key.')','('.$key.')+1','('.$key.')*1.001');
        }
        if ($checker!=='') $field['rules'][]=_('A special checking rule also applies to this box.');
        return $field;
    }
    $field['rules'][]=_('Graded from the student’s drawing or selection. Use Try an answer to check it.');
    return $field;
}

function stemStudioAcceptanceTolerance(?float $key,$absolute,$relative,string $scorer,array $part): string {
    $set=trim((string)($part['tolerance']??''))!=='';
    if ($absolute!=='' && $absolute!==null) {
        if ((float)$absolute==0.0) return $set ? _('Exact value only. No rounding.') :
            _('Exact value only. No rounding. This was set automatically for this question.');
        return sprintf(_('Accepted within ±%s of the key.'),stemStudioAcceptancePlain((float)$absolute));
    }
    $default=$relative==='' || $relative===null;
    $rate=$default?constant("\\IMathAS\\assess2\\questions\\scorepart\\$scorer::DEFAULT_RELTOL"):(float)$relative;
    $text=sprintf(_('Accepted within %s%% of the key'),stemStudioAcceptancePlain($rate*100)).
        ($default?' '._('(the grader’s default)'):'');
    if ($key!==null && $key!=0.0) $text.=sprintf(_(': %1$s to %2$s'),
        stemStudioAcceptancePlain($key-abs($key)*$rate),stemStudioAcceptancePlain($key+abs($key)*$rate));
    return $text.'.';
}

// Up to eight significant figures, without exponent notation for ordinary sizes.
function stemStudioAcceptancePlain(float $value): string {
    if ($value==0.0) return '0';
    if (abs($value)>=1e12 || abs($value)<1e-6) return sprintf('%.8g',$value);
    $places=max(0,7-(int)floor(log10(abs($value))));
    $text=number_format($value,$places,'.','');
    return str_contains($text,'.')?rtrim(rtrim($text,'0'),'.'):$text;
}

function stemStudioAcceptanceNumber(array $field,array $part,string $type,string $answer,string $format,
    callable $option,string $checker,string $typed,string $stated,string $imported): array {
    $key=$answer;
    $unit='';
    if (str_contains($format,'units') && preg_match('/^\s*(\S+)\s+(.+?)\s*$/u',$answer,$m)) [,$key,$unit]=$m;
    $written=trim($key.' '.$unit);
    $field['key']=$written;
    $value=is_numeric($key)?(float)$key:null;
    if ($checker==='stemstudioquantityscore' && $value!==null) {
        $field['rules'][]=stemStudioAcceptanceTolerance($value,$stated,'','NumberScorePart',$part);
        $field['rules'][]=_('Scientific notation is accepted.');
    } elseif ($option('reqsigfigs')!=='') {
        $field['rules'][]=sprintf(_('Graded on significant figures: %s.'),$option('reqsigfigs'));
    } else {
        $field['rules'][]=stemStudioAcceptanceTolerance($value,$option('abstolerance'),$option('reltolerance'),
            $type==='calculated'?'CalculatedScorePart':'NumberScorePart',$part);
    }
    // How a teacher widens an imported key that takes no margin.
    $applied=$checker==='stemstudioquantityscore'?$stated:(string)$option('abstolerance');
    if ($imported!=='' && $option('reqsigfigs')==='' && is_numeric($applied) && (float)$applied==0.0 &&
        trim((string)($part['tolerance']??''))==='')
        $field['rules'][]=$imported==='cell' ?
            _('To accept close answers, choose Number for this cell, keep only the number in the key and enter a tolerance.') :
            _('To accept close answers, enter an absolute tolerance.');
    if ($unit!=='') $field['rules'][]=_('The unit is required.');
    $printed=(string)(is_array($option('stemunit'))?'':$option('stemunit'));
    if ($printed!=='') $field['rules'][]=stemStudioAcceptancePrinted($printed);
    if ($type==='calculated') $field['rules'][]=_('An integer, a fraction or an exact decimal may be typed.');
    if ($option('requiretimes')!=='') $field['rules'][]=_('It must also be written in the requested form.');
    $tries=[$written];
    if ($typed!=='' && $typed!==$key) $tries[]=$typed;
    if ($value===null) {
        $field['candidates']=$tries;
        return $field;
    }
    $suffix=$unit===''?'':' '.$unit;
    $places=str_contains($key,'.')?strlen($key)-strpos($key,'.')-1:0;
    $step=10**-$places;
    $close=static fn(float $n)=>stemStudioAcceptancePlain($n);
    // Ways of writing the same value, then the forms this field names.
    $tries[]=($places?$key.'0':$key.'.0').$suffix;
    if ($printed!=='') array_push($tries,"$key $printed",$key.$printed,$key.' '.stemStudioOtherUnit($printed));
    // A longer decimal shows whether rounding is allowed.
    if ($places) $tries[]=$key.'3'.$suffix;
    if (abs($value)>=1000 && !$places) $tries[]=number_format($value).$suffix;
    $fraction=null;
    if ($places && $places<=4) {
        $q=10**$places;
        $p=(int)round($value*$q);
        for ($a=abs($p),$b=$q; $b;) [$a,$b]=[$b,$a%$b];
        if ($a>0) $fraction=($p/$a).'/'.($q/$a);
    }
    if ($fraction!==null) $tries[]=$fraction.$suffix;
    if (str_starts_with($format,STEM_STUDIO_NUMBER_FORM)) {
        $forms=explode(';',substr($format,strlen(STEM_STUDIO_NUMBER_FORM)));
        foreach ($forms as $form) {
            if ($form==='yint') array_push($tries,"(0, $key)","y = $key");
            elseif ($form==='xint') array_push($tries,"($key, 0)","x = $key");
            elseif ($form==='slope') $tries[]="m = $key";
            elseif ($form==='angle') array_push($tries,"$key°","$key degrees");
            elseif ($form==='ratio') array_push($tries,"$key:1","$key to 1");
            elseif ($form==='words' && isset(STEM_STUDIO_NUMBER_WORDS[(int)$key])) $tries[]=STEM_STUDIO_NUMBER_WORDS[(int)$key];
            elseif (str_starts_with($form,'name:')) $tries[]=substr($form,5)." = $key";
            elseif (str_starts_with($form,'noun:')) $tries[]="$key ".hex2bin(substr($form,5));
        }
    }
    // Near misses, so the limit can be seen.
    $tries[]=$close($value+$step).$suffix;
    $tries[]=$close($value-$step).$suffix;
    if ($value!=0.0) {
        $tries[]=$close($value*1.001).$suffix;
        $tries[]=$close($value*1.01).$suffix;
        $tries[]=$close(-$value).$suffix;
    }
    if ($unit!=='') $tries[]=$key;
    $field['candidates']=array_values(array_unique($tries));
    return $field;
}

// A unit the printed one is not, to show that it is refused.
// The sentence for a unit, or a thing counted, that may follow the number.
function stemStudioAcceptancePrinted(string $unit): string {
    require_once __DIR__.'/worksheetprintedunit.php';
    return sprintf(stemStudioUnitSpellings($unit) || !preg_match('/^\pL{3,}s$/u',$unit) ?
        _('The unit %s may be typed after the number or left off. A different unit is marked wrong.') :
        _('The word “%s” may be typed after the number or left off. A different word is marked wrong.'),$unit);
}

function stemStudioOtherUnit(string $unit): string {
    return in_array($unit,['kg','g','mg'],true)?'m':'kg';
}

function stemStudioAcceptanceWords(array $field,array $values,array $question,array $part,array $item,int $i,
    string $answer,callable $option,string $checker): array {
    $special=in_array('special_or',array_map('trim',explode(',',(string)$option('strflags'))),true);
    $accepted=array_values(array_filter(array_map('trim',explode($special?' *or* ':' or ',$answer)),'strlen'));
    if (!$accepted) return $field;
    $same=static fn(string $text)=>stemStudioWordingFold(normalizemathunicode($text,isset($item['diagram'])));
    // What the teacher's own fields say; anything further was added at import.
    $typed=[];
    if (($item['type']??null)==='table') {
        $cell=stemStudioAcceptanceCell($item,$i);
        $typed=array_merge([(string)($cell['answer']??'')],is_array($cell['accept']??null)?$cell['accept']:[]);
    } else {
        foreach (['blankanswer','blankalt1','blankalt2'] as $name) $typed[]=(string)($part[$name]??'');
    }
    $typed=array_map($same,array_values(array_filter($typed,fn($v)=>is_string($v) && trim($v)!=='')));
    $key=$accepted[0];
    $field['key']=$key;
    $cased=in_array('ignore_case=0',array_map('trim',explode(',',(string)$option('strflags'))),true);
    $seen=[$cased?$key:mb_strtolower($key)];
    foreach (array_slice($accepted,1) as $other) {
        $form=$cased?$other:mb_strtolower($other);
        if (in_array($form,$seen,true)) continue;
        $seen[]=$form;
        $field[in_array($same($other),$typed,true)?'also':'added'][]=$other;
    }
    $field['candidates']=$accepted;
    if ($checker!=='') {
        $field['rules'][]=$checker==='stemstudiowrittenquantity' ?
            _('Graded as a value with its unit, not as exact text.') : _('A special checking rule applies to this box.');
        // A value graded with its unit has no tolerance setting of its own.
        if ($checker==='stemstudiowrittenquantity' && ($part['quantityAnswer']??'')==='measure')
            $field['rules'][]=_('Only an equal value is accepted, with no rounding. To accept close answers, change the box to Number, keep only the number in the key and enter a tolerance. Print the unit after the blank so students may type it.');
        if (preg_match('/^\s*([+-]?[\d.]+)\s*(\S.*)$/u',$key,$m) && is_numeric($m[1])) {
            $places=str_contains($m[1],'.')?strlen($m[1])-strpos($m[1],'.')-1:0;
            array_push($field['candidates'],$m[1],$m[1].str_replace(' ','',$m[2]),
                stemStudioAcceptancePlain((float)$m[1]+10**-$places).' '.$m[2],
                stemStudioAcceptancePlain((float)$m[1]*1.01).' '.$m[2]);
        }
    } else {
        $upper=mb_strtoupper($key);
        $lower=mb_strtolower($key);
        if ($upper!==$lower) $field['case']=[$upper,$lower];
        $plural=preg_match('/[^s]s$/iu',$key)?mb_substr($key,0,-1):$key.'s';
        array_push($field['candidates'],$upper,$lower,$key.'.','the '.$key,$plural);
        // Near misses: a dropped letter and a dropped word.
        if (mb_strlen($key)>3) $field['candidates'][]=mb_substr($key,0,-2).mb_substr($key,-1);
        $words=preg_split('/\s+/u',$key);
        if (count($words)>1) array_push($field['candidates'],implode(' ',array_slice($words,1)),implode(' ',array_slice($words,0,-1)));
    }
    $printed=(string)(is_array($option('stemunit'))?'':$option('stemunit'));
    if ($printed!=='') {
        require_once __DIR__.'/worksheetprintedunit.php';
        $number=stemStudioKeyUnit($key)[0]??$key;
        // Ahead of the spelling variants, so a refused unit is listed.
        array_unshift($field['candidates'],$key,$number,$number.' '.$printed,$number.$printed,
            $number.' '.stemStudioOtherUnit($printed));
        $field['rules'][]=stemStudioAcceptancePrinted($printed);
    }
    $field['candidates']=array_values(array_unique($field['candidates']));
    [$rule,$ai]=stemStudioAcceptanceMeaning($values,$i);
    $field['rules'][]=$rule;
    if ($ai) $field['ai']=true;
    return $field;
}

// Whether a model may judge a response the fixed rules refuse, from the same
// mark the score engine reads. Returns the sentence and whether it may.
function stemStudioAcceptanceMeaning(array $values,int $i): array {
    global $CFG;
    $mark=$values['stemmeaning'][$i]??null;
    $context=$mark===null?null:stemCellMeaningMark($mark);
    if ($context===null || !is_string($context[0])) return [_('No AI check: any other answer is marked wrong.'),false];
    if (($CFG['GEN']['stem_cell_meaning']??true)!==true || !stemStudioCanGradeWithAi())
        return [_('AI checking is off on this site, so any other answer is marked wrong.'),false];
    if ($context[5]) return [_('AI may suggest this number written with words after it, such as a unit. It counts only if you approve it.'),true];
    return [$context[4] ?
        _('AI may suggest a misspelling of an accepted answer. It counts only if you approve it.') :
        _('AI may suggest a different answer that it judges to mean the same. It counts only if you approve it.'),true];
}
