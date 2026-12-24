<?php
// CLI-only, local SQLite gradebook, real teacher trial and learner requests.
if (PHP_SAPI!=='cli') exit(2);
function measuredPin(string $value,string $unit,int $figures): array {
    return ['type'=>'number','number'=>$value,'units'=>$unit,'sigfigs'=>(string)$figures,'points'=>2,
        'prompt'=>'Report the reading at this position.','pin'=>['x'=>20,'y'=>20],
        'diagram'=>['id'=>'cell-diagram','alt'=>'A marked diagram.']];
}
define('GRADEBOOK_FIXTURE_ITEMS',[
    measuredPin('5','m',1),['exactUnit'=>true]+measuredPin('9.5','m',2),
    measuredPin('25','in',2),measuredPin('45','km/h',2)
]);
require __DIR__.'/stemstudio_gradebook.php';
copy("$root/includes/stemstudiotrial.php","$dir/includes/stemstudiotrial.php");
require "$dir/includes/stemstudiotrial.php";

// A wrong answer crossing a power of ten used to get a wider tolerance.
// Half-way conversions must round away from zero, including 0.635 m and 12.5 m/s.
foreach ([['10 m','10. m','0.63 m','12 m/s'],['500 cm','9.5 m','0.64 m','13 m/s']] as $ok=>$answers) {
    $uid=200+$ok;
    $start=gradebookRequest('startassess',$uid,$uid);
    $save=gradebookRequest('autosave',$uid,$uid,[
        'qn0'=>$answers[0],'autosave-tosaveqn'=>'[[0]]','autosave-lastloaded'=>json_encode([(time()-1)*1000]),
        'autosave-verification'=>'[{"regen":0,"tries":[0]}]','autosave-timeactive'=>'[1000]']);
    $reopen=gradebookRequest('startassess',$uid,$uid);
    gradebookCheck(($save['autosave']??null)==='done' && $reopen['questions'][0]['try']===0 &&
        str_contains($reopen['questions'][0]['html'],'value="'.$answers[0].'"'),'Lost a pinned reading');
    $result=gradebookSubmit($uid,$answers);
    $gb=gradebookRequest('gbloadassess',80,$uid);
    gradebookCheck($gb['gbscore']===8*$ok,'Incorrect total for rounded measurements');
    foreach ($items as $n=>$question) {
        $graded=$gb['assess_versions'][0]['questions'][$n][0];
        $trial=stemStudioTrial($DBH,$question,['qn0'=>$answers[$n]],true)['parts'][0];
        gradebookCheck($trial['credit']==$ok && $trial['points']==2 && $graded['score']===2*$ok &&
            $graded['other_tries']===[[$answers[$n]]] && !isset($result['questions'][$n]['rawscore']) &&
            !str_contains(json_encode($start['questions'][$n]),'studiosigunits'),'Trial, saved response, or score privacy');
    }
}

function measuredGrades(array $item,array $attempts): void {
    global $DBH;
    $check=stemStudioCheckDraft($DBH,['questions'=>[$item]],true)[0];
    gradebookCheck(empty($check['error']),$check['error']??'No preview');
    $control=stemStudioCompileQuestion($item,true);
    $multi=$control['type']==='multipart';
    foreach ($attempts as [$answers,$raw]) {
        $_POST=[];
        foreach ((array)$answers as $i=>$answer) $_POST['qn'.($multi?1000+$i:0)]=$answer;
        $score=stemStudioStandalone($DBH,$control,7,true)->scoreQuestion(0);
        $trial=stemStudioTrial($DBH,$item,$_POST,true);
        $_POST=[];
        gradebookCheck(empty($score['errors']) && $score['raw']==(array)$raw &&
            array_column($trial['parts'],'credit')==(array)$raw &&
            array_column($trial['parts'],'points')==array_column($item['parts']??[$item],'points'),'Incorrect measurement '.json_encode($answers));
    }
}
measuredGrades($items[0],[['5.0 m',0],['5 m',1],['5e2 cm',1],['5000 mm',1],['0.01 km',0],['5 s',0],['',0]]);
measuredGrades($items[1],[['9.5 m',1],['950 cm',0],['9.5 M',0],['9.50 m',0],['9.4 m',0],['9.6 m',0]]);
measuredGrades(measuredPin('-9','s',1),[['−0.2 min',1],['-0.1 min',0],['-10 s',0],['9 s',0]]);
measuredGrades(measuredPin('0.005','m',1),[['5 mm',1],['0.01 m',0],['5e3 µm',1],['5e3 μm',1],['0 m',0]]);
measuredGrades(measuredPin('0.00','g',3),[['-0.0 g',1],['0 mg',1],['1.00e-999 kg',0],['1.00e-30 g',0]]);
measuredGrades(measuredPin('0.999999999999','m',12),[['1.00000000000 m',0],['0.999999999998 m',0],['99.9999999999 cm',1]]);

