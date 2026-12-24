<?php
// php tests/stemstudio_parallel_holds.php — two field checks running together
// share one wide table. An unreadable reply to one of them must not make the
// other discard what it read, or ask again about a card the reader rejected.
if (PHP_SAPI!=='cli') exit(2);
if (!function_exists('curl_multi_init')) exit("Skipped: parallel checking needs curl\n");
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']=['filesigsecret'=>[str_repeat('h',32)],'stem_worksheet_cheaper_key_file'=>'unused',
    'stem_worksheet_parallel'=>true];
StemStudioWorksheetModels::$active=true;
function stemStudioModelReady(string $unused): bool {return true;}
function stemStudioModelSettings(): array {return ['document'=>StemStudioWorksheetModels::models()];}
function stemStudioText($value,int $max,bool $required=false): string {return trim((string)$value);}
// Card 0 has 20 blanks: 16 are compared alone ("alone") and 4 beside card 1
// ("shared"). The reader rejects card 1 whenever it sees the two together.
function stemStudioModel($instruction,$input,$task,$schema,$images): array {
    global $script,$log;
    $compare=isset($input['pairs']);
    $problems=$input[$compare?'pairs':'problems'];
    $group=count($problems)>1?'shared':($problems[0]['index']===0?'alone':'single');
    if ($compare) $log[]="compare $group";
    // Each turn hands the scheduler one finished transfer of an empty file.
    for ($turn=$compare && $group===$script['slow']?7:1;$turn;$turn--) {
        $handle=curl_init('file://'.__FILE__);
        curl_setopt($handle,CURLOPT_RETURNTRANSFER,true);
        StemStudioParallel::send($handle);
    }
    if ($compare) $log[]="reply $group";
    if ($compare && in_array($group,$script['unreadable'],true)) throw new StemStudioBadReply('not JSON');
    $results=[];
    foreach ($problems as $problem) {
        $fields=[];
        foreach ($problem['requestedFields'] as $address) {
            $id=$address['field'];
            $fields[]=$compare
                ? ['field'=>$id,'check'=>'The value matches this column and row exactly.',
                    'verdict'=>$group==='shared' && $problem['index']===1?'disagree':'agree']
                : ['field'=>$id,'solution'=>(string)(1000*($problem['index']+1)+$id)];
        }
        $results[]=['index'=>$problem['index'],'fields'=>$fields];
    }
    return ['results'=>$results];
}
function parallelCard(int $index,int $blanks): array {
    $card=['worksheetImport'=>true,'title'=>"Card $index",'type'=>'essay','points'=>2,
        'prompt'=>"Complete the table.\nTrial | Reading A | Reading B\n".
            implode("\n",array_map(static fn($n)=>"Test $n | ___ | ___",range(1,$blanks/2))),
        'tableCells'=>array_map(static fn($id)=>(string)(1000*($index+1)+$id),range(1,$blanks))];
    $card['referenceKey']=stemStudioTableReference(stemStudioSourceResponseTable($card['prompt']),$card['tableCells']);
    return $card;
}
$count=0;
function holds(bool $ok,string $why): void {
    global $count;
    if (!$ok) throw new RuntimeException($why);
    ++$count;
}
$unread=stemStudioUnreadNotice();
foreach (['shared','alone'] as $slow) foreach ([[],['alone'],['shared'],['alone','shared']] as $unreadable) {
    $script=['slow'=>$slow,'unreadable'=>$unreadable];
    $log=[];
    $draft=['questions'=>[parallelCard(0,20),parallelCard(1,2)]];
    stemStudioCheckImportedAnswers($draft,['pages'=>[]],[]);
    [$wide,$rejected]=$draft['questions'];
    $why="slow $slow, unreadable ".(implode('+',$unreadable)?:'none');
    // The first reply must not arrive before both comparisons are out.
    holds(str_starts_with($log[0],'compare') && str_starts_with($log[1],'compare'),"$why: the checks did not overlap");
    holds(empty($rejected['answerVerified']) && stemStudioVerification($rejected)===null,"$why: a rejected card passed");
    holds(!in_array('compare single',$log,true),"$why: a card was asked about alone");
    foreach (['alone','shared'] as $group)
        holds(count(array_keys($log,"compare $group",true))===(in_array($group,$unreadable,true)?2:1),
            "$why: wrong number of $group comparisons");
    holds((stemStudioVerification($wide)!==null)===!$unreadable,"$why: wrong result for the wide table");
    holds(($wide['sourceWarning']??'')===($unreadable?$unread:''),"$why: wrong notice on the wide table");
}
echo "PASS $count parallel hold checks\n";
