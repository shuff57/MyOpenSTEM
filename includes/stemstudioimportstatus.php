<?php
require_once __DIR__.'/stemstudiocost.php';
require_once __DIR__.'/stemstudioreviewnotes.php';

// Keep the original start time for elapsed-time reporting. A successfully
// persisted page or answer batch proves the current worker is still active.
function stemStudioImportRunning(?array $job): bool {
    return ($job['state']??'')==='running' &&
        max($job['started']??0,$job['checkpointAt']??0)>time()-STEM_STUDIO_IMPORT_EXPIRY;
}

// Only a matching, uninterrupted sequence of held pages may outlast a
// shorter retry. Same file name, overlapping pages or equal counts alone
// cannot identify the original source, settings or selected range.
function stemStudioPreviousPrefix(array $job,array $old): ?int {
    $range=$old['partialPages']??null;
    $first=$range['first']??null;
    $last=$range['last']??null;
    $through=$range['through']??null;
    if (($old['state']??'')!=='failed' || empty($job['fingerprint']) ||
        ($old['fingerprint']??null)!==$job['fingerprint'] ||
        !is_int($first) || !is_int($last) || !is_int($through) || $first<1 ||
        $last-$first>=20 || $through<$first || $through>=$last ||
        ($old['selection']??null)!==compact('first','last') || $old['selection']!==($job['selection']??null) ||
        !is_array($old['draft']['questions']??null) || count($old['draft']['questions'])>100) return null;
    $page=$first-1;
    foreach ($old['draft']['questions'] as $q) {
        $n=$q['sourcePage']??null;
        if (!is_int($n) || $n<$first || $n<$page || $n>$page+1 ||
            !empty($q['approved']) || !empty($q['verified']) || !empty($q['answerVerified'])) return null;
        $page=$n;
    }
    return $page===$through ? $through : null;
}

// Preserve the original copy and its identity on an early failure, with
// the latest attempt's ledger. Never merge questions from different runs.
function stemStudioRestorableImport(?array $job): ?array {
    if (($job['state']??'')==='running' && !stemStudioImportRunning($job)) {
        if (($job['stage']??'')==='redraw') {
            $job['state']='ready';
            unset($job['stage']);
        } else $job['state']='failed';
    }
    if (($job['state']??'')==='failed' && !empty($job['before']['draft']['questions'])) {
        $old=$job['before'];
        $attempt=array_intersect_key($job,['title'=>1,'selection'=>1]);
        if (!empty($job['draft']['questions'])) {
            $through=$job['partialPages']['through']??null;
            $saved=stemStudioPreviousPrefix($job,$old);
            if ($saved===null || !is_int($through) || $through>=$saved) return $job;
            $attempt['through']=$through;
        }
        $old['interruptedUpload']=$attempt;
        return $old+array_intersect_key($job,['usageFile'=>1,'previousNano'=>1,'previousPartial'=>1]);
    }
    return $job;
}

// A draft already near the document limit may leave no room for the new
// job header. In that case retain it in one private, revision-specific row
// until the new job can replace it. Its kind fits the existing 16 characters.
function stemStudioImportCarry(?array $job): ?string {
    $ref=$job['before']??null;
    return is_string($ref) && preg_match('/^carry[1-9][0-9]{0,9}$/D',$ref) ? $ref : null;
}

function stemStudioReadImport(PDO $db,int $aid,int $owner): array {
    $last=stemStudioLoad($db,$aid,$owner,'lastImport');
    $ref=stemStudioImportCarry($last['document']);
    if ($ref && !stemStudioImportRunning($last['document'])) {
        $copy=stemStudioLoad($db,$aid,$owner,$ref)['document'];
        if (!$copy) throw new StemStudioConflict(_('The latest import changed. Check it before trying again.'));
        $last['document']['before']=$copy;
        $last['carry']=$ref;
    }
    // A missing-key repair starts from a trusted upload but exposes only
    // a held checkpoint. A handled failure advances the revision once,
    // whereas an abandoned worker leaves the original claim in place.
    if (isset($last['document']['before']['retry'])) {
        $source=$last['document']['before']['retry'];
        unset($last['document']['before']);
        $state=$last['document']['state']??'';
        if (($state==='failed' || ($state==='running' && !stemStudioImportRunning($last['document']))) &&
            ($source['revision']??null)===$last['revision']-(int)($state==='failed')) {
            $last['retry']=$source;
        }
    }
    $last['document']=stemStudioRestorableImport($last['document']);
    return $last;
}

