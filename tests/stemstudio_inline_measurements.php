<?php
// Offline, synthetic printed worksheets. Exercise the field writer's actual
// input, native answer addressing, display and scoring in the same order.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function inlineCheck(bool $ok,string $message): void {
    global $checks;
    ++$checks;
    if (!$ok) throw new RuntimeException($message);
}
function inlineSource(string $prompt): array {
    return ['type'=>'essay','worksheetImport'=>true,'points'=>3,'sourcePage'=>1,'title'=>'1','prompt'=>$prompt];
}
function inlineWorksheet(string $line,array $expected,array $units): void {
    global $DBH;
    $draft=['questions'=>[inlineSource("Enter only a number.\n".$line)]];
    stemStudioPlanWorksheet($draft);
    $q=$draft['questions'][0];
    $n=count($units);
    inlineCheck($q['type']==='multipart' && $q['prompt']==='Enter only a number.' &&
        array_column($q['parts'],'prompt')===$expected,'Lost or shifted a field: '.$line);
    inlineCheck(!stemStudioSourceReady($q) && empty($q['verified']) && !empty($q['sourceWarning']),
        'A new split must await source review');
    $request=stemStudioKeyRequest($q,4);
    $fields=stemStudioFieldRequests($q);
    inlineCheck($request['parts']===$expected && $request['requestedFields']===$fields &&
        array_column($fields,'field')===range(1,$n),'The native request lost a field: '.$line);
    $reply=[];
    $posted=[];
    foreach ($units as $i=>$unit) {
        inlineCheck(($fields[$i]['format']['printedUnit']??null)===$unit,'Wrong format for '.$expected[$i]);
        $number=(string)($i*7);
        $reply[]=['field'=>$i+1,'type'=>'number','answer'=>$number];
        $posted['qn'.(1000+$i)]=$number.'.00';
    }
    // Reversed reply order and a zero expose shifted or compacted addresses.
    stemStudioApplyFieldKeys($q,['type'=>'multipart','answer'=>'','fields'=>array_reverse($reply)],$fields);
    inlineCheck(array_column($q['parts'],'number')===array_column($reply,'answer') &&
        stemStudioFieldRequests($q)===$fields,'The writer or checker changed a measurement address');
    inlineCheck(empty($q['approved']) && empty($q['verified']),'Adding a key approved the split');
    $q['approved']=true;
    $html=stemStudioRender($DBH,stemStudioCompileQuestion($q,true),7,true,false)['html'];
    $text=html_entity_decode(strip_tags($html,'<input>'),ENT_QUOTES|ENT_HTML5,'UTF-8');
    inlineCheck(substr_count($text,'<input')===$n && substr_count($text,'value=""')===$n &&
        !preg_match(STEM_STUDIO_BLANK,$text),'An empty, private or duplicate field reached the student: '.$line);
    foreach ($units as $i=>$unit) {
        $name='qn'.(1000+$i);
        inlineCheck(preg_match('~<input[^>]+name="'.$name.'"[^>]*>\h*'.preg_quote($unit,'~').'(?=[,;.\h\r\n]|$)~u',$text)===1,
            'The native box was not followed by its printed unit: '.$expected[$i]);
    }
    $trial=stemStudioTrial($DBH,$q,$posted,true)['parts'];
    inlineCheck(array_column($trial,'credit')===array_fill(0,$n,1.0) &&
        abs(array_sum(array_column($trial,'points'))-3)<1e-8,'The correct answers lost credit: '.$line);
    [$posted['qn1000'],$posted['qn1001']]=[$posted['qn1001'],$posted['qn1000']];
    inlineCheck(array_column(stemStudioTrial($DBH,$q,$posted,true)['parts'],'credit')===
        array_merge([0.0,0.0],array_fill(0,$n-2,1.0)),'A swapped answer earned credit: '.$line);
}

$standard=['Mass: ___ g','Volume: ___ mL','Density: ___ g/mL'];
foreach ([' ','   ',"\t","\u{00A0}","\u{2009}\u{2009}","\n"] as $space)
    inlineWorksheet(implode($space,$standard),$standard,['g','mL','g/mL']);
