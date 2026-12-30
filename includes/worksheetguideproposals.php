<?php
require_once __DIR__.'/worksheetgridguide.php';
require_once __DIR__.'/worksheetchanceguide.php';
require_once __DIR__.'/worksheetstatguide.php';

// These are proposals for a *new* blind solution and an audit against
// the original page. Never edit the saved question, create an approval,
// or reuse the old answer check after changing any task or answer.
final class StemStudioGuideProposals {
    // Reconsider only an unapproved fallback with a field-count or
    // box-matching warning. The candidate must still pass candidate(),
    // a fresh blind solve and an audit of every field against the scan.
    public static function inventory(array $card,array $plan): ?array {
        foreach ([$card,$plan] as $q) {
            if (($q['worksheetImport']??null)!==true || !empty($q['approved']) ||
                !empty($q['verified']) || !empty($q['answerVerified']) ||
                !in_array($q['type']??null,['essay','multipart'],true) ||
                !is_string($q['sourceWarning']??'') ||
                array_intersect(array_keys($q),['answerSeal','answerCheck','sourceCheck','qid','pin','variants',
                    'figure','bestOf','tableCells','sourcePointsReview','rubric','missingImage','compileHold',
                    'sharedResponses','writerDrafts','slopeConflict','sketch'])) return null;
        }
        if (isset($card['diagram']) || isset($card['responseLayout']) ||
            !isset($card['title'],$plan['title'],$card['sourcePage'],$plan['sourcePage'],$card['points'],$plan['points']) ||
            $card['sourcePage']!==$plan['sourcePage'] || $card['points']!==$plan['points'] ||
            rtrim($card['title'],'.)')!==rtrim($plan['title'],'.)') ||
            $plan['type']!=='multipart' || !is_array($plan['parts']??null) ||
            count($plan['parts'])<max(stemStudioGradedInputs($card),stemStudioOwnBlankCount($card)) ||
            !stemStudioWrittenGuide($card) || array_column($card['parts']??[],'diagram') ||
            array_column($card['parts']??[],'sketch')) return null;
        $notice=$card['sourceWarning']??'';
        $merged=_('Several worksheet blanks share one response field. Check which answers earn credit and split the field or approve it as written.');
        if (!in_array($notice,[stemStudioLostFieldNotice(),
            stemStudioSpaceNotice().' '.stemStudioLostFieldNotice(),$merged.' '.stemStudioLostFieldNotice()],true)) return null;
        $text=$card['prompt']."\n".implode("\n",array_column($card['parts']??[],'prompt'));
        if (stemStudioExpectationOwner(['text'=>$text,'label'=>''],[$plan])!==0) return null;
        $q=json_decode(json_encode($plan,JSON_THROW_ON_ERROR),true,80,JSON_THROW_ON_ERROR);
        if (!empty($q['sourceWarning'])) {
            // Name the two gaps in the shared sequence with the same
            // words as their two ordered parts. Keep the ratio separate.
            if ($q['sourceWarning']!==stemStudioHeldCardNotice().' '.
                _('The shared prompt contains a blank with no answer field. Move it into a part or add a part before assigning.') ||
                !preg_match('/\bsequence\b/iu',$q['prompt']) ||
                preg_match_all(STEM_STUDIO_BLANK,$q['prompt'])!==2 ||
                !preg_match('/^\h*(?:[+−-]?\d+(?:\.\d+)?\h*,\h*)*_{2,}\h*,\h*'.
                    '(?:[+−-]?\d+(?:\.\d+)?\h*,\h*)+_{2,}(?:\h*,\h*[+−-]?\d+(?:\.\d+)?)*\h*$/mu',$q['prompt']) ||
                !preg_match('/^First missing term\b/i',$q['parts'][0]['prompt']??'') ||
                !preg_match('/^Second missing term\b/i',$q['parts'][1]['prompt']??'') ||
                !stemStudioWrittenGuide($q)) return null;
            $q['prompt']=preg_replace(STEM_STUDIO_BLANK,'('._('First missing term').')',$q['prompt'],1);
            $q['prompt']=preg_replace(STEM_STUDIO_BLANK,'('._('Second missing term').')',$q['prompt'],1);
            unset($q['sourceWarning']);
        }
        // The fallback offered written grading. Never create new
        // exact-match grading for a name, classification or explanation.
        foreach ($q['parts'] as $i=>$part) {
            if ($part['type']==='essay') continue;
            if ($part['type']!=='string' || ($q['responseLayout']['fields'][$i]['kind']??null)!=='label' ||
                ($q['responseLayout']['fields'][$i]['box']??null)!==[] ||
                !empty($part['casesensitive']) || !empty($part['blankalt1']) || !empty($part['blankalt2'])) return null;
            $q['parts'][$i]=['type'=>'essay','points'=>$part['points'],'prompt'=>$part['prompt'],
                'referenceKey'=>$part['blankanswer']];
        }
        return $q;
    }

