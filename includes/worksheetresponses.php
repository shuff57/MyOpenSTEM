<?php
// Recover independent fields from a private, structured reference. Never infer
// a missing answer, change a teacher-approved draft or carry a stale approval.
function stemStudioRecoverResponseKeys(array &$q): void {
    if (empty($q['worksheetImport']) || !empty($q['approved']) || !empty($q['variants']) ||
        !is_string($q['referenceKey']??null) || !is_string($q['prompt']??null)) return;
    if (stemStudioOptionalParts($q)) {
        $parts=stemStudioLetteredNumbers($q);
        if ($parts) {
            $q['parts']=$parts;
            unset($q['referenceKey'],$q['answerSeal'],$q['answerCheck']);
        }
        stemStudioUpdateVerification($q);
        return;
    }
    if (($q['type']??'')==='multipart') {
        stemStudioRecoverLetteredParts($q);
        return;
    }
    if (($q['type']??'')!=='essay' || !empty($q['parts']) || isset($q['tableCells']) ||
        !str_contains($q['referenceKey'],' | ')) return;
    $table=stemStudioPromptTable($q['prompt']);
    if (!$table || !stemStudioTableIsTask($table) || count($table['rows'][0])<3) return;
    $answers=stemStudioKeyedColumns($table,$q['referenceKey']);
    if (!$answers) {
        // An independently checked essay can still have shifted columns or
        // rows. Keep the original reference intact for the teacher to inspect.
        if (!ctype_digit($table['rows'][$table['blanks'][0][0]][0]) ||
            !preg_match('/^[^\r\n]* \| [^\r\n]*\R[^\r\n]* \| /mu',$q['referenceKey'])) return;
        $warning=_('The answer table does not match the worksheet. Check the row labels, column order and missing entries before assigning.');
        if (!str_contains($q['sourceWarning']??'',$warning))
            $q['sourceWarning']=trim(($q['sourceWarning']??'').' '.$warning);
        unset($q['answerSeal'],$q['answerCheck']);
        stemStudioUpdateVerification($q);
        return;
    }
    $q['tableCells']=$answers;
    $q['referenceKey']=stemStudioTableReference($table,$answers);
    // Mapping a differently shaped answer table is a new grading decision.
    // Retain source review and ask a teacher to inspect the new fields.
    unset($q['answerSeal'],$q['answerCheck']);
    $q['sourceWarning']=trim(($q['sourceWarning']??'').' '._('Check the matched table columns, worked examples and written calculations before assigning.'));
    stemStudioUpdateVerification($q);
}

// Ignore spacing and one shared method line, never a labelled answer or
// arbitrary prose. Callers still check every key label against its prompt.
function stemStudioLetteredKeyLines(string $reference): array {
    $lines=array_values(array_filter(array_map('trim',preg_split('/\R/u',$reference)),'strlen'));
    if (isset($lines[1]) && preg_match('/^(?:a[.)]|\(a\))\h+/iu',$lines[1]) &&
        preg_match('~^(?:Use\h+\S.+|Formula\h*:\h*[^=]+=\h*\S.+|For\h+particles,\h*n\h*=\h*N\h*/\h*\([^()]+\)\.\h*'.
            'For\h+mass,\h*n\h*=\h*m\h*/\h*M\.?)$~iuD',$lines[0]) &&
        !preg_match('/(?:^|[\h:])(?:[a-h][.)]|\([a-h]\))\h+|\[blank\]|_{2,}/iu',$lines[0])) {
        array_shift($lines);
    }
    return $lines;
}