inlineWorksheet('Mass: [blank] g   Volume: ___ mL   Density: [BLANK] g/mL',
    ['Mass: [blank] g','Volume: ___ mL','Density: [blank] g/mL'],['g','mL','g/mL']);
inlineWorksheet("Width = [blank] ft\tHeight = [blank] in   Weight = ____ lb  Distance = ___ mi",
    ['Width = [blank] ft','Height = [blank] in','Weight = ____ lb','Distance = ___ mi'],['ft','in','lb','mi']);
inlineWorksheet('Distance: ___ mi Speed: ___ mi/h Resistance: ___ kΩ',
    ['Distance: ___ mi','Speed: ___ mi/h','Resistance: ___ kΩ'],['mi','mi/h','kΩ']);
inlineWorksheet('current: ___ A voltage: ___ V resistance: ___ Ω',
    ['current: ___ A','voltage: ___ V','resistance: ___ Ω'],['A','V','Ω']);
inlineWorksheet('Gain: ___%   Angle: [blank]°   Temperature: ___°F',
    ['Gain: ___%','Angle: [blank]°','Temperature: ___°F'],['%','°','°F']);
inlineWorksheet('Area: ___cm²  Volume: [blank]cm³  Density: ___ kg/m³',
    ['Area: ___cm²','Volume: [blank]cm³','Density: ___ kg/m³'],['cm²','cm³','kg/m³']);
inlineWorksheet("a = ___ m/s²   F = [blank] N\nd = ___ m   Work = ___ N·m",
    ['a = ___ m/s²','F = [blank] N','d = ___ m','Work = ___ N·m'],['m/s²','N','m','N·m']);
inlineWorksheet("Size: ___\u{202F}μm;   Depth: ___ µm,   Mass: ___ mg",
    ["Size: ___\u{202F}μm;",'Depth: ___ µm,','Mass: ___ mg'],['μm','µm','mg']);

foreach ([
    'First name: ___ Last name: ___'=>['First name: ___','Last name: ___'],
    'A. ___ B. ___ C. ___'=>['A. ___','B. ___','C. ___'],
    'x = ___ m = ___'=>['x = ___','m = ___'],
    'Part I: ___ Part II: [blank]'=>['Part I: ___','Part II: [blank]'],
    'm∠7 = ___   m∠4 = ___'=>['m∠7 = ___','m∠4 = ___'],
    '\(AB\) = ___   \(CD\) = ___'=>['\(AB\) = ___','\(CD\) = ___'],
] as $prompt=>$parts) {
    $q=inlineSource($prompt);
    stemStudioPlanPrintedFields($q);
    inlineCheck(array_column($q['parts']??[],'prompt')===$parts,'A plain field was mistaken for a unit: '.$prompt);
}

foreach ([
    '___ g   Volume: ___ mL','Size ___ in ___ minutes','Mass: ___ g [blank] mL','Width: ___ and length: ___',
    'Travel: ___ miles    Time: ___ minutes','Mass: ___ kg m/s²   Force: ___ N','Mass: ___ kg mL Density: ___ g',
    'Mass: ___ kg (value): ___','Width: ___ g    Width: [blank] g','Speed: ___ kph Travel: ___ m',
    'Temperature: ___°C then pH: ___','Record ___   A name: ___','Explain ___ g   Volume: ___ mL',
    'A ___ or B ___','Rate: ___ mol / L   Mass: ___ g',"Mass: ___ g   Time: ___ h\nA condition follows.",
] as $prompt) {
    $q=$original=inlineSource($prompt);
    stemStudioPlanPrintedFields($q);
    inlineCheck($q===$original,'Unclear boundaries should stay intact: '.$prompt);
}
foreach (['approved'=>true,'referenceKey'=>'0','qid'=>91,'worksheetImport'=>false] as $key=>$value) {
    $q=$original=[$key=>$value]+inlineSource(implode('   ',$standard));
    stemStudioPlanPrintedFields($q);
    inlineCheck($q===$original,'Protected draft changed: '.$key);
}
echo "$checks inline measurement, native request and grading checks passed\n";
