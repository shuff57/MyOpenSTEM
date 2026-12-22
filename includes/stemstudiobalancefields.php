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
    $directions='Balance (?:(?:the|this|each|these) )?(?:following )?(?:chemical )?equations?'.
        '(?: (?:with|using) '.$integers.')?[.:]'.
        '(?: (?:Fill in|Enter|Write) (?:(?:all|the) )?(?:(?<count>'.$slots.') )?(?:missing )?coefficients[.:])?';
    if (!preg_match('/^(?<intro>(?:.*?[.!] )?'.$directions.') (?<reaction>.+)$/iuD',$prompt,$m) ||
        preg_match('/[_?=→]|\[blank\]|->|\b(?:work|show|steps?|explain|classify|choose|either|optional|bonus|credit|points?|marks?|omit|skip|tally|ratios?|identify|fractions?|decimals?|leave|except|not (?:to )?(?:balance|enter|include|fill|write|use|put|supply)|never|without|instead|ignore)\b/iu',$m[1])) return null;
    // A multiple, or a request to scale a ratio, conflicts with the
    // generated instruction to use the least positive integers.
    if (preg_match('/\b(?:multiples?|scale[ds]?|double|triple|twice|halve|arbitrary)\b/iu',$m['intro'])) return null;
    $equation=$m['reaction'];
    $ratio=null;
    if (preg_match('/ (___(?: *: *___)+)$/D',$equation,$line)) {
        $ratio=substr_count($line[1],'___');
        $equation=substr($equation,0,-strlen($line[0]));
    }
    $printed=preg_split('/\s*(?:→|->)\s*/u',trim($equation));
    if (count($printed)!==2) return null;
    $names=$display=$atoms=$given=[];
    foreach ($printed as $side=>$terms) {
        if ($side) $split=count($names);
        foreach (explode('+',$terms) as $slot) {
            if (!preg_match('/^(___|\[blank\]|[1-9][0-9]{0,2}) *([A-Za-z(][A-Za-z0-9₀-₉()]{0,59})$/uD',trim($slot),$field)) return null;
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
