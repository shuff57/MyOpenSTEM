<?php
// Synthetic layouts and answers only. No teacher uploads and no model calls.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/worksheetsharedcrop.php';
require_once __DIR__.'/../includes/worksheetgridproof.php';
require_once __DIR__.'/../includes/worksheetguidereview.php';
require_once __DIR__.'/../includes/worksheetpictureoptions.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$count=0;
function importGuard(bool $pass,string $why): void {
    global $count;
    if (!$pass) throw new LogicException($why);
    ++$count;
}

$meter="Record the readings on these thermometers.\n12)    13)    14)\n15)    16)    17)";
importGuard(stemStudioNumberedTasks($meter)===['count'=>6,'columns'=>3,'instruments'=>true,'first'=>12],
    'Instrument labels should not restart at 1');
foreach (['thermometers'=>'tables','13)'=>'14)','14)'=>'','16)'=>'16) answer','15)'=>"Find the mean\n15)"] as $from=>$to)
    importGuard(stemStudioInstrumentRows(str_replace($from,$to,$meter))===null,'Ambiguous instrument grid '.$from);
$reading=['prompt'=>$meter,'response'=>['kind'=>'written'],'figureRequired'=>true];
importGuard(str_contains(stemStudioReadingInstructions([$reading]),'small division'),'Missing estimate instructions');
foreach (['figureRequired'=>false,'parts'=>['temperature'],'response'=>['kind'=>'value']] as $key=>$value)
    importGuard(stemStudioReadingInstructions([[$key=>$value]+$reading])==='','Unrelated scale instruction '.$key);
$profile=['prompt'=>'Use the potential energy graph. Which reactant has the strongest bonds?'];
importGuard(str_contains(stemStudioWorksheetKeyContext([$profile]),'individual bond energies') &&
    !str_contains(stemStudioWorksheetKeyContext([['prompt'=>'Calculate the kinetic energy.']]),'individual bond energies'),
    'Scope of conditional energy comparison');
foreach (['radians'=>['Sketch the graph using radians. Phase shift, minimum and maximum.','y'],
          'parametric'=>['Sketch the curve for each pair of parametric equations.','x'],
          'limits'=>['Evaluate each limit.','lim']] as $kind=>[$title,$prefix]) {
    $sheet="$title\n2) $prefix = 8\n1) $prefix = 7\n3) $prefix = 2   4) $prefix = 3";
    importGuard(stemStudioNumberedTasks($sheet)===['count'=>4,'columns'=>2,'plots'=>$kind],'Displaced index '.$kind);
    foreach (['2)'=>'3)','1)'=>'','4)'=>'4.','3)'=>'3) unrelated','2)'=>'Example 2)'] as $from=>$to)
        importGuard(stemStudioPlotTasks(str_replace($from,$to,$sheet))===null,'Uncertain plot '.$kind.' '.$to);
}

$line='Answer the questions using the bar graph below.';
$pie='Answer the questions based on the pie chart below.';
$pages=[['number'=>3,'text'=>"$line\n11. Find the total.\n12. Show a sum.\n$pie"],
    ['number'=>4,'text'=>"13. Which is largest?\n14. Which is smallest?\n$line\n15. Explain.\n16. Compare."]];
$section=stemStudioTrailingChart($pages);
importGuard($section===[1=>['directions'=>$pie,'labels'=>[13,14,15,16],'through'=>14,
    'previousLabels'=>[11,12],'trailingChart'=>true]],'Scope of a chart at the bottom of a page');
foreach (['13.'=>'12.','15.'=>'17.','14.'=>'A.','13.'=>"Solutions\n13.",$line=>'Next graph.'] as $from=>$to) {
    $copy=$pages;
    $copy[1]['text']=str_replace($from,$to,$copy[1]['text']);
    importGuard(!stemStudioTrailingChart($copy),'Unproven heading '.$from);
}
$pages[1]['number']=6;
importGuard(!stemStudioTrailingChart($pages),'Nonconsecutive worksheet pages');

$grid='Draw the two vectors tip to tail and the resultant on the grid.';
$flow='Label the parts of the pump and trace the flow of water through it.';
$arrows='Add the missing arrows on this diagram.';
foreach ([$grid,$flow,$arrows] as $task) {
    importGuard(stemStudioStudentDrawing($task),'Missed drawing request');
    foreach (['Do not ',"Don’t ",'Optional. ','Explain the result. '] as $prefix)
        importGuard(!stemStudioStudentDrawing($prefix.$task),'Lost negation or writing request '.$prefix);
}
foreach (['Draw the vectors on the grid and measure the result.','Describe the flow through the pump.',
          'Label the parts of the pump and trace the flow of water through the tank.',
          'Draw the vectors on a grid or write the coordinates.'] as $task)
    importGuard(!stemStudioStudentDrawing($task),'Overwrote a separate response');
