<?php
require_once __DIR__.'/worksheetisotope.php';
require_once __DIR__.'/worksheetdecimal.php';
require_once __DIR__.'/stemstudioformulamass.php';

// The matching teacher controls append this exact sentence to the student
// question. Do not infer a rounding convention from a proposed answer.
const STEM_STUDIO_MASS_RULE='If neither an isotope nor a neutron count is given, round the element’s standard atomic weight to the nearest whole number to estimate its mass number. Subtract the atomic number from that estimate to find the neutron count.';

function stemStudioAtomicColumn(string $heading): ?string {
    $title=mb_strtolower(trim(preg_replace('/\s+/u',' ',preg_replace(
        '/\((?:show|include) (?:all )?(?:your )?(?:work|calculation|subtraction)\)/iu','',$heading))));
    $title=preg_replace('/^(?:number of|no\.? of|#\s*of|#)\s*/u','',$title);
    return match (true) {
        preg_match('/^(?:neutrons?|neutron (?:count|number|#)|n[⁰0°]?)(?: ?\((?:(?:# of )?n[⁰0°]?|neutrons?|#)\))?$/uD',$title)===1=>'n',
        preg_match('/^(?:protons?|proton (?:count|number|#)|p[⁺+])(?: ?\(p[⁺+]?\))?$/uD',$title)===1=>'p',
        preg_match('/^(?:electrons?|electron (?:count|number|#)|e[⁻−-])(?: ?\(e[⁻−-]?\))?$/uD',$title)===1=>'e',
        preg_match('/^(?:(?:net|ionic|ion) )?charge(?: ?\(e\))?$/D',$title)===1=>'charge',
        preg_match('/^(?:atomic ?(?:number|no\.?|#)|z)(?: ?\(z\))?$/D',$title)===1=>'z',
        preg_match('/^(?:(?:(?:atomic )?mass|nucleon) ?(?:number|no\.?|#)|a)(?: ?\(a\))?$/D',$title)===1=>'a',
        preg_match('/^rounded (?:atomic )?(?:mass|weight)$/D',$title)===1=>'rounded',
        in_array($title,['period','period number'],true)=>'period',
        preg_match('/^(?:(?:average|avg\.?|standard|relative) )?atomic (?:mass|weight)(?: ?\((?:amu|u|da)\))?$/D',$title)===1=>'weight',
        preg_match('/^(?:hyphen(?:ated)?|dash) (?:notation|form|format)$/D',$title)===1=>'hyphen',
        preg_match('/^(?:isotop(?:e|ic)|nuclide|nuclear)(?: (?:name|symbol|notation))?$/D',$title)===1=>'isotope',
        in_array($title,['symbol','element symbol','chemical symbol','atomic symbol'],true)=>'symbol',
        in_array($title,['ion','ion symbol','ionic symbol'],true)=>'ion',
        in_array($title,['element name','name of element','name of the element','name'],true)=>'name',
        $title==='element'=>'element',
        default=>null,
    };
}