// Read the same private slot for an upload or a crop redraw. The initial
// guarded save still resolves a race between two simultaneous readers.
function stemStudioAvailableImport(PDO $db,int $aid,int $owner): array {
    $last=stemStudioReadImport($db,$aid,$owner);
    if (stemStudioImportRunning($last['document'])) {
        throw new StemStudioConflict(_('An import is already running. Check the latest import instead.'));
    }
    return $last;
}

function stemStudioStoreImport(PDO $db,int $aid,int $owner,int $revision,array &$next,?string $carry=null): int {
    $stored=$next;
    $overflow=is_array($next['before']??null) && strlen(json_encode($next,JSON_INVALID_UTF8_SUBSTITUTE))>2500000;
    if ($overflow) $stored['before']='carry'.($revision+1);
    $remove=$carry && $carry!==stemStudioImportCarry($stored);
    if (!$overflow && !$remove) return stemStudioSave($db,$aid,$owner,'lastImport',$revision,$next)['revision'];
    // Claim the import revision first. A stale worker can neither insert a
    // second copy nor remove the current owner's recovery data.
    $db->beginTransaction();
    try {
        $saved=stemStudioSave($db,$aid,$owner,'lastImport',$revision,$stored);
        if ($overflow) stemStudioSave($db,$aid,$owner,$stored['before'],0,$next['before']);
        if ($remove) {
            $delete=$db->prepare('DELETE FROM imas_stemstudio WHERE assessmentid=? AND ownerid=? AND kind=?');
            $delete->execute([$aid,$owner,$carry]);
        }
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
    $next=$stored;
    return $saved['revision'];
}

// A Word preview can take long enough for another session to replace the
// record. Cache hits never perform a guarded save, so check the revision.
function stemStudioConfirmImportRevision(PDO $db,int $aid,int $owner,int $revision): void {
    $read=$db->prepare("SELECT revision FROM imas_stemstudio WHERE assessmentid=? AND ownerid=? AND kind='lastImport'");
    $read->execute([$aid,$owner]);
    if ((int)$read->fetchColumn()!==$revision) {
        throw new StemStudioConflict(_('The latest import changed. Check it before trying again.'));
    }
}

function stemStudioSaveImportCheckpoint(PDO $db,int $aid,int $owner,int &$revision,array &$job,array $next): void {
    $next['checkpointAt']=time();
    // The document fallback cannot repair a storage error. Stop before
    // issuing more model calls and keep the last durable checkpoint.
    // Both an initial progress update and a shorter prefix can move the
    // prior copy into the single private overflow row. Bound the live row.
    $live=$next;
    if (is_array($live['before']??null)) $live['before']='carry'.($revision+1);
    if (strlen(json_encode($live,JSON_INVALID_UTF8_SUBSTITUTE))>2500000) {
        throw new StemStudioConflict(_('These questions exceed the draft size limit. Check the latest import for saved questions, then import fewer pages at a time.'));
    }
    $revision=stemStudioStoreImport($db,$aid,$owner,$revision,$next,stemStudioImportCarry($job));
    $job=$next;
}

// Only called with the server's lastImport record for this teacher and assessment.
// The browser never supplies a ledger name or receives raw usage events.
function stemStudioImportStatus(?array $job, ?string $directory): ?array {
    if (!$directory) return null;
    $name = $job['usageFile']??'';
    $row = null;
    if (preg_match('/^[0-9]{8}-[0-9]{6}-[a-f0-9]{24}\.jsonl$/D',$name) && is_file("$directory/$name")) {
        $row = stemStudioImportCost("$directory/$name");
    }
    $running = stemStudioImportRunning($job);
    $nano = $row['nano']??0;
    return [
        'running'=>$running,
        'latest'=>$row ? $nano : null,
        'calls'=>$row['calls']??0,
        'pages'=>$row['pages']??0,
        'total'=>($job['previousNano']??0)+$nano,
        'estimated'=>!empty($GLOBALS['CFG']['GEN']['stem_worksheet_gateway']),
        'partial'=>!empty($job['previousPartial']) || (!$running && $name!=='' && (!$row || $row['issues'])),
    ];
}

function stemStudioImportFingerprint(string $file, bool $word, array $fields, array $models): string {
    return stemStudioImportDigest(hash_file('sha256',$file),$word,$fields,$models);
}

function stemStudioImportDigest(string $hash, bool $word, array $fields, array $models): string {
    // Avoid replaying a fully approved draft created before measured springs
    // and coordinate-row parsing were supported. Existing assignments stay intact.
    return hash('sha256',json_encode(['figures-v8',$GLOBALS['CFG']['GEN']['stem_worksheet_terra_primary']??true,$hash,$word,$fields['firstPage']??'',
        $fields['lastPage']??'',$models['draft'],$models['hint'],$models['review']??null],JSON_THROW_ON_ERROR));
}

// Check the uploaded source before replacing a recoverable job. Count the
// converted PDF for Word, but identify it by the original Word document.
function stemStudioPrepareImport(string $file,bool $word,array $fields,array $models,?array $previous): array {
    $data=$word ? stemStudioWordPdf($file) : file_get_contents($file);
    $mime=(new finfo(FILEINFO_MIME_TYPE))->buffer($data);
    if ($mime==='application/pdf') {
        $count=$word ? stemStudioWorkspace(static function ($dir) use ($data) {
            file_put_contents("$dir/source.pdf",$data);
            return stemStudioPdfPageCount("$dir/source.pdf");
        }) : stemStudioPdfPageCount($file);
    } elseif (in_array($mime,['image/png','image/jpeg','image/webp'],true)) {
        $info=@getimagesizefromstring($data);
        if (!$info || $info[0]*$info[1]>20000000 || !@imagecreatefromstring($data)) {
            throw new InvalidArgumentException(_('Choose a readable image up to 20 megapixels.'));
        }
        $count=1;
    } else {
        throw new InvalidArgumentException(_('Choose a DOCX, PDF, PNG, JPEG or WebP worksheet.'));
    }
    $hash=$word ? hash_file('sha256',$file) : hash('sha256',$data);
    return compact('data','mime')+stemStudioImportSelection($hash,$word,$fields,$models,$previous,$count);
}

// The existing free Word preview is available only to a matching, verified
// job. Its last saved page is a tentative bound for this permission check.
// Always verify the actual converted PDF before returning or replacing it.
function stemStudioFreeWordPreview(string $file,array $fields,array $models,?array $previous): bool {
    if (($fields['reuse']??'')!=='1' || ($previous['state']??'')!=='ready') return false;
    $pages=array_column($previous['draft']['questions']??[],'sourcePage');
    if (!$pages || !is_int($count=max($pages))) return false;
    try {
        return stemStudioImportSelection(hash_file('sha256',$file),true,$fields,$models,$previous,$count)['plan']===[];
    } catch (InvalidArgumentException $invalidPreviousRange) {
        return false;
    }
}

function stemStudioImportSelection(string $hash,bool $word,array $fields,array $models,?array $previous,int $count): array {
    [$first,$last]=stemStudioPageRange($fields,$count);
    $explicit=['firstPage'=>(string)$first,'lastPage'=>(string)$last];
    $fingerprint=stemStudioImportDigest($hash,$word,$explicit,$models);
    $selection=compact('first','last','fingerprint')+['plan'=>null];
    if (($fields['reuse']??'')!=='1' || ($previous['state']??'')!=='ready') return $selection;
    // The same document may have rendered to a different page count.
    // Never reuse an interrupted subset or an unrelated source page.
    $pages=[];
    foreach ($previous['draft']['questions']??[] as $q) {
        if (!is_int($q['sourcePage']??null)) return $selection;
        $pages[$q['sourcePage']]=true;
    }
    ksort($pages);
    if (array_keys($pages)!==range($first,$last)) return $selection;
    // Older jobs hashed exactly what the form submitted. A lone first
    // page selects one page, whereas two blank bounds select every page.
    $aliases=[$explicit,$fields];
    if ($first===1) $aliases[]=['lastPage'=>(string)$last];
    if ($last===$first) $aliases[]=['firstPage'=>(string)$first];
    if ($first===1 && $last===$count) $aliases[]=[];
    foreach ($aliases as $alias) {
        $key=stemStudioImportDigest($hash,$word,$alias,$models);
        if ($key!==($previous['fingerprint']??null)) continue;
        $selection['plan']=stemStudioImportRetryPlan($previous,$key);
        break;
    }
    return $selection;
}

// Count planned responses separately from questions and verification. Read
// only the primary key for each field, never a rubric, alternate, suggested
// value or a shared reference in place of a missing child answer.
function stemStudioImportSummary(array $draft): array {
    $questions=$draft['questions']??[];
    $fields=$keyed=$pendingTables=$missingTableKeys=$writtenTableCells=0;
    $setting=static fn(array $part,string $key):string=>is_scalar($part[$key]??null)?trim((string)$part[$key]):'';
    foreach ($questions as $q) {
        $plan=stemStudioResponsePlan($q);
        if (($plan[0]['kind']??null)==='cell') {
            $fields+=count($plan);
            if ($q['type']==='table') {
                $cells=[];
                $modes=stemStudioTableModes(['questions'=>[$q]])[0]??[];
                foreach ($q['table']['rows'] as $row=>$entries) {
                    if (!$row) continue;
                    foreach ($entries as $col=>$cell) if (is_array($cell)) {
                        if (in_array($modes["$row.$col"]??null,['review','written'],true)) $cell['grading']='written';
                        $cells[]=$cell;
                    }
                }
            } else {
                // During independent checks the table is still an essay. Only
                // count an ordered vector or an unambiguously matched grid.
                $pendingTables++;
                $table=stemStudioSourceResponseTable($q['prompt']);
                $cells=$q['tableCells']??null;
                $reference=$q['referenceKey']??'';
                if ($cells===null && is_string($reference) && str_contains($reference,'|'))
                    $cells=stemStudioGridReference($table,$reference);
                if (!is_array($cells) || !array_is_list($cells) || count($cells)!==count($plan)) continue;
                if (isset($q['tableCells']) && (!stemStudioTableFromAnswers($table,$cells) ||
                    $reference!==stemStudioTableReference($table,$cells))) continue;
            }
            foreach ($cells as $cell) {
                $value=is_array($cell)?($cell['answer']??null):$cell;
                if ($q['type']==='table' && ($cell['grading']??null)==='written') {
                    $writtenTableCells++;
                    continue;
                }
                $literal=is_array($cell) && (($cell['grading']??null)==='text' ||
                    (is_array($cell['options']??null) && in_array($value,$cell['options'],true)));
                if (($literal && is_string($value) && trim($value)!=='') ||
                    (stemStudioFieldAnswer($value) && !preg_match('/\?|_{2,}|\[blank\]/iu',$value))) $keyed++;
                elseif ($q['type']==='table') $missingTableKeys++;
            }
            continue;
        }
        foreach ($plan as $field) {
            $part=$q['type']==='multipart'?$q['parts'][$field['field']-1]:$q;
            // One solver task can produce several native controls. Report
            // their counts here without changing any writer/checker addresses.
            if (($part['type']??null)==='matching') {
                $pairs=0;
                $used=[];
                for ($i=1;$i<=4;$i++) {
                    $item=$setting($part,'item'.$i);
                    $match=$setting($part,'match'.$i);
                    if ($item==='' && $match==='') continue;
                    $pairs++;
                    $valid=true;
                    foreach ([$item,$match] as $side=>$text) {
                        if (!stemStudioFieldAnswer($text) || mb_strlen($text)>250 || isset($used[$side][$text])) $valid=false;
                        else $used[$side][$text]=true;
                    }
                    if ($valid) $keyed++;
                }
                $fields+=max(2,$pairs);
                continue;
            }
            if (($part['type']??null)==='trig' && $q['type']!=='multipart') {
                $count=1+2*(int)($setting($part,'gradebounds')==='1')+2*(int)($setting($part,'gradeaxes')==='1');
                $fields+=$count;
                if (in_array($setting($part,'wave'),['sin','cos'],true) &&
                    filter_var($setting($part,'amplitude'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>5]])!==false &&
                    filter_var($setting($part,'midline'),FILTER_VALIDATE_INT,['options'=>['min_range'=>-5,'max_range'=>5]])!==false)
                    $keyed+=$count;
                continue;
            }
            $fields++;
            $key=match ($part['type']??null) {
                'essay'=>'referenceKey','number'=>'number','string'=>'blankanswer','numfunc'=>'expression',
                'chemeqn'=>'equation','choices','multans'=>'correct',
                default=>null
            };
            if (!$key) continue;
            $value=$part[$key]??null;
            if ($key!=='referenceKey' && (is_int($value) || is_float($value))) $value=(string)$value;
            if (!stemStudioFieldAnswer($value) || preg_match('/^_{2,}$/D',trim($value))) continue;
            if ($q['type']==='multipart' && $key==='referenceKey' && preg_match('/\R/u',$value) &&
                trim($value)===trim($q['referenceKey']??'')) continue;
            $keyed++;
        }
    }
    $summary=['questions'=>count($questions),'fields'=>$fields,'keyed'=>$keyed];
    // A held essay may still cover a whole grid. Its planned blanks are not
    // separate student answer fields until it becomes a native table.
    if ($pendingTables) $summary['pendingTables']=$pendingTables;
    if ($missingTableKeys) $summary['missingTableKeys']=$missingTableKeys;
    if ($writtenTableCells) $summary['writtenTableCells']=$writtenTableCells;
    return $summary;
}

