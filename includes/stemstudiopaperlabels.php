<?php
// Word drops positioned spans and CSS borders. Capture only native, unanswered
// controls before they become writing lines. Processed questions carry neither
// the controls nor the construction marker, so teacher edits survive reopening.
function stemStudioPaperLabels(DOMDocument $doc, DOMXPath $xpath, ?array &$figures): void {
    $angles = [];
    if ($figures !== null) {
        foreach ($xpath->query('//div[@class="studio-diagram"]/div[img and span/strong]') as $frame) {
            stemStudioPaperPins($doc, $xpath, $frame, $figures);
        }
        foreach ($xpath->query('//div[@style="max-width:760px"]/p[starts-with(@class,"studio-angle-draw-")]') as $help) {
            if ($help->parentNode->childNodes->length === 1 &&
                preg_match('/^studio-angle-draw-(left|right)-([15])$/D', $help->getAttribute('class'), $match) &&
                $help->textContent === 'Enter a whole number from 0° to 180°' . ($match[2] === '5' ? ' in steps of 5°.' : '.')) {
                $angles[] = [$help, $match[1] === 'left'];
            }
        }
    }
    stemStudioPaperSpecimen($doc, $xpath);
    foreach ($angles as [$help, $left]) {
        // Replace only the ray just created by the specimen fallback. Never
        // infer its direction from free text, a measured diagram or the key.
        $ray = $help->nextSibling;
        if (!$ray instanceof DOMElement || $ray->tagName !== 'div') continue;
        $label = $left ? _('Starting ray pointing left.') : _('Starting ray pointing right.');
        $src = null;
        if (function_exists('imagecreatetruecolor') && function_exists('imagepng')) {
            $canvas = imagecreatetruecolor(1200, 480);
            imagefill($canvas, 0, 0, 0xffffff);
            $end = $left ? 95 : 1105;
            imagesetthickness($canvas, 5);
            imageline($canvas, 600, 450, $end, 450, 0);
            imagefilledellipse($canvas, 600, 450, 19, 19, 0);
            foreach ([430, 470] as $y) imageline($canvas, $end, 450, $end + ($left ? 36 : -36), $y, 0);
            $src = stemStudioPaperImage($canvas, $figures);
        }
        if ($src === null) {
            $help->appendChild($doc->createTextNode(' ' . $label));
        } else {
            $image = $doc->createElement('img');
            $image->setAttribute('src', $src);
            $image->setAttribute('alt', $label);
            $image->setAttribute('style', 'display:block;max-width:100%;width:520px;height:auto');
            $ray->parentNode->replaceChild($image, $ray);
        }
    }
}

function stemStudioPaperImage(GdImage $canvas, array &$figures): ?string {
    ob_start();
    imagepng($canvas);
    $bytes = ob_get_clean();
    // Detailed photographs can need the entire sheet allowance as PNG.
    if (strlen($bytes) > 400000 && function_exists('imagejpeg')) {
        ob_start();
        imagejpeg($canvas, null, 90);
        $bytes = ob_get_clean();
    }
    if (!$bytes) return null;
    $hash = hash('sha256', $bytes);
    if (!isset($figures[$hash])) {
        $data = base64_encode($bytes);
        $size = array_sum(array_map('strlen', array_column($figures, 'data')));
        if (count($figures) >= 150 || $size + strlen($data) > 2000000) return null;
        $figures[$hash] = stemStudioWorksheetFigure($hash, $data);
    }
    return '#stem-worksheet-figure-' . $hash;
}

// A worksheet can contain arbitrary edited image URLs. Resolve only verified
// embedded bytes or exact application paths issued by the Studio compiler.
function stemStudioPaperSource(string $src, array $figures): ?string {
    $imasroot = $GLOBALS['imasroot'] ?? '';
    if (preg_match('/^#stem-worksheet-figure-([a-f0-9]{64})$/D', $src, $match)) {
        $data = $figures[$match[1]]['data'] ?? null;
        $bytes = is_string($data) && strlen($data) <= 2000000 ? base64_decode($data, true) : false;
        return $bytes && hash_equals($match[1], hash('sha256', $bytes)) ? $bytes : null;
    }
    if (!str_starts_with($src, '/') || str_starts_with($src, '//') || !str_starts_with($src, $imasroot)) return null;
    $path = substr($src, strlen($imasroot));
    if (!preg_match('~^/(?:img/studio/[a-z0-9-]{1,90}|assessment/qimages/studio-([a-f0-9]{64}))\.png$~D', $path, $match) &&
        !in_array($path, array_map(static fn($figure) => '/img/quickscience/' . $figure[0], stemStudioFigures()), true)) return null;
    $file = dirname(__DIR__) . $path;
    if (realpath($file) !== $file || !is_file($file) || !is_readable($file) || filesize($file) > 16000000) return null;
    $bytes = file_get_contents($file);
    return $bytes && (!isset($match[1]) || hash_equals($match[1], hash('sha256', $bytes))) ? $bytes : null;
}

