<?php
// Synthetic native questions only. Run with php tests/stemstudio_portable_images.php.
// The JSON download is a teacher file. The question HTML is the student copy.
if (PHP_SAPI !== 'cli') exit(2);
define('SIM_NAME', 'figureangle');
require __DIR__ . '/sim_engine.php';
require_once __DIR__ . '/../includes/stemstudio.php';
require_once __DIR__ . '/../includes/stemstudioworksheet.php';
$CFG['GEN']['filesigsecret'] = [random_bytes(32)];
$imasroot = '/school';
$checks = 0;
function portableCheck(bool $ok, string $message): void {
    global $checks;
    ++$checks;
    if (!$ok) throw new RuntimeException($message);
}

function portablePicture(int $side = 160, bool $compressed = true, ?int $color = null): string {
    // A palette suffices to exercise the pixel limit without a large canvas.
    if ($side > 3000) {
        $image = imagecreate($side, $side);
        imagecolorallocate($image, random_int(0, 255), random_int(0, 255), random_int(0, 255));
    } else {
        $image = imagecreatetruecolor($side, $side);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, 0xeaf3fc);
        imageellipse($image, $side/2, $side/2, $side-32, $side-32, 0x16638d);
        imagesetpixel($image, 0, 0, $color ?? random_int(0, 0xffffff));
    }
    ob_start();
    imagepng($image, null, $compressed ? 6 : 0);
    return ob_get_clean();
}

// Never replace another run's image. Clean up only our own fixture.
function portableLocal(string $bytes, ?string $name = null): string {
    $file = __DIR__ . '/../assessment/qimages/studio-' . ($name ?? hash('sha256', $bytes)) . '.png';
    $stream = fopen($file, 'xb');
    if (!$stream) throw new RuntimeException('Cannot create isolated picture');
    $digest = hash('sha256', $bytes);
    register_shutdown_function(static function () use ($file,$digest) {
        if (!is_link($file) && is_file($file) && hash_file('sha256', $file) === $digest) unlink($file);
    });
    fwrite($stream, $bytes);
    fclose($stream);
    return $file;
}

function portableQuestion(string $html, int $number = 1): array {
    return ['id'=>sprintf('%016x', $number), 'qid'=>50+$number, 'seed'=>14, 'points'=>2, 'parts'=>[1,1],
        'title'=>'Location '.$number, 'key'=>'PRIVATE KEY '.$number, 'html'=>$html,
        'pageBreak'=>$number===2, 'lines'=>2];
}
function portableSheet(array $questions, array $figures = []): array {
    return stemStudioValidateWorksheet(['title'=>'Classroom diagrams', 'directions'=>'Use a pencil.',
        'questions'=>$questions, 'figures'=>$figures]);
}
function portableNative(string $id, array $positions, array &$media): string {
    global $DBH;
    $item = ['type'=>'multipart', 'title'=>'PRIVATE TITLE', 'prompt'=>'Read the picture.', 'points'=>2,
        'diagram'=>['id'=>$id,'alt'=>'Measure Δ & compare', 'source'=>'PRIVATE SPEC', 'params'=>['text'=>'PRIVATE PARAMETER']]];
    foreach (['Left','Right'] as $i=>$name) {
        $part = ['type'=>'string', 'prompt'=>$name.' ___', 'points'=>1, 'blankanswer'=>'PRIVATE KEY '.($i+1)];
        if ($positions) $part['pin'] = ['x'=>$positions[$i], 'y'=>50];
        $item['parts'][] = $part;
    }
    $native = stemStudioCompileQuestion($item, true);
    $render = stemStudioRender($DBH, $native, 7, true, false);
    portableCheck(empty($render['errors']), 'Native rendering failed');
    return stemStudioWorksheetHtml($render['html'], false, $media);
}

$bytes = portablePicture();
$hash = hash('sha256', $bytes);
$file = portableLocal($bytes);
$id = stemStudioSaveImage($bytes);
portableCheck($id === 'studio-'.$hash, 'Fixture should match a generated picture');
$src = $imasroot . stemStudioFigurePath($id);
$media = [];
$plain = portableNative($id, [], $media);
$crowded = portableNative($id, [50, 50.1], $media);
$pinned = portableNative($id, [15, 85], $media);
portableCheck(str_contains($plain, $src) && str_contains($crowded, $src) &&
    str_contains($crowded, '50.1% across') && count($media) === 1 &&
    str_contains($pinned, '#stem-worksheet-figure-'), 'Expected two local and one marked picture');
$local = portableSheet([portableQuestion($crowded, 3), portableQuestion($pinned, 2), portableQuestion($plain)], $media);
$snapshot = $local;
$portable = stemStudioPortableWorksheet($local);
$ref = '#stem-worksheet-figure-'.$hash;
portableCheck($local === $snapshot && stemStudioValidateWorksheet($local) === $local, 'Local preview changed');
portableCheck(count($portable['figures']) === 2 && !array_diff_key($media, $portable['figures']) &&
    stemStudioPaperSource($ref, $portable['figures']) === $bytes, 'Image lost, recompressed or duplicated');
foreach ($local['questions'] as $i=>$question) {
    $question['html'] = str_replace($src, $ref, $question['html']);
    portableCheck($portable['questions'][$i] === $question, 'Order, layout, key, heading or points changed');
    portableCheck(str_contains($question['html'], 'alt="Measure Δ &amp; compare"') &&
        !preg_match('~PRIVATE|qimages|<input|<button|<textarea|<select|data-|qn100~', $question['html']),
        'Unwanted metadata, control, key or local path in student print');
}

