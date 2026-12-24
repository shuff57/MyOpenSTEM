<?php
// The private log of corrections, kept as test cases for the importer. It holds
// teachers' questions, keys and handout pages, so it lives outside the web root's
// public folders and is never part of the repository. A logging problem must
// never stop the teacher: every write here fails quietly and reports null.
require_once __DIR__.'/stemstudiopdf.php';
require_once __DIR__.'/stemstudioreviewpage.php';

// Nothing expires, so the log stops growing here. Pages and figures stop first,
// at four fifths, and cases at the whole limit. Cases already kept can still be
// decided and superseded, and no teacher action waits on any of it.
const STEM_STUDIO_CORRECTION_MAX_BYTES=500000000;
const STEM_STUDIO_CORRECTION_SETTLE_SECONDS=5;

// Beside the usage folder, not inside it: the cost reader scans that one.
function stemStudioCorrectionDir(): ?string {
    global $CFG;
    $dir=$CFG['GEN']['stem_correction_log_dir']??null;
    if (!$dir && !empty($CFG['GEN']['stem_import_usage_dir'])) {
        $dir=dirname(rtrim($CFG['GEN']['stem_import_usage_dir'],'/')).'/worksheet-corrections';
    }
    return is_string($dir) && $dir!=='' ? rtrim($dir,'/') : null;
}

// The deployed image has no git. A digest of the importer's own files tells
// which code produced a case.
function stemStudioCodeVersion(): string {
    static $version=null;
    if ($version!==null) return $version;
    $hash=hash_init('sha256');
    foreach ([...glob(__DIR__.'/stemstudio*.php'),...glob(__DIR__.'/worksheet*.php')] as $file) {
        hash_update($hash,basename($file)."\0".hash_file('sha256',$file)."\0");
    }
    return $version=substr(hash_final($hash),0,12);
}

function stemStudioCorrectionFolder(string $dir,string $name): string {
    if (!is_dir("$dir/$name") && !@mkdir("$dir/$name",0700,true) && !is_dir("$dir/$name")) {
        throw new RuntimeException('Correction log folder');
    }
    if (!is_file("$dir/.htaccess")) @file_put_contents("$dir/.htaccess","Require all denied\n");
    return "$dir/$name";
}

// Bytes the log holds now.
function stemStudioCorrectionBytes(string $dir): int {
    $total=0;
    foreach (['cases','pages','figures'] as $name) {
        foreach (glob("$dir/$name/*")?:[] as $file) $total+=(int)@filesize($file);
    }
    return $total;
}

function stemStudioCorrectionRoom(string $dir,int $adding,float $share=1.0): void {
    global $CFG;
    $limit=(int)($CFG['GEN']['stem_correction_log_max_bytes']??STEM_STUDIO_CORRECTION_MAX_BYTES);
    if (stemStudioCorrectionBytes($dir)+$adding>$share*$limit) throw new RuntimeException('Correction log is full');
}

function stemStudioCorrectionPut(string $path,string $bytes): void {
    $temp=$path.'.'.bin2hex(random_bytes(6)).'.tmp';
    if (@file_put_contents($temp,$bytes)!==strlen($bytes) || !@rename($temp,$path)) {
        @unlink($temp);
        throw new RuntimeException('Correction log write');
    }
}

// A file cut short can still open. Only a whole one can be replayed.
function stemStudioCorrectionWholeImage(string $bytes,string $mime): bool {
    $whole=match ($mime) {
        'image/png'=>str_contains(substr($bytes,-64),"IEND\xAE\x42\x60\x82"),
        'image/jpeg'=>($scan=strrpos($bytes,"\xFF\xDA"))!==false && strpos($bytes,"\xFF\xD9",$scan)!==false,
        'image/webp'=>strlen($bytes)>12 && strlen($bytes)>=8+unpack('V',substr($bytes,4,4))[1],
        default=>false,
    };
    return $whole && @imagecreatefromstring($bytes)!==false;
}

