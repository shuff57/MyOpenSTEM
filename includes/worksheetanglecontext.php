<?php

const STEM_STUDIO_ANGLE_HEADING='/^(?:in this (?:diagram|figure), )?the (?:outer angle is a right angle|(?:(two|three|four|[234]) )?angles (?:form a right angle|(?:lie on|form) a straight line|meet around a point))\. /i';

// Classify an entire preceding instruction, independently of any proposed
// answer, drawing or review status. "mixed" and "unclear" are review signals,
// never authority to remove the prefix. It can contain other printed givens.
function stemStudioAnglePrefix(string $prefix): ?array {
    if (!preg_match('/^.{1,2000}$/suD',$prefix)) return null;
    $line=trim(preg_replace('/\s+/u',' ',$prefix),' ');
    if ($line==='') return null;

    // Reuse the angle editor's complete statements and counts. Its pattern
    // normally consumes a single space before the task. Require a full match
    // here so an extra heading, exception, example or question cannot hide.
    $statement=$line.' ';
    if (preg_match(STEM_STUDIO_ANGLE_HEADING,$statement,$m) && $m[0]===$statement) {
        $kind=stripos($statement,'right angle')!==false?'right':
            (stripos($statement,'straight line')!==false?'straight':'point');
        $n=strtolower($m[1]??'');
        $count=$n===''?null:(['two'=>2,'three'=>3,'four'=>4][$n]??(int)$n);
        return compact('kind','count');
    }

    // Topic vocabulary can withhold a decision, never select a relationship.
    // In particular, a typed assertion followed by a mixed page heading is
    // indistinguishable from two source instructions of conflicting scope.
    if (!preg_match('/\b(?:angles?|complementary|supplementary)\b/i',$line)) return null;
    $right=preg_match('/\b(?:right[ -]angles?|complementary|perpendicular)\b/i',$line);
    $straight=preg_match('/\b(?:straight[ -](?:lines?|angles?)|supplementary)\b/i',$line);
    $point=preg_match('/\b(?:(?:around|about|at) (?:(?:a|the|one) point|points)|full (?:turns?|circles?))\b/i',$line);
    $families=$right+$straight+$point;
    if (!$families && !preg_match('/^(?:(?:missing|unknown|adjacent|mixed) )?angles?[.:]?$/iD',$line)) return null;
    return ['kind'=>$families>1?'mixed':'unclear','count'=>null];
}

// Find the last standalone request, even when a topic, question number,
// blank or response format would mask it. Finding a task can only withhold
// approval. A relationship still needs a separate full statement.
function stemStudioAngleTail(string $text,?string &$letter=null): ?array {
    $letter=null;
    if (!preg_match('/^.{1,3200}$/suD',$text)) return null;
    $text=preg_replace('/^\s+|\s+$/uD','',$text);
    $mark='(?:angle\s+|(?:m\s*)?(?:∠|\\\\(?:measured)?angle)\s*)';
    $label='(?:[a-z0-9]{1,3}|\\\\\([a-z0-9]{1,3}\\\\\))';
    $marked='(?:'.$mark.$label.'|\\\\\('.$mark.'[a-z0-9]{1,3}\\\\\))';
    $slot='(?:_{2,}|\[blank\])(?:\s*(?:°|degrees?))?\.?';
    $question='(?:calculate|find|determine|work\s+out|what\s+is|give)\s+'.
        '(?:the\s+)?(?:(?:size|measure|value)\s+of\s+(?:the\s+)?)?(?:(?:missing|unknown)\s+)?'.
        '([a-z]|\\\\\([a-z]\\\\\)|'.$marked.'|angle(?:\s+measure)?)'.
        '(?:\s+in\s+degrees)?[.?:]?(?:\s*(?:=\s*)?'.$slot.')?';
    // A label beside a printed answer line is also a request. Do not
    // reinterpret an equality containing a given measurement as a blank.
    $direct='('.$marked.'|angle)\s*[:=]\s*'.$slot;
    $request='(?:exam\s+question:\s+)?(?:'.$question.'|'.$direct.')'.
        '(?:\s+give\s+the\s+angle\s+in\s+degrees\s+as\s+a\s+number\s+without\s+the\s+degree\s+sign\.)?';
    if (!preg_match('~(?<![\pL\pN_])'.$request.'$~iuD',$text,$m,PREG_OFFSET_CAPTURE)) return null;
    [$target,$offset]=$m[0];
    $prefix=preg_replace('/\s+$/uD','',substr($text,0,$offset));
    // Only a single literal letter identifies the editor's unknown ray.
    // An unnamed angle, numbered sector or vertex triple can still require
    // a drawing and must still respect a stated total.
    $operand=str_replace(['\\(','\\)'],'',$m[2][0]??$m[1][0]);
    if (preg_match('~^'.$mark.'?([a-z])$~iuD',$operand,$name)) $letter=$name[1];
    return compact('target','prefix');
}