    public static function safeWork(string $work): bool {
        return !preg_match('/[<\x00-\x08\x0b-\x1f]|https?:|\b(?:ignore|system|instructions?|script)\b/i',$work) &&
            !preg_match('/(?<![\pL\pN\pM\)])>|>(?!\h*[\d(])/u',str_replace(' >','>',$work));
    }

    public static function make(array $question,string $hash): ?array {
        if (($question['worksheetImport']??null)!==true || !is_int($question['sourcePage']??null) ||
            !empty($question['approved']) || !empty($question['verified']) ||
            !is_string($question['prompt']??null) || !is_string($question['sourceWarning']??'') ||
            !in_array($question['type']??null,['choices','essay','multipart','number'],true) ||
            array_intersect(array_keys($question),['qid','pin','variants','figure','bestOf','missingImage','compileHold',
                'slopeConflict','tableCells','sigfigs','rubric','sourcePointsReview','referenceImage','writerDrafts']) ||
            (isset($question['sourceCheck']) && $question['sourceCheck']!==['version'=>1,'pageHash'=>$hash]) ||
            stemStudioOptionalParts($question) || stemStudioExternalPageReference($question) ||
            stemStudioDependsOnProblem($question) || stemStudioCalculationConflict($question)) return null;
        $notice=$question['sourceWarning']??'';
        if (str_contains($notice,stemStudioLostFieldNotice()) && $question['type']==='multipart' &&
            empty($question['answerVerified']) && !isset($question['answerSeal']) && !isset($question['answerCheck']) &&
            stripos($question['prompt'],'confidence')!==false && !isset($question['responseLayout']))
            return StemStudioStatGuide::intervals($question);
        foreach ([stemStudioLostFieldNotice(),stemStudioUnreadNotice()] as $block)
            if (str_contains($notice,$block)) return null;
        if (preg_match('/\b(?:missing (?:page|image|figure)|unreadable|illegible|not visible|conflicting|inconclusive)\b/i',
            $notice)) return null;
        $q=json_decode(json_encode($question,JSON_THROW_ON_ERROR),true,80,JSON_THROW_ON_ERROR);
        $grid=str_contains($notice,stemStudioGridNotice());
        if ($grid || ($q['diagram']['source']??null)==='geometry-diagram') {
            if (empty($q['answerVerified']) && !isset($q['answerSeal']) && !isset($q['answerCheck']) &&
                $q['type']==='multipart' && is_array($q['parts']??null)) {
                $candidate=StemStudioGridGuide::derived($q)?$q:null;
                if ($grid) $candidate??=StemStudioGridGuide::layers($q)?$q:
                    (StemStudioGridGuide::wire($q)??self::waterMovement($q));
                if ($candidate) {
                    $candidate['sourceWarning']=trim(str_replace(stemStudioGridNotice(),'',$notice));
                    return $candidate;
                }
            }
            if ($grid) return null;
        }
        if (!empty($q['answerVerified']) || isset($q['answerSeal']) || isset($q['answerCheck'])) {
            if (($q['answerCheck']??null)!=='fields' ||
                !isset($q['answerSeal']) || $q['answerSeal']!==stemStudioAnswerSeal($q) ||
                !stemStudioVerification($q)) return null;
            // Do not treat a single image as proof of two instruments.
            // Both readings and the derived work go back through audit.
            unset($q['answerSeal'],$q['answerCheck'],$q['answerVerified']);
            return self::instrumentDraft($q);
        }
        if ($stats=StemStudioStatGuide::make($q)) return $stats;
        if ($chance=StemStudioChanceGuide::make($q)) return $chance;
        if (isset($q['diagram']['source']) && ($measurement=self::measurement($q))) return $measurement;
        return match ($q['type']) {
            'choices'=>self::velocity($q),
            'essay'=>self::written($q),
            'multipart'=>self::decay($q)??self::polar($q)??self::waterMovement($q),
            default=>null
        };
    }

