<?php
// Offline, in a disposable Studio installation only. Arguments are saved draft
// files. A visually correct crop alone cannot pass this mechanical check.
// Optional --audit-dir NEW_DIRECTORY writes separate draft-bound receipts
// and changed PNGs. Pass all page drafts in one invocation. Keep it private.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';

function changedFigure(array $spec): array {
    $p=&$spec['params'];
    switch ($spec['id']) {
        case 'geometry-diagram':
            $g=json_decode($p['diagram'],true,64,JSON_THROW_ON_ERROR);
            if (!empty($g['labels'])) {
                $g['labels'][0]['text']='X';
                if (json_decode($p['diagram'],true)['labels'][0]['text']==='X') $g['labels'][0]['text']='Y';
            } elseif (!empty($g['nodes'])) {
                $g['nodes'][array_key_first($g['nodes'])][0]+=8;
            } else throw new RuntimeException('No editable landmarks');
            $p['diagram']=json_encode($g,JSON_THROW_ON_ERROR);
            break;
        case 'coordinate-grid':
            $p['xmax']=($p['xmax']??5)+1;
            break;
        case 'lab-apparatus':
            $p['volume']=($p['volume']??0)>25?10:40;
            break;
        case 'triangle':
            $p['flip']=!($p['flip']??false);
            break;
        default:
            throw new RuntimeException('No mutation defined for '.$spec['id']);
    }
    return $spec;
}

$paths=array_slice($argv,1);
$audit=null;
if (($paths[0]??null)==='--audit-dir') {
    array_shift($paths);
    $audit=array_shift($paths);
    if (!$audit || !$paths || file_exists($audit) || !mkdir($audit,0700)) {
        throw new InvalidArgumentException('Supply a new private directory and at least one draft.');
    }
}
$total=$passed=0;
foreach ($paths as $path) {
    $raw=file_get_contents($path);
    $draft=json_decode($raw,true,128,JSON_THROW_ON_ERROR);
    $page=basename(dirname($path,2));
    if ($audit!==null) {
        if (!preg_match('/^([0-9]+)-primary$/D',$page,$m)) throw new RuntimeException('Invalid page path');
        $log=fopen($audit.'/edit-'.$m[1].'.jsonl','xb');
        if (!$log) throw new RuntimeException('Duplicate or unwritable replay page');
    }
    foreach ($draft['questions'] as $i=>$q) {
        if (!isset($q['diagram'])) continue;
        $total++;
        $d=$q['diagram'];
        $result=['page'=>$page,'output'=>$i+1,'id'=>$d['id'],'source'=>$d['source']??null];
        if ($audit!==null) $result['draft']=hash('sha256',$raw);
        try {
            if (empty($d['source']) || empty($d['params'])) throw new RuntimeException('Static image');
            $spec=['id'=>$d['source'],'params'=>$d['params']];
            if (stemStudioRenderFigure($spec)!==$d['id']) throw new RuntimeException('Different original render');
            $edit=changedFigure($spec);
            $id=stemStudioRenderFigure($edit);
            if ($id===$d['id']) throw new RuntimeException('No visible change');
            $saved=json_decode(json_encode($edit,JSON_THROW_ON_ERROR),true,64,JSON_THROW_ON_ERROR);
            if (stemStudioRenderFigure($saved)!==$id) throw new RuntimeException('Unstable edited render');
            if ($audit!==null) {
                $file=dirname(__DIR__).stemStudioFigurePath($id);
                $target=$audit.'/'.$id.'.png';
                if (!is_file($target) && !copy($file,$target)) throw new RuntimeException('Missing edited PNG');
                if ('studio-'.hash_file('sha256',$target)!==$id) throw new RuntimeException('Changed PNG digest mismatch');
            }
            $result['edited']=$id;
            $passed++;
        } catch (Throwable $e) {
            $result['error']=$e->getMessage();
        }
        $line=json_encode($result,JSON_THROW_ON_ERROR)."\n";
        if ($audit===null) echo $line;
        elseif (fwrite($log,$line)!==strlen($line)) throw new RuntimeException('Incomplete edit receipt');
    }
    if ($audit!==null) fclose($log);
}
fwrite(STDERR,"$passed/$total figures replayed, changed and reloaded\n");
exit($total && $passed===$total?0:1);
