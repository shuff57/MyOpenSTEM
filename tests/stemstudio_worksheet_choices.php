<?php
// Sparse, shuffled choices and literal money amounts in printable packages.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/vendor/vershion/worksheet-package.php';
$checks=0;
function checkPrintable(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}
$html='<div role="group" id="qnwrap0"><label>0</label><label>x &lt; 3</label><label>Other</label><label>5</label></div>'.
    '<div role="group" id="qnwrap1001"><label>5</label><label>0</label><label>7</label><label>8</label></div>';
checkPrintable(stemStudioPaperAnswer('<br/>5<br>0',$html,0)==="A: 0\nD: 5",'Shuffled keys and zero');
checkPrintable(stemStudioPaperAnswer('<br/>5<br/>0',$html,1001)==="A: 5\nB: 0",'Wrong part used for letters');
checkPrintable(stemStudioPaperAnswer('<br/>x &lt; 3<br />5',$html,0)==="B: x < 3\nD: 5",'Inequality lost');
checkPrintable(stemStudioPaperAnswer('<br>0<br>5',str_replace('Other','0',$html),0)==="0\n5",'Duplicate labels assigned letters');
checkPrintable(stemStudioPaperAnswer('<br/>5<br/>6',$html,0)==="5\n6",'Unknown label silently changed');
checkPrintable(stemStudioPaperAnswer('Work<br>Result',$html,0)==="Work\nResult",'Text lines merged');
$text=static fn($value)=>['type'=>'document','content'=>[['type'=>'paragraph','content'=>[['type'=>'text','text'=>$value]]]]];
$question=['id'=>'q','type'=>'short-answer','stem'=>$text('Total price ($) = 6. Find price per notebook ($).'),
    'suggestedAnswer'=>$text('Two for $6 at $3 each.')];
$question['stem']['content'][0]['content'][]=['type'=>'inline-math','source'=>'x^2'];
$new=['format'=>'test-parrot/question-bank','generator'=>['name'=>'MyOpenSTEM','version'=>'2'],
    'bank'=>['name'=>'Currency','questions'=>[$question]]];
$old=$new;
$old['generator']['version']='1';
$old['bank']['questions'][0]['stem']=$text('Calculate $x + 1$ when x equals 3.');
$mixed=vershionWorksheet(['format'=>'test-parrot/package','questionBanks'=>[
    ['id'=>'new','record'=>$new],['id'=>'old','record'=>$old]]]);
[$current,$legacy]=$mixed['questions'];
checkPrintable(str_contains($current['html'],'Total price ($) = 6. Find price per notebook ($).'),'Dollars parsed as a formula');
checkPrintable(str_contains($current['html'],'\(x^2\)'),'Explicit math ignored');
checkPrintable($current['key']==='Two for $6 at $3 each.','Currency key changed');
checkPrintable(str_contains($legacy['html'],'\(x + 1\)'),'Legacy math fences ignored');
echo "$checks worksheet option and package checks passed\n";
