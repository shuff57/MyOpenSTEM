<?php
// A graph of two linear half-planes on a blank numbered unit grid.
// The page checker reads the original independently of the proposed key.
// A model never supplies native formulas, code, coordinates or scoring.
const STEM_STUDIO_REGION_AUDIT = <<<'AUDIT'
For regionSource, read the ORIGINAL page, ignoring any proposed grid settings. For each task to graph a system of exactly two linear inequalities, copy its printed exercise label and the first and second inequalities verbatim in order. Set blankUnit=true only for an unmarked, centered, square Cartesian grid, equal positive and negative bounds on both axes, every nonzero integer labelled, one square per unit, no additional instructions or annotations. Count the squares from zero to the outermost numbered tick on each axis and report that common number as half. Optional x and y captions on otherwise identical axes and an optional 0 at the origin are styling differences. Reject a missing nonzero tick label, any additional point, different bounds, different scale or anything other than one drawing response. For unrelated, unclear or unsupported tasks return blankUnit=false, half=0 and empty strings.
AUDIT;

function stemStudioRegionSchema(): array {
    $fields=array_fill_keys(['label','first','second'],['type'=>'string'])+
        ['blankUnit'=>['type'=>'boolean'],'half'=>['type'=>'integer']];
    return ['type'=>'object','additionalProperties'=>false,'properties'=>$fields,'required'=>array_keys($fields)];
}

// Return signed integer coefficients for ax+by > c (or >= c), keeping
// the exact printed relation for the second reading. Restrict the grammar
// to a single term on each axis. Never collapse separated digits.
function stemStudioHalfPlane(string $text): ?array {
    if (strlen($text)>80 || !mb_check_encoding($text,'UTF-8') || preg_match('/\d\h+\d/u',$text)) return null;
    $plain=preg_replace('/\h+/u','',strtr($text,['−'=>'-','≤'=>'<=','≥'=>'>=']));
    if (!preg_match('/^([^<>]+)([<>]=?)([^<>]+)$/D',$plain,$m)) return null;
    [,$left,$symbol,$right]=$m;
    $coefficient=static fn($n)=>match($n) {'','+'=>1,'-'=>-1,default=>(int)$n};
    $integer='(?:0|-?[1-9]\d?)';
    $term='(?:[1-9]\d?)?';
    if ($left==='y' && preg_match('/^(-?'.$term.')x([+-](?:0|[1-9]\d?))?$/D',$right,$r)) {
        $a=-$coefficient($r[1]);
        $b=1;
        $c=(int)($r[2]??0);
    } elseif (preg_match('/^'.$integer.'$/D',$right)) {
        $c=(int)$right;
        if ($left==='y') [$a,$b]=[0,1];
        elseif ($left==='x') [$a,$b]=[1,0];
        elseif (preg_match('/^(-?'.$term.')x([+-]'.$term.')y$/D',$left,$r))
            [$a,$b]=[$coefficient($r[1]),$coefficient($r[2])];
        else return null;
    } else return null;
    if ($symbol[0]==='<') [$a,$b,$c]=[-$a,-$b,-$c];
    return ['printed'=>$plain,'a'=>$a,'b'=>$b,'c'=>$c,'closed'=>strlen($symbol)===2];
}

