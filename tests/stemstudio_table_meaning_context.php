<?php
// Native grading, with synthetic data, an in-memory verdict store and no model.
if (PHP_SAPI !== 'cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/worksheetmeaning.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';

class TableMeaningFixture extends PDO {
    public function prepare(string $query, array $options=[]): PDOStatement|false {
        return parent::prepare(str_replace('INSERT IGNORE', 'INSERT OR IGNORE', $query), $options);
    }
}
$DBH = new TableMeaningFixture('sqlite::memory:');
$DBH->exec('CREATE TABLE imas_stem_cell_meaning (
    questionsetid, response_hash, verdict, created, UNIQUE(questionsetid,response_hash))');
$CFG['GEN']['stem_cell_meaning'] = false;
$CFG['hooks']['assess2/questions/score_engine']=__DIR__.'/fixtures/stemstudio/ai-checks-hook.php';
$myrights = 40;
$_SESSION = ['graphdisp'=>1, 'mathdisp'=>9, 'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$imasroot = '';
$checks = 0;
function tableContextAssert(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
    ++$GLOBALS['checks'];
}
function tableContextScore(array $question, array $attempt, bool $live): array {
    $GLOBALS['stemStudioLiveScoring'] = $live;
    $_POST = [];
    foreach ($attempt as $i=>$value) $_POST['qn'.(1000+$i)] = $value;
    try {
        $result = stemStudioStandalone($GLOBALS['DBH'], $question, 7, true)->scoreQuestion(0);
        tableContextAssert(empty($result['errors']), 'Native scoring errors');
        return stemTestOffered(array_map('floatval', $result['raw']));
    } finally {
        unset($GLOBALS['stemStudioLiveScoring']);
        $_POST = [];
    }
}
$calls = [];
$stemCellMeaningTestJudge = static function (array $cells) use (&$calls) {
    $calls[] = $cells;
    return array_map(static fn($cell)=>str_contains($cell['context'], 'West')?'different':'same', $cells);
};
$item = ['type'=>'table', 'points'=>4, 'prompt'=>'Describe both trends.', 'table'=>['rows'=>[
    ['Station','Trend','Station','Trend'],
    ['North',['answer'=>'rising','weight'=>3],'South',['answer'=>'falling']]
]]];
$question = stemStudioCompileQuestion($item, true);
$similar = ['increasing','declining'];
// An already published control and its recorded verdicts must stay usable.
$legacy = $question;
$legacy['control'] = preg_replace('/^(\$stemmeaning\[\d+\]) = .*$/m',
    '$1 = "Trend — row: North | South"', $question['control']);
tableContextAssert(tableContextScore($legacy,$similar,true)===[1.0,1.0], 'Legacy verdicts were not recorded');
tableContextAssert(count($calls)===1 && $calls[0][0]['context']===$calls[0][1]['context'], 'Fixture does not reproduce the ambiguity');
tableContextAssert($calls[0][0]['hash']===hash('sha256',implode("\0",[0,0,'rising','increasing'])),
    'Original cache identity changed');
$calls=[];
tableContextAssert(tableContextScore($question,$similar,false)===[0.0,0.0] && !$calls,
    'New grouped columns reused a verdict from a different context');
tableContextAssert(tableContextScore($question,['rising','falling'],true)===[1.0,1.0] && !$calls, 'Exact answers changed');
tableContextAssert(tableContextScore($question,['falling','rising'],true)===[0.0,0.0] && !$calls, 'Swapped answers sent for grading');
tableContextAssert(tableContextScore($question,$similar,true)===[1.0,1.0] && count($calls)===1, 'Grouped verdicts not recorded together');
tableContextAssert($calls[0][0]['context']==='Trend (column 2) — Station (column 1) = North' &&
    $calls[0][1]['context']==='Trend (column 4) — Station (column 3) = South', 'Wrong station or column in judging context');
$calls=[];
tableContextAssert(tableContextScore($question,['Increasing ','DECLINING'],false)===[1.0,1.0] && !$calls, 'Scoped rescore missed cache');
$pasted=$item;
$pasted['table']['rows'][0][2].="\u{00a0}";
$pasted['table']['rows'][0][3].="\u{00a0}";
$pasted['table']['rows'][1][2].="\u{00a0}";
tableContextAssert(tableContextScore(stemStudioCompileQuestion($pasted,true),$similar,false)===[1.0,1.0] && !$calls,
    'Pasted spaces changed column identity');
tableContextAssert(stemStudioCompileQuestion($pasted,true)['control']===$question['control'],
    'Pasted spaces changed grouping compared with the editor');
$changed=$item;
$changed['table']['rows'][1][2]='West';
$west=stemStudioCompileQuestion($changed,true);
tableContextAssert(tableContextScore($west,$similar,false)===[1.0,0.0] && !$calls, 'Editing the second given reused its verdict or lost the first');
tableContextAssert(tableContextScore($west,$similar,true)===[1.0,0.0] && array_keys($calls[0])===[1], 'Only the changed group needs review');
$calls=[];
tableContextAssert(tableContextScore($legacy,$similar,false)===[1.0,1.0] && !$calls, 'An old publication lost its verdicts');
tableContextAssert(tableContextScore($west,$similar,true)===[1.0,0.0] && !$calls, 'A changed negative verdict was not cached');
$trial = stemStudioTrial($DBH,$item,['qn1000'=>'increasing','qn1001'=>'declining'],true);
tableContextAssert(array_column($trial['parts'],'credit')==[0,0] && array_column($trial['parts'],'points')==[3,1] && !$calls,
    'A local trial must preserve shares and ignore semantic verdicts');

$mixed = $item;
$mixed['table']['rows'][0][3]='Direction';
tableContextScore(stemStudioCompileQuestion($mixed,true),$similar,true);
tableContextAssert($calls[0][1]['context']==='Direction (column 4) — Station (column 1) = North · Station (column 3) = South',
    'Inconsistent headings must keep both numbered givens');
$calls=[];
$mixed['table']['rows']=[['Station','Trend','Station','Trend'],
    ['Bench',['answer'=>'rising'],['answer'=>'falling'],'Harbor']];
tableContextScore(stemStudioCompileQuestion($mixed,true),$similar,true);
tableContextAssert($calls[0][0]['context']==='Trend (column 2) — Station (column 1) = Bench · Trend (column 4) = Harbor',
    'Repeated headings alone do not establish that given cells repeat');
$calls=[];
$long=$item;
$long['table']['rows'][1][2]=str_repeat('Site ',58).'South';
$long['table']['rows'][1][3]['accept']=['descending'];
$unclipped=stemStudioCompileQuestion($long,true);
tableContextAssert(substr_count($unclipped['control'],'$stemmeaning[')===1 &&
    !str_contains($unclipped['control'],'$stemmeaning[1]'),'A long row must not lose its distinguishing given to truncation');
tableContextAssert(tableContextScore($unclipped,['rising','descending'],true)===[1.0,1.0] && !$calls,
    'Teacher alternatives must still count even when a word judgment lacks context');
tableContextAssert(tableContextScore($unclipped,['rising','declining'],true)===[1.0,0.0] && !$calls,
    'A clipped context allowed a judgment');
$render=stemStudioRender($DBH,$question,7,true,false);
tableContextAssert(empty($render['errors']) && !str_contains(json_encode($render), 'column-v1:') &&
    !str_contains($render['html'],'rising') && !str_contains($render['html'],'falling'),
    'The public player received a private answer or grading context identifier');
$plain = $item;
$plain['table']['rows']=[['Station','Trend'],['North',['answer'=>'rising']]];
tableContextAssert(str_contains(stemStudioCompileQuestion($plain,true)['control'],'$stemmeaning[0] = "Trend — row: North"'),
    'A table with unique headings must keep its published control format');
echo "$checks native table context, judge isolation and cached verdict checks passed\n";
