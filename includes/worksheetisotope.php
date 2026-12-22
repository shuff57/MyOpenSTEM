<?php
// Check the proposed answer against verSHion's periodic table. Its two
// detached rows have periods but no assigned group number.
function stemStudioElementCatalog(): array {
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
            // The two detached rows follow Ba and Ra in atomic-number order.
            $number=[1,3,11,19,37,55,87,57,89][$row];
            foreach (explode(' ',$line) as $column=>$cell) {
                if (($row===5 || $row===6) && $column===2) $number+=15;
                if ($cell==='.') continue;
                [$symbol,$name]=explode(':',$cell);
                $elements[$symbol]=$elements[strtolower($name)]=['symbol'=>$symbol,'name'=>$name,
                    'number'=>$number++,'group'=>$row<7?$column+1:null,'period'=>$row<7?$row+1:$row-1];
            }
        }
    }
    return $elements;
}

function stemStudioLetteredElement(string $entry): ?array {
    $elements=stemStudioElementCatalog();
    return $elements[$entry]??$elements[strtolower($entry)]??null;
}

function stemStudioNumberedElement(int $number): ?array {
    static $byNumber=null;
    $byNumber??=array_column(stemStudioElementCatalog(),null,'number');
    return $byNumber[$number]??null;
}

// Parse private keys before normalizemathunicode turns every superscript
// digit into a separate exponent. A left subscript is an atomic number.
// It must never be combined with the mass or interpreted as an ion charge.
const STEM_STUDIO_SUPERSCRIPTS=['⁰','¹','²','³','⁴','⁵','⁶','⁷','⁸','⁹'];
const STEM_STUDIO_SUBSCRIPTS=['₀','₁','₂','₃','₄','₅','₆','₇','₈','₉'];

