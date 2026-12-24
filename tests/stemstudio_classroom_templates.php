<?php
// node tests/stemstudio_templates.mjs --classroom | php tests/stemstudio_classroom_templates.php
// node tests/stemstudio_templates.mjs | php tests/stemstudio_classroom_templates.php --full
// Uses the native renderer and scorer without a course, API key or database server.
if (PHP_SAPI!=='cli') exit;
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
foreach (['figuretriangle','figurepoints','figuretarget','plantcell','flower3d','figuremolecule'] as $library) {
    require_once __DIR__.'/../assessment/libs/'.$library.'.php';
}
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioworksheet.php';

function templateCheck(bool $ok,string $reason): void {
    global $title,$checks;
    if (!$ok) throw new RuntimeException("$title — $reason");
    ++$checks;
}

function templateScore(array $compiled,int $seed,array $post,int $part=0): float {
    global $DBH;
    // The offline engine reuses question 0 for every standalone preview.
    unset($_SESSION['choicemap']);
    $_POST=$post;
    try {
        $result=stemStudioStandalone($DBH,$compiled,$seed,true)->scoreQuestion(0);
        templateCheck(empty($result['errors']) && isset($result['raw'][$part]),'missing score');
        return (float)$result['raw'][$part];
    } finally { $_POST=[]; }
}

