<?php
if (PHP_SAPI!=='cli') exit(2);
$base=dirname(__DIR__);
define('SIM_NAME','figuregrid');
require "$base/tests/sim_engine.php";
require_once "$base/includes/stemstudiotrial.php";
require_once "$base/includes/stemstudioconversion.php";
require_once "$base/includes/stemstudioimportstatus.php";
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
// Three independent synthetic fixtures. Run with a CLI PHP runtime and a trusted local app tree:
// php -d allow_url_fopen=0 tests/stemstudio_subject_replay.php
// All model-operation callbacks are bypassed, with scripted replies injected
// only at the solver boundary. SQLite is in-memory. No documents or services.
function coldRead(string $name):array {
    $rows=match($name) {
        'cold-fields'=> <<<'DATA'
[
{"name":"heater","area":"physics","stem":"A heater draws 3 A from a 12 V supply. Calculate its resistance and electrical power.",
"parts":["Resistance R = ____ Ω","Power P = ____ W"],"kinds":["value","value"],"want":["4","36"],"units":["Ω","W"],"weights":[2,3]},
{"name":"axes","area":"math","stem":"The line 3x + 2y = 12 crosses both coordinate axes. Complete the two points.",
"parts":["The x-intercept is (____, 0).","The y-intercept is (0, ____)."],"kinds":["value","value"],"want":["4","6"],"weights":[1,1]},
{"name":"seeds","area":"plant","stem":"Out of 30 planted seeds, 24 germinated and 6 did not. Complete the percentages.",
"parts":["Seeds that germinated: ____ %","Seeds that did not germinate: ____ %"],"kinds":["value","value"],"want":["80","20"],"units":["%","%"],"weights":[3,2]},
{"name":"stomata","area":"plant","stem":"For a typical green plant, give the name of each substance. Use each term once at most. Word bank: oxygen, carbon dioxide, water.",
"parts":["Roots absorb ____ from the soil.","In daylight, stomata take in ____ for photosynthesis."],"kinds":["label","label"],"want":["water","carbon dioxide"],"weights":[1,1]},
{"name":"cart","area":"physics","stem":"A cart moves forward, slowing from 8 m/s to 2 m/s in 3 s. Take forward to be positive.",
"parts":["Calculate the average acceleration: ____ m/s²","In one sentence, explain what the sign means for the motion."],"kinds":["value","written"],"want":["-2","Acceleration is opposite the positive direction of motion."],"weights":[2,4]},
{"name":"aliquots","area":"physical science","stem":"Convert each sample mass into the printed unit.",
"parts":["Sample X: 0.05 g = ____ mg","Sample Y: 5 mg = ____ g"],"kinds":["value","value"],"want":["50","0.005"],"units":["mg","g"],"weights":[1,1]},
{"name":"roots","area":"math","stem":"Solve x² + 3x − 10 = 0. List the solutions in increasing order.",
"parts":["Smaller solution: ____","Larger solution: ____"],"kinds":["value","value"],"want":["-5","2"],"weights":[1,1]},
{"name":"reflection","area":"math","stem":"Translate (2.5, −4) three units left and four units up. Complete the new coordinates.",
"parts":["New x = ____","New y = ____"],"kinds":["value","value"],"want":["-0.5","0"],"weights":[1,1]},
{"name":"leaf","area":"plant","stem":"After 12 hours, a pot in full sun dropped from 560 g to 515 g. A shaded pot dropped from 560 g to 540 g. Calculate each mass loss.",
"parts":["Full sun: ____ g","Shade: ____ g","Name one additional variable to control in this investigation."],"kinds":["value","value","written"],"want":["45","20","Keep the leaf area the same in each treatment."],"weights":[1,1,2]},
{"name":"lens","area":"physics","stem":"A ruler is partly obscured. Record the mark at each end of the dark region.",
"parts":["Left endpoint: ____ cm","Right endpoint: ____ cm"],"kinds":["value","value"],"want":[null,null],"units":["cm","cm"],"weights":[1,1]},
{"name":"alleles","area":"plant","stem":"Complete the Punnett square for a Tt × Tt cross. Write uppercase alleles first.",
"table":"Gamete | T | t\nT | ____ | ____\nt | ____ | ____","want":["TT","Tt","Tt","tt"],"weights":[1,1,1,1]},
{"name":"balance","area":"physical science","stem":"Complete the table. A positive change means that the final mass was larger.",
"table":"Tray | Initial (g) | Final (g) | Change (g)\nB1 | 2.50 | 2.05 | ____\nB2 | 2.05 | 2.50 | ____\nB7 | 2.50 | 2.50 | ____","want":["-0.45","0.45","0"],"weights":[1,2,1]},
{"name":"undefined","area":"math","stem":"Complete the table for y = 1/(x + 2). If no value exists, write undefined.",
"table":"x | y\n-3 | ____\n-2 | ____\n-1 | ____","want":["-1","undefined","1"],"weights":[1,2,1]}
]
DATA,
        'proposed-keys'=> <<<'DATA'
{
"heater":[[2,"number","36"],[1,"number","4"]],
"axes":[[2,"number","6"],[1,"number","4"]],
"seeds":[[2,"number","20"],[1,"number","80"]],
"stomata":[[2,"label","carbon dioxide"],[1,"label","water"]],
"cart":[[2,"essay","Acceleration is opposite the positive direction of motion."],[1,"number","-2"]],
"aliquots":[[2,"number","0.005"],[1,"number","50"]],
"roots":[[2,"number","2"],[1,"number","-5"]],
"reflection":[[2,"number","0"],[1,"number","-0.5"]],
"leaf":[[2,"number","20"],[3,"essay","Keep the leaf area the same in each treatment."],[1,"number","45"]],
"lens":[[2,"number","?"],[1,"number","?"]],
"alleles":[[2,3,"tt"],[1,2,"TT"],[2,2,"Tt"],[1,3,"Tt"]],
"balance":[[3,4,"0"],[1,4,"-0.45"],[2,4,"0.45"]],
"undefined":[[3,2,"1"],[1,2,"-1"],[2,2,"undefined"]]
}
DATA,
        'blind-replies'=> <<<'DATA'
{
 "heater": ["4 Ω","36 W"],
 "axes": ["4","6"],
 "seeds": ["80%","20%"],
 "stomata": ["water","carbon dioxide"],
 "cart": ["-2 m/s²","The acceleration points in the negative direction because velocity decreases with time."],
 "aliquots": ["0.05 g","5 mg"],
 "roots": ["-5","2"],
 "reflection": ["−0.50","0"],
 "leaf": ["45 g","20 g","Use pots with plants of comparable leaf area."],
 "lens": ["",""],
 "alleles": ["TT","Tt","Tt","tt"],
 "balance": ["−0.45","0.450","0.00"],
 "undefined": ["-1","undefined","1"]
}
DATA,
    };
    return json_decode($rows,true,64,JSON_THROW_ON_ERROR);
}
function coldData($a) {return json_encode($a,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);}
function coldReopen($a) {return json_decode(coldData($a),true,64,JSON_THROW_ON_ERROR);}
function coldPlan(array $c,bool $typed):array {
    $parts=$c['parts']??[$c['table']];
    $prompt=$c['stem']."\n".implode("\n",$parts);
    if ($typed){
        $table=isset($c['table']);
        $row=['label'=>$c['name'],'prompt'=>$table?$prompt:$c['stem'],'directions'=>'','kind'=>'none','settings'=>'','owner'=>0,'box'=>[],
            'parts'=>$table?[]:$parts,'responses'=>array_map(fn($kind)=>['kind'=>$kind,'box'=>[]],$c['kinds']??[])];
        if ($table) {
            // Exercise typed table layout only. No image is supplied, no renderer or crop invoked.
            $row['kind']='table';
            $q=['type'=>'essay','prompt'=>$prompt,'worksheetImport'=>true,'points'=>1,'title'=>'Cold exercise'];
            if (!stemStudioInventoryLayout($q,$row,$prompt)) throw new LogicException("Missing table plan");
        } else $q=stemStudioInventoryQuestion($row,4,'Cold exercise',null);
        if (!$q) throw new LogicException("Typed inventory rejected");
        $credit=['credit'=>['total'=>(string)array_sum($c['weights']),'parts'=>$table?[]:array_map('strval',$c['weights'])]];
        stemStudioApplyPrintedCredit($q,$credit,$credit);
    }else $q=['type'=>'essay','prompt'=>$prompt,'worksheetImport'=>true,'points'=>array_sum($c['weights']),'title'=>'Cold exercise'];
    $draft=['questions'=>[$q]];
    stemStudioPlanWorksheet($draft);
    return $draft['questions'][0];
}
function coldWriter(array $q,array $triples,?array &$retry=null,?array $request=null):array{
    $request??=stemStudioKeyRequest($q,3);
    if (isset($request['cellOrder'])) {
        stemStudioApplyCellKeys($q,$request,coldData($triples),$omitted);
        $retry=stemStudioCellRetry($q,$request,$omitted??null);
    } else {
        $fields=[];
        foreach ($triples as [$id,$type,$answer]) $fields[]=['field'=>$id,'type'=>$type,'answer'=>$answer];
        stemStudioApplyFieldKeys($q,['type'=>'multipart','answer'=>'','fields'=>$fields],$request['requestedFields']??[]);
        $retry=stemStudioKeyRequest($q,3);
    }
    return $q;
}
function coldRecover(array $q):array{
    $d=['questions'=>[$q]];
    stemStudioApplyTableKeys($d);
    $d=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($d));
    if(count($d['questions'])!==1) throw new LogicException("Question count changed");
    return $d['questions'][0];
}
function coldParts(array $q):array{
    if ($q['type']==='table') {
        $out=[];
        foreach($q['table']['rows'] as $row) foreach($row as $cell) if(is_array($cell))$out[]=$cell;
        return $out;
    }
    return $q['parts']??[$q];
}
function coldAnswers(array $q):array{
    return array_map(fn($part)=>$part['number']??$part['blankanswer']??$part['answer']??$part['referenceKey']??null,coldParts($q));
}
function coldShow(array $q, bool $approval=true):array {
    global $DBH;
    if($approval)$q['approved']=true;
    $compiled=stemStudioCompileQuestion($q,true);
    $render=stemStudioRender($DBH,$compiled,99,true,false);
    return [$compiled,$render];
}
function coldScore(array $compiled,array $values):array{
    global $DBH;
    $_POST=[];
    foreach($values as $i=>$value)$_POST['qn'.(1000+$i)]=$value??'';
    try{return stemStudioStandalone($DBH,$compiled,99,true)->scoreQuestion(0);}
    finally{$_POST=[];}
}
$coldCases=array_column(coldRead("cold-fields"),null,"name");
$coldKeys=coldRead("proposed-keys");