// Return a set of *visible* row numbers, including any worked examples.
// A request to round the first row or to round to tenths cannot authorize
// whole-number estimates for a different task.
function stemStudioAtomicRounding(string $directions,int $rows,bool $example=false): array {
    $text=trim(preg_replace('/\s+/u',' ',$directions));
    $text=preg_replace('/^(?:\(\d{1,3}\)|\d{1,3}[.)]) +(?=(?:use|complete|round|fill in)\b)/iu','',$text);
    $scope=range(1,$rows);
    if (str_ends_with($text,STEM_STUDIO_MASS_RULE)) {
        $text=rtrim(substr($text,0,-strlen(STEM_STUDIO_MASS_RULE)));
        if (preg_match('/(?:^| )Use this rule only for rows? ([1-9]\d?(?:, [1-9]\d?)*) of this table\. Count from 1 below the column headings\.(?: Include the worked examples?\.)?$/D',$text,$m)) {
            $scope=array_map('intval',explode(', ',$m[1]));
            if (max($scope)>$rows || count($scope)!==count(array_unique($scope))) return [];
            $text=rtrim(substr($text,0,-strlen($m[0])));
        }
    } else {
        $mass='(?:(?:the|each|every|all) )?(?:given |listed |standard |average )?atomic (?:mass(?:es)?|weights?)';
        $whole='(?:the )?nearest (?:whole[ -]number|integer)';
        $rule='(?:if the mass number is missing, )?(?:round '.$mass.' to '.$whole.'|use '.$whole.' for '.$mass.')'.
            '(?: to (?:estimate|find|obtain|calculate) (?:its |the )?mass number)?';
        if (preg_match('/(?:^|[.!] )('.$rule.')(?=[.!](?: |$)|$)/iuD',$text,$m)) {
            $text=str_replace($m[1],'',$text,$count);
            if ($count!==1) return [];
        } elseif (!$example) return [];
    }
    // Leave mixed scope, counterexamples and other precision rules to the teacher.
    $text=preg_replace('/\b(?:(?:complete|fill in) (?:all rows|each row)|(?:find|calculate|determine) (?:the )?mass numbers?(?: and (?:the )?neutron counts?)?|(?:table|chart) \d+)\b/iu','',$text);
    if (preg_match('/\b(?:round\w*|nearest|examples?|except|ignore|only|instead|unless|not|never|without|truncate|rows?|tenths?|hundredths?|decimal\w*|significant|isotopes?|mass(?:es)?|weights?|first|second|last)\b|[⁰¹²³⁴⁵⁶⁷⁸⁹\d]/iu',$text)) return [];
    return array_fill_keys($scope,true);
}

// Chemistry evidence is confined to identity columns. A sample or tray ID
// can look like a nuclide but cannot establish its mass or atomic number.
function stemStudioAtomCharge(string $text): ?int {
    $text=strtr(trim($text),array_flip(STEM_STUDIO_SUPERSCRIPTS)+['⁺'=>'+','⁻'=>'-','−'=>'-','–'=>'-']);
    if (preg_match('/^([1-9]?)([+-])$/D',$text,$m)) $text=$m[2].($m[1]?:'1');
    return preg_match('/^[+-]?\d$/D',$text)?(int)$text:null;
}

function stemStudioAtomicIdentity(string $text): ?array {
    $text=str_ireplace(['Aluminium','Sulphur','Caesium'],['Aluminum','Sulfur','Cesium'],$text);
    if (preg_match('/^([A-Za-z]{3,16})\h*\((I|II|III|IV|V|VI|VII|VIII)\)$/D',$text,$m) &&
        ($element=stemStudioLetteredElement($m[1])))
        return [$element,null,array_search($m[2],['','I','II','III','IV','V','VI','VII','VIII'],true)];
    if ($atom=stemStudioIsotopeKey($text))
        return [$atom['element'],$atom['mass'],$atom['charge']===''?null:stemStudioAtomCharge($atom['charge'])];
    // Linear worksheet notation can wrap a single superscript in braces
    // or parentheses. Require the caret and the matching closing delimiter.
    $text=preg_replace('/^([A-Z][a-z]?)\^(?:\(([+−-][1-9]|[1-9]?[+−-])\)|\{([+−-][1-9]|[1-9]?[+−-])\})$/uD',
        '$1^$2$3',$text);
    // A raised sign can precede the magnitude (Zn⁺²). Keep both raised to
    // distinguish it from a following baseline number or a formula subscript.
    if (preg_match('/^([A-Z][a-z]?)\h*\^?([+−-][1-9]|[1-9]?[+−-]|[¹²³⁴⁵⁶⁷⁸⁹]?[⁺⁻]|[⁺⁻][¹²³⁴⁵⁶⁷⁸⁹])$/uD',$text,$ion) &&
        ($element=stemStudioLetteredElement($ion[1]))) return [$element,null,stemStudioAtomCharge($ion[2])];
    if (preg_match('/^([A-Za-z]{1,16}) +([1-9]\d{0,2})$/D',$text,$m) &&
        ($atom=stemStudioIsotopeKey($m[1].'-'.$m[2]))) return [$atom['element'],$atom['mass']];
    $element=stemStudioLetteredElement($text);
    return $element?[$element,null]:null;
}

