<?php
// A runtime rejection is evidence about an attempt, never proof that a
// particular capability is absent from the entire catalog.
function stemStudioFigureReasons(): array {
    return [
        'axes'=>_('Manual scatterplot ignores the supplied text range. Check numeric axis settings.'),
        'attachment'=>_('Expected figure not attached'),
        'reference'=>_('Prompt refers to a figure with no image'),
        'scope'=>_('Source crop or question ownership unclear'),
        'spring'=>_('Incomplete spring comparison. Check both length labels, unloaded caption and weight.'),
        'mismatch'=>_('Drawing failed source comparison'),
        'text'=>_('Drawing contains question text'),
        'unknown'=>_('Requested generator not registered'),
        'declined'=>_('Model declined the redraw'),
        'provider'=>_('Generation or provider error'),
        'timeout'=>_('Redraw timed out'),
        'review'=>_('Redraw could not be verified'),
        'crop'=>_('Only the original crop is available'),
        'choice'=>_('Illustrated choice requires rebuilding'),
    ];
}

// Suggest the next investigation. A missing generator ID can also be a
// mistaken selection, so only an explicit reviewer can confirm a gap.
function stemStudioFigureTriage(string $reason): string {
    return match ($reason) {
        'axes','spring','text','mismatch'=>_('Check the selected generator and its settings against the source.'),
        'unknown','declined','crop','choice'=>_('Check for a suitable template or missing controls across all three libraries.'),
        'provider','timeout'=>_('Check the inference service and render logs before changing templates.'),
        default=>_('Confirm the source region and legibility before redrawing.'),
    };
}

function stemStudioFigureDecisions(): array {
    return ['open'=>_('Needs review'), 'conversion'=>_('Conversion mistake'),
        'template'=>_('Template limitation'), 'gap'=>_('Confirmed catalog gap'),
        'source'=>_('Source problem'), 'other'=>_('Other or resolved')];
}

function stemStudioFigureFailure(array $run): string {
    $failure = $run['failure']??[];
    if (($run['spec']['id']??null)==='spring' &&
        ($run['spec']['params']['picture']??null)==='Before and after' &&
        ($run['error']??null)==='Check the original spring measurements and labels.') return 'spring';
    if (($failure['generator_registered']??null)===false) return 'unknown';
    return match ($failure['kind']??'') {
        'comparison_rejected','source_contract_conflict'=>'mismatch',
        'source_scope_unconfirmed','source_read_uncertain','source_image_error','source_description_invalid'=>'scope',
        'added_question_text'=>'text',
        'model_declined'=>'declined',
        'timeout'=>'timeout',
        'provider_output_truncated','storage_error','tool_protocol_error','generation_error',
        'source_read_failed','source_read_request_failed'=>'provider',
        default=>'review',
    };
}

function stemStudioInactiveAxes(array $spec): bool {
    $params = $spec['params']??[];
    if (($spec['id']??'')!=='scatterplot' || ($params['axes_mode']??'')!=='Manual') return false;
    foreach (['x','y'] as $axis) {
        foreach (['_from'=>'min','_to'=>'max','_count_by'=>'step'] as $text=>$numeric) {
            $value = trim((string)($params[$axis.$text]??''));
            if ($value!=='' && (!isset($params[$axis.$numeric]) || !is_numeric($value) ||
                (float)$value !== (float)$params[$axis.$numeric])) return true;
        }
    }
    return false;
}

