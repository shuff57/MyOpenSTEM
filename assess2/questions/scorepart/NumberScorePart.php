<?php

namespace IMathAS\assess2\questions\scorepart;

require_once __DIR__ . '/ScorePart.php';
require_once __DIR__ . '/../../../assessment/DecimalComparison.php';
require_once __DIR__ . '/../models/ScorePartResult.php';

use IMathAS\assessment\DecimalComparison;
use IMathAS\assess2\questions\models\ScorePartResult;
use IMathAS\assess2\questions\models\ScoreQuestionParams;

class NumberScorePart implements ScorePart
{
    // Also shown to a teacher reviewing an imported key.
    public const DEFAULT_RELTOL = .0015;

    private $scoreQuestionParams;

    public function __construct(ScoreQuestionParams $scoreQuestionParams)
    {
        $this->scoreQuestionParams = $scoreQuestionParams;
    }

    // Use the same digit boundaries for scoring and for subsequent questions
    // that read stuanswersval. A pair of pasted numbers is not one number,
    // even when removing spaces and currency symbols would make it numeric.
    private static function plainResponse(string $value, bool $parens): string
    {
        $value = trim($value);
        $negative = $parens && str_starts_with($value, '(') && str_ends_with($value, ')');
        if ($negative) $value = trim(substr($value, 1, -1));
        if (str_contains($value, '$')) {
            if (substr_count($value, '$') !== 1 || !preg_match('/^(?:[+-]?\s*\$)|\$$/D', $value)) return '';
            $value = trim(str_replace('$', '', $value));
        }
        if (preg_match('/[\d.]\s+[\d.]/', $value) &&
            !preg_match('/^[+-]?\s*\d{1,3}(?: \d{3})+(?:\.\d*)?(?:[Ee][+-]?\d+)?\s*%?$/D', $value)) {
            return '';
        }
        $value = str_replace(' ', '', $value);
        // Parentheses show the magnitude. Keep all digits, including
        // trailing zeros for questions with a specified precision.
        if ($negative) return preg_match('/^[\d.]/', $value) ? '-'.$value : '';
        return $value;
    }

    // Commas in a scalar can group only its leading integer digits. Check
    // the complete group before removing any punctuation. Signs, dollars,
    // precision, exponents and units still go through their usual parsers.
    private static function scalarResponse(string $value): ?string
    {
        if (!str_contains($value, ',')) return $value;
        if (!empty($GLOBALS['CFG']['nocommathousandsseparator']) ||
            !preg_match('/^[ ($+-]*[1-9]\d{0,2}(?: *, *\d{3})++(?!\d)[^,]*$/D', $value)) {
            return null;
        }
        return preg_replace('/ *, */', '', $value);
    }

    // New Studio measurements round the key in the submitted unit, with
    // ties away from zero. Keep the original decimal scales from parseunits:
    // converting to floats first can make either side of a tie look correct.
    private static function studioUnitFigures(array $given, array $key, int $count): bool
    {
        if ($count < 1 || $count > 12 || !isset($given[4], $key[4])) return false;
        $value = DecimalComparison::canonicalKey($given[2]);
        if ($value === null) return false;
        if ($value === '0') return DecimalComparison::canonicalKey($key[2]) === '0';
        if (getsigfigs($given[2], $count) !== $count) return false;

        // For 1.20 the last digit is worth .01, so [1.195, 1.205)
        // rounds to the answer. Mirror these boundaries for negatives.
        [$digits, $power] = explode('e', substr($value, 1));
        $place = (int)$power + strlen($digits) - $count;
        $half = '5e'.($place - 1);
        $upper = $value[0].str_pad($digits, $count, '0').$half;
        $within = static fn($center, $limit) => DecimalComparison::within(
            $key[2], $center, $limit, $key[4], $given[4]
        ) === true;
        if (!$within($given[2], $half) || $within($upper, '0')) return false;
        // At a power of ten the previous step is ten times smaller:
        // only [9.95, 10.5) rounds to 10 at two figures, not 9.5.
        return $digits !== '1' || $within($upper, $half) || $within($given[2], '5e'.($place - 2));
    }

