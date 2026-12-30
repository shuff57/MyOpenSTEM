<?php
// Exercise the PDF path with lossless synthetic art, no worksheet or network.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/worksheetpictures.php';
function visibleCheck(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}
$checks=0;
$dir=sys_get_temp_dir().'/picture-'.bin2hex(random_bytes(8));
mkdir($dir,0700);
register_shutdown_function(static function() use ($dir) {
    foreach (glob("$dir/*") as $file) unlink($file);
    rmdir($dir);
});
function visibleSample(int $w,int $h,bool $alpha=false): string {
    $im=imagecreatetruecolor($w,$h);
    imagefilledrectangle($im,0,0,$w,$h,0xffffff);
    imagefilledrectangle($im,18,18,$w-20,$h-20,0x1d7861);
    imageline($im,12,22,45,42,0xcc7755);
    if ($alpha) imagesavealpha($im,true);
    ob_start();
    imagepng($im);
    return ob_get_clean();
}
$png=visibleSample(208,152);
$svg='<svg viewBox="0 0 400 600"><image id="image-1" width="208" height="152" xlink:href="data:image/png;base64,'.
    base64_encode($png).'"/>';
$use='<use xlink:href="#image-1" transform="matrix(0.5, 0, 0, 0.5, 20, 100)"/>';
$rows=stemStudioPictureRows($svg.$use.'</svg>');
visibleCheck(count($rows)===3 && count($rows[2])===1 && $rows[2][0][7]===$png,'Plain RGB picture was lost');
foreach ([$svg,$svg.$use.$use,$svg.str_replace('0.5, 0','0.5, 1',$use),$svg.str_replace('20, 100','330, 100',$use),
    $svg.str_replace('0.5, 20','0.6, 20',$use),str_replace('208','201',$svg).$use,
    str_replace(base64_encode($png),base64_encode(visibleSample(208,152,true)),$svg).$use,
    str_replace(base64_encode($png),base64_encode(substr($png,0,-5)),$svg).$use,
    str_repeat(' ',4000001).$svg.$use] as $bad) {
    visibleCheck(stemStudioPictureRows($bad)===[],'Invalid shape, byte count, transform or alpha channel accepted');
}
if (!stemStudioPdfAvailable() || !is_executable('/usr/bin/pdftocairo') || !is_executable('/usr/bin/pdftoppm')) {
    echo "$checks image format checks passed. Poppler unavailable, skipped the page comparison.\n";
    exit;
}
$pdf="$dir/sample.pdf";
$scan="$dir/visible.png";
file_put_contents($pdf,stemStudioPictureSheet(...$rows));
file_put_contents($scan,stemStudioPdfProcess(['/usr/bin/pdftoppm','-png','-singlefile','-scale-to','1800',$pdf],11000000));
$text='Use the Atwood machine.';
$manifest=stemStudioVisiblePictures($pdf,1,$text,$scan);
visibleCheck($manifest!==null && json_decode($manifest,true)===[[0,60,300,372,528]] && is_file("$dir/picture-0.png"),
    'Visible original was not recovered at its actual page position');
visibleCheck(stemStudioVisiblePictures($pdf,1,'Classify each word.',$scan)===null,'An unrelated page entered the expensive path');
$im=imagecreatefrompng($scan);
imagesetpixel($im,5,5,0x101010);
imagepng($im,$scan);
visibleCheck(stemStudioVisiblePictures($pdf,1,$text,$scan)===$manifest,'Ink outside the diagram changed the match');
imagesetpixel($im,130,362,imagecolorat($im,130,362)^1);
imagepng($im,$scan);
visibleCheck(stemStudioVisiblePictures($pdf,1,$text,$scan)===null,'A one-bit annotation over the diagram was ignored');
imagestring($im,4,125,368,'x = 9',0x000000);
imagepng($im,$scan);
visibleCheck(stemStudioVisiblePictures($pdf,1,$text,$scan)===null,'The embedded image hid a label');
echo "$checks visible picture checks passed\n";
