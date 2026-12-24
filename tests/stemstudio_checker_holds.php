<?php
// php tests/stemstudio_checker_holds.php — holds around the answer check: an
// unreadable reply is asked for once more, a card left unchecked says why, and
// narrower rules for counts, statistics, shared blanks and whole-number keys.
// Each rule is shown both ways. Synthetic cards, scripted reader, no model.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
$CFG['GEN']=['filesigsecret'=>[str_repeat('h',32)],'stem_worksheet_cheaper_key_file'=>'unused',
    'stem_worksheet_parallel'=>false];
StemStudioWorksheetModels::$active=true;
function stemStudioModelReady(string $unused): bool {return true;}
function stemStudioModelSettings(): array {return ['document'=>StemStudioWorksheetModels::models()];}
// Calls are numbered. "bad" lists those whose reply is not JSON, "down" those
// which fail in any other way.
function stemStudioModel($instruction,$input,$task,$schema,$images): array {
    global $script,$asked,$sizes;
    ++$asked;
    if (in_array($asked,$script['bad']??[],true)) throw new StemStudioBadReply('not JSON');
    if (in_array($asked,$script['down']??[],true)) throw new RuntimeException('no reply');
    $compare=isset($input['pairs']);
    if ($compare) $sizes[]=count($input['pairs']);
    // "broken" gives the comparison of several cards no readable reply, as a
    // reader that closes its array after the first card does. A card asked
    // about alone would be answered, and agreed with.
    if ($compare && !empty($script['broken']) && count($input['pairs'])>1)
        throw new StemStudioBadReply('not JSON');
    $results=[];
    foreach ($input[$compare?'pairs':'problems']??[] as $problem) {
        $verdict=$script['verdict']??'agree';
        if (!isset($problem['requestedFields'])) {
            $results[]=['index'=>$problem['index']]+($compare
                ? ['check'=>'The worksheet supports this key.','verdict'=>$verdict]
                : ['solution'=>"Worked from the question.\nFinal answer: ".($script['answer']??'10')]);
            continue;
        }
        $fields=[];
        foreach ($problem['requestedFields'] as $address) $fields[]=['field'=>$address['field']]+($compare
            ? ['check'=>'The worksheet supports this key.','verdict'=>$verdict]
            : ['solution'=>"Worked from the question.\nFinal answer: ".($script['answer']??'10')]);
        $results[]=['index'=>$problem['index'],'fields'=>$fields];
    }
    return ['results'=>$results];
}
// The compile guard reads card text through this; the whole page file would
// bring the real model functions with it.
function stemStudioText($value,int $max,bool $required=false): string {return trim((string)$value);}
$count=0;
function holds(bool $ok,string $why): void {
    global $count;
    if (!$ok) throw new RuntimeException($why);
    ++$count;
}
function holdsNumber(string $prompt,string $key,array $extra=[]): array {
    return $extra+['worksheetImport'=>true,'type'=>'number','title'=>'Card','points'=>1,'prompt'=>$prompt,'number'=>$key,
        'tolerance'=>'0','responseLayout'=>['fields'=>[['kind'=>'value','box'=>[]]],'owner'=>0,'figureBox'=>[]]];
}
function holdsRun(array $card,array $reader,array $trace=['pages'=>[]],?int $allowance=null): array {
    global $script,$asked;
    $script=$reader;
    $asked=0;
    StemStudioWorksheetModels::$importBudget=null;
    if ($allowance!==null) {
        StemStudioWorksheetModels::$importBudget=new StemStudioImportBudget();
        StemStudioWorksheetModels::$importBudget->checks=$allowance;
    }
    $draft=['questions'=>[$card]];
    stemStudioCheckImportedAnswers($draft,$trace,[]);
    stemStudioExplainHolds($draft);
    StemStudioWorksheetModels::$importBudget=null;
    return [$draft['questions'][0],$asked];
}

