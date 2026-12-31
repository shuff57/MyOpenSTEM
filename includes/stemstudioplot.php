<?php
// Opt-in grading for Studio's single fixed-grid drawing. Only the generated
// native control contains the reference marks and weights.
final class StudioPlotGrading {
    private const EPSILON = 1e-12;
    private const MODES = ['dot','line','lineseg','vector'];
    private string $mode;
    private array $targets;
    private string $scoring;
    private int $hundredths;
    private array $weights;

    private function __construct() {}

    public static function fromDraft(string $mode, array $rows, $policy): self {
        if (!in_array($mode,self::MODES,true) || !$rows || count($rows)>12 ||
            !is_array($policy) || array_diff(array_keys($policy),['scoring','tolerance','weights']) ||
            !in_array($policy['scoring']??null,['mark','all'],true)) {
            throw new InvalidArgumentException(_('Choose per-mark or all-or-nothing grading for this plot.'));
        }
        $radius=$policy['tolerance']??null;
        if ((!is_int($radius) && !is_float($radius)) || !is_finite($radius) ||
            $radius<0 || $radius>0.5 || round($radius,2)!=(float)$radius) {
            throw new InvalidArgumentException(_('Enter a distance from 0 to 0.50 grid units with up to two decimal places.'));
        }
        $rule=new self();
        $rule->mode=$mode;
        $rule->scoring=$policy['scoring'];
        $rule->hundredths=(int)round($radius*100);
        $rule->weights=[];
        if (array_key_exists('weights',$policy)) {
            $weights=$policy['weights'];
            if ($rule->scoring!=='mark' || count($rows)<2 || !is_array($weights) ||
                !array_is_list($weights) || count($weights)!==count($rows)) {
                throw new InvalidArgumentException(_('Set one weight per mark for a plot with at least two separately graded marks.'));
            }
            foreach ($weights as $weight) {
                if (!is_int($weight) || $weight<1 || $weight>100)
                    throw new InvalidArgumentException(_('Each mark weight must be a whole number from 1 to 100.'));
            }
            $rule->weights=$weights;
        }
        $rule->targets=[];
        foreach ($rows as $row) {
            $mark=explode(',',str_replace('−','-',$row));
            if (count($mark)!==($mode==='dot'?2:4))
                throw new InvalidArgumentException(_('Enter x,y for a point or x1,y1,x2,y2 for each line.'));
            foreach ($mark as $i=>$value) {
                $value=trim($value);
                if (!preg_match('/^-?[0-9]{1,2}$/D',$value) || abs((int)$value)>10)
                    throw new InvalidArgumentException(_('Use whole coordinates from −10 to 10.'));
                $mark[$i]=(int)$value;
            }
            if ($mode!=='dot' && $mark[0]===$mark[2] && $mark[1]===$mark[3])
                throw new InvalidArgumentException(_('Choose two distinct endpoints.'));
            foreach ($rule->targets as $other) {
                if ($rule->matches($other,$mark,0))
                    throw new InvalidArgumentException(_('Each graded mark must be distinct. Remove the repeated mark.'));
            }
            $rule->targets[]=$mark;
        }
        return $rule;
    }

    public function mode(): string {
        return $this->mode;
    }

    // Legacy drawing answers remain available to the normal answer-release
    // renderer. Never substitute the author's anchors for a student's answer.
    public function control(): string {
        $answers=$rows=[];
        foreach ($this->targets as $m) {
            $rows[]=implode(',',$m);
            if ($this->mode==='dot' || $this->mode==='vector') {
                $answers[]=($this->mode==='dot'?'':'vector,').implode(',',$m);
            } else {
                [$x,$y,$u,$v]=$m;
                $dx=$u-$x;
                $dy=$v-$y;
                $answer=$dx?"($dy/$dx)*(x-($x))+($y)":"x=$x";
                if ($this->mode==='lineseg') {
                    $range=$dx?[$x,$u]:[$y,$v];
                    $answer.=','.min($range).','.max($range);
                }
                $answers[]=$answer;
            }
        }
        $private=implode(':',[$this->scoring,$this->hundredths,implode(',',$this->weights),implode(';',$rows)]);
        return implode("\n",['$grid = "-10,10,-10,10,1,1,440,440"','$snaptogrid = "1:1"',
            '$answerformat = "twopoint,'.$this->mode.'"','$answers = '.json_encode($answers),
            '$scoremethod = "studioplot1"','$plotgrading = "'.$private.'"']);
    }

