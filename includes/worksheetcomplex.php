<?php
// Only a named complex-number exercise establishes that i² = −1. Keep
// arbitrary algebra, decimals, division and requests for work written.
// Read small Gaussian integer expressions as sums of products. No student
// expression is evaluated. The answer box accepts just the simplified pair.
final class StemStudioComplexProblem {
    private int $at=0;
    private function __construct(private string $body) {}

    private function next(): string {
        return $this->body[$this->at]??'';
    }

    private static function bounded(int $a,int $b): array {
        if (abs($a)>1000000 || abs($b)>1000000) throw new UnexpectedValueException();
        return [$a,$b];
    }

    private static function times(array $z,array $w): array {
        return self::bounded($z[0]*$w[0]-$z[1]*$w[1],$z[0]*$w[1]+$z[1]*$w[0]);
    }

    private function factor(int $depth): array {
        if ($this->next()==='(') {
            if ($depth>=4) throw new UnexpectedValueException();
            ++$this->at;
            $z=$this->sum($depth+1);
            if ($this->next()!==')') throw new UnexpectedValueException();
            ++$this->at;
        } elseif ($this->next()==='i') {
            ++$this->at;
            $z=[0,1];
        } elseif (preg_match('/\G(0|[1-9]\d{0,4})(?!\d)/',$this->body,$m,0,$this->at)) {
            $this->at+=strlen($m[0]);
            $z=[(int)$m[0],0];
        } else throw new UnexpectedValueException();
        if ($this->next()==='^') {
            ++$this->at;
            $power=$this->next();
            if ($power!=='2' && $power!=='3') throw new UnexpectedValueException();
            ++$this->at;
            $square=self::times($z,$z);
            $z=$power==='2'?$square:self::times($square,$z);
        }
        return $z;
    }

    private function sum(int $depth): array {
        $out=[0,0];
        do {
            $negative=$this->next()==='-';
            if ($negative || $this->next()==='+') ++$this->at;
            $z=$this->factor($depth);
            while (true) {
                if ($this->next()==='*') {
                    ++$this->at;
                    if ($this->next()==='-') {
                        $negative=!$negative;
                        ++$this->at;
                    }
                } elseif ($this->next()!=='(' &&
                    !($this->next()==='i' && ctype_digit($this->body[$this->at-1]))) break;
                $z=self::times($z,$this->factor($depth));
            }
            $s=$negative?-1:1;
            $out=self::bounded($out[0]+$s*$z[0],$out[1]+$s*$z[1]);
        } while ($this->next()==='+' || $this->next()==='-');
        return $out;
    }

    public static function solve(string $text): ?array {
        if (PHP_INT_SIZE<8 || strlen($text)>320 || !str_contains($text,'i') ||
            !preg_match('/^(?i:(?:operations with )?complex numbers)[.:]?\s+(?i:simplify(?: each expression)?)[.:]\s+([i\d+−·×*^²³()\h-]+)$/uD',trim($text),$m) ||
            !str_contains($m[1],'i') || preg_match('/\d\h+\d/u',$m[1])) return null;
        $body=preg_replace('/\h+/u','',strtr($m[1],['−'=>'-','·'=>'*','×'=>'*','²'=>'^2','³'=>'^3']));
        if (strlen($body)>100) return null;
        $reader=new self($body);
        try {
            $z=$reader->sum(0);
        } catch (UnexpectedValueException $e) {
            return null;
        }
        return $reader->next()===''?$z:null;
    }

    public static function answer(array $z): string {
        [$a,$b]=$z;
        if (!$b) return (string)$a;
        return ($a?(string)$a:'').($b<0?'-':($a?'+':'')).(abs($b)===1?'':abs($b)).'i';
    }
}

function stemStudioComplexSource(array $q): bool {
    return !empty($q['worksheetImport']) && stemStudioPageConfirmed($q) &&
        is_array($q['responseLayout']['fields']??null) && count($q['responseLayout']['fields'])===1 &&
        ($q['responseLayout']['fields'][0]['kind']??null)==='value' &&
        ($q['responseLayout']['fields'][0]['box']??null)===[] &&
        !array_intersect(array_keys($q),['parts','figure','diagram','pin','qid','variants','rubric','sigfigs',
            'tableCells','quantityAnswer','quantityUnit','tolerance','units','bestOf','sketch','expression','number']);
}

