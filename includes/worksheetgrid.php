<?php
require_once __DIR__.'/worksheetgridlayout.php';
require_once __DIR__.'/worksheetresponseplan.php';
require_once __DIR__.'/worksheettableblocks.php';
require_once __DIR__.'/stemstudioreviewnotes.php';
require_once __DIR__.'/worksheettableproof.php';

// Use the independent layout extraction in addition to absolute word
// positions. Compare each physical line, including every sign, zero and
// trailing decimal place. A drawn answer line has no text-layer counterpart.
function stemStudioGridTextMatches(array $grid,string $layout): bool {
    $actual=[];
    foreach (preg_split('/\R/u',$layout) as $line) {
        if (trim($line)==='') continue;
        $actual[]=$line;
    }
    $content=static fn($line)=>preg_replace('/\s+/u','',$line);
    return array_map($content,$actual)===array_map($content,$grid['lines']);
}

// Detect a likely ruled exercise independently when the drawing reader has
// declined it. This only asks for review. It cannot infer a response, a
// missing character, or a key from faint or damaged source material.
function stemStudioGridRulings(GdImage $image): bool {
    foreach ([false,true] as $vertical) {
        $length=$vertical?imagesy($image):imagesx($image);
        $width=$vertical?imagesx($image):imagesy($image);
        $need=$vertical?3:4;
        $span=max(8,(int)ceil($length/120));
        for ($at=0;$at<$width && $need;$at++) {
            $run=0;
            for ($i=3;$i<$length;$i+=7) {
                $rgb=$vertical?imagecolorat($image,$at,$i):imagecolorat($image,$i,$at);
                $run=299*($rgb>>16)+587*(($rgb>>8)&255)+114*($rgb&255)<190000?$run+1:0;
                if ($run>=$span) {
                    $need--;
                    $at+=12;
                    break;
                }
            }
        }
        if ($need) return false;
    }
    return true;
}

// Only the local PDF products enter here. No provider suggestions or
// stored teacher drafts are eligible to establish a new source grid.
function stemStudioReadPrintedGrid(string $pdf,string $png,int $page,string $title,string $text,
        ?int &$review,?array &$pending=null): ?array {
    $review=$pending=null;
    if ($page<1 || strlen($text)>32000 ||
        !preg_match('/\b(?:complete|fill|write|enter|record)\b.{0,110}\b(?:table|chart|grid|cells?|blanks?|spaces?|empty boxes|missing values?)\b/isu',$text) ||
        !preg_match('/\S\h{2,}\S/u',$text) || substr_count($text,"\n")<3) return null;
    try {
        if (!($image=@imagecreatefrompng($png))) return null;
        [$svg,$bbox,$printed]=stemStudioPdfDrawingPage($pdf,$page);
        $words=stemStudioGridVisibleWords($bbox,$printed,$svg,$page,$image,$paths);
        $grid=$words?StemStudioGridLayout::read($image,$words,$paths):null;
    } catch (RuntimeException | InvalidArgumentException | JsonException | ValueError $e) {
        return null;
    }
    if (!$grid || !stemStudioGridTextMatches($grid,$text)) {
        if (stemStudioGridRulings($image)) $review=$page;
        return null;
    }
    $review=$page;
    try {
        if (!($fonts=stemStudioGridFonts($pdf,$page))) return null;
    } catch (RuntimeException | InvalidArgumentException $e) {
        return null;
    }
    $task=stemStudioGridTask($grid);
    if (!$task) return null;
    $prompt=$grid['directions']."\n".implode("\n",array_map(static fn($row)=>implode(' | ',$row),$grid['rows']));
    if (mb_strlen($prompt)>3000) return null;
    $table=stemStudioSourceResponseTable($prompt);
    if (!$table || $table['directions']!==$grid['directions'] || $table['rows']!==$grid['rows'] ||
        $table['blanks']!==$grid['blanks'] || stemStudioCompoundGrid($table['directions'],$table['rows'])) return null;
    $label=sprintf(_('Page %d'),$page);
    $q=['title'=>$label.' · '.$task['label'],'type'=>'essay','points'=>$task['total']??1,'worksheetImport'=>true,
        'verified'=>false,'answerVerified'=>false,'sourcePage'=>$page,'sourceLabel'=>mb_substr($title,0,220).' · '.$label,
        'prompt'=>$prompt,'sourceCheck'=>['version'=>1,'pageHash'=>hash_file('sha256',$png)]];
    if ($task['total']!==null) $q['sourceTablePoints']=true;
    $planned=stemStudioResponsePlan($q);
    if (count($planned)!==count($grid['blanks']) || stemStudioDemandIssue($q)) return null;
    foreach ($grid['blanks'] as $i=>[$row,$column]) {
        if ($planned[$i]!==['field'=>$i+1,'kind'=>'cell','row'=>$row,'column'=>$column+1]) return null;
    }
    // Confirm that the native cards can represent the complete exercise
    // before requesting any solution. A worked row contributes no fields.
    $cards=stemStudioTableBlocks($q,false,$table);
    if (!$cards || array_sum(array_column($cards,'points'))!==($task['total']??count($planned))) return null;
    $mapped=[];
    foreach ($cards as $card) {
        if (stemStudioExternalPageReference($card)) return null;
        foreach (stemStudioResponsePlan($card) as $field) $mapped[]=[$field['row'],$field['column']-1];
    }
    if ($mapped!==$grid['blanks']) return null;
    $candidate=['draft'=>['title'=>$title,'sourceLabel'=>$title,'questions'=>[$q],'reviewNotes'=>''],
        'table'=>$table,'grid'=>['rows'=>count($grid['rows']),'columns'=>count($grid['rows'][0]),'blanks'=>count($planned)]];
    if ($fonts==='embedded') {
        $pending=$candidate;
        return null;
    }
    $review=null;
    return $candidate;
}

