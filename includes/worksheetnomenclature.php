<?php
// Draft a stoichiometric name only for a single, explicitly molecular binary
// formula. Preserve case (CO and Co differ) and never use this as an approval.
function stemStudioMolecularName(string $prompt): ?string {
    $s=strtr(trim(str_replace('**','',$prompt)),['₀'=>'0','₁'=>'1','₂'=>'2','₃'=>'3','₄'=>'4',
        '₅'=>'5','₆'=>'6','₇'=>'7','₈'=>'8','₉'=>'9']);
    if (!preg_match('/^(?i:Name the following molecular compounds?)[:.]?\s+([A-Z][a-z]?)(10|[2-9])?([A-Z][a-z]?)(10|[2-9])?(?:\s*(?:\[blank\]|_{3,}))?$/uD',$s,$m)) return null;
    $first=['C'=>'carbon','N'=>'nitrogen','P'=>'phosphorus','S'=>'sulfur','Se'=>'selenium','Si'=>'silicon',
        'B'=>'boron','Cl'=>'chlorine','Br'=>'bromine','I'=>'iodine','O'=>'oxygen','H'=>'hydrogen'];
    $second=['O'=>'oxide','F'=>'fluoride','Cl'=>'chloride','Br'=>'bromide','I'=>'iodide','S'=>'sulfide','N'=>'nitride'];
    $prefix=['','mono','di','tri','tetra','penta','hexa','hepta','octa','nona','deca'];
    if (!isset($first[$m[1]],$second[$m[3]]) || $m[1]===$m[3]) return null;
    // Hydrogen halides and other conventional names depend on context.
    if ($m[1]==='H') return $m[2]==='2' && $m[3]==='O' && empty($m[4]) ? 'Dihydrogen monoxide (water)' : null;
    $left=$prefix[(int)$m[2]].$first[$m[1]];
    $right=$prefix[(int)($m[4]??1)];
    if ($m[3]==='O') $right=rtrim($right,'ao');
    return ucfirst($left).' '.$right.$second[$m[3]];
}

// Only the named acid itself, without concentration, reaction or other tasks.
// Derive subscripts by neutralizing the standard anion with H+.
function stemStudioAcidFormula(string $prompt): ?string {
    $s=trim(str_replace('**','',$prompt));
    if (!preg_match('/^write the formulas? (?:of|for) (?:the following )?acids?(?: and bases)?[:.]?\s+([a-z]+) acid(?:\s*(?:\[blank\]|_{3,}))?$/iD',
        preg_replace('/\s+/u',' ',$s),$m)) return null;
    $anion=[
        'nitrous'=>[1,'NO₂'],'nitric'=>[1,'NO₃'],'sulfurous'=>[2,'SO₃'],'sulfuric'=>[2,'SO₄'],
        'hydrochloric'=>[1,'Cl'],'hydrobromic'=>[1,'Br'],'hydroiodic'=>[1,'I'],'hydrofluoric'=>[1,'F'],
        'carbonic'=>[2,'CO₃'],'phosphoric'=>[3,'PO₄'],'perchloric'=>[1,'ClO₄'],'chloric'=>[1,'ClO₃'],
        'chlorous'=>[1,'ClO₂'],'hypochlorous'=>[1,'ClO'],
    ][strtolower($m[1])]??null;
    return $anion ? 'H'.[1=>'',2=>'₂',3=>'₃'][$anion[0]].$anion[1] : null;
}
