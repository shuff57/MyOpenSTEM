<?php
// Blind evidence can repeat a part label. Even a positive comparison must
// not certify a contradictory literal. No network or persisted assessment.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$count=0;
$failures=[];
function evidenceCheck(array $key,string $observed,?string $unit,bool $veto):void {
    global $count,$failures;
    ++$count;
    if (stemStudioFieldContradicts($key,$observed,$unit)!==$veto)
        $failures[]=($veto?'Missed conflict ':'Unexpected veto ').$key['answer'].' vs '.$observed;
}
$number=['type'=>'number','answer'=>'8'];
foreach (['D = 12 cm','Depth = 12 cm','Water depth: 12.00 cm','(D = 12 cm)','(a) 12 cm',
    'a) Depth = 12.0 cm','Part (a): 12 cm','b. +12.00 cm','Depth = (12 cm)','Depth = 12 (cm)',
    'Depth = 8 m','D ≥ 8 cm','Depth < 8 cm','Depth >= 12 cm','D = 8?','Depth = 12 cm?',
    'Label A: 12 cm','Final answer: **Depth = 12 cm**','(b) 0.08000000000001 m','Depth = unknown','(b) ?',
    'Depth (m) = 8','Depth (cm): 8.8','(12) cm','D != 8 cm'] as $value)
    evidenceCheck($number,$value,'cm',true);
foreach (['D = 8 cm','Depth = 8 cm','Water depth: 8.00 cm','(D = 8 cm)','(a) 80 mm',
    'a) Depth = 0.08 m','Part (a): +.08 m','b. +8.0 cm','Depth = (80 mm)','Depth = 8 (cm)',
    'Final answer: **Depth = 8 cm**','Depth = 8.0 × 10⁻² m','D = 8/100 m','A: \boxed{80\,\mathrm{mm}}',
    '2x = 10','A: 2x = 10','Depth = 24 / 3 = 8 cm','Depth = 8 cm because the tick represents two centimeters.',
    'Initially D = 0 cm. At the end D = 8 cm.','Sample A: use the previous reading to compare.',
    '2:1','A: 2:1','Volume (mL) | Time (s)','E = mc²','H₂ + O₂ → H₂O','D = m = 4 cm',
    'A: 3x + 4 = 10','Depth (m) = .08','(8) cm','(a) −2 + 10 = 8 cm'] as $value)
    evidenceCheck($number,$value,'cm',false);
foreach (['8 g'=>false,'8000 mg'=>false,'8 kg'=>true,'21 g'=>true,'0.021 kg'=>true] as $measure=>$veto)
    evidenceCheck(['type'=>'cell','answer'=>'8'],'Contents = '.$measure,'g',$veto);
foreach (['(A) root','Label A: root','A: root.','Part (A): Root','Label B: (root)',
    'A) **root**','A: root?','A: leaf?','Position A: root','Label #9: ?','Label A: the root.'] as $value)
    evidenceCheck(['type'=>'string','answer'=>'leaf'],$value,null,true);
foreach (['(A) leaf','Label A: LEAF','A: Leaf.','Label (a): leaf','A: the leaf',
    'Label A: Leaf (blade)','A: leaf or blade','A: leaf, also called the blade','A: The green leaf carries out photosynthesis.',
    'E. coli','A: The pointer is over the leaf.','A: 6 CO2 + 6 H2O → C6H12O6 + 6 O2'] as $value)
    evidenceCheck(['type'=>'string','answer'=>'leaf'],$value,null,false);
