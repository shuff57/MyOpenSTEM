<?php
// Offline. The JSON rows are shared with the browser recognizer. A hint in
// the title must not turn into a printed given or an authorization to grade.
require_once __DIR__.'/../includes/worksheetanglecontext.php';

$checks=0;
$check=static function (bool $ok,string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException("Angle context failed: ".$label);
    ++$checks;
};
$cases=json_decode(file_get_contents(__DIR__.'/stemstudio_angle_context_cases.json'),true,32,JSON_THROW_ON_ERROR);
$seen=[];
foreach ($cases as $i=>$case) {
    $expected=$case['expected'];
    $label='fixture '.($i+1);
    $actual=stemStudioAngleContext($case['input']);
    $check($actual===$expected,$label);
    if (!$expected) continue;
    $seen[$expected['kind']]=true;
    $check(stemStudioAnglePrefix($expected['prefix'])===['kind'=>$expected['kind'],'count'=>$expected['count']],
        $label.' at inventory');
    $check(stemStudioAngleContext($expected['target'])===null,$label.' already separated');
    $check(str_contains($case['input'],$expected['target']) && str_contains($case['input'],$expected['prefix']),
        $label.' source text');
}
$check(!array_diff(['right','straight','point','mixed','unclear'],array_keys($seen)),'missing status coverage');

// A future change to the canonical heading grammar must be reflected in
// both readers. Check all supported word and numeral counts in isolation.
foreach (['form a right angle'=>'right','form a straight line'=>'straight','lie on a straight line'=>'straight',
          'meet around a point'=>'point'] as $verb=>$kind) {
    foreach ([''=>null,'two '=>2,'three '=>3,'four '=>4,'2 '=>2,'3 '=>3,'4 '=>4] as $token=>$count) {
        $prefix='The '.$token.'angles '.$verb.'.';
        $target='Find b.';
        $given=['kind'=>$kind,'count'=>$count];
        $check(stemStudioAnglePrefix($prefix)===$given,'standalone canonical heading');
        $check(stemStudioAngleContext($prefix.' '.$target)===compact('target','prefix')+$given,'canonical prompt');
        foreach (['Example: '.$prefix,'Only if '.$prefix,$prefix.' Except here.','"'.$prefix.'"',
            $prefix.' '.$prefix,$prefix.' Angle C is 30°.'] as $ambiguous) {
            $check(stemStudioAnglePrefix($ambiguous)===['kind'=>'unclear','count'=>null],'qualified heading');
        }
    }
}
foreach (['','Find angle C.','The angle at B is 31°.','Angle ABC measures 25°.','The sides are equal.',
    'A straight line has this equation.','In triangle ABC, angle C is 35°.','Find the missing angle.',
    'The angle at point D is 45°.','A straight line passes through a point.'] as $unrelated)
    $check(stemStudioAnglePrefix($unrelated)===null,'unrelated prefix');

$line='The angles form a straight line.';
foreach ([$line.' Find x or y.',$line.' Find x. Round to a tenth.',$line.' Find \(y.',
    $line.' Find x. Answer: 15°.',str_repeat(' ',2000).$line.' Find x.',"\xff".$line.' Find x.'] as $invalid)
    $check(stemStudioAngleContext($invalid)===null,'unsupported target or input');

echo "$checks angle-context checks passed across ".count($cases)." shared fixtures.\n";
