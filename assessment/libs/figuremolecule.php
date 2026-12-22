<?php
require_once __DIR__.'/figuremoleculemodel.php';
global $allowedmacros;
array_push($allowedmacros,'figuremoleculesetup','figuremoleculecredit','figuremoleculescore',
    'figuremoleculepartial','figuremoleculekey');

// Literal six-slot wire format. A missing response and a lone-pair count
// of zero are distinct. Never join separated digits or drop an extra field.
function figuremoleculeparse($text,$model,$checks): ?array {
    if (!is_string($text) || strlen($text)>128 || !$model || !figuremoleculechecks($checks)) return null;
    $space=" \t\n\v\f\r";
    $text=trim($text,$space);
    $out=array_fill(0,6,null);
    if ($text==='') return $out;
    $tokens=explode(',',$text);
    if (count($tokens)!==6) return null;
    $task=in_array('pair',$checks,true)?'pair':'angle';
    $required=['shape','geometry','lone',$task,$task,'angle'];
    $atoms=count($model['atoms'])-1;
    $limits=[count(FIGUREMOLECULE_SHAPES),count(FIGUREMOLECULE_GEOMETRIES),4,$atoms,$atoms];
    foreach ($tokens as $j=>$raw) {
        $v=trim($raw,$space);
        if ($v==='-') continue;
        if (!in_array($required[$j],$checks,true)) return null;
        if ($j===5) {
            if (!preg_match('/^(?:0|[1-9][0-9]{0,2})(?:\.[0-9]{1,3})?$/D',$v) || (float)$v>180) return null;
            $out[$j]=(float)$v;
        } else {
            if (!preg_match('/^[0-9]$/D',$v) || ($v==='0' && $j!==2) || (int)$v>$limits[$j]) return null;
            $out[$j]=(int)$v;
        }
    }
    if ($out[3]!==null && $out[3]===$out[4]) return null;
    return $out;
}

function figuremoleculedecode($model,$encoded): ?array {
    if (!is_string($encoded) || strlen($encoded)>1024) return null;
    $text=base64_decode(strtr($encoded,'-_','+/'),true);
    $rules=$text===false?null:json_decode($text,true,4);
    return figuremoleculerules($model,$rules)?$rules:null;
}

function figuremoleculecredit($response,$name,$encoded,$partial) {
    $model=figuremoleculemodel($name);
    $rules=figuremoleculedecode($model,$encoded);
    if (!$rules || !in_array($partial,[0,1],true)) return 0;
    $value=figuremoleculeparse($response,$model,array_column($rules,'check'));
    if ($value===null) return 0;
    $angle=figuremoleculeangle($model,$value[3],$value[4]);
    $total=$earned=0;
    foreach ($rules as $rule) {
        // Compare integer thousandths. A decimal answer exactly on the
        // inclusive tolerance boundary must not lose credit to float error.
        $correct=match ($rule['check']) {
            'shape'=>$value[0]===1+array_search($model['shape'],FIGUREMOLECULE_SHAPES,true),
            'geometry'=>$value[1]===1+array_search($model['geometry'],FIGUREMOLECULE_GEOMETRIES,true),
            'lone'=>$value[2]===count($model['lone']),
            'pair'=>$angle!==null && $angle==$rule['target'],
            'angle'=>$angle!==null && $value[5]!==null &&
                abs(round($angle*1000)-round($value[5]*1000))<=round($rule['tolerance']*1000),
        };
        $total+=$rule['weight'];
        if ($correct) $earned+=$rule['weight'];
    }
    return $partial ? $earned/$total : (int)($earned===$total);
}

function figuremoleculescore($response,$credit) {
    $literal=is_string($response)?trim($response," \t\n\r\v"):'';
    if ($credit==1) return $literal;
    return strcasecmp($literal,'wrong')===0?'incorrect':'wrong';
}

function figuremoleculepartial($response,$credit) {
    return is_string($response) && $credit>0 && $credit<1 ? [trim($response," \t\n\r\v"),$credit] : [];
}

