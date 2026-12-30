<?php
// Turn a bounded transcription of *printed marks* into editable figure
// data. The independent page reader still sees both renderings. Response
// boxes on the original picture must never move onto a different image.
final class StemStudioPlotData {
    private static function label($value,int $length=80): bool {
        return is_string($value) && trim($value)===$value && mb_strlen($value)<=$length &&
            !preg_match('/[^\pL\pM\pN ().,%°\x27’\-\/]/u',$value);
    }

    public static function figure(array $s,array $q): ?array {
        $layout=$q['responseLayout']??null;
        if (!self::label($s['title']??null) || empty($q['worksheetImport']) ||
            !is_string($q['prompt']??null) || ($layout['owner']??null)!==0 ||
            !is_array($layout['fields']??null) || !$layout['fields'] ||
            preg_match('/\b(?:draw|sketch|construct|complete|recreate|missing|blank|add (?:a |the )?dot)\b/iu',$q['prompt']))
            return null;
        foreach ($layout['fields'] as $field)
            if (($field['box']??null)!==[] || ($field['kind']??null)==='drawing') return null;
        return match ($s['chart']??null) {
            'leaves'=>self::leaves($s),
            'dots'=>self::dots($s),
            default=>null
        };
    }

    // Recompute an individual statistic from the same visible marks
    // the page reader checked. The parent's directions must apply to
    // the entire, unmodified group. A modified list, different units,
    // a tie or an unclear choice of side still requires a teacher.
    public static function rounding(array $q,int $index,string $answer): ?int {
        if (!isset($q['diagram']['source']) || !is_string($q['parts'][$index]['prompt']??null) ||
            !preg_match('/\bto one decimal place[.?]?$/iuD',trim($q['parts'][$index]['prompt'])) ||
            !preg_match('/^-?(?:0|[1-9]\d*)\.\d$/D',$answer)) return null;
        $q['parts'][$index]['type']='number';
        $q['parts'][$index]['number']=$answer;
        return self::matches($q,$index,$unit) && $unit===''?1:null;
    }

