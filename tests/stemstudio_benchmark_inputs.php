<?php
// Check the complete sealed input set before spending on the first model call.
// A missing page count means exactly one student page, never "read page 1".
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/stemstudiopdf.php';

function studioBenchmarkInputs(array $docs,string $dir): void {
    if (!$docs || !array_is_list($docs)) throw new RuntimeException('Invalid benchmark manifest');
    $seen=[];
    foreach ($docs as $doc) {
        $id=$doc['id']??'';
        $pages=$doc['pages']??1;
        if (!is_string($id) || !preg_match('/^[a-z0-9-]+$/D',$id) || isset($seen['id'][$id]) ||
            !is_int($pages) || $pages<1 || $pages>20 || !is_file("$dir/$id.pdf") ||
            isset($seen['pdf'][$doc['sha256']]) || hash_file('sha256',"$dir/$id.pdf")!==$doc['sha256'] ||
            stemStudioPdfPageCount("$dir/$id.pdf")!==$pages) {
            throw new RuntimeException('Changed, duplicate or invalid benchmark input');
        }
        $seen['id'][$id]=$seen['pdf'][$doc['sha256']]=true;
    }
}

function studioBenchmarkUpload(array $doc,string $dir): array {
    $bytes=file_get_contents($dir.'/'.$doc['id'].'.pdf');
    if ($bytes===false || hash('sha256',$bytes)!==$doc['sha256']) throw new RuntimeException('Changed worksheet');
    return ['type'=>'document','bytes'=>$bytes,'firstPage'=>1,'lastPage'=>$doc['pages']??1];
}
