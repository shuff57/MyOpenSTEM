<?php
// Synthetic worksheet traces only. Exercise the native shuffled selectors and
// the teacher's trial scorer with the same answers a student can actually see.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function choiceCheck(bool $condition,string $message): void {
    global $checks;
    ++$checks;
    if (!$condition) throw new RuntimeException($message);
}

function choiceKind(array $values,array $marked=[]): array {
    return ['Mc'=>['answers'=>array_map(static fn($value)=>['text'=>$value,'correct'=>in_array($value,$marked,true)],$values)]];
}

function choiceDraft(string $prompt,array $values,$key,array $marked=[],?array $old=null): array {
    $kind=choiceKind($values,$marked);
    $q=($old??stemStudioConvertKind($prompt,$kind,1))+['title'=>'1','points'=>1,'worksheetImport'=>true,'sourcePage'=>1];
    if ($key!==null) $q['referenceKey']=$key;
    $trace=['pages'=>[['questions'=>[['kind'=>$kind]]]]];
    $draft=['questions'=>[$q]];
    stemStudioRestoreChoices($draft,$trace);
    $q=$draft['questions'][0];
    stemStudioUpdateVerification($q);
    return $q;
}

function visibleChoices(array $q): array {
    global $DBH;
    $q['approved']=true;
    $render=stemStudioRender($DBH,stemStudioCompileQuestion($q,true),7,true,false);
    preg_match_all('~<label for="qn0-([0-9]+)">(.*?)</label>~s',$render['html'],$matches);
    return array_combine($matches[2],$matches[1]);
}

// Keep the extra radio fields distinct from an old select-all layout.
// Exercise both the native conversion and a page-audited inventory.
foreach ([5,6,7] as $size) {
    $values=array_slice(['red','gold','teal','green','blue','yellow','purple'],0,$size);
    $choice=end($values);
    $q=choiceDraft('Which color is marked?',$values,null,[$choice]);
    $lines=['Which color is marked?'];
    foreach ($values as $i=>$value) $lines[]=chr(97+$i).'. '.$value;
    $inventory=['type'=>'essay','title'=>'Page 1 · 1','worksheetImport'=>true,'points'=>1,
        'sourcePage'=>1,'prompt'=>implode("\n",$lines),'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64)],
        'responseLayout'=>['fields'=>[['kind'=>'label','box'=>[]]],'owner'=>0,'figureBox'=>[]]];
    $fromPage=$inventory;
    choiceCheck(stemStudioInventoryChoices($fromPage,$choice),'Could not restore a longer printed list');
    $sorted=$values;
    sort($sorted,SORT_STRING);
    foreach ([$q,$fromPage,choiceDraft('Which color is marked?',$values,$choice)] as $card) {
        choiceCheck($card['type']==='choices' && $card['choiceSlots']===$size-1 &&
            stemStudioBlindProblem($card,0)['options']===$sorted,'The independent grader lost an option');
        $visible=visibleChoices($card);
        choiceCheck(count($visible)===$size && !array_diff($values,array_keys($visible)),'Missing radio option');
        foreach ($visible as $option=>$position)
            choiceCheck(stemStudioTrial($DBH,$card,['qn0'=>$position],true)['parts'][0]['credit']==(int)($choice===$option),
                'Shuffled radio option has the wrong score');
        unset($card['choiceSlots']);
        choiceCheck(!stemStudioChoiceOptions($card),'Activated an unmarked extra distractor');
    }
    $bad=$inventory;
    $bad['prompt']=str_replace('d. green','e. green',$bad['prompt']);
    choiceCheck(!stemStudioInventoryChoices($bad,$choice),'A missing position was accepted');
    $bad=$inventory;
    $bad['prompt']=str_replace('e. blue','e. all of the above',$bad['prompt']);
    choiceCheck(!stemStudioInventoryChoices($bad,'red'),'A dependent option can change after shuffling');
}

