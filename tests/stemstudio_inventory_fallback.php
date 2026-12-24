<?php
// Offline contract for leaving the inventory route. Only the model gateway is a
// test double. Unnumbered pages stay on the route, every exit records a reason,
// a lost recheck holds only the repaired card, and the heading survives.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$checks=0;
function fallbackAssert(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new LogicException($message);
    $checks++;
}
function stemStudioText($value,int $max,bool $required=false): string {
    if (!is_string($value) || mb_strlen($value)>$max || ($required && trim($value)===''))
        throw new InvalidArgumentException('Invalid fixture text');
    return trim($value);
}
function stemStudioModelReady($task='draft'): bool { return true; }
function stemStudioModelSettings(): array { return ['document'=>StemStudioWorksheetModels::models()]; }

function stemStudioModel($instructions,$input,$task,$schema,$images=null): array {
    global $rows,$mode,$calls;
    $op=array_key_first($input);
    $calls[]=$op.':'.$task;
    if ($op==='page') return ['results'=>$rows];
    if ($op==='repairs') {
        $row=$rows[$input['repairs'][0]['entry']['index']];
        $row['prompt']='Name each change of state.';
        return ['results'=>[$row]];
    }
    if ($op==='cards') {
        if ($mode==='lost-first' || ($mode==='review-down' && $task==='review'))
            throw new RuntimeException('Incomplete worksheet response');
        if ($mode==='lost-recheck' || $mode==='lost-unclean') {
            if ($task==='draft') throw new RuntimeException('Incomplete worksheet response');
        }
        return ['results'=>array_map(function ($card) use ($mode) {
            $bad=$card['index']===1 && str_starts_with($mode,'lost-');
            return ['index'=>$card['index'],'matches'=>!$bad,'supported'=>true,
                'clean'=>!($mode==='lost-unclean' && $card['index']===0),
                'credit'=>['total'=>'','parts'=>[]],'responseCount'=>2,
                'evidence'=>$bad?'The shared direction differs from the printed page.':'Two separate blanks match the original page.'];
        },$input[$op])];
    }
    $writer=$op==='questions';
    $compare=$op==='pairs';
    $reply=[];
    foreach ($input[$op] as $request) {
        $fields=[];
        foreach ($request['requestedFields'] as $field) {
            $id=$field['field'];
            $answer=['evaporation','condensation'][$id-1];
            $fields[]=['field'=>$id]+($compare
                ?['check'=>'The independent result matches the corresponding blank.','verdict'=>'agree']
                :($writer?['type'=>'label','answer'=>$answer]:['solution'=>$answer]));
        }
        $reply[]=['index'=>$request['index'],'fields'=>$fields]+($writer?['type'=>'multipart','answer'=>'']:[]);
    }
    return [$writer?'keys':'results'=>$reply];
}

