<?php
// Standard global inference, USD nanodollars per token. Keep old rate cards
// immutable so historical reports are reproducible. No invoice adjustments.
// https://platform.claude.com/docs/en/about-claude/pricing
function stemStudioTokenCount(mixed $count): int {
    if (!is_int($count) || $count<0 || $count>10000000) {
        throw new UnexpectedValueException('Missing or invalid token count');
    }
    return $count;
}

function stemStudioPriceCall(string $model, array $usage): array {
    // The compatibility endpoint uses inclusive prompt counts. The native
    // Messages API reports uncached input and the cache buckets separately.
    if (isset($usage['server_tool_use']) && !is_array($usage['server_tool_use'])) {
        throw new UnexpectedValueException('Malformed tool usage');
    }
    $compat = array_key_exists('prompt_tokens', $usage);
    if ($compat) {
        $prompt = stemStudioTokenCount($usage['prompt_tokens']);
        $out = stemStudioTokenCount($usage['completion_tokens']??null);
        $read = stemStudioTokenCount($usage['prompt_tokens_details']['cached_tokens']??0);
        $input = stemStudioTokenCount($prompt-$read);
        $short = $long = 0;
        if (isset($usage['total_tokens']) && $usage['total_tokens']!==$prompt+$out) {
            throw new UnexpectedValueException('Inconsistent total');
        }
    } else {
        $input = stemStudioTokenCount($usage['input_tokens']??null);
        $out = stemStudioTokenCount($usage['output_tokens']??null);
        $read = stemStudioTokenCount($usage['cache_read_input_tokens']??0);
        $written = stemStudioTokenCount($usage['cache_creation_input_tokens']??0);
        $short = stemStudioTokenCount($usage['cache_creation']['ephemeral_5m_input_tokens']??0);
        $long = stemStudioTokenCount($usage['cache_creation']['ephemeral_1h_input_tokens']??0);
        if ($short+$long!==$written) throw new UnexpectedValueException('Unknown cache duration');
    }
    if (($usage['speed']??'standard')!=='standard' || !in_array($usage['service_tier']??'standard',['standard','default'],true)
        || !in_array($usage['inference_geo']??'global',['global','not_available'],true)
        || !empty(array_filter($usage['server_tool_use']??[]))) {
        throw new UnexpectedValueException('Nonstandard billing');
    }
    if ($compat && in_array($model,['gpt-6.1-terra','gpt-6.2-sol'],true) && isset($usage['studio_estimate_pico'])) {
        $estimate=$usage['studio_estimate_pico'];
        if (!is_int($estimate) || $estimate<0 || $estimate>1000000000000000) throw new UnexpectedValueException('Invalid estimate');
        $nano=(int)round($estimate/1000);
        return compact('input','out','read','short','long','nano');
    }
    // Cheaper Inference settles per request. Cached responses can cost zero.
    // https://api.cheaperinference.com/docs (usage.cost)
    if (in_array($model,['deepseek-v4.1-flash-1214','qwen3.5-flash','qwen3.8-omni-flash','gpt-6.1-terra','gpt-6.2-sol','claude-sonnet-5.5'],true)) {
        $cost=$usage['cost']??null;
        if (!$compat || (!is_float($cost) && !is_int($cost)) || !is_finite($cost) || $cost<0 || $cost>1000)
            throw new UnexpectedValueException('Missing or invalid settled charge');
        $nano=(int)round($cost*1000000000);
        return compact('input','out','read','short','long','nano');
    }
    $rates = match ($model) {
        'claude-sonnet-5-5' => [2000,10000,100,2500,4000],
        'claude-haiku-5-5' => $input+$read+$short+$long>100000
            ? [500,2500,50,625,1000] : [100,500,10,125,200],
        default => throw new UnexpectedValueException('Unknown model'),
    };
    $nano = $input*$rates[0]+$out*$rates[1]+$read*$rates[2]+$short*$rates[3]+$long*$rates[4];
    return compact('input','out','read','short','long','nano');
}

