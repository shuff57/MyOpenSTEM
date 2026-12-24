<?php
// The margin a teacher may turn on for a key with no stated rounding, and the
// period or article a word answer may take. Nothing is accepted until the
// setting is saved. Real compiler and scorer, synthetic data, offline.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/worksheetacceptance.php';
require_once __DIR__.'/../includes/stemstudioverify.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('t',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$stemStudioLiveScoring=false;
$checks=0;
$failures=[];
function tolCheck(bool $ok,string $why): void {
    global $checks,$failures;
    ++$checks;
    if (!$ok) $failures[]=$why;
}
// Each response alone in the box at $slot (null for a one-box card).
function tolCases(array $item,array $pass,array $fail,string $name,?int $slot=null): void {
    global $DBH;
    try { $compiled=stemStudioCompileQuestion($item,true); }
    catch (Throwable $e) { tolCheck(false,"$name did not compile: ".$e->getMessage()); return; }
    foreach ([[$pass,1.0],[$fail,0.0]] as [$responses,$expected]) foreach ($responses as $response) {
        $_POST=['qn'.($slot===null?0:1000+$slot)=>$response];
        $result=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
        $_POST=[];
        $got=(float)($result['raw'][$slot??0]??-1);
        tolCheck(empty($result['errors']) && $got===$expected,
            "$name ".($expected?'refused ':'accepted ').json_encode($response,JSON_UNESCAPED_UNICODE));
    }
}
function card(string $number,string $prompt,array $extra=[]): array {
    return $extra+['type'=>'number','title'=>'Card','points'=>1,'worksheetImport'=>true,'approved'=>true,
        'prompt'=>$prompt,'number'=>$number];
}
function parts(array $parts,string $prompt='Answer each part.',array $extra=[]): array {
    // A multipart card needs two parts; only the first is scored below.
    if (count($parts)<2) $parts[]=['prompt'=>'Another ___','number'=>'1'];
    foreach ($parts as $i=>$part) $parts[$i]+=['type'=>'number','points'=>1];
    return $extra+['type'=>'multipart','title'=>'Parts','points'=>count($parts),'worksheetImport'=>true,
        'approved'=>true,'prompt'=>$prompt,'parts'=>$parts];
}
function sheet(string $header,array $cell,string $prompt='Complete the chart.',array $extra=[]): array {
    return $extra+['type'=>'table','title'=>'Table','points'=>1,'worksheetImport'=>true,'approved'=>true,
        'prompt'=>$prompt,'table'=>['rows'=>[['Sample',$header],['Item',$cell]]]];
}

function tolPanel(array $item,int $slot=0): array {
    global $DBH;
    try { return stemStudioAcceptance($DBH,$item,true)['fields'][$slot]; }
    catch (Throwable $e) { tolCheck(false,'No panel: '.$e->getMessage()); return ['rules'=>[],'accepted'=>[],'rejected'=>[]]; }
}
require_once __DIR__.'/../includes/worksheetroundingrules.php';

// Turns on every choice the server offers for one box, as the screen does.
function marginOn(array $item,int $slot=0,string $which='all'): array {
    $box=stemStudioMarginBoxes($item)[$slot]??null;
    if (!$box) { tolCheck(false,'No offer: '.json_encode($item,JSON_UNESCAPED_UNICODE)); return $item; }
    $set=['key'=>$box['key']]+($which==='all'?$box['choices']:[$which=>$box['choices'][$which]]);
    if (($item['type']??null)==='multipart') $item['parts'][$slot]['roundMatch']=$set;
    elseif (($item['type']??null)==='table') {
        $n=-1;
        foreach ($item['table']['rows'] as $r=>&$row) foreach ($row as &$cell)
            if ($r && is_array($cell) && ++$n===$slot) $cell['roundMatch']=$set;
        unset($row,$cell);
    } else $item['roundMatch']=$set;
    return $item;
}

// The same responses before and after the click. $extra is newly accepted.
function marginCases(array $item,array $exact,array $extra,array $never,string $name,?int $slot=null,
    string $which='places'): void {
    tolCases($item,$exact,array_merge($extra,$never),"$name before",$slot);
    tolCases(marginOn($item,$slot??0,$which),array_merge($exact,$extra),$never,"$name after",$slot);
}

