<?php
require_once __DIR__.'/worksheetcredit.php';
require_once __DIR__.'/worksheettable.php';

// Discard only ordinary page furniture. An operation, restriction or
// precision in a heading can change every answer on the page.
function stemStudioGridPageTitle(string $heading,string $task): bool {
    // A subject prefix is disposable only if the remaining title is
    // independently redundant with the directions or the headings.
    $heading=preg_replace('~^(?:geometry|algebra(?: I{1,3})?|physics|chemistry|biology) / ~iu','',$heading);
    if (!preg_match('/^[\p{L}][\p{L} -]{1,70}$/uD',$heading) ||
        preg_match('/\b(?:answers?|keys?|solutions?|odd|even|rows?|columns?|only|every|each|all|except|first|last|'.
            'digits?|decimals?|places?|nearest|round|units?|points?|marks?|required|optional|teacher|precision|'.
            'positive|negative|without|choose|skip|leave|ignore|not)\b/iu',$heading)) return false;
    $subject='(?:math(?:ematic)?s?|algebra|geometry|statistics|science|physics|chemistry|biology|measurement)';
    $document='(?:practice|review|exercises?|worksheet|activity|quiz|homework|notebook)';
    if (preg_match('/^(?:(?:'.$subject.' )?'.$document.'|'.$subject.')$/iuD',$heading)) return true;
    if (preg_match('/^atomic structure$/iuD',$heading) &&
        preg_match('/\batoms?\b/iu',$task) && preg_match('/\bprotons?\b/iu',$task)) return true;
    if (preg_match('/^motion lab$/iuD',$heading) && preg_match('/\bconstant speed\b/iu',$task)) return true;
    if (preg_match('/^linear rules?$/iuD',$heading) &&
        preg_match('/\b[a-z] *= *[+-]?\d* *[a-z] *[+-] *\d+\b/iu',$task)) return true;
    // A topic title can supply the missing operation ("Density" over
    // Mass, Volume, Result). Require the topic in the retained text.
    $topic=preg_replace('/^(?:reading|measuring|exploring|investigating|packing) (?:a |an |the )?|'.
        ' (?:plan|study|structure|'.$document.')$/iu','',mb_strtolower($heading));
    if (!preg_match('/^\p{L}{3,}(?: \p{L}{3,})?$/uD',$topic)) return false;
    $stem=static fn($word)=>preg_replace('/(?<=\p{L}{4})(?:ing|s)$/u','',$word);
    $tokens=array_map($stem,preg_split('/[^\p{L}]+/u',mb_strtolower($task)));
    return !array_diff(array_map($stem,explode(' ',$topic)),$tokens);
}