// Inject offline reply data at the normal operation boundary; provider closure never invoked.
// Deliberately agreeable comparison replies expose missing local vetoes.
function coldBlind(array $q,array $solutions,string $verdict='agree'):array {
    global $coldCalls;
    $coldCalls=[];
    if (!stemStudioCheckableFields($q)) return $q;
    $problem=stemStudioBlindProblem($q,0);
    $problem['requestedFields']=stemStudioFieldRequests($q);
    $items=[$q];
    $offline=static function (callable $unused) use ($problem,$solutions,$verdict) {
        global $coldCalls;
        $compare=count($coldCalls)>0;
        $coldCalls[]=$compare?'compare':'blind';
        $entries=[];
        foreach ($problem['requestedFields'] as $f) {
            $id=$f['field'];
            $entries[]=['field'=>$id]+($compare?['check'=>'The field matches the given values and the stated relationship in this part.','verdict'=>$verdict]:
                ['solution'=>$solutions[$id-1]??'']);
        }
        $reply=['results'=>[['index'=>$problem['index'],'fields'=>array_reverse($entries)]]];
        return stemStudioFieldResults($reply,[$problem],$compare);
    };
    stemStudioCheckFieldGroups($items,[$problem],[],$offline);
    return $items[0];
}

// This worksheet set and both reply files were written separately before
// running each corresponding stage. No response text is generated by the app.
$evidence=coldRead("blind-replies");
$tableIds=[
    'alleles'=>[[1,2],[1,3],[2,2],[2,3]],
    'balance'=>[[1,4],[2,4],[3,4]],
    'undefined'=>[[1,2],[2,2],[3,2]],
];
$failures=[]; $count=0; $caseName='';
function coldExpect(bool $satisfied,string $what):void {
    global $failures,$count,$caseName;
    $count++;
    if(!$satisfied)$failures[]="$caseName / $what";
}
function coldPublic(array $q):void {
    global $DBH;
    $r=stemStudioCheckDraft($DBH,['questions'=>[$q]],true)[0];
    coldExpect(isset($r['error']) && empty($q['verified']) && empty($q['answerVerified']) && empty($q['approved']),
        'expected hold before publishing');
}
function coldStudent(array $compiled,array $q,array $given,array $expected,array $weights):void {
    global $DBH;
    $post=[];
    foreach($given as $i=>$v)$post['qn'.(1000+$i)]=$v;
    $scores=coldScore($compiled,$given);
    $trial=stemStudioTrial($DBH,$q,$post,true);
    coldExpect(empty($scores['errors']) && count($scores['raw'])===count($given),'unusable native submission');
    foreach($expected as $i=>$want){
        $actual=$trial['parts'][$i]['credit'];
        coldExpect($want===null ? $actual===null : $actual===(float)$want,'teacher credit field '.($i+1));
        coldExpect((float)$scores['raw'][$i]===(float)($want??-2),'native credit field '.($i+1));
        coldExpect(abs($scores['scores'][$i]-($want??0)*$weights[$i]/array_sum($weights))<0.00011,
            'credit share field '.($i+1));
    }
}
function coldRekey(array $q):array {
    if ($q['type']==='table') {
        foreach ($q['table']['rows'] as &$row) {
            foreach ($row as &$cell) if (is_array($cell)) {
                $cell['answer']=is_numeric($cell['answer'])?'71':'vvrtt';
            }
            unset($cell);
        }
        unset($row);
    } else {
        foreach ($q['parts'] as &$part) {
            if ($part['type']==='number') $part['number']='72';
            if ($part['type']==='string') $part['blankanswer']='crassulacean';
            if ($part['type']==='essay') $part['referenceKey']='Private sample answer.';
        }
        unset($part);
    }
    return $q;
}
function coldEdited(array $q):array {
    return stemStudioNormalizeDraft(coldReopen(['questions'=>[$q]]))['questions'][0];
}
function coldTeacherWeights(array $q,array $weights):array {
    $i=0;
    foreach ($q['table']['rows'] as &$row) {
        foreach ($row as &$cell) if (is_array($cell)) $cell['weight']=$weights[$i++];
        unset($cell);
    }
    unset($row);
    return $q;
}

