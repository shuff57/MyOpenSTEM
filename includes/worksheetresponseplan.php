<?php
require_once __DIR__.'/worksheetcredit.php';
require_once __DIR__.'/worksheettable.php';
require_once __DIR__.'/worksheetunitsymbol.php';
require_once __DIR__.'/worksheetdecimal.php';
require_once __DIR__.'/worksheetchartreadings.php';
require_once __DIR__.'/worksheetlabelreadings.php';
require_once __DIR__.'/worksheetimportfields.php';
// The source reader describes response locations. It cannot assign an answer,
// select a native scorer, approve a question, or supply an application image ID.
// Positions in 'box' refer to blank writing space in the original page, never
// the object a label identifies. Page coordinates are integers in [0,1000].
function stemStudioResponseSchema(): array {
    return ['type'=>'array','items'=>['type'=>'object','additionalProperties'=>false,
        'required'=>['kind','box'],'properties'=>[
            'kind'=>['type'=>'string','enum'=>['value','label','written','drawing']],
            'box'=>['type'=>'array','items'=>['type'=>'integer']]]]];
}

// A faithful transcription can still ask for more than the givens
// determine. Keep these fields written even if two solvers agree on the
// usual classroom answer. Never copy a reviewer's prose into the key.
function stemStudioHeatOfReaction(string $prompt): bool {
    return (bool)preg_match('/\b(?:heat of (?:the )?reaction|enthalpy|delta\s*H)\b|[∆Δ]\s*H\b/iu',$prompt);
}

function stemStudioConceptReview(array &$q,string $evidence): void {
    if (empty($q['parts']) || !is_array($q['parts'])) return;
    $energy=!empty($q['diagram']['id']) &&
        preg_match('/\b(?:axis|axes|ordinate)\b.{0,60}\bfree energy\b|\bfree energy\b.{0,60}\b(?:axis|axes|ordinate)\b/isu',$evidence);
    $taxonomy=preg_match('/\bkingdoms?\b/iu',$q['prompt']??'');
    foreach ($q['parts'] as $i=>$part) {
        $prompt=$part['prompt']??'';
        if ($energy && stemStudioHeatOfReaction($prompt)) {
            $reason='free-energy';
            $warning='The graph shows free energy (G). Its change alone cannot determine the heat of reaction or the sign of ΔH. Check the axis with your class.';
        } elseif ($taxonomy && preg_match('/^(?:[a-z][.)]\s*)?unicellular (?:prokaryotes|eukaryotes) that (?:live|line|reside|dwell|are found) in [\p{L} -]{1,32}[. _]*$/iuD',trim($prompt)) &&
            !preg_match('/\b(?:and|with|which|where|but|or|have|consume)\b/iu',$prompt)) {
            $reason='habitat';
            $warning='A habitat alone does not identify a unique kingdom. Allow other defensible classifications for the organisms described only by cell type and habitat.';
        } else continue;
        $q['sourceCheck']['conceptReview'][$i]=$reason;
        if (!str_contains($q['sourceWarning']??'',$warning))
            $q['sourceWarning']=trim(($q['sourceWarning']??'').' '.$warning);
    }
}

function stemStudioAuditedField(array $q,int $index,string $kind): bool {
    return ($q['worksheetImport']??false)===true && ($q['sourceCheck']['version']??null)===1 &&
        is_string($q['sourceCheck']['pageHash']??null) && preg_match('/^[a-f0-9]{64}$/D',$q['sourceCheck']['pageHash']) &&
        ($q['responseLayout']['fields'][$index]['kind']??null)===$kind;
}

function stemStudioAuditedValue(array $q,int $index): bool {
    return stemStudioAuditedField($q,$index,'value');
}

function stemStudioSourceRect($box): bool {
    return is_array($box) && array_is_list($box) && count($box)===4 &&
        count(array_filter($box,'is_int'))===4 && min($box)>=0 && max($box)<=1000 &&
        $box[0]<$box[2] && $box[1]<$box[3];
}

// A chart can be an inline table. Resolve only a literal lookup from one
// rectangle in the shared prompt, current part or an earlier part. Never
// treat editable native cells, a transcribed answer slot, or a second data
// set as the missing figure. See visualTableLookup in stemstudio-review.js.
function stemStudioVisualTableLookup(string $context,string $tail,array $native,?string &$literal=null): bool {
    $reading=stemStudioTableReading($context,$tail,$native);
    $literal=$reading && $reading['operation']==='read'?$reading['values'][0]:null;
    return $reading!==null;
}

