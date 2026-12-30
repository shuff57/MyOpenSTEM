<?php
// An event can be the union of two outcomes, while two proposed final
// probabilities are a conflict. Only disambiguate that language when the
// sampling model and the exact fraction can be checked locally as well.
function stemStudioDrawCount(string $word): ?int {
    if (preg_match('/^(?:0|[1-9]\d?)$/D',$word)) return (int)$word;
    $value=array_search(strtolower($word),['zero','one','two','three','four','five','six','seven','eight','nine',
        'ten','eleven','twelve','thirteen','fourteen','fifteen','sixteen','seventeen','eighteen','nineteen','twenty'],true);
    return $value===false?null:$value;
}

// Choose at most 12 objects from at most 52. Every intermediate product
// fits an integer on the 64-bit worksheet worker.
function stemStudioSampleCount(int $n,int $k): int {
    if ($k<0 || $n<$k || $n>52 || $k>12 || PHP_INT_SIZE<8) return 0;
    $ways=1;
    for ($i=1;$i<=$k;$i++) $ways=intdiv($ways*($n-$i+1),$i);
    return $ways;
}

function stemStudioUniformDraw(string $text): ?array {
    if (strlen($text)>700 || PHP_INT_SIZE<8) return null;
    $text=preg_replace('/\s+/u',' ',trim($text));
    $number='([a-z]{3,9}|[1-9]\d?)';
    if (preg_match('/^You are dealt '.$number.' cards from a standard (?:and )?shuffled deck of playing cards\. '.
        'Note that a standard deck has 52 cards and four of those are (aces|kings|queens|jacks)\. '.
        'What is the probability that you(?:\x27ll| will) have (at most|at least|exactly) '.$number.' \2 in your hand\?$/iD',$text,$m)) {
        $total=52;
        $hits=4;
        $draw=stemStudioDrawCount($m[1]);
        $category=strtolower($m[2]);
        $objects='cards';
        $card=true;
        $comparison=strtolower($m[3]);
        $limit=stemStudioDrawCount($m[4]);
    } elseif (preg_match('/^A (bag|box|jar|bin) contains '.$number.' ([a-z]+) ([a-z]+s) and '.$number.' ([a-z]+) \4\. '.
        'If '.$number.' \4 are (?:picked|drawn|selected) from the \1 at random(?: without replacement)?, '.
        'what is the probability that (at most|at least|exactly) '.$number.' of them are ([a-z]+)\?$/iD',$text,$m)) {
        $left=stemStudioDrawCount($m[2]);
        $right=stemStudioDrawCount($m[5]);
        $category=strtolower($m[10]);
        $objects=strtolower($m[4]);
        $a=strtolower($m[3]);
        $b=strtolower($m[6]);
        if (!$left || !$right || $a===$b || !in_array($category,[$a,$b],true)) return null;
        $total=$left+$right;
        $hits=$category===$a?$left:$right;
        $draw=stemStudioDrawCount($m[7]);
        $card=false;
        $comparison=strtolower($m[8]);
        $limit=stemStudioDrawCount($m[9]);
    } else return null;
    if ($draw===null || $limit===null || $draw<1 || $draw>$total || $draw>12 || $total>52 ||
        $limit>min($draw,$hits)) return null;
    $all=stemStudioSampleCount($total,$draw);
    $ways=0;
    $complement=[];
    for ($i=max(0,$draw-($total-$hits));$i<=min($draw,$hits);$i++) {
        $included=match($comparison) {'at most'=>$i<=$limit,'at least'=>$i>=$limit,'exactly'=>$i===$limit};
        if ($included) $ways+=stemStudioSampleCount($hits,$i)*stemStudioSampleCount($total-$hits,$draw-$i);
        else $complement[]=$i;
    }
    if (!$ways || $ways>=$all) return null;
    $a=$ways;
    $b=$all;
    while ($b) [$a,$b]=[$b,$a%$b];
    $fraction=intdiv($ways,$a).'/'.intdiv($all,$a);
    return compact('total','hits','draw','objects','category','card','comparison','limit','complement','fraction');
}

// Only the uncertainty check sees this copy. The original, complete work
// still goes to the contradiction tests and the independent comparison.
function stemStudioUniformDrawEvidence(string $prompt,string $text,array $key): bool {
    if (($key['type']??'')!=='essay' || isset($key['options']) || strlen($text)>2500 ||
        !($sample=stemStudioUniformDraw($prompt)) || ($key['answer']??null)!==$sample['fraction'] ||
        !str_ends_with($text,"\nFinal answer: ".$sample['fraction'])) return false;
    ['total'=>$total,'draw'=>$draw,'category'=>$category,'limit'=>$limit,'comparison'=>$comparison]=$sample;
    $event=$sample['card']?"$draw-card hands":"groups of $draw from the $total ".$sample['objects'];
    $text=preg_replace('/\bassuming all '.$event.' are equally likely\./i','uniform sample.',$text);
    if (count($sample['complement'])===2) {
        [$one,$two]=$sample['complement'];
        $text=preg_replace('/\bthe complement is (?:getting |exactly )?'.$one.' or (?:exactly )?'.$two.' '.
            $category.'\b/i','complement cases',$text);
        $text=str_ireplace('P('.$one.' or '.$two.' '.$category.')','P(complement)',$text);
    }
    return stripos($text,"$comparison $limit $category")!==false && !stemStudioUncertainQuantity($text);
}

// In a named union, "in A or B" describes membership. Require the same
// union in the question AND calculation. A second "or", numeric choices,
// uncertainty about the count or a different pair still blocks the check.
function stemStudioUnionEvidence(string $prompt,string $text): bool {
    if (!preg_match('/\bP\(\h*([a-z]{2,30})\h*∪\h*([a-z]{2,30})\h*\)/iu',$prompt,$names) ||
        strcasecmp($names[1],$names[2])===0 || substr_count($prompt,'∪')!==1 ||
        !preg_match('/^P\(\h*'.$names[1].'\h*∪\h*'.$names[2].'\h*\)\h*=/imu',$text)) return false;
    $count=preg_replace('/\bin\h+'.$names[1].'\h+or\h+'.$names[2].'\h+is\h+(?=\d)/iu','in the union is ',$text,1,$n);
    return $n===1 && !stemStudioUncertainQuantity($count);
}
