<?php
// Offline doubles and native scoring for the worksheet statistics tests.
// The readers agree even with a deliberately wrong key unless a test says otherwise.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require_once __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
const STEM_STUDIO_IMPORT_EXPIRY=2690;
$CFG['GEN']=['filesigsecret'=>[random_bytes(32)],'stem_worksheet_cheaper_key_file'=>'unused','stem_worksheet_parallel'=>false];
StemStudioWorksheetModels::$active=true;
StemStudioWorksheetModels::$reviewsLeft=0;
$cases=0;
$failures=[];

function stemStudioText($text,int $max,bool $required=false): string {
    if (!is_string($text) || mb_strlen($text)>$max || ($required && trim($text)==='')) throw new LogicException('Invalid text');
    return trim($text);
}
function stemStudioModelReady($task='draft'): bool {return true;}
function stemStudioModelSettings(): array {return ['document'=>StemStudioWorksheetModels::models()];}
function stemStudioModel($instruction,$input,$role,$schema,$images): array {
    global $scenario;
    $op=array_key_first($input);
    $row=$input[$op][0]??null;
    if ($images || count($input[$op])!==1 || ($row['index']??null)!==0) throw new LogicException('Unexpected request');
    if ($op==='questions') {
        if (!is_array($scenario['key'])) return ['keys'=>[['index'=>0,'type'=>'number','answer'=>$scenario['key']]]];
        $fields=[];
        foreach ($row['requestedFields'] as ['field'=>$id])
            $fields[]=['field'=>$id,'type'=>'number','answer'=>$scenario['key'][$id-1]];
        return ['keys'=>[['index'=>0,'type'=>'multipart','answer'=>'','fields'=>array_reverse($fields)]]];
    }
    if ($op==='problems' && !isset($row['facts'])) {
        if (array_intersect(['proposed','correct','referenceKey'],array_keys($row))) throw new LogicException('Exposed a key');
        $scenario['blind']=true;
        $result=['solution'=>$scenario['reading']];
    } elseif ($op==='pairs' || isset($row['facts'])) {
        $scenario['reviewed']=true;
        $result=['verdict'=>$scenario['verdict'],'check'=>'I checked the individual readings and the requested calculation.'];
    } else throw new LogicException('Unexpected verification stage');
    if (isset($row['requestedFields'])) {
        $fields=[];
        foreach ($row['requestedFields'] as ['field'=>$id]) {
            $reply=is_array($result['solution']??null)?['solution'=>$result['solution'][$id-1]]:$result;
            $fields[]=['field'=>$id]+$reply;
        }
        $result=['fields'=>array_reverse($fields)];
    }
    return ['results'=>[['index'=>0]+$result]];
}

// A formerly accepted, unchanged bad key can still have a valid receipt.
// Re-opening must recheck the printed data, even without new reviewers.
function statisticsStale(array $original,string $method,string $name): void {
    global $DBH,$failures;
    $original['answerCheck']=$method;
    $original['answerSeal']=stemStudioAnswerSeal($original);
    $original['verified']=$original['answerVerified']=true;
    $old=stemStudioNormalizeDraft(['questions'=>[$original]]);
    $copy=$old['questions'][0];
    $content=array_intersect_key($original,array_flip(['prompt','number','referenceKey','correct','parts']));
    $job=['state'=>'ready','fingerprint'=>'same-file','draft'=>['questions'=>[$original]]];
    $preview=stemStudioLatestImport($job,null)['conversion']['draft']['questions'][0];
    if (!empty($preview['verified']) || !empty($preview['answerVerified']) || array_intersect_key($preview,$content)!==$content)
        $failures[]=$name.' latest import did not flag the stale answer';
    if (stemStudioSourceReady($original) && !stemStudioNeedsReference($original)) {
        if (stemStudioImportRetryPlan($job,'same-file')!==[] || stemStudioReusableImport($job,'other-file'))
            $failures[]=$name.' could not reuse the exact source for review';
        $job['draft']['questions'][0]['prompt'].=' Edited.';
        if (stemStudioReusableImport($job,'same-file')) $failures[]=$name.' reused an edited question';
    }
    if (!empty($copy['verified']) || !empty($copy['answerVerified']) || !empty($copy['approved']) ||
        stemStudioVerifiedArithmetic($original) || !isset(stemStudioCheckDraft($DBH,$old,true)[0]['error']) ||
        array_intersect_key($copy,$content)!==$content) $failures[]=$name.' restored a stale check or changed the key';
}

