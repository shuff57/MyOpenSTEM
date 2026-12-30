<?php
require_once __DIR__.'/stemstudioangleredraw.php';
require_once __DIR__.'/worksheetangletriangle.php';
require_once __DIR__.'/worksheetanglepairs.php';

// The source reviewer already receives the page and the final student
// diagrams. Ask it to locate the premise on that page independently of the
// first reader's settings. In the inventory this happens before key writing.
const STEM_STUDIO_ANGLE_AUDIT = <<<'AUDIT'
Read angleSource from the ORIGINAL page only. Independently identify the exercise by its exact printed label in label. For an adjacent-angle exercise, use basis printed only for an explicit statement covering the whole fan. Copy it verbatim into direction and set scope item for this exercise or group for a shared statement that explicitly applies to this exercise. Neither a topic, example, apparent orientation, nor an instruction for other exercises is a premise. For an actual square across the whole angle, continuous straight baseline, or full turn visible at this vertex, use basis square, line or full-turn respectively, scope item and direction "". An interior square is not an outer square. For missing or ambiguous evidence use basis unclear, scope none, direction "". For an unrelated exercise use basis none, scope none, direction "". Do not read a premise from a proposed redraw, answer, card title or index.
For a closed right triangle with three vertex labels, a printed square and an acute angle in degrees, use basis triangle, scope item, direction "". A right-looking corner or a single fan is insufficient.
AUDIT;

function stemStudioAngleSourceSchema(): array {
    $string=['type'=>'string'];
    return ['type'=>'object','additionalProperties'=>false,'required'=>['label','basis','scope','direction'],
        'properties'=>['label'=>$string,'basis'=>$string+['enum'=>['none','unclear','printed','square','line','full-turn','triangle']],
            'scope'=>$string+['enum'=>['item','group','none']],'direction'=>$string]];
}

// Identify a task by what a student would see. A bare variable also appears
// in algebra. An angle-specific crop or a degree suffix can require review,
// but can never establish which relationship was printed.
function stemStudioAngleSourceNeeded(array $q): bool {
    if (empty($q['worksheetImport']) || !is_string($q['prompt']??null)) return false;
    if (stemStudioPairBasis($q)!==null) return true;
    $drawing=$q['diagram']['params']['diagram']??null;
    if (is_string($drawing) && str_contains($drawing,'"worksheetAngle"')) return true;
    if (!in_array($q['type']??null,['number','essay'],true)) return false;
    $text=$q['prompt'];
    $task=stemStudioAngleTail($text);
    if (!$task) return false;
    // "Find n" has no determinate answer without givens. Do not require a
    // drawing for self-contained text, such as two angles of a triangle.
    if (empty($q['diagram']['id']) && empty($q['figure']) && empty($q['parts']) && empty($q['variants'])) {
        if ($task['prefix']==='') return true;
        if (stemStudioTextTriangleAngle($text)!==null) return false;
    }
    return (bool)stemStudioAnglePrefix($task['prefix']) ||
        stemStudioAngleNeedsContext($text,is_string($q['referenceKey']??null)?$q['referenceKey']:'');
}

function stemStudioRequestAngleAudit(array $q): bool {
    return stemStudioAngleSourceNeeded($q) || (!empty($q['diagram']['id']) && is_string($q['prompt']??null) &&
        stemStudioAnglePrompt($q['prompt'])!==null);
}

function stemStudioAngleSourceMissing(array $q): bool {
    if (stemStudioTriangleReferenceConflict($q)) return true;
    $source=$q['sourceCheck']??null;
    if (($q['type']??null)==='number' && isset($q['diagram']['originalCrop']['id']) &&
        isset(($pair=stemStudioPairEvidence($q))['basis']) &&
        (($q['number']??null)!==$pair['answer'] || ($source['angleBasis']??null)!==$pair['basis'])) return true;
    if (!isset($source['angleBasis']) && !stemStudioAngleSourceNeeded($q)) return false;
    return empty($q['diagram']['id']) || ($source['version']??null)!==1 ||
        !is_string($source['pageHash']??null) || !preg_match('/^[a-f0-9]{64}$/D',$source['pageHash']) ||
        !in_array($source['angleBasis']??null,['printed','square','line','full-turn','triangle'],true) ||
        ($source['angleBasis']==='triangle' && stemStudioPdfAngleTriangle($q)===null);
}