$calc='What is 10/3? ___';
$wrong=['3.32','3.34','3.3','3','3.3249999','3.335','3.3350','-3.333','33.33','0.333','3,333','3.333.','3.333 m',
    '3.33 and 4','about 3.33',''];
$close=['3.333','3.325','3.3349999','03.333','3.333333'];
marginCases(card('3.33',$calc),['3.33','3.330'],$close,$wrong,'card');
marginCases(parts([['prompt'=>'Ten thirds ___','number'=>'3.33']]),['3.33'],$close,$wrong,'part',0);
marginCases(sheet('Share',['answer'=>'3.33']),['3.33'],$close,$wrong,'cell',0);
marginCases(card('-3.33','What is -10/3? ___'),['-3.33','−3.33'],['-3.333','-3.325','−3.3349'],
    ['3.333','-3.335','-3.3249','-3.34'],'negative');
marginCases(card('3.33','Length ___ cm'),['3.33','3.33 cm','3.33cm'],['3.333','3.333 cm','3.325 centimeters'],
    ['3.335 cm','3.333 mm','3.333 m','3.34 cm'],'printed unit');
marginCases(sheet('Length',['answer'=>'3.33 cm']),['3.33','3.33 cm'],['3.333','3.333 cm'],['3.335 cm','3.333 mm'],
    'cell unit',0);
marginCases(card('3.33','Find the length. Include units.',['units'=>'cm']),['3.33 cm','33.3 mm'],
    ['3.333 cm','3.3349 cm'],['3.333','3.333 mm','3.335 cm','33.33 mm','3.34 cm','3.333 cm^2'],'required unit');

// A key with three places: its own place, or also the coarser value alone.
$mass='What is the molar mass of H2O? ___';
$item=card('18.015',$mass);
$box=stemStudioMarginBoxes($item)[0]??null;
tolCheck(($box['choices']??null)===['places'=>3,'also'=>['18.02']],'Offer for 18.015: '.json_encode($box));
marginCases($item,['18.015'],['18.0149','18.0152','18.0145'],['18.02','18.01','18.016','18.0155','18'],'molar own',
    null,'places');
marginCases($item,['18.015'],['18.02','18.020'],['18.016','18.024','18.0249','18.025','18.01','18.0152','18'],
    'molar coarse',null,'also');
tolCases(marginOn($item),['18.015','18.02','18.0149'],['18.016','18.024','18.0201','18.01'],'molar both together');

// The coarser value is offered only while it still says something.
foreach (['0.004'=>null,'0.008'=>null,'0.012'=>null,'1.025'=>['1.03'],'18.015'=>['18.02']] as $key=>$coarse)
    tolCheck((stemStudioMarginBoxes(card((string)$key,$mass))[0]['choices']['also']??null)===$coarse,
        "Coarse value for $key: ".json_encode(stemStudioMarginBoxes(card((string)$key,$mass))));
tolCases(marginOn(card('0.004',$mass)),['0.004','0.0043'],['0','0.00','0.01','0.005'],'small key');
// A very long response is only wrong.
tolCases(marginOn(card('1.007825',$mass)),['1.007825','1.0078251'],['999999999999','99999999999999999999','1'],'long response');

// An exact expression takes only its own correct roundings.
$root=parts([['type'=>'numfunc','prompt'=>'Root of 13 ___','expression'=>'sqrt(13)']]);
tolCheck((stemStudioMarginBoxes($root)[0]['choices']??null)===['also'=>['3.61','3.606','3.6056']],
    'Offer for a root: '.json_encode(stemStudioMarginBoxes($root)));
marginCases($root,['sqrt(13)','13^(1/2)'],['3.61','3.606','3.6056','3.610'],
    ['3.6','3.614','3.607','3.605','3.62','sqrt(13.04)','18/5'],'root',0,'also');
marginCases(card('1','x',['type'=>'numfunc','number'=>null,'expression'=>'2*pi','prompt'=>'Circumference for radius 1 ___']),
    ['2pi','2*pi'],['6.28','6.283','6.2832'],['6.3','6.29','6.27','6.281','3.14'],'pi',null,'also');

