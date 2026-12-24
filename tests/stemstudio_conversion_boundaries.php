<?php
// Synthetic split-unit worksheets. Read a Short transcription (no parts,
// answers or geometry), then address its pending fields in reverse order.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function conversionCheck(bool $ok,string $what): void {
    global $checks;
    if (!$ok) throw new LogicException($what);
    ++$checks;
}
function conversionSave(array $q): array {
    $doc=json_decode(json_encode(['questions'=>[$q]],JSON_THROW_ON_ERROR),true,32,JSON_THROW_ON_ERROR);
    return stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($doc))['questions'][0];
}
function conversionPair(string $intro,string $line,array $parts,array $units,array $answers,int $points=2,?string $image=null): void {
    global $DBH;
    $source=['stem'=>$intro."\n".$line,'points'=>$points,'kind'=>['Short'=>['sample'=>'']]];
    $doc=stemStudioConvertTrace(__DIR__,['pages'=>[['page'=>2,'warnings'=>[],'questions'=>[$source]]]],'Conversions');
    if ($image) $doc['questions'][0]['diagram']=['id'=>$image,'alt'=>'The rectangular end of a container, dimensions in cm.'];
    stemStudioPlanWorksheet($doc);
    $q=$doc['questions'][0];
    conversionCheck($q['prompt']===$intro && array_column($q['parts']??[],'prompt')===$parts,
        'Displaced unit, missing field or altered source: '.$line);
    conversionCheck($q['points']===$points && $q['sourcePage']===2 && stemStudioValidDraftCredit($q) &&
        array_column($q['parts'],'type')===['essay','essay'] && !stemStudioSourceReady($q) &&
        empty($q['approved']) && empty($q['verified']) && !empty($q['sourceWarning']),
        'Automatic key, approval or incorrect points');
    $fields=stemStudioPendingFields($q);
    $request=stemStudioKeyRequest($q,0);
    conversionCheck($request['parts']===$parts && $request['requestedFields']===$fields &&
        array_column($fields,'field')===[1,2] && array_column(array_column($fields,'format'),'printedUnit')===$units,
        'The two printed units must precede solving and follow their original blank');
    $reply=['type'=>'multipart','answer'=>'','fields'=>[
        ['field'=>2,'type'=>'number','answer'=>$answers[1]],['field'=>1,'type'=>'number','answer'=>$answers[0]]]];
    stemStudioApplyFieldKeys($q,$reply,$fields);
    $q=conversionSave($q);
    conversionCheck($q===conversionSave($q) && array_column($q['parts'],'number')===$answers &&
        stemStudioFieldRequests($q)===$fields && empty($q['verified']) && empty($q['approved']) &&
        stemStudioValidDraftCredit($q),'An edit or save changed the source, key or review requirement');
    try { stemStudioCompileQuestion($q,true); conversionCheck(false,'Unapproved conversion was assignable'); }
    catch (InvalidArgumentException $e) { conversionCheck(str_contains($e->getMessage(),'approve'),'Unexpected approval failure'); }
    $q['approved']=true;
    $q=conversionSave($q);
    $row=stemStudioCompileQuestion($q,true);
    $render=stemStudioRender($DBH,$row,25,true,false);
    $html=html_entity_decode(strip_tags($render['html'],'<input>'),ENT_QUOTES|ENT_HTML5,'UTF-8');
    conversionCheck($row['points']===$points && substr_count($html,'<input')===2 && substr_count($html,'value=""')===2 &&
        !isset($render['jsparams']['ans']) && !preg_match(STEM_STUDIO_BLANK,$html) &&
        (!$image || substr_count($render['html'],'/img/studio/'.$image.'.png')===1),'Missing graphic or incomplete native fields');
    foreach ($units as $i=>$unit)
        conversionCheck((bool)preg_match('~<input[^>]+name="qn'.(1000+$i).'"[^>]*>\h*'.preg_quote($unit,'~').'(?=[.,;\h\r\n]|$)~u',$html),
            'The displayed unit is detached from its native box: '.$unit);
    $wrong=$answers[0]===$answers[1]?['11','13']:array_reverse($answers);
    foreach ([[$answers,[1,1]],[$wrong,[0,0]],[[$answers[0],$wrong[1]],[1,0]]] as [$posted,$expected]) {
        foreach ($posted as $i=>$number) $_POST['qn'.(1000+$i)]=$number;
        try { $grade=stemStudioStandalone($DBH,$row,25,true)->scoreQuestion(0); }
        finally { $_POST=[]; }
        conversionCheck(array_map('floatval',$grade['raw'])===array_map('floatval',$expected),'A value earned credit for the wrong field');
    }
}
conversionPair('The diagram shows one end of a container that is 5 cm long.','Capacity: ___ cm³ = ___ mL',
    ['Capacity: ___ cm³','= ___ mL'],['cm³','mL'],['300','300'],2,'rectangle');
