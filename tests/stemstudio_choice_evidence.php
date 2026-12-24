<?php
// Offline one-answer imports. The comparison deliberately says "agree" even
// when its own reason or an independent answer points to a different option.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']=['filesigsecret'=>[random_bytes(32)],'stem_worksheet_cheaper_key_file'=>'unused','stem_worksheet_parallel'=>false];
StemStudioWorksheetModels::$active=true;
StemStudioWorksheetModels::$reviewsLeft=0;
$cases=0;
$failures=[];

function stemStudioText($text,int $max,bool $required=false): string {
    if (!is_string($text) || mb_strlen($text)>$max || ($required && trim($text)==='')) throw new LogicException('Fixture text');
    return trim($text);
}
function stemStudioModelReady($task='draft'): bool {return true;}
function stemStudioModelSettings(): array {return ['document'=>StemStudioWorksheetModels::models()];}
function stemStudioModel($instructions,$input,$role,$schema,$images): array {
    global $script;
    $op=array_key_first($input);
    $p=$input[$op][0]??null;
    if (count($input[$op])!==1 || ($p['index']??null)!==0) throw new LogicException('Unexpected batch');
    if ($op==='questions') return ['keys'=>[['index'=>0,'type'=>is_numeric($script['key'])?'number':'essay','answer'=>$script['key']]]];
    $review=['verdict'=>'agree','check'=>$script['check']];
    if ($op==='problems' && !isset($p['facts'])) {
        $options=$p['options']??[];
        sort($options,SORT_STRING);
        if ($options!==$script['options'] || array_intersect(['proposed','correct','referenceKey','independent'],array_keys($p)))
            throw new LogicException('Blind solve omitted options or exposed the proposed key');
        $review=['solution'=>$script['readers'][$script['reads']++]??throw new LogicException('Unexpected third opinion')];
    } elseif ($op==='pairs') {
        if ($script['retry'] && !isset($p['second']))
            $review=['verdict'=>'uncertain','check'=>'Please repeat the computation independently.'];
    } elseif (!isset($p['facts'])) throw new LogicException('Unexpected operation');
    return ['results'=>[['index'=>0]+$review]];
}

// Use student-visible labels and POST values. A numeric caption (including
// zero) is not the shuffled index submitted by the browser.
function evidenceRadios(array $q,array $expected,string $key): void {
    global $DBH;
    $compiled=stemStudioCompileQuestion($q,true);
    foreach ([7,99] as $seed) {
        $render=stemStudioRender($DBH,$compiled,$seed,true,false);
        $dom=new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$render['html'],LIBXML_NONET);
        $labels=[];
        $attempts=[[[],0]];
        foreach ($dom->getElementsByTagName('label') as $label) {
            $radio=$dom->getElementById($label->getAttribute('for'));
            if (!$radio || $radio->getAttribute('type')!=='radio') continue;
            if ($radio->getAttribute('name')!=='qn0') throw new LogicException('Wrong response field');
            $text=trim($label->textContent);
            $labels[]=$text;
            $attempts[]=[['qn0'=>$radio->getAttribute('value')],(int)($text===$key)];
        }
        sort($labels,SORT_STRING);
        if ($labels!==$expected || !empty($render['errors'])) throw new LogicException('Lost a visible choice for '.$key);
        foreach ($attempts as [$post,$credit]) {
            try {
                $_POST=$post;
                $score=quiet(fn()=>stemStudioStandalone($DBH,$compiled,$seed,true)->scoreQuestion(0));
            } finally { $_POST=[]; }
            if (!empty($score['errors']) || $score['raw']!=[$credit]) throw new LogicException('Incorrect native credit for '.$key);
        }
    }
}

