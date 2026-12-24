<?php
// Answer fields a page reading returned must reach the draft, or the card is held.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
function stemStudioText($s,$length,$required=false) {return $s;}
function fieldsAssert($ok,$label) {if (!$ok) throw new RuntimeException($label);}
function stemStudioModelReady($task='draft'): bool {return true;}
function stemStudioModelSettings(): array {return ['document'=>StemStudioWorksheetModels::models()];}
function stemStudioModel($prompt,$input,$role,$schema,$images=null) {
    global $rows,$mode;
    if (isset($input['page'])) return ['results'=>$rows];
    if (isset($input['repairs'])) {
        $row=$rows[$input['repairs'][0]['entry']['index']];
        $row['prompt']='Corrected: what is 4 + 4? ___';
        return ['results'=>[$row]];
    }
    if (isset($input['cards'])) return ['results'=>array_map(static function ($card) use ($role,$mode) {
        $text=$card['prompt'];
        return ['index'=>$card['index'],'clean'=>!($mode==='unclean-held' && str_contains($text,'Name two')),
            'supported'=>!($mode==='unsupported' && str_contains($text,'2 + 3')),
            'matches'=>!(str_starts_with($mode,'repair') && str_contains($text,'4 + 4') && $role!=='draft'),
            'responseCount'=>max(1,count($card['parts'])),'credit'=>['total'=>'','parts'=>[]],
            'evidence'=>'Compared every printed blank and value against the page.'];
    },$input['cards'])];
    if (isset($input['questions'])) return ['keys'=>array_map(static fn($q)=>['index'=>$q['index']]+
        (isset($q['requestedFields'])?['type'=>'multipart','answer'=>'','fields'=>array_map(
            static fn($f)=>['field'=>$f['field'],'type'=>'number','answer'=>'5'],$q['requestedFields'])]:
        ['type'=>'number','answer'=>'5','fields'=>[]]),$input['questions'])];
    foreach (['problems'=>['solution'=>"The sum is 5.\nFinal answer: 5"],
        'pairs'=>['check'=>'The sum agrees.','verdict'=>'agree']] as $kind=>$answer)
        if (isset($input[$kind])) return ['results'=>array_map(static fn($q)=>['index'=>$q['index']]+
            (isset($q['requestedFields'])?['fields'=>array_map(static fn($f)=>['field'=>$f['field']]+$answer,
                $q['requestedFields'])]:$answer),$input[$kind])];
    throw new RuntimeException('No model in this test');
}
$CFG['GEN']=['filesigsecret'=>[str_repeat('k',32)],'stem_worksheet_cheaper_key_file'=>'unused',
    'stem_worksheet_sonnet'=>true];
StemStudioWorksheetModels::$active=true;
$path=__DIR__.'/../img/studio/spring.png';
$value=['kind'=>'value','box'=>[]];
$base=['directions'=>'Answer.','settings'=>'','credit'=>['total'=>'','parts'=>[]],'kind'=>'none','box'=>[],'owner'=>0,'parts'=>[]];
$row=static fn($i,$prompt,$fields,$more=[])=>$more+['index'=>$i,'label'=>(string)($i+1),'prompt'=>$prompt,
    'responses'=>array_fill(0,$fields,$value)]+$base;
$good=$row(0,'What is 2 + 3? ___',1);
// Two response fields for one blank and no parts is a rejected card.
$bad=$row(1,'Name two primes. ___',2);
$run=static function (array $set,string $name) use (&$rows,&$mode,$path) {
    $rows=$set;
    $mode=$name;
    StemStudioWorksheetModels::$reviewsLeft=2;
    return stemStudioInventoryPage($path,1,'Test');
};

