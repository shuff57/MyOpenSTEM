<?php
require_once __DIR__.'/stemstudiovector.php';

// The text extractors can agree on an incorrect digit when they share
// a PDF's custom Unicode mapping. Do not certify those mappings locally.
// Embedded or remapped fonts need the ordinary page image review.
function stemStudioGridFonts(string $pdf,int $page): ?string {
    if (!is_executable('/usr/bin/pdffonts')) return null;
    $fonts=stemStudioPdfProcess(['/usr/bin/pdffonts','-f',(string)$page,'-l',(string)$page,$pdf],32768);
    $lines=preg_split('/\r\n?|\n/',trim($fonts));
    if (count($lines)<3 || !preg_match('/^name\h+type\h+encoding\h+emb\h+sub\h+uni\h+object ID$/D',trim($lines[0])) ||
        !preg_match('/^[- ]+$/D',$lines[1])) return null;
    $mode='standard';
    foreach (array_slice($lines,2) as $font) {
        if (preg_match('/^(?:(?:Helvetica|Courier)(?:-(?:Bold|Oblique|BoldOblique))?|Times-(?:Roman|Bold|Italic|BoldItalic))'.
            '\h+Type 1\h+(?:Standard|WinAnsi|MacRoman)\h+no\h+no\h+no\h+\d+\h+\d+\h*$/D',$font)) continue;
        if (!preg_match('/^[a-zA-Z0-9+_.-]+\h+(?:TrueType\h+WinAnsi|CID TrueType\h+Identity-H)'.
            '\h+yes\h+(?:yes|no)\h+yes\h+\d+\h+\d+\h*$/D',$font)) return null;
        $mode='embedded';
    }
    return $mode;
}

// The drawing editor may use a whole word as a fallback when an outline
// is unavailable. A worksheet value needs every referenced glyph, including
// tiny decimal points and signs, to have a plain Cairo definition.
function stemStudioGridGlyphSources(string $svg): bool {
    if (strlen($svg)>5000000 || stripos($svg,'<!DOCTYPE')!==false || stripos($svg,'<!ENTITY')!==false) return false;
    $doc=new DOMDocument();
    if (!$doc->loadXML($svg,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING|LIBXML_NOBLANKS)) return false;
    $definitions=[];
    $xpath=new DOMXPath($doc);
    foreach ($xpath->query('//*[starts-with(@id,"glyph")]') as $glyph) {
        $key='#'.$glyph->getAttribute('id');
        $parent=$glyph->parentNode;
        if ($parent->localName==='g' && !$parent->hasAttributes()) $parent=$parent->parentNode;
        if (!in_array($glyph->localName,['symbol','g'],true) || isset($definitions[$key]) ||
            $parent->localName!=='defs' || $parent->hasAttributes() || $parent->parentNode!==$doc->documentElement ||
            $glyph->attributes->length!==($glyph->getAttribute('overflow')==='visible'?2:1)) return false;
        $definitions[$key]=true;
        if (!$glyph->childElementCount) continue; // A space may have no ink.
        $path=$glyph->firstElementChild;
        $noStroke=$path->getAttribute('stroke')==='none' || trim($path->getAttribute('style'))==='stroke:none;';
        if ($glyph->childElementCount!==1 || $path->localName!=='path' || !$path->hasAttribute('d') ||
            $path->hasChildNodes() || $path->attributes->length!==($noStroke?2:1)) return false;
    }
    foreach ($doc->getElementsByTagName('use') as $use) {
        if (!isset($definitions[$use->getAttributeNS('http://www.w3.org/1999/xlink','href')])) return false;
    }
    return (bool)$definitions;
}

// The bbox, per-word matches and SVG must come from the same call to
// stemStudioPdfDrawingPage. The page image is the existing import render.
// Return horizontal words as [left, top, right, bottom, text] in its pixels.
function stemStudioGridVisibleWords(string $bbox,array $printed,string $svg,int $page,GdImage $image,?array &$paths=null): ?array {
    $paths=null;
    $w=imagesx($image);
    $h=imagesy($image);
    $count=count($printed);
    if ($page<1 || max($w,$h)!==1800 || !imageistruecolor($image) ||
        strlen($bbox)>1800000 || strlen($svg)>5000000 || !$count || $count>512) return null;
    // A match map can be sparse, including a missing final word. Check the
    // complete Poppler word list, even for content beyond the visible box.
    if (preg_match_all('~<word\b~',$bbox)!==$count) return null;
    for ($i=0;$i<$count;$i++) if (($printed[$i]??null)!==true) return null;

    try {
        // Without a PDF path, a failed glyph check cannot start another render.
        $drawing=(new StemStudioPdfDrawing())->read($svg,$bbox,[0,0,$w,$h],[$w,$h],
            $image,1800,$printed,responseGrid:true);
        if (!stemStudioGridGlyphSources($svg)) return null;
    } catch (Throwable) {
        return null;
    }
    if (count($drawing['labels'])!==$count) return null;

    // The drawing parser uses the PDF's uniform scale. Its centers and
    // dimensions are rounded to 0.01 pixel, even on the shorter page edge.
    $words=[];
    $budget=2000000;
    foreach ($drawing['labels'] as $label) {
        if (isset($label['rotation'])) return null;
        $left=$label['x']-$label['width']/2;
        $right=$label['x']+$label['width']/2;
        $top=$label['y']-$label['height']/2;
        $bottom=$label['y']+$label['height']/2;
        if ($left<1 || $top<1 || $right>$w-1 || $bottom>$h-1) return null;
        $x0=(int)floor($left); $x1=(int)ceil($right);
        $y0=(int)floor($top); $y1=(int)ceil($bottom);
        $budget-=($x1-$x0)*($y1-$y0);
        if ($budget<0) return null;

        // A light background or a ruling alone cannot establish a value.
        // Also reject erased leading, interior or trailing spans in a word.
        $ink=$gap=0;
        for ($x=$x0;$x<$x1;$x++) {
            $before=$ink;
            for ($y=$y0;$y<$y1;$y++) {
                $rgb=imagecolorat($image,$x,$y);
                if ($rgb===false || ($rgb>>24)!==0) return null;
                if (299*($rgb>>16)+587*(($rgb>>8)&255)+114*($rgb&255)<150000) $ink++;
            }
            $gap=$ink===$before?$gap+1:0;
            if (2*$gap>$label['height']) return null;
        }
        if ($ink<3) return null;
        $words[]=[$left,$top,$right,$bottom,$label['text']];
    }
    $paths=$drawing['paths'];
    return $words;
}
