<?php
// Exercise the two Poppler SVG dialects with synthetic, in-memory input only.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudiovector.php';

function vectorCheck(bool $ok,string $reason): void {
    if (!$ok) throw new LogicException($reason);
}
function vectorSvg(string $body): string {
    return '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" '.
        'viewBox="0 0 100 50">'.$body.'</svg>';
}
function vectorWords(string $words): string {
    return '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">'.
        "\n".'<html xmlns="http://www.w3.org/1999/xhtml"><body><doc><page width="100" height="50">'.
        $words.'</page></doc></body></html>';
}
function vectorRead(string $art,string $words='',array $box=[200,100,1000,700],array $size=[2000,1000]): array {
    return (new StemStudioPdfDrawing())->read(vectorSvg($art),vectorWords($words),$box,$size);
}
function vectorGlyph(int $x,int $y,string $ref='#glyph-1-8'): string {
    return '<use x="'.$x.'" y="'.$y.'" xlink:href="'.$ref.'"/>';
}
function vectorWord(int $x,int $y,string $text,int $width=2): string {
    return '<word xMin="'.$x.'" xMax="'.($x+$width).'" yMin="'.($y-2).'" yMax="'.($y+1).'">'.$text.'</word>';
}

// Scale by 20, subtract the crop origin and flip the PDF y axis. Only
// the intersection of the inherited rectangular clips belongs to the path.
$clips='<defs><clipPath id="clip1"><path d="M11 6 L19 6 L19 25 L11 25 Z"/></clipPath>'.
    '<clipPath id="clip2"><path d="M12 8 L20 8 L20 24 L12 24 Z M12 8"/></clipPath></defs>';
$curve='d="M11 42 L15 37 C16 35 17 30 18 26 Z" transform="matrix(1,0,0,-1,0,50)"';
$word=vectorWord(20,11,'λ');
$outside='<path d="M1 1 L2 2" fill="#003300"/>';
$line='<path d="M11 7 L13 12" stroke="#000000" stroke-width="0" fill="none"/>';
foreach ([false,true] as $modern) {
    $style=$modern ?
        'fill="#204080" fill-rule="evenodd" stroke="rgb(100%, 50%, 0%)" stroke-width=".25" stroke-linecap="round" stroke-linejoin="bevel"' :
        'style="fill:#204080;fill-rule:evenodd;stroke:rgb(100%,50%,0%);stroke-width:.25;stroke-linecap:round;stroke-linejoin:bevel;"';
    $paint=$modern ? 'fill="rgb(0,102,153)" fill-opacity="1"' : 'style="fill:rgb(0,102,153);fill-opacity:1;"';
    $glyph=vectorGlyph(20,11,$modern?'#glyph-1-8':'#glyph1-8');
    $art=$clips.$outside.'<g clip-path="url(#clip1)"><path '.$curve.' '.$style.' clip-path="url(#clip2)"/></g>'.
        $line.'<g '.$paint.'>'.vectorGlyph(2,3).$glyph.'</g>';
    $drawing=vectorRead($art,vectorWord(2,3,'Outside').$word);
    $expected=['version'=>1,'width'=>1000,'height'=>700,'paths'=>[
        ['d'=>[['M',20,60],['L',100,160],['C',120,200,140,300,160,380],['Z']],
            'fill'=>'#204080','stroke'=>'#ff8000','lineWidth'=>5,'cap'=>'round','join'=>'bevel',
            'rule'=>'evenodd','clip'=>[40,60,140,320]],
        ['d'=>[['M',20,40],['L',60,140]],'fill'=>null,'stroke'=>'#000000','lineWidth'=>0.5,
            'cap'=>'butt','join'=>'miter','rule'=>'nonzero']],
        'labels'=>[['text'=>'λ','x'=>220,'y'=>110,'width'=>40,'height'=>60,'color'=>'#006699']]];
    vectorCheck(json_decode(json_encode($drawing,JSON_THROW_ON_ERROR),true)==$expected,
        'Shape, scale, colour, order, clipping or label data changed for '.($modern?'presentation attributes':'inline styles'));
}

$rejected=0;
$misses=[];
function vectorRefuse(string $name,callable $read): void {
    global $rejected,$misses;
    try {
        $read();
        $misses[]=$name;
    } catch (InvalidArgumentException $e) {
        vectorCheck(trim($e->getMessage())!=='','Missing teacher guidance for '.$name);
        $rejected++;
    }
}
// An overpainted key cannot move to the foreground just because Canvas
// paints all labels last. The same rectangle under a label is legitimate.
$cover='<path fill="#ffffff" d="M19 8 L23 8 L23 13 L19 13 Z"/>';
$letter='<g fill="#000000">'.vectorGlyph(20,11).'</g>';
$behind=vectorRead($line.$cover.$letter,$word);
vectorCheck(count($behind['paths'])===2 && array_column($behind['labels'],'text')===['λ'],
    'Keep a printed label on top of its background');