    public function getResult(): ScorePartResult
    {
        global $mathfuncs;

        $scorePartResult = new ScorePartResult();

        $RND = $this->scoreQuestionParams->getRandWrapper();
        $options = $this->scoreQuestionParams->getVarsForScorePart();
        $qn = $this->scoreQuestionParams->getQuestionNumber();
        $givenans = $this->scoreQuestionParams->getGivenAnswer();
        $multi = $this->scoreQuestionParams->getIsMultiPartQuestion();
        $partnum = $this->scoreQuestionParams->getQuestionPartNumber();

        $defaultreltol = self::DEFAULT_RELTOL;

        $optionkeys = ['overridescore', 'answer', 'reltolerance', 'abstolerance', 'reqdecimals',
            'reqsigfigs', 'answerformat', 'requiretimeslistpart', 
            'ansprompt', 'scoremethod'];
        foreach ($optionkeys as $optionkey) {
            ${$optionkey} = getOptionVal($options, $optionkey, $multi, $partnum);
        }
        $optionkeys = ['partialcredit'];
        foreach ($optionkeys as $optionkey) {
            ${$optionkey} = getOptionVal($options, $optionkey, $multi, $partnum, 2);
        }
        $optionkeys = ['requiretimes'];
        foreach ($optionkeys as $optionkey) {
            ${$optionkey} = getOptionVal($options, $optionkey, $multi, $partnum, 1);
        }

        if ($reltolerance === '' && $abstolerance === '') { $reltolerance = $defaultreltol;}

        $ansformats = array_map('trim',explode(',',$answerformat));
        if ($multi) { $qn = ($qn+1)*1000+$partnum; }
        // Preserve the original response on review. Compare the fraction
        // directly with the decimal key before normalizing math symbols or
        // accepting a client-supplied numeric approximation.
        if ($multi && $answerformat === 'studioform=exactfrac;name:x' && is_numeric($answer)
                && is_numeric($abstolerance) && (float)$abstolerance === 0.0) {
            $raw = is_string($givenans) ? $givenans : '';
            $value = preg_replace('/^\h*x\h*=\h*/u', '', $raw) ?? '';
            $scorePartResult->setLastAnswerAsGiven($raw);
            if (isset($overridescore) && is_numeric($overridescore)) return $scorePartResult;
            $exact = DecimalComparison::fractionOrDecimal($value, $answer);
            if ($exact) $scorePartResult->setLastAnswerAsNumber((string)$answer);
            $scorePartResult->setRawScore($exact ? 1 : 0);
            return $scorePartResult;
        }
        
        $hasUnits = in_array('units',$ansformats);
        if ($hasUnits) {
            require_once __DIR__.'/../../../assessment/libs/units.php';
            // A phone keyboard may supply Greek mu instead of a micro sign.
            // Resolve the prefix before normalizemathunicode expands it to
            // "mu", only where a unit follows. Leave other Greek text alone.
            $givenans = preg_replace('/(?<![a-zA-Z])[µμ](?=[a-zA-Z])/u', 'u', $givenans) ?? $givenans;
        }
        $isListAnswer = (in_array('exactlist',$ansformats) || in_array('orderedlist',$ansformats) || in_array('list',$ansformats));
        
        // A space (including a narrow no-break space) can group thousands.
        // A pasted tab or line break separates answers. Carry it through
        // Unicode normalization as a newline, then use a tab so a single-line
        // input preserves the boundary when the response is reloaded.
        $givenans = preg_replace('/\p{Zs}/u', ' ', $givenans) ?? $givenans;
        $givenans = preg_replace('/[\x00-\x1f\x7f]/', $hasUnits ? ' ' : "\n", $givenans);
        $givenans = str_replace("\n", "\t", normalizemathunicode($givenans));

        if (in_array('nosoln',$ansformats) || in_array('nosolninf',$ansformats)) {
            list($givenans, $answer) = scorenosolninf($qn, $givenans, $answer, $ansprompt ?? '');
        }

        $isPercent = in_array('percent', $ansformats) && !$hasUnits;
        if ($isPercent) {
            // $answer and $partialcredit may be given with or without a %.
            // Compare on the percent number, so strip any % from them.
            if (is_string($answer)) {
                $answer = str_replace('%', '', $answer);
            }
            if (is_array($partialcredit)) {
                $partialcredit = array_map(function ($v) {
                    return is_string($v) ? str_replace('%', '', $v) : $v;
                }, $partialcredit);
            } else if (is_string($partialcredit)) {
                $partialcredit = str_replace('%', '', $partialcredit);
            }
        }

        $collection = $isListAnswer || in_array('set', $ansformats) || in_array('exactset', $ansformats);
        $givenans = trim($givenans, $collection ? ' ,' : ' ');
        $scorePartResult->setLastAnswerAsGiven($givenans);
        // An imported worksheet field can name other ways of writing its own
        // number. Reduce only those to the bare number, then grade as usual.
        if (!$collection && !$hasUnits && !$isPercent && is_numeric($answer)) {
            foreach ($ansformats as $format) {
                if (!str_starts_with($format, 'studioform=')) continue;
                require_once __DIR__.'/../../../includes/worksheetnumberforms.php';
                $givenans = stemStudioReduceNumberForm($givenans, $format);
            }
        }
        $scalar = $collection ? null : self::scalarResponse($givenans);
        $parens = in_array('parenneg', $ansformats);
        if (!$hasUnits) {
            if ($collection) {
                $possiblenumvals = explode(',', str_replace(['{','}'],'', $givenans));
            } else {
                $possiblenumvals = [$scalar ?? ''];
            }
            foreach ($possiblenumvals as $k=>$v) {
                $v = $possiblenumvals[$k] = self::plainResponse($v, $parens);
                if ($isPercent && preg_match('/%$/', $v)) {
                    $v = $possiblenumvals[$k] = substr($v, 0, -1);
                }
                if ($v!='DNE' && $v!='oo' && $v!='+oo' && $v!='-oo') {
                    if (!is_numeric($v)) {
                        $possiblenumvals[$k] = '';
                    }
                } 
            }
            $scorePartResult->setLastAnswerAsNumber(implode(',', array_map('trim', $possiblenumvals)));
        }
        if (isset($overridescore) && is_numeric($overridescore)) {
            return $scorePartResult;
        }

        if ($answer==='' && $givenans==='') {
            $scorePartResult->setRawScore(1);
            return $scorePartResult;
        }

        if ($isListAnswer && !empty($requiretimes) && checkreqtimes($givenans,$requiretimes)==0) {
            $scorePartResult->setRawScore(0);
            return $scorePartResult;
        }

        if (in_array('integer',$ansformats) && preg_match('/\..*[1-9]/',$givenans)) {
            $scorePartResult->setRawScore(0);
            return $scorePartResult;
        }

        $exactreqdec = false;
        if ($reqdecimals !== '') {
            list($reqdecimals, $exactreqdec, $reqdecoffset, $reqdecscoretype) = parsereqsigfigs($reqdecimals);
            if ($exactreqdec || count($reqdecscoretype)==2) { // exact or not default
                if ($reqdecscoretype[0] == 'rel') {
                    $reltolerance = $reqdecscoretype[1];
                } else if ($reqdecscoretype[0] == 'abs') {
                    $abstolerance = $reqdecscoretype[1];
                }
            }
        }

        if ($reqsigfigs !== '') {
            list($reqsigfigs, $exactsigfig, $reqsigfigoffset, $sigfigscoretype) = parsereqsigfigs($reqsigfigs);
        }

        if ($answer==='') {
            if (trim($givenans)==='') {
                $scorePartResult->setRawScore(1);
                return $scorePartResult;
            } else {
                $scorePartResult->setRawScore(0);
                return $scorePartResult;
            }
        }
        if ($answer==='0 or ') {
            if (trim($givenans)==='' || trim($givenans)==='0') {
                $scorePartResult->setRawScore(1);
                return $scorePartResult;
            } else {
                $scorePartResult->setRawScore(0);
                return $scorePartResult;
            }
        }
        if ($givenans == null) {
            $scorePartResult->setRawScore(0);
            return $scorePartResult;
        }
        if (in_array('set',$ansformats) || in_array('exactset',$ansformats)) {
            $givenans = trim($givenans);
            if ($givenans[0]!='{' || substr($givenans,-1)!='}') {
                $scorePartResult->setRawScore(0);
                return $scorePartResult;
            }
            $answer = str_replace(array('{','}'),'', $answer);
            $givenans = str_replace(array('{','}'),'', $givenans);
            $answerformat = str_replace('set','list',$answerformat);
            $ansformats = array_map('trim',explode(',',$answerformat));
        }
        if (in_array('exactlist',$ansformats)) {
            $gaarr = array_map('trim', explode(',',$givenans));
            $gaarrcnt = count($gaarr);
            $anarr = explode(',',$answer);
        } else if (in_array('orderedlist',$ansformats)) {
            $gaarr = array_map('trim', explode(',',$givenans));
            $anarr = explode(',',$answer);
        } else if (in_array('list',$ansformats)) {
            $tmp = array();
            $gaarr = array();
            foreach (array_map('trim', explode(',',$givenans)) as $v) {
                if (is_numeric($v)) {
                    $tmp[] = $v;
                } else {
                    $gaarr[] = $v;
                }
            }
            //$tmp = array_map('trim', explode(',',$givenans));
            if (count($tmp)>0) {
                sort($tmp);
                $gaarr[] = $tmp[0];
                for ($i=1;$i<count($tmp);$i++) {
                    if ($tmp[$i]-$tmp[$i-1]>1E-12) {
                        $gaarr[] = $tmp[$i];
                    }
                }
            }
            $gaarrcnt = count($gaarr);
            $tmp = array_map('trim', explode(',',$answer));
            sort($tmp);
            $anarr = array($tmp[0]);
            for ($i=1;$i<count($tmp);$i++) {
                if (!is_numeric($tmp[$i]) || !is_numeric($tmp[$i-1]) || 
                    $tmp[$i]-$tmp[$i-1]>1E-12
                ) {
                    $anarr[] = $tmp[$i];
                }
            }
        } else {
            $origgivenans = array($givenans);
            if ($scalar === null) {
                $scorePartResult->setRawScore(0);
                return $scorePartResult;
            }
            $gaarr = [$scalar];

            if (strpos($answer,'[')===false && strpos($answer,'(')===false) {
                $anarr = array(str_replace(',','',$answer));
            } else {
                $anarr = array($answer);
            }
            $isListAnswer = false;
            $gaarrcnt = 1;
        }

        if (in_array('orderedlist',$ansformats)) {
            if (count($gaarr)!=count($anarr)) {
                $scorePartResult->setRawScore(0);
                return $scorePartResult;
            }
        }

        $gaunitsarr = [];
        foreach ($gaarr as $k=>$v) {
            if ($hasUnits) {
                // Keep one entry per response, including DNE and invalid
                // units, when matching an ordered or unordered list.
                $gaunitsarr[$k] = [0,'invalid',0,0];
                if (strtoupper($v)=='DNE') {
                    $v = 'DNE';
                } else {
                    // Accept pasted measurement spacing and a lowercase
                    // exponent. Never concatenate digits or fold unit case.
                    $v = preg_replace('/^(\s*[+-]?(?:\d+\.?\d*|\.\d+))e(?=[+-]?\d+)/', '$1E', $v);
                    $givenansUnits = parseunits($v, true);
                    if (is_array($givenansUnits)) {
                        $v = $givenansUnits[0];
                        $gaunitsarr[$k] = $givenansUnits;
                    }
                }
            }

            $gaarr[$k] = $hasUnits ? trim((string)$v) : self::plainResponse($v, $parens);
            if ($isPercent) {
                $gaupper = strtoupper($gaarr[$k]);
                if (substr($gaarr[$k], -1) === '%') {
                    // require the % but compare using just the number
                    $gaarr[$k] = substr($gaarr[$k], 0, -1);
                } else if ($gaupper !== 'DNE' && $gaupper !== 'OO' && $gaupper !== '-OO' && $gaupper !== '+OO') {
                    // missing the required %; make it non-numeric so it cannot match
                    $gaarr[$k] = '';
                    continue;
                }
            }
            if (strtoupper($gaarr[$k])=='DNE') {
                $gaarr[$k] = 'DNE';
            } else if ($gaarr[$k]=='oo' || $gaarr[$k]=='-oo' || $gaarr[$k]=='-oo') {
                //leave alone
            } else if (preg_match('/\d\s*(x|y|z|r|t|i|X|Y|Z|I|pi)([^a-zA-Z]|$)/', $gaarr[$k])) {
                //has a variable - don't strip
            } else {
                // Units are parsed above. Never turn "6e0 N" into a bare
                // number by discarding a suffix after the exponent.
                $gaarr[$k] = preg_replace('/^[a-zA-Z][^+\-]*$/','',$gaarr[$k]);
            }
        }
        if (in_array('orderedlist',$ansformats)) {
            //define $gamasterarr with processed $gaarr
            $gamasterarr = $gaarr;
            if ($hasUnits) {
                $gamasterunitsarr = $gaunitsarr;
            }
        }

        $extrapennum = count($gaarr)+count($anarr);

        $correct = 0;
        foreach($anarr as $i=>$answer) {
            $foundloc = -1;
            if (in_array('orderedlist',$ansformats)) {
                $gaarr = array($gamasterarr[$i]);  
                if ($hasUnits) {
                    $gaunitsarr = array($gamasterunitsarr[$i]);
                }
            }
            $anss = explode(' or ',$answer);
            $anssunits = [];
            $partialpts = array_fill(0, count($anss), 1);
            $origanscnt = count($anss);
            if (!empty($partialcredit) && !$isListAnswer) { // partial credit only works for non-list answers
                if (!is_array($partialcredit)) {$partialcredit = explode(',',$partialcredit);}
                $removeReqTimesOnDup = (is_array($requiretimes) && 2*count($requiretimes) > count($partialcredit));
                for ($i=0;$i<count($partialcredit);$i+=2) {
                    if (!in_array($partialcredit[$i], $anss) || $partialcredit[$i+1]<1) {
                        // Primary answers pass through explode() above.
                        // Match their decimal representation for calculated
                        // partial keys, keeping explicit string keys intact.
                        $anss[] = is_float($partialcredit[$i]) ? (string)$partialcredit[$i] : $partialcredit[$i];
                        $partialpts[] = $partialcredit[$i+1];
                    } else {
                        // ignoring element; need to remove corresponding from requiretimes
                        if ($removeReqTimesOnDup) {
                            unset($requiretimes[1+$i/2]);
                        }
                    }
                }
                if (is_array($requiretimes)) {
                    $requiretimes = array_values($requiretimes);
                }
            }
            foreach ($anss as $k=>$anans) {
                if ($anans === 'DNE') { continue; }
                if ($hasUnits) {
                    if (strtoupper($anans)=='DNE') {
                        $anans = 'DNE';
                    } else {
                        $anssUnits = parseunits($anans, true);
                        if (is_array($anssUnits)) {
                            $anss[$k] = $anssUnits[0];
                            $anssunits[$k] = $anssUnits;
                        } else {
                            //echo "Invalid answer $anans";
                            $anssunits[$k] = [0,'invalidans',0,0];
                        }
                    }
                }
            }
            foreach($gaarr as $j=>$givenans) {
                if (!empty($requiretimeslistpart) && checkreqtimes($givenans,$requiretimeslistpart)==0) {
                    continue;
                }
                foreach ($anss as $k=>$anans) {
                    if (is_array($requiretimes)) {
                        if ($k<$origanscnt) {
                            $thisreqtimes = $requiretimes[0] ?? '';
                        } else {
                            $thisreqtimes = $requiretimes[$k-$origanscnt+1] ?? '';
                        }
                    } else {
                        $thisreqtimes = $requiretimes;
                    }
                    if ($k < $origanscnt) {
                        $thisreqdecimals = $reqdecimals;
                        $thisreqsigfigs = $reqsigfigs;
                    } else {
                        // backwards compatability: don't apply reqdecimals/reqsigfigs on partial credit answers
                        // for now at least; eventually add support for array reqdecimals/reqsigfigs
                        $thisreqdecimals = '';
                        $thisreqsigfigs = '';
                    }
                    if (!$isListAnswer && !empty($thisreqtimes) && checkreqtimes($origgivenans[$j], $thisreqtimes)==0) {
                        // doesn't meet requiretimes
                        continue;
                    }
                    if (!is_numeric($anans)) {
                        if (preg_match('/(\(|\[)\s*(-?[\d\.]+|-?[\d\.]+[Ee]?[+\-]?\d+|-oo)\s*\,\s*(-?[\d\.]+|-?[\d\.]+[Ee]?[+\-]?\d+|oo)\s*(\)|\])/',$anans,$matches) && is_numeric($givenans)) {
                            //check reqdecimals/sigfigs
                            if ($thisreqdecimals !== '') {
                                $decimalsingivenans = ($p = strpos($givenans,'.'))===false ? 0 : (strlen($givenans)-$p-1);
                                if ($exactreqdec == 1) {
                                    if ($thisreqdecimals != $decimalsingivenans ) {
                                        continue;
                                    }
                                } else {
                                    /*  Don't bother to check in this case, since 
                                        0.1 could be considered as 0.100, so if not exact,
                                        no reason to bother checking
                                    if ($thisreqdecimals > $decimalsingivenans ) {
                                        continue;
                                    }
                                    */
                                }
                            }
                            if ($thisreqsigfigs !== '') {
                                // only check sigfigs, not value
                                if (!checksigfigs($givenans, 1, $thisreqsigfigs, $exactsigfig, $reqsigfigoffset, false)) {
                                    continue;
                                } 
                            }
                            if ($matches[2]=='-oo') {$matches[2] = -1e99;}
                            if ($matches[3]=='oo') {$matches[3] = 1e99;}
                            if (($matches[1]=="(" && $givenans>$matches[2]) || ($matches[1]=="[" && $givenans>=$matches[2])) {
                                if (($matches[4]==")" && $givenans<$matches[3]) || ($matches[4]=="]" && $givenans<=$matches[3])) {
                                    $correct += $partialpts[$k];
                                    $foundloc = $j;
                                    break 2;
                                }
                            }
                        } else	if ($anans=="DNE" && $givenans=="DNE") {
                            $correct += $partialpts[$k]; $foundloc = $j; break 2;
                        } else if (($anans=="+oo" || $anans=="oo") && ($givenans=="+oo" || $givenans=="oo")) {
                            $correct += $partialpts[$k]; $foundloc = $j; break 2;
                        } else if ($anans=="-oo" && $givenans=="-oo") {
                            $correct += $partialpts[$k]; $foundloc = $j; break 2;
                        } else if (strtoupper($anans)==strtoupper($givenans)) {
                            $correct += $partialpts[$k]; $foundloc = $j; break 2;
                        }
                    } else {//{if (is_numeric($givenans)) {
                        //$givenans = preg_replace('/[^\-\d\.eE]/','',$givenans); //strip out units, dollar signs, whatever
                        if (is_numeric($givenans)) {
                            if ($hasUnits) {
                                // check units type
                                if ($gaunitsarr[$j][1] != $anssunits[$k][1]) {
                                    continue;
                                }
                                // Text cleanup above casts a float to the configured
                                // display precision. Compare both original conversions.
                                $givenans = $gaunitsarr[$j][0];
                                if ($thisreqdecimals !== '' && $exactreqdec == 1) {
                                    //check number of decimal places in base givenans
                                    if ($thisreqdecimals != (($p = strpos($gaunitsarr[$j][2],'.'))===false?0:(strlen($gaunitsarr[$j][2])-$p-1))) {
                                        continue;
                                    }
                                } else if ($thisreqdecimals !== '' && $reqdecoffset > 0) {
                                    $gadec = ($p = strpos($gaunitsarr[$j][2],'.'))===false?0:(strlen($gaunitsarr[$j][2])-$p-1);
                                    if ($gadec - $thisreqdecimals > $reqdecoffset) {
                                        continue;
                                    }
                                }
                                if ($thisreqsigfigs !== '') {
                                    $correctFigures = $scoremethod === 'studiosigunits' && $exactsigfig === 1
                                        && ($sigfigscoretype[2] ?? '') === 'def'
                                        ? self::studioUnitFigures($gaunitsarr[$j], $anssunits[$k], $thisreqsigfigs)
                                        : checkunitssigfigs($gaunitsarr[$j], $anssunits[$k], $thisreqsigfigs, $exactsigfig, $reqsigfigoffset, $sigfigscoretype);
                                    if ($correctFigures) {
                                        $correct += $partialpts[$k]; $foundloc = $j; break 2;
                                    } else {
                                        continue;
                                    }
                                } else if ($abstolerance !== '') {
                                    $adjabstolerance = $abstolerance*$anssunits[$k][3];
                                    if (DecimalComparison::within($gaunitsarr[$j][2], $anssunits[$k][2], $abstolerance,
                                        $gaunitsarr[$j][4], $anssunits[$k][4])
                                        ?? (abs($anans-$givenans) < $adjabstolerance + (($anans==0||abs($anans)>1)?1E-12:(abs($anans)*1E-12)))) {
                                        $correct += $partialpts[$k]; $foundloc = $j; break 2;
                                    }
                                } else {
                                    if ($anans==0) {
                                        if (abs($anans - $givenans) < $reltolerance/1000 + 1E-12) {$correct += $partialpts[$k]; $foundloc = $j; break 2;}
                                    } else {
                                        if (abs($anans - $givenans)/(abs($anans)+(abs($anans)>1?1E-12:(abs($anans)*1E-12))) < $reltolerance+ 1E-12) {$correct += $partialpts[$k]; $foundloc = $j; break 2;}
                                    }
                                }
                            } else { 
                                if ($thisreqdecimals !== '' && $exactreqdec) {
                                    //check number of decimal places in givenans
                                    if ($exactreqdec == 1 && $thisreqdecimals != (($p = strpos($givenans,'.'))===false?0:(strlen($givenans)-$p-1))) {
                                        continue;
                                    }
                                    $anans = round($anans, $thisreqdecimals);
                                } else if ($thisreqdecimals !== '' && $reqdecoffset > 0) {
                                    $gadec = ($p = strpos($givenans,'.'))===false?0:(strlen($givenans)-$p-1);
                                    if ($gadec - $thisreqdecimals > $reqdecoffset) {
                                        continue;
                                    }
                                }
                                if ($thisreqsigfigs !== '') {
                                    if (checksigfigs($givenans, $anans, $thisreqsigfigs, $exactsigfig, $reqsigfigoffset, $sigfigscoretype)) {
                                        $correct += $partialpts[$k]; $foundloc = $j; break 2;
                                    } else {
                                        continue;
                                    }
                                } else if ($abstolerance !== '') {
                                    if (DecimalComparison::within($givenans, $anans, $abstolerance)
                                        ?? (abs($anans-$givenans) < $abstolerance + (($anans==0||abs($anans)>1)?1E-12:(abs($anans)*1E-12)))) {
                                        $correct += $partialpts[$k]; $foundloc = $j; break 2;
                                    }
                                } else {
                                    if ($anans==0) {
                                        if (abs($anans - $givenans) < $reltolerance/1000 + 1E-12) {$correct += $partialpts[$k]; $foundloc = $j; break 2;}
                                    } else {
                                        if (abs($anans - $givenans)/(abs($anans)+(abs($anans)>1?1E-12:(abs($anans)*1E-12))) < $reltolerance+ 1E-12) {$correct += $partialpts[$k]; $foundloc = $j; break 2;}
                                    }
                                }
                            }
                        }
                    }
                }
            }
            if ($foundloc>-1) {
                array_splice($gaarr,$foundloc,1); //remove from list
                if ($hasUnits) array_splice($gaunitsarr,$foundloc,1);
                if (count($gaarr)==0 && !in_array('orderedlist',$ansformats)) {
                    break; //stop if no student answers left
                }
            }
        }
        if (!in_array('orderedlist',$ansformats)) {
            if ($gaarrcnt<=count($anarr)) {
                $score = $correct/count($anarr);
            } else {
                $score = $correct/count($anarr) - ($gaarrcnt-count($anarr))/$extrapennum;  //take off points for extranous stu answers
            }
        } else {
            $score = $correct/count($anarr);
        }

        if ($score<0) { $score = 0; }
        
        $scorePartResult->setRawScore($score);
        if ($score < .99 && $scoremethod == 'allornothing' && $isListAnswer) {
            $scorePartResult->setRawScore(0);
        }
        return $scorePartResult;
    }
}
