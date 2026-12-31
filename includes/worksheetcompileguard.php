<?php
require_once __DIR__.'/sanitize.php';
require_once __DIR__.'/worksheetblanks.php';
require_once __DIR__.'/worksheettable.php';
require_once __DIR__.'/worksheetparts.php';
require_once __DIR__.'/worksheetimportfields.php';
require_once __DIR__.'/worksheetresponseplan.php';
require_once __DIR__.'/worksheetlabelcontext.php';

// The last import step. Every card goes through the compiler publishing uses.
// A card that fails is rearranged only where nothing has to be guessed, and
// otherwise keeps a reason naming what the teacher has to fix. No answer is
// written here, and a changed card always returns to teacher review.

// The compiler's own complaint, or null. Approval is assumed, so the
// ordinary review requirement is not mistaken for a broken card.
function stemStudioImportCompileError(array $item): ?string {
    // Loaded on first use, after any caller has loaded its own copy.
    if (!function_exists('stemStudioCompileQuestion')) require_once __DIR__.'/stemstudioauthor.php';
    $copy=stemStudioPrivatePreviewItem($item);
    try {
        stemStudioCompileQuestion($copy,true);
        stemStudioDraftRubricOverrides($copy,false);
    } catch (InvalidArgumentException $e) {
        return $e->getMessage();
    } catch (Throwable $e) {
        error_log('Studio import compile check: '.get_class($e).': '.$e->getMessage());
        return _('The question builder could not read this question.');
    }
    return null;
}

// Cells of a printed chart, each named by its row and column, rebuilt as one
// response table. Every blank needs exactly one owner, or nothing changes.
// Returns null unless the chart and the fields correspond completely.
function stemStudioChartCells(string $prompt,array $fields): ?array {
    $table=stemStudioPromptTable($prompt,2,STEM_STUDIO_TABLE_MAX_CELLS);
    if (!$table || !empty($table['lettered']) || isset($table['requestPrompt']) ||
        stemStudioAdditionalTableBlanks($table['directions'])) return null;
    $rows=$table['rows'];
    $words=static function (string $text): string {
        preg_match_all('/[\p{L}\p{N}#%]+|[+−-]/u',preg_replace(STEM_STUDIO_BLANK,' ',str_replace('**','',$text)),$m);
        return implode(' ',$m[0]);
    };
    $names=[];
    foreach ($table['blanks'] as $k=>[$r,$c]) {
        $row=$words($rows[$r][0]);
        $column=$words($rows[0][$c]);
        if ($column==='') return null;
        // A row with no name can still be asked for by its number.
        if ($row==='') continue;
        // A field may name its row by the first heading too: "Wave A".
        $head=$words($rows[0][0]);
        foreach (array_merge([$row.' '.$column,$column.' '.$row],
            $head!=='' ? [$head.' '.$row.' '.$column] : []) as $name) {
            if (isset($names[$name]) && $names[$name]!==$k) return null;
            $names[$name]=$k;
        }
    }
    $cells=[];
    foreach ($fields as $field) {
        if (!in_array($field['type']??'',['essay','string','number'],true) || !is_string($field['prompt']??null)) return null;
        $asked=[];
        foreach (preg_split('/\R/u',trim($field['prompt'])) as $line) {
            $said=' '.$words($line).' ';
            $k=$names[trim($said)]??null;
            if ($k===null && preg_match('/\bRow (\d{1,2})\b.*[,:]\h*([^,:]+?)\h*:\h*(?:_{2,}|\[blank\])\h*$/iuD',$line,$at)) {
                $numbered=array_keys(array_filter($table['blanks'],static fn($b)=>
                    $b[0]===(int)$at[1] && $words($rows[0][$b[1]])===$words($at[2])));
                if (count($numbered)===1) $k=$numbered[0];
            }
            if ($k===null) {
                // A wordier name still names one cell when only one blank has
                // both its row and its column in it.
                $hits=[];
                if (!preg_match('/\bRow \d/iu',$line)) foreach ($table['blanks'] as $n=>[$r,$c]) {
                    $row=$words($rows[$r][0]);
                    $column=$words($rows[0][$c]);
                    if (str_contains($said,' '.$row.' ') && str_contains($said,' '.$column.' ')) $hits[]=$n;
                }
                if (count($hits)===1) $k=$hits[0];
            }
            if ($k===null || isset($cells[$k]) || isset($asked[$k]) || preg_match_all(STEM_STUDIO_BLANK,$line)>1) return null;
            $asked[$k]=true;
        }
        $key=$field[['essay'=>'referenceKey','string'=>'blankanswer','number'=>'number'][$field['type']]]??'';
        if (!is_scalar($key)) return null;
        $key=trim((string)$key);
        $answers=[];
        if ($key!=='' && count($asked)===1) $answers[array_key_first($asked)]=$key;
        elseif ($key!=='') {
            // A field holding several cells names each answer by its heading.
            foreach (preg_split('/\R/u',$key) as $line) {
                if (!preg_match('/^([^:]+):\h*(.*)$/uD',trim($line),$m)) return null;
                $hits=array_values(array_filter(array_keys($asked),static function ($k) use ($m,$words,$table,$names) {
                    [$r,$c]=$table['blanks'][$k];
                    return $words($m[1])===$words($table['rows'][0][$c]) || ($names[$words($m[1])]??null)===$k;
                }));
                if (count($hits)!==1 || isset($answers[$hits[0]])) return null;
                $answers[$hits[0]]=trim($m[2]);
            }
        }
        foreach (array_keys($asked) as $k) $cells[$k]=['answer'=>$answers[$k]??'','type'=>$field['type']];
    }
    if (count($cells)!==count($table['blanks'])) return null;
    ksort($cells);
    return ['table'=>$table,'cells'=>$cells];
}