$id='studio-'.hash('sha256','paper');
$board=['type'=>'essay','worksheetImport'=>true,'sketch'=>['mode'=>'freehand'],'prompt'=>$grid,
    'diagram'=>['id'=>$id],'responseLayout'=>['owner'=>0,'figureBox'=>[10,20,450,350],'cropId'=>$id,
        'fields'=>[['kind'=>'drawing','box'=>[]]]]];
importGuard(stemStudioSketchSheet($board,0)==='pen-'.$id,'Wrong pen or background');
$optical=['prompt'=>'Ray diagram: locate the image.']+$board;
importGuard(stemStudioSketchSheet($optical,0)==='rays-'.$id,'Optical diagram lacks extension space');
importGuard(!stemStudioSketchSheet(['prompt'=>'Do not draw a ray diagram to locate the image.']+$board,0),
    'Negated instruction created an optical drawing');
importGuard(!stemStudioSketchSheet(['diagram'=>['id'=>$id,'source'=>'geometry-diagram']]+$optical,0),
    'Reconstructed diagram used as optical underlay');
foreach (['owner'=>1,'cropId'=>'changed','fields'=>[['kind'=>'value','box'=>[]]],'figureBox'=>[]] as $key=>$value) {
    $copy=$board;
    $copy['responseLayout'][$key]=$value;
    importGuard(stemStudioSketchSheet($copy,0)===null,'Used an unsafe sketch sheet '.$key);
}
$plot=['type'=>'choices','prompt'=>'Which interval in this histogram is empty?',
    'sourceCheck'=>['version'=>1,'pageHash'=>hash('sha256','page')]]+$board;
unset($plot['sketch']);
importGuard(stemStudioPrintedChoiceFigure($plot),'Did not retain original plot');
foreach (['approved'=>true,'sourceWarning'=>'Review the axis','qid'=>11,'prompt'=>'What is 3 + 4?',
        'diagram'=>['id'=>$id,'source'=>'geometry-diagram'],'sourceCheck'=>[],
        'responseLayout'=>['cropId'=>'different']] as $key=>$value)
    importGuard(!stemStudioPrintedChoiceFigure([$key=>$value]+$plot),'Reused a disputed plot '.$key);

function extraForms(string $prompt,string $key,array $others=[]): array {
    return stemStudioPartAccepts(['type'=>'string','blankanswer'=>$key,'prompt'=>$prompt],'',$others,false);
}
foreach ([['T   F'."\n".'A square has four sides. ___','T','true'],
          ["Motion\nT   F    An object at rest must have a net force. ___",'F','false'],
          ['T/F A square has four sides. ___','True','T'],
          ["An intersection is unique only when the lines are not parallel.\nTrue  False ___",'True','T'],
          ['True or false? ___','False','F'],['___ A square has four sides.','True','T'],
          ['Which class has fewer entries? ___','Class B','B'],
          ['Name the insect in the food web. ___','ladybird','ladybug'],
          ['What is the original source of energy in the food chain? ___','the Sun','sunlight']] as [$prompt,$key,$form]) {
    importGuard(in_array($form,extraForms($prompt,$key),true),'Rejected spelling '.$form);
    importGuard(!in_array($form,extraForms($prompt,$key,[$form]),true),'Overlapped a sibling '.$form);
}
foreach ([['Mark the point. ___','T','true'],['Use only the symbols T or F. ___','F','false'],
          ['T   F   Which point is closer? ___','T','true'],
          ['T   F   Find the coordinates. ___','T','true'],
          ["Write a letter.\nT   F   Water is a compound. ___",'T','true'],
          ['t   f   Other experimental variables. ___','F','false'],
          ['T    F   Time | Force. ___','F','false'],
          ['Which star is closest? ___','the Sun','sunlight'],['Which name is printed? ___','ladybird','ladybug'],
          ['State the full name. Which class won? ___','Class B','B']] as [$prompt,$key,$form])
    importGuard(!in_array($form,extraForms($prompt,$key),true),'Unjustified alternate '.$form);
foreach (['150¢'=>true,'150 cents'=>true,'0.015 dollars'=>false,'150 dollars'=>false,'150 g'=>false] as $given=>$ok)
    importGuard(stemStudioQuantityMatches($given,'$1.50','measure')===$ok,'Money scale '.$given);
$names='Identify the molecule and its functional group.';
$plate='Plate boundaries. Look at the oceanic plate.';
foreach ([
    ['propanoic','The molecule shown is ___ acid.',$names,'propanoic acid'],
    ['carboxyl','Its functional group is the ___ group.',$names,'carboxyl group'],
    ['ocean trench','(a) Feature 2 ___',$plate,'trench']
] as [$answer,$prompt,$direction,$form]) {
    $word=['type'=>'string','blankanswer'=>$answer,'prompt'=>$prompt];
    importGuard(in_array($form,stemStudioPartAccepts($word,$direction,[],true),true),'Complete label '.$form);
    foreach ([' Only one word.',' Use exactly the printed words.',' Use the word bank.'] as $restriction) {
        importGuard(!in_array($form,stemStudioPartAccepts($word,$direction.$restriction,[],true),true),'Constrained '.$form);
    }
    importGuard(!in_array($form,stemStudioPartAccepts($word,$direction,[$form],true),true),'Duplicate sibling '.$form);
    importGuard(!in_array($form,stemStudioPartAccepts($word,'',[],true),true),'Missing context '.$form);
}
$unit=['type'=>'string','blankanswer'=>'tesla','prompt'=>'The SI unit of magnetic field is the ___ (T).'];
importGuard(!in_array('T',stemStudioPartAccepts($unit,'',[],false),true),'Accepted the printed symbol in place of its name');
importGuard(!stemStudioQuantityMatches('150¢','$1.50','measure','$'),'Ignored a required currency unit');