// One unreadable reply for each batch is asked for again.
$card=holdsNumber('Find the length of the hypotenuse.','10');
$unread=stemStudioUnreadNotice();
foreach ([
    'clean'=>[[],null,true,2], 'first reply'=>[[1],null,true,3], 'comparison'=>[[2],null,true,3],
    'twice solving'=>[[1,2],null,false,2], 'twice comparing'=>[[2,3],null,false,3],
    'one retry for both steps'=>[[1,3],null,false,3], 'no allowance left'=>[[2],2,false,2],
] as $name=>[$bad,$allowance,$verified,$calls]) {
    [$q,$asks]=holdsRun($card,['bad'=>$bad],['pages'=>[]],$allowance);
    holds($asks===$calls,"$name: $asks calls");
    holds(!empty($q['verified'])===$verified,"$name: wrong verification");
    holds(($q['sourceWarning']??'')===($verified?'':$unread),"$name: wrong notice ".($q['sourceWarning']??''));
}
// An unreadable comparison of several cards is asked for once more and never
// card by card: the broken text may hold a rejection, so every card stays held
// and says that no reply could be read.
$several=static function (array $cards,array $reader,?int $allowance=null): array {
    global $script,$asked;
    $script=$reader;
    $asked=0;
    StemStudioWorksheetModels::$importBudget=null;
    if ($allowance!==null) {
        StemStudioWorksheetModels::$importBudget=new StemStudioImportBudget();
        StemStudioWorksheetModels::$importBudget->checks=$allowance;
    }
    $draft=['questions'=>$cards];
    stemStudioCheckImportedAnswers($draft,['pages'=>[]],[]);
    StemStudioWorksheetModels::$importBudget=null;
    return [$draft['questions'],$asked];
};
$written=['worksheetImport'=>true,'type'=>'essay','title'=>'Card','points'=>1,
    'prompt'=>'Find the length of the hypotenuse of a 6 by 8 right triangle.','referenceKey'=>'10'];
foreach (['one field each'=>$card,'whole answer'=>$written] as $path=>$one) {
    $cards=[$one,$one,$one];
    [$clean,$asks]=$several($cards,[]);
    holds($asks===2 && count(array_filter(array_column($clean,'answerVerified')))===3,"$path: a readable batch changed");
    foreach (['unreadable batch'=>[['broken'=>true],null],'no allowance left'=>[['broken'=>true],3]]
            as $why=>[$reader,$allowance]) {
        $sizes=[];
        [$none,$asks]=$several($cards,$reader,$allowance);
        // A written answer goes on to the second opinion, as it did before.
        holds($path==='whole answer' || $asks===3,"$path, $why: $asks calls");
        holds(!in_array(1,$sizes,true),"$path, $why: a card was asked about alone");
        holds(!array_filter(array_column($none,'answerVerified')),"$path: passed an $why");
        foreach ($none as $held) holds(str_contains($held['sourceWarning']??'',$unread),
            "$path, $why: lost the notice, ".($held['sourceWarning']??'none'));
    }
    // A readable disagreement is never asked for again.
    [$no,$asks]=$several($cards,['verdict'=>'disagree']);
    holds(!array_filter(array_column($no,'answerVerified')) && ($path==='whole answer' || $asks===2),
        "$path: a disagreement was asked again");
}

[$q,$asks]=holdsRun($card,['down'=>[1]]);
['unchecked'=>$unchecked,'unkeyed'=>$unkeyed,'source'=>$source]=stemStudioHoldNotices();
holds($asks===1 && empty($q['verified']) && ($q['sourceWarning']??'')===$unchecked,'Another failure is not retried');
// A later source audit passes over a card with a second warning.
$warned=$card+['sourceWarning'=>'Check the section directions against the original page.'];
[$q]=holdsRun($warned,['bad'=>[1,2]]);
holds(str_ends_with($q['sourceWarning']??'',$unread),'An earlier warning hid the unread reply');
[$q]=holdsRun($warned,['bad'=>[1,2]],['pages'=>[['page'=>1,'questions'=>[],'items'=>[]]]]);
holds($q['sourceWarning']===$warned['sourceWarning'],'A card the source audit can still clear was changed');
$q=$card+['sourceWarning'=>$unread];
stemStudioRecordCheck($q,'fields');
holds(!isset($q['sourceWarning']) && !empty($q['answerVerified']),'A passed check kept the notice');