// One rejected card stays on the page as held. The rest keep their result.
$draft=$run([$good,$bad],'ok');
fieldsAssert($draft && count($draft['questions'])===2,'A rejected card lost the page');
[$kept,$held]=$draft['questions'];
fieldsAssert(isset($kept['sourceCheck']) && empty($kept['sourceWarning']),'The good card was held');
fieldsAssert(!empty($held['sourceWarning']) && !isset($held['sourceCheck']) && !$held['verified'] &&
    str_contains($held['prompt'],'Name two primes'),'The rejected card was not held');
$drawn=$run([$good,['kind'=>'table','box'=>[10,10,960,960]]+$bad],'ok');
fieldsAssert($drawn && isset($drawn['questions'][1]['diagram']) && !empty($drawn['questions'][1]['sourceWarning']),
    'The held card lost its picture');
fieldsAssert($run([$bad],'ok')===null,'A page with no usable card was kept');
fieldsAssert($run([$good,$bad],'unsupported')===null,'A held card excused a missing exercise');
fieldsAssert($run([$good,$bad],'unclean-held')===null,'A held card which shows an answer was kept');
$repaired=$run([$good,$bad,$row(2,'What is 4 + 4? ___',1)],'repair');
fieldsAssert($repaired && str_starts_with($repaired['questions'][2]['prompt'],"Answer.\nCorrected") &&
    isset($repaired['questions'][0]['sourceCheck']) && !empty($repaired['questions'][1]['sourceWarning']) &&
    !isset($repaired['questions'][1]['sourceCheck']),'A repair beside a held card');
// The hold is still there after keys are written and checked.
$draft=$run([$good,$bad],'ok');
stemStudioCompleteKeys($draft);
stemStudioCheckImportedAnswers($draft,['pages'=>[]],[1=>$path]);
[$kept,$held]=$draft['questions'];
fieldsAssert(!empty($kept['verified']),'The control card was not verified, so the hold proves nothing');
// Agreeing readers may check the key. The source hold still stands.
fieldsAssert(!empty($held['sourceWarning']) && !isset($held['sourceCheck']) && empty($held['verified']) &&
    empty($held['approved']),'Checking released a held card');
echo "Rejected cards are held beside the good ones\n";

// A reading may write each part's blank line in the shared prompt as well.
// Those are the same answers, so every card keeps one field for each.
$shapes=[
    'circuit lines'=>["Series circuit: 60v battery, R₁ = 6Ω.\nR_T = ___   I_T = ___\nI₁ = ___   I₂ = ___\nV₁ = ___",
        ['R_T = ___','I_T = ___','I₁ = ___','I₂ = ___','V₁ = ___'],'Series circuit: 60v battery'],
    'lettered line'=>["What is the acceleration of the car in each section?\na ___   b ___   c ___   d ___",
        ['a ___','b ___','c ___','d ___'],'acceleration of the car'],
    'section line'=>["What is the velocity in these sections?\na-b ___   c-d ___   e-f ___",
        ['a-b ___','c-d ___','e-f ___'],'velocity in these sections'],
    'one a line'=>["Series circuit.\nR_T = ___\nI_T = ___",['R_T = ___','I_T = ___'],'Series circuit'],
    'inside a sentence'=>["How far does the cart move in section b-c? ___ e-f? ___",['b-c? ___','e-f? ___'],
        'section b-c? e-f?']];
foreach ($shapes as $name=>[$prompt,$parts,$kept]) {
    $draft=$run([$row(0,$prompt,count($parts),['parts'=>$parts])],'ok');
    $q=$draft['questions'][0]??null;
    fieldsAssert($q && $q['type']==='multipart' && count($q['parts'])===count($parts) && empty($q['sourceWarning']) &&
        isset($q['sourceCheck']) && !preg_match('/___/',$q['prompt']) && str_contains($q['prompt'],$kept),
        "Restated part blanks lost the fields: $name");
}
// A shared blank which no part writes out is its own answer. The card is
// held, and holding it still keeps one field for each part.
$draft=$run([$good,$row(1,"Total: ___\nR = ___  I = ___",2,['parts'=>['R = ___','I = ___']])],'ok');
$q=$draft['questions'][1];
fieldsAssert($q['type']==='multipart' && count($q['parts'])===2 && str_contains($q['prompt'],'Total: ___') &&
    !empty($q['sourceWarning']) && !isset($q['sourceCheck']),'A separate shared blank was dropped or parts merged');