function stemStudioPrintedAtom(string $text): ?array {
    // An isolated token might be a sample ID, a temperature or an example.
    if (!preg_match('/^(?:complete|fill in) (?:the|this) (?:table|chart) for (?:the isotope )?([^.!?]+)[.]?$/iuD',
        trim(preg_replace('/\s+/u',' ',$text)),$m)) return null;
    return stemStudioAtomicIdentity($m[1]);
}

// A charge column can corroborate, but never cancel, a printed neutrality
// requirement. Avoid applying a qualification for one row to other atoms.
// Null means that the scope needs a person to interpret it.
function stemStudioAtomicNeutrality(string $directions,bool $example): ?bool {
    $text=trim(preg_replace('/\s+/u',' ',$directions));
    if (str_ends_with($text,STEM_STUDIO_MASS_RULE)) {
        $text=rtrim(substr($text,0,-strlen(STEM_STUDIO_MASS_RULE)));
        $text=preg_replace('/(?:^| )Use this rule only for rows? [\d, ]+ of this table\. Count from 1 below the column headings\.(?: Include the worked examples?\.)?$/D','',$text);
    }
    if (preg_match('/\b(?:los(?:t|e|es|ing)|gain(?:s|ed|ing)?|remov(?:e|es|ed|ing)|add(?:s|ed|ing)?)\b[^.!?]{0,60}\belectrons?\b'.
        '|\b(?:charge(?:s|d)?(?: of| is| =|:)? *[+−\-]?\d|(?:singly|doubly|positively|negatively) charged)\b'.
        '|[+−\-]\d *\bcharge\b|\belectrons?\b[^.!?]{0,40}\b(?:lost|gained|removed|added)\b/iu',$text)) return null;
    if (!preg_match('/\bneutral\b/iu',$text))
        return $example && !preg_match('/\b(?:ions?|charged|except|unless|only)\b/iu',$text);
    if (preg_match('/\b(?:except|unless|only|excluding|other than|not|non|never|instead|but|some|first|second|last|charged|ions?|if|when)\b'.
        '|\brows? [a-z\d]\b/iu',str_ireplace('If the mass number is missing, ','',$text))) return null;
    return preg_match('/\b(?:neutral (?:atoms?|elements?)|(?:atoms?|elements?) (?:is|are) neutral'.
        '|(?:all|each|every)(?: of)?(?: the| these)? (?:atoms?|elements?) (?:have|has) (?:a )?neutral charge)\b/iu',$text)?true:null;
}

