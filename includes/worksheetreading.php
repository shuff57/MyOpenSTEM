<?php
// One printed range can introduce a reading or picture used on several
// cards. Also recognize the singular headings after a teacher edits a card.
// Keep the missing-material check in step with stemstudio-reading.js.
function stemStudioSharedReadingHeading(string $text): ?array {
    if (!preg_match('/\b(?:base\s+your\s+answer|this\s+question|(?:questions|exercises|problems)\s+#?\s*\d)/iu',$text)) return null;
    $range='(?:questions|exercises|problems)\s+#?\h*(?<first>[1-9]\d{0,2})'.
        '(?:\s*[-–—‒‑]\s*|\s+(?<join>and|to|through|thru)\s+)#?\h*(?<last>[1-9]\d{0,2})\b';
    $which='(?<which>this question|'.$range.')';
    $start='(?:^|(?<=[.!?:] ))\h*\K';
    $material='(?<material>(?:the|this|these)\s+[^.?!:;\r\n]{1,180})';
    $end='(?=[.:](?:\s|$)|\h*(?:\R|$))';
    $read='(?:Use|Read|Study|Refer to)\s+';
    $link='(?:\s+(?:to\s+answer|and\s+answer|for)|[.,:]\s+(?:then\s+)?answer)\s+';
    if (preg_match('~'.$start.'Base\s+your\s+(?:answer|answers\s+to\s+'.$range.')\s+on\s+'.$material.$end.'~imu',$text,$m,PREG_OFFSET_CAPTURE)) {
        $singular='Base your answer on '.$m['material'][0];
    } elseif (preg_match('~'.$start.$read.$material.$link.$which.$end.'~imu',$text,$m,PREG_OFFSET_CAPTURE) ||
        preg_match('~'.$start.'For\s+'.$which.',?\s+'.$read.$material.$end.'~imu',$text,$m,PREG_OFFSET_CAPTURE)) {
        $singular=substr_replace($m[0][0],'this question',$m['which'][1]-$m[0][1],strlen($m['which'][0]));
    } elseif (preg_match('~'.$start.'(?:'.$range.'\s+(?:refer to|are based on)|This question (?:refers to|is based on))\s+'.
        $material.$end.'~imu',$text,$m,PREG_OFFSET_CAPTURE)) {
        $singular='Base your answer on '.$m['material'][0];
    } else return null;
    [$heading,$start]=$m[0];
    $subject=$m['material'][0];
    $graphic=(bool)preg_match('/\b(?:diagram|figure|picture|illustration|photograph|image|map|graph|chart|plot|'.
        'drawing|cross[ -]section)s?\b/iu',$subject);
    $picture=$graphic || preg_match('/\b(?:table|model)s?\b/iu',$subject);
    $passage=(bool)preg_match('/\b(?:passage|reading|excerpt|text|article|paragraph|story|scenario)s?\b/iu',$subject);
    if (!$picture && !$passage && !preg_match('/\b(?:information|data)\b/iu',$subject)) return null;
    require_once __DIR__.'/worksheetchoicechecks.php';
    $before=substr($text,0,$start);
    // Some lessons open with a short comparison as a subtitle. A question
    // in the body, an option or an exercise number still ends the heading.
    if (preg_match('/\?|^\h*'.STEM_STUDIO_OPTION_LABEL.'/imu',$before) &&
        !(preg_match('/^Use (?:this information|the following information|these data) for /iu',$heading) &&
          preg_match('/^\d{1,3}(?:\.\d{1,3}){1,2}\h+[\pL\h-]{3,100}\R'.
            '\p{Lu}[\pL\h-]{1,40} or [\pL\h-]{2,40}\?\R$/uD',$before))) return null;
    return ['heading'=>$heading,'start'=>$start,'singular'=>$singular,'subject'=>$subject,
        'picture'=>$picture,'graphic'=>$graphic,'passage'=>$passage,'first'=>(int)($m['first'][0]??0),'last'=>(int)($m['last'][0]??0),
        'listed'=>strcasecmp($m['join'][0]??'','and')===0];
}