// Independently follow the labels seen by students without using Studio's
// preview shuffle maps. A wrong selection must not earn full credit.
function checkTemplateOptions(array $item,array $compiled,int $seed,string $html): int {
    $doc=new DOMDocument();
    $doc->loadHTML('<meta charset="utf-8">'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
    $xp=new DOMXPath($doc);
    $count=0;
    foreach ($item['parts']??[$item] as $index=>$part) {
        $name='qn'.(isset($item['parts'])?1000+$index:0);
        if ($part['type']==='matching') {
            $pairs=$answers=$inputs=[];
            for ($i=1;isset($part['item'.$i]);++$i) $pairs[$part['item'.$i]]=$part['match'.$i];
            foreach ($xp->query('//ul[contains(@class,"matchans")]/li') as $li) {
                $answers[]=trim($li->lastChild->textContent);
            }
            foreach ($xp->query('//select') as $select) {
                $field=$select->getAttribute('name');
                $label=$xp->query("//label[@for='$field']")->item(0)->textContent;
                $options=$answers;
                // The select renderer puts the match text inside each option.
                if (!$options) foreach ($xp->query('option[@value!="-"]',$select) as $option) {
                    $options[]=$option->textContent;
                }
                $pick=array_search($pairs[$label],$options,true);
                templateCheck($pick!==false,'matching answer missing from student options');
                $inputs[$field]=(string)$pick;
            }
            templateCheck(count($inputs)===count($pairs) && templateScore($compiled,$seed,$inputs)===1.0,'correct matches');
            $first=array_key_first($inputs);
            $inputs[$first]=(string)(((int)$inputs[$first]+1)%count($pairs));
            $score=templateScore($compiled,$seed,$inputs);
            templateCheck(abs($score-(1-1/count($pairs)))<0.001,"matching partial credit ($score)");
            ++$count;
        } elseif (in_array($part['type'],['choices','multans'],true)) {
            $choices=[];
            foreach ($xp->query("//*[@id='qnwrap".substr($name,2)."']//input") as $input) {
                $id=$input->getAttribute('id');
                $label=$xp->query("//label[@for='$id']")->item(0)->textContent;
                $choices[$label]=$input->getAttribute('value');
            }
            templateCheck(count($choices)===4,'missing or duplicated option');
            if ($part['type']==='choices') {
                foreach ($choices as $label=>$value) {
                    $expected=$label===$part['correct']?1.0:0.0;
                    templateCheck(templateScore($compiled,$seed,[$name=>$value],$index)===$expected,'wrong radio score');
                }
                templateCheck(isset($choices[$part['correct']]),'missing answer');
            } else {
                $full=[$choices[$part['correct']],$choices[$part['correct2']]];
                $input=array_combine($full,$full);
                templateCheck(templateScore($compiled,$seed,[$name=>$input])===1.0,'full selection');
                unset($input[$full[0]]);
                templateCheck(templateScore($compiled,$seed,[$name=>$input])===0.0,'incomplete selection');
                templateCheck(templateScore($compiled,$seed,[$name=>array_fill(0,4,'1')])===0.0,'all choices selected');
            }
            ++$count;
        }
    }
    return $count;
}

// Native drawing questions use pixel coordinates and do not participate in
// the ordinary string/number key check. Build the same packet as a student.
function scoreTemplateDrawing(array $item,array $compiled,int $seed): void {
    $packet=array_fill(0,5,'');
    $objects=[];
    if ($item['type']==='trig') {
        $low=evalbasic('-pi/2',true);
        $high=evalbasic('5*pi/2',true);
        $range=$item['amplitude']+abs($item['midline'])+1;
        [$w,$h]=getsnapwidthheight($low,$high,-$range,$range,600,300,evalbasic('pi/2').':1');
        foreach (($item['wave']==='cos'?[1,0,-1,0,1]:[0,1,0,-1,0]) as $i=>$v) {
            $x=evalbasic($i.'*pi/2',true);
            $y=$item['midline']+$item['amplitude']*$v;
            $objects[]='('.round(5+($x-$low)*($w-10)/($high-$low)).','.round($h-5-($y+$range)*($h-10)/(2*$range)).')';
        }
        $packet[1]=implode(',',$objects);
    } else {
        $mode=$item['plotMode'];
        foreach (explode(';',$item['coordinates']) as $row) {
            $coords=explode(',',$row);
            foreach ($coords as $i=>$value) $coords[$i]=225+($i%2?-22:22)*$value;
            if ($mode!=='dot') array_unshift($coords,['line'=>'5','lineseg'=>'5.3','vector'=>'5.4'][$mode]);
            $objects[]='('.implode(',',$coords).')';
        }
        $packet[$mode==='dot'?1:3]=implode(',',$objects);
    }
    templateCheck(templateScore($compiled,$seed,['qn0'=>implode(';;',$packet)])===1.0,'correct drawing');
    templateCheck(templateScore($compiled,$seed,['qn0'=>''])===0.0,'empty drawing');
}

// Follow the value actually displayed to a student. Every authored version
// must appear and its paired key must pass the native scorer at that seed.
function scoreTemplateVersions(array $item,array $compiled): int {
    global $DBH;
    $expected=[];
    foreach (explode("\n",trim($item['variants'])) as $row) {
        [$value,$answer]=explode(',',$row);
        $prompt=str_replace('{{value}}',(string)(float)$value,$item['prompt']);
        $expected[$prompt]=$answer;
    }
    $seen=[];
    foreach (range(1,32) as $seed) {
        $student=stemStudioRender($DBH,$compiled,$seed,true,false);
        $prompt=trim(html_entity_decode(strip_tags($student['html']),ENT_QUOTES|ENT_HTML5,'UTF-8'));
        if (isset($seen[$prompt])) continue;
        templateCheck(isset($expected[$prompt]),'unexpected randomized prompt '.$prompt);
        templateCheck(templateScore($compiled,$seed,['qn0'=>$expected[$prompt]])===1.0,'wrong answer for '.$prompt);
        // Relative tolerance can accept 1,023 cells instead of 1,024.
        // Check every large exact variant on its actual rendered seed.
        $key=(float)$expected[$prompt];
        if (abs($key)>=667 && floor($key)===$key) {
            templateCheck(templateScore($compiled,$seed,['qn0'=>(string)($key-1)])===0.0,'accepted adjacent integer for '.$prompt);
        } elseif (($item['tolerance']??'')==='0') {
            $nearby=$key==0 ? 0.001 : $key*1.001;
            templateCheck(templateScore($compiled,$seed,['qn0'=>(string)$nearby])===0.0,'accepted nearby variant for '.$prompt);
        }
        $seen[$prompt]=true;
        if (count($seen)===count($expected)) break;
    }
    templateCheck(count($seen)===count($expected),'not all versions displayed');
    return count($seen);
}

$title='Classroom catalog';
$checks=$typed=$options=$drawings=$versions=0;
$full=in_array('--full',$argv,true);
$input=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
templateCheck(count($input)>=($full?659:140),'missing starters');
foreach (array_chunk($input,50) as $chunk) {
    $draft=stemStudioNormalizeDraft(['questions'=>$chunk]);
    templateCheck($draft['questions']===$chunk,'lost a field during normalization');
    $results=stemStudioCheckDraft($DBH,$draft,true,true);
    foreach ($chunk as $i=>$item) {
        $title=$item['title'];
        $check=$results[$i];
        templateCheck(!isset($check['error']),$check['error']??'preview');
        templateCheck($check['points']===$item['points'] && $check['seeds']===[7,99,4242],'preview seeds and total');
        $compiled=stemStudioCompileQuestion($item,true);
        if (isset($item['variants'])) $versions+=scoreTemplateVersions($item,$compiled);
        foreach ([7,4242] as $seed) {
            unset($_SESSION['choicemap']);
            $render=stemStudioRender($DBH,$compiled,$seed,true,false);
            templateCheck(empty($render['errors']) && !isset($render['jsparams']['ans']),'learner received answer data or renderer error');
            $html=$render['html'];
            $extras=checkTemplateOptions($item,$compiled,$seed,$html);
            if ($seed===7) {
                $options+=$extras;
                $typed+=$check['scoredParts']-$extras;
            }
            $drawing=in_array($item['type'],['plot','trig'],true);
            if ($drawing) {
                scoreTemplateDrawing($item,$compiled,$seed);
                if ($seed===7) ++$drawings;
            }
            templateCheck(count($render['weights'])===$check['scoredParts']+(int)$drawing,'unscored response');
            if (isset($item['parts'])) {
                templateCheck(array_map('intval',$render['weights'])===array_column($item['parts'],'points'),'part weights changed');
            }
            $pins=count(array_column($item['parts']??[$item],'pin'));
            if ($pins) {
                templateCheck(substr_count($html,'studio-answer-pin')===$pins,'response positions lost');
                $print=stemStudioWorksheetHtml($html);
                // A mixed layout may also have a numeric field below the diagram.
                $writable=count(array_filter($item['parts']??[$item],
                    fn($part)=>in_array($part['type'],['number','string','numfunc'],true)));
                templateCheck(substr_count($print,'studio-answer-pin')===$pins &&
                    substr_count($print,'__________')===$writable && !str_contains($print,'<input'),'printable answer spaces');
            }
        }
    }
}

// These independent submissions probe mathematical equivalence, wrong-cell
// rejection, symbol case, spatial grading and the effect of a different seed.
$byTitle=array_column($input,null,'title');
foreach ([
    ['Angles on parallel lines',['115','65','115','65'],[1,1,0,0]],
    ['Pack a rectangular prism',['60','94'],[1,1]],
    ['Read a position–time graph',['20','4'],[1,1,0]],
    ['Energy on a roller coaster',['600','700'],[1,1]],
    ['A tangent line at x = 2',['3*x*x-2','10','4+10*(x-2)'],[1,1,1]],
    ['Combine two functions',['4*x^2-12*x+10','2*(x^2+1)-3'],[1,1]],
    ['Symbols and ion charges',['mg','Mg²⁺','Cl','Cl-','k','K+'],[0,1,1,1,0,1]],
    ['Metric lengths',['125','1250','0.081','80','2.4','240'],[1,1,0,1,1,1]],
    ['Exactly one club',['21','0.572'],[1,0]],
    ['Compare seasonal rainfall',['545','150','395'],[1,1,1]],
    ['Books on loan',['45','15'],[1,1]],
    ['The missing input and output',['7','17'],[1,1]],
    ['Scale copies of a triangle',['36','24','9','3','3','108'],[1,0,1,1,1,1]],
    ['A product on the complex plane',['-5','-1'],[1,0]],
    ['Reflections around the unit circle',['150','210'],[1,1]],
    ['Accumulation from a rate table',['6','16','6','22','2','12'],[1,1,0,0,1,1]],
    ['Impulse during a bounce',['6','-2','8','-2','3','5','0','-6'],[1,1,0,1,1,1,1,1]],
    ['Density by water displacement',['4','6','1.3'],[1,1,0]],
    ['Allele counts in a population',['36','0','24','24','0','16','60','40'],array_fill(0,8,1)],
    ['A block at rest',['49','5'],[1,1]],
    ['Growth of new ocean floor',['40','60','20'],[1,1,0]],
    ['Carbon stored in a forest',['22','0','-30','1','0','2'],[1,1,1,1,1,1]],
    ['Two energy paths to the fox',['50','50'],[1,0]],
    ['Organ numbers and functions',['3','2','8'],[1,1,0]],
    ['Distance from stellar parallax',['2','6.52','0.2','16.3','10','32.6'],[1,1,1,1,1,1]],
    ['Random assignment in a sleep study',['40','20'],[1,1]],
    // Table choice values are zero-based. Exactly 0.05 mm is a pass.
    ['Check a shaft tolerance',['-0.06','1','0.05','1','-0.02','0'],[1,1,1,0,1,1]],
    // A cost equal to the single-bar price is not a saving.
    ['Compare snack prices',['0.60','0','0.80','1','0.75','0'],[1,1,1,1,1,0]],
    ['Read a line in both directions',['2','-3'],[1,1]],
    ['Add or multiply?',['0','19','1','48','0','4'],[1,1,1,1,0,1]],
    ['Classify triangles by angle',['70','0','53','0','125','2'],[1,1,1,0,1,1]],
    ['Counting real roots',['0','2','36','2','-31','0'],[1,0,1,1,1,1]],
    ['Dot products and angles',['0','1','1','0','-8','2'],array_fill(0,6,1)],
    ['Signs of the derivative',['10','0','-2','1','4','0'],array_fill(0,6,1)],
    ['A removable discontinuity',['3','3'],[0,1]],
    ['Check a prediction model',['-5','0','6','1','0','2'],array_fill(0,6,1)],
    ['From gross pay to take-home pay',['180','153','150','15','15','150'],array_fill(0,6,1)],
    ['Three parallel branches',['3','36','2','24','1','12','6','36'],[1,1,1,1,1,1,1,0]],
    // The second response asks for millimoles, not moles.
    ['Read a titration curve',['25','0.0025'],[1,0]],
    ['Matter in two cell processes',['0','1','1','0','1','0'],array_fill(0,6,1)],
    ['Timing a wave train',['4','8','2.5','10','6','3'],array_fill(0,6,1)],
    ['Energy of a swinging pendulum',['12','4'],[1,1]],
    ['Earthquake arrival times',['5','10','5','15','15','180','60','30'],array_fill(0,8,1)],
    ['Waste kept out of a landfill',['100','30','40','60','80','62.5'],array_fill(0,6,1)],
    ['Blood vessels in two circuits',['1','0','1','1','0','0','0','1'],array_fill(0,8,1)],
    ['Voltage changes in a neuron',['40','10'],[0,1]],
    ['Orbital periods around the Sun',['64','8','729','27','16','4096'],array_fill(0,6,1)],
    ['Elapsed time on a lab clock',['90','1.5','135','2.15','210','3.5'],[1,1,1,0,1,1]],
    ['Reading a Celsius scale',['1','23'],[1,1]],
    ['Investigate insulation',['0','2','1','2'],array_fill(0,4,1)],
    ['Evidence of rearranged particles',['2','4'],[1,1]],
    ['Energy losses in machines',['100','80','100','60','600','75'],array_fill(0,6,1)],
    ['Build from a top view',['7','10'],[1,1]],
] as [$title,$answers,$wanted]) {
    $compiled=stemStudioCompileQuestion($byTitle[$title],true);
    $post=array_combine(array_map(fn($i)=>'qn'.(1000+$i),array_keys($answers)),$answers);
    foreach ($wanted as $part=>$expected) {
        templateCheck(templateScore($compiled,7,$post,$part)===(float)$expected,"part $part score");
    }
}
foreach ([
    ['Design a garden bed','0,4,6,0',1],['An L-shaped floor plan','3,7,8,13,13,3',1/3],
    ['Find the intercepts','6,0;0,3',0.5],['A symmetric roof truss','4,5',0.5],
    ['Mark the nucleus','50,50',1],['Mark the nucleus','11,50',0],
    ['Find the first trough','43,71',1],['Find the first trough','86,71',0],
    ['Read the liquid level','83,39',1],['Read the liquid level','83,28',0],
    ['Shaded rectangles under a parabola','3.75',1],
    ['Study hours and high scores','3',1],
    ['A change in fixed costs','600',1],['A change in fixed costs','500',0],
    ['A model lunar month','21',1],
    ['Regroup a hundred','14',1],['Sum beyond the plotted terms','230',1],
    ['Area inside an ellipse','15',1],['Scores at or above 80','25',1],
    ['Principal in the first two payments','1576.75',1],
    ['Time spent in interphase','23',1],['Length of a river on a map','3800',1],
    ['Cool and wet months','5',1],['Giants in a star sample','37.5',1],
    ['Forming aluminum oxide','Al + O2 -> Al2O3',0],
    ['Forming aluminum oxide','8Al + 6O2 -> 4Al2O3',0],
    ['Forming aluminum oxide','4Al + 3O₂ → 2Al₂O₃',1],
] as [$title,$answer,$expected]) {
    $compiled=stemStudioCompileQuestion($byTitle[$title],true);
    $actual=templateScore($compiled,7,['qn0'=>$answer]);
    templateCheck(abs($actual-$expected)<0.001,"activity or equation score ($actual)");
}
$title='A quarter of the tickets';
$compiled=stemStudioCompileQuestion($byTitle[$title],true);
$seen=[];
foreach (range(1,32) as $seed) {
    $student=stemStudioRender($DBH,$compiled,$seed,true,false);
    templateCheck(preg_match('/of its (\d+) tickets/',$student['html'],$m)===1,'missing randomized input');
    $seen[$m[1]]=true;
    templateCheck(templateScore($compiled,$seed,['qn0'=>(string)($m[1]*3/4)])===1.0,'mismatched variant key');
}
templateCheck(count($seen)===4,'not all four versions were exercised');
if ($full) {
    // Check exact quantities independently of the saved keys. The ordinary
    // relative tolerance would, for instance, award fractional protons.
    foreach ([
        'Rate of change'=>(11-3)/(6-2),'Sequences'=>4+7*3,'Quadratic roots'=>4,
        'Sample mean'=>(3+7+10+12)/4,'Probability'=>3/6,'Equivalent fractions'=>3*20/4,
        'Ohm’s law'=>12/4,'Energy transfer'=>4000/10,'Electron shells'=>6-2,'Atomic number'=>17,
        'Area of a rectangle'=>10*6,'Cylinder volume'=>3**2*4,'Surface area of a sphere'=>4*3**2,
        'Complex numbers'=>3*4+2,'Median'=>(9+11)/2,'Conditional probability'=>12/20,'Limits'=>3+3
    ] as $title=>$answer) {
        $compiled=stemStudioCompileQuestion($byTitle[$title],true);
        templateCheck(templateScore($compiled,7,['qn0'=>number_format($answer,3,'.','')])===1.0,
            'Equivalent decimal lost credit');
        foreach ([0.999,1.001] as $factor)
            templateCheck(templateScore($compiled,7,['qn0'=>(string)($answer*$factor)])===0.0,
                'A nearby value earned full credit');
    }
    $title='Systems of equations';
    $system=stemStudioCompileQuestion($byTitle[$title],true);
    foreach (['2.002','5.005'] as $i=>$wrong) {
        $post=['qn1000'=>'2','qn1001'=>'5'];
        $post['qn'.(1000+$i)]=$wrong;
        templateCheck(templateScore($system,7,$post,$i)===0.0,'A nearby coordinate must be incorrect');
        templateCheck(templateScore($system,7,$post,1-$i)===1.0,'The correct coordinate lost credit');
    }
    $title='Complete a Punnett square';
    $square=stemStudioCompileQuestion($byTitle[$title],true);
    foreach ([['TT'],['Tt','tT'],['Tt','tT'],['tt']] as $part=>$valid) {
        foreach (['TT','tt','Tt','tT'] as $answer) {
            $score=templateScore($square,7,['qn'.(1000+$part)=>$answer],$part);
            templateCheck($score===(in_array($answer,$valid,true)?1.0:0.0),"allele order and case in cell $part");
        }
    }
    foreach ([
        ['Phase changes','fusion',1],['Phase changes','freezing',0],
        ['Rock cycle','igneous rock',1],['Rock cycle','sedimentary rock',0],
        ['Cell division','mitotic division',1],['Cell division','mitotic nuclear division',1],['Cell division','meiosis',0],
        ['Circulation','left ventricular chamber',1],['Circulation','LV',1],['Circulation','right ventricle',0],
        ['Energy transfer','400.5',0],['Atomic number','17.01',0],
        ['Read a metric ruler','4.38',1],['Read a metric ruler','4.5',0],
        ['Read a meniscus','43.5',1],['Read a meniscus','44.5',0],
        ['Gas collection','43.5',1],['Gas collection','44.5',0],
        ['Read a thermometer','23.3',1],['Read a thermometer','24.1',0],
        ['Read a spring scale','3.5',1],['Read a spring scale','3.6',0],
        ['Carrying capacity','999',0],['Right triangle','5.34',0],
    ] as [$title,$answer,$expected]) {
        $compiled=stemStudioCompileQuestion($byTitle[$title],true);
        templateCheck(templateScore($compiled,7,['qn0'=>$answer])===(float)$expected,"unexpected score for $answer");
    }
    $title='Line graph of plant growth';
    $graph=stemStudioCompileQuestion($byTitle[$title],true);
    templateCheck(templateScore($graph,7,['qn0'=>'0,4;1,6;2,8;3,8'])===1.0,'correct weekly heights');
    $wrong=templateScore($graph,7,['qn0'=>'0,4;1,6;2,8;3,10']);
    templateCheck(abs($wrong-2/3)<0.001,'the fixed starting point should earn no credit');
}
echo count($input)." templates, $typed typed or interactive scores, $options shuffled scores, $drawings drawings, $versions randomized versions, $checks checks passed\n";