vectorRefuse('label hidden by a later cover',fn()=>vectorRead($line.$letter.$cover,$word));
$stripe='<path stroke="#ffffff" stroke-width="4" fill="none" d="M18 10.5 L24 10.5"/>';
vectorRefuse('label hidden by a later stroke',fn()=>vectorRead($line.$letter.$stripe,$word));
vectorCheck(count(vectorRead($clips.$letter.'<g clip-path="url(#clip1)">'.$stripe.'</g>',$word)['labels'])===1,
    'A clipped stripe ending before the label must not suppress visible text');
vectorCheck(count(vectorRead($letter.$line,$word)['labels'])===1,
    'A later stroke elsewhere on the page must not hide an unrelated label');
// The word occupies x=20..22, y=9..12. The outline encloses the word and
// the arch crosses it only in the straight chord between its endpoints.
// In contrast the second cubic passes through (21,10.5) at t=1/2, though
// its chord misses completely. Paint order matters even for white ink.
$frame='M18 7 L24 7 L24 14 L18 14 Z';
$outline='<path fill="none" stroke="#222222" stroke-width=".25" d="'.$frame.'"/>';
$arch='<path fill="none" stroke="#222222" stroke-width=".25" d="M15 10.5 C15 6 27 6 27 10.5"/>';
$curvedCover='<path fill="none" stroke="#ffffff" stroke-width="4" d="M15 15 C19 9 23 9 27 15"/>';
foreach (['enclosing outline'=>$outline,'nearby cubic'=>$arch] as $name=>$stroke) {
    $visible=vectorRead($letter.$stroke,$word);
    vectorCheck(count($visible['paths'])===1 && array_column($visible['labels'],'text')===['λ'],
        'Keep the visible letter beside a later '.$name);
}
vectorRefuse('later curved cover',fn()=>vectorRead($letter.$curvedCover,$word));
vectorRefuse('page-sized whiteout painted after a word',fn()=>
    vectorRead($letter.'<path fill="#ffffff" d="M0 0 L100 0 L100 50 L0 50 Z"/>'.$line,$word));
vectorRefuse('broad stroke entering from outside selection',fn()=>
    vectorRead($letter.$line.'<path fill="none" stroke="#ffffff" stroke-width="12" d="M14 4 L28 4"/>',$word));
// At the very top of the advance box, a leader can end in the blank
// margin between the glyph and the edge of its nominal line height.
foreach (['g','symbol'] as $tag) {
    $definition='<defs><'.$tag.' id="glyph-1-8"><path d="M0 -1 L2 -1 L2 0 L0 0 Z"/></'.$tag.'></defs>';
    $leader='<path fill="none" stroke="#222222" stroke-width=".1" d="M18 6 L21 9.2"/>';
    vectorCheck(count(vectorRead($definition.$letter.$leader,$word)['labels'])===1,'Leader in empty margin');
    vectorRefuse('leader covers glyph in '.$tag,fn()=>
        vectorRead($definition.$letter.str_replace('9.2','10.5',$leader),$word));
}
vectorRefuse('outline made into an opaque white cover',fn()=>
    vectorRead($letter.str_replace('fill="none"','fill="#ffffff"',$outline),$word));