// Keep the one page a case needs. A PDF page stays a PDF, because the importer
// reads its text layer. Identical pages are stored once.
function stemStudioCorrectionPageFile(string $dir,string $path,int $page): array {
    $mime=stemStudioReviewMime($path);
    $folder=stemStudioCorrectionFolder($dir,'pages');
    if ($mime==='application/pdf') {
        $temp=$folder.'/split-'.bin2hex(random_bytes(8));
        try {
            stemStudioPdfProcess(['/usr/bin/pdfseparate','-f',(string)$page,'-l',(string)$page,$path,$temp.'-%d.pdf'],4096);
            $bytes=@file_get_contents("$temp-$page.pdf");
        } finally {
            foreach (glob($temp.'-*.pdf')?:[] as $file) @unlink($file);
        }
        if (!$bytes) throw new RuntimeException('Page not separated');
        $extension='pdf';
    } else {
        // An image is page 1 and nothing else.
        $bytes=(string)file_get_contents($path);
        if ($page!==1 || !stemStudioCorrectionWholeImage($bytes,$mime)) throw new RuntimeException('Page not usable');
        $extension=['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp'][$mime];
    }
    // pdfseparate stamps each copy, so identify the page by its source.
    $sha=hash('sha256',hash_file('sha256',$path)."\0".$page);
    $name="$sha.$extension";
    if (!is_file("$folder/$name")) {
        stemStudioCorrectionRoom($dir,strlen($bytes),0.8);
        stemStudioCorrectionPut("$folder/$name",$bytes);
    }
    return ['file'=>$name,'sha256'=>$sha,'replayable'=>true];
}

// Figures the server drew or cropped exist only on this server. Keep a copy, or
// the case cannot be checked anywhere else. Repository figures need none.
function stemStudioCorrectionFigures(string $dir,array $case,array $proposed=[]): void {
    $ids=[];
    array_walk_recursive($case,static function ($value) use (&$ids) {
        if (is_string($value) && preg_match('/^studio-[a-f0-9]{64}$/D',$value)) $ids[$value]=true;
    });
    foreach (array_slice(array_keys($ids),0,300) as $id) {
        try {
            $source=dirname(__DIR__)."/assessment/qimages/$id.png";
            if (!isset($proposed[$id]) && !is_file($source)) continue;
            $folder=stemStudioCorrectionFolder($dir,'figures');
            if (is_file("$folder/$id.png")) continue;
            $bytes=$proposed[$id]??(string)file_get_contents($source);
            stemStudioCorrectionRoom($dir,strlen($bytes),0.8);
            stemStudioCorrectionPut("$folder/$id.png",$bytes);
        } catch (Throwable $error) {
            error_log('MyOpenSTEM correction figure not kept: '.get_class($error));
        }
    }
}