// A space for the teacher's initials, a row labelled "Skip", or a second
// header is not a student response. Require plain column names, unambiguous
// row data and consistent number/label roles even in fully printed rows.
function stemStudioGridData(array $rows): bool {
    $roles=$headers=$seen=[];
    foreach ($rows as $r=>$row) {
        $numeric=false;
        $identity=[];
        foreach ($row as $c=>$value) {
            if ($value==='___' && $r) {
                $identity[]=$value;
                continue;
            }
            if (!preg_match('/[\p{L}\p{N}]/u',$value) || preg_match('/[?:!;|\[\]{}]|\d\s*(?:pts?|points?|marks?|credits?)\b|'.
                '\b(?:skip|ignore|optional|omit|leave|not|except|bonus|extra|credits?|marks?|points?|pts?|'.
                'ungraded|unscored|required|excluded|unused|unavailable|missing|unknown|unanswered|'.
                'staff|teachers?|graders?|instructors?|classmates?|initials?|signatures?|date|notes?|comments?|feedback|scores?|'.
                'reserved|peer|reviewers?|review|grades?|grading|markers?|rubrics?|office|admin|sign here|ta use|n\s*\/\s*a|'.
                'scratch|space|work|workspace|working|check|keys?|answers?|solutions?|explain|why|how|'.
                'draw|sketch|plot|graph|write|show|rank|circle|underline|select|pick|cross|shade|highlight|'.
                'compare|justify|describe|label the|calculate|list|choose|mark|and|or|plus|versus|if|unless|'.
                'directions?|instructions?|questions?|blank|empty|examples?|demo|worked|part|section|'.
                'either|only|shaded|unshaded|each|all|permitted|none|no response)\b/iu',$value)) return false;
            $id=mb_strtolower(preg_replace('/\s+/u','',$value));
            $identity[]=$id;
            if (!$r) {
                if (isset($headers[$id]) || stemStudioHeaderChoices($value) || stemStudioListedChoices($value) ||
                    !preg_match('/^[\p{L}\p{N} .,+%°µ²³()\/×÷−*^=-]+$/uD',$value)) return false;
                $headers[$id]=true;
                continue;
            }
            $number=(bool)preg_match('/^[+\-−]?(?:\d+(?:\.\d+)?|\.\d+)(?:[eE][+-]?\d+)?'.
                '(?: ?(?:%|[°\p{L}][\p{L}\d²³\/°-]{0,9}))?$/uD',$value);
            if (!$number && preg_match('~^[+\-−]?\d+/[1-9]\d*$~uD',$value)) $number=true;
            if (!$number && (!preg_match('/^\p{L}[\p{L}\p{N}\'’.-]*(?: [\p{L}\p{N}][\p{L}\p{N}\'’.-]*){0,2}$/uD',$value) ||
                preg_match('/\b(?:subtotal|total|mean|median|sum|difference|product|calculate|find|state|show|'.
                    'list|complete|fill|write|give|record|enter|rule|using|subtract|add|multiply|divide)\b/iu',$value))) return false;
            if (isset($roles[$c]) && $roles[$c]!==$number) return false;
            $roles[$c]=$number;
            $numeric=$numeric || $number;
        }
        if ($r && !in_array('___',$row,true) && !$numeric) return false;
        if (in_array($identity,$seen,true)) return false;
        $seen[]=$identity;
    }
    return !stemStudioWorkGrid($rows[0],$rows[1]);
}

// Qualifiers use the worksheet's quantities. A command containing a
// familiar word such as "table" is insufficient: consume the entire
// sentence so that a second task or a per-row condition cannot disappear.
function stemStudioGridQuantity(array $headers): string {
    $names=['value','answer','number','result','sum','difference','product','quotient','total','expression',
        'time','distance','length','mass','speed','volume','area','rate','temperature'];
    foreach ($headers as $title) {
        $name=mb_strtolower(trim(preg_replace('/\s*\([^()]*\)$/u','',$title)));
        if (preg_match('/^[\p{L} ]{1,42}$/uD',$name)) $names[]=$name;
    }
    return '(?:'.implode('|',array_unique($names)).')';
}

function stemStudioGridFormula(string $clause): bool {
    // A relation between quantities, never a proposed answer or list.
    $name='(?:[a-z](?:\d{1,2})?|[a-z]{2,18}(?: [a-z]{2,18})?)';
    $term='(?:[+\-−]?(?:\d+(?:\.\d+)? *)?'.$name.'|[+\-−]?\d+(?:\.\d+)?)';
    return !preg_match('/\b(?:results?|answers?|keys?|solutions?|first|last|rows?|cells?|columns?)\b/iu',$clause) &&
        preg_match('~^(?:(?:use|using) (?:the (?:rule|formula|equation):? )?)?'.$name.
            ' *= *(?=.*[a-z])'.$term.'(?: *[+*/×÷−^-] *'.$term.'){1,4}$~iuD',$clause);
}

