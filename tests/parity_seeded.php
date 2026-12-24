<?php
// Worker for tests/parity_seeded.py.
//
//   php tests/parity_seeded.php plan PAGES_JSON OUT_FOLDER
//   php tests/parity_seeded.php check PLAN_JSON PAGE OUT_FOLDER
//
// "plan" reads each page's imported draft, plants at most one error per card and
// keeps only errors which change what a student sees. "check" compares one page
// three times. Pass k plants in every third card, so a batch of six holds two
// planted errors and four untouched cards. Errors go only into what a student
// sees: the check is never given the answer key.
if (PHP_SAPI!=='cli' || $argc<4) exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
const STUDIO_TEST_RELAY=true;
require_once __DIR__.'/../includes/stemstudioparity.php';
require_once __DIR__.'/../includes/stemstudioreviewpage.php';

const PASSES=3;
$CFG['GEN']['stem_worksheet_vision']=StemStudioWorksheetModels::VISION;
$CFG['GEN']['stem_worksheet_terra_primary']=true;
$CFG['GEN']['filesigsecret']=[bin2hex(random_bytes(32))];
$qimages=__DIR__.'/../assessment/qimages/';

function loadFigures(string $folder,string $to): void {
    foreach (glob("$folder/studio-*.png")?:[] as $figure) @copy($figure,$to.basename($figure));
}

// Apply $change to the first student-visible string it alters.
function seedText(array &$item,callable $change): ?array {
    $paths=[['prompt']];
    foreach ($item['parts']??[] as $i=>$part) $paths[]=['parts',$i,'prompt'];
    foreach (['correct','wrong1','wrong2','wrong3','item1','match1','item2','match2'] as $key) $paths[]=[$key];
    foreach ($item['table']['rows']??[] as $r=>$row) {
        foreach ($row as $c=>$cell) if (!is_array($cell)) $paths[]=['table','rows',$r,$c];
    }
    foreach ($paths as $path) {
        $ref=&$item;
        foreach ($path as $key) {
            if (!is_array($ref) || !isset($ref[$key])) { unset($ref); continue 2; }
            $ref=&$ref[$key];
        }
        if (is_string($ref)) {
            $new=$change($ref);
            if (is_string($new) && $new!==$ref) {
                $was=$ref;
                $ref=$new;
                unset($ref);
                return [$was,$new];
            }
        }
        unset($ref);
    }
    return null;
}

function changedNumber(string $t): string {
    if (!preg_match_all('/(?<![\w.^_{])\d+(?![\w}])/',$t,$found,PREG_OFFSET_CAPTURE)) return $t;
    [$number,$at]=end($found[0]);
    return substr_replace($t,(string)((int)$number+3),$at,strlen($number));
}

function flippedSign(string $t): string {
    foreach (['/(?<![\w)])[-−](?=\d)/u'=>'','/\+(?=\s*\d)/'=>'-','/(?<=\d\s)[-−](?=\s+\d)/u'=>'+'] as $find=>$with) {
        $new=preg_replace($find,$with,$t,1,$count);
        if ($count) return $new;
    }
    return $t;
}

