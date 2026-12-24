"""Compare saved worksheet recovery in two local checkouts, entirely offline.

    python3 tests/stemstudio_recovery_replay.py BASELINE CORPUS --through N
    # Optionally add --image LOCAL_TAG to use an installed Podman PHP image.

Reads CORPUS/confirm-*/*-primary/0/draft.json up to and including run N.
Use a completed-run cutoff. Neither checkout nor the corpus is modified.
This measures structure only, without grading historic answers. In normal
mode, prior model checks are untrusted. --simulate-checks exercises the local
paths for stamped answers but cannot measure live readiness. "ready" counts
individual verification or approval flags. "nativeReady" also requires the
original, unmodified set of questions to pass the native check for that item.
"nativeReadyDrafts" requires every item to pass. "scored" probes a separate
teacher-approved copy of each question, including held questions.

Issues contain [draft ordinal, question ordinal, reason] in lexicographic
path order. Indices start at one. Question zero refers to a whole draft.
Fields are actual responses after recovery. Keyed counts populated values,
including pre-existing placeholder table cells, which are listed separately.
Exit codes are 0 for a clean comparison, 1 for reported issues (including
held table cells that still prevent compilation), and 2 for a failed replay.
"""
import argparse
from collections import Counter
from hashlib import sha256
import json
import os
from pathlib import Path
import re
import secrets
import shutil
import subprocess
import sys
import tempfile

ROOT = Path(__file__).resolve().parents[1]


class ReplayError(ValueError):
    """An error that contains no worksheet data or input paths."""


