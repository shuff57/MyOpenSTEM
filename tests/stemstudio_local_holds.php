<?php
// Local holds which were narrowed. Each rule is shown both ways: the good
// card clears, and a clipped table, missing work or wrong key is still held.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$checks=0;
function holdCheck(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}

// One synthetic page: ruled lines and Helvetica words, 612 x 792 points,
// measured from the top.
function holdPage(array $lines,array $words,string $extra='',bool $remapped=false,string $other=''): array {
    $s="0.8 w\n";
    foreach ($lines as [$x,$y,$u,$v]) $s.=sprintf("%F %F m %F %F l S\n",$x,792-$y,$u,792-$v);
    $s.=$extra;
    foreach ($words as [$x,$y,$text]) $s.=sprintf("BT /F1 11 Tf %F %F Td (%s) Tj ET\n",$x,792-$y,addcslashes($text,'\\()'));
    $objects=['<< /Type /Catalog /Pages 2 0 R >>','<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 5 0 R >> >> /Contents 4 0 R >>',
        '<< /Length '.strlen($s)." >>\nstream\n".$s."endstream",
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica'.($remapped?' /ToUnicode 6 0 R':'').' >>'];
    if ($remapped) {
        $map="/CIDInit /ProcSet findresource begin 12 dict begin begincmap /CMapName /M def /CMapType 2 def\n".
            "1 begincodespacerange <00> <ff> endcodespacerange 1 beginbfchar <31> <0031> endbfchar\n".
            "endcmap CMapName currentdict /CMap defineresource pop end end\n";
        $objects[]='<< /Length '.strlen($map)." >>\nstream\n".$map.'endstream';
    }
    // An empty page before or after this one.
    if ($other!=='') {
        $objects[]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] >>';
        $kids=$other==='next'?'3 0 R '.count($objects).' 0 R':count($objects).' 0 R 3 0 R';
        $objects[1]="<< /Type /Pages /Kids [$kids] /Count 2 >>";
    }
    $pdf="%PDF-1.4\n";
    $offsets=[];
    foreach ($objects as $i=>$object) {
        $offsets[]=strlen($pdf);
        $pdf.=($i+1)." 0 obj\n$object\nendobj\n";
    }
    $xref=strlen($pdf);
    $size=count($objects)+1;
    $pdf.="xref\n0 $size\n0000000000 65535 f \n";
    foreach ($offsets as $at) $pdf.=sprintf("%010d 00000 n \n",$at);
    $pdf.="trailer\n<< /Size $size /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    $dir=sys_get_temp_dir().'/holds-'.bin2hex(random_bytes(8));
    mkdir($dir,0700);
    try {
        file_put_contents("$dir/p.pdf",$pdf);
        $number=$other==='previous'?2:1;
        stemStudioPdfProcess(['/usr/bin/pdftoppm','-f',"$number",'-l',"$number",'-r','130','-png','-singlefile',
            "$dir/p.pdf","$dir/p"],100000);
        return stemStudioPrintedTables("$dir/p.pdf","$dir/p.png",$number);
    } finally {
        foreach (glob("$dir/*") as $file) unlink($file);
        rmdir($dir);
    }
}

// A ruled grid with the given rows of text at column x positions.
function holdGrid(array $rows,int $left=60,int $top=100,array $skip=[]): array {
    $columns=count($rows[0]);
    $lines=$words=[];
    for ($r=0;$r<=count($rows);$r++) if (!in_array("h$r",$skip,true))
        $lines[]=[$left,$top+$r*30,$left+$columns*110,$top+$r*30];
    for ($c=0;$c<=$columns;$c++) if (!in_array("v$c",$skip,true))
        $lines[]=[$left+$c*110,$top,$left+$c*110,$top+count($rows)*30];
    foreach ($rows as $r=>$row) foreach ($row as $c=>$text)
        if ($text!=='') $words[]=[$left+$c*110+12,$top+$r*30+19,$text];
    // The directions a worksheet prints above its table.
    $words[]=[$left,$top-12,'Use this table.'];
    return [$lines,$words];
}

