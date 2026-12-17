<?php
// Run in the disposable PHP test worker with GD.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/stemstudioconversion.php';

function slopeTestPage(int $dx,int $dy,bool $marked=false,bool $extra=false,bool $arrows=false): string {
    $im=imagecreatetruecolor(320,320);
    imagefill($im,0,0,0xffffff);
    for ($i=40;$i<=280;$i+=24) {
        imageline($im,$i,40,$i,280,0x777777);
        imageline($im,40,$i,280,$i,0x777777);
    }
    imageline($im,16,160,304,160,0);
    imageline($im,160,16,160,304,0);
    $scale=120/max(abs($dx),abs($dy));
    imagesetthickness($im,2);
    imageline($im,round(160-$scale*$dx),round(160+$scale*$dy),round(160+$scale*$dx),round(160-$scale*$dy),0x0000ff);
    if ($marked) foreach ([-1,1] as $s)
        imagefilledellipse($im,160+$s*$dx*24,160-$s*$dy*24,14,14,0x0000ff);
    if ($arrows) foreach ([-1,1] as $s) {
        imagefilledpolygon($im,[160+$s*124,160,160+$s*114,155,160+$s*114,165],0x0000ff);
        imagefilledellipse($im,160+$s*48,160,10,10,0x0000ff);
    }
    if ($extra) imageline($im,40,80,280,180,0x0000ff);
    ob_start();
    imagepng($im);
    return ob_get_clean();
}
foreach ([[1,1,'1'],[2,-1,'-1/2'],[1,-4,'-4'],[3,2,'2/3'],[2,3,'3/2'],[1,0,'0']] as [$dx,$dy,$key]) {
    foreach ([true,false] as $marked) {
        $plots=stemStudioSlopePlots(slopeTestPage($dx,$dy,$marked));
        if (count($plots)!==1 || $plots[0]['slope']!==$key || count($plots[0]['markers'])!==($marked?2:0))
            throw new Exception('Slope or marker mismatch '.json_encode([$dx,$dy,$marked,$plots]));
    }
}
$both=stemStudioSlopePlots(slopeTestPage(1,0,false,false,true));
if (count($both)!==1 || $both[0]['markers']!==[[-2,0],[2,0]]) throw new Exception('Dots with arrowheads');
foreach ([slopeTestPage(2,1,false,true),slopeTestPage(0,1),'bad bytes'] as $invalid)
    if (stemStudioSlopePlots($invalid)!==[]) throw new Exception('Accepted ambiguous graph');
echo "Slope, marker and rejection tests passed\n";
$scan=slopeTestPage(2,1,true);
$plots=stemStudioSlopePlots($scan);
if (!str_ends_with(stemStudioCroppedSlopeKey($scan,$plots)??'','1/2.')) throw new Exception('Missing crop proposal');
foreach (['invalid',slopeTestPage(2,-1,true),slopeTestPage(2,1,false),slopeTestPage(2,1,true,true)] as $bad)
    if (stemStudioCroppedSlopeKey($bad,$plots)!==null) throw new Exception('Unmatched slope crop');
$conflict=['type'=>'number','prompt'=>'Find the slope of each line.','number'=>'3','slopeConflict'=>true];
stemStudioRecordCheck($conflict,'blind');
if (isset($conflict['answerSeal']) || stemStudioVerification($conflict)!==null) throw new Exception('Conflicting slope approved');
