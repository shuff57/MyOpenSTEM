<?php
// All values are public givens. The answer boxes belong after the
// requests, not in the data grid. Run alone or via the matching PDF test.
if (PHP_SAPI !== 'cli') exit(2);
define('SIM_NAME','figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioworksheet.php';

function readingPaperCheck(bool $ok,string $reason): void {
    if (!$ok) throw new LogicException($reason);
}
function readingPaperGrid(int $width): array {
    $rows=[['Zone']];
    for ($i=1;$i<$width;++$i) $rows[0][]=sprintf('T%02d (s)',$i);
    foreach (['Oak','Elm','Ash'] as $i=>$name) {
        $row=[$name];
        for ($j=1;$j<$width;++$j) $row[]=(string)(100*($i+1)+$j);
        $rows[]=$row;
    }
    return $rows;
}
function readingPaperText(array $rows): string {
    return implode("\n",array_map(fn($r)=>implode(' | ',$r),$rows));
}
function readingPaperRows(string $html): array {
    $result=[];
    foreach (stemStudioWorksheetDom($html)->getElementsByTagName('tr') as $tr) {
        $cells=[];
        foreach ($tr->childNodes as $cell) if ($cell instanceof DOMElement) $cells[]=trim($cell->textContent);
        $result[]=$cells;
    }
    return $result;
}

$questions=$tables=[];
foreach (['single'=>3,'part'=>13,'shared'=>16] as $context=>$width) {
    $tables[]=$rows=readingPaperGrid($width);
    $data=readingPaperText($rows);
    $item=['type'=>'number','prompt'=>$data."\nWhat was the last time at Elm?",'points'=>1,
        'number'=>$rows[2][$width-1],'worksheetImport'=>true,'approved'=>true];
    $response=['qn0'=>$item['number']];
    $weights=[];
    if ($context!=='single') {
        $item['type']='multipart';
        $item['prompt']=$context==='shared'?$data:'Read the timing log.';
        $item['parts']=[
            ['type'=>'number','points'=>2,'prompt'=>($context==='part'?$data."\n":'').'What was the last time at Elm?',
                'number'=>$item['number']],
            ['type'=>'number','points'=>1,'prompt'=>'What was the first time at Ash?','number'=>$rows[3][1]]
        ];
        $response=['qn1000'=>$item['number'],'qn1001'=>$rows[3][1]];
        unset($item['number']);
        $item['points']=3;
        $weights=[2,1];
    }
    $compiled=stemStudioCompileQuestion($item,true);
    $student=stemStudioRender($DBH,$compiled,7,true,false);
    readingPaperCheck(empty($student['errors']) && readingPaperRows($student['html'])===$rows,'Student data moved: '.$context);
    try {
        $_POST=$response;
        $marks=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
    } finally { $_POST=[]; }
    readingPaperCheck(empty($marks['errors']) && $marks['raw']===array_fill(0,count($response),1.0),'Wrong controls: '.$context);
    $html=stemStudioWorksheetHtml($student['html']);
    readingPaperCheck(readingPaperRows($html)===$rows && substr_count($html,'studio-paper-grid')===1 &&
        !str_contains($html,'studio-paper-table') && !str_contains($html,'studio-paper-part') &&
        !str_contains($html,'<input') && substr_count($html,'__________')===count($response),'Lost data or numbered static rows: '.$context);
    $questions[]=['id'=>sprintf('%016x',$width),'title'=>'Recorded times','html'=>$html,
        'parts'=>$weights,'points'=>$item['points'],'key'=>$weights?"Part 1. PRIVATE_A\nPart 2. PRIVATE_B":'PRIVATE_KEY',
        'lines'=>0,'pageBreak'=>$context!=='single'];
}
$sheet=stemStudioValidateWorksheet(['title'=>'Field observations','directions'=>'Read times in seconds.','questions'=>$questions]);
readingPaperCheck(array_column($sheet['questions'],'html')===array_column($questions,'html') &&
    stemStudioValidateWorksheet($sheet)===$sheet,'Reopening changed the printed table');
$plain=['parts'=>$item['parts'],'multipartintro'=>'Ordinary questions.'];
$plain['parts'][0]['prompt']=$data."\nGive one reading.";
foreach ([buildQuickMultipartQuestion($plain,true),buildQuickMultipartQuestion($plain+['worksheetTable'=>true],false)] as $ordinary) {
    readingPaperCheck(!str_contains($ordinary['text'],'<table'),'Non-imported item became a worksheet grid');
}
readingPaperCheck(!str_contains(stemStudioWorksheetHtml('<div><table class="gridded"><tr><td>Note</td></tr></table></div>'),
    'studio-paper-grid'),'Changed an unrelated layout');
echo json_encode(['sheet'=>$sheet,'tables'=>$tables],JSON_THROW_ON_ERROR);
