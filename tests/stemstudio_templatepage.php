<?php
// Offline. Use disposable qimages and the packaged verSHion renderer.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/stemstudioconversion.php';
function stemStudioText($value,$limit,$required=false) {return $value;}
function stemStudioModel($instruction,$content,$task,$schema,$images) {
    global $mode,$calls,$grid;
    $calls++;
    if (str_contains(json_encode($content),'PRIVATE')) throw new Exception('Key exposed');
    if ($task==='hint' && $mode==='area') {
        $row=['prompt'=>'Find the area.', 'edges'=>[[120,120,120,800,0,0],[120,800,800,800,0,0],[800,800,120,120,0,0]],
            'labels'=>[['at'=>[460,866],'text'=>'4'],['at'=>[65,460],'text'=>'4']]];
        return ['supported'=>true,'rows'=>[['label'=>1]+$row,['label'=>2]+$row]];
    }
    if ($mode==='timeout') throw new RuntimeException('Unavailable');
    if (str_starts_with($mode,'mixed')) {
        if ($task==='hint') {
            $rows=[];
            foreach (range(1,9) as $n) {
                $blank=$n>7;
                $rows[]=['label'=>$n,'prompt'=>$blank?'Graph y = x':'State the slope of y = x.',
                    'drawing'=>$blank?'blank':'none','numbered'=>$mode==='mixed-conflict' && $n===9,
                    'intersections'=>[],'xHalf'=>$blank?6:0,'yHalf'=>$blank?6:0];
            }
            return ['supported'=>true,'rows'=>$rows];
        }
        if ($task!=='draft') throw new RuntimeException('Unexpected reviewer');
        $rows=[];
        foreach ($content['exercises'] as $exercise) {
            $i=$exercise['index'];
            if ($i>=7 && count($images)!==4) throw new RuntimeException('Missing shared render');
            $rows[]=['index'=>$i,'clean'=>true,'supported'=>true,'matches'=>$i!==8 || $mode!=='mixed-mismatch',
                'evidence'=>'Same equation and graph.','detailsMatch'=>true,'distinctions'=>'single',
                'sourceDetails'=>'Ten blank intervals on both axes.','studentDetails'=>'Ten blank intervals on both axes.',
                'sourceCounts'=>[0,0],'studentCounts'=>[0,0],'scaleStatus'=>'none','sourceReadings'=>[],'studentReadings'=>[]];
        }
        return ['results'=>$rows];
    }
    if ($task==='hint') {
        if ($calls!==1 || !isset($images['source']['data'])) throw new Exception('No original page');
        $r=['label'=>1,'prompt'=>$grid?'Sketch y = x':'Find x.', 'plainRightTriangle'=>true,'horizontal'=>'4',
            'vertical'=>$mode==='scale'?'0':'3','unit'=>'cm','unknown'=>'x','rightAngleOnLeft'=>true];
        return ['supported'=>$mode!=='marked','rows'=>[$r,array_replace($r,['label'=>$mode==='count'?1:2])],
            'allBlankUnitGrids'=>true,'xHalf'=>$mode==='scale'?0:6,'yHalf'=>5,'numbered'=>!str_starts_with($mode,'measure')];
    }
    if ($calls!==2 || count($images)!==4 || $images[3]['type']!=='image') throw new Exception('Missing render comparison');
    $pass=['index'=>0,'clean'=>true,'supported'=>true,'matches'=>true,'detailsMatch'=>true,
        'sourceDetails'=>'Blank Cartesian axes from -6 to 6 and -5 to 5.',
        'studentDetails'=>'The same grid with numbered tick marks.',
        'blank'=>$mode!=='measure-marked','centered'=>$mode!=='measure-offset','units'=>$mode!=='measure-unit',
        'noOtherContent'=>$mode!=='measure-extra','distinctions'=>'single','sourceCounts'=>[0,0],'studentCounts'=>[0,0],
        'scaleStatus'=>'none','sourceReadings'=>[],'studentReadings'=>[],
        'evidence'=>'Both sets of axes are centered and blank.'];
    $second=array_replace($pass,['index'=>1]);
    if ($mode==='mismatch' || $mode==='measured-mismatch') $second['matches']=false;
    if ($mode==='duplicate') $second['index']=0;
    if ($mode==='details') unset($second['detailsMatch']);
    return ['results'=>[$pass,$second]];
}
StemStudioWorksheetModels::$active=true;
foreach ([true,false] as $grid) {
    $text=($grid?'Draw each line':'Right triangles')."\n1) question\n2) question";
    foreach (['timeout','count','scale','marked','duplicate','mismatch','details','good'] as $mode) {
        $calls=0;
        $draft=stemStudioTemplatePage($text,__FILE__,1,'title');
        if ($mode!=='good') {
            if ($draft!==null) throw new RuntimeException("Unsafe shortcut: $mode");
            continue;
        }
        if (count($draft['questions'])!==2) throw new RuntimeException('Missing questions');
        foreach ($draft['questions'] as $item) {
            $d=$item['diagram'];
            if (($grid && ($d['source']!=='coordinate-grid' || $d['params']['xmin']!==-6 ||
                $d['params']['ymax']!==5 || $d['params']['show_answers'])) ||
                (!$grid && ($d['source']!=='triangle' || $d['params']['bc_label']!=='3 cm' || !$d['params']['flip'])) ||
                $item['verified'] || $item['sourceCheck']['pageHash']!==hash_file('sha256',__FILE__)) {
                throw new RuntimeException('Unverified key accepted or figure lost');
            }
        }
    }
}
echo "Template page recovery and fallback tests passed\n";

