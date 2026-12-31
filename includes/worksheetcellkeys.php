<?php
// Keep the full source table in view. Limit the requested output to whole
// rows, within one native question's cell limit. All chunks keep the original
// question index for image ownership and source review.
function stemStudioCellRequests(array $request): array {
    if (($request['tableBlanks']??0)<=STEM_STUDIO_TABLE_MAX_CELLS) return [$request];
    $rows=[];
    foreach ($request['cellOrder'] as $cell) $rows[$cell[0]][]=$cell;
    $groups=[];
    $chunk=[];
    foreach ($rows as $cells) {
        if (count($chunk)+count($cells)>STEM_STUDIO_TABLE_MAX_CELLS) {
            $groups[]=$chunk;
            $chunk=[];
        }
        array_push($chunk,...$cells);
    }
    $groups[]=$chunk;
    return array_map(static fn($part)=>['cellOrder'=>$part,'tableBlanks'=>count($part),
        'sourceBlankCount'=>$request['tableBlanks']]+$request,$groups);
}

// Hold serialized [row,column,"value"] replies, including quoted row
// numbers. Numeric vectors such as [1,2,3], intervals and chemical
// notation remain valid plain strings.
function stemStudioCellAddressText(string $text): bool {
    return (bool)preg_match('/^\h*\[\h*(?:(?:"-?\d+"|-?\d+)\h*,\h*){2}["{]/mu',$text);
}

// Keep provider-defined data out of the draft, especially HTML, verification
// flags and alternative answers for unrelated formulas. Equivalent formula
// notation is checked by the table compiler against the final primary value.
function stemStudioCellKey($value) {
    if (is_string($value)) {
        $text=trim($value);
        return stemStudioFieldAnswer($text) && mb_strlen($text)<=120 && !stemStudioCellAddressText($text) &&
            !preg_match('/[?\r\n]|_{2,}|\[blank\]|<\/?[A-Za-z][^>]*>/iu',$text) ? $text : '?';
    }
    if (!is_array($value) || array_diff(array_keys($value),['answer','accept']) ||
        !is_string($value['answer']??null) || !is_array($value['accept']??null) ||
        !array_is_list($value['accept']) || count($value['accept'])>8) return '?';
    $answer=stemStudioCellKey($value['answer']);
    if ($answer==='?') return '?';
    $accepted=[];
    foreach ($value['accept'] as $other) {
        if (is_string($other) && ($alt=stemStudioCellKey($other))!=='?') $accepted[]=$alt;
    }
    return ['answer'=>$answer,'accept'=>$accepted];
}

// An addressed answer is [row, column, value]. A missing address remains
// empty at its own position. A duplicate cannot overwrite an earlier reply.
// Historical, unaddressed vectors are only compatible with a whole grid of
// exactly the right length. Their order still requires independent checking.
function stemStudioCellAnswers(array $table,array $request,array $reply): ?array {
    $order=$request['cellOrder']??null;
    if (!is_array($order) || !$order || !array_is_list($reply) || !$reply ||
        count($reply)>2*count($order)) return null;
    $allowed=[];
    foreach ($order as [$r,$c]) $allowed[$r.':'.$c]=true;
    $positions=[];
    foreach ($table['blanks'] as $i=>[$r,$col]) $positions[$r.':'.($col+1)]=$i;
    if (array_diff_key($allowed,$positions)) return null;
    $addressed=false;
    foreach ($reply as $entry) {
        if (is_array($entry) && array_is_list($entry)) $addressed=true;
    }
    if (!$addressed) {
        if (isset($request['sourceBlankCount']) || count($reply)!==count($positions) ||
            array_keys($allowed)!==array_keys($positions)) return null;
        return array_map('stemStudioCellKey',$reply);
    }
    $answers=[];
    foreach ($reply as $entry) {
        if (!is_array($entry) || !array_is_list($entry) || count($entry)!==3 ||
            !is_int($entry[0]) || !is_int($entry[1])) return null;
        $address=$entry[0].':'.$entry[1];
        if (!isset($allowed[$address])) return null;
        $id=$positions[$address];
        $answers[$id]=isset($answers[$id]) ? '?' : stemStudioCellKey($entry[2]);
    }
    return $answers;
}

