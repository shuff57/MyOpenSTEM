<?php

function stemStudioArrowDrawing(string $text): bool {
    return mb_strlen($text)<=900 &&
        preg_match('/\b(?:fill in|add|draw|complete)\h+(?:the\h+)?(?:missing\h+)?arrows\h+on\h+'.
            '(?:this|the)\h+(?:food web|diagram|figure)[.]\s*(?:One has been added for you[.])?$/iuD',trim($text)) &&
        !preg_match('/[?]|\b(?:not|don\x27t|optional|choose|why|explain|give|name|identify|label|write|list|calculate|describe|compare|state)\b/iu',$text);
}

// A stand-alone labeling and flow exercise can be answered on a
// student's own diagram. A supplied drawing, numbered labels, a request
// for prose or a reference to another page would require a different plan.
function stemStudioFlowDrawing(string $text): bool {
    return (bool)preg_match('/^Label (?:all |the )?parts of the (\pL{2,24}) and (?:be able to )?'.
        'trace the flow of \pL{2,24} through (?:it|the \1)\.?$/iuD',trim(preg_replace('/\s+/u',' ',$text)));
}

// Plan from the printed response type *and* the student's task. Keep a
// scored graph, a request to read a diagram and all existing teacher edits
// intact. Run only at the end of a fresh conversion, after field recovery.
// A drawing prompt may be shortened to a caption when the complete
// instructions appear above all the parts of a ray-diagram question.
function stemStudioRayDrawing(string $text): bool {
    return (bool)preg_match('/^(?:\(?[a-z][.)]\h+)?(?:ray diagram:\h*|(?:draw|sketch) a ray diagram (?:for each )?to )'.
        'locate the image[.]?$/iuD',trim($text));
}

function stemStudioMovementDrawing(string $text): bool {
    return (bool)preg_match('/^Draw the arrow for net water movement in the (?:left|right) box on the cell membrane\.$/iuD',$text);
}

function stemStudioStudentDrawing(string $text): bool {
    $text=trim($text);
    if (stemStudioMovementDrawing($text)) return true;
    if (preg_match('/\b(?:do not|don[’\x27]t|optional|instead of|without|choose|either)\b/iu',$text)) return false;
    // Each element can have three separate response areas. Only the
    // orbital boxes with spin arrows need a drawing surface.
    if (preg_match('/^(?:[a-z][.)]\h+[a-z]{3,18}:\h+)?orbital notation with arrows\.?$/iuD',$text)) return true;
    if (stemStudioArrowDrawing($text)) return true;
    if (stemStudioRayDrawing($text)) return true;
    if (stemStudioVectorDrawing($text)) return true;
    if (stemStudioFlowDrawing($text)) return true;
    if (!preg_match('/(?:^|\R|[.!?]\s+)(?:\(?[a-z0-9]+[.)]\h+)?(?:draw|sketch|plot|construct|graph)\b/iu',$text)) return false;
    // A single set of force directions may be followed by a description
    // of the situation. Keep a separate writing task available if present.
    if (mb_strlen($text)<=600 &&
        preg_match('/(?:^|\R|[.!?]\s+)(?:draw|sketch)\s+(?:and\s+label\s+)?(?:all\s+)?(?:the\s+)?(?:forces\b|(?:a\s+)?free[ -]body diagram\b)/iu',$text) &&
        !preg_match('/[?]|\b(?:state|show work|explain|describe|give|discuss|why|equations?|calculate|list|justify|prove|'.
            'write|or|identify|find|solve|determine|compute|compare|what|how|predict|name|evaluate|derive)\b/iu',$text))
        return true;
    // Check the final instruction, not a heading shared with the rest
    // of a page. A request for prose needs a separate text field.
    $task=preg_replace('/^.*(?:\R|[.!?]\s+)(?=(?:\(?[a-z0-9]+[.)]\h+)?(?:draw|sketch|plot|construct|graph)\b)/isu','',$text);
    $before=substr($text,0,strlen($text)-strlen($task));
    // A repeated instruction in the header can refer to a separate
    // table. Otherwise an earlier writing task still needs an answer.
    if (preg_match('/\b(?:explain|describe|discuss|why|calculate|justify|prove|write|identify|find|solve|state)\b/i',$before) &&
        !(preg_match('/(?:^|\R)Given\b[^\r\n]*[.?!]\s*$/iuD',$before) &&
          str_contains(mb_strtolower($before),mb_strtolower(rtrim($task,'.'))))) return false;
    if (preg_match('/\b(?:explain|describe|discuss|why|equations?|calculate|justify|prove|then|write|or|identify|find|'.
        'measure|determine|compute|solve|state|report|give|evaluate|compare)\b/i',$task))
        return false;
    return (bool)preg_match('/^(?:\(?[a-z0-9]+[.)]\h+)?(?:draw|sketch|plot|construct|graph)\b[^.!?]{0,270}'.
        '\b(?:diagrams?|pictures?|curves?|figures?|graphs?|plots?|points?|axes|lines?|vectors?|shapes?|models?|cells?|triangles?|rectangles?|circles?|cross[ -]sections?)\b[^.!?]*\.?$/iuD',$task);
}

