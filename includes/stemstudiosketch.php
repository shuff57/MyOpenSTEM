<?php
// A Studio sketch is a teacher-graded response. The compiler emits only
// these two native drawing presets, never a student image or a drawing key.
// Includes keyboard coordinates as well as the visible pixel data.
const STEM_STUDIO_SKETCH_BYTES=49152;
const STEM_STUDIO_SKETCH_STROKES=128;
const STEM_STUDIO_SKETCH_POINTS=1500;

function stemStudioSketchSpec($value): array {
    $mode=is_array($value)?($value['mode']??null):null;
    $bounds=['xmin','xmax','ymin','ymax'];
    if ($mode==='freehand' && count($value)===1) {
        return $value+array_combine($bounds,[0,10,0,10]);
    }
    if ($mode!=='line' || count($value)!==5 || array_diff($bounds,array_keys($value))) {
        throw new InvalidArgumentException(_('Choose freehand drawing or a two-point line on a coordinate grid.'));
    }
    foreach ($bounds as $key) {
        if (!is_int($value[$key]) || abs($value[$key])>12 ||
            (str_ends_with($key,'min') ? $value[$key]>=0 : $value[$key]<=0)) {
            throw new InvalidArgumentException(_('Use whole-number axis minimums from −12 to −1 and maximums from 1 to 12.'));
        }
    }
    return $value;
}

function stemStudioSketchOptions($value): array {
    $spec=stemStudioSketchSpec($value);
    $free=$spec['mode']==='freehand';
    $x=$spec['xmax']-$spec['xmin']>12?'2:1':'1';
    $y=$spec['ymax']-$spec['ymin']>12?'2:1':'1';
    $grid=implode(',',[$spec['xmin'],$spec['xmax'],$spec['ymin'],$spec['ymax'],$x,$y,250,250]);
    $options=['scoremethod'=>'"studiosketch"','answerformat'=>$free?'"freehand"':'"twopoint,line"',
        'grid'=>'"'.$grid.'"'];
    if ($free) $options['background']='"transparent"';
    return $options;
}

// The drawing engine receives the compiled strings, including after reload.
function stemStudioNativeSketch($format,$grid): array {
    if ($format==='freehand' && $grid==='0,10,0,10,1,1,250,250') return stemStudioSketchSpec(['mode'=>'freehand']);
    if ($format==='twopoint,line' && is_string($grid) &&
        preg_match('/^(-\d{1,2}),(\d{1,2}),(-\d{1,2}),(\d{1,2}),(?:1|2:1),(?:1|2:1),250,250$/D',$grid,$m)) {
        $spec=['mode'=>'line','xmin'=>(int)$m[1],'xmax'=>(int)$m[2],'ymin'=>(int)$m[3],'ymax'=>(int)$m[4]];
        if (stemStudioSketchOptions($spec)['grid']==='"'.$grid.'"') return $spec;
    }
    throw new InvalidArgumentException(_('Reopen the question and check its drawing settings.'));
}

// Only the exact control emitted for this part excludes a response from
// text grading suggestions. An adjacent essay still uses its own rubric.
function stemStudioSketchPart(array $question,int $part): bool {
    $type=$question['qtype']??'';
    if ($type!=='multipart' && ($type!=='draw' || $part!==0)) return false;
    $index=$type==='multipart'?"[$part]":'';
    return in_array('$scoremethod'.$index.' = "studiosketch"',explode("\n",str_replace("\r",'',$question['control']??'')),true);
}

function stemStudioSketchProblem(int $code): string {
    return match($code) {
        1=>_('The drawing exceeds 128 strokes, 1,500 points or 48 KiB. Simplify it before submitting.'),
        2=>_('Keep every point on the drawing board. Check the axis limits and try again.'),
        3=>_('Use at least two distinct points for each stroke or line. Remove incomplete marks.'),
        4=>_('Check the typed coordinates. Enter decimal pairs matching the drawing, for example (1,2),(3,4).'),
        default=>_('The drawing could not be read. Check the drawing tool and try again.'),
    };
}

function stemStudioSketchReject(int $code=0): never {
    throw new InvalidArgumentException(stemStudioSketchProblem($code),$code);
}