    public static function matches(array $q,int $index,?string &$requestedUnit=null): bool {
        $requestedUnit=null;
        $part=$q['parts'][$index]??null;
        $d=$q['diagram']??null;
        $p=$d['params']??null;
        $key=match ($part['type']??null) {
            'number'=>$part['number']??null,'essay'=>$part['referenceKey']??null,default=>null
        };
        if (!is_string($key) || !is_string($part['prompt']??null) || !is_string($q['prompt']??null) ||
            !empty($q['variants']) || !empty($part['variants']) || !empty($part['parts']) ||
            !stemStudioPageConfirmed($q) || !stemStudioAuditedValue($q,$index) ||
            ($q['responseLayout']['owner']??null)!==0 || ($q['responseLayout']['fields'][$index]['box']??null)!==[] ||
            empty($d['originalCrop']['id']) || !is_array($p) || ($p['show_answers']??null)!==true) return false;
        require_once __DIR__.'/worksheetstatistics.php';
        $shared=stemStudioPlainProblem($q['prompt']);
        $rain=preg_match('/\bthe plot shows the rainfall from ([1-9]\d?) storms\.$/iD',$shared,$storms);
        if ($rain) $shared=preg_replace('/ from [1-9]\d? storms\.$/iD','.',$shared);
        $noun='[\pL ’\x27-]{2,64}';
        if (!preg_match('/^(?:(?:stem-and-leaf|dot) plots? )?(?:directions?: )?'.
            '(?:(?:read each key before using a plot\. answer all questions|use the (?:dot )?plots? to answer each question)\. )?'.
            '(?:the (?:back-to-back |dot )?plot shows '.$noun.'|a class recorded the number of '.$noun.'|'.
            $noun.' (?:were measured|were recorded)(?: after one (?:day|week|month))?)\.$/iuD',$shared) ||
            preg_match('/\b(?:except|exclude\w*|only|omit\w*|discard\w*|remov\w*|without|instead|least|most|'.
                'over|under|above|below|outliers?|round\w*|convert\w*|additional|new|ignore\w*|if|not|each dot)\b/iu',$shared))
            return false;
        $text=preg_replace('/^\h*(?:\([a-z]\)|[a-z][.)])\h+/iu','',$part['prompt']);
        $group='';
        $data=$p['data']??null;
        if (($d['source']??null)==='stem-and-leaf') {
            if (($p['key']??null)!==true || ($p['key_blank']??null)!==false || ($p['boxes']??null)!==false ||
                ($p['split']??null)!=='One row per stem' || !in_array($p['leaf_unit']??null,['1','0.1','0.01'],true))
                return false;
            $unit=$p['key_unit']??null;
            if (($p['plot']??null)==='Back-to-back') {
                $a=$p['name1']??null;
                $b=$p['name2']??null;
                if (!self::label($a,24) || !self::label($b,24) || !$a || !$b || mb_strtolower($a)===mb_strtolower($b))
                    return false;
                $both='';
                if (preg_match('/^(\pL+) (?:\d+|[A-Z])$/uD',$a,$name) &&
                    preg_match('/^'.preg_quote($name[1],'/').' (?:\d+|[A-Z])$/uD',$b))
                    $both='(?:each '.preg_quote($name[1],'/').': )?';
                $group=' (?:of|for) '.$both.'('.preg_quote($a,'/').'|'.preg_quote($b,'/').')';
            } elseif (($p['plot']??null)!=='One data set' || !empty($p['data2'])) return false;
        } elseif (($d['source']??null)==='dot-plot') {
            if (($p['data_form']??null)!=='List of values' || ($p['group']??null)!==0 ||
                ($p['mark_shape']??null)!=='Dots' || ($p['x_title_mode']??null)!=='Text' ||
                !is_string($p['x_title']??null) ||
                !preg_match('/^(?:Number of [\pL ]+|[\pL ]+ \(('.STEM_STUDIO_OBSERVATION_UNIT.')\))$/uD',$p['x_title'],$m))
                return false;
            $unit=$m[1]??'';
            $group=preg_match('/^Growth \(/i',$p['x_title'])?'(?: of the growth)?':'';
        } else return false;
        if ($rain && (($p['plot']??null)!=='One data set' || !$unit)) return false;
        if (!is_string($unit) || !stemStudioObservationUnits($unit) ||
            !preg_match('/^'.STEM_STUDIO_MEASURE_VERB.' (?:the )?'.
                ($rain?'(mean|median|mode|range|largest|smallest) rainfall':'(mean|median|mode|range)(?: score)?').$group.
                '(?<tenth>,? to one decimal place)?[.?]?$/iuD',trim($text),$m)) return false;
        if (isset($b) && mb_strtolower($m[2])===mb_strtolower($b)) $data=$p['data2']??null;
        if (!is_string($data) || !preg_match('/^-?\d{1,5}(?:\.\d{1,3})?(?:, -?\d{1,5}(?:\.\d{1,3})?){1,99}$/D',$data) ||
            !($list=stemStudioObservations($data))) return false;
        if ($rain && count($list['values'])!==(int)$storms[1]) return false;
        $kind=strtolower($m[1]);
        if (in_array($kind,['largest','smallest'],true)) {
            if (!empty($m['tenth'])) return false;
            $value=$kind==='largest'?max($list['values']):min($list['values']);
            $result=stemStudioExactDecimal($value.'e-'.$list['places']);
        } else $result=stemStudioMeasureResult($kind,$list['values'],$list['places'],empty($m['tenth'])?null:1);
        if ($result===null || str_contains($result,'/')) return false;
        $facts=['measure'=>$kind,'unit'=>$unit,'requested result'=>$result];
        $answer=stemStudioStatisticAmount($key,$facts);
        if ($answer===null || stemStudioStatisticConflict($part,$key,$facts)) return false;
        [$value,$divisor,$symbol]=stemStudioFieldScalar($answer);
        if ($value!==$result || $divisor!==1 || ($symbol!=='' && $symbol!==$unit)) return false;
        $requestedUnit=$unit;
        return true;
    }