// One printed field can explicitly ask for a free-body diagram *and*
// equations. Never turn the only place to enter the equations into a
// drawing board. Split only if both original references can be preserved.
function stemStudioFreeBodyParts(array $part): ?array {
    if (!preg_match('/^Free[ -]body diagrams? and (?:Newton[’\x27]s second law )?equations? for each mass'.
        '(?: \(m[1₁] and m[2₂]\))?\.?$/iuD',trim($part['prompt'])) ||
        (!is_int($part['points']??null) && !is_float($part['points']??null))) return null;
    $credit=100*$part['points'];
    if (!is_finite($credit) || $credit<2 || $credit>999800 || abs($credit-round($credit))>1e-7) return null;
    $paragraphs=preg_split('/\R\h*\R/u',trim($part['referenceKey']));
    foreach ($paragraphs as $j=>$line) {
        if (!$j || !preg_match('/^(?:Take\b|Positive\b|Equations?\b|For m[1₁]\b|m[1₁]\h*:)/iu',$line)) continue;
        $drawing=implode("\n\n",array_slice($paragraphs,0,$j));
        $working=implode("\n\n",array_slice($paragraphs,$j));
        if (!preg_match('/[↑↓←→]/u',$drawing) || !preg_match('/\bT\b/',$drawing) ||
            !preg_match('/m[1₁]/u',$working) || !preg_match('/m[2₂]/u',$working) ||
            substr_count($working,'=')<2 || !preg_match('/\bT\b/',$working)) continue;
        $left=intdiv((int)round($credit)+1,2);
        return [
            ['type'=>'essay','points'=>$left/100,'prompt'=>_('Draw and label a free-body diagram for each mass.'),
                'referenceKey'=>$drawing,'sketch'=>['mode'=>'freehand']],
            ['type'=>'essay','points'=>((int)round($credit)-$left)/100,
                'prompt'=>_('Write Newton’s second law equation for each mass.'),'referenceKey'=>$working]
        ];
    }
    return null;
}

function stemStudioVectorDrawing(string $text): bool {
    return mb_strlen($text)<=500 && preg_match('/\b(?:redraw|draw|sketch|copy)\b/iu',$text) &&
        preg_match('/\b(?:vectors?|resultant)\b/iu',$text) && preg_match('/\bgrid\b/iu',$text) &&
        !preg_match('/[?]|\b(?:not|don\x27t|optional|or|explain|why|write|give|calculate|measure|find|compute|'.
            'determine|report|state|solve|justify|describe)\b/iu',$text);
}

// Use only the original PNG already displayed by this question. Keep
// reference diagrams separate unless the task asks for the printed axes.
function stemStudioSketchSheet(array $q,int $i): ?string {
    $part=$q['parts'][$i]??($i===0?$q:[]);
    $layout=$q['responseLayout']??[];
    $id=$q['diagram']['id']??null;
    if (($part['sketch']['mode']??'')!=='freehand' || ($q['worksheetImport']??null)!==true ||
        ($layout['fields'][$i]['kind']??null)!=='drawing' || ($layout['owner']??null)!==0 ||
        !is_array($layout['figureBox']??null) || count($layout['figureBox'])!==4 ||
        isset($q['diagram']['source']) || isset($q['diagram']['originalCrop']) ||
        !is_string($id) || !preg_match('/^studio-[a-f0-9]{64}$/D',$id) || ($layout['cropId']??$id)!==$id ||
        !is_string($task=$part['prompt']??null) || !stemStudioStudentDrawing($task))
        return null;
    if (stemStudioRayDrawing($task)) return 'rays-'.$id;
    if (stemStudioArrowDrawing($task) || stemStudioVectorDrawing($task)) return 'pen-'.$id;
    // A blank polar grid or a labeled arrow box can be supplied as the
    // work surface. A changed or unrelated picture must not follow it.
    if (($layout['cropId']??null)===$id && ($spaces=stemStudioResponseSpaces($q))!==null) {
        if (stemStudioMovementDrawing($task) && isset($spaces[$i+1]) &&
            preg_match('/\bdraw arrows in the boxes for net water movement\b/i',$q['prompt'])) return 'pen-'.$id;
        if (!$spaces && $i===count($layout['fields'])-1 &&
            preg_match('/^(?:Sketch|Draw) the graph\.?$/iuD',trim($task)) &&
            preg_match('/\bpolar (?:graph|equation)\b.*\br²?\h*=.+θ.+[≤<]/isu',$q['prompt'])) return 'pen-'.$id;
    }
    if (!preg_match('/\b(draw|sketch|plot)\b[^.!?]{0,180}\b(?:on|using)\s+(?:the |these |provided |given |blank )*(?:axes|graph|grid)\b/iu',$task,$m))
        return null;
    $points=strtolower($m[1])==='plot' && !preg_match('/\b(?:curve|connect|join|line)\b/i',$task);
    return ($points?'points-':'pen-').$id;
}