stemStudioWorkspace(function ($dir) {
    global $CFG,$rows,$mode,$calls;
    $CFG['GEN']=['filesigsecret'=>[random_bytes(32)],'stem_worksheet_cheaper_key_file'=>$dir.'/absent',
        'stem_worksheet_sonnet'=>true];
    StemStudioWorksheetModels::$active=true;
    $path=__DIR__.'/../img/studio/spring.png';
    $row=['index'=>0,'label'=>'','owner'=>0,'directions'=>"Changes of State\nName the phase changes.",'settings'=>'',
        'kind'=>'none','box'=>[],'credit'=>['total'=>'','parts'=>[]],'prompt'=>'Complete both.',
        'parts'=>['a. Liquid to gas ___','b. Gas to liquid ___'],'responses'=>array_fill(0,2,['kind'=>'label','box'=>[]])];
    $two=[$row,['index'=>1,'prompt'=>'Complete these too.']+$row];
    // Runs one page and returns the draft with the decline reasons it logged.
    $run=static function (array $set,string $case='ok',?array &$printed=null) use ($dir,$path) {
        global $rows,$mode,$calls;
        $rows=$set;
        $mode=$case;
        $calls=[];
        StemStudioWorksheetModels::$reviewsLeft=2;
        $file=StemStudioUsage::filename();
        StemStudioUsage::$active=new StemStudioUsage($dir,'cheaper',$file);
        $error=null;
        try {
            $draft=stemStudioInventoryPage($path,1,'Test',false,null,$printed);
        } catch (RuntimeException $error) {
            $draft=null;
        } finally {
            StemStudioUsage::$active=null;
        }
        $log=array_map(static fn($l)=>json_decode($l,true),file("$dir/$file",FILE_IGNORE_NEW_LINES));
        return [$draft,array_values(array_filter($log,static fn($e)=>isset($e['inventory_decline']))),$error];
    };

    $printed=null;
    [$draft,$log]=$run($two,'ok',$printed);
    fallbackAssert($draft && !$log && array_column($draft['questions'],'title')===['Page 1 · unnumbered (1)','Page 1 · unnumbered (2)'],
        'Unnumbered exercises left the inventory route');
    fallbackAssert($printed['rows']===2 && $printed['lines']===['Changes of State','Name the phase changes.'],'Heading not captured');
    // The field count of each card is kept for the lost-field hold.
    fallbackAssert(array_column($printed['expected'],'fields')===[2,2],'Printed fields not counted');
    [$draft]=$run([['index'=>1,'label'=>'1']+$row]);
    fallbackAssert($draft && count($draft['questions'])===1,'A one-card page numbered from one left the route');

    foreach ([
        'invalid row index'=>[['index'=>4]+$row,$two[1]],
        'repeated label'=>[['label'=>'3']+$row,['label'=>'3']+$two[1]],
        // One rejected card is held on the page; a page of them declines.
        'card rejected'=>[['owner'=>9]+$row,['owner'=>9]+$two[1]],
        'no inventory rows'=>[],
    ] as $reason=>$set) {
        $printed=null;
        [$draft,$log]=$run($set,'ok',$printed);
        fallbackAssert(!$draft && count($log)===1 && $log[0]['inventory_decline']===$reason,"Missing reason: $reason");
        if ($reason==='card rejected') fallbackAssert($log[0]['why']==='label, parts, owner or box' && $printed['rows']===2,
            'Card rejection lost its cause or the heading');
    }

    [$draft,$log]=$run([$row,['owner'=>9]+$two[1]]);
    fallbackAssert($draft && !$log && count($draft['questions'])===2 && isset($draft['questions'][0]['sourceCheck']) &&
        !isset($draft['questions'][1]['sourceCheck']) && !empty($draft['questions'][1]['sourceWarning']),
        'A rejected card was not held beside the good one');

    // The first audit returns nothing: nothing was verified, so the caller
    // records the exception and takes the fallback.
    [$draft,$log,$error]=$run($two,'lost-first');
    fallbackAssert(!$draft && $error,'An unaudited page was accepted');
    // A review reader that returns nothing hands the audit to the draft reader.
    [$draft,$log]=$run($two,'review-down');
    fallbackAssert($draft && count($log)===1 && str_starts_with($log[0]['inventory_decline'],'retry: first audit') &&
        $calls===['page:hint','cards:review','cards:draft'],'First audit was not retried once');
    // A lost recheck after an unclean first audit cannot keep any card.
    [$draft,$log,$error]=$run($two,'lost-unclean');
    fallbackAssert(!$draft,'An unclean page was accepted after a lost recheck');

    [$draft,$log]=$run($two,'lost-recheck');
    fallbackAssert($draft && count($log)===1 && str_starts_with($log[0]['inventory_decline'],'held: recheck lost') &&
        $log[0]['message']==='Incomplete worksheet response',
        'Lost recheck was not recorded');
    [$good,$held]=$draft['questions'];
    fallbackAssert(isset($good['sourceCheck']) && !isset($held['sourceCheck']) && !empty($held['sourceWarning']),
        'Held the wrong card');
    // Correct keys, agreed by every reader, still cannot release the held card.
    stemStudioCompleteKeys($draft);
    stemStudioCheckImportedAnswers($draft,['pages'=>[]],[1=>$path]);
    [$good,$held]=$draft['questions'];
    fallbackAssert(!empty($good['verified']),'Control card was not verified, so the hold proves nothing');
    fallbackAssert(empty($held['verified']) && empty($held['approved']) && !isset($held['sourceCheck']),
        'A card that was never rechecked was approved');

    $titled=['directions'=>'Solve each equation.','prompt'=>"Integers: S1\n\\(x+1=2\\)\nTrue"];
    fallbackAssert(stemStudioSharedHeading([$titled,['prompt'=>"Integers: S1\n\\(x+2=2\\)\nTrue"]+$titled])===
        ['Solve each equation.','Integers: S1'],'Title in the prompt was missed');
    fallbackAssert(stemStudioSharedHeading([$titled])===['Solve each equation.'],'One card shared its own task');
    // Unnumbered graph cards cannot pass the printed-label check.
    $card=['type'=>'essay','prompt'=>'Graph'];
    $line=$card;
    stemStudioApplyLineAudit($line,['kind'=>'grid','parts'=>[],'label'=>''],['lineSource'=>['blankUnit'=>true,'label'=>'']]);
    fallbackAssert($line===$card,'A blank label matched as printed evidence');
    $printed=[1=>['rows'=>2,'lines'=>['Integers: S1','Solve each equation.']]];
    $cards=static fn(array ...$prompts)=>['reviewNotes'=>'','questions'=>array_map(
        static fn($p)=>['sourcePage'=>1,'prompt'=>$p[0]],$prompts)];
    $draft=$cards(['\\(x+1=2\\)'],['**Solve each equation**'."\n\n".'\\(x+2=2\\)']);
    stemStudioRestoreHeading($draft,$printed);
    fallbackAssert($draft['questions'][0]['prompt']==="Integers: S1\n\nSolve each equation.\n\n\\(x+1=2\\)" &&
        $draft['questions'][1]['prompt']==="Integers: S1\n\n**Solve each equation**\n\n\\(x+2=2\\)",'Heading lost or doubled');
    $once=$draft;
    stemStudioRestoreHeading($draft,$printed);
    fallbackAssert($draft===$once,'Heading added twice');
    foreach ([$cards(['only one']),$cards(['Practice 1'],['Practice 2'])] as $draft) {
        $before=$draft['questions'];
        stemStudioRestoreHeading($draft,$printed);
        fallbackAssert($draft['questions']===$before && str_contains($draft['reviewNotes'],'Integers: S1'),
            'Unmatched heading changed a question or was discarded');
    }
    StemStudioWorksheetModels::$active=false;
});
echo "$checks inventory fallback checks passed\n";
