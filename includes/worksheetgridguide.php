<?php
// Evidence for questions about a grid. These checks only admit a card to a
// blind solve + comparison against the page. They cannot sign a response.
final class StemStudioGridGuide {
    // A large question can be split at the written-part limit. A
    // lost-field warning on either half is meaningful until the original
    // inventory, page auditor, repaired fields and numbering ALL agree.
    public static function split(array $cards,array $source): ?array {
        if (count($cards)!==2 || count($source['fields'])<14 || count($source['fields'])>18 ||
            count($source['fields'])!==count($source['parts'])) return null;
        [$first,$second]=array_values($cards);
        if (count($first['parts']??[])!==12 || count($second['parts']??[])!==count($source['fields'])-12 ||
            ($first['prompt']??null)!==($second['prompt']??null) ||
            !preg_match('/\b(?:animal|plant|eukaryotic|prokaryotic) cell with (\d+) numbered structures\b/iu',
                $first['prompt']??'',$m) || $m[1]<=12 || $m[1]>count($source['fields'])) return null;
        $result=[];
        $used=0;
        foreach ($cards as $i=>$card) {
            if (($card['type']??null)!=='multipart' || ($card['title']??null)!==$source['title'] ||
                ($card['worksheetImport']??null)!==true || !empty($card['verified']) || !empty($card['approved']) ||
                !empty($card['answerVerified']) || isset($card['diagram']['source']) ||
                array_intersect(array_keys($card),['qid','answerSeal','answerCheck','sourceCheck','responseLayout']) ||
                !is_string($card['sourceWarning']??null) || !str_contains($card['sourceWarning'],stemStudioHeldCardNotice()) ||
                preg_match('/\b(?:table|row|column|grid|chart)s?\b|\|/iu',
                    $card['prompt']."\n".implode("\n",array_column($card['parts'],'prompt')))) return null;
            $q=json_decode(json_encode($card,JSON_THROW_ON_ERROR),true,80,JSON_THROW_ON_ERROR);
            $fields=[];
            foreach ($q['parts'] as $k=>$p) {
                $field=$source['fields'][$used];
                $task=$source['parts'][$used];
                $j=++$used;
                if (($p['type']??null)!=='essay' || isset($p['pin']) || !is_string($p['prompt']??null) ||
                    !is_string($task) || !is_array($field)) return null;
                if ($j<=$m[1]) {
                    if (!preg_match('/^Structure '.$j.'$/iD',$task) ||
                        !preg_match('/^Cell diagram, (?:name of )?structure '.$j.': _+$/iD',$p['prompt']) ||
                        ($field['kind']??null)!=='label' || !stemStudioSourceRect($field['box']??null)) return null;
                    // Keep both phrasings on the same endpoint and limited-label checks.
                    $q['parts'][$k]['prompt']='Cell diagram, name of structure '.$j.': ___';
                } else {
                    $letter=chr(96+$j-(int)$m[1]);
                    if (!in_array($field['kind']??null,['written','value'],true) || ($field['box']??null)!==[] ||
                        !str_starts_with($p['prompt'],'('.$letter.') ') || !str_starts_with($task,'('.$letter.') ')) return null;
                }
                $fields[]=['kind'=>$field['kind'],'box'=>$field['box']];
            }
            $q['diagram']['id']=$source['large'];
            $q['responseLayout']=['owner'=>0,'fields'=>$fields,'figureBox'=>$source['box'],'cropId'=>$source['large']];
            $q['sourceWarning']=trim(str_replace([stemStudioGridNotice(),stemStudioLostFieldNotice(),stemStudioHeldCardNotice()],
                '',$q['sourceWarning']));
            if (!stemStudioResponseSpaces($q)) return null;
            $result[$i]=$q;
        }
        $whole=$first;
        $whole['parts']=array_merge($first['parts'],$second['parts']);
        $whole['responseLayout']=['owner'=>0,'fields'=>$source['fields'],'figureBox'=>$source['box']];
        return count(stemStudioResponseSpaces($whole)??[])===(int)$m[1]?$result:null;
    }

