<?php
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/quickassessmentquestions.php';
require_once __DIR__.'/../includes/worksheettable.php';
function tableCheck(bool $result) {
    if (!$result) throw new RuntimeException('Worksheet table regression');
}
$table="Name | Symbol | Mass\nIron | Fe | ___\nLead | Pb | 208";
$html=stemStudioWorksheetTableText("Fill in:\n$table\nEnd");
tableCheck(substr_count($html,'<td>')===6 && substr_count($html,'<th ')===3 && str_contains($html,'<td>___</td>'));
tableCheck(str_contains($html,'</table></div><br>'."\nEnd"));
foreach (["Units | x\n1 | a\n2 | b | c","x | y\n1 | 2\n2 | 3","Name | Symbol\nA | B","Name | Symbol\nA | B\nx | y = z"] as $s)
    tableCheck(!str_contains(stemStudioWorksheetTableText($s),'<table'));
tableCheck(!str_contains(stemStudioWorksheetTableText(str_replace('Lead','<script>',$table)),'<script>'));
echo "Table display checks passed\n";
require_once __DIR__.'/../includes/stemstudioverify.php';
$prompt="Complete the following chart\n$table";
$question=['worksheetImport'=>true,'type'=>'essay','prompt'=>$prompt,'referenceKey'=>'56,208'];
tableCheck(stemStudioMissingTable($prompt));
tableCheck(stemStudioVerification($question)===null);
tableCheck(stemStudioMissingTable('Isotope: Mg-24 Percent abundance: 78.7%'));
tableCheck(!stemStudioMissingTable('Evaluate |x| when x = -3.'));
$compiled=buildQuickAssessmentQuestion(['prompt'=>$prompt,'type'=>'essay','worksheetTable'=>true],true);
tableCheck(str_contains($compiled['text'],'<table') && substr_count($compiled['text'],'$answerbox')===1);
$ordinary=buildQuickAssessmentQuestion(['prompt'=>$prompt,'type'=>'essay'],true);
tableCheck(!str_contains($ordinary['text'],'<table'));
echo "Imported-only question compiler and source gates passed\n";
tableCheck(!stemStudioMissingTable('Evaluate | x | when x = ___'));
$short="Which sink? | Which float?\n___ | ___";
tableCheck(substr_count(stemStudioWorksheetTableText($short),'<td>')===2);
tableCheck(!str_contains(stemStudioWorksheetTableText("x | y\n___ | ___"),'<table'));
tableCheck(!str_contains(stemStudioWorksheetTableText("Mass | Time\n___ | 3"),'<table'));
