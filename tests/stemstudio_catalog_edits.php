<?php
// Only the opt-in offline audit uses this private stdin/stdout channel.
// Render in Studio's disposable workspace. Never write to assessment/qimages.
if (PHP_SAPI!=='cli') exit(2);
if ($argc===1) exit;
if ($argc!==2 || $argv[1]!=='--render' || stream_isatty(STDOUT)) exit(2);
ini_set('display_errors','0');
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';

while (($line=fgets(STDIN))!==false) {
    try {
        if (strlen($line)>400000) throw new InvalidArgumentException();
        $request=json_decode($line,true,64,JSON_THROW_ON_ERROR);
        $spec=$request['spec'];
        if ($request['reload']) {
            if (!preg_match('/^studio-[a-f0-9]{64}$/D',$request['reload'])) throw new InvalidArgumentException();
            // Preserve the real answer layout, part ownership and image
            // metadata. The only edit was a change to one figure control.
            $item=$spec['question'];
            if ($item['diagram']['source']!==$spec['id']) throw new InvalidArgumentException();
            $item['diagram']['id']=$request['reload'];
            $item['diagram']['params']=$spec['params'];
            $json=json_encode(['questions'=>[$item]],JSON_THROW_ON_ERROR);
            $saved=stemStudioNormalizeDraft(json_decode($json,true,64,JSON_THROW_ON_ERROR));
            $d=$saved['questions'][0]['diagram'];
            if ($d!==$item['diagram']) throw new RuntimeException();
            foreach (['pin','responseLayout','parts'] as $key)
                if (($saved['questions'][0][$key]??null)!==($item[$key]??null)) throw new RuntimeException();
            $spec=['id'=>$d['source'],'params'=>$d['params']];
        }
        // The preview has the renderer's PNG encoding. Match the GD encoding
        // of stemStudioSaveImage so the archived studio-<sha256> must match.
        $png=stemStudioRenderPng($spec);
        $image=imagecreatefromstring($png);
        if (!$image || !imagesavealpha($image,true)) throw new RuntimeException();
        ob_start();
        $ok=imagepng($image);
        $saved=ob_get_clean();
        unset($image);
        if (!$ok) throw new RuntimeException();
        if ($request['reload'] && $request['reload']!=='studio-'.hash('sha256',$saved)) throw new RuntimeException();
        echo base64_encode($saved),"\n";
    } catch (Throwable $error) {
        echo "-\n";
    }
    flush();
}