// The visible tail of a word centred outside the crop supplies no text.
$partial=vectorRead($line.'<g>'.vectorGlyph(11,11).'</g>',vectorWord(4,11,'Outside',8));
vectorCheck(!$partial['labels'],'An outside word fragment must not be exposed');
// pdftocairo can position an actual empty glyph between “25” and “cm”.
// pdftotext returns just the two words. The empty glyph can land a small
// fraction inside the left advance box or several spaces can share the gap.
$number=vectorGlyph(20,11).vectorGlyph(21,11);
$units=vectorGlyph(25,11).vectorGlyph(26,11);
$measurement=vectorWord(20,11,'25').vectorWord(25,11,'cm');
$plain=vectorRead($line.'<g>'.$number.$units.'</g>',$measurement);
foreach ([
    'glyph-1-3'=>"<g><g id=\"glyph-1-3\">\n</g></g>",
    'glyph1-7'=>'<symbol id="glyph1-7" overflow="visible"><path style="stroke:none;" d="M 0 0 "/></symbol>',
    'glyph2-5'=>'<symbol id="glyph2-5" overflow="visible"><path style="stroke:none;" d=""/></symbol>',
] as $id=>$definition) {
    $definition='<defs>'.$definition.'</defs>';
    $space=vectorGlyph(22,11,'#'.$id);
    $row=$definition.$line.'<g>'.$number.$space.$space.$units.'</g>';
    vectorCheck(vectorRead($row,$measurement)===$plain,'Spaces must preserve both words exactly');
    vectorCheck(vectorRead(str_replace('x="22"','x="21.9999"',$row),$measurement)===$plain,
        'Space at the rounded end of the first word');
    vectorRefuse('empty symbol cannot supply hidden text',fn()=>vectorRead(
        $definition.$line.'<g>'.$space.'</g>',vectorWord(22,11,'X')));
    vectorRefuse('missing ink in a unit',fn()=>vectorRead(
        $definition.$line.'<g>'.$number.$space.vectorGlyph(25,11).vectorGlyph(26,11,'#'.$id).'</g>',$measurement));
    vectorRefuse('unmatched visible glyph beside a space',fn()=>vectorRead(
        $row.'<g>'.vectorGlyph(23,11).'</g>',$measurement));
    vectorRefuse('unmatched word beside a space',fn()=>vectorRead($row,$measurement.vectorWord(29,11,'X')));
    vectorRefuse('overpainted unit still blocked',fn()=>vectorRead(
        $row.'<path d="M24 7 L28 7 L28 13 L24 13 Z" fill="#ffffff"/>',$measurement));
}
foreach (['<path d="M 0 0 L0.01 0.01"/>','<path style="stroke:none;" d="M 0 0 L1 0 L1 1 Z"/>',
    '<path style="stroke:none;" fill="#000000"/>','<path style="stroke:none;" transform="translate(1)" d=""/>',
    '<use xlink:href="#glyph-1-8"/>','<g/>','<text>1</text>'] as $drawn) {
    $refs='<defs><g id="glyph-1-3">'.$drawn.'</g></defs>';
    vectorRefuse('unknown or painted glyph between words',fn()=>vectorRead(
        $refs.$line.'<g>'.$number.vectorGlyph(22,11,'#glyph-1-3').$units.'</g>',$measurement));
}
vectorRefuse('spaces count toward glyph limit',fn()=>vectorRead(
    $definition.$line.'<g>'.str_repeat($space,2502).'</g>'));

// Tall labels are not necessarily rotated. Require a consistent printed
// baseline and progress from the correct end of the word, not an aspect ratio.
$upright=vectorRead($line.'<g>'.vectorGlyph(20,11).'</g>',vectorWord(20,11,'I',1));
vectorCheck(!isset($upright['labels'][0]['rotation']),'Upright narrow letter');
$axisWord='<word xMin="20" xMax="24" yMin="8" yMax="18">Time</word>';
$axis=function(array $points) use ($line,$axisWord) {
    $run=implode('',array_map(static fn($xy)=>vectorGlyph(...$xy),$points));
    return vectorRead($line.'<g>'.$run.'</g>',$axisWord)['labels'][0];
};
foreach ([
    90=>[[21,8],[21,10],[21,13],[21,16]],
    -90=>[[23,18],[23,16],[23,13],[23,10]]
] as $rotation=>$glyphs) {
    $axisLabel=$axis($glyphs);
    vectorCheck($axisLabel['rotation']===$rotation && $axisLabel['text']==='Time' &&
        $axisLabel['height']===200.0 && $axisLabel['width']===80.0,'On-page extent and reading direction');
}
foreach ([
    'diagonal'=>[[20,8],[21,10],[22,13],[23,16]],
    'backtracking'=>[[21,8],[21,14],[21,13],[21,16]],
    'corner'=>[[21,8],[21,10],[22,13],[21,16]],
    'overprinted'=>[[21,8],[21,8],[21,13],[21,16]],
    'wrong edge'=>[[21,18],[21,16],[21,13],[21,10]],
] as $name=>$points) vectorRefuse('uncertain direction '.$name,fn()=>$axis($points));
vectorRefuse('ambiguous single turned letter',fn()=>vectorRead(
    $line.'<g>'.vectorGlyph(23,18).'</g>',str_replace('Time','Y',$axisWord)));