// A question about its own printed picture keeps its choices, whether the
// figure is a crop or was redrawn. Work, drawing, a disputed picture and
// lists with several answers stay with the teacher.
$cropId='studio-'.str_repeat('b',64);
$crop=['id'=>$cropId,'alt'=>'Worksheet figure'];
$redrawn=['id'=>'studio-'.str_repeat('c',64),'alt'=>'Redrawn','source'=>'geometry-diagram','params'=>['diagram'=>'{}'],'originalCrop'=>$crop];
$pictured=static fn(string $stem,array $values,array $figure,string $kind='label'): array => ['type'=>'essay','title'=>'Page 1 · 1',
    'worksheetImport'=>true,'points'=>1,'sourcePage'=>1,'diagram'=>$figure,
    'prompt'=>$stem."\n".implode("\n",array_map(static fn($v,$i)=>'('.chr(97+$i).') '.$v,$values,array_keys($values))),
    'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64)],
    'responseLayout'=>['fields'=>[['kind'=>$kind,'box'=>[]]],'owner'=>0,'figureBox'=>[100,100,400,300]]];
$rays=['alpha particle','beta particle','positron','gamma ray'];
$speeds=['0.5 m/s','2 m/s','4 m/s','8 m/s'];
foreach ([['The particle shown leaves the nucleus. What is it?',$rays,$crop,'label'],['Use the dot plots. Which value changes most?',$rays,$crop,'label'],
    ['Use the scale in this drawing. What happens to the area?',$rays,$redrawn,'label'],['Which city is marked on the map?',$rays,$crop,'label'],
    ['Read the graph. What is the speed at 4 s?',$speeds,$crop,'value'],['Read the graph. What is the speed at 4 s?',$speeds,$redrawn,'value']] as [$stem,$values,$figure,$kind]) {
    $q=$pictured($stem,$values,$figure,$kind);
    choiceCheck(stemStudioInventoryChoices($q,$values[1]) && $q['type']==='choices' && $q['correct']===$values[1] && $q['prompt']===$stem &&
        $q['diagram']===$figure && empty($q['approved']) && empty($q['answerVerified']),'Picture question lost its choices '.$stem);
    choiceCheck(stemStudioPrintedChoiceFigure($q) && stemStudioProposedKey($q)===$values[1] && count(stemStudioChoiceOptions($q))===4,'Picture choice cannot be checked '.$stem);
    unset($q['diagram']);
    foreach (visibleChoices($q) as $option=>$position)
        choiceCheck(stemStudioTrial($DBH,$q,['qn0'=>$position],true)['parts'][0]['credit']==(int)($option===$values[1]),'Wrong picture choice score '.$option);
}
$asked='The particle shown leaves the nucleus. What is it?';
foreach ([['What is it?',$rays,$crop,'label','beta particle'],['Draw the particle shown. What is it?',$rays,$crop,'label','beta particle'],
    ['Show your work. What is the speed on the graph?',$speeds,$crop,'value','2 m/s'],['Select all that apply to the diagram.',$rays,$crop,'label','beta particle'],
    ['Explain which particle is shown.',$rays,$crop,'label','beta particle'],[$asked,$rays,$crop,'label','(b)'],[$asked,$rays,$crop,'label','neutron'],
    [$asked,[...array_slice($rays,0,3),'all of the above'],$crop,'label','beta particle'],['Read the graph. What is the speed?',['0.5 m/s','2 km/h','4 m/s','8 m/s'],$crop,'value','4 m/s'],
    ['Read the graph. Estimate the speed.',$speeds,$crop,'value','2 m/s'],[$asked,$rays,['originalCrop'=>null]+$redrawn,'label','beta particle'],
    [$asked,$rays,['params'=>['diagram'=>'{}','show_answers'=>false]]+$redrawn,'label','beta particle'],[$asked,$rays,['source'=>'circuit']+$redrawn,'label','beta particle']] as [$stem,$values,$figure,$kind,$key]) {
    $q=$pictured($stem,$values,$figure,$kind);
    $before=$q;
    choiceCheck(!stemStudioInventoryChoices($q,$key) && $q===$before,'Unsafe picture choice accepted '.$stem.' '.$key);
}
foreach (['sourceWarning'=>'Check the crop.','sourceCheck'=>null,'missingImage'=>true,'approved'=>true] as $field=>$value) {
    $q=[$field=>$value]+$pictured($asked,$rays,$crop);
    choiceCheck(!stemStudioInventoryChoices($q,'beta particle'),'Used an unchecked picture '.$field);
}

// Numbered, circled and lettered lists are the same task. Positions are
// never evidence for a key, and only the content of an option is shown.
$labels=['(1)'=>['(1) ','(2) ','(3) ','(4) '],'Ⓐ'=>['Ⓐ ','Ⓑ ','Ⓒ ','Ⓓ '],'①'=>['①','②','③','④'],'ⓐ'=>['ⓐ ','ⓑ ','ⓒ ','ⓓ '],
    'A.'=>['A. ','B. ','C. ','D. '],'(a)'=>['(a) ','(b) ','(c) ','(d) '],'boxes'=>['a. ☐ ','b. ☐ ','c. ☐ ','d. ☐ ']];
