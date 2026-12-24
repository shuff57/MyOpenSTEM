<?php
// First-upload equation page through stemStudioConvertDocument on the engine
// route (numbering restarts in section B, so the page inventory declines).
// Real renderer and question engine. The engine's provider is a loopback
// stand-in, and the PHP model calls are scripted. Run with the verSHion
// runtime mounted and a disposable assessment/qimages.
//   php tests/stemstudio_equation_engine_live.php
const STUDIO_EQUATIONS=[
    ['A','1','Na + O₂ → Na₂O','4Na + O2 -> 2Na2O'],
    ['A','2','K + Cl₂ → KCl','2K + Cl2 -> 2KCl'],
    ['A','3','Al + Br₂ → AlBr₃','2Al + 3Br2 -> 2AlBr3'],
    ['A','4','Li + S → Li₂S','2Li + S -> Li2S'],
    ['A','5','Mg + N₂ → Mg₃N₂','3Mg + N2 -> Mg3N2'],
    ['A','6','Na + H₂O → NaOH + H₂','2Na + 2H2O -> 2NaOH + H2'],
    ['A','7','O₃ → O₂','2O3 -> 3O2'],
    ['A','8','Al₂O₃ → Al + O₂','2Al2O3 -> 4Al + 3O2'],
    ['A','9','P₄ + O₂ → P₄O₁₀','P4 + 5O2 -> P4O10'],
    ['A','10','FeS₂ + O₂ → Fe₂O₃ + SO₂','4FeS2 + 11O2 -> 2Fe2O3 + 8SO2'],
    ['B','1','iron + oxygen → iron(III) oxide','4Fe + 3O2 -> 2Fe2O3'],
    ['B','2','nitrogen + hydrogen → ammonia (NH₃)','N2 + 3H2 -> 2NH3'],
    ['B','3','barium chloride + magnesium sulfate → barium sulfate + magnesium chloride',
        'BaCl2 + MgSO4 -> BaSO4 + MgCl2'],
];
const STUDIO_HEADINGS=['A'=>"A.\n\nBalance the following equations.",'B'=>"B.\n\nWrite and balance the following word equations."];

// The loopback provider only answers the renderer's page conversion.
if (PHP_SAPI==='cli-server') {
    $request=json_decode(file_get_contents('php://input'),true);
    if (!str_contains(json_encode($request['messages']??null,JSON_UNESCAPED_SLASHES),'queshion/ditto')) {
        http_response_code(400);
        exit;
    }
    $questions=$positions=[];
    foreach (STUDIO_EQUATIONS as $i=>[$section,$label,$stem]) {
        $questions[]=['id'=>'q'.($i+1),'label'=>$label,'type'=>'short-answer','stem'=>$stem,'suggestedAnswer'=>''];
        $positions[]=['question'=>'q'.($i+1),'section'=>$section==='A'?0:1];
    }
    $package=['format'=>'queshion/ditto','formatVersion'=>'0.1.0','bank'=>['name'=>'Balancing','questions'=>$questions],
        'exams'=>[['name'=>'Balancing','sections'=>array_map(static fn($h)=>['title'=>'','instructions'=>$h],
            array_values(STUDIO_HEADINGS)),'positions'=>$positions]],'report'=>['unconverted'=>[],'notes'=>[]]];
    header('Content-Type: application/json');
    echo json_encode(['id'=>'synthetic','model'=>$request['model']??'synthetic','choices'=>[['index'=>0,'finish_reason'=>'stop',
        'message'=>['role'=>'assistant','content'=>json_encode($package)]]],
        'usage'=>['prompt_tokens'=>1,'completion_tokens'=>1,'total_tokens'=>2]]);
    exit;
}
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
const STUDIO_TEST_RELAY=true;

$CFG['GEN']=['filesigsecret'=>[random_bytes(32)],'stem_worksheet_cheaper_key_file'=>'unused',
    'stem_worksheet_sonnet'=>true,'stem_ai_url'=>'http://127.0.0.1:1'];
