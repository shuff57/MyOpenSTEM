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
        'partial'=>!empty($job['previousPartial']) || (!$running && $name!=='' && (!$row || $row['issues'])),
    ];
}

function stemStudioImportFingerprint(string $file, bool $word, array $fields, array $models): string {
    return hash('sha256',json_encode([hash_file('sha256',$file),$word,$fields['firstPage']??'',
        $fields['lastPage']??'',$models['draft'],$models['hint']],JSON_THROW_ON_ERROR));
}

function stemStudioReusableImport(?array $job, string $fingerprint): bool {
    if (($job['state']??'')!=='ready' || ($job['fingerprint']??'')!==$fingerprint ||
        empty($job['draft']['questions']) || !empty($job['draft']['reviewNotes'])) return false;
    foreach ($job['draft']['questions'] as $item) {
        if (empty($item['worksheetImport']) || empty($item['verified']) || !empty($item['approved']) ||
            !stemStudioVerifiedArithmetic($item)) return false;
        foreach (array_merge([$item],$item['parts']??[]) as $part) {
            if (!isset($part['diagram'])) continue;
            $id = $part['diagram']['id']??'';
            if (!preg_match('/^studio-[a-f0-9]{64}$/D',$id)) return false;
            $path = __DIR__."/../assessment/qimages/$id.png";
            if (!is_file($path) || 'studio-'.hash_file('sha256',$path)!==$id) return false;
        }
    }
    return true;
}
