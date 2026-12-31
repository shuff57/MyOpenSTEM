<?php
require_once __DIR__.'/worksheetnumericproof.php';
require_once __DIR__.'/worksheetnumberforms.php';
require_once __DIR__.'/worksheetexactratios.php';
require_once __DIR__.'/worksheetconversions.php';

// A teacher preview is explicitly approved for private compilation. This
// must never change the student answer format, including after publication.
// Do not use this copy for approval. The verifier reads the original item.
function stemStudioNumberGradingProof(array $item): ?array {
    if (($item['worksheetImport']??null)!==true || ($item['type']??null)!=='number') return null;
    unset($item['approved'],$item['qid'],$item['sourceWarning'],$item['sourcePointsReview']);
    foreach (['tolerance','units','sigfigs','domainmin','domainmax','figure','variants'] as $key) {
        if (($item[$key]??null)==='') unset($item[$key]);
    }
    return stemStudioNumericProof($item);
}

function stemStudioAllowsFractionAndDecimal(string $prompt): bool {
    return (bool)preg_match('/\b(?:fractions?\s+or\s+decimals?|decimals?\s+or\s+fractions?)\b/iu',$prompt);
}

// Keep the author's decimal key and use a single native calculation box.
// The format flag describes the input contract without revealing the key.
function stemStudioFractionDecimalRules(array $question): array {
    $question['type']='calculated';
    // The general calculation preview rounds the value it displays and
    // assumes a different grammar for signs. Use the exact field's tip.
    $question['control'].="\n".'$answerformat = "fracordec,studioexact"'."\n".'$abstolerance = 0'."\n".'$hidepreview = true';
    $hint=_('Enter an integer, a fraction, or an exact decimal. Do not round.');
    $box="\n\n".'$answerbox';
    $question['text']=str_replace($box,' '.encodeQuickQuestionText($hint).$box,$question['text']);
    return $question;
}