// A stray word touching the crop edge is removable only when the
// neighboring instruction and a clear white gutter can both be proved.
$image=imagecreatetruecolor(1000,1000);
imagefill($image,0,0,0xffffff);
$bounds=[200,200,500,440];
$words=[[125,260,176,274,'Use'],[181,260,208,274,'these']];
imagefilledrectangle($image,184,263,206,270,0);
imagefilledrectangle($image,245,263,273,270,0);
$png=stemStudioCropInstructionEnds($image,$bounds,$words,'Use these graphs.');
$piece=imagecreatefromstring($png);
importGuard(imagecolorat($piece,0,64)===0xffffff && imagecolorat($piece,47,64)===0 &&
    imagecolorat($image,200,264)===0,'Changed the scan or removed part of a figure');
importGuard(!stemStudioCropInstructionEnds($image,$bounds,$words,'Other words.'),'No matching instruction');
imagesetpixel($image,210,265,0);
importGuard(!stemStudioCropInstructionEnds($image,$bounds,$words,'Use these graphs.'),'Clipped a connected mark');
imagesetpixel($image,210,265,0xffffff);

// Three short labels beside three empty boxes under one header.
require_once __DIR__.'/../includes/worksheettableproof.php';
$vertical=[[250,300,420],[480,300,420]];
$horizontal=[[300,250,480],[330,250,480],[420,250,480]];
foreach ($horizontal as [$y,$l,$r]) imageline($image,$l,$y,$r,$y,0);
foreach ($vertical as [$x,$t,$b]) imageline($image,$x,$t,$x,$b,0);
$boxes=[];
for ($r=1;$r<=3;++$r) {
    $y=300+30*$r;
    imagefilledrectangle($image,255,$y+6,268,$y+10,0);
    imageline($image,370,$y,370,$y+30,0);
    $boxes[]=['kind'=>'label','box'=>[370,$y+2,478,$y+28]];
}
$frame=[220,280,490,430];
$key='studio-'.hash('sha256','display');
$hash=hash('sha256','page');
$proof=static fn($img)=>[$hash,$frame,'studio-'.hash('sha256',stemStudioEncodePng(stemStudioTaskCrop($img,$frame)))];
$grid=['type'=>'multipart','worksheetImport'=>true,'sourcePage'=>1,'prompt'=>'Complete the table.',
    'parts'=>array_fill(0,3,['type'=>'string']),'diagram'=>['id'=>$key],
    'responseLayout'=>['owner'=>0,'cropId'=>$key,'figureBox'=>$frame,'fields'=>$boxes]];
$layout=['hash'=>$hash,'details'=>[$key=>$proof($image)],'grids'=>[[$horizontal,$vertical]]];
importGuard(stemStudioGridLabelColumn($grid,$layout,$image),'Original column and labels were not counted');
foreach (['hash'=>hash('sha256','replacement'),'details'=>[],'grids'=>[[$horizontal,$vertical],[$horizontal,$vertical]],
          'noHeader'=>[[[$horizontal[0],$horizontal[2]],$vertical]]] as $k=>$value)
    importGuard(!stemStudioGridLabelColumn($grid,[$k==='noHeader'?'grids':$k=>$value]+$layout,$image),'Grid evidence '.$k);
foreach (['approved'=>true,'qid'=>1,'sourcePage'=>2,'answerSeal'=>'stale','answerCheck'=>'fields'] as $k=>$value)
    importGuard(!stemStudioGridLabelColumn([$k=>$value]+$grid,$layout,$image),'Stale grid '.$k);
$misplaced=$grid;
$misplaced['responseLayout']['fields'][1]['box'][0]+=6;
importGuard(!stemStudioGridLabelColumn($misplaced,$layout,$image),'Unaligned answer boxes');
imagesetpixel($image,410,375,0);
importGuard(!stemStudioGridLabelColumn($grid,$layout,$image),'Different crop');
$layout['details'][$key]=$proof($image);
importGuard(!stemStudioGridLabelColumn($grid,$layout,$image),'Filled answer cell');

$list=['type'=>'multipart','worksheetImport'=>true,'title'=>'Page 1 · 8','points'=>2,'sourcePage'=>1,
    'prompt'=>'The two components of the mixture are ___ and ___.',
    'sourceWarning'=>_('The shared prompt contains a blank with no answer field. Move it into a part or add a part before assigning.'),
    'parts'=>[]];
