<?php
require_once __DIR__.'/stemstudioreactions.php';
require_once __DIR__.'/worksheettable.php';

// The printed species, rather than a suggested solution, determine the response
// layout. Each species occurs exactly once. A matching repeated ratio is a
// second notation for the same coefficients and never earns a second grade.
function stemStudioBalanceLayout(string $text): ?array {
    if (mb_strlen($text)>2000) return null;
    $prompt=preg_replace('/\s+/u',' ',trim($text));
    // A balancing direction may specify the primitive integer convention
    // and the number of spaces. Keep both on the student copy. Never accept
    // other ratios, a second task or a count inconsistent with the equation.
    $integers='(?:(?:the )?(?:(?:smallest|lowest|least) )?(?:positive )?(?:whole[ -]number|integer) coefficients)';
    $slots='(?:[1-8]|one|two|three|four|five|six|seven|eight)';
    // Consume the entire instruction. An arbitrary sentence before
    // "Balance" can require a separate answer (e.g. a molar mass).
    $label='(?:Question )?[1-9][0-9]{0,2}[.):]';
    $directions='(?:(?:Directions|Instructions|Balancing (?:chemical )?equations)[.:] )?'.
        '(?:'.$label.' )?(?:Please )?Balance (?:(?:each of the|all of the|all the|the|this|each|these) )?'.
        '(?:following )?(?:chemical )?(?:equations?|reactions?)(?: (?:(?:shown|given|listed) )?below)?'.
        '(?: (?:with|using) '.$integers.'| by (?:writing|adding|filling in) (?:the )?(?:correct |missing )?coefficients)?[.:]'.
        '(?: (?:Fill in|Enter|Write) (?:(?:all|the) )?(?:(?<count>'.$slots.') )?(?:missing )?coefficients[.:])?'.
        '(?: Ensure the number of atoms on both sides matches\.)?';
    if (!preg_match('/^(?<intro>'.$directions.'(?: '.$label.')?) (?<reaction>.+)$/iuD',$prompt,$m)) return null;
    $equation=$m['reaction'];
    $ratio=null;
    if (preg_match('/ (_{3,}(?: *: *_{3,})+)$/D',$equation,$line)) {
        $ratio=1+substr_count($line[1],':');
        $equation=substr($equation,0,-strlen($line[0]));
    }
    $printed=preg_split('/\s*(?:→|->)\s*/u',trim($equation));
    if (count($printed)!==2) return null;
    $names=$display=$atoms=$given=[];
    foreach ($printed as $side=>$terms) {
        if ($side) $split=count($names);
        foreach (explode('+',$terms) as $slot) {
            if (!preg_match('/^(_{3,}|\[blank\]|[1-9][0-9]{0,2}) *([A-Za-z(][A-Za-z0-9₀-₉()]{0,59})$/uD',trim($slot),$field)) return null;
            $name=strtr($field[2],array_flip(STEM_STUDIO_SUBSCRIPTS));
            $index=count($names);
            if ($index>=8 || in_array($name,$names,true) ||
                !preg_match('/^(?:(?:[A-Z][a-z]?|\((?:[A-Z][a-z]?(?:[1-9][0-9]?)?)+\))(?:[1-9][0-9]?)?)+$/D',$name))
                return null;
            $composition=stemStudioFormulaComposition($name);
            if (!$composition || $composition['charge']) return null;
            foreach ($composition['atoms'] as $symbol=>$qty) {
                if ((stemStudioLetteredElement($symbol)['symbol']??null)!==$symbol) return null;
                $atoms[$symbol][$index]=$side?-$qty:$qty;
            }
            if (ctype_digit($field[1])) $given[$index]=$field[1];
            $display[]=$field[2];
            $names[]=$name;
        }
    }
    if (count($names)<3 || count($names)-count($given)<2 ||
        ($ratio!==null && ($given || $ratio!==count($names)))) return null;
    if ($m['count']!=='') {
        $numbers=array_flip(['','one','two','three','four','five','six','seven','eight']);
        $count=$numbers[strtolower($m['count'])]??(int)$m['count'];
        if ($count!==count($names)-count($given)) return null;
    }
    return ['intro'=>$m['intro'],'formulas'=>$display,'given'=>$given,'matrix'=>[$names,$split,array_values($atoms)]];
}