// $page is null when the server never saw it, so the case cannot be replayed.
function stemStudioCorrectionSave(array $case,?string $path=null,int $page=0,array $figures=[]): ?string {
    try {
        $dir=stemStudioCorrectionDir();
        if ($dir===null) return null;
        // The microseconds keep the names in the order the cases were made.
        [$fraction,$second]=explode(' ',microtime());
        $id=gmdate('Ymd-His',(int)$second).'-'.sprintf('%05x',(int)((float)$fraction*1000000)).substr(bin2hex(random_bytes(6)),0,11);
        $case=['version'=>1,'id'=>$id,'created'=>time(),'codeVersion'=>stemStudioCodeVersion()]+$case;
        $case['page']??=['replayable'=>false];
        if ($path!==null) {
            try {
                $case['page']=stemStudioCorrectionPageFile($dir,$path,$page);
            } catch (Throwable $error) {
                error_log('MyOpenSTEM correction page not kept: '.get_class($error));
            }
        }
        stemStudioCorrectionFigures($dir,$case,$figures);
        $json=json_encode($case,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
        $folder=stemStudioCorrectionFolder($dir,'cases');
        stemStudioCorrectionRoom($dir,strlen($json));
        stemStudioCorrectionPut("$folder/$id.json",$json);
        return $id;
    } catch (Throwable $error) {
        error_log('MyOpenSTEM correction log failed: '.get_class($error));
        return null;
    }
}

// Only the teacher who made a case, on that assessment, can reach it. With no
// assessment, any of that teacher's: for publishing, which may contradict one.
function stemStudioCorrectionRead($id,int $uid,?int $aid): ?array {
    $dir=stemStudioCorrectionDir();
    if ($dir===null || !is_string($id) || !preg_match('/^[0-9]{8}-[0-9]{6}-[a-f0-9]{16}$/D',$id) ||
        !is_file("$dir/cases/$id.json")) return null;
    $case=json_decode((string)@file_get_contents("$dir/cases/$id.json"),true,64);
    return is_array($case) && ($case['user']??null)===$uid && ($aid===null || ($case['assessment']??null)===$aid) ?
        $case : null;
}

function stemStudioCorrectionWrite(array $case): bool {
    try {
        $json=json_encode($case,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
        stemStudioCorrectionPut(stemStudioCorrectionDir().'/cases/'.$case['id'].'.json',$json);
        return true;
    } catch (Throwable $error) {
        error_log('MyOpenSTEM correction log failed: '.get_class($error));
        return false;
    }
}

// The browser says only accepted or rejected. It cannot rewrite the case.
function stemStudioCorrectionDecide($id,int $uid,int $aid,bool $accepted): bool {
    $case=stemStudioCorrectionRead($id,$uid,$aid);
    if (!$case || ($case['kind']??null)!=='fix' || ($case['decision']??null)!==null) return false;
    $case['decision']=$accepted?'accepted':'rejected';
    $case['decidedAt']=time();
    return stemStudioCorrectionWrite($case);
}

// The other cards of the same page, so an export knows how many it holds.
function stemStudioCorrectionSiblings(array $questions,array $item): array {
    $rows=[];
    foreach ($questions as $q) {
        if (!empty($q['worksheetImport']) && ($q['sourcePage']??null)===($item['sourcePage']??null) &&
            ($q['sourceLabel']??null)===($item['sourceLabel']??null)) $rows[]=$q;
    }
    return $rows;
}

// Content a teacher can change. Review state, filing and notices are not edits.
function stemStudioCorrectionContent(array $item): string {
    $strip=static function (array $row) use (&$strip): array {
        foreach (['approved','verified','answerVerified','verification','answerSeal','answerCheck','sourceCheck',
            'sourceWarning','compileHold','librarySection','sourceLabel','sourceDetached'] as $key) unset($row[$key]);
        foreach (is_array($row['parts']??null) ? $row['parts'] : [] as $i=>$part) {
            if (is_array($part)) $row['parts'][$i]=$strip($part);
        }
        return $row;
    };
    $item=$strip($item);
    $sort=static function (&$value) use (&$sort) {
        if (!is_array($value)) {
            if (is_int($value)) $value=(float)$value;
            return;
        }
        if (!array_is_list($value)) ksort($value,SORT_STRING);
        foreach ($value as &$child) $sort($child);
    };
    $sort($item);
    return (string)json_encode($item,JSON_INVALID_UTF8_SUBSTITUTE|JSON_PARTIAL_OUTPUT_ON_ERROR,64);
}

function stemStudioCorrectionIdentity(array $item): ?string {
    if (empty($item['worksheetImport']) || !empty($item['sourceDetached']) || !is_int($item['sourcePage']??null) ||
        !is_string($item['sourceLabel']??null) || !is_string($item['title']??null) || trim($item['title'])==='') return null;
    return json_encode([trim($item['sourceLabel']),$item['sourcePage'],trim($item['title'])]);
}

// The batches this draft appended, read before publishing drops them.
function stemStudioCorrectionLinks(PDO $db,int $aid,int $uid): array {
    try {
        $draft=stemStudioLoad($db,$aid,$uid,'draft')['document'];
        return array_values(array_filter(array_column($draft['sourceLinks']??[],'batch'),'is_string'));
    } catch (Throwable $error) {
        error_log('MyOpenSTEM correction log failed: '.get_class($error));
        return [];
    }
}

// Manual edits, recorded when the draft is added. A card is compared with its
// imported original only when that is certain: this draft appended the latest
// import, and source file, page and title name one card on each side.
function stemStudioCorrectionMatches(array $imported,array $published,array $batches): array {
    $links=array_column($imported['sourceLinks']??[],'batch');
    if (!array_intersect($links,$batches)) return [];
    $index=static function (array $questions): array {
        $found=[];
        foreach ($questions as $i=>$q) {
            $id=is_array($q) ? stemStudioCorrectionIdentity($q) : null;
            if ($id!==null) $found[$id]=array_key_exists($id,$found) ? null : $i;
        }
        return $found;
    };
    $before=$index($imported['questions']??[]);
    $matches=[];
    foreach ($index($published) as $id=>$i) {
        $j=$before[$id]??null;
        if ($i===null || $j===null) continue;
        $old=$imported['questions'][$j];
        $new=$published[$i];
        // A shared title alone cannot tell two uploads of one file apart.
        similar_text((string)($old['prompt']??''),(string)($new['prompt']??''),$alike);
        $sameFigure=isset($old['diagram']['id']) && ($old['diagram']['id']===($new['diagram']['id']??null));
        if (!$sameFigure && $alike<50) continue;
        $matches[$i]=$old;
    }
    return $matches;
}

// Which card of a page this is, also on a copy made from an added question.
function stemStudioCorrectionPlace(array $item): ?string {
    unset($item['sourceDetached']);
    $item['worksheetImport']=true;
    return stemStudioCorrectionIdentity($item);
}

// Comparing wording costs the square of its length, so only the two ends of a
// long prompt are compared: a shared introduction still differs at the end.
function stemStudioCorrectionEnds(array $item): string {
    $prompt=(string)($item['prompt']??'');
    return strlen($prompt)>400 ? substr($prompt,0,200).substr($prompt,-200) : $prompt;
}

// Whether a published card is, or could be, a changed form of $item: the same
// title, or nearly the same wording or figure on the same source page.
function stemStudioCorrectionResembles(array $item,array $published): bool {
    $place=stemStudioCorrectionPlace($item);
    foreach ($published as $q) {
        if ($place!==null && stemStudioCorrectionPlace($q)===$place) return true;
        if (($q['sourcePage']??null)!==($item['sourcePage']??null) || ($q['sourceLabel']??null)!==($item['sourceLabel']??null)) continue;
        similar_text(stemStudioCorrectionEnds($item),stemStudioCorrectionEnds($q),$alike);
        if ($alike>=80 || isset($item['diagram']['id']) && $item['diagram']['id']===($q['diagram']['id']??null)) return true;
    }
    return false;
}

// The time publishing may spend going through the log, and again logging edits.
function stemStudioCorrectionSeconds(): float {
    global $CFG;
    return (float)($CFG['GEN']['stem_correction_log_seconds']??STEM_STUDIO_CORRECTION_SETTLE_SECONDS);
}

// Whether a card added elsewhere is the same question with another answer: same
// place, type and directions, and something else than the points differs.
function stemStudioCorrectionContradicts(array $after,array $published): bool {
    $place=stemStudioCorrectionPlace($after);
    if ($place===null) return false;
    $content=static function (array $item): string {
        unset($item['points']);
        foreach (is_array($item['parts']??null) ? $item['parts'] : [] as $i=>$part) unset($item['parts'][$i]['points']);
        return stemStudioCorrectionContent($item);
    };
    foreach ($published as $q) {
        if (stemStudioCorrectionPlace($q)===$place && ($q['type']??null)===($after['type']??null) &&
            trim((string)($q['prompt']??''))===trim((string)($after['prompt']??'')) && $content($q)!==$content($after)) return true;
    }
    return false;
}

// What became of this teacher's logged cases, now that the draft is added. A
// fix published as proposed is confirmed. A case whose card was since changed
// is superseded, so it is never taken as the right answer, and a fix edited by
// hand before it was added is logged as that correction. Returns the published
// positions already accounted for, and the corrections logged here.
function stemStudioCorrectionSettle(int $uid,int $aid,array $published): array {
    $dir=stemStudioCorrectionDir();
    $contents=array_map('stemStudioCorrectionContent',$published);
    $places=[];
    foreach ($published as $i=>$q) {
        $place=stemStudioCorrectionPlace($q);
        if ($place!==null) $places[$place]=array_key_exists($place,$places) ? null : $i;
    }
    $settled=$logged=[];
    // The cards are already added, so this must never run into the request's
    // time limit. A case not reached stays unconfirmed.
    $until=microtime(true)+stemStudioCorrectionSeconds();
    // Newest first: a card fixed twice is settled by its last fix.
    foreach (array_reverse(glob("$dir/cases/*.json")?:[]) as $path) {
        if (microtime(true)>=$until) break;
        $case=stemStudioCorrectionRead(basename($path,'.json'),$uid,null);
        $kind=$case['kind']??null;
        if (!$case || !in_array($kind,['fix','manual'],true) || isset($case['superseded']) || !is_array($case['after']??null) ||
            in_array($case['decision']??null,['rejected','unchanged'],true)) continue;
        // Elsewhere, only a case taken as right, of a card added here, is worth reading further.
        $elsewhere=($case['assessment']??null)!==$aid;
        if ($elsewhere) {
            $place=stemStudioCorrectionPlace($case['after']);
            if (($kind!=='manual' && !isset($case['published'])) || $place===null || !array_key_exists($place,$places)) continue;
        }
        try {
            $after=stemStudioNormalizeDraft(['title'=>'Fix','questions'=>[$case['after']]])['questions'][0];
        } catch (InvalidArgumentException $error) {
            continue;
        }
        // Another assessment's case settles nothing here. It is only no longer
        // taken as right once this one adds the same question answered otherwise.
        if ($elsewhere) {
            if (stemStudioCorrectionContradicts($after,$published)) {
                $case['superseded']=time();
                stemStudioCorrectionWrite($case);
            }
            continue;
        }
        $content=stemStudioCorrectionContent($after);
        $i=array_search($content,$contents,true);
        if ($i!==false) {
            if ($kind==='fix' && !isset($case['published']) && !isset($settled[$i])) {
                // Publication also proves acceptance if that message was lost.
                $case['decision']='accepted';
                $case['published']=time();
                stemStudioCorrectionWrite($case);
            }
            $settled[$i]=true;
            continue;
        }
        $before=is_array($case['before']??null) ? $case['before'] : [];
        // The card under the fix's title, or else under the title it had.
        $j=null;
        foreach ([$after,$before] as $card) {
            $place=stemStudioCorrectionPlace($card);
            if ($j===null && $place!==null) $j=$places[$place]??null;
        }
        if ($j===null && !stemStudioCorrectionResembles($after,$published)) continue;
        $case['superseded']=time();
        stemStudioCorrectionWrite($case);
        if ($j===null || isset($settled[$j]) || $kind!=='fix' || isset($case['published'])) continue;
        $settled[$j]=true;
        if (stemStudioCorrectionContent($published[$j])===stemStudioCorrectionContent($before)) continue;
        $id=stemStudioCorrectionSave(['kind'=>'manual','user'=>$uid,'course'=>$case['course']??null,'assessment'=>$aid,
            'note'=>'','before'=>$before,'after'=>$published[$j],'decision'=>'accepted','decidedAt'=>time(),
            'model'=>null,'sourcePage'=>$published[$j]['sourcePage']??null,'page'=>$case['page']??['replayable'=>false],
            'siblings'=>stemStudioCorrectionSiblings($published,$published[$j])]);
        if ($id!==null) $logged[]=['caseId'=>$id,'index'=>$j];
    }
    return [$settled,$logged];
}

function stemStudioCorrectionPublished(PDO $db,int $cid,int $aid,int $uid,array $draft,array $batches): array {
    $logged=[];
    try {
        if (stemStudioCorrectionDir()===null) return [];
        [$settled,$logged]=stemStudioCorrectionSettle($uid,$aid,$draft['questions']??[]);
        if (!$batches) return $logged;
        $job=stemStudioLoad($db,$aid,$uid,'lastImport')['document'];
        $imported=$job['draft']??null;
        if (!is_array($imported['questions']??null)) return $logged;
        // Compare like with like: the draft was normalized on its way in.
        $normalized=stemStudioNormalizeDraft($imported)['questions'];
        $imported['questions']=$normalized;
        // The cards are added: a full log must not hold the request.
        $until=microtime(true)+stemStudioCorrectionSeconds();
        foreach (stemStudioCorrectionMatches($imported,$draft['questions']??[],$batches) as $i=>$before) {
            if (microtime(true)>=$until) break;
            $after=$draft['questions'][$i];
            if (isset($settled[$i]) || stemStudioCorrectionContent($before)===stemStudioCorrectionContent($after)) continue;
            $id=stemStudioCorrectionSave(['kind'=>'manual','user'=>$uid,'course'=>$cid,'assessment'=>$aid,
                'note'=>'','before'=>$before,'after'=>$after,'decision'=>'accepted','decidedAt'=>time(),
                'model'=>null,'sourcePage'=>$after['sourcePage'],
                'siblings'=>stemStudioCorrectionSiblings($draft['questions'],$after)]);
            if ($id!==null) $logged[]=['caseId'=>$id,'index'=>$i];
        }
    } catch (Throwable $error) {
        error_log('MyOpenSTEM correction log failed: '.get_class($error));
    }
    return $logged;
}

// The browser still holds the file of a manual edit. Keep its page if it can.
function stemStudioCorrectionAttachPage($id,int $uid,int $aid,string $path): bool {
    try {
        $case=stemStudioCorrectionRead($id,$uid,$aid);
        if (!$case || ($case['kind']??null)!=='manual' || !empty($case['page']['replayable'])) return false;
        $case['page']=stemStudioCorrectionPageFile(stemStudioCorrectionDir(),$path,(int)$case['sourcePage']);
        return stemStudioCorrectionWrite($case);
    } catch (Throwable $error) {
        error_log('MyOpenSTEM correction page not kept: '.get_class($error));
        return false;
    }
}