function stemStudioIsotopeKey(string $source): ?array {
    $text=strtr(trim($source),['−'=>'-','–'=>'-','‐'=>'-','‑'=>'-']);
    // A baseline digit cannot continue a superscript or subscript. Reject
    // mixed runs before expanding the leading script character into a marker.
    if (preg_match('/[⁰¹²³⁴⁵⁶⁷⁸⁹₀-₉]\d/u',$text)) return null;
    if (str_starts_with($text,'\\(') && str_ends_with($text,'\\)')) $text=trim(substr($text,2,-2));
    $text=preg_replace('~\\\\(?:mathrm|text)\{([A-Z][a-z]?)\}~','$1',$text);
    $text=preg_replace('/^\{\}(?=\^|_)/','',$text);
    $text=preg_replace('/([_^])\{(\d{1,3}|[1-9]?[+-])\}/','$1$2',$text);
    $text=preg_replace_callback('/[⁰¹²³⁴⁵⁶⁷⁸⁹]*[⁺⁻]|[⁰¹²³⁴⁵⁶⁷⁸⁹]+/u',static fn($m)=>
        '^'.strtr($m[0],array_flip(STEM_STUDIO_SUPERSCRIPTS)+['⁻'=>'-','⁺'=>'+']),$text);
    $text=preg_replace_callback('/[₀-₉]+/u',static fn($m)=>'_'.strtr($m[0],array_flip(STEM_STUDIO_SUBSCRIPTS)),$text);
    // A bracketed monatomic ion can carry its charge outside the brackets.
    $text=preg_replace('/^\[([_^0-9]+[A-Z][a-z]?)\](\^[1-9]?[+-])$/D','$1$2',$text);
    $text=preg_replace('/(?<=[A-Za-z])\^0$/D','',$text);
    $charge='';
    if (preg_match('/\^([1-9]?[+-])$/D',$text,$m) ||
        (preg_match('/^[\d^_]/',$text) && preg_match('/(?<=[A-Za-z])([1-9]?[+-])$/D',$text,$m))) {
        $charge=ltrim($m[1],'1');
        $text=rtrim(substr($text,0,-strlen($m[0])));
    }
    $number=null;
    if (preg_match('/^([A-Za-z]{1,16})-([1-9]\d{0,2})$/D',$text,$m)) {
        $element=stemStudioLetteredElement($m[1]);
        $style=$m[1]===($element['symbol']??null)?'hyphen':'name';
        $mass=(int)$m[2];
    } else {
        $text=preg_replace('/^(_\d{1,3})(\^\d{1,3})/','$2$1',$text);
        if (!preg_match('/^(\^?)([1-9]\d{0,2})(?:_([1-9]\d{0,2}))?\h*([A-Z][a-z]?)$/D',$text,$m)) return null;
        $element=stemStudioLetteredElement($m[4]);
        $style=$m[1]!==''?'superscript':'prefix';
        $mass=(int)$m[2];
        if ($m[3]!=='') $number=(int)$m[3];
    }
    if (!$element || $mass<$element['number'] || ($number!==null && $number!==$element['number'])) return null;
    if (str_ends_with($charge,'+') && (int)$charge>$element['number']) return null;
    return compact('element','style','mass','number','charge');
}
// The same characters can mean a charge (H-1) or a quantity (36 C).
// Only use isotope syntax when this particular response column requests it.
function stemStudioIsotopeCell(array $cell): ?array {
    $answer=trim($cell['answer']);
    $header=trim($cell['header']??'');
    $directions=$cell['directions']??'';
    $context=$directions.' '.$header;
    if (strcasecmp($header,'Element name')===0 && ($prefix=stemStudioIsotopePrefix($cell['label']??''))) {
        return ['kind'=>'isotope','variants'=>[$answer],'review'=>!preg_match('/^[1-9]\d{0,2}$/D',$answer) ||
            (int)$answer<$prefix['number'] || !empty($cell['accept'])];
    }
    $isotope='/\b(?:isotop(?:e|es|ic)|nuclides?|nuclear (?:symbol|notation))\b/iu';
    $symbol='/\b(?:symbols?|notations?|names?|elements?|ions?|atoms?)\b/iu';
    // Some atom charts label the last column simply "Symbol". Require both
    // identifying columns to distinguish them from ordinary ion formula tables.
    $chart=preg_match('/^(?:isotope |atomic )?symbol$/iD',$header) &&
        preg_grep('/^atomic\h*(?:number|#)$/iuD',$cell['headers']??[]) &&
        preg_grep('/^mass\h*(?:number|#)$/iuD',$cell['headers']??[]);
    if (!$chart && !preg_match($isotope,$header) &&
        !(preg_match($symbol,$header) && preg_match($isotope,$directions))) return null;
    if (preg_match('/\b(?:abundance|half[- ]life|percent|fraction|protons?|neutrons?|electrons?|weights?|decay|mass(?:es)?|numbers?|charges?)\b/iu',$header)
        && !preg_match('/\b(?:symbols?|notation|names?)\b/iu',$header)) return null;
    $key=stemStudioIsotopeKey($answer);
    $hold=['kind'=>'isotope','variants'=>[$answer],'review'=>true];
    if (!$key) {
        // Plain elements, ion formulas, numeric charges and names may share
        // a worksheet with an isotope column. Keep their usual grading.
        return preg_match($isotope,$header) || preg_match('/^(?:[\d⁰¹²³⁴⁵⁶⁷⁸⁹^_\[]|[a-z]+[-–‐‑]\d)/iu',$answer) ? $hold : null;
    }

    ['element'=>$element,'style'=>$style,'mass'=>$mass,'number'=>$number,'charge'=>$charge]=$key;
    $name=$element['name'];
    $s=$element['symbol'];
    $z=$element['number'];
    $nameOnly=preg_match('/\bnames?\b/i',$header) ||
        preg_match('/\b(?:full (?:element )?names?|spell out|names? of (?:the |each )?isotopes?)\b/i',$directions);
    $symbolOnly=preg_match('/\bsymbols?\b/i',$header) ||
        preg_match('/\b(?:(?:chemical|element|isotope|isotopic|nuclear) symbols?|symbols? for (?:the |each )?isotopes?)\b/i',$directions);
    $hyphen=preg_match('/\b(?:hyphen(?:ated)?|dash) (?:notation|form|format)\b/iu',$context);
    $full=preg_match('/\b(?:nuclear notation|nuclear symbols?|subscripts?|(?:full|complete) (?:(?:nuclide|isotopic|isotope) )?(?:symbols?|notation)|'.
        '(?:includ(?:e|ing)|with|show|give|write|specify|provide|use|enter) (?:both )?(?:the )?(?:atomic numbers?|(?:A and )?Z)|'.
        '(?:atomic numbers?|Z) (?:is |are )?required)\b/iu',$directions);
    $nuclear=$full || preg_match('/\b(?:nuclear notation|nuclear symbols?|subscripts?|atomic numbers?)\b/iu',$header);
    $super=preg_match('/\bsuperscripts?\b/iu',$context);
    // In a name-to-symbol conversion the name already supplies the isotope.
    // A bare heading permits the leading mass shorthand, never the printed
    // hyphen form. A request for the full notation takes precedence.
    $short=false;
    if (strcasecmp($header,'Nuclear symbol')===0 && isset($cell['printedIsotopeName'])) {
        $given=stemStudioIsotopeKey($cell['printedIsotopeName']);
        if (!$given || $given['style']!=='name' || $given['element']!==$element ||
            $given['mass']!==$mass || $given['charge']!==$charge) return $hold;
        $short=!$full && !preg_match('/\b(?:atomic numbers?|Z)\b/iu',$directions);
    }
    if (($nameOnly && $style!=='name') || ($symbolOnly && $style==='name') ||
        ($hyphen && !in_array($style,['name','hyphen'],true)) || ($nuclear && ($number===null || $style!=='superscript')) ||
        ($super && $style!=='superscript')) return $hold;

    $aSuper=strtr((string)$mass,STEM_STUDIO_SUPERSCRIPTS);
    $zSub=strtr((string)$z,STEM_STUDIO_SUBSCRIPTS);
    $bases=[];
    // The symbol fixes Z uniquely. Accept its omission only when the task
    // does not ask for full nuclear notation. Never accept a different Z.
    if (!$nameOnly && !$hyphen) {
        if (!$nuclear || $short) {
            if (!$super) array_push($bases,$mass.$s,$mass.' '.$s);
            array_push($bases,$aSuper.$s,'^'.$mass.$s,'^{'.$mass.'}'.$s);
        }
        array_push($bases,$aSuper.$zSub.$s,'^'.$mass.'_'.$z.$s,'^{'.$mass.'}_{'.$z.'}'.$s,
            '_'.$z.'^'.$mass.$s,'_{'.$z.'}^{'.$mass.'}'.$s,'{}^{'.$mass.'}_{'.$z.'}'.$s);
    }
    if (!$nuclear && !$super) {
        if (!$nameOnly) $bases[]=$s.'-'.$mass;
        if (!$symbolOnly && $charge==='') {
            foreach ([$name,strtolower($name),strtoupper($name)] as $spelling) $bases[]=$spelling.'-'.$mass;
        }
    }
    $variants=[$answer];
    // Linear keyboard notation uses one token per field: A Z Symbol [charge].
    // Generate the known atomic number explicitly. Removing spaces globally
    // would also accept broken digits, split symbols and ambiguous numbers.
    if ((!$nuclear || $short) && !$nameOnly && !$hyphen && !$super) {
        $linear=$mass.' '.$z.' '.$s;
        $variants[]=$linear.($charge===''?'':' '.$charge);
        if (strlen($charge)===1) $variants[]=$linear.' 1'.$charge;
    }
    foreach ($bases as $base) {
        if ($charge==='') {
            $variants[]=$base;
            if (str_ends_with($base,$s)) array_push($variants,$base.'⁰',$base.'^0',$base.'^{0}');
            continue;
        }
        $superscript=strtr($charge,STEM_STUDIO_SUPERSCRIPTS+['+'=>'⁺','-'=>'⁻']);
        array_push($variants,$base.$superscript,$base.'^'.$charge,$base.'^{'.$charge.'}');
        // A trailing 2+ in 86Zr2+ is unambiguous for a monatomic isotope.
        // Never concatenate the charge digits with a trailing mass number.
        if (str_ends_with($base,$s)) {
            $variants[]=$base.$charge;
            // Permit spaces at token boundaries only. Never join two mass
            // digits, two letters of a symbol, or a split atomic number.
            if ($base===$mass.$s || $base===$mass.' '.$s) {
                array_push($variants,$base.' '.$charge,$base.' ^'.$charge);
                if (strlen($charge)===1) array_push($variants,$base.' 1'.$charge,$base.' ^1'.$charge);
            }
            array_push($variants,'['.$base.']'.$superscript,'['.$base.']^'.$charge,'['.$base.']^{'.$charge.'}');
            if (strlen($charge)===1) {
                array_push($variants,$base.'1'.$charge,$base.'¹'.$superscript,$base.'^1'.$charge,$base.'^{1'.$charge.'}');
            }
        }
    }
    // Explicit aliases must describe the same answer, in the requested form.
    // A conflicting entry needs review, not a silently widened key.
    $review=(bool)array_diff($cell['accept']??[],$variants);
    return ['kind'=>'isotope','variants'=>array_values(array_unique($variants)),'review'=>$review];
}

