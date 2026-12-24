<?php
// Imported word answers: other correct wordings, and the wrong answers that
// must still fail. Synthetic data, native scoring and scripted models only.
if (PHP_SAPI !== 'cli') exit(2);
define('SIM_NAME','units');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/worksheetmeaning.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$CFG['GEN']['stem_cell_meaning']=false;

class WordingFixture extends PDO {
    public function prepare(string $query, array $options=[]): PDOStatement|false {
        return parent::prepare(str_replace('INSERT IGNORE', 'INSERT OR IGNORE', $query), $options);
    }
}
$DBH=new WordingFixture('sqlite::memory:');
$CFG['hooks']['assess2/questions/score_engine']=__DIR__.'/fixtures/stemstudio/ai-checks-hook.php';
$DBH->exec('CREATE TABLE imas_stem_cell_meaning (questionsetid, response_hash, verdict, created, UNIQUE(questionsetid,response_hash))');
$checks=0;
function ok(bool $value,string $message): void {
    if (!$value) throw new LogicException($message);
    ++$GLOBALS['checks'];
}
// One blank's credit for one response, other blanks left empty.
function credit(array $question,string $response,int $part=-1,bool $live=false): float {
    $GLOBALS['stemStudioLiveScoring']=$live;
    $_POST=['qn'.($part<0?0:1000+$part)=>$response];
    unset($_SESSION['choicemap']);
    try {
        $result=stemStudioStandalone($GLOBALS['DBH'],$question,7,true)->scoreQuestion(0);
        ok(empty($result['errors']),'Native scoring errors: '.json_encode($result['errors']??null));
        // 1 also means "offered to the teacher": a suggestion itself earns nothing.
        return (float)stemTestOffered($result['raw'])[max(0,$part)];
    } finally {
        unset($GLOBALS['stemStudioLiveScoring']);
        $_POST=[];
    }
}
function accepts(array $q,array $responses,int $part=-1): void {
    foreach ($responses as $r) ok(credit($q,$r,$part)===1.0,"Correct answer rejected: $r (part $part)\n".$q['control']);
}
function rejects(array $q,array $responses,int $part=-1): void {
    foreach ($responses as $r) ok(credit($q,$r,$part)===0.0,"Wrong answer accepted: $r (part $part)\n".$q['control']);
}

$im=imagecreatetruecolor(600,400);
imagefill($im,0,0,0xffffff);
imagesetpixel($im,300,200,random_int(1,0xfffffe));
ob_start();
imagepng($im);
$figure=stemStudioSaveImage(ob_get_clean());
$file=__DIR__.'/../assessment/qimages/'.$figure.'.png';
register_shutdown_function(static function() use ($file) {if (is_file($file)) unlink($file);});

// $blanks is a list of [clue, key, extra fields].
function sheet(array $blanks,string $prompt,bool $diagram=true): array {
    $parts=[];
    foreach ($blanks as $i=>$blank) {
        $part=['type'=>'string','prompt'=>$blank[0].' ___','blankanswer'=>$blank[1],'points'=>1]+($blank[2]??[]);
        if ($diagram) $part['pin']=['x'=>10,'y'=>10+6*$i,'width'=>15];
        $parts[]=$part;
    }
    $item=['type'=>'multipart','title'=>'Page 1','worksheetImport'=>true,'prompt'=>$prompt,'points'=>count($parts),
        'approved'=>true,'parts'=>$parts];
    if ($diagram) $item['diagram']=['id'=>$GLOBALS['figure'],'alt'=>'Synthetic drawing'];
    return $item;
}
function built(array $item): array {return stemStudioCompileQuestion($item,true);}

// Names on diagram labels.
$cell=built(sheet([['Packages proteins','Golgi Apparatus'],['Laced with ribosomes','Endoplasmic Reticulum'],
    ['Storage sac','Vacuole'],['Powerhouse','Mitochondria']],'Label the parts of the plant cell.'));