// Standard drawing.js payload. Only the freehand path or the two-point
// line channel can contain graphics. Keyboard entry adds one list of raw
// typed pairs per graphic. Verify both representations before displaying
// either one so editing and reviewing cannot show different answers.
function stemStudioSketchAnswer($raw,array $spec): string {
    if (!is_string($raw)) stemStudioSketchReject();
    if (strlen($raw)>STEM_STUDIO_SKETCH_BYTES) stemStudioSketchReject(1);
    if ($raw==='' || $raw===';;;;;;;;' || $raw===';;;;;;;;;;') return '';
    if (preg_match('/^!studiosketch:([0-4])$/D',$raw,$error)) stemStudioSketchReject((int)$error[1]);
    $fields=explode(';;',$raw,7);
    if (count($fields)<5 || count($fields)>6) stemStudioSketchReject();
    $free=$spec['mode']==='freehand';
    $channel=$free?0:3;
    foreach (array_slice($fields,0,5) as $i=>$field) {
        if ($i!==$channel && $field!=='') stemStudioSketchReject();
    }
    // Freehand samples are integer pixels. A line's endpoints can be
    // sub-pixel since rounding two close points can change its slope.
    $pixel=$free?'(0|[1-9]\d{0,2})':'((?:0|[1-9]\d{0,2})(?:\.\d{1,4})?)';
    $strokes=$free ? explode(';',$fields[0]) : explode('),(',substr($fields[3],1,-1));
    if (!$free && (!str_starts_with($fields[3],'(') || !str_ends_with($fields[3],')'))) stemStudioSketchReject(3);
    if (count($strokes)>STEM_STUDIO_SKETCH_STROKES) stemStudioSketchReject(1);
    $total=0;
    $xscale=240/($spec['xmax']-$spec['xmin']);
    $yscale=240/($spec['ymax']-$spec['ymin']);
    $typed=[];
    if (isset($fields[5])) {
        if (!preg_match('/^[0-9.,()+" \[\]-]+$/D',$fields[5])) stemStudioSketchReject(4);
        $typed=json_decode('['.$fields[5].']',false,4);
        if (!is_array($typed) || count($typed)!==count($strokes)) stemStudioSketchReject(4);
    }
    foreach ($strokes as $i=>$stroke) {
        if ($free) {
            if (!str_starts_with($stroke,'(') || !str_ends_with($stroke,')')) stemStudioSketchReject();
            $vertices=explode('),(',substr($stroke,1,-1));
        } else {
            $line=explode(',',$stroke);
            if (count($line)!==5 || $line[0]!=='5') stemStudioSketchReject();
            $vertices=[$line[1].','.$line[2],$line[3].','.$line[4]];
        }
        $total+=count($vertices);
        if ($total>STEM_STUDIO_SKETCH_POINTS) stemStudioSketchReject(1);
        if ($free && count(array_unique($vertices))<2) stemStudioSketchReject(3);
        if ($typed) {
            $entry=$typed[$i];
            if (!is_array($entry) || !array_is_list($entry) || count($entry)!==2 ||
                $entry[0]!==($free?0.7:5) || !is_string($entry[1]) ||
                !preg_match('/^[0-9.,()+ -]+$/D',$entry[1])) stemStudioSketchReject(4);
            $numbers=array_map('trim',explode(',',$entry[1]));
            if (count($numbers)!==count($vertices)*2) stemStudioSketchReject(4);
        }
        foreach ($vertices as $j=>$point) {
            if (!preg_match('/^'.$pixel.','.$pixel.'$/D',$point,$m)) stemStudioSketchReject();
            $x=(float)$m[1];
            $y=(float)$m[2];
            if ($x>250 || $y>250) stemStudioSketchReject(2);
            if (!$free) {
                if ($j===0) $start=[$x,$y];
                elseif ($start===[$x,$y]) stemStudioSketchReject(3);
            }
            if ($typed) {
                $a=$numbers[2*$j];
                $b=$numbers[2*$j+1];
                if (str_starts_with($a,'(') && str_ends_with($b,')')) {
                    $a=trim(substr($a,1));
                    $b=trim(substr($b,0,-1));
                }
                foreach ([$a,$b] as $number) {
                    if (!preg_match('/^[+-]?(?:\d+\.?\d*|\.\d+)$/D',$number)) stemStudioSketchReject(4);
                }
                // The visible board includes a five-pixel margin past the
                // axes. An edge point must survive a switch to keyboard mode.
                // Earlier submissions stored integer pixels. When a pair
                // uses precision pixels allow only the four-place pixel
                // rounding and five-place inverse coordinate rounding.
                $epsilon=($x===floor($x) && $y===floor($y)) ? 0.500001 : 0.000651;
                if (abs($x-5-($a-$spec['xmin'])*$xscale)>$epsilon ||
                    abs(245-$y-($b-$spec['ymin'])*$yscale)>$epsilon) stemStudioSketchReject(4);
            }
        }
    }
    return $raw;
}
