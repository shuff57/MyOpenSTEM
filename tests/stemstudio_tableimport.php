<?php
// Offline import contract: response tables become graded table questions only
// with an exact cell list, and verification survives only for unedited cells.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioindependent.php';
class StemStudioModelRetry extends RuntimeException { public bool $throttled=true; }
function stemStudioModelSettings(): array { return ['document'=>['draft'=>['provider'=>'ollama']]]; }
function stemStudioModel($instruction,$content,$task,$schema,$images): array { global $reply; return $reply($content['questions']); }
function tableImport(bool $ok,string $label): void { if (!$ok) throw new Exception('Table import check failed: '.$label); }
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('s',32)];
$prompt='Nomenclature. Names and Charges of Monatomic Ions (excluding those derived from transition and post transition elements):
Name of ion | Metallic ion or non-metallic ion | Formula
a. magnesium ion | ___ | ___
b. potassium ion | ___ | ___
c. iodide | ___ | ___
d. oxide | ___ | ___
e. calcium ion | ___ | ___
f. phosphide | ___ | ___
g. chloride | ___ | ___
h. selenide | ___ | ___
i. lithium ion | ___ | ___
j. ___ | ___ | Br⁻
k. ___ | ___ | Ba²⁺
l. ___ | ___ | N³⁻
m. ___ | ___ | Sr²⁺
n. ___ | ___ | Li⁺
o. ___ | ___ | S²⁻
p. ___ | ___ | O²⁻
q. ___ | ___ | Cs⁺
r. ___ | ___ | H⁻
s. ___ | ___ | Rb⁺';
$cells=["Metallic ion", "Mg2+", "Metallic ion", "K+", "Non-metallic ion", "I-", "Non-metallic ion", "O2-", "Metallic ion", "Ca2+", "Non-metallic ion", "P3-", "Non-metallic ion", "Cl-", "Non-metallic ion", "Se2-", "Metallic ion", "Li+", "bromide", "non-metallic", "barium ion", "metallic", "nitride", "non-metallic", "strontium ion", "metallic", "lithium ion", "metallic", "sulfide", "non-metallic", "oxide", "non-metallic", "cesium ion", "metallic", "hydride", "non-metallic", "rubidium ion", "metallic"];
$item=['type'=>'essay','worksheetImport'=>true,'prompt'=>$prompt,'points'=>1,'title'=>'Page 1 · I'];
$table=stemStudioPromptTable($prompt);
tableImport($table!==null && count($table['blanks'])===38 && count($table['rows'])===20, 'finds all 38 blanks including labeled cells');
tableImport(str_starts_with($table['directions'],'Nomenclature.') && !str_contains($table['directions'],'|'), 'directions exclude the table');
$sent=null;
$reply=function($batch) use (&$sent,$cells) { $sent=$batch; return ['keys'=>[['index'=>0,'type'=>'table','answer'=>json_encode($cells)]]]; };
$draft=['questions'=>[$item],'reviewNotes'=>''];
stemStudioCompleteKeys($draft);
tableImport(($sent[0]['tableBlanks']??null)===38, 'key request states the blank count');
$keyed=$draft['questions'][0];
tableImport($keyed['type']==='essay' && $keyed['tableCells']===$cells && str_contains($keyed['referenceKey'],'magnesium ion → Metallic ion or non-metallic ion: Metallic ion; Formula: Mg2+'), 'cells and row reference stored');
// Verified with these exact cells: converts and keeps verification.
$sealed=$keyed; stemStudioRecordCheck($sealed,'blind');
tableImport(stemStudioVerification($sealed)!==null, 'essay form verifies');
$d=['questions'=>[$sealed]]; stemStudioApplyTableKeys($d); $t=$d['questions'][0];
tableImport($t['type']==='table' && $t['points']===38 && !isset($t['referenceKey']) && !isset($t['tableCells']), 'converted to a table question');
tableImport($t['answerVerified']===true && ($t['answerCheck']??'')==='blind' && stemStudioVerification($t)!==null, 'verification carried to the table');
tableImport($t['table']['rows'][1][1]===['answer'=>'Metallic ion','options'=>['Metallic ion','non-metallic ion']], 'header choices become a dropdown');
tableImport($t['table']['rows'][3][1]['answer']==='non-metallic ion', 'answer mapped onto the printed option');
tableImport($t['table']['rows'][10][0]===['answer'=>'bromide','label'=>'j.'], 'labeled blank keeps its label');
tableImport($t['table']['rows'][10][2]==='Br⁻' && $t['table']['rows'][1][0]==='a. magnesium ion', 'given cells unchanged');
tableImport(count(stemStudioTableAnswerCells($t))===38, 'compiler accepts all 38 cells');
$t['table']['rows'][1][2]['answer']='Mg+';
tableImport(stemStudioVerification($t)===null, 'editing a cell invalidates the seal');
// A teacher edit to the reference before conversion blocks it.
$edited=$sealed; $edited['referenceKey'].=' (edited)';
$d=['questions'=>[$edited]]; stemStudioApplyTableKeys($d);
tableImport($d['questions'][0]['type']==='essay' && !isset($d['questions'][0]['tableCells']), 'edited reference stays an essay');
// Unverified items convert but stay unverified.
$d=['questions'=>[$keyed]]; stemStudioApplyTableKeys($d);
tableImport($d['questions'][0]['type']==='table' && empty($d['questions'][0]['answerVerified']), 'unverified table stays unverified');
// A wrong cell count keeps a readable key and no table.
$reply=fn($batch)=>['keys'=>[['index'=>0,'type'=>'table','answer'=>json_encode(array_slice($cells,0,30))]]];
$draft=['questions'=>[$item],'reviewNotes'=>''];
stemStudioCompleteKeys($draft);
tableImport(!isset($draft['questions'][0]['tableCells']) && str_contains($draft['questions'][0]['referenceKey'],'Mg2+'), 'wrong count falls back to a readable key');
tableImport(stemStudioPromptTable("A | B\nx | y")===null && stemStudioPromptTable("A | B\n___ | y")===null, 'needs two blank cells');
// Model-listed spellings survive only when the formula is the same species.
$small=['rows'=>[['Ion','Formula'],['acetate','___'],['nitrate','___']],'blanks'=>[[1,1],[2,1]],'directions'=>''];
$rows=stemStudioTableFromAnswers($small,[['answer'=>'C2H3O2-','accept'=>['CH3COO-','C2H3O2','NO3-']],['answer'=>'NO3-','accept'=>['NO2-']]]);
tableImport($rows[1][1]===['answer'=>'C2H3O2-','accept'=>['CH3COO-']] && $rows[2][1]===['answer'=>'NO3-'], 'only equivalent formulas kept');
$grid=stemStudioPromptTable("Write formulas.\n | zinc | iron (II)\nchloride | ZnCl₂ | ___\noxide | ___ | ___");
tableImport($grid!==null && $grid['blanks']===[[1,2],[2,1],[2,2]] && $grid['rows'][0][0]==='', 'grid with an empty corner header');
tableImport(stemStudioPromptTable("A | ___\nx | ___\ny | ___")===null, 'a blank header is not a response table');
// Cells may arrive as {answer, accept} objects (confirm-15 regression crash on 844).
$objCells=array_map(fn($c)=>['answer'=>' '.$c.' ','accept'=>[]],$cells);
$reply=fn($batch)=>['keys'=>[['index'=>0,'type'=>'table','answer'=>json_encode($objCells)]]];
$draft=['questions'=>[$item],'reviewNotes'=>''];
stemStudioCompleteKeys($draft);
$keyedObj=$draft['questions'][0];
tableImport(is_array($keyedObj['tableCells']??null) && str_contains($keyedObj['referenceKey'],'Formula: Mg2+') && stemStudioTableKeyed($keyedObj)!==null, 'object cells keep a matching reference');
$d=['questions'=>[$keyedObj]]; stemStudioApplyTableKeys($d);
tableImport($d['questions'][0]['type']==='table' && $d['questions'][0]['table']['rows'][1][2]['answer']==='Mg2+', 'object cells convert');
// Corner header transcribed as ___ (confirm-15 page 843) is still a table.
$corner=stemStudioPromptTable("___ | Name of Cation | Formula of Cation\n1 | Calcium ion | ___\n2 | ___ | Na¹⁺");
tableImport($corner!==null && $corner['blanks']===[[1,2],[2,1]], 'corner ___ header');
// "Complete the following table" directions do not block a sealed native table (841).
$ions=['type'=>'essay','worksheetImport'=>true,'points'=>1,'prompt'=>"Complete the following table.\nIon Symbol | Protons | Charge\nS²⁻ | ___ | ___\nK⁺ | ___ | ___"];
$ions['tableCells']=['16','2-','19','1+'];
$ions['referenceKey']=stemStudioTableReference(stemStudioPromptTable($ions['prompt']),$ions['tableCells']);
stemStudioRecordCheck($ions,'blind');
$d=['questions'=>[$ions]]; stemStudioApplyTableKeys($d);
tableImport($d['questions'][0]['type']==='table' && $d['questions'][0]['verified']===true, 'native table with complete-the-table directions verifies');
// Hedged cell keys (842) convert for review but are never approved.
$hedge=$ions; $hedge['tableCells']=['16','2-','19','1+ if potassium ion is assumed'];
$hedge['referenceKey']=stemStudioTableReference(stemStudioPromptTable($hedge['prompt']),$hedge['tableCells']);
unset($hedge['answerSeal'],$hedge['answerCheck']); stemStudioRecordCheck($hedge,'blind');
$d=['questions'=>[$hedge]]; stemStudioApplyTableKeys($d);
tableImport($d['questions'][0]['type']==='table' && empty($d['questions'][0]['verified']) && str_contains($d['questions'][0]['sourceWarning'],'conditions'), 'hedged cells held');
// A shared data table repeated as context (confirm-16 page 862) stays context;
// only directions that ask to fill the table make graded cells.
tableImport(stemStudioTableIsTask(['directions'=>"Chemistry: Ions and Subatomic Particles. Complete the following table."]), 'task directions 0');
tableImport(stemStudioTableIsTask(['directions'=>"Use your periodic table to help you fill in the chart below:"]), 'task directions 1');
tableImport(stemStudioTableIsTask(['directions'=>"Write chemical formulas for the compounds in each box. The names are found by\nfinding the intersection between the cations and anions. Example: The first box is the\nintersection between the “zinc” cation and the “chloride” anion, so you should write\n“ZnCl₂”, as shown."]), 'task directions 2');
tableImport(stemStudioTableIsTask(['directions'=>"Complete the following table by writing the name of the cell part or organelle in the right hand column that matches the structure/function in the left hand column. A cell part may be used more than once."]), 'task directions 3');
tableImport(stemStudioTableIsTask(['directions'=>"Procedure\n\nCalculate the density of samples 1-5 and place the value in the “density” column of the data table\nbelow."]), 'task directions 4');
tableImport(stemStudioTableIsTask(['directions'=>"Names and Charges of Monatomic Ions (excluding those derived from transition and post transition elements):"]), 'task directions 5');
tableImport(stemStudioTableIsTask(['directions'=>""]), 'task directions 6');
tableImport(!stemStudioTableIsTask(['directions'=>"Procedure\n\nUse the data table below and the attached graph paper to plot the mass and volume of the 5\nsamples of the minerals galena below. Note: the resulting line you plot is the minerals density!"]), 'context directions 0');
tableImport(!stemStudioTableIsTask(['directions'=>"Questions\n\nAnswer the questions below.\n\nUse the completed graph to determine how much mass a sample of galena would have if its\nvolume was 75 cm³"]), 'context directions 1');
tableImport(!stemStudioTableIsTask(['directions'=>"Questions\n\nAnswer the questions below.\n\nUse the completed graph to determine how much volume a sample of galena would have if it’s\nmass was 300 g."]), 'context directions 2');
tableImport(!stemStudioTableIsTask(['directions'=>"Questions\n\nAnswer the questions below.\n\nDescribe the relationship between mass and volume shown by the graph."]), 'context directions 3');
tableImport(!stemStudioTableIsTask(['directions'=>"Questions\n\nAnswer the questions below.\n\nHow does the density of Sample 2 compare to that of Sample 4?"]), 'context directions 4');
tableImport(!stemStudioTableIsTask(['directions'=>"Questions\n\nAnswer the questions below.\n\nHow did the density of the largest sample (5) compare to the smallest sample (1)?"]), 'context directions 5');
tableImport(!stemStudioTableIsTask(['directions'=>"Questions\n\nAnswer the questions below.\n\nWhat is the effect of sample size on the density of a material?"]), 'context directions 6');
tableImport(!stemStudioTableIsTask(['directions'=>"Questions\n\nAnswer the questions below.\n\nDescribe the trick you were taught on how to change around the density formula to solve for\ndifferent parts of it."]), 'context directions 7');
// Blank cells under ↓ continue the arrow (confirm-16 page 862) and are not graded.
$arrow=stemStudioPromptTable("Calculate the density and place it in the density column.\nSample | Size | Density\n1 | small | ___\n2 | ↓ | ___\n3 |  | ___\n4 |  | ___\n5 | large | ___");
tableImport($arrow!==null && array_column($arrow['blanks'],1)===[2,2,2,2,2], 'cells under an arrow are not answers');

