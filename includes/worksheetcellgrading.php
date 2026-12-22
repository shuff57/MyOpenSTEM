<?php
// Explicit teacher rules take priority over the subject-specific deductions
// in worksheettable.php. No rules are inferred into the saved worksheet.
function stemStudioCellGrading(array $raw, int $row, int $column): array {
    $error=static fn(string $reason)=>new InvalidArgumentException(sprintf(
        _('Row %1$d, column %2$d. %3$s'),$row,$column,$reason));
    $alts=array_key_exists('accept',$raw)?$raw['accept']:[];
    if (!is_array($alts) || !array_is_list($alts) || count($alts)>8)
        throw $error(_('Enter up to eight alternative answers.'));
    foreach ($alts as $value) {
        if (!is_string($value) || trim($value)==='' || mb_strlen(trim($value))>120 ||
            preg_match('/\*or\*|[\x00-\x1f\x7f]/i',$value))
            throw $error(_('Enter each alternative separately, using up to 120 characters. Remove blank entries and *or* separators.'));
    }
    if (!array_key_exists('grading',$raw) && !array_key_exists('tolerance',$raw)) {
        if (isset($raw['options'])) {
            foreach ($alts as $alias) {
                if (trim($alias)!==trim($raw['answer']))
                    throw $error(_('A dropdown has one correct choice. Clear Also accept or remove the dropdown choices.'));
            }
        } elseif (preg_match('/\*or\*/i',$raw['answer'])) {
            throw $error(_('Remove the *or* separator. Enter alternative answers in Also accept.'));
        }
        return [];
    }
    $mode=$raw['grading']??null;
    if (!in_array($mode,['number','text','written'],true))
        throw $error(_('Choose a grading rule for this answer.'));
    if (isset($raw['options']))
        throw $error(_('Clear the dropdown choices or use the suggested grading rule.'));
    if ($mode!=='number' && array_key_exists('tolerance',$raw))
        throw $error(_('Only a numeric answer can have a tolerance.'));
    if ($mode==='written') {
        if ($alts) throw $error(_('Clear alternatives before choosing a written response.'));
        return ['grading'=>'written'];
    }
    foreach (array_merge([$raw['answer']],$alts) as $value) {
        if (!is_string($value) || trim($value)==='' || mb_strlen(trim($value))>120 ||
            preg_match('/\*or\*/i',$value))
            throw $error(_('Check the answer and each alternative. Enter alternatives separately.'));
        if ($mode==='number') {
            $number=str_replace('−','-',trim($value));
            if (!preg_match('/^[-+]?(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+)$/D',$number) ||
                !is_finite((float)$number)) throw $error(_('Use decimal numbers and put units in the heading.'));
        }
    }
    if ($mode==='text') return ['grading'=>'text'];
    require_once __DIR__.'/../assessment/DecimalComparison.php';
    $value=\IMathAS\assessment\DecimalComparison::authored($raw['tolerance']??null);
    if ($value===null || $value<0)
        throw $error(_('Enter a nonnegative absolute tolerance. Use 0 for an exact value.'));
    return ['grading'=>'number','tolerance'=>$value];
}

// A legacy writer sometimes used a word in place of an unresolved cell.
// Keep that word available to the teacher. An explicit text rule or a
// printed dropdown can legitimately use e.g. "unknown" as a classification.
function stemStudioUnconfirmedTableCell(array $cell): bool {
    if (($cell['grading']??null)==='written') return false;
    if (!is_string($cell['answer']??null) || trim($cell['answer'])==='') return true;
    if (($cell['grading']??null)==='text' || !empty($cell['options'])) return false;
    return preg_match('/^(?:review|unknown|undetermined|unresolved|unreadable|not enough information|null|\?+|_{2,}|\[blank\]|\[\]|\{\}|\[\[\]\])$/iuD',
        trim($cell['answer']))===1;
}

