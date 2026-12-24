<?php
// php tests/stemstudio_review_note_limit.php — import notes never pass the
// saved limit, and a note added late is not the one that is cut. Offline.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
$checks=0;
function noteCheck(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new RuntimeException($why);
    ++$checks;
}

// Under the limit nothing is reordered or marked.
noteCheck(stemStudioAddReviewNote('First.','Second.')==="First.\nSecond.",'A short field was rewritten');
noteCheck(stemStudioAddReviewNote('','Only.')==='Only.','An empty field gained a line');
noteCheck(stemStudioAddReviewNote(str_repeat('a',1994),'bbbbb')===str_repeat('a',1994)."\nbbbbb",'2,000 characters were cut');

// The saved 8008 shape: details already at the cap, then a heading note.
$detail=[];
for ($n=1;$n<=12;$n++) $detail[]="Page 1 · Question $n: ".str_repeat('figure detail ',12);
$full=stemStudioReviewNotes("• Sheet.pdf · Page 2 · Some exercises were skipped.\n".implode("\n",$detail));
noteCheck(mb_strlen($full)<=2000 && mb_strlen($full)>1700,'Fixture is not near the limit');
$late='Page 1 heading and directions not added to its questions: '.str_repeat('Use the diagram. ',12);
$joined=stemStudioAddReviewNote($full,trim($late));
noteCheck(mb_strlen($joined)<=2000,'The limit was passed');
noteCheck(str_contains($joined,trim($late)),'The late note was cut');
noteCheck(str_starts_with($joined,'• Sheet.pdf · Page 2'),'A page alert was displaced');
noteCheck(substr_count($joined,'Some import notes were shortened.')===1,'Shortening was not said once');

// The heading restore is what overflowed. Saving its draft must work, and a
// card warning, which is what holds a card, is left exactly as it was.
$card=static fn(int $n) => ['worksheetImport'=>true,'type'=>'essay','title'=>"Page 1 · $n",'points'=>1,
    'sourcePage'=>1,'prompt'=>"Name part $n.",'sourceWarning'=>str_repeat('Check this card. ',20)];
$draft=['title'=>'Sheet','sourceLabel'=>'Sheet','reviewNotes'=>$full,'questions'=>[$card(1),$card(2)]];
$warnings=array_column($draft['questions'],'sourceWarning');
stemStudioRestoreHeading($draft,[1=>['rows'=>3,'lines'=>['DNA Structure',str_repeat('Label every part. ',10)]]]);
noteCheck(mb_strlen($draft['reviewNotes'])<=2000,'The heading note passed the limit');
noteCheck(str_contains($draft['reviewNotes'],'heading and directions not added'),'The heading note was lost');
noteCheck(array_column($draft['questions'],'sourceWarning')===$warnings,'A card warning changed');
$saved=stemStudioNormalizeDraft($draft);
noteCheck($saved['reviewNotes']===trim($draft['reviewNotes']),'The saved notes differ');
noteCheck(array_column($saved['questions'],'sourceWarning')===$warnings,'Saving lost a card warning');
// The limit itself stays strict.
try {
    stemStudioNormalizeDraft(['reviewNotes'=>str_repeat('x',2001)]+$draft);
    noteCheck(false,'An over-long field was saved');
} catch (InvalidArgumentException $expected) {
    noteCheck(true,'');
}

// A recovered page prefix marks its cut tail and keeps the range first.
$job=stemStudioPageCheckpoint(['state'=>'running'],['first'=>1,'through'=>1,'last'=>3],
    ['title'=>'Sheet','sourceLabel'=>'Sheet','reviewNotes'=>$full.str_repeat(' more',40),'questions'=>[$card(1)]]);
$notes=$job['draft']['reviewNotes'];
noteCheck(mb_strlen($notes)<=2000 && str_starts_with($notes,'Recovered page 1 from the selection 1–3.') &&
    str_contains($notes,'Some import notes were shortened.'),'A recovered prefix was cut without saying so');
$job=stemStudioPageCheckpoint(['state'=>'running'],['first'=>1,'through'=>1,'last'=>3],
    ['title'=>'Sheet','sourceLabel'=>'Sheet','reviewNotes'=>'One note.','questions'=>[$card(1)]]);
noteCheck($job['draft']['reviewNotes']==='Recovered page 1 from the selection 1–3. One note.','A short prefix changed');
echo "Review note limit: $checks checks passed\n";
