<?php
// Synthetic particle rows, using the same native grader as publication.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','units');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$stemStudioLiveScoring=false;
$checks=0;
function particleCheck(bool $ok,string $label): void {
    global $checks;
    if (!$ok) throw new LogicException($label);
    ++$checks;
}
function particleScore(array $q,array $answers,array $expected): void {
    global $DBH;
    $saved=stemStudioNormalizeDraft(json_decode(json_encode(['questions'=>[$q]]),true))['questions'][0];
    particleCheck($saved['table']===$q['table'],'A saved key or grading rule changed');
    $compiled=stemStudioCompileQuestion($saved,true);
    $post=[];
    foreach ($answers as $i=>$answer) $post['qn'.(1000+$i)]=$answer;
    $trial=stemStudioTrial($DBH,$saved,$post,true);
    $_POST=$post;
    try { $score=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0); }
    finally { $_POST=[]; }
    particleCheck(empty($score['errors']) && count($score['raw'])===count($expected),'Native scorer error');
    foreach ($expected as $i=>$credit) {
        particleCheck($trial['parts'][$i]['credit']===($credit===null?null:(float)$credit) &&
            (float)$score['raw'][$i]===(float)($credit??-2),'Unexpected score in field '.($i+1).' for '.json_encode($answers));
    }
}

$rows=[['Location in an atom','Relative charge','Subatomic particle','Relative mass'],
    [['answer'=>'Nucleus'],['answer'=>'0'],'Neutron','1'],
    [['answer'=>'Outside the nucleus'],['answer'=>'1-'],'Electron',['answer'=>'0']],
    [['answer'=>'in the nucleus'],'1+','Proton','1']];
$item=['worksheetImport'=>true,'approved'=>true,'type'=>'table','points'=>6,
    'prompt'=>'Complete the chart.','table'=>compact('rows')];
particleScore($item,['in the nucleus','neutral','outside nucleus','-1','0','nucleus'],[1,1,1,1,1,1]);
particleScore($item,['NUCLEUS','0.0','Outside the nucleus','1-','0','in the nucleus'],[1,1,1,1,1,1]);
particleScore($item,['inside nucleus',' No   CHARGE ','nucleus','neutral','neutral','the nucleus'],[1,1,0,0,0,1]);
particleScore($item,['nucleolus','positive','in nucleus','1+','uncharged','outside nucleus'],[0,0,0,0,0,0]);
particleScore($item,['outside nucleus','0.1','inside the nucleus','0','zero','nuclear'],[0,0,0,0,0,0]);
$student=stemStudioRender($DBH,stemStudioCompileQuestion($item,true),7,true,false);
particleCheck(!isset($student['jsparams']['ans']) && !str_contains(json_encode($student),'uncharged'),'Alias leaked');

$small=['type'=>'table','worksheetImport'=>true,'approved'=>true,'points'=>2,'prompt'=>'Fill the table.',
    'table'=>['rows'=>[['Particle','Location','Relative Charge'],['neutron',['answer'=>'nucleus'],['answer'=>'0']]]]];
$alias=['in the nucleus','neutral'];
particleScore($small,$alias,[1,1]);
$edited=$small;
$edited['table']['rows'][1][2]=['answer'=>'neutral'];
particleScore($edited,['inside the nucleus','0'],[1,1]);
foreach (['Use numerals.','Use numbers only.','Copy exactly from the word bank.','Write one word per box.'] as $instruction) {
    $edited=$small;
    $edited['prompt'].=' '.$instruction;
    particleScore($edited,$alias,[0,0]);
}
$edited=$small;
$edited['table']['rows'][1][2]['options']=['0','neutral','1-'];
particleScore($edited,['in the nucleus','1'],[1,0]);
particleScore($edited,['in the nucleus','0'],[1,1]);
$edited=$small;
$edited['table']['rows'][0][]='Particle name';
$edited['table']['rows'][1][]='Neutron';
particleScore($edited,$alias,[0,0]);
$edited=$small;
unset($edited['worksheetImport']);
particleScore($edited,$alias,[0,0]);
$edited=$small;
$edited['table']['rows'][1][1]['grading']='text';
$edited['table']['rows'][1][2]+=['grading'=>'number','tolerance'=>'0'];
particleScore($edited,$alias,[0,0]);
particleScore($edited,['nucleus','0'],[1,1]);
$edited=$small;
$edited['table']['rows'][1][2]['grading']='written';
particleScore($edited,$alias,[1,null]);
$edited=$small;
$edited['table']['rows'][1][1]['accept']=['atomic core'];
$edited['table']['rows'][1][2]['accept']=['nil'];
particleScore($edited,['atomic core','nil'],[1,1]);
particleScore($edited,$alias,[1,1]);
$edited['table']['rows'][1][2]['accept']=['nil','a','b','c','d','e','f','g'];
particleScore($edited,['atomic core','g'],[1,1]);
$edited=$small;
$edited['table']['rows'][1][1]['answer']='outside nucleus';
$edited['table']['rows'][1][2]['answer']='-1';
particleScore($edited,$alias,[0,0]);
$edited=$small;
$edited['table']['rows'][1][0]=['answer'=>'Neutron'];
particleScore($edited,['neutron',...$alias],[1,0,0]);
$edited=$small;
$edited['table']['rows'][1][0]='Proton';
particleScore($edited,$alias,[1,0]);
$edited['table']['rows'][1][0]='Electron';
particleScore($edited,$alias,[0,0]);
foreach (['Relative mass','Net charge','Oxidation state','Relative charge (C)'] as $header) {
    $edited=$small;
    $edited['table']['rows'][0]=['Particle','Label',$header];
    particleScore($edited,$alias,[0,0]);
}
echo "$checks particle alias, grading and teacher override checks passed\n";