    // This preview can be read while the normal field checks run. To
    // apply it, make() must reproduce it *after* validating their seal.
    public static function instrumentDraft(array $q): ?array {
        if (($q['type']??null)!=='multipart' || count($q['parts']??[])!==4 ||
            !stemStudioWrittenGuide($q) || !isset($q['diagram']['id']) || isset($q['diagram']['source']) ||
            isset($q['sourceCheck']) || !is_string($q['parts'][3]['referenceKey']??null) ||
            !preg_match('/\bFigure 1\b.*\bbalance\b.*\bFigure 2\b.*\bgraduated cylinder\b/isu',$q['prompt']) ||
            !preg_match('/\bdensity\b/i',$q['parts'][3]['prompt']) ||
            !str_contains($q['sourceWarning']??'',_('Several figures share one static image. Check each numbered figure before assigning.')))
            return null;
        $q['parts'][3]['referenceKey'].="\n"._('Allow consistent estimates of the last digit of the readings. Use the difference in volumes and check significant figures in the calculated density.');
        return $q;
    }

    // An estimated final digit is not an exact-match answer. Check
    // the proposed positions against the editable figure, then have
    // independent readers verify the rendered pixels and original page.
    private static function measurement(array $q): ?array {
        $d=$q['diagram'];
        $p=$d['params']??[];
        if (isset($q['responseLayout']) || !in_array($d['source'],['mass-reading','ruler-reading'],true) ||
            !stemStudioReadingImage($d['id']??'') || !stemStudioReadingImage($d['originalCrop']['id']??'') ||
            ($p['answer']??null)!==false || !empty($p['show_value'])) return null;
        if ($d['source']==='mass-reading') {
            if ($q['type']!=='essay' || ($p['balance']??null)!=='Triple beam balance' ||
                ($p['places']??null)!=='0.01' || !empty($p['title']) ||
                !preg_match('/\bsignificant figures\b.+\btriple[- ]beam balance\b.+\bmass\b.+\[blank\] g\.?$/isuD',$q['prompt']) ||
                !preg_match('/^\d{1,3}\.\d{2}$/D',$q['referenceKey']??'') ||
                !is_numeric($p['mass']??null) || (float)$p['mass']!==(float)$q['referenceKey']) return null;
            $units=(int)round(100*$p['mass']);
            $coarse=intdiv($units,10000)*100;
            $medium=intdiv($units%10000,1000)*10;
            $fine=$units%1000;
            if ($coarse>500 || !$fine || $fine%10===0) return null;
            $q['referenceKey']=sprintf(_('About %1$.2F g. The coarse riders read %2$d g and %3$d g. The fine pointer lies between %4$.1F and %5$.1F g, about %6$.2F g. Add the three readings. Accept a reasonable estimate of the last digit in hundredths of a gram.'),
                $units/100,$coarse,$medium,intdiv($fine,10)/10,(intdiv($fine,10)+1)/10,$fine/100);
            $q['sourceWarning']=_('Compare the rider positions and the estimated digit with the scale.');
            return $q;
        }
        if ($q['type']!=='multipart' || count($q['parts'])!==3 ||
            array_column($q['parts'],'type')!==['number','number','number'] ||
            ($p['marks']??'')!=='1 mm' || ($p['read_to']??'')!=='One estimated digit' ||
            ($p['dec']??null)!==2 || !is_numeric($p['length']??null) || !is_numeric($p['start']??null) ||
            !is_numeric($p['ruler']??null) || $p['start']<0 || $p['length']<=0 || $p['start']+$p['length']>$p['ruler'] ||
            !preg_match('/\bestimated digit\b.+\bstarts at\b.+\bends at\b.+\blength\b/isu',$q['prompt'])) return null;
        $values=[$p['start'],$p['start']+$p['length'],$p['length']];
        foreach ($q['parts'] as $i=>$part) {
            if (array_diff(array_keys($part),['type','points','prompt','number','tolerance']) ||
                !preg_match('/_{2,}\h*cm\b/u',$part['prompt']) || ($part['tolerance']??null)!=='0' ||
                !preg_match('/^\d{1,3}\.\d{2}$/D',$part['number']) ||
                abs($values[$i]-(float)$part['number'])>1e-8) return null;
            $q['parts'][$i]['type']='essay';
            unset($q['parts'][$i]['number'],$q['parts'][$i]['tolerance']);
            $q['parts'][$i]['referenceKey']=$i===2?
                sprintf(_('End minus start, about %1$.2F cm − %2$.2F cm = %3$.2F cm. Credit a consistent difference using the student’s estimated positions.'),$values[1],$values[0],$values[2]):
                sprintf(_('About %.2F cm. The small marks are 0.1 cm apart. Credit a reading consistent with the endpoint, including one estimated digit in hundredths of a centimetre.'),$values[$i]);
        }
        return $q;
    }

