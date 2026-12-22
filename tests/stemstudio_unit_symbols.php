<?php
// A unit in the givens is not a direction to type the literal symbol.
// Only fresh audited answers with an explicit suffix may acquire that rule.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$count=0;
function unitTest(bool $ok,string $why): void {
    global $count;
    if (!$ok) throw new LogicException($why);
    ++$count;
}
function symbolGrade(array $q,string $text,int $score): void {
    global $DBH;
    $multi=$q['type']==='multipart';
    $native=stemStudioCompileQuestion($q,true);
    $input=$multi?['qn1000'=>$text,'qn1001'=>'2']:['qn0'=>$text];
    $_POST=$input;
    try {
        $result=stemStudioStandalone($DBH,$native,17,true)->scoreQuestion(0);
    } finally {$_POST=[];}
    $marks=$multi?[(float)$score,1.]:[(float)$score];
    unitTest(!$result['errors'] && array_map('floatval',$result['raw'])===$marks,
        'Native credit for '.$text.' was '.json_encode($result['raw']));
    $trial=stemStudioTrial($DBH,$q,$input,true);
    unitTest(array_map('floatval',array_column($trial['parts'],'credit'))===$marks,'Trial disagreed on '.$text);
}

// All symbols go through real parsing. Letter case can change the quantity.
foreach (STEM_STUDIO_UNIT_SYMBOLS as $symbol) {
    $q=['type'=>'number','points'=>2,'number'=>'2','units'=>$symbol,'exactUnit'=>true,
        'tolerance'=>'0','prompt'=>'Enter the result as a number followed by '.$symbol.'.'];
    $check=stemStudioCheckDraft($DBH,['questions'=>[$q]],true)[0];
    unitTest(empty($check['error']),'The native draft check refused '.$symbol.': '.($check['error']??''));
    symbolGrade($q,'2.0 '.$symbol,1);
    symbolGrade($q,'+2'.$symbol,1);
    symbolGrade($q,'2',0);
    symbolGrade($q,'2 '.(strtolower($symbol)===$symbol?strtoupper($symbol):strtolower($symbol)),0);
    symbolGrade($q,'2.00000000000000000001 '.$symbol,0);
}
foreach (['','m/s','mL|L','ml','mL$','mL"',str_repeat('x',50)] as $bad) {
    $q['units']=$bad;
    try {stemStudioCompileQuestion($q,true);throw new LogicException('Accepted unsupported symbol '.$bad);}
    catch (InvalidArgumentException $e) {unitTest($e->getMessage()!=='','Missing correction');}
}
$volume=['type'=>'number','points'=>1,'prompt'=>'Give the final volume.','number'=>'65','tolerance'=>'0','units'=>'mL'];
symbolGrade($volume,'0.065 L',1);
symbolGrade($volume,'65 cm^3',1);
symbolGrade($volume,'65 ml',1);
$volume['exactUnit']=true;
foreach (['Enter a number followed by L.','Give the volume as a number followed by ml in the same field.'] as $other) {
    try {
        stemStudioCompileQuestion(['prompt'=>$other]+$volume,true);
        throw new LogicException('A changed unit contradicted the question.');
    } catch (InvalidArgumentException $error) {
        unitTest(str_contains($error->getMessage(),'differs from Required units'),'Missing correction for the unit');
    }
}
// Give the student the actual spelling, including with a pin. Only the
// legend gets the hint, keeping the image itself free of obstructions.
foreach ([false,true] as $pinned) {
    $labelled=$volume;
    $labelled['diagram']=['id'=>'lab-apparatus','alt'=>'Measuring a liquid'];
    if ($pinned) $labelled['pin']=['x'=>50,'y'=>50];
    $native=stemStudioCompileQuestion($labelled,true);
    unitTest(substr_count($native['text'],'Type mL after the number')===1 &&
        (!$pinned || strpos($native['text'],'Type mL')<strpos($native['text'],'studio-answer-pin')),
        'Missing or misplaced student directions');
    symbolGrade($labelled,'65 mL',1);
}
$grouped=['number'=>'1250']+$volume;
symbolGrade($grouped,'1,250 mL',1);
foreach (['12,50 mL','1,25,0 mL','1,250 ml','1,250 L','1,251 mL'] as $bad) symbolGrade($grouped,$bad,0);
$savedComma=$CFG['nocommathousandsseparator']??null;
$CFG['nocommathousandsseparator']=true;
symbolGrade($grouped,'1,250 mL',0);
symbolGrade($grouped,'1250 mL',1);
if (isset($savedComma)) $CFG['nocommathousandsseparator']=$savedComma;
else unset($CFG['nocommathousandsseparator']);
$equivalent='Include units with your answer. Equivalent measurements are accepted.';
foreach (["For part 2 only:\n", "For part 2 only: ", "Question 2:\n\n"] as $scope) {
    stemStudioCheckUnitInstruction($volume,$scope.$equivalent,1);
}
try {
    stemStudioCheckUnitInstruction($volume,"Read both values.\n".$equivalent,1);
    throw new LogicException('Allowed contradictory shared grading rules');
} catch (InvalidArgumentException $e) {
    unitTest(str_contains($e->getMessage(),'Part 1') && str_contains($e->getMessage(),'equivalent'),'Missing scope');
}
foreach (['65 mL','65.00 mL','6.5e1 mL','65mL'] as $good) symbolGrade($volume,$good,1);
foreach (['0.065 L','65 cm^3','65 ml','65 m L','65 mL*m/m','6.5 mL','65 L','0',''] as $bad) symbolGrade($volume,$bad,0);

