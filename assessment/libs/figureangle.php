<?php
require_once __DIR__.'/figureanglemodel.php';
global $allowedmacros;
array_push($allowedmacros,'figureanglesetup','figureanglecredit','figureanglescore','figureanglepartial','figureanglekey');

function figureanglevalue($response,$step): ?int {
    // Match the player's whitespace and ASCII digits. Never join digits,
    // coerce a decimal or round a typed answer onto a nearby step.
    if (!is_string($response) || !in_array($step,[1,5],true)) return null;
    $space='[\p{Z}\x09-\x0D\x{FEFF}]*';
    if (!preg_match('/^'.$space.'(0|[1-9][0-9]{0,2})'.$space.'(?:°'.$space.')?$/uD',$response,$m)) return null;
    $degrees=(int)$m[1];
    return $degrees<=180 && $degrees%$step===0 ? $degrees : null;
}

function figureanglecredit($response,$target,$step,$tolerance,$outer=0,$percent=0) {
    if (!figureanglegrading($target,$step,$tolerance,$outer,$percent)) return 0;
    $degrees=figureanglevalue($response,$step);
    if ($degrees===null) return 0;
    $distance=abs($degrees-$target);
    if ($distance<=$tolerance) return 1;
    return $distance<=$outer ? $percent/100 : 0;
}

// String questions compare against the literal response, even on partial
// credit. Echo only a valid angle. Never interpret a student's "or" as a key.
function figureanglescore($response,$credit) {
    $text=is_scalar($response)?trim((string)$response):'';
    if ($credit==1 && figureanglevalue($response,1)!==null) return $text;
    return strcasecmp($text,'wrong')===0?'incorrect':'wrong';
}

function figureanglepartial($response,$credit) {
    return $credit>0 && $credit<1 && figureanglevalue($response,1)!==null ? [trim((string)$response),$credit] : [];
}

function figureanglekey($target,$step,$tolerance) {
    if (!figureanglegrading($target,$step,$tolerance,0,0)) return '';
    $delta=intdiv($tolerance,$step)*$step;
    $low=max(0,$target-$delta);
    $high=min(180,$target+$delta);
    if ($low===$high) return $target.'°';
    return $target.'° ('.$low.'° to '.$high.'°'.($step===5?', in 5° steps':'').')';
}

function figureanglesetup($response,$qn,$encoded) {
    if (!is_string($encoded) || strlen($encoded)>8192) return '';
    $json=base64_decode(strtr($encoded,'-_','+/'),true);
    $public=$json===false ? null : json_decode($json,true,6);
    if (!is_array($public) || !figureanglemodel($public['angle']??null)) return '';
    $angle=$public['angle'];
    $measure=$angle['mode']==='measure';
    if (count($public)!==($measure?2:1)) return '';
    $id=uniqid('figureangle_');
    $saved=figureanglevalue($response,$angle['step'])===null ? '' : (string)$response;
    $config=['id'=>$id,'qn'=>(int)$qn-1,'saved'=>$saved,'angle'=>$angle];
    $fallback='';
    if ($measure) {
        $image=$public['image']??null;
        if (!is_array($image) || count($image)!==2 || !is_string($image['src']??null) ||
            !preg_match('~^/(?:img/(?:studio|quickscience)/[a-z0-9-]{1,90}|assessment/qimages/studio-[a-f0-9]{64})\.png$~D',$image['src']) ||
            !is_string($image['alt']??null) || mb_strlen($image['alt'])>500 || str_contains($image['alt'],"\0") ||
            !preg_match('/[^\s\x{FEFF}]/u',$image['alt'])) return '';
        $src=$GLOBALS['imasroot'].$image['src'];
        $config['image']=['src'=>$src,'alt'=>$image['alt']];
        $alt=strtr(htmlspecialchars($image['alt'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'),[chr(96)=>'&#96;',chr(36)=>'&#36;']);
        $fallback='<img src="'.htmlspecialchars($src,ENT_QUOTES,'UTF-8').'" alt="'.$alt.'" style="max-width:100%;height:auto">';
    }
    $mode=$measure?'measure':'draw-'.$angle['side'].'-'.$angle['step'];
    $fallback.='<p class="studio-angle-'.$mode.'">Enter a whole number from 0° to 180°'.($angle['step']===5?' in steps of 5°':'').'.</p>';
    $args=json_encode($config,JSON_HEX_TAG|JSON_HEX_QUOT|JSON_HEX_AMP|JSON_HEX_APOS|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    $host='<div id="'.$id.'" style="max-width:760px">'.$fallback.'</div>';
    if (!is_readable(__DIR__.'/figureangle.js')) return $host;
    $js=file_get_contents(__DIR__.'/figurelocks.js')."\n".file_get_contents(__DIR__.'/figureangle.js');
    return $host.'<script type="text/javascript">initstack.push(function(){'.$js."\n".'window.FigureAngle.start('.$args.');});</script>';
}