// Split organelle rows (confirm-16 regression, page 861) join into one table.
$split=json_decode('[{"type": "essay", "prompt": "Complete the following table by writing the name of the cell part or organelle in the right hand\\ncolumn that matches the structure/function in the left hand column. A cell part **may** be used more\\nthan once.\\n\\n**Structure/Function** | **Cell Part**\\nStores material within the cell | [blank]", "points": 1, "worksheetImport": true, "sourcePage": 1, "title": "Page 1 · 1", "referenceKey": "Vacuole"}, {"type": "essay", "prompt": "Complete the following table by writing the name of the cell part or organelle in the right hand\\ncolumn that matches the structure/function in the left hand column. A cell part **may** be used more\\nthan once.\\n\\n**Structure/Function** | **Cell Part**\\nClosely stacked, flattened sacs (plants only) | [blank]", "points": 1, "worksheetImport": true, "sourcePage": 1, "title": "Page 1 · 2", "referenceKey": "Grana (stacks of thylakoids in chloroplasts)"}, {"type": "essay", "prompt": "Complete the following table by writing the name of the cell part or organelle in the right hand\\ncolumn that matches the structure/function in the left hand column. A cell part **may** be used more\\nthan once.\\n\\n**Structure/Function** | **Cell Part**\\nThe sites of protein synthesis | [blank]", "points": 1, "worksheetImport": true, "sourcePage": 1, "title": "Page 1 · 3", "referenceKey": "Ribosomes"}, {"type": "essay", "prompt": "Complete the following table by writing the name of the cell part or organelle in the right hand\\ncolumn that matches the structure/function in the left hand column. A cell part **may** be used more\\nthan once.\\n\\n**Structure/Function** | **Cell Part**\\nTransports materials within the cell | [blank]", "points": 1, "worksheetImport": true, "sourcePage": 1, "title": "Page 1 · 4", "referenceKey": "Endoplasmic reticulum"}, {"type": "essay", "prompt": "Complete the following table by writing the name of the cell part or organelle in the right hand\\ncolumn that matches the structure/function in the left hand column. A cell part **may** be used more\\nthan once.\\n\\n**Structure/Function** | **Cell Part**\\nThe region inside the cell except for the nucleus | [blank]", "points": 1, "worksheetImport": true, "sourcePage": 1, "title": "Page 1 · 5", "referenceKey": "Cytoplasm"}, {"type": "essay", "prompt": "Complete the following table by writing the name of the cell part or organelle in the right hand\\ncolumn that matches the structure/function in the left hand column. A cell part **may** be used more\\nthan once.\\n\\n**Structure/Function** | **Cell Part**\\nOrganelle that manages or controls all the cell functions in a eukaryotic cell | [blank]", "points": 1, "worksheetImport": true, "sourcePage": 1, "title": "Page 1 · 6", "referenceKey": "Nucleus"}, {"type": "essay", "prompt": "Complete the following table by writing the name of the cell part or organelle in the right hand\\ncolumn that matches the structure/function in the left hand column. A cell part **may** be used more\\nthan once.\\n\\n**Structure/Function** | **Cell Part**\\nContains chlorophyll, a green pigment that traps energy from sunlight and gives plants their green color | [blank]", "points": 1, "worksheetImport": true, "sourcePage": 1, "title": "Page 1 · 7", "referenceKey": "Chloroplast"}, {"type": "essay", "prompt": "Complete the following table by writing the name of the cell part or organelle in the right hand\\ncolumn that matches the structure/function in the left hand column. A cell part **may** be used more\\nthan once.\\n\\n**Structure/Function** | **Cell Part**\\nDigests excess or worn-out cell parts, food particles and invading viruses or bacteria | [blank]", "points": 1, "worksheetImport": true, "sourcePage": 1, "title": "Page 1 · 8", "referenceKey": "Lysosome"}, {"type": "essay", "prompt": "Complete the following table by writing the name of the cell part or organelle in the right hand\\ncolumn that matches the structure/function in the left hand column. A cell part **may** be used more\\nthan once.\\n\\n**Structure/Function** | **Cell Part**\\nSmall bumps located on portions of the endoplasmic reticulum | [blank]", "points": 1, "worksheetImport": true, "sourcePage": 1, "title": "Page 1 · 9", "referenceKey": "Ribosomes"}, {"type": "essay", "prompt": "Complete the following table by writing the name of the cell part or organelle in the right hand\\ncolumn that matches the structure/function in the left hand column. A cell part **may** be used more\\nthan once.\\n\\n**Structure/Function** | **Cell Part**\\nProvides temporary storage of food, enzymes and waste products | [blank]", "points": 1, "worksheetImport": true, "sourcePage": 1, "title": "Page 1 · 10", "referenceKey": "Vacuole"}, {"type": "essay", "prompt": "Complete the following table by writing the name of the cell part or organelle in the right hand\\ncolumn that matches the structure/function in the left hand column. A cell part **may** be used more\\nthan once.\\n\\n**Structure/Function** | **Cell Part**\\nFirm, protective structure that gives the cell its shape in plants, fungi, most bacteria and some protests | [blank]", "points": 1, "worksheetImport": true, "sourcePage": 1, "title": "Page 1 · 11", "referenceKey": "Cell wall"}, {"type": "essay", "prompt": "Complete the following table by writing the name of the cell part or organelle in the right hand\\ncolumn that matches the structure/function in the left hand column. A cell part **may** be used more\\nthan once.\\n\\n**Structure/Function** | **Cell Part**\\nProduces a usable form of energy for the cell | [blank]", "points": 1, "worksheetImport": true, "sourcePage": 1, "title": "Page 1 · 12", "referenceKey": "Mitochondrion"}, {"type": "essay", "prompt": "Complete the following table by writing the name of the cell part or organelle in the right hand\\ncolumn that matches the structure/function in the left hand column. A cell part **may** be used more\\nthan once.\\n\\n**Structure/Function** | **Cell Part**\\nPackages proteins for transport out of the cell | [blank]", "points": 1, "worksheetImport": true, "sourcePage": 1, "title": "Page 1 · 13", "referenceKey": "Golgi apparatus"}, {"type": "essay", "prompt": "Complete the following table by writing the name of the cell part or organelle in the right hand\\ncolumn that matches the structure/function in the left hand column. A cell part **may** be used more\\nthan once.\\n\\n**Structure/Function** | **Cell Part**\\nEverything inside the cell including the nucleus | [blank]", "points": 1, "worksheetImport": true, "sourcePage": 1, "title": "Page 1 · 14", "referenceKey": "Protoplasm"}, {"type": "essay", "prompt": "Complete the following table by writing the name of the cell part or organelle in the right hand\\ncolumn that matches the structure/function in the left hand column. A cell part **may** be used more\\nthan once.\\n\\n**Structure/Function** | **Cell Part**\\nSite where ribosomes are made | [blank]", "points": 1, "worksheetImport": true, "sourcePage": 1, "title": "Page 1 · 15", "referenceKey": "Nucleolus"}]',true);
$d=['questions'=>$split]; stemStudioMergeTableRows($d);
tableImport(count($d['questions'])===1 && count(stemStudioPromptTable($d['questions'][0]['prompt'])['blanks'])===15 &&
    $d['questions'][0]['points']===15 && !isset($d['questions'][0]['referenceKey']), 'pre-key merge joins 15 split rows');