// Keep the chosen column, row names and signed measurements together.
// Answer checks must use the same visible cells as the source review.
function stemStudioTableReading(string $context,string $tail,array $native=[],bool $asLabel=false): ?array {
    $tail=trim(preg_split('/[.?!;](?=\s|$)/u',$tail,2)[0]);
    if (!preg_match('/^[,:]?\s*(?:to )?(?:(?:find|read|give|state|identify|report|determine|what is) )?(?:the )?'.
        '(?:(difference between|sum of) (?:the )?)?(.{2,70}?) (?:at|for|of) (.{1,90})$/iuD',$tail,$lookup)) return null;
    $rows=$native;
    $end=false;
    foreach (preg_split('/\R/u',$context) as $line) {
        if (!str_contains($line,'|')) {
            if ($rows) $end=true;
            continue;
        }
        if ($native || $end || !preg_match('/\h\|\h/u',$line) || preg_match('/[\\\\$=\p{Cf}]/u',$line)) return null;
        $cells=array_map('trim',explode('|',$line));
        if ($cells[0]==='' && end($cells)==='') $cells=array_slice($cells,1,-1);
        if (in_array('',$cells,true) || preg_match(STEM_STUDIO_BLANK,$line) || preg_match('/\[\h*(?:blank\h*)?\]/iu',$line)) return null;
        $rows[]=$cells;
    }
    if (count($rows)<($native?2:3) || count($rows)>41 || !array_is_list($rows) || !is_array($rows[0])) return null;
    $width=count($rows[0]);
    if ($width<2 || $width>16) return null;
    foreach ($rows as $row) if (!is_array($row) || !array_is_list($row) || count($row)!==$width) return null;
    // Match the label students see in HTML and print, including folded spaces.
    // Invisible formatting characters make two otherwise literal labels unsafe.
    $fold=static fn(string $s)=>trim(preg_replace('/\s+/u',' ',$s));
    $head=array_shift($rows);
    $columns=[];
    $pair=$lookup[1]!=='';
    if ($asLabel && ($pair || $native || !preg_match('/[a-z]{2}/i',implode(' ',$head)))) return null;
    $name=mb_strtolower($lookup[2]);
    foreach ($head as $c=>$cell) {
        if (!is_string($cell) || preg_match('/\p{Cf}/u',$cell)) return null;
        $head[$c]=$fold($cell);
        if ($head[$c]==='') return null;
        $heading=mb_strtolower(trim(preg_replace('/\s*(?:\([^()]*\)|\[[^\[\]]*\])$/u','',$head[$c])));
        $plural=preg_match('/(?:s|x|z|ch|sh)$/D',$heading)?$heading.'es':
            (preg_match('/[^aeiou]y$/D',$heading)?substr($heading,0,-1).'ies':$heading.'s');
        if ($heading===$name || ($pair && ($plural===$name ||
            ($width===2 && str_ends_with(' '.$plural,' '.$name))))) {
            // A unit annotates a quantity. Other qualifiers can change
            // which observation was requested, e.g. "Depth (estimated)".
            if (preg_match('/(?:\(([^()]*)\)|\[([^\[\]]*)\])$/u',$head[$c],$note)) {
                if ($asLabel) return null;
                $unit=trim($note[2]??$note[1]);
                if (!preg_match('~^(?:[kcmnµμ]?m(?:[²³]|\^[23])?|[kmµμ]?g|[mµμ]?L|ms|s|min|h|Hz|mol|N|J|W|V|A|Ω|k?Pa|atm|K|°[CF]?|%|ft|in|lb|oz|mi|mph|m/s[²]?|km/h|[kmµμ]?g/(?:m?L|c?m³)|mol/L)$~uD',$unit) &&
                    !preg_match('/^(?:(?:kilo|centi|milli)?met(?:er|re)s?|(?:kilo|milli)?grams?|(?:milli)?lit(?:er|re)s?|seconds?|minutes?|hours?|days?|feet|inches|miles|percent|(?:ten|hundred|thousand|million)s)$/iD',$unit)) return null;
            }
            $columns[]=$c;
        }
    }
    if (count($columns)!==1 || !$columns[0]) return null;
    $labels=$pair?preg_split('/ and /iu',$lookup[3]):[$lookup[3]];
    if (count($labels)!==($pair?2:1)) return null;
    $unit=preg_match('/(?:\(([^()]+)\)|\[([^\[\]]+)\])$/u',$head[0],$m)?trim(end($m)):'';
    if (preg_match('/^(?:id|identifier|name|code|label)$/iD',$unit)) $unit='';
    // Detect conflicting readings, never infer a lookup from equivalent
    // numbers alone. Untagged sample codes such as 01 and 1 stay distinct.
    $numeric='/^[+\-−]?(?:[0-9]|\.[0-9])/u';
    $reading=static fn(string $id)=>stemStudioExactDecimal($id) ??
        (str_ends_with($id,$unit)?stemStudioExactDecimal(substr($id,0,-strlen($unit))):null);
    $values=[];
    $chosen=[];
    foreach ($labels as $label) {
        $matches=0;
        $target=null;
        if ($unit!=='' && preg_match($numeric,$label)) {
            $target=$reading($label);
            if ($target===null) return null;
        }
        foreach ($rows as $row) {
            if (!is_string($row[0]) || preg_match('/\p{Cf}/u',$row[0])) return null;
            $id=$fold($row[0]);
            if ($id==='') return null;
            if ($id!==$label && $id.' '.$unit!==$label) {
                if ($target!==null && preg_match($numeric,$id)) {
                    $other=$reading($id);
                    if ($other===null || $other===$target) return null;
                }
                continue;
            }
            $value=$row[$columns[0]];
            if ($asLabel) {
                $value=$fold($value);
                if (!preg_match('/^\pL[\pL\pM \x27’-]{0,79}$/uD',$value)) return null;
                // A case-insensitive label would accept both distinct symbols.
                foreach ($rows as $candidate) {
                    $other=$fold($candidate[$columns[0]]);
                    if ($other!==$value && mb_strtolower($other)===mb_strtolower($value)) return null;
                }
            } elseif (!is_string($value) || !preg_match('/^[+\-−]?(?:\d+(?:\.\d+)?|\.\d+)$/uD',trim($value))) return null;
            $values[]=trim($value);
            $chosen[]=$id;
            ++$matches;
        }
        if ($matches!==1) return null;
    }
    $column=$head[$columns[0]];
    if ($pair && $chosen[0]===$chosen[1]) return null;
    $unit=preg_match('/(?:\(([^()]*)\)|\[([^\[\]]*)\])$/u',$column,$suffix)
        ?trim($suffix[2]??$suffix[1]):'';
    $operation=$pair?(strtolower($lookup[1])==='sum of'?'sum':'difference'):'read';
    $otherRows=array_values(array_diff(array_map($fold,array_column($rows,0)),$chosen));
    $otherColumns=array_values(array_diff(array_slice($head,1),[$column]));
    return compact('column','labels','values','unit','operation','otherRows','otherColumns');
}

// In "Find the height at B using the table", the quantity precedes the
// citation. Keep this on the current line and require a complete request.
function stemStudioTrailingTableRequest(string $line): ?string {
    if (!preg_match('/^(?:(?:[a-z]|[0-9]{1,3})[.)] )?((?:find|read|give|state|identify|report|determine|what is) '.
        '[^|;?!]{2,170}?) (?:using|from) (?:the )?(?:chart|table)[.?!]?$/iuD',$line,$request)) return null;
    return $request[1];
}

// A reader can miss a shared graphic completely. Require a directed citation,
// not a caption, an isolated number or a direction to create a new graph.
// Mirror directedVisual in stemstudio-review.js.
const STEM_STUDIO_GEOMETRY_NOUN='(?:triangle|rectangle|circle|square|quadrilateral|polygon|parallelogram|trapezoid|prism|pyramid|cylinder|cone|sphere)';
function stemStudioDirectedVisual(string $text,string $earlier,string $context='',array $native=[],bool $value=false): bool {
    // A conditional direction on a mixed page is not a local figure
    // reference. Continue scanning the whole task for actual citations.
    $text=preg_replace('/\bUse the (?:graph and table|table and graph|graphs?|diagrams?|tables?|figures?) '.
        'where (?:they are given|it is given|provided)\.(?= |$)/iu','',$text);
    $shape='(?:(?:right|isosceles|equilateral|scalene|acute|obtuse) )?'.STEM_STUDIO_GEOMETRY_NOUN;
    $diagram='(?:(?:'.$shape.'|circuit|cell|ray|angle|force|vector) )?(?:diagram|drawing|illustration|figure|picture)';
    $data='(?:(?:(?:bar|pie|scatter|line|column) )?(?:graph|chart|plot)|table)';
    $art='(?:'.$diagram.'|'.$data.'|'.$shape.')';
    $own=' (?:that )?you (?:just )?(?:drew|made|constructed|created|plotted|sketched)\b';
    // Keep "the same graph as in Question 2" on the existing question
    // rewrite path. That dependency independently blocks assignment.
    $pattern='~\b(?:use|using|see|read|refer (?:back )?to|look at|from|according to|based on|in the|on the) (?:the )?'.
        '(?:(?:printed|given|provided|supplied) )?'.
        '(?:same ('.$art.')(?! paper\b| to (?:draw|plot|graph|sketch|make|create|construct)\b|'.
        ' (?:as in|as|from|in|for) (?:the )?(?:question|problem|exercise)s? ?#? ?[0-9]+[a-z]?\b)|'.
        '('.$art.') (?:(?:shown )?(?:above|below|(?:at|on|to) (?:the )?(?:left|right)(?! (?:of|angle|triangle)\b))|shown|pictured|illustrated)|'.
        '(?:('.$art.') |fig\.? ?)#?([1-9][0-9]{0,2}[a-z]?)|'.
        '((?:'.$shape.'|circuit|cell|ray|angle|force|vector) (?:diagram|drawing|illustration))|'.
        '('.$art.')(?= (?:to answer|for|in) (?:both|all|each of the) (?:parts|questions|items))'.
        // A short direction can be the only evidence of a missing image.
        // "Use the graph of y = ..." supplies the function in the prompt.
        '|('.$diagram.'|'.$data.')(?=[,.:;?!]| (?:to|for|and) |$'.($value?'|'.$own:'').')'.
        '(?! to (?:draw|plot|graph|sketch|make|create|construct)\b| for (?:question|problem|exercise) #?\d))\b'.
        ($value?'':'(?!'.$own.')').'|\b(?:does|did) the ('.$data.') (?:show|indicate|display|give|list)\b~iu';
    preg_match_all($pattern,$text,$matches,PREG_SET_ORDER|PREG_OFFSET_CAPTURE);
    foreach ($matches as $m) {
        $bare=strtolower($m[7][0]??'');
        if (in_array($bare,['chart','table'],true)) {
            $tail=substr($text,$m[0][1]+strlen($m[0][0]));
            // A completion directive can point at the actual editable
            // cells. Keep checking any other figure or page it names.
            if ($bare==='table' && !$earlier && preg_match('/^in the table$/iuD',$m[0][0]) &&
                preg_match('/^(?:(?:[0-9]{1,4}|[a-z])[.)] )?(?:please )?(?:fill |(?:fill(?: in)?|write|record|enter) '.
                    '(?:(?:one|the) (?:sum|product|number|value|answer) in )?(?:the |each |every |all )?'.
                    '(?:(?:missing|blank|empty) )?(?:entries|entry|values?|cells?|blanks?|box|boxes) )$/iuD',substr($text,0,$m[0][1])) &&
                preg_match('/^(?:[.:]|$)/u',$tail) &&
                array_filter(array_slice($native,1),static fn($row)=>is_array($row) && array_filter($row,'is_array'))) continue;
            if (stemStudioVisualTableLookup($context,$tail,$native)) continue;
            if (preg_match('/^[.?!]?$/D',trim($tail)) && preg_match('/[^\r\n]+$/uD',trim($context),$end) &&
                ($request=stemStudioTrailingTableRequest(trim(preg_replace('/\h+/u',' ',$end[0])))) &&
                stemStudioVisualTableLookup($context,$request,$native)) continue;
        }
        // Reuse a student's own construction only after its instruction.
        // "Draw a graph using the graph above" still needs a source graph.
        $before=$earlier.substr($text,0,$m[0][1]);
        if (!preg_match('/^.*(?:[.!?;](?= |$)|\bthen\b)/iu',$before,$prior)) return true;
        $noun='figure';
        foreach ([1,2,3,5,6,7,8] as $capture) if (!empty($m[$capture][0])) {
            $noun=strtolower($m[$capture][0]);
            break;
        }
        $id=!empty($m[4][0])?' #?'.$m[4][0]:'';
        if (!$id && in_array($noun,['graph','plot'],true) &&
            preg_match('/\b(?:plot|graph) (?:the |these )?points\b/iu',$prior[0])) continue;
        if (!preg_match('~\b(?:draw|construct|sketch|make|create|plot) (?:your (?:own )?|an? |the )?'.
            '(?:(?:line|bar|scatter|new|labelled|labeled) )?'.$noun.$id.'\b~iu',$prior[0])) return true;
    }
    return false;
}