$listed=static fn(string $stem,array $values,string $style='(1)',string $kind='value',string $glue="\n"): array => ['type'=>'essay',
    'title'=>'Page 1 · 8','worksheetImport'=>true,'points'=>1,'sourcePage'=>1,
    'prompt'=>$stem."\n".implode($glue,array_map(static fn($v,$i)=>$labels[$style][$i].$v,$values,array_keys($values))),
    'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64)],
    'responseLayout'=>['fields'=>[['kind'=>$kind,'box'=>[]]],'owner'=>0,'figureBox'=>[]]];
$force=['0.5 N','2 N','10. N','1,000 N'];
$cases=[['Which quantity is a scalar?',['force','work','impulse','velocity']],['The net force acting on the crate is',$force],
    ['What is the vertex of the graph?',['(2, −5)','(4, −9)','(−2, −5)','(−4, −9)']],['Which equation is always true?',['sin A = 1/2','cos A = 1/3','tan A = 2','sin B = 1/5']],
    ['How far does it fall? [Neglect air resistance.]',['15 m','29 m','44 m','88 m']],['At which point is the field strongest?',['P','Q','R','S']],
    ['About how long did the trip take?',['0.9 hour','1.2 hours','2.6 hours','4.7 hours']],['Mutations are most likely when',['fewer than 9 live','below 300 live there','many live there','none live there']],
    ['As the block slides down at constant speed, there is an increase in its',['inertia','internal energy','momentum','weight']]];