foreach (['first'=>'salt','second'=>'water'] as $order=>$answer)
    $list['parts'][]=['type'=>'essay','points'=>1,'referenceKey'=>$answer,
        'prompt'=>"The two components of the mixture are ($order blank) ___"];
$copy=$list;
stemStudioWrittenList($copy);
importGuard(array_column($copy['parts'],'prompt')===['Blank 1','Blank 2'] &&
    str_contains($copy['parts'][1]['referenceKey'],'only once') && str_contains($copy['prompt'],'any order') &&
    array_sum(array_column($copy['parts'],'points'))===2,'Lost a response, rule or point');
foreach (['approved'=>true,'answerVerified'=>true,'qid'=>3,'responseLayout'=>[],'answerSeal'=>'stale',
          'parts'=>array_reverse($list['parts']),'prompt'=>'The two ordered components are ___ and ___.',
          'count'=>'The three components of the mixture are ___ and ___.','duplicate'=>'salt'] as $k=>$value) {
    $copy=$list;
    if ($k==='duplicate') $copy['parts'][1]['referenceKey']=$value;
    else $copy[$k==='count'?'prompt':$k]=$value;
    $before=$copy;
    stemStudioWrittenList($copy);
    importGuard($before===$copy,'Changed an ambiguous or teacher-owned list '.$k);
}
// Keep both pieces of a pictured choice question. No text or pixels from
// the exercise printed between them should appear on the student card.
$main=[250,100,750,350];
$choices=[100,650,900,800];
$header='<page number="1" height="1000" width="1000">'."\n";
$picture=static fn(int $x,int $y,int $w,int $h)=>
    '<image top="'.$y.'" left="'.$x.'" width="'.$w.'" height="'.$h.'" src="data:image/png;base64,AA==" />'."\n";
$a=$picture(250,100,500,250);
$b=$picture(100,650,800,150);
importGuard(StemStudioPictureOptions::strip($header.$b.$a,$main)===$choices,'Pictured choices lost their position');
foreach ([$a,$b,$a.$b.$b,$a.$b.$a,$a.$b.$header,$a.$picture(100,280,800,150),
          $a.$picture(800,650,800,150),$a.$picture(100,650,300,170),
          $b.$picture(204,100,500,250),$a.$b.'<image top="??" />'] as $i=>$body)
    importGuard(StemStudioPictureOptions::strip($header.$body,$main)===null,'Ambiguous pictured choices '.$i);
$scan=imagecreatetruecolor(1000,1000);
imagefill($scan,0,0,0xff0000);
imagefilledrectangle($scan,250,100,749,349,0x333333);
imagefilledrectangle($scan,100,650,899,799,0x444444);
$joined=imagecreatefromstring(StemStudioPictureOptions::join($scan,$main,$choices));
importGuard(imagesx($joined)===800 && imagesy($joined)===416 && imagecolorat($joined,150,0)===0x333333 &&
    imagecolorat($joined,149,0)===0xffffff && imagecolorat($joined,649,249)===0x333333 &&
    imagecolorat($joined,400,260)===0xffffff && imagecolorat($joined,0,266)===0x444444 &&
    imagecolorat($joined,799,415)===0x444444,'Composite included other material or clipped options');
foreach ([[$choices,$main],[$main,[]],[[],$choices],[$main,[100,340,900,490]],[$main,[100,650,900,679]]] as [$top,$bottom])
    importGuard(StemStudioPictureOptions::join($scan,$top,$bottom)===null,'Combined invalid or overlapping crops');
$stem="Points A, B, C, and D mark a path. At which position is speed greatest?";
$schematic=['kind'=>'schematic','owner'=>0,'box'=>$main,'settings'=>'','parts'=>[],'directions'=>'Use the figure.',
    'prompt'=>$stem."\nA) A\nB) B\nC) C\nD) D",'responses'=>[['kind'=>'value','box'=>[]]]];
$card=['worksheetImport'=>true,'sourcePage'=>1,'type'=>'essay','diagram'=>['id'=>'studio-'.str_repeat('3',64)],
    'prompt'=>$schematic['directions']."\n".$schematic['prompt'],
    'responseLayout'=>['fields'=>$schematic['responses'],'owner'=>0,'figureBox'=>$main]];
$r=$schematic;
$c=$card;
StemStudioPictureOptions::prepare($r,$c,$scan,'',1,false);
importGuard($c['diagram']===$card['diagram'] && $r['responses'][0]['kind']==='label' &&
    $c['responseLayout']['fields']===$r['responses'] && str_contains($c['prompt'],$stem."\nEnter the letter") &&
    !str_contains($c['prompt'],'A) A'),'Printed position task lost its letters or figure');