// Offered only for a calculated or measured key.
foreach ([
    'count'=>card('12','How many atoms are shown? ___'),
    'whole decimal'=>card('4.0','What is 2 × 2.0? ___'),
    'stated rounding'=>card('3.33','Round to the nearest hundredth. ___'),
    'unclear rounding'=>card('3.33','Explain your rounding. ___'),
    'typed tolerance'=>card('3.33',$calc,['tolerance'=>'0.01']),
    'printed tolerance'=>card('3.33','What is 10/3? Accept answers within 0.01. ___'),
    'sigfigs'=>card('3.33',$calc,['sigfigs'=>'3']),
    'exact'=>card('3.33','Give the exact value. ___'),
    'graph'=>card('2.5','Read the value from the graph. ___'),
    'ruler'=>card('4.3','Measure the line with a ruler. ___ cm'),
    'grid'=>sheet('Length',['answer'=>'4.5'],'Count the grid squares to find each length.'),
    'money'=>card('3.33','What is the cost of one pencil? ___'),
    'copied'=>card('3.33','The reading is 3.33. Enter it. ___'),
    'proven exact'=>card('12.5','What is 25 / 2? ___'),
    'identifier'=>card('3.14','Enter the version code. ___'),
    'best of'=>parts([['prompt'=>'A ___','number'=>'3.33'],['prompt'=>'B ___','number'=>'6.67']],'Answer.',['bestOf'=>1]),
    'variants'=>card('3.33',$calc,['variants'=>"1,3.33\n2,6.67"]),
    'word'=>card('3.33',$calc,['type'=>'string','blankanswer'=>'three','number'=>null]),
    'whole root'=>parts([['type'=>'numfunc','prompt'=>'Root ___','expression'=>'sqrt(16)']]),
    'variable'=>parts([['type'=>'numfunc','prompt'=>'Area ___','expression'=>'pi r^2']]),
    'exact quarter'=>parts([['type'=>'numfunc','prompt'=>'Value ___','expression'=>'10/4']]),
    'hand written'=>card('3.33',$calc,['worksheetImport'=>false]),
    'teacher cell'=>sheet('Share',['answer'=>'3.33','grading'=>'number','tolerance'=>'0']),
    'text cell'=>sheet('Share',['answer'=>'3.33','grading'=>'text']),
] as $name=>$item) tolCheck(stemStudioMarginBoxes($item)===[],"Offered for $name: ".json_encode(stemStudioMarginBoxes($item)));

// A drawn scale or graph is read, whatever the question says.
$drawn=static fn(array $drawing,string $source='geometry-diagram') => ['diagram'=>['source'=>$source,
    'params'=>['diagram'=>json_encode($drawing)],'id'=>'studio-'.str_repeat('a',64),'alt'=>'A picture']];
foreach ([['What is the volume? ___ mL',$drawn(['scales'=>[['id'=>'cylinder','minor'=>0.5]]])],
    ['What temperature is shown? ___',$drawn(['scales'=>[['id'=>'worksheetThermometer']]])],
    ['What temperature is shown? ___',['diagram'=>['id'=>'studio-'.str_repeat('a',64),'alt'=>'Thermometer']]],
    ['Where is the point? ___',$drawn([],'coordinate-grid')]] as [$text,$extra])
    tolCheck(stemStudioMarginBoxes(card('23.5',$text,$extra))===[],"Offered for a reading: $text ".
        json_encode(stemStudioMarginBoxes(card('23.5',$text,$extra))));
// A calculation beside a plain drawing still gets the offer.
tolCheck(isset(stemStudioMarginBoxes(card('7.21','Find the hypotenuse of the triangle. ___',
    $drawn(['segments'=>[['from'=>'a','to'=>'b']]])))[0]),'No offer beside a plain drawing');

// The importer writes a tolerance of 0 for an exact key.
tolCheck(isset(stemStudioMarginBoxes(card('3.33',$calc,['tolerance'=>'0']))[0]),'No offer beside an imported zero');

// A changed key, or a setting the server did not offer, counts for nothing.
$stale=marginOn(card('3.33',$calc));
$stale['number']='3.34';
tolCases($stale,['3.34'],['3.333','3.34001','3.335','3.33'],'stale key');
tolCheck(!str_contains(stemStudioCompileQuestion($stale,true)['control'],'stemstudiomargin'),'Stale margin compiled');
foreach ([['key'=>'3.33','places'=>1],['key'=>'3.33','places'=>0],['key'=>'3.33','also'=>['3.3']],
    ['key'=>'3.3','places'=>2],['places'=>2],'3.33'] as $forged)
    tolCases(card('3.33',$calc,['roundMatch'=>$forged]),['3.33'],['3.3','3','3.333','3.4'],
        'forged '.json_encode($forged));