$draft=$run([$good,['owner'=>9]+$row(1,'Name each.',3,['parts'=>['One','Two','Three']])],'ok');
$q=$draft['questions'][1];
fieldsAssert($q['type']==='multipart' && count($q['parts'])===3 && !empty($q['sourceWarning']),'Holding merged the parts');
// Keys and agreeing checks reach its fields. The hold still stands.
stemStudioCompleteKeys($draft);
stemStudioCheckImportedAnswers($draft,['pages'=>[]],[1=>$path]);
[$kept,$held]=$draft['questions'];
fieldsAssert(!empty($kept['verified']) && array_column($held['parts'],'number')===['5','5','5'],
    'Keys or checks did not run, so the hold proves nothing');
fieldsAssert(!empty($held['sourceWarning']) && !isset($held['sourceCheck']) && empty($held['verified']) &&
    empty($held['approved']),'Checking released a held multipart card');
$one=stemStudioContextRows([$row(0,"Start with x = ___",2,['parts'=>['x = ___','Explain.']])])[0];
fieldsAssert(str_contains($one['prompt'],'___'),'One short repeat was taken as a restatement');
$plan=static function (string $direction,array $parts) use ($value) {
    $q=['type'=>'essay','points'=>1,'worksheetImport'=>true,'prompt'=>$direction."\n".implode("\n",$parts)];
    $row=['kind'=>'schematic','owner'=>0,'box'=>[10,10,960,960],'parts'=>$parts,
        'responses'=>array_fill(0,count($parts),$value)];
    return stemStudioInventoryLayout($q,$row,$direction)?$q:null;
};
$spots=array_map(static fn($i)=>"Middle row, symbol $i from the left",range(1,15));
$pedigree=$plan('Write the genotypes of each individual on the pedigree.',$spots);
fieldsAssert($pedigree && count($pedigree['parts'])===15 && $pedigree['parts'][0]['type']==='string',
    'Fifteen genotype positions were not planned');
foreach (['How many children does each couple have?','Identify the pressure at each gauge.',
    'Label each angle with its measure.'] as $numbers)
    fieldsAssert($plan($numbers,$spots)===null,"Numbers were planned as names: $numbers");
// Parts of one question never blank another question's own short line.
$pair=static fn($stem,$parts)=>['stem'=>$stem,'kind'=>['Multipart'=>['parts'=>array_map(
    static fn($p)=>['stem'=>$p,'kind'=>[]],$parts)]]];
$own=['x = ___','y = ___'];
$trace=['pages'=>[['questions'=>[$pair('Solve.',$own),$pair("x = ___   y = ___",['Explain.'])]]]];
stemStudioSplitTableParts($trace);
fieldsAssert(substr_count($trace['pages'][0]['questions'][1]['stem'],'___')===2,'Another question blanked real answers');
$trace=['pages'=>[['questions'=>[$pair("x = ___   y = ___",$own)]]]];
stemStudioSplitTableParts($trace);
fieldsAssert(!str_contains($trace['pages'][0]['questions'][0]['stem'],'___'),'Its own restated line was kept');

// Context cells and sentences. A real answer space is never removed.
$table=" | Yes | No\nBoys | 4 | ___\nGirls | ___ | 6";
$context=stemStudioContextRows([$row(0,"___ | Yes | No\nBoys | 4 | ___",0,['kind'=>'table'])])[0];
fieldsAssert(preg_match_all('/___/',$context['prompt'])===1 && str_contains($context['prompt'],'4 | ___'),'Corner cell or a real cell');
$alone=stemStudioContextRows([$row(0,"How many boys?\n".$table,1,['kind'=>'table'])])[0];
fieldsAssert(substr_count($alone['prompt'],'___')===2,'An unsure blank cell was removed');
$shared=stemStudioContextRows([$row(0,"Complete the table.\n".$table,0,['kind'=>'table']),
    $row(1,"How many boys said yes?\n".$table,1,['kind'=>'table'])]);