    // A second reading can exchange two names while creating the blanks.
    // Only resolve a reciprocal exchange of two distinct existing names.
    // Both endpoints must independently support the same ordering. The
    // original page audit still checks the whole proposed pair afterwards.
    public static function labelChanges(array $group,array $read,string $key): ?array {
        $names=$positions=[];
        foreach ($group as $i=>$fields) foreach ($fields as $j=>$field) {
            if (!preg_match('/^Cell diagram, name of structure (\d+): _+$/D',$field['task'],$m)) continue;
            $n=(int)$m[1];
            if ($n!==count($names)+1 || $field['format']!=='essay') return null;
            $positions[$n]=[$i,$j];
            $names[$n]=$field['answer'];
        }
        if (count($names)<=12) return null;
        // The lettered follow-ups have their own fields. Never use them
        // as names, or shift later labels across a gap in the numbering.
        $list=preg_split('/\R\h*\(a\)\h+/iu',$key,2)[0];
        $original=stemStudioDrawingLabelAnswers([['referenceKey'=>$list]],array_keys($names));
        if (!$original || count($original)!==count($names)) return null;
        $normal=static fn(string $s)=>mb_strtolower(trim($s," \t."));
        $primary=static fn(string $s)=>preg_replace('/\h+\([^()]+\)$/uD','',$normal($s));
        $before=array_map($primary,$original);
        $after=array_map($primary,$names);
        $different=array_keys(array_diff_assoc($before,$after));
        if (!$different) return [];
        if (count($different)!==2) return null;
        [$a,$b]=$different;
        if ($original[$a]!==$names[$b] || $original[$b]!==$names[$a]) return null;
        // Each spelling must identify just one position. A parenthesized
        // alternate on a moved label must appear in both existing guides.
        $owner=[];
        foreach ($original as $n=>$answer) {
            $spellings=[$before[$n],$normal($answer)];
            if (preg_match('/\h+\(([\pL -]+)\)$/uD',$answer,$alias)) $spellings[]=$normal($alias[1]);
            foreach ($spellings as $spelling) {
                if ($spelling==='' || (isset($owner[$spelling]) && $owner[$spelling]!==$n)) return null;
                $owner[$spelling]=$n;
            }
        }
        $changes=[];
        foreach ($different as $n) {
            [$i,$j]=$positions[$n];
            $reader=$read[$i]['fields'][$j]??null;
            if (($reader['status']??null)!=='definite' || !is_string($reader['answer']??null) ||
                !is_string($reader['basis']??null) || !preg_match('/^(?:Leader|Line|Pointer) '.$n.'\b/iu',$reader['basis']) ||
                !StemStudioGuideProposals::safeWork($reader['basis']) ||
                ($owner[$normal($reader['answer'])]??null)!==$n) return null;
            $changes[$i][$j]=$original[$n];
        }
        return $changes;
    }

    // Rebuild the complete editable drawing, including positions. A
    // matching set of labels in a different order is not evidence.
    public static function derived(array $q): bool {
        if (($q['type']??null)!=='multipart' || !is_string($q['prompt']??null) ||
            ($q['diagram']['source']??null)!=='geometry-diagram' || !stemStudioResponseCropId($q) ||
            !in_array(count($q['parts']??[]),[2,6],true) || stemStudioResponseSpaces($q)!==[]) return false;
        require_once __DIR__.'/worksheetdrawing.php';
        $spec=stemStudioTableDrawing($q['prompt'],$rows);
        if (!$spec || $spec['params']!==($q['diagram']['params']??null)) return false;
        $kinds=array_column($q['responseLayout']['fields']??[],'kind');
        if ($kinds===['label','label','value','value','label','value']) return self::sequences($q,$rows);
        if (count($q['parts'])!==2) return false;
        if ($kinds===['label','label']) return self::density($q,$rows);
        if ($kinds===['label','written']) return self::surface($q,$rows);
        return false;
    }

