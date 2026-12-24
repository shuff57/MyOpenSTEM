<?php
// Spaced isotope spellings and labelled-blank splitting. Real scorer, no model calls.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','chemistry');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('i',32)];
$checks=0;
function splitCheck(bool $ok,string $what): void {
    global $checks;
    if (!$ok) throw new RuntimeException($what);
    ++$checks;
}
function cellScore(string $answer,string $header,array $right,array $wrong,string $prompt='Complete the table.',array $accept=[]): void {
    global $DBH;
    $item=['type'=>'table','points'=>3,'prompt'=>$prompt,'table'=>['rows'=>[['Row',$header],['A',['answer'=>$answer,'accept'=>$accept]]]]];
    $q=stemStudioCompileQuestion($item,true);
    foreach ([1=>$right,0=>$wrong] as $expected=>$inputs) foreach ($inputs as $input) {
        $_POST=['qn1000'=>$input];
        $score=stemStudioStandalone($DBH,$q,7,true)->scoreQuestion(0);
        $_POST=[];
        splitCheck(empty($score['errors']) && $score['raw'][0]==$expected,"Key $answer ($header), response '$input', expected $expected");
    }
}

// Spaced forms, the explicit unit charge after a caret, and a spaced atomic number.
cellScore('³⁰₁₄Si⁴⁺','Isotope symbol',['30 Si 4+','30 14 Si 4+','30 Si4+','30  Si  4+','30Si4+','^30Si^4+','^30_14Si^4+'],
    ['30 Si','30 Si 4-','31 Si 4+','30 15 Si 4+','3014Si4+','30 14 Si','30 Si 2+','Si 4+']);
cellScore('⁷⁹₃₅Br⁻','Isotope symbol',['79 Br -','79 Br 1-','79 35 Br -','79 35 Br 1-','^79Br^1-','^79_35Br^1-','79Br-','79Br1-'],
    ['79 Br','79 Br +','80 Br -','79 36 Br -','79 Br 2-']);
// PC2's policy keeps the atomic-number subscript form for Nuclear Symbol cells; both reject wrong forms.
cellScore('¹⁴₆C','Nuclear Symbol',function_exists('stemStudioCompositionNeedsReview')?['^14_6C']:['14 6 C','^14_6C'],['C-14','14 7 C','15 6 C','146C','14 6 c']);
cellScore('Ag⁺','Symbol',['Ag+','Ag^+','Ag1+','Ag^1+'],['Ag','Ag-','Ag^1-','Ag^2+'],'All atoms (ions) have a charge.');

// Labelled blanks split only when each label finds exactly one key clause.
function essay(string $prompt,string $key,int $points=1): array {
    return ['type'=>'essay','prompt'=>$prompt,'referenceKey'=>$key,'points'=>$points,'worksheetImport'=>true];
}
function parts(array $q): array {
    return array_map(fn($p)=>[$p['prompt'],$p['referenceKey']],$q['parts']);
}
$composition=essay("Give each quantity for this compound.\nammonium sulfite\nFormula ___    Mass of N ___    %N ___\nMolar mass ___    Mass of H ___    %H ___\nMass of S ___    %S ___\nMass of O ___    %O ___",
    "Formula: (NH4)2SO3\nUsing atomic masses N = 14.01, H = 1.008, S = 32.06, O = 16.00 g/mol:\nMasses per mole: N = 2(14.01) = 28.02 g; H = 8(1.008) = 8.064 g; S = 32.06 g; O = 3(16.00) = 48.00 g.\n".
    "Molar mass = 28.02 + 8.064 + 32.06 + 48.00 = 116.144 g/mol.\n% element = (element mass ÷ molar mass) × 100:\n%N = (28.02 ÷ 116.144) × 100 = 24.13%\n%H = (8.064 ÷ 116.144) × 100 = 6.94%\n%S = (32.06 ÷ 116.144) × 100 = 27.60%\n%O = (48.00 ÷ 116.144) × 100 = 41.33%",10);
$originalKey=$composition['referenceKey'];
splitCheck(stemStudioSplitLabelledBlanks($composition) && $composition['type']==='multipart' && empty($composition['verified']),'Composition split and held');
splitCheck(parts($composition)===[['Formula ___','(NH4)2SO3'],['Mass of N ___','28.02 g'],['%N ___','24.13%'],['Molar mass ___','116.144 g/mol'],
    ['Mass of H ___','8.064 g'],['%H ___','6.94%'],['Mass of S ___','32.06 g'],['%S ___','27.60%'],['Mass of O ___','48.00 g'],['%O ___','41.33%']],'Composition keys');
