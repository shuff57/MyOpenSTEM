<?php
// Synthetic verSHion groups, saved-draft edits and native student scoring.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=random_bytes(32);
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;

function scopeCheck(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new LogicException($why);
    ++$checks;
}
function scopeGroup(string $stem,array ...$parts): array {
    return ['stem'=>$stem,'kind'=>['Multipart'=>compact('parts')]];
}
function scopeBlank(string $stem,string $key,int $points=1): array {
    return compact('stem','points')+['kind'=>['Blank'=>['accept'=>[[$key]]]]];
}
function scopeRead(array $row): array {
    $trace=['pages'=>[['page'=>1,'questions'=>[$row],'warnings'=>[]]]];
    $original=$trace;
    $draft=stemStudioConvertTrace(__DIR__,$trace,'Synthetic scope');
    scopeCheck($trace===$original && count($draft['questions'])===1,'The source row changed or split.');
    return $draft['questions'][0];
}
function scopeReopen(array $q): array {
    $draft=json_decode(json_encode(['questions'=>[$q]],JSON_THROW_ON_ERROR),true,64,JSON_THROW_ON_ERROR);
    $draft=stemStudioRecoverWorksheetFields(stemStudioNormalizeDraft($draft));
    scopeCheck($draft===stemStudioRecoverWorksheetFields($draft),'Reopening changed the scope again.');
    return $draft['questions'][0];
}
function scopeScore(array $q,array $values,array $weights): string {
    global $DBH;
    $saved=scopeReopen($q);
    $saved['approved']=true;
    $compiled=stemStudioCompileQuestion($saved,true);
    $view=stemStudioRender($DBH,$compiled,7,true,false);
    scopeCheck(empty($view['errors']) && !str_contains(json_encode($view),'private-') &&
        array_map('floatval',$view['weights'])===array_map('floatval',$weights),
        'Student view changed weights or disclosed a private key.');
    $post=$_POST;
    try {
        foreach ($values as $j=>$correct) {
            $_POST=[];
            foreach ($values as $i=>$value) $_POST['qn'.(1000+$i)]=$i===$j?$correct:'wrong';
            $score=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
            scopeCheck(empty($score['errors']) && $score['raw'][$j]==1 && array_sum($score['raw'])==1 &&
                round($compiled['points']*array_sum($score['scores']),2)==$weights[$j],
                'A moved answer earned the wrong credit.');
        }
    } finally {
        $_POST=$post;
    }
    return $view['html'];
}

$first=scopeBlank('Top ___','private-top');
$middle=scopeBlank('Middle ___','private-middle',2);
$last=['stem'=>'Count: [blank]','points'=>3,'kind'=>['Short'=>['sample'=>'17']]];
$pair=['stem'=>"Use the second pond.\nLeft ___\nRight ___",'points'=>4,
    'kind'=>['Blank'=>['accept'=>[['private-left'],['private-right','private-alt']]]]];
$end=scopeBlank('Weather ___','private-end');
$q=scopeRead(scopeGroup('Record the observations.',
    scopeGroup('Use the first pond.',$first,scopeGroup('Inspect the shaded region.',$middle,$last)),
    $pair,$end));
$expected=[
    "Use the first pond.\nTop ___",
    "Use the first pond.\nInspect the shaded region.\nMiddle ___",
    "Use the first pond.\nInspect the shaded region.\nCount: [blank]",
    "Use the second pond.\nLeft ___",
    "Use the second pond.\nRight ___",
    'Weather ___'
];
scopeCheck($q['prompt']==='Record the observations.' && array_column($q['parts'],'prompt')===$expected &&
    $q['points']===11 && !stemStudioMergedTypedPrompt($q) && !stemStudioUnassignedPrompt($q),
    'A heading was lost, crossed a section boundary, or stole a printed slot.');
scopeCheck(array_column(scopeReopen($q)['parts'],'prompt')===$expected,'Saved prompts changed their scope.');

// Move the last response first, drop both original lead responses, and
// separate the two remaining responses that depend on the inner heading.
$edited=$q;
$edited['parts']=array_map(fn($i)=>$q['parts'][$i],[2,4,5,1]);
$edited['points']=8;
$html=scopeScore($edited,['17','private-alt','private-end','private-middle'],[3,2,1,2]);
scopeCheck(substr_count($html,'Use the first pond.')===2 && substr_count($html,'Inspect the shaded region.')===2 &&
    substr_count($html,'Use the second pond.')===1 && substr_count($html,'Weather')===1 &&
    preg_match('~Count: [^<]*(?:<span>)?<input [^>]*name="qn1000"~',$html)===1,
    'Student directions no longer follow their own responses.');
