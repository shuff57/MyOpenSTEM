<?php
// Run only on newly imported drafts after all trace-indexed source checks.
// A repeated answer line may echo the first part of a graph question. Never
// merge on a shared diagram alone, or discard a distinct answer or prompt.
function stemStudioCollapseResponseLines(array &$draft, array $emptyRows): void {
    $questions=$draft['questions'];
    $kept=[];
    $count=count($questions);
    for ($i=0;$i<$count;$i++) {
        $parent=$questions[$i];
        $kept[]=$parent;
        $diagram=$parent['diagram']['id']??'';
        if (!$diagram || empty($parent['verified']) || empty($parent['sourcePage']) ||
            ($parent['type']??'')!=='multipart' || count($parent['parts']??[])<2) continue;
        $part=trim($parent['parts'][0]['prompt']??'');
        $part=preg_replace('/^\(?[a-z][.)]\s+/iu','',$part);
        if (mb_strlen($part)<12) continue;
        $first=$questions[$i+1]??[];
        $prompt=trim($first['prompt']??'');
        $suffix=$part."\n[blank]";
        if (!str_ends_with($prompt,$suffix)) continue;
        $context=trim(substr($prompt,0,-strlen($suffix)));
        if ($context!=='' && !str_starts_with(trim($parent['prompt']),$context."\n")) continue;
        $key=trim($first['referenceKey']??'');
        $end=$i+1;
        while ($end<$count) {
            $row=$questions[$end];
            // Generated examples can paraphrase the multipart solution. Only
            // accept them if the originally empty lines restart at 1, 2, ...
            $number=$end-$i;
            $generated=isset($emptyRows[$end]) &&
                str_ends_with($row['title']??'',' · '.$number);
            if (($row['type']??'')!=='essay' || !$generated ||
                ($row['sourcePage']??null)!==$parent['sourcePage'] ||
                ($row['diagram']['id']??'')!==$diagram ||
                trim($row['prompt']??'')!==$prompt || trim($row['referenceKey']??'')!==$key ||
                !empty($row['parts']) || !empty($row['variants'])) break;
            $end++;
        }
        $lines=$end-$i-1;
        if ($lines<2) continue;
        $note=sprintf(_('Page %d · Grouped %d repeated writing lines with the first part of the figure question.'),$parent['sourcePage'],$lines);
        require_once __DIR__.'/stemstudioreviewnotes.php';
        $draft['reviewNotes']=stemStudioAddReviewNote($draft['reviewNotes']??'',$note);
        $i=$end-1;
    }
    $draft['questions']=$kept;
}