function symbolQuestion(bool $multi,string $writer,string $value,bool $audited=true): array {
    $stem='A jar contains 35 mL. Add two portions of 15 mL each.';
    $instruction='Enter the final volume as a number followed by mL in the same answer.';
    return symbolImport($multi,$writer,$value,$audited,$stem,$instruction,'mL');
}
function symbolImport(bool $multi,string $writer,string $value,bool $audited,string $stem,string $instruction,?string $typed): array {
    $row=['prompt'=>$multi?$stem:$stem.' '.$instruction,'label'=>'4','directions'=>'','kind'=>'none',
        'parts'=>$multi?['a) '.$instruction,'b) Count the portions added.']:[],
        'responses'=>array_fill(0,$multi?2:1,['kind'=>'value','box'=>[]]),'owner'=>0,'settings'=>'','box'=>[],
        'credit'=>$multi?['total'=>'3','parts'=>['2','1']]:['total'=>'1','parts'=>[]]];
    $q=stemStudioInventoryQuestion($row,1,'Synthetic volume',null);
    stemStudioApplyPrintedCredit($q,$row,$row);
    if ($audited) $q['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('a',64)];
    $before=stemStudioFieldRequests($q);
    unitTest(($typed===null ? !isset($before[0]['format']['typedUnit']) :
        $before[0]['format']===['supplyUnits'=>true,'typedUnit'=>$typed]) &&
        !isset($before[1]['format']['typedUnit']),'Lost or misdirected unit requirement: '.$stem);
    if ($multi) {
        $keys=['type'=>'multipart','answer'=>'','fields'=>[
            ['field'=>2,'type'=>'number','answer'=>'2'],['field'=>1,'type'=>$writer,'answer'=>$value]]];
        stemStudioApplyFieldKeys($q,$keys,stemStudioPendingFields($q));
    } else stemStudioApplySingleResponse($q,$writer,$value);
    unitTest(stemStudioFieldRequests($q)===$before,'The key changed the response contract');
    return $q;
}
function symbolVerify(array $q,string $solution,bool $expected): array {
    $plan=stemStudioBlindProblem($q,0);
    $plan['requestedFields']=stemStudioFieldRequests($q);
    unitTest(!str_contains(json_encode($plan),'65') && !str_contains(json_encode($plan),'exactUnit'),
        'The answer or grading rules reached the blind solver');
    $calls=0;
    $reply=static function(callable $unused) use ($plan,$solution,&$calls): array {
        $compare=++$calls>1;
        $fields=[];
        foreach ($plan['requestedFields'] as $request) {
            $field=$request['field'];
            $fields[]=compact('field')+($compare?['verdict'=>'agree','check'=>'Both amounts agree.']:
                ['solution'=>$field===1?$solution:'2']);
        }
        return stemStudioFieldResults(['results'=>[['index'=>0,'fields'=>array_reverse($fields)]]],[$plan],$compare);
    };
    $questions=[$q];
    stemStudioCheckFieldGroups($questions,[$plan],[],$reply);
    $loaded=json_decode(json_encode(compact('questions'),JSON_THROW_ON_ERROR),true,32,JSON_THROW_ON_ERROR);
    $saved=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($loaded))['questions'][0];
    unitTest($calls===($expected?2:1) && $saved['verified']===$expected && $saved['answerVerified']===$expected &&
        empty($saved['approved']) && isset($saved['answerSeal'])===$expected,'Unexpected unit clearance for '.$solution);
    return $saved;
}
foreach ([true,false] as $multi) {
    foreach (['number','essay'] as $writer) {
        $q=symbolQuestion($multi,$writer,'65 mL');
        $part=$q['parts'][0]??$q;
        unitTest($part['type']==='number' && $part['number']==='65' && $part['exactUnit'] && $part['units']==='mL',
            'Lost the typed unit during import');
        unitTest(stemStudioCheckableFields($q)[1]===['answer'=>'65 mL','type'=>'number'],'Missing full claim');
        $saved=symbolVerify($q,'65.00 mL',true);
        $native=stemStudioCompileQuestion($saved,true);
        unitTest(substr_count($native['text'],'Type mL after the number')===1,'Missing unit hint or applied to another field');
        symbolGrade($saved,'65.0 mL',1);
        symbolGrade($saved,'65',0);
        symbolGrade($saved,'0.065 L',0);
        foreach (['65','65 ml','0.065 L','65 mL or 70 mL','65.0000000000000001 mL'] as $wrong)
            symbolVerify($q,$wrong,false);
        foreach (['units'=>'L','exactUnit'=>false,'sourceRoundPlaces'=>0,'tolerance'=>'0.01','prompt'=>'Give the volume.'] as $k=>$v) {
            $copy=$saved;
            if ($multi) $copy['parts'][0][$k]=$v;
            else $copy[$k]=$v;
            unitTest(!stemStudioCheckableFields($copy) && !stemStudioVerifiedArithmetic($copy),
                'A changed unit rule kept its verification');
        }
        foreach (['65','65 mg','65 ml','65 mL or 70 mL','65.0000000000000001 mL'] as $wrong) {
            $bad=symbolQuestion($multi,$writer,$wrong);
            $field=$bad['parts'][0]??$bad;
            unitTest($field['type']==='essay' && $field['referenceKey']===$wrong && !stemStudioCheckableFields($bad),
                'Converted an ambiguous symbol response');
        }
        $unaudited=symbolQuestion($multi,$writer,'65 mL',false);
        unitTest(($unaudited['parts'][0]??$unaudited)['type']==='essay','Typed an unchecked source');
    }
}
foreach (['The box has a volume of 2 mL. Enter a number.','Enter a number followed by mL or L.',
    'Do not enter a number followed by mL.','Round to two places. Enter a number followed by mL.',
    'Show your work. Enter a number followed by mL.','Enter a number followed by ml.',
    'Units optional. Enter a number followed by mL.','Numbers only. Enter a number followed by mL.',
    'Enter a number followed by kg m/s.','Do not use units. Enter a number followed by mL.',
    'Use SI units. Enter a number followed by mL.'] as $prompt) {
    unitTest(stemStudioRequestedSymbol($prompt)===null,'Unwarranted exact unit: '.$prompt);
}

