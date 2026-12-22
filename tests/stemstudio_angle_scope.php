<?php
// CLI only. Synthetic pages, no provider or persistent database. The reader
// can invent a plausible instruction, and both answer checks always agree.
// Only the original page audit may corroborate the scope or actual marking.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']=['filesigsecret'=>[random_bytes(32)],'stem_worksheet_cheaper_key_file'=>'unused',
    'stem_worksheet_sonnet'=>true,'stem_worksheet_parallel'=>false];
StemStudioWorksheetModels::$active=true;
function stemStudioText($text,int $max,bool $required=false): string {
    if (!is_string($text) || mb_strlen($text)>$max || ($required && trim($text)===''))
        throw new InvalidArgumentException('Invalid fixture text');
    return trim($text);
}
function stemStudioModelReady($task='draft'): bool {return true;}
function stemStudioModelSettings(): array {return ['document'=>StemStudioWorksheetModels::models()];}
function stemStudioModel($instructions,$input,$task,$schema,$images): array {
    global $row,$audit,$calls,$candidate;
    $op=array_key_first($input);
    $calls[]=$op;
    if ($op==='page') return ['results'=>[$row]];
    $request=$input[$op][0];
    if ($op==='cards' || $op==='exercises' || ($op==='questions' && isset($request['box']))) {
        if (!$images || str_contains(json_encode($input),'referenceKey')) throw new LogicException('Bad source comparison');
        if (isset($audit['angleSource'])) {
            if (isset($request['printedLabel']))
                scopeCheck($request['printedLabel']==='3','source label differs from the exercise number');
            scopeCheck(isset($schema['properties']['results']['items']['properties']['angleSource']),
                'no angle scope requested from source examiner');
        }
        return ['results'=>[$audit]];
    }
    if ($op==='questions') return ['keys'=>[['index'=>0,'type'=>'number','answer'=>$candidate]]];
    if (!in_array($op,['problems','pairs'],true)) throw new LogicException('Unexpected extra pass: '.$op);
    $reply=$op==='problems'?['solution'=>$candidate]:['verdict'=>'agree','check'=>'The independent result is '.$candidate.'.'];
    if (isset($request['requestedFields'])) $reply=['fields'=>[['field'=>1]+$reply]];
    return ['results'=>[['index'=>0]+$reply]];
}