# Do not load a site's config or trust historical signatures offline. The
# optional second mode simulates a valid check in memory with a disposable
# secret. Neither the re-signed drafts nor any answers leave the subprocess.
PHP = r"""
require_once 'includes/sanitize.php';
require_once 'includes/stemstudio.php';
require_once 'includes/stemstudioauthor.php';
require_once 'includes/stemstudioconversion.php';
require_once 'includes/worksheetdrawing.php';
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$CFG['GEN']['filesigsecret']=random_bytes(32);
[$salt,$simulate]=json_decode(fgets(STDIN),true,32,JSON_THROW_ON_ERROR);
function fingerprint($value) {
    return hash_hmac('sha256',json_encode($value,JSON_THROW_ON_ERROR),$GLOBALS['salt']);
}
function replayFields(array $q): array {
    $keys=[];
    if ($q['type']==='table') {
        // Count empty answer objects too. The native compiler rejects them,
        // but one held cell must not hide the rest of the grid from review.
        foreach ($q['table']['rows'] as $r=>$row) foreach ($row as $c=>$cell)
            if (!is_string($cell)) $keys[$r.','.$c]=$cell['answer']??'';
    } else {
        foreach ($q['type']==='multipart'?$q['parts']:[$q] as $i=>$part) {
            $name=match($part['type']) {
                'number'=>'number','numfunc'=>'expression','chemeqn'=>'equation','string'=>'blankanswer',
                'essay'=>'referenceKey','choices','multans'=>'correct','matching'=>'match1','trig'=>'wave',
                default=>throw new UnexpectedValueException()
            };
            $value=$part[$name]??'';
            if (in_array($part['type'],['multans','matching'],true) && trim((string)$value)!=='') {
                $fields=preg_grep($part['type']==='multans'?'/^correct[2-6]?$/D':'/^match[1-4]$/D',array_keys($part));
                $set=array_intersect_key($part,array_flip($fields));
                ksort($set);
                $value=fingerprint($set);
            }
            if ($name==='referenceKey' && (stemStudioQuestionTree((string)$value) ||
                in_array(trim((string)$value),['[]','{}','[[]]','null','[blank]'],true))) $value='';
            $keys['p'.$i]=$value;
        }
    }
    return array_map(fn($v)=>preg_match('/\S/u',(string)$v)?fingerprint((string)$v):null,$keys);
}
// Do not assume that a filled reference table follows the prompt order.
// Require a unique printed match for each response row. A question mark
// represents an explicitly missing answer, never a gradeable literal.
function replayGridAnswers(array $q,array $rows,array $header): ?array {
    $answers=$q['tableCells']??null;
    if (!is_array($answers)) {
        if (empty($q['referenceKey'])) return null;
        $text=preg_split('/\R/u',trim($q['referenceKey']));
        $head=array_shift($text);
        if (preg_match('/^Columns:\h*(.+?)\.?$/iuD',$head,$m)) $names=explode(',',$m[1]);
        else {
            $names=array_map('trim',explode('|',trim($head)));
            if (reset($names)==='' && end($names)==='') $names=array_slice($names,1,-1);
        }
        // Givens cannot distinguish two all-blank columns. Require their
        // printed headings to agree independently, in the same order.
        $normal=static fn($s)=>match ($v=mb_strtolower(trim($s))) {
            'element name','name of element'=>'element','element symbol'=>'symbol',default=>$v
        };
        $labels=array_map($normal,$header);
        if (count(array_unique($labels))!==count($labels) || $labels!==array_map($normal,$names)) return null;
        $lines=[];
        foreach ($text as $line) {
            if (!str_contains($line,'|')) continue;
            $row=array_map('trim',explode('|',trim($line)));
            if (reset($row)==='' && end($row)==='') $row=array_slice($row,1,-1);
            $lines[]=$row;
        }
        $answers=$used=[];
        foreach ($rows as $row) {
            if (!array_filter($row,'is_string')) return null;
            $match=null;
            foreach ($lines as $index=>$line) {
                if (count($line)!==count($row)) continue;
                foreach ($row as $c=>$v) if (is_string($v) && $line[$c]!==$v) continue 2;
                if ($match!==null || isset($used[$index])) return null;
                $match=$line;
                $used[$index]=true;
            }
            if (!$match) return null;
            foreach ($row as $c=>$v) if (is_array($v)) $answers[]=$match[$c];
        }
    }
    return array_map(static function($value) {
        $answer=trim(is_array($value)?($value['answer']??''):$value);
        return $answer==='' || preg_match('/\?|_{2,}|\[blank\]|^(?:unknown|review|undetermined|not enough information|null)$/iuD',$answer)?
            null:fingerprint($answer);
    },$answers);
}
// Independently compare the source transcription with native grids. A true
// split repeats only the header and leading worked examples. Every data row
// must retain its printed values and blank locations, once, in source order.
function replayGrid(array $q): ?array {
    $native=$q['type']==='table';
    if ($native) {
        $rows=$q['table']['rows'];
        $directions=$q['prompt'];
    }
    elseif ($q['type']==='essay' && str_contains($q['prompt'],'|')) {
        $rows=$intro=[];
        foreach (preg_split('/\R/u',$q['prompt']) as $line) {
            if (!str_contains($line,'|')) { $intro[]=$line; continue; }
            $cells=array_map('trim',explode('|',trim($line)));
            if (reset($cells)==='' && end($cells)==='') $cells=array_slice($cells,1,-1);
            $rows[]=preg_replace('/^\*\*(.+)\*\*$/u','$1',$cells);
        }
        $directions=trim(implode("\n",$intro))?:_('Complete the table.');
    } else return null;
    $base=$data=[];
    $count=0;
    foreach ($rows as $r=>$row) {
        $given=true;
        foreach ($row as $c=>$cell) {
            if (!$r) continue;
            if ($native) {
                if (!is_array($cell)) continue;
                $label=$cell['label']??'';
            } elseif (preg_match('/^(?:([A-Za-z0-9]{1,3}[.)])\h*)?(?:_{2,}|\[blank\]|)$/iD',$cell,$m))
                $label=$m[1]??'';
            else continue;
            $row[$c]=['blank'=>$label];
            $count++;
            $given=false;
        }
        if (!$given) $data[]=$row;
        elseif ($data) return null;
        else $base[]=$row;
    }
    if (!$data || (!$native && $count<2)) return null;
    $duplicate=false;
    $image=$q['diagram']??[];
    if (!$native && ($image['source']??'')==='geometry-diagram' &&
        !array_diff(array_keys($image),['id','source','params','alt']) && ($drawing=stemStudioTableDrawing($q['prompt']))) {
        $params=$image['params']??[];
        $legacy=is_array($params) && array_keys($params)===['diagram'] &&
            $params['diagram']===$drawing['params']['diagram'] &&
            in_array($image['alt']??'',['','Worksheet table',_('Worksheet table')],true);
        $duplicate=$params===$drawing['params'] || $legacy;
    }
    return ['native'=>$native,'rows'=>array_map('fingerprint',$data),'fields'=>$count,'duplicate'=>$duplicate,
        'answers'=>$native?null:replayGridAnswers($q,$data,$base[0]??[]),'examples'=>count($base)-1,
        'master'=>trim($q['referenceKey']??'')!==''?fingerprint($q['referenceKey']):null,
        'range'=>$q['table']['sourceRows']??null,
        'header'=>fingerprint([$q['sourcePage']??null,$q['sourceLabel']??null,$base,$directions])];
}
function replayLabels(array $q): ?array {
    if (!preg_match('/^Page (\d+) · (\d+)$/uD',$q['title']??'',$title) ||
        $title[1]!==strval($q['sourcePage']??'')) return null;
    $answers=[];
    foreach (preg_split('/\R/u',trim($q['referenceKey']??'')) as $line) {
        if (!preg_match('/^(\d+)\.\h+(.+)$/uD',$line,$m) || isset($answers[$m[1]])) {
            $answers=[];
            break;
        }
        $answers[$m[1]]=fingerprint(trim($m[2]));
    }
    preg_match('/(?:^|\R)Label (\d+): ___$/uD',$q['prompt']??'',$tag);
    return ['number'=>$title[2],'tag'=>$tag[1]??null,'answers'=>count($answers)>1?$answers:null];
}
function recover(array $draft): array {
    return stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($draft));
}
function replayControls(array $item): ?string {
    $image=$item['diagram']??[];
    return !empty($image['source']) && !empty($image['params']) ?
        fingerprint([$image['source'],$image['params']]):null;
}
while (($line=fgets(STDIN))!==false) {
    ob_start(); // The native engine can print diagnostics containing prompts.
    $draft=json_decode($line,true,128,JSON_THROW_ON_ERROR);
    if ($simulate) {
        foreach ($draft['questions'] as &$q) {
            if (isset($q['answerCheck'],$q['answerSeal']) && preg_match('/^[0-9a-f]{64}$/D',$q['answerSeal']))
                $q['answerSeal']=stemStudioAnswerSeal($q);
        }
        unset($q);
    }
    $items=recover($draft)['questions'];
    $reopened=recover(json_decode(json_encode(['questions'=>$items],JSON_THROW_ON_ERROR),true,128,JSON_THROW_ON_ERROR))['questions'];
    // Check the same siblings together that the student would receive. Two
    // individually valid prompts can depend on a title only the teacher sees.
    $native=stemStudioCheckDraft($DBH,['questions'=>$items],true);
    if (count($native)!==count($items)) throw new RuntimeException();
    $context=function_exists('stemStudioLabelContextProblems')?stemStudioLabelContextProblems($items):[];
    $out=[];
    foreach ($items as $i=>$q) {
        $ready=!empty($q['verified']) || !empty($q['approved']);
        if (($native[$i]['index']??null)!==$i) throw new RuntimeException();
        $accepted=!isset($native[$i]['error']);
        try { stemStudioCompileQuestion($q,true); $compiles=true; }
        catch (InvalidArgumentException $e) { $compiles=false; }
        // Simulate teacher review on a throwaway copy ONLY for the renderer
        // and key/empty-answer scoring probe. Never count it as ready.
        $reviewed=array_replace($q,['approved'=>true]);
        $check=stemStudioCheckDraft($DBH,['questions'=>[$reviewed]],true)[0];
        $compileError=false;
        if (isset($check['error'])) {
            try { stemStudioCompileQuestion($reviewed,true); }
            catch (InvalidArgumentException $e) { $compileError=true; }
        }
        $diagram=$q['diagram']['id']??null;
        $partImages=[];
        $missingImage=false;
        foreach ([$q,...($q['parts']??[])] as $position=>$part) {
            $id=$part['diagram']['id']??null;
            if (!$id) continue;
            if ($position) $partImages['p'.($position-1)]=[fingerprint($id),replayControls($part)];
            if (!isset($check['error']) && !str_contains($check['html'],stemStudioFigurePath($id))) $missingImage=true;
        }
        // A contradictory element/atomic-number pair must be rejected
        // even on a teacher-approved copy. Report this separately.
        $blocked=stemStudioDecayElementConflict($q);
        $body=array_diff_key($q,array_flip(['answerCheck','answerSeal','sourceCheck','sourceWarning',
            'verification','verified','answerVerified','approved']));
        $keys=replayFields($q);
        $controls=replayControls($q);
        $placeholders=0;
        if ($q['type']==='table') foreach ($q['table']['rows'] as $row) foreach ($row as $cell) {
            if (is_array($cell) && preg_match('/^(?:review|unknown|undetermined|not enough information|null|\?+|_{2,}|\[blank\])$/iuD',
                trim($cell['answer']??''))) $placeholders++;
        }
        $out[]=[
            'identity'=>fingerprint([$q['qid']??null,$q['title']??null,$q['sourcePage']??null]),
            'body'=>fingerprint($body),'keys'=>$keys,'figure'=>$diagram?fingerprint($diagram):null,
            'reference'=>trim($q['referenceKey']??'')!==''?fingerprint($q['referenceKey']):null,
            'grid'=>replayGrid($q),'points'=>(int)$q['points'],'labels'=>replayLabels($q),
            'missingTableKeys'=>$q['type']==='table'?count($keys)-count(array_filter($keys)):0,
            'placeholderTableKeys'=>$placeholders,
            'editable'=>$controls!==null,'controls'=>$controls,'partImages'=>(object)$partImages,
            'ready'=>$ready,'approved'=>!empty($q['approved']),'compiles'=>$compiles,
            'nativeReady'=>$ready && $accepted,'nativeAccepted'=>$accepted,'labelContextHold'=>isset($context[$i]),
            'scored'=>$check['scoredParts']??0,'blocked'=>$blocked,'compileError'=>$compileError!==$blocked,
            'dependency'=>$compileError && function_exists('stemStudioDependsOnProblem') && stemStudioDependsOnProblem($q),
            'error'=>isset($check['error']) && !$compileError,
            'missingImage'=>$missingImage,
            'unstable'=>fingerprint($q)!==fingerprint($reopened[$i]??null)
        ];
    }
    if (count($items)!==count($reopened)) throw new RuntimeException();
    ob_end_clean();
    echo json_encode($out,JSON_THROW_ON_ERROR)."\n";
}
"""