// Split only an ordered, one-to-one private reference. A checked essay is
// not approval for a new scoring format, even if every part is recoverable.
function stemStudioRecoverLetteredParts(array &$q): void {
    $parts=$q['parts']??null;
    if (!is_array($parts) || !array_is_list($parts) || count($parts)<2 || count($parts)>8 ||
        isset($q['bestOf']) || !preg_match('/^\h*[a-h][.)]\h+/imu',$q['referenceKey'])) return;
    foreach ($parts as $part) {
        if (($part['type']??null)!=='essay' || !is_string($part['prompt']??null) ||
            array_diff(array_keys($part),['type','prompt','points','pin'])) return;
    }
    if (!preg_match('/^\h*[a-h][.)]\h+/iu',$parts[0]['prompt'])) return;
    $lines=stemStudioLetteredKeyLines($q['referenceKey']);
    $mismatch=_('Check the part labels and missing answers. The private reference could not be matched in order.');
    $hold=static function(string $warning) use (&$q): void {
        unset($q['answerSeal'],$q['answerCheck']);
        if (!str_contains($q['sourceWarning']??'',$warning))
            $q['sourceWarning']=trim(($q['sourceWarning']??'').' '.$warning);
        stemStudioUpdateVerification($q);
    };
    $manual=[];
    foreach ($parts as $i=>$part) {
        $letter=chr(97+$i);
        $pattern='/^\h*'.$letter.'[.)]\h+(.+)$/iuD';
        if (count($parts)!==count($lines) || !preg_match($pattern,trim($part['prompt']),$p) ||
            !preg_match($pattern,trim($lines[$i]),$k) ||
            preg_match('/_{2,}|\[blank\]|\h+[a-h][.)]\h+/iu',$k[1])) {
            $hold($mismatch);
            return;
        }
        $answer=trim($k[1]);
        $converted=stemStudioLetteredField($part,$q['prompt'],$p[1],$answer);
        if ($converted===null) {
            $parts[$i]['referenceKey']=$answer;
            $manual[]=$letter;
        } else $parts[$i]=$converted;
    }
    // Keep the complete source reference, including any method or work, for
    // teacher comparison. Only native prompt and answer fields are compiled.
    $q['parts']=$parts;
    // A prior attempt may have mistaken the shared method for the first
    // answer. Retire only that generated warning once all labels match.
    $q['sourceWarning']=trim(preg_replace('/(?<!\S)'.preg_quote($mismatch,'/').'(?!\S)\h*/u','',$q['sourceWarning']??''));
    $hold($manual ? sprintf(_('Review the written responses (%s). Check the source, formulas, molar masses and units before assigning.'),implode(', ',$manual)) :
        _('Check each matched answer, its units and the point values before assigning.'));
}

// Normalize only literal notation for matching. The student's prompt and the
// teacher's original worked reference retain their source formatting.
function stemStudioLetteredNotation(string $text): string {
    $text=preg_replace('~([+−-]?\d{1,12}(?:\.\d{1,12})?)\h*(?:\\\\times|\\\\cdot|×)\h*10\^\{([+−-]?\d{1,2})\}~u',
        '$1 × 10^$2',$text);
    $power='([+−-]?\d+(?:\.\d+)? × 10\^[+−-]?\d{1,2})';
    $text=preg_replace('~\\\\\(\h*'.$power.'\h*\\\\\)~u','$1',$text);
    return trim(preg_replace('~\$\h*'.$power.'\h*\$~u','$1',$text));
}

// Parse one printed result without interpreting arbitrary expressions.
function stemStudioLetteredQuantity(string $text): ?array {
    $text=stemStudioLetteredNotation($text);
    if (!preg_match('~^([+−-]?\d{1,12}(?:\.(\d{1,12}))?)(?:\h*[×x]\h*10(?:\^([+−-]?\d{1,2})|([⁻⁺]?[⁰¹²³⁴⁵⁶⁷⁸⁹]{1,2})))?(?:\h*(g|mol|moles?|molecules?|formula units?|atoms?|g/mol|amu))?$~uD',$text,$m)) return null;
    $exponent=$m[3]??'';
    if ($exponent==='') $exponent=strtr($m[4]??'',['⁺'=>'+','⁻'=>'-','⁰'=>'0','¹'=>'1','²'=>'2',
        '³'=>'3','⁴'=>'4','⁵'=>'5','⁶'=>'6','⁷'=>'7','⁸'=>'8','⁹'=>'9']);
    $power=(int)str_replace('−','-',$exponent);
    if (abs($power)>30) return null;
    $number=str_replace('−','-',$m[1]).($power?'e'.$power:'');
    $decimals=strlen($m[2]??'');
    $tolerance=$decimals || $power ? 0.5*10**($power-$decimals) : 0;
    return ['number'=>$number,'tolerance'=>(string)$tolerance,'unit'=>$m[5]??''];
}

