<?php
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/stemstudioformulamass.php';
function massAssert($ok) {if (!$ok) throw new RuntimeException('Mass check failed');}
foreach (['Na₂SO₃'=>126.04,'Ca3(PO4)2'=>310.17,'Mg(OH)2'=>58.32,'H2O'=>18.02] as $formula=>$value) {
    massAssert(abs(stemStudioFormulaMass($formula)-$value)<0.01);
}
foreach (['','H00','Cl-','unknown','Xx','()','2Na','H2(O','((H)))','H2O.','C100','H0'] as $formula)
    massAssert(stemStudioFormulaMass($formula)===null);
$prompt="Calculate molar mass\n17 | Na₂SO₃ | ___ | ___ | ___";
$key='Ionic compound; sodium sulfite; 125.94 g/mol.';
massAssert(stemStudioMassRowAnswer($prompt,$key)==='Ionic compound; sodium sulfite; 126.04 g/mol.');
foreach (['given values','show all work','round to nearest tenth'] as $prefix)
    massAssert(stemStudioMassRowAnswer("$prefix $prompt",$key)===$key);
echo "Molar mass checks passed\n";
$elements="Complete the table\nElement | Atomic number | Mass | Protons | Neutrons | Electrons\n___ | 4 | ___ | ___ | ___ | ___\n___ | 11 | ___ | ___ | ___ | ___";
$transposed="Assuming neutral atoms:\nElement | Atomic number | Mass number | Protons | Neutrons | Electrons\nBe | 4 | 9 | 4 | 4 | 5\nNa | 11 | 23 | 11 | 11 | 12";
$fixed=str_replace(['4 | 4 | 5','11 | 11 | 12'],['4 | 5 | 4','11 | 12 | 11'],$transposed);
massAssert(stemStudioMassRowAnswer($elements,$transposed)===$fixed);
massAssert(stemStudioMassRowAnswer($elements,$fixed)===$fixed);
foreach ([$elements.' ions',str_replace('___ | 4','Be | 4',$elements),str_replace('11','12',$elements)] as $other)
    massAssert(stemStudioMassRowAnswer($other,$transposed)===$transposed);
foreach ([str_replace('neutral','charged',$transposed),str_replace('Mass number','Average mass',$transposed),
    str_replace('4 | 4 | 5','4 | 1 | 6',$transposed)] as $other)
    massAssert(stemStudioMassRowAnswer($elements,$other)===$other);