function stemStudioCoefficientDirections(bool $fixed): string {
    return $fixed ? _('Use whole-number coefficients consistent with the printed values, including any 1s.') :
        _('Enter the smallest whole-number coefficients once each, including any 1s.');
}

function stemStudioCoefficientPrompt(string $formula,int $index,bool $fixed=false): string {
    $prefix=$index===0 ? stemStudioCoefficientDirections($fixed).' ' : '';
    return $prefix.sprintf(_('Coefficient of %s'),$formula);
}

// Link positions by formula, including after a part reorder. Only an exact
// generated label at its original position can stand in for a missing link
// on a draft from before the editor saved coefficientFor.
function stemStudioCoefficientPositions(array $parts,array $layout): ?array {
    $expected=array_diff_key($layout['formulas'],$layout['given']);
    if (count($expected)!==count($parts) || !array_is_list($parts)) return null;
    $order=array_values($expected);
    $positions=[];
    foreach ($parts as $i=>$part) {
        if (($part['type']??null)!=='number') return null;
        $name=$part['coefficientFor']??null;
        if ($name===null && in_array($part['prompt']??null,[stemStudioCoefficientPrompt($order[$i],$i),
            stemStudioCoefficientPrompt($order[$i],$i,true)],true)) $name=$order[$i];
        if (!is_string($name) || ($pos=array_search($name,$expected,true))===false || isset($positions[$pos])) return null;
        // A visible generated label for a different formula cannot be
        // overridden by an old hidden link. A teacher may use custom text.
        if (!is_string($part['prompt']??null)) return null;
        $label=trim($part['prompt']);
        foreach ([false,true] as $fixed) {
            $intro=stemStudioCoefficientDirections($fixed).' ';
            if (str_starts_with($label,$intro)) $label=substr($label,strlen($intro));
        }
        $prefix=sprintf(_('Coefficient of %s'),'');
        if (str_starts_with($label,$prefix) && $label!==sprintf(_('Coefficient of %s'),$name)) return null;
        $positions[$pos]=$i;
    }
    return $positions;
}

function stemStudioHasCoefficientFields(array $item): bool {
    if (empty($item['worksheetImport']) || ($item['type']??null)!=='multipart' ||
        !is_array($item['parts']??null)) return false;
    $prompt=is_string($item['prompt']??null)?$item['prompt']:'';
    $reaction=preg_match('/\bBalance\b/iu',$prompt) && preg_match('/→|->/u',$prompt);
    foreach ($item['parts'] as $part) {
        if (is_array($part) && array_key_exists('coefficientFor',$part)) return true;
        // A legacy card can lose its arrow during editing. Its generated
        // directions still identify it. Ordinary algebra also uses both
        // "balance" and "coefficient" and must keep its own grading rules.
        $label=$part['prompt']??null;
        if (!is_string($label) || !str_contains($label,sprintf(_('Coefficient of %s'),''))) continue;
        if ($reaction || str_starts_with($label,stemStudioCoefficientDirections(false).' ') ||
            str_starts_with($label,stemStudioCoefficientDirections(true).' ')) return true;
    }
    return false;
}

