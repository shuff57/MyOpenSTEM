<?php
// Standalone, native Number preview, scoring and Studio teacher trials.
// Synthetic examples only. No external services or worksheet uploads.
if (PHP_SAPI !== 'cli') exit(2);
define('SIM_NAME','units');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';

$checks = 0;
function sigCheck(bool $pass, string $why): void {
    global $checks;
    if (!$pass) throw new RuntimeException($why);
    ++$checks;
}

function sigNumber(string $value, string $units = '', int $digits = 3): array {
    return ['type'=>'number','prompt'=>$units ? 'Report the measurement.' : 'Report the result.',
        'points'=>2,'number'=>$value,'sigfigs'=>(string)$digits,'units'=>$units];
}

function sigAnswers(array $part, array $cases): void {
    global $DBH;
    $item = ['worksheetImport'=>true,'approved'=>true] + $part;
    $check = stemStudioCheckDraft($DBH, ['questions'=>[$item]], true)[0];
    $count = count($item['parts']??[$item]);
    sigCheck(($check['scoredParts']??null) === $count && $check['seeds'] === [7,99,4242],
        json_encode($part).' '.($check['error']??'missing native preview'));
    $compiled = stemStudioCompileQuestion($item,true);
    $preview = stemStudioRender($DBH,$compiled,7,true,false);
    $review = stemStudioRender($DBH,$compiled,7,true,true);
    sigCheck(empty($preview['errors']) && !isset($preview['jsparams']['ans']) &&
        substr_count($preview['html'],'name="qn') === $count, 'Student response fields or key privacy');
    $released = [];
    foreach ($item['parts']??[$item] as $i=>$q) {
        $field = $count === 1 ? 0 : 1000+$i;
        sigCheck(str_contains($preview['jsparams'][$field]['tip']??'', $q['sigfigs'].' significant figure'),
            'Student preview lost the required precision for '.$q['number']);
        $released[] = stemStudioPlain($review['jsparams']['ans'][$i]??'');
    }
    // The native review's own example must score correctly, as well as
    // the original teacher key and the student's scientific notation.
    $cases[] = [$released, array_fill(0,$count,1)];
    foreach ($cases as [$values,$expected]) {
        $post = [];
        foreach ((array)$values as $i=>$value) $post[$count === 1 ? 'qn0' : 'qn'.(1000+$i)] = (string)$value;
        $_POST = $post;
        $native = stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
        $_POST = [];
        $trial = stemStudioTrial($DBH,$item,$post,true);
        $why = json_encode([$post,$expected], JSON_UNESCAPED_UNICODE);
        sigCheck(empty($native['errors']) && $native['raw']==(array)$expected, 'Native score '.$why);
        sigCheck(array_column($trial['parts'],'credit')==(array)$expected, 'Teacher trial '.$why);
    }
}

// Only the mantissa determines precision. Preserve significant trailing
// zeros even with an explicit sign, leading zeros or a signed exponent.
sigAnswers(sigNumber('2.00e3'),[
    ['2.00e3',1],['2.00E3',1],['2.00e+003',1],['+2.00E+3',1],['002.00e3',1],
    ['.200e4',1],['0.200E4',1],['200e1',1],['20.0E2',1],['2000',1],
    ['2e3',0],['2E+03',0],['2.0e3',0],['0.20E4',0],['2.000E3',0],['2000.',0],
    ['2.00e4',0],['2.00e-3',0],['-2.00e3',0],['2.00e3 m',0],['2.00e3e0',0],['',0]
]);
sigAnswers(sigNumber('3.00'),[
    ['3.00',1],['+3.00',1],['003.00',1],['.00300e3',1],['300E-2',1],
    ['3.00e0',1],['0.300e1',1],['300e-2',1],
    ['3',0],['+03',0],['003',0],['+003',0],['-003',0],['3.0',0],['3.000',0],['+3.0',0]
]);
sigAnswers(sigNumber('+3', '', 1), [['003',1],['+3',1],['+003.0',0],['3E0',1],['3.0e+00',0]]);
sigAnswers(sigNumber('-2.00e-20'),[
    ['−2.00e−20',1],['-0.200E-19',1],['−20.0e-21',1],['-0.0000000000000000000200',1],
    ['−2.0e−20',0],['2.00e-20',0],['−2.01e−20',0],['-2.00e-21',0],['0',0]
]);
sigAnswers(sigNumber('0.00'),[
    ['0',1],['-0.00',1],['+.0e3',1],['−0.00e−20',1],['0e-999',1],
    ['1e-30',0],['−1.00e−30',0],['1e-999',0],['-1.00e-9999999',0],['0.001',0],['',0]
]);
sigAnswers(sigNumber('0.999999999999','',12),[
    ['9.99999999999e-1',1],['1.00000000000',0],['0.999999999998',0]
]);
sigAnswers(sigNumber('2.00e-316'),[['2.00e-316',1],['0.200e-315',1],['2.01e-316',0]]);
sigAnswers(sigNumber('1.000000000e-315','',10),[
    ['10.00000000e-316',1],['9.999999999e-316',0],['1.000000001e-315',0]
]);

