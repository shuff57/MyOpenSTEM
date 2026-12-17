<?php
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/stemstudioconversion.php';
function stemStudioText($value,$limit,$required=false) {return $value;}
function expectImport($ok,$name) { if (!$ok) throw new RuntimeException($name); }
$parts=array_fill(0,11,['stem'=>'Find the mass.','kind'=>['Short'=>['sample'=>'']]]);
$item=stemStudioConvertKind('Answer all parts.',['Multipart'=>['parts'=>$parts]],1);
expectImport(stemStudioNeedsReference($item) && substr_count($item['prompt'],'Find the mass.')===11,'Multipart key');
$item['referenceKey']=json_encode($parts);
expectImport(stemStudioProposedKey($item)===null,'Serialized question as key');
$intro="Use the Associative Property to find each product.\n\n";
$word="How many pencils were purchased? Use mental math.";
expectImport(stemStudioConvertKind($intro.$word,['Short'=>['sample'=>'42']],1)['prompt']===$word,'Property leak');
expectImport(stemStudioConvertKind($intro.'4 × 5',[],1)['prompt']===$intro.'4 × 5','Lost instructions');
$tf=stemStudioConvertKind('Write the correct word on the line provided. Velocity is a vector.',['Tf'=>['correct'=>true]],1);
expectImport($tf['type']==='essay','Missing correction');
$tf=stemStudioConvertKind('True or false? Velocity is a vector.',['Tf'=>['correct'=>true]],1);
expectImport(stemStudioBlindProblem($tf,0)['options']===['False','True'] && stemStudioProposedKey($tf)==='True','Choice verification');
$tf['wrong1']='True';
expectImport(stemStudioProposedKey($tf)===null,'Duplicate choice');
stemStudioWorkspace(function ($dir) {
    $img=imagecreatetruecolor(300,400);
    imagepng($img,"$dir/test.png");
    $s=['index'=>0,'question_index'=>0,'figure'=>'attached','figure_source'=>['origin'=>'question']];
    $r=['applied'=>true,'declared_complete'=>true,'issues_after'=>[],'confirmed_indices'=>[0],
        'original_boxes'=>[['index'=>0,'figure'=>['box'=>[100,200,400,700]]]]];
    mkdir("$dir/media",0700);
    copy("$dir/test.png","$dir/media/wrong.png");
    $wrong=['id'=>'scatterplot','params'=>['axes_mode'=>'Manual','x_from'=>'2']];
    $trace=['pages'=>[['page'=>2,'items'=>[$s],'questions'=>[['image'=>['file'=>'media/wrong.png'],'figure'=>$wrong]],'source_box_review'=>$r]]];
    stemStudioRecoverFigures($dir,$trace,[2=>"$dir/test.png"]);
    $q=$trace['pages'][0]['questions'][0];
    expectImport(!isset($q['figure']) && $q['repairSpec']===$wrong && $q['recoveredCrop'],'Inactive axes must fall back to a confirmed crop');
    foreach ([$r,['confirmed_indices'=>[]]+$r,['issues_after'=>['overlap']]+$r,['original_boxes'=>[]]+$r] as $i=>$review) {
        $trace=['pages'=>[['page'=>2,'items'=>[$s],'questions'=>[['image'=>['file'=>'media/lost.png']]],'source_box_review'=>$review]]];
        stemStudioRecoverFigures($dir,$trace,[2=>"$dir/test.png"]);
        $q=$trace['pages'][0]['questions'][0];
        if ($i) expectImport(!empty($q['missingImage']) && !isset($q['image']),'Unconfirmed crop');
        else expectImport(array_slice(getimagesize("$dir/".$q['image']['file']),0,2)===[150,120],'Recovered dimensions');
    }
});
foreach (['diameter','radius'] as $type) {
    $row=['segment'=>$type,'measurement'=>'12.4 in','degrees'=>285];
    foreach (['degrees'=>370,'segment'=>'chord','measurement'=>'?'] as $k=>$v)
        expectImport(stemStudioCircleSpec([$k=>$v]+$row)===null,'Invalid circle');
    $id=stemStudioRenderFigure(stemStudioCircleSpec($row));
    expectImport(str_starts_with($id,'studio-'),'Circle rendering');
}
echo "Crop, circle, choice, section and multipart checks passed\n";
foreach ([
    'Balance the following chemical equations: ___C₃H₅OH (l) + ___O₂ (g) → ___CO₂ (g) + ___H₂O (g)'=>'C3H5OH(l) + 4O2(g) -> 3CO2(g) + 3H2O(g)',
    'Balance the equation: ___Ca(OH)2 + ___H3PO4 -> ___Ca3(PO4)2 + ___H2O'=>'3Ca(OH)2 + 2H3PO4 -> Ca3(PO4)2 + 6H2O',
    'Balance chemical equations: ___FeO + ___O2 -> ___Fe2O3'=>'4FeO + O2 -> 2Fe2O3',
    'Find each product. (4v^2 - 7v - 7)(3v^2 + v + 4)'=>'12v^4-17v^3-12v^2-35v-28',
    'Multiply and simplify each product. -7k^4(4k - 3k^3 + 2k^4 - k^6)'=>'7k^10-14k^8+21k^7-28k^5',
] as $prompt=>$expected) {
    $item=['type'=>'essay','prompt'=>$prompt];
    expectImport(stemStudioCalculatedReference($item)===$expected,$prompt);
    expectImport(stemStudioVerification($item+['referenceKey'=>$expected])!==null,'Calculated key');
    expectImport(stemStudioVerification($item+['referenceKey'=>'wrong'])===null,'Bad key');
}
foreach (['___H2 -> ___H2O','___A + ___B -> ___AB','___CO + ___O2 -> ___CO2 + ___C','___Na+ + ___Cl- -> ___NaCl'] as $bad)
    expectImport(stemStudioCalculatedReference(['type'=>'essay','prompt'=>'Balance chemical equations: '.$bad])===null,'Invalid or ambiguous reaction');