// Teacher-only. Derive all answers from the current printed equation before
// comparing any entered key. Printed values must dictate one common scale.
// The original reference is retained separately for comparison.
function stemStudioBalanceOptions(array $item): array {
    if (!stemStudioHasCoefficientFields($item) || !is_string($item['prompt']??null) ||
        !($layout=stemStudioBalanceLayout($item['prompt'])))
        return ['issue'=>_('Check the balancing directions, reaction arrow and printed formulas. Use one blank for each missing coefficient.')];
    if (isset($item['bestOf']) || !($positions=stemStudioCoefficientPositions($item['parts'],$layout)))
        return ['issue'=>_('Match each coefficient field to its printed formula once and grade every part. Check for missing or repeated labels.')];
    $values=stemStudioReactionCoefficients($layout['matrix']);
    if (!$values) return ['issue'=>_('This equation has no unique whole-number balance. Check the formulas and which side of the arrow each is on.')];
    $scale=null;
    foreach ($layout['given'] as $pos=>$given) {
        $multiple=intdiv((int)$given,$values[$pos]);
        if (!$multiple || $multiple*$values[$pos] !== (int)$given || ($scale!==null && $scale!==$multiple))
            return ['issue'=>_('The printed coefficients cannot all balance this equation with whole numbers. Check the given values.')];
        $scale=$multiple;
    }
    if ($scale>1) {
        if (preg_match('/\b(smallest|least|lowest|simplest)\b/iu',$layout['intro']))
            return ['issue'=>_('The printed coefficients conflict with the request for the smallest whole numbers. Check the directions and given values.')];
        if (max($values)*$scale>999)
            return ['issue'=>_('The balanced equation needs a coefficient over 999. Check the printed values or use a written response.')];
        foreach ($values as $pos=>$value) $values[$pos]=$value*$scale;
    }
    $changes=$fields=[];
    foreach ($positions as $pos=>$i) {
        $part=$item['parts'][$i];
        $name=$layout['formulas'][$pos];
        $answer=(string)$values[$pos];
        if (!empty($part['units']) || !empty($part['sigfigs']) || !empty($part['variants']) ||
            isset($part['pin']) || !empty($part['exactUnit']) || !empty($part['fractionOrDecimal']))
            return ['issue'=>_('Each coefficient needs a plain whole-number answer. Remove units, rounding, variants and answer pins before checking.')];
        // Check the target itself, independent of a teacher's allowance for
        // near misses. The normal numeric compiler validates that allowance.
        $valid=is_string($part['number']??null) && stemStudioExactDecimal($part['number'])===$answer;
        if (!$valid) $changes[]=$name;
        $fields[$i]=['formula'=>$name,'number'=>$answer,'change'=>!$valid];
    }
    $issue=$changes?sprintf(_('The saved answers do not balance the printed equation. Check the coefficients for %s or choose Review coefficients.'),implode(', ',$changes)):'';
    return ['issue'=>$issue,'equation'=>stemStudioReactionEquation($layout['matrix'],$values,true),
        'directions'=>stemStudioCoefficientDirections(!empty($layout['given'])),'fields'=>$fields];
}

function stemStudioCoefficientIssue(array $item): string {
    return stemStudioHasCoefficientFields($item)?stemStudioBalanceOptions($item)['issue']:'';
}

// New documents only. A unique primitive solution must pass an independent
// atom tally before we can offer its values. The result stays held for review.
function stemStudioPlanBalance(array &$item): void {
    if (($item['type']??null)!=='essay' || empty($item['worksheetImport']) || !empty($item['approved']) ||
        trim((string)($item['referenceKey']??''))!=='' || isset($item['answerSeal']) ||
        !preg_match('/___|\[blank\]/u',$item['prompt']) || !($layout=stemStudioBalanceLayout($item['prompt']))) return;
    $key=stemStudioReactionKey($layout['matrix'],true);
    if ($key===null) return;
    $source=$item;
    if (isset($source['responseLayout'])) {
        $plan=$source['responseLayout'];
        if (($plan['owner']??null)!==0 || ($plan['figureBox']??null)!==[] ||
            !is_array($plan['fields']??null) || count($plan['fields'])!==1 ||
            ($plan['fields'][0]['kind']??null)!=='value' || ($plan['fields'][0]['box']??null)!==[] ||
            isset($source['diagram'])) return;
        unset($source['responseLayout']);
    }
    $candidate=stemStudioRecoverBalanceFields(['referenceKey'=>$key]+$source);
    if ($candidate['type']==='multipart') $item=$candidate;
}