evidenceCheck(['type'=>'string','answer'=>'Co','caseSensitive'=>true],'Label B: CO.',null,true);
evidenceCheck(['type'=>'string','answer'=>'Co','caseSensitive'=>true],'Label B: Co.',null,false);
evidenceCheck(['type'=>'string','answer'=>'the leaf'],'Label B: the leaf.',null,false);
evidenceCheck(['type'=>'cell','answer'=>'NaCl','accept'=>['sodium chloride']],'(a) sodium chloride',null,false);
evidenceCheck(['type'=>'cell','answer'=>'NaCl','accept'=>['sodium chloride']],'(a) potassium chloride',null,true);
if ($failures) throw new LogicException(implode("\n",$failures));
// Reordered field IDs and a deliberately overconfident final reviewer. A
// swapped key must stop before that reviewer can certify the wrong answer.
$CFG['GEN']=['filesigsecret'=>[random_bytes(32)],'stem_worksheet_cheaper_key_file'=>'unused'];
StemStudioWorksheetModels::$active=true;
function stemStudioModelReady($task='draft'): bool {return true;}
function stemStudioModelSettings(): array {return ['document'=>StemStudioWorksheetModels::models()];}
function stemStudioText($value,int $limit,bool $required=false): string {
    if (!is_string($value) || mb_strlen($value)>$limit || ($required && trim($value)===''))
        throw new InvalidArgumentException('Bad fixture text');
    return trim($value);
}
function stemStudioModel($instructions,$input,$role,$schema,$images): array {
    global $calls,$solutions;
    $op=array_key_first($input);
    $calls[]=$op;
    if (!in_array($op,['problems','pairs'],true)) throw new LogicException('Unexpected operation');
    $fields=[];
    foreach ($input[$op][0]['requestedFields'] as $f) {
        $field=$f['field'];
        $fields[]=['field'=>$field]+($op==='problems'?['solution'=>$solutions[$field-1]]:
            ['verdict'=>'agree','check'=>'Reviewed the requested position and measurement.']);
    }
    return ['results'=>[['index'=>0,'fields'=>array_reverse($fields)]]];
}
foreach ([
    ['Read the depth in the two tanks.',['Tank I: ___ cm','Tank II: ___ cm'],'value',
        ['8','12'],['Depth = 8 cm','Depth = 0.12 m']],
    ['Name the seedling part that primarily performs each function.',['A. Captures light: ___','B. Takes up water: ___'],'label',
        ['leaf','root'],['A: the leaf','Label B: root.']]
] as [$prompt,$parts,$kind,$answers,$solutions]) foreach ([false,true] as $swapped) {
    $q=stemStudioInventoryQuestion(compact('prompt','parts')+['kind'=>'none','box'=>[],'label'=>'1',
        'responses'=>array_fill(0,2,['kind'=>$kind,'box'=>[]]),'owner'=>0,'settings'=>'','directions'=>''],1,'Test',null);
    $q['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('d',64)];
    $fields=[];
    foreach ($swapped?array_reverse($answers):$answers as $i=>$answer)
        $fields[]=['field'=>$i+1,'type'=>$kind==='label'?'label':'number','answer'=>$answer];
    stemStudioApplyFieldKeys($q,['type'=>'multipart','answer'=>'','fields'=>$fields],stemStudioPendingFields($q));
    $draft=['questions'=>[$q]];
    $calls=[];
    stemStudioCheckImportedAnswers($draft,['pages'=>[]],[]);
    $saved=stemStudioNormalizeDraft(json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true))['questions'][0];
    if ($calls!==($swapped?['problems']:['problems','pairs']) || !empty($saved['verified'])===$swapped ||
        isset($saved['answerSeal'])===$swapped || $saved['parts']!==$q['parts'])
        throw new LogicException('Wrong verification decision or changed answers for '.$kind);
    try { $compiled=stemStudioCompileQuestion($saved,true); }
    catch (InvalidArgumentException $e) {
        if (!$swapped || !str_contains($e->getMessage(),'approve')) throw $e;
        continue;
    }
    if ($swapped) throw new LogicException('Swapped key passed assignment');
    foreach ([$answers,array_reverse($answers)] as $attempt) {
        $_POST=['qn1000'=>$attempt[0],'qn1001'=>$attempt[1]];
        $raw=stemStudioStandalone($DBH,$compiled,19,true)->scoreQuestion(0)['raw'];
        $_POST=[];
        if (array_map('floatval',$raw)!==array_fill(0,2,$attempt===$answers?1.:0.))
            throw new LogicException('Native response changed for '.$kind);
    }
}
echo "$count literal evidence, unit conversion and prose controls plus native swap checks passed\n";