// An embedded font can map a visible 0 to a different character. Compare
// against the ordinary two independent image passes, never feeding either
// reader the PDF's proposed transcription. Keep every additional exercise,
// warning or disagreement on the original review path.
function stemStudioGridInventoryAgrees(array $candidate,array $inventory): bool {
    if (!is_array($inventory['questions']??null) || !array_is_list($inventory['questions']) ||
        count($inventory['questions'])!==1 || !empty($inventory['reviewNotes'])) return false;
    $q=$inventory['questions'][0];
    $source=$candidate['draft']['questions'][0];
    if (($q['type']??'')!=='essay' || ($q['worksheetImport']??null)!==true || !empty($q['approved']) ||
        !empty($q['missingImage']) || !empty($q['parts']) || isset($q['referenceKey']) ||
        ($q['sourcePage']??null)!==$source['sourcePage'] || ($q['sourceCheck']??null)!==$source['sourceCheck'] ||
        !empty($q['sourceWarning']) || !empty($q['sourcePointsReview']) || !empty($q['sourceDetached']) ||
        stemStudioSourceTablePoints($q)!==stemStudioSourceTablePoints($source) ||
        !is_string($q['sourceGridSeal']??null) || ($seal=stemStudioInventoryGridSeal($q))===null ||
        !hash_equals($seal,$q['sourceGridSeal'])) return false;
    $printed=$candidate['table'];
    $image=stemStudioSourceResponseTable($q['prompt']);
    if (!$image || $image['blanks']!==$printed['blanks'] || !stemStudioRedundantTableGrid($q,$image['directions'])) return false;
    foreach ($image['blanks'] as [$r,$c]) {
        if (!preg_match('/^(?:_{2,}|\[blank\])?$/iD',$image['rows'][$r][$c])) return false;
        $image['rows'][$r][$c]='___';
    }
    if ($image['rows']!==$printed['rows']) return false;
    $prefix=static fn($item)=>rtrim(trim(explode(' · ',$item['title'],2)[1]??''),'.:)');
    $label=$prefix($source);
    if ($label==='' || $prefix($q)!==$label) return false;
    $fold=static fn($text)=>preg_replace('/^'.preg_quote($label,'/').'[.):] +/u','',trim(preg_replace('/\s+/u',' ',$text)));
    $read=$fold($image['directions']);
    $task=$fold($printed['directions']);
    // The inventory records a final point tag separately from the prompt.
    // Accept its omission only after both credit readings agree above.
    return $read===$task || (stemStudioSourceTablePoints($source)!==null &&
        $read===preg_replace(STEM_STUDIO_GRID_TOTAL,'',$task));
}

