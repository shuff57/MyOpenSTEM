<?php
// CLI only, disposable installation. With --live, submit only the sealed
// single-page student PDFs. Never mount the publisher keys in that job.
// Replay signed drafts with the same test secret to validate native grading.
if (PHP_SAPI!=='cli' || $argc!==4 || !in_array($argv[3],['--live','--replay'],true)) exit(2);
$manifest=realpath($argv[1]);
$dir=realpath($argv[2]);
if (!$manifest || !$dir || !is_dir($dir)) exit(2);
$docs=json_decode(file_get_contents($manifest),true,64,JSON_THROW_ON_ERROR);
umask(0077);
require __DIR__.'/stemstudio_tests.php';
require_once 'includes/stemstudioconversion.php';
foreach ($docs as $doc) {
    $id=$doc['id'];
    if (!preg_match('/^[a-z0-9-]+$/D',$id)) exit(2);
    $pdf="$dir/$id.pdf";
    $file="$dir/$id.json";
    if (hash_file('sha256',$pdf)!==$doc['sha256'] || stemStudioPdfPageCount($pdf)!==1)
        throw new RuntimeException("Changed or multi-page input $id");
    if ($argv[3]==='--live') {
        $stream=fopen($file,'xb');
        if (!$stream) throw new RuntimeException("Refusing to replace an existing attempt for $id");
        try {
            $draft=stemStudioConvertDocument(['type'=>'document','bytes'=>file_get_contents($pdf),'firstPage'=>1,'lastPage'=>1],$id);
            foreach ($draft['questions'] as $q) {
                if (isset($q['diagram'])) {
                    $path=stemStudioFigurePath($q['diagram']['id']);
                    if (!copy('.'.$path,$dir.'/'.basename($path))) throw new RuntimeException('Missing student image');
                }
            }
            fwrite($stream,json_encode($draft,JSON_THROW_ON_ERROR));
        } catch (Throwable $e) {
            fwrite(STDERR,"Failed import $id\n");
        } finally {
            fclose($stream);
        }
    }
    $rows=[];
    if (is_file($file) && filesize($file)>0) {
        $raw=json_decode(file_get_contents($file),true,100,JSON_THROW_ON_ERROR);
        $draft=stemStudioNormalizeDraft($raw);
        foreach ($draft['questions'] as $i=>$item) {
            if (!empty($item['approved']) || empty($item['worksheetImport']) || $item['verified']!==$raw['questions'][$i]['verified'])
                throw new RuntimeException("Invalid approval on $id/$i");
            if (isset($item['diagram'])) {
                $image=$item['diagram']['id'];
                if (!preg_match('/^studio-[a-f0-9]{64}$/D',$image) ||
                    $image!=='studio-'.hash_file('sha256',"$dir/$image.png") ||
                    !copy("$dir/$image.png","assessment/qimages/$image.png"))
                    throw new RuntimeException("Changed image on $id/$i");
            }
            $result=stemStudioCheckDraft($DBH,['questions'=>[$item]],true)[0];
            $ready=!isset($result['error']);
            if ($ready!==$item['verified']) throw new RuntimeException("Gate mismatch $id/$i ".($result['error']??''));
            if ($ready && isset($item['answerSeal'])) {
                $item['prompt'].=' changed';
                if (stemStudioVerifiedArithmetic($item)) throw new RuntimeException('Stale seal accepted');
            }
            $rows[]=['title'=>$item['title'],'ready'=>$ready];
        }
    }
    echo json_encode(['id'=>$id,'draft'=>$rows?hash_file('sha256',$file):null,'rows'=>$rows],JSON_THROW_ON_ERROR)."\n";
}