foreach ([
    'duplicate colour'=>'fill="#000000" style="fill:#ffffff"',
    'gradient'=>'fill="url(#paint)"',
    'transparent stroke'=>'stroke="#000000" stroke-opacity="0.25"',
    'transparent fill'=>'style="fill:#000000;fill-opacity:0"',
    'invalid dashes'=>'stroke="#000000" stroke-dasharray="2,-2"',
    'unknown cap'=>'stroke-linecap="sharp"',
    'invalid join'=>'stroke-linejoin="arcs"',
    'unknown rule'=>'fill-rule="custom"',
    'missing clip'=>'clip-path="url(#clip999)"',
    'bad paint'=>'stroke="rgb(256,0,0)"',
    'invalid transform'=>'transform="rotate(15)"',
    'oversized stroke'=>'stroke="#000000" stroke-width="13"',
    'negative stroke'=>'stroke="#000000" stroke-width="-1"',
] as $name=>$attributes) {
    vectorRefuse($name,fn()=>vectorRead($line.'<path d="M11 6 L12 10" '.$attributes.'/>'));
}
// A rotated line keeps its start, dash lengths and signed phase. Numbers
// are in source units, not percentages of stroke width or the crop.
$transformed='<path fill="none" stroke="#000000" d="M4 8 L20 8" transform="matrix(0,.5,-.5,0,32,8)" ';
foreach (['stroke-dasharray="2,.5 1" stroke-dashoffset="-1"',
          'style="stroke-dasharray: 2 , .5, 1; stroke-dashoffset:-1;"'] as $style) {
    $path=vectorRead($transformed.$style.'/>')['paths'][0];
    vectorCheck($path['d']==[['M',360,100],['L',360,260]] && $path['dash']==[20,5,10] &&
        $path['dashOffset']==-10,'Changed the direction or spacing of a rotated stroke');
}
$start='<path d="M11 8 L55 8" stroke="#000000" fill="none" ';
$dot=vectorRead($start.'stroke-linecap="round" stroke-dasharray="0 2"/>')['paths'][0];
vectorCheck($dot['dash']==[0,40] && $dot['dashOffset']==0,'Missing round dots');
vectorCheck(!isset(vectorRead($start.'stroke-dasharray="none"/>')['paths'][0]['dash']),'Solid line changed');
foreach (['','2,,2','2,',',2','2;2','1px 2','5%','0 0','0 2','2 0','0.01 2','1 500',str_repeat('1 ',17)] as $v)
    vectorRefuse('malformed dash list',fn()=>vectorRead($start.'stroke-dasharray="'.$v.'"/>'));
foreach (['stroke-dashoffset="500"','stroke-dashoffset="2%"','style="stroke-dasharray:4"',
          'transform="matrix(1,0,0,.97,0,1)"','transform="matrix(1,0,.6,.8,-5,1)"'] as $v)
    vectorRefuse('unsupported dash transform or phase',fn()=>vectorRead($start.'stroke-dasharray="1,2" '.$v.'/>'));
vectorRefuse('too many dash intervals',fn()=>vectorRead(str_repeat($start.'stroke-dasharray=".025 .025"/>',80)));
vectorRefuse('possibly hidden by dashed stroke',fn()=>vectorRead($letter.
    str_replace('stroke-width','stroke-dasharray="10,5" stroke-width',$stripe),$word));
foreach (['M11 7 L13','H12 7','M11 7 Q12 8 13 9','M11 7 L13 12 garbage','M9 7 L13 12'] as $d)
    vectorRefuse('incomplete command or cropped line '.$d,fn()=>vectorRead($line.'<path d="'.$d.'"/>'));
foreach ([
    'empty selection'=>[$outside,''],
    'masked line'=>[$line.'<g mask="url(#mask)">'.$line.'</g>',''],
    'invisible group'=>['<g opacity="0">'.$line.'</g>',''],
    'image in drawing'=>[$line.'<use xlink:href="#image1"/>',''],
    'unknown element'=>[$line.'<foreignObject/>',''],
    'unmatched word'=>[$line,$word],
    'unmatched glyph'=>[$line.'<g>'.$glyph.'</g>',''],
    'unpainted label'=>[$line.'<g fill-opacity="0">'.$glyph.'</g>',$word],
    'clipped label'=>[$clips.$line.'<g clip-path="url(#clip1)">'.$glyph.'</g>',$word],
    'duplicated word'=>[$line.'<g>'.$glyph.'</g>',$word.$word],
    'cropped word'=>[$line.'<g>'.vectorGlyph(11,11).'</g>',vectorWord(9,11,'A',4)],
    'nonrectangular clip'=>[str_replace('L19 6','L18 7',$clips).'<g clip-path="url(#clip1)">'.$line.'</g>',''],
] as $name=>[$art,$words]) vectorRefuse($name,fn()=>vectorRead($art,$words));
vectorRefuse('disallowed XML declarations',fn()=>(new StemStudioPdfDrawing())->read(
    '<!DOCTYPE svg [<!ENTITY test "example">]>'.vectorSvg($line),vectorWords(''),[200,100,1000,700],[2000,1000]));