// A page audit can only establish ownership within that page. Match explicit
// references in the whole prompt or any part, allowing a wrapped line. A
// figure on the same page must travel with this question after a shuffle.
// Keep this in sync with pageReference in stemstudio-review.js.
function stemStudioExternalPageReference(array $item): bool {
    return stemStudioPageReferenceKind($item)!==null;
}

function stemStudioPageReferenceKind(array $item): ?string {
    if (empty($item['worksheetImport'])) return null;
    $parts=($item['type']??null)==='multipart' && is_array($item['parts']??null)?$item['parts']:[];
    $owner=$item['responseLayout']['owner']??0;
    $embedded=in_array($item['type']??null,['plot','trig','plantcell','flower3d','figureviews','figuretarget',
        'figuregrid','figurepoints','figuretriangle','figureangle','figuremolecule'],true);
    $earlier=$context='';
    $native=($item['type']??null)==='table' && is_array($item['table']['rows']??null)?$item['table']['rows']:[];
    $kind=null;
    $art='(?:data|ledger|transaction|balance sheet|statement|diagram|figure|fig\.?|table|chart|graph|image|picture|map|plot|drawing|illustration|'.STEM_STUDIO_GEOMETRY_NOUN.')s?'.
        '(?: (?:[a-z]?\d+[a-z]?|[a-z]))?(?: (?:shown|given|provided|printed))?';
    $reference='~\b(?:previous|next|following|preceding|facing|opposite) page\b|'.
        '\b(?:see|shown|given|printed|'.$art.') overleaf\b|'.
        '\b(?:see |use |using |refer (?:back )?to |turn (?:back )?to |'.
        '('.$art.')(?: (?:on|from) (?:the )?|, ?| ?\(\s*))'.
        '(?:(?:page |pg?\. ?)#? ?([1-9]\d*)\b|((?:this|same) page)\b)\)?~iu';
    foreach ([$item,...array_values($parts)] as $index=>$row) {
        if (!is_string($row['prompt']??null)) continue;
        $text=preg_replace('/\s+/u',' ',$row['prompt']);
        $owned=!empty($item['figure']) || (!empty($item['diagram']['id']) && ($owner===0 || $owner===($parts?$index:1)));
        preg_match_all($reference,$text,$matches,PREG_SET_ORDER);
        foreach ($matches as $match) {
            // Only an explicit local citation may be resolved by local artwork.
            if (empty($match[3]) && (empty($match[2]) || (int)$match[2]!==($item['sourcePage']??null))) return 'external';
            if (empty($match[1]) || $owned) continue;
            if (preg_match('/^(?:data|table)/iu',$match[1]) && ($item['type']??null)==='table' && !empty($item['table']['rows'])) continue;
            $kind='local';
        }
        $context.="\n\n".$row['prompt'];
        $response=$item['responseLayout']['fields'][$parts?$index-1:0]['kind']??null;
        if (!$kind && !$owned && !$embedded && stemStudioDirectedVisual($text,$earlier,$context,$native,$response==='value') &&
            !($index===0 && stemStudioSharedTableDirection($item)) &&
            !($response==='label' && stemStudioTableTaskReading($row['prompt'],$context,true,true))) $kind='local';
        $earlier.=$text.'. ';
    }
    return $kind;
}

// The reader can see a larger table than one assessment question accepts.
function stemStudioSourceResponseTable(string $prompt): ?array {
    $table=stemStudioPromptTable($prompt,2,40*STEM_STUDIO_TABLE_MAX_COLUMNS);
    return $table && stemStudioTableIsTask($table) ? $table : null;
}

// Project every route onto the same one-based field ordinals. No answer or
// teacher-only text belongs in this representation. Tables keep their printed
// row and column addresses, including the offset introduced by worked examples.
function stemStudioResponsePlan(array $q): array {
    $prompt=$q['prompt']??'';
    if (($q['type']??null)==='table' && is_array($q['table']['rows']??null)) {
        $fields=[];
        $source=$q['table']['sourceRows']??[];
        $offset=($source['first']??1)-($source['examples']??0)-1;
        foreach ($q['table']['rows'] as $row=>$cells) {
            if (!$row || !is_array($cells)) continue;
            foreach ($cells as $col=>$cell) if (is_array($cell)) {
                $fields[]=['field'=>count($fields)+1,'kind'=>'cell','row'=>$row+$offset,'column'=>$col+1];
            }
        }
        return $fields;
    }
    if (($q['type']??null)==='essay' && empty($q['parts']) && is_string($prompt) &&
        ($table=stemStudioSourceResponseTable($prompt))) {
        $fields=[];
        foreach ($table['blanks'] as $i=>[$row,$col]) {
            $fields[]=['field'=>$i+1,'kind'=>'cell','row'=>$row,'column'=>$col+1];
        }
        return $fields;
    }
    $fields=[];
    foreach (($q['type']??null)==='multipart' ? $q['parts'] : [$q] as $i=>$part) {
        $kind=$q['responseLayout']['fields'][$i]['kind']??'response';
        $fields[]=['field'=>$i+1,'kind'=>in_array($kind,['label','value','written','drawing'],true)?$kind:'response'];
    }
    return $fields;
}

