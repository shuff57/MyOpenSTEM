<?php
// A split card and a rejoined chart through keys, answer checks, approval
// and compiling. Every model reply is a local stub.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
function stemStudioText($s,$length,$required=false) {return $s;}
function stemStudioModelReady($task) {return true;}
function stemStudioModelSettings() {
    return ['document'=>['hint'=>['provider'=>'claude','model'=>'a'],'draft'=>['provider'=>'claude','model'=>'b'],
        'review'=>['provider'=>'claude','model'=>'c']]];
}
$routeAnswers=['What are the genotypes of the parents? [1] x [2]'."\n".'Blank 1 of 2: ___'=>'Gg',
    'What are the genotypes of the parents? [1] x [2]'."\n".'Blank 2 of 2: ___'=>'gg',
    'Punnett square, top left box: ___'=>'Gg','Punnett square, top right box: ___'=>'Gg',
    'Punnett square, bottom left box: ___'=>'gg','Punnett square, bottom right box: ___'=>'gg',
    "What percentage will have wings?\n___"=>'50%'];
function routeKey(array $problem,int $field): string {
    global $routeAnswers;
    return $routeAnswers[$problem['parts'][$field-1]];
}
function stemStudioModel($prompt,$input,$task,$schema,$images=null) {
    global $routeRows;
    if (isset($input['page'])) return ['results'=>$routeRows];
    if (isset($input['cards'])) return ['results'=>array_map(static fn($card)=>['index'=>$card['index'],
        'clean'=>true,'matches'=>true,'supported'=>true,'credit'=>['total'=>'','parts'=>[]],
        'responseCount'=>count($card['parts']),'evidence'=>'Every field and box matches the printed page.'],$input['cards'])];
    $cell=static fn($problem)=>array_map(static fn($address,$i)=>[$address[0],$address[1],['Gg','gg'][$i]],
        $problem['cellOrder'],array_keys($problem['cellOrder']));
    if (isset($schema['properties']['keys'])) {
        $keys=[];
        foreach ($input['questions'] as $problem) {
            if (isset($problem['cellOrder'])) $keys[]=['index'=>$problem['index'],'type'=>'table','fields'=>[],
                'answer'=>json_encode($cell($problem))];
            else $keys[]=['index'=>$problem['index'],'type'=>'multipart','answer'=>'',
                'fields'=>array_map(static fn($f)=>['field'=>$f['field'],'type'=>'essay',
                    'answer'=>routeKey($problem,$f['field'])],$problem['requestedFields'])];
        }
        return ['keys'=>$keys];
    }
    $compare=isset($input['pairs']);
    $results=[];
    foreach ($input[$compare?'pairs':'problems'] as $problem) {
        $fields=[];
        foreach ($problem['requestedFields'] as $f) {
            $answer=$f['proposed']['answer']??(isset($f['row'])?['Gg','gg'][$f['field']-1]:routeKey($problem,$f['field']));
            $fields[]=$compare?['field'=>$f['field'],'check'=>'The printed chart and cross support this field.','verdict'=>'agree']
                :['field'=>$f['field'],'solution'=>$answer];
        }
        $results[]=['index'=>$problem['index'],'fields'=>$fields];
    }
    return ['results'=>$results];
}
$GLOBALS['CFG']['GEN']=['filesigsecret'=>[str_repeat('r',32)],'stem_worksheet_cheaper_key_file'=>'unused',
    'stem_worksheet_sonnet'=>true];
$checks=0;
function routeCheck(bool $ok,string $what): void {
    global $checks;
    if (!$ok) throw new RuntimeException($what);
    ++$checks;
}