// A well-formed isotope can still be the answer to a different row. Compare
// it with unambiguous columns only. In particular, an average atomic mass
// does not give a mass number, and an isotope name alone omits ion charge.
function stemStudioIsotopeRowConflict(array $headers,array $row): bool {
    $atom=null;
    $charges=[];
    $values=[];
    foreach ($headers as $i=>$header) {
        $field=strtolower(trim($header));
        $value=trim(is_array($row[$i]) ? $row[$i]['answer'] : $row[$i]);
        if (is_string($row[$i])) $value=preg_replace('/^\d+[.)]\h+/u','',$value);
        if ($field==='element name' && is_array($row[$i]) && stemStudioIsotopePrefix($row[$i]['label']??'')) {
            $value=$row[$i]['label'].$value;
        }
        $isotope=preg_match('/^(?:isotop(?:e|ic)|nuclide|nuclear)(?: (?:name|symbol|notation))?$/D',$field);
        if ($isotope || preg_match('/^(?:(?:element|atomic|ion) symbol|element(?: name)?|symbol)$/D',$field)) {
            $key=stemStudioIsotopeKey($value);
            if (!$key) {
                if ($isotope && preg_match('/[⁰¹²³⁴⁵⁶⁷⁸⁹₀-₉]|\^\d/u',$value)) return true;
                $values[]=[$field,$value];
                continue;
            }
            if ($atom && ($key['element']!==$atom['element'] || $key['mass']!==$atom['mass'])) return true;
            $atom=$key;
            if ($key['style']!=='name' || $key['charge']!=='') {
                $q=$key['charge'];
                $charges[]=$q==='' ? 0 : (str_ends_with($q,'-')?-1:1)*max(1,(int)$q);
            }
        } elseif (preg_match('/^(?:net |ion |ionic )?charge$/D',$field)) {
            $q=strtr($value,array_flip(STEM_STUDIO_SUPERSCRIPTS)+['⁻'=>'-','⁺'=>'+','−'=>'-','–'=>'-']);
            if (preg_match('/^(\d*)([+-])$/D',$q,$m)) $q=$m[2].($m[1]===''?'1':$m[1]);
            if (preg_match('/^[+-]?\d+$/D',$q)) $charges[]=(int)$q;
        } else $values[]=[$field,$value];
    }
    if (!$atom) return false;
    $z=$atom['element']['number'];
    $mass=$atom['mass'];
    $charge=$charges[0]??null;
    if (count(array_unique($charges))>1 || $charge>$z) return true;
    foreach ($values as [$field,$value]) {
        if (preg_match('/^(?:element(?: name| symbol)?|(?:atomic )?symbol)$/D',$field)) {
            $element=stemStudioLetteredElement($value);
            if ($element && $element!==$atom['element']) return true;
        } elseif (preg_match('/^[+-]?\d+$/D',$value)) {
            $field=preg_replace('/^(?:number of|# of|#)\h*/','',$field);
            $expected=match ($field) {
                'atomic number','atomic #','atomic#','protons','proton'=>$z,
                'mass number','mass #','mass#','nucleon number'=>$mass,
                'neutrons','neutron'=>$mass-$z,
                'electrons','electron'=>$charge===null?null:$z-$charge,
                default=>null,
            };
            if ($expected!==null && (int)$value!==$expected) return true;
        }
    }
    return false;
}