function stemStudioPaperPins(DOMDocument $doc, DOMXPath $xpath, DOMElement $frame, array &$figures): void {
    $image = $xpath->query('./img', $frame)->item(0);
    $pins = $xpath->query('./span[@class="studio-answer-pin" or @class="studio-answer-pin studio-pin-sized"]', $frame);
    if (!$pins->length || $pins->length > 26 || $frame->childNodes->length !== $pins->length + 1) return;
    $positions = $controls = [];
    foreach ($pins as $pin) {
        $number = $xpath->query('./strong', $pin)->item(0)?->textContent ?? '';
        $inputs = $xpath->query('.//input[not(@type="hidden")] | .//select | .//textarea', $pin);
        $name = $inputs->item(0)?->getAttribute('name') ?? '';
        $style = $pin->getAttribute('style');
        if (!preg_match('/^([1-9]|1[0-9]|2[0-6])$/D', $number) || isset($positions[$number]) ||
            $inputs->length !== 1 || $inputs->item(0)->getAttribute('type') !== 'text' ||
            !preg_match('/^qn([0-9]+)$/D', $name, $field) || isset($controls[$name]) ||
            (int)$number !== 1 + (int)$field[1] % 1000 ||
            preg_match_all('/(?:^|;)\s*(?:left|top)\s*:/i', $style) !== 2 ||
            !preg_match('/(?:^|;)position:absolute;left:([0-9]{1,3}(?:\.[0-9]{1,2})?)%;top:([0-9]{1,3}(?:\.[0-9]{1,2})?)%;/',
                $style, $match) || $match[1] > 100 || $match[2] > 100) return;
        $controls[$name] = true;
        $positions[$number] = [(float)$match[1], (float)$match[2]];
    }
    $bytes = stemStudioPaperSource($image->getAttribute('src'), $figures);
    if ($bytes === null) return;
    $src = stemStudioPaperMark($bytes, $positions, $figures);
    if ($src !== null) $image->setAttribute('src', $src);
    foreach ($pins as $pin) $frame->removeChild($pin);
    // Short, plain native captions can sit next to their writing lines.
    // Leave multi-line instructions, rich text and custom markup in place.
    $group = $frame->parentNode;
    $captions = [];
    foreach ($xpath->query('./span[starts-with(@class,"question-part-value-")]', $group) as $marker) {
        $text = $marker->previousSibling;
        $break = $marker->nextSibling;
        if (!$text instanceof DOMText || $text->previousSibling?->nodeName !== 'br' || $break?->nodeName !== 'br' ||
            $marker->hasChildNodes() || !preg_match('/^([1-9][0-9]?)\. ([^\r\n`]{1,15})$/uD', $text->data, $parts) ||
            isset($captions[$parts[1]]) || !isset($positions[$parts[1]]) ||
            $marker->getAttribute('class') !== 'question-part-value-' . ($parts[1] - 1)) continue;
        $captions[$parts[1]] = $parts[2];
        foreach ([$text, $marker, $break] as $node) $group->removeChild($node);
    }
    $group->setAttribute('style', 'padding:0.25em 0');
    $frame->setAttribute('style', 'max-width:640px;break-inside:avoid');
    $image->setAttribute('style', 'display:block;max-width:100%;max-height:320px;height:auto;margin:auto');
    $table = $frame->appendChild($doc->createElement('table'));
    $table->setAttribute('class', 'studio-paper-labels');
    $table->setAttribute('style', 'width:100%;border-collapse:collapse');
    $index = 0;
    foreach ($positions as $number => [$x, $y]) {
        if ($src === null || $index++ % 2 === 0) $row = $table->appendChild($doc->createElement('tr'));
        $cell = $row->appendChild($doc->createElement('td'));
        $cell->setAttribute('style', 'padding:0.35em 0');
        $label = sprintf(_('Part %d'), $number);
        if (isset($captions[$number])) $label .= '. ' . $captions[$number];
        if ($src === null) $label .= ' ' . sprintf(_('(%s%% across, %s%% down from the top left)'), $x, $y);
        $cell->appendChild($doc->createTextNode($label . '  ______________'));
    }
}

// Distances to a finite leader, including its two endpoints.
function stemStudioPaperDistance(array $point, array $start, array $end): float {
    $dx = $end[0] - $start[0];
    $dy = $end[1] - $start[1];
    $x = $point[0] - $start[0];
    $y = $point[1] - $start[1];
    $t = max(0, min(1, ($x * $dx + $y * $dy) / max(1, $dx * $dx + $dy * $dy)));
    return hypot($x - $t * $dx, $y - $t * $dy);
}

