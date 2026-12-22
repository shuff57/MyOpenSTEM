<?php
// Test-worker evidence only. Execute in the original process while the
// ephemeral signing key is active. Never re-sign or approve a held draft.
if (PHP_SAPI!=='cli') exit(2);

function stemStudioFirstNative(PDO $db, array $saved, string $digest): array {
    // A rendering error can contain an answer or prompt. Record only state,
    // counts and the seeds used to check each automatically approved output.
    ob_start();
    try {
        $checks=stemStudioCheckDraft($db,$saved,true);
    } finally {
        ob_end_clean();
    }
    $reports=[];
    foreach ($saved['questions'] as $index=>$item) {
        $check=$checks[$index]??null;
        // Normalization withdraws approval for unusable credit. Still count a
        // structurally invalid question as a failed native check in the proof.
        if (!stemStudioValidDraftCredit($item)) {
            $reports[]=['status'=>'failed'];
        } elseif (empty($item['verified'])) {
            $reports[]=['status'=>'held'];
        } elseif (!is_array($check) || isset($check['error']) || $check['index']!==$index || empty($check['html'])) {
            $reports[]=['status'=>'failed'];
        } else {
            $entry=['status'=>'ready','seeds'=>$check['seeds'],'points'=>$check['points'],
                'scoredParts'=>$check['scoredParts']];
            if ($item['type']==='table') {
                $entry['manualCells']=[];
                foreach (stemStudioTableAnswerCells($item) as $cell) {
                    if (stemStudioTableCellKind($cell)['kind']==='prose')
                        $entry['manualCells'][]=[$cell['row'],$cell['col']+1];
                }
            }
            $reports[]=$entry;
        }
    }
    return ['version'=>1,'draft'=>$digest,'outputs'=>$reports];
}