// Match tableCellNeedsKey. A teacher can choose written review with no
// sample answer. A graded text or dropdown cell still needs a nonempty key.
function stemStudioUnresolvedTableKeys(array $item): bool {
    if (empty($item['worksheetImport']) || ($item['type']??null)!=='table' ||
        !is_array($item['table']['rows']??null)) return false;
    foreach ($item['table']['rows'] as $r=>$row) {
        if (!$r || !is_array($row)) continue;
        foreach ($row as $cell) if (is_array($cell) && stemStudioUnconfirmedTableCell($cell)) return true;
    }
    return false;
}

// Only the suggested rule of an imported answer can depend on printed
// instructions. Derive it on the compiler's copy so clearing or editing a
// direction never leaves an inferred override in the teacher's worksheet.
function stemStudioSuggestedTableRule(array $cell,bool $separateWork,array $row): array {
    if (isset($cell['grading']) || !empty($cell['options'])) return [];
    $header=$cell['header'];
    $directions=$cell['directions'];
    // Studio adds this convention when a teacher accepts mass estimates.
    // It describes the calculation, not the precision of every answer.
    // Keep the original for display and the separate neutron-basis check.
    $massRule=STEM_STUDIO_MASS_RULE;
    if (str_contains($directions,$massRule)) {
        $headers=array_map(static fn($h)=>strtolower(trim($h)),$cell['headers']);
        if (!array_diff(['mass number','neutrons','atomic number'],$headers) &&
            array_intersect(['symbol','element symbol'],$headers) && count(array_unique($headers))===count($headers))
            $directions=str_replace($massRule,'',$directions);
    }
    $text=$directions."\n".$header;
    // Only a printed instruction immediately to the left can qualify this
    // field. A neighboring answer or another section's rule is not a given.
    $left=$cell['col']-1;
    if (is_string($row[$left]??null) &&
        preg_match('/^(?:(?:required|requested)\h+)?(?:format|instructions?|precision|question|task)$/iuD',trim($cell['headers'][$left])))
        $text.="\n".$row[$left];
    $written=['grading'=>'written','review'=>_('Check the requested format and the key. This cell uses a written response until you choose a grading rule.')];
    $widths='[0-9]{1,2}|zero|one|two|three|four|five|six|seven|eight|nine|ten|eleven|twelve';
    $text=preg_replace('/\b('.$widths.')\h+(?:decimals|decimal\h+digits?|(?:digits?|places?)\h+after\h+(?:the\h+)?decimal(?:\h+point)?)\b/iu',
        '$1 decimal places',$text);
    // A label can rely on capitalization, include leading zeros or end with
    // a letter that looks like a unit. Never show part of the code as a hint.
    $id='/\b(?:ids?|identifiers?|codes?|barcodes?|serial numbers?|grid references?)\b/iu';
    if (preg_match($id,$header) || (!preg_grep($id,$cell['headers']) &&
        preg_match('/\bleading\h+zero(?:e?s)?\b|\b(?:enter|write|record|copy|type)\h+(?:(?:the|each|every|all|your)\h+)?'.
            '(?:(?:\w+[ -]digit\h+)?(?:codes?|ids?|identifiers?)\b|exactly\h+(?:'.$widths.')\h+digits?\b)/iu',$text))) {
        if (!preg_match('/^[a-z0-9_-]+$/iD',$cell['answer'])) return $written;
        if (preg_match('/\b('.$widths.')[ -]+digits?\b/iu',$text,$m)) {
            $width=array_search(strtolower($m[1]),['','one','two','three','four','five','six','seven','eight','nine','ten','eleven','twelve'],true) ?: (int)$m[1];
            if (!ctype_digit($cell['answer']) || strlen($cell['answer'])!==$width) return $written;
        }
        return ['grading'=>'text'];
    }
    // In a monohybrid cross TT, Tt and tt are distinct genotypes. An
    // all-lowercase pair must not fall through to name or meaning matching.
    // Do not infer a key, an alternate spelling, or change a teacher rule.
    $answer=$cell['answer'];
    if (preg_match('~^([a-z])\h*[/|-]?\h*\1[.]?$~iuD',$answer)) {
        $side=is_string($row[0]??null)?trim($row[0]):'';
        $top=trim($header);
        $square=preg_match('/\bpunnett\h+squares?\b/iu',$directions) &&
            preg_match('/^([a-z])\1$/iD',$side.$top) && strlen($side)===1;
        if ($square || preg_match('/\bgenotypes?\b/iu',$header)) {
            if (strlen($answer)!==2) return ['grading'=>'written',
                'review'=>_('Check the allele notation. Choose text grading and enter accepted spellings, or review this response manually.')];
            require_once __DIR__.'/worksheetanswerformats.php';
            $rule=['grading'=>'text','genotype'=>true];
            $other=stemStudioLabelCase(['type'=>'string','blankanswer'=>$answer],$text,[]);
            if ($square && $answer!==$side.$top && $answer!==$top.$side) {
                $rule['review']=_('Check this genotype against the row and column alleles. Capitalization matters.');
            } elseif ($answer[0]!==$answer[1] &&
                preg_match('/\b(upper[\h-]?case|lower[\h-]?case|capital)\h+(?:(?:alleles?|letters?)\h+)?first\b/iu',$text,$order) &&
                (str_starts_with(strtolower($order[1]),'lower')!==ctype_lower($answer[0]))) {
                $rule['review']=_('Check the order of the alleles against the printed directions.');
            } elseif ($other && !in_array($other,$cell['accept'],true)) {
                $rule['review']=_('Confirm the allele order. If either order is valid, add the other spelling in Also accept.');
            }
            return $rule;
        }
    }
    if (!preg_match('/^[+−-]?(?:\d|\.\d)/uD',$cell['answer'])) return [];
    $kind=stemStudioTableCellKind($cell);
    if (in_array($kind['kind'],['charge','isotope','formula'],true)) return [];
    require_once __DIR__.'/worksheetresponseplan.php';
    // Units supplied by the heading are givens. A separate instruction
    // to write a unit still applies, even if that unit is also printed.
    $headingUnit='~(?:^|\(|\[)\h*('.stemStudioUnitSymbols().')\h*(?:\)|\])?\h*$~uD';
    if (preg_grep($headingUnit,$cell['headers'])) {
        $text=preg_replace('/\b(?:use|using|in)\h+(?:the\h+)?units?\h+(?:shown|given|printed|specified|indicated)\h+in\h+(?:the\h+)?(?:column\h+)?headings?\b/iu','',$text);
        if (preg_match($headingUnit,$header,$unit)) $text.="\n___ ".$unit[1];
    }
    $text=preg_replace('/(?:\bpercent(?:age)?|%)\h+(?:sign|symbol)\b/iu','unit',$text);
    $format=stemStudioPrintedRequirements($text,false);
    if (!in_array(stemStudioUnitInstruction($text,$remaining,false),['','bare'],true) ||
        preg_match('/\bunits?\h+in\h+(?:your\h+)?(?:answers?|responses?)\h+(?:(?:are|is)\h+)?(?:optional|required)\b|'.
            '\bwith\h+and\h+without\h+units?\b/iu',$text)) {
        return ['grading'=>'written','review'=>_('Check whether students should enter units. This cell uses a written response to keep the complete measurement.')];
    }
    if ((isset($format['work']) && !$separateWork && $kind['kind']==='number') ||
        isset($format['notation']) || isset($format['significantFigures']) ||
        isset($format['absoluteTolerance']) || preg_match('/\b(?:sig(?:nificant)?\.?\h*(?:figs?|figures?|digits?)|tolerance|uncertainty)\b|±/iu',$text))
        return $written;
    $places=$format['decimalPlaces']??null;
    $round=preg_match('/\b(?:round(?:ed|ing)?|nearest)\b/iu',$text);
    if (($places===null && preg_match('/\b(?:decimal\h+places?|d\.?\h*p|trailing\h+zero(?:e?s)?)\b/iu',$text)) ||
        ($places!==null && preg_match('/\b(?:at\h+(?:least|most)|up\h+to|no\h+(?:more|fewer)\h+than)\h+(?:'.$widths.')\h*(?:decimal\h+places?|d\.?\h*p)\b/iu',$text)))
        return $written;
    if ($places===null && !$round && !preg_match('/\b(?:exact(?:ly)?|unrounded)\b/iu',$text)) return [];
    if ($kind['kind']!=='number' || !empty($cell['accept'])) return $written;
    if ($places!==null) {
        if (preg_match_all('/\b\w+\h*(?:decimal\h+places?|d\.?\h*p)\b/iu',$text,$matches)>1) {
            foreach ($matches[0] as $instruction)
                if ((stemStudioPrintedRequirements($instruction)['decimalPlaces']??null)!==$places) return $written;
        }
        if ($kind['decimals']>$places) return $written;
        if (!$round || preg_match('/\b(?:exactly|precisely|show|display|trailing\h+zero(?:e?s)?)\b/iu',$text)) {
            // Decimal places are a spelling constraint. Preserve the sign
            // and optional zero before the point, but not a shorter answer.
            if ($kind['decimals']!==$places) return $written;
            $value=$kind['value'];
            $digits=ltrim($value,'+-');
            $signs=preg_match('/^0+\.0+$/D',$digits) ? ['','+','-','−'] :
                ($value[0]==='-' ? ['-','−'] : ['','+']);
            $forms=[];
            foreach ($signs as $sign) {
                $forms[]=$sign.$digits;
                if (str_starts_with($digits,'0.')) $forms[]=$sign.substr($digits,1);
            }
            return ['grading'=>'text','answer'=>$value,'accept'=>array_values(array_diff($forms,[$value])),
                'printedUnit'=>$kind['unit']];
        }
    }
    // Rounding the result and writing a fixed number of places are distinct.
    // Only the stated result is correct. Allow equivalent numeric notations.
    return ['exact'=>true];
}

