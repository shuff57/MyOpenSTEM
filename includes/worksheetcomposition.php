<?php
// One checked essay cannot attest to each formula, mass and percentage blank.
function stemStudioCompositionNeedsReview(array $q): bool {
    $prompt=$q['prompt']??null;
    return !empty($q['worksheetImport']) && ($q['type']??'')==='essay' && is_string($prompt) &&
        preg_match('/(?:%|\bpercent)\h*composition\b/iu',$prompt) &&
        preg_match('/\b(?:formula|molar\h+mass|mass\h+of\h+[a-z]{1,2})\h*(?:_{2,}|\[blank\])/iu',$prompt) &&
        preg_match_all('/_{2,}|\[blank\]/iu',$prompt)>=2;
}

// Cross-check the supplied formula, never fill one in from the name. Restrict
// this to familiar salts with an unambiguous charge on both ions.
function stemStudioSaltIons(): array {
    $cations=[
        'ammonium'=>['NH4',1],'sodium'=>['Na',1],'potassium'=>['K',1],'lithium'=>['Li',1],
        'magnesium'=>['Mg',2],'calcium'=>['Ca',2],'zinc'=>['Zn',2],'aluminum'=>['Al',3],
        'iron(ii)'=>['Fe',2],'iron(iii)'=>['Fe',3],'copper(i)'=>['Cu',1],'copper(ii)'=>['Cu',2],
    ];
    $anions=[
        'fluoride'=>['F',1],'chloride'=>['Cl',1],'bromide'=>['Br',1],'iodide'=>['I',1],
        'oxide'=>['O',2],'sulfide'=>['S',2],'sulfite'=>['SO3',2],'sulfate'=>['SO4',2],
        'nitrate'=>['NO3',1],'nitrite'=>['NO2',1],'hydroxide'=>['OH',1],'acetate'=>['C2H3O2',1],
        'carbonate'=>['CO3',2],'phosphate'=>['PO4',3],
    ];
    return [$cations,$anions];
}

function stemStudioNeutralSalt(array $cation,array $anion): string {
    $ion=static fn(string $s,int $n)=>$n===1?$s:(preg_match('/^[A-Z][a-z]?$/D',$s)?$s:'('.$s.')').$n;
    $gcd=stemStudioGcd($cation[1],$anion[1]);
    return $ion($cation[0],intdiv($anion[1],$gcd)).$ion($anion[0],intdiv($cation[1],$gcd));
}

function stemStudioCompositionSalt(string $name,string $formula): bool {
    $name=preg_replace('/\h*\(/','(',strtolower(preg_replace('/\h+/u',' ',trim($name))));
    if (!preg_match('/^([a-z]+(?:\(i{1,3}\))?) ([a-z]+)$/D',$name,$m)) return false;
    [$cations,$anions]=stemStudioSaltIons();
    if (!isset($cations[$m[1]],$anions[$m[2]])) return false;
    return stemStudioPlainProblem($formula)===stemStudioNeutralSalt($cations[$m[1]],$anions[$m[2]]);
}