function portableDenied(string $html, string $reason, array $media = []): void {
    $sheet = portableSheet([portableQuestion($html)], $media);
    try {
        stemStudioPortableWorksheet($sheet);
        throw new RuntimeException('Expected a refusal: '.$reason);
    } catch (InvalidArgumentException $e) {
        portableCheck(str_contains(strtolower($e->getMessage()), $reason) &&
            !str_contains($e->getMessage(), 'qimages'), 'Unclear failure or private path: '.$e->getMessage());
    }
}

// A substring in text, another attribute or an unrelated URL must not cause
// a local read or a change to the author's image. No requests leave PHP.
$unrelated = '<p>File reference '.$src.'</p><img alt="'.$src.'" src="/school/img/studio/spring.png">';
foreach (['https://remote.invalid'.$src, '//remote.invalid'.$src, 'file://'.$file, $src.'?resize=1',
    $src.'#sample', str_replace('/school/', '/', $src), str_replace('/qimages/', '/qimages/../qimages/', $src),
    str_replace('studio-', 'studio-%00', $src), str_replace('studio-', 'other-', $src)] as $url) {
    $unrelated .= '<img src="'.$url.'" alt="Other">';
}
$unchanged = portableSheet([portableQuestion($unrelated)]);
portableCheck(stemStudioPortableWorksheet($unchanged) === $unchanged, 'An edited URL became an embedded image');
$multi = portableSheet([portableQuestion($unrelated.'<img src="'.$src.'"><img src="'.$src.'">')]);
$copy = stemStudioPortableWorksheet($multi);
portableCheck(count($copy['figures']) === 1 && substr_count($copy['questions'][0]['html'], $ref) === 2 &&
    str_starts_with($copy['questions'][0]['html'], $unchanged['questions'][0]['html']), 'Unexpected replacement outside image src');
portableDenied('<img src="'.$src.'" srcset="https://remote.invalid/image 2x">', 'multiple sources');
portableDenied('<picture><source srcset="https://remote.invalid/image"><img src="'.$src.'"></picture>', 'multiple sources');

// Simulate another installation. Only the bytes in the editable download survive.
$encoded = json_encode(['format'=>'myopenstem/worksheet','version'=>1,'worksheet'=>$portable], JSON_THROW_ON_ERROR);
unlink($file);
portableDenied($plain, 'missing');
$imasroot = '';
$opened = stemStudioValidateWorksheet(json_decode($encoded, true, 32, JSON_THROW_ON_ERROR)['worksheet']);
portableCheck($opened === $portable && stemStudioPortableWorksheet($opened) === $portable &&
    stemStudioPaperSource($ref, $opened['figures']) === $bytes, 'Reopening required the original image');
$opened['questions'] = [$opened['questions'][1]];
portableCheck(stemStudioValidateWorksheet($opened)['figures'] === $media, 'Removing the last use left an orphaned image');

function portableTag(string $hash): string {
    return '<img src="/assessment/qimages/studio-'.$hash.'.png" alt="Profile">';
}
$badId = bin2hex(random_bytes(32));
portableLocal($bytes, $badId);
portableDenied(portableTag($badId), 'changed');
$wrong = 'An editable diagram is not a filename. '.bin2hex(random_bytes(8));
portableLocal($wrong);
portableDenied(portableTag(hash('sha256', $wrong)), 'changed');
$headerOnly = substr($bytes, 0, 33)."\0\0\0\x10teST".random_bytes(8);
portableLocal($headerOnly);
portableDenied(portableTag(hash('sha256', $headerOnly)), 'decoded');
$target = tmpfile();
fwrite($target, $bytes);
fflush($target);
if (function_exists('symlink')) {
    portableCheck(symlink(stream_get_meta_data($target)['uri'], $file), 'Cannot construct link fixture');
    try {portableDenied(portableTag($hash), 'changed');}
    finally {unlink($file);}
}

// Local preview and save remain usable when an editable copy would exceed
// the count, encoded byte or pixel budgets. Repeated figures count once.
$first = portablePicture(560, false);
$second = portablePicture(560, false);
$firstHash = hash('sha256', $first);
$secondHash = hash('sha256', $second);
portableLocal($first);
$large = portableTag($firstHash);
$one = stemStudioPortableWorksheet(portableSheet([portableQuestion($large.$large)]));
portableCheck(count($one['figures']) === 1, 'Double-counted repeated PNG');
$other = [$secondHash=>['data'=>base64_encode($second)]];
portableDenied('<img src="#stem-worksheet-figure-'.$secondHash.'">'.$large, 'limits', $other);
foreach ([[740,false], [3500,true]] as [$side,$compress]) {
    $huge = portablePicture($side, $compress);
    portableLocal($huge);
    portableDenied(portableTag(hash('sha256', $huge)), 'limits');
}
$full = [];
$refs = '';
for ($i=0; $i<150; ++$i) {
    $pixel = portablePicture(36, true, $i);
    $digest = hash('sha256', $pixel);
    $refs .= '<img src="#stem-worksheet-figure-'.$digest.'">';
    $full[$digest] = ['data'=>base64_encode($pixel)];
}
portableDenied($refs.$large, 'limits', $full);
echo "$checks portable worksheet image, privacy and size checks passed\n";