$rows=[['Atom','Protons','Electrons'],['First','11',''],['Second','','17']];
$card=static fn(array $r)=>['type'=>'table','prompt'=>'Complete the table.','table'=>['rows'=>array_map(
    static fn($row)=>array_map(static fn($c)=>$c===''?['answer'=>'9']:$c,$row),$r)]];
[$lines,$words]=holdGrid($rows);
$printed=holdPage($lines,array_merge($words,[[60,300,'2. Name one element.']]));
holdCheck(count($printed)===1 && stemStudioCardTablesProven($card($rows),$printed),'A complete ruled table was not proven');
$prompted=['type'=>'essay','prompt'=>"Complete the table.\nAtom | Protons | Electrons\nFirst | 11 | ___\nSecond | (blank) | 17"];
holdCheck(stemStudioCardTablesProven($prompted,$printed),'The same table in the wording was not proven');

// A card which lost or changed anything is still held.
foreach ([
    'dropped row'=>[$rows[0],$rows[1]],
    'dropped column'=>[['Atom','Protons'],['First','11'],['Second','']],
    'changed given'=>[$rows[0],['First','12',''],$rows[2]],
    'a blank printed as a value'=>[$rows[0],$rows[1],['Second','',['answer'=>'17']]],
    'a value printed as a blank'=>[$rows[0],['First','11','11'],$rows[2]],
    'extra row'=>[...$rows,['Third','1','1']],
] as $why=>$bad) holdCheck(!stemStudioCardTablesProven($card($bad),$printed),"Proven despite a $why");
holdCheck(!stemStudioCardTablesProven(['type'=>'essay','prompt'=>$prompted['prompt']."\n\nName | Mass\nA | ___"],$printed),
    'One of two tables was never compared');
holdCheck(!stemStudioCardTablesProven(['type'=>'essay','prompt'=>'Use the chart.'],$printed),'A card with no table was proven');

// Printed tables which are not completely shown prove nothing.
$whole=$card($rows);
$held=static function (array $lines,array $words,string $extra='',string $other='') use ($whole): bool {
    return !stemStudioCardTablesProven($whole,holdPage($lines,$words,$extra,false,$other));
};
[$l,$w]=holdGrid($rows,60,100,['h3']);
holdCheck($held($l,$w),'An unruled bottom border was accepted');
[$l,$w]=holdGrid($rows,60,100,['v3']);
holdCheck($held($l,$w),'An unruled right border was accepted');
[$l,$w]=holdGrid($rows,60,705);
holdCheck($held($l,$w),'A table running to the foot of the page was accepted');
[$l,$w]=holdGrid($rows,285);
holdCheck($held($l,$w),'A table running off the side of the page was accepted');
[$l,$w]=holdGrid($rows);
$cut=array_merge($l,[[390,190,390,215]]);
holdCheck($held($cut,$w),'Rules continuing below the table were accepted');
holdCheck($held($lines,$words,"0.8 0.8 0.8 rg 282 634 106 26 re f 0 0 0 rg\n"),'A shaded blank was accepted');
holdCheck($held($lines,$words,"290 640 m 370 655 l S\n"),'A drawing in a blank cell was accepted');
holdCheck($held($lines,[[72,119,'Atom'],[182,119,'Protons']]),'Missing printed text was accepted');
// A closed grid at a page break looks whole, so where it sits counts.
[$l,$w]=holdGrid($rows,60,620);
holdCheck($held($l,$w,'','next'),'A table ending the page near the foot was accepted');
holdCheck($held($l,array_merge($w,[[300,760,'2']]),'','next'),'A page number below counted as more worksheet');
holdCheck(!$held($l,array_merge($w,[[60,725,'2. Name one element.']]),'','next'),'A table with a question below it was held');
// A one-page upload may be one sheet of a longer scan.
holdCheck($held($l,$w),'A table ending a one-page file near the foot was accepted');
holdCheck(!$held($l,array_merge($w,[[60,725,'2. Name one element.']])),'A one-page table with a question below was held');
[$l,$w]=holdGrid($rows,60,80);
array_pop($w);
holdCheck($held($l,$w,'','previous'),'A table starting the page with nothing above was accepted');
holdCheck($held($l,array_merge($w,[[60,30,'Name Date']]),'','previous'),'A running head counted as directions');
holdCheck($held($l,$w),'A table starting a one-page file with nothing above was accepted');
holdCheck(!$held($l,array_merge($w,[[60,74,'Use this table.']])),'A one-page table with directions above was held');
// A table printed as two grids is not shown by either half.
$half=[['Atom','Protons'],['First','11'],['Second','']];
$rest=[['Atom','Protons'],['Third','8'],['Fourth','']];
$split=static function (array $card1,array $first,array $second) use ($card): bool {
    return !stemStudioCardTablesProven($card($card1),
        holdPage(array_merge($first[0],$second[0]),array_merge($first[1],$second[1])));
};
// holdGrid puts the directions last, so this is a grid with none of its own.
$bare=static function (array $grid): array { array_pop($grid[1]); return $grid; };
$left=holdGrid($half);
holdCheck($split($half,$left,$bare(holdGrid($rest,60,220))),'Half of a table split downwards was accepted');
holdCheck($split($half,$left,$bare(holdGrid([['Third','8']],60,220))),'A table with one row printed apart was accepted');
holdCheck($split($half,$left,$bare(holdGrid($rest,60,220,['h3']))),'A second half with an open foot was ignored');
holdCheck($split($half,$left,$bare(holdGrid($rest,320))),'Half of a table split across was accepted');
holdCheck($split($rest,$bare($left),holdGrid($rest,320)),'A second half with the only directions was accepted');
[$l,$w]=$bare($left);
holdCheck($split($half,[$l,array_merge($w,[[232,88,'Use both parts of this table.']])],$bare(holdGrid($rest,320))),
    'Halves under one line of directions were accepted');