// A reviewer can give an affirmative verdict while citing a different
// question range in its explanation. A numbered reference can veto a
// match, never substitute for the independent scope and literal direction.
function stemStudioAngleScopeConflict(string $evidence,string $label): bool {
    // An explicit completeness statement is not an omitted exercise.
    $evidence=preg_replace('/\b(?:nothing|no (?:labels?|numbers?|details?|parts?|questions?|items?)(?: or numbers?)?) '.
        '(?:(?:is|are|was|were) )?(?:omitted|skipped|left out)\b/iu','',$evidence);
    if (preg_match('/\b(?:except(?:ing|ion)?|exclud(?:ing|es?|ed)|apart from|but not|other than|unrelated|unmarked|unscoped|'.
        'omit(?:s|ted|ting)?|skip(?:s|ped|ping)?|left out|leav(?:es?|ing) out|'.
        'not (?:explicitly |clearly |directly )?(?:appl\w*|cover\w*|for|includ\w*|scoped|indicated|given|marked|shown|stated)|'.
        'doesn[’\x27]t (?:apply|cover|include)|(?:outside|not (?:in|within|part of)) (?:the |this )?'.
        '(?:listed |printed )?(?:group|scope|range|heading|list)|only (?:the )?(?:worked )?examples?|'.
        'no (?:explicit |actual |right[- ]angle )?(?:mark|square|condition|direction))\b/iu',
        $evidence)) return true;
    $restricted=preg_match_all('/\b(odd|even)(?:s|[- ]numbered| (?:questions?|qs?|items?|exercises?|problems?|numbers?|only))\b/iu',
        $evidence,$groups);
    // Retain each marker so an initial mention of this exercise cannot
    // hide a second, conflicting range in the same sentence.
    $evidence=preg_replace('/\((\d{1,5})\)/','$1',$evidence);
    $evidence=preg_replace('/\b(?:(?:appl(?:y|ies)|limited|restricted)(?: only)? to|for|covers?) (?:numbers? )?'.
        '(?=\d{1,5}\s*(?:[-–—,&]|and\b|to\b|through\b|only\b))/iu','#',$evidence);
    $evidence=preg_replace('/(?:\b(?:questions?|items?|exercises?|problems?|examples?|(?:q|ex)s?\.?)\s*'.
        '(?:(?:nos?\.?|numbers?)\s*)?#?|\bnos?\.?|[#№])\s*\(?(?=\d)/iu','#',$evidence);
    if (!$restricted && !preg_match('/#\d/',$evidence)) return false;
    if (!preg_match('/^\(?(\d{1,5})[.)]?$/D',$label,$id)) return true;
    $number=(int)$id[1];
    foreach ($groups[1] as $group) if (strtolower($group)!==($number%2?'odd':'even')) return true;
    while (preg_match('/#(?=\d)/',$evidence,$marker,PREG_OFFSET_CAPTURE)) {
        $scope=substr($evidence,$marker[0][1]+1);
        $found=false;
        do {
            if (!preg_match('/^(\d{1,5})(?:\s*(?:[-–—]|to|through)\s*#?(\d{1,5}))?(?![\pL\pN]|\.\d|\([a-z]\))/iu',$scope,$range))
                return true;
            $first=(int)$range[1];
            $last=(int)($range[2]??$range[1]);
            if ($last<$first) return true;
            if ($first<=$number && $number<=$last) $found=true;
            $scope=ltrim(substr($scope,strlen($range[0])));
            $more=preg_match('/^(?:,\s*(?:and\s+)?|(?:and|&)\s*)#?(?=\d)(?!\d+(?:\.\d+)?\s*(?:°|deg(?:rees?)?\b))/iu',
                $scope,$next);
            if ($more) $scope=substr($scope,strlen($next[0]));
        } while ($more);
        if (!$found || preg_match('/^(?:[-–—]|to\b|through\b)/iu',$scope)) return true;
        $evidence=$scope;
    }
    return false;
}

