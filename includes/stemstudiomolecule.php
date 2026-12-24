<?php
require_once __DIR__.'/../assessment/libs/figuremoleculemodel.php';

function stemStudioMoleculeModel(array $item): array {
    $model=figuremoleculemodel($item['molecule']??null);
    if (!$model || !is_bool($item['showLonePairs']??null) || !is_bool($item['partial']??null)) {
        throw new InvalidArgumentException(_('Choose an available molecule, lone-pair visibility and a scoring policy.'));
    }
    if (!figuremoleculerules($model,$item['criteria']??null)) {
        throw new InvalidArgumentException(_('Choose each check once with a whole weight of 1 to 100. Ask for an angle with tolerance 0 to 10 degrees in tenths, or ask for a pair at one of the model’s distinct angles.'));
    }
    return $model;
}

// Preflight must exercise the actual teacher rules, including molecules
// with multiple valid pairs and zero central lone pairs.
function stemStudioMoleculeAnswer(array $item): string {
    $values=figuremoleculeexample(stemStudioMoleculeModel($item),$item['criteria']);
    return implode(',',array_map(static fn($v)=>$v===null?'-':(string)$v,$values));
}

// Only match published starter instructions. A teacher may use different
// wording, weights or tolerances. These do not change the requested fields.
function stemStudioMoleculeWording(string $text): string {
    return trim(preg_replace('/[\p{Z}\x09-\x0d\x{FEFF}]+/u',' ',$text)??'');
}

function stemStudioMoleculeTask(string $molecule, array $rules): array {
    $checks=[];
    foreach ($rules as $rule) {
        $checks[$rule['check']]=$rule['check']==='pair'?(float)$rule['target']:true;
    }
    ksort($checks);
    return [$molecule,$checks];
}

// This pinned file contains just the public directions shipped with the
// book. Validate it independently of anything supplied in an activity.
function stemStudioMoleculeStarters(): array {
    static $starters;
    if (isset($starters)) return $starters;
    $path=__DIR__.'/../assessment/libs/figuremolecule-starters.json';
    $text=@file_get_contents($path,false,null,0,65537);
    return $starters=stemStudioMoleculeStarterIndex($text===false?'':$text);
}

function stemStudioMoleculeStarterIndex(string $text): array {
    $error=new InvalidArgumentException(_('The list of molecule instructions is unavailable. Restore the starter file and try again.'));
    if (strlen($text)>65536) throw $error;
    $items=json_decode($text,false,8);
    if (!is_array($items) || !$items || count($items)>64) throw $error;
    $out=[];
    foreach ($items as $entry) {
        if (!is_object($entry) || count((array)$entry)!==4 || !is_string($entry->title??null) ||
            stemStudioMoleculeWording($entry->title)==='' || mb_strlen($entry->title)>254 ||
            !is_string($entry->prompt??null) || mb_strlen($entry->prompt)>2000 ||
            preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$entry->title.$entry->prompt) ||
            !($model=figuremoleculemodel($entry->molecule??null))) throw $error;
        $prompt=stemStudioMoleculeWording($entry->prompt);
        if ($prompt==='' || isset($out[$prompt]) || !is_array($entry->criteria??null) ||
            !$entry->criteria || count($entry->criteria)>4) throw $error;
        $checks=$rules=[];
        foreach ($entry->criteria as $criterion) {
            if (!is_object($criterion) || !is_string($criterion->check??null)) throw $error;
            $rules[]=$rule=(array)$criterion;
            $checks[]=$rule['check'];
            if ($rule['check']==='pair') {
                if (count($rule)!==2 || !figuremoleculepairtarget($model,$rule['target']??null)) throw $error;
            } elseif (count($rule)!==1) throw $error;
        }
        if (!figuremoleculechecks($checks)) throw $error;
        $out[$prompt]=stemStudioMoleculeTask($entry->molecule,$rules);
    }
    return $out;
}

function stemStudioMoleculeQuestion(array $item): array {
    $fields=['type','title','prompt','points','librarySection','molecule','showLonePairs','partial','criteria',
        'worksheetImport','approved','sourceLabel','sourceWarning','sourcePage','answerVerified','verified','verification'];
    if (($item['type']??null)!=='figuremolecule' || array_diff(array_keys($item),$fields)) {
        throw new InvalidArgumentException(_('Use only the molecule and its selected grading checks for this question.'));
    }
    if (array_key_exists('title',$item)) stemStudioText($item['title'],254);
    $prompt=stemStudioText($item['prompt']??'',2000,true);
    if (!preg_match('/[^\s\x{FEFF}]/u',$prompt) || str_contains($prompt,"\0")) {
        throw new InvalidArgumentException(_('Enter directions students can read.'));
    }
    $model=stemStudioMoleculeModel($item);
    $rules=$item['criteria'];
    $expected=stemStudioMoleculeStarters()[stemStudioMoleculeWording($prompt)]??null;
    if ($expected!==null && $expected!==stemStudioMoleculeTask($model['name'],$rules)) {
        throw new InvalidArgumentException(_('These starter instructions ask for a different molecule, angle or set of answers. Update the prompt or restore the matching settings.'));
    }
    // Only public option names and, for a pair task, the requested angle
    // enter the player. No teacher text enters the interpreted language.
    $checks=[];
    $target='';
    foreach ($rules as $rule) {
        $checks[]='"'.$rule['check'].'"';
        if ($rule['check']==='pair') $target=','.$rule['target'];
    }
    $public='"'.$model['name'].'",'.(int)$item['showLonePairs'].',array('.implode(',',$checks).')'.$target;
    $encoded=strtr(base64_encode(json_encode($rules,JSON_THROW_ON_ERROR)),'+/','-_');
    $grading='"'.$model['name'].'","'.$encoded.'"';
    $control=['loadlibrary("figuremolecule")',
        '$answerformat = "figuremolecule"',
        '$readerlabel = "Molecule response"',
        '$answerboxsize = 22',
        '$response = $stuanswers[$thisq]',
        '$sim = figuremoleculesetup($thisq,'.$public.')',
        '$credit = figuremoleculecredit($response,'.$grading.','.(int)$item['partial'].')',
        '$answer = figuremoleculescore($response,$credit)',
        '$partialcredit = figuremoleculepartial($response,$credit)',
        '$showanswer = figuremoleculekey('.$grading.',$response)'];
    return ['type'=>'string','description'=>mb_substr(Sanitize::stripHtmlTags($prompt),0,254),
        'text'=>'<p>'.nl2br(encodeQuickQuestionText($prompt),false).'</p>'."\n".'$sim'."\n".'<p class="studio-molecule-response">Molecule response $answerbox</p>',
        'control'=>implode("\n",$control)];
}