fieldsAssert(substr_count($shared[0]['prompt'],'___')===2 && substr_count($shared[1]['prompt'],'(blank)')===2,'Shared table context');
$intro="The sum of 2 and 3 is ___.";
$restated=stemStudioContextRows([$row(0,$intro,1,['parts'=>['a. The sum of 2 and 3 is ___.']])])[0];
fieldsAssert(str_contains($restated['prompt'],'(blank)') && str_contains($restated['parts'][0],'___'),'Restated introduction');
$other=stemStudioContextRows([$row(0,$intro,2,['parts'=>['a. The product of 2 and 3 is ___.']])])[0];
fieldsAssert(str_contains($other['prompt'],'___'),'An unrestated blank was removed');
$twice=stemStudioContextRows([$row(0,'Fill in.',2,['parts'=>
    array_fill(0,2,'___ and ___ are found inside the nucleus.')])])[0];
fieldsAssert(!empty($twice['_hold']) && substr_count(implode(' ',$twice['parts']),'___')===2,'One sentence, two blanks');

// Two named quantities are two answers.
$two=stemStudioNamedQuantityRow($row(0,'A cube has side 2. Find the volume and surface area.',1));
fieldsAssert(count($two['parts'])===2 && count($two['responses'])===2,'Two quantities kept one field');
foreach (['Find the x-intercepts.','Find the mean and median and mode.','Find the volume and volume.',
    'Find the radius or diameter.','Find the two numbers.'] as $single)
    fieldsAssert(stemStudioNamedQuantityRow($row(0,$single,1))['parts']===[],"Split a single request: $single");

// Numeric requests are marked numeric. Explanations are not.
foreach (['How many protons are there? ___','What is the total?','What percent said yes?'] as $asked)
    fieldsAssert(stemStudioNumericRequest(['type'=>'essay','prompt'=>$asked]),"Not numeric: $asked");
foreach (['Explain how many ways there are.','What is the name of the atom?','Which number is larger and why?'] as $asked)
    fieldsAssert(!stemStudioNumericRequest(['type'=>'essay','prompt'=>$asked]),"Marked numeric: $asked");

// Only the solver's copy is marked. The field keeps one address for the writer.
$sum=['type'=>'multipart','parts'=>[['type'=>'number','prompt'=>'Mass'],['type'=>'essay','prompt'=>'Why?']]];
$plain=stemStudioFieldRequests($sum);
fieldsAssert(array_column($plain,'kind')===['response','response'] &&
    array_column(stemStudioSolverFields($sum,$plain),'kind')===['value','response'],'Numeric marking');

// Lost fields are held whichever route built the card.
$card=static fn($more)=>$more+['title'=>'Page 1 · 1','type'=>'essay','prompt'=>'Find a and b.','worksheetImport'=>true,
    'sourcePage'=>1,'verified'=>true,'answerVerified'=>true,'sourceCheck'=>['version'=>1]];
$held=static function (array $questions,array $expected=[]) {
    $draft=['questions'=>$questions];
    stemStudioHoldLostFields($draft,$expected?[1=>['expected'=>$expected]]:[]);
    return array_map(static fn($q)=>!empty($q['sourceWarning']) && !isset($q['sourceCheck']),$draft['questions']);
};
$parts=static fn(...$prompts)=>['type'=>'multipart','parts'=>array_map(static fn($p)=>['type'=>'essay','prompt'=>$p],$prompts)];
fieldsAssert($held([$card(['prompt'=>'___ plus ___ is 5.'])])===[true],'Two blanks, one field');
fieldsAssert($held([$card($parts('a. ___ apples','b. ___ pears'))])===[false],'Matching fields were held');
fieldsAssert($held([$card($parts('The ___ and the other have equal mass.','The ___ and the other have equal mass.'))])===[true],
    'Two parts with one sentence');
