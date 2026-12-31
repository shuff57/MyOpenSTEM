<?php
require_once __DIR__.'/worksheetnumericproof.php';
require_once __DIR__.'/worksheetlinear.php';
require_once __DIR__.'/worksheetpracticegrid.php';

// Keep the source exercise intact in the draft. Generate only from the
// current prompt, never from a preview or a submitted list of answers.
// A sheet identifier can contain digits. Preserve it in the question,
// but never use those digits as operands or randomization targets.
function stemStudioPracticeHeading(string $prompt): string {
    $operation='(?:adding|addition|subtracting|subtraction)';
    $topic='(?:'.$operation.'(?:\h+(?:and|or)\h+'.$operation.'|\h*[&/]\h*'.$operation.')?|add\h*/\h*subtract)';
    $step='(?:solving\h+)?(?:one|1)[-‐‑– ]step\h+';
    $separator='\h*[:|–—-]\h*';
    $equations=$step.'(?:integer\h+)?equations';
    $title='(?:integers(?:'.$separator.$topic.')?|(?:integer\h+)?'.$topic.'(?:\h+(?:of\h+)?integers)?|'.
        $step.$topic.'\h+equations|'.$equations.'(?:(?:\h+with\h+|'.$separator.')(?:integers|'.$topic.')|'.
        '\h+\('.$topic.'\))?)';
    $code='(?:'.$separator.'|\h+)[A-Z]{1,3}[0-9]{1,4}';
    $headingLine=static fn(string $name,string $suffix): string =>
        '(?:'.$name.$suffix.'|\*\*'.$name.'(?:\*\*'.$suffix.'|'.$suffix.'\*\*))\h*(?:\R\h*)+';
    $titleLine=$headingLine($title,'(?:'.$code.')?');
    $sheetLine=$headingLine('integers',$code);
    // A sheet code can be on its own line, before or after the title.
    // The rest of the prompt must still pass the full-task proof.
    preg_match('~\A\h*(?:'.$sheetLine.$titleLine.'|'.$titleLine.'(?:'.$sheetLine.')?)~iu',$prompt,$match);
    return $match[0]??'';
}

function stemStudioPracticeAnswerLine(string $prompt): string {
    // Move the marker just outside a complete answer span so the native
    // input can replace it. Keep the math label and its place in the prompt.
    return preg_replace('~((?:\R|[,;])\h*\\\\\(\h*[a-z]\h*=)(\h*)(_{2,}|\[blank\])(\h*\\\\\))(\s*)$~uD',
        '$1$4$2$3$5',$prompt);
}