// Keep one field per printed species. A repeated ratio line records the
// same coefficients in order, so it must have exactly the same slot count.
function stemStudioRecoverBalanceFields(array $item): array {
    if (($item['worksheetImport']??null)!==true || ($item['type']??null)!=='essay' || !empty($item['approved']) ||
        !is_int($item['points']??null) || $item['points']<1 || $item['points']>9998 ||
        !is_string($item['prompt']??null) || mb_strlen($item['prompt'])>2000 ||
        !is_string($item['referenceKey']??null) || mb_strlen($item['referenceKey'])>1500 ||
        !is_string($item['sourceWarning']??'') ||
        !mb_check_encoding([$item['prompt'],$item['referenceKey']],'UTF-8') ||
        array_diff(array_keys($item),['title','type','points','worksheetImport','sourcePage','sourceLabel','index',
            'sourceWarning','prompt','diagram','referenceKey','approved','answerCheck','answerSeal',
            'sourceCheck','verification','verified','answerVerified'])) return $item;

    $layout=stemStudioBalanceLayout($item['prompt']);
    if (!$layout) return $item;
    $key=strtr(trim($item['referenceKey']),array_flip(STEM_STUDIO_SUBSCRIPTS));
    $key=preg_replace('/\s*(?:→|->)\s*/u',' -> ',$key);
    $key=preg_replace('/\s*\+\s*/u',' + ',$key);
    $key=preg_replace('/(^| \+ | -> )(\d+) +(?=[A-Z(])/u','$1$2',$key);
    $coefficients=stemStudioReactionCoefficients($layout['matrix']);
    if (!$coefficients || stemStudioReactionEquation($layout['matrix'],$coefficients,true)!==$key) return $item;
    $parts=[];
    foreach ($layout['formulas'] as $i=>$formula) {
        if (isset($layout['given'][$i])) {
            if ($layout['given'][$i]!==(string)$coefficients[$i]) return $item;
            continue;
        }
        $parts[]=['type'=>'number','coefficientFor'=>$formula,
            'prompt'=>stemStudioCoefficientPrompt($formula,count($parts),!empty($layout['given'])),
            'number'=>(string)$coefficients[$i],'tolerance'=>'0'];
    }
    $count=count($parts);
    $cents=$item['points']*100;
    foreach ($parts as $i=>$_) $parts[$i]['points']=(intdiv($cents,$count)+($i<$cents%$count?1:0))/100;
    $old=_('Several worksheet blanks share one response field. Check which answers earn credit and split the field or approve it as written.');
    $warning=trim(str_replace($old,'',$item['sourceWarning']??'').' '.
        _('Check each coefficient and its point value. Each formula earns credit once, even when a ratio line is printed.'));
    if (mb_strlen($warning)>500) return $item;
    $item['type']='multipart';
    $item['parts']=$parts;
    $item['sourceWarning']=$warning;
    unset($item['answerCheck'],$item['answerSeal'],$item['sourceCheck']);
    stemStudioUpdateVerification($item);
    return $item;
}

// Replace the blank worksheet line with the native graded inputs in place.
// Reconstruct the mapping from the visible text only. A teacher who rewords a
// part, changes its type or pins it keeps the ordinary multipart presentation.
function stemStudioInlineBalance(array $item,array &$compiled): void {
    if (empty($item['worksheetImport']) || ($item['type']??'')!=='multipart' || isset($item['bestOf']) ||
        !is_string($item['prompt']??null) || !preg_match('/___|\[blank\]/u',$item['prompt']) ||
        !preg_match('/\bBalance\b/iu',$item['prompt']) || !($layout=stemStudioBalanceLayout($item['prompt'])) ||
        !($positions=stemStudioCoefficientPositions($item['parts'],$layout))) return;
    $line=[];
    foreach ($layout['formulas'] as $position=>$formula) {
        $operator=$position===0?'':($position===$layout['matrix'][1]?'→ ':'+ ');
        if (isset($layout['given'][$position])) {
            $line[]='<span style="white-space:nowrap">'.$operator.$layout['given'][$position].' '.encodeQuickQuestionText($formula).'</span>';
            continue;
        }
        $i=$positions[$position];
        $part=$item['parts'][$i];
        if ($part['type']!=='number' || isset($part['pin']) || !empty($part['units']) || !empty($part['sigfigs']) ||
            !in_array($part['prompt'],[stemStudioCoefficientPrompt($formula,1),
                stemStudioCoefficientPrompt($formula,0),stemStudioCoefficientPrompt($formula,0,true)],true)) return;
        $line[]='<span style="display:inline-block;white-space:nowrap;margin:.35em .3em .35em 0">'.$operator.
            '<label title="'.encodeQuickQuestionText(sprintf(_('Coefficient of %s'),$formula)).'">'.
            '$answerbox['.$i.'] '.encodeQuickQuestionText($formula).'</label></span>';
    }
    foreach ($item['parts'] as $i=>$_) $compiled['control'].="\n".'$answerboxsize['.$i.'] = 3';
    $compiled['text']=encodeQuickQuestionText($layout['intro']).' '.
        encodeQuickQuestionText(stemStudioCoefficientDirections(!empty($layout['given']))).
        '<div class="studio-coefficient-line">'.implode(' ',$line).'</div>';
}