// The first reading of a two-quantity line counts two fields on any route.
$cube=stemStudioInventoryExpectations([$row(0,'A cube has side 2. Find the volume and surface area.',1)]);
$merged=['prompt'=>'A cube has side 2. Find the volume and surface area.'];
fieldsAssert($cube[0]['fields']===2 && $held([$card($merged)],$cube)===[true],'Merged quantities were released');
fieldsAssert($held([$card($merged+$parts('Volume: ___','Surface area: ___'))],$cube)===[false],'Two quantity fields were held');
$expected=static fn($n,$text='Find a and b.')=>[['label'=>'1','fields'=>$n,'text'=>$text]];
fieldsAssert($held([$card([])],$expected(2))===[true],'Fewer fields than the first reading');
fieldsAssert($held([$card($parts('a. Find a.','b. Find b.'))],$expected(2))===[false],'Complete card was held');
fieldsAssert($held([$card([])],$expected(3,'Something else entirely unrelated words'))===[true],'Unplaced card, short page');
$grid=['type'=>'table','table'=>['rows'=>[['','Name'],['1',['answer'=>'a']],['2',['answer'=>'b']]]]];
fieldsAssert($held([$card($grid)],$expected(2))===[false],'Table cells are fields');
fieldsAssert($held([$card(['approved'=>true])],$expected(2))===[false],'An approved card changed');

// Table parts become questions. Uncertain shared blanks stay.
$gridText="x | y\n1 | ___\n2 | ___";
$trace=static fn($stem,$part)=>['pages'=>[['questions'=>[['stem'=>$stem,'kind'=>['Multipart'=>['parts'=>[
    ['stem'=>$part,'kind'=>[]],['stem'=>'b. Explain the pattern.','kind'=>[]]]]]]]]]];
$split=$trace('Use the rule.',"a. Complete the table.\n".$gridText);
stemStudioSplitTableParts($split);
fieldsAssert(count($split['pages'][0]['questions'])===2 &&
    substr_count($split['pages'][0]['questions'][0]['stem'],'___')===2,'Table part was not split');
$kept=$trace("Start: x = ___\nUse this rule for the sequence: ___",'a. Say more.');
stemStudioSplitTableParts($kept);
fieldsAssert(substr_count($kept['pages'][0]['questions'][0]['stem'],'___')===2,'A first shared blank was removed');
$open=$trace("Complete.\nx | y\n3 | ___",'a. Complete the table.'."\n".$gridText);
stemStudioSplitTableParts($open);
fieldsAssert(count($open['pages'][0]['questions'])===1 &&
    str_contains($open['pages'][0]['questions'][0]['stem'],'___'),'A table nobody else completes was blanked');

// A sheet title is dropped only to read the equation, and each printed blank
// then has a numbered box which the atom counts can check.
$sheet="Balancing Practice\nBalance the following chemical equations.\n___ N₂ + ___ H₂ → ___ NH₃";
fieldsAssert(str_starts_with(stemStudioWithoutSheetTitle($sheet),'Balance the'),'Title kept');
fieldsAssert(stemStudioWithoutSheetTitle("Find the molar mass.\nAdd them.")==="Find the molar mass.\nAdd them.",'Text dropped');
$q=['type'=>'essay','points'=>1,'worksheetImport'=>true,'prompt'=>$sheet,'responseLayout'=>['fields'=>[$value]]];
stemStudioNumberedBalanceCard($q);
fieldsAssert($q['type']==='multipart' && count($q['parts'])===3 && count($q['responseLayout']['fields'])===3 &&
    str_contains($q['prompt'],'[1] N₂ + [2] H₂ → [3] NH₃'),'Numbered boxes');
