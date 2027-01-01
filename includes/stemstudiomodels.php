<?php
require_once __DIR__.'/stemstudioparallel.php';
require_once __DIR__.'/stemstudioworksheetmodels.php';
require_once __DIR__.'/stemstudiousage.php';

class StemStudioModelRetry extends RuntimeException {
    public function __construct(string $message, public readonly int $retryAfter, public readonly bool $throttled) {
        parent::__construct($message);
    }
}

function stemStudioModelTasks(): array {
    return [
        'draft' => _('Question drafting and repair'),
        'hint' => _('Student hints'),
        'grade' => _('Rubric grading'),
    ];
}

function stemStudioCanManageModels(int $uid, int $rights): bool {
    global $CFG;
    return $uid > 0 && !isset($_SESSION['stuview']) &&
        ($rights >= 100 || ($rights >= 40 && $uid === (int)($CFG['GEN']['stem_ai_admin_id'] ?? 0)));
}

function stemStudioModelSettings(): array {
    global $CFG, $DBH;
    if (StemStudioWorksheetModels::$active) return ['document'=>StemStudioWorksheetModels::models()];
    static $settings;
    if ($settings === null) {
        $settings = stemStudioLoad($DBH, 0, 0, 'models');
        $default = ['provider' => 'ollama', 'model' => $CFG['GEN']['stem_ai_model'] ?? ''];
        $grade = ['provider' => 'ollama', 'model' => ($CFG['GEN']['stem_ai_grading_model'] ?? '') ?: $default['model']];
        $settings['document'] = ($settings['document'] ?? []) + ['draft' => $default, 'hint' => $default, 'grade' => $grade];
    }
    return $settings;
}

function stemStudioProviderReady(string $provider): bool {
    global $CFG;
    if ($provider === 'ollama') {
        return !empty($CFG['GEN']['stem_ai_url']);
    }
    if ($provider === 'claude') {
        $keyPath = $CFG['GEN']['stem_ai_claude_key_file'] ?? '';
        return is_file($keyPath) && is_readable($keyPath) && filesize($keyPath) > 0;
    }
    if ($provider === 'openai') {
        $keyPath = $CFG['GEN']['stem_ai_openai_key_file'] ?? '';
        return is_file($keyPath) && is_readable($keyPath) && filesize($keyPath) > 0;
    }
    return false;
}

function stemStudioModelReady(string $task = 'draft'): bool {
    if (StemStudioWorksheetModels::$active) return (in_array($task,['draft','hint'],true) ||
        ($task==='review' && StemStudioWorksheetModels::canReview())) && StemStudioWorksheetModels::ready();
    if (!stemStudioProviderReady('ollama') && !stemStudioProviderReady('claude') && !stemStudioProviderReady('openai')) {
        return false;
    }
    $selection = stemStudioModelSettings()['document'][$task] ?? [];
    return !empty($selection['model']) && stemStudioProviderReady($selection['provider']);
}

function stemStudioCanGradeWithAi(): bool {
    global $CFG;
    return !empty($CFG['GEN']['stem_ai_response_text']) && stemStudioModelReady('grade');
}

