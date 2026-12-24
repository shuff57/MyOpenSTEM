<?php
// Offline. Run php tests/stemstudio_measure_import.php from the project root.
require_once __DIR__.'/studio_statistics.inc.php';

// The independent readers deliberately agree with each proposed key, including
// the distractor. Keep signed data, repeated measurements and printed units.
$mean='The temperatures are −4.5 °C, -1.5 °C, 0 °C, 2 °C. Calculate the mean.';
$median='The four readings are -7.5 m, 4 m, 2 m, -1 m. Find the median.';
$range='The temperatures are 1.5 °F, −7.25 °F, 1.5 °F, 0 °F. Calculate the range.';
$mode='The readings are 2.0 cm, -1.5 cm, -1.50 cm, −1.5 cm, 2 cm. Find the mode.';
$outlier='The readings are 2 mm, 4 mm, 6 mm, 26 mm. Calculate the mean.';
foreach ([
    ['negative mean',$mean,'-1','1','°C'],
    ['unsorted even median',$median,'0.5','-1','m'],
    ['range crosses zero',$range,'8.75','1.5','°F'],
    ['same value in three spellings',$mode,'-1.5','2','cm'],
    ['explicit exclusion','Exclude the outlier of 26 mm. '.$outlier,'4','9.5','mm'],
    ['keep the outlier','Include all values, even the outlier. '.$outlier,'9.5','4','mm'],
    ['plain mean','Find the mean of 1.5, 2.5, 4.25.','2.75','2.5',''],
    ['middle is zero','Find the median of -4.5, 6.75, -3, 5, 0.','0','-3',''],
    ['all negative','Calculate the range of -6.4, -8.4, -6.4.','2','14.8',''],
    ['normalized mode','Find the mode of 2, 2.00, 3.5, 3.0.','2','3','']
] as [$name,$prompt,$answer,$trap,$unit]) {
    // Plain numeric Short keys convert to a number. Unit-bearing keys
    // exercise the distinct teacher-graded written path.
    foreach ($unit===''?['choices','number']:['choices','number','essay'] as $route) {
        $suffix=$route==='number' || $unit===''?'':' '.$unit;
        statisticsImport($name,$route,$prompt,$answer.$suffix,$trap.$suffix,true);
        statisticsImport($name.' wrong',$route,$prompt,$trap.$suffix,$answer.$suffix,false);
    }
}

$tied='The lengths are 2.5 cm, 4 cm, 2.50 cm, 4.0 cm, 8 cm. Find the mode.';
foreach ([
    ['first tied mode',$tied,'2.5'],
    ['second tied mode',$tied,'4'],
    ['all singleton values','The lengths are 1 cm, 3 cm, 5 cm. Find the mode.','3'],
    ['duplicate exclusion','Exclude the outlier of 9 cm. The lengths are 1 cm, 3 cm, 9 cm, 9 cm. Find the mean.','2'],
    ['absent exclusion','Exclude the outlier of 9 cm. The lengths are 1 cm, 3 cm, 5 cm. Find the median.','3'],
    ['missing observation','The four lengths are 1 cm, 3 cm, 5 cm. Find the range.','4'],
    ['unconverted scales','The lengths are 1 cm, 3 m, 5 cm. Find the range.','4']
] as [$name,$prompt,$key]) foreach (['choices','number','essay'] as $route) {
    $suffix=$route==='number'?'':' cm';
    statisticsImport($name,$route,$prompt,$key.$suffix,'13'.$suffix,false);
}

foreach (['choices','number'] as $route) {
    // Here the ordinary integer solver must decline. The second opinion
    // cannot supply a unique mode or resolve an ambiguous decimal separator.
    statisticsImport('tied integer mode',$route,'Find the mode of 2, 2, 4, 4.','2','4',false);
    statisticsImport('possible decimal commas',$route,'Find the mean of 1,5, 1,5.','3','1.5',false);
}
foreach (['choices','essay'] as $route) {
    statisticsImport('wrong nearest tenth',$route,
        'The lengths are 1 cm, 2 cm, 4 cm. Calculate the mean. Round to the nearest tenth.','2.4 cm','2.3 cm',false);
    statisticsImport('correct statistic label',$route,$mean,'mean = -1 °C','1 °C',true);
    statisticsImport('wrong statistic label',$route,$mean,'median = -1 °C','1 °C',false);
    statisticsImport('incorrect scale',$route,$range,'8.75 °C','8.75 °F',false);
    statisticsImport('reviewer rejects',$route,$median,'0.5 m','4 m',false,null,'disagree');
}
foreach (['.50 m','50 cm','1/2 m','(0.5 m)'] as $other)
    statisticsImport('equivalent median '.$other,'choices',$median,'0.5 m',$other,false);
statisticsImport('different lengths','choices',$median,'0.5 m','0.5 cm',true);
statisticsImport('independent calculation conflicts','number',$mean,'-1','1',false,'1');

$parent='Answer both questions.';
statisticsParts('two independent data sets',$parent,[$mean,$median],['-1','0.5'],true);
statisticsParts('swapped results',$parent,[$mean,$median],['0.5','-1'],false);
statisticsParts('tied mode in a part',$parent,[$range,$tied],['8.75','2.5'],false);

// Plain integer lists already have an exact local solver. It should never
// need a writer's key. Check both the fresh answer and an old wrong receipt.
foreach ([
    ['Find the mean of −9, 0, 3.','-2'],
    ['Calculate the median of 14, 1, 9, 4.','6.5'],
    ['Find the range of -8, -6, -20.','14'],
    ['Find the mode of 0, 2, 0, 6, 0.','0']
] as [$prompt,$expected]) {
    ++$cases;
    $scenario=['key'=>'99','reading'=>'99','verdict'=>'agree','blind'=>false,'reviewed'=>false];
    $row=['label'=>'1','directions'=>'','prompt'=>$prompt,'parts'=>[],'kind'=>'none','box'=>[],
        'settings'=>'','owner'=>0,'responses'=>[['kind'=>'value','box'=>[]]]];
    $item=stemStudioInventoryQuestion($row,1,'Statistics',null);
    $item['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('c',64)];
    $draft=['questions'=>[$item],'reviewNotes'=>''];
    stemStudioCompleteKeys($draft);
    $q=stemStudioNormalizeDraft($draft)['questions'][0];
    if (($q['number']??null)!==$expected || !stemStudioVerifiedArithmetic($q) || !empty($q['approved']))
        throw new LogicException('Lost exact local calculation for '.$prompt);
    statisticsScores($q,[$expected,'99']);
    $q['number']='99';
    statisticsStale($q,'fields','incorrect saved answer for '.$prompt);
}
if ($failures) throw new LogicException(implode("\n",$failures));
echo "$cases offline mean, median, range and mode imports, review gates and scores passed\n";