// Every held card says why, whatever kept it from being checked.
foreach (['the checker disagrees'=>[$card,['verdict'=>'disagree'],null],'no allowance'=>[$card,[],0],
    'a card no check takes'=>[['tolerance'=>'0.1']+$card,[],null]] as $name=>[$held,$reader,$allowance]) {
    [$q]=holdsRun($held,$reader,['pages'=>[]],$allowance);
    holds(empty($q['verified']) && ($q['sourceWarning']??'')!=='',"Held without a reason: $name");
}
$essay=['worksheetImport'=>true,'type'=>'essay','title'=>'Card','points'=>1,'prompt'=>'Explain the pattern.','referenceKey'=>''];
$other='Check the section directions against the original page.';
$draft=['questions'=>[$essay,['answerVerified'=>true,'verified'=>false]+$card,['verified'=>true]+$card,
    ['approved'=>true]+$card,['sourceWarning'=>$other]+$card,['type'=>'essay','title'=>'Own','prompt'=>'Explain.']]];
stemStudioExplainHolds($draft);
stemStudioExplainHolds($draft);
holds(array_map(static fn($q)=>$q['sourceWarning']??null,$draft['questions'])===[$unkeyed,$source,null,null,$other,null],
    'Hold reasons went to the wrong cards');
// The reason reports the check. It blocks no later check and no missing-key retry.
holds(stemStudioSourceReady($draft['questions'][1]),'A hold reason was read as a doubt about the source');
holds(!stemStudioSourceReady(['sourceWarning'=>$unchecked.' '.$other]+$card),'A real warning was ignored');
$job=['state'=>'ready','fingerprint'=>'f','draft'=>['questions'=>[$draft['questions'][0]],
    'reviewNotes'=>'1 responses need a manual key or rubric. ']];
holds(stemStudioImportRetryPlan($job,'f')===[0],'A hold reason stopped the missing-key retry');
$job['draft']['questions'][0]['sourceWarning']=$other;
holds(stemStudioImportRetryPlan($job,'f')===null,'A warned card was retried');
// A retry keeps its original records, so reading them back explains them again.
$job=['state'=>'ready','started'=>time(),'guardOnRead'=>true,'draft'=>['questions'=>[$card]]];
holds((stemStudioLatestImport($job,null)['conversion']['draft']['questions'][0]['sourceWarning']??'')===$unchecked,
    'A restored card lost its hold reason');
$q=['sourceWarning'=>$unchecked]+$card;
stemStudioRecordCheck($q,'fields');
holds(!isset($q['sourceWarning']) && !empty($q['verified']),'A passed check kept the hold reason');

// A card the local calculation turns away says so, and is never sent.
$mean='Find the mean of the following numbers: 4, 6, 8, 10, 12.';
[$q,$asks]=holdsRun(holdsNumber($mean,'9'),['answer'=>'9']);
holds($asks===0 && empty($q['verified']) && ($q['sourceWarning']??'')===stemStudioUnconfirmedNotice(),'A wrong mean passed');
[$q,$asks]=holdsRun(holdsNumber($mean,'8'),['answer'=>'8']);
holds($asks===2 && !empty($q['verified']) && !isset($q['sourceWarning']),'A right mean stayed held');

// Ordinary openings of a data list, and ranges of functions.
foreach (['Find the mode for the given data set: 8, 5, 8, 7, 6, 8, 4, 5.'=>'8',$mean=>'8',
    'Find the median for the numbers: 3, 6, 8, 5, 4.'=>'5','Find the range of these values: 3, 9, 5.'=>'6'] as $prompt=>$key)
    holds(!stemStudioStatisticsConflict(holdsNumber($prompt,$key)),"A right statistic was held: $prompt");
foreach (['Find the mode for the given data set: 8, 5, 8, 7, 6, 8, 4, 5.'=>'5','Find the median for the numbers: 3, 6, 8, 5, 4.'=>'8',
    'Find the mode for the given data set: 1, 1, 2, 2, 3.'=>'1','Find the mean of the numbers greater than 5: 4, 6, 8.'=>'7',
    'Find the mean of the following numbers: 1,250, 1,300.'=>'1275','Find the range of each data set: 3, 5, 9.'=>'2'] as $prompt=>$key)
    holds(stemStudioStatisticsConflict(holdsNumber($prompt,$key)),"A doubtful statistic passed: $prompt $key");
holds(!stemStudioStatisticsConflict(['worksheetImport'=>true,'type'=>'essay','referenceKey'=>'{7, 11, 32}',
    'prompt'=>"Find the range of each function.\ng(x) = x² + 7; D = {−5, 0, 2}"]),'A function range was read as statistics');

