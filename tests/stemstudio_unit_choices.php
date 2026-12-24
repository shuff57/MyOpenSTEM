<?php
// Offline multipart round trip. Exercise the actual shuffled radio values.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('u',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;
function unitChoiceCheck(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    $checks++;
}
function unitChoiceUnchanged(array $original): void {
    $q=$original;
    stemStudioRecoverUnitChoices($q);
    unitChoiceCheck($q===$original,'Changed an ambiguous, weighted or edited question');
}
function unitChoiceRoundTrip(array $original,array $expected): void {
    global $DBH;
    $q=stemStudioRecoverWorksheetFields(['questions'=>[$original]])['questions'][0];
    $count=count($expected);
    unitChoiceCheck(array_column($q['parts'],'correct')===$expected,'Missing or misaligned independent keys');
    unitChoiceCheck(array_column($q['parts'],'type')===array_fill(0,$count,'choices'),'Incorrect response type');
    foreach (['points','prompt','referenceKey','sourcePage','title'] as $field) {
        unitChoiceCheck(($q[$field]??null)===($original[$field]??null),"Lost $field");
    }
    $points=array_column($original['parts'],'points');
    unitChoiceCheck(array_column($q['parts'],'points')===$points,'Part weights changed');
    unitChoiceCheck(!isset($q['answerSeal']) && !isset($q['answerCheck']) && !isset($q['sourceCheck']) &&
        !$q['verified'] && !$q['answerVerified'] && !empty($q['sourceWarning']) &&
        str_contains($q['sourceWarning'],$original['sourceWarning']??''),'Retained approval or lost a warning');
    unitChoiceUnchanged($q);
    $draft=['questions'=>[$q]];
    unitChoiceCheck(stemStudioRecoverWorksheetFields($draft)===$draft,'Generic recovery changed the choices');
    $q=stemStudioNormalizeDraft($draft)['questions'][0];
    try {
        stemStudioCompileQuestion($q,true);
        throw new RuntimeException('Recovered questions must require approval');
    } catch (InvalidArgumentException $e) {
        unitChoiceCheck(str_contains($e->getMessage(),'approve'),'Wrong review gate');
    }
    $q['approved']=true;
    $compiled=stemStudioCompileQuestion($q,true);
    foreach ([7,29] as $seed) {
        $render=stemStudioRender($DBH,$compiled,$seed,true,false);
        unitChoiceCheck(empty($render['errors']) && !str_contains($render['html'],$original['referenceKey']),
            'Failed student render or exposed the reference');
        $doc=new DOMDocument();
        $doc->loadHTML($render['html'],LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
        $xpath=new DOMXPath($doc);
        unitChoiceCheck($xpath->query('//*[@role="radiogroup"]')->length===$count,'Missing a choice group');
        $answers=$options=[];
        foreach ($original['parts'] as $i=>$part) {
            $name='qn'.(1000+$i);
            $rows=preg_split('/\R/u',$part['prompt']);
            unitChoiceCheck($q['parts'][$i]['prompt']===array_shift($rows),'Changed the task or duplicated its options');
            unitChoiceCheck(abs($render['weights'][$i]/array_sum($render['weights'])-$points[$i]/$q['points'])<1e-7,
                'Wrong rendered weight');
            foreach ($xpath->query("//input[@name='$name' and @type='radio']") as $radio) {
                $id=$radio->getAttribute('id');
                $text=$xpath->query("//label[@for='$id']")->item(0)->textContent;
                $options[$i][$text]=$radio->getAttribute('value');
            }
            unitChoiceCheck(count($options[$i])===count($rows) && !array_diff($rows,array_keys($options[$i])),
                'Changed printed choices');
            $answers[$name]=$options[$i][$expected[$i]];
        }
        $score=static function(array $inputs,array $want) use ($DBH,$compiled,$seed) {
            $before=$_POST;
            try {
                $_POST=$inputs;
                $result=stemStudioStandalone($DBH,$compiled,$seed,true)->scoreQuestion(0);
                unitChoiceCheck(empty($result['errors']) && array_map('floatval',$result['raw'])===$want,
                    'Native score does not match selected choices');
            } finally {
                $_POST=$before;
            }
        };
        $score($answers,array_fill(0,$count,1.0));
        $score([],array_fill(0,$count,0.0));
        foreach ($options as $i=>$choices) {
            foreach ($choices as $unit=>$value) {
                if ($unit===$expected[$i]) continue;
                $want=array_fill(0,$count,1.0);
                $want[$i]=0.0;
                $score(['qn'.(1000+$i)=>$value]+$answers,$want);
            }
        }
    }
}
$length=['type'=>'multipart','points'=>1,'worksheetImport'=>true,'sourcePage'=>1,
    'prompt'=>"Length:\nCircle the best unit for measuring each distance:",
    'referenceKey'=>"a. m\nb. km",'parts'=>[
        ['type'=>'essay','points'=>.5,'referenceKey'=>'','prompt'=>"a. Height of a doorway:\ncm\nm\nkm"],
        ['type'=>'essay','points'=>.5,'referenceKey'=>'','prompt'=>"b. Distance between cities:\nmm\ncm\nkm\nm"]]];
$checked=$length;
stemStudioRecordCheck($checked,'blind');
unitChoiceCheck(!$checked['verified'] && $checked['answerSeal']===stemStudioAnswerSeal($checked),
    'The signed shared solution must remain available for recovery without verifying blank parts');
unitChoiceRoundTrip($checked,['m','km']);
$checked['parts'][0]['prompt']="a. Width of a table:\ncm\nm\nkm";
unitChoiceUnchanged($checked);
$mass=['type'=>'multipart','points'=>1,'worksheetImport'=>true,'sourceWarning'=>'Check the heading.',
    'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64)],
    'prompt'=>'Circle the best unit for measuring each mass:',
    'referenceKey'=>"a) kg\r\nb) mg\r\nc) g",'parts'=>[
        ['type'=>'essay','points'=>.34,'prompt'=>"a) A suitcase:\ng\nkg"],
        ['type'=>'essay','points'=>.33,'prompt'=>"b) A grain of sand:\nmg\ng\nkg"],
        ['type'=>'essay','points'=>.33,'prompt'=>"c) A paper clip:\nkg\nmg\ng"]]];
unitChoiceRoundTrip($mass,['kg','mg','g']);
$volume=['type'=>'multipart','points'=>2,'worksheetImport'=>true,
    'prompt'=>"Volume:\nCircle the best unit for measuring each volume:",
    'referenceKey'=>"a. mL\nb. L",'parts'=>[
        ['type'=>'essay','points'=>1,'referenceKey'=>'','prompt'=>"a. Water in \\(1\\) teaspoon:\nmL\nL"],
        ['type'=>'essay','points'=>1,'prompt'=>"b. A bucket of water:\nkL\nmL\nL"]]];
unitChoiceRoundTrip($volume,['mL','L']);
unitChoiceUnchanged(['referenceKey'=>"a. ML\nb. L"]+$volume);
unitChoiceUnchanged(['referenceKey'=>"a. mL\nb. L or kL"]+$volume);
$formula=$volume;
$formula['parts'][0]['prompt']="a. Water in \\(2+1\\) spoons:\nmL\nL";
unitChoiceUnchanged($formula);
foreach ([
    ['approved'=>true],['worksheetImport'=>false],['type'=>'essay'],['bestOf'=>1],['points'=>2],
    ['variants'=>'v'],['rubric'=>'Teacher rubric'],['correct'=>'Choice'],['diagram'=>['id'=>'cell-diagram']],
    ['prompt'=>'Circle the best choice:'],['prompt'=>'Choose any two units:'],
    ['prompt'=>'Circle the best unit for measuring each mass:'],
    ['prompt'=>'Circle the best unit for measuring each distance: Explain.'],
    ['referenceKey'=>"a. m"],['referenceKey'=>"b. km\na. m"],['referenceKey'=>"a. m\na. m"],
    ['referenceKey'=>"a. m or cm\nb. km"],['referenceKey'=>"a. m\nb. km\nc. cm"],
    ['referenceKey'=>"a. m\nb. KM"],['referenceKey'=>"a. mm\nb. m"],['referenceKey'=>"a. m\nb) km"]
] as $change) unitChoiceUnchanged($change+$length);
foreach ([
    ['rubric'=>'Custom'],['referenceKey'=>'Existing'],['type'=>'choices'],['correct'=>'g'],['pin'=>['x'=>50,'y'=>50]],
    ['prompt'=>"c. Distance between cities:\ncm\nkm"],['prompt'=>"b. Height of a doorway:\ncm\nkm"],
    ['prompt'=>"b. Road length:\nkm\nkm"],['prompt'=>"b. A bike trail:\nkm\ng"],
    ['prompt'=>"b. Road length:\nkm\nCM"],['prompt'=>"b. Road length:\nkm"],
    ['prompt'=>"b. Road length:\ncm\nkm\nExplain."],['prompt'=>"b. Road length (2 points):\ncm\nkm"]
] as $change) {
    $edited=$length;
    $edited['parts'][1]=$change+$edited['parts'][1];
    unitChoiceUnchanged($edited);
}
$weighted=$length;
$weighted['parts'][0]['points']=.75;
$weighted['parts'][1]['points']=.25;
unitChoiceUnchanged($weighted);
$temperature=['prompt'=>'Temperature: Circle the best choice:',
    'referenceKey'=>"a. Depends on the scale.\nb. 10°",'parts'=>[
        ['type'=>'essay','points'=>.5,'prompt'=>"a. Outside air:\n20°\n70°"],
        ['type'=>'essay','points'=>.5,'prompt'=>"b. Cool water:\n10°\n60°"]]]+$length;
unitChoiceUnchanged($temperature);

// Paired labels and exact decimal conversions allow a repeated final
// letter to be preserved without renumbering either list.
$conversions=['type'=>'multipart','points'=>1,'worksheetImport'=>true,
    'prompt'=>"VOLUME:\n\nConvert the following measurements:",
    'sourceWarning'=>'Check the original scan.',
    'referenceKey'=>"a. 0.8 L\nb. 16,000 L\nc. 3,750 mL\nc. 415 cm³",
    'parts'=>array_map(static fn($prompt)=>['type'=>'essay','points'=>.25,'prompt'=>$prompt],[
        'a. \(800\) mL = ___ L','b. 16 kL = ___ L','c. 375 cL = ___ mL','c. 415 mL = ___ cm³'
    ])];
stemStudioRecordCheck($conversions,'blind');
$recovered=stemStudioRecoverWorksheetFields(['questions'=>[$conversions]])['questions'][0];
unitChoiceCheck(array_column($recovered['parts'],'number')===['0.8','16000','3750','415'] &&
    array_column($recovered['parts'],'prompt')===array_column($conversions['parts'],'prompt') &&
    array_column($recovered['parts'],'points')===array_column($conversions['parts'],'points'),
    'A printed label, conversion or part weight changed');
unitChoiceCheck(str_contains($recovered['sourceWarning'],'repeat a printed label') &&
    str_contains($recovered['sourceWarning'],'Check the original scan.') &&
    $recovered['referenceKey']===$conversions['referenceKey'],'Lost evidence about the repeated label');
unitChoiceCheck(!$recovered['verified'] && !$recovered['answerVerified'] && !isset($recovered['answerSeal']),
    'New response fields inherited a prior verification');
unitChoiceCheck(stemStudioRecoverWorksheetFields(['questions'=>[$recovered]])['questions'][0]===$recovered,
    'Changed converted fields on reopen');
try {
    stemStudioCompileQuestion($recovered,false);
    throw new RuntimeException('Conversion can be assigned without review');
} catch (InvalidArgumentException $e) {
    unitChoiceCheck(str_contains($e->getMessage(),'approve'),'Wrong conversion approval gate');
}
$approved=['approved'=>true]+$recovered;
$compiled=stemStudioCompileQuestion($approved,true);
// Match the Studio preview sequence. Rendering updates the native choice
// map before the same field numbers are reused for numeric responses.
$render=stemStudioRender($DBH,$compiled,7,true,false);
unitChoiceCheck(empty($render['errors']) && substr_count($render['html'],'name="qn')===4 &&
    !str_contains($render['html'],'16,000 L') && !str_contains($render['html'],'repeat a printed label'),
    'Missing a numeric input or exposed private evidence');
unitChoiceCheck(stemStudioCheckScoring($DBH,$approved,$compiled)===4,'Expected four independent numeric responses');
$before=$_POST;
try {
    $_POST=['qn1000'=>'0.8','qn1001'=>'16000','qn1002'=>'3750','qn1003'=>'415'];
    foreach ([null,0,1,2,3] as $miss) {
        $inputs=$_POST;
        $want=[1.,1.,1.,1.];
        if ($miss!==null) {
            $want[$miss]=0.;
            $_POST['qn'.(1000+$miss)]+=.001;
        }
        $score=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
        unitChoiceCheck(empty($score['errors']) && array_map('floatval',$score['raw'])===$want,
            'Accepted a wrong conversion or shifted a repeated label');
        $_POST=$inputs;
    }
} finally {
    $_POST=$before;
}
unset($conversions['answerSeal'],$conversions['answerCheck']);
foreach (['16,000 L'=>'16,00 L','3,750 mL'=>'3,700 mL','415 cm³'=>'415 mL',
    'c. 415 cm³'=>'d. 415 cm³',"c. 3,750 mL\nc. 415 cm³"=>"c. 415 cm³\nc. 3,750 mL"] as $old=>$new) {
    $bad=['referenceKey'=>str_replace($old,$new,$conversions['referenceKey'])]+$conversions;
    unitChoiceUnchanged($bad);
    $held=stemStudioRecoverWorksheetFields(['questions'=>[$bad]])['questions'][0];
    unitChoiceCheck(!$held['verified'] && !empty($held['sourceWarning']) && !array_column($held['parts'],'number'),
        'Guessed a numeric key for an ambiguous mapping');
}
$duplicate=$conversions;
$duplicate['parts'][3]=$duplicate['parts'][2];
$duplicate['referenceKey']=str_replace('415 cm³','3,750 mL',$duplicate['referenceKey']);
unitChoiceUnchanged($duplicate);

$density=['type'=>'multipart','points'=>1,'worksheetImport'=>true,
    'prompt'=>'Do samples of these densities float or sink in water?',
    'referenceKey'=>"a. Float\nb. Suspended if the liquid density is 1.00 g/mL.",
    'parts'=>[['type'=>'essay','points'=>.5,'prompt'=>'a. 0.78 g/mL','referenceKey'=>'Float'],
        ['type'=>'essay','points'=>.5,'prompt'=>'b. 1.00 g/mL','referenceKey'=>'Suspended if the liquid density is 1.00 g/mL.']]];
unitChoiceUnchanged(['prompt'=>$density['prompt'].' Water has a density of 1.0 g/mL.']+$density);
stemStudioRecordCheck($density,'blind');
unitChoiceUnchanged(['approved'=>true]+$density);
$held=stemStudioRecoverWorksheetFields(['questions'=>[$density]])['questions'][0];
unitChoiceCheck(!$held['verified'] && !$held['answerVerified'] && !isset($held['answerSeal']) &&
    $held['parts']===$density['parts'] && $held['referenceKey']===$density['referenceKey'] &&
    str_contains($held['sourceWarning'],'density to assume'),'Converted conditional writing into a definite key');
unitChoiceCheck(stemStudioRecoverWorksheetFields(['questions'=>[$held]])['questions'][0]===$held,
    'Duplicate density warning on reopen');
echo "$checks unit-choice import, approval and scoring checks passed\n";