// Build a row from printed facts alone. All answer arrays are unknowns,
// including the ones that have already received a writer or a reader key.
// null means that two printed values disagree or a given cannot be read.
function stemStudioAtomicFacts(array $row,array $columns,?array $isotope,bool $round,bool $periodic,bool $neutral,
    bool $roundedColumn): ?array {
    $z=$isotope[0]['number']??null;
    $a=$isotope[1]??null;
    if ($neutral && !empty($isotope[2])) return null;
    $charge=$neutral?0:($isotope[2]??null);
    $electrons=null;
    $n=$weight=$rounded=$period=null;
    $put=static function (&$slot,int $value): bool {
        $slot??=$value;
        return $slot===$value;
    };
    foreach ($columns as $c=>$kind) {
        if ($kind==='name' && is_string($row[$c]['label']??null) &&
            ($prefix=stemStudioIsotopePrefix($row[$c]['label'])) && !$put($z,$prefix['number'])) return null;
        if (!is_string($row[$c]??null)) continue;
        $value=trim($row[$c]);
        if ($kind!=='weight' && $c===0) $value=preg_replace('/^\d{1,2}[.)]\h+/u','',$value);
        if (in_array($kind,['element','name','symbol','isotope','ion','hyphen'],true)) {
            $identity=stemStudioAtomicIdentity($value);
            if ($kind==='hyphen' && !isset($identity[1])) return null;
            // Match the native isotope scorer for a fully written nuclear
            // symbol with no ion suffix. A name, ordinary chemical symbol
            // or shorthand mass alone does not specify the electron count.
            if (($kind==='symbol' || $kind==='isotope') && isset($identity[1]) && !isset($identity[2]) &&
                in_array('charge',$columns,true) && ($key=stemStudioIsotopeKey($value)) &&
                $key['style']==='superscript' && $key['number']!==null) $identity[2]=0;
            if (!$identity || !$put($z,$identity[0]['number']) ||
                (isset($identity[2]) && !$put($charge,$identity[2])) ||
                ($identity[1]!==null && !$put($a,$identity[1]))) return null;
        } elseif ($kind==='weight') {
            $weight=preg_replace('/\s*(?:u|amu|Da)$/iu','',$value);
        } elseif ($kind==='charge') {
            if (($q=stemStudioAtomCharge($value))===null || !$put($charge,$q)) return null;
        } else {
            $value=stemStudioExactDecimal($value);
            if ($value===null || !preg_match('/^(?:0|[1-9]\d{0,2})$/D',$value)) return null;
            $ok=match ($kind) {
                'n'=>$put($n,(int)$value),
                'a'=>$put($a,(int)$value),
                'e'=>$put($electrons,(int)$value),
                'period'=>$put($period,(int)$value),
                default=>$put($z,(int)$value),
            };
            if (!$ok) return null;
        }
    }
    if ($electrons!==null && $charge!==null && !$put($z,$electrons+$charge)) return null;
    if ($a!==null && $n!==null && !$put($z,$a-$n)) return null;
    if ($z!==null && !($element=stemStudioNumberedElement($z))) return null;
    if ($z===null) return [];
    if ($period!==null && $period!==(int)$element['period']) return null;
    if ($electrons!==null) $charge??=$z-$electrons;
    if ($charge!==null && ($charge>$z || !$put($electrons,$z-$charge))) return null;
    $known=stemStudioFormulaMass($element['symbol']);
    if ($weight!==null) {
        if (!preg_match('/^([1-9]\d{0,2})(?:\.(\d{1,12}))?$/D',$weight,$m) ||
            ($known!==null && abs((float)$weight-$known)>max(0.01,0.5*10**-strlen($m[2]??'')))) return null;
    }
    if ($n!==null) $a??=$z+$n;
    if (($a===null && $round) || ($roundedColumn && $a!==null)) {
        // Never replace an unreadable printed average with a different
        // number. An answer cell cannot supply a weight for its own check.
        if ($weight!==null) {
            $digits=$m[2]??'';
            if (rtrim($digits,'0')!=='5') {
                if (!$put($a,(int)$m[1]+(int)(($digits[0]??'0')>='5'))) return null;
                $rounded=$weight;
            }
        } elseif ($periodic && $known!==null && $known-floor($known)!==0.5) {
            if (!$put($a,(int)round($known))) return null;
            $rounded=(string)$known;
        }
        if ($roundedColumn && $a!==null && $rounded===null) return null;
    }
    if ($a!==null) {
        if ($a<$z || $a>999 || !$put($n,$a-$z)) return null;
    }
    return array_filter(['name'=>$element['name'],'symbol'=>$element['symbol'],'z'=>(string)$z,
        'p'=>(string)$z,'e'=>$electrons===null?null:(string)$electrons,'charge'=>$charge,
        'a'=>$a===null?null:(string)$a,
        'n'=>$n===null?null:(string)$n,'roundedFrom'=>$rounded,'period'=>(string)$element['period']],static fn($v)=>$v!==null);
}

function stemStudioAtomicMatches(array $facts,string $kind,string $answer): bool {
    $target=(string)$facts[$kind];
    $answer=trim($answer);
    if ($kind==='charge') return stemStudioAtomCharge($answer)===(int)$target;
    if ($kind==='symbol') {
        if ($answer===$target) return true;
        // A symbol cell may request full nuclide notation. The separate
        // isotope check also verifies its charge and accepted spellings.
        $atom=stemStudioAtomicIdentity($answer);
        return $atom && $atom[0]['symbol']===$target &&
            (isset($atom[1]) || isset($atom[2])) &&
            (!isset($atom[1]) || (string)$atom[1]===($facts['a']??null)) &&
            (!isset($atom[2]) || $atom[2]===($facts['charge']??null));
    }
    if ($kind==='name') return strcasecmp($answer,$target)===0;
    if ($kind==='n' && preg_match('/^(\d{1,3})\h*[-−]\h*(\d{1,3})\h*=\h*(\d{1,3})$/uD',$answer,$m))
        return [$m[1],$m[2],$m[3]]===[$facts['a'],$facts['z'],$target];
    return stemStudioExactDecimal($answer)===$target;
}

