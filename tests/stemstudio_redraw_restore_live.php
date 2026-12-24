<?php
// Six graphing grids with one repeated redraw fault, through
// stemStudioConvertDocument. Real renderer and crops, scripted model replies.
// Run with the verSHion runtime mounted and a disposable assessment/qimages.
//   php tests/stemstudio_redraw_restore_live.php
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';

$CFG['GEN']=['filesigsecret'=>[random_bytes(32)],'stem_worksheet_cheaper_key_file'=>'unused',
    'stem_worksheet_sonnet'=>true,'stem_ai_url'=>'http://127.0.0.1:1'];
$checks=0;
function restoreCheck(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new LogicException($why);
    ++$checks;
}
function stemStudioText($text,int $limit,bool $required=false): string {return trim($text);}
function stemStudioModelReady($task='draft'): bool {return true;}
function stemStudioModelSettings(): array {return ['document'=>StemStudioWorksheetModels::models()];}
function stemStudioModel($instructions,$input,$role,$schema,$images=null): array {
    global $mode,$calls,$audits,$flagged;
    $op=array_key_first($input);
    $calls[]=$op;
    $credit=['total'=>'','parts'=>[]];
    if ($op==='page') return ['results'=>array_map(static fn($i)=>['index'=>$i,'label'=>(string)($i+1),'kind'=>'grid',
        'settings'=>json_encode(['allBlankUnitGrids'=>true,'numbered'=>true,'numberEvery'=>5,'xHalf'=>10,'yHalf'=>10]),
        'parts'=>[],'owner'=>0,'responses'=>[['kind'=>'drawing','box'=>[]]],'directions'=>'Graph each equation.',
        'prompt'=>'Graph y = x + '.($i+1).'.','box'=>[60+($i%2)*480,40+intdiv($i,2)*320,
            440+($i%2)*480,320+intdiv($i,2)*320],'credit'=>$credit],range(0,5))];
    if ($op==='repairs') return ['results'=>array_column($input[$op],'entry')];
    if ($op==='cards') {
        $pass=$audits++;
        if (!$pass) $flagged=isset($schema['properties']['results']['items']['properties']['defect']);
        if ($pass && $mode==='second-lost') throw new RuntimeException('Incomplete worksheet response');
        return ['results'=>array_map(static function ($card) use ($mode,$pass) {
            $i=$card['index'];
            $bad=$pass===0 || ($mode==='still-bad' && $i===2);
            if ($mode==='four' && $i>3) $bad=false;
            $row=['index'=>$i,'supported'=>true,'matches'=>!$bad,'clean'=>!($mode==='unclean' && $i===5 && $bad),
                'responseCount'=>$mode==='miscounted' && $i===5 && $bad?2:1,'credit'=>['total'=>'','parts'=>[]],
                'defect'=>$bad?($mode==='wording' && $i===5?'other':'redraw'):'none',
                'evidence'=>$bad?'The redraw adds a zero label that the original grid does not print.':
                    'The blank grid and equation match the original page.'];
            if ($mode==='no-flag') unset($row['defect']);
            return $row;
        },$input[$op])];
    }
    if ($op==='questions') return ['keys'=>array_map(static fn($q)=>['index'=>$q['index'],'type'=>'essay',
        'answer'=>'Draw the line through its intercept with slope 1.','fields'=>[]],$input[$op])];
    if ($op==='problems') return ['results'=>array_map(static fn($q)=>['index'=>$q['index'],'solution'=>''],$input[$op])];
    if ($op==='pairs') return ['results'=>[]];
    throw new LogicException('Unscripted request: '.$op);
}
// A page sent to the slow route has no provider here and ends in an error.
function restoreImport(string $case,string $dir): array {
    global $CFG,$mode,$calls,$audits,$flagged;
    $mode=$case;
    $calls=[];
    $audits=0;
    $flagged=false;
    $image=imagecreatetruecolor(1000,1000);
    imagefill($image,0,0,0xffffff);
    for ($i=0;$i<6;$i++) {
        $x=80+($i%2)*480;
        $y=60+intdiv($i,2)*320;
        for ($n=0;$n<=10;$n++) {
            imageline($image,$x+$n*34,$y,$x+$n*34,$y+240,0x999999);
            imageline($image,$x,$y+$n*24,$x+340,$y+$n*24,0x999999);
        }
        imagestring($image,5,$x,$y-18,($i+1).'. y = x + '.($i+1),0);
    }
    ob_start();
    imagepng($image);
    $CFG['GEN']['stem_import_usage_dir']=$dir;
    $file=StemStudioUsage::filename();
    $draft=$error=null;
    try {
        $draft=stemStudioConvertDocument(['type'=>'image','bytes'=>ob_get_clean(),
            'checkpoint'=>static function() {}],'Graphs',$file);
    } catch (RuntimeException | InvalidArgumentException $e) {
        $error=$e;
    }
    $log=[];
    foreach (file("$dir/$file",FILE_IGNORE_NEW_LINES) as $line) $log[]=json_decode($line,true);
    $declined=array_values(array_filter(array_column($log,'inventory_decline')));
    return [$draft,$declined,array_values(array_filter(array_column($log,'inventory_recovery')))];
}

stemStudioWorkspace(static function ($dir) {
    global $calls,$audits,$flagged;
    [$draft,$declined,$restored]=restoreImport('ok',$dir);
    restoreCheck($draft && !$declined && $restored===['restored scan crops'],'Took the slow route: '.implode(', ',$declined));
    restoreCheck($flagged && $audits===2 && !in_array('repairs',$calls,true),'Expected one more audit and no repair');
    restoreCheck(count($draft['questions'])===6,'Lost a graph');
    $ids=[];
    foreach ($draft['questions'] as $q) {
        restoreCheck(isset($q['diagram']['id']) && !isset($q['diagram']['source']) && !isset($q['diagram']['originalCrop']),
            'A rejected redraw is still shown');
        restoreCheck(isset($q['sourceCheck']),'The restored crop was not page checked');
        restoreCheck(empty($q['approved']) && empty($q['verified']),'Graded a drawing without a checked answer');
        $ids[]=$q['diagram']['id'];
    }
    restoreCheck(count(array_unique($ids))===6,'The six scan crops are not distinct');

    // The second audit is lost: nothing about the restored cards was checked.
    [$draft]=restoreImport('second-lost',$dir);
    restoreCheck($draft && count($draft['questions'])===6,'Lost the held page');
    foreach ($draft['questions'] as $q)
        restoreCheck(!isset($q['sourceCheck']) && !empty($q['sourceWarning']) && empty($q['verified']) &&
            !isset($q['diagram']['source']),'Released an unaudited card');

    // Anything besides a redraw fault is handled as before.
    foreach (['wording'=>'too many defects','unclean'=>'too many defects','miscounted'=>'too many defects',
        'no-flag'=>'too many defects','still-bad'=>'defects after repair'] as $case=>$reason) {
        [$draft,$declined,$restored]=restoreImport($case,$dir);
        restoreCheck(($declined[0]??null)===$reason,"$case: ".implode(', ',$declined));
        restoreCheck($case==='still-bad' || (!$restored && $audits===1),"$case: restored crops");
    }
    // Four or fewer defects keep the single repair.
    [$draft,$declined,$restored]=restoreImport('four',$dir);
    restoreCheck(!$restored && in_array('repairs',$calls,true),'Changed the repair path');
});
echo "$checks redraw restore live checks passed\n";