expectImport(stemStudioRegionBox(['original_boxes'=>[['index'=>1,'figure'=>['box'=>[.1,.2,.3,.4]]]]],1)===[200.0,100.0,400.0,300.0],'Fractional axes');
expectImport(stemStudioRegionBox(['original_boxes'=>[['index'=>1,'figure'=>['box'=>[0,0,400,500]]]],'second_pass_indices'=>[1],
    'second_proposed_boxes'=>[['index'=>1,'box_ymin_xmin_ymax_xmax_1000'=>[75,25,350,500]]]],1)===[75,25,350,500],'Second-pass region');
echo "Reaction, polynomial and region checks passed\n";
$triangle=['edges'=>[[100,800,900,800,0,0],[900,800,500,200,0,0],[500,200,100,800,0,0],[500,200,500,800,1,0]],
    'labels'=>[['at'=>[500,875],'text'=>'6 cm'],['at'=>[630,640],'text'=>'h=4 cm']]];
expectImport(stemStudioRenderFigure(stemStudioLineDrawing($triangle))!=='','Triangle');
foreach ([[],[[0,0,1,1,2,3]],[[100,100,100,100,0,0]]] as $bad)
    expectImport(stemStudioLineDrawing(['edges'=>$bad]+$triangle)===null,'Invalid edge');
echo "Geometry drawing tests passed\n";

// Exercise the independent visual gate on a mixed page. The script supplies
// a reader, not an answer key, and requires separately mapped image blocks.
function stemStudioModel($instruction,$input,$task,$schema,$images) {
    global $triangle,$reject;
    if ($task==='hint') return ['supported'=>true,'rows'=>[
        ['label'=>1,'prompt'=>'What is the angle sum of a triangle?','edges'=>[],'labels'=>[]],
        ['label'=>2,'prompt'=>'Find the area.']+$triangle]];
    $group=$input['exercises'];
    expectImport(count($group)===1 && count($images)===($group[0]['hasFigure']?4:2),'Source mapping');
    $i=$group[0]['index'];
    return ['results'=>[['index'=>$i,'matches'=>$i!==$reject,'clean'=>true,'supported'=>true,
        'evidence'=>'Original exercise and labels agree with the imported task.',
        'detailsMatch'=>true,'distinctions'=>'single','sourceDetails'=>'Triangle with a dashed height.',
        'studentDetails'=>'Triangle with a dashed height.','sourceCounts'=>[0,0],'studentCounts'=>[0,0],
        'scaleStatus'=>'none','sourceReadings'=>[],'studentReadings'=>[]]]];
}
StemStudioWorksheetModels::$active=true;
foreach ([-1,0,1] as $reject) {
    $result=stemStudioTemplatePage("Angles in a polygon\n1. Angle sum\n2. Area",__FILE__,1,'Mixed');
    if ($reject===-1) {
        expectImport(count($result['questions'])===2 && !isset($result['questions'][0]['diagram']) &&
            isset($result['questions'][1]['diagram']) && !$result['questions'][1]['verified'],'Mixed geometry');
    } else expectImport($result===null,'Failed comparison must fall through');
}
echo "Mixed geometry source checks passed\n";
foreach (range(1,20) as $n) {
    // CnH(2n+2) + oxygen. For even n the primitive integer reaction doubles.
    $fuel='C'.($n===1?'':$n).'H'.(2*$n+2);
    $parsed=stemStudioReactionMatrix("Balance the equation: ___$fuel + ___O2 -> ___CO2 + ___H2O");
    $factor=$n%2?1:2;
    $format=fn($v)=>$v===1?'':$v;
    $expected=$format($factor).$fuel.' + '.$format(intdiv((3*$n+1)*$factor,2)).'O2 -> '.$format($n*$factor).'CO2 + '.$format(($n+1)*$factor).'H2O';
    expectImport(stemStudioReactionKey($parsed)===$expected,'Hydrocarbon '.$n);
}
foreach (range(1,6) as $a) foreach (range(1,6) as $b) {
    $factors=stemStudioProductFactors("Find each product. (x + $a)(x - $b)");
    $coef=stemStudioPolynomial(stemStudioExpandedProduct($factors));
    expectImport($coef=== [-$a*$b,$a-$b,1,0,0,0,0],'Polynomial '.$a.' '.$b);
}
foreach (['Find each product. (x + 5)(y + 6)','Find each product. (x + 3)(x + 2) and graph','Multiply. (4x^7)(5x^2)'] as $ambiguous) {
    expectImport(stemStudioProductFactors($ambiguous)===null,'Unsupported polynomial');
}
echo "20 reaction and 36 polynomial family checks passed\n";
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$legacy=['worksheetImport'=>true,'type'=>'essay','prompt'=>$intro.$word,'referenceKey'=>'42','answerCheck'=>'blind'];
$legacy['answerSeal']=stemStudioAnswerSeal($legacy);
expectImport(stemStudioVerification($legacy)===null,'Legacy seal on an inherited direction');
echo "Legacy import guard passed\n";
foreach ([
    '(3 - 6n⁵ - 8n⁴) - (-6n⁴ - 3n - 8n⁵)'=>'2n^5-2n^4+3n+3',
    '(5a+4)-(5a+3)'=>'1', '(x+x)-(2x)'=>'0', '(p²-2)+(1-p²)'=>'-1',
    '(3x²)+(x²-3x)'=>'4x^2-3x',
] as $text=>$expected) {
    $q=['prompt'=>"Simplify each expression.\n\n\\(".$text."\\)",'type'=>'essay'];
    $q['referenceKey']=stemStudioCalculatedReference($q);
    expectImport($q['referenceKey']===$expected && stemStudioVerification($q)!==null,'Sum key');
    $q['referenceKey']='wrong';
    expectImport(stemStudioVerification($q)===null,'Stale polynomial key');
}
foreach (['(x)+(y)','(x)-(x^7)','(x)+(2 3x)','(x)+(3x) Show work','(x)(2x)','(x)+(x/2)'] as $bad)
    expectImport(stemStudioPolynomialSum('Simplify. '.$bad)===null,'Unsafe polynomial sum');