// A checkpoint or a writer outage should leave the exact editable table,
// even if not one key arrived. This proof lives only in the current call.
function stemStudioGridRecovery(array $draft,array $table): array {
    if (count($draft['questions'])!==1) return $draft;
    $q=$draft['questions'][0];
    if (($q['type']??'')!=='essay' || !empty($q['approved']) ||
        !is_string($q['referenceKey']??'') || !is_string($q['prompt']??null) ||
        stemStudioSourceResponseTable($q['prompt'])!==$table) return $draft;
    if (isset($q['tableCells'])) {
        // An addressed partial or oversized table may have a printed row
        // between answer rows. Keep that row and the submitted keys. A
        // complete single-card answer retains its independent check.
        $blocks=stemStudioTableBlocks($q,false,$table);
        if ($blocks) $draft['questions']=$blocks;
        return $draft;
    }
    // Preserve a fully aligned grid as held suggestions. A written reply
    // cannot establish even one address just by having the right line count.
    $reference=$q['referenceKey']??'';
    $blocks=stemStudioTableBlocks($q,false,$table);
    if (!$blocks && $reference!=='') {
        unset($q['referenceKey']);
        $blocks=stemStudioTableBlocks($q,false,$table);
    }
    if (!$blocks) return $draft;
    // As in teacher-initiated transfer, keep the intact reference private.
    // It is not part of the cells, the instructions or a verification request.
    if ($reference!=='') foreach ($blocks as $i=>$block) $blocks[$i]['referenceKey']=$reference;
    $draft['questions']=$blocks;
    return $draft;
}

// Run after the normal recovery pass and also on checkpoint *copies*.
// An older v1 page check must never hide this warning, and a split table
// needs review on every card. A teacher can check the original and approve.
function stemStudioGridReview(array $draft,int $page,array $printed=[]): array {
    $notice=_('The source table may be clipped or include another task. Compare every heading, given value and blank with the original before approving.');
    $linked=$possible=[];
    foreach ($draft['questions'] as $i=>$q) {
        if (($q['sourcePage']??$page)!==$page) continue;
        $possible[]=$i;
        if (($q['type']??'')==='table' || str_contains($q['prompt']??'',' | ') ||
            preg_match('/\b(?:table|grid|chart|cells?)\b/iu',$q['prompt']??'')) $linked[]=$i;
    }
    // A card whose own table agrees cell for cell with a fully ruled table
    // of the page has already had the comparison this notice asks for.
    $held=array_values(array_filter($linked?:$possible,
        static fn($i)=>!stemStudioCardTablesProven($draft['questions'][$i],$printed)));
    if (($linked?:$possible) && !$held) return $draft;
    $bullet='• '.mb_substr(preg_replace('/\s+/u',' ',trim($draft['sourceLabel']??$draft['title']??'')),0,254).
        ' · '.stemStudioReviewPages([$page]).' · '.$notice;
    $notes=$draft['reviewNotes']??'';
    if (!str_contains($notes,$bullet)) $draft['reviewNotes']=stemStudioReviewNotes($bullet."\n".$notes);
    foreach ($held as $i) {
        $q=&$draft['questions'][$i];
        $q['approved']=false;
        $prior=trim(str_replace($notice,'',$q['sourceWarning']??''));
        $q['sourceWarning']=mb_substr(rtrim($notice.' '.$prior),0,500);
        stemStudioHoldResponseLayout($q,$notice);
        unset($q);
    }
    return $draft;
}