// Use a marked key, a student-only Mc trace with a separate writer, or
// a True/False trace. A local verifier can short-circuit either opinion.
function evidenceChoice(string $name,array $question,string $key,string $first,bool $pass,
        ?string $second=null,string $check='The stated facts support the selected option.',string $route='marked'): void {
    global $DBH,$script,$cases,$failures;
    ++$cases;
    [$prompt,$options]=$question;
    $kind=$route==='tf'?['Tf'=>['correct'=>$key==='True']]:
        ['Mc'=>['answers'=>array_map(fn($text)=>['text'=>$text,'correct'=>$route==='marked' && $text===$key],$options)]];
    sort($options,SORT_STRING);
    $script=compact('key','options','check')+['readers'=>[$first,$second??$first],'reads'=>0,'retry'=>$second!==null];
    $source=['label'=>'1','stem'=>$prompt,'kind'=>$kind];
    $trace=['pages'=>[['page'=>1,'items'=>[],'warnings'=>[],'questions'=>[$source]]]];
    $draft=stemStudioConvertTrace('/unused',$trace,'Synthetic');
    stemStudioCompleteKeys($draft);
    stemStudioRestoreChoices($draft,$trace);
    stemStudioCheckImportedAnswers($draft,$trace,[]);
    $draft=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields(json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true)));
    $q=$draft['questions'][0];
    if (count($draft['questions'])!==1 || $q['type']!=='choices' || $q['correct']!==$key ||
        $q['prompt']!==$prompt || !empty($q['approved'])) throw new LogicException('Changed question or teacher key in '.$name);
    $report=stemStudioCheckDraft($DBH,$draft,true)[0];
    if (!empty($q['verified'])!==$pass || !empty($q['answerVerified'])!==$pass || isset($q['answerSeal'])!==$pass ||
        stemStudioVerifiedArithmetic($q)!==$pass || ($pass?($report['scoredParts']??0)!==1:!isset($report['error']))) {
        $failures[]=$name.($pass?' was held':' bypassed review');
    } elseif ($pass) evidenceRadios($q,$options,$key);
}

$seats=['A picnic shelter has 7 benches with 8 seats per bench. How many seats are there?',['15','56','49','64']];
foreach (['marked','writer'] as $route) {
    evidenceChoice("$route worked",$seats,'56',"7 × 8 = 56.\nFinal answer: 56",true,route:$route);
    evidenceChoice("$route direct",$seats,'15','56',false,route:$route);
    evidenceChoice("$route comparison",$seats,'15','15',false,check:'Final answer: 56.',route:$route);
}
evidenceChoice('valid recheck',$seats,'56','56',true,'56');
evidenceChoice('wrong first opinion',$seats,'56','15',false,'56');
evidenceChoice('wrong second opinion',$seats,'56','56',false,'15');
evidenceChoice('only first catches wrong key',$seats,'15','56',false,'15');
evidenceChoice('only second catches wrong key',$seats,'15','15',false,'56');
evidenceChoice('recheck contradicts both',$seats,'15','15',false,'15','Final answer: 56.');
evidenceChoice('zero',['A shop sold all 21 notebooks. How many remained?',['1','21','0']],'0','0',true);
$decimal=['What decimal is equivalent to a quarter?',['0.4','0.25','2.5','4']];
evidenceChoice('fraction equivalent',$decimal,'0.25','1/4',true);
evidenceChoice('fraction conflict',$decimal,'0.4','1/4',false);
evidenceChoice('duplicate amounts',['Which number equals one half?',['0.5','1/2','2']],'0.5','0.5',false);
$length=['A beetle moves 8 centimetres. Select the matching distance.',['0.8 m','0.08 m','0.008 m']];
evidenceChoice('equivalent units',$length,'0.08 m','80 mm',true);
evidenceChoice('different scale',$length,'0.8 m','8 cm',false);
evidenceChoice('equivalent options',[$length[0],['0.08 m','80 mm','0.8 m']],'0.08 m','0.08 m',false);
$temp=['The temperature drops 9 degrees Celsius from 4 degrees Celsius. What is the new reading?',['-5 °C','5 °C','-5 °F']];
evidenceChoice('signed temperature',$temp,'-5 °C','−5 °C',true);
evidenceChoice('different temperature unit',$temp,'-5 °F','−5 °C',false);
evidenceChoice('temperature sign',$temp,'5 °C','−5 °C',false);

$text=['Which change of state turns a vapor into a liquid?',['Melting','Condensation','Freezing','Evaporation']];
evidenceChoice('text choice',$text,'Condensation','Condensation',true);
evidenceChoice('text explanation',$text,'Condensation','The vapor becomes liquid, so condensation is the change.',true);
evidenceChoice('other printed option',$text,'Melting','Condensation',false);
evidenceChoice('named choice in review',$text,'Melting','Melting',false,check:'The correct choice is Condensation.');
$tf=['A triangle has four sides.',['True','False']];
evidenceChoice('true or false',$tf,'False','False',true,route:'tf');
evidenceChoice('opposite statement',$tf,'True','False',false,route:'tf');
foreach (['false','Final answer: false.','This statement is false.','False because triangles do not have four sides.'] as $reply)
    evidenceChoice("Boolean option $reply",$tf,'False',$reply,true,route:'tf');
evidenceChoice('literal no',['Do insects have four legs?',['Yes','No']],'No','No, adult insects have six legs.',true);

