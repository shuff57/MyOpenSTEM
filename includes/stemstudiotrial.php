<?php
require_once __DIR__.'/stemstudio.php';
require_once __DIR__.'/stemstudioauthor.php';
require_once __DIR__.'/../assess2/AssessStandalone.php';
// As with the engine itself, register these native macros once on this
// endpoint. A trial may then restore its request state between attempts.
loadlibrary('figurepoints,figureline,figuregrid,figuretriangle,figuretarget,plantcell,figureviews,stemstudioquantity,units');

// The only permitted inputs are the answer boxes the native engine built for
// this question. A checkbox group travels as a dense list of selected values.
// The scoring engine expects the displayed index as both key and value.
function stemStudioTrialInput(array $responses,array $types,array $choices): array {
    $invalid=_('Use the answer fields in the current preview. Reopen the preview if the question changed.');
    $size=static function($map,int $limit) use($invalid): int {
        if (!is_array($map) || !array_is_list($map) || count($map)<2 || count($map)>$limit)
            throw new InvalidArgumentException($invalid);
        sort($map);
        if ($map!==range(0,count($map)-1)) throw new InvalidArgumentException($invalid);
        return count($map);
    };
    $fields=[];
    foreach ($types as $name=>$type) {
        $map=$choices[(int)substr($name,2)]??null;
        // One native matching score covers several selects. Their suffixes
        // are shuffled display positions, not the author's original slots.
        if ($type==='matching') {
            if (!is_array($map) || !array_is_list($map) || count($map)!==2 ||
                ($count=$size($map[0],4))!==$size($map[1],4))
                throw new InvalidArgumentException($invalid);
            for ($row=0;$row<$count;++$row) $fields["$name-$row"]=[$type,$count];
        } else {
            $fields[$name]=[$type,in_array($type,['choices','multans'],true)?$size($map,12):0];
        }
    }
    if (array_diff_key($responses,$fields)) throw new InvalidArgumentException($invalid);
    $post=[];
    $bytes=0;
    foreach ($fields as $name=>[$type,$options]) {
        $multi=$type==='multans';
        $value=array_key_exists($name,$responses)?$responses[$name]:($multi?[]:'');
        if ($multi) {
            if (!is_array($value) || !array_is_list($value) || count($value)>12)
                throw new InvalidArgumentException($invalid);
        } elseif (!is_string($value)) throw new InvalidArgumentException($invalid);
        foreach ($multi?$value:[$value] as $entry) {
            if (!is_string($entry) || !mb_check_encoding($entry,'UTF-8') || str_contains($entry,"\0"))
                throw new InvalidArgumentException($invalid);
            $bytes+=strlen($entry);
            if ($bytes>65536) throw new InvalidArgumentException(_('Use up to 64 KiB for all responses together.'));
            if ($type==='studiosketch') {
                if (strlen($entry)>STEM_STUDIO_SKETCH_BYTES) stemStudioSketchReject(1);
            } elseif (strlen($entry)>4000) throw new InvalidArgumentException(_('Use up to 4,000 bytes per written or numeric response.'));
        }
        if ($options) {
            // Preserve later rows when a browser omits an earlier select.
            // Reusing a choice in another row is a gradable student attempt.
            if ($type==='matching' && ($value==='' || $value==='-')) {
                $post[$name]='-';
                continue;
            }
            if ($type==='choices' && ($value==='' || $value==='NA')) continue;
            foreach ($multi?$value:[$value] as $index) {
                if (!preg_match('/^(?:0|[1-9]\d?)$/D',$index) ||
                    (int)$index>=$options || isset($post[$name][$index]))
                    throw new InvalidArgumentException($invalid);
                if ($multi) $post[$name][$index]=$index;
                else $post[$name]=$index;
            }
        } else {
            // Trial reads raw fields. Match the student's multiplication
            // signs only for expressions, after checking the original size.
            $post[$name]=$type==='numfunc'?str_replace(['×','✕'],'*',$value):$value;
        }
    }
    return $post;
}

