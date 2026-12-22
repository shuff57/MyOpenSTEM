<?php
require_once __DIR__.'/worksheetnumericproof.php';
require_once __DIR__.'/worksheetpolysubstitution.php';

// Format only a compiler copy of a complete, recognized exercise. Keep
// the editor text, source evidence, answer and grading controls separate.
function stemStudioProofDisplay(string $prompt): string {
    $proof=stemStudioSolveNumericPrompt($prompt);
    if (!$proof && !stemStudioSubstitutionProof($prompt)) return stemStudioIntegerDisplay($prompt);

    // Work on the original line endings and section heading. The solvers
    // can discard those for arithmetic, but the student still needs them.
    preg_match('/^[ \t\r\n]*(?:section +[a-z][.:]? *[\r\n]+ *)?/i',$prompt,$prefix);
    $task=substr($prompt,strlen($prefix[0]));
    if (($proof['kind']??'')==='Integer arithmetic') return $prefix[0].stemStudioIntegerDisplay(stemStudioFencedOperands($task));

    // A pair of emphasis markers must end within the direction, never
    // inside an expression where asterisks have mathematical meaning.
    if (preg_match('/^\*\*([^*\r\n]+)\*\*(?=[.:]?[ \r\n])/',$task,$bold)) {
        $task=$bold[1].substr($task,strlen($bold[0]));
    }
    $heading='(?:evaluate each function|solve (?:each (?:equation|proportion)|'.
        'the (?:equation|proportion|following equations)|for [a-z]))';
    if (!preg_match('/^('.$heading.'(?: *\(answers [a-z ]+\)|\. +some [a-z ,]+ answers)?[.:]?[ \r\n]+)'.
        '([^\r\n]+?)([ \t\r\n]*)$/iD',$task,$parts) ||
        ($bold && !str_starts_with($parts[1],$bold[1]))) return $prompt;

    // These are whole math spans certified by the full-prompt parsers.
    // Never feed a rendered string back to a solver or join separate spans.
    $math=static function (string $span): string {
        $span=preg_replace('~^( *)(?:\\\\\((.+)\\\\\)|\\\\\[(.+)\\\\\]|\$([^$]+)\$)( *)$~D',
            '$1$2$3$4$5',$span);
        $span=stemStudioProofQuotients(str_replace('−','-',$span));
        $span=strtr($span,['-'=>'−','*'=>'×','·'=>'×','⋅'=>'×','\cdot'=>'×','\times'=>'×',
            '\left|'=>'|','\right|'=>'|']);
        $span=preg_replace_callback('/ *\^ *(?:\{([1-6])\}|([1-6]))/',
            static fn(array $m): string => [1=>'¹','²','³','⁴','⁵','⁶'][$m[2]??$m[1]],$span);
        // A shift outside the exponent must stay outside it. Keep signed
        // and variable powers legible without relying on a TeX renderer.
        return preg_replace('/ *\^ *(?:\{([^{}]+)\}|([a-z]))/i','^($1$2)',$span);
    };
    $body=$parts[2];
    if (preg_match('/^([^,;:]+)([,;:] *(?:find|evaluate|calculate) +)([^,;:]+?)([.?]?)$/iD',$body,$function)) {
        $body=$math($function[1]).$function[2].$math($function[3]).$function[4];
    } else {
        $body=$math($body);
    }
    return $prefix[0].$parts[1].$body.$parts[3];
}
