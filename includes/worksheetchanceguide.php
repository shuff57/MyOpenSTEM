<?php
// A supplied marginal probability is not a conditional probability. Keep
// the distinction in the teacher's guide even when the conventional answer
// is an exactly representable decimal.
final class StemStudioChanceGuide {
    public static function make(array $q): ?array {
        if (!in_array($q['type'],['number','multipart'],true) || isset($q['responseLayout']) ||
            ($q['diagram']['source']??null)!=='geometry-diagram' || !stemStudioResponseCropId($q) ||
            !is_string($q['diagram']['params']['diagram']??null) ||
            !preg_match('/\bprobability\b/i',$q['prompt'])) return null;
        $drawing=json_decode($q['diagram']['params']['diagram'],true,24);
        if (!is_array($drawing['labels']??null) || !is_array($drawing['segments']??null)) return null;
        $text=array_column($drawing['labels'],'text');
        if (count(array_filter($text,'is_string'))!==count($drawing['labels'])) return null;
        return $q['type']==='number'?self::matches($q,$drawing,$text):self::spinner($q,$text);
    }

    private static function matches(array $q,array $drawing,array $labels): ?array {
        if (($q['sourceWarning']??'')!==stemStudioPrecisionNotice('number') ||
            isset($q['tolerance']) || !is_string($q['number']??null) ||
            !preg_match('/\bteam has two matches to play\.\s*'.
                'The probability that the team wins is (0\.\d{1,3})\s*'.
                'The probability that the team draws is (0\.\d{1,3})\s*'.
                'A win is worth (\d+) points?, a draw (\d+) points? and a loss 0 points?\.\s*'.
                'Calculate the probability that the team will score at least (\d+) points?\s+over the two matches\.?$/iuD',
                trim($q['prompt']),$m) || $m[3]<$m[5] || 2*$m[4]>=$m[5] ||
            preg_match('/\b(?:dependent|independent|given that|if the|conditional)\b/i',$q['prompt']) ||
            count($drawing['segments'])!==12) return null;
        $expected=['first match','second match',$m[1],$m[2],...array_fill(0,4,'Win'),
            ...array_fill(0,4,'Draw'),...array_fill(0,4,'Lose')];
        sort($labels,SORT_STRING);
        sort($expected,SORT_STRING);
        if ($labels!==$expected) return null;
        $win=(int)str_pad(substr($m[1],2),3,'0');
        $draw=(int)str_pad(substr($m[2],2),3,'0');
        if (!$win || !$draw || $win+$draw>=1000) return null;
        $answer=stemStudioExactDecimal((string)(1000000-(1000-$win)**2).'e-6');
        if (stemStudioExactDecimal($q['number'])!==$answer) return null;
        $q['type']='essay';
        $q['referenceKey']=sprintf(
            _('At least one win is necessary and sufficient. Assuming independent matches with the same probabilities, subtract the chance of no wins from 1. This gives 1 − (1 − %1$s)² = %2$s. The second-stage branches do not state conditional probabilities. Also accept a reasoned explanation that without independence the information does not determine one answer.'),
            $m[1],$answer);
        unset($q['number'],$q['sourceWarning']);
        return $q;
    }

    // The same printed directions determine the accepted notation in the
    // trial and the saved assignment. A teacher changing the text, key or
    // tolerance must not inherit an exact fraction rule from a past import.
    private static function spinnerTerms(string $prompt,string $task): ?array {
        if (!preg_match('/\bspinner\b/i',$prompt) ||
            !preg_match('/^(?:\(?a[.)]\h+)?(?:calculate|find) the value of x\.?$/iD',trim($task)) ||
            preg_match('/\b(?:round\w*|nearest|to \d+|decimal\w*|fraction\w*|percent\w*|significant|simpl\w*|lowest)\b|%/iu',$prompt) ||
            !preg_match_all('/^The probability of (?:a |an )?(\d) is ([1-9]?)x\.?\h*$/imu',$prompt,$terms,PREG_SET_ORDER) ||
            count($terms)<2 || count($terms)!==preg_match_all('/\bprobability of\b/i',$prompt)) return null;
        $total=$odd=0;
        $seen=[];
        foreach ($terms as [,$score,$multiple]) {
            if (isset($seen[$score])) return null;
            $seen[$score]=true;
            $total+=$n=(int)($multiple?:1);
            if ($score%2) $odd+=$n;
        }
        if (!$odd || $odd===$total || 1000000%$total) return null;
        return [$total,$odd,array_column($terms,1)];
    }

    public static function exactSpinnerField(string $prompt,array $part): bool {
        if (($part['tolerance']??null)!=='0' || isset($part['sourceRoundPlaces']) || isset($part['sourcePrecision']) ||
            !($terms=self::spinnerTerms($prompt,$part['prompt']??''))) return false;
        require_once __DIR__.'/worksheetdecimal.php';
        return ($part['number']??null)===stemStudioExactDecimal(intdiv(1000000,$terms[0]).'e-6');
    }

    private static function spinner(array $q,array $labels): ?array {
        if (array_column($q['parts']??[],'type')!==['essay','essay'] ||
            !($terms=self::spinnerTerms($q['prompt'],$q['parts'][0]['prompt'])) ||
            !preg_match('/\bspinner is spun twice\b.*\bscores are multiplied\b.*\bfinal score is odd\b/isu',$q['parts'][1]['prompt'])) return null;
        [$total,$odd,$scores]=$terms;
        if (count($scores)!==count($labels) || count(array_unique($labels))!==count($labels) ||
            array_diff($scores,$labels) ||
            !preg_match('~^x\h*=\h*1/'.$total.'\b~u',$q['parts'][0]['referenceKey']??'') ||
            !preg_match('~^(\d{1,5})/([1-9]\d{0,4})$~D',$q['parts'][1]['referenceKey']??'',$m) ||
            $m[1]*$total*$total!==$m[2]*$odd*$odd) return null;
        $x=stemStudioExactDecimal(intdiv(1000000,$total).'e-6');
        $q['parts'][0]=['type'=>'number','prompt'=>$q['parts'][0]['prompt'],'points'=>$q['parts'][0]['points'],
            'number'=>$x,'tolerance'=>'0'];
        $q['parts'][1]['referenceKey']=sprintf(
            _('The probabilities sum to 1, so %1$dx = 1. An odd product needs two odd scores. For independent spins the probability is (%2$d/%1$d)² = %3$s. Accept equivalent fractions or decimals.'),
            $total,$odd,$q['parts'][1]['referenceKey']);
        $q['responseLayout']=['owner'=>0,'figureBox'=>[],'fields'=>[
            ['kind'=>'value','box'=>[]],['kind'=>'written','box'=>[]]]];
        return $q;
    }
}