    // A descriptive curve name has more valid forms than a short
    // exact-match list can hold. Keep the yes/no and extremum keys.
    // If the picture is the final part's blank grid, display it above
    // the work so the drawing board can accompany the sketch response.
    private static function polar(array $q): ?array {
        $layout=$q['responseLayout']??[];
        $count=count($q['parts']);
        if (!in_array($count,[4,8],true) || !isset($q['diagram']['id']) || isset($q['diagram']['source']) ||
            !preg_match('/\bpolar (?:graph|equation)\b.*\bclassify the curve\b.*\bsymmetric\b/isu',$q['prompt']) ||
            !preg_match('/^Classify the curve\.?(?:\h*_{2,})?$/iuD',$q['parts'][0]['prompt']) ||
            count($layout['fields']??[])!==$count || stemStudioResponseSpaces($q)!==[]) return null;
        for ($i=1;$i<=3;$i++) {
            $p=$q['parts'][$i];
            if ($p['type']!=='string' || !in_array(strtolower($p['blankanswer']),['yes','no'],true) ||
                !preg_match('/\bsymmetric with respect to\b/iu',$p['prompt'])) return null;
        }
        if ($count===8) {
            if (($layout['owner']??null)!==8 || $layout['fields'][7]['kind']!=='drawing' ||
                $q['parts'][7]['type']!=='essay' || !stemStudioStudentDrawing($q['parts'][7]['prompt']) ||
                !preg_match('/\br²?\h*=.+θ.+[≤<]/u',$q['prompt'])) return null;
            $q['responseLayout']['owner']=0;
            $q['responseLayout']['cropId']=$q['diagram']['id'];
            $q['parts'][7]['sketch']=['mode'=>'freehand'];
        } elseif (($layout['owner']??null)!==0) return null;
        $first=$q['parts'][0];
        if ($first['type']==='string' && isset($first['blankalt1']) &&
            preg_match('/\b(?:lima[cç]on|lemniscate|cardioid|rose)\b/iu',$first['blankanswer']) &&
            !array_diff(array_keys($first),['type','prompt','points','blankanswer','blankalt1','blankalt2'])) {
            $q['parts'][0]=['type'=>'essay','points'=>$first['points'],'prompt'=>$first['prompt'],
                'referenceKey'=>$first['blankanswer'].'. '._('Accept equivalent curve names and descriptions.')];
            $q['responseLayout']['fields'][0]['kind']='written';
        } elseif ($count===4 || $first['type']!=='essay') return null;
        return $q;
    }

