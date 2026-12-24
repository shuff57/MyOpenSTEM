<?php
require_once __DIR__.'/worksheetpractice.php';

// Read the original separately from the proposed card. The page comparator
// already sees both images. Never send the first reader's grid settings or
// generated sample points as the requested evidence.
const STEM_STUDIO_LINE_AUDIT = <<<'AUDIT'
For lineSource, read the ORIGINAL student page only. Copy the printed exercise label, including its number. Use blankUnit=true only for one line y = (m/d)x + b to graph on an empty centered Cartesian grid with one square per unit on both axes. Independently count the squares between printed numbers on both axes. Require equally spaced labels at every 1, 2, 5 or 10 units, the same on both axes (zero can be omitted). Return this interval as numberEvery. The printed numbers must match the count of unit squares from zero. Read xmax and ymax as the outermost positive numbered ticks, with matching negative bounds. Do not count unnumbered arrow extensions. Return openFrame=true only if the original rules extend one unnumbered square beyond the final numbered intersections on all four sides, with no outer boundary lines. On a card marked openFrame the student board extends every rule and axis one square beyond the shown redraw without adding selectable intersections. Reject a missing, additional or unequal extension. Read the signed numerator m, positive denominator d (1 for integer slope), and signed intercept b (0 if absent) from the original equation. For a horizontal line y = b, use m=0, d=1 and the printed constant b. Set requireIntercept only if the student must explicitly plot, mark or label the y-intercept. For unclear, unrelated, marked, differently scaled or unlabeled grids use blankUnit=false, label="", all integers 0 and requireIntercept=false. Never infer a missing label or a scale from a proposed redraw.
On a blank numbered unit grid for graphing a line, compare the coordinate range, every square, axes, numeric scale and label intervals. If those agree exactly, an optional 0 at the origin or a short tick at an existing grid intersection is a styling difference. A tick between intersections, changed unit, missing nonzero number, added plotted point, omitted task, or extra working space that changes the selectable range is a mismatch. Check that the title and all shared directions are present even when the equations are correct.
AUDIT;

function stemStudioLineSourceSchema(): array {
    $fields=['label'=>['type'=>'string'],'blankUnit'=>['type'=>'boolean'],'openFrame'=>['type'=>'boolean'],'requireIntercept'=>['type'=>'boolean']]+
        array_fill_keys(['numberEvery','xmax','ymax','m','d','b'],['type'=>'integer']);
    return ['type'=>'object','additionalProperties'=>false,'properties'=>$fields,'required'=>array_keys($fields)];
}

function stemStudioAuditedLineFamily(array $item): ?array {
    if (!empty($item['sourceWarning']) || !empty($item['sourceDetached']) || !stemStudioProofSourceChecked($item) ||
        !isset($item['diagram']['originalCrop']['id']) || !stemStudioSourceRect($item['responseLayout']['figureBox']??null) ||
        stemStudioResponseSpaces($item)!==[] ||
        isset($item['sketch']) || !stemStudioSourceReady($item)) return null;
    $family=stemStudioLinearFamily($item);
    if (!$family) return null;
    $stride=$family['labelStride'];
    // A final label on each end anchors the measured number of squares.
    if (!$stride || $family['xmax']%$stride || $family['ymax']%$stride) return null;
    return $family+['numberEvery'=>$stride];
}

// Only called on freshly assembled, twice-read inventory rows. A cached
// draft or a browser submission can never request a new source check.
function stemStudioApplyLineAudit(array &$item,array $row,array $check): void {
    $read=$check['lineSource']??null;
    if (($row['kind']??null)!=='grid' || ($row['parts']??null)!==[] ||
        ($read['blankUnit']??null)!==true || !is_string($read['label']??null) || trim($row['label'])==='' ||
        rtrim(trim($read['label']),'.)')!==rtrim(trim($row['label']),'.)') ||
        !stemStudioSourcePass($check) || ($check['responseCount']??null)!==1 ||
        array_intersect(array_keys($item),['approved','answerSeal','answerCheck','referenceKey','linePractice','lineVersions']) ||
        !($family=stemStudioAuditedLineFamily($item))) return;
    if (($read['openFrame']??null)!==($family['openFrame']??false)) return;
    $original=$family['rows'][0];
    foreach (['m','d','b','xmax','ymax','numberEvery','requireIntercept'] as $field)
        if (($read[$field]??null)!==($original[$field]??$family[$field])) return;
    $trial=$item;
    $pair=stemStudioLineExample($original,$family['ymax']);
    $trial['referenceKey']='Plot ('.str_replace(';',') and (',$pair).'). Draw a straight line through them.';
    if (!stemStudioPracticeLineReference($trial['referenceKey'],$family)) return;
    stemStudioPracticeOptions($trial,true);
    $trial['answerCheck']='line-points';
    $trial['answerSeal']=stemStudioAnswerSeal($trial);
    if ($trial['answerSeal']===null) return;
    stemStudioUpdateVerification($trial);
    if (!empty($trial['verified'])) $item=$trial;
}

function stemStudioCheckedLinePoints(array $item): bool {
    if (($item['linePractice']??null)!==true || !is_string($item['referenceKey']??null) ||
        ($item['responseLayout']['fields'][0]['kind']??null)!=='drawing') return false;
    $family=stemStudioAuditedLineFamily($item);
    return $family && stemStudioPracticeLineReference($item['referenceKey'],$family);
}