// An option mentioned only to rule it out is not the independent answer.
// The same condition applies to either reader and the comparison reason.
$gas=['Which gas is most abundant in dry air?',['Oxygen','Nitrogen','Argon','Helium']];
foreach (["Oxygen isn't correct.",'Oxygen isn’t correct.','Eliminate Oxygen.','I reject Oxygen.',
    'Oxygen is unlikely.','Anything but Oxygen.','Oxygen is a distractor.','Oxygen cannot be correct.',
    'Probably Oxygen.','Oxygen might be correct.','I rule out Oxygen.',
    "Nitrogen is correct.\nFinal answer: Oxygen","I select Nitrogen.\nFinal answer: Oxygen"] as $reply)
    evidenceChoice("Rejected or uncertain selection $reply",$gas,'Oxygen',$reply,false);
foreach (['Nitrogen is the correct answer.','I choose Nitrogen.','The answer should be Nitrogen.',
    'Both Oxygen and Nitrogen are correct.','Neither option is correct.','There is no correct option.',
    'At least two options are valid.','All the options are correct.','Both options could satisfy this.',
    'The keyed choice is incorrect.','Oxygen is definitely the wrong option.',"The proposed choice isn't valid.",
    'There is no unique answer.','At least one other choice works.','Option B is correct.'] as $check)
    evidenceChoice("Conflicting comparison $check",$gas,'Oxygen','Oxygen',false,check:$check);
evidenceChoice('first reader rejects',$gas,'Oxygen','I reject Oxygen.',false,'Oxygen');
evidenceChoice('second reader rejects',$gas,'Oxygen','Oxygen',false,'I eliminate Oxygen.');
evidenceChoice('review rejects both',$gas,'Oxygen','Oxygen',false,'Oxygen','Only Nitrogen fits.');
evidenceChoice('justified selection',$gas,'Nitrogen',"Oxygen is ruled out.\nFinal answer: Nitrogen",true,
    check:'I checked all options and the selected answer is correct.');
evidenceChoice('writer selection',$gas,'Nitrogen','I choose nitrogen.',true,route:'writer');
evidenceChoice('unique result',$gas,'Nitrogen','Final answer: Nitrogen.',true,check:'Only one option fits the stated facts.');
evidenceChoice('literal instruction',['Which command asks for a color?',['Select blue','Count objects']],
    'Select blue','Select blue',true);
evidenceChoice('unprinted letter',$gas,'Nitrogen','B',false);
$letters=[$gas[0],['(A) Oxygen','(B) Nitrogen','(C) Argon','(D) Helium']];
evidenceChoice('printed letter',$letters,'(B) Nitrogen','The correct option is B.',true);
evidenceChoice('reviewed printed letter',$letters,'(B) Nitrogen','Nitrogen',true,check:'Option B is correct.');
evidenceChoice('different printed letter',$letters,'(B) Nitrogen','Final answer: A',false);
evidenceChoice('letter and text conflict',$letters,'(B) Nitrogen','B. Oxygen',false);
$symbols=['Which symbol stands for hydrogen?',['H','I','C','K']];
evidenceChoice('pronoun is not a symbol',$symbols,'I','I think so.',false);
evidenceChoice('pronoun before symbol',$symbols,'H','I choose H.',true);
evidenceChoice('reject a symbol',$symbols,'H','H',false,check:"H isn't right.");
evidenceChoice('different symbol',$symbols,'H','H',false,check:'K is the right choice.');
evidenceChoice('two accepted symbols',$symbols,'H','H',false,check:'Both I and H are correct.');
evidenceChoice('numeric reviewer selection',$seats,'56','56',false,check:'I choose 15 seats.');
evidenceChoice('two accepted numbers',$seats,'56','56',false,check:'Both 15 and 56 are correct.');
evidenceChoice('reversed numeric claim',$seats,'56','56',false,check:'15 seats is the correct answer.');
evidenceChoice('numeric position claim',$seats,'56','56',false,check:'Option C is correct.');
evidenceChoice('comparable unit selection',$length,'0.08 m','I select 80 mm.',true);

// Agreement cannot win against an exact computation. Here the mean is
// three, but the requested population standard deviation is two.
$sum=['Calculate. 8 + 5',['13','40','3','15']];
evidenceChoice('exact sum',$sum,'13','13',true);
evidenceChoice('wrong exact sum',$sum,'40','40',false);
$sd=['Use the whole population. The four lengths are 1 cm, 5 cm, 1 cm, 5 cm. Calculate the standard deviation.',
    ['2 cm','3 cm','4 cm']];
evidenceChoice('population deviation',$sd,'2 cm','2 cm',true);
evidenceChoice('mean instead of deviation',$sd,'3 cm','3 cm',false);
if ($failures) throw new LogicException(implode("\n",$failures));
echo "$cases offline choice import, review and native scoring cases passed\n";