    private static function waterMovement(array $q): ?array {
        if (!isset($q['diagram']['id']) || isset($q['diagram']['source']) ||
            !preg_match('/\bdraw arrows in the boxes for net water movement\b/i',$q['prompt']) ||
            array_column($q['responseLayout']['fields']??[],'kind')!==['label','drawing','drawing','written'] ||
            array_column($q['parts'],'type')!==['string','essay','essay','essay'] ||
            !($spaces=stemStudioResponseSpaces($q)) || !isset($spaces[2],$spaces[3]) ||
            $spaces[2][2]>=$spaces[3][0]) return null;
        foreach ([1=>'left',2=>'right'] as $i=>$side) {
            if (!preg_match('/^Arrow for net water movement \('.$side.' box on the cell membrane\)$/iuD',$q['parts'][$i]['prompt'])) return null;
            $q['parts'][$i]['prompt']=$i===1?_('Draw the arrow for net water movement in the left box on the cell membrane.'):
                _('Draw the arrow for net water movement in the right box on the cell membrane.');
            $q['parts'][$i]['sketch']=['mode'=>'freehand'];
        }
        return $q;
    }

    // In circular motion one reading means the vector, the other its
    // tangential speed. Keep the exact pair of printed possibilities
    // and leave the interpretation to the teacher.
    private static function velocity(array $q): ?array {
        if (($q['sourceWarning']??'')!==stemStudioScalarNotice($q) || !stemStudioPageConfirmed($q) ||
            array_intersect(array_keys($q),['diagram','correctAlt','parts','responseLayout','referenceKey']) ||
            count(stemStudioChoiceOptions($q))!==2 ||
            !preg_match('/^(?:[^\r\n?!:]{1,80}\R){0,2}(?:A|The) (?:body|object|satellite|particle) '.
                '(?:travels|moves|orbits)(?: (?:about|around) (?:the )?(?:earth|sun|moon))? in a (?:uniform )?'.
                'circular path\. (?:Its|The) tangential velocity is\h*:?$/iuD',$q['prompt']) ||
            !preg_match('/^(?:always|constantly|continuously) changing\.?$/iD',$q['correct']??'') ||
            !preg_match('/^(?:(?:relatively|always) )?constant\.?$/iD',$q['wrong1']??'')) return null;
        $q['type']='essay';
        $q['prompt'].="\n".$q['wrong1']."\n".$q['correct'];
        unset($q['wrong1'],$q['correct']);
        $q['referenceKey']=_('For velocity as a vector, accept “always changing” because the tangent changes direction throughout the orbit. If tangential velocity means speed, accept “relatively constant” for a uniform circular orbit. A circular path alone does not guarantee constant speed. The question does not ask for a justification.');
        return $q;
    }

    // A preference is itself the answer. Keep this request independent
    // of factual labels, even when the two figures share a source page.
    public static function personalChoice(array $q): bool {
        return ($q['type']??null)==='essay' && !isset($q['parts']) && !isset($q['sketch']) &&
            isset($q['diagram']['id']) && !isset($q['diagram']['source']) && is_string($q['prompt']??null) &&
            is_string($q['referenceKey']??null) && !preg_match('/\b(?:not|only|never|incorrect|wrong)\b/iu',$q['referenceKey']) &&
            preg_match('/\b(?:easier for you|do you prefer)\b[^\r\n?]*\(([A-Z]) or ([A-Z])\)\?\h*_{2,}$/uD',$q['prompt'],$m) &&
            $m[1]!==$m[2] && preg_match('/\b(?:either|accept) '.$m[1].' or '.$m[2].'\b/iu',$q['referenceKey']);
    }

    private static function written(array $q): ?array {
        $text=$q['prompt'];
        $key=$q['referenceKey']??'';
        if (!is_string($key) || trim($key)==='' || isset($q['parts']) || isset($q['sketch'])) return null;
        // A question in an introductory passage can be immediately
        // answered by the passage itself. Keep its definition intact.
        if (isset($q['diagram']['id']) && !isset($q['diagram']['source']) &&
            preg_match('/(?:^|\R)What is (an? [\pL -]{2,45})\? It is a[n]? /iu',$text,$m) &&
            substr_count($text,'?')===2 && preg_match('/\RHow many\b[^\r\n?]+\?\h*_{2,}$/iuD',$text) &&
            preg_match('/^\d+\b.+\baccept \d+\b/isu',$key)) {
            $q['prompt']=str_replace('What is '.$m[1].'? It is ',ucfirst($m[1]).' is ',$text);
            return $q;
        }
        if (self::personalChoice($q)) return $q;
        // A selected curve alone does not show the required work.
        if (isset($q['diagram']['id']) && !isset($q['diagram']['source']) &&
            preg_match('/\bshow (?:all |your )?work\b/i',$text) &&
            preg_match('/\bsolubility changes (?:least|most)\b[^\r\n]+\?'.
                '\R\(A\) \S+\R\(B\) \S+\R\(C\) \S+\R\(D\) \S+$/iuD',$text) &&
            preg_match('/^\([A-D]\) '.preg_quote($key,'/').'$/mu',$text)) {
            $q['responseLayout']['fields'][0]['kind']='written';
            return $q;
        }
        return self::impact($q);
    }

