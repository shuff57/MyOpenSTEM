<?php
// One original worksheet page for a teacher's review request. The server keeps
// no page images: the browser sends the file it still holds, and nothing here
// is stored unless the correction log saves that one page.
require_once __DIR__.'/stemstudiopdf.php';
require_once __DIR__.'/stemstudiousage.php';
require_once __DIR__.'/stemstudioworksheetmodels.php';
require_once __DIR__.'/stemstudiocost.php';

const STEM_STUDIO_REVIEW_IMAGE_SIDE=2000;
const STEM_STUDIO_REVIEW_IMAGE_BYTES=3500000;

function stemStudioReviewReconnect(): string {
    return _('Reconnect the original worksheet, then try again.');
}

// Only a real upload in this request. Never a path or URL named by the browser.
function stemStudioReviewUpload(array $files): string {
    $file=$files['file']??[];
    if (($file['error']??-1)!==UPLOAD_ERR_OK || !is_string($file['tmp_name']??null) ||
        !is_uploaded_file($file['tmp_name']) || $file['size']>STEM_STUDIO_PDF_MAX_BYTES) {
        throw new InvalidArgumentException(stemStudioReviewReconnect());
    }
    return $file['tmp_name'];
}

function stemStudioReviewMime(string $path): string {
    $mime=is_file($path) && filesize($path)<=STEM_STUDIO_PDF_MAX_BYTES ?
        (new finfo(FILEINFO_MIME_TYPE))->file($path) : '';
    if (!in_array($mime,['application/pdf','image/png','image/jpeg','image/webp'],true)) {
        throw new InvalidArgumentException(_('Choose the original PDF, PNG, JPEG or WebP worksheet.'));
    }
    return $mime;
}

// A phone photo records its rotation instead of turning the pixels. Browsers
// apply it, so the model must see the same upright page.
function stemStudioJpegOrientation(string $bytes): int {
    if (!str_starts_with($bytes,"\xff\xd8")) return 1;
    $end=min(strlen($bytes),262144);
    for ($i=2;$i+10<=$end && $bytes[$i]==="\xff";$i+=2+$length) {
        $marker=ord($bytes[$i+1]);
        if ($marker===0xda) break;
        $length=unpack('n',substr($bytes,$i+2,2))[1];
        if ($marker!==0xe1 || substr($bytes,$i+4,6)!=="Exif\0\0") continue;
        $tiff=substr($bytes,$i+10,max(0,$length-8));
        $little=str_starts_with($tiff,'II');
        $read=static function (int $at,int $size) use ($tiff,$little): int {
            if ($at<0 || $at+$size>strlen($tiff)) return 0;
            return unpack($size===2?($little?'v':'n'):($little?'V':'N'),substr($tiff,$at,$size))[1];
        };
        $offset=$read(4,4);
        $count=min(200,$read($offset,2));
        for ($n=0;$n<$count;$n++) {
            $entry=$offset+2+12*$n;
            if ($read($entry,2)!==0x0112) continue;
            $value=$read($entry+8,2);
            return $value>=1 && $value<=8 ? $value : 1;
        }
        break;
    }
    return 1;
}

function stemStudioReviewUpright(GdImage $image,int $orientation): GdImage {
    // EXIF 5-8 are transposed. imagerotate turns counter-clockwise.
    $turn=match ($orientation) {3,4=>180, 5,6=>270, 7,8=>90, default=>0};
    if (in_array($orientation,[2,4,5,7],true)) imageflip($image,IMG_FLIP_HORIZONTAL);
    return $turn ? (imagerotate($image,$turn,0) ?: $image) : $image;
}

// A PNG on a white ground, small enough for one model request.
function stemStudioReviewPng(GdImage $image,int $side=STEM_STUDIO_REVIEW_IMAGE_SIDE,
        int $maxBytes=STEM_STUDIO_REVIEW_IMAGE_BYTES): string {
    $width=imagesx($image);
    $height=imagesy($image);
    $scale=min(1,$side/max($width,$height));
    for ($i=0;$i<8;$i++,$scale*=0.8) {
        $w=max(1,(int)round($width*$scale));
        $h=max(1,(int)round($height*$scale));
        $out=imagecreatetruecolor($w,$h);
        imagefill($out,0,0,imagecolorallocate($out,255,255,255));
        imagecopyresampled($out,$image,0,0,0,0,$w,$h,$width,$height);
        ob_start();
        imagepng($out,null,9);
        $png=(string)ob_get_clean();
        if ($png!=='' && strlen($png)<=$maxBytes) return $png;
    }
    throw new InvalidArgumentException(_('This page image is too detailed to check. Use a smaller scan.'));
}

// A missing file or page is an error the teacher can fix, never a guess.
function stemStudioReviewPage(string $path,int $page): array {
    if ($page<1) throw new InvalidArgumentException(_('This question has no source page to compare.'));
    $mime=stemStudioReviewMime($path);
    if ($mime==='application/pdf') {
        $preview=stemStudioCropPreview($path,$page);
        $image=imagecreatefromstring((string)base64_decode($preview['png'],true));
        $pages=$preview['pages'];
    } else {
        if ($page!==1) {
            throw new InvalidArgumentException(sprintf(_('This image is one page. Reconnect the PDF that has page %d.'),$page));
        }
        $bytes=(string)file_get_contents($path);
        $info=@getimagesizefromstring($bytes);
        $image=$info && $info[0]*$info[1]<=20000000 ? @imagecreatefromstring($bytes) : false;
        if ($image && $mime==='image/jpeg') {
            $image=stemStudioReviewUpright($image,stemStudioJpegOrientation($bytes));
        }
        $pages=1;
    }
    if (!$image) throw new InvalidArgumentException(_('Choose a readable image up to 20 megapixels.'));
    return ['png'=>stemStudioReviewPng($image),'mime'=>$mime,'pages'=>$pages,'page'=>$page];
}

function stemStudioReviewImage(string $png): array {
    return ['type'=>'image','source'=>['type'=>'base64','media_type'=>'image/png','data'=>base64_encode($png)]];
}

// Metered model work on the worksheet route, as redrawCrop does it. The
// session is released first, and the route is off again however this ends.
// The import record is left alone, so no running import is disturbed.
function stemStudioReviewModelRun(?string $usageDir,string $purpose,callable $release,callable $work): array {
    // enabled() and ready() first: an active route with neither recurses.
    if (!$usageDir || !StemStudioWorksheetModels::enabled() || !StemStudioWorksheetModels::ready()) {
        throw new InvalidArgumentException(_('Configure worksheet inference and cost tracking first.'));
    }
    ignore_user_abort(true);
    if (function_exists('set_time_limit')) set_time_limit(600);
    $release();
    $meter=null;
    $success=false;
    try {
        StemStudioWorksheetModels::$active=true;
        $meter=StemStudioUsage::$active=new StemStudioUsage($usageDir,'cheaper');
        $meter->stage='source';
        // The cost reader knows this route: a few calls outside any import.
        $meter->write(['route'=>'redraw','purpose'=>$purpose]);
        $result=$work();
        $success=true;
    } finally {
        StemStudioUsage::$active=null;
        StemStudioWorksheetModels::$active=false;
        if ($meter) $meter->write(['finished'=>time(),'questions'=>0,'success'=>$success]);
    }
    $row=stemStudioImportCost($meter->path);
    return [$result,['calls'=>$row['attempts'],'nano'=>$row['nano'],'models'=>array_keys($row['models'])]];
}
