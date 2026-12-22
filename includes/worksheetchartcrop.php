<?php
require_once __DIR__.'/worksheetresponseplan.php';
require_once __DIR__.'/stemstudiostructured.php';
require_once __DIR__.'/worksheetplotmarks.php';

// Negative evidence only, on the exact region of a newly audited page.
// Do not open an image reference, inspect a teacher edit or infer validity
// from ink. A non-match leaves every existing review decision unchanged.
function stemStudioReviewChartCrops(array &$questions,GdImage $page): void {
    $seen=[];
    $remaining=16000000;
    foreach ($questions as &$q) {
        if (!is_array($q) || empty($q['worksheetImport']) || !empty($q['approved']) || !empty($q['verified']) ||
            isset($q['qid']) || isset($q['answerSeal']) || ($q['sourceCheck']['version']??null)!==1 ||
            !stemStudioResponseCropId($q)) continue;
        $quantitative=stemStudioQuantitativeChart($q);
        $demand=stemStudioPrintedMarkDemand($q);
        if (!$quantitative && !$demand) continue;
        $box=$q['responseLayout']['figureBox']??null;
        if (!stemStudioSourceRect($box) || !($bounds=stemStudioTaskCropBounds($page,$box))) continue;
        $key=implode(',',$box);
        if (!isset($seen[$key])) {
            // At most the inventory limit of 24 different images. Bound
            // resampling work too, in case many large regions overlap.
            $area=$bounds['width']*$bounds['height'];
            if ($area>$remaining || count($seen)>=24) {
                stemStudioHoldResponseLayout($q,
                    _('Check the chart against the original. This page had too much overlapping artwork to check every region automatically.'));
                continue;
            }
            $remaining-=$area;
            $seen[$key]=[];
        }
        // A shared crop can serve different tasks. Cache the geometry, not
        // the question's decision, and never award credit from a match.
        $seen[$key]['simple']??=stemStudioChartTooSimple($page,$bounds);
        if ($seen[$key]['simple'] && ($quantitative || $demand==='plot')) {
            stemStudioHoldResponseLayout($q,
                _('Check the source chart. The selected region may not show readable data or a scale. Attach the complete chart or include the data before approving.'));
        } elseif ($demand==='plot' && ($seen[$key]['bare']??=stemStudioBarePlot($page,$bounds))) {
            stemStudioHoldResponseLayout($q,
                _('The plot has a scale but the recorded marks may be missing. Check the original and restore the marks or include the data before approving.'));
        } elseif ($demand==='arrows') {
            $seen[$key]['edges']??=array_column(stemStudioArrowGeometry($page,$bounds)['paths']??[],'mark');
            $edges=$seen[$key]['edges'];
            if ($edges && !array_diff($edges,['plain','missing'])) stemStudioHoldResponseLayout($q,
                _('The diagram may be missing the arrows that show direction. Check the original and restore the arrows or describe the path before approving.'));
        }
    }
    unset($q);
}

// Ask the ordinary ownership check whether this field actually depends
// on a supplied chart. Erasing the chart noun must remove the dependency:
// a nearby shape, a student's drawing or a sufficient inline table is not
// a reason to reject a simple illustration.
function stemStudioQuantitativeChart(array $q): bool {
    $layout=$q['responseLayout']??[];
    $fields=$layout['fields']??[];
    if (!is_array($fields) || !in_array('value',array_column($fields,'kind'),true)) return false;
    $parts=$q['parts']??[];
    $owner=$layout['owner']??0;
    $earlier=$context='';
    foreach ([$q,...$parts] as $i=>$part) {
        $raw=$part['prompt']??'';
        $text=preg_replace('/\s+/u',' ',$raw);
        $context.="\n\n".$raw;
        $slot=$parts?$i:1;
        $values=$slot===0 || ($fields[$slot-1]['kind']??null)==='value';
        if ($values && (!$owner || $slot===$owner)) {
            $other=preg_replace('/\b(?:graph|chart|plot|table)\b/iu','data',$text);
            if ($other!==$text && stemStudioDirectedVisual($text,$earlier,$context,[],true) &&
                !stemStudioDirectedVisual($other,$earlier,$context,[],true)) return true;
        }
        $earlier.=$text.'. ';
    }
    return false;
}

