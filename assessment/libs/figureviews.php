<?php
// Render only the ordered student figures. All credit decisions stay in the server-side String scorer.
global $allowedmacros;
array_push($allowedmacros, 'figureviewssetup', 'figureviewsscore', 'figureviewspartial', 'figureviewskey');

function figureviewsinput($stua, $part) {
    if (is_array($stua)) $stua = $part === null ? '' : ($stua[$part] ?? '');
    return is_scalar($stua) ? trim((string)$stua) : '';
}

function figureviewscredits($credits) {
    if (!is_array($credits) || !array_is_list($credits) || count($credits) < 2 || count($credits) > 8) return [];
    $result = [];
    foreach ($credits as $n) {
        if (!is_numeric($n) || (float)$n !== (float)(int)$n || $n < 0 || $n > 100) return [];
        $result[] = (int)$n;
    }
    return in_array(100, $result, true) ? $result : [];
}

function figureviewspoints($input, $credits) {
    return preg_match('/^[1-8]$/D', $input) ? (figureviewscredits($credits)[(int)$input-1] ?? 0) : 0;
}

function figureviewsscore($stua, $credits, $part = null) {
    $input = figureviewsinput($stua, $part);
    if (figureviewspoints($input, $credits) === 100) return $input;
    // The key for a wrong response must never match the response itself.
    return strcasecmp($input, 'wrong') === 0 ? 'incorrect' : 'wrong';
}

function figureviewspartial($stua, $credits, $part = null) {
    $input = figureviewsinput($stua, $part);
    $percent = figureviewspoints($input, $credits);
    return ($percent > 0 && $percent < 100) ? [$input, $percent / 100] : [];
}

function figureviewskey($credits) {
    $labels = [];
    foreach (figureviewscredits($credits) as $i => $n) {
        if ($n === 100) $labels[] = 'Figure ' . ($i + 1);
    }
    return $labels ? implode(' or ', $labels) : 'Check the figure scores';
}

function figureviewssetup($stua, $qn, $images, $alts, $part = null, $slider = false) {
    global $imasroot;
    $invalid = '<p>Check the saved figures and their descriptions.</p>';
    if (!is_array($images) || !array_is_list($images) || count($images) < 2 || count($images) > 8 ||
        !is_array($alts) || !array_is_list($alts) || count($alts) !== count($images)) return $invalid;

    $id = uniqid('figureviews_');
    $panels = '';
    foreach ($images as $i => $image) {
        if (!is_string($image) || !preg_match('/^studio-[a-f0-9]{64}$/D', $image) || !is_string($alts[$i])) return $invalid;
        // Studio encodes authored text before it enters the question interpreter.
        $alt = $alts[$i];
        if (str_starts_with($alt, 'b64:')) $alt = base64_decode(strtr(substr($alt, 4), '-_', '+/'), true);
        if ($alt === false || trim($alt) === '' || mb_strlen($alt) > 500) return $invalid;
        $safe = strtr(htmlspecialchars($alt, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), [chr(96)=>'&#96;', chr(36)=>'&#36;']);
        $src = htmlspecialchars($imasroot . '/assessment/qimages/' . $image . '.png', ENT_QUOTES, 'UTF-8');
        $panels .= '<div class="fv-panel" style="break-inside:avoid;margin:0.5em 0"><strong>Figure ' . ($i+1) . '</strong>'
            . '<div class="fv-window" style="overflow:auto"><img src="' . $src . '" alt="' . $safe
            . '" style="display:block;width:100%;height:auto;max-height:65vh;object-fit:contain;background:white"></div></div>';
    }
    $data = ['id'=>$id,'qn'=>$part === null ? (int)$qn-1 : 1000*(int)$qn+(int)$part,'slider'=>(bool)$slider];
    $js = file_get_contents(__DIR__.'/figurelocks.js')."\n".file_get_contents(__DIR__.'/figureviews.js');
    return '<div class="fv-root" id="'.$id.'" style="max-width:760px"><p>Compare the figures. Choose one answer or type its number below.</p>'
        . $panels . '</div><script type="text/javascript">initstack.push(function(){' . $js . 'figureviewsStart(' . json_encode($data) . ');});</script>';
}