$separated=$q;
$separated['parts']=[$q['parts'][4],$q['parts'][5]];
$separated['points']=3;
$html=scopeScore($separated,['private-right','private-end'],[2,1]);
scopeCheck(!str_contains($html,'first pond') && str_contains($html,'Use the second pond.'),
    'A separated group depends on a removed response.');

$sentence=['stem'=>'Between ___ and ___ lies the bridge.','points'=>2,
    'kind'=>['Blank'=>['accept'=>[['private-a'],['private-b']]]]];
$numbered=scopeRead(scopeGroup('Map the route.',$sentence,$end));
scopeCheck(array_column($numbered['parts'],'prompt')===["Between [1] and [2] lies the bridge.\nBlank 1 ___",
    "Between [1] and [2] lies the bridge.\nBlank 2 ___",'Weather ___'],
    'Numbered positions moved or became new answer slots.');
scopeScore($numbered,['private-a','private-b','private-end'],[1,1,1]);

// An unresolved shared blank must stay in the parent even after another
// sibling expanded into two responses. A numeric child cannot own that slot.
$held=scopeReopen(scopeRead(scopeGroup('Record observations.',$pair,
    scopeGroup('Distance: ___ km',$first,$last),$end)));
scopeCheck($held['prompt']==="Record observations.\nParts 3–4\nDistance: [blank] km" &&
    stemStudioUnassignedPrompt($held) && $held['parts'][3]['prompt']==='Count: [blank]' &&
    $held['parts'][3]['number']==='17','A shared blank moved a numeric answer.');

// A prefix can activate a literal marker that only makes sense at the
// start of a prompt. Preserve the original count and the actual response.
$literal='The symbol "___" is the placeholder on the screen. How many underscores does it contain? ___';
$quoted=scopeReopen(scopeRead(scopeGroup('Answer both sections.',
    scopeGroup('Use the legend.',$first,scopeBlank($literal,'3')),$end)));
scopeCheck($quoted['prompt']==="Answer both sections.\nParts 1–2\nUse the legend." &&
    $quoted['parts'][1]['prompt']===$literal && !stemStudioMergedTypedPrompt($quoted) &&
    !empty($quoted['sourceWarning']) && empty($quoted['verified']),'A quoted marker became a new graded slot.');

// The native limit is measured in characters. Some traces already repeat a
// heading on the lead response and omit it from the following responses.
$heading='Use the first pond.';
$atLimit=scopeBlank(str_repeat('é',2000-mb_strlen($heading."\n ___")).' ___','private-limit');
$fit=scopeRead(scopeGroup('Record observations.',scopeGroup($heading,
    scopeBlank($heading."\nTop ___",'private-top'),$atLimit),$end));
scopeCheck($fit['prompt']==='Record observations.' && $fit['parts'][0]['prompt']===$heading."\nTop ___" &&
    $fit['parts'][1]['prompt']===$heading."\n".$atLimit['stem'] && mb_strlen($fit['parts'][1]['prompt'])===2000,
    'An existing heading was duplicated or an exact-fit prompt was held.');

// Only the second field would exceed the limit. Do not leave the heading
// on the first, repeat the indexed fallback outside its range, or lose text.
$long=scopeBlank(str_repeat('é',1987).' ___','private-long',2);
$oversize=scopeReopen(scopeRead(scopeGroup('Record observations.',$end,
    scopeGroup('Use the first pond.',$first,scopeGroup('Inspect the shaded region.',$middle,$long)),$pair)));
scopeCheck($oversize['prompt']==="Record observations.\nParts 2–4\nUse the first pond.\nParts 3–4\nInspect the shaded region." &&
    $oversize['parts'][2]['prompt']===$middle['stem'] && $oversize['parts'][3]['prompt']===$long['stem'] &&
    $oversize['parts'][3]['blankanswer']==='private-long' &&
    !empty($oversize['sourceWarning']) && empty($oversize['verified']) &&
    isset(stemStudioCheckDraft($DBH,['questions'=>[$oversize]],true)[0]['error']),
    'Ambiguous or oversized group text escaped review or changed a sibling.');
echo "$checks nested trace scope checks passed.\n";