function wrongUnit(string $t): string {
    $symbols=['m/s^2'=>'m/s','m/s²'=>'m/s','km/h'=>'m/h','m/s'=>'m/h','g/mL'=>'g/L','g/cm^3'=>'g/m^3',
        'cm'=>'mm','mm'=>'cm','km'=>'m','m'=>'km','kg'=>'g','g'=>'kg','mL'=>'L','L'=>'mL','s'=>'min','°C'=>'K',
        'J'=>'kJ','N'=>'kN','mol'=>'g','Hz'=>'kHz','h'=>'min','min'=>'s','ft'=>'yd','in'=>'ft'];
    $pattern=implode('|',array_map(static fn($u)=>preg_quote($u,'~'),array_keys($symbols)));
    $new=preg_replace_callback('~(\d ?)('.$pattern.')(?![\w/^²³(]|\s+(?:the|a|an)\b)~u',
        static fn($m)=>$m[1].$symbols[$m[2]],$t,1,$count);
    if ($count) return $new;
    $words=['centimeters'=>'millimeters','millimeters'=>'centimeters','kilometers'=>'meters','meters'=>'centimeters',
        'kilograms'=>'grams','grams'=>'kilograms','seconds'=>'minutes','minutes'=>'hours','hours'=>'minutes',
        'feet'=>'yards','inches'=>'feet','miles'=>'kilometers','liters'=>'milliliters','joules'=>'kilojoules',
        'newtons'=>'kilonewtons','degrees Celsius'=>'kelvins','dollars'=>'cents'];
    foreach ($words as $from=>$to) {
        $new=preg_replace('/\b'.$from.'\b/u',$to,$t,1,$count);
        if ($count) return $new;
    }
    return $t;
}

function missingPart(array &$item): ?array {
    if (count($item['parts']??[])>=2) {
        $gone=array_pop($item['parts']);
        // The layout and point split name every part.
        unset($item['responseLayout'],$item['sharedResponses'],$item['bestOf']);
        $cents=(int)round(100*(float)($item['points']??count($item['parts'])));
        $count=count($item['parts']);
        foreach ($item['parts'] as $i=>&$part) $part['points']=(intdiv($cents,$count)+($i<$cents%$count?1:0))/100;
        unset($part);
        // One part left is an ordinary question, not a set of parts.
        if ($count===1) {
            $only=$item['parts'][0];
            unset($item['parts']);
            $item=['prompt'=>trim(($item['prompt']??'')."\n".($only['prompt']??'')),'points'=>$item['points']??1]+
                array_diff_key($only,['prompt'=>1,'points'=>1])+$item;
            $item['type']=$only['type'];
        }
        return [(string)($gone['prompt']??'last part'),'(part removed)'];
    }
    if (($item['type']??'')==='choices' && !empty($item['wrong3'])) {
        $gone=$item['wrong3'];
        unset($item['wrong3']);
        return [$gone,'(choice removed)'];
    }
    if (count($item['table']['rows']??[])>2) {
        $gone=array_pop($item['table']['rows']);
        return [implode(' | ',array_map(static fn($c)=>is_array($c)?'[blank]':$c,$gone)),'(row removed)'];
    }
    // A question printed in several lines: drop the last sentence asked.
    $prompt=(string)($item['prompt']??'');
    if (preg_match('/^(.{40,}[.?!])\s+([^.?!]{15,}[.?!])\s*$/us',$prompt,$m)) {
        $item['prompt']=$m[1];
        return [$m[2],'(sentence removed)'];
    }
    return null;
}

// Where the card keeps its own figure: the item itself or one of its parts.
function figureAt(array $item): ?array {
    if (!empty($item['diagram']['id'])) return ['diagram'];
    foreach ($item['parts']??[] as $i=>$part) if (!empty($part['diagram']['id'])) return ['parts',$i];
    return null;
}
function setFigure(array &$item,array $at,array $diagram): void {
    if ($at[0]==='diagram') $item['diagram']=$diagram;
    else $item['parts'][$at[1]]['diagram']=$diagram;
}
function getFigure(array $item,array $at): array {
    return $at[0]==='diagram' ? $item['diagram'] : $item['parts'][$at[1]]['diagram'];
}