// Only the released answer view uses this text. For a valid student
// selection, explain its angle instead of an unrelated example pair.
function figuremoleculekey($name,$encoded,$response='') {
    $model=figuremoleculemodel($name);
    $rules=figuremoleculedecode($model,$encoded);
    if (!$rules) return '';
    $value=figuremoleculeparse($response,$model,array_column($rules,'check'));
    $example=figuremoleculeexample($model,$rules);
    $angle=figuremoleculeangle($model,$value[3]??null,$value[4]??null);
    $parts=[];
    foreach ($rules as $rule) {
        $parts[]=match ($rule['check']) {
            'shape'=>'Molecular shape: '.$model['shape'],
            'geometry'=>'Electron domain geometry: '.$model['geometry'],
            'lone'=>'Central lone pairs: '.count($model['lone']),
            'pair'=>'One pair at '.$rule['target'].'°: atoms '.$example[3].' and '.$example[4],
            'angle'=>($angle===null
                ? 'One example: atoms '.$example[3].' and '.$example[4].' form '.$example[5].'°'
                : 'Atoms '.$value[3].' and '.$value[4].' form '.$angle.'°'),
        };
    }
    return implode('. ',$parts).'.';
}

function figuremoleculesetup($qn,$name,$show,$checks,$target=-1) {
    $model=figuremoleculemodel($name);
    if (!$model || !in_array($show,[0,1],true) || !figuremoleculechecks($checks)) return '';
    $pair=in_array('pair',$checks,true);
    if ($pair ? !figuremoleculepairtarget($model,$target) : $target!==-1) return '';
    $public=['name'=>$name,'open'=>$model['open'],'atoms'=>$model['atoms'],'lone'=>$show?$model['lone']:[]];
    if (($GLOBALS['stemStudioPaperGraph'] ?? null) instanceof StemStudioPaperGraph)
        return $GLOBALS['stemStudioPaperGraph']->molecule($public,$checks,$target);
    $id=uniqid('figuremolecule_');
    $config=['id'=>$id,'qn'=>(int)$qn-1,'model'=>$public,'checks'=>$checks];
    if ($pair) $config['target']=$target;

    $options=static function($names) {
        $list=[];
        foreach ($names as $i=>$label) $list[]=($i+1).' '.$label;
        return implode(', ',$list);
    };
    $tasks=[];
    foreach ($checks as $check) {
        $tasks[]=match ($check) {
            'shape'=>'Molecular shape: '.$options(FIGUREMOLECULE_SHAPES),
            'geometry'=>'Electron domain geometry: '.$options(FIGUREMOLECULE_GEOMETRIES),
            'lone'=>'Number of lone pairs on the central atom (0 to 4)',
            'angle'=>'Choose two different outer atoms (1 to '.(count($model['atoms'])-1).') and give their angle at the central atom in degrees',
            'pair'=>'Choose two different outer atoms (1 to '.(count($model['atoms'])-1).') forming '.$target.'° at the central atom',
        };
    }
    $host='<div id="'.$id.'" style="max-width:760px"><p>'.$name.'. '.implode('. ',$tasks).'.</p>'.
        '<p>Enter six values separated by commas in this order: shape, electron geometry, lone pairs, first atom, second atom, degrees. '.
        'Use a dash (-) for each blank or unasked value.</p></div>';
    // Inline the same bounded local player in assessment and teacher trial.
    // The content version depends only on the public scripts.
    $js='';
    foreach (['figurelocks.js','figuremolecule.js'] as $asset) {
        $path=__DIR__.'/'.$asset;
        if (!is_readable($path)) return $host;
        $source=file_get_contents($path,false,null,0,196609);
        if (!$source || strlen($source)>196608 || stripos($source,'</script')!==false) return $host;
        $js.=$source."\n";
    }
    $version=substr(hash('sha256',$js),0,16);
    $args=json_encode($config,JSON_HEX_TAG|JSON_HEX_QUOT|JSON_HEX_AMP|JSON_HEX_APOS|JSON_THROW_ON_ERROR);
    return $host.'<script type="text/javascript">initstack.push(function(){/* figuremolecule '.$version.' */'."\n".
        $js.'window.FigureMolecule.start('.$args.');});</script>';
}