$checks=0;
function equationCheck(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new LogicException($why);
    ++$checks;
}
function stemStudioText($text,int $limit,bool $required=false): string {return trim($text);}
function stemStudioModelReady($task='draft'): bool {return true;}
function stemStudioModelSettings(): array {return ['document'=>StemStudioWorksheetModels::models()];}
function equationOf(string $prompt): array {
    foreach (STUDIO_EQUATIONS as $row) if (str_contains($prompt,"\n".$row[2])) return $row;
    throw new LogicException('Unknown equation: '.$prompt);
}
// $mode scripts what goes wrong: the page comparison, a proposed key or an
// independent reading.
function stemStudioModel($instructions,$input,$role,$schema,$images=null): array {
    global $mode,$calls;
    $op=array_key_first($input);
    $calls[]=$op;
    // Numbering restarts, which the page inventory does not accept.
    if ($op==='page') return ['results'=>array_map(static fn($i)=>['index'=>$i,'label'=>'1','kind'=>'none','settings'=>'',
        'parts'=>[],'owner'=>0,'responses'=>[['kind'=>'value','box'=>[]]],'directions'=>'','prompt'=>'Balance.',
        'box'=>[],'credit'=>['total'=>'','parts'=>[]]],[0,1])];
    if ($op==='questions') return ['keys'=>array_map(static function ($q) use ($mode) {
        $key=equationOf($q['prompt'])[3];
        if ($mode==='wrong-key' && str_starts_with($key,'4Na')) $key='2Na + O2 -> Na2O';
        return ['index'=>$q['index'],'type'=>'essay','answer'=>$key,'fields'=>[]];
    },$input[$op])];
    if ($op==='problems') return ['results'=>array_map(static function ($q) use ($mode) {
        $key=equationOf($q['question'])[3];
        if ($mode==='wrong-key' && str_starts_with($key,'4Na')) $key='2Na + O2 -> Na2O';
        if ($mode==='other-reading' && str_starts_with($key,'4Fe')) $key='2Fe + O2 -> 2FeO';
        return ['index'=>$q['index'],'solution'=>'Atoms counted on both sides.'."\nFinal answer: ".$key];
    },$input[$op])];
    if ($op==='pairs') return ['results'=>array_map(static fn($q)=>['index'=>$q['index'],'verdict'=>'agree',
        'check'=>'Atom counts match on both sides.'],$input[$op])];
    if ($op==='exercises') {
        if ($mode==='page-lost') throw new RuntimeException('Incomplete worksheet response');
        return ['results'=>array_map(static function ($q) use ($mode) {
            $bad=$mode==='page-differs';
            return ['index'=>$q['index'],'matches'=>!$bad,'clean'=>true,'supported'=>true,
                'evidence'=>$bad?'The printed formula differs from this card.':'The printed equation and directions match this card.'];
        },$input[$op])];
    }
    throw new LogicException('Unscripted request: '.$op);
}
function equationImport(string $case): array {
    global $mode,$calls;
    $mode=$case;
    $calls=[];
    $image=imagecreatetruecolor(800,1100);
    imagefill($image,0,0,0xffffff);
    foreach (STUDIO_EQUATIONS as $i=>$row) imagestring($image,5,40,40+$i*75,($i+1).'. '.strtr($row[3],['->'=>'=']),0);
    ob_start();
    imagepng($image);
    $draft=stemStudioConvertDocument(['type'=>'image','bytes'=>ob_get_clean(),
        'checkpoint'=>static function() {}],'Balancing');
    $questions=stemStudioNormalizeDraft($draft)['questions'];
    equationCheck(count($questions)===13,"$case: lost or duplicated an equation: ".count($questions));
    equationCheck(in_array('exercises',$calls,true),"$case: the page was never compared");
    return $questions;
}
function equationScore(array $q,string $answer): float {
    global $DBH;
    $compiled=stemStudioCompileQuestion($q,true);
    $_POST=['qn0'=>$answer];
    $scored=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
    $_POST=[];
    equationCheck(empty($scored['errors']),'Grading error: '.json_encode($scored['errors']??null));
    return (float)($scored['raw'][0]??0);
}

$probe=stream_socket_server('tcp://127.0.0.1:0');
$port=(int)substr(strrchr(stream_socket_get_name($probe,false),':'),1);
fclose($probe);
putenv("STUDIO_RELAY_PORT=$port");
putenv('STUDIO_RELAY_TOKEN=synthetic');
$server=proc_open([PHP_BINARY,'-S',"127.0.0.1:$port",__FILE__],
    [['file','/dev/null','r'],['file','/dev/null','w'],['file','/dev/null','w']],$pipes);
register_shutdown_function(static fn()=>proc_terminate($server));
for ($i=0;$i<50 && !($up=@fsockopen('127.0.0.1',$port));$i++) usleep(100000);
equationCheck((bool)($up??false),'The stand-in provider did not start');

$questions=equationImport('ok');
foreach ($questions as $i=>$q) {
    [$section,,$stem,$key]=STUDIO_EQUATIONS[$i];
    equationCheck(str_contains($q['prompt'],$stem),"Equation order: $i");
    equationCheck(($q['type']??'')==='chemeqn' && !empty($q['sourceCheck']) && !empty($q['verified']),
        "Not auto-graded: $section $stem (".$q['type'].')');
    equationCheck(empty($q['sourceWarning']),"A settled page check left its notice: $stem");
    equationCheck(equationScore($q,$q['equation'])===1.0,"Correct balance rejected: $stem");
    equationCheck(equationScore($q,'')===0.0,"Blank earned credit: $stem");
    // Move the first coefficient to the last species, and leave none at all.
    $wrong=preg_replace('/^\d*/','7',$q['equation']);
    equationCheck(equationScore($q,$wrong)===0.0,"Wrong coefficient earned credit: $stem");
    $bare=preg_replace('/(^| )\d+(?=[A-Z])/','$1',$q['equation']);
    equationCheck($bare===$q['equation'] || equationScore($q,$bare)===0.0,"Unbalanced copy earned credit: $stem");
    $sides=explode('->',$q['equation']);
    equationCheck(equationScore($q,trim($sides[1]).' -> '.trim($sides[0]))===0.0,"Swapped sides earned credit: $stem");
}
// No page check, no automatic grade: a differing or lost comparison holds all.
foreach (['page-differs','page-lost'] as $case) {
    foreach (equationImport($case) as $q)
        equationCheck($q['type']==='essay' && !isset($q['sourceCheck']) && !isset($q['equation']) &&
            empty($q['verified']) && !empty($q['sourceWarning']),"$case: released an unchecked equation");
}
foreach (equationImport('wrong-key') as $q)
    if (str_contains($q['prompt'],'Na + O₂'))
        equationCheck($q['type']==='essay' && !isset($q['equation']) && empty($q['verified']),
            'A wrong key was released');
    else equationCheck($q['type']==='chemeqn','wrong-key: held an unrelated equation');
foreach (equationImport('other-reading') as $q)
    if (str_contains($q['prompt'],'iron + oxygen'))
        equationCheck($q['type']==='essay' && !isset($q['equation']),'A disputed word equation was auto-graded');
    else equationCheck($q['type']==='chemeqn','other-reading: held an unrelated equation');
echo "$checks equation engine-route checks passed\n";