function stemStudioGridFill(string $text,string $quantity,string $style): bool {
    $place='(?:blank|empty|missing)';
    $slot='(?:cells?|spaces?|boxes|box|blanks?|entries|entry|values?|numbers?)';
    $where='(?: in (?:the |this )?(?:following )?(?:table|chart|grid))?';
    $target='(?:(?:(?:all(?: of)? )?(?:the )?|each |every )'.$place.' '.$slot.
        '|(?:(?:all(?: of)? )?(?:the )?|each |every )blanks?)';
    if (preg_match('~^(?:fill(?: in| out)?|complete|enter|record|write) '.$target.$where.
        '(?: with (?:a |an |the )?(?:integer|'.$quantity.'))?$~iuD',$text) ||
        preg_match('~^(?:write|enter|record|put) (?:a|an|one|the) '.$quantity.' in (?:each|every) '.
            '(?:'.$place.' (?:cell|box|space)|blank)'.$where.'$~iuD',$text)) return true;
    $destination=match ($style) {
        'line'=>'(?:the |its |each )(?:short )?lines?',
        'underscore'=>'(?:the |its |each )underscores?',
        default=>null
    };
    return $destination && preg_match('~^(?:write|enter|record) (?:your answers|(?:each|every|the) missing '.
        $quantity.'s?) on '.$destination.'$~iuD',$text);
}

// One full-table command, optionally followed by explicit instructions
// about representation, units or the calculation. Do not interpret a
// column-specific request as permission to grade adjacent white space.
function stemStudioGridCompletion(string $line,string $quantity): bool {
    $topic='(?:(?:addition|subtraction|division|multiplication|motion|function|slope|ratio|proportion|'.
        'conversion|measurement|data|frequency|input[- ]output|value|place value|atomic mass|neutral atom|isotope|'.
        'speed|distance|time|area|volume|density|mass|force|energy|periodic|sequence|linear|quadratic) )?';
    if (!preg_match('~^(?:complete|fill(?: in| out)?) (?:the |this |the following )?'.$topic.
        '(?:table|grid|chart)(?: (.+))?$~iuD',$line,$match)) return false;
    if (!isset($match[1])) return true;
    $how=$match[1];
    if (stemStudioGridFormula(preg_replace('/^for /iu','',$how))) return true;
    return (bool)preg_match('~^(?:below|of (?:measurements|values|data|results|conversions)|'.
        'with equivalent fractions, decimals?,? and percents?|'.
        'by converting each (?:length|mass|volume|distance) to (?:kilo|centi|milli)?(?:metres?|meters?|litres?|liters?|grams?)|'.
        'by finding the change in '.$quantity.' from '.$quantity.' to '.$quantity.'|'.
        'of (?:perimeter and area|area and perimeter) for each (?:rectangle|triangle|square)|'.
        'by (?:adding|subtracting|multiplying|dividing) the (?:numbers|values|quantities) in each row|'.
        'for (?:these |the )?(?:(?:neutral|charged) )?(?:atoms|ions|elements|isotopes|objects|samples|'.
        'rectangles|triangles|vehicles|waves|measurements|experiments|trials|plants|'.
        '(?:(?:class|school|community) )?(?:garden|project|survey|trip|experiment))'.
        '(?: travell?ing at (?:a )?constant speed)?|'.
        'using (?:the )?'.$quantity.'(?:, '.$quantity.')?(?:,? and '.$quantity.')?)$~iuD',$how);
}