accepts($cell,['Golgi','golgi','Golgi body'],0);
rejects($cell,['Gogol','vacuole','Golgi vesicle'],0);
accepts($cell,['ER','er','rough ER','Rough endoplasmic reticulum'],1);
rejects($cell,['smooth ER','smooth endoplasmic reticulum','ribosome','Golgi'],1);
accepts($cell,['central vacuole','Central Vacuole','vacuoles'],2);
rejects($cell,['contractile vacuole','food vacuole','vesicle'],2);
rejects($cell,['mitosis','chloroplast','Golgi'],3);
$lipids=built(sheet([['A network with no ribosomes','Endoplasmic Reticulum'],['Storage sac','Vacuole']],'Label the animal cell.'));
accepts($lipids,['ER'],0);
rejects($lipids,['rough ER','rough endoplasmic reticulum','RER'],0);
rejects($lipids,['central vacuole'],1);
$both=built(sheet([['Studded with ribosomes','Endoplasmic Reticulum'],['Makes lipids','Smooth ER']],'Label the plant cell.'));
rejects($both,['rough ER','smooth ER'],0);
rejects($both,['rough ER','ER'],1);
$verb=built(sheet([['Spanish: to be','ser'],['Grammar ending','err']],'Fill in each blank.',false));
rejects($verb,['smooth ER'],0);

// Chemical names: fixed charges only, exact spelling, never judged.
$names=['type'=>'table','title'=>'Ions','worksheetImport'=>true,'approved'=>true,'points'=>4,'prompt'=>'Write the name of each compound.',
    'table'=>['rows'=>[['Formula','Name'],['ZnCl2',['answer'=>'zinc chloride']],['Ag2SO3',['answer'=>'silver sulfite']],
        ['Fe2O3',['answer'=>'iron(III) oxide']],['ZnS',['answer'=>'zinc(II) sulfide']]]]];
$ions=built($names);
ok(!str_contains($ions['control'],'$stemmeaning'),'A chemical name reached the judge');
accepts($ions,['zinc chloride','zinc(II) chloride','Zinc (II) chloride','zinc II chloride'],0);
rejects($ions,['zinc(I) chloride','zinc(III) chloride','zinc cloride','zinc chlorate','zinc chlorite','zinc'],0);
accepts($ions,['silver(I) sulfite','silver sulphite'],1);
rejects($ions,['silver(II) sulfite','silver sulfate','silver sulfide','silver(I) sulfate'],1);
accepts($ions,['iron (III) oxide','iron III oxide'],2);
rejects($ions,['iron oxide','iron(II) oxide','iron(III) hydroxide'],2);
accepts($ions,['zinc sulfide','zinc sulphide'],3);
$compound=built(sheet([['White powder','Zinc chloride'],['Gas','Oxygen']],'Label the bottles.'));
ok(!str_contains($compound['control'],'$stemmeaning'),'A chemical label reached the judge');
accepts($compound,['zinc(II) chloride'],0);
rejects($compound,['zinc cloride'],0);
rejects($compound,['Oxigen'],1);

// Greek prefixes are part of a chemical name, elided or not.
foreach (['carbon monoxide','dinitrogen tetroxide','diphosphorus pentoxide','dinitrogen monoxide','trisulfur','tetraphosphorus decoxide'] as $chemical)
    ok(stemStudioChemicalName($chemical),'Not seen as a chemical name: '.$chemical);
$GLOBALS['stemCellMeaningTestJudge']=static fn(array $cells)=>array_map(static fn()=>'same',$cells);
$oxides=built(sheet([['Red gas','Dinitrogen tetroxide'],['Poison gas','Carbon monoxide']],'Label the cylinders.'));
ok(!str_contains($oxides['control'],'$stemmeaning'),'A prefixed chemical name reached the judge');
ok(credit($oxides,'dinitrogen pentoxide',0,true)===0.0 && credit($oxides,'dinitrogen tetraoxid',0,true)===0.0 &&
    credit($oxides,'carbon dioxide',1,true)===0.0 && credit($oxides,'carbon monoxid',1,true)===0.0,'A wrong prefix or spelling was credited');
unset($GLOBALS['stemCellMeaningTestJudge']);