// An explicit work row or column can already collect the explanation.
// Do not turn the neighboring answers into duplicate written fields.
function stemStudioSeparateTableWork(array $rows,array $cells): bool {
    foreach ($cells as $cell) {
        $label=$rows[$cell['row']][0];
        if (preg_match('/\b(?:work|calculations?|reasoning)\b/iu',$cell['header']."\n".(is_string($label)?$label:'')) &&
            stemStudioTableCellKind($cell)['kind']==='prose') return true;
    }
    return false;
}

function stemStudioTableInstructionNotice(array $item): ?string {
    if (empty($item['worksheetImport']) || ($item['type']??null)!=='table') return null;
    try { $cells=stemStudioTableAnswerCells($item); }
    catch (InvalidArgumentException $e) { return null; } // The compiler reports invalid cells separately.
    foreach ($cells as $cell) if (isset($cell['review']))
        return sprintf(_('Row %1$d, column %2$d. %3$s'),$cell['row'],$cell['col']+1,$cell['review']);
    return null;
}

// A teacher has not adopted any of these mass/neutron values yet. Ask the
// same compiler that will grade them, without changing any keys or rules.
// Other unfinished cells must remain empty in the teacher's draft.
function stemStudioMassEstimateHolds(array $item): array {
    $rows=$item['table']['rows']??null;
    if (!is_array($rows)) return [];
    $pending=[];
    foreach ($rows as $r=>$row) {
        if (!$r || !is_array($row)) continue;
        foreach ($row as $c=>$cell) {
            if (!is_array($cell) || ($cell['answer']??null)!=='' || isset($cell['grading'])) continue;
            if (isset($cell['roundedSuggestion'])) {
                // This is still a missing key, not a written answer.
                $pending["$r.$c"]='reviewEstimate';
                $item['table']['rows'][$r][$c]['answer']=$cell['roundedSuggestion'];
            } else {
                // Skip unresolved fields in this probe. An empty Work column
                // cannot stand in for a confirmed written response.
                $item['table']['rows'][$r][$c]='';
            }
        }
    }
    if (!$pending) return [];
    try {
        foreach (stemStudioTableAnswerCells($item) as $cell) {
            $key=$cell['row'].'.'.$cell['col'];
            if (isset($pending[$key]) && stemStudioTableCellKind($cell)['kind']==='number')
                unset($pending[$key]);
        }
    } catch (InvalidArgumentException|TypeError $e) {
        // Never promise automatic scoring for an invalid proposal.
    }
    return $pending;
}

