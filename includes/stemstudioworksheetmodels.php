<?php
// The model answered, but not with the JSON object asked for.
class StemStudioBadReply extends RuntimeException {}

// Shared by parallel groups only for the lifetime of one conversion.
final class StemStudioImportBudget {
    public int $writers=12;
    public int $checks=32;
    public ?float $deadline=null;
    public bool $stopped=false;
    // Only confirmed pages from this conversion. A question and its
    // illustration can be on different sheets of the selected document.
    public array $figurePages=[];
    // Oversized label sets need their pre-split count, boxes and scan
    // identity. These never come from a draft, retry or saved receipt.
    public array $labelSets=[];
}

// Worksheet-only override. Never apply this route to grading or student hints.
final class StemStudioWorksheetModels {
    const DRAFT='deepseek-v4.1-flash-1214';
    const VISION='gpt-6.1-terra';
    const SONNET='claude-sonnet-5.5';
    public static int $reviewsLeft=0;
    public static ?StemStudioImportBudget $importBudget=null;

    public static function stopOnThrottle(Throwable $error): bool {
        if (!$error instanceof StemStudioModelRetry || !$error->throttled) return false;
        if (self::$importBudget) self::$importBudget->stopped=true;
        return true;
    }

    public static function canReview(): bool {
        return self::$active && self::$reviewsLeft>0 && !empty(self::models()['review']);
    }

    public static function takeReview(): void {
        if (!self::canReview()) throw new RuntimeException('Worksheet review unavailable');
        self::$reviewsLeft--;
    }
    public static bool $active=false;

    public static function vision(): string {
        global $CFG;
        $id=$CFG['GEN']['stem_worksheet_vision']??self::VISION;
        if (!in_array($id,[self::VISION,'qwen3.8-omni-flash','qwen3.5-flash'],true)) throw new RuntimeException('Unsupported worksheet vision model');
        return $id;
    }

    // The worksheet 'hint' slot holds the vision model. Keep existing
    // non-worksheet and explicitly configured alternative routes intact.
    public static function terraPrimary(): bool {
        global $CFG;
        return self::$active && self::enabled() && self::vision()===self::VISION
            && ($CFG['GEN']['stem_worksheet_terra_primary']??true)===true;
    }

    public static function writer(): string {
        return self::terraPrimary()?'hint':'draft';
    }

    public static function blindSolver(): string {
        return self::terraPrimary()?'draft':'hint';
    }

    public static function enabled(): bool {
        global $CFG;
        return !empty($CFG['GEN']['stem_worksheet_cheaper_key_file']) || self::relay();
    }

    private static function relay(): bool {
        return PHP_SAPI==='cli' && defined('STUDIO_TEST_RELAY') && STUDIO_TEST_RELAY===true;
    }

    public static function base(): string {
        global $CFG;
        if (!self::relay() && !empty($CFG['GEN']['stem_worksheet_gateway'])) return 'http://worksheet-router:8080/v1';
        if (!self::relay()) return 'https://api.cheaperinference.com/v1';
        $port=filter_var(getenv('STUDIO_RELAY_PORT'),FILTER_VALIDATE_INT);
        if (!$port || $port<1024 || $port>65535) throw new RuntimeException('Invalid test relay');
        return "http://127.0.0.1:$port/v1";
    }

    public static function key(): string {
        global $CFG;
        if (self::relay()) return (string)getenv('STUDIO_RELAY_TOKEN');
        $path=$CFG['GEN']['stem_worksheet_cheaper_key_file']??'';
        if (!$path || !is_file($path) || !is_readable($path)) return '';
        $key=trim((string)file_get_contents($path,false,null,0,1025));
        return preg_match('/^[!-~]{1,1024}$/D',$key) ? $key : '';
    }

    public static function models(): array {
        if (!self::enabled()) return stemStudioModelSettings()['document'];
        global $CFG;
        $review=($CFG['GEN']['stem_worksheet_sonnet']??false)===true
            ? ['review'=>['provider'=>'cheaper','model'=>self::SONNET]] : [];
        if (!empty($CFG['GEN']['stem_worksheet_gateway'])) {
            $review=['review'=>['provider'=>'cheaper','model'=>'gpt-6.2-sol']];
        }
        return $review+['draft'=>['provider'=>'cheaper','model'=>self::DRAFT],
            'hint'=>['provider'=>'cheaper','model'=>self::vision()]];
    }

    public static function ready(): bool {
        return self::enabled() ? self::key()!=='' : stemStudioModelReady();
    }

    public static function independent(array $models): bool {
        if ($models['draft']['provider']==='cheaper') return self::$active && $models===self::models();
        return $models['hint']['provider']==='claude' && $models['draft']['provider']==='claude'
            && $models['hint']['model']!==$models['draft']['model'];
    }

    public static function payload(string $model,string $instruction,string $text,array $blocks,?array $schema,
        bool $pairedLabels=false): array {
        $parts=[];
        foreach ($blocks as $block) {
            if ($block['type']==='text') $parts[]=$block;
            elseif ($block['type']==='image' && ($block['source']['media_type']??'')==='image/png') {
                $parts[]=['type'=>'image_url','image_url'=>['url'=>'data:image/png;base64,'.$block['source']['data']]];
            } else throw new InvalidArgumentException('Unsupported worksheet attachment');
        }
        $parts[]=['type'=>'text','text'=>$text];
        if ($schema) $instruction.="\nReturn JSON matching ".json_encode($schema,JSON_THROW_ON_ERROR);
        // Both halves of a large diagram must fit in one complete answer,
        // including evidence for each endpoint. Only the paired read and
        // page audit use the additional output allowance.
        $paired=$pairedLabels && $model===self::DRAFT;
        $options=$paired?['reasoning'=>['effort'=>'low']]:
            (in_array($model,[self::VISION,'gpt-6.2-sol'],true)?['reasoning_effort'=>'high']:[]);
        return $options+['model'=>$model,'max_tokens'=>$paired?16384:8192,'stream'=>false,'zdr'=>false,'min_discount_percent'=>0,
            'response_format'=>['type'=>'json_object'],'messages'=>[['role'=>'system','content'=>$instruction],
                ['role'=>'user','content'=>$parts]]];
    }
}