foreach (['-(1 + 7x) - 6(-7 - x) = 36'=>'x = 5','-3(4x+3)+4(6x+1)=43'=>'x = 4',
    '-5(1-5x)+5(-8x-2)=-4x-8x'=>'x = -5','-6t=4'=>'t = -2/3','0x=0'=>'All real numbers.',
    '5m-7=5m'=>'No solution.','a+5=5'=>'a = 0'] as $equation=>$expected) {
    $q=['prompt'=>'**Solve each equation.** '.$equation,'type'=>'essay'];
    $q['referenceKey']=stemStudioCalculatedReference($q);
    expectImport($q['referenceKey']===$expected && stemStudioVerification($q)!==null,'Linear key '.$equation);
    $q['referenceKey']='wrong';
    expectImport(stemStudioVerification($q)===null,'Wrong linear key');
}
foreach (['3x^2=5','2x=3y','x=2 3','x=(2(3x))','xx=1','-x=','x=2=2','2x=1.2','3x=1 show work'] as $bad)
    expectImport(stemStudioLinearKey('Solve each equation. '.$bad)===null,'Unsafe linear key');
$tally='Balance each equation below by writing the correct coefficients. Ensure the number of atoms on both sides matches. $___ C₂H₆O + ___ O₂ → ___ CO₂ + ___ H₂O$ • Atom Count Before: • C: ___, H: ___ • O: ___ • Atom Count After: • C: ___, H: ___ • O: ___';
$reactionItem=['prompt'=>$tally,'type'=>'essay'];
$reactionItem['referenceKey']=stemStudioCalculatedReference($reactionItem);
expectImport($reactionItem['referenceKey']==="C2H6O + 3O2 -> 2CO2 + 3H2O\nBefore: C = 2, H = 6, O = 7\nAfter: C = 2, H = 6, O = 7",'Atom counts omitted');
expectImport(stemStudioVerification($reactionItem)!==null,'Atom count check');
$reactionItem['referenceKey']='C2H6O + 3O2 -> 2CO2 + 3H2O';
expectImport(stemStudioVerification($reactionItem)===null,'Incomplete key passed');
expectImport(stemStudioReactionMatrix(stemStudioPlainProblem($tally.' Show work'))===null,'Extra directions lost');
$prefix='Simplify. Your answer should contain only positive exponents. ';
foreach (['(2^3)^4 × 2^3'=>'32768','x^3y^{-4} × 4x^3y^3'=>'4x^6/(y)',
    '2x^{-2}y^{-4} × 2xy^3'=>'4/(xy)','(2y^2)^{-4}'=>'1/(16y^8)',
    '(y^{-2})^{-1}'=>'y^2','4 × 2^-1'=>'2','x^2 × x^-2'=>'1'] as $expr=>$expected) {
    expectImport(stemStudioPowerKey($prefix.$expr)===$expected,'Power calculation '.$expr);
}
foreach (['99^9','x^0','2^10','x/2','(x+1)^2','x^3-1','2 3','x ×','x=2','(3^4)^9'] as $bad)
    expectImport(stemStudioPowerKey($prefix.$bad)===null,'Unsafe power expression');