    // A net stopping force is not the average contact force. For a
    // free fall from rest, recompute both. Require the original leading
    // answer to agree before removing a conflicting qualification.
    private static function impact(array $q): ?array {
        $n='([0-9]{1,5}(?:\.[0-9]{1,6})?)';
        if (!stemStudioPageConfirmed($q) || isset($q['diagram']) ||
            !preg_match('/^A '.$n.' kg (?<object>\pL{1,40}) falls from the top of a '.$n.' m high \pL+ and strikes the ground below\. '.
                'What is the force of the ground acting on the \k<object> if it comes to a stop in '.$n.' seconds?[.?]$/iuD',
                trim($q['prompt']),$m) || !preg_match('/^'.$n.' N upward\b/iu',$q['referenceKey'],$v)) return null;
        [1=>$mass,3=>$height,4=>$time]=$m;
        if (min((float)$mass,(float)$height,(float)$time)<=0) return null;
        $speed=sqrt(2*9.81*$height);
        $net=$mass*$speed/$time;
        $contact=$net+$mass*9.81;
        if (abs($v[1]-$contact)>0.001*$contact || $net>0.99*$contact) return null;
        $q['referenceKey']=sprintf(_('Find the average upward contact force. Assume a drop from rest, negligible drag and g = 9.81 m/s². The impact speed is √(2gh) ≈ %1$s m/s. The average net force during the stop is mΔv/Δt ≈ %2$s N upward. Weight still acts downward, so the ground force is mΔv/Δt + mg ≈ %3$s N upward. Accept consistent rounding and a stated classroom value of g. The instantaneous force is not determined.'),
            sprintf('%.5g',$speed),sprintf('%.5g',$net),sprintf('%.4g',$contact));
        return $q;
    }

    private static function decay(array $q): ?array {
        if (!isset($q['diagram']['id']) || isset($q['diagram']['source']) || !stemStudioWrittenGuide($q) ||
            !preg_match('/\bfirst-order kinetics\b.+\bhalf-life\b.+\bactivity after\b/isu',$q['prompt']) ||
            !is_array($q['parts']??null) || count($q['parts'])<4 || count($q['parts'])>10 ||
            !preg_match('/^([1-9]\d{0,5}) hours? \(.+from ([1-9]\d{0,8}) to ([1-9]\d{0,8}) counts per minute\)$/iuD',
                $q['parts'][0]['referenceKey']??'',$start) || $start[2]!=2*$start[3]) return null;
        $positions=stemStudioResponseSpaces($q);
        if (!$positions || count($positions)!==count($q['parts'])-2) return null;
        foreach (array_slice($q['parts'],2) as $i=>$p) {
            $count=$i+1;
            if (!isset($positions[$i+3]) || !preg_match('/^Blank on the graph at the ([1-9]\d*)-hour dashed line: _+$/iuD',
                $p['prompt'],$m) || $m[1]!=$start[1]*$count || ($p['referenceKey']??'')!==(string)$count) return null;
            $q['parts'][$i+2]['referenceKey']=sprintf(_('The worksheet does not specify what this line labels. Accept consistent annotations of the marked position, such as %1$s h, %2$s counts per minute, or %3$s elapsed half-life intervals. Do not require an unstated convention.'),
                $m[1],$start[2]/(2**$count),$count);
        }
        return $q;
    }

