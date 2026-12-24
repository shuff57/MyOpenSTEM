<?php
// Offline V2 student submissions to real graded figure questions.
if (PHP_SAPI!=='cli') exit(2);
$axes=['x'=>['label'=>'Time','min'=>0,'max'=>10,'step'=>1,'divisions'=>2],
       'y'=>['label'=>'Height','min'=>0,'max'=>10,'step'=>1,'divisions'=>2]];
// The same three images saved by the gradebook sandbox.
$choices=[];
foreach (['sphere','cone','cylinder'] as $n=>$name) {
    $img=imagecreatefrompng(__DIR__."/../img/studio/$name.png");
    imagesavealpha($img,true);
    ob_start();
    imagepng($img);
    $choices[]=['id'=>'studio-'.hash('sha256',ob_get_clean()),'alt'=>$name,'credit'=>[0,40,100][$n]];
}
$questions=[
    ['type'=>'figuretarget','targetImage'=>['id'=>'cell-diagram','alt'=>'Cell'],
        'zones'=>[['x'=>50,'y'=>20,'rx'=>5,'ry'=>5,'credit'=>100],['x'=>75,'y'=>85,'rx'=>4,'ry'=>4,'credit'=>25]]],
    ['type'=>'plantcell','targets'=>['wall','nucleus'],'partial'=>true],
    ['type'=>'flower3d','targets'=>['stalk','stigma'],'partial'=>true,'partWeights'=>['stalk'=>3,'stigma'=>1]],
    ['type'=>'figureviews','views'=>$choices],
    ['type'=>'figureangle','angle'=>['mode'=>'draw','start'=>30,'side'=>'left','scale'=>'double','step'=>5,'readout'=>true],
        'target'=>125,'tolerance'=>0,'near'=>['tolerance'=>5,'percent'=>70]],
    ['type'=>'figuretriangle','partial'=>true,'triangle'=>['base'=>10,'offset'=>5,'height'=>7],'solution'=>['offset'=>-1.25,'height'=>4.75],
        'criteria'=>[['measure'=>'area','weight'=>3,'tolerance'=>0],['measure'=>'offset','weight'=>1,'tolerance'=>0.1]]],
    ['type'=>'figuregrid','grid'=>[2,7,9,14,14,2],'solution'=>[3,8,8,13,13,3],'partial'=>true,'showMeasurements'=>true,
        'criteria'=>[['measure'=>'area','weight'=>3,'tolerance'=>0],['measure'=>'perimeter','weight'=>1,'tolerance'=>0]]],
    ['type'=>'figurepoints','labels'=>'AB','min'=>0,'max'=>6,'targets'=>[[0,2,1],[3,4,1]],'scoring'=>'axis'],
    ['type'=>'figurepoints','labels'=>'AB','graph'=>$axes+['locks'=>[[0,null],[null,null]]],
        'targets'=>[[0,2,1],[3.5,4,1]],'scoring'=>'axis'],
    ['type'=>'figurepoints','labels'=>'ABCD','graph'=>$axes+['mode'=>'segments','pick'=>'many','vertices'=>[[0,0],[1,2],[2,2],[3,4]]],
        'targets'=>[[1,3],[3,1]],'scoring'=>'segment'],
    ['type'=>'string','blankanswer'=>'wrong','prompt'=>'Type the requested word ___.'],
];
define('GRADEBOOK_FIXTURE_ITEMS',array_map(static fn($q)=>$q+['points'=>1,'prompt'=>'Provide the requested answer.'],$questions));
require __DIR__.'/stemstudio_gradebook.php';
copy("$root/includes/stemstudiotrial.php","$dir/includes/stemstudiotrial.php");
require "$dir/includes/stemstudiotrial.php";
function pasteSubmission(array $values,array $expected): void {
    global $DBH,$items;
    $DBH->exec('DELETE FROM imas_assessment_records');
    gradebookRequest('startassess',200,200);
    $out=gradebookSubmit(200,$values);
    gradebookCheck(empty($out['error']) && empty($out['scoreerrors']),'Failed to submit figures');
    if (strpbrk($values[0],"\r\n")!==false) {
        $view=gradebookRequest('startassess',200,200);
        foreach (array_slice($values,0,10) as $n=>$text) {
            $visible=str_replace(["\r","\n"],' ',$text);
            gradebookCheck(str_contains($view['questions'][$n]['html'],'value="'.$visible.'"'),
                "Text box would join characters in question $n");
        }
    }
    $row=$DBH->query('SELECT scoreddata FROM imas_assessment_records')->fetchColumn();
    $qs=json_decode(gzuncompress($row),true,64,JSON_THROW_ON_ERROR)['assess_versions'][0]['questions'];
    foreach ($expected as $n=>$credit) {
        $preview=stemStudioTrial($DBH,$items[$n],['qn0'=>$values[$n]],true);
        gradebookCheck((float)($preview['parts'][0]['credit']??-1)===(float)$credit,"Wrong trial score for question $n");
        $attempt=$qs[$n]['question_versions'][0]['tries'][0][0];
        gradebookCheck((float)$attempt['raw']===(float)$credit,"Wrong raw score for question $n");
        if ($n<10) gradebookCheck($attempt['stuans']===$values[$n],"Changed stored answer for question $n");
    }
}
$all=array_fill(0,11,1);
$none=array_fill(0,10,0);
pasteSubmission([...array_fill(0,10,''),'wrong'],[...$none,1]);
pasteSubmission(['30,79','2','2','1','5','1,1','1,1,2,1,1,2','2,1;4,3','0,8;1,8','bc','wrong'],[...$none,1]);
pasteSubmission(["50\u{a0},\t20","7,\t3","10\u{202f},5",'3',"125\t°","(−1.25,\t4.75)",'3,8,8,13,13,3','0,2;3,4','0,2;3.5,4',"BA,\tcd",'wrong'],$all);
pasteSubmission(["75\t,85",'3','10','2','120°','−1.25,6','3,8,8,13,13,3','0,2;-','0,2;-','ab','wrong'],
    [.25,.5,.75,.4,.7,.25,1,.5,.5,.75,1]);
pasteSubmission(["5\t0,20",'7,3,7',"1\t0,5",'33',"12\t5°","-1.2\t5,4.75","3,8,8,1\t3,13,3",'0,2;3,4;','0,2;3.5,4;','AB,BA,CD','wrong'],[...$none,1]);
pasteSubmission(["5\n0,20",'7,3,7',"1\r0,5",'33',"12\r\n5°","-1.2\n5,4.75","3,8,8,1\r3,13,3",'0,2;3,4;',"0,2;3.\n5,4","A\nB,CD",'wrong'],[...$none,1]);
foreach (["wro\tng",'wro&ZeroWidthSpace;ng',"wro\fng","wro\vng","\fwrong\f",'wrong','incorrect'] as $bad)
    pasteSubmission([...array_fill(0,10,$bad),'wrong'],[...$none,1]);
echo "$checks native figure literal checks passed\n";