foreach (array_keys($labels) as $style) foreach ($cases as [$stem,$values]) foreach (['value','label'] as $kind) {
    $q=$listed($stem,$values,$style,$kind);
    choiceCheck(stemStudioInventoryChoices($q,$values[1]) && $q['type']==='choices' && $q['correct']===$values[1] && $q['prompt']===$stem &&
        empty($q['answerVerified']) && empty($q['approved']),"Lost the choices of $stem $style $kind");
    $sorted=$values;
    sort($sorted,SORT_STRING);
    choiceCheck(stemStudioChoiceOptions($q)===$sorted,"An option changed for $stem $style");
}
foreach ($cases as [$stem,$values]) {
    $q=$listed($stem,$values);
    stemStudioInventoryChoices($q,$values[1]);
    $visible=visibleChoices($q);
    choiceCheck(count($visible)===4,'Missing numbered option '.$stem);
    foreach ($visible as $option=>$position)
        choiceCheck(stemStudioTrial($DBH,$q,['qn0'=>$position],true)['parts'][0]['credit']==(int)((string)$option===$values[1]),'Wrong numbered choice score '.$option);
}
foreach (['(1)'=>' ','Ⓐ'=>' ','A.'=>'    '] as $style=>$glue) {
    $q=$listed('What is the class width?',['5','10','20','50'],$style,'label',$glue);
    choiceCheck(stemStudioInventoryChoices($q,'10') && $q['wrong3']==='50','Lost a list printed on one line '.$style);
}
foreach ([['Find the class width of the data. What is it?',['A','B','C','D'],'B'],['How many are there?',['1','2','3','4'],'3']] as [$stem,$values,$key]) {
    $q=$listed($stem,$values);
    choiceCheck(stemStudioInventoryChoices($q,$key) && $q['correct']===$key,'A label equal to its own content is safe '.$key);
}
// A digit can name a position. References, drawings, work, several answers,
// broken lists and lists of tasks all stay with the teacher.
$which='Which quantity is a scalar?';$words=['force','work','impulse','velocity'];
foreach ([[$which,$words,'2'],[$which,$words,'(2)'],[$which,$words,'choice 2'],[$which,$words,'mass'],
    ['How many are there?',['2','4','1','3'],'4'],['How many are there?',['2','4','1','3'],'(3)'],
    ['Which are prime?',['2','3','4','1 and 2'],'1 and 2'],['Which are prime?',['2','3','4','both (1) and (2)'],'2'],
    ['Which are prime?',['2','3','4','1, 2 only'],'2'],['Which is true?',['all of the above','work is a scalar','force is a scalar','none'],'none'],
    ['Which is true?',['choice 2 is false','work is a scalar','force is a scalar','none'],'none'],
    ['Select two correct answers. Which are scalars?',$words,'work'],['Explain your choice. '.$which,$words,'work'],['Show your work. '.$which,$words,'work'],
    ['Estimate the force.',$force,'2 N'],['Find the mean of each data set.',$force,'2 N'],['Practice set B',$force,'2 N'],
    ['What is the length?',['1 m','100 cm','2 m','3 m'],'1 m'],['What is the speed?',['1 m/s','2 km/h','3 m/s','4 m/s'],'1 m/s'],
    ['What is the value?',['0.5','0.50','2','3'],'0.5']] as [$stem,$values,$key]) {
    $q=$before=$listed($stem,$values);
    choiceCheck(!stemStudioInventoryChoices($q,$key) && $q===$before,"Unsafe numbered choice accepted $stem $key");
}
foreach (['(3)'=>'(4)','(1)'=>'(2)','(4) velocity'=>'(4)','(2) work'=>'Ⓑ work','(2) '=>'2. ','(1) force'=>"(1) first\n(2) second\n(1) force"] as $a=>$b) {
    $q=$listed($which,$words);
    $q['prompt']=str_replace($a,$b,$q['prompt']);
    choiceCheck(!stemStudioInventoryChoices($q,'velocity') && !stemStudioInventoryChoices($q,'impulse'),'A broken numbered list was accepted '.$b);
}
foreach (["1. force\n2. work\n3. impulse\n4. velocity","1) force\n2) work\n3) impulse\n4) velocity"] as $tasks) {
    $q=['prompt'=>$which."\n".$tasks]+$listed($which,$words);
    choiceCheck(!stemStudioInventoryChoices($q,'work'),'A numbered list of tasks became options');
}
foreach (['Which graph best represents the motion?','Which cross section best represents convection?'] as $stem) {
    $q=['prompt'=>str_replace('(a) ','(1) ',$stem."\n(1) rising line\n(2) falling line\n(3) flat line\n(4) curved line")]+$pictured($stem,$rays,$crop,'value');
    choiceCheck(!stemStudioInventoryChoices($q,'flat line'),'Drawn alternatives were shuffled '.$stem);
}
foreach (['Triangle ABC below has legs of 6 and 8. What is its area?','Line segment QR is graphed on this coordinate plane. How long is it?'] as $stem) {
    $q=$pictured($stem,['24','48','14','10'],$redrawn,'value');
    choiceCheck(stemStudioInventoryChoices($q,'24') && $q['type']==='choices','Lost a choice about its own drawing '.$stem);
}
foreach (['The lake was below the freezing point. What happened?','It rose above 20 degrees. What happened?'] as $stem) {
    $q=$pictured($stem,$rays,$crop);
    choiceCheck(!stemStudioInventoryChoices($q,'beta particle'),'An unrelated picture was used '.$stem);
}
// An unresolved list is never a blank for typing its position or wording.
foreach (['(1)','Ⓐ'] as $style) {
    $q=$listed('Select two. '.$which,$words,$style,'label');
    stemStudioApplyInventoryResponse($q,'label','work');
    choiceCheck($q['type']==='essay' && !isset($q['blankanswer']) && !empty($q['sourceWarning']),'An unresolved list became a typed blank '.$style);
}
// PDF line data on an unchanged crop is not an edited picture.
$q=$pictured($asked,$rays,['pdfObjects'=>['version'=>1]]+$crop);
choiceCheck(stemStudioInventoryChoices($q,$rays[1]) && stemStudioPrintedChoiceFigure($q),'Lost a choice beside a PDF drawing');
$q=$pictured($asked,$rays,['edited'=>true]+$crop);
choiceCheck(!stemStudioInventoryChoices($q,$rays[1]),'Used an edited picture');
// A reason can use another option as an ordinary word. The independent
// selection and the last words of the reason still have to be this option.
$scalar=['type'=>'choices','prompt'=>$which,'correct'=>'work','wrong1'=>'force','wrong2'=>'impulse','wrong3'=>'velocity'];
$crate=['type'=>'choices','prompt'=>'As the crate slides at constant speed, there is an increase in its','correct'=>'internal energy',
    'wrong1'=>'inertia','wrong2'=>'momentum','wrong3'=>'gravitational potential energy'];
