<?php
// Separate answer fields for joined blanks, Punnett squares and split
// charts, and the notice left on answered questions. No model calls.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','biology');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('i',32)];
$checks=0;
function structureCheck(bool $ok,string $what): void {
    global $checks;
    if (!$ok) throw new RuntimeException($what);
    ++$checks;
}

// Joined blanks are separate answers. Math with several blanks is not.
$parents='What are the genotypes of the parents? ___ x ___';
structureCheck(count(stemStudioBlankChain($parents)??[])===2,'Parent blanks were not split');
structureCheck(count(stemStudioBlankChain('Name the two products of respiration: ___ and ___.')??[])===0,'A named product list is left alone');
structureCheck(count(stemStudioBlankChain('What gases do plants take in and give out? ____ and _____')??[])===2,'And blanks were not split');
foreach (['Write 4500 in scientific notation: ___ x ___','What is 12? ___ x 10^___','Give the ratio: ___ : ___',
    'What are the coordinates? (___, ___)','Solve: ___ + ___ = 9','Balance the equation: ___ and ___',
    'What are two factors of 12? ___ x ___','What is the order? ___, ___','The parents are ___ x ___',
    'What is it? ___ x ___ meters wide','Who? ___ x ___ explain'] as $text)
    structureCheck(stemStudioBlankChain($text)===null,"Kept together: $text");
structureCheck(stemStudioSplitKey('Gg x gg',2)===['Gg','gg'] && stemStudioSplitKey('GG; Gg',2)===['GG','Gg'] &&
    stemStudioSplitKey(';',2)===null && stemStudioSplitKey('Gg',2)===null && stemStudioSplitKey('Gg and gg are the parents',3)===null,
    'Key split');

// Ruled lines from a scan can be a few units apart.
function ruled(array $xs,array $ys,int $jitter=0): array {
    $nodes=$segments=[];
    $n=0;
    foreach ($ys as $i=>$y) {
        $nodes['a'.$n]=[$xs[0]+($i?$jitter:0),$y]; $nodes['b'.$n]=[end($xs),$y+($i?0:$jitter)];
        $segments[]=['from'=>'a'.$n,'to'=>'b'.$n,'width'=>4]; $n++;
    }
    foreach ($xs as $x) {
        $nodes['a'.$n]=[$x+$jitter,$ys[0]]; $nodes['b'.$n]=[$x,end($ys)-$jitter];
        $segments[]=['from'=>'a'.$n,'to'=>'b'.$n,'width'=>6]; $n++;
    }
    return ['id'=>'studio-'.str_repeat('a',64),'alt'=>'grid','source'=>'geometry-diagram',
        'params'=>['diagram'=>json_encode(['nodes'=>$nodes,'segments'=>$segments]),'width'=>500,'height'=>260]];
}
structureCheck(stemStudioBlankGridFigure(ruled([10,245,484],[14,124,246],3))===[2,2],'2 by 2 grid not read');
structureCheck(stemStudioBlankGridFigure(ruled([10,170,330,484],[14,90,170,246]))===[3,3],'3 by 3 grid not read');
$labelled=ruled([10,245,484],[14,124,246]);
$d=json_decode($labelled['params']['diagram'],true); $d['labels']=[['at'=>[60,60],'text'=>'G']];
$labelled['params']['diagram']=json_encode($d);
structureCheck(stemStudioBlankGridFigure($labelled)===null,'A labelled square is not an empty grid');
$broken=ruled([10,245,484],[14,124,246]);
$d=json_decode($broken['params']['diagram'],true); $d['nodes'][$d['segments'][1]['to']][0]=200;
$broken['params']['diagram']=json_encode($d);
structureCheck(stemStudioBlankGridFigure($broken)===null,'A broken rule is not a grid');

// A fallback card: parent blanks with a separator key and a written square.
$ascii="Gg x gg\n\n         g      g\n      +------+------+\n   G  |  Gg  |  Gg  |\n      +------+------+\n".
    "   g  |  gg  |  gg  |\n      +------+------+";