// Slow route: rows already keyed; the joined table is verified only if every row is sealed.
$keyed=$split;
foreach ($keyed as &$row) { stemStudioRecordCheck($row,'blind'); }
unset($row);
$d=['questions'=>$keyed]; stemStudioMergeKeyedRows($d); $t=$d['questions'][0];
tableImport(count($d['questions'])===1 && $t['type']==='table' && count(stemStudioTableAnswerCells($t))===15 &&
    $t['table']['rows'][4][1]['answer']==='Endoplasmic reticulum' && stemStudioVerification($t)!==null, 'keyed rows join into a verified table');
$tampered=$keyed; $tampered[3]['referenceKey']='Golgi apparatus';
$d=['questions'=>$tampered]; stemStudioMergeKeyedRows($d);
tableImport($d['questions'][0]['type']==='table' && stemStudioVerification($d['questions'][0])===null, 'an unsealed row keeps the table unverified');
$warned=$keyed; foreach ($warned as &$row) { $row['sourceWarning']='No answer was supplied. Verify the prompt and add a key or use manual grading.'; stemStudioRecordCheck($row,'blind'); } unset($row);
$d=['questions'=>$warned]; stemStudioMergeKeyedRows($d);
tableImport(str_contains($d['questions'][0]['sourceWarning']??'','No answer was supplied') && empty($d['questions'][0]['verified']), 'row warnings are kept');
$d=['questions'=>[$keyed[0],['type'=>'essay','prompt'=>'Other question','points'=>1],$keyed[1]]]; stemStudioMergeKeyedRows($d);
tableImport(count($d['questions'])===3, 'only consecutive rows join');
// "Circle the choices" with several correct options becomes select-all (865 item 6).
$opts=['AA','Gg','KK','mm','uu','Rr','TT'];
$q=['type'=>'essay','prompt'=>"Circle the choices that are examples of each of those words.\nHomozygous dominant\n".implode("\n",$opts),'referenceKey'=>'AA, KK, TT','worksheetImport'=>true];
$d=['questions'=>[$q]];
stemStudioRestoreChoices($d,['pages'=>[['questions'=>[['kind'=>['Mc'=>['answers'=>array_map(fn($v)=>['text'=>$v],$opts)]]]]]]]);
$m=$d['questions'][0];
tableImport($m['type']==='multans' && [$m['correct'],$m['correct2'],$m['correct3']]===['AA','KK','TT'] && $m['wrong4']==='Rr' &&
    !str_contains($m['sourceWarning']??'','answer choices') && stemStudioProposedKey($m)==='All of: AA, KK, TT', 'select-all from a listed key');
