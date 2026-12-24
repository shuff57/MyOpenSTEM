<?php
// The position of each option is part of the saved response format.
const FIGUREMOLECULE_SHAPES=['Linear','Trigonal planar','Tetrahedral','Trigonal pyramidal',
    'Bent','Trigonal bipyramidal','Octahedral','Square planar','See-saw'];
const FIGUREMOLECULE_GEOMETRIES=['Linear','Trigonal planar','Tetrahedral','Trigonal bipyramidal','Octahedral'];

function figuremoleculedecimal($value,$max): bool {
    return (is_int($value) || is_float($value)) && is_finite($value) &&
        $value>=0 && $value<=$max && round($value,1)==$value;
}

// Read the pinned local verSHion catalog only. No path or answer data
// supplied in a question can replace a model, a vertex or a reference angle.
function figuremoleculemodel($name): ?array {
    static $models;
    if (!is_string($name) || !in_array($name,['BeCl2','BF3','CH4','NH3','H2O','PCl5','SF6','XeF4','SF4'],true)) return null;
    if ($models===null) {
        $models=[];
        $file=__DIR__.'/figuremolecule.json';
        if (!is_readable($file)) return null;
        $json=file_get_contents($file,false,null,0,65537);
        if ($json===false || strlen($json)>65536) return null;
        $catalog=json_decode($json,true,8);
        if (!is_array($catalog) || !array_is_list($catalog) || count($catalog)!==9) return null;
        $vector=static function($v,$size=3) {
            if (!is_array($v) || !array_is_list($v) || count($v)!==$size) return false;
            foreach ($v as $n) if (!(is_int($n) || is_float($n)) || !is_finite($n)) return false;
            return true;
        };
        $valid=[];
        foreach ($catalog as $model) {
            $atoms=$model['atoms']??null;
            $lone=$model['lone']??null;
            $pairs=$model['pairs']??null;
            if (!is_string($model['name']??null) || isset($valid[$model['name']]) ||
                !in_array($model['shape']??null,FIGUREMOLECULE_SHAPES,true) ||
                !in_array($model['geometry']??null,FIGUREMOLECULE_GEOMETRIES,true) ||
                !$vector($model['open']??null,2) ||
                !is_array($atoms) || !array_is_list($atoms) || count($atoms)<3 || count($atoms)>7 ||
                !is_array($lone) || !array_is_list($lone) || count($lone)>4 ||
                !is_array($pairs) || !array_is_list($pairs) ||
                count($pairs)!==intdiv((count($atoms)-1)*(count($atoms)-2),2)) return null;
            foreach ($atoms as $atom) {
                if (!is_array($atom) || count($atom)!==2 || !is_string($atom['sym']??null) ||
                    !preg_match('/^[A-Z][a-z]?$/D',$atom['sym']) || !$vector($atom['pos']??null)) return null;
            }
            foreach ($lone as $v) if (!$vector($v)) return null;
            $seen=[];
            foreach ($pairs as $pair) {
                if (!is_array($pair) || !array_is_list($pair) || count($pair)!==3 ||
                    !is_int($pair[0]) || !is_int($pair[1]) || $pair[0]<1 || $pair[0]>=$pair[1] ||
                    $pair[1]>=count($atoms) || isset($seen[$pair[0]][$pair[1]]) ||
                    !figuremoleculedecimal($pair[2],180)) return null;
                $seen[$pair[0]][$pair[1]]=true;
            }
            $valid[$model['name']]=$model;
        }
        $models=$valid;
    }
    return $models[$name]??null;
}

function figuremoleculechecks($checks): bool {
    if (!is_array($checks) || !array_is_list($checks) || !$checks || count($checks)>4) return false;
    $seen=[];
    foreach ($checks as $name) {
        if (!in_array($name,['shape','geometry','lone','angle','pair'],true) || isset($seen[$name])) return false;
        $seen[$name]=true;
    }
    return !isset($seen['angle'],$seen['pair']);
}

function figuremoleculepairtarget($model,$target): bool {
    if (!$model || !figuremoleculedecimal($target,180)) return false;
    $angles=array_column($model['pairs'],2);
    return count(array_unique($angles))>1 && in_array($target,$angles);
}

function figuremoleculerules($model,$rules): bool {
    if (!$model || !is_array($rules) || !array_is_list($rules) || !$rules || count($rules)>4) return false;
    $checks=[];
    foreach ($rules as $rule) {
        if (!is_array($rule) || !is_string($rule['check']??null) ||
            !is_int($rule['weight']??null) || $rule['weight']<1 || $rule['weight']>100) return false;
        $name=$checks[]=$rule['check'];
        if ($name==='angle') {
            if (count($rule)!==3 || !figuremoleculedecimal($rule['tolerance']??null,10)) return false;
        } elseif ($name==='pair') {
            if (count($rule)!==3 || !figuremoleculepairtarget($model,$rule['target']??null)) return false;
        } elseif (count($rule)!==2) return false;
    }
    return figuremoleculechecks($checks);
}

// A pair is unordered. Choosing only the first or only the second atom
// is a saved, incomplete response and has no associated measurement.
function figuremoleculeangle($model,$a,$b) {
    if ($a===null || $b===null || $a===$b) return null;
    if ($a>$b) [$a,$b]=[$b,$a];
    foreach ($model['pairs'] as [$i,$j,$degrees]) if ($i===$a && $j===$b) return $degrees;
    return null;
}

function figuremoleculeexample($model,$rules): array {
    $example=array_fill(0,6,null);
    foreach ($rules as $rule) {
        switch ($rule['check']) {
            case 'shape': $example[0]=1+array_search($model['shape'],FIGUREMOLECULE_SHAPES,true); break;
            case 'geometry': $example[1]=1+array_search($model['geometry'],FIGUREMOLECULE_GEOMETRIES,true); break;
            case 'lone': $example[2]=count($model['lone']); break;
            case 'angle':
                [$example[3],$example[4],$example[5]]=$model['pairs'][0];
                break;
            case 'pair':
                foreach ($model['pairs'] as [$i,$j,$degrees]) {
                    if ($degrees==$rule['target']) {
                        $example[3]=$i;
                        $example[4]=$j;
                        break;
                    }
                }
                break;
        }
    }
    return $example;
}