function stemStudioAiRequest(string $provider, string $path, ?array $payload, int $timeout): array {
    global $CFG;
    if (StemStudioWorksheetModels::$importBudget?->stopped) {
        throw new StemStudioModelRetry(_('The worksheet import reached its rate limit. Try again in a moment.'),60,true);
    }
    // Scoring-time calls cap the wait so a student's submission stays responsive.
    if (isset($GLOBALS['stemStudioModelTimeoutCap'])) $timeout = min($timeout, (int)$GLOBALS['stemStudioModelTimeoutCap']);
    $headers = ['Content-Type: application/json'];
    if ($provider==='cheaper' && StemStudioWorksheetModels::$active && $path==='/chat/completions') {
        $url=StemStudioWorksheetModels::base().$path;
        $headers[]='Authorization: Bearer '.StemStudioWorksheetModels::key();
        // The complete JSON body is already in memory. Send a large page
        // and its crops immediately even if the proxy ignores 100-continue.
        $headers[]='Expect:';
        $protocols=str_starts_with($url,'https:') ? CURLPROTO_HTTPS : CURLPROTO_HTTP;
    } elseif ($provider === 'decision' && $path === '/decisions') {
        $url = 'https://api.cheaperinference.com/v1' . $path;
        $keyPath = $CFG['GEN']['stem_ai_decision_grading']['key_file'] ?? '';
        $key = is_string($keyPath) && is_file($keyPath) ? trim((string)@file_get_contents($keyPath, false, null, 0, 1025)) : '';
        if (!preg_match('/^[!-~]{1,1024}$/D', $key)) {
            throw new RuntimeException(_('The site administrator can check the decision model API key.'));
        }
        $headers[] = 'Authorization: Bearer ' . $key;
        $protocols = CURLPROTO_HTTPS;
    } elseif ($provider === 'claude') {
        $url = 'https://api.anthropic.com' . $path;
        $key = trim((string)file_get_contents($CFG['GEN']['stem_ai_claude_key_file'], false, null, 0, 1024));
        if ($key === '' || strpbrk($key, "\r\n") !== false) {
            throw new RuntimeException(_('The site administrator can check the Claude API key.'));
        }
        $headers[] = 'Authorization: Bearer ' . $key;
        $headers[] = 'anthropic-version: 2026-10-21';
        $protocols = CURLPROTO_HTTPS;
    } elseif ($provider === 'openai') {
        $url = 'https://api.openai.com/v1' . $path;
        $key = trim((string)file_get_contents($CFG['GEN']['stem_ai_openai_key_file'], false, null, 0, 1024));
        if ($key === '' || strpbrk($key, "\r\n") !== false) {
            throw new RuntimeException(_('The site administrator can check the OpenAI API key.'));
        }
        $headers[] = 'Authorization: Bearer ' . $key;
        $protocols = CURLPROTO_HTTPS;
    } else {
        $url = rtrim($CFG['GEN']['stem_ai_url'], '/') . $path;
        $protocols = CURLPROTO_HTTP | CURLPROTO_HTTPS;
    }
    $retryAfter = null;
    $options = [
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_PROTOCOLS => $protocols,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_HEADERFUNCTION => static function ($handle, string $header) use (&$retryAfter): int {
            if (stripos($header, 'Retry-After:') === 0) {
                $value = trim(substr($header, 12));
                $retryAfter = ctype_digit($value) ? (int)$value : ((int)strtotime($value) - time());
            }
            return strlen($header);
        },
    ];
    if ($payload !== null) {
        $options[CURLOPT_POSTFIELDS] = json_encode($payload, JSON_THROW_ON_ERROR);
    }
    $curl = curl_init($url);
    curl_setopt_array($curl, $options);
    $meter = ($provider==='cheaper' || ($provider === 'claude' && $path === '/v1/messages')) ? StemStudioUsage::$active : null;
    // A second check can be queued while another worker is failing.
    // Record an attempt only when the scheduler actually dispatches it.
    $call = null;
    $start = $meter ? static function () use ($meter, &$call, $payload) {
        $call = $meter->start($payload['model']);
    } : null;
    $response = StemStudioParallel::send($curl, $start);
    $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    if ($status===429 && StemStudioWorksheetModels::$importBudget) StemStudioWorksheetModels::$importBudget->stopped=true;
    if ($meter) {
        $reply = is_string($response) ? json_decode($response, true) : null;
        $meter->end($call, $status, is_array($reply) ? $reply : null);
    }
    if ($status !== 200 || !is_string($response) || strlen($response) > 200000) {
        $message = _('The AI model did not complete the request. Try again in a moment.');
        if ($provider === 'claude') {
            $message = match ($status) {
                401 => _('Claude rejected the API key. Ask the site administrator to check it.'),
                403 => _('The Claude API key cannot access this request.'),
                404 => _('The configured Claude model is unavailable for this API key.'),
                429 => _('Claude reached its rate limit. Try again in a moment.'),
                default => $message,
            };
            // Anthropic reports an empty balance as a 400, which would otherwise look like a transient failure.
            if ($status === 400 && is_string($response) && stripos($response, 'credit balance') !== false) {
                throw new RuntimeException(_('The Claude API account is out of credit. Ask the site administrator to add credit.'));
            }
        } elseif ($provider === 'openai') {
            $errorCode = '';
            if (is_string($response) && is_array($body = json_decode($response, true))) {
                $errorCode = (string)($body['error']['code'] ?? $body['error']['type'] ?? '');
            }
            // A spent quota is a billing problem, not a rate limit, so it is neither retried nor shown as one.
            if (in_array($errorCode, ['insufficient_quota', 'billing_hard_limit_reached'], true)) {
                throw new RuntimeException(_('The OpenAI project is out of quota. Ask the site administrator to check billing.'));
            }
            $message = match ($status) {
                401 => _('OpenAI rejected the API key. Ask the site administrator to check it.'),
                403 => _('The OpenAI API key cannot access this request.'),
                404 => _('The configured OpenAI model is unavailable for this API key.'),
                429 => _('OpenAI reached its rate limit. Try again in a moment.'),
                default => $message,
            };
        }
        if ($status === 429 || $status === 0 || $status >= 500) {
            $delay = ($retryAfter ?? 0) > 0 ? $retryAfter : ($status === 429 ? 60 : 30);
            throw new StemStudioModelRetry($message, min($delay, 86400), $status === 429);
        }
        throw new RuntimeException($message);
    }
    $reply = json_decode($response, true);
    if (!is_array($reply)) {
        throw new RuntimeException(_('The AI service returned an invalid result.'));
    }
    stemStudioAiUsage(is_array($reply['usage'] ?? null) ? $reply['usage'] : null);
    return $reply;
}