$rounded=marginOn(card('3.33',$calc));
$rounded['prompt']='What is 10/3 to the nearest hundredth? ___';
tolCheck(stemStudioMarginBoxes($rounded)===[],'Margin kept beside a stated rounding');

// Normalizing keeps a current setting, and removes a stale one.
$draft=static fn(array $items): array => ['title'=>'D','questions'=>array_values($items)];
$set=[marginOn(card('3.33',$calc,['sourcePage'=>1])),
    marginOn(parts([['prompt'=>'Ten thirds ___','number'=>'3.33']],'Answer.',['sourcePage'=>1])),
    marginOn(sheet('Share',['answer'=>'3.33'],'Complete the chart.',['sourcePage'=>1]))];
$saved=json_decode(json_encode(stemStudioNormalizeDraft($draft($set)),JSON_THROW_ON_ERROR),true);
$again=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($saved));
foreach (['card'=>$again['questions'][0]['roundMatch']??null,
    'part'=>$again['questions'][1]['parts'][0]['roundMatch']??null,
    'cell'=>$again['questions'][2]['table']['rows'][1][1]['roundMatch']??null] as $where=>$value)
    tolCheck($value===['key'=>'3.33','places'=>2],"Setting lost on save ($where): ".json_encode($value));
foreach ($again['questions'] as $i=>$item) {
    $item['approved']=true;
    tolCases($item,['3.33','3.333'],['3.335','3.34'],"after reload $i",$i?0:null);
}
$edited=$again;
$edited['questions'][0]['number']='3.34';
$edited['questions'][1]['parts'][0]['number']='3.34';
$edited['questions'][2]['table']['rows'][1][1]['answer']='3.34';
$edited=stemStudioNormalizeDraft($edited);
tolCheck(!str_contains(json_encode($edited),'roundMatch'),'Stale setting kept: '.json_encode($edited));
// Check and a library save both compile the setting in.
require_once __DIR__.'/../includes/stemstudiolibrary.php';
$ready=$again;
foreach ($ready['questions'] as &$item) $item['approved']=true;
unset($item);
foreach (stemStudioCheckDraft($DBH,$ready,true) as $check)
    tolCheck(!isset($check['error']),'Check refused the margin: '.json_encode($check['error']??null));
$entries=stemStudioLibraryEntries($DBH,$ready+['library'=>['book'=>'B','chapter'=>'1','section'=>'1']],true);
tolCheck(substr_count(json_encode($entries),'stemstudiomargin(')===3,'Library entries without the margin');
// The setting is part of what a saved check signed.
$signed=card('3.33',$calc,['approved'=>false,'sourcePage'=>1,'answerCheck'=>'blind']);
$signed['answerSeal']=stemStudioAnswerSeal($signed);
tolCheck(stemStudioAnswerSeal(marginOn($signed))!==$signed['answerSeal'],'Margin not signed');

// The approval panel offers, then states, the margin.
$panel=tolPanel(card('3.33',$calc));
tolCheck(($panel['offer']['choices'][0]['on']??null)===false && str_contains($panel['offer']['summary']??'','Only 3.33 counts') &&
    in_array('3.333',$panel['rejected'],true),'Offer before: '.json_encode($panel));
$panel=tolPanel(marginOn(card('3.33',$calc)));
$rules=implode(' ',$panel['rules']);
tolCheck(($panel['offer']['choices'][0]['on']??null)===true && str_contains($rules,'3.325 up to, but not including, 3.335') &&
    !str_contains($rules,'Exact value only') && in_array('3.333',$panel['accepted'],true) &&
    in_array('3.335',$panel['rejected'],true),'Panel after: '.json_encode($panel));
$panel=tolPanel(marginOn(card('18.015',$mass),0,'also'));
$rules=implode(' ',$panel['rules']);
tolCheck(str_contains($rules,'18.02') && !str_contains($rules,'Exact value only') && in_array('18.02',$panel['accepted'],true) &&
    in_array('18.024',$panel['rejected'],true),'Coarse panel: '.json_encode($panel));
tolCheck(!isset(tolPanel(card('12','How many? ___'))['offer']),'Offer for a count');