// Require prose before the task. A heading, directions, figure caption,
// question or set of long alternatives does not supply a missing passage.
function stemStudioHasReading(string $text,array $heading,bool $taskInParts): bool {
    $tail=substr($text,$heading['start']+strlen($heading['heading']));
    $body=preg_split('/\?|^\h*'.STEM_STUDIO_OPTION_LABEL.'/imu',ltrim($tail,".: \t\r\n"),2)[0];
    $sentences=preg_split('/(?:(?<=[.!])|(?<=[.!]["”]))\s+|\R/u',trim($body));
    if (!$taskInParts) array_pop($sentences);
    foreach ($sentences as $sentence) {
        $sentence=trim($sentence);
        if (!preg_match('/[.!]["”]?$/uD',$sentence) || preg_match_all('/\pL+/u',$sentence)<2) continue;
        if ($heading['picture'] && preg_match('/^(?:the )?(?:(?:diagram|figure|photograph|image|graph|picture|table)s?\b|'.
            '(?:arrows?|lines?|dots?|symbols?) (?:show|represent|point|indicate|mark|illustrate|depict)s?\b)/iu',$sentence)) continue;
        if (!preg_match('/^\h*(?:choose|select|read|study|use|answer|record|identify|explain|refer|determine|'.
            'mark|write|circle|which|what|how|show how)\b/iu',$sentence)) return true;
    }
    return false;
}

// "2 and 5" names two items, not a continuous run.
function stemStudioReadingIncludes(array $h,string $label): bool {
    if (!preg_match('/^(?:\(([1-9]\d{0,2})\)|([1-9]\d{0,2})[.):]?)$/D',trim($label),$own)) return false;
    $number=(int)($own[1]!==''?$own[1]:$own[2]);
    return $h['first']>0 && $h['first']<$h['last'] && $number>=$h['first'] && $number<=$h['last'] &&
        (!$h['listed'] || $number===$h['first'] || $number===$h['last']);
}

function stemStudioReadingIssue(array $item): ?string {
    if (empty($item['worksheetImport']) || !is_string($item['prompt']??null) ||
        !($h=stemStudioSharedReadingHeading($item['prompt']))) return null;
    if ($h['passage'] && !stemStudioHasReading($item['prompt'],$h,
        ($item['type']??null)==='multipart' && !empty($item['parts']))) return 'passage';
    $label=explode(' · ',(string)($item['title']??''))[1]??'';
    return $h['first'] && !stemStudioReadingIncludes($h,$label)?'range':null;
}

function stemStudioReadingNotices(): array {
    return ['passage'=>_('Include the passage in the question prompt so students can read it here.'),
        'range'=>_('Check which questions use this material and include the correct directions here.')];
}

// Tables and models can also be supplied as text. Only insist on their
// picture when the draft records that a source picture was detached.
function stemStudioMissingReadingFigure(array $item,bool $detached=false): bool {
    if (empty($item['worksheetImport']) || !empty($item['diagram']['id']) || !empty($item['figure']) ||
        in_array($item['type']??null,['plantcell','flower3d','figureviews','figuretarget','figuregrid','figurepoints','figuretriangle','figureangle','figuremolecule'],true) ||
        !is_string($item['prompt']??null)) return false;
    $h=stemStudioSharedReadingHeading($item['prompt']);
    return $h && ($h['graphic'] || ($detached && $h['picture']));
}