// A repair never turns a teacher-graded answer into an automatic one.
function stemStudioChartTable(array $q,array $table,array $cells): ?array {
    $rows=$table['rows'];
    foreach ($table['blanks'] as $k=>[$r,$c]) {
        $answer=$cells[$k]['answer']??'';
        if (mb_strlen($answer)>120) return null;
        $rows[$r][$c]=['answer'=>$answer];
        if ($answer==='' || ($cells[$k]['type']??'essay')==='essay') $rows[$r][$c]['grading']='written';
    }
    foreach ($rows as &$row) foreach ($row as &$cell)
        if (is_string($cell) && preg_match('/^(?:_{2,}|\[blank\])$/iD',$cell)) $cell='';
    unset($row,$cell);
    $q['points']=stemStudioSourceTablePoints($q)??count($table['blanks']);
    $q['type']='table';
    $q['prompt']=$table['directions']!==''?$table['directions']:_('Complete the table.');
    $q['table']=['rows'=>$rows];
    unset($q['parts'],$q['referenceKey'],$q['tableCells'],$q['responseLayout'],$q['pin'],$q['sharedResponses']);
    return $q;
}

function stemStudioRepairChart(array $q): ?array {
    if (!is_string($q['prompt']??null) || !str_contains($q['prompt'],'|') || isset($q['bestOf']) || !empty($q['variants'])) return null;
    if (($q['type']??'')==='multipart') {
        $found=is_array($q['parts']??null)?stemStudioChartCells($q['prompt'],$q['parts']):null;
    } elseif (($q['type']??'')==='essay' && trim((string)($q['referenceKey']??''))==='' &&
        !array_intersect_key($q,['rubric'=>1,'sketch'=>1,'tableCells'=>1,'pin'=>1])) {
        // One box for a whole chart: give every blank its own field.
        $table=stemStudioPromptTable($q['prompt'],2,STEM_STUDIO_TABLE_MAX_CELLS);
        $found=$table && empty($table['lettered']) && !isset($table['requestPrompt']) && stemStudioTableIsTask($table)
            ? ['table'=>$table,'cells'=>[]] : null;
    } else return null;
    if (!$found) return null;
    $next=stemStudioChartTable($q,$found['table'],$found['cells']);
    return $next===null?null:['item'=>$next,'note'=>_('The chart now has one answer field for each blank cell.')];
}

// Shared blanks which the parts ask for again, one part to each blank.
function stemStudioRepairSharedBlanks(array $q): ?array {
    if (!stemStudioParentBlank($q) || !is_array($q['parts']??null) || isset($q['sharedResponses']) ||
        !is_string($q['prompt']??null)) return null;
    $prompts=array_column($q['parts'],'prompt');
    if (count($prompts)!==count($q['parts']) || count(array_filter($prompts,'is_string'))!==count($prompts)) return null;
    $shared=stemStudioOwnedSharedBlanks([$q['prompt']],$prompts);
    if ($shared===null) return stemStudioRepairNamedBlanks($q);
    if ($shared[0]===$q['prompt']) return null;
    $q['prompt']=trim($shared[0])!==''?trim($shared[0]):_('Complete each part.');
    return ['item'=>$q,'note'=>_('Blanks repeated in the shared directions were removed; each still has its own part.')];
}

