<?php
// Synthetic source audit. A repair must pass a fresh comparison of the repaired card.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudioconversion.php';
$count=0;
function sourceEvidenceCheck(bool $ok,string $why): void {
    global $count;
    if (!$ok) throw new LogicException($why);
    ++$count;
}
function stemStudioText($s,$length,$required=false) {return $s;}
function stemStudioModel($prompt,$input,$role,$schema,$images): array {
    global $calls,$mode,$row,$bad,$correct;
    $op=array_key_first($input);
    $calls[]=$op;
    if ($op==='page') return ['results'=>[['prompt'=>$bad]+$row]];
    if ($op==='repairs') {
        sourceEvidenceCheck(count($input[$op])===1 && $input[$op][0]['entry']['index']===0,'Wrong repair scope');
        return ['results'=>[['prompt'=>$correct]+$row]];
    }
    sourceEvidenceCheck($op==='cards' && !str_contains(json_encode($input),'referenceKey'),'Unexpected data in page audit');
    $second=count($calls)>2;
    sourceEvidenceCheck(str_contains($input[$op][0]['prompt'],$second?'Tank I at':'Tank II at'),'Wrong transcription');
    $evidence='The student graph does not match the original source.';
    if ($second && $mode==='fixed') $evidence='The earlier card did not match. The repaired card now correctly asks about Tank I at 2 min.';
    if ($second && $mode==='unreadable') $evidence='I cannot verify which tank is named in the original prompt.';
    if ($second && $mode==='conflict') $evidence='The earlier title was fixed but the prompt does not match the source.';
    return ['results'=>[['index'=>0,'matches'=>true,'clean'=>true,'supported'=>true,'evidence'=>$evidence,
        'responseCount'=>1,'credit'=>$row['credit']]]];
}
$flags=['matches'=>true,'clean'=>true,'supported'=>true];
foreach (['I cannot determine whether the first graph matches the original.',
    'The second graph does not match the original source.',
    'The corrected diagram still conflicts with the printed graph.',
    'There is not enough information to confirm the first point.',
    'Not enough detail to check these labels.',
    'The page matches except the label is incorrect.',
    'The two axes do not match the printed image.',
    'It is unclear whether the corrected label matches the worksheet.',
    'The wording does not match the printed prompt.',
    'The printed quantity is 16, but the transcription gives 61.',
    'The rendering lists 7.5; however, the printed value is 7.05.',
    'The redraw shows an incorrect label on the horizontal axis.',
    'The original page shows a triangle whereas the copy shows a square.',
    'The labels still don’t match the original diagram.',"The label\ndoes not match the printed answer.",
    str_repeat("\u{200b}",22),
    'The earlier legend was corrected. This scale does not match the printed axis.'] as $evidence)
    sourceEvidenceCheck(!stemStudioSourcePass($flags+compact('evidence')),'Accepted source contradiction: '.$evidence);
foreach (['The earlier diagram did not match. The corrected graph now agrees with the printed graph.',
    'The previous graph was missing a point. The repaired graph now includes all five points.',
    'The old card had the wrong heading. Both labels and the corrected heading now match.',
    'The earlier card says 25 but the source says 35. The repaired card now reads 35.',
    'The original measurement is 8 cm but the transcription gives 80 mm.',
    'The source shows the initial mass while the graph shows the final mass.',
    'The revised table preserves the heading “measurement uncertainty” and the exact printed units.',
    'No data is missing. Both sets of points match their axes.',
    'The original states that a single point cannot determine a line. The card matches.'] as $evidence) {
    sourceEvidenceCheck(stemStudioSourcePass($flags+compact('evidence')),'Unexpected source hold: '.$evidence);
    foreach ($flags as $which=>$_)
        sourceEvidenceCheck(!stemStudioSourcePass([$which=>false]+$flags+compact('evidence')),'A negative flag was ignored');
}
$CFG['GEN']=['stem_worksheet_cheaper_key_file'=>'unused','stem_worksheet_sonnet'=>true];
StemStudioWorksheetModels::$active=true;
$row=['index'=>0,'label'=>'4','directions'=>'','settings'=>'','parts'=>[],'kind'=>'none','box'=>[],'owner'=>0,
    'responses'=>[['kind'=>'value','box'=>[]]],'credit'=>['total'=>'2','parts'=>[]]];
$correct='Read the depth of Tank I at 2 min: ___ cm.';
$bad='Read the depth of Tank II at 2 min: ___ cm.';
$im=imagecreatetruecolor(780,200);
imagefilledrectangle($im,0,0,779,199,0xffffff);
imagestring($im,5,25,36,'4. '.$correct.'  (2 points)',0);
imagestring($im,5,25,87,'At 2 min, Tank I is 8 cm deep. Tank II is 12 cm deep.',0);
$file=tmpfile();
imagepng($im,$file);
fflush($file);
$path=stream_get_meta_data($file)['uri'];
foreach (['unavailable','fixed','unreadable','conflict'] as $mode) {
    StemStudioWorksheetModels::$reviewsLeft=$mode==='unavailable'?0:2;
    $calls=[];
    $draft=stemStudioInventoryPage($path,1,'Tanks',true);
    sourceEvidenceCheck($calls===($mode==='unavailable'?['page','cards']:['page','cards','repairs','cards']),
        'Missing or repeated page check');
    sourceEvidenceCheck(($draft!==null)===($mode==='fixed'),'Unresolved page accepted or repaired page blocked');
    if ($draft) {
        $q=$draft['questions'][0];
        sourceEvidenceCheck(isset($q['sourceCheck']) && str_contains($q['prompt'],'Tank I at') &&
            empty($q['verified']) && !isset($q['answerSeal']),'Source check approved an answer or the previous wording');
    }
}
fclose($file);
echo "$count source evidence and repair checks passed\n";