// Use only a printed label and the material on this card. Never pull a
// passage, key or picture from a neighbour, or infer a label from its order.
function stemStudioLocalReading(string $text,string $label,bool $hasFigure,bool $taskInParts=false): string {
    if (!($h=stemStudioSharedReadingHeading($text)) || !stemStudioReadingIncludes($h,$label)) return $text;
    // A direct instruction to use a picture already works with the
    // printed range. Keep that wording for the page and answer readers.
    if (!$h['passage'] && $h['picture'] &&
        preg_match('/^(?:use|study|refer to)\b.+\bto answer\b/iu',$h['heading'])) return $text;
    if (($h['picture'] && !$hasFigure) || (($h['passage'] || !$hasFigure) && !stemStudioHasReading($text,$h,$taskInParts)) ||
        preg_match('/\b(?:answers?|results?|solutions?|responses?|work|calculations?|previous|preceding|prior|earlier|overleaf)\b/iu',$h['subject'])) return $text;
    $local=substr_replace($text,$h['singular'],$h['start'],strlen($h['heading']));
    // A separate direction to show a calculation in this multipart task
    // is not a reference to someone else's result. Keep that direction
    // verbatim. Leave "use the answer you found" and cross-references alone.
    $check=$taskInParts?preg_replace('/(?:^|(?<=[.!?]\s)|(?<=\n))Show how you (?:found|calculated|obtained) '.
        'the (?:mean|median|range|variance|standard (?:error|deviation)|probability)\.(?=\s|$)/iu','',$local):$local;
    if (preg_match('/\b(?:questions?|problems?|exercises?|pages?|q\.?)\s*#?\s*\d|'.
        '\b(?:previous|preceding|prior|earlier)\b[^.?!\r\n]{0,40}\b(?:answers?|results?|solutions?|work|calculations?)\b|'.
        '\byou (?:found|got|calculated|obtained|wrote|drew|made)\b/iu',$check)) return $text;
    return $local;
}

// A question mark before a shared range can look like an extra exercise.
// Show the page reader the exact printed label and heading in addition to
// the student wording. This context never supplies an answer or approval.
function stemStudioReadingAuditRange(array $row,string $prompt): ?array {
    $directions=$row['directions']??null;
    if (!is_string($directions) || !str_contains($directions,'?') || !is_string($row['label']??null) ||
        !is_string($row['prompt']??null)) return null;
    $printed=trim($directions."\n".$row['prompt']);
    $h=stemStudioSharedReadingHeading($printed);
    if (!$h || !str_contains(substr($printed,0,$h['start']),'?') || !stemStudioReadingIncludes($h,$row['label']) ||
        substr_replace($printed,$h['singular'],$h['start'],strlen($h['heading']))!==$prompt) return null;
    return ['label'=>$row['label'],'heading'=>$h['heading']];
}

// The page reader saw these same opening lines on every card. A fallback
// may retain only some of them. Rebuild the prefix only when retained lines
// match exactly, in order, before the task. Leave other wording untouched.
function stemStudioRestoreReadingPrefix(array $item,array $lines,string $label,callable $normal): ?string {
    $printed=implode("\n",$lines);
    $h=stemStudioSharedReadingHeading($printed);
    if (!$h || !stemStudioReadingIncludes($h,$label)) return null;
    $local=explode("\n",substr_replace($printed,$h['singular'],$h['start'],strlen($h['heading'])));
    if (count($local)!==count($lines)) return null;
    $prompt=(string)$item['prompt'];
    $have=$normal($prompt);
    $tail=ltrim($prompt);
    $missing=false;
    foreach (array_values($lines) as $i=>$line) {
        foreach ([$line,$local[$i]] as $version) {
            if (!str_starts_with($tail,$version)) continue;
            $after=substr($tail,strlen($version));
            if ($after!=='' && !preg_match('/^\s/u',$after)) continue;
            $tail=ltrim($after);
            continue 2;
        }
        // A loose match elsewhere could be a reformatted line or part
        // of the question. Never remove or repeat it to force a match.
        if (str_contains($have,$normal($line)) || str_contains($have,$normal($local[$i]))) return null;
        $missing=true;
    }
    if ($missing) {
        if (stemStudioSharedReadingHeading($tail)) return null;
        $prompt=rtrim($printed."\n\n".$tail);
    }
    return stemStudioLocalReading($prompt,$label,!empty($item['diagram']['id']),!empty($item['parts']));
}