foreach ([[$scalar,'work','Work is the dot product of force and displacement, so it has magnitude only: work'],
    [$crate,'internal energy','Friction turns the lost gravitational potential energy into heat, raising its internal energy.']] as [$q,$solved,$reason])
    choiceCheck(!stemStudioChoiceNeedsReview($q,$solved,$reason),'Held an agreed choice '.$reason);
foreach ([[$scalar,'force','Work is the dot product of force and displacement: work'],[$scalar,'work','Work needs a direction, so the scalar is force'],
    [$scalar,'work','Force has magnitude only: force'],[$scalar,'work','Force has magnitude only, so work'],[$scalar,'work','It has magnitude only, so it is force: work'],
   [$scalar,'work','Work or force has magnitude only: work'],[$scalar,'work','Force might be a scalar like work'],
    [$scalar,'work','The answer is force, and some say work'],[$scalar,'work','Force is a scalar and so is work'],[$scalar,'work','Velocity has no direction, unlike work'],
    [$crate,'internal energy','The momentum rises, which is not internal energy.'],[$crate,'internal energy','Height falls, so it gains momentum and internal energy.'],
    [$crate,'momentum','Friction turns gravitational potential energy into internal energy.']] as [$q,$solved,$reason])
    choiceCheck(stemStudioChoiceNeedsReview($q,$solved,$reason),'Accepted a disputed choice '.$solved.' '.$reason);
// A clean report can say that nothing is missing. A real fault still counts.
$page=['matches'=>true,'clean'=>true,'supported'=>true];
foreach (['The figure and all four options match. No labels are missing or added, and there are no hints.','Both blanks match the page. No information is lost or added.',
    'The stem matches the page and no words are missing.'] as $text)
    choiceCheck(stemStudioSourcePass($page+['evidence'=>$text]),'Rejected a clean page report '.$text);
foreach (['The stem matches the page but the axis labels are missing.','No, labels are missing from the figure on the page.','No labels are added but the scale labels are missing.',
    'No. The labels are missing from this crop.','No labels are missing, but the graph does not match the page.','The wording is close. No information is available to check it.'] as $text)
    choiceCheck(!stemStudioSourcePass($page+['evidence'=>$text]),'Accepted a faulty page report '.$text);

$wrapped="the distance between two\n  adjacent points";
$plain="the distance between two adjacent points";
$list=['the total area',$wrapped,'the length of the diagonal'];
foreach ([$plain,$wrapped] as $key) {
    $q=choiceDraft('What quantity is marked?',$list,$key);
    choiceCheck($q['type']==='choices' && $q['correct']===$plain && $q['wrong1']===$list[0] &&
        $q['wrong2']===$list[2] && !str_contains($q['prompt'],'distance'),'A wrapped option was split or lost');
    $choices=visibleChoices($q);
    choiceCheck(count($choices)===3 && isset($choices[$plain]) &&
        stemStudioTrial($DBH,$q,['qn0'=>$choices[$plain]],true)['parts'][0]['credit']==1,'Wrapped choice did not score');
}
choiceCheck(choiceDraft('Which fits?',[$plain,$wrapped,'the mean'],$plain)['type']==='essay',
    'Collapsed duplicate options must stay in review');
foreach (["4 +\n2","line one\n\nline two","distance in\n5 meters","first statement.\nsecond statement",
    "total for each\nA) choice","x\ny"] as $literal)
    choiceCheck(stemStudioUnwrapOption($literal)===$literal,'Joined distinct lines in '.$literal);