// A generated decay equation can balance its printed numbers yet put
// the wrong element next to a subscript. Never silently repair a key.
function stemStudioDecayElementConflict(array $q): bool {
    if (empty($q['worksheetImport']) || !in_array($q['type']??null,['essay','multipart'],true) ||
        !is_string($q['prompt']??null) || !preg_match('/\bdecay\b/iu',$q['prompt'])) return false;
    $arrows=['→','->','⇒','\\rightarrow','\\longrightarrow','\\to'];
    $fill=preg_match('/_{2,}|\[blank\]/iu',$q['prompt']) &&
        str_contains(str_replace($arrows,'→',$q['prompt']),'→');
    $keys=[$q['referenceKey']??null];
    if (is_array($q['parts']??null)) $keys=array_merge($keys,array_column($q['parts'],'referenceKey'));
    foreach ($keys as $key) {
        if (!is_string($key)) continue;
        $key=str_replace($arrows,'→',$key);
        $key=preg_replace('~\\\\(?:mathrm|text)\{([A-Z][a-z]?)\}~','$1',$key);
        $key=preg_replace('/([_^])\{(\d{1,3})\}/','$1$2',$key);
        $key=preg_replace_callback('/[⁰¹²³⁴⁵⁶⁷⁸⁹]+/u',static fn($m)=>
            '^'.strtr($m[0],array_flip(STEM_STUDIO_SUPERSCRIPTS)),$key);
        $key=preg_replace_callback('/[₀-₉]+/u',static fn($m)=>
            '_'.strtr($m[0],array_flip(STEM_STUDIO_SUBSCRIPTS)),$key);
        $term='\^\d{1,3}\h*_(\d{1,3})\h*([A-Z][a-z]?)(?![a-zA-Z])';
        // Explanations can cite counterexamples. Only reject equation terms
        // or the compact answer to a missing term, never incidental prose.
        foreach (preg_split('/\R/u',$key) as $line) {
            if (str_contains($line,'→')) {
                $pattern='~(?|[→+]\h*(?:\{\})?\K'.$term.'|'.$term.'(?=\h*→))~u';
                preg_match_all($pattern,$line,$terms,PREG_SET_ORDER);
            } elseif ($fill && preg_match('~^\h*(?:\{\})?'.$term.'\h*(?:;\h*(?:alpha|beta)(?:\h+decay)?)?\.?\h*$~iuD',$line,$match)) {
                $terms=[$match];
            } else continue;
            foreach ($terms as $entry) {
                $symbol=$entry[2];
                $element=stemStudioLetteredElement($symbol);
                if ($element && $element['symbol']===$symbol && $element['number']!==(int)$entry[1]) return true;
            }
        }
    }
    return false;
}