// A printed key: the word counts as well as its code.
$legend="Formula Challenge\nWhat do the units represent? Use D for distance, T for time, S for speed, or A for acceleration.\n";
$single=static fn(string $key,string $line,array $more=[])=>built(['type'=>'string','title'=>'1','worksheetImport'=>true,
    'approved'=>true,'points'=>1,'prompt'=>$GLOBALS['legend'].$line,'blankanswer'=>$key]+$more);
$d=$single('D','___ 14 km');
accepts($d,['D','d','distance','Distance']);
rejects($d,['time','T','speed','dist','distances travelled','D for distance']);
$s=$single('S','___ 30 m/s',['casesensitive'=>'1']);
accepts($s,['S','speed','Speed','SPEED']);
rejects($s,['s','seconds','distance','time']);
$truth=built(['type'=>'string','title'=>'2','worksheetImport'=>true,'approved'=>true,'points'=>1,
    'prompt'=>'Write T for true and F for false. ___ Heat is a form of energy.','blankanswer'=>'T']);
accepts($truth,['true','T']);
rejects($truth,['false','F']);
foreach ([['D','Which symbol stands for distance? Use D for distance and T for time. ___'],
    ['T','Use T for tall and t for short alleles. Genotype: ___'],
    ['D','Use D for distance. ___ 4 km'],
    ['D','D is used in this lab. ___ 4 km'],
    ['D','Use D for distance, T for time. The word for D is ___ (not distance)'],
    ['D','Use D for down, D for distance, T for time. ___']] as [$key,$prompt]) {
    ok(stemStudioLegendWords('',$prompt,$key)===[],'Legend invented: '.$prompt);
}
ok(stemStudioLegendWords("Key: M = mass, V = volume",'___ 3 kg','m')===[],'Codes are case-sensitive');
$cases='Use T for tall, t for short, P for purple, p for white.';
ok(stemStudioLegendWords($cases,'___','T')===[] && stemStudioLegendWords($cases,'___','P')===[],'Two cases of one code');
$gamete=built(['type'=>'string','title'=>'3','worksheetImport'=>true,'approved'=>true,'points'=>1,
    'prompt'=>$cases.' Which gamete carries the first trait? ___','blankanswer'=>'T']);
rejects($gamete,['tall','short','Tall']);
$gametes=built(['type'=>'table','title'=>'Gametes','worksheetImport'=>true,'approved'=>true,'points'=>1,
    'prompt'=>$cases,'table'=>['rows'=>[['Plant','Gamete'],['first',['answer'=>'T']]]]]);
rejects($gametes,['tall','Tall','t'],0);
ok(stemStudioLegendWords('',"Distance and time\nUse D for distance, T for time.\n___ 4 km",'D')===['distance'],'A title hid the key');
ok(stemStudioLegendWords('Use P for physical change and C for chemical change.','___ melting','P')===['physical change'],'Two words');
$coded=built(['type'=>'table','title'=>'Units','worksheetImport'=>true,'approved'=>true,'points'=>2,
    'prompt'=>'Use D for distance or T for time.','table'=>['rows'=>[['Reading','Kind'],['14 km',['answer'=>'D']],['6 hours',['answer'=>'T']]]]]);
accepts($coded,['D','distance','Distance'],0);
rejects($coded,['time','T','d'],0);
accepts($coded,['time'],1);
rejects($coded,['distance'],1);

// Sentence blanks with printed choices.
$circuit=sheet([['The current in every part (is the same, adds up).','is the same'],
    ['The battery voltage is the voltage of the circuit:','total'],
    ['The voltage drops (is the same, adds up to) the total voltage.','adds up to'],
    ['To find total resistance, (add, use reciprocals).','add']],'Complete each statement about a series circuit.',false);
$rules=built($circuit);
accepts($rules,['is the same','same','Same'],0);
rejects($rules,['adds up','different','is not the same'],0);
accepts($rules,['adds up','adds up to'],2);
rejects($rules,['same','is the same','subtracts from'],2);
accepts($rules,['add'],3);
rejects($rules,['use reciprocals','subtract','reciprocals'],3);
rejects($rules,['partial','overall'],1); // No model has judged it yet.