// One case-sensitive symbol or a short product/quotient, e.g. kg m/s².
// Only use this at a printed blank or in a direction to supply a suffix.
function stemStudioUnitSymbols(): string {
    $unit='(?:°[CF]?|%|(?:[kcmμµnu]?m|[kcmμµnu]?g|m?L|[mk]?s|h|min|mol|[mk]?A|[kM]?Ω|[km]?V|[km]?J|[km]?W|[mk]?N|[kM]?Pa|K|Hz|rad|ft|in|lb|mi)(?:[²³]|⁻[¹²³]|\^(?:[23]|[−-][123]))?)';
    return '(?-i:'.$unit.'(?:(?:\h*[/·⋅*]\h*|\h+)'.$unit.'){0,3})';
}

function stemStudioPrintedUnit(string $text): ?string {
    return preg_match_all('~(?:_{2,}|(?i:\[blank\]))\h*('.stemStudioUnitSymbols().')(?=\h*(?:[.,;)]|\R|$))~u',$text,$matches)===1
        ? $matches[1][0] : null;
}

// Match complete directions before checking their remaining positive wording.
// "Do not include units" excludes a suffix. "Units optional" permits one,
// which a plain number field would reject. Keep conflicts for teacher review.
function stemStudioUnitInstruction(string $text, ?string &$remaining=null, bool $allowBinary=true): string {
    $text=preg_replace('/\h+/u',' ',preg_replace('~</?(?:b|strong|i|em)>~iu','',$text));
    $text=preg_replace('/\bunit\(s\)|\b(?:degree|SI) (?:sign|symbol)s?\b/iu','units',$text);
    // These are things being counted, not directions to type a suffix.
    $text=preg_replace('/\bunit (?:cubes?|squares?|rates?|prices?|fractions?)\b|'.
        '\b(?:number of|in) (?:square|cubic|formula) units?\b|\bhow many units?\b/iu','quantity',$text);
    // A letter points into the printed bank of units. It is not a
    // measurement. Keep any other instruction to include units intact.
    $text=preg_replace('/^Match each (?:physical )?quantity with its (?:SI )?unit\.\R(?='.
        preg_quote(_('Write the matching letter for each item.'),'/').'\RA\. \S[^\r\n]*\RB\. \S)/mu','',$text);
    // Normalize explicit suffix instructions before handling negation. Tie
    // placement to the response, so "add N to both sides" stays arithmetic.
    $ending='end (?:(?:(?:your|each|the) )?(?:answer|response|result) )?with';
    $suffix='(?:write|include|append|attach|enter|supply|type|add|put|place|insert|'.$ending.')';
    $position='(?:(?:immediately|directly|right|just) )?(?:after|following|to the right of|beside|next to|at the end of|to|with|in)';
    $target='(?:(?:your|each|the|this|every|all|of|same|final|numeric(?:al)?|calculated) ){0,4}'.
        '(?:answers?|responses?|results?|numbers?|values?|measurements?|masses|mass|lengths?|speeds?|forces?|distances?|quantit(?:y|ies))';
    $symbol='[“”"\x27]?(?:'.stemStudioUnitSymbols().'|(?:newton|joule|kilogram|gram|second|metre|meter|watt|volt)s?)[“”"\x27]?';
    $subject='(?:be|answers?|responses?|numbers?|results?|values?)';
    $text=preg_replace('/\b('.$subject.') (?:immediately|directly) followed by\b/iu','$1 followed by',$text);
    $text=preg_replace('~\b('.$suffix.'|'.$subject.' followed by) (?:the symbol )?'.$symbol.
        '(?= '.$position.' '.$target.'\b| at the end\b|[.,;!?]|\R|$)~iu','$1 units',$text);
    // A printed unit beside this field can fulfill "in the indicated units".
    // It never cancels an explicit instruction to include a suffix.
    $printed=stemStudioPrintedUnit($text);
    if ($printed!==null) {
        $text=preg_replace('/\b(?:in|use|using) (?:the )?(?:indicated|printed|specified|given|shown) units?\b/iu','',$text);
    }
    // "Use the units in the heading" says where the printed scale's unit is.
    // It does not ask the student to type one.
    $text=preg_replace('/(?:^|(?<=[.!?;\r\n]))\h*(?:please )?use (?:the )?units? (?:(?:shown|given|printed) )?'.
        '(?:in|on) (?:the )?(?:(?:column|row|table|graph|chart|axis) )?(?:headings?|headers?|titles?|axis|axes)\h*(?=[.?!;\r\n]|$)/iu',
        '',$text);
    // A section heading can cover both SI measurements and a conceptual
    // Yes/No question. The printed SI suffix already supplies the unit.
    // Strip only the standalone heading, never "include units" or a
    // requirement on a blank that has no compatible suffix.
    $si=$printed!==null && !preg_match('~(?:^|[/·⋅*\h])(?:°|%|m?L|h|min|ft|in|lb|mi)~u',$printed);
    $covered=0;
    // A nearby Yes/No prompt cannot exempt a numeric field without a unit.
    $binary=$allowBinary && $printed===null &&
        preg_match('~\b(?:yes\h*(?:/|or)\h*no|no\h*(?:/|or)\h*yes)\b[\s.:?!()]*(?:(?:_{2,}|\[blank\])\s*)?$~iuD',$text);
    if ($si || $binary) {
        $text=preg_replace('/(?:^|(?<=[.!?;\r\n]))\h*(?:please )?use (?:the )?SI units?\h*(?=[.:?!;\r\n]|$)/iu',
            '',$text,-1,$covered);
    }
    $unit='(?:(?:a|an|any|the|your|appropriate|correct|SI) ){0,3}units?(?: symbols?)?';
    $verb='(?:'.$suffix.'|use|give|show|provide|state|report)';
    $text=preg_replace('/\bunits? \(optional\)/iu','units optional',$text);
    $text=preg_replace('/\b(?:with or without '.$unit.'|optional '.$unit.'|no units? (?:is |are )?required|'.
        $unit.' (?:(?:is|are) )?(?:optional|not (?:needed|required|necessary)|may be (?:included|omitted))|'.
        '(?:you )?(?:may|can) (?:'.$verb.'|omit) '.$unit.'|no need to '.$verb.' '.$unit.')\b/iu','',$text,-1,$optional);
    $text=preg_replace('/\b(?:(?:(?:do not|don[’\x27]t|never) '.$verb.' |omit |exclude |leave (?:out|off) |'.
        'without (?:(?:including|writing|adding) )?|no |(?:must|should) not be followed by )'.$unit.'|'.
        $unit.' (?:must not|should not) be (?:included|written|entered)|'.
        '(?:numbers?|numeric values?) only|(?:enter|write|give|report) (?:only|just) (?:a |the )?(?:numbers?|numeric values?))\b/iu',
        '',$text,-1,$bare);
    // The printed-format check must see the same remaining directions.
    $remaining=$text;
    $required=preg_match('/\b(?:give|state|report|show|include|supply|write|use|enter|indicate|specify|express|attach|append|with|provide|type)'.
        '\b[^.?!\r\n]{0,70}\bunits?\b|\bunits? (?:are |is )?(?:needed|required|must)\b|'.
        '\b(?:add|put|place|insert|'.$subject.' followed by) '.$unit.'\b|\bin SI units?\b|'.
        '\b(?:answers?|responses?|results?) (?:must |should )?(?:needs?|have|contain) [^.?!\r\n]{0,30}\bunits?\b/iu',$text);
    if (($required && ($bare || $optional)) || ($bare && $optional)) return 'conflict';
    return $required?'required':($optional?'optional':(($bare || ($covered && $si))?'bare':''));
}