splitCheck(array_sum(array_column($composition['parts'],'points'))==10 && $composition['referenceKey']===$originalKey && !isset($composition['answerSeal']),'Points and full worked key kept, seal removed');
$compiled=$composition; $compiled['approved']=true;
stemStudioCompileQuestion($compiled,true);
splitCheck(true,'Ten written parts compile');

$labels=essay("Identify each part of the cell.\nParts\nMitochondria  Cell Membrane  Nucleus\nVacuole  Cell Wall\n\n___ Cell\nA. ___\nB. ___\nC. ___",
    "Plant Cell\nA. Vacuole\nB. Cell Wall\nC. Cell Membrane");
splitCheck(stemStudioSplitLabelledBlanks($labels) && parts($labels)===[['___ Cell','Plant'],['A. ___','Vacuole'],['B. ___','Cell Wall'],['C. ___','Cell Membrane']],'Label list');
splitCheck(str_contains($labels['prompt'],'Parts') && !str_contains($labels['prompt'],'___'),'Shared word bank stays in the directions');

$prism=essay("Find the volume and surface area for each rectangular box.\n6.2 ft\n8.5 ft","Volume: 99.24 ft³; surface area: 145.33 ft².",2);
splitCheck(stemStudioSplitLabelledBlanks($prism) && parts($prism)===[['Find the volume.','99.24 ft³'],['Find the surface area.','145.33 ft²']],'Named quantities');
$worked=essay("Calculate the volume and surface area of the prism.","Base area: B = 13.86 km²\nVolume: V = Bh = (13.86)(1.8) = 24.95 km³\nSurface area: SA = 2B + Ph = 63.36 km²",2);
splitCheck(stemStudioSplitLabelledBlanks($worked) && parts($worked)===[['Calculate the volume.','24.95 km³'],['Calculate the surface area.','63.36 km²']],'Worked lines give the final result');

// Interleaved directions, private grading notes and the full worked key
// survive conversion, draft normalization and a second pass.
$notes="Mass: 2 kg\nDensity: 0.5 g/mL\nAccept 0.48 to 0.52 with justification.";
$sample=essay("For sample one\nMass ___\nFor sample two\nDensity ___\nShow your work.",$notes,3);
$sample['answerSeal']='stale';
$draft=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields(['questions'=>[$sample]]));
$sample=$draft['questions'][0];
splitCheck($sample['type']==='multipart' && $sample['prompt']==='For sample one' &&
    parts($sample)===[['Mass ___','2 kg'],["For sample two\nDensity ___\nShow your work.",'0.5 g/mL']],'Keep headings and trailing instructions in order');
splitCheck($sample['referenceKey']===$notes && !isset($sample['answerSeal']) && empty($sample['verified']) &&
    stemStudioRecoverWorksheetFields($draft)===$draft,'Keep the complete original key for review on reopen');
splitCheck(str_contains(stemStudioCheckDraft($DBH,$draft,true)[0]['error']??'','approve'),'Require approval after splitting');
$compiled=stemStudioCompileQuestion(['approved'=>true]+$sample,true);
$student=stemStudioRender($DBH,$compiled,7,true,false);
splitCheck(empty($student['errors']) && !preg_match('/0\.48|0\.5 g|2 kg|justification/',$student['html']) &&
    preg_match('/For sample one.*Mass ___.*For sample two.*Density ___.*Show your work/s',$student['html']),'Keep references private and print the second heading after the first blank');

foreach (['pin'=>['x'=>40,'y'=>50],'bestOf'=>1,'tableCells'=>[['answer'=>'1']],'tolerance'=>'0.1','sigfigs'=>3,
    'rubric'=>'Process | 1','units'=>'m','blankanswer'=>'atom','number'=>'2'] as $field=>$value) {
    $q=essay("A. ___\nB. ___","A. x\nB. y")+[$field=>$value];
    $before=$q;
    splitCheck(!stemStudioSplitLabelledBlanks($q) && $q===$before,'Do not change grading or layout settings: '.$field);
}

