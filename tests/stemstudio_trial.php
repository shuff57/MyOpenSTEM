<?php
// Standalone, offline trial scoring. Scope all image writes to an isolated
// test directory and fail on any SQL, grading hook or model invocation.
if (PHP_SAPI!=='cli') exit(2);
$root=dirname(__DIR__);
$tmp=sys_get_temp_dir().'/studio-trial-'.bin2hex(random_bytes(10));
if (!mkdir($tmp,0700)) throw new RuntimeException('Could not create trial fixture.');
register_shutdown_function(static function() use($tmp) {
    $files=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp,FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) {
        if ($file->isLink() || !$file->isDir()) unlink($file->getPathname());
        else rmdir($file->getPathname());
    }
    rmdir($tmp);
});
mkdir("$tmp/assessment/qimages",0700,true);
symlink("$root/assessment/DecimalComparison.php","$tmp/assessment/DecimalComparison.php");
mkdir("$tmp/includes",0700);
symlink("$root/img","$tmp/img");
symlink("$root/assess2","$tmp/assess2");
foreach (['stemstudiotrial','stemstudioauthor','stemstudiofigures','stemstudiorubrics','stemstudiotablepicture'] as $name)
    copy("$root/includes/$name.php","$tmp/includes/$name.php");
foreach (['quickassessmentquestions','stemstudioactivities','stemstudiotarget','stemstudioangle','stemstudiomolecule','stemstudiotriangle','stemstudiogrid',
    'stemstudiopoints','stemstudioplot','stemstudiooptional','stemstudioverify','stemstudiobalancefields','worksheetparts','worksheetlabelcontext','worksheetfigurecontext','worksheetprintednames','worksheetcredit','worksheetresponseplan','worksheetprecision','worksheetroundingrules','worksheetmoneyrules','worksheetproofdisplay','worksheetpractice','stemstudioangleredraw','stemstudiosketch','stemstudio'] as $name)
    symlink("$root/includes/$name.php","$tmp/includes/$name.php");
require_once "$root/includes/sanitize.php";
require_once "$tmp/includes/stemstudiotrial.php";