// A teacher who corrects the key line in the question editor changes what
// scores. The added wordings belong to the old key only.
ok(str_contains($rules['control'],' if ($answer[0] === '),'No added wording to test');
$edited=$rules;
$edited['control']=preg_replace('/^\$answer\[0\] = ".*"$/m','$answer[0] = "changes"',$rules['control'],1);
accepts($edited,['changes','Changes'],0);
rejects($edited,['is the same','same','Same'],0);
accepts($edited,['adds up to'],2);

// Hand-authored questions are untouched.
$hand=$names;
unset($hand['worksheetImport']);
$plain=built($hand);
ok(!str_contains($plain['control'],'zinc(II) chloride') && !str_contains($plain['control'],'guard-v1') &&
    substr_count($plain['control'],'$stemmeaning[')===4,'Hand-authored table changed');
rejects($plain,['zinc(II) chloride'],0);
$handSheet=sheet([['Packages proteins','Golgi Apparatus'],['(is the same, adds up)','is the same']],'Use G for gas or L for liquid.');
unset($handSheet['worksheetImport']);
$plain=built($handSheet);
ok(substr_count($plain['control'],'$answer[0] =')===1 && substr_count($plain['control'],'$answer[1] =')===1 &&
    !str_contains($plain['control'],'$stemmeaning'),'Hand-authored multipart changed');
rejects($plain,['Golgi'],0);

// Spelling slips go to the grading model; a stub stands in for it here.
$asked=[];
$GLOBALS['stemCellMeaningTestJudge']=static function(array $cells) use (&$asked) {
    foreach ($cells as $c) $asked[]=$c['response'];
    return array_map(static fn()=>'same',$cells); // Deliberately credulous.
};
$organs=built(sheet([['Makes food from light','Chloroplast'],['Powerhouse','Mitochondria'],['Part of the small intestine','Ileum'],
    ['Division that halves chromosomes','Meiosis'],['Tube to the outside','Urethra'],['Water moves out of the cell in this solution','Hypertonic'],
    ['Sugar in milk','Lactic sugar'],['Holds the DNA','Nucleus']],'Word Bank: Chloroplast, Mitochondria, Ileum, Meiosis, Urethra, Hypertonic, Ribosome'));
foreach ([[0,'Cloroplast'],[1,'Mitocondria']] as [$i,$slip]) {
    ok(credit($organs,$slip,$i)===0.0,'A slip was accepted without the model: '.$slip);
    ok(credit($organs,$slip,$i,true)===1.0,'A judged slip was refused: '.$slip);
}
ok($asked===['Cloroplast','Mitocondria'],'Judge calls: '.json_encode($asked));
// A verdict recorded for the old key never follows an edited key.
ok(credit($organs,'Cloroplast',0)===1.0,'The recorded verdict was not reused');
$rekeyed=$organs;
$rekeyed['control']=preg_replace('/^\$answer\[0\] = ".*"$/m','$answer[0] = "Vacuole"',$organs['control'],1);
ok(credit($rekeyed,'Cloroplast',0)===0.0,'An old verdict credited an answer to a new key');
ok(credit($rekeyed,'Vacuole',0)===1.0,'The edited key does not score');
$asked=[];
foreach ([[2,'ilium'],[3,'mitosis'],[4,'ureter'],[5,'hypotonic'],[5,'not hypertonic'],[0,'Ribosome'],[0,'Ribosom'],
    [0,'chlorophyll'],[0,'chromoplast'],[1,'Chloroplas'],[7,'nucleolus']] as [$i,$wrong])
    ok(credit($organs,$wrong,$i,true)===0.0,"A different term was credited: $wrong");
ok($asked===[],'A vetoed term reached the judge: '.json_encode($asked));
foreach ([['lactose','lactase'],['lactase','lactose'],['increases','decreases'],['endothermic','exothermic'],
    ['disaccharide','monosaccharide'],['series','parallel'],['sulfite','sulfate'],['photosystem II','photosystem I'],
    ['total','not total'],['inhale','exhale']] as [$key,$wrong])
    ok(stemStudioMeaningVeto([$key],$wrong,[],[]),"No veto for $wrong against $key");