// Parse only a complete worked key. Match labels in the printed order and
// check every intermediate value against the worksheet's stated precision.
function stemStudioCompositionTable(string $prompt,string $reference): ?array {
    $lines=static fn($s)=>array_map('trim',preg_split('/\R/u',trim($s)));
    $source=$lines($prompt);
    $key=$lines($reference);
    $n=count($source)-2;
    if ($n<2 || $n>12 || count($key)!==$n+5 ||
        !preg_match('/^(?:Determine|Calculate|Find) the (?:%|percent) composition of (?:all elements in (?:these compounds|this compound)|each element in (?:these compounds|this compound))[.!] (Show (?:all |your )?work[.!]?)$/iD',$source[0],$directions) ||
        !preg_match('/^Formula:\h*([A-Za-z0-9()₀-₉]+)$/uD',$key[0],$formula) ||
        !stemStudioCompositionSalt($source[1],$formula[1]) ||
        stemStudioTableCellKind(['answer'=>$formula[1],'header'=>'Response'])['kind']!=='formula' ||
        !preg_match('~^Using atomic masses (.+) g/mol:$~D',$key[1],$weights) ||
        !preg_match('/^Masses per mole: (.+)\.$/D',$key[2],$masses) ||
        !preg_match('~^Molar mass = (.+) = (\d{1,6}(?:\.\d{1,6})?) g/mol\.$~D',$key[3],$molar) ||
        !preg_match('~^% element = \(element mass (?:÷|/) molar mass\) (?:×|\*) 100:$~uD',$key[4])) return null;
    $atoms=stemStudioFormulaComposition($formula[1])['atoms']??[];
    $weights=preg_split('/,\h+|\h+and\h+/u',$weights[1]);
    $masses=preg_split('/;\h+/u',$masses[1]);
    $terms=preg_split('/\h*\+\h*/u',$molar[1]);
    if (count($atoms)!==$n || count($weights)!==$n || count($masses)!==$n || count($terms)!==$n ||
        (float)$molar[2]<=0) return null;
    $rows=[['Quantity','Response']];
    $sum=0;
    $decimal='\d{1,6}(?:\.\d{1,6})?';
    $places=static fn($s)=>strlen(explode('.',$s,2)[1]??'');
    for ($i=0;$i<$n;$i++) {
        $line=$source[$i+2];
        if ($i<2) {
            $label=$i===0?'Formula':'Molar mass';
            if (!preg_match('/^'.$label.'\h+_{2,}\h+(.+)$/uD',$line,$prefix)) return null;
            $line=$prefix[1];
            $rows[]=[$label,['answer'=>$i===0?$formula[1]:$molar[2].' g/mol']];
        }
        if (!preg_match('/^Mass of ([A-Z][a-z]?)\h+_{2,}\h+%\1\h+_{2,}$/uD',$line,$slot)) return null;
        $symbol=$slot[1];
        $count=$atoms[$symbol]??0;
        unset($atoms[$symbol]);
        if (!$count || !preg_match('/^'.$symbol.' = ('.$decimal.')$/D',$weights[$i],$weight) ||
            round(stemStudioFormulaMass($symbol),$places($weight[1]))!==(float)$weight[1]) return null;
        $factor=$count===1?'':preg_quote($count.'('.$weight[1].') = ','/');
        if (!preg_match('/^'.$symbol.' = '.$factor.'('.$decimal.') g$/D',$masses[$i],$mass) ||
            abs($count*(float)$weight[1]-(float)$mass[1])>1e-8 || $terms[$i]!==$mass[1]) return null;
        $sum+=(float)$mass[1];
        if (!preg_match('~^%'.$symbol.' = \(('.$decimal.') (?:÷|/) ('.$decimal.')\) (?:×|\*) 100 = ('.$decimal.')%$~uD',$key[5+$i],$pct) ||
            $pct[1]!==$mass[1] || $pct[2]!==$molar[2] ||
            round(100*(float)$mass[1]/(float)$molar[2],$places($pct[3]))!==(float)$pct[3]) return null;
        $rows[]=['Mass of '.$symbol,['answer'=>$mass[1].' g']];
        $rows[]=['%'.$symbol,['answer'=>$pct[3].'%']];
    }
    if (abs($sum-(float)$molar[2])>1e-8) return null;
    // A prose cell gives students a separate written response. Keep the
    // method and the complete worked key private for manual grading.
    $rows[]=[$directions[1],['answer'=>rtrim($key[4],':')]];
    return ['prompt'=>$source[0]."\n".$source[1],'rows'=>$rows];
}

function stemStudioRecoverComposition(array &$q): void {
    if (!stemStudioCompositionNeedsReview($q) || !empty($q['approved'])) return;
    $table=null;
    if (is_int($q['points']??null) && $q['points']>=1 && $q['points']<=9998 &&
        is_string($q['referenceKey']??null) && empty($q['parts']) && empty($q['variants']) &&
        !array_intersect(array_keys($q),['rubric','table','tableCells','bestOf','pin','tolerance','sigfigs']) &&
        !preg_grep('/^(?:correct|wrong)\d*$/D',array_keys($q))) {
        $table=stemStudioCompositionTable($q['prompt'],$q['referenceKey']);
    }
    if ($table) {
        $q['type']='table';
        $q['prompt']=$table['prompt'];
        $q['table']=['rows'=>$table['rows']];
        unset($q['sourceCheck']);
        $notice=_('Check the formula, atomic masses, rounding and credit for each response. Grade the written work separately.');
    } else {
        $notice=_('Check the composition blanks, formula and worked values against the source. This question still needs individual responses.');
    }
    unset($q['answerSeal'],$q['answerCheck']);
    if (!str_contains($q['sourceWarning']??'',$notice))
        $q['sourceWarning']=trim(($q['sourceWarning']??'').' '.$notice);
    stemStudioUpdateVerification($q);
}