echo "Synthetic transcription-only exercise. Supplied typed part boundaries, type hints and credit reports on the structured route.\n";
echo "Separate scrambled key, solver and affirmative comparison replies are offline fixtures. No OCR or recognition estimate.\n";
foreach ($coldCases as $caseName=>$c) {
    $start=count($failures);
    try {
        $name=$caseName;
        $n=count($c['want']);
        $table=isset($c['table']);
        $targets=$c['want'];
        $shares=$c['weights'];
        $known=$targets[0]!==null;
        $plain=coldPlan($c,false);
        $plainPlan=stemStudioResponsePlan($plain);
        $textCount=count($plainPlan);
        // A clear final request after a printed measurement now receives its own
        // writing field. It cannot claim that the teacher agreed on point shares.
        if(in_array($name,['cart','leaf'],true)) {
            coldExpect($textCount===$n && $plain['type']==='multipart','missing mixed field');
            if ($plain['type']==='multipart') {
                coldExpect(array_column($plain['parts'],'prompt')===$c['parts'],'printed order');
                coldExpect(array_column($plainPlan,'kind')===$c['kinds'],'typed field ownership');
                $plainSolved=coldRecover(coldBlind(coldWriter($plain,$coldKeys[$name]),$evidence[$name]));
                $hold=stemStudioCheckDraft($DBH,['questions'=>[$plainSolved]],true)[0];
                coldExpect(!empty($plainSolved['sourcePointsReview']) && !empty($plainSolved['answerVerified']) &&
                    empty($plainSolved['verified']) && empty($plainSolved['approved']) && isset($hold['error']),'review provisional points');
                coldExpect(coldAnswers($plainSolved)===$targets,'mixed key pairing');
                foreach($shares as $i=>$share)$plainSolved['parts'][$i]['points']=$share;
                $plainSolved['approved']=true;
                $teacher=coldEdited($plainSolved);
                [$after,$display]=coldShow($teacher,false);
                coldExpect(array_map('intval',$display['weights'])===$shares,'mixed teacher weights');
                $expected=array_map(fn($k)=>$k==='written'?null:1,$c['kinds']);
                coldStudent($after,$teacher,$targets,$expected,$shares);
            }
        } else {
            coldExpect($textCount===$n,'lost printed field');
            if(!$table) coldExpect(array_column($plain['parts'],'prompt')===$c['parts'],'reordered printed blanks');
        }
        $q=coldPlan($c,true);
        $plan=stemStudioResponsePlan($q);
        $request=stemStudioKeyRequest($q,3);
        coldExpect(array_column($plan,'field')===range(1,$n),'field ordinals');
        coldExpect(count($plan)===$n && !array_filter(coldAnswers($q)),'no prior keys');
        coldExpect($q['points']===array_sum($shares),'point total');
        if($table) {
            coldExpect($request['cellOrder']===$tableIds[$name] && $plan===$plainPlan,'row or column drift');
        } else {
            coldExpect(array_column($q['parts'],'prompt')===$c['parts'] && array_column($plan,'kind')===$c['kinds'],
                'typed boundaries');
            coldExpect(array_column($q['parts'],'points')==$shares,'part weights');
            foreach($c['units']??[] as $i=>$unit)
                coldExpect(($request['requestedFields'][$i]['format']['printedUnit']??null)===$unit,'printed unit '.($i+1));
        }
        $k=coldWriter($q,$coldKeys[$name]);
        $blind=stemStudioBlindProblem($k,0);
        $before=stemStudioBlindProblem($q,0);
        // The string compiler normalizes a printed run of four underscores
        // to the native 3-underscore blank. No other visible text may change.
        foreach ($c['kinds']??[] as $i=>$kind)
            if ($kind==='label') $before['parts'][$i]=str_replace('____','___',$before['parts'][$i]);
        coldExpect($blind===$before && stemStudioFieldRequests($k)===stemStudioFieldRequests($q),
            'key changed the blind request');
        $checked=coldBlind($k,$evidence[$name]);
        $r=coldRecover($checked);
        $report=stemStudioImportSummary(['questions'=>[$r]]);
        coldExpect($report['fields']===$n && $report['keyed']===($known?$n:0),'incorrect review count');
        coldExpect(coldAnswers($r)===$targets,'wrong answer association');
        coldExpect(stemStudioResponsePlan($r)===$plan,'lost field identity during conversion');
        coldExpect(coldData($r)===coldData(coldRecover(coldReopen($r))),'second pass drift');
        coldExpect(empty($r['approved']),'forged teacher approval');
        if (!$known) {
            coldPublic($r);
            coldExpect(!isset($r['answerSeal']) && !empty($r['sourceWarning']),'missing-key warning');
            $manual=$r;
            $manual['approved']=true;
            [$compiled,$student]=coldShow($manual,false);
            coldExpect(substr_count($student['html'],'<textarea')===$n,'manual option lost');
            coldStudent($compiled,$manual,['A guess','Another guess'],[null,null],$shares);
            echo "$name text=$textCount structured=$n held, explicit manual review supported\n";
            continue;
        }

        // Try the same printed addresses with two distinct answers interchanged.
        $swapped=$evidence[$name];
        [$swapped[0],$swapped[1]]=[$swapped[1],$swapped[0]];
        $crossed=coldBlind($k,$swapped);
        coldExpect(empty($crossed['answerVerified']) && !isset($crossed['answerSeal']),'swapped evidence verified');
        coldPublic(coldRecover($crossed));
        $uncertain=coldBlind($k,$evidence[$name],'uncertain');
        coldPublic(coldRecover($uncertain));
        $missing=$evidence[$name];
        $missing[0]='';
        coldPublic(coldRecover(coldBlind($k,$missing)));
        // A retry must concern the missing ID only. Replaying an old key
        // must not overwrite completed fields. Duplicate answers cannot pass.
        $supplied=$coldKeys[$name];
        $lost=array_pop($supplied);
        $partial=coldWriter($q,$supplied,$retry);
        $duplicate=coldWriter($q,[...$coldKeys[$name],$lost]);
        coldExpect(!stemStudioCheckableFields($duplicate),'duplicate accepted');
        coldPublic(coldRecover($duplicate));
        $recovered=coldRecover($partial);
        coldPublic($recovered);
        $targetIndex=$table?array_search(array_slice($lost,0,2),$tableIds[$name],true):$lost[0]-1;
        coldExpect(($table?$retry['cellOrder']:array_column($retry['requestedFields'],'field'))===
            ($table?[array_slice($lost,0,2)]:[$lost[0]]),'retry address');
        $exceptOne=$targets;
        $exceptOne[$targetIndex]=$table?'':null;
        coldExpect(coldAnswers($recovered)===$exceptOne,'shifted remaining answers');
        if($table){
            $forced=coldEdited(['approved'=>true]+$recovered);
            coldPublic($forced);
            $manual=$recovered;
            [$ri,$ci]=$tableIds[$name][$targetIndex];
            $manual['table']['rows'][$ri][$ci-1]['grading']='written';
            $manual['approved']=true;
            $manual=coldEdited($manual);
            [$manualCompiled,$manualRendered]=coldShow($manual,false);
            $manualWant=array_fill(0,$n,1);
            $manualWant[$targetIndex]=null;
            coldStudent($manualCompiled,$manual,$targets,$manualWant,array_fill(0,$n,1));
        }
        $fixed=coldWriter($partial,[$lost],$unused,$retry);
        coldExpect(coldAnswers(coldRecover($fixed))===$targets,'addressed retry lost a key');
        $replayed=coldWriter($fixed,$coldKeys[$name],$unused,$request);
        coldExpect(coldAnswers(coldRecover($replayed))===$targets,'replay changed completed answers');

        // Independently invalidate each kind of edit with no teacher approval.
        $rekey=coldRekey($r);
        coldPublic(coldEdited($rekey));
        $reordered=$r;
        if ($table) {
            $rows=&$reordered['table']['rows'];
            [$rows[1],$rows[2]]=[$rows[2],$rows[1]];
            unset($rows);
        } else $reordered['parts']=array_reverse($reordered['parts']);
        coldPublic(coldEdited($reordered));
        coldExpect($r['verified'] && !empty($r['answerSeal']),'missing independent result');
        $auto=count(array_filter($c['kinds']??array_fill(0,$n,'cell'),fn($v)=>$v!=='written'));
        $check=stemStudioCheckDraft($DBH,['questions'=>[$r]],true)[0];
        coldExpect(($check['scoredParts']??null)===$auto && $check['seeds']===[7,99,4242],'native preview checks');
        [$compiled,$student]=coldShow($r,false);
        [$alternate,$other]=coldShow($rekey,true);
        coldExpect(empty($student['errors']) && !isset($student['jsparams']['ans']) && $student===$other,
            'student render changed when only keys changed');
        preg_match_all('/<(?:input|textarea)\b[^>]*\bname="qn(\d+)"/i',$student['html'],$ids);
        coldExpect(array_map('intval',$ids[1])===range(1000,999+$n),'learner input addresses');
        $expected=array_map(fn($k)=>$k==='written'?null:1,$c['kinds']??array_fill(0,$n,'cell'));
        // The table reader accepts the total only. Test distinct per-cell
        // shares by applying a real, explicit teacher edit, never by inferring.
        $weights=$table?array_fill(0,$n,1):$shares;
        coldExpect(array_map('intval',$student['weights'])===$weights,'native shares');
        coldStudent($compiled,$r,$targets,$expected,$weights);
        foreach($targets as $i=>$answer) {
            $wrong=$targets;
            $wrong[$i]='999';
            $points=$expected;
            if ($points[$i]!==null) $points[$i]=0;
            coldStudent($compiled,$r,$wrong,$points,$weights);
        }
        if($table){
            $teacher=coldTeacherWeights($r,$shares);
            $teacher=coldEdited($teacher);
            coldPublic($teacher);
            $teacher['approved']=true;
            [$new,$view]=coldShow($teacher,false);
            coldExpect(array_map('intval',$view['weights'])===$shares,'teacher table weight override');
            coldStudent($new,$teacher,$targets,$expected,$shares);
        }
        if($name==='alleles'){
            foreach(['TT','Tt','tT','tt'] as $candidate) {
                $result=coldScore($compiled,array_fill(0,$n,$candidate));
                coldExpect($result['raw']==array_map(fn($v)=>(int)($v===$candidate),$targets),
                    'case leak on recessive cell '.$candidate);
            }
        }
        if($name==='stomata') {
            $alias=$r;
            $alias['parts'][1]['blankalt1']='CO2';
            $alias=coldEdited($alias);
            coldPublic($alias);
            $alias['approved']=true;
            [$new,$view]=coldShow($alias,false);
            coldExpect($view===$student,'teacher alternate disclosed');
            coldStudent($new,$alias,['water','CO2'],[1,1],$shares);
        }
        $bad=count($failures)-$start;
        echo "$name text=$textCount structured=$n auto=$auto teacher=".($n-$auto)." failures=$bad\n";
    } catch(Throwable $error) {
        $failures[]="$caseName / ".$error->getMessage()." at ".$error->getLine();
    }
}
if($engineNoise!=='')$failures[]='Engine noise';
echo "$count checks; ".count($failures)." failed assertions\n";
foreach($failures as $failure)echo "FAIL $failure\n";
exit((int)!empty($failures));
