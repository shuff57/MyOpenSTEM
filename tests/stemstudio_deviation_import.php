<?php
// Run php tests/stemstudio_deviation_import.php from the project root.
require_once __DIR__.'/studio_statistics.inc.php';

$sample='Use the sample formula. ';
$population='Use the whole population. ';
$end=' Calculate the standard deviation.';
// The two answers are independently chosen. The second can result from
// dropping a sign, losing the prefix of the list or using the mean.
foreach ([
    ['signed sample',$sample,'−6, 2, 10','cm','8','4'],
    ['negative inside list',$population,'8, -6, 2, 2, 6','m','4.8','2'],
    ['negative decimal',$population,'-0.4, 0.2, 0.2, 0.4','m','0.3','0.1'],
    ['leading decimal',$population,'.5, 5, 5, 5, 8','cm','2.4','1.2'],
    ['equal observations',$sample,'7, 7, 7, 7','s','0','7'],
    ['exact decimal result',$population,'4, 4, 10, 10, 29','cm','9.2','11.4'],
    ['temperature sample',$sample,'-1, 4, 9','°F','5','4'],
    ['temperature population',$population,'-2.5, 0.5, -2.5, 0.5','°C','1.5','1']
] as [$name,$intro,$numbers,$unit,$yes,$no]) {
    $text=$intro.'The readings are '.str_replace(', ',' '.$unit.', ',$numbers).' '.$unit.'.';
    foreach (['choices','essay','number'] as $route) {
        $suffix=$route==='number'?'':' '.$unit;
        statisticsImport($name,$route,$text.$end,$yes.$suffix,$no.$suffix,true);
        statisticsImport($name.' wrong value',$route,$text.$end,$no.$suffix,$yes.$suffix,false);
    }
    if (in_array($unit,['°C','°F'],true)) {
        $wrong=$unit==='°C'?'°F':'°C';
        $explicit=$text.' Calculate the standard deviation in '.$unit.'.';
        statisticsImport('matching temperature scale','number',$explicit,$yes,$no,true,$yes.' '.$unit);
        statisticsImport('wrong temperature reported','number',$explicit,$yes,$no,false,$yes.' '.$wrong);
        foreach (['choices','essay'] as $route)
            statisticsImport('mismatched '.$unit,$route,$explicit,$yes.' '.$wrong,$yes.' '.$unit,false);
    }
}
// The population deviation of all five readings is 46, but removing
// the outlier leaves a deviation of 15. Never approve the unfiltered key.
foreach ([
    ['excluded observation',$population.'Exclude the outlier of 130 cm. The readings are 5 cm, 5 cm, 35 cm, 35 cm, 130 cm.','46'],
    ['missing convention','The readings are 2 cm, 5 cm, 8 cm.','3'],
    ['conflicting conventions',$sample.$population.'The readings are 2 cm, 5 cm, 8 cm.','3'],
    ['zero printed count',$sample.'The 0 readings are 2 cm, 5 cm, 8 cm.','3'],
    ['mixed scales',$sample.'The readings are 2 m, 5 cm, 8 cm.','3']
] as [$name,$text,$key]) foreach (['choices','essay','number'] as $route) {
    $suffix=$route==='number'?'':' cm';
    statisticsImport($name,$route,$text.$end,$key.$suffix,'15'.$suffix,false);
}
$prompt=$sample.'The readings are 2 cm, 5 cm, 8 cm.'.$end;
foreach (['choices','number','essay'] as $route) {
    $suffix=$route==='number'?'':' cm';
    statisticsImport('independent reviewer rejects',$route,$prompt,'3'.$suffix,'5'.$suffix,false,null,'disagree');
    if ($route!=='essay') statisticsImport('blind calculation differs',$route,$prompt,'3'.$suffix,'5'.$suffix,false,'5'.$suffix);
    foreach (['SD','std deviation','standard-deviation'] as $name) {
        $abbreviation=str_replace('standard deviation',$name,$prompt);
        statisticsImport($name,$route,$abbreviation,'3'.$suffix,'9'.$suffix,true);
        statisticsImport($name.' mistaken variance',$route,$abbreviation,'9'.$suffix,'3'.$suffix,false);
    }
}
foreach (['choices','essay'] as $route) {
    $whole=$population.'The four readings are 1 cm, 5 cm, 1 cm, 5 cm.'.$end;
    statisticsImport('sample symbol',$route,$prompt,'s = 3 cm','5 cm',true);
    statisticsImport('population symbol',$route,$whole,'σ = 2 cm','3 cm',true);
    statisticsImport('wrong sample symbol',$route,$prompt,'σ = 3 cm','5 cm',false);
    statisticsImport('wrong population symbol',$route,$whole,'s = 2 cm','3 cm',false);
    foreach (['mean','median','length'] as $label)
        statisticsImport('incorrect label '.$label,$route,$prompt,$label.' = 3 cm','5 cm',false);
}
// Every option must be distinguishable. Do not give zero credit to a
// mathematically equivalent form even if a reader selected the shorter one.
foreach (['SD = 3 cm','√9 cm','(3 cm)','3 (cm)','+ 3 cm','.03 m','30 mm','3.0 cm'] as $duplicate) {
    statisticsImport('equivalent choice '.$duplicate,'choices',$prompt,'3 cm',$duplicate,false);
}
statisticsImport('different quantity','choices',$prompt,'3 cm','−3 cm',true);
foreach (['choices','number'] as $route) {
    foreach (['1, 5, 1, 5','1,5,1,5'] as $data)
        statisticsImport('clear separators '.$data,$route,'Find the population standard deviation of '.$data.'.','2','0',true);
    foreach (['1,5, 1,5','1,5'] as $data)
        statisticsImport('possible decimal comma '.$data,$route,'Find the population standard deviation of '.$data.'.','2','0',false);
}
$both='Answer both questions.';
$arithmetic='What is 2 + 2?';
statisticsParts('independent numeric parts',$both,[$prompt,$arithmetic],['3','4'],true);
statisticsParts('variance in the first part',$both,[$prompt,$arithmetic],['9','4'],false);
statisticsParts('negative deviation in the last part',$both,[$arithmetic,$prompt],['4','-3'],false);
statisticsParts('convention in the shared prompt',trim($sample),[substr($prompt,strlen($sample)),$arithmetic],['9','4'],false);
statisticsParts('shared request','Calculate the sample standard deviation of each set.',
    ['2 cm, 5 cm, 8 cm','4 cm, 8 cm, 12 cm'],['9','4'],false);
if ($failures) throw new LogicException(implode("\n",$failures));
echo "$cases offline deviation imports, saved checks, review holds and native scoring cases passed\n";
