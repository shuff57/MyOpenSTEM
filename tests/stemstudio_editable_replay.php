<?php
// Offline, in a disposable Studio installation only. Arguments are saved draft
// files. A visually correct crop alone cannot pass this mechanical check.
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

$total=$passed=0;
foreach (array_slice($argv,1) as $path) {
    $draft=json_decode(file_get_contents($path),true,128,JSON_THROW_ON_ERROR);
    foreach ($draft['questions'] as $i=>$q) {
        if (!isset($q['diagram'])) continue;
        $total++;
        $d=$q['diagram'];
        $result=['page'=>basename(dirname($path,2)),'output'=>$i+1,'id'=>$d['id'],'source'=>$d['source']??null];
        try {
            if (empty($d['source']) || empty($d['params'])) throw new RuntimeException('Static image');
            $spec=['id'=>$d['source'],'params'=>$d['params']];
            if (stemStudioRenderFigure($spec)!==$d['id']) throw new RuntimeException('Different original render');
            $edit=changedFigure($spec);
            $id=stemStudioRenderFigure($edit);
            if ($id===$d['id']) throw new RuntimeException('No visible change');
            $saved=json_decode(json_encode($edit,JSON_THROW_ON_ERROR),true,64,JSON_THROW_ON_ERROR);
            if (stemStudioRenderFigure($saved)!==$id) throw new RuntimeException('Unstable edited render');
            $result['edited']=$id;
            $passed++;
        } catch (Throwable $e) {
            $result['error']=$e->getMessage();
        }
        echo json_encode($result,JSON_THROW_ON_ERROR)."\n";
    }
}
fwrite(STDERR,"$passed/$total figures replayed, changed and reloaded\n");
exit($total && $passed===$total?0:1);