// Run one private attempt against local state only, then put the request back.
function stemStudioTrialSandbox(string $failed,callable $attempt): array {
    $keys=['_POST','_SESSION','CFG','RND','stemStudioLiveScoring','inline_choicemap','capturechoices',
        'capturechoiceslivepoll','assess2-curq-iscorrect','questionmanualgrade','assessver','curqsetid',
        'inquestiondisplay','mqfillinparts','interpretcurvars','interpretcurarrvars','qgenbreak1','qgenbreak2',
        'useeqnhelper','showtips','useeditor','userfullname','userid','urlmode','filterdir','C','S','hl_Ids'];
    $saved=[];
    foreach ($keys as $name) if (array_key_exists($name,$GLOBALS)) $saved[$name]=$GLOBALS[$name];
    $level=ob_get_level();
    ob_start();
    try {
        $_POST=[];
        $_SESSION['choicemap']=[];
        $_SESSION['userprefs']=($_SESSION['userprefs']??[])+['graphdisp'=>1,'drawentry'=>1];
        $GLOBALS['RND']=clone $GLOBALS['RND'];
        unset($GLOBALS['inline_choicemap'],$GLOBALS['capturechoices'],$GLOBALS['questionmanualgrade']);
        $GLOBALS['stemStudioLiveScoring']=false;
        // No gradebook integrations, question-error logging or remote hooks.
        unset($GLOBALS['CFG']['hooks'],$GLOBALS['CFG']['logquestionerrors'],$GLOBALS['CFG']['newrelic_log_question_errors']);
        return $attempt();
    } catch (InvalidArgumentException $error) {
        throw $error;
    } catch (Throwable $error) {
        throw new InvalidArgumentException($failed,0,$error);
    } finally {
        while (ob_get_level()>$level) ob_end_clean();
        foreach ($keys as $name) {
            if (array_key_exists($name,$saved)) $GLOBALS[$name]=$saved[$name];
            else unset($GLOBALS[$name]);
        }
    }
}

