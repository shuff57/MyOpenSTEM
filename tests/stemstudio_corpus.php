<?php
// CLI only. Use a disposable installation. --solve sends missing prompts to the configured model.
if (PHP_SAPI!=='cli') exit;
$root=realpath($argv[1]??'');
if (!$root || $argc<2 || !is_dir($root)) exit(2);
$mode=$argv[2]??'';
$solve=$mode==='--solve';
$export=str_starts_with($mode,'--solve-to=');
$replay=str_starts_with($mode,'--answers=');
if ($export || $replay) {
    $directory=realpath(explode('=', $mode, 2)[1]);
    if (!$directory || !is_dir($directory) || str_ends_with($mode,'=')) exit(2);
} elseif ($mode!=='' && !$solve) exit(2);
$verification=null;
if (isset($argv[3])) {
    if (!$replay || !str_starts_with($argv[3],'--verify-to=') || $argv[3]==='--verify-to=') exit(2);
    $verification=realpath(substr($argv[3],12));
    if (!$verification || !is_dir($verification) || count(scandir($verification))!==2) exit(2);
    umask(0077);
}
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

$failed=false;
$files=glob($root.'/*/store/trace.json');
if (!$files) exit(2);
foreach ($files as $file) {
    $id=basename(dirname($file,2));
    $trace=json_decode(file_get_contents($file),true,100,JSON_THROW_ON_ERROR);
    $cache="$root/$id/native-draft.json";
    try {
        $draft=stemStudioConvertTrace(dirname($file),$trace,$id);
        if ($export) {
            stemStudioCompleteKeys($draft);
            $json=json_encode($draft,JSON_THROW_ON_ERROR);
            $stream=fopen("$directory/$id.json",'xb');
            if (!$stream || fwrite($stream,$json)!==strlen($json)) throw new RuntimeException('Cannot export draft');
            fclose($stream);
        } elseif ($replay) {
            $path="$directory/$id.json";
            $saved=json_decode(file_get_contents($path),true,100,JSON_THROW_ON_ERROR);
            if (count($saved['questions'])!==count($draft['questions'])) throw new RuntimeException('Different question count');
            foreach ($draft['questions'] as $i=>$original) {
                foreach (['prompt','title','sourcePage','diagram','parts'] as $field) {
                    if (json_encode($saved["questions"][$i][$field]??null,JSON_THROW_ON_ERROR)!==json_encode($original[$field]??null,JSON_THROW_ON_ERROR)) {
                        throw new RuntimeException("Stale solved draft at $i ($field)");
                    }
                }
            }
            $draft=$saved;
        } elseif ($solve) {
            if (file_exists($cache)) {
                $saved=json_decode(file_get_contents($cache),true,100,JSON_THROW_ON_ERROR);
                if ($saved['source']!==hash_file('sha256',$file)) throw new RuntimeException('Stale source');
                $draft=$saved['draft'];
            } else {
                stemStudioCompleteKeys($draft);
                if (!file_put_contents($cache,json_encode(['source'=>hash_file('sha256',$file),'draft'=>$draft],JSON_THROW_ON_ERROR))) throw new RuntimeException('Cannot save review data');
            }
        }
        if ($verification) {
            $pages=[];
            foreach (glob(dirname($root,2)."/pages/$id/page-*.png") as $page) {
                $pages[(int)substr(basename($page),5)]=$page;
            }
            if (count($pages)!==count($trace['pages'])) throw new RuntimeException('Missing benchmark scans');
            foreach ($draft['questions'] as &$q) {
                unset($q['sourceCheck'],$q['answerCheck'],$q['answerSeal'],$q['approved']);
                stemStudioUpdateVerification($q);
            }
            unset($q);
            stemStudioCheckImportedAnswers($draft,$trace,$pages);
            stemStudioCheckSources($draft,$trace,$pages);
            $serialized=json_encode($draft,JSON_THROW_ON_ERROR);
            $draft=json_decode($serialized,true,100,JSON_THROW_ON_ERROR);
            foreach ($draft['questions'] as $q) {
                if ($q['answerVerified']!==(stemStudioVerification($q)!==null)) throw new RuntimeException('Stale verification');
            }
            if (!file_put_contents("$verification/$id.json",$serialized)) throw new RuntimeException('Cannot save checks');
        }
        if ($replay) {
            $eligible=[];
            foreach (stemStudioSourceGroups($draft['questions'],$trace) as $group) {
                foreach ($group as $entry) $eligible[$entry['index']]=true;
            }
            foreach ($draft['questions'] as $i=>$question) {
                if (isset($question['sourceCheck']) && (!isset($eligible[$i]) || !stemStudioVerifiedArithmetic($question)))
                    throw new RuntimeException("Invalid source approval at $i");
            }
        }
        $result=['document'=>$id,'items'=>count($draft['questions']),'verified'=>0,'review'=>0,'missing'=>0,'errors'=>[]];
        foreach ($draft['questions'] as $i=>&$item) {
            if (stemStudioVerification($item)!==null) {
                $result['verified']++;
                $bad=$item;
                $field=match($item['type']) {'number'=>'number','numfunc'=>'expression','chemeqn'=>'equation',default=>'referenceKey'};
                $bad[$field]='invalid key';
                if (stemStudioVerification($bad)!==null) throw new RuntimeException('Changed answer retained verification');
            }
            if (stemStudioVerifiedArithmetic($item)) {
                unset($item['approved']);
                stemStudioCompileQuestion($item,true);
            } else {
                $result['review']++;
                try {
                    stemStudioCompileQuestion($item,true);
                    throw new RuntimeException('Unverified key passed');
                } catch (InvalidArgumentException $expected) {}
            }
            if (stemStudioNeedsReference($item)) $result['missing']++;
            // Only held items need a simulated approval for rendering.
            if (!stemStudioVerifiedArithmetic($item)) $item['approved']=true;
        }
        unset($item);
        foreach (stemStudioCheckDraft($DBH,$draft,true) as $check) {
            if (isset($check['error'])) $result['errors'][]=[$check['index'],$check['error']];
            elseif (!studioPreviewContains($draft['questions'][$check['index']],$check['html'])) {
                $result['errors'][]=[$check['index'],'Prompt differs in native preview'];
            }
        }
        if ($result['errors']) $failed=true;
        echo json_encode($result)."\n";
    } catch (Throwable $error) {
        fwrite(STDERR,$id.' '.$error->getMessage()."\n");
        exit(1);
    }
}
exit($failed ? 1 : 0);