// Give the teacher the compiler's actual decision without copying directions,
// private answers or inferred overrides into the draft. Invalid or incomplete
// tables still autosave and use the editor's provisional counts.
function stemStudioTableModes(array $draft): array {
    $modes=[];
    foreach ($draft['questions']??[] as $i=>$item) {
        if (empty($item['worksheetImport']) || ($item['type']??'')!=='table') continue;
        try {
            $rows=[];
            foreach (stemStudioTableAnswerCells($item) as $cell) {
                $r=$cell['row'];
                $c=$cell['col'];
                $source=$item['table']['rows'][$r][$c];
                if (isset($source['grading']) || !empty($source['options'])) continue;
                $kind=stemStudioTableCellKind($cell);
                $rows["$r.$c"]=match ($kind['kind']) {
                    'prose'=>isset($cell['review'])?'review':'written',
                    'literal'=>!empty($cell['genotype'])?'genotype':(array_key_exists('printedUnit',$cell)?'places':'code'),
                    'number'=>(!empty($cell['exact']) || ($item['table']['exact']??false)===true ||
                        !$kind['decimals'])?'exact':'rounded',
                    default=>'automatic',
                };
            }
            if ($rows) $modes[$i]=$rows;
        } catch (InvalidArgumentException|TypeError $e) {
            // Older drafts can still contain estimates for a question
            // requiring written work. Keep these proposals private and inert.
            if (isset($item['table']['roundedSource']) && ($held=stemStudioMassEstimateHolds($item)))
                $modes[$i]=$held;
        }
    }
    return $modes;
}

