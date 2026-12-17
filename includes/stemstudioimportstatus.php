<?php
require_once __DIR__.'/stemstudiocost.php';

// Only called with the server's lastImport record for this teacher and assessment.
// The browser never supplies a ledger name or receives raw usage events.
function stemStudioImportStatus(?array $job, ?string $directory): ?array {
    if (!$directory) return null;
    $name = $job['usageFile']??'';
    $row = null;
    if (preg_match('/^[0-9]{8}-[0-9]{6}-[a-f0-9]{24}\.jsonl$/D',$name) && is_file("$directory/$name")) {
        $row = stemStudioImportCost("$directory/$name");
    }
    $running = ($job['state']??'')==='running' && $job['started']>time()-STEM_STUDIO_IMPORT_EXPIRY;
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
    // Avoid replaying a fully approved draft created before measured springs
    // and coordinate-row parsing were supported. Existing assignments stay intact.
    return hash('sha256',json_encode(['figures-v8',$GLOBALS['CFG']['GEN']['stem_worksheet_terra_primary']??true,hash_file('sha256',$file),$word,$fields['firstPage']??'',
        $fields['lastPage']??'',$models['draft'],$models['hint'],$models['review']??null],JSON_THROW_ON_ERROR));
}

// null requires a full import, [] is an exact verified hit. Otherwise only
// genuinely missing references can be retried. Never shop for another verdict
// on a rejected answer or bypass a figure/source review.
function stemStudioImportRetryPlan(?array $job, string $fingerprint): ?array {
    if (($job['state']??'')!=='ready' || ($job['fingerprint']??'')!==$fingerprint ||
        empty($job['draft']['questions'])) return null;
    $retry = [];
    foreach ($job['draft']['questions'] as $index=>$item) {
        if (empty($item['worksheetImport']) || !empty($item['approved'])) return null;
        if (empty($item['verified']) || !stemStudioVerifiedArithmetic($item)) {
            if (!stemStudioNeedsReference($item) || !empty($item['sourceWarning']) ||
                isset($item['answerCheck']) || isset($item['diagram']) || $item['type']!=='essay') return null;
            $retry[] = $index;
        }
        foreach (array_merge([$item],$item['parts']??[]) as $part) {
            if (!isset($part['diagram'])) continue;
            $id = $part['diagram']['id']??'';
            if (!preg_match('/^studio-[a-f0-9]{64}$/D',$id)) return null;
            $path = __DIR__."/../assessment/qimages/$id.png";
            if (!is_file($path) || 'studio-'.hash_file('sha256',$path)!==$id) return null;
        }
    }
    $expected = $retry ? sprintf(_('%d responses need a manual key or rubric. '),count($retry)) : '';
    if (trim($job['draft']['reviewNotes']??'')!==trim($expected)) return null;
    return $retry;
}

function stemStudioReusableImport(?array $job, string $fingerprint): bool {
    return stemStudioImportRetryPlan($job,$fingerprint)===[];
}

// A checkpoint is a recovery draft, never a verified cache entry. Do not
// retain provider inputs, source bytes or an approval before the source pass.
function stemStudioCheckpoint(array $job,string $stage,array $draft): array {
    if (!in_array($stage,['answers','verification','source'],true) || empty($draft['questions'])) {
        throw new InvalidArgumentException('Invalid worksheet checkpoint');
    }
    $job['stage']=$stage;
    $job['keys']=0;
    $draft['questions']=array_map(static function ($q) use (&$job) {
        if (!stemStudioNeedsReference($q)) $job['keys']++;
        unset($q['answerCheck'],$q['sourceCheck'],$q['answerSeal'],$q['verification']);
        $q['approved']=$q['verified']=$q['answerVerified']=false;
        $q['sourceWarning']=mb_substr(_('Recovered before final checks. Compare with the worksheet.').' '.($q['sourceWarning']??''),0,500);
        return $q;
    },$draft['questions']);
    $job['draft']=$draft;
    return $job;
}

function stemStudioImportProgress(?array $job): ?array {
    if (($job['state']??'')!=='running' || $job['started']<=time()-STEM_STUDIO_IMPORT_EXPIRY) return null;
    return ['stage'=>$job['stage']??'conversion','questions'=>count($job['draft']['questions']??[]),
        'keys'=>$job['keys']??0,'seconds'=>max(0,time()-$job['started'])];
}