// The saved coefficient of each box, in box order, for one imported equation
// whose keys balance it. Both card shapes: numbered or blank slots printed in
// the prompt, and one labelled field per formula. null for anything else.
function stemStudioCoefficientKeys(array $item): ?array {
    if (empty($item['worksheetImport']) || ($item['type']??null)!=='multipart' || isset($item['bestOf']) ||
        !empty($item['variants']) || !is_string($item['prompt']??null) || !is_array($item['parts']??null) ||
        !array_is_list($item['parts']) || count($item['parts'])<2) return null;
    $keys=[];
    foreach ($item['parts'] as $part) {
        if (($part['type']??null)!=='number' || !is_string($part['number']??null) ||
            !preg_match('/^[1-9]\d{0,2}$/D',$part['number']) || !empty($part['units']) || !empty($part['sigfigs']) ||
            !empty($part['variants']) || isset($part['pin']) || !empty($part['exactUnit'])) return null;
        $keys[]=$part['number'];
    }
    if (stemStudioHasCoefficientFields($item)) return stemStudioBalanceOptions($item)['issue']===''?$keys:null;
    if (!preg_match('/\bbalanc/iu',$item['prompt']) || preg_match_all('/→|->/u',$item['prompt'])!==1) return null;
    preg_match('/^.*(?:→|->).*$/mu',$item['prompt'],$line);
    $atoms=[];
    $box=0;
    foreach (preg_split('/→|->/u',$line[0]) as $side=>$terms) foreach (explode('+',$terms) as $term) {
        if (!preg_match('/^(?:\[([1-9])\]|(_{3,}|\[blank\])|([1-9]\d{0,2}))?\h*([A-Z(][A-Za-z0-9₀-₉()]{0,59})$/uD',
            trim($term),$m)) return null;
        // A numbered slot must name the next box. A term with no slot is a printed 1.
        if ($m[1]!=='' && (int)$m[1]!==$box+1) return null;
        $value=$m[1]!=='' || $m[2]!=='' ? ($keys[$box++]??null) : ($m[3]!==''?$m[3]:'1');
        $composition=stemStudioFormulaComposition(strtr($m[4],array_flip(STEM_STUDIO_SUBSCRIPTS)));
        if ($value===null || !$composition || $composition['charge']) return null;
        foreach ($composition['atoms'] as $symbol=>$count)
            $atoms[$symbol]=($atoms[$symbol]??0)+($side?-1:1)*(int)$value*$count;
    }
    return $box===count($keys) && $atoms && !array_filter($atoms) ? $keys : null;
}

// A coefficient of 1 is often left unwritten. Count such a box once the rest
// of its equation is written. See stemstudioblankcoefficient for the rule.
function stemStudioBlankCoefficientRules(array $item,array &$compiled): void {
    $keys=stemStudioCoefficientKeys($item);
    if (!$keys || !($ones=array_keys($keys,'1',true))) return;
    $read=static fn(int $i): string => 'getstuans($stuanswers,$thisq,'.$i.')';
    $required=implode(',',array_map($read,array_keys(array_diff($keys,['1']))));
    $compiled['control'].="\n".'loadlibrary("stemstudioquantity")';
    foreach ($ones as $i)
        $compiled['control'].="\n".'$overridescore['.$i.'] = stemstudioblankcoefficient('.$read($i).',array('.$required.
            '),array('.implode(',',array_map($read,array_keys(array_diff_key($keys,[$i=>1])))).'))';
    // Named for AssessRecord, which must also save the boxes left empty.
    $compiled['control'].="\n".'$stemblankone = array('.implode(',',$ones).')';
}

