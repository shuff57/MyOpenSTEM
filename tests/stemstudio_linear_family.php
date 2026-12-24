<?php
// No model, renderer or database. Validate the equation grammar and enumerate
// actual lattice points independently of the family's bounds check.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/worksheetlinear.php';
$checks=0;
function linearFamilyCheck(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new LogicException($message);
    ++$checks;
}
function linearFamilyItem(int $x=5,int $y=5,int $stride=1): array {
    $blank=stemStudioBlankGridSpec(['allBlankUnitGrids'=>true,'numbered'=>$stride>0,
        'numberEvery'=>$stride?:1,'xHalf'=>$x,'yHalf'=>$y]);
    return ['type'=>'essay','worksheetImport'=>true,'prompt'=>'Graph y = 2x + 1',
        'diagram'=>['source'=>'coordinate-grid','params'=>$blank['params'],'alt'=>'Blank coordinate grid',
            'id'=>'studio-'.str_repeat('a',64)]];
}
$item=linearFamilyItem();
foreach ([
    ["**Graph each equation. Label the y-intercept.**\n\n\\(#\\)",'y = (x)/(2) + 1',true,1,2,1],
    ['Graph #','y = 3',false,0,1,3],
    ['Graph each linear equation. #','y = + 5',false,0,1,5],
    ['Graph each line. #','y = −2',false,0,1,-2],
    ['Graph #','y = x/3 + 1',false,1,3,1],
    ['Graph #','y = −(x)/(3) - 4',false,-1,3,-4],
    ['Graph #','y = -\frac{x}{4}',false,-1,4,0],
    ['Graph #','y = 2x + 1',false,2,1,1],
    ["Graphing Linear Equations\nGraph lines for each equation:\n#",'y=3x+2',false,3,1,2],
    ["Slope-intercept form\nGraph the following equations. #",'y = -3/2x + 2',false,-3,2,2],
    ["Graphing Slope Intercept Equations\nGraph lines from slope-intercept form.\nGraph lines for each equation:\n#",'y = (1)/(4)x - 2',false,1,4,-2],
    ["Graphing y = mx + b\nGraph each line. Label the y-intercept.\n#",'y = 3x + 1',true,3,1,1],
    ['Graph the line and mark its y-intercept: #','y = x - 2',true,1,1,-2],
    ['Graph the line #. Plot and label the y-intercept.','y = -x + 3',true,-1,1,3],
    ['Graph the line #.','y = −x − 4',false,-1,1,-4],
    ["Graph each line.\n1) #",'y=3x',false,3,1,0],
    ['2. Graph the linear function: #','y=(−3/2)x+1',false,-3,2,1],
    ['Sketch the equation on the grid. One square is one unit on each axis. #','y = x + 5',false,1,1,5],
    ["Graph each equation. Each square represents one unit on both axes.\n12) \( # \)",'y = -\frac{2}{3}x + 1',false,-2,3,1],
    ['Graph the linear function. Plot the y-intercept and at least one other point. #','y=2x-4',true,2,1,-4],
    ['Graph each line by plotting the y-intercept and one other point: $#$.','y = -1/2x',true,-1,2,0],
    ['Graph the line # by plotting the y-intercept and another point.','y = -(2/5)x + 3',true,-2,5,3],
    ['Graph the linear function #. Plot the y-intercept and at least one other point on the line.','y = \dfrac{-3}{4}x + 1',true,-3,4,1],
    ["Plot the y‑intercept and one additional point. Then draw the line.\n#",'y=−2 x+4',true,-2,1,4],
    ['Graph each equation. 3) \[#\]','y = \tfrac{1}{2} x - 5',false,1,2,-5],
] as [$template,$equation,$require,$m,$d,$b]) {
    $q=['prompt'=>str_replace('#',$equation,$template)]+$item;
    $r=stemStudioLinearFamily($q);
    linearFamilyCheck($r!==null && $r['requireIntercept']===$require,$q['prompt']);
    linearFamilyCheck($r['template']===str_replace('#','{{equation}}',$template),'Preserve directions exactly');
    linearFamilyCheck([$r['rows'][0]['m'],$r['rows'][0]['d'],$r['rows'][0]['b']]===[$m,$d,$b],'Original equation first');
    linearFamilyCheck(stemStudioLinearFamily($q)===$r,'Repeatable versions');
}
foreach (['Solve y=2x+1','Graph y=x','Graph y=-x','Plot y=2x+1','Graph the line with slope 2.',
    'Graph y = 2x + 1. Explain your reasoning.','Graph y = 2x + 1 and y = 2x - 3',
    'State the slope and y-intercept. Graph each line. y=2x+3','Graph y=2x+1 for x > 0',
    'Graph each line. Label the x-intercept. y=2x+1','Graph the line y=2x+1. Label the y-intercept and state its value.',
    'Graph y=2x+1. Plot at least three points.','Graph y=2x+1. Label the intercepts.',
    'Graph y=2x+1. Plot the x-intercept and one other point.','Graph the linear function y=2x+1. Show work.',
    'Graph the line. Each square represents two units. y=2x+1','Graph y=2x+1, then solve for x.',
    'Graph y=x/1+2','Graph y=2x/3+1','Graph y=x/2/3','Graph y=\frac{x+2}{3}','Graph y=x/-4+1',
    "**Graph each equation. Show your work.**\ny=2x+1","**Graph each equation.\ny=2x+1",
    'Graph x=3','Graph y=x^2-1','Graph y=2-x','Graph y=0x + 1','Graph y=6','Graph y=+ 1.5','Graph y=3 + 4','Graph y=–2x+3',
    'Graph y=2x−1.5','Graph y=−1.5x+1','Graph y=(x+1)/2','Graph y=−2/−3x+1','Graph y=1 2/3x+1',
    'Graph y=2\frac{1}{2}x+3','Graph y=1 2x+2','Graph y=1/0x+1','Graph y=2/4x+2','Graph y=1/1x+1',
    'Graph y=3/7x + 2','Graph y=2x+6','Graph y=7x + 1','Graph y=11x - 5','Graph y=-(−1/2)x+1',
    'Graph y=+x-1','Graph y=x - -1','Graph y=2x+03','Graph y=2x+-1','Graph y=2x+0',
    'Graph y=2x+1. {{equation}}','Graph \(y=2x+1','Graph y=2x+1\)','1) Graph 2) y=2x-1',
    'Graph y=2x+1. Graph y=3x','Graph each line. y=2x+1. y=x','Graph y=2x+1'."\0",
    'Graph y=2x+1'."\xff",null,[],false] as $prompt) {
    linearFamilyCheck(stemStudioLinearFamily(['prompt'=>$prompt]+$item)===null,'Unsafe prompt '.json_encode($prompt));
}
foreach (['points'=>'(0,1)','equations'=>'y = 2x','polygons'=>'A: 0,0 1,1 0,1','show_answers'=>true,
    'axes'=>false,'xstep'=>2,'ystep'=>0.5,'xmin'=>-2,'ymin'=>-4,'xmax'=>'5','xnum'=>'Every 3rd line',
    'ynum'=>'No numbers','ymax'=>5.0,'drawings'=>[]] as $key=>$value) {
    $q=$item;
    $q['diagram']['params'][$key]=$value;
    linearFamilyCheck(stemStudioLinearFamily($q)===null,'Unexpected parameter '.$key);
}
foreach (array_keys($item['diagram']['params']) as $key) {
    $q=$item;
    unset($q['diagram']['params'][$key]);
    linearFamilyCheck(stemStudioLinearFamily($q)===null,'Missing '.$key);
}
$crop=['id'=>'studio-'.str_repeat('b',64),'alt'=>'Original figure'];
$inventory=$item;
$inventory['diagram']['originalCrop']=$crop;
$inventory['sketch']=['mode'=>'line','xmax'=>5,'xmin'=>-5,'ymin'=>-5,'ymax'=>5];
$inventory['rubric']='';
$inventory['responseLayout']=['owner'=>0,'fields'=>[['kind'=>'drawing','box'=>[]]]];
foreach ([['owner'=>1],['fields'=>[['kind'=>'value']]],['fields'=>[['kind'=>'drawing'],['kind'=>'drawing']]]] as $change) {
    $q=$inventory;
    $q['responseLayout']=$change+$q['responseLayout'];
    linearFamilyCheck(stemStudioLinearFamily($q)===null,'Unexpected additional or misplaced response');
}
linearFamilyCheck(stemStudioLinearFamily($item)===stemStudioLinearFamily($inventory),'Common inventory and template forms');
foreach (['source'=>'geometry-diagram','params'=>null,'pdfObjects'=>[],'originalCrop'=>['source'=>'coordinate-grid']+$crop] as $k=>$v) {
    $q=$inventory;
    $q['diagram'][$k]=$v;
    linearFamilyCheck(stemStudioLinearFamily($q)===null,'Unexpected diagram '.$k);
}
foreach (['parts'=>[],'type'=>'multipart','worksheetImport'=>false,'figure'=>'external','rubric'=>'Slope | 2',
    'variants'=>[],'pin'=>false,'sketch'=>['mode'=>'freehand'],'diagram'=>null,'tableCells'=>[],'qid'=>44] as $k=>$v)
    linearFamilyCheck(stemStudioLinearFamily([$k=>$v]+$item)===null,'Incompatible '.$k);