    // Rebuild the whole control. A stale key, altered tool or malformed policy
    // must not silently switch the item back to ordinary drawing credit.
    public static function fromControl(string $control): ?self {
        $control=rtrim(str_replace("\r\n","\n",$control));
        if (strlen($control)>2048 ||
            !preg_match('/^\$answerformat = "twopoint,(dot|line|lineseg|vector)"$/m',$control,$tool) ||
            !preg_match('/\n\$plotgrading = "(mark|all):([0-9]{1,2}):([0-9,]*):([-0-9,;]+)"$/D',$control,$m)) return null;
        $policy=['scoring'=>$m[1],'tolerance'=>(int)$m[2]/100];
        if ($m[3]!=='') $policy['weights']=array_map('intval',explode(',',$m[3]));
        try {
            $rule=self::fromDraft($tool[1],explode(';',$m[4]),$policy);
        } catch (InvalidArgumentException $badRule) {
            return null;
        }
        return $control===$rule->control()?$rule:null;
    }

    // Used only by Studio's private correct-answer and blank checks.
    public function checkPacket(): string {
        $layer=$this->mode==='dot'?1:3;
        $tag=['line'=>'5','lineseg'=>'5.3','vector'=>'5.4'];
        $objects=[];
        foreach ($this->targets as $m) {
            $pixels=$layer===1?[]:[$tag[$this->mode]];
            foreach ($m as $i=>$v) $pixels[]=225+($i%2?-22:22)*$v;
            $objects[]='('.implode(',',$pixels).')';
        }
        $packet=array_fill(0,5,'');
        $packet[$layer]=implode(',',$objects);
        return implode(';;',$packet);
    }

    public function teacherKey(): string {
        $lines=[];
        foreach ($this->targets as $i=>$m) {
            $a='('.$m[0].', '.$m[1].')';
            $b=$this->mode==='dot'?'':'('.$m[2].', '.$m[3].')';
            $mark=match ($this->mode) {
                'dot'=>$a,
                'line'=>sprintf(_('Line through %1$s and %2$s'),$a,$b),
                'lineseg'=>sprintf(_('Segment between %1$s and %2$s'),$a,$b),
                'vector'=>sprintf(_('Arrow from %1$s to %2$s'),$a,$b),
            };
            if ($this->weights) $mark.=' · '.sprintf(_('weight %1$d of %2$d'),$this->weights[$i],array_sum($this->weights));
            $lines[]=$mark;
        }
        $lines[]=$this->instructions();
        return implode("\n",$lines);
    }

    public function instructions(): string {
        $distance=$this->hundredths/100;
        $geometry=match ($this->mode) {
            'dot'=>$distance ? sprintf(_('Place each point within %s grid units of its target.'),$distance)
                : _('Place each point exactly.'),
            'line'=>$distance ? sprintf(_('Each line must stay within %s grid units of its target across the grid.'),$distance)
                : _('Use any two distinct points on each exact line.'),
            'lineseg'=>$distance ? sprintf(_('Place both endpoints within %s grid units of their targets, in either order.'),$distance)
                : _('Match both endpoints exactly, in either order.'),
            'vector'=>$distance ? sprintf(_('Place the tail and tip within %s grid units of their respective targets.'),$distance)
                : _('Match the tail and tip of each arrow exactly.'),
        };
        return $geometry.' '.($this->scoring==='all'
            ? _('For credit, match every mark and include no extras.')
            : _('Each correct mark earns credit. Extra marks reduce the score.'));
    }

