<?php
// Shared local PDF, provider boundary and classroom simulator.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require dirname(__DIR__,2).'/sim_engine.php';
require_once dirname(__DIR__,3).'/includes/stemstudioauthor.php';
require_once dirname(__DIR__,3).'/includes/stemstudioconversion.php';
require_once dirname(__DIR__,3).'/includes/stemstudioimportstatus.php';
const STEM_STUDIO_IMPORT_EXPIRY=2690;
const GRID_POS=[[1,3],[2,2],[3,2],[3,3],[4,2]];
class StemStudioConflict extends RuntimeException {}
function gridAssert(bool $ok,string $why): void {
    global $mode,$checks;
    if (!$ok) throw new LogicException("$mode: $why");
    ++$checks;
}

function gridDocument(bool $second,string $direction='1. Complete the table.'): string {
    return gridPdf(gridDrawing($direction),$second);
}
function gridDrawing(string $direction='1. Complete the table.'): string {
    $drawing="BT /F1 14 Tf 72 720 Td ($direction) Tj ET\n1 w\n";
    foreach ([72,212,352,492] as $x) $drawing.="$x 660 m $x 410 l S\n";
    foreach ([660,610,560,510,460,410] as $y) $drawing.="72 $y m 492 $y l S\n";
    foreach (GRID_ROWS as $r=>$cells) foreach ($cells as $c=>$text) {
        if ($text==='') continue;
        $x=106+140*$c;
        $y=630-50*$r;
        $drawing.="BT /F1 14 Tf $x $y Td ($text) Tj ET\n";
    }
    return $drawing;
}
function gridPdf(string $drawing,bool $second=false,string $font='',string $size='612 792',
        array $extra=[],string $fonts=''): string {
    $streams=[$drawing];
    if ($second) array_unshift($streams,"BT /F1 14 Tf 72 720 Td (Unselected exercise) Tj ET\n");
    $objects=['<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Count '.count($streams).' /Kids [4 0 R'.($second?' 6 0 R':'').'] >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica '.$font.' >>'];
    foreach ($streams as $content) {
        $next=count($objects)+2;
        $objects[]="<< /Type /Page /Parent 2 0 R /MediaBox [0 0 $size] /Resources << /Font << /F1 3 0 R $fonts >> >> /Contents $next 0 R >>";
        $objects[]='<< /Length '.strlen($content)." >>\nstream\n".$content.'endstream';
    }
    array_push($objects,...$extra);
    $pdf="%PDF-1.4\n";
    $size=count($objects)+1;
    $xref="xref\n0 $size\n0000000000 65535 f \n";
    foreach ($objects as $i=>$obj) {
        $xref.=sprintf("%010d 00000 n \n",strlen($pdf));
        $pdf.=($i+1)." 0 obj\n$obj\nendobj\n";
    }
    return $pdf.$xref."trailer\n<< /Size $size /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
}
// Set just the final printed zero in a second face. This lets us change
// what text extractors read, while the printed numeral remains identical.
function gridMapped(string $drawing,bool $embedded,string $decode='0'): string {
    $bytes=file_get_contents(dirname(__DIR__,3).'/katex/fonts/KaTeX_SansSerif-Regular.ttf');
    $cmap="/CIDInit /ProcSet findresource begin\n12 dict begin\nbegincmap\n".
        "/CIDSystemInfo << /Registry (Adobe) /Ordering (UCS) /Supplement 0 >> def\n".
        "/CMapName /NumberMap def\n/CMapType 2 def\n1 begincodespacerange\n<00> <ff>\nendcodespacerange\n".
        "1 beginbfchar\n<30> <003$decode>\nendbfchar\nendcmap\nCMapName currentdict /CMap defineresource pop\nend\nend\n";
    $font=$embedded?' /Subtype /TrueType /BaseFont /KaTeX-SansSerif /Encoding /WinAnsiEncoding'.
        ' /FirstChar 48 /LastChar 48 /Widths [500] /FontDescriptor 8 0 R':' /Subtype /Type1 /BaseFont /Helvetica';
    $extra=["<< /Type /Font$font /ToUnicode 7 0 R >>",
        '<< /Length '.strlen($cmap)." >>\nstream\n".$cmap.'endstream'];
    if ($embedded) {
        $extra[]='<< /Type /FontDescriptor /FontName /KaTeX-SansSerif /Flags 32 /FontBBox [-100 -220 1100 940]'.
            ' /ItalicAngle 0 /Ascent 750 /Descent -220 /CapHeight 680 /StemV 80 /FontFile2 9 0 R >>';
        $extra[]='<< /Length '.strlen($bytes).' /Length1 '.strlen($bytes)." >>\nstream\n$bytes\nendstream";
    }
    $drawing=str_replace('/F1 14 Tf 386 430 Td (0)','/F2 14 Tf 386 430 Td (0)',$drawing,$count);
    gridAssert($count===1,'fixture must contain a final printed zero');
    return gridPdf($drawing,extra:$extra,fonts:'/F2 6 0 R');
}
function stemStudioText($v,int $max,bool $required=false): string {
    gridAssert(is_string($v) && mb_strlen($v)<=$max && (!$required || trim($v)!==''),'invalid text');
    return trim($v);
}
function stemStudioModelReady($task='draft'): bool {return true;}
function stemStudioModelSettings(): array {return ['document'=>StemStudioWorksheetModels::models()];}