conversionPair('A bottle holds three pours of 250 mL each.','Volume added = ____ mL = ____ L',
    ['Volume added = ____ mL','= ____ L'],['mL','L'],['750','0.75'],1);
conversionPair('A seed enlarged by a factor of 80 measures 16 mm in a photograph.',"True length: [BLANK]\u{202f}mm\t=\t________ µm",
    ["True length: [blank]\u{202f}mm","=\t________ µm"],['mm','µm'],['0.2','200'],3);
conversionPair('Report how fast the cart moved if it covered 12 m in 2 s.','Speed: ___m/s=___km/h',
    ['Speed: ___m/s','=___km/h'],['m/s','km/h'],['6','21.6']);
conversionPair('A lamp is on for 90 minutes.','Duration = ___ h = [blank] s.',
    ['Duration = ___ h','= [blank] s.'],['h','s'],['1.5','5400']);
conversionPair('The square has a side length of 4 cm.','Area: ____ cm² = ___ mm²',
    ['Area: ____ cm²','= ___ mm²'],['cm²','mm²'],['16','1600']);
// A bare second letter can be a variable, even when it is a common SI symbol.
foreach (['x = ___ m = ___'=>['x = ___','m = ___'],'A = ___ B = ____ cm'=>['A = ___','B = ____ cm'],
    'Mass: ___ g Height = ___ m'=>['Mass: ___ g','Height = ___ m']] as $line=>$expected)
    conversionCheck(stemStudioPrintedLine($line)===$expected,'Independent variables or labels moved: '.$line);
$essay=['type'=>'essay','points'=>1,'worksheetImport'=>true];
foreach (['Capacity: ___ mL or ___ L','Mass: ___ g = ___ s','Capacity: ___ mL = ___ mL',
    'Volume: ___ cm³ = ___ mL = ___ L','Weight: ___ g = ___ kg. Use this value below.',
    '___ m = ___ cm','Length + width = ___ m = ___ cm','Temperature: ____ °C = ____ °F',
    'Explain the result. Volume: ___ L = ___ mL','Volume: ___ mL = ___ L → ___ dL'] as $prompt) {
    $q=$original=compact('prompt')+$essay;
    stemStudioPlanPrintedFields($q);
    conversionCheck($q===$original,'Unclear conversion should stay intact: '.$prompt);
}
foreach (['approved'=>true,'referenceKey'=>'750 and 0.75','qid'=>2,'worksheetImport'=>false,'pin'=>[2,3],
    'rubric'=>[],'responseLayout'=>['fields'=>[]],'answerSeal'=>'saved'] as $key=>$value) {
    $q=$original=[$key=>$value,'prompt'=>'Volume added = ____ mL = ____ L']+$essay;
    stemStudioPlanPrintedFields($q);
    conversionCheck($q===$original,'Protected material changed: '.$key);
}
echo "$checks printed equivalence, unit, credit, approval, reload and native scoring checks passed\n";
