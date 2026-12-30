<?php
require_once __DIR__.'/worksheetlabels.php';

// A single typed label may have several equivalent keys. Compare those
// spellings with the same normalization used by the quick question compiler.
function stemStudioLabelSlot(array $q,string $directions,?string $number,bool $marked): ?array {
    if ($q['type']!=='string' ||
        preg_match('/\b(?:any|either|choose|select|another|different|one of|or|optional|except)\b/iu',$directions)) return null;
    $position=$marked?'prompt':'';
    if ($number!==null) $position='label '.$number;
    elseif (isset($q['pin'])) {
        $pin=$q['pin'];
        $valid=fn($n)=>is_numeric($n) && $n>=0 && $n<=100;
        if ($valid($pin['x']??null) && $valid($pin['y']??null))
            $position='pin '.(int)round((float)$pin['x']*100).','.(int)round((float)$pin['y']*100);
    }
    if ($position==='') return null;
    require_once __DIR__.'/../assess2/questions/answerboxhelpers.php';
    $diagram=isset($q['diagram']);
    $accepted=[];
    foreach (['blankanswer','blankalt1','blankalt2'] as $field) {
        $key=$q[$field]??'';
        $value=is_scalar($key) && !is_bool($key) ? normalizemathunicode(trim(preg_replace('/\s+/u',' ',(string)$key)),$diagram) : '';
        if ($value!=='') $accepted[]=$value;
        elseif ($field==='blankanswer') return null;
    }
    return ['position'=>$position,'diagram'=>$diagram,'directions'=>$directions,'bank'=>$q['diagram']['labels']??'',
        'sensitive'=>in_array($q['casesensitive']??null,['1',1,true],true),'accepted'=>$accepted];
}

function stemStudioConflictingLabelSlots(?array $a,?array $b): bool {
    if (!$a || !$b || $a['position']!==$b['position'] || $a['directions']!==$b['directions'] ||
        $a['bank']!==$b['bank']) return false;
    $matchCase=$a['sensitive'] && $b['sensitive'];
    // StringScorePart ignores ASCII case only. Printed μm and Μm are not interchangeable.
    $fold=$a['diagram'] || $b['diagram'] ? 'strtoupper' : 'mb_strtolower';
    foreach ($a['accepted'] as $left) foreach ($b['accepted'] as $right) {
        if ($matchCase ? $left===$right : $fold($left)===$fold($right)) return false;
    }
    return true;
}

// Grouped worksheet labels keep their picture and directions on the parent.
// Check only explicit numbered captions, never infer a label by part order.
function stemStudioLabelTargets(array $items): Generator {
    foreach ($items as $index=>$item) {
        if (($item['type']??null)!=='multipart') {
            yield $index=>$item;
            continue;
        }
        if (($item['worksheetImport']??null)!==true || !empty($item['variants']) || isset($item['bestOf']) ||
            !is_array($item['parts']??null) || count($item['parts'])>26 || !is_string($item['prompt']??null)) continue;
        $intro=trim(preg_replace('/\s+/u',' ',$item['prompt']));
        if (!preg_match('/\b(?:name|identify|label)\b/iu',$intro) ||
            !preg_match('/\b(?:numbered|labelled|labeled|diagram|drawing|figure|illustration|picture|image)\b/iu',$intro) ||
            preg_match('/\b(?:sentence|speech|paragraph|equation|either|choose|optional|any|one of)\b/iu',$intro)) continue;
        foreach ($item['parts'] as $part) {
            if (!is_string($part['prompt']??null) || !in_array($part['type']??null,['string','essay'],true) ||
                !preg_match('/^(?:label\s+)?#?\s*([1-9]\d{0,2})\s*[.):]?\s*(?:_{2,}|\[blank\])\s*[.!?]?$/iuD',
                    trim($part['prompt']),$m)) continue;
            yield $index=>['worksheetImport'=>true,'prompt'=>$intro.' Label '.$m[1].': ___',
                'diagram'=>$item['diagram']??null,'figure'=>$item['figure']??null]+$part;
        }
    }
}