// A previous importer could certify a single written response covering
// several lettered questions. Its original seal can identify the saved
// text, never approve a different set of fields. Reuse only when every
// printed part and every labelled reference survives the local split.
function stemStudioRecoverableRequests(array $item): bool {
    if (($item['type']??null)!=='essay' || empty($item['answerVerified']) || !empty($item['sourceWarning']) ||
        !empty($item['sourcePointsReview']) || !is_string($item['referenceKey']??null) ||
        array_intersect(array_keys($item),['responseLayout','qid','hintNotes','sketch','figure','parts']) ||
        !is_string($item['answerSeal']??null) || ($seal=stemStudioAnswerSeal($item))===null ||
        !hash_equals($seal,$item['answerSeal']) || stemStudioSolutionEvidence($item)===null ||
        stemStudioDependsOnProblem($item) || stemStudioExternalPageReference($item) ||
        !($groups=stemStudioRequestGroups($item['prompt'],'written'))) return false;
    $keys=stemStudioLetteredKeyLines($item['referenceKey']);
    stemStudioRecoverMergedParts($item);
    return $item['type']==='multipart' && empty($item['verified']) && empty($item['answerVerified']) &&
        !isset($item['answerSeal']) && !empty($item['sourceWarning']) &&
        array_column($item['parts'],'prompt')===$groups['parts'] &&
        array_column($item['parts'],'referenceKey')===$keys;
}