require_once __DIR__.'/../includes/stemstudiogridmeasure.php';
function testStudioPageGrid(int $half,bool $drop=false,bool $irregular=false): string {
    $im=imagecreatetruecolor(625,625);
    imagefill($im,0,0,0xffffff);
    foreach ([30,340] as $left) foreach ([30,340] as $top) {
        for ($k=0;$k<=2*$half;$k++) {
            $d=16*$k;
            if ($drop && $k===3 && $top===30 && $left===30) continue;
            $shade=$k===$half?0:0x999999;
            imageline($im,$left,$top+$d,$left+32*$half,$top+$d,$shade);
            if ($irregular && $k===2) $d+=5;
            imageline($im,$left+$d,$top,$left+$d,$top+32*$half,$shade);
        }
    }
    ob_start();
    imagepng($im);
    return ob_get_clean();
}
foreach ([3,5,7] as $n) {
    $png=testStudioPageGrid($n);
    if (stemStudioGridDimensions($png,4)!==['xHalf'=>$n,'yHalf'=>$n] ||
        stemStudioGridDimensions($png,3)!==null || stemStudioGridDimensions(testStudioPageGrid($n,true),4)!==null ||
        stemStudioGridDimensions(testStudioPageGrid($n,false,true),4)!==null) throw new RuntimeException("Invalid intervals $n");
}
echo "Grid spacing, missing marks and page count checks passed\n";

// A wrong model count cannot override directly measured source intervals.
// The independent render check remains mandatory even for measured pages.
$grid=true;
$page=tempnam(sys_get_temp_dir(),'studio-grid');
try {
    $im=imagecreatetruecolor(540,240);
    imagefill($im,0,0,0xffffff);
    foreach ([20,300] as $left) for ($i=0;$i<=10;$i++) {
        imageline($im,$left,20+20*$i,$left+200,20+20*$i,0x999999);
        imageline($im,$left+20*$i,20,$left+20*$i,220,0x999999);
    }
    imagepng($im,$page);
    foreach (['measure','measured-mismatch','measure-marked','measure-offset','measure-unit','measure-extra'] as $mode) {
        $calls=0;
        $draft=stemStudioTemplatePage("Graph each line\n1) y=x\n2) y=x",$page,1,'title');
        if ($calls!==2 || ($mode==='measure' ? ($draft['questions'][0]['diagram']['params']['xmax']??null)!==5 : $draft!==null))
            throw new RuntimeException('Grid measurement or independent gate failed');
    }
} finally {unlink($page);}
echo "Measured page and independent gate passed\n";
foreach ([true,false] as $flip) {
    foreach ([4,5,6,8,9] as $factor) {
        $spec=stemStudioRightTriangleSpec(['plainRightTriangle'=>true,'rightAngleOnLeft'=>$flip,
            'horizontal'=>(string)($factor*11),'vertical'=>'11','unit'=>'mm','unknown'=>'z']);
        if ($factor>8) {
            if ($spec!==null) throw new RuntimeException('Unsupported aspect ratio');
        } elseif (!$spec || !stemStudioRenderFigure($spec) || $spec['params']['flip']!==$flip) {
            throw new RuntimeException('Missing wide triangle');
        }
    }
}
echo "Wide triangles rendered in both orientations\n";