foreach ([['Chloroplast','Cloroplast'],['Mitochondria','Mitocondria'],['total','overall'],['total','whole'],
    ['Cell membrane','Cell membrain'],['Nucleus','Nuclues'],['add','add them'],['Golgi Apparatus','Golgi aparatus']] as [$key,$right])
    ok(!stemStudioMeaningVeto([$key],$right,[],['Ribosomes','Vacuole']),"Vetoed a slip or synonym: $right");
// The same judge cannot credit the other printed choice.
ok(credit($rules,'same',2,true)===0.0 && credit($rules,'adds up',0,true)===0.0 && $asked===[],'A printed wrong choice was judged');
ok(credit($rules,'overall',1,true)===1.0 && $asked===['overall'],'A synonym was not judged');

// Only guarded import marks change what the grading model is told.
$old=stemCellMeaningPrompt([0=>['context'=>'x']]);
$new=stemCellMeaningPrompt([0=>['context'=>'x','guard'=>true]]);
ok(!str_contains($old,'gap in a sentence') && !str_contains($old,'opposite') && str_contains($new,'gap in a sentence') &&
    str_contains($new,'opposite'),'Judge wording selection');
$told=[];
$GLOBALS['stemCellMeaningTestJudge']=static function(array $cells) use (&$told) {
    $told[]=array_filter(array_column($cells,'guard'));
    return array_map(static fn()=>'different',$cells);
};
$handTable=built($hand);
ok(!str_contains($handTable['control'],'guard-v1'),'Hand-authored mark changed');
credit($handTable,'brass',0,true);
credit($organs,'leaf',7,true);
ok($told===[[],[true]],'Guard flag: '.json_encode($told));
$GLOBALS['stemCellMeaningTestJudge']=static function(array $cells) use (&$asked) {
    foreach ($cells as $c) $asked[]=$c['response'];
    return array_map(static fn()=>'same',$cells);
};

// Marks published before this change replay without the new vetoes.
$legacy=$organs;
$legacy['control']=preg_replace('/^(\$stemmeaning\[2\]) = .*$/m','$1 = array("Diagram label. Old","label-v1")',$legacy['control']);
$asked=[];
credit($legacy,'ilium',2,true);
ok($asked===['ilium'],'An older mark changed behaviour');
unset($GLOBALS['stemCellMeaningTestJudge']);

// Capital and small letters are different alleles.
$alleles=built(sheet([['Green pea genotype','GG',['casesensitive'=>'1']],['Recessive genotype','gg',['casesensitive'=>'1']],
    ['Dihybrid genotype','aabb']],'Write each genotype.',false));
ok(!str_contains($alleles['control'],'$stemmeaning'),'A genotype reached the judge');
accepts($alleles,['GG'],0);
rejects($alleles,['gg','Gg'],0);
accepts($alleles,['gg'],1);
rejects($alleles,['GG','Gg'],1);

// Both models agreeing still cannot widen a label onto another bank word.
$labelled=sheet([['Controls the cell','Nucleus'],['Storage sac','Vacuole']],'Word Bank: Nucleus, Vacuole, Ribosome');
unset($labelled['approved']);
$agree=static fn($instruction,$content)=>isset($content['cells'])?
    ['results'=>array_map(static fn($c)=>['index'=>$c['index'],'variants'=>$c['answer']==='Nucleus'?['Ribosome','nucleolus','control center']:[]],$content['cells'])]:
    ['results'=>array_map(static fn($p)=>['index'=>$p['index'],'verdict'=>'same'],$content['pairs'])];
$draft=['questions'=>[$labelled]];
stemStudioExpandTableAccepts($draft,$agree);
$part=$draft['questions'][0]['parts'][0];
ok(($part['blankalt1']??'')==='control center' && ($part['blankalt2']??'')==='','Label wordings: '.json_encode($part));
// A proposal that is not a plain word is never left behind.
$draft=['questions'=>[$labelled]];
stemStudioExpandTableAccepts($draft,static fn($instruction,$content)=>isset($content['cells'])?
    ['results'=>array_map(static fn($c)=>['index'=>$c['index'],'variants'=>$c['answer']==='Nucleus'?['NaCl']:[]],$content['cells'])]:
    ['results'=>array_map(static fn($p)=>['index'=>$p['index'],'verdict'=>'same'],$content['pairs'])]);