// null requires a full import, [] permits local reuse with recovery. Otherwise only
// genuinely missing references can be retried. Never shop for another verdict
// on a rejected answer or bypass a figure/source review.
function stemStudioImportRetryPlan(?array $job, string $fingerprint): ?array {
    if (($job['state']??'')!=='ready' || ($job['fingerprint']??'')!==$fingerprint ||
        empty($job['draft']['questions'])) return null;
    $retry = [];
    $recover=false;
    $splitRequests=false;
    $confirmedImages=[];
    // Plan from the cards as converted, without the compile guard's reasons.
    require_once __DIR__.'/worksheetcompileguard.php';
    require_once __DIR__.'/stemstudioverify.php';
    foreach ($job['draft']['questions'] as &$item) if (is_array($item)) {
        stemStudioGuardClear($item);
        stemStudioHoldClear($item);
    }
    unset($item);
    foreach ($job['draft']['questions'] as $index=>$item) {
        if (empty($item['worksheetImport']) || !empty($item['approved'])) return null;
        if (stemStudioHeldReceipt($item)) {
            // Reuse the original text and figures, never the approval.
            // Only missing keys on other questions can still enter a retry.
            if (!stemStudioSourceReady($item) || stemStudioNeedsReference($item)) return null;
            $recover=true;
        } elseif (!empty($item['verified']) && stemStudioMultipleDemands($item)) {
            if (!stemStudioRecoverableRequests($item)) return null;
            $recover=$splitRequests=true;
        } elseif (!empty($item['verified']) && (stemStudioUnkeyedMultipart($item) || stemStudioMergedResponseBlanks($item))) {
            // A pre-upgrade, fully signed worksheet can still be reopened
            // without another model call if local recovery supplies every key.
            // The API returns that recovered draft with review still required.
            if (!stemStudioSourceReady($item) || stemStudioSolutionEvidence($item)===null) return null;
            $recover=true;
        } elseif (empty($item['verified']) || !stemStudioVerifiedArithmetic($item)) {
            if (!stemStudioNeedsReference($item) || !empty($item['sourceWarning']) ||
                isset($item['answerCheck']) || isset($item['diagram']) || $item['type']!=='essay') return null;
            $retry[] = $index;
        }
        if (in_array($item['type'],['table','multipart'],true) ||
            ($item['type']==='essay' && (stemStudioResponsePlan($item)[0]['kind']??null)==='cell')) $recover=true;
        foreach (array_merge([$item],$item['parts']??[]) as $part) {
            if (!isset($part['diagram'])) continue;
            // Guided drawings keep the original for comparison and undo.
            // A repeated figure needs one integrity check per file, even
            // when it occurs under several questions on the same page.
            $images=[$part['diagram']];
            if (!is_array($part['diagram'])) return null;
            if (array_key_exists('originalCrop',$part['diagram'])) $images[]=$part['diagram']['originalCrop'];
            foreach ($images as $image) {
                $id=$image['id']??null;
                if (!is_string($id) || !preg_match('/^studio-[a-f0-9]{64}$/D',$id)) return null;
                if (isset($confirmedImages[$id])) continue;
                $path = __DIR__."/../assessment/qimages/$id.png";
                if (!is_file($path) || 'studio-'.hash_file('sha256',$path)!==$id) return null;
                $confirmedImages[$id]=true;
            }
        }
    }
    // A targeted retry reuses original, unsplit indices. Never send the
    // saved whole-answer verdict into a fresh answer-writing pass.
    if ($splitRequests && $retry) return null;
    $expected = $retry ? sprintf(_('%d responses need a manual key or rubric. '),count($retry)) : '';
    $notes=trim($job['draft']['reviewNotes']??'');
    if ($notes!==trim($expected)) {
        // A final, signed page comparison can resolve a grid hold after
        // the document warning was written. Keep that exact warning on
        // reopening. Never reuse a partial import or other coverage alert.
        if ($retry || $splitRequests) return null;
        $matched=false;
        foreach ($job['draft']['questions'] as $q) {
            if (empty($q['verified']) || !stemStudioVerifiedArithmetic($q)) return null;
            if (stemStudioGuideReceipt($q) && $notes===stemStudioGridAlert($job['draft'],$q['sourcePage']))
                $matched=true;
        }
        if (!$matched) return null;
    }
    // Check the exact draft the teacher will reopen. Testing a source table
    // alone bypasses the question cap, and its first block may be complete
    // even when a later row has no key. Never carry a group seal to a child.
    if ($recover) {
        $local=stemStudioRecoverWorksheetFields($job['draft']);
        foreach ($local['questions'] as $q) {
            if (stemStudioUnkeyedMultipart($q) || stemStudioMergedResponseBlanks($q) ||
                stemStudioMultipleDemands($q)) return null;
            if ($q['type']==='essay' && (stemStudioResponsePlan($q)[0]['kind']??null)==='cell') return null;
            if ($q['type']==='table') {
                try { stemStudioTableAnswerCells($q); }
                catch (InvalidArgumentException $e) { return null; }
            }
            if (in_array($q['type'],['table','multipart'],true)) {
                $summary=stemStudioImportSummary(['questions'=>[$q]]);
                // An open-ended example is deliberately a written cell.
                // Recheck its own signed reference after local recovery,
                // without counting written cells as automatic keys.
                $covered=$summary['keyed'];
                if ($q['type']==='table' && !empty($q['verified']) && stemStudioGuideReceipt($q))
                    $covered+=$summary['writtenTableCells']??0;
                if (!$summary['fields'] || $summary['fields']!==$covered) return null;
            }
        }
    }
    return $retry;
}