    // "Which row is linear?" is a calculation, not a cell lookup.
    // Check every printed pair, the reduced ratio, both equations and
    // the zero, even when re-opening a guide with a valid signature.
    private static function sequences(array $q,array $rows): bool {
        if (count($rows)!==3 || ($rows[0][0]??null)!=='x' || count($rows[0])<4 ||
            count($q['parts'])!==6 || !stemStudioWrittenGuide($q)) return false;
        foreach (array_slice($rows[0],1) as $i=>$x) if ($x!==(string)$i) return false;
        $rules=[];
        foreach (array_slice($rows,1) as $row) {
            $name=array_shift($row);
            if (!preg_match('/^[A-Z]$/D',$name) || $name==='X' || isset($rules[$name])) return false;
            foreach ($row as $v) if (!preg_match('/^[1-9]\d{0,5}$/D',$v)) return false;
            [$a,$b]=array_map('intval',$row);
            if ($a===$b) return false;
            $linear=$geometric=true;
            foreach ($row as $i=>$value) {
                if ((int)$value!==$a+$i*($b-$a)) $linear=false;
                if ($i && (int)$value*$a!==(int)$row[$i-1]*$b) $geometric=false;
            }
            if ($linear && $a>$b && $a%($a-$b)===0) {
                $line=$name;
                $drop=$a-$b;
                $zero=intdiv($a,$drop);
                $rules[$name]=$a.'-'.$drop.'x';
                $substitution=$a.'-'.$drop.'('.$zero.')=0';
            } elseif ($geometric) {
                $curve=$name;
                $gcd=stemStudioGcd($a,$b);
                $ratio=intdiv($b,$gcd).($gcd===$a?'':'/'.intdiv($a,$gcd));
                $rules[$name]=$a.'('.$ratio.')^x';
            } else return false;
        }
        if (!isset($line,$curve)) return false;
        $prompts=array_column($q['parts'],'prompt');
        $keys=array_column($q['parts'],'referenceKey');
        if (count($prompts)!==6 || count($keys)!==6 ||
            !preg_match('/^Which (?:table|row) is linear\?$/iD',$prompts[0]) ||
            !preg_match('/^Which (?:table|row) is exponential\?$/iD',$prompts[1]) ||
            !preg_match('/^Which (?:one )?reaches (?:zero|0)\?$/iD',$prompts[4]) ||
            !preg_match('/^At what value of x does it reach (?:zero|0)\?$/iD',$prompts[5])) return false;
        $normalize=static fn($s)=>str_replace(['−',' '],['-',''],trim($s," ."));
        foreach ([[$line,'differences','-'.$drop],[$curve,'ratios',$ratio]] as $i=>[$label,$kind,$step]) {
            $key=$normalize($keys[$i]);
            $steps=implode(',',array_fill(0,count($rows[0])-2,$step));
            if ($key!==$label && $key!==$label.';successive'.$kind.'are'.$steps) return false;
        }
        foreach ([2,3] as $i) {
            if (!preg_match('/^Write a rule for ([A-Z])\.$/D',$prompts[$i],$m) ||
                !isset($rules[$m[1]]) || $normalize($keys[$i])!==$m[1].'(x)='.$rules[$m[1]]) return false;
            unset($rules[$m[1]]);
        }
        return in_array($normalize($keys[4]),[$line,$line.'reaches0;'.$curve.'neverreaches0'],true) &&
            in_array($normalize($keys[5]),[(string)$zero,'x='.$zero,'x='.$zero.',since'.$substitution],true);
    }