function cross(string $square,array $diagram): array {
    global $parents;
    return ['type'=>'multipart','title'=>'Page 1 · 2','points'=>1,'worksheetImport'=>true,'sourcePage'=>1,
        'verified'=>false,'answerVerified'=>false,'diagram'=>$diagram,
        'prompt'=>"A heterozygous fly is crossed with a vestigial winged fly.\nShow the crosses with a Punnett square",
        'parts'=>[['prompt'=>$parents,'points'=>0.25,'referenceKey'=>';','type'=>'essay'],
            ['prompt'=>"Show the crosses with a Punnett square\n[picture]",'points'=>0.25,'type'=>'essay','referenceKey'=>$square],
            ['prompt'=>"What percentage will have wings?\n___",'points'=>0.25,'type'=>'essay','referenceKey'=>'50%'],
            ['prompt'=>"What percentage will be vestigial winged?\n___",'points'=>0.25,'type'=>'essay','referenceKey'=>'50%']]];
}
$draft=['questions'=>[cross($ascii,ruled([10,245,484],[14,124,246],3))]];
stemStudioRestructureImports($draft);
$q=$draft['questions'][0];
structureCheck(count($q['parts'])===8,'Expected 2 parents, 4 boxes, 2 percentages');
structureCheck(!isset($q['parts'][0]['referenceKey']) && !isset($q['parts'][1]['referenceKey']),'Separator key survived');
structureCheck(array_column(array_slice($q['parts'],2,4),'referenceKey')===['Gg','Gg','gg','gg'],'Box keys');
foreach ($q['parts'] as $i=>$part) structureCheck(preg_match_all(STEM_STUDIO_BLANK,$part['prompt'])<=1,"Part $i has two blanks");
structureCheck(abs(array_sum(array_column($q['parts'],'points'))-1)<1e-9,'Points total changed');
structureCheck(count(array_unique(array_column($q['parts'],'prompt')))===8,'Repeated prompts');
structureCheck(str_contains($q['sourceWarning'],stemStudioSquareNotice()) && !stemStudioSourceReady($q),'Square card was not held');
structureCheck(stemStudioPendingFields($q)!==[] && array_column(stemStudioPendingFields($q),'field')===[1,2],
    'The writer is asked for the two parent keys only');
$again=$draft; stemStudioRestructureImports($again);
structureCheck($again===$draft,'Restructure is not stable');
// The teacher supplies the parent keys and approves. It must compile.
$q['parts'][0]['referenceKey']='Gg'; $q['parts'][1]['referenceKey']='gg';
foreach ($q['parts'] as &$part) $part['rubric']='Correct | 1'; unset($part);
unset($q['diagram']);
$q['approved']=true;
$compiled=stemStudioCompileQuestion($q,true);
structureCheck(!empty($compiled['control']) && str_contains($compiled['text'],'$answerbox[7]'),'Approved square card did not compile');

// A labelled or larger grid is not split, and neither is a saved draft.
$keep=['questions'=>[cross($ascii,$labelled),cross($ascii,ruled([10,170,330,484],[14,90,170,246])),
    cross($ascii,ruled([10,245,484],[14,124,246]))+['approved'=>true]]];
$out=$keep;
stemStudioRestructureImports($out);
structureCheck(count($out['questions'][0]['parts'])===5 && count($out['questions'][1]['parts'])===5,
    'Parent blanks split but the square stays whole');
structureCheck($out['questions'][2]===$keep['questions'][2],'An approved question changed');

// A single written question with two joined blanks.
$draft=['questions'=>[['type'=>'essay','points'=>2,'worksheetImport'=>true,'prompt'=>"Two flies are crossed.\n$parents",
    'referenceKey'=>'Gg x gg','title'=>'Page 1 · 3']]];
stemStudioRestructureImports($draft);
$q=$draft['questions'][0];
structureCheck($q['type']==='multipart' && array_column($q['parts'],'referenceKey')===['Gg','gg'] &&
    array_column($q['parts'],'points')===[1,1] && !isset($q['referenceKey']) && !stemStudioSourceReady($q),'Essay split');

// A chart copied into parts is one table again, with one graded cell each.
$chart="Fruit Fly Genetics\n\nComplete the chart:\nGenotype | Phenotype\n**GG** | Wings\n___ | Wings\n___ | Vestigial wings";
function chartCard(array $keys): array {
    global $chart;
    $parts=[['type'=>'essay','prompt'=>"Genotype | Phenotype\n**GG** | Wings\n___ | Wings",'points'=>0.5],
        ['type'=>'essay','prompt'=>"Genotype | Phenotype\n___ | Vestigial wings",'points'=>0.5]];
    foreach ($keys as $i=>$key) $parts[$i]['referenceKey']=$key;
    return ['type'=>'multipart','title'=>'Page 1 · 1','points'=>1,'worksheetImport'=>true,'sourcePage'=>1,
        'verified'=>false,'answerVerified'=>false,'prompt'=>$chart,'parts'=>$parts];
}
$draft=['questions'=>[chartCard(['Gg','gg']),chartCard([])]];
stemStudioRestructureImports($draft);
[$keyed,$unkeyed]=$draft['questions'];
structureCheck($keyed['type']==='essay' && !isset($keyed['parts']) && $keyed['tableCells']===['Gg','gg'],'Chart was not rejoined');
structureCheck($unkeyed['type']==='essay' && !isset($unkeyed['tableCells']) &&
    (stemStudioKeyRequest($unkeyed,0)['tableBlanks']??0)===2,'Unkeyed chart does not ask for two cells');
