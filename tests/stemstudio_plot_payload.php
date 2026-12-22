<?php
// Synthetic Studio plotting submissions through native V2 and a local gradebook.
if (PHP_SAPI!=='cli') exit(2);
$plots=$attempts=[];
$equivalent=['(1/1,1+1)','(sqrt(1),sqrt(4))','((1),2)','(2-1,3-1)',
    '(1e0,20e-1)','(1+sign(0),2e^0)','(1+sign(1-1),2*e/e)','(1e+0,2+sign(-0))',
    '(ln(e),2exp(0))','(1e−2*100,2*e/e)',
    '(Math.sqrt(1),2)','(2−1,2)','((1),(2))','(1E0,2)','(.5+.5,2)',
    '((1+1)/2,2.0)','(1!,2^1)','(|-1|,2)','(sin(pi/2),1+1)','(1+-0,2)','((2-1)*(3-2),2)'];
$invalid=['(banana,2)','(1/0,2)','(1(,2)','(1),2)','(1+,2)','(1,2))','(1/2,2)',
    '(1+2e0,2)','(sign(0),2)','(sgn(1),2)',
    '(1E10.1,2)','(1e10.1,2)','(1e+,2)','(1e±1,2)','(1e 0+1,2)','(1e/e,2)',
    '(1(),2)','(1[],2)','(1||,2)','(1,,2)','('.str_repeat('0',512).'1,2)',
    '(100+1,2)','(1/3,-2+3)','(-,2)','(1.0.0,2)','(1..,2)','(1,-2)','(1,2/0)',
    '(1,(1+1]/1)','(1,|2)','(1,2.)+','(sqrt(-1),2)','(1,2e99)','(1,1E999)'];
foreach (['dot'=>'1','line'=>'5','lineseg'=>'5.3','vector'=>'5.4'] as $mode=>$tool) {
    $dot=$mode==='dot';
    $plots[]=['type'=>'plot','plotMode'=>$mode,'coordinates'=>$dot?'1,2':'1,2,3,4',
        'points'=>1,'prompt'=>'Draw the indicated object.'];
    $tuple=$dot?'(247,181)':"($tool,247,181,291,137)";
    $other=$dot?'(269,181)':"($tool,225,181,291,137)";
    $fields=array_fill(0,5,'');
    $fields[$dot?1:3]=$tuple;
    $raw=implode(';;',$fields);
    $typed=$raw.';;['.$tool.',"'.($dot?'(1,2)':'(1,2),(3,4)').'"]';
    $cases=[
        'pointer'=>$raw,
        'keyboard'=>$typed,
        'decimal'=>str_replace('(1,2)','(+1.01, 1.99)',$typed),
        'expression'=>str_replace('(1,2)','(1/1,1+1)',$typed),
        'extra mark'=>str_replace($tuple,$tuple.','.$other,$raw),
        'wrong'=>str_replace($tuple,$other,$raw),
        'empty'=>'',
        'clear'=>';;;;;;;;',
        'truncated'=>substr($raw,0,-2),
        'open'=>str_replace(')','#',$raw),
        'invalid suffix'=>str_replace('247','247px',$raw),
        'extra value'=>str_replace('181','181,222',$raw),
        'split'=>str_replace('247',"2\t47",$raw),
        'missing point'=>str_replace('247,181','',$raw),
        'split keyboard digit'=>str_replace('(1,2)','(0 1,2)',$typed),
        'typed triple'=>str_replace('2)','2,999)',$typed),
        'edited decimal'=>str_replace('(1,2)','(9,2)',$typed),
        'wrong keyboard tool'=>$raw.';;[2,"(1,2)"]',
        'malformed row'=>$raw.';;[[],"(1,2)"]',
        'bad text'=>"wro\tng",
    ];
    foreach (array_merge($equivalent,$invalid) as $pair) $cases[$pair]=str_replace('(1,2)',$pair,$typed);
    foreach ($cases as $name=>$data) $attempts[$name][]=$data;
}
define('GRADEBOOK_FIXTURE_ITEMS',$plots);
require __DIR__.'/stemstudio_gradebook.php';
foreach ($attempts as $name=>$values) {
    $DBH->exec('DELETE FROM imas_assessment_records');
    gradebookRequest('startassess',200,200);
    $reply=gradebookSubmit(200,$values);
    gradebookCheck(empty($reply['error']),"V2 rejected $name");
    $blob=$DBH->query('SELECT scoreddata FROM imas_assessment_records')->fetchColumn();
    $record=json_decode(gzuncompress($blob),true,64,JSON_THROW_ON_ERROR);
    gradebookCheck(count($record['assess_versions'][0]['questions'])===4,'Lost a plot');
    $expected=match($name) {
        'pointer','keyboard','decimal','expression'=>1,
        'extra mark'=>.5,
        default=>in_array($name,$equivalent,true)?1:0
    };
    foreach ($record['assess_versions'][0]['questions'] as $i=>$row) {
        $attempt=$row['question_versions'][0]['tries'][0][0];
        gradebookCheck((float)$attempt['raw']===(float)$expected,"Wrong score on $name, ".$plots[$i]['plotMode']);
        if ($expected>0 || $name==='wrong')
            gradebookCheck($attempt['stuans']===$values[$i],"Changed $name after scoring");
    }
}
echo "$checks Studio plot submission checks passed\n";