// Unit grading is independent. Match numeric precision without losing
// case-sensitive symbols, prefixes, signs, conversion factors or field IDs.
$sci = sigNumber('2.00e-6','m');
sigAnswers($sci,[
    ['2.00e−6 m',1],['2.00 µm',1],["2.00\u{202f}μm",1],['2.00um',1],['0.00200 mm',1],
    ['0.00000200 m',1],['2.00E-3mm',1],['2.0 μm',0],['0.000002 m',0],['2.00 mm',0],
    ['2.00 μs',0],['2.00e-6',0],['-2.00 μm',0]
]);
sigAnswers(sigNumber('2.00e3','eV'),[['2.00e3eV',1],['2.00E+3 eV',1],['2.00e3 V',0],['2e3 eV',0]]);
sigAnswers(sigNumber('-2.00e-6','m'),[['−2.00e−6 m',1],['−2.00 µm',1],['-2.00 μm',1],['2.00 μm',0]]);
sigAnswers(['type'=>'multipart','points'=>4,'prompt'=>'Record both results.',
    'parts'=>[sigNumber('0.200E4'),$sci]],[
    [['2.00e3','2.00 µm'],[1,1]], [['2e3','2.00 μm'],[0,1]],
    [['+2.00e3','2.0 μm'],[1,0]], [['2.00e3 m','2.00e-6'],[0,0]]
]);

// Hand-authored native policies allow a full-precision key for rounding,
// explicit tolerances, or a range. Studio's preflight must still reject
// authored keys which do not demonstrate the exact requested precision.
foreach ([['003',3],['2e3',3],['0.20E4',3],['2.345e3',3],['9.999999999e-316',10]] as [$bad,$digits]) {
    $item = ['worksheetImport'=>true,'approved'=>true] + sigNumber($bad,'',$digits);
    $check = stemStudioCheckDraft($DBH,['questions'=>[$item]],true)[0];
    sigCheck(!empty($check['error']), 'Wrong precision passed preflight for '.$bad);
}
foreach ([
    ['2345','=3',[['2.35e3',1],['2.34e3',0],['2.345e3',0]]],
    ['-2345','=3',[['−2.35e3',1],['−2.34e3',0],['2.35e3',0]]],
    ['0','=3+-0.1',[['0.05',1],['-0.05',1],['0.2',0]]],
    ['2000','=3+-10',[['2.01e3',1],['1.99e3',1],['2.02e3',0],['2e3',0]]],
    ['2000','=3+-1%',[['2.02e3',1],['1.98e3',1],['2.03e3',0],['2.0e3',0]]],
    ['2000','[2,3]',[['2.0e3',1],['2.00e3',1],['2e3',0],['2.000e3',0]]]
] as [$answer,$rule,$examples]) {
    $compiled = stemStudioCompileQuestion(['approved'=>true] + sigNumber('3.00'),true);
    $compiled['control'] = '$answer = '.$answer."\n".'$reqsigfigs = "'.$rule.'"';
    foreach ($examples as [$input,$expected]) {
        $_POST = ['qn0'=>$input];
        $native = stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
        $_POST = [];
        sigCheck(empty($native['errors']) && $native['raw']==[$expected], 'Rounding '.$answer.' '.$rule.' '.$input);
    }
}

// Keep the surrounding native display policies intact as precision
// crosses decimal and power-of-ten boundaries.
foreach ([
    [[0.999999999999,12], '0.999999999999'], [[0.999999999999,11], '1.0000000000'],
    [[9.99999999999e-308,12], '9.99999999999E-308'], [[-1e-315,10], '-1.000000000E-315'],
    [[0.00999999,3], '0.0100'], [[9.99999,3], '10.0'], [[9999,3], '10,000'],
    [[1000,3,',',false,false,true], '1,0overline(0)0'], [[123,5,',',true], '123'],
    [[123,5], '123.00'], [[12345678,4,',',false,true], '1.235*10^(7)'],
    [[['2.345','-2.345','DNE','x','2.34xx10^4'],3], ['2.35','-2.35','DNE','x','2.34*10^4']]
] as [$arguments,$expected]) {
    sigCheck(prettysigfig(...$arguments)===$expected, 'Native precision display '.json_encode($arguments));
}
sigCheck(!preg_match('/Caught error|Warning|Notice|Deprecated/',$engineNoise), substr($engineNoise,0,300));
echo "$checks significant-figure preview, grading, review and teacher-trial checks passed\n";