// Token usage reported by the most recent AI reply, so cost can be measured without a metering run.
function stemStudioAiUsage(?array $usage = null): ?array {
    static $last = null;
    if (func_num_args() > 0) {
        $last = $usage;
    }
    return $last;
}

function stemStudioAvailableModels(string $provider): array {
    if (!stemStudioProviderReady($provider)) {
        return [];
    }
    if ($provider === 'claude') {
        $catalog = stemStudioAiRequest($provider, '/v1/models?limit=40', null, 5);
        return array_values(array_filter(array_column($catalog['data'] ?? [], 'id'), 'is_string'));
    }
    if ($provider === 'openai') {
        $catalog = stemStudioAiRequest($provider, '/models', null, 8);
        $ids = array_filter(array_column($catalog['data'] ?? [], 'id'), 'is_string');
        $ids = array_filter($ids, static fn(string $id): bool => preg_match('/^gpt-[A-Za-z0-9._\-]+$/D', $id) === 1
            && preg_match('/embed|tts|image|audio|transcribe|realtime|moderation|search/i', $id) !== 1);
        sort($ids);
        return array_values($ids);
    }
    $catalog = stemStudioAiRequest($provider, '/api/tags', null, 5);
    return array_values(array_filter(array_column($catalog['models'] ?? [], 'name'), 'is_string'));
}

function stemStudioClaudeSchema(array $schema): array {
    // Claude constrains the array shape. The rubric evaluator checks the exact count.
    if (isset($schema['maxItems'])) {
        unset($schema['maxItems']);
    }
    if (isset($schema['minItems'])) {
        $schema['minItems'] = min(1, $schema['minItems']);
    }
    if (isset($schema['properties'])) {
        $schema['properties'] = array_map('stemStudioClaudeSchema', $schema['properties']);
    }
    if (isset($schema['items'])) {
        $schema['items'] = stemStudioClaudeSchema($schema['items']);
    }
    return $schema;
}

// OpenAI strict output needs every object closed and every property required. Anything else uses plain JSON mode.
function stemStudioOpenAiStrict(array $schema): bool {
    if (($schema['type'] ?? null) === 'object') {
        $properties = $schema['properties'] ?? [];
        if (($schema['additionalProperties'] ?? null) !== false || !is_array($properties)) {
            return false;
        }
        $required = $schema['required'] ?? [];
        if (!is_array($required) || array_diff(array_keys($properties), $required) || array_diff($required, array_keys($properties))) {
            return false;
        }
        foreach ($properties as $child) {
            if (!is_array($child) || !stemStudioOpenAiStrict($child)) {
                return false;
            }
        }
    }
    return !isset($schema['items']) || (is_array($schema['items']) && stemStudioOpenAiStrict($schema['items']));
}