// The player does not send an empty box. Returns the boxes to record with
// this submission because it earned them: sent parts stay as they are.
function stemStudioBlankOneParts(array $result,$partsToScore): array {
    if (!is_array($partsToScore) || !array_filter($partsToScore)) return [];
    return array_values(array_filter($result['blankOneParts']??[],static fn($pn)=>!isset($partsToScore[$pn]) &&
        ($result['lastAnswerAsGiven'][$pn]??'')==='' && ($result['rawScores'][$pn]??0)>0));
}

// One side or both of a written equation as formula => coefficient. Only
// plain formulas are read: no states, charges or surrounding words.
function stemStudioWrittenReaction(string $text): ?array {
    if (strlen($text)>300) return null;
    $text=rtrim(trim(strtr($text,array_flip(STEM_STUDIO_SUBSCRIPTS)+['→'=>'->','⟶'=>'->'])),'.');
    $sides=explode('->',$text);
    if (count($sides)!==2) return null;
    $read=[];
    foreach ($sides as $side=>$terms) {
        $read[$side]=[];
        foreach (explode('+',$terms) as $term) {
            if (!preg_match('/^([1-9]\d{0,2})?\h*((?:(?:[A-Z][a-z]?|\((?:[A-Z][a-z]?\d{0,2})+\))\d{0,2})+)$/D',trim($term),$m) ||
                isset($read[$side][$m[2]])) return null;
            $read[$side][$m[2]]=(int)($m[1]?:1);
        }
        ksort($read[$side],SORT_STRING);
    }
    return $read;
}

// The unique smallest balance of these species, from their atom counts.
function stemStudioBalancedReaction(array $reaction): ?array {
    $blank=static fn(array $side)=>implode(' + ',array_map(static fn($name)=>'__'.$name,array_keys($side)));
    $matrix=stemStudioReactionMatrix('Balance equation: '.$blank($reaction[0]).' -> '.$blank($reaction[1]));
    if (!$matrix || !($values=stemStudioReactionCoefficients($matrix))) return null;
    $i=0;
    foreach ($reaction as &$side) foreach ($side as &$value) $value=$values[$i++];
    unset($side,$value);
    return [$reaction,stemStudioReactionEquation($matrix,$values,false)];
}

// A complete "balance this equation" exercise with nothing else requested.
// "formulas" is set when the page prints every species as a formula.
function stemStudioEquationTask(string $prompt): ?array {
    if (strlen($prompt)>500) return null;
    $lines=array_values(array_filter(array_map('trim',preg_split('/\R/u',$prompt)),'strlen'));
    if ($lines && preg_match('/^(?:part |section )?[A-Z][.):]$/iD',$lines[0])) array_shift($lines);
    // A course heading or a reminder about coefficients of one does not
    // add another task. Strip only complete, recognized headings for parsing.
    // Keep the printed prompt intact on the card and in the page comparison.
    $original=$lines;
    foreach (['chemistry(?:\h+\d{1,3}[a-z]?)?(?:\h+review)?',
        'balancing (?:chemical )?equations(?: worksheet| practice| review)?'] as $heading) {
        // The reader may reproduce the bold type of a whole heading.
        if (count($lines)>2 && preg_match('/^(\*\*|)'.$heading.'\1$/iD',$lines[0])) array_shift($lines);
    }
    $reminder='some (?:of the )?equations may already be balanced\.';
    if (count($lines)===3 && preg_match('/^'.$reminder.'$/iD',$lines[1])) array_splice($lines,1,1);
    elseif (count($lines)===2) $lines[0]=preg_replace('/(?<=\.)\h+'.$reminder.'$/iD','',$lines[0]);
    if (count($lines)!==2 || !preg_match('/^(?:write and balance|balance|write (?:the |a )?balanced (?:chemical )?equations? for)'.
        ' (?:(?:the|each of the|each|this|these) )?(?:following )?(?:(?:word|chemical|skeleton) )?'.
        '(?:equations?|reactions?)(?: below)?[.:]$/iD',$lines[0])) return null;
    $line=preg_replace('/^(?:\(?\d{1,2}[.)]|[a-z][.)])\h+/iu','',$lines[1]);
    if (preg_match_all('/→|->/u',$line)!==1) return null;
    $terms=array_map(static fn($side)=>count(explode('+',$side)),preg_split('/→|->/u',$line));
    $formulas=stemStudioWrittenReaction($line);
    // Decorated exercises are admitted only when atom counts can settle
    // the whole task. A word equation still needs its separate reader.
    if ($original!==$lines && !$formulas) return null;
    return compact('formulas','terms');
}