// A wide table wrapped by columns keeps its rows, not its column count.
$more=[['Neutrons','Mass','Charge'],['12','23',''],['18','','0']];
$last=[['Neutrons'],['12'],['']];
holdCheck($split($half,$left,$bare(holdGrid($more,60,220))),'Columns wrapped below were ignored');
holdCheck($split($half,$left,$bare(holdGrid($last,60,220))),'One column wrapped below was ignored');
holdCheck($split($half,$left,$bare(holdGrid($last,320))),'One column wrapped beside was ignored');
// Separate tables, each with its own wording, are whole.
holdCheck(!$split($half,$left,holdGrid($rest,60,250)),'A table with another question below it was held');
holdCheck(!$split($half,$left,holdGrid($rest,320)),'A table beside another question was held');
holdCheck(!$split($rest,$left,holdGrid($rest,320)),'The second of two questions side by side was held');
[$l,$w]=$bare(holdGrid($rest,320));
holdCheck(!$split($half,$left,[$l,array_merge($w,[[292,140,'2.']])]),'Tables numbered between them were held');
holdCheck(!$split($half,$left,$bare(holdGrid([...$rows,['Third','1','1']],60,250))),'A different table below was taken for the rest');

[$l,$w]=holdGrid($rows);
holdCheck($held($l,array_merge($w,[[60,300,'(continued)']])),'A continued table was accepted');
holdCheck(holdPage($lines,[])===[],'A page without text proved a table');
holdCheck(holdPage($lines,$words,'',true)===[],'A font outside the file with its own character map was trusted');

// The corner of a grid may be left unruled, but nothing else.
$corner=[['','Protons','Electrons'],['First','11',''],['Second','','17']];
[$l,$w]=holdGrid($corner,60,100,['h0','v0']);
$l=array_merge($l,[[170,100,390,100],[60,130,60,190]]);
holdCheck(stemStudioCardTablesProven($card($corner),holdPage($l,$w)),'An open corner was not proven');

// The page review keeps a proven card as it was and holds an unproven one.
$reviewed=['type'=>'table','prompt'=>'Complete the table.','table'=>$whole['table'],'sourcePage'=>1,
    'verified'=>true,'answerVerified'=>true,'points'=>1];