// The native plot snaps to whole grid intersections. Require two exact
// points per boundary, a point on each side and an actual overlap.
function stemStudioRegionPlan(array $q): ?array {
    if (($q['worksheetImport']??null)!==true || ($q['type']??null)!=='essay' ||
        !is_string($q['prompt']??null) || strlen($q['prompt'])>512 ||
        !empty($q['sourceWarning']) || !empty($q['sourcePointsReview']) ||
        array_intersect(array_keys($q),['parts','figure','variants','qid','pin','table','tableCells','bestOf',
            'sketch','units','tolerance','sigfigs','rubric','missingImage','linePractice','numericPractice','sourceDetached']) ||
        !preg_match('/^(?:systems of (?:linear )?inequalities[.:]?\R)?(?:graph|sketch) the solution to each system of '.
            '(?:linear )?inequalities\.\R([^\r\n]+)\R([^\r\n]+)$/iuD',trim($q['prompt']),$m)) return null;
    $layout=$q['responseLayout']??null;
    if (($layout['owner']??null)!==0 || !stemStudioSourceRect($layout['figureBox']??null) ||
        !is_array($layout['fields']??null) || count($layout['fields'])!==1 ||
        ($layout['fields'][0]['kind']??null)!=='drawing' || ($layout['fields'][0]['box']??null)!==[] ||
        stemStudioResponseSpaces($q)!==[]) return null;
    $diagram=$q['diagram']??null;
    if (($diagram['source']??null)!=='coordinate-grid' || !is_array($diagram['params']??null) ||
        array_diff(array_keys($diagram),['id','alt','source','params','originalCrop'])) return null;
    foreach ([$diagram,$diagram['originalCrop']??null] as $pic)
        if (!is_string($pic['id']??null) || !preg_match('/^studio-[0-9a-f]{64}$/D',$pic['id'])) return null;
    $params=$diagram['params'];
    $h=$params['xmax']??null;
    if (!is_int($h) || $h<3 || $h>10) return null;
    $spec=stemStudioBlankGridSpec(['allBlankUnitGrids'=>true,'xHalf'=>$h,'yHalf'=>$h,'numbered'=>true]);
    if (!$spec || count($params)!==count($spec['params'])) return null;
    foreach ($spec['params'] as $k=>$v) if (($params[$k]??null)!==$v) return null;
    $lines=[];
    foreach ([$m[1],$m[2]] as $text) {
        $line=stemStudioHalfPlane($text);
        if (!$line) return null;
        ['a'=>$a,'b'=>$b,'c'=>$c,'closed'=>$closed]=$line;
        $above=$below=$on=[];
        for ($x=-$h;$x<=$h;$x++) for ($y=-$h;$y<=$h;$y++) {
            $value=$a*$x+$b*$y-$c;
            if (!$value) $on[]=[$x,$y];
            elseif ($value>0) $above["$x,$y"]=[$x,$y];
            else $below[]=[$x,$y];
        }
        if (count($on)<2 || !$above || !$below) return null;
        $points=[$on[0],end($on)];
        $positive=($b?:$a)>0;
        $shade=$b?($positive?'above':'below'):($positive?'right':'left');
        $op=($positive?'>':'<').($closed?'=':'');
        $native=$b?$op.'('.$c.'-('.$a.')*x)/('.$b.')':'x'.$op.intdiv($c,$a);
        $line+=['points'=>$points,'shade'=>$shade,'native'=>$native,'inside'=>reset($above),'outside'=>$below[0]];
        if ($lines) {
            if (!array_intersect_key($prior,$above) ||
                ($lines[0]['points']===$points)) return null;
        }
        $prior=$above;
        $lines[]=$line;
    }
    $key=[];
    foreach ($lines as $line) {
        [$p,$r]=$line['points'];
        $key[]=sprintf(_('Draw a %1$s line through (%2$d, %3$d) and (%4$d, %5$d). Shade %6$s.'),
            $line['closed']?_('solid'):_('dashed'),$p[0],$p[1],$r[0],$r[1],$line['shade']);
    }
    $key[]=_('The solution is the overlap of the two shaded regions.');
    return ['half'=>$h,'lines'=>$lines,'reference'=>implode("\n",$key)];
}

function stemStudioApplyRegionAudit(array &$item,array $row,array $check): void {
    $read=$check['regionSource']??null;
    if (($read['blankUnit']??null)!==true || ($row['kind']??null)!=='grid' ||
        ($row['parts']??null)!==[] || !is_string($read['label']??null) || !is_string($row['label']??null) ||
        !preg_match('/^[1-9]\d?[.)]?$/D',trim($row['label'])) ||
        rtrim(trim($row['label']),'.)')!==rtrim(trim($read['label']),'.)') ||
        ($check['responseCount']??null)!==1 || !stemStudioSourcePass($check) ||
        !stemStudioPageConfirmed($item) || !stemStudioSourceReady($item) ||
        array_intersect(array_keys($item),['approved','answerSeal','answerCheck','referenceKey']) ||
        !($plan=stemStudioRegionPlan($item)) || ($read['half']??null)!==$plan['half']) return;
    foreach (['first','second'] as $i=>$key) {
        if (!is_string($read[$key]??null) || (stemStudioHalfPlane($read[$key])['printed']??null)!==$plan['lines'][$i]['printed'])
            return;
    }
    $trial=$item;
    $trial['regionGraph']=true;
    $trial['referenceKey']=$plan['reference'];
    $trial['answerCheck']='linear-regions';
    $trial['answerSeal']=stemStudioAnswerSeal($trial);
    if (!is_string($trial['answerSeal'])) return;
    stemStudioUpdateVerification($trial);
    if (!empty($trial['verified'])) $item=$trial;
}