// Never split: a missing key line, two clauses for one label, a label prefix
// (%N must not take %Na), one blank, a choice, an approved item, or too many blanks.
foreach ([
    'missing key'=>essay("Formula ___    Molar mass ___","Formula: NaBr"),
    'ambiguous'=>essay("A. ___\nB. ___","A. Vacuole\nA. Nucleus\nB. Cell Wall"),
    'label prefix'=>essay("%N ___    %Br ___","%Na = 22.34%\n%Br = 77.66%"),
    'one blank'=>essay("Molar mass ___","Molar mass = 102.89 g/mol"),
    'optional answers'=>essay("Answer only one of the following.\nA. ___\nB. ___","A. x\nB. y"),
    'uneven weights'=>essay("A is worth 2 pts and B is worth 1 pt.\nA. ___\nB. ___","A. x\nB. y",3),
    'oversized shared directions'=>essay(str_repeat('a',2001)."\nA. ___\nB. ___","A. x\nB. y"),
    'oversized context'=>essay("A. ___\n".str_repeat('b',2001)."\nB. ___","A. x\nB. y"),
    'choice'=>essay("Choose two.\nA. ___\nB. ___","A. x\nB. y"),
    'two blanks on a line'=>essay("Formula ___ × ___    Total ___","Formula: 2\nTotal: 4"),
    'same label twice'=>essay("x = ___\nx = ___","x = 1\nx = 2"),
    'not a requested pair'=>essay("Find the volume of the prism.","Volume: 3 m³"),
    'unlabelled pair'=>essay("Find the volume and surface area of the prism.","99.24 ft³ and 145.33 ft²"),
] as $what=>$q) {
    $before=$q;
    splitCheck(!stemStudioSplitLabelledBlanks($q) && $q===$before,'Must not split: '.$what);
}
// Shapes a specialized recovery owns stay with it, even when it holds them.
if (function_exists('stemStudioCompositionNeedsReview')) {
    foreach ([
        essay("Determine the % composition.\nsodium bromide\nFormula ___    Mass of Na ___    %Na ___\nMolar mass ___    Mass of Br ___    %Br ___","Formula: NaBr\nMolar mass = 102.89 g/mol\nMass of Na = 22.99 g\n%Na = 22.34%\nMass of Br = 79.90 g\n%Br = 77.66%"),
        essay("Using the word bank, label the cell.\nWord Bank\nNucleus  Vacuole\nA. ___\nB. ___","A. Nucleus\nB. Vacuole"),
        essay("Find the volume and surface area for each triangular prism.","Volume: 3 m³; surface area: 9 m²."),
    ] as $owned) splitCheck(!stemStudioSplitLabelledBlanks($owned),'Owned shape left to its recovery');
}
$approved=essay("A. ___\nB. ___","A. x\nB. y"); $approved['approved']=true;
splitCheck(!stemStudioSplitLabelledBlanks($approved),'Approved essays stay');
$many=essay(implode("\n",array_map(fn($i)=>"Q$i ___",range(1,13))),implode("\n",array_map(fn($i)=>"Q$i: $i",range(1,13))));
splitCheck(!stemStudioSplitLabelledBlanks($many),'More than 12 blanks stay merged');

// Studio allows 12 written parts, keeps 8 for other parts, 26 for diagram labels.
$text=['type'=>'multipart','parts'=>array_fill(0,12,['type'=>'essay'])];
splitCheck(studioMultipartPartLimit($text)===12,'Twelve written parts');
splitCheck(studioMultipartPartLimit(['type'=>'multipart','parts'=>[['type'=>'essay'],['type'=>'number']]])===8,'Mixed parts keep eight');
splitCheck(studioMultipartPartLimit(['type'=>'multipart','diagram'=>['id'=>'x'],'parts'=>[['type'=>'string'],['type'=>'string']]])===26,'Diagram labels keep 26');

// Answer lines that are just "label =" (LaTeX or plain) are blanks too.
$circuit=essay("Solve for the unknown measurements.\n\\(V =\\)\n\\(I =\\)\n\\(R =\\)",
    "Given P = 60 W:\nV = 120 V\nI = P/V = 60/120 = 0.5 A\nR = V/I = 120/0.5 ≈ 240 Ω",3);
splitCheck(stemStudioSplitLabelledBlanks($circuit) && parts($circuit)===[['\\(V =\\)','120 V'],['\\(I =\\)','0.5 A'],['\\(R =\\)','240 Ω']],'Equals lines split');
foreach ([
    'equation to evaluate'=>essay("Evaluate.\n12 + 5 =\n7 × 3 =","17\n21"),
    'label is a letter list'=>essay("m =\na =","m. mass\na. acceleration"),
] as $what=>$q) { $before=$q; splitCheck(!stemStudioSplitLabelledBlanks($q) && $q===$before,'Must not split: '.$what); }