def drafts(corpus, through):
    for run in sorted(corpus.glob('confirm-*')):
        number = re.fullmatch(r'confirm-(\d+)(?:-.*)?', run.name)
        if number and int(number[1]) <= through:
            yield from sorted(run.glob('*-primary/0/draft.json'))


def prepare(paths, images, simulate):
    """Validate original PNGs, keeping only private temporary copies."""
    images.mkdir(mode=0o700)
    data = bytearray(json.dumps([secrets.token_hex(), simulate]).encode() + b'\n')
    counts = []
    for index, path in enumerate(paths, 1):
        draft = json.loads(path.read_bytes())
        questions = draft['questions']
        if not isinstance(questions, list) or not questions or not all(isinstance(q, dict) for q in questions):
            raise ReplayError(f'Invalid draft #{index}')
        for q in (item for parent in questions for item in [parent, *(parent.get('parts') or [])]):
            if not isinstance(q, dict):
                raise ReplayError(f'Invalid part in draft #{index}')
            diagram = q.get('diagram')
            if not diagram:
                continue
            if not isinstance(diagram, dict) or not isinstance(diagram.get('id'), str):
                raise ReplayError(f'Invalid figure in draft #{index}')
            name = diagram['id']
            if not name.startswith('studio-'):
                continue
            if not re.fullmatch(r'studio-[a-f0-9]{64}', name):
                raise ReplayError(f'Invalid figure ID in draft #{index}')
            image = path.with_name(name + '.png')
            png = image.read_bytes() if not image.is_symlink() and image.is_file() else None
            if not png or sha256(png).hexdigest() != name[7:]:
                raise ReplayError(f'Missing or changed figure in draft #{index}')
            if not (images/image.name).exists():
                (images/image.name).write_bytes(png)
        data.extend(json.dumps(draft, separators=(',', ':')).encode() + b'\n')
        counts.append(len(questions))
    if not counts:
        raise ReplayError('No completed drafts selected')
    return data, counts