function stemStudioReusableImport(?array $job, string $fingerprint): bool {
    return stemStudioImportRetryPlan($job,$fingerprint)===[];
}

function stemStudioBeginImport(string $title,string $fingerprint,?string $usageDir,?array $prior,?array $retryDraft): array {
    $job=['title'=>$title,'started'=>time(),'state'=>'running','fingerprint'=>$fingerprint,
        'usageFile'=>$usageDir ? StemStudioUsage::filename() : null,
        'previousNano'=>$prior['total']??0,'previousPartial'=>$prior['partial']??false];
    if ($retryDraft===null) return $job;
    // A missing-key retry skips transcription and its checkpoints. Keep the
    // last upload recoverable from the initial, size-checked save. The
    // retry still receives the original evidence, never this held copy.
    $retryDraft['title']=$retryDraft['sourceLabel']=$title;
    return stemStudioCheckpoint($job,'answers',$retryDraft);
}

function stemStudioReserveSelection(array $job,int $first,int $last,?array $previous): array {
    $job['selection']=compact('first','last');
    if (empty($job['draft']['questions']) && !empty($previous['draft']['questions'])) {
        // One fallback only. Never copy a previous fallback, a usage file,
        // or any part of the teacher's separately saved assignment draft.
        $job['before']=array_intersect_key($previous,array_flip([
            'title','draft','fingerprint','state','started','stage','keys','partialPages','selection'
        ]));
        // Retain just the boundary if the previous draft moves to overflow.
        $through=stemStudioPreviousPrefix($job,$previous);
        if ($through!==null) $job['savedThrough']=$through;
    }
    return $job;
}