foreach (['1','3','2'] as $i=>$n) $q['parts'][$i]=['type'=>'number','number'=>$n,'tolerance'=>'0']+$q['parts'][$i];
fieldsAssert(stemStudioMarkedCoefficients($q)===true,'Right coefficients');
$q['parts'][2]['number']='3';
fieldsAssert(stemStudioMarkedCoefficients($q)===false,'Wrong coefficients');
$q=['type'=>'essay','points'=>1,'worksheetImport'=>true,'responseLayout'=>['fields'=>[$value]],
    'prompt'=>"Balancing Practice\nBalance the following chemical equations.\n___ N₂ + 3 H₂ → ___ NH₃"];
stemStudioNumberedBalanceCard($q);
fieldsAssert($q['type']==='essay','A printed coefficient was given a box');

// A reviewer's working is not a second answer. A different answer still is.
fieldsAssert(count(stemStudioDeclaredResult('The total is 2 + 6 = 8. Final answer: 8')??[])===2,'Repeated result');
foreach (['The answer is 12. Final answer: 8','The total is 2 + 6 = 9. Final answer: 8',
    'The total is 8, but it should be 12. Final answer: 8'] as $report)
    fieldsAssert(stemStudioDeclaredResult($report)===null,"Two results accepted: $report");
$key=static fn($n)=>['type'=>'number','answer'=>$n];
fieldsAssert(!stemStudioReviewerResultConflict($key('8'),'The total is 2 + 6 = 8. Final answer: 8',null),'Working read as a claim');
foreach (['The answer is 12. Final answer: 8','The value should be 12.',
    'z is 34 if you use the wrong line; the correct value works out to 61, which checks: 34 + 27 = 61'] as $report)
    fieldsAssert(stemStudioReviewerResultConflict($key($report[0]==='z'?'34':'8'),$report,null),"Veto lost: $report");
// Saved reviewer shapes: arithmetic which checks the key, and a counted noun.
foreach ([['-2','The red line crosses the x-axis at (-2,0), and 5(-2) + 10 = 0.','-3'],
    ['34','The triangle sum gives z = 180 − 119 − 27 = 34. The exterior angle also checks: 34 + 27 = 61.','35']]
    as [$right,$report,$wrong]) {
    fieldsAssert(!stemStudioReviewerResultConflict($key($right),$report,null),"A check was read as a claim: $report");
    fieldsAssert(stemStudioReviewerResultConflict($key($wrong),$report,null),"Wrong key passed: $report");
}
$children='Part b: the row III couple has seven drops to row IV, so there are 7 children.';
$asked='How many children did the third couple have? ___';
fieldsAssert(!stemStudioReviewerResultConflict($key('7'),$children,null,$asked),'Counted noun read as another answer');
fieldsAssert(stemStudioReviewerResultConflict($key('8'),$children,null,$asked),'Wrong count passed');
fieldsAssert(stemStudioReviewerResultConflict($key('7'),$children,null,'How many marbles are there? ___'),
    'A count of something else passed');
// "= 16 Rb" for box 1 names its term. Another number still conflicts.
$equation="Balance the following chemical equations.\n[1] Rb + [2] S₈ → [3] Rb₂S";
$said='Blank 1 (Rb): S₈ forms 8 Rb₂S, which needs 8 × 2 = 16 Rb.';
$veto=static fn($n,$box=1)=>stemStudioReviewerResultConflict($key($n),
    stemStudioWithoutBoxFormula($said,$equation,$box,$key($n)),null);
fieldsAssert(!$veto('16'),'The term after a coefficient was read as a unit');
fieldsAssert($veto('8'),'A different coefficient passed');
fieldsAssert($veto('16',2),'Another box\'s formula was dropped');
echo "Context, quantity, numeric, table, equation and reviewer checks passed\n";