$parents='What are the genotypes of the parents? ___ x ___';
$heading="A heterozygous fly is crossed with a vestigial winged fly.";
$chart="Complete the chart:\nGenotype | Phenotype\nGG | Wings\n___ | Wings\n___ | Vestigial wings";
$draft=['title'=>'t','reviewNotes'=>'','questions'=>[
    ['type'=>'multipart','title'=>'Page 1 · 1','points'=>1,'worksheetImport'=>true,'sourcePage'=>1,'verified'=>false,
        'answerVerified'=>false,'prompt'=>$chart,'parts'=>[
            ['type'=>'essay','prompt'=>"Genotype | Phenotype\nGG | Wings\n___ | Wings",'points'=>0.5],
            ['type'=>'essay','prompt'=>"Genotype | Phenotype\n___ | Vestigial wings",'points'=>0.5]]],
    ['type'=>'multipart','title'=>'Page 1 · 2','points'=>1,'worksheetImport'=>true,'sourcePage'=>1,'verified'=>false,
        'answerVerified'=>false,'prompt'=>$heading,'parts'=>[
            ['type'=>'essay','prompt'=>$parents,'points'=>0.5,'referenceKey'=>';'],
            ['type'=>'essay','prompt'=>"What percentage will have wings?\n___",'points'=>0.5]]]]];
stemStudioCompleteKeys($draft);
[$table,$card]=$draft['questions'];
routeCheck(count($card['parts'])===3 && array_column($card['parts'],'referenceKey')===['Gg','gg','50%'],
    'Each blank did not get its own key');
routeCheck($table['type']==='essay' && $table['tableCells']===['Gg','gg'],'Chart cells were not keyed');
routeCheck(!str_contains(json_encode($draft),'shared prompt contains a blank'),'Chart still has an unassigned blank');
stemStudioCheckImportedAnswers($draft,['pages'=>[]],[]);
stemStudioApplyTableKeys($draft);
$draft=stemStudioRecoverWorksheetFields($draft);
[$table,$card]=$draft['questions'];
routeCheck($table['type']==='table','Chart is not a table');
routeCheck(!$card['verified'],'A card with interchangeable blanks was approved automatically');
routeCheck(!$table['verified'],'A chart without a page check was approved automatically');
foreach ([$table,$card] as $q) {
    if (isset($q['parts'])) {
        foreach ($q['parts'] as &$part) $part['rubric']='Correct | 1';
        unset($part);
    }
    $q['approved']=true;
    routeCheck(!empty(stemStudioCompileQuestion($q,true)['control']),'Approved question did not compile');
}

// The page reading: a part with two blanks used to send the whole page to
// the fallback. It now passes the layout, and stays held.
$routeRows=[['index'=>0,'label'=>'2','directions'=>$heading,'prompt'=>'','credit'=>['total'=>'','parts'=>[]],
    'owner'=>0,'kind'=>'none','box'=>[],'settings'=>'',
    'parts'=>[$parents,"What percentage will have wings?\n___"],
    'responses'=>[['kind'=>'label','box'=>[]],['kind'=>'value','box'=>[]]]]];
StemStudioWorksheetModels::$active=true;
StemStudioWorksheetModels::$reviewsLeft=2;
$page=stemStudioInventoryPage(__DIR__.'/../img/studio/spring.png',1,'Test',true);
routeCheck($page!==null,'The split reading was declined');
$q=$page['questions'][0];
routeCheck(count($q['parts'])===3 && count($q['responseLayout']['fields'])===3,'Reading did not make three fields');
routeCheck(!isset($q['sourceCheck']) && str_contains($q['sourceWarning'],stemStudioOrderNotice()),'Reading was not held');
stemStudioCompleteKeys($page);
routeCheck(array_column($page['questions'][0]['parts'],'referenceKey')===['Gg','gg','50%'],'Inventory keys');
stemStudioCheckImportedAnswers($page,['pages'=>[]],[]);
$page=stemStudioRecoverWorksheetFields($page);
$q=$page['questions'][0];
routeCheck(!$q['verified'],'Held reading became approved');
foreach ($q['parts'] as &$part) $part['rubric']='Correct | 1'; unset($part);
$q['approved']=true;
routeCheck(!empty(stemStudioCompileQuestion($q,true)['control']),'Approved reading did not compile');

echo "PASS: $checks worksheet structure route checks\n";