$numbers=['0','1','2','4'];
foreach (['0, 2, 4','2; 0; 4','2 and 4 and 0',' 0, 2, and 4 '] as $key) {
    $q=choiceDraft('Select all even numbers.',$numbers,$key);
    choiceCheck($q['type']==='multans' && $q['correct']==='0' && $q['correct2']==='2' &&
        $q['correct3']==='4' && $q['wrong1']==='1' && !isset($q['wrong2']),"Incorrect mapping of $key");
    choiceCheck(stemStudioBlindProblem($q,0)['options']===$numbers && stemStudioProposedKey($q)==='All of: 0, 2, 4',
        "Independent verification lost a zero in $key");
    $choices=visibleChoices($q);
    choiceCheck(count($choices)===4 && isset($choices[0]),'Missing zero in the student preview');
    foreach ([[[0,2,4],1],[[2,4],0],[[0,1,2,4],0],[[0],0]] as [$picked,$credit]) {
        $posted=array_map(static fn($value)=>$choices[$value],$picked);
        $trial=stemStudioTrial($DBH,$q,['qn0'=>$posted],true);
        choiceCheck($trial['parts'][0]['credit']===$credit || $trial['parts'][0]['credit']===(float)$credit,
            "Native trial used an incorrect answer for $key");
    }
}
foreach (['0',0] as $key) {
    $q=choiceDraft('Which number is neither positive nor negative?',$numbers,$key);
    choiceCheck($q['type']==='choices' && $q['correct']==='0','A single zero must still be a key');
    choiceCheck(stemStudioBlindProblem($q,0)['options']===$numbers && stemStudioProposedKey($q)==='0',
        'Independent verification lost a single zero');
    $choices=visibleChoices($q);
    choiceCheck(stemStudioTrial($DBH,$q,['qn0'=>$choices[0]],true)['parts'][0]['credit']==1,'Selecting zero should earn credit');
}
$q=choiceDraft('Select all positive even numbers.',$numbers,'2,4');
choiceCheck($q['type']==='multans' && $q['wrong1']==='0','Zero must also remain available as a distractor');
choiceCheck(stemStudioBlindProblem($q,0)['options']===$numbers && stemStudioProposedKey($q)==='All of: 2, 4',
    'The blind verifier must see the zero distractor');
$trace=['pages'=>[['page'=>1,'items'=>[['label'=>'1','question_index'=>0,'status'=>'saved','figure'=>'none']],'questions'=>[[]]]]];
$q['title']='Page 1 · 1';
$q['sourceWarning']='No answer was supplied. Verify the prompt and add a key or use manual grading.';
$review=stemStudioSourceGroups([$q],$trace)[1][0]??[];
choiceCheck(($review['options']??null)===$numbers && ($review['selectAll']??null)===true &&
    !isset($review['teacherReference']),'The source reviewer must see all options without the answer key');
$single=['type'=>'choices','prompt'=>'Choose one.','correct'=>'2','wrong1'=>'4'];
foreach (['correct2','correct3','correct4','correct5','correct6','wrong4','wrong5','wrong6'] as $extra) {
    foreach (['0','5'] as $value) {
        $q=$single+[$extra=>$value];
        choiceCheck(stemStudioBlindProblem($q,0)['options']===[] && stemStudioProposedKey($q)===null,
            "An option the native grader omits was included in a single-choice check ($extra)");
    }
}
foreach (['   ','2',false,0] as $value) {
    choiceCheck(stemStudioProposedKey($single+['wrong2'=>$value])===null,'Malformed or duplicate option was accepted');
}
choiceCheck(stemStudioProposedKey($single+['correct2'=>'','wrong2'=>'0'])==='2',
    'An unused editor field should not block a valid zero distractor');
foreach (['0, 2, 0','0, 2, 4, 7'] as $key) {
    $q=choiceDraft('Select all even numbers.',$numbers,$key);
    choiceCheck($q['type']==='essay' && $q['referenceKey']===$key,'A duplicate or unknown key must stay unresolved');
}

foreach (['A and C','A & C only','Both A & C','Either A or C','A, B and C','A, B, and C',
    'All of the above','None of the above.','All the above','None of the above is correct'] as $relative) {
    $values=['2','4','5',$relative];
    foreach ([[],[$relative],['2','5']] as $marked) {
        $q=choiceDraft('Which are prime?',$values,$marked?null:$relative,$marked);
        $expected=$marked?implode(', ',$marked):$relative;
        choiceCheck($q['type']==='essay' && $q['referenceKey']===$expected,"Wrong written key for $relative");
        choiceCheck($q['prompt']==="Which are prime?\nA. 2\nB. 4\nC. 5\nD. ".$relative,
            "Original option order was lost for $relative");
        choiceCheck(!$q['verified'] && str_contains($q['sourceWarning'],'printed order') &&
            substr_count($q['sourceWarning'],'written response')===1,"Missing teacher warning for $relative");
        $held=false;
        try { stemStudioCompileQuestion($q,true); } catch (InvalidArgumentException $error) {
            $held=str_contains($error->getMessage(),'approve');
        }
        choiceCheck($held,"Unreviewed $relative was assignable");
    }
    $older=['type'=>'choices','prompt'=>'Which are prime?','correct'=>$relative,'wrong1'=>'2','wrong2'=>'4','wrong3'=>'5'];
    choiceCheck(stemStudioProposedKey($older)===null && stemStudioBlindProblem($older,0)['options']===[],
        "Do not verify an older shuffled selector with $relative");
}
$letters=['(A) 2','b) 4','C. 5','D) A and C'];
$q=choiceDraft('Which are prime?',$letters,'Teacher reference only');
choiceCheck($q['prompt']==="Which are prime?\n".implode("\n",$letters),'Existing printed labels must not be duplicated');
$q['approved']=true;
foreach ([7,33,123] as $seed) {
    $render=stemStudioRender($DBH,stemStudioCompileQuestion($q,true),$seed,true,false);
    $visible=trim(strip_tags($render['html']));
    choiceCheck(str_contains($visible,implode("\n",$letters)) && !str_contains($visible,'Teacher reference only') &&
        str_contains($render['html'],'<textarea') && !str_contains($render['html'],'type=radio'),
        'Written choices changed order, became a selector or exposed the key');
}
choiceCheck(stemStudioTrial($DBH,$q,['qn0'=>'D'],true)['parts'][0]['credit']===null,
    'Position-dependent answers require a teacher to grade them');
