<?php
// Turn the private correction log into an importer test set: one PDF per source
// page, manifest.json and reference.json in the format of the verSHion test
// scans, so the pages can be imported again and scored.
//
//   php tests/correction_export.php /path/to/worksheet-corrections /path/to/new-folder
//
// The output holds handout pages and answer keys. Keep it out of the
// repository, which is public; a folder inside it is refused. Cards the teacher
// never approved or corrected are marked unreviewed: check them before scoring.
if (PHP_SAPI!=='cli') exit(2);
if ($argc!==3) {
    fwrite(STDERR,"Usage: php tests/correction_export.php LOG_FOLDER NEW_OUTPUT_FOLDER\n");
    exit(2);
}
require_once __DIR__.'/correction_cases.php';
[$dir,$out]=[rtrim($argv[1],'/'),rtrim($argv[2],'/')];
$fail=static function (string $message) {
    fwrite(STDERR,$message."\n");
    exit(2);
};
$repo=realpath(dirname(__DIR__));
$parent=realpath(dirname($out));
if ($parent===false) $fail('The output folder’s parent does not exist.');
$resolved=file_exists($out) ? realpath($out) : $parent.'/'.basename($out);
if ($resolved===$repo || str_starts_with($resolved.'/',$repo.'/')) $fail('Refused: the output would be inside the repository.');
if (file_exists($out) && (!is_dir($out) || count(scandir($out))>2)) $fail('The output folder must be new or empty.');

// One page image as a one-page PDF: a JPEG stream the importer can rasterize.
$imagePdf=static function (string $path): string {
    $image=imagecreatefromstring((string)file_get_contents($path));
    if (!$image) throw new RuntimeException('Unreadable page image');
    [$w,$h]=[imagesx($image),imagesy($image)];
    $flat=imagecreatetruecolor($w,$h);
    imagefill($flat,0,0,imagecolorallocate($flat,255,255,255));
    imagecopy($flat,$image,0,0,0,0,$w,$h);
    ob_start();
    imagejpeg($flat,null,92);
    $jpeg=(string)ob_get_clean();
    $scale=612/$w;
    $page=[612,round($h*$scale,2)];
    $draw="q $page[0] 0 0 $page[1] 0 0 cm /P Do Q";
    $objects=['<< /Type /Catalog /Pages 2 0 R >>','<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 $page[0] $page[1]] /Resources << /XObject << /P 4 0 R >> >> /Contents 5 0 R >>",
        "<< /Type /XObject /Subtype /Image /Width $w /Height $h /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ".
            strlen($jpeg)." >>\nstream\n$jpeg\nendstream",
        '<< /Length '.strlen($draw)." >>\nstream\n$draw\nendstream"];
    $pdf="%PDF-1.4\n";
    $offsets=[];
    foreach ($objects as $n=>$object) {
        $offsets[]=strlen($pdf);
        $pdf.=($n+1)." 0 obj\n$object\nendobj\n";
    }
    $xref=strlen($pdf);
    $pdf.="xref\n0 ".(count($objects)+1)."\n0000000000 65535 f \n";
    foreach ($offsets as $offset) $pdf.=sprintf("%010d 00000 n \n",$offset);
    return $pdf."trailer\n<< /Size ".(count($objects)+1)." /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
};

// One entry per graded response, numbered "3", "3a" or "3.2".
$responses=static function (array $item,string $number,string $lead='') use (&$responses): array {
    $type=$item['type']??'';
    $prompt=trim($lead.' '.($item['prompt']??''));
    $entry=static function (string $id,string $question,array $keys,array $forms=[],bool $units=false,string $note='') {
        $keys=array_values(array_filter(array_map(static fn($k)=>trim((string)$k),$keys),static fn($k)=>$k!==''));
        $forms=array_values(array_unique([...$keys,...array_filter(array_map(static fn($k)=>trim((string)$k),$forms),
            static fn($k)=>$k!=='')]));
        return ['id'=>$id,'question'=>$question,'keys'=>$keys,'forms'=>$forms,'slips'=>[],'wrong'=>[],'variants'=>[],
            'units_required'=>$units,'review'=>$note];
    };
    if ($type==='multipart') {
        $rows=[];
        foreach ($item['parts']??[] as $i=>$part) array_push($rows,...$responses($part,$number.chr(97+$i%26),$prompt));
        return $rows;
    }
    if ($type==='table') {
        $rows=[];
        $table=$item['table']['rows']??[];
        $text=static fn($cell)=>is_array($cell) ? '' : (string)$cell;
        foreach ($table as $r=>$row) {
            foreach ($row as $c=>$cell) {
                if (!is_array($cell)) continue;
                $where=trim($text($row[0]??'').' · '.$text($table[0][$c]??''),' ·');
                $rows[]=$entry($number.'.'.(count($rows)+1),"$prompt [$where]",[$cell['answer']??''],$cell['accept']??[]);
            }
        }
        return $rows;
    }
    if ($type==='matching') {
        $rows=[];
        for ($i=1;$i<=4;$i++) {
            if (trim((string)($item['item'.$i]??''))==='') continue;
            $rows[]=$entry("$number.$i",$prompt.' ['.$item['item'.$i].']',[$item['match'.$i]??'']);
        }
        return $rows;
    }
    $units=trim((string)($item['units']??''));
    return [match ($type) {
        'number'=>$entry($number,$prompt,[trim(($item['number']??'').' '.$units)],[],$units!==''),
        'numfunc'=>$entry($number,$prompt,[$item['expression']??'']),
        'chemeqn'=>$entry($number,$prompt,[$item['equation']??'']),
        'string'=>$entry($number,$prompt,[$item['blankanswer']??''],[$item['blankalt1']??'',$item['blankalt2']??'']),
        'choices'=>$entry($number,$prompt,[$item['correct']??'']),
        'multans'=>$entry($number,$prompt,array_map(static fn($i)=>$item['correct'.($i>1?$i:'')]??'',range(1,6)),[],false,
            'Every listed option must be selected.'),
        default=>$entry($number,$prompt,[$item['referenceKey']??''],[],false,'Graded by the teacher.'),
    }];
};