// A checkpoint is a recovery draft, never a verified cache entry. Do not
// retain provider inputs, source bytes or an approval before the source pass.
function stemStudioCheckpoint(array $job,string $stage,array $draft): array {
    if (!in_array($stage,['answers','verification','source'],true) || empty($draft['questions'])) {
        throw new InvalidArgumentException('Invalid worksheet checkpoint');
    }
    unset($job['partialPages'],$job['before'],$job['savedThrough'],$draft['sourceLinks']);
    $job['stage']=$stage;
    $job['keys']=0;
    $draft['questions']=array_map(static function ($q) use (&$job) {
        $summary=stemStudioImportSummary(['questions'=>[$q]]);
        if ($summary['fields'] && $summary['keyed']===$summary['fields']) $job['keys']++;
        unset($q['answerCheck'],$q['sourceCheck'],$q['answerSeal'],$q['verification']);
        $q['approved']=$q['verified']=$q['answerVerified']=false;
        $q['sourceWarning']=mb_substr(_('Recovered before final checks. Compare with the worksheet.').' '.($q['sourceWarning']??''),0,500);
        return $q;
    },$draft['questions']);
    $job['draft']=$draft;
    return $job;
}

// Only a server-side inventory can report a prefix of a page selection.
// It can be restored for editing after interruption, never reused as a
// complete import. A subsequent full-document pass supersedes this prefix.
function stemStudioPageCheckpoint(array $job,?array $range,array $draft): array {
    if ($range===null) {
        $job['stage']='conversion';
        if (empty($job['draft']['questions'])) unset($job['partialPages']);
        return $job;
    }
    [$first,$last,$through]=[$range['first']??null,$range['last']??null,$range['through']??null];
    if (!is_int($first) || !is_int($last) || !is_int($through) || $first<1 || $last<=$first ||
        $last-$first>=20 || $through<$first-1 || $through>=$last ||
        !is_array($draft['questions']??null) || count($draft['questions'])>100) {
        throw new InvalidArgumentException('Invalid worksheet page range');
    }
    $page=$first-1;
    foreach ($draft['questions'] as $question) {
        $number=$question['sourcePage']??null;
        if (!is_int($number) || $number<$first || $number<$page || $number>$page+1) {
            throw new InvalidArgumentException('Unordered worksheet checkpoint');
        }
        $page=$number;
    }
    if ($page!==$through) throw new InvalidArgumentException('Incomplete worksheet checkpoint');
    if ($through>=$first) {
        $coverage=$through===$first ? sprintf(_('Recovered page %d from the selection %d–%d.'),$first,$first,$last) :
            sprintf(_('Recovered pages %d–%d from the selection %d–%d.'),$first,$through,$first,$last);
        $draft['reviewNotes']=mb_substr(trim($coverage.' '.($draft['reviewNotes']??'')),0,2000);
        $retain=($job['savedThrough']??0)>$through && ($job['selection']??null)===compact('first','last')
            ? array_intersect_key($job,['before'=>1,'savedThrough'=>1]) : [];
        $job=stemStudioCheckpoint($job,'source',$draft)+$retain;
    } else {
        unset($job['keys'],$job['draft']);
    }
    $job['partialPages']=compact('first','last','through');
    $job['stage']='inventory';
    return $job;
}