// Multiplication by Avogadro's constant cannot distinguish a molecular
// substance from an ionic solid. Only match familiar unambiguous cases
// here. Do not infer bonding from a metal/nonmetal heuristic.
// https://openstax.org/books/chemistry-2e/pages/2-6-ionic-and-molecular-compounds
function stemStudioParticleMatches(string $formula,string $unit): bool {
    if (!in_array($unit,['molecule','molecules','formula unit','formula units'],true)) return true;
    $plain=strtr($formula,['₀'=>'0','₁'=>'1','₂'=>'2','₃'=>'3','₄'=>'4','₅'=>'5','₆'=>'6','₇'=>'7','₈'=>'8','₉'=>'9']);
    $expected=match($plain) {
        'H2','N2','O2','O3','F2','Cl2','Br2','I2','H2O','H2O2','NH3','CH4','CO','CO2',
        'SO2','NO','NO2','N2O','C2H6','C3H8','C6H12O6','C12H22O11'=>'molecule',
        'NaCl','KCl','LiCl','NaF','NaBr','KI','CaCl2','MgCl2','CaF2','MgO','CaO','NaOH',
        'KOH','NaHCO3','Na2CO3','CaCO3','MgSO4','Na2SO4','CaSO4','NaNO3','KNO3','NH4Cl',
        'FePO4','Fe2O3','Al2O3','Ca3(PO4)2'=>'formula unit',
        default=>null
    };
    return $expected===rtrim($unit,'s');
}

// A proposed worked conversion must agree independently with the given
// substance. Never turn a wrong divisor (e.g. oxygen's mass for F₂) into a key.
function stemStudioLetteredConversion(string $entry,string $work,array $result): bool {
    if (!preg_match('/^(.+?)\h+of\h+(?:[^,]+,\h*)?([A-Za-z0-9₀-₉()]+)\.?$/uD',$entry,$m) ||
        !($given=stemStudioLetteredQuantity($m[1])) || (float)$given['number']<=0 ||
        ($mass=stemStudioFormulaMass($m[2]))===null) return false;
    if (!stemStudioParticleMatches($m[2],$given['unit']) ||
        !stemStudioParticleMatches($m[2],$result['unit'])) return false;
    if (preg_match('~(\d+(?:\.\d+)?)\h*g\h*/\h*mol\b~u',$work,$w) &&
        abs((float)$w[1]-$mass)>max(0.01,$mass*0.001)) return false;
    $factor=static fn($unit)=>match($unit) {
        'mol','mole','moles'=>1, 'g'=>$mass,
        'molecules','molecule','formula unit','formula units'=>6.02214076e23,
        default=>null
    };
    $from=$factor($given['unit']);
    $to=$factor($result['unit']);
    if (!$from || !$to || $from===$to) return false;
    $expected=(float)$given['number']*$to/$from;
    return (float)$result['number']>0 && abs((float)$result['number']-$expected)<=(float)$result['tolerance']+$expected*1e-12;
}