vectorRefuse('wrong page aspect',fn()=>vectorRead($line,'',[200,100,1000,700],[2000,1500]));
foreach ([[200,100,7,700],[200,100,1000,7],[1500,100,1000,700],[200,500,1000,700],
    [-1,100,1000,700],['200',100,1000,700],[200,100,1000.5,700]] as $box)
    vectorRefuse('invalid crop',fn()=>vectorRead($line,'',$box));

// Match a complete direct text run with words in their spatial order.
// A visible occurrence on another line cannot confirm a missing label.
$bbox=vectorWords(vectorWord(26,11,'two',3).vectorWord(20,11,'one',3).vectorWord(20,21,'two',3));
$page=fn($runs)=>'<pdf2xml><page number="2">'.$runs.'</page></pdf2xml>';
$run='<text top="9" left="20" height="3" width="9"><b>one</b> two</text>';
$proof=fn($runs)=>StemStudioPdfDrawing::printedWords($bbox,$page($runs),2);
vectorCheck(array_keys(array_filter($proof($run)))===[1,0],'Match the full run in reading order');
foreach ([$run.$run,str_replace('one','two',$run),str_replace('two','three',$run),str_replace('20','21',$run),
    str_replace('width="9"','width="10"',$run),str_replace('top="9"','top="19"',$run)] as $other) {
    vectorCheck(!array_filter($proof($other)),'Ambiguous or different painted text supported the wrong label');
}
vectorRefuse('wrong printed page',fn()=>StemStudioPdfDrawing::printedWords($bbox,$page($run),1));
// On a vertical label the direct text stream supplies a baseline but no
// horizontal advance. Word order in the XML is independent of paint order.
foreach ([-90,90] as $direction) {
    $first=$direction===90?10:21;
    $next=$direction===90?21:10;
    $x=$direction===90?21:23;
    $y=$direction===90?7:28;
    $vertical=fn($t,$label)=>'<word xMin="20" xMax="24" yMin="'.$t.'" yMax="'.($t+10).'">'.$label.'</word>';
    $units=$vertical($next,'(s)');
    $wordBox=$vertical($first,'Time');
    $direct='<text top="'.$y.'" left="'.$x.'" height="4" width="0">Time (s)</text>';
    $match=fn($runs,$boxes=null)=>StemStudioPdfDrawing::printedWords(
        vectorWords($boxes??$units.$wordBox),$page($runs),2);
    vectorCheck($match($direct)===[1=>$direction,0=>$direction],'Vertical label lost its reading order');
    foreach ([$direct.$direct,str_replace('Time (s)','(s) Time',$direct),str_replace('(s)','(h)',$direct),
        str_replace('height="4"','height="5"',$direct),str_replace('left="'.$x.'"','left="31"',$direct),
        str_replace('Time (s)','Time (s) Max',$direct)] as $conflict)
        vectorCheck(!array_filter($match($conflict)),'Unproven vertical label');
    foreach ([$units.$wordBox.$wordBox,$units,str_replace('xMax="24"','xMax="25"',$units).$wordBox] as $boxes)
        vectorCheck(!array_filter($match($direct,$boxes)),'Ambiguous or incomplete vertical column');
}
vectorRefuse('printed XML declaration',fn()=>StemStudioPdfDrawing::printedWords(
    $bbox,'<!DOCTYPE pdf2xml SYSTEM "other.dtd">'.$page($run),2));

// A plot bounding box belongs to the drawing. A teacher selection does
// not license cutting an unbounded line, polygon or row of labels.
$window='<defs><clipPath id="clip-0"><path d="M15 10 L25 10 L25 20 L15 20 Z"/></clipPath></defs>';
$frame=static fn($art)=>$window.'<g clip-path="url(#clip-0)">'.$art.'</g>';
$round=' fill="none" stroke="#123456" stroke-width=".2" stroke-linecap="round" stroke-linejoin="round"';
$trace='<path'.$round.' d="M0 12 L40 12 L40 17 L0 17"/>';
$plot=vectorRead($frame($trace))['paths'][0];
vectorCheck($plot['clip']==[100,100,200,200] && $plot['moveClip']===true && $plot['lineWidth']==4 &&
    $plot['d']==[['M',97,140],['L',303,140],['M',303,240],['L',97,240]],
    'Disconnected visible runs must not grow a joining line inside the frame');
$cross='<path'.$round.' d="M0 0 L40 40"/>';
vectorCheck(vectorRead($frame($cross))['paths'][0]['d']==[['M',97,197],['L',203,303]],
    'The diagonal must follow the exact original line');