// A page reread can separate the table, the plot and the explanation but
// describe every answer as a blank. Only attach a board to a newly split,
// dedicated plot field. Require the printed task, its numbered caption and
// a keyed set of coordinates to agree. The guide still needs page review.
function stemStudioSpacePlot(array &$card,string $original): void {
    if (($card['type']??null)!=='multipart' || ($card['sourceWarning']??null)!==stemStudioSpaceNotice() ||
        !empty($card['approved']) || !empty($card['verified']) || !empty($card['answerVerified']) ||
        array_intersect(array_keys($card),['answerSeal','answerCheck','sourceCheck','responseLayout','diagram']) ||
        !($fields=stemStudioGuideFields($card)) || array_diff(array_column($fields,'format'),['essay']) ||
        !preg_match('/ · ([1-9]\d{0,2})[.)]?$/uD',$card['title'],$number)) return;
    // The second read may omit a common heading and its instructions.
    // Require the same task at the end of the original and keep both.
    $normal=static fn($s)=>trim(preg_replace('/\s+/u',' ',$s));
    $prompt=$normal($original);
    $reread=$normal($card['prompt']);
    if (!str_ends_with($prompt,$reread) || stemStudioParentBlank(['prompt'=>$original]+$card) ||
        preg_match('/\b(?:optional|either|instead|do not|don[’\x27]t|provided|given axes|on the grid)\b/iu',$prompt) ||
        preg_match_all('/(?:^|[.?!] )(?:draw|sketch|plot|graph|construct)\b/iu',$prompt)!==1 ||
        !preg_match('/(?:^|[.?!] )(Plot (?:and label )?(?:the|these|your) points on (?:a set of |the )?'.
            '(?:coordinate |labeled )?axes(?: and label (?:them|the points|both axes))?\.)(?: |$)/iu',$reread,$task)) return;
    $slot=null;
    foreach ($card['parts'] as $i=>$part) {
        if (array_diff(array_keys($part),['type','points','prompt','referenceKey'])) return;
        if (!preg_match('/^Question '.$number[1].': (?:the )?(?:plotted and labeled )?graph of (?:the )?'.
            '(?:plotted and labeled |both [\pL’\x27-]+ )?points(?: on labeled axes)? ___$/iuD',$part['prompt'])) {
            if (preg_match('/\b(?:graph of|plot(?:ted)?|sketch|draw)\b/iu',$part['prompt'])) return;
            continue;
        }
        if ($slot!==null || preg_match_all('/\(\h*[+\x{2212}-]?\d+(?:\.\d+)?\h*,\h*[+\x{2212}-]?\d+(?:\.\d+)?\h*\)/u',
            $part['referenceKey'])<2) return;
        $slot=$i;
    }
    if ($slot===null) return;
    $preview=$card;
    $preview['prompt']=$original;
    $plan=array_fill(0,count($fields),['kind'=>'written','box'=>[]]);
    // Keep individual numeric table entries distinct from explanations.
    // Their references and manual essay grading stay unchanged.
    foreach ($card['parts'] as $i=>$part) {
        if (preg_match('/\btable entry\b/iu',$part['prompt']) &&
            (stemStudioExactDecimal($part['referenceKey'])!==null ||
             preg_match('/^[+−-]?[1-9]\d{0,2}(?:,\d{3})+(?:\.\d+)?$/uD',$part['referenceKey'])))
            $plan[$i]['kind']='value';
    }
    $plan[$slot]['kind']='drawing';
    $preview['responseLayout']=['owner'=>0,'figureBox'=>[],'fields'=>$plan];
    $preview['parts'][$slot]['prompt']=$task[1];
    // Coordinates alone do not express a shared requirement to choose a
    // scale. Keep the printed criterion with the private drawing guide,
    // without prescribing one scale when several could be appropriate.
    if (!preg_match('/\bscal(?:e[ds]?|ing)\b/iu',$preview['parts'][$slot]['referenceKey']) &&
        preg_match('/(?:^|[.?!] )((?:On graphs?, |For each graph, )?(?:choose|use) '.
            '(?:a|an appropriate|a suitable) scale and label (?:the|both) axes\.)(?: |$)/iu',$prompt,$scale))
        $preview['parts'][$slot]['referenceKey'].="\n".$scale[1];
    stemStudioFreshDrawingResponses($preview);
    if (isset($preview['parts'][$slot]['sketch']) && stemStudioGuideFields($preview)) $card=$preview;
}