$draft=['title'=>'Synthetic','questions'=>[$reviewed]];
holdCheck(stemStudioGridReview($draft,1,$printed)===$draft,'A proven card was held');
$draft['questions'][0]['table']['rows'][1][1]='12';
$out=stemStudioGridReview($draft,1,$printed);
holdCheck($out['questions'][0]['verified']===false && str_contains($out['questions'][0]['sourceWarning'],'clipped') &&
    str_contains($out['reviewNotes'],'clipped'),'A changed table was released');
holdCheck(stemStudioGridReview(['title'=>'S','questions'=>[$reviewed]],1)['questions'][0]['verified']===false,
    'No page reading released a card');

// "Show your work" is met only by the work itself or a box for it.
// The page printed a short answer slot, so the card keeps a written box.
$essay=static fn($prompt,$key)=>['type'=>'essay','prompt'=>$prompt,'referenceKey'=>$key,'worksheetImport'=>true,
    'responseLayout'=>['fields'=>[['kind'=>'value']]]];
$work=static fn(array $q)=>stemStudioFieldWorkWarning($q);
$prompt='Find the distance. Show your work.';
$worked="d = 3 m/s × 4 s\nd = 12 m";
holdCheck($work($essay($prompt,$worked))==='','A worked reference was held');
foreach (['12 m','d = 12 m','4 years','3 times 4 is 12',"x = 3\ny = 4","x = 3/4\ny = 1/2"] as $key)
    holdCheck($work($essay($prompt,$key))!=='',"A bare result met the work request: $key");
foreach (['Explain your answer. Show your work.','Show your work and justify it.','Write the equation and show your work.',
    'Find the distance. Show your work and explain why.'] as $asked)
    holdCheck($work($essay($asked,$worked))!=='',"A reason was never asked of students: $asked");
$part=static fn($prompt,$type,$key)=>$type==='number'?['type'=>'number','prompt'=>$prompt,'number'=>$key]:
    ['type'=>'essay','prompt'=>$prompt,'referenceKey'=>$key];
$multi=static fn(array ...$parts)=>['type'=>'multipart','prompt'=>'Solve. Show your work.','parts'=>$parts,'worksheetImport'=>true];
$box=$part('Steps: ___','essay','1B, 3A');
holdCheck($work($multi($box,$part('Speed: ___','number','3')))==='','A printed steps box was held');
holdCheck($work($multi($part('Steps: ___','essay','12 ÷ 4 = 3'),$part('Speed: ___','number','3')))==='',
    'A calculation in the steps box was held');
foreach (['3','1A','12 m','4 years','$1259.71','d = 12 m','12 m, east','It takes 4 years.'] as $key)
    holdCheck($work($multi($part('Steps: ___','essay',$key),$part('Speed: ___','number','3')))!=='',
        "A steps box holding only an answer cleared it: $key");
holdCheck($work($multi($part('Steps: ___','essay',''),$part('Speed: ___','number','3')))!=='','An empty steps box cleared it');
holdCheck($work($multi($part('Notes: ___','essay','1B, 3A'),$part('Speed: ___','number','3')))!=='',
    'An unrelated box cleared it');

// The repeated sentence moves to its own box only when there is one.
$split=['type'=>'multipart','prompt'=>'Does the arrow model a reaction? Explain why or why not. Figure 1 shows it.',
    'parts'=>[['type'=>'string','prompt'=>'Answer: ___'],['type'=>'essay','prompt'=>'Explain why or why not.']],
    'responseLayout'=>['fields'=>[['kind'=>'label'],['kind'=>'written']]]];
holdCheck(!str_contains(stemStudioFieldGradingPrompt($split,0),'Explain why'),'The separate reason was asked twice');
array_pop($split['parts']);
array_pop($split['responseLayout']['fields']);
holdCheck(str_contains(stemStudioFieldGradingPrompt($split,0),'Explain why'),'A reason with no box was dropped');