// Word answers: one final period, or one article in front.
$pass=['iron','Iron','iron.','the iron','The iron.','an iron','a iron','  the   iron  '];
$fail=['irons','iron..','iron!','iron?','the the iron','a the iron','the','a','not iron','no iron','iron ore',
    'the iron ore','theiron','iron the','ir on','Fe','the Fe',''];
$word=parts([['type'=>'string','prompt'=>'Which metal? ___','blankanswer'=>'iron']]);
tolCases($word,$pass,$fail,'word part',0);
tolCases(sheet('Metal',['answer'=>'iron']),$pass,$fail,'word cell',0);
tolCases(card('1','Which metal? ___',['type'=>'string','blankanswer'=>'iron','number'=>null]),$pass,$fail,'word card');
tolCases(parts([['type'=>'string','prompt'=>'Where is DNA kept? ___','blankanswer'=>'nucleus','blankalt1'=>'cell nucleus']]),
    ['a nucleus','the nucleus.','the cell nucleus','a cell nucleus.'],['nucleus cell','the nucleolus','a nuclei'],'two words',0);
tolCases(sheet('Organelle',['answer'=>'nucleus']),['a nucleus','nucleus.'],['a nucleolus','the'],'organelle',0);
// "a" or "an" in front of these reads as the opposite word.
foreach (['aerobic'=>['an aerobic','a aerobic'],'aerobic respiration'=>['an aerobic respiration'],
    'biotic'=>['a biotic'],'sexual'=>['a sexual'],'symmetrical'=>['a symmetrical'],'Typical'=>['a typical'],
    'cyclic'=>['a cyclic']] as $key=>$negated) {
    $pass=[$key,"$key.","the $key"];
    $items=['part'=>parts([['type'=>'string','prompt'=>'Which kind? ___','blankanswer'=>$key]]),
        'cell'=>sheet('Kind',['answer'=>$key])];
    foreach ($items as $where=>$item) {
        tolCases($item,$pass,$negated,"negatable $where $key",0);
        tolCheck(str_contains(implode(' ',tolPanel($item)['rules']),'can reverse this word'),
            "Article rule overstated for $where $key");
    }
}

// A key corrected in the question editor takes nothing added for the old one.
foreach ([
    'word part'=>[parts([['type'=>'string','prompt'=>'Which metal? ___','blankanswer'=>'iron']]),'"gold"',
        ['gold'],['the iron','iron.','iron'],0],
    'word cell'=>[sheet('Metal',['answer'=>'iron']),'"gold"',['gold'],['the iron','iron.','iron'],0],
    'margin card'=>[marginOn(card('3.33',$calc)),'5',['5'],['3.333','3.325','3.33'],null],
    'margin part'=>[marginOn(parts([['prompt'=>'Ten thirds ___','number'=>'3.33']])),'5',['5'],['3.333','3.33'],0],
    'margin cell'=>[marginOn(sheet('Share',['answer'=>'3.33'])),'"5"',['5'],['3.333','3.33'],0],
    'rounded card'=>[card('3.33','Round your answer to the nearest tenth.'),'5',['5'],['3.3','3.33'],null],
    'rounded units'=>[card('3.33','Include units. Round to the nearest tenth.',['units'=>'cm']),'5',
        ['5 cm'],['3.3 cm'],null],
    'margin units'=>[marginOn(card('3.33','Find the length. Include units.',['units'=>'cm'])),'5',
        ['5 cm'],['3.333 cm','3.33 cm'],null,['stemstudiomargin(']],
    'printed unit'=>[card('3.33','The rod is ___ cm long.'),'5',['5'],['3.33 cm','3.33'],null,
        ['stemstudiowithunit(']],
    'printed unit margin'=>[marginOn(card('3.33','Divide 10 m into 3 equal rods. Each rod is ___ cm long.')),'5',['5'],
        ['3.333 cm','3.33 cm','3.333','3.33'],null,['stemstudiowithunit(','stemstudiomargin(']],
    'printed unit rounded'=>[card('3.33','Round to the nearest tenth. The rod is ___ cm long.'),'5',['5'],
        ['3.3 cm','3.33 cm','3.3','3.33'],null,['stemstudiowithunit(','stemstudioroundedkey(']],
    'printed unit cell'=>[sheet('Length',['answer'=>'3.33 cm']),'"5"',['5'],['3.33 cm','3.33'],0,
        ['stemstudiowithunit(']],
    'rounded string'=>[parts([['type'=>'string','prompt'=>'Value ___','blankanswer'=>'$12.346']],
        'Round to the nearest cent.'),'"5 kg"',['5 kg'],['$12.35','$12.346'],0,[' *or* ']],
    // The quantity grader keeps its own key; only the added rounding follows $answer.
    'rounded measure'=>[parts([['type'=>'string','prompt'=>'Length ___','blankanswer'=>'12.346 cm',
        'quantityAnswer'=>'measure']],'Round to the nearest tenth.'),'"5 cm"',[],['12.3 cm'],0,
        ['&& stemstudiowrittenquantity(']],
] as $name=>$case) {
    [$item,$new,$pass,$fail,$slot]=$case;
    $compiled=stemStudioCompileQuestion($item,true);
    foreach ($case[5]??[] as $needle)
        tolCheck(str_contains($compiled['control'],$needle),"Branch not built, $name: $needle\n".$compiled['control']);
    $line='/^(\$answer(?:\['.(int)$slot.'\])? = )["\'0-9][^\n]*$/m';
    $compiled['control']=preg_replace_callback($line,static fn($m)=>$m[1].$new,$compiled['control'],1,$changed);
    tolCheck($changed===1,"No key line to edit: $name\n".$compiled['control']);
    foreach ([[$pass,1.0],[$fail,0.0]] as [$responses,$expected]) foreach ($responses as $response) {
        $_POST=['qn'.($slot===null?0:1000+$slot)=>$response];
        $result=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
        $_POST=[];
        tolCheck((float)($result['raw'][$slot??0]??-1)===$expected,"Edited key, $name: $response\n".$compiled['control']);
    }
}