// Persist only enumerated reasons, numeric positions, and known public
// generator IDs. Never store the model's explanations, prompts, images or keys.
function stemStudioFigureIssues(array $trace, ?string $workspace=null): array {
    static $catalog;
    $issues = [];
    foreach ($trace['pages']??[] as $page) {
        $number = (int)$page['page'];
        $sources = [];
        foreach ($page['items']??[] as $item) {
            if (isset($item['question_index'])) $sources[$item['question_index']] = $item;
            elseif (($item['status']??'')!=='merged_into_previous_page' &&
                (!empty($item['figure_source']) || ($item['figure']??'none')!=='none')) {
                $issues[] = ['page'=>$number,'item'=>1+(int)$item['index'],'choice'=>0,
                    'reason'=>'attachment','generator'=>'','result'=>'none'];
            }
        }
        $runs = [];
        foreach ($page['figure_runs']??[] as $run) {
            $runs[$run['question_index']][] = $run;
        }
        foreach ($page['questions']??[] as $index=>$question) {
            $source = $sources[$index]??[];
            $base = ['page'=>$number,'item'=>1+(int)($source['index']??$index)];
            $image = !empty($question['image']['file']);
            $missing = false;
            if ($image && $workspace!==null) {
                $path = realpath($workspace.'/'.$question['image']['file']);
                $missing = !$path || !str_starts_with($path,$workspace.'/media/') || !is_file($path);
                $image = !$missing;
            }
            $result = !$image ? 'none' : (!empty($question['figure']) ? 'editable' : 'crop');
            $reason = null;
            $generator = $question['figure']['id']??null;
            $choices = [];
            foreach ($runs[$index]??[] as $run) {
                if (isset($run['choice'])) {
                    $part = isset($run['choice']['part']) ? 1+(int)$run['choice']['part'] : 0;
                    $choices[$part][(int)$run['choice']['choice']] = true;
                    continue;
                }
                $generator = $run['spec']['id']??$run['failure']['generator']??$generator;
                if (empty($run['accepted'])) $reason = stemStudioFigureFailure($run);
                elseif (!$image) $reason = 'attachment';
            }
            $parts = $question['kind']['Multipart']['parts']??[-1=>$question];
            foreach ($parts as $part=>$child) {
                foreach ($child['kind']['Mc']['answers']??[] as $i=>$choice) {
                    if (!empty($choice['image'])) $choices[$part+1][$i] = true;
                }
            }
            foreach ($choices as $part=>$options) {
                foreach ($options as $i=>$_) {
                    $issues[] = $base+['part'=>$part,'choice'=>$i+1,'reason'=>'choice','generator'=>'','result'=>'none'];
                }
            }
            if ($missing) $reason = 'attachment';
            if (!$reason) {
                $flag = $source['figure']??'none';
                if (in_array($flag,['unsupported_needs_review','attached_needs_review'],true) || !empty($source['figure_review']) ||
                    in_array($source['status']??'',['saved_figure_box_unresolved','saved_figure_ownership_unresolved'],true)) {
                    $reason = 'scope';
                } elseif (($source['status']??'')==='saved_part_picture_missing' ||
                    (!$image && ($flag!=='none' || !empty($source['figure_source']) || !empty($question['figure'])))) {
                    $reason = 'attachment';
                } elseif ($result==='editable' && stemStudioInactiveAxes($question['figure'])) {
                    $reason = 'axes';
                } elseif ($result==='crop') {
                    $reason = 'crop';
                } elseif (!$image && !$choices && preg_match('/\b(?:diagram|graph|picture|figure|illustration) (?:above|below|shown|at (?:the )?(?:left|right))\b/i',$question['stem']??'')) {
                    $reason = 'reference';
                }
            }
            if (!$reason) continue;
            $catalog ??= json_decode(file_get_contents(__DIR__.'/../img/studio/catalog.json'),true)['figures']??[];
            $id = is_string($generator) && isset($catalog[$generator]) ? $generator : '';
            $issues[] = $base+['choice'=>0,'reason'=>$reason,'generator'=>$id,'result'=>$result];
        }
    }
    return $issues;
}

function stemStudioLogFigureIssues(StemStudioUsage $meter, array $trace, ?string $workspace=null): void {
    try {
        $issues = stemStudioFigureIssues($trace,$workspace);
    } catch (Throwable $exception) {
        error_log('Could not interpret worksheet figure review metadata.');
        return;
    }
    if (!$issues) return;
    $dir = dirname($meter->path).'/figure-reviews';
    $path = $dir.'/'.basename($meter->path,'.jsonl').'.json';
    if ((!is_dir($dir) && !@mkdir($dir,0700) && !is_dir($dir)) ||
        @file_put_contents($path,json_encode($issues,JSON_THROW_ON_ERROR),LOCK_EX)===false) {
        // A diagnostics write must not discard a paid import.
        error_log('Could not save worksheet figure review metadata.');
    }
}

function stemStudioReadFigureIssues(string $file): array {
    $stream = @fopen($file,'rb');
    if (!$stream) return [];
    try {
        if (!flock($stream,LOCK_SH)) return [];
        $issues = json_decode(stream_get_contents($stream),true);
        return is_array($issues) ? $issues : [];
    } finally {
        fclose($stream);
    }
}

function stemStudioFigureReviewId(string $id): bool {
    return preg_match('/^[0-9]{8}-[0-9]{6}-[a-f0-9]{24}$/D',$id)===1;
}

function stemStudioClassifyFigure(string $root,string $id,int $index,string $decision): bool {
    if (!stemStudioFigureReviewId($id) ||
        !isset(stemStudioFigureDecisions()[$decision]) || $index<0) return false;
    $file = $root.'/figure-reviews/'.$id.'.json';
    $stream = @fopen($file,'r+b');
    if (!$stream) return false;
    try {
        if (!flock($stream,LOCK_EX)) return false;
        $rows = json_decode(stream_get_contents($stream),true);
        if (!isset($rows[$index]['reason'])) return false;
        $rows[$index]['decision'] = $decision;
        $encoded = json_encode($rows,JSON_THROW_ON_ERROR);
        return rewind($stream) && fwrite($stream,$encoded)===strlen($encoded) && ftruncate($stream,strlen($encoded));
    } finally {
        fclose($stream);
    }
}