    // Unit normal and the two ends of the visible span of an infinite line.
    private static function line(array $p): ?array {
        [$x,$y,$u,$v]=$p;
        $len=hypot($u-$x,$v-$y);
        if (!is_finite($len) || $len<=self::EPSILON) return null;
        $a=($y-$v)/$len;
        $b=($u-$x)/$len;
        $c=$a*$x+$b*$y;
        if (!is_finite($c)) return null;
        $lo=-INF;
        $hi=INF;
        foreach ([[$a*$c,$b],[$b*$c,-$a]] as [$origin,$delta]) {
            if (abs($delta)<self::EPSILON) {
                if (abs($origin)>10+self::EPSILON) return null;
                continue;
            }
            $t=(-10-$origin)/$delta;
            $s=(10-$origin)/$delta;
            $lo=max($lo,min($t,$s));
            $hi=min($hi,max($t,$s));
        }
        if ($hi-$lo<=self::EPSILON) return null;
        return [$a,$b,$c,[[$a*$c+$lo*$b,$b*$c-$lo*$a],[$a*$c+$hi*$b,$b*$c-$hi*$a]]];
    }

    private function matches(array $key, array $answer, float $distance): bool {
        if ($this->mode==='line') {
            // Normalizing very close anchors can magnify rounding across
            // the 20-unit span. Keep the allowance for this comparison
            // separate from the coincidence check and endpoint distances.
            $limit=$distance+1e-10;
            $a=self::line($key);
            $b=self::line($answer);
            if (!$a || !$b) return false;
            // Comparing just the two supplied anchors would let a short
            // crossing stroke stand in for a very different line.
            foreach ([[$a,$b],[$b,$a]] as [$line,$other]) {
                foreach ($line[3] as [$x,$y]) {
                    if (abs($other[0]*$x+$other[1]*$y-$other[2])>$limit) return false;
                }
            }
            return true;
        }
        $limit=$distance+self::EPSILON;
        $near=static fn($i,$j)=>hypot($key[$i]-$answer[$j],$key[$i+1]-$answer[$j+1])<=$limit;
        if ($this->mode==='dot') return $near(0,0);
        if (hypot($answer[0]-$answer[2],$answer[1]-$answer[3])<=self::EPSILON) return false;
        return ($near(0,0) && $near(2,2)) ||
            ($this->mode==='lineseg' && $near(0,2) && $near(2,0));
    }

    // Reassign an earlier match only if it can keep its credit. Trying the
    // highest-weight targets first maximizes the matched weight when two
    // tolerance regions overlap, regardless of the order of the response.
    private static function matchMark(int $target, array $edges, array &$owner, array &$seen): bool {
        foreach ($edges[$target] as $i) {
            if (isset($seen[$i])) continue;
            $seen[$i]=true;
            if (!isset($owner[$i]) || self::matchMark($owner[$i],$edges,$owner,$seen)) {
                $owner[$i]=$target;
                return true;
            }
        }
        return false;
    }

    public function evaluate(array $submitted): array {
        $count=count($this->targets);
        $marks=count($submitted);
        $matched=array_fill(0,$count,false);
        $weights=$this->weights ?: array_fill(0,$count,1);
        $total=array_sum($weights);
        arsort($weights,SORT_NUMERIC);
        $owner=$edges=[];
        $credit=0;
        foreach ($weights as $t=>$weight) {
            $edges[$t]=[];
            foreach ($submitted as $i=>$mark) {
                if (!$this->matches($this->targets[$t],$mark,$this->hundredths/100)) continue;
                // A repeated mark still counts as an extra, but cannot be
                // used twice at the boundary of overlapping tolerances.
                foreach ($edges[$t] as $earlier) {
                    if ($this->matches($submitted[$earlier],$mark,0)) continue 2;
                }
                $edges[$t][]=$i;
                // At most count - 1 of these can belong to other targets.
                if (count($edges[$t])===$count) break;
            }
            $seen=[];
            if (self::matchMark($t,$edges,$owner,$seen)) {
                $matched[$t]=true;
                $credit+=$weight;
            }
        }
        $score=$this->scoring==='all' ? (float)($credit===$total && $marks===$count)
            : ($credit/$total)*$count/max($marks,$count);
        return ['credit'=>$score,'plot'=>['matched'=>$matched,'submitted'=>$marks,'extra'=>max(0,$marks-$count)]];
    }
}