// A listed data set is not a reported result.
$median=['type'=>'number','answer'=>'8'];
$prompt='Find the median for the data set: 7, 5, 6, 8, 9, 10, 11.';
holds(!stemStudioPrintedClaimConflict([$prompt],0,$median,
    "Order the data: 5, 6, 7, 8, 9, 10, 11. The median is the 4th value.\nFinal answer: 8",null),'The sorted list vetoed the median');
foreach (['Median: 5','Median is 5','Modes: 5, 6'] as $claim)
    holds(stemStudioPrintedClaimConflict([$prompt],0,$median,$claim,null),"A different result passed: $claim");

// A particle named after a count word asks for no charge notation.
function holdsCount(string $label,string $key,bool $confirmed=true): ?array {
    $part=static fn($p,$k)=>['type'=>'essay','prompt'=>$p,'points'=>0.5,'referenceKey'=>$k];
    return stemStudioCheckableFields(['worksheetImport'=>true,'type'=>'multipart','title'=>'Card','points'=>1,
        'prompt'=>"Write the full electron configuration. Write the number of electrons first.\nCarbon",
        'parts'=>[$part($label,$key),$part('Configuration ___','1s² 2s² 2p²')],
        'responseLayout'=>['fields'=>[['kind'=>'value','box'=>[]],['kind'=>'value','box'=>[]]],'owner'=>0,'figureBox'=>[]]]
        +($confirmed?['sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64)]]:[]));
}
foreach (['# e⁻ ___','# of e⁻ ___','Number of p⁺ ___'] as $label)
    holds(holdsCount($label,'6')!==null,"A particle count was not checked: $label");
foreach ([['# e⁻ ___','+2'],['# of e⁻ ___','−2'],['e⁻ gained or lost ___','2'],['e⁻ ___','6'],
    ['# e⁻ and charge ___','6'],['Charge after gaining e⁻ ___','6']] as [$label,$key])
    holds(holdsCount($label,$key)===null,"A signed answer was released: $label $key");
holds(holdsCount('# e⁻ ___','6',false)===null,'A card not compared with the page was released');

// Shared blanks which the parts name by place or quote with a capital.
$line="Kinds of pairs:\n1) ___ → A close kind of ___ bond where the guest ___ → ( , )";
$parts=['1) First blank, before the arrow: ___ →','A close kind of ___ bond','The guest ___','Symbols: → ( , )'];
$owned=stemStudioOwnedSharedBlanks([$line],$parts);
holds($owned!==null && !preg_match('/___/',$owned[0]) && substr_count($owned[0],'(blank)')===3,'Named blanks were not matched');
foreach ([
    'a blank nobody asks for'=>[$line,array_slice($parts,0,2)],
    'the wrong place'=>[$line,['1) Second blank, before the arrow: ___ →',$parts[1],$parts[2]]],
    'another label'=>[$line,['2) First blank, before the arrow: ___ →',$parts[1],$parts[2]]],
    'the same blank twice'=>[$line,[$parts[0],$parts[0],$parts[1],$parts[2]]],
    'out of order'=>[$line,[$parts[0],$parts[2],$parts[1]]],
    'two lines'=>["$line\n___ → Another line",['First blank: ___',$parts[1],$parts[2]]],
    'a repeated phrase'=>["The guest ___ first. Later the guest ___ again.",['The guest ___','The guest ___']],
    'a case that differs'=>["Totals the Hh ___ and the hh ___",['The hH ___','The hh ___']],
] as $name=>[$shared,$asks])
    holds(stemStudioOwnedSharedBlanks([$shared],$asks)===null,"Blanks were assigned despite $name");

// A number box takes numerals only, so "simplify" is already enforced there.
$shared='Use each diagram to find the missing side. Simplify radicals.';
$whole=['type'=>'number','prompt'=>'Find the hypotenuse.','number'=>'10','tolerance'=>'0'];
holds(stemStudioExpressionFormatNotice($whole,$shared)==='','A whole-number key was held for its form');
foreach ([['number'=>'7.07']+$whole,['tolerance'=>'0.01']+$whole,['variants'=>'5*sqrt(2)']+$whole,
    ['type'=>'numfunc','expression'=>'10']+$whole,['prompt'=>'Simplify and round to the nearest whole number.']+$whole,
    ['prompt'=>'Simplify the fraction.']+$whole] as $part)
    holds(stemStudioExpressionFormatNotice($part,$shared)!=='','A form the box cannot check passed: '.json_encode($part));
echo "PASS $count checker hold checks\n";