ok($draft['questions'][0]===$labelled,'A rejected wording was kept: '.json_encode($draft['questions'][0]['parts'][0]));
// A word blank that is its own question gets its wordings at import.
$alone=['type'=>'string','title'=>'4','worksheetImport'=>true,'points'=>1,
    'prompt'=>'The battery voltage is the ___ voltage.','blankanswer'=>'total'];
stemStudioRecordCheck($alone,'fields');
ok(stemStudioVerification($alone)!==null,'Fixture is not checked');
$draft=['questions'=>[$alone,['type'=>'string','worksheetImport'=>true,'title'=>'5','points'=>1,'prompt'=>'Label: ___','blankanswer'=>'D']]];
$seen=[];
stemStudioExpandTableAccepts($draft,static function($instruction,$content) use (&$seen) {
    if (isset($content['cells'])) {
        $seen=array_column($content['cells'],'answer');
        return ['results'=>array_map(static fn($c)=>['index'=>$c['index'],'variants'=>['not total','overall','entire','partial']],$content['cells'])];
    }
    return ['results'=>array_map(static fn($p)=>['index'=>$p['index'],
        'verdict'=>$p['candidate']==='partial'?'different':'same'],$content['pairs'])];
});
$one=$draft['questions'][0];
ok($seen===['total'] && ($one['blankalt1']??'')==='overall' && ($one['blankalt2']??'')==='entire' &&
    stemStudioVerification($one)!==null,'Single blank wordings: '.json_encode([$seen,$one]));
$one['approved']=true;
accepts(built($one),['total','Overall','entire']);
rejects(built($one),['not total','partial']);
// A dropped word or a general noun names something broader, whatever a model says.
$asked=[];
$GLOBALS['stemCellMeaningTestJudge']=static function(array $cells) use (&$asked) {
    foreach ($cells as $c) $asked[]=$c['response'];
    return array_map(static fn()=>'same',$cells);
};
$layers=[['Outer boundary','Cell membrane'],['Rigid layer','Cell Wall'],['Packages proteins','Golgi Apparatus'],
    ['Folded network','Endoplasmic Reticulum'],['Controls the cell','Nucleus'],['Holds two atoms','ionic bond'],['A lens','Objective lens']];
foreach (['Label the parts.','Word Bank: Cell membrane, Cell Wall, Golgi Apparatus, Endoplasmic Reticulum, Nucleus, ionic bond, Objective lens'] as $prompt) {
    $broad=built(sheet($layers,$prompt));
    foreach ([[0,'Membrane'],[0,'membrane'],[0,'Membrain'],[0,'cell'],[1,'Wall'],[1,'Wal'],[1,'Cell'],[2,'Apparatus'],
        [3,'Reticulum'],[3,'Endoplasmic'],[4,'organelle'],[4,'cell structure'],[5,'bond'],[6,'lens'],[6,'Objective']] as [$i,$wrong])
        ok(credit($broad,$wrong,$i,true)===0.0,"A broader term was credited: $wrong ($prompt)");
    ok($asked===[],'A broader term reached the judge: '.json_encode($asked));
    accepts($broad,['Golgi'],2);
    foreach ([[0,'Cell membrain'],[0,'Cellmembrane'],[1,'Cell wal'],[1,'Cellwall'],[2,'Golgi aparatus'],[2,'Golji'],
        [3,'Endoplasmic reticulim'],[4,'Nuclues'],[4,'Neuclus']] as [$i,$slip])
        ok(credit($broad,$slip,$i,true)===1.0,"A clear slip was refused: $slip ($prompt)");
    $asked=[];
}
// With the choices printed, only spellings of the key reach the judge.
$atom=[['Electrons are held in the atom in these','shells'],['The centre of an atom is the','nucleus']];
$closed=built(sheet($atom,'Using the following words, answer the questions below. Word bank: electrons, neutrons, nucleus, protons, shells',false));
foreach (['orbits','Orbits','energy levels','orbitals','clouds'] as $wrong)
    ok(credit($closed,$wrong,0,true)===0.0,"A word outside the bank was credited: $wrong");