$done=['questions'=>[$keyed]];
stemStudioApplyTableKeys($done);
$q=$done['questions'][0];
structureCheck($q['type']==='table' && $q['table']['rows'][1]===['GG','Wings'] &&
    $q['table']['rows'][2][0]['answer']==='Gg' && !str_contains($q['prompt'],'|') && !str_contains(json_encode($q['table']),'**'),
    'Chart is not a native table');
structureCheck(!$q['verified'] && !$q['answerVerified'],'Chart was approved without a check');
$q['approved']=true;
$compiled=stemStudioCompileQuestion($q,true);
structureCheck(!empty($compiled['control']),'Approved chart did not compile');
// Genotype case must count in each cell.
function fieldScore(array $compiled,array $post): float {
    global $DBH;
    $_POST=$post;
    $score=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
    $_POST=[];
    return array_sum($score['raw']);
}
structureCheck(fieldScore($compiled,['qn1000'=>'Gg','qn1001'=>'gg'])==2,'Right cells did not score');
structureCheck(fieldScore($compiled,['qn1000'=>'gg','qn1001'=>'GG'])==0,'Wrong genotype case scored');
// Parts that do not match the chart row for row stay as they were.
$odd=chartCard(['Gg','gg']);
$odd['parts'][1]['prompt']="Genotype | Phenotype\n___ | Curly wings";
$draft=['questions'=>[$odd]];
stemStudioRestructureImports($draft);
structureCheck($draft['questions'][0]===$odd,'A mismatched chart was changed');

// The page reading: two blanks in one part and a ruled square.
$edges=[];
foreach ([20,300,580] as $y) $edges[]=[20,$y,900,$y,0,0];
foreach ([20,460,900] as $x) $edges[]=[$x,20,$x,580,0,0];
$row=['index'=>1,'label'=>'2','directions'=>'A heterozygous fly is crossed with a vestigial winged fly.','prompt'=>'',
    'credit'=>['total'=>'','parts'=>[]],'owner'=>2,'kind'=>'schematic','box'=>[1,1,900,900],
    'settings'=>json_encode(['edges'=>$edges,'labels'=>[],'circles'=>[],'ellipses'=>[],'shading'=>[]]),
    'parts'=>[$parents,'Show the crosses with a Punnett square','What percentage will have wings? ___'],
    'responses'=>[['kind'=>'label','box'=>[]],['kind'=>'drawing','box'=>[]],['kind'=>'value','box'=>[]]]];
$new=stemStudioSplitInventoryRow($row);
structureCheck(count($new['parts'])===7 && count($new['responses'])===7 && $new['owner']===0 &&
    array_column($new['responses'],'kind')===['written','written','written','written','written','written','value'] &&
    isset($new['_hold']),'Inventory row was not split into seven fields');
$card=['type'=>'essay','points'=>1,'prompt'=>$row['directions']."\n".implode("\n",$new['parts'])];
structureCheck(stemStudioInventoryLayout($card,$new,$row['directions']) && count($card['parts'])===7,
    'The split row does not fit the response layout');
// Blanks in the shared line, with responses already counted per blank.
$shared=['prompt'=>$parents,'parts'=>['What percentage will have wings? ___','What percentage will be vestigial? ___'],
    'responses'=>array_fill(0,4,['kind'=>'value','box'=>[]]),'owner'=>0,'kind'=>'none','box'=>[],'settings'=>'']+$row;
$new=stemStudioSplitInventoryRow($shared);
structureCheck(count($new['parts'])===4 && $new['prompt']==='' &&
    array_column($new['responses'],'kind')===['written','written','value','value'],'Shared blanks were not moved into parts');
// The printed page puts the cross and the question on one line.
$line="A heterozygous fly is crossed with a vestigial winged fly. $parents";
$given='A heterozygous fly is crossed with a vestigial winged fly.';
$oneLine=['directions'=>'','prompt'=>$line,'parts'=>$shared['parts'],
    'responses'=>array_fill(0,2,['kind'=>'value','box'=>[]])]+$shared;
$new=stemStudioSplitInventoryRow($oneLine);
structureCheck($new['prompt']===$given && count($new['parts'])===4 && !str_contains($new['parts'][0],'vestigial winged fly'),
    'The cross left the shared text');
$draft=['questions'=>[['type'=>'multipart','points'=>1,'worksheetImport'=>true,'prompt'=>$line,'title'=>'Page 1 · 2',
    'parts'=>[['type'=>'essay','prompt'=>$oneLine['parts'][0],'points'=>0.5],
        ['type'=>'essay','prompt'=>$oneLine['parts'][1],'points'=>0.5]]]]];