foreach (['qid'=>5,'approved'=>true,'verified'=>true,'worksheetImport'=>false,'sourcePage'=>2,
          'referenceKey'=>'A','answerCheck'=>'fields','prompt'=>'Teacher edit','sourceWarning'=>'Check',
          'diagram'=>['source'=>'redraw']+$card['diagram'],'responseLayout'=>['figureBox'=>$choices]+$card['responseLayout']] as $k=>$v) {
    $r=$schematic;
    $c=$before=[$k=>$v]+$card;
    StemStudioPictureOptions::prepare($r,$c,$scan,'',1,false);
    importGuard($c===$before && $r===$schematic,'Replaced reviewed or unrelated question '.$k);
}

$counts=['kind'=>'schematic','owner'=>0,'directions'=>'Use the particle diagram.','box'=>$main,
    'prompt'=>'A reaction is shown: 2CO + O₂ → 2CO₂.','credit'=>['total'=>'3','parts'=>[]],
    'parts'=>['(a) How many CO and O₂ molecules are in the Before box?','(b) Explain your reasoning.'],
    'responses'=>array_fill(0,2,['kind'=>'written','box'=>[]])];
$split=stemStudioSeparateMoleculeCounts($counts);
importGuard($split['parts']===['(a) How many CO molecules are in the Before box?',
    '(a) How many O₂ molecules are in the Before box?',$counts['parts'][1]] &&
    array_column($split['responses'],'kind')===['value','value','written'] &&
    $split['credit']===$counts['credit'] && $split['box']===$main &&
    stemStudioSeparateMoleculeCounts($split)===$split,'Molecule counts, weights or figure changed');
foreach (['weighted','owner','missing','repeated','embedded','combined','boxes','already','parts'] as $test) {
    $r=$counts;
    switch ($test) {
        case 'weighted': $r['credit']['parts']=['1','2']; break;
        case 'owner': $r['owner']=1; break;
        case 'missing': $r['prompt']='CO + O → CO₂'; break;
        case 'repeated': $r['parts'][0]=str_replace('O₂','CO',$r['parts'][0]); break;
        case 'embedded': $r['prompt']='H₂CO + O₂ → CO₂'; break;
        case 'combined': $r['directions']='Find the total.'; break;
        case 'boxes': $r['responses'][1]['box']=[50,50,80,80]; break;
        case 'already': $r['parts'][1]='(b) How many CO molecules are in the Before box?'; break;
        case 'parts': $r['parts'][]='(c) Discuss.'; break;
    }
    importGuard(stemStudioSeparateMoleculeCounts($r)===$r,'Unsafe particle split '.$test);
}
$ask='Match each quantity with its unit.';
$terms=['a. mass','b. time'];
$bank="A. seconds\nB. kilograms";
$match=['kind'=>'none','owner'=>0,'box'=>[],'directions'=>'Use each once.','credit'=>['total'=>'4','parts'=>['1','3']],
    'parts'=>$terms,'prompt'=>$ask."\n___ a. mass\n___ b. time\n".$bank,
    'responses'=>array_fill(0,2,['kind'=>'label','box'=>[]])];
$clean=stemStudioInventoryMatchList($match);
$normalized=$ask."\n"._('Write the matching letter for each item.')."\n".$bank;
importGuard($clean===array_replace($match,['prompt'=>$normalized]) && stemStudioInventoryMatchList($clean)===$clean,
    'Matching bank lost terms or unequal scoring');
$plain=['prompt'=>$ask."\n".$bank,'parts'=>['___ a. mass','___ b. time']]+$match;
importGuard(stemStudioInventoryMatchList($plain)===['prompt'=>$normalized]+$plain,'Printed blanks duplicated');
foreach (['mismatched'=>str_replace('mass','speed',$match['prompt']),
          'duplicate'=>str_replace('kilograms','seconds',$match['prompt']),
          'order'=>str_replace('B.','C.',$match['prompt']),
          'missing'=>str_replace("___ b. time\n",'',$match['prompt'])] as $k=>$text) {
    $r=['prompt'=>$text]+$match;
    importGuard(stemStudioInventoryMatchList($r)===$r,'Rewrote ambiguous match '.$k);
}
foreach (['directions'=>'Reuse each letter.','box'=>$main,'parts'=>['a. mass','___ b. time'],
          'responses'=>[['kind'=>'written','box'=>[]],$match['responses'][1]]] as $k=>$v) {
    $r=[$k=>$v]+$match;
    importGuard(stemStudioInventoryMatchList($r)===$r,'Rewrote a conflicting match '.$k);
}
importGuard(stemStudioUnitInstruction($normalized)==='' &&
    stemStudioUnitInstruction($normalized."\nInclude units in your answers.")==='required',
    'Letter responses confused with explicit unit instructions');
$variable=['type'=>'string','prompt'=>'b. variable','blankanswer'=>'B'];
importGuard(stemStudioLabelCase($variable,$normalized,[])===null &&
    stemStudioLabelCase($variable,$normalized."\nUse uppercase letters.",[])==='' &&
    stemStudioLabelCase($variable,$normalized,[['blankanswer'=>'b']])==='','Matching letters and symbol case');
