<?php
// Synthetic verSHion trace. No service, private scan, or answer model needed.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$checks=0;
function percentExpect(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new LogicException($why);
    ++$checks;
}
function percentRead(string $prompt,array $parts,?int $points=null): array {
    $group=['stem'=>$prompt,'kind'=>['Multipart'=>compact('parts')],'points'=>$points];
    $trace=['pages'=>[['page'=>1,'questions'=>[$group],'warnings'=>[]]]];
    $q=stemStudioConvertTrace(__DIR__,$trace,'Synthetic')['questions'][0];
    percentExpect($trace['pages'][0]['questions'][0]===$group,'Changed a source task');
    return $q;
}
function percentBlocked(array $q): void {
    $q['approved']=true;
    $saved=stemStudioNormalizeDraft(['questions'=>[$q]])['questions'][0];
    percentExpect(empty($saved['approved']) && stemStudioUnassignedPrompt($saved),'A broken link was approved');
    $saved['approved']=true;
    try {
        stemStudioCompileQuestion($saved,true);
        percentExpect(false,'A broken link compiled');
    } catch (InvalidArgumentException $e) {
        percentExpect(str_contains($e->getMessage(),'shared prompt'),'Wrong reason for withholding publication');
    }
}
$short=static fn($stem,$sample=null)=>['stem'=>$stem,'kind'=>['Short'=>compact('sample')]];
$parts=[$short('a) Describe the sampling method.'),$short('b) Give bounds: (___%, ___%)'),
    $short('c) Interpret the result.','teacher-only note')];
$root="The standard error was estimated to be about ___%.\nHow would you interpret 37% ± [blank]%?";
$q=percentRead($root,$parts);
percentExpect($q['sharedResponses']===['Response A','Response B'] &&
    $q['prompt']===str_replace(['___','[blank]'],['(Response A)','(Response B)'],$root) &&
    !stemStudioUnassignedPrompt($q),'A printed slot moved or disappeared');
percentExpect(array_column($q['parts'],'type')===array_fill(0,5,'essay') &&
    array_column(array_slice($q['parts'],2),'prompt')===array_column($parts,'stem') &&
    $q['parts'][4]['referenceKey']==='teacher-only note' && count(array_column($q['parts'],'referenceKey'))===1,
    'A new answer or changed order displaced an earlier task');
percentExpect($q['points']===1 && array_column($q['parts'],'points')===array_fill(0,5,.2) &&
    !empty($q['sourcePointsReview']) && empty($q['verified']),'Point distribution was silently certified');
$q['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('a',64)];
$draft=stemStudioNormalizeDraft(json_decode(json_encode(['questions'=>[$q]]),true));
$draft=stemStudioRecoverWorksheetFields($draft);
$reopened=$draft['questions'][0];
percentExpect(!stemStudioSourceReady($reopened) && empty($reopened['approved']) && empty($reopened['verified']) &&
    $draft===stemStudioRecoverWorksheetFields($draft),'A page check or second recovery changed the held responses');
$reopened['approved']=true;
$compiled=stemStudioCompileQuestion($reopened,true);
percentExpect(!str_contains(json_encode($compiled),'teacher-only note'),'Leaked the teacher reference');
$deleted=$q;
array_shift($deleted['parts']);
percentBlocked($deleted);
$edited=$q;
$edited['prompt']=str_replace('(Response A)','a different task',$edited['prompt']);
percentBlocked($edited);
$duplicate=$q;
$duplicate['parts'][1]['prompt']=$duplicate['parts'][0]['prompt'];
percentBlocked($duplicate);

$single=percentRead('Margin of error = ___ %.',array_slice($parts,0,2),2);
percentExpect($single['sharedResponses']===['Response A'] &&
    array_column($single['parts'],'points')===[.67,.67,.66],'Uneven cents changed the total');
$weighted=$parts;
foreach ($weighted as $i=>&$part) $part['points']=$i+1;
unset($part);
foreach ([
    ['Skip this example. '.$root,$parts],
    ['SE: ___%. SE: ___%.',$parts],
    ["SE: ___%\nSample size: ___",$parts],
    ['SE: ___%. (2 points)',$parts],
    ['SE: ___%.',$weighted],
    ['SE: ___%.',[$parts[0]+['points'=>1],$parts[1]]],
    ['SE: ___%.',[$parts[0],$short('Calculate the standard error.')]],
    ['SE: ___%.',[$parts[0],$short('Response A. Explain your reasoning.')]],
    ['SE: ___%.',[$parts[0],$short('Find the sum.','25')]],
    [$root,array_map(fn($i)=>$short("Explain item $i."),range(1,11))],
] as [$prompt,$nodes]) {
    $held=percentRead($prompt,$nodes);
    percentExpect(!isset($held['sharedResponses']) && $held['prompt']===$prompt,'Unsafe split of '.$prompt);
    percentBlocked($held);
}
echo "$checks shared percentage, ordering, review and credit checks passed\n";