def run(checkout, images, data, image):
    with tempfile.TemporaryDirectory() as directory:
        work = Path(directory)
        if image:
            cmd = ['podman', 'run', '--rm', '-i', '--pull=never', '--network=none', '--read-only',
                   '--security-opt', 'label=disable', '-v', f'{checkout}:/app:ro',
                   '-v', f'{images}:/app/assessment/qimages:ro', '-w', '/app', '--entrypoint', 'php', image]
        else:
            # __DIR__ determines where the native compiler looks for qimages.
            for part in ('includes', 'assessment', 'assess2', 'filter'):
                shutil.copytree(checkout/part, work/part, ignore=shutil.ignore_patterns('qimages'))
            (work/'img').symlink_to(checkout/'img')
            (work/'assessment/qimages').symlink_to(images)
            cmd = [os.getenv('PHP_BIN', 'php')]
        result = subprocess.run(cmd + ['-d', 'display_errors=stderr', '-r', PHP], cwd=work,
                                input=data, capture_output=True)
        # Never echo PHP exceptions or engine debug output from private drafts.
        if result.returncode or result.stderr:
            raise ReplayError(f'PHP replay failed after {len(result.stdout.splitlines())} drafts '
                              f'(exit {result.returncode}, {len(result.stderr)} diagnostic bytes)')
        return [json.loads(line) for line in result.stdout.splitlines()]


