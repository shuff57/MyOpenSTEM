<?php
// Abridged standard atomic weights from https://www.ciaaw.org/abridged-atomic-weights.htm
// Only neutral formulas with explicit element symbols and small integer subscripts.
function stemStudioFormulaMass(string $formula): ?float {
    static $weights=[
        'H'=>1.008,'He'=>4.0026,'Li'=>6.94,'Be'=>9.0122,'B'=>10.81,'C'=>12.011,
        'N'=>14.007,'O'=>15.999,'F'=>18.998,'Ne'=>20.18,'Na'=>22.99,'Mg'=>24.305,
        'Al'=>26.982,'Si'=>28.085,'P'=>30.974,'S'=>32.06,'Cl'=>35.45,'Ar'=>39.95,
        'K'=>39.098,'Ca'=>40.078,'Sc'=>44.956,'Ti'=>47.867,'V'=>50.942,'Cr'=>51.996,
        'Mn'=>54.938,'Fe'=>55.845,'Co'=>58.933,'Ni'=>58.693,'Cu'=>63.546,'Zn'=>65.38,
        'Ga'=>69.723,'Ge'=>72.63,'As'=>74.922,'Se'=>78.971,'Br'=>79.904,'Kr'=>83.798,
        'Rb'=>85.468,'Sr'=>87.62,'Y'=>88.906,'Zr'=>91.222,'Nb'=>92.906,'Mo'=>95.95,
        'Ru'=>101.07,'Rh'=>102.91,'Pd'=>106.42,'Ag'=>107.87,'Cd'=>112.41,'In'=>114.82,
        'Sn'=>118.71,'Sb'=>121.76,'Te'=>127.6,'I'=>126.9,'Xe'=>131.29,'Cs'=>132.91,
        'Ba'=>137.33,'La'=>138.91,'Ce'=>140.12,'Pr'=>140.91,'Nd'=>144.24,'Sm'=>150.36,
        'Eu'=>151.96,'Gd'=>157.25,'Tb'=>158.93,'Dy'=>162.5,'Ho'=>164.93,'Er'=>167.26,
        'Tm'=>168.93,'Yb'=>173.05,'Lu'=>174.97,'Hf'=>178.49,'Ta'=>180.95,'W'=>183.84,
        'Re'=>186.21,'Os'=>190.23,'Ir'=>192.22,'Pt'=>195.08,'Au'=>196.97,'Hg'=>200.59,
        'Tl'=>204.38,'Pb'=>207.2,'Bi'=>208.98,'Th'=>232.04,'Pa'=>231.04,'U'=>238.03,
    ];
    if (strlen($formula)>150) return null;
    $formula=strtr($formula,array_combine(preg_split('//u','₀₁₂₃₄₅₆₇₈₉',-1,PREG_SPLIT_NO_EMPTY),range(0,9)));
    $stack=[0.0];
    while ($formula!=='') {
        if (!preg_match('/^([A-Z][a-z]?|[()])([1-9]\d?)?/',$formula,$m)) return null;
        $formula=substr($formula,strlen($m[0]));
        if ($m[1]==='(') {
            if (isset($m[2]) || count($stack)>3) return null;
            $stack[]=0.0;
            continue;
        }
        if ($m[1]===')') {
            if (count($stack)<2 || !($mass=array_pop($stack))) return null;
        } else {
            $mass=$weights[$m[1]]??null;
            if (!$mass) return null;
        }
        $stack[count($stack)-1]+=$mass*($m[2]??1);
    }
    return count($stack)===1 && $stack[0]>0 ? $stack[0] : null;
}

// Correct only generated, single-row naming keys before independent verification.
// Never rewrite a teacher key or a worked solution based on a different table.
function stemStudioMassRowAnswer(string $prompt,string $answer): string {
    $answer=stemStudioNeutralCounts($prompt,$answer);
    if (!preg_match('/molar mass/i',$prompt) ||
        preg_match('/\d\.\d|round|significant|using|provided|given|show|periodic table/i',$prompt) ||
        !preg_match('/(?:^|\n)\h*\d+\h*\|\h*([A-Z][A-Za-z0-9₀-₉()]+)\h*\|(?:\h*_+\h*\|){2}\h*_+\h*$/uD',$prompt,$m) ||
        !preg_match('~^((?:ionic|covalent)(?: compound)?;\h*[^;=\n]+;\h*)\d+(?:\.\d+)?(\h*g/mol\.?)$~iD',$answer,$parts)) return $answer;
    $mass=stemStudioFormulaMass($m[1]);
    return $mass===null ? $answer : $parts[1].number_format($mass,2,'.','').$parts[2];
}

// Repair only an unambiguous swap of two computed values. Do not infer an
// isotope from average mass or rewrite supplied neutron/electron counts.
function stemStudioNeutralCounts(string $prompt,string $answer): string {
    if (!preg_match('/\bneutral atoms?\b/i',$answer) ||
        preg_match('/\b(?:ions?|charged|charge|cations?|anions?)\b/i',$prompt) ||
        !preg_match('/\batomic number\b/i',$prompt)) return $answer;
    $rows=static function ($line) {
        return array_map('trim',explode('|',trim($line," \t|")));
    };
    $source=[];
    $columns=null;
    foreach (preg_split('/\R/u',$prompt) as $line) {
        if (!str_contains($line,'|')) continue;
        $cells=$rows($line);
        if (!$columns) {
            $columns=array_map('strtolower',$cells);
            $z=array_search('atomic number',$columns,true);
            if ($z===false || !in_array('neutrons',$columns,true) || !in_array('electrons',$columns,true)) return $answer;
            continue;
        }
        if (count($cells)!==count($columns) || !ctype_digit($cells[$z])) return $answer;
        foreach ($cells as $j=>$value) {
            if ($j!==$z && !preg_match('/^(?:|_+|\[blank\]|blank)$/iD',$value)) return $answer;
        }
        $source[]=(int)$cells[$z];
    }
    if (!$source || count(array_unique($source))!==count($source)) return $answer;
    $lines=preg_split('/(\R)/u',$answer,-1,PREG_SPLIT_DELIM_CAPTURE);
    $header=null;
    $seen=[];
    foreach ($lines as &$line) {
        if (!str_contains($line,'|')) continue;
        $cells=$rows($line);
        if (!$header) {
            $header=array_map('strtolower',$cells);
            $indexes=[];
            foreach (['atomic number','mass number','protons','neutrons','electrons'] as $label) {
                $index=array_search($label,$header,true);
                if ($index===false || count(array_keys($header,$label,true))!==1) return $answer;
                $indexes[]=$index;
            }
            continue;
        }
        if (preg_match('/^[| :-]+$/D',$line)) continue;
        if (count($cells)!==count($header)) return $answer;
        foreach ($indexes as $j) if (!preg_match('/^[0-9]{1,3}$/D',$cells[$j])) return $answer;
        [$number,$mass,$protons,$neutrons,$electrons]=array_map(fn($j)=>(int)$cells[$j],$indexes);
        if ($number!==$protons || $number<1 || $number>118 || $mass<$number) return $answer;
        $seen[]=$number;
        if ($neutrons===$mass-$number && $electrons===$number) continue;
        if ($neutrons!==$number || $electrons!==$mass-$number) return $answer;
        $cells[$indexes[3]]=(string)($mass-$number);
        $cells[$indexes[4]]=(string)$number;
        $line=(str_starts_with(trim($line),'|')?'| ':'').implode(' | ',$cells).(str_ends_with(trim($line),'|')?' |':'');
    }
    return $seen===$source ? implode('',$lines) : $answer;
}