// Check what is credited against the actual captions, even after shuffling.
function statisticsScores(array $q,array $values): void {
    global $DBH;
    $compiled=stemStudioCompileQuestion($q,true);
    foreach ([7,99] as $seed) {
        $render=stemStudioRender($DBH,$compiled,$seed,true,false);
        if (!empty($render['errors'])) throw new LogicException('Render error');
        $answers=$values;
        if ($q['type']==='choices') {
            $doc=new DOMDocument;
            @$doc->loadHTML('<?xml encoding="utf-8" ?>'.$render['html'],LIBXML_NONET);
            $answers=[];
            foreach ($doc->getElementsByTagName('label') as $label) {
                $input=$doc->getElementById($label->getAttribute('for'));
                if ($input && $input->getAttribute('name')==='qn0' && $input->getAttribute('type')==='radio') {
                    $i=array_search(trim($label->textContent),$values,true);
                    if ($i===false || isset($answers[$i])) throw new LogicException('Unexpected option');
                    $answers[$i]=$input->getAttribute('value');
                }
            }
            if (count($answers)!==count($values)) throw new LogicException('Missing choice');
        } else {
            if (!str_contains($render['html'],'name="qn0"')) throw new LogicException('Missing numeric field');
            $answers[]='';
            if (preg_match('/ in °([CF])\.$/uD',$q['prompt'],$target))
                $answers[]=$values[0].($target[1]==='C'?' °F':' °C');
        }
        foreach ($answers as $i=>$value) {
            try {
                $_POST=['qn0'=>$value];
                $grade=quiet(fn()=>stemStudioStandalone($DBH,$compiled,$seed,true)->scoreQuestion(0));
            } finally { $_POST=[]; }
            if (!empty($grade['errors']) || $grade['raw']!=[(int)($i===0)]) throw new LogicException('Wrong native credit');
        }
    }
}

function statisticsImport(string $name,string $route,string $prompt,string $key,string $other,bool $pass,
        ?string $reader=null,string $verdict='agree'): void {
    global $DBH,$scenario,$cases,$failures;
    ++$cases;
    $name.=' · '.$route;
    $reading=$reader??$key;
    $scenario=compact('key','reading','verdict')+['blind'=>false,'reviewed'=>false];
    $values=[$key,$other,preg_match('/\h(°[CF]|[a-z]+)$/uD',$key,$m)?'87 '.$m[1]:'87'];
    $trace=['pages'=>[]];
    if ($route==='number') {
        $row=['label'=>'1','directions'=>'','prompt'=>$prompt,'parts'=>[],'kind'=>'none','box'=>[],
            'settings'=>'','owner'=>0,'responses'=>[['kind'=>'value','box'=>[]]]];
        $item=stemStudioInventoryQuestion($row,1,'Statistics',null);
        $item['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('a',64)];
        $draft=['questions'=>[$item],'reviewNotes'=>''];
    } else {
        $kind=$route==='choices'?['Mc'=>['answers'=>array_map(fn($v)=>['text'=>$v,'correct'=>$v===$key],$values)]]:
            ['Short'=>['sample'=>$key]];
        $source=['label'=>'1','stem'=>$prompt,'kind'=>$kind];
        $trace=['pages'=>[['page'=>1,'items'=>[],'warnings'=>[],'questions'=>[$source]]]];
        $draft=stemStudioConvertTrace('/unused',$trace,'Synthetic');
    }
    stemStudioCompleteKeys($draft);
    if ($route==='choices') stemStudioRestoreChoices($draft,$trace);
    $original=$draft['questions'][0];
    stemStudioCheckImportedAnswers($draft,$trace,[]);
    if (($reader!==null && !$scenario['blind']) || ($verdict==='disagree' && !$scenario['reviewed']))
        $failures[]=$name.' skipped the independent challenge';
    $saved=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields(json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true)));
    $q=$saved['questions'][0];
    $field=match($route) {'choices'=>'correct','essay'=>'referenceKey','number'=>'number'};
    if (count($saved['questions'])!==1 || $q['prompt']!==$prompt || $q['type']!==$route || ($q[$field]??null)!==$key ||
        !empty($q['approved'])) throw new LogicException('Changed draft on '.$name);
    $report=stemStudioCheckDraft($DBH,$saved,true)[0];
    if (!empty($q['verified'])!==$pass || !empty($q['answerVerified'])!==$pass ||
        stemStudioVerifiedArithmetic($q)!==$pass || isset($report['error'])===$pass) {
        $failures[]=$name.($pass?' was held':' bypassed review');
    } elseif ($pass) {
        if (!$scenario['reviewed'] || ($route!=='essay' && !$scenario['blind']) || empty($q['answerSeal']) ||
            !hash_equals(stemStudioAnswerSeal($q),$q['answerSeal'])) throw new LogicException('Missing confirmation on '.$name);
        if ($route!=='essay') statisticsScores($q,$values);
        $q[$field]=$other;
        if (stemStudioVerifiedArithmetic($q)) throw new LogicException('An edited key retained approval on '.$name);
    }
    if (!$pass && $reader===null && $verdict==='agree') {
        statisticsStale($original,match($route) {'choices'=>'blind','essay'=>'calculation','number'=>'fields'},$name);
    }
}