$cases=correctionTruth($dir);
$pages=$skipped=[];
foreach ($cases as $case) {
    $file=$case['page']['file']??'';
    if (empty($case['page']['replayable']) || !preg_match('/^[a-f0-9]{64}\.(pdf|png|jpg|webp)$/D',$file) ||
        !is_file("$dir/pages/$file")) {
        $skipped[]=$case['id'];
        continue;
    }
    $pages[$file][]=$case;
}
ksort($pages);
if (!is_dir($out) && !mkdir($out,0700)) $fail('The output folder could not be created.');
$manifest=$reference=[];
$id=9000;
foreach ($pages as $file=>$group) {
    ++$id;
    // The page's cards as the teacher last saw them, then every confirmed
    // correction over them. The latest correction of a card wins.
    $cards=$order=[];
    foreach ($group as $case) {
        foreach ($case['siblings']??[] as $i=>$card) {
            $name=(string)($card['title']??'')!=='' ? $card['title'] : "card $i";
            if (!isset($cards[$name]['corrected'])) $cards[$name]=['item'=>$card,'reviewed'=>($card['approved']??null)===true];
        }
        $name=(string)($case['before']['title']??'')!=='' ? $case['before']['title'] : $case['id'];
        $cards[$name]=['item'=>$case['after'],'reviewed'=>true,'corrected'=>true];
    }
    $last=end($group);
    foreach ([...array_map(static fn($c)=>$c['title']??'',$last['siblings']??[]),...array_keys($cards)] as $name) {
        if (isset($cards[$name]) && !in_array($name,$order,true)) $order[]=$name;
    }
    $questions=$counts=$figures=$unreviewed=[];
    foreach ($order as $n=>$name) {
        $task=$n+1;
        $item=$cards[$name]['item'];
        $rows=$responses($item,(string)$task);
        if (!$cards[$name]['reviewed']) {
            $unreviewed[]=$task;
            foreach ($rows as &$row) $row['review']=trim('UNREVIEWED: the teacher never confirmed this card. '.$row['review']);
            unset($row);
        }
        $counts[]=count($rows);
        if (isset($item['diagram']) || array_filter($item['parts']??[],static fn($p)=>isset($p['diagram']))) $figures[]=$task;
        array_push($questions,...$rows);
    }
    $pdf=str_ends_with($file,'.pdf') ? (string)file_get_contents("$dir/pages/$file") : $imagePdf("$dir/pages/$file");
    file_put_contents("$out/$id.pdf",$pdf);
    $sha=hash('sha256',$pdf);
    $manifest[]=['id'=>$id,'course'=>'logged','count'=>count($order),'response_counts'=>$counts,'figure_tasks'=>$figures,
        'ambiguous_tasks'=>[],'page'=>1,'source'=>$sha,'student'=>$sha,'url'=>'','host'=>'','unreviewed_tasks'=>$unreviewed];
    $reference[(string)$id]=['title'=>"Logged correction page $id",
        'policy'=>'Teacher-corrected cards are the reference. Cards marked UNREVIEWED are not confirmed.',
        'responses'=>count($questions),'questions'=>$questions];
}
$json=JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR;
file_put_contents("$out/manifest.json",json_encode($manifest,$json)."\n");
file_put_contents("$out/reference.json",json_encode((object)$reference,$json)."\n");
echo count($manifest),' pages written from ',count($cases)-count($skipped),' confirmed cases.',"\n";
if ($skipped) echo 'Not replayable (no source page kept): ',implode(' ',$skipped),"\n";