// A card's own number decides whether an exercise range is about it.
$probe=static fn($title,$prompt)=>stemStudioDependsOnProblem(['worksheetImport'=>true,'type'=>'essay','title'=>$title,
    'prompt'=>$prompt,'referenceKey'=>'x']);
holdCheck(!$probe('Page 1 · 3','In Exercises 1–8, name the arrow: ___'),'Own range read as another question');
holdCheck($probe('Page 1 · 9','In Exercises 1–8, name the arrow: ___'),'A card outside the range was released');
holdCheck($probe('Page 1 · 9','Use your answer to exercise 3 to find the mass: ___'),'A real dependency was released');
$checkable=static fn($title)=>stemStudioCheckableFields(['type'=>'multipart','title'=>$title,'worksheetImport'=>true,
    'prompt'=>'In Exercises 1–8, complete each sentence.','points'=>2,
    'responseLayout'=>['owner'=>0,'figureBox'=>[],'fields'=>[['kind'=>'value','box'=>[]],['kind'=>'value','box'=>[]]]],
    'parts'=>[['type'=>'number','prompt'=>'2 + 1 = ___','number'=>'3','tolerance'=>'0','points'=>1],
        ['type'=>'number','prompt'=>'2 + 2 = ___','number'=>'4','tolerance'=>'0','points'=>1]]]);
holdCheck($checkable('Page 1 · 3')!==null && $checkable('Page 1 · 9')===null,'The checker ignored the card number');

// Neutrality needs every atom, with no exception.
foreach (['Assuming all the atoms have neutral charge, complete the table.','Each element has a neutral charge.',
    'These are neutral atoms.'] as $text)
    holdCheck(stemStudioAtomicNeutrality($text,false)===true,"Neutral atoms missed: $text");
foreach (['Some of the atoms have neutral charge.','All the atoms have neutral charge except the last.',
    'Assume atoms are neutral unless a charge is shown.','All the ions have a charge.','Atoms have a neutral nucleus.'] as $text)
    holdCheck(stemStudioAtomicNeutrality($text,false)!==true,"Neutrality was assumed: $text");

// A balancing line read as one written answer still gets its printed blanks.
$sheet=static fn($equation,$kind)=>['type'=>'essay','points'=>1,'worksheetImport'=>true,
    'prompt'=>"Balancing Practice\nBalance the following chemical equations.\n$equation",
    'responseLayout'=>['owner'=>0,'fields'=>[['kind'=>$kind,'box'=>[]]]]];
$q=$sheet('___ N₂ + ___ H₂ → ___ NH₃','written');
stemStudioNumberedBalanceCard($q);
holdCheck($q['type']==='multipart' && array_column($q['responseLayout']['fields'],'kind')===['value','value','value'],
    'A written balancing line was not split');
foreach (['1','3','2'] as $i=>$n) $q['parts'][$i]=['type'=>'number','number'=>$n,'tolerance'=>'0']+$q['parts'][$i];
holdCheck(stemStudioMarkedCoefficients($q)===true,'Right coefficients');
foreach ([['1','3','3'],['2','6','4']] as $wrong) {
    foreach ($wrong as $i=>$n) $q['parts'][$i]['number']=$n;
    holdCheck(stemStudioMarkedCoefficients($q)===false,'A wrong or unreduced key passed: '.implode(' ',$wrong));
}
foreach (['___ N₂ + 3 H₂ → ___ NH₃','N₂ + H₂ → NH₃'] as $equation) {
    $q=$sheet($equation,'written');
    stemStudioNumberedBalanceCard($q);
    holdCheck($q['type']==='essay',"A line without a blank for every species was split: $equation");
}

// A label set takes plain names only. A fuller answer becomes the teacher's
// private reference, never a graded key.
$labels=['type'=>'multipart','worksheetImport'=>true,'prompt'=>'Label the diagram.','points'=>13,
    'diagram'=>['id'=>'cell-diagram','alt'=>'Cell'],
    'parts'=>array_map(static fn($i)=>['type'=>'string','prompt'=>"Label $i: ___",'blankanswer'=>'','blankalt1'=>'',
        'blankalt2'=>'','points'=>1],range(1,13)),
    'responseLayout'=>['owner'=>0,'figureBox'=>[0,0,900,900],
        'fields'=>array_fill(0,13,['kind'=>'label','box'=>[]])]];
