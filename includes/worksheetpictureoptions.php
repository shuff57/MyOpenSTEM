<?php
// Some pages have a question diagram and a separate strip of pictured
// choices. A description of the pictures can both lose the alternatives
// and give away the solution. Keep the actual pixels and printed letters.
// Image metadata locates a candidate only. A different reader must check
// the resulting card and all its options against the full original page.
final class StemStudioPictureOptions {
    public static function strip(string $xml,array $main): ?array {
        if (!stemStudioSourceRect($main) || substr_count($xml,'<page ')!==1 ||
            !preg_match('/^<page [^>]* height="(\d+)" width="(\d+)">/m',$xml,$size) ||
            min((int)$size[1],(int)$size[2])<100) return null;
        $candidate=null;
        $count=preg_match_all('/^<image top="([\d.]+)" left="([\d.]+)" width="([\d.]+)" height="([\d.]+)" src="data:image\//m',
            $xml,$images,PREG_SET_ORDER);
        if ($count<2 || $count>12 || $count!==substr_count($xml,'<image ')) return null;
        $parent=0;
        foreach ($images as $image) {
            foreach (array_slice($image,1) as $number)
                if (!is_numeric($number) || !is_finite((float)$number)) return null;
            [,$top,$left,$w,$h]=$image;
            if ($w<=0 || $h<=0 || $left+$w>$size[2]+1 || $top+$h>$size[1]+1) return null;
            $box=[(int)floor(1000*$left/$size[2]),(int)floor(1000*$top/$size[1]),
                (int)ceil(1000*($left+$w)/$size[2]),(int)ceil(1000*($top+$h)/$size[1])];
            // A separate image must contain the identified main figure.
            if (max(array_map(static fn($a,$b)=>abs($a-$b),$main,$box))<=45) {
                ++$parent;
                continue;
            }
            if ($box[1]<=$main[3]+10 || $w<2.5*$h || $w>9*$h ||
                $w<.32*$size[2] || $h<.04*$size[1] || $h>.22*$size[1]) continue;
            if ($candidate || !stemStudioSourceRect($box)) return null;
            $candidate=$box;
        }
        return $parent===1?$candidate:null;
    }

    public static function join(GdImage $scan,array $main,array $choices,bool $padNames=false): ?string {
        if (!stemStudioSourceRect($main) || !stemStudioSourceRect($choices) ||
            $main[3]>=$choices[1] || !($a=stemStudioTaskCropBounds($scan,$main)) ||
            !($b=stemStudioTaskCropBounds($scan,$choices))) return null;
        $width=max($a['width'],$b['width']);
        // Names can end just above the printed option numbers. Add room
        // below their descenders without picking up any of the number row.
        $height=$a['height']+16+$b['height']+($padNames?10:0);
        if ($width>1800 || $height>1800 || min($a['width'],$b['width'])<160 || $b['height']<50) return null;
        $out=imagecreatetruecolor($width,$height);
        imagefill($out,0,0,0xffffff);
        foreach ([$a,$b] as $i=>$part) {
            if (!imagecopy($out,$scan,intdiv($width-$part['width'],2),$i?($a['height']+16):0,
                $part['x'],$part['y'],$part['width'],$part['height'])) return null;
        }
        ob_start();
        imagepng($out);
        return ob_get_clean() ?: null;
    }

    // Limit to a lone, unmarked response. Never replace a redraw, a
    // response on the page itself, a multi-answer list or a work request.
    public static function prepare(array &$row,array &$q,GdImage $scan,string $pdf,int $page,bool $last,array $rows=[]): ?array {
        if (($row['kind']??null)!=='schematic' || ($row['settings']??null)!=='' || ($row['owner']??null)!==0 ||
            ($row['parts']??null)!==[] || !stemStudioSourceRect($row['box']??null) || empty($q['diagram']['id']) ||
            ($q['worksheetImport']??null)!==true || ($q['sourcePage']??null)!==$page ||
            !empty($q['approved']) || !empty($q['verified']) || !empty($q['answerVerified']) ||
            array_intersect_key($q,array_flip(['qid','answerSeal','answerCheck','sourceCheck','referenceKey','parts','figure'])) ||
            isset($q['diagram']['source']) || isset($q['diagram']['originalCrop']) ||
            !empty($q['sourceWarning']) || ($q['type']??null)!=='essay' ||
            ($q['responseLayout']['owner']??null)!==0 || ($q['responseLayout']['figureBox']??null)!==$row['box'] ||
            !is_array($row['responses']??null) ||
            !in_array($row['responses'][0]['kind']??null,['value','label'],true) ||
            ($row['responses'][0]['box']??null)!==[] || count($row['responses'])!==1 ||
            ($q['responseLayout']['fields']??null)!==$row['responses'] ||
            !is_string($row['prompt']??null) || !is_string($row['directions']??null) || !is_string($q['prompt']??null) ||
            stemStudioRequestsWork($q['prompt']) ||
            preg_match('/\b(?:explain|justify|more than one|all that|which (?:two|three)|both|either)\b/iu',$q['prompt'])) return null;
        if ($rows && preg_match('/\R\(1\) \pL/u',$row['prompt'])) {
            require_once __DIR__.'/worksheetnamedpictures.php';
            $regions=StemStudioNamedPictures::regions($row,$q,$scan,$pdf,$page,$rows);
            if (!$regions) return null;
            [$main,$strip]=$regions;
            $png=self::join($scan,$main,$strip,true);
            if (!$png || !($id=stemStudioSaveImage($png))) return null;
            $q['diagram']['id']=$id;
            $row['box']=$q['responseLayout']['figureBox']=$main;
            return $strip;
        }
        if ($q['prompt']!==trim($row['directions']."\n".$row['prompt']) ||
            !preg_match('/^(.+\?)\RA\) ([^\r\n]+)\RB\) ([^\r\n]+)\RC\) ([^\r\n]+)\RD\) ([^\r\n]+)$/usD',
                trim($row['prompt']),$match)) return null;
        $options=array_slice($match,2);
        $strip=null;
        if ($options===['A','B','C','D'] && preg_match('/\bpoints? A, B, C, and D\b/iu',$match[1]) &&
            preg_match('/\b(?:at )?which position\b/iu',$match[1])) {
            $task=_('Enter the letter of the position (A, B, C, or D).');
        } else {
            if (!$last || !is_executable('/usr/bin/pdftohtml') ||
                !preg_match('/\bwhich diagram (?:best )?(?:represents|shows)\b/iu',$match[1]) ||
                count(array_unique($options))!==4 ||
                count(preg_grep('/\b(?:shaded|unshaded|shading|crescent|circle|disc|disk)\b/iu',$options))!==4)
                return null;
            try {
                $xml=stemStudioPdfProcess(['/usr/bin/pdftohtml','-xml','-dataurls','-stdout','-f',(string)$page,
                    '-l',(string)$page,'-q','-zoom','1','-nomerge','-noroundcoord',$pdf],2400000);
            } catch (RuntimeException|InvalidArgumentException $e) {
                return null;
            }
            $strip=self::strip($xml,$row['box']);
            if (!$strip || !($png=self::join($scan,$row['box'],$strip)) || !($id=stemStudioSaveImage($png))) return null;
            $q['diagram']['id']=$id;
            $task=_('Enter the letter of the matching diagram (A, B, C, or D).');
        }
        $row['prompt']=$match[1]."\n".$task;
        $q['prompt']=trim($row['directions']."\n".$row['prompt']);
        $q['responseLayout']['fields'][0]['kind']=$row['responses'][0]['kind']='label';
        return $strip;
    }
}