// A later suffix instruction cannot erase a printed suffix or choose
// between two incompatible output directions. The fallback written key
// must not become a way to authorize the same response via agreement.
foreach ([true,false] as $multi) {
    foreach ([
        ['A vial holds 35 mL. Volume = ____ mL.','mL','35 mL'],
        ['Length: [blank] cm.','m','0.7 m'],
        ['A block is 50 mm long. Give the length in mm.','cm','5 cm'],
        ['Use seconds for all entries. The trial took 240 seconds.','min','4 min'],
        ['The mass is 90 g. Either grams or kilograms may be used.','g','90 g'],
        ['Enter exactly two decimal places.','m','2.00 m'],
        ['The unit is optional.','m','2 m'],
        ['The resistance was 5 ohms.','V','5 V'],
        ['The signed displacement was −10 cm.','s','-10 s'],
        ['The time is 5 seconds.','Hz','5 Hz'],
        ['The volume is 5 g.','g','5 g'],
    ] as [$stem,$symbol,$key]) {
        $instruction='Enter a number followed by '.$symbol.'.';
        if ($multi && !str_contains($stem,'for all entries')) {
            $instruction=$stem.' '.$instruction;
            $stem='Read both items.';
        }
        $q=symbolImport($multi,'essay',$key,true,$stem,$instruction,null);
        $part=$q['parts'][0]??$q;
        unitTest($part['type']==='essay' && $part['referenceKey']===$key && !isset($part['exactUnit']) &&
            !stemStudioCheckableFields($q) && stemStudioFieldWorkWarning($q)!=='','Missed unit conflict: '.$stem);
        if ($multi) unitTest(($q['parts'][1]['number']??null)==='2' && $q['parts'][1]['points']==1,'Changed unrelated field: '.$stem);
        symbolVerify($q,$key,false);
        stemStudioRecordCheck($q,'fields');
        unitTest(!$q['verified'] && !$q['answerVerified'],'A field seal overrode the unit conflict');
        try {stemStudioCompileQuestion($q,true);throw new LogicException('Assigned a conflicting unit: '.$stem);}
        catch (InvalidArgumentException $e) {unitTest($e->getMessage()!=='','Missing review reason');}
        $q['approved']=true;
        stemStudioCompileQuestion($q,true);
    }
    // The writer and checker can agree on the same misplaced decimal.
    foreach ([['The pressure was 85 Pa.','kPa','0.085','8.5'],['The time is 150 s.','min','2.5','150'],
        ['The signed displacement was −4 mm.','m','-0.004','0.004'],['The mass was 2 kg.','g','2000','200'],
        ['The current was 2 mA.','A','0.002','2'],['The volume is 35 mL.','L','0.035','0.35']] as [$given,$unit,$right,$wrong]) {
        $instruction="Give a number followed by $unit.";
        $ok=symbolImport($multi,'number',"$right $unit",true,$given,$instruction,$unit);
        symbolVerify($ok,"$right $unit",true);
        $bad=symbolImport($multi,'number',"$wrong $unit",true,$given,$instruction,$unit);
        symbolVerify($bad,"$wrong $unit",false);
        stemStudioRecordCheck($bad,'fields');
        unitTest(!stemStudioCheckableFields($bad) && !$bad['verified'] && !$bad['answerVerified'],'Stale reading was trusted: '.$given);
    }
    // Preserve the displayed signs, normalize the numeric token only.
    $stem='Two pushes moved a slider to −18 mm.';
    $instruction='Report a number followed by mm.';
    foreach ([['−18 mm','-18 mm'],['-18 mm','−18 mm']] as [$writer,$blind]) {
        $q=symbolImport($multi,'essay',$writer,true,$stem,$instruction,'mm');
        $saved=symbolVerify($q,$blind,true);
        $part=$saved['parts'][0]??$saved;
        unitTest(str_contains($saved['prompt'],'−18 mm') && $part['number']==='-18' && $part['units']==='mm' &&
            $part['exactUnit'] && $part['tolerance']==='0','Lost the original reading or exact signed key');
        symbolGrade($saved,'−18 mm',1);
        symbolGrade($saved,'-18mm',1);
        symbolGrade($saved,'18 mm',0);
        symbolVerify($q,'−18 MM',false);
        $saved['prompt']='Use centimetres for all entries. '.$saved['prompt'];
        stemStudioRecordCheck($saved,'fields');
        unitTest(!$saved['verified'] && !stemStudioCheckableFields($saved),'An old exact rule survived incompatible directions');
    }
}
foreach (['The beaker contains 0.037 L.','Use 2 L of water and add 1 mL of dye.',
    'Volumes in litres are shown here.','Give the result in millilitres.','Convert 0.037 L to mL.'] as $given) {
    unitTest(stemStudioRequestedSymbol($given.' Enter a number followed by mL.')==='mL','Confused a given with a target: '.$given);
}
foreach (['Enter the volume as a number followed by mg.','Write the height as a number followed by s.',
    'Enter the pressure as a number followed by V.','Enter the speed as a number followed by m.'] as $wrong) {
    unitTest(stemStudioRequestedSymbol($wrong,$conflict)===null && $conflict,'Wrong physical dimension: '.$wrong);
}
unitTest(stemStudioRequestedSymbol('A sensor records 180 cycles in 60 seconds. Enter the frequency as a number followed by Hz.')==='Hz',
    'Mistook the observation period for a request to convert seconds to Hz');
echo "$count unit symbol checks passed.\n";