// Two readers can agree on an incorrect symbol. Veto only a direct
// name-to-symbol contradiction. Formulas, ion or isotope notation,
// dropdowns, response names and unrelated columns do not identify this task.
function stemStudioElementSymbolConflict(array $rows): bool {
    $headers=$rows[0]??[];
    $names=preg_grep('/^\h*(?:name|element|element name|name of (?:the )?element)\h*$/iuD',$headers);
    $symbols=preg_grep('/^\h*(?:(?:chemical|atomic|element|elemental) )?symbol\h*$/iuD',$headers);
    if (count($names)!==1 || count($symbols)!==1) return false;
    $name=array_key_first($names);
    $symbol=array_key_first($symbols);
    if (strcasecmp(trim($headers[$name]),'name')===0 && strcasecmp(trim($headers[$symbol]),'symbol')===0) return false;
    foreach ($rows as $row) {
        $given=$row[$name]??null;
        $cell=$row[$symbol]??null;
        if (!is_string($given) || !is_array($cell) || isset($cell['options']) || isset($cell['grading']) ||
            !is_string($cell['answer']??null) || !preg_match('/^[a-z]{1,2}$/iD',trim($cell['answer']))) continue;
        $element=stemStudioLetteredElement(trim($given));
        if (!$element || strcasecmp(trim($given),$element['name'])!==0 || trim($cell['answer'])===$element['symbol']) continue;
        // Multiple printed names can be a bank of distractors.
        foreach ($row as $i=>$other) {
            if ($i===$name || !is_string($other)) continue;
            $entry=stemStudioLetteredElement(trim($other));
            if ($entry && strcasecmp(trim($other),$entry['name'])===0) continue 2;
        }
        return true;
    }
    return false;
}

function stemStudioIsotopeNeedsReview(array $item): bool {
    if (stemStudioDecayElementConflict($item)) return true;
    // Earlier saved runs may have a signed source table or its native form.
    if (($item['type']??null)==='essay' && isset($item['tableCells']) && ($table=stemStudioTableKeyed($item)))
        return stemStudioElementSymbolConflict(stemStudioTableFromAnswers($table,$item['tableCells']));
    if (($item['type']??null)!=='table') return false;
    if (stemStudioIsotopeNameBlanks($item)) return true;
    try { $cells=stemStudioTableAnswerCells($item); }
    catch (InvalidArgumentException $e) { return false; } // Other table validation runs in the compiler.
    $rows=$item['table']['rows'];
    if (stemStudioElementSymbolConflict($rows)) return true;
    foreach ($cells as $cell) {
        if (!empty(stemStudioIsotopeCell($cell)['review']) || stemStudioChargeAliasConflict($cell)) return true;
    }
    foreach (array_unique(array_column($cells,'row')) as $r) {
        if (stemStudioIsotopeRowConflict($rows[0],$rows[$r])) return true;
    }
    return false;
}