    // Compare full ranges, not midpoints or the order of the columns.
    private static function density(array $q,array $rows): bool {
        if (count($rows)!==2 || count($rows[0])<3 || strcasecmp($rows[0][0],'Layer')!==0 ||
            !preg_match('~^Density\h*\((?:g/cm[³3]|kg/m[³3])\)$~iuD',$rows[1][0]) ||
            array_column($q['parts'],'type')!==['string','string']) return false;
        $ranges=[];
        foreach (array_slice($rows[0],1) as $i=>$name) {
            $name=mb_strtolower($name);
            if (!preg_match('/^\pL+(?:[ -]\pL+){0,3}$/uD',$name) || isset($ranges[$name]) ||
                !preg_match('/^(\d{1,6}(?:\.\d{1,6})?)\h*[–−-]\h*(\d{1,6}(?:\.\d{1,6})?)$/uD',$rows[1][$i+1],$m) ||
                $m[1]<=0 || $m[1]>$m[2]) return false;
            $ranges[$name]=[(float)$m[1],(float)$m[2]];
        }
        $asked=[];
        foreach ($q['parts'] as $p) {
            if (!preg_match('/^(?:The |Which (?:layer )?is the )?(densest|most dense|least dense)\b[^?_\n]*[?_]+$/iuD',
                trim($p['prompt']??''),$m) || preg_match('/\b(?:not|except|other than)\b/iu',$p['prompt'])) return false;
            $largest=strtolower($m[1])!=='least dense';
            $name=mb_strtolower($p['blankanswer']??'');
            if (isset($asked[(int)$largest]) || !isset($ranges[$name])) return false;
            $asked[(int)$largest]=true;
            foreach ($ranges as $other=>[$low,$high])
                if ($other!==$name && ($largest?$ranges[$name][0]<=$high:$ranges[$name][1]>=$low)) return false;
            foreach (['blankalt1','blankalt2'] as $k)
                if (($p[$k]??'')!=='' && !in_array(mb_strtolower($p[$k]),['the '.$name,$name.' layer'],true)) return false;
        }
        return count($asked)===2;
    }

    // For cubes, prove the units, every derived value and a unique extremum.
    private static function surface(array $q,array $rows): bool {
        if (count($rows)<3 || count($rows[0])!==4 || strcasecmp($rows[0][0],'Cell')!==0 ||
            !preg_match('/\bcube[- ]shaped cells?\b|\bcubic cells?\b/iu',$q['prompt']) ||
            !preg_match('/^Side(?: length)? \(([µμnu]?m|cm|mm)\)$/iuD',$rows[0][1],$units) ||
            !in_array(strtolower($rows[0][2]),['area ('.$units[1].'²)','surface area ('.$units[1].'²)'],true) ||
            strtolower($rows[0][3])!=='volume ('.$units[1].'³)' ||
            array_column($q['parts'],'type')!==['string','essay']) return false;
        $p=$q['parts'][0];
        if (!preg_match('/^Which cell has the (greatest|highest|largest|smallest|lowest) surface[ -]area[ -]to[ -]volume ratio\?\h*_*\z/iu',
            trim($p['prompt'])) || !empty($p['blankalt1']) || !empty($p['blankalt2'])) return false;
        $ratios=[];
        foreach (array_slice($rows,1) as [$id,$side,$area,$volume]) {
            $id=strtoupper($id);
            if (!preg_match('/^[A-Z]$/D',$id) || isset($ratios[$id]) ||
                !preg_match('/^[1-9]\d{0,3}$/D',$side) || (string)(6*$side*$side)!==$area ||
                (string)($side*$side*$side)!==$volume) return false;
            $ratios[$id]=$area/$volume;
        }
        $wanted=preg_match('/\b(?:smallest|lowest)\b/i',$p['prompt'])?min($ratios):max($ratios);
        return array_keys($ratios,$wanted,true)===[strtoupper($p['blankanswer']??'')];
    }