// Mirrors stemstudio-label-context.js. A title can be renamed or removed and
// is not visible to the student. Never transfer a key or drawing here.
function stemStudioLabelContextProblems(array $items): array {
    $groups=[];
    $positions=[];
    $problems=[];
    foreach (stemStudioLabelTargets($items) as $index=>$q) {
        if (($q['worksheetImport']??null)!==true || !in_array($q['type']??null,['essay','string'],true) ||
            !is_string($q['prompt']??null) || !empty($q['variants'])) continue;
        // A teacher can put the label and blank on the same line as the directions.
        $text=trim(preg_replace('/\s+/u',' ',$q['prompt']));
        if (!preg_match('/ (?:(?:label )?(?:# ?)?([1-9]\d{0,2}) ?[.):] ?)?(?:\[blank\]|_{2,}) ?[.!?]?$/iuD',
                $text,$tail,PREG_OFFSET_CAPTURE) || preg_match_all('/_{2,}|\[blank\]/iu',$text)!==1) continue;
        $directions=substr($text,0,$tail[0][1]);
        $stem=mb_strtolower($directions);
        $marker=isset($tail[1]) || preg_match('/\b(?:label|arrow|part|number|line|position|structure|region)\s*#?\s*\d+\b/u',$stem);
        $picture=preg_match('/\b(?:diagram|drawing|figure(?! of speech)|illustration|image|picture)\b/u',$stem);
        if (!$picture && preg_match('/\b(?:speech|sentence|equation|paragraph)\b/u',$stem)) continue;
        $bank=preg_match('/\bword (?:bank|list)\b/u',$stem) && preg_match('/\b(?:label|identify|name|fill|blanks?|parts?)\b/u',$stem);
        $numbered=stemStudioNumberedDrawingPrompt($stem);
        $id=$q['diagram']['id']??$q['figure']??'';
        $id=is_string($id) ? trim($id) : '';
        $direct=$q['type']==='string' && $id!=='' && ($marker || !empty($q['pin'])) &&
            preg_match('/\b(?:name|identify|label)\b/u',$stem);
        if (!$numbered && !$bank && !($marker && $picture) && !$direct) continue;
        $bankDrawing=$bank && preg_match('/\blabel (?:the )?parts of (?:a|an|the) [\p{L} -]+[.]? word (?:bank|list):/u',$stem);
        // A marker identifies a spot, not the drawing it refers to.
        if ($id==='' && ($numbered || $picture || $bankDrawing)) {
            $problems[$index]=_('This label needs its drawing. Attach the figure or rewrite the question so it stands alone.');
        }
        $located=$marker || ($id!=='' && !empty($q['pin']));
        $number=is_string($q['title']??null) && preg_match('/^Page [1-9]\d* · ([1-9]\d{0,2})$/uD',$q['title'],$m) ? $m[1] : null;
        $slot=$located && $id!==''?stemStudioLabelSlot($q,$directions,$tail[1][0]??null,$marker):null;
        $row=[$index,$number,$id,$located,$slot];
        $groups[$stem][]=$row;
        if ($slot) $positions[$stem][$slot['position']][]=$row;
    }
    foreach ($groups as $stem=>$group) {
        foreach ($group as [$i,$number,$id,$located,$slot]) {
            if (($located && !$slot) || isset($problems[$i])) continue;
            $others=$slot?$positions[$stem][$slot['position']]:$group;
            foreach ($others as [$j,$other,$image,,$second]) {
                if (($i===$j && !$slot) || ($id!=='' && $image!=='' && $id!==$image)) continue;
                if ($slot) {
                    if (!stemStudioConflictingLabelSlots($slot,$second)) continue;
                    if ($i===$j) {
                        $problems[$i]=_('Two parts use the same printed label but accept different answers. Check the label numbers and keys.');
                        break;
                    }
                    $problems[$i]=sprintf(_('Question %d asks for the same position but accepts a different answer. Check the positions and keys. If both answers are valid, add one as an alternate.'),$j+1);
                    break;
                }
                // A duplicate may have a new title or point value. Never put
                // the compared references in the message or student output.
                $a=$items[$i];
                $b=$items[$j];
                $key=$a['type']==='string'?'blankanswer':'referenceKey';
                $value=$a[$key]??'';
                if (!($number && $other && $number!==$other) && $a['type']===$b['type'] &&
                    $value===($b[$key]??'') && ($value!=='' || ($a['title']??'')===($b['title']??''))) continue;
                $problems[$i]=_('Students cannot see the question title. Identify the label in the prompt, or combine these labels into one written question.');
                break;
            }
        }
    }
    return $problems;
}