$closed=vectorRead($frame('<path'.$round.' d="M0 12 L19 12 L19 17 Z M0 12"/>'))['paths'][0];
vectorCheck(count($closed['d'])===4 && $closed['d'][3]===['L',97.0,218.16],
    'Keep the final return stroke when closing a cropped loop');
$tip='<path d="M15 20 L16 8 L17 20" stroke="#000000" stroke-width=".2" fill="none"';
foreach ([''=>4,'stroke-miterlimit="4.5"'=>4.5,'stroke-miterlimit="10"'=>10] as $attr=>$limit) {
    $corner=vectorRead($tip.' '.$attr.'/>')['paths'][0];
    vectorCheck(($corner['miterLimit']??10)==$limit,'Preserve the source angle tip');
}
foreach (['0','-1','101','none'] as $value) {
    vectorRefuse('invalid corner limit '.$value,fn()=>vectorRead($tip.' stroke-miterlimit="'.$value.'"/>'));
}

$rect='<rect x="1" y="12" width="88" height="6" fill="#eeab3c" fill-opacity=".55"/>';
$paint=vectorRead($frame($rect))['paths'][0];
vectorCheck($paint['fill']==='#eeab3c' && $paint['fillOpacity']===.55 && $paint['moveClip'] &&
    $paint['d']==[['M',99,140],['L',301,140],['L',301,260],['L',99,260],['Z']],
    'Keep the plotted region, shade and clip of a rectangle');
$triangle='<path fill="#888888" fill-rule="evenodd" d="M0 12 L20 12 L20 17 Z M0 12"/>';
$area=vectorRead($frame($triangle))['paths'][0];
vectorCheck($area['d']==[['M',99,214.75],['L',99,140],['L',200,140],['L',200,240],['Z']] &&
    $area['rule']==='evenodd' && $area['moveClip'],'Keep the sloping edge of clipped shading');
vectorCheck(vectorRead($frame('<path'.$round.' d="M0 2 L70 2"/>'.$triangle))['paths']==[$area],
    'A line that misses the plotting window must not become an object');
vectorCheck(!isset(vectorRead($frame('<path'.$round.' d="M12 15 L18 15"/>'))['paths'][0]['moveClip']),
    'Keep the existing mask for an intact path');
foreach ([
    'no clipping window'=>$trace,
    'plot extends beyond selection'=>str_replace('15 10','0 10',$frame($trace)),
    'phase cut by crop'=>$frame(str_replace(' d=',' stroke-dasharray="1,1" d=',$trace)),
    'cut cubic'=>$frame('<path'.$round.' d="M0 12 C14 10 15 12 20 12"/>'),
    'cut bevel'=>$frame(str_replace('linejoin="round"','linejoin="bevel"',$trace)),
    'cut open fill'=>$frame(str_replace(' Z M0 12','',$triangle)),
    'cut compound fill'=>$frame(str_replace('Z M0 12','Z M16 12 L18 13 L16 16 Z',$triangle)),
    'rounded background'=>$frame(str_replace('<rect','<rect rx="1"',$rect)),
    'rectangle with mask'=>$frame(str_replace('<rect','<rect mask="url(#m)"',$rect))
] as $reason=>$badArt) vectorRefuse($reason,fn()=>vectorRead($badArt.$line));

// A mask on a margin icon cannot paint inside the selection. Check all
// four edges, the image size, transform and uncertainty at a crop edge.
$def='<defs><image id="source-6" x="0" y="0" width="450" height="450" xlink:href="data:discard"/></defs>';
$icon=static fn($x,$y)=>'<use xlink:href="#source-6" transform="matrix(.01,0,0,.01,'.$x.','.$y.')"/>';
$masked=static fn($art)=>'<g mask="url(#mask-0)">'.$art.'</g>';
foreach ([[1,12],[61,12],[15,0],[15,41]] as [$x,$y]) {
    foreach ([$icon($x,$y),$masked($icon($x,$y))] as $outsideIcon)
        vectorCheck(vectorRead($def.$outsideIcon.$line)===vectorRead($line),'A proven margin icon changed the drawing');
}
foreach ([
    'visible image'=>$def.$icon(12,12),
    'partial masked image'=>$def.$masked($icon(6,15)),
    'antialiasing uncertain'=>$def.$masked($icon(5.45,15)),
    'image with missing definition'=>$icon(90,12),
    'image with unsupported translation'=>str_replace('x="0"','x="8"',$def).$icon(1,12),
    'negative scale'=>$def.str_replace('(.01','(-.01',$icon(61,15)),
    'extra masked path'=>$def.$masked($icon(61,15).$line),
    'unknown mask name'=>$def.str_replace('mask-0','other',$masked($icon(61,15))),
    'duplicate image'=>$def.$def.$icon(1,12)
] as $reason=>$badArt) vectorRefuse($reason,fn()=>vectorRead($badArt.$line));