// Some worksheets name the operation instead of saying "show work".
// A request to calculate a value alone still calls for a numeric response.
function stemStudioPrintedCalculation(string $text): bool {
    return (bool)preg_match('/\b(?:show|write|include|give|provide|record|display)\h+(?:all\h+)?'.
        '(?:(?:the|each|your|an?|one)\h+)?(?:(?:addition|subtraction|multiplication|division)\h+)?'.
        '(?:subtractions?|calculations?|computations?|arithmetic|equations?\h+used)\b'.
        '|\b(?:write|show|express|record)\b[^.!?|\r\n]{0,72}\bas\h+(?:an?\h+)?'.
        '(?:subtraction|addition|multiplication|division)(?:\h+(?:equation|expression|sentence))?\b/iu',$text);
}

// A projection of the printed directions, never the proposed solution or
// a grading default. Keep the original text alongside it. A value with
// required notation remains written until a scorer can enforce that format.
function stemStudioPrintedRequirements(string $text, bool $allowBinary=true): array {
    $requirements=[];
    $unit=stemStudioPrintedUnit($text);
    if ($unit!==null) $requirements['printedUnit']=$unit;
    if (in_array(stemStudioUnitInstruction($text,$remaining,$allowBinary),['required','conflict'],true))
        $requirements['supplyUnits']=true;
    $digits='([1-9]|1[0-2]|one|two|three|four|five|six|seven|eight|nine|ten|eleven|twelve)';
    $words=array_flip(['','one','two','three','four','five','six','seven','eight','nine','ten','eleven','twelve']);
    foreach (['decimalPlaces'=>'decimal\h+places?|d\.?\h*p','significantFigures'=>'sig(?:\.|nificant)?\h*(?:figs?\.?|figures?|digits?)|s\.?\h*f'] as $name=>$format) {
        if (preg_match('/\b'.$digits.'\h*(?:'.$format.')\b/iu',$text,$match))
            $requirements[$name]=$words[strtolower($match[1])]??(int)$match[1];
    }
    if (preg_match('/\b(?:absolute\h+tolerance\h*(?:(?:of|is|=|:)\h*)?|accept\h+(?:answers?\h+)?within\h+)(?:±\h*)?((?:[0-9]{1,5}(?:\.[0-9]{1,8})?|\.[0-9]{1,8}))(?=\h*(?:[.,;)](?:\s|$)|\R|$))/iu',$text,$match))
        $requirements['absoluteTolerance']=$match[1];
    if (preg_match('/\bscientific\h+notation\b/iu',$text)) $requirements['notation']='scientific';
    if (stemStudioPrintedCalculation($text) ||
        preg_match('/\b(?:show|include|write|provide)\h+(?:all\h+)?(?:your\h+)?(?:work|steps|calculations?|reasoning)\b|\b(?:explain|justify|prove)\b/iu',$text))
        $requirements['work']=true;
    return $requirements;
}

// A writing space belongs to the original crop and the part using that
// crop. Inconsistent coordinates cannot be passed on as placement advice.
// [] means no placement is required. null means the teacher must resolve a
// contradiction. Positive keys are one-based field IDs.
function stemStudioResponseSpaces(array $q): ?array {
    if (!isset($q['responseLayout'])) return [];
    $layout=$q['responseLayout'];
    $fields=$layout['fields']??null;
    $owner=$layout['owner']??null;
    $crop=$layout['figureBox']??null;
    // A redraw may retain the original for the teacher. The coordinates
    // become actionable only after restoring that exact image. Neither
    // stemStudioFieldRequests nor stemStudioPlaceResponseFields projects
    // the original boxes onto a generated drawing.
    if ((isset($layout['cropId']) && $layout['cropId']!==stemStudioResponseCropId($q)) ||
        !is_array($fields) || !array_is_list($fields) || !$fields ||
        !is_array($q['parts']??[$q]) || count($fields)!==count($q['parts']??[$q]) ||
        !is_int($owner) || $owner<0 || $owner>count($fields) ||
        ($owner && empty($q['diagram']['id'])) ||
        ($crop!==[] && (empty($q['diagram']['id']) || !stemStudioSourceRect($crop)))) return null;
    $spaces=[];
    foreach ($fields as $i=>$field) {
        $box=$field['box']??null;
        if ($box===[]) continue;
        if (!$crop || !stemStudioSourceRect($box) || ($owner && $owner!==$i+1) ||
            $box[0]<$crop[0] || $box[1]<$crop[1] || $box[2]>$crop[2] || $box[3]>$crop[3]) return null;
        foreach ($spaces as $previous) if ($box[0]<$previous[2] && $box[2]>$previous[0] &&
            $box[1]<$previous[3] && $box[3]>$previous[1]) return null;
        $spaces[$i+1]=$box;
    }
    return $spaces;
}

// Remember which immutable image the page rectangles describe. An edited
// crop or a drawing made from the same worksheet can have different bounds.
// Never accept an image identifier from the reader.
function stemStudioResponseCropId(array $q): ?string {
    $diagram=$q['diagram']??[];
    $id=isset($diagram['source'])?($diagram['originalCrop']['id']??null):($diagram['id']??null);
    return is_string($id) && preg_match('/^studio-[0-9a-f]{64}$/D',$id)?$id:null;
}

function stemStudioRememberResponseCrop(array &$q): void {
    if (($id=stemStudioResponseCropId($q)) && stemStudioResponseSpaces($q)) $q['responseLayout']['cropId']=$id;
}

// Without a page plan, tell the independent reader which fields are numbers,
// so it states a final value for them. The writer's field addresses stay as
// they are, because a field must keep one address before and after its key.
function stemStudioSolverFields(array $q,array $fields): array {
    foreach ($fields as &$field) if (($field['kind']??null)==='response' &&
        stemStudioNumericRequest($q['parts'][$field['field']-1]??$q)) $field['kind']='value';
    unset($field);
    return $fields;
}

// A number field, or a short answer whose own wording asks for a quantity.
function stemStudioNumericRequest(array $part): bool {
    if (($part['type']??null)==='number') return true;
    $prompt=(string)($part['prompt']??'');
    return in_array($part['type']??null,['essay','string'],true) && (bool)preg_match('/\b(?:how (?:many|much)|'.
        'what (?:is the )?(?:value|total|sum|number|percent(?:age)?)\b)/iu',$prompt) &&
        !preg_match('/\b(?:explain|why|justify|describe|what type|name|which)\b/iu',$prompt);
}

// The writer and the answer-blind solver see identical one-based addresses,
// requested formats and figure ownership. No private draft data is copied.
function stemStudioFieldRequests(array $q): array {
    $fields=stemStudioResponsePlan($q);
    if (($fields[0]['kind']??null)==='cell') return $fields;
    $spaces=stemStudioResponseSpaces($q);
    foreach ($fields as $i=>&$field) {
        $text=($q['prompt']??'').(isset($q['parts'][$i])?"\n".$q['parts'][$i]['prompt']:'');
        $format=stemStudioPrintedRequirements($text,$field['kind']==='label');
        if ($field['kind']==='value' && !empty($format['supplyUnits'])) {
            if (($symbol=stemStudioRequestedSymbol($text))!==null) $format['typedUnit']=$symbol;
        }
        if ($format) $field['format']=$format;
        $box=$spaces[$i+1]??null;
        $crop=$q['responseLayout']['figureBox']??null;
        if ($box && !isset($q['diagram']['source'])) {
            $field['figureBlank']=[];
            foreach ($box as $j=>$value) {
                $k=$j%2;
                $field['figureBlank'][]=(int)round(1000*($value-$crop[$k])/($crop[$k+2]-$crop[$k]));
            }
        }
    }
    unset($field);
    return $fields;
}

function stemStudioResponseOwner(array $q): ?int {
    $owner=$q['responseLayout']['owner']??null;
    return is_int($owner) && $owner>0 && $owner<=count($q['parts']??[$q]) && isset($q['diagram']['id'])?$owner:null;
}