// Low contrast lines can be broken by grid shadows. Reject incomplete
// sets, uneven spacing and different intervals along the two axes.
foreach (['valid','missing','offset','unequal'] as $kind) {
    $im=imagecreatetruecolor(500,250);
    imagefill($im,0,0,0xffffff);
    foreach ([20,260] as $left) foreach ([0,1,2,3,4,6,7,8,9,10,5] as $i) {
        $ink=$i===5 ? 0 : 0xe8e8e8;
        $x=$left+$i*20;
        if ($left===260 && $i===2 && $kind==='offset') $x+=5;
        if ($kind!=='missing' || $i!==3) imageline($im,$left,20+20*$i,$left+200,20+20*$i,$ink);
        if ($kind!=='unequal' || $i%2===0 || $i===5) imageline($im,$x,20,$x,220,$ink);
    }
    ob_start();
    imagepng($im);
    $png=ob_get_clean();
    $expected=$kind==='valid'?['xHalf'=>5,'yHalf'=>5]:null;
    if (stemStudioFaintGrids($png,2)!==$expected || ($kind==='valid' && stemStudioFaintGrids($png,1)!==null))
        throw new RuntimeException("Bad faint grid detection: $kind");
}
$blank=['drawing'=>'blank','numbered'=>false,'prompt'=>'Graph a line with slope 3 and y-intercept 2',
    'xHalf'=>5,'yHalf'=>5,'intersections'=>[]];
if (stemStudioMixedGrid($blank)['params']['xnum']!=='No numbers' ||
    stemStudioMixedGrid(['drawing'=>'line','intersections'=>[1,2,2,3]]+$blank)!==null ||
    stemStudioMixedGrid(['prompt'=>'Graph a line.']+$blank)!==null)
    throw new RuntimeException('Invalid mixed unlabeled grid');
echo "Faint, mixed and unnumbered grid checks passed\n";

$page=tempnam(sys_get_temp_dir(),'studio-mixed');
try {
    $im=imagecreatetruecolor(500,250);
    imagefill($im,0,0,0xffffff);
    foreach ([20,260] as $left) foreach ([0,1,2,3,4,6,7,8,9,10,5] as $i) {
        $ink=$i===5 ? 0 : 0xe8e8e8;
        imageline($im,$left,20+20*$i,$left+200,20+20*$i,$ink);
        imageline($im,$left+20*$i,20,$left+20*$i,220,$ink);
    }
    imagepng($im,$page);
    $text='State the slope and the y-intercept. Graph each line.';
    foreach (range(1,9) as $n) $text.="\n$n. y=x";
    foreach (['mixed-conflict','mixed-mismatch','mixed'] as $mode) {
        $calls=0;
        $draft=stemStudioTemplatePage($text,$page,1,'title');
        if ($mode!=='mixed') {
            if ($draft!==null) throw new RuntimeException('Unsafe mixed grid');
        } elseif ($calls!==4 || count($draft['questions']??[])!==9 || isset($draft['questions'][6]['diagram']) ||
            $draft['questions'][7]['diagram']['params']['xmax']!==5 || $draft['questions'][8]['verified'])
            throw new RuntimeException('Mixed grid handling failed');
    }
} finally {unlink($page);}
echo "Mixed page, shared renders and independent gates passed\n";

$mode='area';
foreach (["Area =    Area =", "2) b
1) a", "1) a
1) b", "Area = 16", "Area ="] as $index=>$body) {
    $calls=0;
    $page=stemStudioTemplatePage("Find the area of these triangles.
".$body,__FILE__,1,'Area');
    if ($index<2 ? ($calls!==2 || count($page['questions']??[])!==2) : $page!==null) {
        throw new RuntimeException("Unexpected triangle routing at ".$index);
    }
}
echo "Triangle area page checks passed\n";
$mode='good';
$grid=true;
$calls=0;
$draft=stemStudioTemplatePage("Draw each line\nExample: go up 2 and right 1.\n1) question\n2) question",__FILE__,1,'title');
if ($calls!==2 || count($draft['questions']??[])!==2) throw new RuntimeException('Example counted as exercise');
$line=['edges'=>[[150,150,750,150,0,0]],'labels'=>[['at'=>[450,90],'text'=>'? yd']]];
if (!stemStudioLineDrawing($line)) throw new RuntimeException('Lost unknown measurement');
$line['labels'][0]['text']='<bad>';
if (stemStudioLineDrawing($line)) throw new RuntimeException('Unsafe measurement');
