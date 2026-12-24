<?php
// Source links authorize grouping cards from one confirmed file, never an
// answer, a grade or approval. Use a separate signing domain from answer seals.
function stemStudioSourceLinkKey(): ?string {
    $key=$GLOBALS['CFG']['GEN']['filesigsecret']??null;
    if (is_array($key)) $key=$key[0]??null;
    return is_string($key) && strlen($key)>=16 ? $key : null;
}

// Map order can change in a browser round trip. List order (parts, rows,
// marker positions) is significant. Sort copies without touching the draft.
function stemStudioSourceValue($value,int $depth=0) {
    if ($depth>=64 || is_object($value) || is_resource($value))
        throw new InvalidArgumentException('Invalid source card.');
    if (!is_array($value)) return $value;
    if (!array_is_list($value)) ksort($value,SORT_STRING);
    $result=[];
    foreach ($value as $name=>$field) $result[$name]=stemStudioSourceValue($field,$depth+1);
    return $result;
}

function stemStudioSourceCardDigest($card): ?string {
    if (!is_array($card) || !empty($card['sourceDetached']) || ($card['worksheetImport']??null)!==true ||
        !is_int($card['sourcePage']??null) || $card['sourcePage']<1) return null;
    if (isset($card['sourceLabel'])) {
        if (!is_string($card['sourceLabel'])) return null;
        $card['sourceLabel']=trim($card['sourceLabel']);
    }
    // Only these top-level fields change as verifications are refreshed.
    // Retain the source page evidence and every nested answer and diagram.
    unset($card['approved'],$card['verified'],$card['answerVerified'],$card['verification'],
        $card['answerSeal'],$card['answerCheck'],$card['sourceWarning']);
    try {
        $json=json_encode(stemStudioSourceValue($card),JSON_THROW_ON_ERROR,64);
    } catch (JsonException|InvalidArgumentException $e) {
        return null;
    }
    return hash('sha256',$json);
}

function stemStudioSourceRow(string $key,int $aid,int $owner,string $batch,string $match,int $size,string $digest): string {
    // Bind the original group size even if only a subset of the questions
    // is still present. Never truncate a group in storage.
    return hash_hmac('sha256',"studio-source-row-v1\0$aid\0$owner\0$batch\0$match\0$size\0$digest",$key);
}

// Call only on a complete, successful server-side image or PDF import.
function stemStudioIssueSourceLink(array $draft,string $sha256,int $aid,int $owner): ?array {
    $key=stemStudioSourceLinkKey();
    $questions=$draft['questions']??null;
    if ($key===null || $aid<1 || $owner<1 || !preg_match('/^[0-9a-f]{64}$/D',$sha256) ||
        !is_array($questions) || !array_is_list($questions) || !$questions || count($questions)>100)
        return null;
    $batch=bin2hex(random_bytes(16));
    $match=hash('sha256','studio-source-v1:'.$batch.':'.$sha256);
    $digests=[];
    foreach ($questions as $card) {
        $digest=stemStudioSourceCardDigest($card);
        if ($digest===null) return null;
        $digests[]=$digest;
    }
    $counts=array_count_values($digests);
    $rows=[];
    foreach ($digests as $digest) {
        // A repeated original is ambiguous even if a later deletion or
        // damaged metadata leaves just one copy of its signature.
        $bound=$counts[$digest]>1?'duplicate:'.$digest:$digest;
        $rows[]=stemStudioSourceRow($key,$aid,$owner,$batch,$match,count($questions),$bound);
    }
    return compact('batch','match','rows');
}

