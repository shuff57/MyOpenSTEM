<?php
require_once __DIR__.'/stemstudiosourcelinks.php';
require_once __DIR__.'/stemstudioverify.php';

// The original file never enters the private draft. Only a complete, known
// page selection can be linked again. The converted PDF of a Word document
// is not the local file that the teacher could select on return.
function stemStudioRememberSource(array &$draft,string $data,bool $word,int $first,int $last,int $aid,int $owner): void {
    unset($draft['sourceLinks']);
    if ($word || $first<1 || $last<$first || $last-$first>=100) return;
    $pages=[];
    foreach ($draft['questions']??[] as $q) {
        if (!is_int($q['sourcePage']??null)) return;
        $pages[$q['sourcePage']]=true;
    }
    ksort($pages);
    if (array_keys($pages)!==range($first,$last)) return;
    $link=stemStudioIssueSourceLink($draft,hash('sha256',$data),$aid,$owner);
    if ($link) $draft['sourceLinks']=[$link];
}

// Both worksheet upload formats share one private, versioned import slot.
// Only the multipart form can request DOCX conversion. A legacy file name
// must never turn base64 image or PDF data into a Word service request.
function stemStudioJsonImport(PDO $db,int $aid,int $owner,?string $usageDir,array $body,
        ?callable $convert=null): array {
    $title=stemStudioText($body['filename']??'',254,true);
    $attachment=stemStudioWorksheetAttachment($body['data']??null);
    $bytes=base64_decode($attachment['source']['data'],true);
    $reuse=array_key_exists('reuse',$body)?$body['reuse']:true;
    if (!in_array($reuse,[false,true,0,1,'0','1'],true)) {
        throw new InvalidArgumentException(_('Choose whether to reuse the latest import.'));
    }
    $fields=['reuse'=>$reuse?'1':'0']+array_intersect_key($body,['draftRevision'=>true]);
    foreach (['firstPage','lastPage'] as $name) {
        if (!array_key_exists($name,$body)) continue;
        if (!is_string($body[$name]) && !is_int($body[$name])) {
            throw new InvalidArgumentException(_('Choose a valid worksheet page range.'));
        }
        $fields[$name]=(string)$body[$name];
    }
    return stemStudioWorkspace(static function ($dir) use ($db,$aid,$owner,$usageDir,$bytes,$title,$fields,$convert) {
        $path=$dir.'/source';
        if (file_put_contents($path,$bytes)!==strlen($bytes)) {
            throw new RuntimeException(_('Could not prepare the worksheet.'));
        }
        return stemStudioSubmitImport($db,$aid,$owner,$usageDir,$path,$title,false,$fields,$convert);
    });
}

// An import has its own revision. The destination draft may also have
// changed or been published in another tab while the import was running.
function stemStudioConfirmImportDraft(PDO $db,int $aid,int $owner,mixed $expected,bool $completed=false): void {
    if ((!is_string($expected) && !is_int($expected)) ||
        ($revision=filter_var($expected,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]))===false) {
        throw new InvalidArgumentException(_('Invalid draft revision.'));
    }
    $read=$db->prepare("SELECT revision FROM imas_stemstudio WHERE assessmentid=? AND ownerid=? AND kind='draft'");
    $read->execute([$aid,$owner]);
    if ((int)$read->fetchColumn()!==$revision) {
        throw new StemStudioImportDraftConflict($completed
            ? _('The worksheet finished, but your draft changed in another tab. Use Check latest import in the tab with the current draft.')
            : _('Your draft changed in another tab. Keep any unsaved edits and use the tab with the current draft.'));
    }
}