def totals(pages):
    rows = [q for page in pages for q in page]
    parts = [part for q in rows for part in q.get('partImages', {}).values()]
    figures = sum(bool(q['figure']) for q in rows) + len(parts)
    editable = sum(q['editable'] for q in rows) + sum(bool(p[1]) for p in parts)
    return dict(drafts=len(pages), questions=len(rows), fields=sum(len(q['keys']) for q in rows),
                keyed=sum(sum(bool(v) for v in q['keys'].values()) for q in rows),
                figures=figures, editable=editable, staticFigures=figures-editable,
                readyDrafts=sum(bool(page) and all(q['ready'] for q in page) for page in pages),
                nativeReadyDrafts=sum(bool(page) and all(q['nativeReady'] for q in page) for page in pages),
                readyBlockedByDraft=sum(q['ready'] and not q['nativeReady'] for q in rows),
                **{k: sum(q[k] for q in rows) for k in
                   ('scored', 'ready', 'nativeReady', 'labelContextHold', 'approved', 'blocked', 'compileError', 'error',
                    'missingTableKeys', 'placeholderTableKeys', 'missingImage', 'unstable')})


def changes(old, new, split=False, labels_moved=False):
    """Flag even a one-for-one substitution. A keyed parent is not a child key."""
    if not split and old['identity'] != new['identity']:
        yield 'question_identity'
    retired = split and old['grid']['duplicate'] and not new['figure']
    if old['figure'] and old['figure'] != new['figure'] and not retired:
        yield 'figure_lost_or_replaced'
    if old['editable'] and not new['editable'] and not retired:
        yield 'figure_no_longer_editable'
    if old['editable'] and new['editable'] and old.get('controls') != new.get('controls'):
        yield 'figure_controls_changed'
    for position, (diagram, controls) in old.get('partImages', {}).items():
        replacement = new.get('partImages', {}).get(position)
        if not replacement or diagram != replacement[0]:
            yield 'part_figure_lost_or_replaced'
        elif controls and controls != replacement[1]:
            yield 'part_figure_controls_changed'
    if (new['ready'] and not old['ready']) or (new['approved'] and not old['approved']):
        yield 'new_approval_review'
    if old['ready'] and new['ready'] and new['body'] != old['body']:
        yield 'changed_approved_question'
    if old['approved'] and not new['approved']:
        yield 'teacher_approval_lost'
    if new['compiles'] != new['ready']:
        yield 'approval_gate_mismatch'
    if new['ready'] and not new.get('nativeReady', True):
        yield 'approval_blocked_in_draft'
    if not new['ready'] and new.get('nativeAccepted', False):
        yield 'unapproved_passed_draft_check'
    if new['missingTableKeys']:
        yield 'required_table_keys_missing'
    if new.get('placeholderTableKeys', 0) > old.get('placeholderTableKeys', 0):
        yield 'new_placeholder_table_key'
    if new['compileError']:
        yield 'compile_error'
    if new['error']:
        yield 'render_or_scoring_error'
    if new['missingImage']:
        yield 'missing_student_image'
    if new['unstable']:
        yield 'recovery_not_idempotent'
    if new['scored'] < old['scored']:
        yield 'native_scores_lost'
    before, after = old['keys'], new['keys']
    # The combined teacher reference can include working or assumptions
    # absent from the individual answer fields. Preserve both independently.
    reference = old.get('reference')
    if not split and not labels_moved and reference and reference != new.get('reference'):
        if len(before) != 1 or len(after) != 1 or reference not in after.values():
            yield 'private_reference_changed'
    if len(after) < len(before):
        yield 'fields_lost'
    # A split's shared key is checked across all blocks in grid_issues().
    if not split and sum(map(bool, after.values())) < sum(map(bool, before.values())):
        yield 'keys_lost'
    # Replacing one merged response with separate keys changes the unit of
    # comparison. Otherwise guard each exact part or table position.
    if not split and (len(before) > 1 or len(after) <= 1):
        if any(k not in after for k in before):
            yield 'field_position_lost'
        if not labels_moved and any(v and after.get(k) != v for k, v in before.items()):
            yield 'key_changed'
    if not split and len(after) > len(before) and not all(after.values()):
        yield 'split_with_missing_keys'