// Blanks in a printed table which cannot be rebuilt as a response table (rows
// with no name or the same name). When the parts with a blank of their own
// match the table's blanks one for one and each names a column, the table
// stays as a reference with its gaps written out.
function stemStudioRepairTabledBlanks(array $q): ?array {
    $columns=[];
    $blanks=0;
    foreach (preg_split('/\R/u',$q['prompt']) as $line) {
        $n=preg_match_all(STEM_STUDIO_BLANK,$line);
        if (substr_count($line,'|')<1) {
            if ($n) return null;
            continue;
        }
        $blanks+=$n;
        if (!$n) foreach (explode('|',$line) as $cell)
            if (mb_strlen(trim($cell,' *'))>2) $columns[]=mb_strtolower(trim($cell,' *'));
    }
    // Parts numbered one for one with the table's rows cover it too, whatever
    // its column headings are.
    $rows=[];
    foreach ($q['parts'] as $part)
        if (preg_match('/\brow\h*(\d{1,2})\b/iu',$part['prompt'],$m) && preg_match(STEM_STUDIO_BLANK,$part['prompt']))
            $rows[(int)$m[1]]=true;
    $lines=preg_grep('/\|.*(?:_{2,}|\[blank\])|(?:_{2,}|\[blank\]).*\|/iu',preg_split('/\R/u',$q['prompt']));
    if ($blanks && $blanks===count($lines) && count($rows)===$blanks && max(array_keys($rows))===$blanks &&
        count($q['parts'])===$blanks) {
        $q['prompt']=preg_replace(STEM_STUDIO_BLANK,'(blank)',$q['prompt']);
        return ['item'=>$q,'note'=>_('The table shows (blank) in each gap; each gap has its own labelled part.')];
    }
    $seen=[];
    foreach ($q['parts'] as $part) {
        if (!preg_match(STEM_STUDIO_BLANK,$part['prompt'])) continue;
        $text=mb_strtolower($part['prompt']);
        // A part may name only the start of a long column heading.
        $label=trim(preg_replace(['/^\h*\d+[.)]\h*/u','/\h*:?\h*(?:_{2,}|\[blank\]).*$/su'],'',$text),' :*');
        if (isset($seen[$text]) || !array_filter($columns,static fn($c)=>str_contains($text,$c) ||
            (mb_strlen($label)>=6 && str_starts_with($c,$label.' ')))) return null;
        $seen[$text]=true;
    }
    if (!$blanks || count($seen)!==$blanks) return null;
    $q['prompt']=preg_replace(STEM_STUDIO_BLANK,'(blank)',$q['prompt']);
    return ['item'=>$q,'note'=>_('The table shows (blank) in each gap; each gap has its own labelled part.')];
}

// Written parts which each say which blank they answer, or quote the words
// around it, cover the sentence whatever wording the reader chose. A part with
// blanks of its own which are not in the sentence is a separate task.
function stemStudioRepairNamedBlanks(array $q): ?array {
    $plain=static fn(string $text)=>mb_strtolower(trim(preg_replace(['/_{2,}|\[blank\]/iu','/\s+/u'],['_',' '],$text)));
    $sentence=$plain($q['prompt']);
    if ($tabled=stemStudioRepairTabledBlanks($q)) return $tabled;
    $covering=0;
    foreach ($q['parts'] as $part) {
        if (($part['type']??null)!=='essay') return null;
        // Its question number is not part of the quoted words.
        $text=preg_replace('/^\d{1,3}[.)] /u','',$plain($part['prompt']));
        if (preg_match('/\bblank\b/u',$text) || (str_contains($text,'_') && str_contains($sentence,$text))) ++$covering;
    }
    if ($covering<preg_match_all(STEM_STUDIO_BLANK,$q['prompt'])) return null;
    $q['prompt']=preg_replace(STEM_STUDIO_BLANK,'(blank)',$q['prompt']);
    return ['item'=>$q,'note'=>_('The sentence now reads (blank) where the page had a line; each blank has its own part.')];
}

