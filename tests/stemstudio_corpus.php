<?php
// CLI only. Use a disposable installation. --solve sends missing prompts to the configured model.
if (PHP_SAPI!=='cli') exit;
$root=realpath($argv[1]??'');
if (!$root || $argc<2 || !is_dir($root)) exit(2);
$solve=($argv[2]??'')==='--solve';
require __DIR__.'/stemstudio_tests.php';
require_once 'includes/stemstudioconversion.php';
// Check the teacher preview after native compilation and HTML sanitization.
// A successful render alone does not detect a missing inequality or subpart.
function studioPreviewContains(array $item, string $html): bool {
    $plain=stemStudioPlain($html);
    $offset=0;
    foreach (array_merge([$item],$item['parts']??[]) as $part) {
        $prompt=trim(preg_replace('/\s+/u',' ',$part['prompt']));
        $pieces=$part['type']==='string' ? explode('___',$prompt) : [$prompt];
        foreach ($pieces as $piece) {
            $piece=trim($piece);
            if ($piece==='') continue;
            $pos=strpos($plain,$piece,$offset);
            if ($pos===false) return false;
            $offset=$pos+strlen($piece);
        }
    }
    return true;
}

foreach (glob($root.'/*/store/trace.json') as $file) {
    $id=basename(dirname($file,2));
    $trace=json_decode(file_get_contents($file),true,100,JSON_THROW_ON_ERROR);
    $cache="$root/$id/native-draft.json";
    try {
        $draft=stemStudioConvertTrace(dirname($file),$trace,$id);
        if ($solve) {
            if (file_exists($cache)) {
                $saved=json_decode(file_get_contents($cache),true,100,JSON_THROW_ON_ERROR);
                if ($saved['source']!==hash_file('sha256',$file)) throw new RuntimeException('Stale source');
                $draft=$saved['draft'];
            } else {
                stemStudioCompleteKeys($draft);
                if (!file_put_contents($cache,json_encode(['source'=>hash_file('sha256',$file),'draft'=>$draft],JSON_THROW_ON_ERROR))) throw new RuntimeException('Cannot save review data');
            }
        }
        $result=['document'=>$id,'items'=>count($draft['questions']),'verified'=>0,'review'=>0,'missing'=>0,'errors'=>[]];
        foreach ($draft['questions'] as $i=>&$item) {
            if (stemStudioVerification($item)!==null) $result['verified']++;
            else {
                $result['review']++;
                try {
                    stemStudioCompileQuestion($item,true);
                    throw new RuntimeException('Unverified key passed');
                } catch (InvalidArgumentException $expected) {}
            }
            if ($item['type']==='essay' && empty($item['referenceKey'])) $result['missing']++;
            // Simulate approval only for the native rendering check.
            $item['approved']=true;
        }
        unset($item);
        foreach (stemStudioCheckDraft($DBH,$draft,true) as $check) {
            if (isset($check['error'])) $result['errors'][]=[$check['index'],$check['error']];
            elseif (!studioPreviewContains($draft['questions'][$check['index']],$check['html'])) {
                $result['errors'][]=[$check['index'],'Prompt differs in native preview'];
            }
        }
        echo json_encode($result)."\n";
    } catch (Throwable $error) {
        fwrite(STDERR,$id.' '.$error->getMessage()."\n");
        exit(1);
    }
}