// Poppler 22.12 omits zero origins and can mask a use directly. A footer
// containing many elements is only excludable by its own rectangular clip.
$source='<image id="image2" width="9" height="3" xlink:href="data:discard"/>';
$footer='<clipPath id="clip8"><rect x="0" y="0" width="42" height="3"/></clipPath>'.
    '<g id="surface9" clip-path="url(#clip8)">'.$line.'</g>';
$stamp='<mask id="mask7"><use xlink:href="#image2"/></mask>';
$marginDefs='<defs>'.$source.$footer.$stamp.'</defs>';
$marginUse=static fn($name,$x,$y)=>'<use xlink:href="#'.$name.'" mask="url(#mask7)" '.
    'transform="matrix(1,0,0,1,'.$x.','.$y.')"/>';
$small=$marginUse('image2',12,1);
$wide=$marginUse('surface9',12,42);
foreach ([$small,$wide,str_replace(' mask="url(#mask7)"','',$small)] as $margin)
    vectorCheck(vectorRead($marginDefs.$margin.$line)===vectorRead($line),'Exterior footer or icon changed the drawing');
foreach ([
    'visible direct mask'=>$marginDefs.$marginUse('image2',12,12),
    'direct icon touching left edge'=>$marginDefs.$marginUse('image2',1,20),
    'direct icon within antialiasing margin'=>$marginDefs.$marginUse('image2',.95,20),
    'footer touching top edge'=>$marginDefs.$marginUse('surface9',12,2),
    'footer crossing bottom edge'=>$marginDefs.$marginUse('surface9',12,39),
    'footer across full width'=>$marginDefs.$marginUse('surface9',4,20),
    'missing mask'=>str_replace($stamp,'',$marginDefs).$small,
    'duplicate mask'=>str_replace($stamp,$stamp.$stamp,$marginDefs).$wide,
    'missing surface'=>str_replace($footer,'',$marginDefs).$wide,
    'ambiguous surface'=>str_replace($footer,$footer.'<g id="surface9"/>',$marginDefs).$wide,
    'unknown clip'=>str_replace('url(#clip8)','url(#clip9)',$marginDefs).$wide,
    'object-relative clip'=>str_replace('<clipPath','<clipPath clipPathUnits="objectBoundingBox"',$marginDefs).$wide,
    'extra clip shape'=>str_replace('</clipPath>',$line.'</clipPath>',$marginDefs).$wide,
    'moved clip'=>str_replace('<rect ','<rect transform="translate(0 -20)" ',$marginDefs).$wide,
    'transformed group'=>str_replace('<g id="surface','<g transform="translate(0 -20)" id="surface',$marginDefs).$wide,
    'explicit empty origin'=>str_replace('<image ','<image x="" ',$marginDefs).$small,
    'offset origin'=>str_replace('<image ','<image y="12" ',$marginDefs).$small,
    'unknown competing href'=>$marginDefs.str_replace('<use ','<use href="#surface9" ',$small),
    'secondary translation'=>$marginDefs.str_replace('<use ','<use y="10" ',$small),
    'additional filter'=>$marginDefs.str_replace('<use ','<use filter="url(#blur)" ',$wide),
    'external mask'=>$marginDefs.str_replace('url(#mask7)','url(other.svg#mask7)',$small)
] as $reason=>$badArt) vectorRefuse($reason,fn()=>vectorRead($badArt.$line));

$bitmap=imagecreatetruecolor(2000,1000);
imagefill($bitmap,0,0,0xffffff);
$readPage=static fn($art,$text='')=>(new StemStudioPdfDrawing())->read(vectorSvg($art),vectorWords($text),
    [200,100,1000,700],[2000,1000],$bitmap,2000,[true]);
$wash='<rect x="15" y="15" width="5" height="4" fill="#002266" stroke="#aa2244" '.
    'fill-opacity=".2" stroke-opacity=".74" stroke-width=".1"/>';
$shaded=$readPage($wash)['paths'][0];
vectorCheck($shaded['fillOpacity']===.2 && $shaded['strokeOpacity']===.74,
    'Keep stroke and fill opacity independent on the printed page');
vectorRefuse('faint path without source page',fn()=>vectorRead($wash));
foreach (['0','.039','.19999','1.001','nan','20%'] as $alpha)
    vectorRefuse('unsupported opacity '.$alpha,fn()=>$readPage(str_replace('".2"','"'.$alpha.'"',$wash)));