$pending=stemStudioPendingFields($labels);
holdCheck(count($pending)===13,'The label set was not recognised');
$reply=static fn(array $fields)=>['type'=>'multipart','answer'=>'','fields'=>$fields];
$field=static fn($n,$type,$answer)=>['field'=>$n,'type'=>$type,'answer'=>$answer];
$q=$labels;
stemStudioApplyFieldKeys($q,$reply([$field(1,'label','nucleus'),$field(2,'essay','Aster (centrosome may also be accepted)'),
    $field(3,'review','')]),$pending);
holdCheck($q['parts'][1]===$labels['parts'][1] && $q['parts'][0]['blankanswer']==='nucleus','A qualified answer was graded');
holdCheck(count(stemStudioPendingFields($q))===12,'The label was not left open for another try');
$retry=$q;
stemStudioApplyFieldKeys($retry,$reply([$field(2,'label','aster')]),$pending);
holdCheck($retry['parts'][1]['blankanswer']==='aster' && !isset($retry['writerDrafts']),'A later plain name was not used');
$fixed=stemStudioRepairEmptyKeys($q);
holdCheck($fixed['item']['parts'][1]['type']==='essay' &&
    $fixed['item']['parts'][1]['referenceKey']==='Aster (centrosome may also be accepted)' &&
    !isset($fixed['item']['parts'][2]['referenceKey']) && !isset($fixed['item']['writerDrafts']) &&
    str_contains($fixed['note'],'No answer key was found') && str_contains($fixed['note'],'private reference'),
    'The fuller answer was not kept for the teacher');

// A worked chain may carry on with lines opening on "=".
$chain="A = 1000(1.08)^3\n= 1000(1.259712)\n= 1259.712\nAfter 3 years: \$1259.71";
holdCheck($work($essay($prompt,$chain))==='','A chain of "=" lines was held');
foreach (["x = 3\n= 3","= 4 × 3\n= 12","A = 1259.71\nAfter 3 years","12 m\n= 12 m"] as $key)
    holdCheck($work($essay($prompt,$key))!=='',"A chain without working cleared it: $key");

// The steps box may sit under a heading of its own.
$headed=static fn($stem)=>$multi($part($stem,'essay','1B, 3A'),$part('Organism B Scientific Name: ___','number','3'));
holdCheck($work($headed("Organism B\n1. Steps: ___"))==='','A steps box under a heading was held');
foreach (["Name: ___\n1. Steps: ___","Which is it?\nSteps: ___","1. Steps: ___\nAnswer: ___",'Number of steps: ___',
    "Organism B\nNumber of steps: ___","Name the organism.\nSteps: ___","Find the speed:\nSteps: ___"] as $stem) holdCheck($work($headed($stem))!=='',"Not a steps box: $stem");

// A checker may end by naming a given that its sum used.
$arc=['type'=>'essay','answer'=>'220°'];
$conflict=static fn($report)=>stemStudioReviewerResultConflict($arc,$report,null,'Find the measure of ⌒ABD.');
holdCheck(!$conflict('Arc ABC + arc CD = 180° + 40° = 220°, using the marked ∠CED = 40°.'),'A cited given read as the answer');
foreach (['Arc ABC + arc CD = 180° + 40° = 220°, using the marked ∠CED = 50°.',
    'Arc ABC + arc CD = 180° + 40° = 200°, using the marked ∠CED = 40°.',
    'Arc ABC + arc CD = 180° + 50° = 220°, using the marked ∠CED = 50°.',
    'The arc is 40°, using the marked ∠CED = 40°.',
    'Arc ABD = 220°, using ∠CED = 40°.',
    'Arc ABC + arc CD = 180° + 40° = 220°, but the arc = 40°.',
    'Arc ABC + arc CD = 180° + 40° = 220°, so the arc = 40°.',
    'Arc ABC + arc CD = 180° + 40° = 220°, using the correct answer = 40°.',
    'Arc ABC + arc CD = 180° + 40° = 220°, where arc ABD = 40°.'] as $report)
    holdCheck($conflict($report),"A contradiction was dropped: $report");