def split_width(old, page, start):
    """Return a block count only if the independent row and cell audit passes."""
    source = old.get('grid')
    if not source or source['native']:
        return 0
    rows = fields = 0
    for width, block in enumerate(page[start:], 1):
        grid = block.get('grid')
        if not grid or not grid['native'] or grid['header'] != source['header']:
            return 0
        end = rows + len(grid['rows'])
        if grid['rows'] != source['rows'][rows:end] or grid['fields'] != len(block['keys']):
            return 0
        fields += grid['fields']
        rows = end
        if rows == len(source['rows']):
            return width if fields == source['fields'] else 0
    return 0


def label_transfers(old, page, start):
    """Match a numbered master reference to distinct printed labels and the original figure."""
    answers = (old.get('labels') or {}).get('answers')
    if not answers or not old['figure'] or old['keys'] == page[start]['keys']:
        return 0
    actual = {}
    for item in page[start:start+len(answers)]:
        label = item.get('labels') or {}
        number = label.get('number')
        if number not in answers or number in actual or label.get('tag') != number:
            return 0
        if item['figure'] != old['figure'] or list(item['keys']) != ['p0']:
            return 0
        actual[number] = item['keys']['p0']
    return len(actual) if actual == answers else 0


def grid_issues(prior, blocks, diagnostics):
    """Audit source row addresses and the answer of each blank, including explicit unknowns."""
    grid = prior['grid']
    examples = grid['examples']
    row = examples + 1
    for n, block in enumerate(blocks):
        end = row + len(block['grid']['rows'])
        if block['grid']['range'] != dict(first=row, last=end-1, examples=examples):
            yield n, 'table_source_rows'
        row = end
    expected = grid['answers']
    actual = [v for b in blocks for v in b['keys'].values()]
    if expected is None:
        retained = grid.get('master') and all(b['grid'].get('master') == grid['master'] for b in blocks)
        if retained and not any(actual):
            diagnostics['unmapped_table_references_retained'] += 1
        elif any(prior['keys'].values()) or any(actual):
            yield 0, 'table_key_mapping_unverified'
    elif actual != expected:
        yield 0, 'table_key_changed'
    else:
        diagnostics['verified_table_mappings'] += sum(map(bool, expected))