class TrialFixture extends PDO {
    public int $attempts=0;
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        ++$this->attempts;
        throw new RuntimeException('Unexpected prepared SQL');
    }
    public function exec(string $statement): int|false {
        ++$this->attempts;
        throw new RuntimeException('Unexpected SQL');
    }
    public function query(string $query,?int $fetchMode=null,mixed ...$args): PDOStatement|false {
        ++$this->attempts;
        throw new RuntimeException('Unexpected read');
    }
}
$DBH=new TrialFixture('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;
function trialCheck(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}
function trialRun(array $item,array $responses): array {
    global $DBH;
    $post=$_POST;
    $session=$_SESSION;
    $config=$GLOBALS['CFG'];
    $rng=$GLOBALS['RND'];
    $state=serialize($rng);
    $allowed=$GLOBALS['allowedmacros'];
    $before=ob_get_level();
    try {
        $result=stemStudioTrial($DBH,$item,$responses,true);
        trialCheck(array_keys($result)===['parts'] && array_is_list($result['parts']),'Unexpected result fields');
        foreach ($result['parts'] as $part) {
            $plot=($item['type']??'')==='plot' && isset($item['plotGrading']);
            trialCheck(array_keys($part)===($plot?['credit','points','plot']:['credit','points']),'Leaked key or internal fields');
            if ($plot) trialCheck(array_keys($part['plot'])===['matched','submitted','extra'],'Unexpected private mark breakdown');
        }
        return $result['parts'];
    } finally {
        trialCheck($_POST===$post && $_SESSION===$session && $GLOBALS['CFG']===$config &&
            $GLOBALS['RND']===$rng && serialize($rng)===$state && $GLOBALS['questionmanualgrade']==='original' &&
            $GLOBALS['stemStudioLiveScoring']===true && $GLOBALS['inline_choicemap']==='old' &&
            $GLOBALS['curqsetid']===12345 && $GLOBALS['allowedmacros']===$allowed && ob_get_level()===$before,'Trial state leaked into another request');
        trialCheck($DBH->attempts===0 && $GLOBALS['modelCalls']===0,'A local trial must never access storage or call a model');
    }
}
function trialReject(array $item,array $responses=[]): void {
    try { trialRun($item,$responses); }
    catch (InvalidArgumentException $e) { trialCheck(trim($e->getMessage())!=='','Missing reason'); return; }
    throw new RuntimeException('Unexpected trial accepted for '.$item['type']);
}
function trialExpect(array $item,array $responses,array $credits,array $points): void {
    $parts=trialRun($item,$responses);
    trialCheck(count($parts)===count($credits) && count($credits)===count($points),'Incorrect part count');
    foreach ($parts as $i=>$part) {
        trialCheck(($credits[$i]===null ? $part['credit']===null :
            $part['credit']!==null && abs($part['credit']-$credits[$i])<1e-10) &&
            abs($part['points']-$points[$i])<1e-10,
            $item['type'].' part '.($i+1).' got '.json_encode($part).' for '.json_encode($responses));
    }
    trialCheck(abs(array_sum(array_column($parts,'points'))-$item['points'])<1e-9,'Point total changed');
}
function trialSingle(array $item,array $cases): void {
    foreach ($cases as $answer=>$fraction)
        trialExpect($item,['qn0'=>(string)$answer],[$fraction],[$item['points']]);
    trialExpect($item,[],[0],[$item['points']]);
}

$number=['type'=>'number','prompt'=>'Give the angle in degrees.','points'=>2,'number'=>'72','tolerance'=>'0.25'];
$string=['type'=>'string','prompt'=>'Missing label ___','points'=>1,'blankanswer'=>'xylem','blankalt1'=>'water tissue'];
$select=['type'=>'choices','prompt'=>'Choose the correct answer.','points'=>1,
    'correct'=>'Correct','wrong1'=>'Incorrect','wrong2'=>'Other'];
$check=['type'=>'multans','prompt'=>'Select two answers.','points'=>1,
    'correct'=>'A','correct2'=>'B','wrong1'=>'C','wrong2'=>'D'];
$written=['type'=>'essay','prompt'=>'Explain your reasoning.','points'=>3];
$mixed=['type'=>'multipart','prompt'=>'Mixed exercise','points'=>8,'parts'=>[$number,$string,$select,$check,$written]];
$variants=['type'=>'number','points'=>2,'prompt'=>'Double {{value}}.','variants'=>"1,2\n2,4\n3,6\n4,8"];
// Derive displayed choice values from the same first preview a teacher gets.
function trialOptions(array $item): array {
    global $DBH;
    $preview=stemStudioCheckDraft($DBH,['questions'=>[$item]],true)[0];
    trialCheck(($preview['seeds'][0]??null)===7,'The preview seed changed');
    preg_match_all('/<label for="qn(\d+)-(\d+)">([^<]+)<\/label>/',$preview['html'],$all,PREG_SET_ORDER);
    $choices=[];
    foreach ($all as [,$field,$index,$text]) $choices[$field][$text]=$index;
    return $choices;
}
// Read actual sanitized labels, names and option values. Do not derive
// student answers from the session map used by the trial implementation.
function trialMatchingFields(array $item,string $name,array $pairs): array {
    global $DBH;
    $html=stemStudioCheckDraft($DBH,['questions'=>[$item]],true)[0]['html'];
    $doc=new DOMDocument();
    $doc->loadHTML('<meta charset="utf-8">'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
    $xp=new DOMXPath($doc);
    $fields=[];
    foreach ($xp->query("//select[starts-with(@name,'$name-')]") as $row=>$select) {
        $key=$select->getAttribute('name');
        $label=$xp->query("//label[@for='$key']")->item(0)->textContent;
        $group=$xp->query('ancestor::div[@role="group"][1]',$select)->item(0);
        $answers=[];
        foreach ($xp->query('.//ul[contains(@class,"matchans")]/li',$group) as $li)
            $answers[]=trim($li->lastChild->textContent);
        foreach ($xp->query('option[@value!="-"]',$select) as $i=>$option)
            if (($answers[$i]??$option->textContent)===$pairs[$label]) $fields[$key]=$option->getAttribute('value');
        trialCheck($key==="$name-$row" && isset($fields[$key]),'No visible match for a displayed row');
    }
    trialCheck(count($fields)===count($pairs) && in_array('0',$fields,true),'Missing row or displayed zero');
    return $fields;
}
$matching=['type'=>'matching','prompt'=>'Match the names to counts.','points'=>3,
    'item1'=>'Zero','match1'=>'0','item3'=>'Pair','match3'=>'2','item4'=>'Trio','match4'=>'3'];
$other=['type'=>'matching','prompt'=>'Match the words to symbols.','points'=>2,
    'item2'=>'Less','match2'=>'<','item4'=>'Greater','match4'=>'>'];
$groups=['type'=>'multipart','prompt'=>'Match and select.','points'=>10,'parts'=>[$matching,$written,$other,$check,$select]];
$expression=['type'=>'numfunc','points'=>2,'prompt'=>'Write an expression equivalent to x(x + 2).',
    'variables'=>'x','expression'=>'x^2+2x'];
$reaction=['type'=>'chemeqn','points'=>4,'prompt'=>'Balance the formation of water.','equation'=>'2H2 + O2 -> 2H2O'];
$symbolic=['type'=>'multipart','prompt'=>'Complete each task.','points'=>12,
    'parts'=>[$expression,$matching,$reaction,$written]];
$counts=['Zero'=>'0','Pair'=>'2','Trio'=>'3'];
$singleRows=trialMatchingFields($matching,'qn0',$counts);
// Ordinary matching and multipart work retain their existing raw and
// weighted part precision, even when answer weights are fractions.
$fractionalMatch=['type'=>'multipart','prompt'=>'Match and calculate.','points'=>1,'parts'=>[
    ['points'=>.35]+$matching,['points'=>.65]+$number]];
$fractionalOptions=trialMatchingFields($fractionalMatch,'qn1000',$counts);
$oneMatch=['qn1000-1'=>$fractionalOptions['qn1000-1'],'qn1001'=>'72'];
foreach ([[$matching,['qn0-2'=>$singleRows['qn0-2']],[.333],[.333]],
          [$fractionalMatch,$oneMatch,[.33,1],[.1167,.65]]] as [$question,$post,$raw,$weighted]) {
    $_POST=$post;
    $source=stemStudioCompileQuestion($question,true);
    $attempt=stemStudioStandalone($DBH,$source,7,true)->scoreQuestion(0);
    trialCheck(empty($attempt['errors']) && $attempt['raw']==$raw && $attempt['scores']==$weighted &&
        AssessUtils::embeddedScore($attempt['scores'],['qtype'=>$source['type'],'control'=>$source['control']])===
            round(array_sum($weighted),2),'Changed matching or fractional part scoring');
}
$_POST=[];
$firstRows=trialMatchingFields($groups,'qn1000',$counts);
$lastRows=trialMatchingFields($groups,'qn1002',['Less'=>'<','Greater'=>'>']);
$symbolRows=trialMatchingFields($symbolic,'qn1001',$counts);
$groupOptions=trialOptions($groups);
foreach ([[$expression,['qn0']],[$reaction,['qn0']],[$symbolic,['qn1000','qn1002']]] as [$task,$names]) {
    $report=stemStudioCheckDraft($DBH,['questions'=>[$task]],true)[0];
    $doc=new DOMDocument();
    $doc->loadHTML('<meta charset="utf-8">'.$report['html'],LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
    $xp=new DOMXPath($doc);
    foreach ($names as $name) {
        $field=$xp->query("//input[@type='text' and @name='$name']");
        trialCheck($field->length===1 && $field->item(0)->getAttribute('value')==='','Missing blank symbolic answer field');
    }
    trialCheck(!str_contains($report['html'],'x^2+2x') && !str_contains($report['html'],'2H2O'),'Exposed a symbolic key');
}
$radio=trialOptions($select)[0];
$multi=trialOptions($check)[0];
$nested=trialOptions($mixed);
$variant=stemStudioCheckDraft($DBH,['questions'=>[$variants]],true)[0];
trialCheck(preg_match('/Double (\d+)\./',$variant['html'],$digits)===1,'No rendered variant');
$expected=2*(int)$digits[1];

// A trial may follow an unrelated live attempt or an earlier Studio review.
$_POST=['qn0'=>'secret','qn1000'=>'72','qn0-val'=>'100','unexpected'=>'do not use']+$singleRows+$firstRows+$lastRows;
$_SESSION['choicemap']=[0=>[0=>[25,26],1000=>['old']],4=>[1=>['other']]];
$CFG=['logquestionerrors'=>true,'hooks'=>['assess2/questions/score_engine'=>'must-not-run.php']];
$inline_choicemap='old';
$stemStudioLiveScoring=true;
$questionmanualgrade='original';
$curqsetid=12345;
$modelCalls=0;
$stemCellMeaningTestJudge=static function() use(&$modelCalls) { ++$modelCalls; throw new RuntimeException('Unexpected model call'); };

// An imported angle without givens cannot be assigned even with a key.
trialReject(['worksheetImport'=>true,'approved'=>true]+$number,['qn0'=>'72']);
trialSingle(['worksheetImport'=>true,'approved'=>false,'control'=>'$answer = 1','seed'=>99,
    'prompt'=>'A full turn is divided into five equal angles. Give the angle in degrees.']+$number,
    ['72'=>1,'72.24'=>1,'72.26'=>0,'1'=>0]);
trialSingle(['units'=>'cm']+$number,['72 cm'=>1,'72'=>0,'72 kg'=>0]);
$negative=['type'=>'number','prompt'=>'Enter the change.','points'=>1,'number'=>'−.50','tolerance'=>'0'];
trialSingle($negative,['-0.5'=>1,'0.5'=>0,'0'=>0]);
trialSingle(['type'=>'numfunc','worksheetImport'=>true,'points'=>2,'variables'=>'x',
    'prompt'=>'**Evaluate each function**: f(t)=t²+1; find f(2x-1).','expression'=>'4x^2-4x+2'],
    ['(2x-1)^2+1'=>1,'4x^2-4x+2'=>1,'4x^2-4x+2.000001'=>0,'(2t-1)^2+1'=>0]);
trialSingle(['type'=>'number','worksheetImport'=>true,'points'=>3,'tolerance'=>'0','number'=>'5',
    'prompt'=>'**Solve for w**: 3w − 4 = 11'],['5'=>1,'4'=>0,'5.000000001'=>0]);
$powers=['type'=>'multipart','points'=>2,'worksheetImport'=>true,'prompt'=>'Give the two values.',
    'parts'=>[$negative,['number'=>'2e−3','prompt'=>'Enter the scale.']+$negative]];
trialExpect($powers,['qn1000'=>'-0.50','qn1001'=>'0.002'],[1,1],[1,1]);
trialExpect($powers,['qn1000'=>'0.50','qn1001'=>'2000'],[0,0],[1,1]);
// The five answer fields feed a single native conditional score. Old
// individual weights and an incoming qn1000 must not contribute to it.
$pooled=['type'=>'multipart','prompt'=>'Give the readings.','worksheetImport'=>true,'approved'=>false,
    'points'=>7,'bestOf'=>3,'control'=>'$answer = 1','parts'=>[
        $number, $negative, ['type'=>'number','prompt'=>'Compute the difference.','number'=>'0','points'=>1],
        ['type'=>'number','prompt'=>'Give the rate.','number'=>'2e−3','scientificInput'=>true,'tolerance'=>'0','points'=>1],
        ['type'=>'number','prompt'=>'Find the sum.','number'=>'8','points'=>2]
    ]];
$full=['qn1000'=>'72.25','qn1001'=>'−0.50','qn1002'=>'0','qn1003'=>'2 × 10^-3','qn1004'=>'8'];
trialExpect($pooled,[],[0],[7]);
trialExpect($pooled,['qn1000'=>'72.250000000000001','qn1001'=>'','qn1002'=>'','qn1003'=>'2e3','qn1004'=>'-8'],[0],[7]);
foreach ($full as $name=>$answer) trialExpect($pooled,[$name=>$answer],[.333],[7]);
trialExpect($pooled,['qn1002'=>'not a number','qn1003'=>'2e-3','qn1004'=>'8'],[.667],[7]);
trialExpect($pooled,['qn1000'=>'80','qn1001'=>'no']+$full,[1],[7]);
trialExpect($pooled,$full,[1],[7]);
trialExpect($pooled,[],[0],[7]);
trialCheck(!$pooled['approved'],'Trial approved an imported question');
$six=$pooled;
$six['bestOf']=5;
$six['parts'][]=$negative;
trialExpect($six,['qn1005'=>'-.5'],[.2],[7]);
trialExpect(['bestOf'=>1]+$six,['qn1005'=>'-.5'],[1],[7]);
$six['parts'][]=$negative;
trialReject($six);
foreach (['qn0','qn1000-val','qn1000-0','qn1005','qn01000','score','bestOf'] as $name)
    trialReject($pooled,[$name=>'72']);
foreach ([null,true,0,['0'],"\0","\xff",str_repeat('0',4001)] as $bad) trialReject($pooled,['qn1002'=>$bad]);
foreach ([false,null,0,5,1.5,'3'] as $bad) trialReject(['bestOf'=>$bad]+$pooled);
foreach ([['units'=>'cm'],['sigfigs'=>'2'],['variants'=>"1,2\n2,3"],['tolerance'=>'-1']] as $bad) {
    $invalid=$pooled;
    $invalid['parts'][4]=$bad+$invalid['parts'][4];
    trialReject($invalid);
}
trialReject(['bestOf'=>1]+$number);
trialReject(['number'=>'2−1']+$negative);
trialCheck(stemStudioNumericSigns($string+['number'=>'−1'])['number']==='−1','Text keys changed');
trialSingle($variants,[$expected=>1,$expected+1=>0]);
trialSingle(['casesensitive'=>'1']+$string,['xylem'=>1,'Xylem'=>0,'water tissue'=>1,'Other'=>0]);
trialExpect($written,[],[null],[3]);
trialExpect($written,['qn0'=>'Explanation'],[null],[3]);
trialSingle($select,[$radio['Correct']=>1,$radio['Incorrect']=>0,'NA'=>0]);
trialExpect($check,['qn0'=>[$multi['B'],$multi['A']]],[1],[1]);
trialExpect($check,['qn0'=>[$multi['A']]],[0],[1]);
trialExpect($check,['qn0'=>[]],[0],[1]);
trialExpect($check,[],[0],[1]);
trialExpect($mixed,['qn1000'=>'72.01','qn1001'=>'Xylem','qn1002'=>$nested[1002]['Other'],
    'qn1003'=>[$nested[1003]['B'],$nested[1003]['A']],'qn1004'=>'Explain'],[1,1,0,1,null],[2,1,1,1,3]);
trialExpect($mixed,[],[0,0,0,0,null],[2,1,1,1,3]);
trialExpect($matching,$singleRows,[1],[3]);
trialExpect($fractionalMatch,$oneMatch,[.33,1],[.35,.65]);
trialExpect($matching,array_slice($singleRows,1,null,true),[.667],[3]);
trialExpect($matching,['qn0-2'=>$singleRows['qn0-2']],[.333],[3]);
trialExpect($matching,array_fill_keys(array_keys($singleRows),'0'),[.333],[3]);
trialExpect($matching,array_map(fn($choice)=>(string)(((int)$choice+1)%3),$singleRows),[0],[3]);
trialExpect($matching,['qn0-0'=>'','qn0-1'=>'-'],[0],[3]);
trialExpect($matching,[],[0],[3]);
$groupChoices=['qn1003'=>[$groupOptions[1003]['A'],$groupOptions[1003]['B']],'qn1004'=>$groupOptions[1004]['Correct']];
$points=[3,3,2,1,1];
trialExpect($groups,$firstRows+$lastRows+$groupChoices,[1,null,1,1,1],$points);
trialExpect($groups,$lastRows,[0,null,1,0,0],$points);
trialExpect($groups,$firstRows,[1,null,0,0,0],$points);
trialExpect($groups,['qn1000-1'=>'-','qn1002-0'=>'']+$firstRows+$lastRows+$groupChoices,[.67,null,.5,1,1],$points);
trialExpect($groups,['qn1000-2'=>$firstRows['qn1000-2']],[.33,null,0,0,0],$points);
trialExpect($groups,[],[0,null,0,0,0],$points);
trialSingle($expression,['x^2+2x'=>1,'x(x+2)'=>1,'2*x + x²'=>1,'x²'=>0,'x²+2x+1'=>0,
    'x(x+2'=>0,'x^2+'=>0,'y(y+2)'=>0,'x = 2'=>0,'not an expression'=>0]);
trialSingle(['prompt'=>'Simplify for positive t.','variables'=>'t','expression'=>'sqrt(t^2)',
    'domainmin'=>'1','domainmax'=>'10']+$expression,['t'=>1,'-t'=>0,'x'=>0]);
trialSingle($reaction,['2H2 + O2 -> 2H2O'=>1,'O2 + 2H2 -> 2H2O'=>1,'2H₂ + O₂ → 2H₂O'=>1,
    'H2 + O2 -> H2O'=>0,'4H2 + 2O2 -> 4H2O'=>0,'2H2 + O2'=>0,'2H2 + O2 ->'=>0,
    '2H2 + O2 -> 2H2O +'=>0,'not a reaction'=>0]);
trialExpect($symbolic,['qn1000'=>'x(x+2)','qn1002'=>'O2+2H2 -> 2H2O']+$symbolRows,[1,1,1,null],[2,3,4,3]);
trialExpect($symbolic,['qn1000'=>'x^2+','qn1002'=>'2H₂ + O₂ → 2H₂O','qn1001-1'=>'-']+$symbolRows,
    [0,.67,1,null],[2,3,4,3]);
trialExpect($symbolic,['qn1000'=>'2x+x²','qn1002'=>'2H2 + O2 ->'],[1,0,0,null],[2,3,4,3]);
trialExpect($symbolic,[],[0,0,0,null],[2,3,4,3]);
$fractional=['type'=>'multipart','prompt'=>'Parts','points'=>1,'parts'=>[
    ['points'=>0.35]+$number,['points'=>0.65]+$written]];
trialExpect($fractional,['qn1000'=>'72'],[1,null],[.35,.65]);
$table=['type'=>'table','points'=>8,'prompt'=>'Fill in the cells.','worksheetImport'=>true,
    'table'=>['rows'=>[['Substance','Mass','Name','Type','Explain'],['Sample',
        ['answer'=>'12.6','grading'=>'number','tolerance'=>0.03,'weight'=>2],
        ['answer'=>'calcite','accept'=>['calc spar'],'weight'=>1],
        ['answer'=>'liquid','options'=>['solid','liquid'],'weight'=>4],
        ['answer'=>'','grading'=>'written','weight'=>3]]]]];
trialExpect($table,['qn1000'=>'12.62','qn1001'=>'calc spar','qn1002'=>'0','qn1003'=>'Because...'],
    [1,1,0,null],[1.6,.8,3.2,2.4]);
trialExpect($table,['qn1000'=>'bad','qn1001'=>'limestone','qn1002'=>'1'],[0,0,1,null],[1.6,.8,3.2,2.4]);
trialExpect($table,[],[0,0,0,null],[1.6,.8,3.2,2.4]);

$views=[];
foreach (['sphere','cone','cylinder'] as $i=>$label) {
    $id=stemStudioSaveImage(file_get_contents("$root/img/studio/$label.png"));
    $views[]=['id'=>$id,'alt'=>$label,'credit'=>[0,40,100][$i]];
}
trialSingle(['type'=>'figureviews','prompt'=>'Choose a solid.','views'=>$views,'slider'=>true,'points'=>5],
    ['1'=>0,'2'=>.4,'3'=>1]);
trialSingle(['type'=>'plantcell','prompt'=>'Identify the structures.','targets'=>['chloroplast','nucleus'],
    'partial'=>true,'partWeights'=>['chloroplast'=>3,'nucleus'=>1],'points'=>4],
    ['2'=>.75,'3'=>.25,'2,3'=>1,'2,7'=>0]);
$flower=['type'=>'flower3d','prompt'=>'Identify the structures.','targets'=>['stalk','stigma','anther'],'points'=>10];
trialSingle(['partial'=>true,'partWeights'=>['stigma'=>3,'anther'=>5,'stalk'=>2]]+$flower,
    ['10'=>.2,'5,10'=>.5,'10,3'=>.7,'3,10,5'=>1,'10,6'=>0,'5,5'=>0,'11'=>0]);
trialSingle(['partial'=>true]+$flower,['3'=>1/3,'10,5'=>2/3,'3,5,10'=>1,'3,1'=>0]);
trialSingle(['partial'=>false]+$flower,['3'=>0,'3,10'=>0,'5,10,3'=>1]);
trialSingle(['type'=>'figuretarget','prompt'=>'Mark the structure.','targetImage'=>['id'=>'cell-diagram','alt'=>'Cell'],
    'zones'=>[['shape'=>'rectangle','x'=>50,'y'=>20,'rx'=>8,'ry'=>10,'credit'=>100],
        ['x'=>74,'y'=>85,'rx'=>4,'ry'=>3,'credit'=>25]],'points'=>4],['58,30'=>1,'74,85'=>.25,'0,0'=>0]);
$angle=['type'=>'figureangle','points'=>7,'prompt'=>'Draw the requested angle.','target'=>125,'tolerance'=>5,
    'angle'=>['mode'=>'draw','start'=>0,'side'=>'right','scale'=>'double','step'=>5,'readout'=>true],
    'near'=>['tolerance'=>10,'percent'=>99],'worksheetImport'=>true,'approved'=>false];
trialSingle($angle,['125°'=>1,'120 °'=>1,'130'=>1,'115'=>.99,'135°'=>.99,'110'=>0,'124'=>0,'0125'=>0,'125degree'=>0]);
trialReject($angle,['qn0'=>['125']]);
trialReject(['near'=>['tolerance'=>5,'percent'=>20]]+$angle);
trialSingle(['angle'=>['mode'=>'measure','step'=>1]+$angle['angle'],'targetImage'=>['id'=>$views[0]['id'],'alt'=>'Angle'],
    'target'=>0,'tolerance'=>1,'near'=>['tolerance'=>4,'percent'=>1]]+$angle,
    ['0'=>1,'0°'=>1,'1'=>1,'2'=>.01,'4'=>.01,'5'=>0,'0.0'=>0,'180'=>0]);
$plot=['type'=>'figurepoints','prompt'=>'Plot the points.','points'=>8,
    'labels'=>'ABC','min'=>-6,'max'=>6,'targets'=>[[-2,3,1],[4,-6,2],[0,0,1]]];
foreach (['point'=>.5,'axis'=>.75,'all'=>0] as $mode=>$fraction)
    trialSingle(['scoring'=>$mode]+$plot,['-2,3;4,-6;0,0'=>1,'-2,3;4,3;0,0'=>$fraction,'bad'=>0]);
$large=['type'=>'figurepoints','prompt'=>'Plot all twelve locations.','points'=>1,
    'labels'=>'ABCDEFGHIJKL','min'=>0,'max'=>6,'scoring'=>'axis',
    'targets'=>array_map(static fn($i)=>[intdiv($i,6),$i%6,$i===0?1:100],range(0,11))];
$locations=array_map(fn($p)=>$p[0].','.$p[1],$large['targets']);
$locations[0]='0,1';
trialSingle($large,[implode(';',$locations)=>2201/2202]);
$triangle=['type'=>'figuretriangle','points'=>4,'prompt'=>'Move the vertex.',
    'triangle'=>['base'=>10,'offset'=>5,'height'=>7],'solution'=>['offset'=>3,'height'=>4],
    'criteria'=>[['measure'=>'area','weight'=>3,'tolerance'=>0],['measure'=>'offset','weight'=>1,'tolerance'=>.1]]];
$grid=['type'=>'figuregrid','points'=>4,'prompt'=>'Adjust the outline.','showMeasurements'=>true,
    'grid'=>[2,7,9,14,14,2],'solution'=>[3,8,8,13,13,3],
    'criteria'=>[['measure'=>'area','weight'=>3,'tolerance'=>0],['measure'=>'perimeter','weight'=>1,'tolerance'=>0]]];
foreach ([true,false] as $partial) {
    trialSingle(['partial'=>$partial]+$grid,['3,8,8,13,13,3'=>1,'3,7,8,13,13,3'=>$partial?.25:0]);
    trialSingle(['partial'=>$partial]+$triangle,['3.05,4'=>1,'4,4'=>$partial?.75:0,'3,5'=>$partial?.25:0]);
}

foreach ([['qn1'=>'2'],['qn0-val'=>'2'],['qn0-choicemap'=>'2'],['qn1000'=>'2'],['qn0'=>['72']],
          ['qn0'=>null],['qn0'=>true],['qn0'=>72],['qn0'=>"\0"],['qn0'=>"\xff"],['qn0'=>str_repeat('x',4001)]]
        as $bad) trialReject($number,$bad);
foreach ([['0','0'],['00'],['99'],['-1'],[0],['abc'],[['1']],[1=>'1'],'0',array_fill(0,13,'0')] as $bad)
    trialReject($check,['qn0'=>$bad]);
trialReject($select,['qn0'=>'99']);
foreach ([$expression,$reaction] as $task) {
    foreach ([['qn0-val'=>'1'],['qn0-0'=>'1'],['qn0'=>['x']],['qn0'=>false],['qn0'=>null],['qn0'=>1],
        ['qn0'=>"\0"],['qn0'=>"\xff"],['qn0'=>str_repeat('x',4001)]] as $bad) trialReject($task,$bad);
}
trialReject($symbolic,['qn1000-val'=>'x(x+2)']);
trialReject($symbolic,['qn1002'=>['2H₂ + O₂ → 2H₂O']]);
trialReject(['expression'=>'x^2+']+$expression);
trialReject(['equation'=>'2H2 + O2 ->']+$reaction);
foreach (['qn0','qn0[]','qn0[0]','qn0-00','qn0-3','qn0--1','qn1-0','qn0-0-val','qn0-choicemap','qn1000-0'] as $name)
    trialReject($matching,[$name=>'0']);
foreach (['00','-1','NA','3','1 ','+1','1e0',"\0","1\n",null,true,0,[],['1']] as $bad)
    trialReject($matching,['qn0-1'=>$bad]);
foreach (['qn1001-0','qn1002-2','qn1003-0','qn1004-0'] as $name) trialReject($groups,[$name=>'1']);
foreach ([[],[[0,1]],[[0,1],[1,1]],[[1,0],[2,1,0]],[[0,2],[0,1]],[[0,1],['0','1']]] as $map) {
    try {
        stemStudioTrialInput(['qn0-0'=>'0'],['qn0'=>'matching'],[0=>$map]);
        throw new RuntimeException('Invalid matching shuffle was accepted');
    } catch (InvalidArgumentException $e) { trialCheck(true,'Rejected invalid matching map'); }
}
trialReject($mixed,['qn0'=>'72']);
trialReject($mixed,['qn1005'=>'0']);
trialReject($table,['qn1002'=>['1']]);
$wide=['type'=>'table','prompt'=>'Complete the cells.','points'=>8,
    'table'=>['rows'=>array_merge([['One','Two']],array_fill(0,40,[['answer'=>'4'],['answer'=>'5']]))]];
trialReject($wide,array_combine(array_map(fn($i)=>'qn'.$i,range(1000,1016)),array_fill(0,17,str_repeat('x',4000))));
trialReject($wide,array_fill(0,81,'bad'));
trialExpect($wide,['qn1079'=>'5'],array_merge(array_fill(0,79,0),[1]),array_fill(0,80,.1));
trialReject(['bestOf'=>2]+$mixed);
// The same five native layers as a V2 student submission. Coordinate
// entry adds the literal typing layer. No client-provided score or key.
foreach (['dot'=>'1','line'=>'5','lineseg'=>'5.3','vector'=>'5.4'] as $mode=>$tool) {
    $dot=$mode==='dot';
    $drawing=['type'=>'plot','plotMode'=>$mode,'coordinates'=>$dot?'1,2':'1,2,3,4',
        'points'=>3,'prompt'=>'Plot the indicated object.'];
    $tuple=$dot?'(247,181)':"($tool,247,181,291,137)";
    $extra=$dot?'(269,181)':"($tool,225,181,291,137)";
    $layers=array_fill(0,5,'');
    $layers[$dot?1:3]=$tuple;
    $raw=implode(';;',$layers);
    $typed=$raw.';;['.$tool.',"'.($dot?'(1,2)':'(1,2),(3,4)').'"]';
    trialSingle($drawing,[$raw=>1,$typed=>1,str_replace('(1,2)','(1/1,1+1)',$typed)=>1,
        str_replace($tuple,$tuple.','.$extra,$raw)=>.5,str_replace($tuple,$extra,$raw)=>0,
        ';;;;;;;;'=>0,''=>0]);
    $exact=['plotGrading'=>['scoring'=>'all','tolerance'=>0]]+$drawing;
    $subpixel=str_replace('(1,2)','(1.01,2)',$typed);
    $both=str_replace($tuple,$tuple.','.$extra,$raw);
    trialSingle($exact,[$raw=>1,$typed=>1,$subpixel=>0,$both=>0,''=>0]);
    trialCheck(trialRun($exact,['qn0'=>$both])[0]['plot']===['matched'=>[true],'submitted'=>2,'extra'=>1],
        'An all-or-nothing trial must explain a correct mark plus an extra.');
    trialReject($exact,['qn0'=>str_replace('247','247px',$raw)]);
    trialReject($exact,['qn0'=>str_replace('(1,2)','(2,1)',$typed)]);
    trialReject($drawing,['qn0'=>str_replace('(1,2)','(2,1)',$typed)]);
    trialReject($drawing,['qn0'=>str_replace('247','247px',$raw)]);
    trialReject($drawing,['qn0'=>[$raw]]);
    trialReject($drawing,['qn0'=>$raw,'qn1'=>$raw]);
    trialReject($drawing,['qn0'=>str_repeat('a',4001)]);
    trialReject(['type'=>'multipart','parts'=>[$drawing,$number]]+$mixed);
    trialReject(['type'=>'draw']+$drawing);
    trialReject(['plotMode'=>'freehand']+$drawing);
    trialReject(['sketch'=>['mode'=>'line']]+$drawing);
    if ($dot) {
        $weighted=['coordinates'=>'1,2;2,2','plotGrading'=>['scoring'=>'mark','tolerance'=>0.01,'weights'=>[1,3]]]+$drawing;
        trialSingle($weighted,[$raw=>.25,$subpixel=>.25,str_replace($tuple,$extra,$raw)=>.75,$both=>1,''=>0]);
        trialCheck(trialRun($weighted,['qn0'=>str_replace($tuple,$extra,$raw)])[0]['plot']===
            ['matched'=>[false,true],'submitted'=>1,'extra'=>0],'Trial reordered a private weighted match.');
        trialCheck(trialRun($weighted,[])[0]['plot']===['matched'=>[false,false],'submitted'=>0,'extra'=>0],
            'Blank plot trial received a match.');
        $unchanged=$drawing;
        unset($unchanged['plotMode']);
        trialSingle($unchanged,[$raw=>1]);
        trialSingle(['coordinates'=>'1,2;2,2']+$drawing,[$raw=>.5,str_replace($tuple,$tuple.','.$extra,$raw)=>1]);
        // Only the explicit Studio scoring policy changes drawing precision.
        $thirds=['coordinates'=>'1,2;2,2;3,2']+$drawing;
        trialSingle($thirds,[$raw=>.333]);
        trialSingle(['plotGrading'=>['scoring'=>'mark','tolerance'=>0]]+$thirds,[$raw=>1/3]);
    }
}
trialReject(['type'=>'plot']+$number);
trialReject(['type'=>'table','table'=>[]]+$table);
trialReject(['type'=>'multipart','parts'=>[['type'=>'matching'],$number]]+$mixed);
trialReject(['number'=>'wrong']+$number);
trialCheck(!isset($number['approved']),'Trial changed a draft.');
echo "$checks trial checks passed with native scoring, no model calls or database access.\n";
