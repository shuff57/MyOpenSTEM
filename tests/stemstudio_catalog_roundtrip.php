<?php
// Native, offline typed-answer coverage for every selectable drawing.
// Optional full rendering test requires a disposable assessment/qimages:
// node tests/stemstudio_renderer_edits.mjs | php tests/stemstudio_catalog_roundtrip.php --renderer
// node tests/stemstudio_renderer_edits.mjs --student-copies | php tests/stemstudio_catalog_roundtrip.php --student-copies
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
$catalog=json_decode(file_get_contents(__DIR__.'/../img/studio/catalog.json'),true,64,JSON_THROW_ON_ERROR)['figures'];
$sources=$renders=$interactive=0;
$failures=[];
function catalogStudentCheck(array $diagram): void {
    global $DBH;
    $key='ClassroomTrialKey';
    $item=['type'=>'string','prompt'=>'Label the marked structure ___','points'=>1,
        'diagram'=>$diagram,'blankanswer'=>$key,'pin'=>['x'=>42,'y'=>53,'width'=>23]];
    $copy=stemStudioNormalizeDraft(json_decode(json_encode(['questions'=>[$item]],JSON_THROW_ON_ERROR),true))['questions'][0];
    if ($copy['diagram']!==$diagram || $copy['pin']!==$item['pin']) throw new LogicException('Reload');
    $compiled=stemStudioCompileQuestion($copy,true);
    $view=stemStudioRender($DBH,$compiled,71,true,false);
    if (!empty($view['errors']) || substr_count($view['html'],'studio-answer-pin')!==1 ||
        substr_count($view['html'],'<input')!==1 || !str_contains($view['html'],stemStudioFigurePath($diagram['id'])) ||
        str_contains(json_encode($view),$key)) throw new LogicException('Field, image or privacy');
    foreach ([$key=>1.,''=>0.,'incorrect'=>0.] as $value=>$credit) {
        $_POST=['qn0'=>$value];
        try { $result=stemStudioStandalone($DBH,$compiled,71,true)->scoreQuestion(0); }
        finally { $_POST=[]; }
        if (!empty($result['errors']) || (float)($result['raw'][0]??-1)!==$credit)
            throw new LogicException('Wrong native score');
    }
}
if (in_array('--student-copies',$argv,true)) {
    $specs=json_decode(stream_get_contents(STDIN),true,12,JSON_THROW_ON_ERROR);
    if (count($specs)<157) throw new LogicException('Missing student copies from the picker');
    $selected=array_slice($argv,2);
    if (array_diff($selected,array_keys($specs))) throw new LogicException('Unknown student copy');
    foreach ($specs as $source=>$params) {
        if ($selected && !in_array($source,$selected,true)) continue;
        try {
            $diagram=compact('source','params')+['alt'=>'Practice figure'];
            if (stemStudioHiddenFigureIssue(['diagram'=>['id'=>$source]+$diagram],false)==='')
                throw new LogicException('The labelled catalog original passed with hidden settings');
            $id=stemStudioRenderFigure(['id'=>$source,'params'=>$params]);
            $diagram['id']=$id;
            unset($_SESSION['stem_student_renders']);
            catalogStudentCheck($diagram);
            if (count($_SESSION['stem_student_renders']??[])!==1)
                throw new LogicException('No positive check after reopening');
            ++$renders;
        } catch (Throwable $e) {
            $failures[]=$source;
            fwrite(STDERR,$source.' '.$e->getMessage()."\n");
        }
        if (($renders+count($failures))%20===0) echo ($renders+count($failures))." student copies tested\n";
    }
    echo "$renders picker copies reopened, checked and graded\n";
    exit($failures?1:0);
}
if (in_array('--starters',$argv,true)) {
    $items=json_decode(stream_get_contents(STDIN),true,16,JSON_THROW_ON_ERROR);
    $tested=[];
    foreach ($items as $item) {
        foreach (['diagram','targetImage'] as $field) {
            $diagram=$item[$field]??null;
            $id=$diagram['id']??'';
            if (!str_starts_with($id,'starter-')) continue;
            $saved=stemStudioNormalizeDraft(['questions'=>[$item]])['questions'][0][$field];
            if ($saved!==$diagram || $id!=='starter-'.$saved['source'] || !isset($catalog[$saved['source']]))
                throw new LogicException('Lost student drawing settings for '.$id);
            $render=stemStudioRenderPng(['id'=>$saved['source'],'params'=>$saved['params']]);
            if ($render!==file_get_contents(dirname(__DIR__).stemStudioFigurePath($id)))
                throw new LogicException('The published picture and its editable settings disagree for '.$id);
            catalogStudentCheck($saved);
            $tested[$id]=true;
        }
    }
    if (count($tested)<8) throw new LogicException('Missing starter drawings');
    echo count($tested)." student drawings restored from exact editor settings and scored\n";
    exit;
}
if (in_array('--renderer',$argv,true)) {
    $specs=json_decode(stream_get_contents(STDIN),true,12,JSON_THROW_ON_ERROR);
    $expected=array_keys(array_filter($catalog,static fn($v)=>!empty($v[3])));
    if (array_keys($specs)!==$expected) throw new LogicException('Incomplete renderer catalog');
    $selected=array_slice($argv,2);
    if (array_diff($selected,$expected)) throw new LogicException('Unknown figure');
    foreach ($specs as $id=>$attempts) {
        if ($selected && !in_array($id,$selected,true)) continue;
        try {
            $before=stemStudioRenderPng(['id'=>$id,'params'=>[]]);
            $updated=null;
            foreach ($attempts as $values) {
                try { $png=stemStudioRenderPng(['id'=>$id,'params'=>$values]); }
                catch (InvalidArgumentException|RuntimeException $e) {continue;}
                if ($before!==$png) {
                    $updated=['source'=>$id,'id'=>stemStudioSaveImage($png),'params'=>$values,'alt'=>'Practice figure'];
                    break;
                }
            }
            if (!$updated) throw new LogicException('No distinct edit');
            $saved=json_decode(json_encode($updated,JSON_THROW_ON_ERROR),true);
            if (stemStudioRenderFigure(['id'=>$saved['source'],'params'=>$saved['params']])!==$updated['id'])
                throw new LogicException('Changed on regeneration');
            catalogStudentCheck($saved);
            ++$renders;
        } catch (Throwable $e) {
            $failures[]=$id;
            fwrite(STDERR,$id.' '.$e->getMessage()."\n");
        }
        if (($renders+count($failures))%20===0) echo ($renders+count($failures))." parameterized drawings tested\n";
    }
    echo "$renders drawings changed, regenerated and graded\n";
} else {
    foreach (stemStudioFigures() as $name=>$entry) $catalog['native-'.$name]=[$entry[1]];
    // Textbook starters live outside catalog.json. Derive the IDs from
    // the pinned manifest so a missing PNG cannot silently shrink the test.
    $books=[];
    foreach (['c4f4890232','aa7d3563c8'] as $snapshot) {
        $manifest=file_get_contents(__DIR__.'/../javascript/bookshelf/'.$snapshot.'/figures.js');
        if (!preg_match('/^export const entries = (\[.*\]);\s*$/msD',$manifest,$match))
            throw new LogicException('Expected the published CHEM 11 figure entries');
        foreach (json_decode($match[1],true,64,JSON_THROW_ON_ERROR) as $entry) {
            $id='book-chem-11-'.$entry['slug'];
            if (isset($catalog[$id]) || empty($entry['title'])) throw new LogicException('Duplicate or unnamed textbook figure');
            $books[$id]=true;
            $catalog[$id]=[$entry['title']];
        }
    }
    if (count($books)!==13) throw new LogicException('Expected thirteen pinned textbook drawings');
    foreach ($catalog as $id=>$record) {
        $file=dirname(__DIR__).stemStudioFigurePath($id);
        $info=getimagesize($file);
        if (!$info || $info[2]!==IMAGETYPE_PNG) throw new LogicException('Missing image '.$id);
        if (str_starts_with($id,'shelf-')) {
            $xml=json_decode(file_get_contents(__DIR__.'/../img/studio/sources/'.$id.'.json'),true,8,JSON_THROW_ON_ERROR);
            $doc=new DOMDocument();
            if (!$doc->loadXML($xml,LIBXML_NONET) || $doc->documentElement->localName!=='svg') throw new LogicException('Missing source '.$id);
            ++$sources;
        } elseif (!isset($books[$id]) && !str_starts_with($id,'native-') && empty($record[3])) throw new LogicException('No parameter controls '.$id);
        catalogStudentCheck(['id'=>$id,'alt'=>$record[0]]);
        ++$interactive;
    }
    echo "$interactive pinned questions scored with correct, empty and wrong submissions. $sources source illustrations parsed.\n";
}
if ($failures) exit(1);