$q['referenceKey']='AA, XX'; $d=['questions'=>[$q]];
stemStudioRestoreChoices($d,['pages'=>[['questions'=>[['kind'=>['Mc'=>['answers'=>array_map(fn($v)=>['text'=>$v],$opts)]]]]]]]);
tableImport($d['questions'][0]['type']==='essay', 'unknown option keeps the question held');
tableImport(stemStudioHeaderChoices('Balanced or unbalanced')===['Balanced','unbalanced'] && stemStudioHeaderChoices('Formula')===null, 'header choices');
// Numbered rows with one answer column (confirm-18 page 1082): "1." labels a
// row and is not a blank.
$accel="Calculate the acceleration for the following data. SHOW WORK!\n___ | V₁ | V₂ | ΔTime | Acceleration\n1. | 0m/s | 24 m/s | 3 s | ___\n2. | 0 m/s | 35 m/s | 5 s | ___\n3. | 20 m/s | 60 m/s | 10 s | ___\n4. | 50 m/s | 150 m/s | 5 s | ___\n5. | 25 m/s | 1200 m/s | 3600 s | ___";
$t=stemStudioPromptTable($accel);
tableImport($t!==null && $t['blanks']===[[1,4],[2,4],[3,4],[4,4],[5,4]] && stemStudioTableIsTask($t),'row labels are not blanks');
$rows=stemStudioTableFromAnswers($t,['8 m/s²','7 m/s²','4 m/s²','20 m/s²','0.33 m/s²']);
tableImport($rows[1][0]==='1.' && $rows[1][4]===['answer'=>'8 m/s²'] && $rows[5][4]===['answer'=>'0.33 m/s²'],'answers fill only the answer column');
tableImport(stemStudioPromptTable("Label each.\nName | Formula\nj. ___ | NaCl\nk. | KCl\nl. ___ | LiF")['blanks']===[[1,0],[3,0]],'labeled blanks still count');
// confirm-19 page 1205: entries listed under one direction become rows.
$protons="Give the symbol of and the number of protons in one atom of:\nLithium ___\nIron ___\nOxygen ___\nKrypton ___\nBromine ___\nCopper ___\nMercury ___\nHelium ___";
$t=stemStudioPromptTable($protons);
tableImport($t!==null && $t['rows'][0]===['','Symbol','Number of protons'] && $t['rows'][1]===['Lithium','___','___'] && count($t['blanks'])===16 &&
    $t['directions']==='Give the symbol of and the number of protons in one atom of:' && stemStudioTableIsTask($t),'listed entries become a two-column table');