// Check the proposed answer against verSHion's periodic table. Its two
// detached rows have periods but no assigned group number.
function stemStudioLetteredElement(string $entry): ?array {
    static $elements=[];
    if (!$elements) {
        $grid=[
            'H:Hydrogen . . . . . . . . . . . . . . . . He:Helium',
            'Li:Lithium Be:Beryllium . . . . . . . . . . B:Boron C:Carbon N:Nitrogen O:Oxygen F:Fluorine Ne:Neon',
            'Na:Sodium Mg:Magnesium . . . . . . . . . . Al:Aluminum Si:Silicon P:Phosphorus S:Sulfur Cl:Chlorine Ar:Argon',
            'K:Potassium Ca:Calcium Sc:Scandium Ti:Titanium V:Vanadium Cr:Chromium Mn:Manganese Fe:Iron Co:Cobalt Ni:Nickel Cu:Copper Zn:Zinc Ga:Gallium Ge:Germanium As:Arsenic Se:Selenium Br:Bromine Kr:Krypton',
            'Rb:Rubidium Sr:Strontium Y:Yttrium Zr:Zirconium Nb:Niobium Mo:Molybdenum Tc:Technetium Ru:Ruthenium Rh:Rhodium Pd:Palladium Ag:Silver Cd:Cadmium In:Indium Sn:Tin Sb:Antimony Te:Tellurium I:Iodine Xe:Xenon',
            'Cs:Cesium Ba:Barium . Hf:Hafnium Ta:Tantalum W:Tungsten Re:Rhenium Os:Osmium Ir:Iridium Pt:Platinum Au:Gold Hg:Mercury Tl:Thallium Pb:Lead Bi:Bismuth Po:Polonium At:Astatine Rn:Radon',
            'Fr:Francium Ra:Radium . Rf:Rutherfordium Db:Dubnium Sg:Seaborgium Bh:Bohrium Hs:Hassium Mt:Meitnerium Ds:Darmstadtium Rg:Roentgenium Cn:Copernicium Nh:Nihonium Fl:Flerovium Mc:Moscovium Lv:Livermorium Ts:Tennessine Og:Oganesson',
            'La:Lanthanum Ce:Cerium Pr:Praseodymium Nd:Neodymium Pm:Promethium Sm:Samarium Eu:Europium Gd:Gadolinium Tb:Terbium Dy:Dysprosium Ho:Holmium Er:Erbium Tm:Thulium Yb:Ytterbium Lu:Lutetium',
            'Ac:Actinium Th:Thorium Pa:Protactinium U:Uranium Np:Neptunium Pu:Plutonium Am:Americium Cm:Curium Bk:Berkelium Cf:Californium Es:Einsteinium Fm:Fermium Md:Mendelevium No:Nobelium Lr:Lawrencium',
        ];
        foreach ($grid as $row=>$line) {
            foreach (explode(' ',$line) as $column=>$cell) {
                if ($cell==='.') continue;
                [$symbol,$name]=explode(':',$cell);
                $elements[$symbol]=$elements[strtolower($name)]=['symbol'=>$symbol,'name'=>$name,
                    'group'=>$row<7?$column+1:null,'period'=>$row<7?$row+1:$row-1];
            }
        }
    }
    return $elements[$entry]??$elements[strtolower($entry)]??null;
}

// A correct conversion to a different quantity is still a wrong grading key.
function stemStudioLetteredUnitMatches(string $directions,string $unit): bool {
    $normalize=static fn(string $s)=>match(strtolower($s)) {
        'gram','grams'=>'g','mole','moles'=>'mol','molecule'=>'molecules',
        'atom'=>'atoms','formula unit'=>'formula units',default=>strtolower($s)
    };
    $actual=$normalize($unit);
    if (preg_match_all('~\b(?:in|to|as)\h+(g/mol|g|grams?|kg|mg|mol|moles?|amu|molecules?|formula units?|atoms?)\b~iu',$directions,$units))
        foreach ($units[1] as $expected) if ($normalize($expected)!==$actual) return false;
    if (!preg_match('/\b(?:calculate|find|determine|give|what is|convert to|how many)\h+(?:the\h+)?(?:number of\h+)?(molar mass|mass|moles?|grams?|particles?|molecules?|formula units?|atoms?)\b/iu',$directions,$m)) return true;
    return match ($normalize($m[1])) {
        'mass'=>in_array($actual,['g','amu'],true),
        'molar mass'=>$actual==='g/mol',
        'particle','particles'=>in_array($actual,['molecules','formula units','atoms'],true),
        default=>$normalize($m[1])===$actual
    };
}

