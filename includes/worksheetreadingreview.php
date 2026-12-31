<?php
require_once __DIR__.'/worksheetflow.php';
require_once __DIR__.'/worksheetplotcounts.php';
require_once __DIR__.'/worksheettrace.php';
require_once __DIR__.'/worksheetinstrument.php';
require_once __DIR__.'/stemstudiostructured.php';
require_once __DIR__.'/worksheetprintednames.php';

// Independent readers can agree on the same wrong visual interpretation.
// Challenge only new inventory work with the exact page and crop that were
// audited. Never look up a path from a question, revisit a teacher decision,
// regenerate a key, or award credit from a successful image comparison.
function stemStudioReviewSourceReadings(array &$questions,array $pages): void {
    if (!$pages || !function_exists('imagecreatefromstring') || !function_exists('stemStudioEncodePng')) return;
    $groups=[];
    foreach ($questions as $i=>$q) {
        if (!is_array($q) || empty($q['worksheetImport']) || !empty($q['approved']) ||
            isset($q['qid']) || !empty($q['variants']) || !empty($q['figure']) ||
            !empty($q['diagram']['source']) || !empty($q['diagram']['drawing']) ||
            ($q['sourceCheck']['version']??null)!==1 || empty($q['sourceCheck']['pageHash']) ||
            !is_int($q['sourcePage']??null) || !isset($pages[$q['sourcePage']]) ||
            !stemStudioSourceRect($q['responseLayout']['figureBox']??null) ||
            !stemStudioResponseCropId($q)) continue;
        $claims=stemStudioFlowClaims($q);
        $trace=stemStudioTraceRequests($q);
        $instruments=stemStudioInstrumentRequests($q);
        if (!$claims && !$trace && !$instruments && !stemStudioPlotRequests($q) && !stemStudioMissingPrintedNames($q)) continue;
        $groups[$q['sourcePage']][$i]=[$claims,$trace,$instruments];
    }
    $remaining=16000000;
    foreach ($groups as $page=>$tasks) {
        $file=$pages[$page];
        if (!is_string($file) || $file==='' || str_contains($file,"\0") || str_contains($file,'://') ||
            !is_file($file) || !is_readable($file) || filesize($file)>3500000) continue;
        $scan=file_get_contents($file,false,null,0,3500001);
        if (!$scan || strlen($scan)>3500000 || !($size=@getimagesizefromstring($scan)) ||
            $size[2]!==IMAGETYPE_PNG || $size[0]*$size[1]>16000000) continue;
        $hash=hash('sha256',$scan);
        $image=null;
        foreach ($tasks as $i=>[$claims,$trace,$instruments]) {
            $q=$questions[$i];
            if ($q['sourceCheck']['pageHash']!==$hash) continue;
            $image??=@imagecreatefromstring($scan);
            if (!$image) break;
            $box=$q['responseLayout']['figureBox'];
            if (!($bounds=stemStudioTaskCropBounds($image,$box))) continue;
            $area=$bounds['width']*$bounds['height'];
            if ($area>2500000 || $area>$remaining) {
                stemStudioHoldResponseLayout($questions[$i],
                    _('Check this reading against the original diagram. There was too much artwork to check it automatically.'));
                continue;
            }
            $remaining-=$area;
            $crop=stemStudioTaskCrop($image,$box);
            if (!$crop || stemStudioResponseCropId($q)!=='studio-'.hash('sha256',stemStudioEncodePng($crop))) continue;
            if ($names=stemStudioMissingPrintedNames($q)) {
                stemStudioHoldResponseLayout($questions[$i],sprintf(
                    _('The worksheet allows more than one name. Check the accepted answers for part(s) %s and add each allowed name before approving.'),
                    implode(', ',$names)));
            } elseif ($claims) stemStudioReviewFlowAnswers($questions[$i],$image,$bounds,$claims);
            elseif ($trace) stemStudioReviewTrace($questions[$i],$image,$bounds,$trace);
            elseif ($instruments) stemStudioReviewInstrument($questions[$i],$image,$bounds,$instruments);
            elseif (stemStudioReviewPlotCounts($questions[$i],$image,$bounds)===false) {
                stemStudioHoldResponseLayout($questions[$i],
                    _('Check the plotted marks and the scale against the worksheet. The reading could not be confirmed from the printed plot.'));
            }
        }
        unset($image);
    }
}