$rows=stemStudioTableFromAnswers($t,['Li','3','Fe','26','O','8','Kr','36','Br','35','Cu','29','Hg','80','He','2']);
tableImport($rows[2]===['Iron',['answer'=>'Fe'],['answer'=>'26']],'symbol and number are separate cells');
tableImport(stemStudioTableCellKind(['answer'=>'Fe'])['kind']==='formula' && stemStudioTableCellKind(['answer'=>'26'])['kind']==='number','symbol exact, count numeric');
$t=stemStudioPromptTable("Name the following:\nNaBr ___\nCaO ___\nLi2S ___");
tableImport($t!==null && $t['rows'][0]===['','Answer'] && count($t['blanks'])===3,'single answer column');
tableImport(stemStudioPromptTable("Show your work.\nGiven: ___\nFormula: ___\nWork: ___\nAnswer: ___")===null,'a work scaffold is not a list');
tableImport(stemStudioPromptTable("Particles:\na. ___\nb. ___\nc. ___")===null,'lettered blanks are not a list');
tableImport(stemStudioPromptTable("Element list\nLithium ___\nIron ___\nThe ___ of an element is its mass.")===null,'too few entries or other blanks');
// confirm-19 page 1203: a reference chart with no blanks precedes the response table.
$density="**Calculate density.**\n**Substance** | **Density (g/cm³)**\nGold | 19.3\nLead | 11.4\nUse the data below to calculate the density of each unknown substance. Then use the density chart above to\ndetermine the identity of each substance.\n\n**Mass (g)** | **Volume (cm³)** | **D = m/v Variable Substitutions** | **Density (g/cm³)** | **Substance**\n171 | 15 | ___ | ___ | ___\n148 | 40 | ___ | ___ | ___";
$t=stemStudioPromptTable($density);
tableImport($t!==null && $t['rows'][0]===['Mass (g)','Volume (cm³)','D = m/v Variable Substitutions','Density (g/cm³)','Substance'] && count($t['blanks'])===6 &&
    str_contains($t['directions'],'Gold | 19.3') && stemStudioTableIsTask($t),'skips the reference chart and finds the response table');