function stemStudioImportProgress(?array $job): ?array {
    if (!stemStudioImportRunning($job)) return null;
    $stage=$job['stage']??'conversion';
    // A redraw reuses a prior job but only rebuilds one image.
    $summary=stemStudioImportSummary($stage==='redraw'?[]:($job['draft']??[]));
    $progress=['stage'=>$stage,'keys'=>$job['keys']??0,'seconds'=>max(0,time()-$job['started'])]+$summary;
    if (isset($job['partialPages']) && in_array($stage,['inventory','conversion'],true)) {
        $progress['partialPages']=$job['partialPages'];
    }
    return $progress;
}

// Compute progress before removing a live checkpoint from the response. The
// final count must describe exactly the copy that the teacher can restore.
function stemStudioLatestImport(?array $job,?string $usageDir): array {
    $job=stemStudioRestorableImport($job);
    $usage=stemStudioImportStatus($job,$usageDir);
    $progress=stemStudioImportProgress($job);
    if (($job['state']??'')==='running') unset($job['draft']);
    elseif (!empty($job['draft']['questions'])) {
        $job['draft']=stemStudioRecoverWorksheetFields($job['draft']);
        // A retry which kept its original records repeats the import's own
        // last step. Other saved jobs are only read.
        if (!empty($job['guardOnRead'])) {
            stemStudioGuardCompile($job['draft']);
            stemStudioExplainHolds($job['draft']);
        }
        // Recovery deliberately leaves protected teacher edits intact. Only
        // downgrade stale success flags in the preview, never the saved job.
        foreach ($job['draft']['questions'] as &$question) {
            if (!empty($question['approved']) ||
                (empty($question['verified']) && empty($question['answerVerified']))) continue;
            $checked=$question;
            stemStudioUpdateVerification($checked);
            if (!$checked['answerVerified'] || (!empty($question['verified']) && !$checked['verified'])) {
                foreach (['verified','answerVerified','verification'] as $flag) $question[$flag]=$checked[$flag];
            }
        }
        unset($question);
    }
    $summary=isset($job['draft'])?stemStudioImportSummary($job['draft']):null;
    unset($job['usageFile'],$job['fingerprint'],$job['previousNano'],$job['previousPartial'],$job['before'],
        $job['checkpointAt'],$job['savedThrough'],$job['guardOnRead']);
    return ['conversion'=>$job,'usage'=>$usage,'progress'=>$progress,'summary'=>$summary];
}