foreach (['All of the above','None of the above'] as $relative) {
    $q=choiceDraft('Select all even numbers.',['0','2','3',$relative],'0,2');
    choiceCheck($q['type']==='essay' && $q['referenceKey']==='0,2','Multi-select must also retain relative options');
}

$old=['type'=>'number','prompt'=>"Which?\n0\n1\n2\nA and C",'number'=>'0','sourceWarning'=>'Check the context.'];
$q=choiceDraft('Which?',['0','1','2','A and C'],null,[],$old);
choiceCheck($q['type']==='essay' && $q['referenceKey']==='0' && !isset($q['number']) &&
    str_starts_with($q['sourceWarning'],'Check the context.') && str_contains($q['prompt'],'A. 0'),
    'Preserve the numeric suggestion and other teacher warnings in an older draft');
$old=$q;
$q=choiceDraft('Which?',['0','1','2','A and C'],null,[],$old);
choiceCheck($q===$old,'A repeated restoration must not duplicate labels or warnings');

$parts=[['stem'=>'Which are prime?','kind'=>choiceKind(['2','4','5','A and C'],['A and C'])],
    ['stem'=>'How many even primes are there?','kind'=>['Short'=>['sample'=>'1']]]];
$q=stemStudioConvertKind('Classify these numbers.',['Multipart'=>['parts'=>$parts]],2);
choiceCheck($q['type']==='multipart' && $q['parts'][0]['type']==='essay' && $q['parts'][1]['type']==='number'
    && str_contains($q['sourceWarning'],'printed order'),'Warning must reach the multipart review card');

foreach (['vitamins A and C','both vitamins A and C','vitamins both A and C','Reagents A and B',
    'C and O','H and Cl','Alice and Charlie','X and Y','A and C react','All of the above-ground leaves',
    'Protons and neutrons','Both the same'] as $literal) {
    foreach ([[],[$literal]] as $marked) {
        $q=choiceDraft('Which label describes the sample?',['One','Two','Three',$literal],$marked?null:$literal,$marked);
        choiceCheck($q['type']==='choices' && $q['correct']===$literal,"Misclassified ordinary content $literal");
    }
}
$q=choiceDraft('Which diagram labels identify the anthers?',['A','B','C','A and C'],'A and C');
choiceCheck($q['type']==='choices','Diagram labels are independent of the positions of the choices');
foreach ([['C and O','B and C','Na and Cl','H and O'],['A and D','C and D','B and E','A and C'],
    ['A and B','C and D','E and F','G and H']] as $pairs) {
    $q=choiceDraft('Which pair belongs together?',$pairs,$pairs[1]);
    choiceCheck($q['type']==='choices' && stemStudioProposedKey($q)===$pairs[1],
        'Do not mistake a list of paired symbols for option references');
}
// A two-column source can be transcribed as one physical line per row.
$section="3.4 Exploring distributions\nExplain and apply the model\nUse the same units for both variables.";
$ask='Which statement is false? Circle one answer.';
$rows="A) The curve is symmetric. B) The area is one.\nC) The spread is positive. D) The curve is skewed.";
$printed=static fn(string $text,string $kind='label')=>[
    'type'=>'essay','title'=>'Page 2 · 8.','prompt'=>$text,'points'=>1,'worksheetImport'=>true,'sourcePage'=>2,
    'responseLayout'=>['fields'=>[['kind'=>$kind,'box'=>[]]],'owner'=>0,'figureBox'=>[]]];