// Work in a bounded thumbnail. Average source pixels instead of skipping
// every nth row: one-pixel lines must still have a chance to survive.
function stemStudioChartTooSimple(GdImage $page,array $bounds): bool {
    $w=min(224,$bounds['width']);
    $h=min(224,$bounds['height']);
    if (min($w,$h)<9 || $w*$h<256) return true;
    $image=imagecreatetruecolor($w,$h);
    if (!$image) return true;
    imagefill($image,0,0,0xffffff);
    if (!imagecopyresampled($image,$page,0,0,$bounds['x'],$bounds['y'],$w,$h,$bounds['width'],$bounds['height'])) return true;
    // Estimate the background on the border. Use colour differences, not
    // just brightness, so coloured paper and dark backgrounds still work.
    $border=$bg=[];
    for ($k=0;$k<9;++$k) {
        $x=intdiv($k*($w-1),8);
        $y=intdiv($k*($h-1),8);
        foreach ([[0,$y],[$w-1,$y],[$x,0],[$x,$h-1]] as [$u,$v]) {
            $rgb=imagecolorat($image,$u,$v);
            foreach ([0,8,16] as $shift) $border[$shift][]=($rgb>>$shift)&255;
        }
    }
    foreach ($border as $shift=>$values) {
        sort($values,SORT_NUMERIC);
        $bg[$shift]=$values[18];
    }
    $rows=[];
    $peak=$signal=0;
    for ($y=0;$y<$h;++$y) {
        $row='';
        for ($x=0;$x<$w;++$x) {
            $rgb=imagecolorat($image,$x,$y);
            $d=max(abs(($rgb&255)-$bg[0]),abs((($rgb>>8)&255)-$bg[8]),abs((($rgb>>16)&255)-$bg[16]));
            $row.=chr($d);
            $signal+=$d;
            if ($d>$peak) $peak=$d;
        }
        $rows[]=$row;
    }
    // A speck straddling several sample cells creates several faint
    // pixels. Check total contrast in source-pixel equivalents as well.
    if ($peak<=6 || $signal<8*255*$w*$h/($bounds['width']*$bounds['height'])) return true;
    $cut=min(24,max(3,intdiv($peak,5)));
    $translate=str_repeat("\0",$cut).str_repeat("\1",256-$cut);
    $bytes=implode('',array_map('chr',range(0,255)));
    $ink=0;
    foreach ($rows as $y=>$line) {
        $rows[$y]=strtr($line,$bytes,$translate);
        $ink+=substr_count($rows[$y],"\1");
    }
    return $ink<8 || stemStudioChartSimpleShapes($rows);
}

// An unbroken filled block or a simple closed outline occupies the same
// space when traced between its outer edges along both axes. An open plot,
// labels, ticks, a grid or scattered data generally break that agreement.
// Require simplicity along BOTH axes. At most one split at a clear gap.
function stemStudioChartSimpleShapes(array $rows,bool $split=false): bool {
    $width=strlen($rows[0]);
    $cols=array_fill(0,$width,'');
    foreach ($rows as $row) for ($x=0;$x<$width;++$x) $cols[$x].=$row[$x];
    $span=[[],[]];
    $complex=false;
    foreach ([$rows,$cols] as $axis=>$lines) {
        $last=null;
        foreach ($lines as $i=>$line) {
            $first=strpos($line,"\1");
            if ($first===false) continue;
            if ($last!==null && $i>$last+1) {
                return !$split && stemStudioChartSimpleShapes(array_slice($lines,0,$last+1),true) &&
                    stemStudioChartSimpleShapes(array_slice($lines,$i),true);
            }
            $last=$i;
            $span[$axis][$i]=[$first,strrpos($line,"\1")];
            if (substr_count("\0".$line,"\0\1")>2) $complex=true;
        }
    }
    if ($complex) return false;
    $area=0;
    foreach ($span[0] as $y=>[$left,$right]) {
        for ($x=$left;$x<=$right;++$x)
            if ($span[1][$x][0]<=$y && $y<=$span[1][$x][1]) ++$area;
    }
    return 3*$area>=count($span[0])*count($span[1]);
}