function stemStudioGridQualifier(string $line,string $quantity,array $headers): bool {
    $unit='(?:kilo|centi|milli|micro)?(?:met(?:er|re)s?|grams?|lit(?:er|re)s?|seconds?)|minutes?|hours?|days?|'.
        'miles?|feet|inches|joules?|newtons?|watts?|hertz|moles?|[a-z]{1,3}';
    $units='(?:'.$unit.')(?: per (?:'.$unit.'))?';
    $amount='(?:one|two|three|four|five|six|[0-6])';
    $measure='(?:the |each |every )?'.$quantity.'s?';
    if (stemStudioGridFormula($line)) return true;
    // A packing relation must tie two printed quantities together.
    // A response count or a marking instruction can change the task.
    if (preg_match('/^each (\p{L}+) (?:holds|has|contains) [1-9]\d* (\p{L}+)$/iuD',$line,$packing)) {
        $names=implode(' ',$headers);
        foreach ([$packing[1],$packing[2]] as $noun) {
            if (preg_match('/^(?:rows?|columns?|cells?|box(?:es)?|tasks?|questions?|answers?|responses?|'.
                'blanks?|spaces?|lines?|entries|entry|fields?|items?|options?|parts?|values?)$/iuD',$noun) ||
                !preg_match('/\b'.preg_quote($noun,'/').'s?\b/iu',$names)) return false;
        }
        return true;
    }
    $rules=[
        'round(?: '.$measure.')? to (?:the nearest (?:integer|whole number|tenth|hundredth|thousandth)|'.
            $amount.' (?:decimal places?|significant figures?))(?: to estimate the '.$quantity.')?',
        '(?:express|write|give|record) '.$measure.' (?:in '.$units.'|as (?:a )?(?:total )?number of '.$units.')',
        'use (?:a|the) periodic table',
        'use the given '.$quantity.'s?',
        'find each missing value for constant speed',
        'all (?:atoms|elements) are neutral',
        'use '.$measure.'(?: and '.$measure.')? (?:printed in each row|shown|given)',
        'substitute (?:the )?(?:given )?[a-z] into each (?:expression|equation|formula)',
        'use (?:the )?(?:distance )?scale of [1-9]\d*(?:\.\d+)? '.$units.'(?: on the map)?',
        '(?:find|calculate) '.$measure.' by (?:subtracting|adding|multiplying|dividing) '.$measure.
            ' (?:from|to|by|and) '.$measure,
        '(?:add|subtract|multiply|divide) '.$measure.' (?:by|and|from|to) '.$measure.' to (?:find|calculate) '.$measure,
        'each '.$quantity.' has the same number of \p{L}+ in (?:each|every) row',
        'record the number of '.$quantity.' and the '.$quantity
    ];
    foreach ($rules as $rule) if (preg_match('~^'.$rule.'$~iuD',$line)) return true;
    return false;
}

const STEM_STUDIO_GRID_TOTAL='/ +([(\[]) *([0-9.]+) *(?:pts?|points?|marks?)\.? *([])])(?: total)?\.?$/iuD';

function stemStudioGridTask(array $grid): ?array {
    $text=trim(preg_replace('/\s+/u',' ',$grid['directions']));
    $label=_('Table');
    if (preg_match('/^((?:Question )?\d{1,4}[.):]) +/iu',$text,$m)) {
        $label=$m[1];
        $text=substr($text,strlen($m[0]));
    }
    // Only a standalone final total belongs to this task. Do not strip
    // the amount out of a sentence like "(2 points) per cell".
    $total=null;
    if (preg_match(STEM_STUDIO_GRID_TOTAL,$text,$mark)) {
        $total=stemStudioPrintedTotal($mark[2]);
        if ($total===null || !in_array($mark[1].$mark[3],['()','[]'],true)) return null;
        $text=rtrim(substr($text,0,-strlen($mark[0])));
    }
    $rows=$grid['rows'];
    if (!stemStudioGridData($rows) || stemStudioRequestsWork($text) ||
        preg_match('/[?|_]|[.!:] *[.!:]|\b(?:except|excluding|omit|skip|optional|only|leave|unless|ignore|not|'.
            'never|choose|either|instead|bonus|pts?|points?|marks?|credits?|worth|teacher|solution|key|shaded|unshaded|'.
            'alternate|odd|even|some|remaining|certain|conditional|if)\b/iu',$text)) return null;
    $quantity=stemStudioGridQuantity($rows[0]);
    $worked=false;
    $fill=false;
    $clauses=preg_split('/[.!] +/u',preg_replace('/[.!:]$/uD','',$text));
    if (count($clauses)>8) return null;
    foreach ($clauses as $i=>$clause) {
        $line=preg_replace('/^please /iu','',$clause);
        if (!$i && stemStudioGridCompletion($line,$quantity)) continue;
        if (!$fill && stemStudioGridFill($line,$quantity,$grid['style'])) {
            $fill=true;
            continue;
        }
        if (!$i) return null;
        if (!$worked && preg_match('/^(?:the )?first row is (?:an? )?(?:worked )?example$/iuD',$line)) {
            if ($grid['blanks'][0][0]!==2) return null;
            $worked=true;
            continue;
        }
        if (!stemStudioGridQualifier($line,$quantity,$rows[0])) return null;
    }
    return compact('label','total');
}