// A copied "Context from Question N" already states the givens. Point to
// that copy instead of a question number which may move. Every given of the
// named question must be present, and nothing may depend on its answer.
function stemStudioRepairContext(array $q,array $questions): ?array {
    if (!stemStudioDependsOnProblem($q) || !is_string($q['prompt']??null)) return null;
    $head='/^Context from (?:question|exercise|problem) (\d{1,3}[a-z]?)(?:\h*\(for reference only\))?\h*(?::\h*|\R)/imu';
    $texts=[$q['prompt'],...array_values(array_filter(array_column($q['parts']??[],'prompt'),'is_string'))];
    if (!preg_match($head,implode("\n",$texts),$m)) return null;
    $n=$m[1];
    $named=array_values(array_filter($questions,static fn($other)=>
        ($other['sourcePage']??null)===($q['sourcePage']??null) && is_string($other['prompt']??null) &&
        preg_match('/ · '.preg_quote($n,'/').'$/uD',(string)($other['title']??''))));
    if (count($named)!==1 || (!empty($named[0]['diagram']) && empty($q['diagram']))) return null;
    $plain=static fn(string $s)=>trim(preg_replace('/\s+/u',' ',$s));
    $here=$plain(implode("\n",$texts));
    foreach (preg_split('/\R|(?<=[.?!])\h+/u',$named[0]['prompt']) as $sentence) {
        $sentence=$plain($sentence);
        if ($sentence!=='' && !str_ends_with($sentence,'?') && !str_contains($here,$sentence)) return null;
    }
    $word='(?:question|exercise|problem)';
    $ref=preg_quote($n,'/');
    if (preg_match('/\b(?:answer|result|solution|response|work|calculation|value|data|graph|diagram|table|figure)s?\b'.
        '[^.?!\n]{0,40}\b'.$word.'\s*#?\s*'.$ref.'\b/iu',$here)) return null;
    $change=static fn(string $text)=>preg_replace(
        ['/^Context from '.$word.' '.$ref.'(?:\h*\(for reference only\))?\h*:\h*/imu',
         '/^Context from '.$word.' '.$ref.'(?:\h*\(for reference only\))?\h*$/imu',
         '/\b(from|in|of) (?:the )?'.$word.'\s*#?\s*'.$ref.'\b/iu'],
        ['Context: ','Context:','$1 the context above'],$text);
    $q['prompt']=$change($q['prompt']);
    foreach ($q['parts']??[] as $i=>$part)
        if (is_string($part['prompt']??null)) $q['parts'][$i]['prompt']=$change($part['prompt']);
    if (stemStudioDependsOnProblem($q)) return null;
    return ['item'=>$q,'note'=>sprintf(_('References to question %s now point to the context copied into this question.'),$n)];
}

// A field with no key cannot be auto-graded. Only that field changes to
// teacher grading; its neighbours keep their keys and their grading. Table
// cells stay unconfirmed, so key recovery can still find them.
function stemStudioRepairEmptyKeys(array $q): ?array {
    $keys=['string'=>'blankanswer','number'=>'number','numfunc'=>'expression','chemeqn'=>'equation'];
    $empty=static fn($v)=>$v===null || (is_string($v) && trim($v)==='');
    $teacher=static function (array $field) use ($keys,$empty): ?array {
        $type=$field['type']??'';
        if (!isset($keys[$type]) || !$empty($field[$keys[$type]]??null) || !empty($field['variants'])) return null;
        $others=array_filter([$field['blankalt1']??'',$field['blankalt2']??''],static fn($v)=>is_string($v) && trim($v)!=='');
        foreach (['blankanswer','blankalt1','blankalt2','casesensitive','number','units','tolerance','sigfigs',
            'expression','variables','equation','exactUnit','scientificInput'] as $name) unset($field[$name]);
        $field['type']='essay';
        if ($others) $field['referenceKey']=implode(' / ',$others);
        return $field;
    };
    $named=$kept=[];
    if (($q['type']??'')==='multipart') {
        foreach ($q['parts']??[] as $i=>$part) {
            if (!is_array($part) || ($next=$teacher($part))===null) continue;
            // A long label set allows no written box placed on the picture.
            if (count($q['parts'])>12) unset($next['pin']);
            if (!isset($next['referenceKey']) && is_string($q['writerDrafts'][$i]??null)) {
                $next['referenceKey']=$q['writerDrafts'][$i];
                $kept[]=sprintf(_('part %d'),$i+1);
            }
            $q['parts'][$i]=$next;
            $named[]=sprintf(_('part %1$d (%2$s)'),$i+1,mb_strimwidth(trim($part['prompt']??''),0,40,'…'));
        }
    } elseif (($next=$teacher($q))!==null) {
        $q=$next;
        $named[]=_('this question');
    }
    if (!$named) return null;
    unset($q['writerDrafts']);
    $note=sprintf(_('No answer key was found for %s, so it is set to teacher grading. Add the answer before approving.'),
        implode('; ',$named));
    if ($kept && count($kept)===count($named)) {
        $note=_('Check the suggested private references for the written fields before approving. Grade these fields manually.');
        if (preg_match('/\b(?:in (?:either|any) order|order (?:does not|doesn.t) matter)\b/iu',$q['prompt']??''))
            $note.=' '._('Check the answers that may be given in either order together.');
    } elseif ($kept) $note.=' '.sprintf(_('The suggested answer for %s is kept as a private reference. Check it first.'),implode(', ',$kept));
    return ['item'=>$q,'note'=>$note];
}

