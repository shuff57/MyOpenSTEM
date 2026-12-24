<?php
// First-upload electron counts for printed ions through
// stemStudioConvertDocument, with scripted model replies. The charge on each
// given ion must not keep a plain count away from the independent checker.
//   php tests/stemstudio_ion_count_live.php
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';

$CFG['GEN']=['filesigsecret'=>[random_bytes(32)],'stem_worksheet_cheaper_key_file'=>'unused',
    'stem_worksheet_sonnet'=>true,'stem_ai_url'=>'http://127.0.0.1:1'];
const STUDIO_IONS=['Al⁺³'=>'10','Fe⁺³'=>'23','Mg⁻²'=>'14','Sn⁺²'=>'48','Co⁻²'=>'29',
    'Co⁻³'=>'30','Li⁺¹'=>'2','Cr⁺³'=>'21','Rb⁻¹'=>'38','Pt⁺²'=>'76'];
$checks=0;
function ionCheck(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new LogicException($why);
    ++$checks;
}
function stemStudioText($text,int $limit,bool $required=false): string {return trim($text);}
function stemStudioModelReady($task='draft'): bool {return true;}
function stemStudioModelSettings(): array {return ['document'=>StemStudioWorksheetModels::models()];}
function stemStudioModel($instructions,$input,$role,$schema,$images=null): array {
    global $mode,$calls;
    $op=array_key_first($input);
    $calls[]=$op;
    $credit=['total'=>'','parts'=>[]];
    $parts=[];
    foreach (array_keys(STUDIO_IONS) as $i=>$ion) $parts[]='___ '.($i+1).'. '.$ion;
    $row=['index'=>0,'label'=>'1','kind'=>'none','settings'=>'','parts'=>$parts,'owner'=>0,
        'responses'=>array_fill(0,10,['kind'=>'value','box'=>[]]),'directions'=>'',
        'prompt'=>'For each of the ions listed, identify the total number of electrons for each','box'=>[],'credit'=>$credit];
    if ($op==='page') return ['results'=>[$row]];
    if ($op==='repairs') return ['results'=>[$row]];
    if ($op==='cards') {
        // The page comparison rejects the card once, then never answers.
        $audits=count(array_keys($calls,'cards'));
        if ($mode==='page-lost' && $audits>1) throw new RuntimeException('Incomplete worksheet response');
        return ['results'=>[['index'=>0,'supported'=>true,'matches'=>$mode!=='page-lost','clean'=>true,'responseCount'=>10,
            'credit'=>$credit,'evidence'=>'Ten ions and ten blanks are compared here.']]];
    }
    $answers=array_values(STUDIO_IONS);
    $reply=[];
    foreach ($input[$op] as $request) {
        $fields=[];
        foreach ($request['requestedFields'] as $field) {
            $id=$field['field'];
            $answer=$answers[$id-1];
            if ($op==='questions') {
                if ($mode==='wrong-key' && $id===3) $answer='12';
                if ($mode==='swapped-key' && $id<3) $answer=$answers[2-$id];
                $fields[]=['field'=>$id,'type'=>'number','answer'=>$answer];
            }
            elseif ($op==='pairs') $fields[]=['field'=>$id,'check'=>'Protons minus the charge give this count.',
                'verdict'=>$mode==='disagree' && $id===4?'disagree':'agree'];
            elseif ($op==='problems') {
                if ($mode==='other-count' && $id===7) $answer='3';
                $fields[]=['field'=>$id,'solution'=>"Protons adjusted by the charge.\nFinal answer: ".$answer];
            } else throw new LogicException('Unscripted request: '.$op);
        }
        $reply[]=['index'=>$request['index'],'fields'=>$fields]+($op==='questions'?['type'=>'multipart','answer'=>'']:[]);
    }
    return [$op==='questions'?'keys':'results'=>$reply];
}
function ionImport(string $case): array {
    global $mode,$calls;
    $mode=$case;
    $calls=[];
    $image=imagecreatetruecolor(800,900);
    imagefill($image,0,0,0xffffff);
    foreach (array_keys(STUDIO_IONS) as $i=>$ion) imagestring($image,5,40,60+$i*70,'___ '.($i+1),0);
    ob_start();
    imagepng($image);
    $draft=stemStudioConvertDocument(['type'=>'image','bytes'=>ob_get_clean(),
        'checkpoint'=>static function() {}],'Science');
    $questions=stemStudioNormalizeDraft($draft)['questions'];
    ionCheck(count($questions)===1 && count($questions[0]['parts']??[])===10,"$case: lost the ten blanks");
    return $questions[0];
}

$q=ionImport('ok');
ionCheck(in_array('problems',$calls,true) && in_array('pairs',$calls,true),'The counts never reached the checker');
ionCheck(!empty($q['verified']) && !empty($q['sourceCheck']) && ($q['answerCheck']??null)==='fields','Not approved');
// Number boxes stop at eight per card, so ten counts stay written answers
// that carry the checked key.
ionCheck(array_column($q['parts'],'type')===array_fill(0,10,'essay'),'Changed the response type');
ionCheck(array_column($q['parts'],'referenceKey')===array_values(STUDIO_IONS),'Wrong key order');
$again=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields(['questions'=>[$q]]))['questions'][0];
ionCheck($again['parts']===$q['parts'] && !empty($again['verified']),'Reopening withdrew the approval');
ionCheck(substr_count(stemStudioCompileQuestion($q,true)['text'],'answerbox')>=10,'Did not compile all ten fields');

// A wrong or swapped proposed key stays held even when the comparison agrees.
foreach (['disagree','other-count','wrong-key','swapped-key','page-lost'] as $case) {
    $q=ionImport($case);
    ionCheck(empty($q['verified']) && empty($q['answerVerified']) && !isset($q['answerSeal']) &&
        array_column($q['parts'],'type')===array_fill(0,10,'essay'),"$case: approved a disputed or unchecked card");
    ionCheck($case!=='page-lost' || (!isset($q['sourceCheck']) && !in_array('problems',$calls,true)),
        'A card without a page check reached the checker');
}

// The exception covers particle counts of a printed ion and nothing else.
$checked=['sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64)]];
$ask='Identify the total number of electrons for each. Al⁺³';
ionCheck(stemStudioGivenIonCount($checked,$ask,'10'),'Plain count refused');
ionCheck(!stemStudioGivenIonCount([],$ask,'10'),'Allowed without a page check');
foreach (['10.5','-3','+3','3+'] as $answer)
    ionCheck(!stemStudioGivenIonCount($checked,$ask,$answer),"Allowed $answer");
foreach (['What is the charge of Al⁺³?','Write the charge and the number of electrons in Al⁺³.',
    'How many electrons does Al⁺³ have? Show your work.','Give the number of electrons in Al⁺³ to 2 significant figures.',
    'How many electrons in the ion with a ⁺³ charge?','How many electrons in the 3⁺ ion?',
    'State the oxidation number of Fe⁺³.'] as $prompt)
    ionCheck(!stemStudioGivenIonCount($checked,$prompt,'3'),"Allowed: $prompt");
echo "$checks ion count live checks passed\n";
