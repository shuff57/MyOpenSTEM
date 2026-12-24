<?php
// A single 900pt square canvas with a WinAnsi Helvetica text resource.
function studioVectorPage(string $content): string {
    $objects=['<< /Type /Catalog /Pages 2 0 R >>','<< /Type /Pages /Kids [4 0 R] /Count 1 >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 900 900] /Contents 5 0 R /Resources << /Font << /F1 3 0 R >> >> >>',
        '<< /Length '.strlen($content)." >>\nstream\n".$content.'endstream'];
    $pdf="%PDF-1.4\n";
    $xref="xref\n0 6\n0000000000 65535 f \n";
    foreach ($objects as $i=>$object) {
        $xref.=sprintf("%010d 00000 n \n",strlen($pdf));
        $pdf.=($i+1)." 0 obj\n$object\nendobj\n";
    }
    return $pdf.$xref."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
}