// Answer spaces which the importer left sharing one box: a whole chart, or a
// group too long for separate parts. A sentence or equation with several
// blanks has its own notice. Describes each field; '' when there are none.
function stemStudioPackedFields(array $q): string {
    $fields=($q['type']??'')==='multipart' ? ($q['parts']??[]) : (($q['type']??'')==='essay'?[$q]:[]);
    $grouped=str_contains((string)($q['sourceWarning']??''),
        _('Check the grouped responses and points. Grade this question manually.'));
    $packed=[];
    foreach ($fields as $i=>$field) {
        if (!is_array($field) || !is_string($field['prompt']??null) ||
            !in_array($field['type']??'',['essay','string','number','numfunc'],true)) continue;
        $prompt=stemStudioWorksheetLiteralText($field['prompt']);
        if (str_contains($prompt,'|')) $prompt=stemStudioWithoutWorkGrids($prompt);
        $blanks=preg_match_all(STEM_STUDIO_BLANK,$prompt);
        $table=$blanks>1 && str_contains($prompt,'|') ? stemStudioPromptTable($prompt,2,STEM_STUDIO_TABLE_MAX_CELLS) : null;
        $count=max($grouped || ($table && stemStudioTableIsTask($table))?$blanks:0,
            preg_match_all('/^Source response \d+ · /mu',(string)($field['referenceKey']??'')));
        if ($count<2) continue;
        $packed[]=($q['type']??'')==='multipart' ? sprintf(_('part %1$d holds %2$d'),$i+1,$count)
            : sprintf(_('the answer box holds %d'),$count);
    }
    return implode(', ',$packed);
}

// Name the field in a compiler message which does not already.
function stemStudioBlockedField(array $q,string $error): string {
    if (preg_match('/^Part \d+/u',$error)) return $error;
    if (stemStudioUnassignedPrompt($q)) {
        foreach (preg_split('/\R/u',(string)$q['prompt']) as $line)
            if (preg_match(STEM_STUDIO_BLANK,$line))
                return sprintf(_('Shared directions, blank in “%s”: %s'),mb_strimwidth(trim($line),0,60,'…'),$error);
    }
    if (stemStudioDependsOnProblem($q)) {
        foreach ($q['parts']??[] as $i=>$part)
            if (stemStudioDependsOnProblem(['worksheetImport'=>true,'title'=>$q['title']??'','prompt'=>$part['prompt']??'']))
                return sprintf(_('Part %d prompt: %s'),$i+1,$error);
        return sprintf(_('Question prompt: %s'),$error);
    }
    return sprintf(_('%1$s: %2$s'),($q['type']??'')==='table'?_('Table cells'):
        (($q['type']??'')==='multipart'?_('Question and its parts'):_('Question and its answer field')),$error);
}

function stemStudioGuardWarn(array &$q,string $notice): void {
    if (!str_contains($q['sourceWarning']??'',$notice))
        $q['sourceWarning']=trim($notice.' '.($q['sourceWarning']??''));
}

// A reason which holds only while the card stays as it is. It is recorded,
// so that a later pass can take it back before judging the card again.
function stemStudioGuardReason(array &$q,string $notice): void {
    if (str_contains($q['sourceWarning']??'',$notice)) return;
    stemStudioGuardWarn($q,$notice);
    // The figure and segment builders reject a field they do not know, so
    // those cards carry the reason without the record.
    if (!str_starts_with((string)($q['type']??''),'figure') && ($q['graph']['mode']??null)!=='segments')
        $q['compileHold']['notices'][]=$notice;
}