function statisticsParts(string $name,string $prompt,array $parts,array $keys,bool $pass): void {
    global $DBH,$scenario,$cases,$failures;
    ++$cases;
    $scenario=['key'=>$keys,'reading'=>$keys,'verdict'=>'agree','blind'=>false,'reviewed'=>false];
    $row=['label'=>'2','directions'=>'','prompt'=>$prompt,'parts'=>$parts,'kind'=>'none','box'=>[],
        'settings'=>'','owner'=>0,'responses'=>array_fill(0,2,['kind'=>'value','box'=>[]])];
    $item=stemStudioInventoryQuestion($row,1,'Statistics',null);
    $item['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('b',64)];
    $draft=['questions'=>[$item],'reviewNotes'=>''];
    stemStudioCompleteKeys($draft);
    $original=$draft['questions'][0];
    stemStudioCheckImportedAnswers($draft,['pages'=>[]],[]);
    $saved=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields(json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true)));
    $q=$saved['questions'][0];
    if ($q['type']!=='multipart' || !empty($q['approved']) || $q['prompt']!==$prompt ||
        array_column($q['parts'],'prompt')!==$parts || array_column($q['parts'],'number')!==$keys)
        throw new LogicException('Changed fields on '.$name);
    $report=stemStudioCheckDraft($DBH,$saved,true)[0];
    if (!empty($q['verified'])!==$pass || !empty($q['answerVerified'])!==$pass ||
        stemStudioVerifiedArithmetic($q)!==$pass || isset($report['error'])===$pass)
        $failures[]=$name.($pass?' was held':' bypassed review');
    if (!$pass) statisticsStale($original,'fields',$name);
    if (!$pass || isset($report['error'])) return;
    if (!$scenario['blind'] || !$scenario['reviewed'] || ($q['answerCheck']??'')!=='fields' ||
        !hash_equals(stemStudioAnswerSeal($q),$q['answerSeal'])) throw new LogicException('Missing multipart confirmation');
    $compiled=stemStudioCompileQuestion($q,true);
    [$first,$second]=$keys;
    foreach ([[$first,$second,1,1],['9999',$second,0,1],['-9999',$second,0,1],[$first,'9999',1,0]] as [$a,$b,$x,$y]) {
        try {
            $_POST=['qn1000'=>$a,'qn1001'=>$b];
            $grade=quiet(fn()=>stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0));
        } finally { $_POST=[]; }
        if (!empty($grade['errors']) || $grade['raw']!=[$x,$y]) throw new LogicException('Incorrect multipart grade');
    }
}