// Keep dots at the original coordinates. Try short leaders facing out from
// each group first, refusing crossed lines or a badge over another target.
function stemStudioPaperBadges(array $dots, GdImage $canvas): ?array {
    $width = imagesx($canvas);
    $height = imagesy($canvas);
    $badges = [];
    foreach ($dots as $number => $dot) {
        [$x, $y] = $dot;
        $dx = $dy = 0;
        $dense = false;
        foreach ($dots as $other => [$a, $b]) {
            if ($other === $number) continue;
            $distance = hypot($x - $a, $y - $b);
            if ($distance < 17) return null;
            if ($distance < 80) $dense = true;
            if ($distance < 180) {
                $dx += ($x - $a) / $distance;
                $dy += ($y - $b) / $distance;
            }
        }
        $outward = atan2($dy, $dx);
        foreach ([58, 90, 124, 162, 210] as $length) {
            $best = INF;
            foreach ([0, 1, -1, 2, -2, 3, -3, 4, -4, 5, -5, 6, -6, 7, -7, 8] as $turn) {
                $angle = $outward + $turn * M_PI / 8;
                $cx = (int)round($x + cos($angle) * $length);
                $cy = (int)round($y + sin($angle) * $length);
                if ($cx < 34 || $cy < 34 || $cx > $width - 34 || $cy > $height - 34) continue;
                $badge = [$cx, $cy];
                foreach ($dots as $other => $point) {
                    if ($other !== $number && (hypot($cx - $point[0], $cy - $point[1]) < 42 ||
                        stemStudioPaperDistance($point, $dot, $badge) < 15)) continue 2;
                }
                foreach ($badges as $other => $placed) {
                    if (hypot($cx - $placed[0], $cy - $placed[1]) < 67 ||
                        stemStudioPaperDistance($badge, $dots[$other], $placed) < 39 ||
                        stemStudioPaperDistance($placed, $dot, $badge) < 39) continue 2;
                    // Check the interior too. No potential crossing lies
                    // farther than five pixels from a sample on this line.
                    for ($i = 0; $i < $length; $i += 10) {
                        $point = [$x + ($cx - $x) * $i / $length, $y + ($cy - $y) * $i / $length];
                        if (stemStudioPaperDistance($point, $dots[$other], $placed) < 12) continue 3;
                    }
                }
                // Prefer unused paper to hiding existing labels or lines.
                $ink = abs($turn) * 2;
                for ($u = -30; $u <= 30; $u += 3) {
                    for ($v = -30; $v <= 30; $v += 3) {
                        if ($u * $u + $v * $v > 900) continue;
                        $rgb = imagecolorat($canvas, $cx + $u, $cy + $v);
                        if (($rgb >> 16) + (($rgb >> 8) & 255) + ($rgb & 255) < 600) ++$ink;
                    }
                }
                if ($ink < $best) {
                    $best = $ink;
                    $choice = $badge;
                }
                if ($dense || !$ink) break;
            }
            if ($best !== INF) {
                $badges[$number] = $choice;
                continue 2;
            }
        }
        return null;
    }
    return $badges;
}

function stemStudioPaperMark(string $bytes, array $positions, array &$figures): ?string {
    $font = dirname(__DIR__) . '/katex/fonts/KaTeX_SansSerif-Bold.ttf';
    if (!function_exists('imagettftext') || !function_exists('imagepng') || !is_readable($font)) return null;
    $size = @getimagesizefromstring($bytes);
    if (!$size || !in_array($size[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true) ||
        !$size[0] || !$size[1] || $size[0] * $size[1] > 12000000) return null;
    // Allow for the 528 x 264 pixel Word display box, with a margin to
    // retain targets placed on the boundary.
    $scale = min(1500 / $size[0], 720 / $size[1]);
    $w = max(1, (int)round($size[0] * $scale));
    $h = max(1, (int)round($size[1] * $scale));
    $dots = [];
    foreach ($positions as $number => [$x, $y]) {
        $dots[$number] = [36 + (int)round(($w - 1) * $x / 100), 36 + (int)round(($h - 1) * $y / 100)];
    }
    if (!($source = @imagecreatefromstring($bytes))) return null;
    $canvas = imagecreatetruecolor($w + 72, $h + 72);
    imagefill($canvas, 0, 0, 0xffffff);
    imagecopyresampled($canvas, $source, 36, 36, 0, 0, $w, $h, $size[0], $size[1]);
    unset($source);
    $badges = stemStudioPaperBadges($dots, $canvas);
    if (!$badges) return null;
    foreach ($badges as $number => [$cx, $cy]) {
        [$x, $y] = $dots[$number];
        foreach ([0xffffff => 9, 0 => 4] as $color => $weight) {
            imagesetthickness($canvas, $weight);
            imageline($canvas, $x, $y, $cx, $cy, $color);
            imagefilledellipse($canvas, $x, $y, $weight + 9, $weight + 9, $color);
        }
        imagefilledellipse($canvas, $cx, $cy, 64, 64, 0xffffff);
        imagefilledellipse($canvas, $cx, $cy, 58, 58, 0);
        imagefilledellipse($canvas, $cx, $cy, 50, 50, 0xffffff);
        $text = (string)$number;
        $box = imagettfbbox(26, 0, $font, $text);
        if (!$box || !imagettftext($canvas, 26, 0, $cx - (int)round(($box[0] + $box[2]) / 2),
            $cy - (int)round(($box[1] + $box[7]) / 2), 0, $font, $text)) return null;
    }
    return stemStudioPaperImage($canvas, $figures);
}