vectorRefuse('opacity for nonexistent paint',fn()=>$readPage(str_replace('#aa2244','none',$wash)));
$symbol='<defs><symbol id="glyph-1-8"><path d="M0 -1 L1 -1 L1 0 L0 0 Z"/></symbol></defs>';
$glyph=vectorGlyph(20,15);
$labelText=vectorWord(20,15,'A');
$labelArt=$symbol.$line.$frame($glyph);
vectorRefuse('clipped label without page evidence',fn()=>vectorRead($labelArt,$labelText));
vectorRefuse('clipped invisible glyph',fn()=>$readPage($labelArt,$labelText));
imagefilledrectangle($bitmap,400,280,419,299,0);
vectorCheck($readPage($labelArt,$labelText)['labels'][0]['text']==='A','Complete, visible glyph inside a plot');
vectorRefuse('clip trims glyph ink',fn()=>$readPage(str_replace('25 ','20.5 ',$labelArt),$labelText));
vectorRefuse('missing outline at clip edge',fn()=>$readPage($line.$frame($glyph),$labelText));
vectorRefuse('later translucent cover',fn()=>$readPage($labelArt.str_replace('width="5"','width="8"',$wash),$labelText));
// A faint black fill is supported only as a verified plot background.
// The page pixels must show that tint, not just an arbitrary pale layer.
$shade='<rect x="15" y="10" width="10" height="10" fill="#000000" fill-opacity=".039"/>';
$axis='<path d="M15 15 L25 15" fill="none" stroke="#000000" stroke-width=".1"/>';
vectorRefuse('page contradicts shading',fn()=>$readPage($frame($axis.$shade)));
imagefilledrectangle($bitmap,300,200,499,399,0xf5f5f5);
imagefilledrectangle($bitmap,300,299,499,300,0x000000);
$chart=$readPage($frame($axis.$shade))['paths'];
vectorCheck(count($chart)===2 && $chart[1]['plotShade'] && $chart[1]['fillOpacity']===.039 &&
    $chart[1]['clip']==[100,100,200,200],'Verified chart shading stays over the marked plot');
vectorRefuse('background alone',fn()=>$readPage($frame($shade)));
vectorRefuse('mark outside shading',fn()=>$readPage($line.$frame($shade)));
vectorRefuse('layered shading',fn()=>$readPage($frame($axis.$shade.$shade)));
vectorRefuse('faint fill with no clip',fn()=>$readPage($axis.$shade));
vectorRefuse('different shade width',fn()=>$readPage($frame($axis.str_replace('width="10"','width="9"',$shade))));
vectorRefuse('wrong printed tone',fn()=>$readPage($frame($axis.str_replace('.039','.10',$shade))));
vectorRefuse('coloured faint fill',fn()=>$readPage($frame($axis.str_replace('#000000','#000066',$shade))));
unset($readPage,$bitmap);

// Exercise each budget exactly and just over, including commands spread
// across multiple paths and a 32-code-point word with multibyte glyphs.
vectorCheck(count(vectorRead(str_repeat($line,400))['paths'])===400,'Maximum number of paths');
vectorRefuse('401 paths',fn()=>vectorRead(str_repeat($line,401)));
$long='<path d="M11 7 '.str_repeat('L12 8 ',2997).'"/>';
vectorCheck(count(vectorRead($line.$long)['paths'][1]['d'])===2998,'Maximum combined commands');
vectorRefuse('3002 commands',fn()=>vectorRead($line.$long.$line));
$glyphs=$words='';
for ($i=0;$i<64;$i++) {
    $x=12+5*($i%8);
    $y=8+4*intdiv($i,8);
    $glyphs.=vectorGlyph($x,$y);
    $words.=vectorWord($x,$y,'X');
}
vectorCheck(count(vectorRead($line.'<g>'.$glyphs.'</g>',$words)['labels'])===64,'Maximum labels');
vectorRefuse('65 labels',fn()=>vectorRead($line.'<g>'.$glyphs.vectorGlyph(55,10).'</g>',$words.vectorWord(55,10,'X')));
$wide=fn($n)=>vectorRead($line.'<g>'.implode('',array_map(fn($i)=>vectorGlyph(10+$i,11),range(0,$n-1))).
    '</g>',vectorWord(10,11,str_repeat('λ',$n),$n));
vectorCheck(mb_strlen($wide(32)['labels'][0]['text'])===32,'Maximum label length');
vectorRefuse('33 code points',fn()=>$wide(33));
vectorCheck(!$misses,'Unexpectedly accepted '.implode(', ',$misses));
echo "Poppler styles, paint order, scale, label ownership, limits and $rejected unsupported cases passed.\n";