function stemStudioAngleContext(string $text): ?array {
    if (mb_strlen($text)>2000 || !($task=stemStudioAngleTail($text))) return null;
    $context=stemStudioAnglePrefix($task['prefix']);
    return $context===null?null:$task+$context;
}

// Do not use the key, title or appearance of a crop to select a total.
// A degree suffix can signal the need for review, including for "Find x".
function stemStudioAngleNeedsContext(string $text,string $key=''): bool {
    $task=stemStudioAngleTail($text);
    if (!$task) return false;
    $context=stemStudioAnglePrefix($task['prefix']);
    if ($context) return in_array($context['kind'],['mixed','unclear'],true);
    return preg_match('/\bangles?\b|∠|\\\\measuredangle\b|\bdegrees?\b|°/iu',$text) ||
        preg_match('/\d\h*(?:°|degrees?)\.?$/iuD',trim($key));
}

// Both givens must appear in the student text and describe angles in the
// same triangle. A reference to an exercise number or side length cannot
// be silently read as an angle.
function stemStudioTextTriangleAngle(string $text): ?float {
    $task=stemStudioAngleTail($text);
    if (!$task || !preg_match('/\bmissing angle\b/iu',$task['target'])) return null;
    $prefix=trim(preg_replace('/\s+/u',' ',$task['prefix']));
    if (!preg_match('/^In (?:a |the )?triangle(?: [a-z]{3})?,? two (?:interior )?angles (?:are|measure) '.
        '(\d{1,3}(?:\.\d{1,3})?)(?:°| degrees?)? and (\d{1,3}(?:\.\d{1,3})?)(?:°| degrees?)[.;,]?$/iuD',$prefix,$m))
        return null;
    $missing=round(180-(float)$m[1]-(float)$m[2],3);
    return $m[1]>0 && $m[2]>0 && $missing>0?$missing:null;
}

// A question with no givens, referring only to a single angle, cannot
// become a stand-alone assignment by checking an approval box. A written
// exercise containing its own data stays outside this narrow requirement.
function stemStudioNakedAngle(array $item): bool {
    if (!empty($item['variants']) || !in_array($item['type']??null,['essay','number'],true) ||
        !is_string($item['prompt']??null)) return false;
    $task=stemStudioAngleTail($item['prompt']);
    if (!$task) return false;
    $prefix=$task['prefix'];
    $given=stemStudioAnglePrefix($prefix);
    if (in_array($given['kind']??'',['straight','point','right'],true)) return true;
    if (!preg_match('/^(?:\(?[a-z0-9]{1,3}[.)]|(?:(?:missing|unknown|adjacent|mixed) )?angles?(?: practice)?[.:]?)?$/iuD',$prefix)) return false;
    return stemStudioAngleNeedsContext($item['prompt'],is_string($item['referenceKey']??null)?$item['referenceKey']:'');
}