// A pin is an actual answer position. Unlike a reference in prose, it
// cannot be resolved by approving the wording or omitting the caption.
function stemStudioConflictingPin(array $item): ?int {
    if (empty($item['worksheetImport']) || ($item['type']??'')!=='multipart' ||
        !is_array($item['parts']??null) || !($owner=stemStudioResponseOwner($item))) return null;
    foreach (array_values($item['parts']) as $index=>$part) {
        if ($index+1!==$owner && isset($part['pin'])) return $index+1;
    }
    return null;
}

function stemStudioPlanWrittenParts(array $prompts,int $points): array {
    $count=count($prompts);
    $parts=[];
    foreach ($prompts as $i=>$prompt) {
        $parts[]=['type'=>'essay','prompt'=>$prompt,
            'points'=>stemStudioEvenCredit($points,$count,$i)];
    }
    return $parts;
}

// A long diagram can finish with a separate explanation below the figure.
// The native compiler accepts a single unpinned written slot in that list.
// Never coerce it to a name or use a written slot to fill a missing label.
function stemStudioLabelExplanation(array $fields,int $i,string $prompt): bool {
    return $i>=12 && $i===count($fields)-1 && ($fields[$i]['kind']??null)==='written' &&
        ($fields[$i]['box']??null)===[] &&
        preg_match('/^\s*(?:\(?[a-z][.)]\s+)?(?:explain|describe|justify|why|how)\s+\pL/iu',$prompt) &&
        preg_match_all(STEM_STUDIO_BLANK,stemStudioWorksheetLiteralText($prompt))<=1;
}

// An empty key is visibly incomplete and cannot compile, even after
// manual approval, until a teacher supplies that label.
function stemStudioLongLabelLayout(array $q): bool {
    if (($q['type']??null)!=='multipart' || empty($q['worksheetImport']) ||
        empty($q['diagram']['id']) || isset($q['bestOf']) || isset($q['referenceKey']) ||
        !is_array($q['parts']??null) || !array_is_list($q['parts']) ||
        count($q['parts'])<13 || count($q['parts'])>26 ||
        ($q['responseLayout']['owner']??null)!==0 || !stemStudioSourceRect($q['responseLayout']['figureBox']??null) ||
        !is_array($q['responseLayout']['fields']??null) || count($q['responseLayout']['fields'])!==count($q['parts'])) return false;
    foreach ($q['parts'] as $i=>$part) {
        if (!is_string($part['prompt']??null) || substr_count(stemStudioWorksheetLiteralText($part['prompt']),'___')!==1) return false;
        if (($part['type']??null)==='essay' && !isset($part['pin']) &&
            stemStudioLabelExplanation($q['responseLayout']['fields'],$i,$part['prompt'])) continue;
        if (($part['type']??null)!=='string' || ($q['responseLayout']['fields'][$i]['kind']??null)!=='label') return false;
    }
    return true;
}

// Keep one card per source problem so source/index checks and checkpoints
// cannot drift. A shared illustration belongs to the card, even if just one
// subproblem uses it. The owner is retained for the independent comparison.
function stemStudioInventoryLayout(array &$q,array $row,string $intro): bool {
    $fields=$row['responses']??null;
    $parts=$row['parts'];
    if (!is_array($fields) || !array_is_list($fields)) return false;
    $plan=($row['kind']==='table' || !$fields) ? stemStudioResponsePlan($q) : [];
    if (($plan[0]['kind']??'')==='cell') {
        // Table coordinates are extracted from the transcription, not guessed
        // or counted by a model. A separate exercise needs a separate card.
        return !$fields && count($parts)<=1;
    }
    if (count($fields)!==max(1,count($parts))) return false;
    // A common direction can itself include a third answer. It cannot be
    // credited by either of the following two fields. A singleton is
    // compiled with both the introduction and the one part as its prompt.
    if (count($parts)>1 && preg_match(STEM_STUDIO_BLANK,$intro)) return false;
    // The inventory and its independent audit count one balanced equation
    // once. After that audit a local atom tally can map the printed slots
    // and disregard a repeated ratio line without asking a writer for a key.
    $equation=!$parts && $row['kind']==='none' && ($fields[0]['kind']??null)==='value' &&
        ($fields[0]['box']??null)===[] && preg_match('/\bbalance\b/iu',$q['prompt']) &&
        stemStudioBalanceLayout(stemStudioWithoutSheetTitle($q['prompt']))!==null;
    $seen=[];
    foreach ($fields as $i=>$field) {
        if (!is_array($field) || array_diff(array_keys($field),['kind','box']) ||
            !in_array($field['kind']??null,['value','label','written','drawing'],true) ||
            !is_array($field['box']??null)) return false;
        $box=$field['box'];
        if ($box!==[]) {
            if (!stemStudioSourceRect($box) || isset($seen[implode(',',$box)])) return false;
            $seen[implode(',',$box)]=true;
        }
        if (!$equation && in_array($field['kind'],['label','value'],true) &&
            preg_match_all(STEM_STUDIO_BLANK,stemStudioWorksheetLiteralText(count($parts)>1?$parts[$i]:$q['prompt']))>1) return false;
    }
    if (count($parts)>1) {
        if (mb_strlen($intro)>2000 || count(array_unique(array_map('trim',$parts)))!==count($parts)) return false;
        $q['prompt']=$intro!==''?$intro:_('Complete each part.');
        $q['type']='multipart';
        $q['parts']=stemStudioPlanWrittenParts($parts,$q['points']);
        if (count($parts)>12) {
            // A reader may call a genotype at each position a value. It is
            // written in letters, so plan it as a name.
            if (preg_match('/\b(?:genotypes?|phenotypes?)\b/iu',$intro) &&
                !preg_match('/\b(?:how (?:many|much)|number of|calculate|value)\b/iu',$intro))
                foreach ($fields as $i=>$field) if ($field['kind']==='value') $fields[$i]['kind']='label';
            if (!in_array($row['kind'],['schematic','grid','triangle','circle'],true) ||
                $row['owner']!==0 || !stemStudioSourceRect($row['box'])) return false;
            $locations=[];
            foreach ($q['parts'] as $i=>&$part) {
                $location=trim(preg_replace('/\s+/u',' ',preg_replace(STEM_STUDIO_BLANK,' ',$part['prompt'])));
                if (!preg_match('/[\pL\pN]/u',$location) || isset($locations[$location])) return false;
                $locations[$location]=true;
                $prompt=stemStudioWorksheetLabelPrompt($part['prompt']);
                if (stemStudioLabelExplanation($fields,$i,$part['prompt'])) {
                    $part['prompt']=$prompt;
                    continue;
                }
                if ($fields[$i]['kind']!=='label') return false;
                $part=['type'=>'string','prompt'=>$prompt,'points'=>$part['points'],
                    'blankanswer'=>'','blankalt1'=>'','blankalt2'=>''];
            }
            unset($part);
        }
    }
    $q['responseLayout']=['fields'=>$fields,'owner'=>$row['owner'],'figureBox'=>$row['box']];
    return true;
}