    // A wire worksheet can ask for the same measurement both in a table
    // and under a drawing in two units. Prove all rows, including repeated
    // answers. Leave significant-figure choices to the teacher.
    public static function wire(array $q): ?array {
        if (!isset($q['diagram']['id']) || isset($q['responseLayout']) || isset($q['diagram']['source']) ||
            count($q['parts'])<5 || count($q['parts'])>12 ||
            array_diff(array_column($q['parts'],'type'),['essay']) ||
            !preg_match('/\blong straight wire carries (\d{1,3}) A (?:out of|into) the page\b.*?'.
                '\bmagnetic field B at point P, (\d{1,3}) cm from the wire\b.*?\bcomplete the table\b/isu',$q['prompt'],$m) ||
            !preg_match('/[μµ]₀\h*=\h*4π\h*×\h*10⁻⁷\h*T[ ·]m\/A/u',$q['prompt']) ||
            !$m[1] || !$m[2]) return null;
        $current=(int)$m[1];
        $point=(int)$m[2];
        $n=count($q['parts'])-3;
        $seen=[];
        foreach (array_slice($q['parts'],0,$n) as $part) {
            if (!preg_match('/^Table, row r = (\d{1,3}) cm: B = _+ [µμ]T$/uD',$part['prompt'],$row) ||
                !($r=(int)$row[1]) || isset($seen[$r]) || 20*$current%$r!==0 ||
                (string)intdiv(20*$current,$r)!==($part['referenceKey']??null)) return null;
            $seen[$r]=$part['referenceKey'];
        }
        if (!isset($seen[$point])) return null;
        $micro=$seen[$point];
        $tesla=$q['parts'][$n]['referenceKey']??'';
        if (!preg_match('/\bField at P _+ T$/iD',$q['parts'][$n]['prompt']) ||
            !preg_match('/^(\d(?:\.\d{1,4})?) × 10⁻([¹²³⁴⁵⁶])$/uD',$tesla,$s) ||
            abs((float)$s[1]*10**(5-mb_strpos('¹²³⁴⁵⁶',$s[2]))-$micro)>1e-8 ||
            !preg_match('/\bmicroteslas: Field at P _+ [µμ]T$/iuD',$q['parts'][$n+1]['prompt']) ||
            $q['parts'][$n+1]['referenceKey']!==$micro ||
            !str_contains($q['parts'][$n+2]['prompt'],'point P, '.$point.' cm from the wire') ||
            $q['parts'][$n+2]['referenceKey']!==$micro.' µT ('.$tesla.' T)') return null;
        $q['parts'][$n+2]['referenceKey'].="\n".sprintf(
            _('Use B = μ₀I/(2πr) with r in metres. In microteslas this gives 20 × %d divided by the distance in centimetres. Allow equivalent units and consistent rounding.'),$current);
        return $q;
    }

    public static function layers(array $q): bool {
        if (isset($q['diagram']['source']) || !isset($q['diagram']['id']) ||
            !preg_match('/\b(?:cutaway|cross[ -]section)\b.*\blayers\b.*\bnumbered layer in the table\b/isu',$q['prompt']) ||
            ($q['responseLayout']['owner']??null)!==0 || !($positions=stemStudioResponseSpaces($q)) ||
            count($positions)<3 || count($q['parts'])!==count($positions)+2) return false;
        $names=[];
        $bottom=-1;
        foreach ($positions as $j=>$box) {
            $p=$q['parts'][$j-1];
            if ($j!==count($names)+1 || ($p['type']??null)!=='string' ||
                !preg_match('/^(?:\(a\) )?Layer '.$j.' _+$/iD',$p['prompt']) ||
                $box[1]<$bottom || $box[0]!==$positions[1][0] || $box[2]!==$positions[1][2]) return false;
            $bottom=$box[3];
            $names[]=mb_strtolower($p['blankanswer']??'');
        }
        [$liquid,$depth]=array_slice($q['parts'],-2);
        return !in_array('',$names,true) && count(array_unique($names))===count($names) &&
            $liquid['type']==='string' && preg_match('/\bwhich layer is liquid\b/i',$liquid['prompt']) &&
            in_array(mb_strtolower($liquid['blankanswer']??''),$names,true) && $depth['type']==='essay' &&
            preg_match('/\bhow thick is (?:the )?([\pL -]+)\?/iu',$depth['prompt'],$m) &&
            in_array(mb_strtolower($m[1]),$names,true);
    }
}