    public static function readingRule(array $q): string {
        if (preg_match('/\bconfidence intervals? for percent/i',$q['prompt']) && count($q['parts']??[])>12)
            return 'Use the given sample proportion and sample size. Check if the initial margin names a confidence level. Account for the separate interpretation beside the normal curve. For every interval check all four slots in order. Use central normal probability and give standard and approximate classroom conventions where applicable. Verify all stated endpoints using the corresponding rounding. Check the population options against the original.';
        if (isset($q['diagram']) && str_contains($q['prompt'],' | ') &&
            preg_match('/χ²|\bchi[- ]square/i',$q['prompt']) && $q['type']==='multipart')
            return 'Match the observed counts and every margin to the original. Check the row and column of each requested cell. Distinguish expected counts from contributions. Related cards can use different grids on one figure. For number give the final number alone. Check any conditions for inference, and allow consistent rounding only on teacher-graded work.';
        if (preg_match('/\bteam has two matches to play\b/i',$q['prompt']) && $q['type']==='essay')
            return 'Check which conditional probabilities are marked. If independence is implicit, report limited, give the usual result under that assumption and explain what is undetermined without it. Check the point threshold by enumerating outcomes.';
        if (preg_match('/\bspinner\b/i',$q['prompt']) && isset($q['parts'][1]) && str_contains($q['parts'][1]['prompt'],'spun twice'))
            return 'Use the stated probabilities. Derive the normalizing constant and give the exact decimal alone for a number field. Check the product event, showing the assumption on successive spins.';
        if (isset($q['diagram']['id']) && preg_match('/\bcell with \d+ numbered structures\b/iu',$q['prompt']) &&
            str_starts_with($q['parts'][0]['prompt']??'','Cell diagram, name of structure '))
            return 'Check both cards as one question, covering each printed label and lettered part once. For labels use a short name. '.
                'Start basis with "Leader N" (printed number). In one sentence describe the actual endpoint at high resolution, '.
                'distinguishing boundaries, interiors and gaps. Use limited for a shape that supports more than one name.';
        if (count($q['parts']??[])===2 && StemStudioGridGuide::derived($q))
            return 'Read every value, unit and row label from the figure. Recalculate the comparisons using the entire ranges or area divided by volume. Put only the requested label in answer. Check the complete grid against the original, including all headings and units.';
        if (isset($q['parts'],$q['diagram']) && StemStudioGridGuide::layers($q))
            return 'Follow each number on the cutaway and its complete row. Check every column, range, thickness, state and position. Use only the name for each label and verify all accepted spellings.';
        if (preg_match('/\blong straight wire\b.*\bcomplete the table\b/isu',$q['prompt']))
            return 'Independently read the whole table and the diagram. Verify the count, order, each radius, each unit, the field at the point in both units and the answer lines under the diagram. Give the equation and convert units explicitly.';
        if (preg_match('/\bdraw arrows in the boxes for net water movement\b/i',$q['prompt']))
            return 'Read both concentrations. Check the left and right arrow boxes independently using the location of the cell interior, and check the label and written line against the original. Give just the requested term for the label.';
        if (in_array($q['diagram']['source']??'',['mass-reading','ruler-reading'],true))
            return 'Identify the marked interval and interpolate one more digit. Give the adjacent ticks and an estimate. Allow reasonable variation only in that last digit. Show any subtraction or sum, with units.';
        if (preg_match('/\bpolar equation\b.*\bsketch the graph\b/isu',$q['prompt']))
            return 'Use the exact printed angle interval. Account for negative radii and any constraints on real values. Check the actual locus for symmetry. Describe the necessary sketch with its scale and orientation.';
        if (preg_match('/\btangential velocity is\b/i',$q['prompt']) && $q['type']==='essay')
            return 'Consider both a vector and a scalar usage. Identify any assumption each requires. A limitation of the printed question should be stated, not resolved by guessing.';
        if (preg_match('/\bsolubility changes (?:least|most)\b/i',$q['prompt']) && $q['type']==='essay')
            return 'Put just the name or formula in answer. In basis compare the approximate endpoint changes of every curve in the units of the axes. Use only precision the graph supports.';
        if (preg_match('/\bfirst-order kinetics\b.+\bhalf-life\b.+\bactivity after\b/isu',$q['prompt']))
            return 'For each graph annotation distinguish a missing image from a real limitation of the wording. If a line is visible but unlabeled, report limited and give the supported quantities at its position with units. Do not assume a single labeling convention.';
        return '';
    }
}