// A trial is a private attempt at the first preview seed. Compile the draft
// locally and rebuild the choice maps every time. Never read supplied control
// code, stored student answers, a client-provided seed or a submitted score.
function stemStudioTrial(PDO $db,array $item,array $responses,bool $canGradeAxes): array {
    if (count($responses)>STEM_STUDIO_TABLE_MAX_CELLS)
        throw new InvalidArgumentException(_('Use the answer fields in the current preview.'));
    $pooled=array_key_exists('bestOf',$item);
    $basic=['number','string','numfunc','chemeqn','choices','multans','matching','essay'];
    $supported=[...$basic,'plot','multipart','table','figuregrid','figuretriangle','figuretarget','plantcell','figureviews'];
    $unsupported=_('Trial scoring is unavailable for this question type.');
    if (!in_array($item['type']??null,$supported,true)) throw new InvalidArgumentException($unsupported);
    if ($item['type']==='multipart') {
        $parts=$item['parts']??null;
        if (!is_array($parts) || !array_is_list($parts) || count($parts)>26)
            throw new InvalidArgumentException(_('Check the parts of this question.'));
        foreach ($parts as $part) {
            if (!is_array($part) || !in_array($part['type']??null,$basic,true)) throw new InvalidArgumentException($unsupported);
        }
    }
    $failed=_('The native scorer could not check this attempt. Check the question and reopen its preview.');
    return stemStudioTrialSandbox($failed,static function () use ($db,$item,$responses,$canGradeAxes,$basic,$pooled,$failed): array {
        $item=stemStudioPrivatePreviewItem($item);
        $question=stemStudioCompileQuestion($item,$canGradeAxes);
        stemStudioDraftRubricOverrides($item);
        // Remove only the compiler's per-cell and per-label opt-in. Suppressing
        // live calls alone would still allow an earlier cached verdict.
        $question['control']=preg_replace('/^\$stemmeaning\[\d+\] = .*$/m','',$question['control']);
        $seed=7;
        $preview=stemStudioRender($db,$question,$seed,true,false);
        $weights=$preview['weights']??null;
        if (!empty($preview['errors']) || !is_array($weights) || !array_is_list($weights) ||
            !$weights || count($weights)>STEM_STUDIO_TABLE_MAX_CELLS)
            throw new InvalidArgumentException($failed);
        // A compiler-validated best-of question has several numbered boxes
        // but one native conditional score. Never use the saved individual
        // points or infer a grade for any one of those boxes.
        if ($pooled && ($question['type']!=='conditional' || count($weights)!==1))
            throw new InvalidArgumentException($failed);
        foreach ($weights as $weight) {
            if (!is_numeric($weight) || !is_finite((float)$weight) || $weight<=0)
                throw new InvalidArgumentException($failed);
        }
        $types=[];
        $fields=$pooled?count($item['parts']):count($weights);
        for ($i=0;$i<$fields;++$i) {
            $box=($pooled || $question['type']==='multipart')?1000+$i:0;
            $type=$preview['jsparams'][$box]['qtype']??null;
            $part=$item['type']==='multipart'?$item['parts'][$i]:$item;
            // This one numeric mode takes the literal text only. Never
            // accept a second, client-evaluated value in a teacher trial.
            if ($type==='calculated' && ($item['type']==='number' || stemStudioExactRatioKey($item)) && $question['type']==='calculated' &&
                $box===0 && $fields===1 && ($preview['jsparams'][0]['calcformat']??'')==='fracordec,studioexact')
                $type='number';
            // Only a standalone Studio plot with the exact native grid,
            // snap and tool can use automatic drawing credit. Hand-marked
            // sketches still take the separate review path below.
            if ($type==='draw' && $question['type']==='draw' && $fields===1 && $box===0 &&
                ($plan=stemStudioRegionGradePlan($item))) {
                if (!stemStudioRegionResponse($responses['qn0']??'',$plan['half']))
                    throw new InvalidArgumentException(_('Finish each boundary and select a point on the side to shade.'));
                $type='studioplot';
            } elseif ($item['type']==='plot') {
                if ($type!=='draw' || $question['type']!=='draw' || $fields!==1 || $box!==0 ||
                    ($preview['jsparams'][0]['studioPlot']??null)!==($item['plotMode']??'dot'))
                    throw new InvalidArgumentException($failed);
                $type='studioplot';
            } elseif ($type==='draw' && isset($part['sketch']) && ($preview['jsparams'][$box]['studioSketch']??'')===$part['sketch']['mode']) {
                stemStudioSketchAnswer($responses['qn'.$box]??'',stemStudioSketchSpec($part['sketch']));
                $type='studiosketch';
            }
            if ($pooled ? $type!=='number' : !in_array($type,[...$basic,'studiosketch','studioplot'],true))
                throw new InvalidArgumentException($failed);
            $types['qn'.$box]=$type;
        }
        $groups=$pooled?['number']:array_values($types);
        $_POST=stemStudioTrialInput($responses,$types,$_SESSION['choicemap'][0]??[]);
        // The player folds X/Y to the declared lowercase symbols before
        // submission. Only these two form rules guarantee those variables.
        if ($question['type']==='numfunc' && isset($_POST['qn0']) &&
            (stemStudioCombinedTerms($item) || stemStudioSquareExpansion($item)===true)) {
            $_POST['qn0']=strtr($_POST['qn0'],'XY','xy');
        }
        $result=stemStudioStandalone($db,$question,$seed,true)->scoreQuestion(0);
        if (!empty($result['errors']) || count($groups)!==count($result['raw']??[]) ||
            array_map('floatval',$result['answeights']??[])!==array_map('floatval',$weights))
            throw new InvalidArgumentException($failed);
        $sum=array_sum($weights);
        $parts=[];
        foreach ($groups as $i=>$type) {
            $credit=$result['raw'][$i]??null;
            if ($type==='essay' || $type==='studiosketch') $credit=null;
            elseif (!is_numeric($credit) || !is_finite((float)$credit) || $credit<0 || $credit>1)
                throw new InvalidArgumentException($failed);
            else $credit=(float)$credit;
            // Table weights are shares. Ordinary multipart weights already
            // equal the teacher's points. Keep native credit precision.
            $points=$weights[$i]*$question['points']/$sum;
            $parts[]=['credit'=>$credit,'points'=>$points];
        }
        if ($item['type']==='plot' && isset($item['plotGrading'])) {
            $rule=StudioPlotGrading::fromControl($question['control']);
            if (!$rule) throw new InvalidArgumentException($failed);
            $detail=\IMathAS\assess2\questions\scorepart\DrawingScorePart::studioPlotResult($rule,$responses['qn0']??'');
            if (!$detail || (float)$detail['credit']!==$parts[0]['credit']) throw new InvalidArgumentException($failed);
            $parts[0]['plot']=$detail['plot'];
        }
        return ['parts'=>$parts];
    });
}