holdCheck(stemStudioReviewerResultConflict($arc,'Arc ABC + arc CD = 180° + 40° = 220°, using the marked ∠CED = 40°.',null),
    'A given was dropped with no question to compare it with');

// A working may open on another column when its last sentence ties the two.
$atoms=[['','Protons','Electrons','Neutrons','Mass Number'],['Atom 2','','','24','50'],['Atom 3','44','','','70']];
$cell=static fn($solution)=>stemStudioCellRowConflict($atoms,['row'=>1,'column'=>3],
    ['type'=>'cell','answer'=>'26'],$solution,null);
holdCheck(!$cell("Protons = 50 − 24 = 26. A neutral atom has as many electrons as protons.\nFinal answer: 26"),
    'A tied working was held');
foreach (["Protons = 26.\nFinal answer: 26",
    'Protons = 50 − 24 = 26. A neutral atom has as many electrons as protons.',
    "Protons = 50 − 24 = 26. Neutrons stay 24.\nFinal answer: 26",'Protons: 26',
    "Protons = 26. Electrons are negative.\nFinal answer: 26",
    "Protons = 26. Electrons are not equal to protons.\nFinal answer: 26",
    "Protons = 26. A neutral atom doesn't have as many electrons as protons.\nFinal answer: 26",
    "Protons = 26. Count the electrons next.\nFinal answer: 26",
    "Atom 3 = 26. It has as many electrons as protons.\nFinal answer: 26"] as $solution)
    holdCheck($cell($solution),"Another column's or row's value was accepted: $solution");

// A name worked out beside a chart is not looked up in it.
$chart="Use the key.\nOrganism A | Organism B\nAmoeba | Plant\nJupiter | Mars";
$lookup=static function (string $prompt,string $key,string $type='essay') use ($chart): array {
    $part=$type==='essay'?['type'=>'essay','prompt'=>$prompt,'referenceKey'=>$key]:
        ['type'=>'string','prompt'=>$prompt,'blankanswer'=>$key];
    return stemStudioLabelReadings(['type'=>'multipart','worksheetImport'=>true,'prompt'=>$chart,'parts'=>[$part],
        'responseLayout'=>['fields'=>[['kind'=>'label']]]]);
};
holdCheck($lookup("Organism B\n2. Scientific Name: ___",'Chlorophytum comosum')===[],'A name worked from a key was held');
foreach ([['Organism: ___','Chlorophytum comosum'],['Scientific Name: ___','Plant'],['Scientific Name: ___','a jupiter'],
    ['Name from the table: ___','Chlorophytum comosum'],['Which is largest? ___','Chlorophytum comosum'],
    ["Read row two.\nScientific Name: ___",'Chlorophytum comosum']] as [$prompt,$key])
    holdCheck($lookup($prompt,$key)===[0=>null],"A grid lookup was released: $prompt $key");
holdCheck($lookup('Scientific Name: ___','Chlorophytum comosum','string')===[0=>null],'An auto-graded name was released');

// A number box takes numerals only: no other form of a whole key earns credit,
// which is why "simplify" no longer holds such a card.
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$compiled=stemStudioCompileQuestion(['type'=>'number','title'=>'Card','points'=>1,
    'prompt'=>'Find the hypotenuse. Simplify radicals.','number'=>'10','tolerance'=>'0'],true);
foreach (['10'=>1.0,'sqrt(100)'=>0.0,"\u{221A}100"=>0.0,'8+2'=>0.0,'20/2'=>0.0,'2sqrt(25)'=>0.0] as $answer=>$score) {
    $_POST=['qn0'=>(string)$answer];
    $raw=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0)['raw'];
    holdCheck((float)($raw[0]??-1)===$score,"Wrong score for $answer: ".json_encode($raw));
}
$_POST=[];

echo "PASS $checks local hold checks\n";