// The temporary vector and readable reference always describe the same
// state. Never reuse an editable teacher key as a provider checkpoint.
function stemStudioApplyCellKeys(array &$item,array $request,string $answer,?array &$omitted=null): void {
    if (($item['type']??null)!=='essay' || !empty($item['approved']) || empty($request['cellOrder'])) return;
    $table=stemStudioSourceResponseTable($item['prompt']);
    if (!$table) return;
    $reply=json_decode($answer,true,8);
    // A lone address must not double as a three-cell positional vector.
    // json_decode(...,true) also turns objects with numeric keys into lists.
    $vector=is_array($reply) && str_starts_with(ltrim($answer),'[') &&
        !(count($reply)===3 && is_int($reply[0]??null) && is_int($reply[1]??null));
    $updates=$vector ? stemStudioCellAnswers($table,$request,$reply) : null;
    if ($updates===null) {
        if (isset($request['sourceBlankCount']) || isset($item['tableCells']) || isset($item['referenceKey'])) return;
        // Never flatten a rejected structured reply into line-by-line keys.
        // Keep every slot unresolved, including any plausible-looking values
        // whose position depended on a malformed or foreign address.
        if ((is_array($reply) && $reply && (!$vector || array_filter($reply,'is_array'))) ||
            (!is_array($reply) && (stemStudioCellAddressText($answer) || preg_match('/^\s*\[\s*[\[{]/u',$answer)))) {
            $updates=array_fill(0,count($table['blanks']),'?');
        } else {
            // Retain a short legacy vector or readable key for manual review.
            $fallback=is_array($reply) ? implode("\n",$reply) : $answer;
            if (!stemStudioFieldAnswer($fallback)) return;
            $item['referenceKey']=$fallback;
            stemStudioHoldResponseLayout($item,_('Check the table key. Some answers could not be matched to worksheet cells.'));
            return;
        }
    }
    $cells=$item['tableCells']??array_fill(0,count($table['blanks']),'?');
    if (!is_array($cells) || !array_is_list($cells) || count($cells)!==count($table['blanks'])) return;
    if (isset($item['referenceKey']) && (!isset($item['tableCells']) ||
        $item['referenceKey']!==stemStudioTableReference($table,$cells))) return;
    foreach ($updates as $i=>$value) {
        if ($cells[$i]==='?') $cells[$i]=$value;
    }
    if (!stemStudioTableFromAnswers($table,$cells)) return;
    $item['tableCells']=$cells;
    $item['referenceKey']=stemStudioTableReference($table,$cells);
    // Distinguish an omitted address from an explicitly uncertain answer.
    // A second opinion on "?" cannot resolve a missing worksheet convention.
    $omitted=[];
    $requested=[];
    foreach ($request['cellOrder'] as [$row,$col]) $requested[$row.':'.$col]=true;
    foreach ($table['blanks'] as $i=>[$row,$col]) {
        if ($cells[$i]==='?' && !isset($updates[$i]) && isset($requested[$row.':'.($col+1)]))
            $omitted[]=[$row,$col+1];
    }
    unset($item['answerCheck'],$item['answerSeal']);
    stemStudioUpdateVerification($item);
}

// Each original table chunk has its own completion state. A response for
// another chunk of the same question must not block an omitted-address retry.
function stemStudioCellRetry(array $q,array $request,?array $omitted): ?array {
    if (!empty($q['approved']) || ($q['type']??null)!=='essay' || !$request['cellOrder'] || $omitted===[]) return null;
    if (!isset($q['tableCells'])) return stemStudioNeedsReference($q)?$request:null;
    $table=stemStudioSourceResponseTable($q['prompt']);
    $cells=$q['tableCells'];
    if (!$table || !is_array($cells) || !array_is_list($cells) || count($cells)!==count($table['blanks']) ||
        ($q['referenceKey']??null)!==stemStudioTableReference($table,$cells)) return null;
    $open=[];
    foreach ($table['blanks'] as $i=>[$r,$c]) if ($cells[$i]==='?') $open[$r.':'.($c+1)]=true;
    $retry=[];
    foreach ($omitted??$request['cellOrder'] as [$r,$c]) if (isset($open[$r.':'.$c])) $retry[]=[$r,$c];
    return $retry?['cellOrder'=>$retry,'tableBlanks'=>count($retry),'sourceBlankCount'=>count($cells)]+$request:null;
}