foreach (['mode'=>'freehand','xmax'=>4,'xmin'=>'-5','ymin'=>-4,'ymax'=>3,'other'=>1] as $k=>$v) {
    $q=$inventory;
    $q['sketch'][$k]=$v;
    linearFamilyCheck(stemStudioLinearFamily($q)===null,'Incompatible sketch '.$k);
}
foreach ([[2,3,0],[4,5,1],[7,4,2],[10,8,5],[15,12,10]] as [$x,$y,$stride]) {
    $q=linearFamilyItem($x,$y,$stride);
    foreach ([[-1,1],[2,1],[-4,1],[7,1],[-2,3],[1,2],[3,2],[-7,4],[3,11],[11,3]] as [$m,$d]) {
        for ($b=-$y-1;$b<=$y+1;$b++) {
            $q['prompt']='Graph y = '.$m.($d>1?'/'.$d:'').'x'.($b?sprintf(' %+d',$b):'');
            $r=stemStudioLinearFamily($q);
            if (!$r) {
                linearFamilyCheck(abs($b)>$y || $d>$x || abs($m)>$y+abs($b) || !$b || abs($b)>=10 || abs($m)>=10,
                    'Unexpected rejection '.$q['prompt']);
                continue;
            }
            linearFamilyCheck([$r['xmin'],$r['xmax'],$r['ymin'],$r['ymax']]=== [-$x,$x,-$y,$y],'Viewport changed');
            linearFamilyCheck(count($r['rows'])>=2 && count($r['rows'])<=8,'Family size');
            $first=$r['rows'][0];
            linearFamilyCheck([$first['m'],$first['d'],$first['b']]===[$m,$d,$b],'First version changed');
            $seen=[];
            foreach ($r['rows'] as $row) {
                [$u,$v,$w]=[$row['m'],$row['d'],$row['b']];
                linearFamilyCheck(($u<=>0)===($m<=>0) && ($b<=>0)===($w<=>0) && ($v===1)===($d===1) &&
                    (abs($m)===1)===(abs($u)===1) && (abs($u)<=>$v)===(abs($m)<=>$d),'Changed difficulty');
                $visible=[];
                $scale=$r['subdivisions'];
                linearFamilyCheck(in_array($scale,[1,2],true) && ($scale===1 || $v>1),'Unexpected precision');
                for ($i=-$x*$scale;$i<=$x*$scale;$i++)
                    if (($u*$i)%$v===0 && abs($u*$i/$v+$w*$scale)<=$y*$scale) $visible[]=$i;
                linearFamilyCheck(count($visible)>=2 && in_array(0,$visible,true),'Not drawable');
                $key=$u.'/'.$v.'/'.$w;
                linearFamilyCheck(!isset($seen[$key]),'Duplicate candidate');
                $seen[$key]=true;
                $again=stemStudioLinearFamily(['prompt'=>str_replace('{{equation}}',$row['equation'],$r['template'])]+$q);
                linearFamilyCheck(($again['rows'][0]??null)===$row,'Equation string changed its line');
            }
        }
    }
}
$steep=linearFamilyItem(7,7);
$steep['prompt']='Graph each linear equation. y = 11/4x - 2';
$family=stemStudioLinearFamily($steep);
linearFamilyCheck($family && $family['subdivisions']===2,'Missing half-square mode');
foreach ($family['rows'] as $row) {
    linearFamilyCheck(abs($row['m'])>7+abs($row['b']) && abs($row['m'])<=2*(7+abs($row['b'])),
        'Changed precision between versions');
}
linearFamilyCheck(!stemStudioLinearFamily(['prompt'=>'Graph y = 31/4x - 2']+$steep),'No visible midpoint');
echo "$checks linear family checks passed.\n";