// A local result only replaces a writer proposal. Independent readers
// still have to solve, compare and confirm the original page and boxes.
function stemStudioFillComplex(array &$q): bool {
    if (($q['type']??null)!=='essay' || !is_string($q['prompt']??null) || !str_contains($q['prompt'],'i') ||
        !empty($q['approved']) || !empty($q['verified']) || !empty($q['answerVerified']) || !empty($q['sourceWarning']) ||
        array_intersect(array_keys($q),['answerCheck','answerSeal','referenceKey','blankanswer','blankalt1','blankalt2']) ||
        !stemStudioComplexSource($q) || !($pair=StemStudioComplexProblem::solve($q['prompt'])) || !$pair[1]) return false;
    $q['prompt']=rtrim($q['prompt']).' ___';
    $q['type']='string';
    $q['blankanswer']=StemStudioComplexProblem::answer($pair);
    $q['blankalt1']=$q['blankalt2']='';
    $q['casesensitive']=true;
    stemStudioUpdateVerification($q);
    return true;
}

function stemStudioComplexKey(array $q): ?array {
    if (($q['type']??null)!=='string' || ($q['casesensitive']??null)!==true ||
        !is_string($q['prompt']??null) || !str_ends_with($q['prompt'],' ___') ||
        ($q['blankalt1']??'')!=='' || ($q['blankalt2']??'')!=='' || !stemStudioComplexSource($q)) return null;
    $pair=StemStudioComplexProblem::solve(substr($q['prompt'],0,-4));
    return $pair && $pair[1] && ($q['blankanswer']??null)===StemStudioComplexProblem::answer($pair)?$pair:null;
}

// A separate solver has seen the expression without the proposed key.
// Compare its entire final answer with the exact arithmetic above. The
// general label reviewer cannot infer the accepted input from a string key.
// Return null for all other question types so their normal checks still run.
function stemStudioComplexAgreement(array $q,string $solution): ?bool {
    if (!empty($q['sourceWarning']) || !empty($q['approved']) || !is_string($q['prompt']??null) ||
        stripos($q['prompt'],'complex numbers')===false) return null;
    if (($q['type']??null)==='number' && ($q['tolerance']??null)==='0' && !isset($q['sourceRoundPlaces'])) {
        $source=$q;
        unset($source['number'],$source['tolerance']);
        if (!stemStudioComplexSource($source) || !($pair=StemStudioComplexProblem::solve($q['prompt'])) ||
            $pair[1] || ($q['number']??null)!==(string)$pair[0]) return null;
    } elseif (!($pair=stemStudioComplexKey($q))) return null;
    $line=trim($solution);
    if (preg_match_all('/(?:^|\R)\h*final\h+answer\h*[:=]\h*/iu',$line,$labels,PREG_OFFSET_CAPTURE)) {
        if (count($labels[0])!==1) return false;
        [$label,$pos]=$labels[0][0];
        $line=substr($line,$pos+strlen($label));
    }
    return !preg_match('/\d\h+\d/u',$line) &&
        preg_replace('/\h+/u','',str_replace('−','-',$line))===StemStudioComplexProblem::answer($pair);
}

function stemStudioComplexRules(array $item,array &$compiled): void {
    if (!($pair=stemStudioComplexKey($item)) || ($same=stemStudioKeyUnchanged($compiled['control'],''))===null) return;
    if (!str_contains($compiled['control'],'loadlibrary("stemstudioquantity")'))
        $compiled['control'].="\n".'loadlibrary("stemstudioquantity")';
    $compiled['control'].="\n".'if ('.$same.') {'."\n".
        '    $overridescore = stemstudiocomplex(getstuans($stuanswers,$thisq),'.$pair[0].','.$pair[1].')'."\n".'}';
}