// A saved draft can contain a checker result from before a teacher changed
// a grading rule. These choices always require explicit teacher approval.
function stemStudioTeacherGradedTable(array $item,bool $verifySource=false): bool {
    // A checked table can still be stored as its addressed source vector.
    // Check the same printed requirements before transferring a historical
    // seal. Work instructions can be in a single table heading. Keep
    // independent checks on the other fields available during extraction.
    if (($item['type']??null)==='essay' && !empty($item['worksheetImport']) && isset($item['tableCells']) &&
        is_string($item['prompt']??null) && ($verifySource || preg_match('/\b(?:punnett|genotypes?)\b/iu',$item['prompt'])) &&
        ($source=stemStudioTableKeyed($item))) {
        $item['type']='table';
        $item['prompt']=$source['directions'];
        $item['table']=['rows'=>stemStudioTableFromAnswers($source,$item['tableCells'])];
    }
    if (($item['type']??'')!=='table' || !is_array($item['table']['rows']??null)) return false;
    foreach ($item['table']['rows'] as $row) {
        if (!is_array($row)) continue;
        foreach ($row as $cell) {
            if (is_array($cell) && (array_key_exists('grading',$cell) ||
                (!empty($item['worksheetImport']) && stemStudioUnconfirmedTableCell($cell)))) return true;
        }
    }
    // A valid historical signature may predate the printed-format guard.
    return stemStudioTableInstructionNotice($item)!==null;
}