$receipt=['sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('b',64)]];
$correct='The curve is skewed.';
$q=$printed("$section\n$ask\n$rows");
$old=$q;
$draft=['questions'=>[$q]];
[$batches,$schema]=stemStudioWriterPlan($draft,false);
$request=stemStudioWriterRequest([$q],$batches[0],$schema);
$entry=$request[1]['questions'][0];
choiceCheck($entry['prompt']===$q['prompt'] && $entry['response']['format']===['singleChoice'=>true] &&
    str_contains($request[0],'For singleChoice') && !isset($entry['answer']) &&
    substr_count(json_encode($entry),$correct)===1,'The writer inherited a work request or received a proposed answer');
foreach (["Explain why.\n$ask\n$rows","$ask\n".str_replace(' D)',' A)',$rows)] as $unsafe) {
    $held=$printed($unsafe);
    $draft=['questions'=>[$held]];
    [$batches,$schema]=stemStudioWriterPlan($draft,false);
    $request=stemStudioWriterRequest([$held],$batches[0],$schema);
    choiceCheck(!str_contains($request[0],'For singleChoice') &&
        empty($request[1]['questions'][0]['response']['format']['singleChoice']),'Forced a selection on an unsafe task');
}
choiceCheck(!stemStudioInventoryChoices($q,$correct) && $q===$old,'Used the options before a page check');
$q+=$receipt;
stemStudioApplyInventoryResponse($q,'essay',$correct);
choiceCheck($q['type']==='choices' && $q['correct']===$correct && $q['prompt']==="$section\n$ask" &&
    empty($q['verified']) && empty($q['approved']),'A section heading displaced a selector or confirmed its answer');
$visible=visibleChoices($q);
choiceCheck(count($visible)===4 && isset($visible[$correct],$visible['The area is one.'],
    $visible['The curve is symmetric.'],$visible['The spread is positive.']),'Lost printed text in the native selector');
foreach (["(a) Red   (b) Green\n(c) Blue   (d) Orange","A. Red B. Green\nC. Blue D. Orange",
    "(1) Red (2) Green\n(3) Blue (4) Orange","Ⓐ Red Ⓑ Green\nⒸ Blue Ⓓ Orange",
    "①Red ②Green\n③Blue ④Orange","ⓐRed ⓑGreen\nⓒBlue ⓓOrange"] as $columns) {
    $q=$printed("Which color is marked?\n$columns")+$receipt;
    choiceCheck(stemStudioInventoryChoices($q,'Green') && $q['correct']==='Green','A complete row pair was missed');
}
foreach ([
    [$ask,str_replace(' B)',' C)',$rows)],[$ask,str_replace('C)','B)',$rows)],
    [$ask,str_replace(' D)',' d)',$rows)],[$ask,str_replace(' D)',' (D)',$rows)],
    [$ask,str_replace(' B)',' B) E)',$rows)],[$ask,str_replace(' B)'," B)\n",$rows)],
    [$ask,str_replace(' B)',' ②',$rows)],[$ask,str_replace('The area is one.','The spread is positive.',$rows)],
    [$ask,"(1) Red (2) Green\n(3) Blue (4) Both (1) and (2)",'Green'],
    [$ask,"Ⓐ Red Ⓒ Green\nⒷ Blue Ⓓ Orange",'Green'],[$ask,"①Red ②Green\n(3) Blue (4) Orange",'Green'],
    [$ask,str_replace('The area is one.','All of the above.',$rows)],[$ask,$rows."\nGive a reason."],
    ["Explain your reasoning.\n$ask",$rows],["$section\nShow your work.\n$ask",$rows],
    ["Explain and apply the model\n$ask",$rows],["$section\nWhich statement is false? Explain.",$rows],
    ['Which statements are true? Select all that apply.',$rows],['List the observations.',$rows],
    [$ask,$rows,'D'],[$ask,$rows,'The curve is skewed'],[$ask,$rows,$correct.' Because it is normal.'],
    [$ask,$rows,$correct,'value']
] as $case) {
    $q=$printed($case[0]."\n".$case[1],$case[3]??'label')+$receipt;
    $before=$q;
    choiceCheck(!stemStudioInventoryChoices($q,$case[2]??$correct) && $q===$before,
        'Misread an ambiguous two-column task: '.$case[0].' '.$case[1]);
}
echo "$checks worksheet choice recovery and native scoring checks passed\n";