function stemStudioLetteredField(array $part,string $prompt,string $entry,string $answer): ?array {
    $directions=$prompt."\n".$entry;
    if (mb_strlen($part['prompt'])>1930 || stemStudioNumberNeedsNotation($directions) ||
        stemStudioRequestsWork($directions) ||
        preg_match('/\b(?:why|explain|justify|prove|derive|describe|draw|sketch|compare|discuss|defend|reasoning|scientific notation)\b/iu',$directions) ||
        preg_match('/_{2,}|\[blank\]/iu',$entry)) return null;
    $entry=stemStudioLetteredNotation($entry);
    $answer=stemStudioLetteredNotation($answer);
    $attribute=null;
    if (preg_match_all('/\b(name|symbol|group|period)s?\b/iu',$prompt,$attributes) &&
        (preg_match('/\b(?:elements?|periodic table)\b/iu',$prompt) || stemStudioLetteredElement($entry))) {
        $fields=array_unique(array_map('strtolower',$attributes[1]));
        if (count($fields)!==1 || !($element=stemStudioLetteredElement($entry))) return null;
        $attribute=$fields[0];
        $expected=$element[$attribute];
        if ($expected===null || !match ($attribute) {
            'name'=>$entry===$element['symbol'] && strcasecmp($answer,$expected)===0,
            'symbol'=>strcasecmp($entry,$element['name'])===0 && $answer===$expected,
            default=>(bool)preg_match('/^(?:'.$attribute.'\h+)?'.$expected.'$/iD',$answer)
        }) return null;
    }
    $work='';
    if (preg_match('/^(.+)\h*=\h*([^=]+)$/uD',$answer,$m)) {
        $work=$m[1];
        $answer=trim($m[2]);
    }
    $value=stemStudioLetteredQuantity($answer);
    // Some worked keys repeat the substance after the final unit, e.g. "g F₂".
    if (!$value && $work!=='' && preg_match('/^(.+\h+g)\h+([A-Za-z0-9₀-₉()]+)$/uD',$answer,$m) &&
        preg_match('/\h'.preg_quote($m[2],'/').'\.?$/uD',$entry)) $value=stemStudioLetteredQuantity($m[1]);
    // Even a compact or signed given (1mol, +1 g) needs the same independent
    // check. Unsupported atom counts must not silently become numeric keys.
    if (($work!=='' || preg_match('/(?<!\pL)(?:g|mol|moles?|molecules?|formula units?|atoms?)\h+of\h+/u',$entry)) &&
        (!$value || !stemStudioLetteredConversion($entry,$work,$value))) return null;
    if ($value) {
        if (!stemStudioLetteredUnitMatches($directions,$value['unit'])) return null;
        if ($value['unit']==='g/mol' && stemStudioMolarMassValue($entry,$answer)===null) return null;
        $part['type']='number';
        $part['number']=$value['number'];
        $part['tolerance']=$value['tolerance'];
        if (str_contains($value['number'],'e')) $part['scientificInput']=true;
        if ($value['unit']!=='') $part['prompt'].=' '.sprintf(_('Enter the number in %s.'),$value['unit']);
        return $part;
    }
    if (mb_strlen($answer)>120) return null;
    if ($attribute==='symbol' || (preg_match('/\bformulas?\b(?!\h+units?\b)/iu',$directions) && stemStudioFormulaMass($answer)!==null)) {
        $part['casesensitive']='1';
        $sub=array_combine(range(0,9),preg_split('//u','₀₁₂₃₄₅₆₇₈₉',-1,PREG_SPLIT_NO_EMPTY));
        $plain=strtr($answer,array_flip($sub));
        $alternate=$plain===$answer?strtr($answer,$sub):$plain;
        if ($alternate!==$answer) $part['blankalt1']=$alternate;
    } elseif (in_array($attribute,['group','period'],true) && preg_match('/^(group|period)\h+(\d+)$/iD',$answer,$m)) {
        $part['blankalt1']=$m[2];
    } elseif ($attribute!=='name') return null;
    $part['type']='string';
    $part['prompt'].=' ___';
    $part['blankanswer']=$answer;
    return $part;
}