// The page prints formulas without coefficients, so arithmetic alone fixes
// the answer and a proposed key must be that exact reaction.
function stemStudioBalancedSkeleton(array $item): ?array {
    $task=is_string($item['prompt']??null)?stemStudioEquationTask($item['prompt']):null;
    if (!$task || !$task['formulas']) return null;
    foreach ($task['formulas'] as $side) if (array_diff($side,[1])) return null;
    return stemStudioBalancedReaction($task['formulas']);
}

function stemStudioSkeletonAnswer(array $item,string $key): ?string {
    $solved=stemStudioBalancedSkeleton($item);
    return $solved && stemStudioWrittenReaction($key)===$solved[0] ? $solved[1] : null;
}

// A readable key that is not the one balance of the printed formulas.
function stemStudioSkeletonConflict(array $item): bool {
    $key=$item['equation']??$item['referenceKey']??null;
    return !empty($item['worksheetImport']) && is_string($key) && is_string($item['prompt']??null) &&
        ($task=stemStudioEquationTask($item['prompt'])) && $task['formulas'] &&
        !array_diff(array_merge(...array_map('array_values',$task['formulas'])),[1]) &&
        stemStudioWrittenReaction($key)!==null && stemStudioSkeletonAnswer($item,$key)===null;
}

// The reader's final equation, or the only one it writes.
function stemStudioStatedReaction(string $solution): ?array {
    $written=[];
    if (preg_match_all('/^\h*(?:\*\*)?Final answer:(?:\*\*)?\h*(.+?)\h*$/imu',$solution,$m)) $written=[end($m[1])];
    else foreach (preg_split('/\R/u',$solution) as $line)
        if (preg_match('/→|->/u',$line)) $written[]=$line;
    return count($written)===1 ? stemStudioWrittenReaction(stemStudioReportedField($written[0])) : null;
}

// The reaction the atom counts fix for a numbered coefficient card.
function stemStudioProvenReaction(array $item): ?array {
    if (stemStudioMarkedCoefficients($item)!==true) return null;
    preg_match('/[.:]\s+(\[1\].+)$/suD',trim($item['prompt']),$m);
    return stemStudioWrittenReaction(preg_replace_callback('/\[([1-9])\]/',
        static fn($n)=>$item['parts'][$n[1]-1]['number'].' ',$m[1]));
}

// A written equation exercise that the chemistry scorer could take over. The
// page check is a separate requirement, and may run after this is asked.
function stemStudioEquationPending(array $item): bool {
    if (empty($item['worksheetImport']) || ($item['type']??null)!=='essay' || !empty($item['approved']) ||
        !is_string($item['referenceKey']??null) || !is_string($item['prompt']??null) ||
        array_intersect(array_keys($item),['qid','parts','variants','pin','figure','diagram','rubric','sketch','bestOf',
            'tableCells'])) return false;
    if (isset($item['responseLayout'])) {
        $fields=$item['responseLayout']['fields']??[];
        if (count($fields)!==1 || ($fields[0]['kind']??null)!=='value' || !empty($fields[0]['box'])) return false;
    }
    return stemStudioEquationTask($item['prompt'])!==null;
}

