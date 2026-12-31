<?php
require_once __DIR__.'/stemstudiopdf.php';

// A worksheet may contain the original, lossless export from a figure
// editor. Keep the native pixels only if painting the image by itself
// reproduces the visible scan. In particular, overprinted labels, masks,
// clipping and opaque annotations cannot be dropped in favour of a clean
// but different image hidden under them.
function stemStudioPictureRows(string $svg): array {
    if (strlen($svg)>4000000 ||
        !preg_match('/<svg [^>]*viewBox="0 0 (\d{2,4}) (\d{2,4})"/',$svg,$size)) return [];
    $width=(int)$size[1];
    $height=(int)$size[2];
    if (!$width || !$height) return [];
    $count=preg_match_all('~<image id="([a-z]+-?\d+)"(?: x="0" y="0")? width="(\d{2,4})" height="(\d{2,4})" '.
        'xlink:href="data:image/png;base64,([a-zA-Z0-9+/=]++)"~',$svg,$images,PREG_SET_ORDER);
    if (!$count || $count>10) return [];
    $rows=[];
    $pixels=0;
    $n='(\d{1,4}(?:\.\d{1,10})?)';
    foreach ($images as [,$id,$w,$h,$data]) {
        $w=(int)$w;
        $h=(int)$h;
        if (min($w,$h)<120 || $w*$h>2400000 ||
            preg_match_all('~<use xlink:href="#'.$id.'" transform="matrix\('.$n.',\h*0,\h*0,\h*'.$n.',\h*'.$n.',\h*'.$n.'\)"~',
                $svg,$use,PREG_SET_ORDER)!==1) continue;
        [,$sx,$sy,$x,$y]=$use[0];
        if ($sx!==$sy || $sx<=0 || $x+$w*$sx>$width || $y+$h*$sy>$height ||
            min($w,$h)*$sx*1800/max($width,$height)<90) continue;
        $png=base64_decode($data,true);
        // Accept only 8-bit RGB, non-interlaced PNGs emitted by Poppler.
        if (!$png || strlen($png)>1200000 || substr($png,0,29)!=="\x89PNG\r\n\x1a\n".
            pack('N',13).'IHDR'.pack('NN',$w,$h)."\x08\x02\0\0\0") continue;
        $stream='';
        for ($offset=8;$offset+12<=strlen($png);$offset+=12+$length) {
            $length=unpack('N',$png,$offset)[1];
            if ($offset+12+$length>strlen($png)) continue 2;
            if (substr($png,$offset+4,4)==='IDAT') $stream.=substr($png,$offset+8,$length);
        }
        if ($stream==='' || $offset!==strlen($png)) continue;
        if (($pixels+=$w*$h)>8000000) return [];
        $rows[]=[$w,$h,(float)$x,(float)$y,$w*$sx,$h*$sy,$stream,$png];
    }
    return $rows?[$width,$height,$rows]:[];
}

// Build a private comparison sheet using just the RGB image streams.
// All operators, object references and resource names are generated here.
// No PDF object or drawing command comes from the uploaded document.
function stemStudioPictureSheet(int $width,int $height,array $rows): string {
    $pdf="%PDF-1.4\n";
    $offsets=[];
    $put=static function (string $body) use (&$pdf,&$offsets) {
        $offsets[]=strlen($pdf);
        $pdf.=count($offsets)." 0 obj\n".$body."\nendobj\n";
    };
    $commands=$names='';
    foreach ($rows as $i=>[,, $x,$y,$w,$h]) {
        $names.=sprintf('/I%d %d 0 R ',$i,$i+5);
        $commands.=sprintf("q %.7F 0 0 %.7F %.7F %.7F cm /I%d Do Q\n",$w,$h,$x,$height-$y-$h,$i);
    }
    $put('<< /Type /Catalog /Pages 2 0 R >>');
    $put('<< /Type /Pages /Kids [3 0 R] /Count 1 >>');
    $put("<< /Type /Page /Parent 2 0 R /MediaBox [0 0 $width $height] /Contents 4 0 R /Resources << /XObject << $names >> >> >>");
    $put('<< /Length '.strlen($commands)." >>\nstream\n".$commands.'endstream');
    foreach ($rows as [$w,$h,,,,,$stream]) {
        $put("<< /Type /XObject /Subtype /Image /Width $w /Height $h /BitsPerComponent 8 /ColorSpace /DeviceRGB ".
            "/Filter /FlateDecode /DecodeParms << /Predictor 15 /Colors 3 /Columns $w /BitsPerComponent 8 >> ".
            '/Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream");
    }
    $start=strlen($pdf);
    $count=count($offsets)+1;
    $pdf.="xref\n0 $count\n0000000000 65535 f \n";
    foreach ($offsets as $offset) $pdf.=sprintf("%010d 00000 n \n",$offset);
    return $pdf."trailer\n<< /Size $count /Root 1 0 R >>\nstartxref\n$start\n%%EOF\n";
}

function stemStudioVisiblePictures(string $pdf,int $page,string $text,string $scan): ?string {
    if (!preg_match('/\b(?:Atwood|pulley|rock (?:cycle|layers)|folded layers|soil texture|inclined plane|free.body diagram)\b/i',$text) ||
        !is_executable('/usr/bin/pdftocairo')) return null;
    try {
        $rows=stemStudioPictureRows(stemStudioPdfProcess(['/usr/bin/pdftocairo','-svg','-f',(string)$page,'-l',(string)$page,
            $pdf,'-'],4000000));
        if (!$rows) return null;
        [$width,$height,$images]=$rows;
        $dir=dirname($pdf);
        $file=$dir.'/pictures.pdf';
        if (!file_put_contents($file,stemStudioPictureSheet(...$rows))) return null;
        $copy=stemStudioPdfProcess(['/usr/bin/pdftoppm','-scale-to','1800','-png','-singlefile',$file],11000000);
        $source=@imagecreatefrompng($scan);
        $test=@imagecreatefromstring($copy);
        if (!$test || !$source || imagesx($source)!==imagesx($test) || imagesy($source)!==imagesy($test) ||
            !imageistruecolor($source) || !imageistruecolor($test)) return null;
        $scale=1800/max($width,$height);
        $manifest=[];
        foreach ($images as $i=>[,, $x,$y,$w,$h,,$png]) {
            // Compare every fully covered pixel. Sub-pixel differences at
            // the outer white border are outside the printed content.
            $l=(int)ceil($x*$scale);
            $t=(int)ceil($y*$scale);
            $r=(int)floor(($x+$w)*$scale);
            $b=(int)floor(($y+$h)*$scale);
            if ($r>imagesx($test) || $b>imagesy($test)) continue;
            foreach ($images as $j=>[,, $u,$v,$a,$c]) {
                if ($j!==$i && $u<$x+$w && $u+$a>$x && $v<$y+$h && $v+$c>$y) continue 2;
            }
            for ($row=$t;$row<$b;++$row) for ($col=$l;$col<$r;++$col) {
                if (imagecolorat($source,$col,$row)!==imagecolorat($test,$col,$row)) continue 3;
            }
            if (file_put_contents("$dir/picture-$i.png",$png)===strlen($png)) $manifest[]=[$i,$l,$t,$r,$b];
        }
        return $manifest?json_encode($manifest,JSON_THROW_ON_ERROR):null;
    } catch (RuntimeException | InvalidArgumentException | ValueError | JsonException $e) {
        return null;
    }
}
