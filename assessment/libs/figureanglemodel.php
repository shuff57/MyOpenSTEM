<?php
// Shared by Studio and the native player. Only these settings may be
// serialized for a learner. The target and scoring bands are separate.
function figureanglemodel($angle): bool {
    return is_array($angle) && count($angle)===6 &&
        in_array($angle['mode']??null,['draw','measure'],true) &&
        in_array($angle['scale']??null,['single','double','ticks'],true) &&
        in_array($angle['side']??null,['right','left'],true) &&
        is_bool($angle['readout']??null) &&
        in_array($angle['step']??null,[1,5],true) && ($angle['mode']==='draw' || $angle['step']===1) &&
        is_int($angle['start']??null) && $angle['start']>=0 && $angle['start']<=180 &&
        $angle['start']%$angle['step']===0;
}

function figureanglegrading($target,$step,$tolerance,$outer,$percent): bool {
    return in_array($step,[1,5],true) && is_int($target) && $target>=0 && $target<=180 && $target%$step===0 &&
        is_int($tolerance) && $tolerance>=0 && $tolerance<max($target,180-$target) &&
        (($outer===0 && $percent===0) || (is_int($outer) && $outer>$tolerance && $outer<=180 &&
        is_int($percent) && $percent>0 && $percent<100));
}