// Replace a written equation reference with the chemistry scorer, once the
// transcription was checked against the page. A word equation also needs the
// independent reader to write the same reaction.
function stemStudioUpgradeEquation(array &$item,?string $solution=null): bool {
    if (!stemStudioEquationPending($item) || !stemStudioPageConfirmed($item)) return false;
    $task=stemStudioEquationTask($item['prompt']);
    $key=stemStudioSkeletonAnswer($item,$item['referenceKey']);
    if ($key===null) {
        if ($task['formulas'] || $solution===null) return false;
        $reaction=stemStudioWrittenReaction($item['referenceKey']);
        $solved=$reaction?stemStudioBalancedReaction($reaction):null;
        if (!$solved || $solved[0]!==$reaction || [count($reaction[0]),count($reaction[1])]!==$task['terms']) return false;
        if (stemStudioStatedReaction($solution)!==$reaction) return false;
        $key=$solved[1];
    }
    unset($item['referenceKey'],$item['answerSeal'],$item['answerCheck']);
    $item['type']='chemeqn';
    $item['equation']=$key;
    return true;
}

// "[1] N2 + [2] H2 -> [3] NH3" with one numbered answer box per marker.
// null when the card is not that exercise, false when a key disagrees with
// the atom count. A marker is a position, never a printed coefficient.
function stemStudioMarkedCoefficients(array $item): ?bool {
    if (empty($item['worksheetImport']) || ($item['type']??null)!=='multipart' || !is_string($item['prompt']??null) ||
        !is_array($item['parts']??null) || !array_is_list($item['parts']) || isset($item['bestOf']) ||
        !preg_match('/^balance (?:(?:the|these|each of the|each) )?(?:following )?(?:chemical )?equations?(?: below)?[.:]'.
            '\s+(.+)$/isuD',trim($item['prompt']),$m) || preg_match_all('/→|->/u',$m[1])!==1) return null;
    $reaction=[];
    $marker=0;
    foreach (preg_split('/→|->/u',$m[1]) as $i=>$side) {
        $terms=[];
        foreach (explode('+',$side) as $term) {
            if (!preg_match('/^\[([1-9])\]\h*([^\s\[\]]+)$/uD',trim($term),$t) || (int)$t[1]!==++$marker) return null;
            $terms[]=$t[2];
        }
        $reaction[$i]=implode(' + ',$terms);
    }
    if ($marker!==count($item['parts'])) return null;
    foreach ($item['parts'] as $i=>$part) {
        if (($part['type']??null)!=='number' || !is_string($part['prompt']??null) ||
            !preg_match('/^blank '.($i+1).'(?: (?:\[blank\]|_{2,}))?$/iD',trim($part['prompt']))) return null;
    }
    // Keep the printed order, which the reaction reader above would sort.
    $blank=static fn($side)=>implode(' + ',array_map(static fn($name)=>'__'.trim($name),explode('+',$side)));
    $matrix=stemStudioReactionMatrix('Balance equation: '.strtr($blank($reaction[0]).' -> '.$blank($reaction[1]),
        array_flip(STEM_STUDIO_SUBSCRIPTS)));
    if (!$matrix || !($values=stemStudioReactionCoefficients($matrix))) return null;
    foreach ($item['parts'] as $i=>$part) {
        if (($part['number']??null)!==(string)$values[$i] || ($part['tolerance']??null)!=='0' ||
            array_intersect(array_keys($part),['units','exactUnit','variants','pin','sigfigs'])) return false;
    }
    return true;
}

// The imported card keeps the printed line. State the convention the exact
// grader applies before the student answers.
function stemStudioEquationRules(array $item,array &$compiled): void {
    if (empty($item['worksheetImport'])) return;
    if (($item['type']??null)==='chemeqn' && is_string($item['prompt']??null) && stemStudioEquationTask($item['prompt']))
        $hint=_('Use the smallest whole-number coefficients. Leave out state symbols.');
    elseif (stemStudioMarkedCoefficients($item)!==null)
        $hint=_('Use the smallest whole-number coefficients, including any 1s.');
    else return;
    $compiled['text']=preg_replace('/\$answerbox\b/',encodeQuickQuestionText($hint)."\n\n".'$0',$compiled['text'],1);
}
