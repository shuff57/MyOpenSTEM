<?php
require_once __DIR__.'/worksheetresponseplan.php';
require_once __DIR__.'/worksheetreferences.php';
require_once __DIR__.'/worksheetreading.php';
require_once __DIR__.'/stemstudioangleredraw.php';

// Mirrors sourceFigureIssue in stemstudio-figure-context.js. Evidence of a
// detached picture survives autosave, even for older cards without a layout.
// A teacher can still assign a self-contained revision after review.
function stemStudioRequiresSourceFigure(array $item): bool {
    if (empty($item['worksheetImport']) || !empty($item['diagram']['id']) || !empty($item['figure']) ||
        in_array($item['type']??null,['plantcell','flower3d','figureviews','figuretarget','figuregrid','figurepoints','figuretriangle','figureangle','figuremolecule'],true)) return false;
    if (stemStudioNakedAngle($item)) return true;
    $layout=$item['responseLayout']??[];
    $missing=!empty($item['missingImage']) ||
        (is_string($item['sourceWarning']??null) && preg_match('/\bmissing figure\b/i',$item['sourceWarning'])) ||
        (is_string($item['referenceKey']??null) && preg_match('/^No (?:cell )?diagram was supplied\b/i',$item['referenceKey'])) ||
        (is_int($layout['owner']??null) && $layout['owner']>0) || stemStudioSourceRect($layout['figureBox']??null);
    if (!$missing && is_array($layout['fields']??null)) {
        foreach ($layout['fields'] as $field) {
            if (stemStudioSourceRect($field['box']??null)) {
                $missing=true;
                break;
            }
        }
    }
    if (stemStudioMissingReadingFigure($item,$missing)) return true;
    if (!$missing) return false;
    if (!empty($item['missingImage']) && stemStudioInventoryGraphicDemand($item)) return true;
    $parts=($item['type']??null)==='multipart' && is_array($item['parts']??null)?$item['parts']:[];
    foreach ([$item,...array_values($parts)] as $row) {
        if (!is_string($row['prompt']??null)) continue;
        $text=trim(preg_replace('/\s+/u',' ',$row['prompt']));
        if (preg_match('/\b(?:use|using|from|read|see|refer to|look at|shown in|according to|based on) (?:the |this )(?:given |following |provided )?(?:graph|diagram|figure|illustration|picture|image|drawing|plot|chart)\b(?! (?:you|that you|to be drawn)\b| of (?:y|f\(x\)) ?=)/i',$text) ||
            preg_match('/\b(?:graph|diagram|figure|illustration|picture|image|drawing|plot|chart) (?:above|below|shown|at (?:the )?(?:left|right))\b/i',$text)) return true;
        if (!$parts && empty($item['variants']) && stemStudioAnglePrompt(preg_replace('/\bEnter the angle as a number without the degree sign\.$/i','',$text))) return true;
    }
    return false;
}