tableImport(stemStudioTableCellKind(['answer'=>'171/15'])['kind']==='prose' && stemStudioTableCellKind(['answer'=>'137 − 56'])['kind']==='prose' &&
    stemStudioTableCellKind(['answer'=>'11.4 g/cm³'])['kind']==='number' && stemStudioTableCellKind(['answer'=>'SO4 2-'])['kind']!=='prose','shown arithmetic is written work');
// A blank work grid does not need the original table image.
$grid="**Substance** | **Density (g/cm³)**\nGold | 19.3\nLead | 11.4\n\n**Problem Statement** | **Formula** | **Define Variables** | **Substitution** | **Answer**\nA loaf of bread has a volume of 2270 cm³ and a mass of 454 g. What is the density of the bread? | ___ | ___ | ___ | ___";
tableImport(!stemStudioMissingTable($grid),'work grid is not a missing table');
tableImport(stemStudioMissingTable("Mass | Volume\n171 | ___\n148 | ___"),'a data table with blanks still needs its visual');
tableImport(stemStudioPromptTable($grid,1)===null,'a work grid stays a written answer');
// confirm-21 page 1505: lettered entries under "for each of the following" become rows.
$molar="Calculate the molar mass for each of the following compounds:\na. NaCl\nb. Fe₂O₃\nc. MgCO₃\nd. Ba(OH)₂\ne. (NH₄)₃PO₄";
$t=stemStudioPromptTable($molar);
tableImport($t!==null && $t['rows'][0]===['','Molar mass'] && $t['rows'][1]===['a. NaCl','___'] && $t['rows'][5]===['e. (NH₄)₃PO₄','___'] &&
    count($t['blanks'])===5 && $t['directions']==='Calculate the molar mass for each of the following compounds:' && stemStudioTableIsTask($t),'lettered list becomes a table');