function stemStudioCheckedRegions(array $item): ?array {
    if (($item['regionGraph']??null)!==true || ($item['answerCheck']??null)!=='linear-regions' || !is_string($item['answerSeal']??null) ||
        !stemStudioPageConfirmed($item) || !stemStudioSourceReady($item) ||
        stemStudioAnswerSeal($item)!==$item['answerSeal'] || !($plan=stemStudioRegionPlan($item)) ||
        ($item['referenceKey']??null)!==$plan['reference']) return null;
    return $plan;
}

// An edit to the title or points invalidates automatic approval. After
// the teacher approves it again, retain the graph only if its exact
// printed inequalities, answer and grid still agree.
function stemStudioRegionGradePlan(array $item): ?array {
    if (($item['regionGraph']??null)!==true) return null;
    if (($item['approved']??false)!==true) return stemStudioCheckedRegions($item);
    $plan=stemStudioRegionPlan($item);
    return $plan && ($item['referenceKey']??null)===$plan['reference']?$plan:null;
}

// Compile just the grid, the two integer-coefficient boundaries and the
// inequality tool. Never interpolate a worksheet expression into control.
function stemStudioRegionQuestion(array $item,array $plan): array {
    $h=$plan['half'];
    $size=10+2*$h*intdiv(160,$h);
    $instructions=_('For each inequality choose a solid or dashed line. Select two points on the boundary, then a point on the side to shade. The two shaded regions overlap in the solution.');
    return ['type'=>'draw','isrand'=>0,
        'description'=>stemStudioText($item['title']??$item['prompt'],254),
        'text'=>nl2br(encodeQuickQuestionText($item['prompt']),false)."\n\n".encodeQuickQuestionText($instructions)."\n\n".'$answerbox',
        'control'=>implode("\n",['$grid = "-'.$h.','.$h.',-'.$h.','.$h.',1,1,'.$size.','.$size.'"',
            '$snaptogrid = "1:1"','$answerformat = "inequality,line"','$reltolerance = 0',
            '$answers = '.json_encode(array_column($plan['lines'],'native'),JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)])];
}

// Exercise the same five drawing layers, snap spacing and border that
// the assessment player submits. Only the inequality layer is populated.
function stemStudioRegionAttempts(array $plan): array {
    $h=$plan['half'];
    $step=intdiv(160,$h);
    $attempts=[];
    foreach (['inside','outside','style'] as $test) {
        $shapes=[];
        foreach ($plan['lines'] as $line) {
            $points=$line['points'];
            $points[]=$line[$test==='outside'?'outside':'inside'];
            $shape=[$line['closed']!==($test==='style')?'10':'10.2'];
            foreach ($points as [$x,$y]) array_push($shape,5+($x+$h)*$step,5+($h-$y)*$step);
            $shapes[]='('.implode(',',$shape).')';
        }
        $attempts[]=[';;;;;;;;'.implode(',',$shapes),$test==='inside'?1:0];
    }
    return $attempts;
}

// A teacher trial has no need for freehand strokes, arbitrary drawing
// modes or unsnapped coordinates. Require two distinct boundary points
// and a shading point strictly off that line for each completed shape.
function stemStudioRegionResponse($answer,int $half): bool {
    if ($answer==='' || $answer===';;;;;;;;') return true;
    if (!is_string($answer) || strlen($answer)>100 ||
        !preg_match('/^;;;;;;;;\(([^()]+)\)(?:,\(([^()]+)\))?$/D',$answer,$matches)) return false;
    $step=intdiv(160,$half);
    foreach (array_slice($matches,1) as $shape) {
        if (!preg_match('/^10(?:\.2)?(?:,[1-9]\d{0,2}){6}$/D',$shape)) return false;
        $points=array_map('intval',array_slice(explode(',',$shape),1));
        foreach ($points as $p) if ($p<5 || $p>5+2*$half*$step || ($p-5)%$step) return false;
        [$x,$y,$u,$v,$sx,$sy]=$points;
        if (($u-$x)*($sy-$y)===($v-$y)*($sx-$x)) return false;
    }
    return true;
}