// Model and credential selection is controlled by site settings, independently of request data.
function stemStudioModel(string $instruction, array $content, string $task = 'draft', ?array $schema = null,
    ?array $attachment = null, bool $pairedLabels = false): array {
    if (!stemStudioModelReady($task)) {
        throw new RuntimeException(_('The site administrator has not configured an AI model for this task.'));
    }
    if ($task==='review') StemStudioWorksheetModels::takeReview();
    $selection = stemStudioModelSettings()['document'][$task];
    $provider = $selection['provider'];
    $model = $selection['model'];
    $text = json_encode($content, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($attachment !== null && !in_array($provider,['claude','cheaper'],true)) {
        throw new InvalidArgumentException(_('Worksheet PDFs and images require Claude as the drafting model.'));
    }
    $blocks = $attachment === null ? [] : (array_is_list($attachment) ? $attachment : [$attachment]);
    $userMessage = ['role'=>'user', 'content'=>$blocks ? [...$blocks, ['type'=>'text','text'=>$text]] : $text];
    if ($provider==='cheaper' && StemStudioWorksheetModels::$active) {
        $payload=StemStudioWorksheetModels::payload($model,$instruction,$text,$blocks,$schema,$pairedLabels);
        $reply=stemStudioAiRequest($provider,'/chat/completions',$payload,150);
        if (($reply['choices'][0]['finish_reason']??'')!=='stop') throw new RuntimeException('Incomplete worksheet response');
        $message=$reply['choices'][0]['message']['content']??'';
    } elseif ($provider === 'claude') {
        $payload = ['model' => $model, 'system' => $instruction,
            'max_tokens' => $task === 'draft' || ($task === 'hint' && $schema !== null) ? 8192 : 2048, 'messages' => [$userMessage]];
        if ($schema !== null) {
            $payload['output_config']['format'] = ['type' => 'json_schema', 'schema' => stemStudioClaudeSchema($schema)];
        }
        $reply = stemStudioAiRequest($provider, '/v1/messages', $payload, 70);
        $message = '';
        foreach ($reply['content'] ?? [] as $block) {
            if (($block['type'] ?? '') === 'text') {
                $message .= $block['text'];
            }
        }
    } elseif ($provider === 'openai') {
        // Reasoning tokens count against the completion limit, so each task gets room beyond its visible output.
        [$effort, $limit] = match ($task) {
            'hint' => ['low', 4096],
            'grade' => ['medium', 8192],
            default => ['medium', 16384],
        };
        $payload = ['model' => $model, 'reasoning_effort' => $effort, 'max_completion_tokens' => $limit,
            'messages' => [['role' => 'system', 'content' => $instruction], $userMessage]];
        if ($schema !== null && stemStudioOpenAiStrict($schema)) {
            $payload['response_format'] = ['type' => 'json_schema',
                'json_schema' => ['name' => $task . '_result', 'strict' => true, 'schema' => $schema]];
        } else {
            $payload['response_format'] = ['type' => 'json_object'];
            $payload['messages'][0]['content'] .= "\n\nRespond with a single JSON object.";
        }
        $reply = stemStudioAiRequest($provider, '/chat/completions', $payload, 90);
        $choice = $reply['choices'][0] ?? [];
        if (($choice['finish_reason'] ?? '') === 'length' || !empty($choice['message']['refusal'])) {
            throw new RuntimeException(_('The AI model did not finish its answer. Try again.'));
        }
        $message = (string)($choice['message']['content'] ?? '');
    } else {
        $payload = ['model' => $model, 'stream' => false, 'think' => false, 'options' => ['temperature' => 0.15],
            'messages' => [['role' => 'system', 'content' => $instruction], $userMessage]];
        if (!preg_match('/(?:[:\-]cloud)$/i', $model)) {
            $payload['format'] = $schema ?? 'json';
        }
        $reply = stemStudioAiRequest($provider, '/api/chat', $payload, 70);
        $message = $reply['message']['content'] ?? '';
    }
    $message = preg_replace('/^\x60\x60\x60(?:json)?\s*|\s*\x60\x60\x60$/i', '', trim($message));
    $decoded = json_decode($message, true, 32);
    if ($decoded===null && $provider==='cheaper' && StemStudioWorksheetModels::$active &&
        class_exists(StemStudioGuideReview::class,false)) {
        $decoded=StemStudioGuideReview::completeRows($instruction,$content,$message);
    }
    if (!is_array($decoded) || array_is_list($decoded)) {
        throw new StemStudioBadReply(_('The AI model returned an invalid result. Try again.'));
    }
    return $decoded;
}