// Validate every group, including older groups that will expire. A draft
// keeps the most recent whole uploads within both retention limits.
function stemStudioSourceLinks($value): array {
    $error=_('Invalid worksheet source links.');
    if (!is_array($value) || !array_is_list($value)) throw new InvalidArgumentException($error);
    $groups=[];
    $total=0;
    foreach ($value as $link) {
        if (!is_array($link) || count($link)!==3 ||
            !is_string($link['batch']??null) || !preg_match('/^[0-9a-f]{32}$/D',$link['batch']) ||
            !is_string($link['match']??null) || !preg_match('/^[0-9a-f]{64}$/D',$link['match']) ||
            !is_array($link['rows']??null) || !array_is_list($link['rows']) ||
            !$link['rows'] || count($link['rows'])>100 || isset($groups[$link['batch']]))
            throw new InvalidArgumentException($error);
        foreach ($link['rows'] as $row)
            if (!is_string($row) || !preg_match('/^[0-9a-f]{64}$/D',$row))
                throw new InvalidArgumentException($error);
        $groups[$link['batch']]=$link;
        $total+=count($link['rows']);
        while (count($groups)>100 || $total>200) $total-=count(array_shift($groups)['rows']);
    }
    return array_values($groups);
}

// The DB uses escaped Unicode and slashes, so its byte count may exceed
// the length of a valid UTF-8 request. Keep the authored work first.
function stemStudioRetainSourceLinks(array $draft,$links): array {
    $draft['sourceLinks']=stemStudioSourceLinks($links);
    if (!$draft['sourceLinks'] || strlen(json_encode($draft,JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR))>2500000)
        unset($draft['sourceLinks']);
    return $draft;
}

// A reviewed split can still be grouped into answer fields, but it is
// no longer an unchanged upload. Keep its signed rows out of ordinary
// file reconnection and source references. Never sign the teacher's new
// description. A group still needs one identical description in the editor.
function stemStudioReviewedLabelDigest($item): ?string {
    if (($item['type']??null)!=='essay' || !is_array($item['diagram']??null) ||
        !is_string($item['sourceWarning']??null) ||
        !str_contains($item['sourceWarning'],'Shared diagram restored by printed number.')) return null;
    unset($item['diagram']['alt']);
    $digest=stemStudioSourceCardDigest($item);
    return $digest===null?null:'reviewed-label-v1:'.$digest;
}

// Resolve positions only for the authenticated teacher and assessment.
// A malformed link must not make an otherwise editable draft unreadable.
function stemStudioReconnectGroups(array $draft,int $aid,int $owner,bool $reviewedLabels=false): array {
    if (!empty($draft['published'])) return [];
    $key=stemStudioSourceLinkKey();
    $questions=$draft['questions']??null;
    if ($key===null || $aid<1 || $owner<1 || !is_array($questions) ||
        !array_is_list($questions) || !$questions || count($questions)>100) return [];
    try {
        $links=stemStudioSourceLinks($draft['sourceLinks']??[]);
    } catch (InvalidArgumentException $e) {
        return [];
    }
    if (!$links) return [];

    // Hash the full card once. At most two short MACs per card
    // and group, independent of diagram size.
    $indices=[];
    foreach ($questions as $i=>$q) {
        $digest=$reviewedLabels?stemStudioReviewedLabelDigest($q):stemStudioSourceCardDigest($q);
        if ($digest!==null) $indices[$digest][]=$i;
    }
    $matched=[];
    foreach ($indices as $digest=>$positions) {
        if (count($positions)!==1) continue;
        $found=null;
        foreach ($links as $index=>$link) {
            $expected=stemStudioSourceRow($key,$aid,$owner,$link['batch'],$link['match'],count($link['rows']),$digest);
            $duplicate=stemStudioSourceRow($key,$aid,$owner,$link['batch'],$link['match'],count($link['rows']),'duplicate:'.$digest);
            foreach ($link['rows'] as $row) {
                if (hash_equals($duplicate,$row)) continue 3;
                if (!hash_equals($expected,$row)) continue;
                // Either the source itself repeated a card, or two uploads
                // could own it. Neither ambiguity can be resolved by order.
                if ($found!==null) continue 3;
                $found=$index;
            }
        }
        if ($found!==null) $matched[$found][]=$positions[0];
    }
    $result=[];
    foreach ($links as $index=>$link) {
        if (isset($matched[$index])) $result[]=['batch'=>$link['batch'],'match'=>$link['match'],
            'indices'=>$matched[$index]];
    }
    return $result;
}