// Some tables print the element name, leaving only its mass suffix blank.
// The ordinary table parser sees a nonempty given cell and skips the response.
function stemStudioIsotopePrefix(string $label): ?array {
    if (!preg_match('/^([A-Za-z]{3,16})[-‐‑–]$/uD',$label,$m)) return null;
    $element=stemStudioLetteredElement($m[1]);
    return $element && strcasecmp($element['name'],$m[1])===0 ? $element : null;
}

function stemStudioIsotopeNameBlanks(array $item): bool {
    $rows=$item['table']['rows']??null;
    if (!is_array($rows) || !is_array($rows[0]??null)) return false;
    $header=array_map(static fn($s)=>is_string($s)?strtolower(trim($s)):'',$rows[0]);
    $index=array_search('element name',$header,true);
    if ($index===false || !in_array('isotope symbol',$header,true)) return false;
    foreach ($rows as $row) {
        if (is_string($row[$index]??null) && preg_match('/[-‐‑–]\h*(?:_{2,}|\[blank\])$/iuD',trim($row[$index]))) return true;
    }
    return false;
}

// Require the same complete set of columns and check each neutral atom
// against printed givens. Never infer a mass from a periodic-table average.
function stemStudioIsotopeNameRows(array $item): ?array {
    $rows=$item['table']['rows'];
    if (!preg_match('/\bcomplete (?:the |each )?element names?\b/i',$item['prompt']??'') ||
        count($rows[0])!==7 || 6*(count($rows)-1)>STEM_STUDIO_TABLE_MAX_CELLS) return null;
    $columns=array_map(static fn($v)=>is_string($v)?strtolower(trim($v)):'',$rows[0]);
    if (array_diff(['element name','neutrons','protons','electrons','mass number','atomic number','isotope symbol'],$columns)) return null;
    foreach ($rows as $i=>$row) {
        if (!$i) continue;
        if (!is_array($row) || count($row)!==count($columns)) return null;
        $byName=array_combine($columns,$row);
        if (!is_string($byName['element name']) || !preg_match('/^(.+?[-‐‑–])\h*(?:_{2,}|\[blank\])$/iuD',trim($byName['element name']),$m)
            || !($element=stemStudioIsotopePrefix($m[1])) || !is_string($byName['neutrons']) ||
            !preg_match('/^(?:0|[1-9]\d{0,2})$/D',$byName['neutrons'])) return null;
        $z=$element['number'];
        $mass=$z+(int)$byName['neutrons'];
        foreach (['protons'=>$z,'electrons'=>$z,'atomic number'=>$z,'mass number'=>$mass] as $field=>$value) {
            if (($byName[$field]['answer']??null)!==(string)$value) return null;
        }
        $symbol=$byName['isotope symbol']['answer']??null;
        if (!is_string($symbol) || !($key=stemStudioIsotopeKey($symbol)) || $key['element']!==$element ||
            $key['charge']!=='' || $key['mass']!==$mass) return null;
        $rows[$i][array_search('element name',$columns,true)]=['label'=>$m[1],'answer'=>(string)$mass];
    }
    return $rows;
}

function stemStudioRecoverIsotopeNames(array &$item): bool {
    if (empty($item['worksheetImport']) || !empty($item['approved']) || !stemStudioIsotopeNameBlanks($item)) return false;
    $rows=stemStudioIsotopeNameRows($item);
    if ($rows) $item['table']['rows']=$rows;
    unset($item['answerSeal'],$item['answerCheck'],$item['sourceCheck']);
    $warning=$rows ? _('Check the added mass-number blanks after each element name and how credit is shared across the table.') :
        _('Check the unfinished element names and isotope symbols. The missing answers could not be matched safely.');
    if (!str_contains($item['sourceWarning']??'',$warning)) $item['sourceWarning']=trim(($item['sourceWarning']??'').' '.$warning);
    return true;
}