importGuard(in_array('false',extraForms("T\nF ___",'F'),true) &&
    !in_array('F',stemStudioPartAccepts(['type'=>'string','blankanswer'=>'False','prompt'=>'True or false? ___'],
        'No abbreviations.',[],false),true),'Abbreviation directions ignored');

$earlier=['label'=>'1','prompt'=>'The orbital diagram shows a neutral atom. Identify the element.']+$schematic;
$later=['label'=>'2','prompt'=>"How many unpaired electrons does the atom in question 1 have?\nA) 2\nB) 4"]+$schematic;
$shared=stemStudioSharedColumnFigures([$earlier,$later]);
importGuard($shared[0]===$earlier && str_contains($shared[1]['prompt'],'neutral atom in the orbital diagram') &&
    str_ends_with($shared[1]['prompt'],"\nA) 2\nB) 4") && $shared[1]['box']===$main,'Lost orbital context or choices');
foreach (['directions'=>'Use the other figure.','box'=>$choices,'owner'=>1,'label'=>'3','prompt'=>'Find the mass.'] as $k=>$v) {
    $unchanged=[[$k=>$v]+$earlier,$later];
    importGuard(stemStudioSharedColumnFigures($unchanged)===$unchanged,'Reused unrelated orbital source '.$k);
}
$element=['worksheetImport'=>true,'sourcePage'=>1,'title'=>'Page 1','type'=>'multipart','points'=>2,
    'prompt'=>'Use the given atomic number.','parts'=>[
        ['prompt'=>'a. Identify the element.','type'=>'essay','points'=>1],
        ['prompt'=>'b. Explain.','type'=>'essay','points'=>1,'referenceKey'=>'Describe the evidence.']],
    'responseLayout'=>['fields'=>[['kind'=>'label','box'=>[]],['kind'=>'written','box'=>[]]],'owner'=>0,'figureBox'=>[]]];
$c=$element;
$c['parts'][0]=stemStudioKeyedPart($c['parts'][0],'label','label','Oxygen',$c,0);
importGuard($c['parts'][0]['blankalt1']==='O' && stemStudioGuideFields($c)[0]['alternates']===['O'],
    'Element alternate lost before independent review');
$c['parts'][0]['casesensitive']='1';
importGuard(stemStudioGuideFields($c)===null,'Added a symbol to a case-sensitive guide');
foreach ([['Use full names.','Oxygen'],['Use the diagram.','Chlorine'],['Use words only.','Carbon']] as [$prompt,$key]) {
    $c=['prompt'=>$prompt]+$element;
    $part=stemStudioKeyedPart($c['parts'][0],'label','label',$key,$c,0);
    importGuard(empty($part['blankalt1']),'Allowed an ambiguous or forbidden symbol '.$key);
}
$direction="Directions: Use the graph and table where they are given. ";
importGuard(!stemStudioDirectedVisual($direction.'Select the definition of mass.',''),'Conditional heading became an artifact');
foreach (['Read the graph below.','Use the table above.','Use diagram 3.'] as $text)
    importGuard(stemStudioDirectedVisual($direction.$text,''),'Conditional heading masked a real citation');
$work="Directions: Use the curves. Show all calculations.\nSection 2\n";
foreach (['The ___ is the place where two lines meet.',"T   F\nObjects at rest have zero velocity.",
    'Is it a suitable indicator for this titration?',
    'What is the pH at the equivalence point of a strong acid-strong base titration at 25 °C?'] as $task)
    importGuard(!stemStudioRequestsWork($work.$task),'General calculation heading on a conceptual question');
foreach (['Calculate the pH.',"T F\nThe slope of y = 3x is 4.",'Explain why. Show all calculations.',
    'The ___ is the result of 10 + 3.','Calculate the value. Show all calculations.'] as $task)
    importGuard(stemStudioRequestsWork($work.$task),'Dropped calculation demand');
importGuard(stemStudioRequestsWork("Show all calculations.\nThe ___ is the total."),'Dropped local calculation demand');
$origin=['label'=>'1','kind'=>'schematic','settings'=>'','owner'=>0,'directions'=>'Keep the curve.',
    'prompt'=>'An acid is titrated with a base.','parts'=>['Find the pH.'],'box'=>[100,120,200,310]];
$later=['label'=>'2','prompt'=>"Question 1: An acid is titrated with a base.\nAn indicator turns red.",
    'parts'=>['Is it a good indicator for the titration in question 1?','Explain.']]+$origin;
$local=stemStudioLocalScienceContext([$origin,$later]);
importGuard($local[0]===$origin && $local[1]['parts'][0]==='Is it a good indicator for this titration?' &&
    $local[1]['prompt']==="An acid is titrated with a base.\nAn indicator turns red.",'Local titration setup');
foreach (['box'=>[100,120,201,310],'owner'=>1,'settings'=>'altered','directions'=>'From an earlier step',
    'label'=>'3','prompt'=>'Another acid is titrated with a base.'] as $key=>$value) {
    $pair=[[$key=>$value]+$origin,$later];
    importGuard(stemStudioLocalScienceContext($pair)===$pair,'Borrowed unrelated setup '.$key);
}
$given="Two substances react.\nReaction: X + Y ⇌ Z";
$first=['prompt'=>$given."\nStarting concentrations are provided."]+$origin;
$next=['kind'=>'none','box'=>[],'prompt'=>"Question 1: $given\n\nK for the reaction in question 1 exceeds one.",
    'parts'=>[]]+$later;