// Variant keys retain extra digits until the learner's requested precision.
// Exercise the shorter step on both sides of a decade, with both signs.
foreach (['','-'] as $sign) {
    foreach ([['9.949','9.9','10.'],['9.95','10.','9.9'],['10.499','10.','11'],['10.5','11','10.']] as [$key,$yes,$no]) {
        measuredGrades(['type'=>'number','prompt'=>'Read {{value}}.','units'=>'m','points'=>1,
            'sigfigs'=>'2','variants'=>"1,$sign$key\n2,$sign$key"],
            [[$sign.$yes.' m',1],[$sign.$no.' m',0]]);
    }
}

// Keep sibling tolerances and weights, even if an unrelated part has
// its own score method. Precision takes precedence over a retained tolerance.
$first=['points'=>2.75]+$items[0];
unset($first['diagram']);
$second=['pin'=>['x'=>65,'y'=>50],'tolerance'=>'0.1','points'=>0.25]+$first;
unset($second['sigfigs']);
$mixed=['type'=>'multipart','points'=>3,'prompt'=>'Record both readings.',
    'diagram'=>$items[0]['diagram'],'parts'=>[['tolerance'=>'12']+$first,$second]];
measuredGrades($mixed,[[['5 m','5.1 m'],[1,1]],[['10 m','4.9 m'],[0,1]],[['5 m','4.89 m'],[1,0]]]);
$control=stemStudioCompileQuestion($mixed,true);
gradebookCheck(substr_count($control['control'],'studiosigunits')===1 &&
    str_contains($control['control'],'$scoremethod[0] = "studiosigunits"'),'Wrong part opted in');
$sibling=stemStudioNumberRules($mixed,['control'=>'$scoremethod[1] = "takeanything"','text'=>'']);
gradebookCheck(str_contains($sibling['control'],'$scoremethod[1] = "takeanything"') &&
    str_contains($sibling['control'],'$scoremethod[0] = "studiosigunits"'),'Changed an unrelated method');
foreach (['$scoremethod = "takeanything"','$scoremethod[0] = "takeanything"'] as $existing) {
    $retained=stemStudioNumberRules($mixed,['control'=>$existing,'text'=>'']);
    gradebookCheck(!str_contains($retained['control'],'studiosigunits'),'Replaced an existing method');
}

$plain=$items[0];
unset($plain['units']);
gradebookCheck(!str_contains(stemStudioCompileQuestion($plain,true)['control'],'studiosigunits'),
    'Unit-free precision should retain ordinary grading');
$ordinary=$items[0];
unset($ordinary['sigfigs']);
gradebookCheck(!str_contains(stemStudioCompileQuestion($ordinary,true)['control'],'studiosigunits'),
    'Units alone should retain ordinary grading');

// Regrading an earlier assignment must still follow its original control.
$legacy=stemStudioCompileQuestion($items[0],true);
$legacy['control']=str_replace("\n".'$scoremethod = "studiosigunits"','',$legacy['control'],$removed);
$_POST=['qn0'=>'10 m'];
$score=stemStudioStandalone($DBH,$legacy,7,true)->scoreQuestion(0);
$_POST=[];
gradebookCheck($removed===1 && empty($score['errors']) && $score['raw']==[1],'Legacy grading changed');
echo "$checks significant unit, conversion, privacy, trial and gradebook checks passed.\n";