// A saved, edited or superseded checkpoint cannot inherit older checks.
// Require the exact initial held copy. Normal selection then rechecks the
// source bytes, model settings, page coverage, signatures and image files.
function stemStudioInterruptedRepair(array $previous): ?array {
    $job=$previous['document'];
    $source=$previous['retry']??null;
    if (!$source || ($job['state']??'')!=='failed' || ($job['stage']??'')!=='answers' ||
        isset($job['checkpointAt']) || isset($job['partialPages']) || empty($job['draft']['questions']) ||
        ($source['state']??'')!=='ready' || empty($source['draft']['questions']) ||
        !is_string($job['title']??null) || !is_string($job['fingerprint']??null) || !is_array($job['selection']??null) ||
        ($source['fingerprint']??null)!==$job['fingerprint'] || ($source['selection']??null)!==$job['selection']) return null;
    $initial=stemStudioBeginImport($job['title'],$job['fingerprint'],null,null,$source['draft']);
    return $initial['draft']===$job['draft'] ? $source : null;
}

function stemStudioSubmitImport(PDO $db,int $aid,int $owner,?string $usageDir,string $path,string $title,
        bool $word,array $fields,?callable $convert=null): array {
    // Older callers without a destination still receive a standalone draft.
    $hasTarget=array_key_exists('draftRevision',$fields);
    if ($hasTarget) stemStudioConfirmImportDraft($db,$aid,$owner,$fields['draftRevision']);
    $previous=stemStudioAvailableImport($db,$aid,$owner);
    $models=StemStudioWorksheetModels::models();
    $reserve=static function () {
        if (!StemStudioWorksheetModels::ready()) throw new InvalidArgumentException(_('Configure a drafting model first.'));
        stemStudioUseModelBudget('worksheet',12);
    };
    // New Word files need the document service before their page count
    // is known. Keep that service behind the original request budget.
    $reserved=$word && !stemStudioFreeWordPreview($path,$fields,$models,$previous['document']);
    if ($reserved) $reserve();
    $repair=stemStudioInterruptedRepair($previous);
    $source=$repair??$previous['document'];
    ['data'=>$data,'mime'=>$mime,'first'=>$first,'last'=>$last,'fingerprint'=>$fingerprint,'plan'=>$plan] =
        stemStudioPrepareImport($path,$word,$fields,$models,$source);
    // An interrupted repair may target missing keys, never a cache hit.
    if ($repair && $plan===[]) $plan=null;
    $prior = stemStudioImportStatus($previous['document'],$usageDir);
    if ($plan===[]) {
        $saved=$previous['document']['draft'];
        foreach ($saved['questions'] as &$question) {
            stemStudioGuardClear($question);
            stemStudioHoldClear($question);
        }
        unset($question);
        $draft = stemStudioRecoverWorksheetFields($saved);
        stemStudioGuardCompile($draft);
        stemStudioExplainHolds($draft);
        // Reused legacy uploads can offer the same practice controls as a
        // fresh upload. Never overwrite a teacher's previous choice.
        foreach ($draft['questions'] as &$question) stemStudioOfferPractice($question);
        unset($question);
        stemStudioConfirmImportRevision($db,$aid,$owner,$previous['revision']);
        if ($hasTarget) stemStudioConfirmImportDraft($db,$aid,$owner,$fields['draftRevision']);
        $draft['title'] = $draft['sourceLabel'] = $title;
        stemStudioRememberSource($draft,$data,$word,$first,$last,$aid,$owner);
        return ['draft'=>$draft,'reused'=>true,'usage'=>$prior,'importRevision'=>$previous['revision'],
            'summary'=>stemStudioImportSummary($draft),
            'tableModes'=>stemStudioTableModes($draft),
            'previewPdf'=>$word ? base64_encode($data) : null];
    }
    if ($hasTarget) stemStudioConfirmImportDraft($db,$aid,$owner,$fields['draftRevision']);
    if (!$reserved) $reserve();
    $retryDraft=$plan ? $source['draft'] : null;
    if ($retryDraft!==null) {
        foreach ($retryDraft['questions'] as &$question) stemStudioHoldClear($question);
        unset($question);
    }
    $job=stemStudioBeginImport($title,$fingerprint,$usageDir,$prior,$retryDraft);
    $job=stemStudioReserveSelection($job,$first,$last,$previous['document']);
    if ($retryDraft!==null) {
        // Same bounded private slot as early replacement recovery. The
        // first saved changes and the completed import both discard it.
        $job['before']=['retry'=>['revision'=>$previous['revision']+1,'state'=>$source['state'],
            'fingerprint'=>$fingerprint,'selection'=>$job['selection'],'draft'=>$retryDraft]];
    }
    $revision=stemStudioStoreImport($db,$aid,$owner,$previous['revision'],$job,$previous['carry']??null);
    // Keep the result available after a proxy timeout, without persisting the original file.
    ignore_user_abort(true);
    session_write_close();
    try {
        $persist=static function (array $next) use (&$job,&$revision,$db,$aid,$owner) {
            stemStudioSaveImportCheckpoint($db,$aid,$owner,$revision,$job,$next);
        };
        $checkpoint=static function (string $stage,array $partial) use (&$job,$persist) {
            $persist(stemStudioCheckpoint($job,$stage,$partial));
        };
        $pageProgress=static function (?array $range,array $partial) use (&$job,$persist) {
            $persist(stemStudioPageCheckpoint($job,$range,$partial));
        };
        $convert??='stemStudioConvertDocument';
        // A local promotion (e.g. old table cells to a native table)
        // consumes its original receipt. Keep the unmodified records in
        // the private cache when another question gets a missing key.
        // Rebuild only the teacher's copy, as for a repeat upload.
        $deferRecovery=$retryDraft!==null && (bool)array_filter($retryDraft['questions'],'stemStudioHeldReceipt');
        $draft = $convert(['checkpoint'=>$checkpoint,'pageProgress'=>$pageProgress,
            'type'=>$mime==='application/pdf'?'document':'image','bytes'=>$data,
            'retryDraft'=>$retryDraft,'retryIndices'=>$plan,'deferRecovery'=>$deferRecovery,
            'reuseFigures'=>($fields['reuse']??'')==='1','fullConversion'=>($fields['reuse']??'')!=='1',
            'firstPage'=>$first,'lastPage'=>$last],$title,$job['usageFile']);
        if ($deferRecovery) {
            stemStudioRefreshRetiredResults($draft);
            $originalQuestions=$draft['questions'];
            $draft=stemStudioRecoverWorksheetFields($draft);
            stemStudioGuardCompile($draft);
            stemStudioExplainHolds($draft);
        }
        stemStudioRememberSource($draft,$data,$word,$first,$last,$aid,$owner);
        $complete=['state'=>'ready','draft'=>$draft]+$job;
        if ($deferRecovery) {
            $complete['draft']['questions']=$originalQuestions;
            $complete['guardOnRead']=true;
        }
        unset($complete['stage'],$complete['keys'],$complete['partialPages'],$complete['checkpointAt'],
            $complete['before'],$complete['savedThrough']);
        // Source matching is optional. Never sacrifice a recoverable
        // conversion to make room for its private comparison metadata.
        if (isset($draft['sourceLinks']) && strlen(json_encode($complete,JSON_INVALID_UTF8_SUBSTITUTE))>2500000)
            unset($draft['sourceLinks'],$complete['draft']['sourceLinks']);
        $revision=stemStudioStoreImport($db,$aid,$owner,$revision,$complete,stemStudioImportCarry($job));
        $job=$complete;
    } catch (Throwable $error) {
        $job['state'] = 'failed';
        stemStudioSave($db,$aid,$owner,'lastImport',$revision,$job);
        throw $error;
    }
    // This conflict must not turn the completed, recoverable import into a
    // failed job. No assignment or teacher draft is written by this request.
    if ($hasTarget) stemStudioConfirmImportDraft($db,$aid,$owner,$fields['draftRevision'],true);
    return ['draft'=>$draft,'usage'=>stemStudioImportStatus($job,$usageDir),'importRevision'=>$revision,
        'tableModes'=>stemStudioTableModes($draft),
        'summary'=>stemStudioImportSummary($draft),'previewPdf'=>$word ? base64_encode($data) : null];
}