$local=stemStudioLocalScienceContext([$first,$next]);
importGuard($local[1]['prompt']===$given."\n\nK for this reaction exceeds one.",'Copied reaction statement');
foreach (['reaction in question 1'=>'reaction in question 10','X + Y'=>'X + 2Y',
    'the reaction'=>'your answer','Two substances'=>'Different substances'] as $from=>$to) {
    $pair=[$first,['prompt'=>str_replace($from,$to,$next['prompt'])]+$next];
    importGuard(stemStudioLocalScienceContext($pair)===$pair,'Accepted incomplete reaction context '.$from);
}
foreach (['Orbital notation with arrows','b) Iron: orbital notation with arrows'] as $task)
    importGuard(stemStudioStudentDrawing($task),'Lost an orbital sketch');
foreach (['Orbital notation','Noble gas notation','Explain orbital notation with arrows.',
    'Orbital notation with arrows or text','Do not use orbital notation with arrows.'] as $task)
    importGuard(!stemStudioStudentDrawing($task),'Converted an unrelated response into a sketch');
$asks=[['index'=>4,'fields'=>[['field'=>1],['field'=>2]]]];
$pieces=[];
foreach ([1,2] as $id) $pieces[]=['index'=>4,'fields'=>[['field'=>$id,'status'=>'definite',
    'answer'=>'Answer '.$id,'basis'=>'Independent calculation.']]];
$join=static fn($rows)=>StemStudioGuideReview::singleFieldRows($asks,['results'=>$rows]);
importGuard($join($pieces)===[['index'=>4,'fields'=>[$pieces[0]['fields'][0],$pieces[1]['fields'][0]]]],
    'Split proposal was lost');
foreach ([[$pieces[0]],[$pieces[1],$pieces[0]],[$pieces[0],$pieces[0]],
    [$pieces[0],['source'=>'agree']+$pieces[1]],[$pieces[0],['index'=>5]+$pieces[1]],
    [$pieces[0],['fields'=>[['verdict'=>'agree']+$pieces[1]['fields'][0]]]+$pieces[1]]] as $bad)
    importGuard($join($bad)===null,'A partial, reordered or disputed proposal was joined');
importGuard(StemStudioGuideReview::singleFieldRows([...$asks,...$asks],['results'=>$pieces])===null,
    'Combined proposals for different questions');
// Summary statistics are givens in a sample size or interval problem.
foreach (['What sample size is needed to be within 2 grams of the mean with 90% confidence? The standard deviation is 8 grams.',
    'Find the sample size needed to estimate the population mean to within 1/4 of a standard deviation with 95% confidence.',
    'A sample of 40 has a mean of 12 days with a standard deviation of 3 days. Find a 95% confidence interval.'] as $text) {
    importGuard(stemStudioInferenceGivens($text) && !stemStudioDeviationRequest($text) && !stemStudioMeasureRequest($text),'Given statistic became a request');
    importGuard(!stemStudioStatisticsConflict(['worksheetImport'=>true,'type'=>'essay','prompt'=>$text,'referenceKey'=>'44']),'Inference problem held');
}
foreach (['Find the standard deviation, then find a 95% confidence interval. The mean is 12.',
    'The data are 4, 5, 9, 12. Find a 95% confidence interval. The standard deviation is 3.',
    'Find the sample size. What is the mean if the standard deviation is 3?',
    'The standard deviation is 3. Explain how the standard deviation changes and find the sample size.',
    'The standard deviation is 3. Find the variance.'] as $text)
    importGuard(!stemStudioInferenceGivens($text),'Missed a statistic request '.$text);
// A teacher-graded key already in the printed form.
$form=static fn($prompt,$key,$type='essay')=>stemStudioResponseFormatWarning(['worksheetImport'=>true,'type'=>$type,'prompt'=>$prompt,
    ($type==='essay'?'referenceKey':'blankanswer')=>$key]);
foreach ([['Give a fraction in simplest form. ___','3/5'],['Give fractions in simplest form. sin A ___','−4/7'],
    ['Give fractions in simplest form. Which quadrant? ___','II']] as [$text,$key]) importGuard($form($text,$key)==='','Written form held '.$key);
foreach ([['Give a fraction in simplest form. ___','6/10'],['Give a fraction in simplest form. ___','0.6'],['Give a fraction in simplest form. ___','4/1'],
    ['Give fractions in simplest form. ___','three fifths'],['Give a fraction in simplest form. ___','II']] as [$text,$key])
    importGuard($form($text,$key)!=='','Wrong written form '.$key);