$rows=stemStudioTableFromAnswers($t,['58.44 g/mol','159.69 g/mol','84.31 g/mol','171.34 g/mol','149.09 g/mol']);
tableImport($rows[2]===['b. Fe₂O₃',['answer'=>'159.69 g/mol']] && stemStudioTableCellKind($rows[2][1])===['kind'=>'number','value'=>'159.69','decimals'=>2,'unit'=>'g/mol'],'molar masses are number cells with units');
tableImport(stemStudioPromptTable("Which of the following is an element?\na. Calcium carbonate\nb. Sodium chloride\nc. Calcium\nd. Water")===null,'multiple choice options are not a list');
tableImport(stemStudioPromptTable("Select all of the following that are metals:\na. Iron\nb. Sulfur\nc. Copper")===null,'select-all options are not a list');
tableImport(stemStudioPromptTable("Solve each of the following equations.\na. 2x + 3 = 7\nb. 5x = 20\nc. x - 4 = 1")===null,'algebra stays one written answer');
tableImport(stemStudioPromptTable("Simplify each of the following:\na. 5(2g - 8)\nb. 7(y + 3)\nc. -3(4w - 3)")===null,'simplify stays one written answer');
tableImport(stemStudioPromptTable("Name each of the following compounds:\na. NaCl\nc. KBr\nd. MgO")===null,'letters must run in order from a');
tableImport(stemStudioPromptTable("Name each of the following compounds:\na. NaCl\nb. KBr\nc. MgO\ne. CaO")===null,'a late gap must not drop an entry');
tableImport(count(stemStudioPromptTable("12. Name each of the following compounds:\na. NaCl\nb. KBr\nc. MgO")['blanks'])===3,'a question number before the list is preserved');
tableImport(stemStudioPromptTable("Name each of the following compounds. Choose any two.\na. NaCl\nb. KBr\nc. MgO")===null,'optional entries must not all become required answers');
tableImport(stemStudioPromptTable("Find the value for each of the following:\na. \\(x^2\\) at 3\nb. \\(2^5\\)\nc. \\(10^2\\)")===null,'typeset math entries stay one written answer');
tableImport(stemStudioPromptTable("Name each of the following:\na. x + y\nb. NaCl\nc. KBr")===null,'expression entries stay one written answer');
tableImport(stemStudioPromptTable("Name each of the following compounds:\n1) NaCl\n2) KBr\n3) MgO")['rows'][3]===['3. MgO','___'],'numbered entries work too');
// confirm-21 page 1402: a ten-column chart is a native table.
$chart="Use the periodic table to fill in the below chart.\n___ | Element | Symbol | Atomic Number | # of protons | # of electrons | Atomic Mass | Rounded Atomic Mass | (show work) # of Neutrons | Period\n1 | Oxygen | O | 8 | 8 | 8 | 15.999 | 16 | 16 - 8 = 8 | 2\n2 | Helium | ___ | ___ | ___ | ___ | ___ | ___ | ___ | ___\n3 | Carbon | ___ | ___ | ___ | ___ | ___ | ___ | ___ | ___";
$t=stemStudioPromptTable($chart);
tableImport($t!==null && count($t['rows'][0])===10 && count($t['blanks'])===16 && stemStudioTableIsTask($t),'ten-column chart is detected');
$rows=stemStudioTableFromAnswers($t,['He','2','2','2','4.003','4','4 − 2 = 2','1','C','6','6','6','12.011','12','12 − 6 = 6','2']);
tableImport(count(stemStudioTableAnswerCells(['table'=>['rows'=>$rows]]))===16 && stemStudioTableCellKind($rows[2][8])['kind']==='prose','ten-column table compiles; shown subtraction is written work');
// Word cells gain only the equivalent wordings both models confirm.
$organelles=['type'=>'table','worksheetImport'=>true,'prompt'=>'Name the organelle for each function.','points'=>3,'title'=>'Page 2 · A',
    'table'=>['rows'=>[['Function','Organelle'],['packages proteins',['answer'=>'Golgi apparatus']],['makes ATP',['answer'=>'mitochondria']],['formula of water',['answer'=>'H2O']]]]];