// Symbols, formulas, genotypes and case-exact keys stay as written.
foreach ([
    'symbol'=>[['answer'=>'Fe'],'Symbol',['Fe.','the Fe','a Fe']],
    'two letters'=>[['answer'=>'He'],'Element',['He.','the He']],
    'formula'=>[['answer'=>'NaCl'],'Compound',['NaCl.','the NaCl']],
    'genotype'=>[['answer'=>'Tt'],'Genotype',['Tt.','the Tt','a Tt']],
    'longer genotype'=>[['answer'=>'AaBb'],'Offspring',['AaBb.','the AaBb']],
    'capitals'=>[['answer'=>'DNA'],'Molecule',['the DNA','DNA.']],
    'under symbol heading'=>[['answer'=>'Uue'],'Symbol',['Uue.','the Uue']],
    'teacher text'=>[['answer'=>'iron','grading'=>'text'],'Metal',['iron.','the iron','Iron']],
    'quantity word'=>[['answer'=>'few'],'Amount',['a few']],
    'own article'=>[['answer'=>'the Sun'],'Star',['a the Sun','the the Sun','an the Sun']],
] as $name=>[$cell,$header,$refused]) {
    $item=sheet($header,$cell);
    tolCases($item,[$cell['answer']],$refused,$name,0);
    tolCheck(!str_contains(stemStudioCompileQuestion($item,true)['control'],'stemstudiowordform'),"Word rule on $name");
}
foreach ([['casesensitive'=>'1'],[]] as $n=>$extra) {
    $text=$n?'Which article goes before the word? ___':'Which metal? ___';
    tolCases(parts([$extra+['type'=>'string','prompt'=>$text,'blankanswer'=>'iron']]),['iron'],['iron.','the iron'],
        "excluded part $n",0);
}
tolCases(parts([['type'=>'string','prompt'=>'Which metal? ___','blankanswer'=>'iron','worksheetImport'=>false]],
    'Answer.',['worksheetImport'=>false]),['iron'],['iron.','the iron'],'hand-written word',0);
$rules=implode(' ',tolPanel($word)['rules']);
tolCheck(str_contains($rules,'A period at the end'),'Word rule not on the panel: '.$rules);
tolCheck(!str_contains(implode(' ',tolPanel(sheet('Symbol',['answer'=>'Fe']))['rules']),'A period at the end'),
    'Word rule claimed for a symbol');

if ($failures) {
    fwrite(STDERR,implode("\n",array_slice($failures,0,80))."\n".count($failures)." of $checks round margin checks failed.\n");
    exit(1);
}
echo "$checks round margin and word form checks passed\n";
