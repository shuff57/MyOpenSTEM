<?php
// Offline CLI, in-memory simulated submissions only.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
$checks=0;
function spellingCheck(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}
function checkLabelAttempt(array $q,array $responses,array $expected,?array $draft=null): void {
    global $DBH;
    $multi=$q['type']==='multipart';
    $names=array_map(fn($i)=>'qn'.($multi?1000+$i:0),array_keys($responses));
    $_POST=array_combine($names,$responses);
    $a=stemStudioStandalone($DBH,$q,7,true);
    $result=$a->scoreQuestion(0);
    spellingCheck(empty($result['errors']) && $result['raw']==$expected,'Unexpected native credit');
    if ($draft===null) return;
    $trial=stemStudioTrial($DBH,$draft,$_POST,true);
    spellingCheck(array_column($trial['parts'],'credit')==$expected,'Trial differs from student');
    $saved=$a->getState()['stuanswers'][1];
    spellingCheck($saved===($multi?$responses:$responses[0]),'Stored spelling changed');
    $row=['id'=>1,'qtype'=>$q['type'],'control'=>$q['control'],'qtext'=>$q['text'],'answer'=>'','qcontrol'=>'',
        'solution'=>'','solutionopts'=>0,'extref'=>'','hasimg'=>0,'ownerid'=>1,'license'=>1,'userights'=>0,
        'deleted'=>0,'a11yalt'=>0,'a11yalttype'=>0,'avgtime'=>0,'broken'=>0,'lastmoddate'=>0];
    $view=engineShow($row,7,$saved);
    spellingCheck(empty($view['errors']) && !isset($view['jsparams']['ans']),'Student view included answers');
    $doc=new DOMDocument();
    $doc->loadHTML('<meta charset="utf-8">'.engineFiltered($view),LIBXML_NOERROR|LIBXML_NOWARNING|LIBXML_NONET);
    foreach ($responses as $i=>$answer) {
        spellingCheck($doc->getElementById($names[$i])?->getAttribute('value')===$answer,'Changed response on reopen');
        spellingCheck(($view['jsparams'][$multi?1000+$i:0]['calcformat']??'')==='figurelabel','Entry would apply math conversion');
    }
}
$keys=['Nucleus','Epidermis','Stimulus','π','β-actin','μm','Na+','K⁺','Cl⁻','H₂O','100','Co'];
$diagram=['id'=>'cell-diagram','alt'=>'Map of numbered markers.'];
$item=['type'=>'multipart','prompt'=>'Identify each label.','points'=>count($keys),'diagram'=>$diagram];
foreach ($keys as $i=>$term) {
    $item['parts'][]=['type'=>'string','prompt'=>($i+1).' ___','points'=>1,'blankanswer'=>$term,
        'pin'=>['x'=>4+8*$i,'y'=>50]]+($term==='Co'?['casesensitive'=>'1']:[]);
}
$q=stemStudioCompileQuestion($item,true);
spellingCheck(substr_count($q['control'],'figurelabelwords=1')===count($keys),'Missing new label control');
$full=array_fill(0,count($keys),1);
$zero=array_fill(0,count($keys),0);
checkLabelAttempt($q,$keys,$full,$item);
checkLabelAttempt($q,['NUCLEUS','epidermis','stimulus','pi','beta-actin','μm','Na⁺','K+','Cl−','H_2O','100','Co'],$full,$item);
checkLabelAttempt($q,['νcleus','Eπdermis','Stiμlus','pii','βactin','mum','Na⁻','K−','Cl⁺','H2O','1e2','CO'],$zero,$item);
checkLabelAttempt($q,['ν&ZeroWidthSpace;cleus','π','μ','πi','betaactin','µm','Na','K','Cl','H²O','0100','co'],$zero,$item);
checkLabelAttempt($q,array_fill(0,count($keys),''),$zero,$item);
checkLabelAttempt($q,array_replace($keys,[5=>'Μm']),array_replace($full,[5=>0]),$item);

// The old compiler expanded letters in words and left superscript signs literal.
// Regrading the old control must not reinterpret that saved key.
$old=$q;
$old['control']=str_replace([',figurelabelwords=1','$answer[5] = "μm"','$answer[7] = "K+"','$answer[8] = "Cl-"'],
    ['','$answer[5] = "mum"','$answer[7] = "K⁺"','$answer[8] = "Cl⁻"'],$q['control']);
checkLabelAttempt($old,$keys,$full);
checkLabelAttempt($old,['νcleus','Eπdermis','Stiμlus','pi','beta-actin','mum','Na⁺','K+','Cl-','H_2O','100','Co'],
    [1,1,1,1,1,1,0,0,0,1,1,1]);
$one=['type'=>'string','points'=>1,'prompt'=>'Label 1: ___','blankanswer'=>'Nucleus','blankalt1'=>'Na+'];
$marked=$one+['diagram'=>$diagram];
$markedQuestion=stemStudioCompileQuestion($marked,true);
checkLabelAttempt($markedQuestion,['νcleus'],[0],$marked);
checkLabelAttempt($markedQuestion,['Na⁺'],[1],$marked);
$plain=stemStudioCompileQuestion($one,true);
spellingCheck(!str_contains($plain['control'],'figurelabelwords'),'Plain string control changed');
checkLabelAttempt($plain,['νcleus'],[1]);
checkLabelAttempt($plain,['Na⁺'],[0]);
spellingCheck(normalizemathunicode('2πx−μm⁺⁻')==='2pix-mum⁺⁻','Math normalization changed');
spellingCheck(!preg_match('/Caught error|Warning|Notice|Deprecated/',$engineNoise),'Native diagnostics');
echo "Diagram label spelling: $checks checks passed.\n";