ok($asked===[],'A word outside the bank was judged: '.json_encode($asked));
ok(credit($closed,'shels',0,true)===1.0,'A slip of a bank word was refused');
$asked=[];
$open=built(sheet($atom,'Answer the questions below.',false));
ok(credit($open,'energy levels',0,true)===1.0 && $asked===['energy levels'],'An open blank lost its meaning check');
unset($GLOBALS['stemCellMeaningTestJudge']);
foreach (['bond','weight','mammal'] as $example)
    ok(str_contains(stemCellMeaningPrompt([['guard'=>true]]),$example) && !str_contains(stemCellMeaningPrompt([[]]),$example),
        'Broader-term instruction: '.$example);

// A genotype cell also takes the letters in brackets or after the matching word.
$chart=built(['type'=>'table','title'=>'Chart','worksheetImport'=>true,'approved'=>true,'points'=>3,'prompt'=>'Complete the chart.',
    'table'=>['rows'=>[['Genotype','Phenotype'],[['answer'=>'GG'],'Wings'],[['answer'=>'Gg'],'Wings'],[['answer'=>'gg'],'No wings']]]]);
accepts($chart,['GG','(GG)','homozygous (GG)','Homozygous dominant (GG)'],0);
rejects($chart,['(Gg)','(gg)','gg','homozygous recessive (GG)','heterozygous (GG)'],0);
accepts($chart,['Gg','(Gg)','heterozygous (Gg)','Heterozygous Gg'],1);
rejects($chart,['(GG)','(gg)','(gG)','homozygous (Gg)','Heterozygous (gg)','heterozygous (GG)','heterozygous','(G)'],1);
accepts($chart,['gg','(gg)','homozygous recessive (gg)','Homozygous (gg)'],2);
rejects($chart,['(GG)','(Gg)','GG','homozygous dominant (gg)','heterozygous (gg)','homozygous recessive'],2);

// A table of shares takes the same number as a percent or a fraction.
$share=['type'=>'table','title'=>'Shares','worksheetImport'=>true,'approved'=>true,'points'=>3,
    'prompt'=>'Create a two-way relative frequency table.',
    'table'=>['rows'=>[['Group','For','Against','Total'],['Young',['answer'=>'0.125'],['answer'=>'0.10'],['answer'=>'1.00']]]]];
$shares=built($share);
accepts($shares,['0.125','.125','12.5%','12.5 %','12.50 percent','25/200','1/8','125/1000'],0);
rejects($shares,['12.5','0.125%','12%','13%','0.13','25/100','1/7','8','25/0','1/8%','12.5%%'],0);
accepts($shares,['10%','20/200','0.1'],1);
rejects($shares,['10','1%','20/100'],1);
accepts($shares,['100%','200/200','1'],2);
$plainShare=$share;
$plainShare['prompt']='Record the mass of each sample in kilograms.';
ok(!str_contains(built($plainShare)['control'],'stemstudiotableshare'),'A measurement took a percent');
$plainShare['prompt']='Write each relative frequency as a decimal.';
ok(!str_contains(built($plainShare)['control'],'stemstudiotableshare'),'A requested decimal form took a percent');
unset($plainShare['worksheetImport']);
$plainShare['prompt']=$share['prompt'];
ok(!str_contains(built($plainShare)['control'],'stemstudiotableshare'),'A hand-authored table changed');

// Two models agreeing at import cannot list the general noun on its own.
// Filler words and two-word synonyms are not broader terms.
foreach ([['gets larger','larger'],['will increase','increases'],['somatic cell','body cell'],['chemical change','chemical reaction']] as [$key,$right])
    ok(!stemStudioBroaderWording([$key],$right),"Called broader: $right for $key");
foreach ([['Cell membrane','membrane'],['Cell Wall','cell'],['ionic bond','bond']] as [$key,$general])
    ok(stemStudioMeaningVeto([$key],$general,[],[],true),"A proposal dropped to $general");
foreach ([['Objective lens','Objective'],['Ocular lens','ocular'],['single replacement reaction','single replacement']] as [$key,$short])
    ok(!stemStudioMeaningVeto([$key],$short,[],[],true),"A short name was refused at import: $short");
echo "$checks imported wording checks passed\n";