// Match a key that omits the printed row numbers and completed examples.
// Require one complete row in the same order for each response row.
function stemStudioKeyedColumns(array $table, string $key): ?array {
    $normalize=static function(string $value): string {
        $v=mb_strtolower(trim($value));
        $v=preg_replace('/^(?:\(show work\)\h*)?(?:# of\h+|number of\h+)?/u','',$v);
        return $v==='rounded atomic mass'?'rounded mass':$v;
    };
    $rows=$table['rows'];
    $headers=array_map($normalize,array_slice($rows[0],1));
    if (in_array('',$headers,true) || count(array_unique($headers))!==count($headers)) return null;
    $lines=preg_split('/\R/u',trim($key));
    if (trim($lines[0])==='For neutral atoms, electrons equal protons.') array_shift($lines);
    $lines=array_values(array_filter(array_map('trim',$lines),'strlen'));
    $cells=static fn($s)=>array_map('trim',explode('|',trim($s,' |')));
    if (!$lines || array_map($normalize,$cells(array_shift($lines)))!==$headers) return null;
    $indices=[];
    foreach ($table['blanks'] as [$r,$c]) {
        if ($c<2) return null;
        $indices[$r][]=$c;
    }
    if (count($indices)!==count($lines)) return null;
    $result=$seen=[];
    foreach ($indices as $r=>$cols) {
        $values=$cells(array_shift($lines));
        $name=$rows[$r][1];
        if (!ctype_digit($rows[$r][0]) || $name==='' || isset($seen[$name]) ||
            $cols!==range(2,count($headers)) || count($values)!==count($headers) ||
            array_shift($values)!==$name) return null;
        $seen[$name]=true;
        foreach ($values as $value) {
            if ($value==='' || mb_strlen($value)>120 || preg_match('/_{2,}|\[blank\]/i',$value)) return null;
            $result[]=$value;
        }
    }
    return $result;
}

// Only convert simple quantity answers. Preserve the printed choice rule and
// part weights for teacher review. Put the requested unit next to the prompt.
function stemStudioLetteredNumbers(array $q): ?array {
    $parts=$q['parts'];
    if (!is_array($parts) || !array_is_list($parts) || count($parts)<2 || count($parts)>6 ||
        preg_match('/\bshow\b/iu',$q['prompt'])) return null;
    $keys=preg_split('/\R/u',trim($q['referenceKey']));
    if (count($keys)!==count($parts)) return null;
    foreach ($parts as $i=>$part) {
        $letter=chr(97+$i);
        if (($part['type']??null)!=='essay' || array_diff(array_keys($part),['type','prompt','points']) ||
            !preg_match('/^'.$letter.'[.)]\h+(.+)$/iuD',$part['prompt']??'',$entry) ||
            preg_match('/\bshow\b/iu',$entry[1]) ||
            !preg_match('/^'.$letter.'[.)]\h+(.+\h+(?:g|mol|molecules|formula units))$/iuD',trim($keys[$i]),$key) ||
            !stemStudioLetteredQuantity($key[1])) return null;
        // Optional and required parts must use the same source, unit and
        // tolerance checks. Never partially rewrite a choice of questions.
        $field=stemStudioLetteredField($part,$q['prompt'],$entry[1],$key[1]);
        if (($field['type']??null)!=='number' || (float)$field['number']<=0) return null;
        $parts[$i]=$field;
    }
    return $parts;
}