// Precision belongs to the task. An estimate for another column is not
// an instruction to replace the periodic-table weight with an integer.
// -1 means no explicit place. Null means an unresolved instruction.
function stemStudioAtomicWeightPlaces(string $directions,bool $estimate): ?int {
    $text=mb_strtolower(trim(preg_replace('/\s+/u',' ',$directions)));
    if ($estimate && (str_ends_with($directions,STEM_STUDIO_MASS_RULE) ||
        preg_match('/\bto (?:estimate|find|obtain|calculate) (?:the |its )?mass number\b/u',$text))) return -1;
    $precision='/\b(?:round\w*|nearest|truncate\w*|decimal\w*|significant|sig ?figs?|[0-9]+ ?d\.?p|tenths?|hundredths?|thousandths?|whole number)\b/u';
    if (!preg_match($precision,$text)) return -1;
    $target='(?:(?:the|each|every|all) )?(?:(?:standard|average|relative) )?atomic (?:mass(?:es)?|weights?)';
    $places='(?:(?:the )?nearest (whole[ -]number|integer|tenth|hundredth|thousandth)|([0-3]|zero|one|two|three) decimal places?)';
    if (!preg_match('/(?:^|[.!] )(?:round|write|enter|give|report) '.$target.' to '.$places.'(?=[.!](?: |$)|$)/u',$text,$m)) return null;
    $rest=str_replace($m[0],'',$text,$count);
    if ($count!==1 || preg_match($precision,$rest) ||
        preg_match('/\b(?:except|only|unless|not|first|second|last|rows?)\b/u',$rest)) return null;
    return match ($m[2]??$m[1]) {
        'whole number','whole-number','integer','zero','0'=>0,
        'tenth','one','1'=>1,'hundredth','two','2'=>2,'thousandth','three','3'=>3,
        default=>null,
    };
}

function stemStudioAtomicWeightMatches(array $facts,string $answer,?int $places=-1,?int $examplePlaces=null): bool {
    $weight=stemStudioFormulaMass($facts['symbol']);
    if (!$weight || $places===null ||
        !preg_match('/^([1-9]\d{0,2}(?:\.(\d{1,8}))?)(?:\s*(?:amu|u|Da))?$/iuD',trim($answer),$m)) return false;
    if ($places===-1) {
        if (stemStudioExactDecimal($m[1])!==(string)$weight &&
            ($examplePlaces===null || !stemStudioRoundedDecimalMatches((string)$weight,$examplePlaces,$m[1]))) return false;
    } elseif (!stemStudioRoundedDecimalMatches((string)$weight,$places,$m[1])) return false;
    return !isset($facts['roundedFrom']) || (string)round((float)$m[1])===$facts['a'];
}

// A complete, printed example can show how to use a "Rounded atomic mass"
// column. Require the independent periodic-table value, a visible integer
// subtraction and a neutral atomic example. No response cells participate.
function stemStudioAtomicExample(array $rows,array $index): bool {
    if (!isset($index['symbol'],$index['z'],$index['p'],$index['e'],$index['weight'],$index['rounded'],$index['n']) ||
        isset($index['charge']) || isset($index['ion']) || isset($index['a'])) return false;
    $example=false;
    foreach ($rows as $r=>$row) {
        if (!$r || $row===$rows[0]) continue;
        if (array_filter($row,'is_array')) break;
        $symbol=trim($row[$index['symbol']]);
        $element=stemStudioLetteredElement($symbol);
        $weight=trim($row[$index['weight']]);
        if (!$element || $element['symbol']!==$symbol || !stemStudioAtomicWeightMatches($element,$weight) ||
            (float)$weight===floor((float)$weight) || (float)$weight-floor((float)$weight)===0.5) return false;
        if (isset($index['element']) && stemStudioLetteredElement(trim($row[$index['element']]))!==$element) return false;
        $z=(string)$element['number'];
        $mass=(string)round((float)$weight);
        foreach (['z','p','e'] as $field) if (trim($row[$index[$field]])!==$z) return false;
        if (trim($row[$index['rounded']])!==$mass ||
            !preg_match('/^\d{1,3}\h*[-−]/u',trim($row[$index['n']])) ||
            !stemStudioAtomicMatches(['a'=>$mass,'z'=>$z,'n'=>(string)($mass-$z)],'n',$row[$index['n']])) return false;
        $example=true;
    }
    return $example;
}