stemStudioRestructureImports($draft);
structureCheck($draft['questions'][0]['prompt']===$given && count($draft['questions'][0]['parts'])===4,'Fallback lost the cross');
$weighted=['questions'=>[['type'=>'multipart','points'=>2,'worksheetImport'=>true,'prompt'=>$line,'title'=>'Page 1 · 2',
    'parts'=>[['type'=>'essay','prompt'=>$oneLine['parts'][0],'points'=>1.5],
        ['type'=>'essay','prompt'=>$oneLine['parts'][1],'points'=>0.5]]]]];
$out=$weighted;
stemStudioRestructureImports($out);
structureCheck($out===$weighted,'Unequal shares were reset');
// Fields the reader separated itself, on a card with no "Show the crosses" line.
foreach ([['Parent 1: ___','Parent 2: ___'],
    ['Punnett square, top left box: ___','Punnett square, top right box: ___']] as $prompts) {
    $apart=['directions'=>'Two heterozygous flies are crossed.','prompt'=>'','parts'=>$prompts,
        'responses'=>array_fill(0,2,['kind'=>'label','box'=>[]])]+$shared;
    $new=stemStudioSplitInventoryRow($apart);
    structureCheck(isset($new['_hold']) && array_column($new['responses'],'kind')===['written','written'],
        'Already separated fields were not held');
    // A repair that echoes the split fields is held again.
    structureCheck(stemStudioSplitInventoryRow($new)['_hold']===$new['_hold'],'Echoed fields lost the hold');
}
$echo=stemStudioSplitInventoryRow(stemStudioSplitInventoryRow($oneLine));
structureCheck(isset($echo['_hold']),'Echoed blanks lost the hold');
$draft=['questions'=>[['type'=>'multipart','points'=>1,'worksheetImport'=>true,'prompt'=>'Two heterozygous flies are crossed. [1] x [2]',
    'title'=>'Page 1 · 3','parts'=>[['type'=>'string','prompt'=>'Blank 1 ___','blankanswer'=>'Gg','points'=>0.5],
        ['type'=>'string','prompt'=>'Blank 2 ___','blankanswer'=>'gg','points'=>0.5]]]]];
stemStudioRestructureImports($draft);
structureCheck(str_contains($draft['questions'][0]['sourceWarning']??'',stemStudioOrderNotice()),'Ordered blanks were not held');
// A count that cannot be aligned is left for the fallback route.
$bad=$row; $bad['responses'][]=['kind'=>'value','box'=>[]]; $bad['responses'][]=['kind'=>'value','box'=>[]];
structureCheck(array_diff_key(stemStudioSplitInventoryRow($bad),['_hold'=>1])===$bad,'A misaligned row changed');
$plain=['parts'=>['Find x. ___','Find y. ___'],'responses'=>array_fill(0,2,['kind'=>'value','box'=>[]])]+$shared;
$plain['prompt']=$plain['directions']='Solve.';
structureCheck(stemStudioSplitInventoryRow($plain)===$plain,'An ordinary row changed');

// A checked table keeps its check and loses only the stale sentence.
$notice=_('No answer was supplied. Verify the prompt and add a key or use manual grading.');
$table=['type'=>'table','points'=>2,'worksheetImport'=>true,'prompt'=>'Complete the table.','sourcePage'=>1,
    'title'=>'Page 1 · 1','sourceWarning'=>$notice,'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('b',64)],
    'table'=>['rows'=>[['','Formula'],['sodium hydroxide',['answer'=>'NaOH']],['calcium oxide',['answer'=>'CaO']]]]];
stemStudioRecordCheck($table,'blind');
structureCheck($table['verified'] && $table['answerVerified'],'Fixture table is not verified');
$draft=['title'=>'t','questions'=>[$table]];
$read=stemStudioRecoverWorksheetFields($draft)['questions'][0];
structureCheck(!isset($read['sourceWarning']) && $read['verified'] && $read['answerVerified'] &&
    $read['answerSeal']===stemStudioAnswerSeal($read) && stemStudioVerification($read)!==null,'Stale notice stayed');
$tampered=$table; $tampered['table']['rows'][1][1]['answer']='KOH';
stemStudioDropAnsweredNotice($tampered);
structureCheck($tampered['sourceWarning']===$notice,'A changed item was resealed');
$held=$table; unset($held['sourceCheck']); stemStudioUpdateVerification($held);
$kept=$held; stemStudioDropAnsweredNotice($held);
structureCheck(!$held['verified'] && $held===$kept,'An unverified question lost its notice');

echo "PASS: $checks worksheet structure checks\n";