function stemStudioGuardClear(array &$q): void {
    $hold=$q['compileHold']??null;
    if (!is_array($hold)) return;
    unset($q['compileHold']);
    foreach ($hold['notices']??[] as $notice)
        $q['sourceWarning']=trim(str_replace([$notice.' ',$notice],'',$q['sourceWarning']??''));
    if (($q['sourceWarning']??null)==='') unset($q['sourceWarning']);
    // Check marks return only to the exact content which earned them.
    if (isset($hold['flags'],$q['answerSeal']) && stemStudioAnswerSeal($q)===$q['answerSeal'])
        foreach ($hold['flags'] as $flag=>$value) $q[$flag]=$value;
}

// A changed or packed card is never left marked as checked or approved.
function stemStudioGuardHold(array &$q): void {
    unset($q['answerCheck'],$q['answerSeal'],$q['sourceCheck'],$q['sourceGridSeal']);
    $q['approved']=$q['verified']=$q['answerVerified']=false;
    $q['verification']='';
}

// A card which cannot be assigned keeps its content and seals. It loses its
// check marks meanwhile, because the editor hides warnings on a checked card.
function stemStudioGuardBlock(array &$q,string $notice): void {
    $sealed=is_string($q['answerSeal']??null) && stemStudioAnswerSeal($q)===$q['answerSeal'];
    $flags=array_intersect_key($q,['verified'=>1,'answerVerified'=>1,'verification'=>1]);
    $q['approved']=$q['verified']=$q['answerVerified']=false;
    $q['verification']='';
    stemStudioGuardReason($q,$notice);
    if ($sealed && isset($q['compileHold'])) $q['compileHold']['flags']=$flags;
}

// Teacher work is never touched. Running this again changes nothing.
function stemStudioGuardCompile(array &$draft): void {
    $questions=$draft['questions']??null;
    if (!is_array($questions) || !array_is_list($questions)) return;
    $blocked=[];
    foreach ($questions as $i=>$original) {
        if (!is_array($original) || ($original['worksheetImport']??null)!==true || !empty($original['approved']) ||
            isset($original['qid'])) continue;
        stemStudioGuardClear($original);
        $q=$original;
        $first=$error=stemStudioImportCompileError($q);
        $notes=[];
        if ($error!==null || stemStudioPackedFields($q)!=='') {
            foreach (['stemStudioRepairChart','stemStudioRepairSharedBlanks','stemStudioRepairContext',
                'stemStudioRepairEmptyKeys'] as $repair) {
                if ($error===null && ($repair!=='stemStudioRepairChart' || stemStudioPackedFields($q)==='')) break;
                if (!($fixed=$repair($q,$questions))) continue;
                $q=$fixed['item'];
                $notes[]=$fixed['note'];
                $error=stemStudioImportCompileError($q);
            }
        }
        if ($error!==null) {
            // Keep the card as it was read, so nothing is half changed.
            $q=$original;
            $blocked[$i]=$first??$error;
        } elseif ($notes) {
            // These warnings describe what was just repaired.
            $resolved=[];
            if ($q['type']==='table') $resolved=[_('Check the grouped responses and points. Grade this question manually.')];
            if (!stemStudioParentBlank($q))
                $resolved[]=_('The shared prompt contains a blank with no answer field. Move it into a part or add a part before assigning.');
            if (!stemStudioDependsOnProblem($q))
                $resolved[]=_('Check the reference to another problem and include its required information here.');
            if (isset($q['sourceWarning']))
                $q['sourceWarning']=trim(preg_replace('/ {2,}/',' ',str_replace($resolved,'',$q['sourceWarning'])));
            stemStudioGuardWarn($q,implode(' ',$notes).' '._('Check this changed question before approving.'));
            stemStudioGuardHold($q);
        }
        if (($packed=stemStudioPackedFields($q))!=='') {
            stemStudioGuardHold($q);
            stemStudioGuardReason($q,sprintf(_('Several answer spaces share one field: %s. Give each its own part, or approve it as one written answer.'),$packed));
        }
        $draft['questions'][$i]=$q;
    }
    foreach ($blocked as $i=>$error) stemStudioGuardBlock($draft['questions'][$i],
        sprintf(_('Cannot be assigned yet. %s'),stemStudioBlockedField($draft['questions'][$i],$error)));
    // Label cards are checked against one another, like publishing does.
    foreach (stemStudioLabelContextProblems($draft['questions']) as $i=>$problem) {
        if (isset($blocked[$i]) || !empty($draft['questions'][$i]['approved'])) continue;
        stemStudioGuardBlock($draft['questions'][$i],sprintf(_('Cannot be assigned yet. %s'),sprintf(_('Question prompt: %s'),$problem)));
    }
}