// A shared topic is not a second reading. Even a unanimous "matches" does
// not identify the source of a premise. Require the same printed exercise
// and the same whole statement, or the same explicit mark at this vertex.
function stemStudioAngleBasis(array $q,array $row,array $check): ?string {
    $audit=$check['angleSource']??null;
    if (empty($q['diagram']['id']) || !is_array($audit) || !is_string($row['label']??null) ||
        !is_string($q['prompt']??null) || !is_string($row['settings']??'') || !is_string($row['directions']??'') ||
        array_diff(array_keys($audit),['label','basis','scope','direction']) ||
        !is_string($audit['label']??null) || trim($audit['label'])==='' ||
        trim($audit['label'])!==trim($row['label']??'') || !is_string($audit['direction']??null) ||
        mb_strlen($audit['direction'])>250 || !is_string($check['evidence']??null) ||
        mb_strlen($check['evidence'])>3000 || !stemStudioSourcePass($check)) return null;
    $basis=$audit['basis']??null;
    $scope=$audit['scope']??null;
    $statement=$audit['direction'];
    $evidence=preg_replace('/\s+/u',' ',$check['evidence']);
    if (stemStudioAngleScopeConflict($evidence,trim($audit['label']))) return null;
    if (preg_match('/\b(?:looks?|seems?|appears?) (?:to (?:form|be) )?(?:roughly |nearly |approximately )?'.
        '(?:a |an )?(?:square|right angle|perpendicular|straight|90\b)|'.
        '\b(?:inferred|assum(?:e|ed|ing)|unconfirmed|ambiguous|unclear|other (?:questions?|exercises?))\b/iu',$evidence)) return null;
    $settings=($row['kind']??'')==='angles'?json_decode($row['settings']??'',true,8):null;
    $redrawn=is_string($q['diagram']['params']['diagram']??null) &&
        str_contains($q['diagram']['params']['diagram'],'"worksheetAngle"');
    if ($redrawn && ($settings['evidence']??null)!==$basis) return null;
    $context=stemStudioAngleContext($q['prompt']);
    // A marked square needs no heading, and a printed straight line
    // condition need not mention a right angle. Check the claimed premise.
    $absent='(?:no |(?:missing|lacks?|without) (?:a |the )?)(?:explicit |actual |printed |marked )?';
    if ($basis==='printed' && preg_match('/\b(?:'.$absent.'(?:heading|direction|condition|premise)s?'.
        '|(?:direction|heading) says nothing about)\b/iu',$evidence)) return null;
    if (($basis==='square' || $basis==='triangle' || ($context['kind']??null)==='right') &&
        preg_match('/\b'.$absent.'(?:right[- ]angle|square|symbol|mark)s?\b/iu',$evidence)) return null;
    // Request a local check of the original vector geometry and printed
    // labels before crediting this shape. No PDF proof means manual review.
    if ($basis==='triangle' && empty($q['diagram']['source']) && $scope==='item' &&
        ($row['kind']??null)!=='angles' && $statement==='' && !$context) return 'triangle';
    // A measured diagram requires the same physical premise in the
    // second reading of the page. Never equate "none" with agreement.
    if (($proof=stemStudioPairBasis($q))!==null)
        return $basis===$proof && $scope==='item' && $statement===''?$basis:null;
    if ($basis==='printed') {
        if (!in_array($scope,['item','group'],true) || !$context ||
            !in_array($context['kind'],['right','straight','point'],true)) return null;
        $same=static fn($s)=>trim(preg_replace('/\s+/u',' ',$s));
        if ($same($statement)!==$same($context['prefix'])) return null;
        if ($scope==='group' && array_key_exists('directions',$row) &&
            $same($row['directions'])!==$same($statement)) return null;
        return 'printed';
    }
    // Only a validated adjacent-angle redraw supplies an independent first
    // reading of a mark. Unmatched image crops stay in the teacher's queue.
    if (!$redrawn || $context || $scope!=='item' || $statement!=='' ||
        !in_array($basis,['square','line','full-turn'],true)) return null;
    return $basis;
}

// Keep the original instead of showing an unsupported mark from a redraw.
// A teacher can still supply a condition, inspect the drawing and approve.
function stemStudioApplyAngleAudit(array &$q,array $row,array $check): bool {
    if (($row['kind']??'')!=='angles' && !stemStudioAngleSourceNeeded($q)) {
        // A short "Find x" can also be algebra. The second reader can flag
        // an omitted angle direction but cannot add one to the prompt.
        if (!stemStudioRequestAngleAudit($q)) return true;
        $source=$check['angleSource']??null;
        if (($source['basis']??null)==='none' && ($source['label']??null)===($row['label']??null) &&
            ($source['scope']??null)==='none' && ($source['direction']??null)==='') return true;
    }
    $basis=stemStudioAngleBasis($q,$row,$check);
    if ($basis!==null) {
        $q['sourceCheck']['angleBasis']=$basis;
        return true;
    }
    if (!empty($q['diagram']['originalCrop']['id'])) $q['diagram']=$q['diagram']['originalCrop'];
    unset($q['sourceCheck'],$q['answerCheck'],$q['answerSeal']);
    $generic=empty($q['diagram']['id']) && !stemStudioNakedAngle($q);
    $q['sourceWarning']=trim(($q['sourceWarning']??'').' '.($generic?
        _('The prompt asks for a value without giving the information needed to find it. Add the missing data or drawing.'):
        _('Check which direction or angle mark applies to this exercise. If the worksheet omits a condition, add it to the student prompt.')));
    if (!$generic && empty($q['diagram']['id'])) $q['missingImage']=true;
    return false;
}