// The number and direction appear outside the crop. Only the square control
// contains a right-angle mark. The other corners merely look perpendicular.
function scopePage(string $path,string $printed,string $target,bool $square,bool $ordinary,bool $inline=false,string $letter='p'): GdImage {
    $im=imagecreatetruecolor(680,320);
    imagefill($im,0,0,0xffffff);
    if (!$inline) imagestring($im,5,8,5,$printed,0);
    imagestring($im,4,8,36,'3. '.($inline && $printed!==''?$printed.' ':'').$target,0);
    if ($ordinary && $target==='Find p.') imagestring($im,5,130,180,'2p = 128',0);
    if (!$ordinary) {
        imagesetthickness($im,2);
        foreach ([[102,82],[420,270],[384,132]] as [$x,$y]) imageline($im,102,270,$x,$y,0);
        if ($square) imagerectangle($im,102,249,123,270,0);
        imagestring($im,5,257,237,'26 deg',0);
        imagestring($im,5,145,170,$letter,0);
    }
    imagepng($im,$path);
    return $im;
}
$direction='The outer angle is a right angle.';
$mixed='Right angles and angles on a straight line';
$other='For exercises 1 and 2 only: '.$direction;
$range='For exercises 1-3: '.$direction;
$list='For exercises 1, 2 and 3: '.$direction;
$later='For exercises 4-6: '.$direction;
$printed=['label'=>'3','basis'=>'printed','scope'=>'item','direction'=>$direction];
$group=['scope'=>'group']+$printed;
$mark=['label'=>'3','basis'=>'square','scope'=>'item','direction'=>''];
$unclear=['label'=>'3','basis'=>'unclear','scope'=>'none','direction'=>''];
$none=['basis'=>'none']+$unclear;
$cases=[
    // page text, reader's asserted direction, independent scope, reader evidence, release, flags
    'item inline'=>[$direction,$direction,$printed,'printed',true,'inline'],
    'group heading'=>[$direction,$direction,$group,'printed',true],
    'numbered range includes target'=>[$range,$direction,$group,'printed',true],
    'numbered list includes target'=>[$list,$direction,$group,'printed',true],
    'actual square'=>['','',$mark,'square',true,'marked'],
    'ordinary item'=>['','',null,'',true,'ordinary'],
    'mixed converted to explicit'=>[$mixed,$direction,$unclear,'printed',false],
    'scope excludes this item'=>[$other,$direction,['scope'=>'none']+$printed,'printed',false],
    'conflicting numbered list'=>[$other,$direction,$group,'printed',false],
    'conflicting numbered range'=>[$later,$direction,$group,'printed',false],
    'wrong printed label'=>[$direction,$direction,['label'=>'03']+$printed,'printed',false],
    'wrong relationship'=>[$direction,$direction,['direction'=>'The angles lie on a straight line.']+$printed,'printed',false],
    'missing statement'=>[$direction,$direction,['direction'=>'']+$printed,'printed',false],
    'audit omitted'=>[$direction,$direction,null,'printed',false],
    'invented inline direction'=>['',$direction,$none,'printed',false,'inline'],
    'invented square'=>['','',$none,'square',false],
    'unscoped square'=>['','',['scope'=>'group']+$mark,'square',false],
    'square with unrelated text'=>['','',['direction'=>$direction]+$mark,'square',false],
    'mixed topic retained'=>[$mixed,$mixed,$unclear,'printed',false],
    'example only'=>['Example: '.$direction,'Example: '.$direction,$unclear,'printed',false],
    'omitted actual direction'=>[$direction,'',$printed,'printed',false],
    'bare angle'=>['','',$none,'',false],
    'letter alone'=>['','',$unclear,'',false,'letter'],
    'no visual retained'=>['','',$none,'',false,'missing'],
    'static invented direction'=>[$mixed,$direction,$unclear,'',false],
];
// The audit's own explanation can contradict an affirmative group claim.
foreach ([
    'except target'=>['For exercises 1-5, except 3: ','The printed direction applies to exercises 1–5, except 3.'],
    'excluding target'=>['For exercises 1-5 (excluding 3): ','The direction covers exercises 1–5 (excluding 3).'],
    'not applicable'=>['Not for exercise 3: ','The direction does not apply to exercise 3.'],
    'apart from target'=>['For exercises 1-5 apart from 3: ','The direction applies to exercises 1–5 apart from 3.'],
] as $id=>[$prefix,$explanation]) {
    $cases[$id]=[$prefix.$direction,$direction,$group,'printed',false,'',$explanation];
}
$traces=[
    // Original heading, converted heading, independent result, expected, exercise mode.
    'trace scoped'=>[$direction,$direction,$printed,true],
    'trace mixed'=>[$mixed,$direction,$unclear,false],
    'trace other numbers'=>[$other,$direction,['scope'=>'none']+$printed,false],
    'trace wrong label'=>[$direction,$direction,['label'=>'1']+$printed,false],
    'trace missing audit'=>[$direction,$direction,null,false],
    'trace missing picture'=>['','',$none,false,'missing'],
    'trace ambiguous letter'=>['','',$unclear,false,'letter'],
    'trace algebra letter'=>['','',$none,true,'algebra'],
];
$textOnly=[
    'isolated variable'=>['Find r.',false],
    'value request'=>['Calculate the value of n.',false],
    'unnamed angle'=>['Find the missing angle.',false],
    'unnamed with blank'=>['What is the measure of the missing angle? ___°',false],
    'placeholder'=>['Find angle y in degrees. [blank]',false],
    'direct label'=>['m∠A = ___°',false],
    'formatted label'=>['\(m\angle ABC\) = [blank]°',false],
    'complete triangle'=>['In triangle ABC two angles are 38 and 78 degrees. Find the missing angle p.',true],
    'complete unnamed triangle'=>['In triangle ABC two angles are 38 and 78 degrees. Find the missing angle.',true],
];
$fanTasks=['Find angle x.', 'Find angle x. ___','Find angle x in degrees. [blank]','Find the missing angle.','m∠x = ___°'];
$fail=[];$checks=0;
function scopeCheck(bool $ok,string $message): void {
    global $name,$fail,$checks;
    ++$checks;
    if (!$ok) $fail[$name][]=$message;
}
function scopeResult(array $draft,bool $release,?bool $sourced=null): void {
    global $DBH;
    $normal=stemStudioNormalizeDraft($draft);
    $q=$normal['questions'][0];
    scopeCheck(!empty($q['verified'])===$release && empty($q['approved']),'automatic eligibility');
    scopeCheck(isset($q['sourceCheck'])===($sourced??$release),'source status after recovery');
    $check=stemStudioCheckDraft($DBH,$normal,true)[0];
    scopeCheck(!isset($check['error'])===$release,'native Check');
    if (!$release || isset($check['error'])) return;
    $compiled=stemStudioCompileQuestion($q,true);
    foreach (['64','63','112',''] as $answer) {
        $_POST=['qn0'=>$answer];
        try {$score=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);}
        finally {$_POST=[];}
        scopeCheck(empty($score['errors']) && (float)$score['raw'][0]===($answer==='64'?1.:0.),'native mark');
    }
}
function scopeReopen(array $q): void {
    global $DBH;
    // Simulate a valid old receipt, without relying on a stale hash or
    // missing source record to reject an impossible or incomplete task.
    $q['verified']=$q['answerVerified']=true;
    $q['answerCheck']=isset($q['responseLayout'])?'fields':'blind';
    $q['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('a',64)];
    if (isset($q['diagram'])) $q['sourceCheck']['angleBasis']='printed';
    unset($q['sourceWarning'],$q['missingImage']);
    $q['answerSeal']=stemStudioAnswerSeal($q);
    $draft=['questions'=>[$q]];
    $listed=$draft;
    stemStudioRefreshRetiredResults($listed);
    foreach ([$listed,stemStudioNormalizeDraft($draft),stemStudioRecoverWorksheetFields($draft)] as $restored) {
        $copy=$restored['questions'][0];
        scopeCheck(empty($copy['verified']) && empty($copy['approved']) &&
            isset(stemStudioCheckDraft($DBH,$restored,true)[0]['error']),'restored stale release');
        scopeCheck($copy['prompt']===$q['prompt'] && $copy['number']===$q['number'],'altered a saved answer');
    }
}
stemStudioWorkspace(function($dir) use ($cases,$traces,$textOnly,$fanTasks,$other,$mixed,$range,$list,$later) {
    global $DBH,$row,$audit,$name,$calls,$candidate;
    $candidate='64';
    $path=$dir.'/student.png';
    foreach ($cases as $name=>$case) {
        [$printed,$direction,$source,$evidence,$release]=$case;
        $mode=$case[5]??'';
        $ordinary=$mode==='ordinary';
        $target=$ordinary?'What is 8 times 8?':($mode==='letter'?'Find p.':'Find the missing angle p.');
        $im=scopePage($path,$printed,$target,$mode==='marked',$ordinary,$mode==='inline');
        $settings=['kind'=>'right','variable'=>'p','givens'=>[26],'position'=>1,'start'=>0,'clockwise'=>false,
            'evidence'=>$evidence];
        $visual=!$ordinary && $mode!=='missing';
        $row=['index'=>0,'label'=>'3','directions'=>$mode==='inline'?'':$direction,
            'prompt'=>($mode==='inline'?$direction.' ':'').$target,'parts'=>[],'kind'=>$visual?'angles':'none',
            'owner'=>0,'settings'=>$visual?json_encode($settings,JSON_THROW_ON_ERROR):'',
            'responses'=>[['kind'=>'value','box'=>[]]],'box'=>$visual?[38,210,963,962]:[],
            'credit'=>['total'=>'','parts'=>[]]];
        $crop=$visual?'studio-'.hash('sha256',stemStudioImagePng(stemStudioTaskCrop($im,$row['box']))):null;
        $audit=['index'=>0,'matches'=>true,'clean'=>true,'supported'=>true,'responseCount'=>1,
            'credit'=>$row['credit'],'evidence'=>$case[6]??match ($printed) {
                $mixed=>'The page names both topics and the outer sides appear perpendicular.',
                $other=>'The printed direction applies only to exercises 1 and 2.',
                $range=>'The printed direction applies only to exercises 1–3.',
                $list=>'The printed direction applies only to exercises 1, 2 and 3.',
                $later=>'The printed direction applies only to exercises 4–6.',
                default=>'The exercise label and all values agree with the page.'
            }];
        if ($source!==null) $audit['angleSource']=$source;
        StemStudioWorksheetModels::$reviewsLeft=2;
        $calls=[];
        $draft=stemStudioInventoryPage($path,1,'Practice',$mode!=='inline');
        scopeCheck($calls===['page','cards'],'extra reader or missing audit');
        scopeCheck(count($draft['questions']??[])===1,'exercise lost');
        if (!$draft) continue;
        $first=$draft['questions'][0];
        scopeCheck(isset($first['sourceCheck'])===$release,'source status');
        scopeCheck(empty($first['verified']) && empty($first['approved']),'authorized before answer review');
        if ($visual) {
            $diagram=$first['diagram']??[];
            scopeCheck(($diagram['originalCrop']['id']??$diagram['id']??'')===$crop,'wrong original');
            scopeCheck(!empty($diagram['source'])===$release,'unexpected redraw or missing guided control');
        }
        if ($mode==='inline' && $release) {
            // Separate, explicit teacher decision on a written crop. Neither
            // compilation nor a reopen needs a generated source attestation.
            $written=['type'=>'essay','worksheetImport'=>true,'approved'=>true,'points'=>1,
                'title'=>'Teacher exercise','diagram'=>['id'=>$crop,'alt'=>'Two adjacent angles'],
                'prompt'=>$row['prompt'],'referenceKey'=>'p = 64°'];
            $before=$calls;
            $reopened=stemStudioNormalizeDraft(['questions'=>[$written]]);
            $manual=$reopened['questions'][0];
            $check=stemStudioCheckDraft($DBH,$reopened,true)[0];
            scopeCheck(!empty($manual['approved']) && empty($manual['sourceCheck']) && $manual['type']==='essay'
                && $manual['referenceKey']===$written['referenceKey'] && isset($check['html'])
                && str_contains($check['html'],$crop) && !str_contains($check['html'],$written['referenceKey'])
                && $calls===$before,'manual decision changed or audited');
        }
        stemStudioCompleteKeys($draft);
        stemStudioCheckImportedAnswers($draft,['pages'=>[]],[1=>$path]);
        scopeResult($draft,$release);
    }

    // Both single-page routes can encounter text without a drawing. The
    // worked example activates the structured reader but is not a given.
    $example='Worked example: 4 + 9 = 13.';
    foreach ($textOnly as $id=>[$target,$release]) {
        scopePage($path,$example,$target,false,true);
        $plain=['index'=>0,'label'=>'3','prompt'=>$target,'box'=>[],'credit'=>['total'=>'','parts'=>[]]];
        $audit=['index'=>0,'matches'=>true,'clean'=>true,'supported'=>true,'credit'=>$plain['credit'],
            'evidence'=>'The source request and all its data are transcribed.'];
        foreach (['inventory','structured'] as $route) {
            $name=$route.' '.$id;
            $calls=[];
            StemStudioWorksheetModels::$reviewsLeft=2;
            $row=$plain;
            if ($route==='inventory') {
                $row+=['kind'=>'none','directions'=>'','parts'=>[],'settings'=>'','owner'=>0,
                    'responses'=>[['kind'=>'value','box'=>[]]]];
                $audit['responseCount']=1;
                $draft=stemStudioInventoryPage($path,1,'Practice');
            } else {
                unset($audit['responseCount']);
                $draft=stemStudioStructuredPage($example."\n3. ".$target,$path,1,'Practice');
            }
            scopeCheck($calls===['page',$route==='inventory'?'cards':'questions'],'extra pass or missing audit');
            scopeCheck(count($draft['questions']??[])===1,'text exercise lost');
            if (!$draft) continue;
            $q=$draft['questions'][0];
            scopeCheck($q['prompt']===$target && empty($q['diagram']),'text or image changed');
            stemStudioCompleteKeys($draft);
            stemStudioCheckImportedAnswers($draft,['pages'=>[]],[1=>$path]);
            scopeResult($draft,$release);
            if (!$release) scopeReopen($draft['questions'][0]);
        }
    }

    // A valid scope attests to the printed condition, not to a key. A
    // static crop gives the writer and both examiners a chance to be wrong.
    $heading='The two angles form a right angle.';
    foreach ($fanTasks as $target) {
        scopePage($path,$heading,$target,false,false,true,'x');
        $row=['index'=>0,'label'=>'3','directions'=>'','prompt'=>$heading.' '.$target,'kind'=>'angles',
            'parts'=>[],'settings'=>'','owner'=>0,'responses'=>[['kind'=>'value','box'=>[]]],
            'box'=>[38,210,963,962],'credit'=>['total'=>'','parts'=>[]]];
        $audit=['index'=>0,'matches'=>true,'clean'=>true,'supported'=>true,'responseCount'=>1,
            'credit'=>$row['credit'],'evidence'=>'This condition applies to exercise 3.',
            'angleSource'=>['label'=>'3','basis'=>'printed','scope'=>'item','direction'=>$heading]];
        foreach (['112','64'] as $candidate) {
            $name=$target.' '.$candidate;
            StemStudioWorksheetModels::$reviewsLeft=2;
            $calls=[];
            $draft=stemStudioInventoryPage($path,1,'Practice');
            scopeCheck(($draft['questions'][0]['sourceCheck']['angleBasis']??null)==='printed','lost applicable heading');
            if (!$draft) continue;
            stemStudioCompleteKeys($draft);
            stemStudioCheckImportedAnswers($draft,['pages'=>[]],[1=>$path]);
            $q=$draft['questions'][0];
            scopeCheck(($q['number']??null)===$candidate && $q['prompt']===$row['prompt'],'candidate changed');
            scopeResult($draft,$candidate==='64',true);
            if ($candidate==='112') {
                scopeReopen($q);
                $written=['type'=>'essay','referenceKey'=>'112°','approved'=>true]+$q;
                unset($written['number'],$written['tolerance']);
                foreach (['112°','112','m∠x = 112°','−3°'] as $reference)
                    scopeCheck(stemStudioAngleDirectionConflict(['referenceKey'=>$reference]+$written),'incompatible written key');
                foreach (['64','x = 64°','The example uses 112°. Here the answer is 64°.'] as $reference)
                    scopeCheck(!stemStudioAngleDirectionConflict(['referenceKey'=>$reference]+$written),'valid written key');
                stemStudioUpdateVerification($written);
                scopeCheck(empty($written['approved']) && empty($written['verified']),'stale written decision');
            } else {
                $saved=json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true);
                stemStudioRefreshRetiredResults($saved);
                scopeCheck(!empty($saved['questions'][0]['verified']),'valid saved angle lost its check');
                scopeResult(stemStudioRecoverWorksheetFields($saved),true);
            }
        }
    }

    // The older converter checks the answer first, then audits the source.
    // A trace label has no page decoration and must match the independent row.
    $candidate='64';
    mkdir($dir.'/media',0700);
    foreach ($traces as $name=>$case) {
        [$heading,$converted,$source,$release]=$case;
        $mode=$case[4]??'';
        $target=in_array($mode,['letter','algebra'],true)?'Find p.':'Find the missing angle p.';
        $im=scopePage($path,$heading,$target,false,$mode==='algebra',$heading===$converted);
        $exercise=['stem'=>trim($converted."\n".$target),'kind'=>['Short'=>['sample'=>'64']],'points'=>1];
        $visual=$mode!=='missing';
        if ($visual) {
            $bytes=stemStudioTaskCrop($im,[38,210,963,962]);
            file_put_contents($dir.'/media/item.png',$bytes);
            $exercise['image']=['file'=>'media/item.png'];
        }
        $entry=['label'=>'3','index'=>0,'question_index'=>0,'status'=>'saved',
            'figure'=>$visual?'attached':'none','headings'=>$heading===''?[]:[$heading]];
        $trace=['pages'=>[['page'=>1,'warnings'=>[],'questions'=>[$exercise],'items'=>[$entry],
            'source_box_review'=>['applied'=>true,'declared_complete'=>true,'issues_after'=>[],'confirmed_indices'=>[0]]]]];
        $audit=['index'=>0,'matches'=>true,'clean'=>true,'supported'=>true,
            'evidence'=>'The wording and student labels match the supplied source.'];
        if ($source!==null) $audit['angleSource']=$source;
        $calls=[];
        $draft=stemStudioConvertTrace($dir,$trace,'Practice');
        stemStudioCompleteKeys($draft);
        stemStudioCheckImportedAnswers($draft,$trace,[1=>$path]);
        $first=$draft['questions'][0];
        scopeCheck(empty($first['verified']) && empty($first['approved']) && empty($first['sourceCheck']),
            'released before source audit');
        stemStudioCheckSources($draft,$trace,[1=>$path]);
        scopeCheck(count(array_keys($calls,'exercises',true))<=1,'extra source call');
        if ($visual) {
            $crop='studio-'.hash('sha256',stemStudioImagePng($bytes));
            scopeCheck(($draft['questions'][0]['diagram']['id']??null)===$crop,'trace crop lost');
        }
        scopeResult($draft,$release);
    }
});
if ($fail) throw new LogicException(json_encode($fail,JSON_THROW_ON_ERROR));
echo "$checks source scope checks passed across ".(count($cases)+count($traces)+2*count($textOnly)+2*count($fanTasks))." synthetic exercises.\n";