// Some transcriptions already contain separate parts for the probability
// tree and the calculation, but no page boxes. Only the first part asks
// for a drawing. Give it a blank board before independent verification.
function stemStudioTreeResponses(array &$q): void {
    if (($q['worksheetImport']??null)!==true || ($q['type']??null)!=='multipart' ||
        !empty($q['sourceWarning']) || !empty($q['verified']) || !empty($q['approved']) ||
        !empty($q['answerVerified']) || !is_array($q['parts']??null) || !array_is_list($q['parts']) ||
        count($q['parts'])!==2 || array_column($q['parts'],'type')!==['essay','essay'] ||
        array_intersect(array_keys($q),['responseLayout','sourceCheck','answerSeal','answerCheck','diagram',
            'qid','variants','bestOf','rubric','pin','figure','tableCells','missingImage','sourcePointsReview']) ||
        !preg_match('/\bprobability\b/i',$q['prompt']??'') ||
        preg_match('/\b(?:do not|optional|instead of|choose|either)\b/i',$q['prompt']) ||
        !preg_match('/^(?:\(a\)\h+)?(?:Draw|Sketch) a (?:probability )?tree diagram '.
            '(?:for|to show) this information\.?$/iuD',trim($q['parts'][0]['prompt']??'')) ||
        !preg_match('/^(?:\(b\)\h+)?(?:Find|Calculate|Work out) the probability\b/iu',$q['parts'][1]['prompt']??''))
        return;
    foreach ($q['parts'] as $p)
        if (!stemStudioFieldAnswer($p['referenceKey']??null) ||
            array_diff(array_keys($p),['points','prompt','type','referenceKey'])) return;
    $preview=json_decode(json_encode($q,JSON_THROW_ON_ERROR),true,80,JSON_THROW_ON_ERROR);
    $preview['responseLayout']=['owner'=>0,'figureBox'=>[],
        'fields'=>[['kind'=>'drawing','box'=>[]],['kind'=>'written','box'=>[]]]];
    stemStudioFreshDrawingResponses($preview);
    if (isset($preview['parts'][0]['sketch']) && stemStudioGuideFields($preview)) $q=$preview;
}

function stemStudioFreshDrawingResponses(array &$q): void {
    if (($q['worksheetImport']??false)!==true || !empty($q['verified']) || !empty($q['answerVerified']) ||
        !empty($q['approved']) || !in_array($q['type']??null,['essay','multipart'],true) ||
        array_intersect(array_keys($q),['qid','variants','bestOf','sketch','rubric','pin','answerSeal','answerCheck',
            'compileHold','missingImage','sourcePointsReview','figure','lineGraph','scatterGraph','linearRegions']) ||
        !empty($q['sourceCheck']['panelReview']) || ($q['responseLayout']['owner']??null)!==0) return;
    $multi=$q['type']==='multipart';
    $parts=$multi?($q['parts']??null):[$q];
    $fields=$q['responseLayout']['fields']??null;
    if (!is_array($fields) || !array_is_list($fields) || !is_array($parts) || !array_is_list($parts) ||
        count($fields)!==count($parts)) return;
    $next=$q;
    foreach (array_reverse($fields,true) as $i=>$field) {
        $p=$parts[$i];
        if (($field['kind']??null)!=='drawing' || ($p['type']??null)!=='essay' ||
            !is_string($p['prompt']??null) || !is_string($p['referenceKey']??null) ||
            trim($p['referenceKey'])==='' || ($multi &&
                array_diff(array_keys($p),['points','prompt','type','referenceKey']))) continue;
        if (stemStudioStudentDrawing($p['prompt'])) {
            if ($multi) $next['parts'][$i]['sketch']=['mode'=>'freehand'];
            else $next['sketch']=['mode'=>'freehand'];
        } elseif ($multi && count($next['parts'])<12 && ($field['box']??null)===[] &&
            ($split=stemStudioFreeBodyParts($p))) {
            array_splice($next['parts'],$i,1,$split);
            array_splice($next['responseLayout']['fields'],$i+1,0,[['kind'=>'written','box'=>[]]]);
        }
    }
    if ($next!==$q && stemStudioImportCompileError($next)===null) $q=$next;
}