// Preserve known charges even on failed imports. Never label a partial total
// complete when a process was interrupted or the provider omitted usage.
function stemStudioImportCost(string $path): array {
    $pending = $seen = $issues = $models = [];
    $stages = ['conversion'=>0,'answers'=>0,'verification'=>0,'source'=>0];
    $totals = ['input'=>0,'out'=>0,'read'=>0,'short'=>0,'long'=>0,'nano'=>0];
    $started = $finished = $pages = $questions = $calls = $attempts = 0;
    $http = [];
    $route = 'vershion';
    $engine = $success = false;
    $sourceModels=[];
    foreach (file($path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        $e = json_decode($line,true);
        $key = $e['start']??$e['end']??0;
        if (!is_array($e) || $finished || (!is_int($key) && !is_string($key))) {
            $issues[] = 'invalid event';
        } elseif (isset($e['scaleAudit']) && is_array($e['scaleAudit'])) {
            continue;
        } elseif (is_string($e['inventory_decline']??null) &&
            !array_intersect(array_keys($e),['start','end','usage','route','started','finished','pages'])) {
            // A reason for using a fallback is not a provider response.
            // Preserve and account for the calls on either side of it.
            continue;
        } elseif (isset($e['started'])) {
            if ($started || ($e['version']??null)!==1 || !in_array($e['provider']??null,['claude','cheaper'],true)) {
                $issues[] = 'unsupported meter';
            }
            $started = (int)$e['started'];
        } elseif (($e['route']??null)==='redraw' && !$attempts && !$pages) {
            $route='redraw';
        } elseif (($e['route']??null)==='missing-keys' && !$attempts && $pages) {
            $route = 'missing-keys';
        } elseif (($e['route']??null)==='verified-text' && !$engine && $stages['conversion']>0) {
            $route = 'verified-text';
        } elseif (in_array($e['route']??null,['inventory','inventory-document'],true) &&
            $route==='vershion' && !$engine && $pages>0 && ($sourceModels['gpt-6.1-terra']??0)>=$pages &&
            ($e['route']==='inventory-document'
                ? ($sourceModels['deepseek-v4.1-flash-1214']??0)>=$pages
                : ($pages===1 && (isset($sourceModels['claude-sonnet-5.5']) || isset($sourceModels['gpt-6.2-sol']))))) {
            $route=$e['route'];
        } elseif (($e['route']??null)==='verified-template' && $route==='inventory' && !$engine && $pages===1) {
            // An earlier build emitted both route markers for the same PDF.
            continue;
        } elseif (($e['route']??null)==='verified-template' && $pages===1 && !$engine &&
            $route==='vershion' && (
                (isset($sourceModels['deepseek-v4.1-flash-1214']) &&
                    (isset($sourceModels['gpt-6.1-terra']) || isset($sourceModels['qwen3.5-flash']) ||
                     isset($sourceModels['qwen3.8-omni-flash']) || (isset($sourceModels['claude-sonnet-5.5']) || isset($sourceModels['gpt-6.2-sol'])))) ||
                ((isset($sourceModels['claude-sonnet-5.5']) || isset($sourceModels['gpt-6.2-sol'])) &&
                    (isset($sourceModels['gpt-6.1-terra']) || isset($sourceModels['qwen3.5-flash']) ||
                     isset($sourceModels['qwen3.8-omni-flash']))))) {
            $route='verified-template';
        } elseif (isset($e['pages'])) {
            $pages = (int)$e['pages'];
        } elseif (isset($e['finished'])) {
            $finished = (int)$e['finished'];
            $questions = (int)($e['questions']??0);
            $success = ($e['success']??false)===true;
        } elseif (isset($e['start'])) {
            $attempts++;
            if (isset($pending[$e['start']])) $issues[] = 'overlapping call';
            $pending[$e['start']] = $e;
        } elseif (isset($e['end']) && isset($pending[$e['end']])) {
            $start = $pending[$e['end']];
            unset($pending[$e['end']]);
            $stage = $start['stage']??'conversion';
            $model = $e['model']??$start['model']??'';
            $status = (int)($e['status']??0);
            $http[$status] = ($http[$status]??0)+1;
            if (!is_string($model) || !is_string($stage) || !is_string($e['id']??'')) {
                $issues[] = 'invalid response metadata';
                continue;
            }
            if (!isset($stages[$stage]) || !is_array($e['usage']??null)) {
                $issues[] = 'missing usage';
                continue;
            }
            if (!empty($e['id'])) {
                if (isset($seen[$e['id']])) {
                    $issues[] = 'duplicate response';
                    continue;
                }
                $seen[$e['id']] = true;
            }
            try {
                $cost = stemStudioPriceCall($model,$e['usage']);
            } catch (UnexpectedValueException $error) {
                $issues[] = $error->getMessage();
                continue;
            }
            if ($stage==='source' && $status===200) $sourceModels[$model]=($sourceModels[$model]??0)+1;
            $calls++;
            if (is_int($e['end'])) $engine = true;
            $stages[$stage] += $cost['nano'];
            $models[$model] ??= array_fill_keys(array_keys($totals),0)+['calls'=>0];
            $models[$model]['calls']++;
            foreach ($cost as $key=>$value) {
                $totals[$key] += $value;
                $models[$model][$key] += $value;
            }
        } else {
            $issues[] = 'unmatched event';
        }
    }
    if (!$started || !$finished || $pending) $issues[] = 'unfinished';
    if (($pages || $success) && !$engine && $route==='vershion') {
        $issues[] = 'missing conversion usage';
    }
    $issues = array_values(array_unique($issues));
    return compact('started','finished','success','pages','questions','attempts','calls','models','stages','route','http','issues')+$totals;
}

function stemStudioCostSummary(iterable $files): array {
    $imports = $complete = $incomplete = $failed = $nano = $successNano = $pages = $questions = 0;
    foreach ($files as $path) {
        $row = stemStudioImportCost($path);
        $imports++;
        $nano += $row['nano'];
        if (!$row['issues'] && !$row['success']) $failed++;
        if ($row['issues']) $incomplete++;
        if ($row['issues'] || !$row['success']) continue;
        $complete++;
        $successNano += $row['nano'];
        $pages += $row['pages'];
        $questions += $row['questions'];
    }
    return compact('imports','complete','incomplete','failed','nano','successNano','pages','questions');
}