// A printed table answered as one essay, one key line per blank.
$density=essay("Write each symbol. Place an X in the column for metal or nonmetal.\nElement | Symbol | Metal? | Nonmetal?\nsodium | ___ | ___ | ___\noxygen | ___ | ___ | ___",
    "Na\nX\n\nO\n\nX\n",2);
splitCheck(stemStudioSplitLabelledBlanks($density) && $density['type']==='table' && empty($density['verified']),'Keyed table recovered and held');
$rows=$density['table']['rows'];
splitCheck($rows[1][1]===['answer'=>'Na'] && $rows[1][2]===['answer'=>'X','options'=>['X','—']] && $rows[1][3]===['answer'=>'—','options'=>['X','—']] &&
    $rows[2][1]===['answer'=>'O'] && $rows[2][3]['answer']==='X','Cells and X columns');
$approved=$density; $approved['approved']=true;
$compiled=stemStudioCompileQuestion($approved,true);
splitCheck(stemStudioCheckScoring($DBH,$approved,$compiled)===6,'Every recovered cell scores natively');
$named=essay("Name each compound.\nFormula | Systematic name\nAsF₃ | [blank]\nAl₂S₃ | [blank]","AsF₃: arsenic trifluoride\nAl₂S₃: aluminum sulfide");
splitCheck(stemStudioSplitLabelledBlanks($named) && $named['table']['rows'][1][1]['answer']==='arsenic trifluoride','A repeated given is not part of the answer');
foreach ([
    'one line short'=>essay("A | B\n___ | ___\n___ | 4","1\n2"),
    'empty answer outside X columns'=>essay("A | B\n___ | ___\n___ | ___","1\n\n3\n4"),
    'two X marks in a row'=>essay("Name | Sink? | Float?\nice | ___ | ___\nrock | ___ | ___","X\nX\nX\n"),
] as $what=>$q) { $before=$q; splitCheck(!stemStudioSplitLabelledBlanks($q) && $q===$before,'Must not rebuild: '.$what); }

// Questions that share one prompt and one diagram name their printed labels.
$bank="Use the word bank to label the microscope.\nWord Bank: Arm, Stage, Ocular\n___";
$siblings=[];
foreach (['1'=>'Ocular','3'=>'Stage','2'=>'Arm'] as $label=>$key)
    $siblings[]=essay($bank,$key)+['title'=>"Page 1 · $label",'diagram'=>['id'=>'studio-'.str_repeat('a',64)]];
$other=essay("Name the part shown.\n___","Arm")+['title'=>'Page 1 · 4','diagram'=>['id'=>'studio-'.str_repeat('b',64)]];
$siblings[]=$other;
stemStudioLabelSiblings($siblings);
splitCheck(str_ends_with($siblings[0]['prompt'],"\n1. ___") && str_ends_with($siblings[1]['prompt'],"\n3. ___") &&
    str_ends_with($siblings[2]['prompt'],"\n2. ___") && $siblings[3]===$other && empty($siblings[0]['verified']),'Shared prompts name each label');

// Short rearranged formulas accept spacing and x or ÷ while keeping both sides.
foreach (['D = m/V'=>['D=m/V','D = m ÷ V','D = m÷V'],'m = D × V'=>['m=DxV','m=D*V','m=DV','m = D·V']] as $key=>$forms)
    splitCheck(!array_diff($forms,stemStudioEquationVariants($key)),'Equation variants for '.$key);
splitCheck(stemStudioEquationVariants('24.0 g/cm³')===[] && stemStudioEquationVariants('x = 3/4')===[],'Numbers are not rearranged formulas');
splitCheck(stemStudioTableCellKind(['answer'=>'m = D × V','header'=>'Formula','options'=>[],'label'=>'','accept'=>[]])['kind']==='text','A formula cell is typed, not prose');

cellScore('v = d/t','Equation',['v=d/t','v = d ÷ t'],['d/t','d ÷ t','V = d/t','v=t/d'],'Write the full equation, including the left side.');
cellScore('P = W/t','Equation',['P=W/t'],['W/t','P=w/t']);
cellScore('m = D × V','Equation',['m=DxV','m=D*V','m=DV'],['D*V','m=dV','m=VD']);
cellScore('D = m/V','Formula',['D=m/V','m/V'],['m/v','V/m'],'Write a formula or expression.',['m/V']);