    private static function leaves(array $s): ?array {
        $unit=$s['unit']??null;
        $names=$s['sideNames']??null;
        $rows=$s['rows']??null;
        $key=$s['key']??null;
        if (count($s)!==7 || !in_array($unit,['1','0.1','0.01'],true) ||
            !is_array($rows) || !array_is_list($rows) || count($rows)<2 || count($rows)>20 ||
            !is_array($names) || !array_is_list($names) || !in_array(count($names),[0,2],true) ||
            !is_array($key) || !array_is_list($key) || count($key)!==max(1,count($names)) ||
            !self::label($s['suffix']??null,12)) return null;
        if ($names && (!self::label($names[0],24) || !self::label($names[1],24) ||
            !$names[0] || !$names[1] || mb_strtolower($names[0])===mb_strtolower($names[1]))) return null;
        $values=[[],[]];
        $places=$unit==='1'?0:strlen($unit)-2;
        $last=null;
        foreach ($rows as $row) {
            if (!is_array($row) || array_keys($row)!==[0,1,2] || !is_int($row[0]) || $row[0]<0 ||
                $row[0]>99 || ($last!==null && $row[0]!==$last+1) || (!$names && $row[1]!=='')) return null;
            $last=$row[0];
            foreach ([$row[1],$row[2]] as $side=>$digits) {
                if (!is_string($digits) || !preg_match('/^[0-9]{0,24}$/D',$digits)) return null;
                $leaves=str_split($digits);
                if (!$side) $leaves=array_reverse($leaves);
                $previous=-1;
                foreach ($leaves as $leaf) {
                    if ($previous>(int)$leaf) return null;
                    $previous=(int)$leaf;
                    $values[$side][]=number_format(($last*10+$previous)/10**$places,$places,'.','');
                }
            }
        }
        if (!$names) array_shift($values);
        foreach ($values as $i=>$list) {
            if (count($list)<2 || count($list)>100 || !is_string($key[$i]) ||
                !in_array($key[$i],$list,true)) return null;
        }
        if ($names && intdiv((int)round((float)$key[0]*10**$places),10)!==
            intdiv((int)round((float)$key[1]*10**$places),10)) return null;
        return ['id'=>'stem-and-leaf','params'=>['plot'=>$names?'Back-to-back':'One data set',
            'title'=>$s['title'],'leaf_unit'=>$unit,'order'=>true,'split'=>'One row per stem',
            'data'=>implode(', ',$values[0]),'headings'=>!$names,'boxes'=>false,'cut'=>'Round',
            'first_stem'=>(string)$rows[0][0],'last_stem'=>(string)$last,'key'=>true,
            'key_value'=>implode(', ',$key),'key_unit'=>$s['suffix'],'key_blank'=>false,'key_word'=>'means',
            'title_blank'=>false,'label_size'=>'Medium','show_answers'=>true]+
            ($names?['name1'=>$names[0],'name2'=>$names[1],'data2'=>implode(', ',$values[1])]:[])];
    }

    private static function dots(array $s): ?array {
        if (count($s)!==7 || !is_bool($s['colour']??null) || !self::label($s['axis']??null,50) ||
            !is_array($counts=$s['counts']??null) || !array_is_list($counts) ||
            count($counts)<3 || count($counts)>40) return null;
        foreach (['first','step'] as $k) {
            $number=$s[$k]??null;
            if ((!is_int($number) && !is_float($number)) || !is_finite($number) ||
                abs($number)>1000 || round($number,3)!=$number) return null;
        }
        if ($s['step']<0.001 || ($end=round($s['first']+$s['step']*(count($counts)-1),3))>10000) return null;
        $data=[];
        foreach ($counts as $i=>$count) {
            if (!is_int($count) || $count<0 || $count>20 || count($data)+$count>100) return null;
            $value=round($s['first']+$s['step']*$i,3);
            for ($j=0;$j<$count;$j++) $data[]=(string)$value;
        }
        if (count($data)<2) return null;
        return ['id'=>'dot-plot','params'=>['axis_auto'=>false,'axis_min'=>$s['first'],'axis_max'=>$end,
            'axis_step'=>$s['step'],'data'=>implode(', ',$data),'data_form'=>'List of values','group'=>0,
            'numbers'=>'Every tick','marks'=>'None','left_end'=>'None','right_end'=>'None','dot_layout'=>true,
            'mark_shape'=>'Dots','dot_size'=>'Medium','label_size'=>'Large','style'=>$s['colour']?'Colour':'Print',
            'title_mode'=>$s['title']===''?'None':'Text','title'=>$s['title'],'show_answers'=>true,
            'x_title_mode'=>$s['axis']===''?'None':'Text','x_title'=>$s['axis']]];
    }
}