function stemStudioAtomicBasis(array $facts,string $kind): string {
    if ($kind==='z' || $kind==='p')
        return sprintf(_('Atomic number %s equals the number of protons.'),$facts['z']);
    if ($kind==='e')
        return $facts['charge']===0 ? sprintf(_('A neutral atom has one electron per proton, giving %s electrons.'),$facts['z']) :
            sprintf(_('Subtract the ion charge from the proton count. %1$s − (%2$s) = %3$s.'),$facts['z'],$facts['charge'],$facts['e']);
    $round=isset($facts['roundedFrom'])?sprintf(_('Round %1$s to %2$s.'),$facts['roundedFrom'],$facts['a']):'';
    if ($kind==='a') return $round?:sprintf(_('Mass number equals protons plus neutrons. %1$s + %2$s = %3$s.'),
        $facts['z'],$facts['n'],$facts['a']);
    return trim($round.' '.sprintf(_('Subtract the atomic number from the mass number. %1$s − %2$s = %3$s.'),
        $facts['a'],$facts['z'],$facts['n']));
}

// Produce a veto for unsafe automatic approval and, separately, suggestions
// for still-empty cells. A veto or an existing wrong key never overwrites an
// answer. Ambiguous rows cannot supply estimates to another row.
function stemStudioAtomicTableCheck(string $directions,array $rows,bool $review=false): array {
    $result=['notice'=>'','fill'=>[],'checked'=>0,'issue'=>'','changes'=>[]];
    $invalid=_('Check the row and column layout before checking atomic values.');
    $bad=['issue'=>$invalid,'notice'=>$invalid]+$result;
    if (!array_is_list($rows) || !is_array($rows[0]??null) || count($rows)<2 || count($rows)>41 ||
        count($rows[0])<1 || count($rows[0])>12 || strlen($directions)>8000) return $bad;
    foreach ($rows as $r=>$row) {
        if (!is_array($row) || !array_is_list($row) || count($row)!==count($rows[0])) return $bad;
        foreach ($row as $cell) {
            if (is_string($cell)) {
                if (strlen($cell)>1200) return $bad;
                continue;
            }
            if (!$r || !is_array($cell) || !is_string($cell['answer']??null) || strlen($cell['answer'])>480 ||
                !is_array($cell['accept']??[]) || count($cell['accept']??[])>8) return $bad;
            foreach ($cell['accept']??[] as $alias) if (!is_string($alias) || strlen($alias)>480) return $bad;
        }
    }
    $columns=[];
    foreach ($rows[0] as $c=>$title) if (is_string($title) && ($kind=stemStudioAtomicColumn($title))) $columns[$c]=$kind;
    $index=array_flip($columns);
    // Single letters, Name and Symbol also appear in unrelated exercises.
    $headings=implode(' ',$rows[0]);
    if (!preg_match('/\b(?:isotop\w*|nuclide|protons?|neutrons?|electrons?|atomic|mass number|mass ?#|nucleon|ionic|ion)\b/iu',$headings) &&
        !preg_match('/[pne][⁰⁺⁻+−-]/iu',$headings) &&
        !(isset($index['n']) && (isset($index['symbol']) || isset($index['element'])))) return $result;
    if (!array_intersect(['n','p','e','z','a','ion','isotope','weight','charge','rounded'],$columns)) return $result;
    $periodic=(bool)preg_match('/\b(?:periodic table|standard atomic weight)\b/iu',$directions);
    $example=$periodic && stemStudioAtomicExample($rows,$index);
    $roundedColumn=isset($index['rounded']);
    if ($roundedColumn) {
        $columns[$index['rounded']]='a';
        $index=array_flip($columns);
    }
    $round=stemStudioAtomicRounding($directions,count($rows)-1,$example || $roundedColumn);
    $hasMass=isset($index['a']) || isset($index['n']);
    $weightPlaces=stemStudioAtomicWeightPlaces($directions,$hasMass && !empty($round));
    $examplePlaces=$example && preg_match('/\.(\d+)/',trim($rows[1][$index['weight']]),$decimals)?strlen($decimals[1]):null;
    $neutral=stemStudioAtomicNeutrality($directions,$example);
    if ($neutral===null && (isset($index['e']) || isset($index['charge']) || isset($index['ion']))) {
        $result['notice']=$result['issue']=_('Check which atoms are neutral and which are ions. Give the charge for each affected row.');
        return $result;
    }
    $caption=count($rows)===2 ? stemStudioPrintedAtom($directions) : null;
    if (!$caption && preg_match('/\b[A-Za-z]{1,16}[-‐‑–]\d{1,3}\b|[⁰¹²³⁴⁵⁶⁷⁸⁹]+[₀-₉]*[A-Z]/u',$directions)) {
        $result['notice']=$result['issue']=_('Check which row each isotope in the directions belongs to.');
        return $result;
    }
    foreach ($rows as $r=>$row) {
        if (!$r || !is_array($row) || !array_filter($row,'is_array')) continue;
        $targets=[];
        foreach ($columns as $c=>$kind) {
            if (!is_array($row[$c]??null) || ($row[$c]['grading']??null)==='written') continue;
            if ($kind==='isotope' || $kind==='hyphen') continue;
            $targets[$c]=$kind==='name' && is_string($row[$c]['label']??null) &&
                stemStudioIsotopePrefix($row[$c]['label']) ? 'a' : $kind;
        }
        if (!$targets) continue;
        $facts=stemStudioAtomicFacts($row,$columns,$caption,$hasMass && isset($round[$r]),$periodic,$neutral===true,$roundedColumn);
        $warning=sprintf(_('Check the element, atomic number and isotope data in row %d. The printed values and answers must agree.'),$r);
        if ($facts===null || count($columns)!==count($index)) {
            if (!$result['issue']) $result['issue']=$warning;
            continue;
        }
        $fill=[];
        $conflict=false;
        foreach ($targets as $c=>$kind) {
            $cell=$row[$c];
            $answer=$cell['answer']??null;
            if ($kind==='ion') {
                foreach ([$answer,...($cell['accept']??[])] as $value) {
                    $ion=stemStudioAtomicIdentity(trim($value));
                    if (isset($facts['symbol'],$facts['charge'],$ion[2]) && $ion[0]['symbol']===$facts['symbol'] &&
                        $ion[2]===$facts['charge'] && (!isset($ion[1]) || (string)$ion[1]===($facts['a']??null))) continue;
                    if (!$result['issue']) $result['issue']=sprintf(_('Check the ion symbol and charge in row %d.'),$r);
                    $conflict=true;
                    break;
                }
                continue;
            }
            if ($kind==='weight') {
                foreach ([$answer,...($cell['accept']??[])] as $value) {
                    if (isset($facts['symbol']) && stemStudioAtomicWeightMatches($facts,$value,$weightPlaces,$examplePlaces)) continue;
                    if (!$result['issue']) $result['issue']=sprintf(_('Check the given precision and atomic weight in row %d.'),$r);
                    $conflict=true;
                    break;
                }
                continue;
            }
            if ($kind==='element') {
                if ($answer==='' && !isset($index['symbol'])) continue;
                $kind=isset($index['symbol']) || !is_string($answer) || $answer!==($facts['symbol']??null) ? 'name' : 'symbol';
            }
            if (!isset($facts[$kind])) {
                if (!$result['issue']) $result['issue']=in_array($kind,['a','n'],true)?
                    sprintf(_('Check the isotope or mass number in row %d. To estimate from an atomic weight, specify rounding to the nearest whole number.'),$r):$warning;
                continue;
            }
            $numeric=in_array($kind,['z','p','e','a','n'],true);
            if ($numeric) $result['checked']++;
            $matches=static fn($v)=>is_string($v) && stemStudioAtomicMatches($facts,$kind,$v);
            foreach (is_array($cell['accept']??null)?$cell['accept']:[] as $alternative) {
                if ($matches($alternative)) continue;
                $conflict=true;
                if (!$result['issue']) $result['issue']=sprintf(_('Check the alternate answers in row %1$d, column %2$d.'),$r,$c+1);
                continue 2;
            }
            if ($matches($answer)) continue;
            $plain=is_string($answer) && !array_diff(array_keys($cell),['answer','weight','options','accept']) &&
                empty($cell['options']) && empty($cell['accept']);
            if ($plain && $answer==='' && $kind!=='charge') {
                $fill[$c]=$facts[$kind];
            } else {
                $conflict=true;
                if (!$result['notice']) $result['notice']=sprintf(
                    _('Check row %1$d, column %2$d. The answer conflicts with the printed atomic data.'),$r,$c+1);
            }
            if (!$review) continue;
            if (!$plain || !$numeric || ($answer!=='' && stemStudioExactDecimal($answer)===null)) {
                if (!$result['issue']) $result['issue']=sprintf(_('Review the answer and grading rule in row %1$d, column %2$d.'),$r,$c+1);
                continue;
            }
            $result['changes'][]=['row'=>$r,'col'=>$c,'element'=>$facts['name'],'before'=>$answer,
                'answer'=>$facts[$kind],'basis'=>stemStudioAtomicBasis($facts,$kind)];
        }
        if (!$conflict && $fill) $result['fill'][$r]=$fill;
    }
    if ($result['issue']) $result['notice']=$result['issue'];
    return $result;
}