// Only the stored, uncropped-again source image has the same geometry as
// the reader's page. A redraw can have different proportions. Offer a complete
// set of pins or none. A teacher must inspect the placement before publishing.
function stemStudioPlaceResponseFields(array &$q): void {
    $layout=$q['responseLayout']??null;
    if (!empty($q['approved']) || isset($q['pin'])) return;
    $spaces=stemStudioResponseSpaces($q);
    if ($spaces===[]) return;
    // A student still needs to see the correct writing space even when the
    // picture is redrawn, only some boxes are present, or automatic pins
    // would collide. Every position needs a teacher's visual check.
    if ($spaces===null) {
        stemStudioHoldResponseLayout($q,_('Check the answer spaces and which part uses the figure. The locations could not be matched safely.'));
        return;
    }
    stemStudioHoldResponseLayout($q,_('Check the answer positions on the figure before assigning.'));
    if (!isset($q['diagram']['id']) || isset($q['diagram']['source']) ||
        !stemStudioSourceRect($layout['figureBox']??null) ||
        (!empty($layout['owner']) && (isset($q['parts']) || $layout['owner']!==1))) return;
    [$l,$t,$r,$b]=$layout['figureBox'];
    $parts=$q['parts']??[$q];
    if (count($parts)!==count($layout['fields'])) return;
    $pins=[];
    foreach ($parts as $i=>$part) {
        $field=$layout['fields'][$i];
        if (!in_array($part['type'],['string','number'],true) || isset($part['pin']) ||
            !in_array($field['kind'],['value','label'],true) || !stemStudioSourceRect($field['box'])) return;
        [$left,$top,$right,$bottom]=$field['box'];
        if ($left<$l || $right>$r || $top<$t || $bottom>$b) return;
        $x=round(50*($left+$right-2*$l)/($r-$l),2);
        $y=round(50*($top+$bottom-2*$t)/($b-$t),2);
        $width=round(100*($right-$left)/($r-$l),2);
        $size=$width>=12 && $width<=60?$width:30;
        foreach ($pins as $pin) if (abs($x-$pin['x'])<($size+($pin['width']??30))/2 && abs($y-$pin['y'])<15) return;
        $pins[]=['x'=>$x,'y'=>$y]+($width>=12 && $width<=60?['width'=>$width]:[]);
    }
    foreach ($pins as $i=>$pin) {
        if (isset($q['parts'])) $q['parts'][$i]['pin']=$pin;
        else $q['pin']=$pin;
    }
}

function stemStudioHoldResponseLayout(array &$q,string $notice): void {
    if (!str_contains($q['sourceWarning']??'',$notice))
        $q['sourceWarning']=trim(($q['sourceWarning']??'').' '.$notice);
    unset($q['sourceCheck'],$q['answerCheck'],$q['answerSeal']);
    $q['verified']=$q['answerVerified']=false;
    $q['verification']='';
}

// Inspect only the gap between adjacent blanks. An existing unit token
// belongs to the preceding slot, even when the next label starts a word.
// Preserve the exact printed symbols and the original style of each blank.
function stemStudioPrintedLine(string $line): ?array {
    $count=preg_match_all(STEM_STUDIO_BLANK,$line,$marks,PREG_OFFSET_CAPTURE);
    if ($count<2) return [$line];
    $parts=[];
    $start=0;
    $label='~^(?:\x5c\(|m?∠|[\p{L}\d])[^_\r\n]{0,40}[:=.)]$~uD';
    foreach ($marks[0] as $i=>[$blank,$at]) {
        if (!preg_match('/[\p{L}\d]/u',substr($line,$start,$at-$start))) return null;
        if ($i===$count-1) break;
        $end=$at+strlen($blank);
        $gap=substr($line,$end,$marks[0][$i+1][1]-$end);
        if (!preg_match('/^(\h*)(\S(?:.*\S)?)\h*$/uD',$gap,$row)) return null;
        [,$space,$next]=$row;
        // In a two-unit equality the unit before '=' belongs to the
        // first slot. A bare 'x = ___ m = ___' can still name a variable.
        if (preg_match('/^([^\h=]+)\h*=$/uD',$next,$pair) &&
            stemStudioPrintedUnit('___ '.$pair[1])===$pair[1] &&
            ($other=stemStudioPrintedUnit(substr($line,$marks[0][$i+1][1])))!==null) {
            require_once __DIR__.'/worksheetlocalfields.php';
            $left=stemStudioFieldUnit($pair[1]);
            $right=stemStudioFieldUnit($other);
            $tail=substr($line,$marks[0][$i+1][1]+strlen($marks[0][$i+1][0]));
            if ($count!==2 || !$left || !$right || $left[0]!==$right[0] || $pair[1]===$other ||
                !preg_match('/^\pL[\pL\pN\h()-]{0,80}[:=]\h*$/uD',substr($line,0,$at)) ||
                !preg_match('~^\h*'.preg_quote($other,'~').'\h*[.,;]?$~uD',$tail)) return null;
            $equals=$end+strrpos($gap,'=');
            $parts=[preg_replace('/\h+$/uD','',substr($line,0,$equals)),substr($line,$equals)];
            return preg_replace('/\[blank\]/iu','[blank]',$parts);
        }
        $suffix='';
        if (preg_match('/^(\S+)(\h+)(.+)$/uD',$next,$split) && !preg_match('/^[:=.)]$/D',$split[3])) {
            $unit=rtrim($split[1],',;.');
            if ((stemStudioPrintedRequirements('___ '.$unit)['printedUnit']??null)===$unit) {
                // A single capital followed by a period can be a part
                // marker, and "A name" can begin the next label.
                if (preg_match('/^[A-Z]\.$/D',$split[1]) ||
                    ($split[1]==='A' && $split[2]===' ' && preg_match('/^\p{Ll}/u',$split[3]) &&
                    !isset(stemStudioPrintedRequirements(substr($line,$marks[0][$i+1][1]))['printedUnit']))) return null;
                $suffix=$space.$split[1];
                $next=$split[3];
                if (preg_match('/^(\S+)\h+\p{L}/u',$next,$word) &&
                    (stemStudioPrintedRequirements('___ '.$word[1])['printedUnit']??null)===$word[1]) return null;
            }
        }
        // An unknown prefix separated from the label, a compound unit
        // split across tokens or a connective can belong to either field.
        if (($suffix==='' && $space==='') || !preg_match($label,$next) ||
            preg_match('/^(?:and|or|then|while|where|with|per)\b|(?:\h{2,}|\t)(?=[\p{L}\d])/iu',$next) ||
            preg_match('~^(?:[^\h]*[/·^²³%°][^\h]*\h+\p{L}|\p{Ll}+\h+\p{Lu}\p{Ll}{2})~u',$next)) return null;
        $parts[]=substr($line,$start,$end-$start).$suffix;
        $start=$end+strrpos($gap,$next);
    }
    $parts[]=substr($line,$start);
    $labels=preg_replace('/\h+/u',' ',preg_replace(STEM_STUDIO_BLANK,'___',$parts));
    if (count(array_unique($labels))!==$count) return null;
    // The source blank lexer accepts mixed case. Canonicalise that token
    // only, keeping case-sensitive SI symbols and label text intact.
    return preg_replace('/\[blank\]/iu','[blank]',$parts);
}