function stemStudioPracticeInteger(string $prompt): ?int {
    if (strlen($prompt)>500 || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/',$prompt)) return null;
    $prompt=stemStudioPracticeAnswerLine(substr($prompt,strlen(stemStudioPracticeHeading($prompt))));
    $text=preg_replace('/\h+/u',' ',$prompt);
    if ($text===null) return null;
    $text=preg_replace('/^((?:(?:directions:|\*\*directions:\*\*) )?(?:\*\*)?solve) the given equations(?=[.:\s]|\*\*)/i',
        '$1 each equation',$text);
    $proof=stemStudioIntegerBlankProof($text,true)??stemStudioOneStepProof($text);
    if (!$proof) {
        $linear=stemStudioSolveNumericPrompt($text);
        if (($linear['kind']??null)==='Linear equation' && empty($linear['allowFraction']) &&
            !str_contains($text,'/') && !str_contains($text,'frac')) $proof=$linear;
    }
    return $proof && $proof['denominator']===1 && abs($proof['numerator'])<=999999 ? $proof['numerator'] : null;
}

function stemStudioNumericFamily(array $q): ?array {
    if (($q['worksheetImport']??null)!==true || ($q['type']??null)!=='number' ||
        !is_string($q['prompt']??null) || strlen($q['prompt'])>500 ||
        !is_string($q['number']??null) || ($q['tolerance']??'0')!=='0' ||
        !stemStudioPlainValueSlot($q) || str_contains($q['prompt'],'{{') ||
        array_intersect(array_keys($q),['qid','parts','diagram','figure','pin','units','exactUnit','bestOf',
            'sourceRoundPlaces','domainmin','domainmax','sigfigs','answerformat','worksheetTable','referenceKey']) ||
        !empty($q['variants'])) return null;
    $prompt=$q['prompt'];
    $answer=stemStudioPracticeInteger($prompt);
    if ($answer===null || (string)$answer!==str_replace('−','-',$q['number'])) return null;
    // Replace just one magnitude. Retain signs, grouping, operator, digit
    // count and answer form. Re-solving also rejects non-integral divisions.
    $heading=stemStudioPracticeHeading($prompt);
    $body=substr($prompt,strlen($heading));
    preg_match_all('/[0-9]+/',$body,$tokens,PREG_OFFSET_CAPTURE);
    if (count($tokens[0])>6) return null;
    $best=null;
    foreach ($tokens[0] as [$digits,$pos]) {
        if ($digits[0]==='0' || strlen($digits)>4 || $digits==='1') continue;
        $template=$heading.substr_replace($body,'{{value}}',$pos,strlen($digits));
        // Equal operands giving zero are a distinct exercise. Vary them
        // together so the cancellation is still visible.
        $paired=$answer===0 && count($tokens[0])===2 && $tokens[0][0][0]===$tokens[0][1][0];
        if ($paired) $template=$heading.preg_replace('/[0-9]+/','{{value}}',$body);
        $rows=[$digits.','.$answer];
        $examples=[$prompt];
        for ($i=1;$i<=64 && count($rows)<6;$i++) {
            $n=(int)$digits+($i%2 ? 1 : -1)*intdiv($i+1,2);
            if ($n<2 || strlen((string)$n)!==strlen($digits)) continue;
            $other=str_replace('{{value}}',(string)$n,$template);
            $key=stemStudioPracticeInteger($other);
            if ($key===null || ($answer!==0 && $key===$answer) || ($key<=>0)!==($answer<=>0) ||
                strlen((string)$key)!==strlen((string)$answer)) continue;
            $rows[]=$n.','.$key;
            if (count($examples)<2) $examples[]=$other;
        }
        if (count($rows)>max(1,$best['count']??0))
            $best=['count'=>count($rows),'examples'=>$examples,'prompt'=>$template,'variants'=>implode("\n",$rows)];
        if (count($rows)===6) break;
    }
    return $best;
}

function stemStudioPracticeOptions(array &$item,bool $fresh=false): void {
    foreach (['numeric','line'] as $kind) {
        $flag=$kind.'Practice';
        $info=$kind.'Versions';
        if (!$fresh && !array_key_exists($flag,$item) && !isset($item[$info])) continue;
        $family=$kind==='numeric'?stemStudioNumericFamily($item):stemStudioLinearFamily($item);
        if (!$family) {
            unset($item[$info]);
            if (!empty($item[$flag])) $item['approved']=false;
            continue;
        }
        $item[$info]=$kind==='numeric'?array_intersect_key($family,['count'=>1,'examples'=>1]):
            ['count'=>count($family['rows']),'requireIntercept'=>$family['requireIntercept'],
             'examples'=>array_column(array_slice($family['rows'],0,2),'equation')];
        if ($kind==='line' && $family['subdivisions']===2) $item[$info]['subdivisions']=2;
        if (!empty($family['openFrame'])) $item[$info]['openFrame']=true;
        if ($fresh) $item[$flag]=true;
    }
}

function stemStudioOfferPractice(array &$item): void {
    if (empty($item['worksheetImport']) || !empty($item['approved']) || isset($item['qid']) ||
        array_key_exists('linePractice',$item) || array_key_exists('numericPractice',$item) ||
        !in_array($item['type']??'',['number','essay'],true)) return;
    // Transfer only a current server receipt when offering versions. A
    // later teacher edit or toggle goes through normal approval again.
    $seal=$item['answerSeal']??null;
    if ($seal!==null && (!is_string($seal) || stemStudioAnswerSeal($item)!==$seal)) return;
    if ($seal!==null && stemStudioOfferGridReview($item)) $seal=$item['answerSeal']??null;
    stemStudioPracticeOptions($item,true);
    if ($seal!==null) $item['answerSeal']=stemStudioAnswerSeal($item);
}

function stemStudioPracticeNumbers(array $item): array {
    $family=stemStudioNumericFamily($item);
    if (!$family || $item['numericPractice']!==true)
        throw new InvalidArgumentException(_('Check the original problem and key or turn off randomized values.'));
    $heading=stemStudioPracticeHeading($item['prompt']);
    $body=substr($item['prompt'],strlen($heading));
    $display=stemStudioPracticeAnswerLine($heading===''?stemStudioProofDisplay($body):$body);
    $prefix=explode('{{value}}',substr($family['prompt'],strlen($heading)),2)[0];
    $index=preg_match_all('/[0-9]+/',$prefix);
    preg_match_all('/[0-9]+/',$body,$before);
    preg_match_all('/[0-9]+/',$display,$after,PREG_OFFSET_CAPTURE);
    if ($before[0]!==array_column($after[0],0))
        throw new InvalidArgumentException(_('Check how the numbers appear in this problem.'));
    [$digits,$position]=$after[0][$index];
    // Encode a literal title separator for the compiler so it still places
    // the native input on the answer line instead of treating it as a table.
    $item['prompt']=str_replace('|','&#124;',$heading).(substr_count($family['prompt'],'{{value}}')===2
        ? preg_replace('/[0-9]+/','{{value}}',$display)
        : substr_replace($display,'{{value}}',$position,strlen($digits)));
    $item['variants']=$family['variants'];
    $item['tolerance']='0';
    return $item;
}

function stemStudioLineExample(array $row,int $ymax): string {
    ['m'=>$m,'d'=>$d,'b'=>$b]=$row;
    $scale=abs($m)>$ymax+abs($b)?2:1;
    $sign=abs($scale*$b+$m)<=$scale*$ymax?1:-1;
    return '0,'.$b.';'.($sign*$d/$scale).','.($b+$sign*$m/$scale);
}

function stemStudioLinePractice(array $item): array {
    $family=stemStudioLinearFamily($item);
    if (!$family || $item['linePractice']!==true)
        throw new InvalidArgumentException(_('Check the linear equation and blank grid or turn off randomized graphing.'));
    $rows=$family['rows'];
    $x=$family['xmax'];
    $y=$family['ymax'];
    $required=(int)$family['requireIntercept'];
    $precision=$family['subdivisions']===2?',2':'';
    $board=empty($family['openFrame'])?$precision:','.$family['subdivisions'].',1';
    // Use the existing point-response scoring contract. The assessment
    // player recognizes it for exact completion and answer visibility.
    $control=['loadlibrary("figurepoints")','loadlibrary("figureline")','$answerformat = "figurepoints"',
        '$pick = rand(0,'.(count($rows)-1).')'];
    foreach (['m','d','b','equation'] as $key) {
        $control[]='$list'.$key.' = '.json_encode(array_column($rows,$key),JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
        $control[]='$'.$key.' = $list'.$key.'[$pick]';
    }
    $keys=array_map(static fn($r)=>'Example points '.str_replace(';',') and (','('.stemStudioLineExample($r,$y).')'),$rows);
    array_push($control,'$examples = '.json_encode($keys),'$showanswer = $examples[$pick]',
        '$sim = figurelinesetup($thisq,'.$x.','.$y.','.$family['labelStride'].$board.')','$response = $stuanswers[$thisq]',
        '$credit = figurelinecredit($response,'.$x.','.$y.',$m,$d,$b,'.$required.$precision.')',
        '$answer = figurepointsscore($response,$credit)');
    $text=str_replace('{{equation}}','{$equation}',encodeQuickQuestionText($family['template']));
    if ($required && preg_match('/\b(?:using|given) (?:the )?slope and (?:the )?y[- ]intercept\b/i',$family['template']))
        $text.="\n".encodeQuickQuestionText(_('Plot the y-intercept and one other point on the line.'));
    return ['type'=>'string','isrand'=>1,'description'=>mb_substr($item['prompt'],0,254),
        'control'=>implode("\n",$control),'text'=>'<p>'.nl2br($text,false).'</p>'."\n".'$sim'."\n".'<p>Point coordinates $answerbox</p>'];
}