function stemStudioAtomicTableNotice(array $item): string {
    if (empty($item['worksheetImport']) || !is_string($item['prompt']??null)) return '';
    if (($item['type']??null)==='table' && is_array($item['table']['rows']??null)) {
        return stemStudioAtomicTableCheck($item['prompt'],$item['table']['rows'])['notice'];
    }
    if (($item['type']??null)==='essay' && isset($item['tableCells']) && ($table=stemStudioTableKeyed($item))) {
        $rows=stemStudioTableFromAnswers($table,$item['tableCells']);
        return $rows?stemStudioAtomicTableCheck($table['directions'],$rows)['notice']:'';
    }
    return '';
}

function stemStudioAtomicTableConflict(array $item): bool {
    return stemStudioAtomicTableNotice($item)!=='';
}

// This comparison is private to the active teacher. It neither signs answers
// nor edits the saved draft. A new check runs after the teacher's edit.
function stemStudioAtomicOptions(array $item): array {
    if (($item['type']??null)!=='table' || ($item['worksheetImport']??null)!==true ||
        !is_array($item['table']['rows']??null) || !is_string($item['prompt']??null))
        throw new InvalidArgumentException(_('Choose an imported table.'));
    $result=stemStudioAtomicTableCheck($item['prompt'],$item['table']['rows'],true);
    if ($result['checked']>80) throw new InvalidArgumentException(_('Check one table block at a time.'));
    if (!$result['checked'] && !$result['issue']) $result['issue']=_('No numeric atomic answers could be checked from these headings and givens.');
    return array_intersect_key($result,array_flip(['issue','changes','checked']));
}

// Explicit approval can resolve an ambiguous interpretation. It cannot make
// a plain numeric key agree with a calculation that already disproves it.
// Written responses and teacher-specific grading rules remain available.
function stemStudioAtomicAnswerIssue(array $item): string {
    if (($item['type']??null)!=='table' || empty($item['worksheetImport']) ||
        !is_array($item['table']['rows']??null) || !is_string($item['prompt']??null)) return '';
    $result=stemStudioAtomicTableCheck($item['prompt'],$item['table']['rows'],true);
    if ($result['issue']!=='' || $result['checked']>80) return '';
    foreach ($result['changes'] as $change) {
        if ($change['before']==='') continue;
        return sprintf(_('Before you approve this table, check row %1$d, column %2$d. The saved answer disagrees with the atomic data. Check the printed values or choose Review atomic values.'),
            $change['row'],$change['col']+1);
    }
    return '';
}