def compare(counts, baseline, candidate, diagnostics=None):
    if not len(counts) == len(baseline) == len(candidate):
        raise ReplayError('Missing or unexpected draft in replay')
    if diagnostics is None:
        diagnostics = Counter()
    for page, (count, old, new) in enumerate(zip(counts, baseline, candidate), 1):
        offset = extra = 0
        for prior in old:
            if offset >= len(new):
                break
            width = split_width(prior, new, offset)
            transferred = label_transfers(prior, new, offset)
            if transferred:
                diagnostics['numbered_keys_distributed'] += transferred
            if width:
                blocks = new[offset:offset+width]
                extra += width-1
                if width == 1:
                    if prior['identity'] != blocks[0]['identity']:
                        yield (page, offset+1, 'question_identity')
                    diagnostics.update(single_table_conversions=1, converted_cells=prior['grid']['fields'],
                                       prior_table_points=prior['points'], converted_table_points=blocks[0]['points'])
                else:
                    diagnostics.update(table_splits=1, additional_questions=width-1,
                                       split_cells=prior['grid']['fields'], original_points=prior['points'],
                                       split_points=sum(b['points'] for b in blocks))
                if prior['grid']['duplicate'] and not any(b['figure'] for b in blocks):
                    diagnostics['duplicate_drawings_retired'] += 1
                for n, reason in grid_issues(prior, blocks, diagnostics):
                    yield (page, offset+1+n, reason)
            elif prior.get('grid') and not prior['grid']['native'] and (new[offset].get('grid') or {}).get('native'):
                yield (page, offset+1, 'table_rows_mismatch')
            if prior['body'] != new[offset]['body']:
                diagnostics['changed_questions'] += 1
            if prior['ready'] and not all(q['ready'] for q in new[offset:offset+(width or 1)]):
                diagnostics['new_review_holds'] += 1
            for _ in range(width or 1):
                if new[offset].get('dependency'):
                    diagnostics['question_dependency'] += 1
                for reason in changes(prior, new[offset], split=bool(width), labels_moved=bool(transferred)):
                    yield (page, offset+1, reason)
                offset += 1
        if len(old) != count or len(new) != count + extra:
            yield (page, 0, 'question_count')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('baseline', type=Path)
    parser.add_argument('corpus', type=Path)
    parser.add_argument('--through', type=int, required=True, help='last completed confirm run')
    parser.add_argument('--image', help='installed Podman image with PHP, PDO SQLite, mbstring and gettext')
    parser.add_argument('--simulate-checks', action='store_true', help='also exercise model-checked code paths '
                        'by substituting a disposable local signature for existing stamps in memory')
    args = parser.parse_args()
    with tempfile.TemporaryDirectory() as directory:
        images = Path(directory)/'images'
        data, counts = prepare(drafts(args.corpus, args.through), images, args.simulate_checks)
        old = run(args.baseline.resolve(), images, data, args.image)
        new = run(ROOT, images, data, args.image)
    diagnostics = Counter(changed_questions=0)
    issues = list(compare(counts, old, new, diagnostics))
    print(json.dumps(dict(simulated_checks=args.simulate_checks, baseline=totals(old), candidate=totals(new),
                          diagnostics=diagnostics,
                          issues=Counter(x[2] for x in issues), first_issues=issues[:25]), indent=2))
    return int(bool(issues))


if __name__ == '__main__':
    try:
        sys.exit(main())
    except (ValueError, OSError, KeyError, TypeError) as exc:
        print(str(exc) if isinstance(exc, ReplayError) else 'Invalid or unavailable replay input or runtime.', file=sys.stderr)
        sys.exit(2)