stemStudioRecordCheck($organelles,'blind');
tableImport(stemStudioVerification($organelles)!==null,'word table verifies');
$calls=[];
$fake=function($instruction,$content,$task,$schema) use (&$calls) {
    $calls[]=[$task,$content];
    if (isset($content['cells'])) return ['results'=>array_map(fn($c)=>['index'=>$c['index'],'variants'=>match($c['answer']) {
        'Golgi apparatus'=>['dictyosome','Golgi body','organelle','mitochondria','ER or Golgi'],
        'mitochondria'=>['mitochondrion','powerhouse'],
        default=>['should not be asked']}],$content['cells'])];
    return ['results'=>array_map(fn($p)=>['index'=>$p['index'],'verdict'=>in_array($p['candidate'],['organelle','powerhouse'],true)?'different':'same'],$content['pairs'])];
};
$d=['questions'=>[$organelles]]; stemStudioExpandTableAccepts($d,$fake); $w=$d['questions'][0];
tableImport(count($calls)===2 && count($calls[0][1]['cells'])===2 && !isset($calls[1][1]['pairs'][0]['cell']),'one proposal and one confirmation call, word cells only');
tableImport(!in_array('ER or Golgi',array_column($calls[1][1]['pairs'],'candidate'),true),'alternatives are never proposed for confirmation');
tableImport($w['table']['rows'][1][1]['accept']===['dictyosome'],'confirmed new wording added; built-in, rejected and other-cell keys dropped');
tableImport(!isset($w['table']['rows'][2][1]['accept']),'mitochondrion is already a built-in variant; powerhouse rejected');
// Confirming only built-in spelling variants must not change the signed item.
$duplicateOnly=$organelles;
$duplicateOnly['table']['rows']=[$organelles['table']['rows'][0],$organelles['table']['rows'][2]];
$duplicateOnly['points']=1;
stemStudioRecordCheck($duplicateOnly,'blind');
$d=['questions'=>[$duplicateOnly]]; stemStudioExpandTableAccepts($d,$fake);
tableImport($d['questions'][0]===$duplicateOnly && stemStudioVerifiedArithmetic($d['questions'][0]),'duplicate-only spellings preserve the seal');
$calls=[];
$approved=['approved'=>true]+$organelles;
$d=['questions'=>[$approved]]; stemStudioExpandTableAccepts($d,$fake);
tableImport(!$calls && $d['questions'][0]===$approved,'do not widen a teacher-approved rubric');
tableImport(!isset($w['table']['rows'][3][1]['accept']) && ($w['answerCheck']??'')==='blind' && stemStudioVerification($w)!==null,'formula untouched and seal renewed');
$calls=[]; $held=$organelles; unset($held['answerCheck'],$held['answerSeal']);
$d=['questions'=>[$held]]; stemStudioExpandTableAccepts($d,$fake);
tableImport(!$calls && $d['questions'][0]===$held,'unverified tables are not expanded');
$d=['questions'=>[$organelles]]; stemStudioExpandTableAccepts($d,function() { throw new RuntimeException('down'); });
tableImport($d['questions'][0]===$organelles && stemStudioVerification($d['questions'][0])!==null,'a failed model call keeps the verified table unchanged');
echo "Response table import, verification transfer and fallback passed\n";
