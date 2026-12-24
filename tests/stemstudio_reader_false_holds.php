<?php
// Two good readings that were held, and the controls that must stay held.
require_once __DIR__.'/../includes/worksheettrace.php';
function check(bool $ok,string $what): void { if (!$ok) { fwrite(STDERR,"FAIL $what\n"); exit(1); } }

$units=fn(string $t)=>stemStudioPrintedRequirements($t)['supplyUnits']??false;
foreach (['Use the units in the heading.','Use the units shown on the axis.','Please use the units in the column headings.'] as $t)
    check(!$units($t),"pointer to a heading: $t");
foreach (['Use the units in the heading and write them after each number.','Include units. Use the units in the heading.',
    'Write each value and use the units in the heading.','Use the correct units.','Give the units in the heading.'] as $t)
    check($units($t),"units still required: $t");

$q=['type'=>'multipart','prompt'=>'Study the chart E9. Find each marked reading.',
    'responseLayout'=>['owner'=>0,'fields'=>[['kind'=>'value'],['kind'=>'value']]],
    'parts'=>[['type'=>'number','prompt'=>'(a) Reading at the 15-second mark: ___'],['type'=>'number','prompt'=>'(b) Reading at the 5-second mark: ___']]];
check(stemStudioTraceRequests($q)===[15,5],'readings at a named mark');
foreach (['Mark the reading at 15 seconds.','Reading at the 15-second mark you added: ___','Put a mark at the 15-second mark. Reading: ___'] as $t) {
    $bad=$q; $bad['parts'][0]['prompt']=$t;
    check(!isset(stemStudioTraceRequests($bad)[0]),"no chart check: $t");
}

// A heavy minus sign drawn exactly twice as wide as it is tall.
$font=stemStudioFlowFonts()[0];
$bold=preg_replace('/(?:-Regular)?\.ttf$/D','-Bold.ttf',$font);
foreach ([['6',-6],['14',-14]] as [$digits,$want]) {
    $im=imagecreatetruecolor(120,52); imagefill($im,0,0,0xffffff);
    $box=imagettfbbox(22,0,$bold,$digits); $h=$box[1]-$box[7];
    imagettftext($im,22,0,30,38,0,$bold,$digits);
    imagefilledrectangle($im,18,38-intdiv($h,2),25,38-intdiv($h,2)+3,0);
    check(stemStudioScaleNumber($im,['x'=>0,'y'=>0,'width'=>120,'height'=>52])===$want,"bold minus $want");
}
echo "reader false holds: passed\n";
