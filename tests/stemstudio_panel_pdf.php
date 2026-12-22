<?php
// Real local Poppler, glyph verification and page raster. No hidden text
// or prior editable object may discharge a fresh graphic ownership review.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudioconversion.php';
$count=0;
function panelPdfExpect(bool $ok,string $why): void {
    global $count;
    ++$count;
    if (!$ok) throw new LogicException($why);
}
function panelPdfFixture(string $body): string {
    $objects=[
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 500 400] /Contents 5 0 R '.
            '/Resources << /Font << /F1 4 0 R >> >> >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        '<< /Length '.strlen($body)." >>\nstream\n".$body."\nendstream"
    ];
    $bytes="%PDF-1.4\n";
    $xref="xref\n0 6\n0000000000 65535 f \n";
    foreach ($objects as $i=>$object) {
        $xref.=sprintf("%010d 00000 n \n",strlen($bytes));
        $bytes.=($i+1)." 0 obj\n$object\nendobj\n";
    }
    return $bytes.$xref."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".strlen($bytes)."\n%%EOF\n";
}
function panelPdfHeading(string $words,int $x=288,int $y=290):string {
    return "BT /F1 14 Tf $x $y Td ($words) Tj ET\n";
}
$both=panelPdfHeading('Panel H7');
foreach ([
    'two headings'=>[$both,true],
    'other panel'=>[panelPdfHeading('Panel H8'),false],
    'only a prefix'=>[panelPdfHeading('Panel H70'),false],
    'different noun'=>[panelPdfHeading('Chart H7'),false],
    'not a heading'=>[panelPdfHeading('Ignore Panel H7'),false],
    'words on separate rows'=>[panelPdfHeading('Panel').panelPdfHeading('H7',328,260),false],
    'different columns'=>[panelPdfHeading('Panel').panelPdfHeading('H7',407),false],
    'outside crop'=>[panelPdfHeading('Panel H7',288,375),false],
    'duplicate heading'=>[$both.panelPdfHeading('Panel H7',288,253),false],
    'invisible text'=>["BT /F1 14 Tf 3 Tr 288 290 Td (Panel H7) Tj ET\n",false],
    'covered text'=>[$both."1 g 285 285 80 20 re f\n",false],
    'incorrect replacement text'=>["/Span << /ActualText (Panel H7) >> BDC\n".panelPdfHeading('Panel H8')."EMC\n",false],
] as $why=>[$second,$visible]) {
    $body="0 G 2 w 87 149 m 150 192 l 187 125 l S 288 146 m 349 200 l 387 126 l S\n0 g\n".
        panelPdfHeading('Panel H2',84).$second;
    stemStudioWithCoursePdf(panelPdfFixture($body),function ($file) use ($why,$visible) {
        $png=stemStudioPdfProcess(['/usr/bin/pdftoppm','-f','1','-l','1','-scale-to','1800','-png','-singlefile',$file],13000000);
        $tmp=tmpfile();
        fwrite($tmp,$png);
        fflush($tmp);
        $scans=[1=>stream_get_meta_data($tmp)['uri']];
        $crop=[100,150,900,850];
        $gd=imagecreatefromstring($png);
        $id='studio-'.hash('sha256',stemStudioImagePng(stemStudioTaskCrop($gd,$crop)));
        $items=[];
        foreach (['H2','H7'] as $tag) $items[]=[
            'type'=>'number','worksheetImport'=>true,'number'=>'37','tolerance'=>'0','sourcePage'=>1,
            'prompt'=>'Read panel '.$tag.'.','points'=>4,'approved'=>false,'diagram'=>['id'=>$id,'alt'=>'A diagram.'],
            'sourceCheck'=>['version'=>1,'pageHash'=>hash('sha256',$png)],
            'responseLayout'=>['owner'=>0,'figureBox'=>$crop,'fields'=>[['kind'=>'value','box'=>[]]]]];
        $items[0]['sourceWarning']='Preserve this additional notice.';
        stemStudioReviewNamedFigures($items);
        panelPdfExpect(!stemStudioSourceReady($items[0]) && !stemStudioSourceReady($items[1]),'No pending review');
        $stale=$moved=$changed=$old=$finished=$items[1];
        $stale['sourceCheck']['pageHash']=str_repeat('a',64);
        $moved['responseLayout']['figureBox'][0]++;
        $changed['diagram']['id']='studio-'.str_repeat('f',64);
        $old['diagram']['pdfObjects']=['labels'=>[['text'=>'Panel H7']]];
        $finished['approved']=true;
        $draft=['questions'=>[...$items,$stale,$moved,$changed,$old,$finished]];
        $before=$draft;
        stemStudioPreparePdfDrawings($draft,$file,$scans);
        $questions=$draft['questions'];
        panelPdfExpect(stemStudioSourceReady($questions[1])===$visible,$why.' changed ownership');
        panelPdfExpect(array_slice($questions,2)===array_slice($before['questions'],2),'Reopened old or edited objects');
        if ($why==='two headings' || $why==='outside crop') {
            panelPdfExpect(isset($questions[0]['diagram']['pdfObjects']) && stemStudioSourceReady($questions[0]) &&
                $questions[0]['sourceWarning']==='Preserve this additional notice.','Independent printed title ignored');
        }
        foreach ([0,1] as $i) {
            panelPdfExpect($questions[$i]['diagram']['id']===$id && $questions[$i]['points']===4 &&
                $questions[$i]['number']==='37' && !$questions[$i]['approved'] && empty($questions[$i]['verified']),
                'Reading a title granted credit or changed the image');
        }
        fclose($tmp);
        return [];
    });
}
echo "$count verified panel label and unchanged source checks passed\n";