// Inline lists: several labelled blanks on one line, LaTeX labels and a
// blank printed before its name. Keys pair by label only, never by position.
function inlineSplit(string $prompt,string $key,array $keys,string $what): void {
    $q=essay($prompt,$key,4);
    splitCheck(stemStudioSplitLabelledBlanks($q) && $q['type']==='multipart' &&
        array_column($q['parts'],'referenceKey')===$keys,'Split: '.$what.' '.json_encode($q['parts']??null,JSON_UNESCAPED_UNICODE));
    splitCheck(empty($q['verified']) && empty($q['answerVerified']) && !isset($q['answerSeal']) &&
        array_sum(array_column($q['parts'],'points'))==4 && array_unique(array_column($q['parts'],'type'))===['essay'],'Held for review: '.$what);
    foreach ($q['parts'] as $part) splitCheck(preg_match_all(STEM_STUDIO_BLANK,$part['prompt'])===1,'One blank per part: '.$what);
    // Even once approved, wrong, blank and swapped entries earn nothing.
    global $DBH;
    $q['approved']=true;
    $compiled=stemStudioCompileQuestion($q,true);
    foreach ([array_fill(0,count($keys),'999'),array_fill(0,count($keys),''),array_reverse($keys)] as $responses) {
        foreach ($responses as $i=>$response) $_POST['qn'.(1000+$i)]=$response;
        $score=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
        $_POST=[];
        splitCheck(empty($score['errors']) && !array_filter($score['raw'],fn($v)=>$v>0),'No automatic credit: '.$what);
    }
}
inlineSplit("Fill in the missing blanks.\nF_N = ___; F_g = ___",'F_N = 50 N; F_g = 49 N',['50 N','49 N'],'semicolons');
inlineSplit("Fill in the missing blanks.\nF_N = ___; F_g = ___\nm = ___",'m = 5 kg'."\n".'F_g = 49 N'."\n".'F_N = 50 N',['50 N','49 N','5 kg'],'reordered key follows labels');
inlineSplit("Fill in the blanks.\na = ___ m/s², v = ___ m/s",'a = 2 m/s², v = 4 m/s',['2','4'],'commas keep printed units out of the key');
inlineSplit("Fill in the blanks.\np = ___ kg m/s q = ___",'p = 6 kg m/s'."\n".'q = 3 C',['6','3 C'],'one space after a unit');
inlineSplit("Fill in the blanks.\np = ___ kg m = ___",'p = 6 kg'."\n".'m = 3 kg',['6','3 kg'],'unit is not the next label');
inlineSplit("Find each angle.\n\\(m\\angle 1 =\\) ___\n\\(m\\angle 2 =\\) ___","m∠1 = 40°\nm∠2 = 140°",['40°','140°'],'LaTeX angle labels');
inlineSplit("Find each angle.\n\\(m\\angle 1\\) = ___ \\(m\\angle 2\\) = ___","\\(m\\angle 1 = 40^\\circ\\); \\(m\\angle 2 = 140^\\circ\\)",['40°','140°'],'LaTeX on one line');
foreach (["crest: 5\ntrough: 2","#5 = crest\n#2 = trough","2 = trough\n5 = crest","crest = #5\ntrough = #2"] as $key)
    inlineSplit("Match each number to the wave.\n#___ = crest\n#___ = trough",$key,['5','2'],'leading blank '.$key);
foreach ([
    'missing label'=>["Fill in.\nF_N = ___; F_g = ___",'F_N = 50 N; m = 5 kg'],
    'unlabelled key'=>["Fill in.\nF_N = ___; F_g = ___","50 N\n49 N"],
    'label keyed twice'=>["Fill in.\nF_N = ___; F_g = ___",'F_N = 50 N; F_N = 49 N; F_g = 49 N'],
    'repeated blank label'=>["Fill in.\nF = ___; F = ___",'F = 50 N; F = 49 N'],
    'two blanks and no label'=>["Plants use ___ and ___ to make food.",'water; light'],
    'one number for two waves'=>["Match.\n#___ = crest\n#___ = trough",'crest: 5'],
    'key without values'=>["Fill in.\nVolume = ___ Mass = ___",'Volume = m/D; Mass = D × V. Numerical values cannot be determined without more information.'],
    'optional'=>["Choose two.\nF_N = ___; F_g = ___",'F_N = 50 N; F_g = 49 N'],
] as $what=>[$prompt,$key]) {
    $q=essay($prompt,$key,4); $before=$q;
    splitCheck(!stemStudioSplitLabelledBlanks($q) && $q===$before,'Must not split: '.$what);
}

echo "$checks spaced-symbol and labelled-blank checks passed\n";