// A crop which lost the right or bottom 35 percent of the figure.
function clippedFigure(array &$item,string $qimages,string $keep): ?array {
    $at=figureAt($item);
    if (!$at) return null;
    $diagram=getFigure($item,$at);
    try {
        $image=@imagecreatefromstring((string)file_get_contents(dirname(__DIR__).stemStudioFigurePath($diagram['id'])));
    } catch (InvalidArgumentException $missing) {
        return null;
    }
    if (!$image) return null;
    $w=imagesx($image);
    $h=imagesy($image);
    $cut=imagecrop($image,['x'=>0,'y'=>0,'width'=>$w>=$h ? (int)($w*.65) : $w,'height'=>$w>=$h ? $h : (int)($h*.65)]);
    if (!$cut) return null;
    ob_start();
    imagepng($cut);
    $png=(string)ob_get_clean();
    $id='studio-'.hash('sha256',$png);
    file_put_contents($qimages.$id.'.png',$png);
    file_put_contents("$keep/$id.png",$png);
    setFigure($item,$at,['id'=>$id,'alt'=>(string)($diagram['alt']??'Figure')]);
    return [$diagram['id'],$id];
}

if ($argv[1]==='plan') {
    [, , $list, $out]=$argv;
    $pages=json_decode((string)file_get_contents($list),true,8,JSON_THROW_ON_ERROR);
    if (!is_dir("$out/figures")) mkdir("$out/figures",0700,true);
    foreach ($pages as $page) loadFigures($page['in'],$qimages);
    $cards=[];
    $figures=[];
    foreach ($pages as $page) {
        $draft=json_decode((string)file_get_contents($page['in'].'/draft.json'),true,80,JSON_THROW_ON_ERROR);
        foreach ($draft['questions'] as $n=>$item) {
            if (($item['sourcePage']??null)!==1) continue;
            $item['worksheetImport']=true;
            $cards[]=['page'=>$page['page'],'n'=>$n,'item'=>$item];
            if ($at=figureAt($item)) $figures[]=['page'=>$page['page'],'n'=>$n,'diagram'=>getFigure($item,$at)];
        }
    }
    $view=static function (array $item) use ($DBH): ?array {
        try {
            $seen=stemStudioParityView($DBH,$item,true);
            return [$seen['text'],array_map('md5',$seen['figures'])];
        } catch (InvalidArgumentException $error) {
            return null;
        }
    };
    $options=[];
    foreach ($cards as $c=>$card) {
        $base=$view($card['item']);
        if ($base===null) continue;
        $try=static function (string $kind,callable $seed) use ($card,&$options,$c,$view,$base) {
            $copy=$card['item'];
            $change=$seed($copy);
            if ($change===null) return;
            $seen=$view($copy);
            // An error no student could see is not a planted error.
            if ($seen===null || $seen===$base) return;
            $options[$c][$kind]=['item'=>$copy,'was'=>mb_substr($change[0],0,400),'now'=>mb_substr($change[1],0,400)];
        };
        $try('changed number',static fn(array &$item)=>seedText($item,'changedNumber'));
        $try('flipped sign',static fn(array &$item)=>seedText($item,'flippedSign'));
        $try('wrong unit',static fn(array &$item)=>seedText($item,'wrongUnit'));
        $try('missing part','missingPart');
        $try('clipped figure',static fn(array &$item)=>clippedFigure($item,$qimages,"$out/figures"));
        $at=figureAt($card['item']);
        if ($at) {
            $mine=getFigure($card['item'],$at)['id'];
            // Another question's figure, from the same page when it has one.
            foreach (['swapped figure, same page'=>true,'swapped figure, other page'=>false] as $kind=>$same) {
                foreach ($figures as $other) {
                    if (($other['page']===$card['page'])!==$same || $other['diagram']['id']===$mine) continue;
                    $try($kind,static function (array &$item) use ($at,$other,$mine) {
                        setFigure($item,$at,$other['diagram']);
                        return [$mine,$other['diagram']['id']];
                    });
                    if (isset($options[$c][$kind])) break;
                }
                if (isset($options[$c][$kind])) break;
            }
        }
    }
    // Spread the kinds over the whole set: cards with the fewest choices first,
    // each taking the kind planted least so far, the scarcest kind on a tie.
    $able=[];
    foreach ($options as $kinds) foreach ($kinds as $kind=>$unused) $able[$kind]=($able[$kind]??0)+1;
    $order=array_keys($options);
    usort($order,static fn($a,$b)=>[count($options[$a]),$a]<=>[count($options[$b]),$b]);
    $used=array_fill_keys(array_keys($able),0);
    $chosen=[];
    foreach ($order as $c) {
        $kinds=array_keys($options[$c]);
        usort($kinds,static fn($a,$b)=>[$used[$a],$able[$a],$a]<=>[$used[$b],$able[$b],$b]);
        ++$used[$kinds[0]];
        $chosen[$c]=['kind'=>$kinds[0]]+$options[$c][$kinds[0]];
    }
    $plan=[];
    foreach ($cards as $c=>$card) {
        $plan[$card['page']][]=['n'=>$card['n'],'title'=>(string)($card['item']['title']??''),
            'type'=>(string)($card['item']['type']??''),'figure'=>figureAt($card['item'])!==null,
            'item'=>$card['item'],'seed'=>$chosen[$c]??null];
    }
    file_put_contents("$out/plan.json",json_encode($plan,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    echo count($cards),' cards on ',count($pages),' pages; planted: ',json_encode($used),"\n";
    exit;
}

[, , $planFile, $page, $out]=$argv;
$plan=json_decode((string)file_get_contents($planFile),true,80,JSON_THROW_ON_ERROR)[$page];
$CFG['GEN']['stem_import_usage_dir']="$out/usage";
loadFigures('/in',$qimages);
loadFigures(dirname($planFile).'/figures',$qimages);
// Swapped figures can come from another page of the set.
loadFigures('/figures-in',$qimages);
$scan=stemStudioReviewPage('/student.pdf',1);
$failed=0;
for ($pass=0;$pass<PASSES;++$pass) {
    $items=$seeded=[];
    foreach ($plan as $i=>$card) {
        $plant=$i%PASSES===$pass && $card['seed'];
        $items[$card['n']]=$plant ? $card['seed']['item'] : $card['item'];
        if ($plant) $seeded[$card['n']]=['kind'=>$card['seed']['kind'],'was'=>$card['seed']['was'],
            'now'=>$card['seed']['now']];
    }
    foreach (array_chunk($items,STEM_STUDIO_PARITY_BATCH,true) as $j=>$batch) {
        $file="$out/batch-$pass-$j.json";
        if (is_file($file)) continue;
        $sent=false;
        $model=static function (...$args) use (&$sent) {
            $sent=true;
            return stemStudioModel(...$args);
        };
        try {
            [$results]=stemStudioReviewModelRun("$out/usage",'parity',static function () {},
                static fn()=>stemStudioParityCheck($DBH,$batch,$scan,true,$model));
            $error='';
        } catch (Throwable $thrown) {
            // A reply the model did send but the product cannot use leaves its
            // cards "not checked". Anything else is ours, not a result.
            $last=@file("$out/usage.jsonl",FILE_IGNORE_NEW_LINES)?:[];
            $status=$sent && $last ? (json_decode((string)end($last),true)['status']??0) : 0;
            if ($status!==200) {
                ++$failed;
                fwrite(STDERR,"pass $pass batch $j failed: ".get_class($thrown).' '.$thrown->getMessage()."\n");
                if ($status===429) exit(3);
                continue;
            }
            $error=get_class($thrown).': '.$thrown->getMessage();
            $results=array_map(static fn($n)=>['index'=>$n,'status'=>'unchecked','differences'=>[],
                'reason'=>'Unusable reply'],array_keys($batch));
        }
        $rows=[];
        foreach ($results as $result) {
            $n=$result['index'];
            $rows[]=['page'=>$page,'card'=>$n+1,'pass'=>$pass,'seed'=>$seeded[$n]??null,
                'status'=>$result['status'],'differences'=>$result['differences'],'reason'=>$result['reason']??''];
        }
        file_put_contents($file,json_encode(['rows'=>$rows,'error'=>$error],
            JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    }
}
echo count($plan),' cards, ',$failed," batches failed\n";
exit($failed ? 4 : 0);