importGuard($form('Give a fraction in simplest form. ___','3/5','string')!=='','Automatic text field skipped the form');
// The word "allele" in a description is not a gene symbol.
$genes="Match each process.\n"._('Write the matching letter for each item.')."\nA. makes new alleles\nB. chance";
importGuard(stemStudioLabelCase(['type'=>'string','blankanswer'=>'B','prompt'=>'___ a. drift'],$genes,[])===null,'Matching letter became a genotype');
foreach ([['B','Which allele is dominant? ___'],['b','___ a. drift']] as [$key,$text])
    importGuard(stemStudioLabelCase(['type'=>'string','blankanswer'=>$key,'prompt'=>$text],$key==='b'?$genes:'',[])==='','Lost genotype case');
// A printed threshold and a stated position are not competing results.
$few='What percent have 3 or fewer pets?';
$number=static fn($n)=>['type'=>'number','answer'=>$n];
$report="Pets 3 or fewer: 2 + 5 + 7 = 14.\nPercent: 14/20 × 100 = 70%.\nFinal answer: ";
importGuard(stemStudioNumericReportMatches($number('70'),$report.'70%',$few,'%'),'Printed threshold read as doubt');
foreach ([['70',$report.'65%',$few],['70',$report.'70% or 65%',$few],['3',"Final answer: 3 or fewer",$few],
    ['70',$report.'70%','What percent have pets?'],['70',"Either 3 or fewer.\nFinal answer: 70%",$few]] as [$key,$text,$ask])
    importGuard(!stemStudioNumericReportMatches($number($key),$text,$ask,'%'),'Uncertain result accepted '.$text);
$sides=['f(1) ___','Left limit ___'];
importGuard(!stemStudioPrintedClaimConflict($sides,1,$number('3'),"Approaching x = 1 from the left, f nears (1, 3).\nFinal answer: 3",null),'A position became a result');
importGuard(stemStudioPrintedClaimConflict($sides,1,$number('3'),'Left limit = 1',null),'A stated result was ignored');
// A value read by eye from a picture never gets an exact-match grade.
$crop=['diagram'=>['id'=>'studio-'.str_repeat('a',64),'alt'=>'Graph']];
foreach (['Read the concentration of A from the graph. [A] = ___ M','Estimate the half-life from the curve. ___ s'] as $ask) {
    importGuard(stemStudioPictureReading($crop,['prompt'=>$ask]),'Estimate treated as exact '.$ask);
    importGuard(!stemStudioPictureReading(['diagram'=>['source'=>'dot-plot']+$crop['diagram']],['prompt'=>$ask]) &&
        !stemStudioPictureReading([],['prompt'=>$ask]),'Printed data became an estimate '.$ask);
}
foreach (['Find the slope of the line in the graph. ___','Read the exact value from the graph. ___','Read the paragraph. How many bars are in the graph? ___'] as $ask)
    importGuard(!stemStudioPictureReading($crop,['prompt'=>$ask]),'Exact task became an estimate '.$ask);
$reads=['label'=>'1','kind'=>'schematic','settings'=>'','owner'=>0,'directions'=>'','box'=>[100,100,300,300],
    'prompt'=>"Reaction: A ⇌ B\nK expression: K = ___\n[A]eq = ___ M [B]eq = ___ M\nK = ___\nCurves are drawn.",
    'parts'=>['(a) Write the K expression. K = ___','(b) Read the equilibrium concentration of A from the graph. [A]eq = ___ M',
        '(b) Read the equilibrium concentration of B from the graph. [B]eq = ___ M','(c) Estimate K. K = ___'],
    'responses'=>array_fill(0,4,['kind'=>'value','box'=>[]])];
$row=stemStudioFigureBlanks($reads);
importGuard(array_column($row['responses'],'kind')===['value','written','written','value'] && !str_contains($row['prompt'],'___') &&
    stemStudioFigureBlanks($row)===$row,'Graph concentrations need a teacher guide');
$swapped=['parts'=>[$reads['parts'][0],$reads['parts'][2],$reads['parts'][1],$reads['parts'][3]]]+$reads;
importGuard(stemStudioFigureBlanks($swapped)===$swapped,'Swapped species were merged');
// A sample size can repeat the group named by the question, nothing else.
$ask='Animals are fed grain. What sample size is needed to be within 1.5 pounds with 95% confidence? The standard deviation is 7 pounds.';
$sample=['type'=>'essay','prompt'=>$ask,'referenceKey'=>'84'];
importGuard(!stemStudioScalarNeedsReview($sample,"n = 83.66. Round up to 84 animals.\nFinal answer: 84 animals"),'Count noun treated as a unit');
foreach (['Final answer: 83 animals','Final answer: 84 pounds','Final answer: 84 boxes','Final answer: 84 or 85 animals'] as $said)
    importGuard(stemStudioScalarNeedsReview($sample,$said),'Wrong sample size accepted '.$said);
importGuard(stemStudioScalarNeedsReview(['prompt'=>'Animals weigh 7 pounds. Find the total.']+$sample,'Final answer: 84 animals'),'Unrelated count noun was dropped');
echo "$count additional worksheet checks passed\n";