// A printed measurement followed by a standalone writing task can have
// one blank but two answers. Accept one labelled value per line, a visible
// unit on each, and a single terminal request. Never consume a saved layout.
function stemStudioPlanMeasurementFollowup(array &$q,string $prompt,int $count): bool {
    if ($count<1 || $count>7 || !preg_match('/\b(?:explain|justify|variable)\b/iu',$prompt) ||
        !is_int($q['points']??null) || $q['points']<1 || $q['points']>9998 ||
        !empty($q['verified']) || !empty($q['answerVerified']) || !empty($q['sourceWarning']) ||
        array_diff(array_keys($q),['type','prompt','points','title','sourcePage','sourceLabel','worksheetImport',
            'approved','verified','answerVerified','verification','sourceWarning','referenceKey'])) return false;
    $lines=array_map('trim',preg_split('/\R/u',$prompt));
    if (count($lines)<=$count) return false;
    $parts=array_splice($lines,-1-$count);
    $intro=implode("\n",$lines);
    $plain=$parts;
    // A consecutive (a), (b) sequence is acceptable. Do not silently join
    // a numbered next exercise to the preceding line or skip a subpart.
    $marker=null;
    foreach ($parts as $i=>$part) {
        $marked=preg_match('/^(\([a-z]\)|[a-z][.)])\h+(.+)$/iuD',$part,$m);
        if (!$i && $marked) $marker=strtolower($m[1]);
        if (!$marked && $marker===null) continue;
        if (!$marked || $marker===null || !str_contains($marker,'a') ||
            strtolower($m[1])!==str_replace('a',chr(ord('a')+$i),$marker)) return false;
        $plain[$i]=$m[2];
    }
    $last=array_pop($plain);
    $explain='(?:(?:in\h+(?:one|a|two)\h+(?:complete\h+)?sentences?|briefly),?\h+)?'.
        '(?:explain|justify)\h+\pL[^;:=.!?]{1,200}';
    $control='(?:name|identify|state|give)\h+(?:one|a|an)\h+(?:(?:additional|other)\h+)?'.
        '(?:(?:control|controlled)\h+variable|variable\h+to\h+(?:control|keep\h+constant))\b[^;:=.!?]{0,120}';
    if (!preg_match('/^(?:'.$explain.'|'.$control.')[.!?]?$/iuD',$last) ||
        preg_match('/\b(?:and|then|also)\b/iu',$last) || stemStudioExtraFieldRequest($last)) return false;
    // Leave optional work, examples, extra questions, shared spaces and
    // dependencies on other items to the teacher. A common introduction
    // may state givens or directly qualify these printed responses.
    if (preg_match('/\b(?:optional|bonus|credit|points?|marks?|choose|select|pick|circle|either|unless|if|or|only|'.
        'any\h+of|steps?|examples?|sketch|draw|plot|balance|coefficient|bank|choices?|alternatives?|'.
        'workings?|worked|teacher|workspace|scratch|together|box(?:es)?|space|blanks?|label|'.
        'diagram|graph|figure|image|photo|page|table|chart|above|below|previous|next|'.
        'skip|ignore|unanswered|not\h+(?:required|for|answer)|'.
        '(?:single|one|same|combined)\h+(?:answer|response|paragraph|field|line))\b|→|[<>]/iu',
        preg_replace(STEM_STUDIO_BLANK,' ',$prompt)) || stemStudioPrintedCreditConflict($prompt,null) ||
        str_contains($intro,'?') || stemStudioPairedRequests($intro)) return false;
    foreach (preg_split('/(?<=[.!;])\h+|\R/u',$intro,-1,PREG_SPLIT_NO_EMPTY) as $line) {
        if (preg_match('/^(?:(?:calculate|find|measure|record|report|compute)\h+(?:each|both|all)\h+[\pL\h]{1,50}|'.
            'take\h+[\pL\h]{1,30}\h+to\h+be\h+(?:positive|negative)|use\h+the\h+(?:scale\h+)?readings)[.:]?$/iuD',$line)
            && !preg_match('/\b(?:and|then|also)\b/iu',$line)) continue;
        if (!preg_match('/[0-9]/',$line) || preg_match('/^(?:\(?[0-9a-z]{1,3}[.)]\h+|(?:answer|calculate|find|determine|'.
            'compute|write|record|list|name|identify|describe|measure|report|state|give|convert|please|show)\b)/iu',$line)) return false;
    }
    $seen=[];
    foreach ($plain as $entry) {
        $split=preg_split(STEM_STUDIO_BLANK,$entry);
        if (count($split)!==2 || !preg_match('/^([\pL\pN][\pL\pN\h()%°²³,\/-]{0,100})[:=]\h*$/uD',$split[0],$m) ||
            !preg_match('/\pL/u',$m[1]) || preg_match('/\b(?:and|then|also)\b/iu',$m[1]) ||
            ($unit=stemStudioPrintedUnit($entry))===null || !in_array(trim($split[1]),[$unit,$unit.'.'],true) ||
            !stemStudioBareNumberAllowed($intro."\n".$entry)) return false;
        $label=mb_strtolower(trim(preg_replace('/\h+/u',' ',$m[1])));
        if (isset($seen[$label])) return false;
        $seen[$label]=true;
    }
    $fields=array_fill(0,$count,['kind'=>'value','box'=>[]]);
    $fields[]=['kind'=>'written','box'=>[]];
    $layout=['parts'=>$parts,'responses'=>$fields,'kind'=>'none','owner'=>0,'box'=>[]];
    if (!stemStudioInventoryLayout($q,$layout,$intro)) return false;
    stemStudioHoldResponseLayout($q,_('Check each measurement and the separate written response.'));
    // Only the total was supplied. Even a later successful source audit
    // cannot certify this provisional allocation between values and prose.
    stemStudioHoldPrintedCredit($q);
    return true;
}

// This pass is for new transcriptions only. A cached or teacher-edited draft
// must not be converted just because its prose resembles a fill-in exercise.
function stemStudioPlanPrintedFields(array &$q): void {
    if (empty($q['worksheetImport']) || $q['type']!=='essay' || !empty($q['approved']) ||
        trim((string)($q['referenceKey']??''))!=='' || isset($q['responseLayout']) ||
        array_intersect(array_keys($q),['parts','pin','rubric','variants','bestOf','qid','tableCells','answerSeal'])) return;
    $prompt=trim($q['prompt']);
    $n=preg_match_all(STEM_STUDIO_BLANK,stemStudioWorksheetLiteralText($prompt));
    if (!$n || $n>12 || mb_strlen($prompt)>1900 || str_contains($prompt,'|')) return;
    if (stemStudioPlanMeasurementFollowup($q,$prompt,$n)) return;
    if ($n<2 ||
        stemStudioRequestsWork($prompt) || preg_match('/\b(?:balance|balancing|coefficient|optional|choose|explain|justify|reasoning|any\s+of|either|proof|sketch|draw)\b|→|->/iu',$prompt) ||
        (stemStudioResponsePlan($q)[0]['kind']??null)==='cell') return;
    $lines=preg_split('/\R/u',$prompt);
    $intro=[];
    $prompts=[];
    foreach ($lines as $line) {
        if (!trim($line)) continue;
        if (!preg_match(STEM_STUDIO_BLANK,$line)) {
            if ($prompts) return; // A note or heading may qualify a different field.
            $intro[]=$line;
            continue;
        }
        // Split inline entries only at explicit independent labels. Keep units
        // and mathematical markup in their original field.
        $segments=stemStudioPrintedLine(trim($line));
        if (!$segments) return;
        foreach ($segments as $segment) {
            if (preg_match_all(STEM_STUDIO_BLANK,$segment)!==1 ||
                !preg_match('/[\p{L}\d]/u',preg_replace(STEM_STUDIO_BLANK,'',$segment))) return;
            $prompts[]=trim($segment);
        }
    }
    if (count($prompts)!==$n || count(array_unique($prompts))!==$n) return;
    $q['type']='multipart';
    $q['prompt']=$intro ? implode("\n",$intro) : _('Complete each part.');
    $q['parts']=stemStudioPlanWrittenParts($prompts,$q['points']);
    stemStudioHoldResponseLayout($q,_('Check the separate response fields against the printed blanks.'));
}

// Retain every top-level index until page ownership and source comparison are
// complete. An explicit multipart structure has priority over text inference.
function stemStudioPlanWorksheet(array &$draft): void {
    stemStudioDistributeDiagramKeys($draft['questions'],true);
    foreach ($draft['questions'] as &$item) {
        if (empty($item['worksheetImport']) || !empty($item['approved'])) continue;
        stemStudioPlanBalance($item);
        stemStudioPlanPrintedFields($item);
        if (stemStudioUnassignedPrompt($item)) stemStudioHoldResponseLayout($item,
            _('The shared prompt contains a blank with no answer field. Move it into a part or add a part before assigning.'));
    }
    unset($item);
}
