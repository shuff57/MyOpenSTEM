<?php
// Only the native player marks these directions. Consume each marker once
// so later worksheet edits survive another save, validation or export.
function stemStudioPaperSpecimen(DOMDocument $doc, DOMXPath $xpath): void {
    foreach ($xpath->query('//p[starts-with(@class,"studio-")]') as $help) {
        $kind = $help->getAttribute('class');
        if ($kind === 'studio-molecule-response' && $xpath->query('.//input[@type="text"]',$help)->length === 1) {
            // The paper diagram already supplies one line for every task.
            // Remove only a live player's wire-format input, once.
            $diagram=$xpath->query('preceding-sibling::*[1][@class="studio-molecule-paper"]',$help)->item(0);
            if (!$diagram) continue;
            $instructions=$xpath->query('preceding-sibling::*[1][self::p]', $diagram)->item(0);
            if ($instructions && $instructions->childNodes->length === 1 &&
                $instructions->textContent === 'Rotate the model and answer the questions.') {
                $instructions->textContent=_('Use the diagram to answer the questions.');
            }
            $help->parentNode->removeChild($help);
            continue;
        }
        if (preg_match('/^studio-specimen-(plantcell|flower3d)-(10|[0-9])$/D', $kind, $match)) {
            $flower = $match[1] === 'flower3d';
            $count = (int)$match[2];
            $directions = $flower ? _('Use the numbered descriptions of the flower model.') :
                _('Use the numbered descriptions of the plant cell model.');
            if (!$count) {
                $directions = $flower ? _('Read about the parts of the flower.') : _('Read about the parts of the plant cell.');
            } else {
                $directions .= ' ' . ($count === 1 ? _('Write one part number.') :
                    sprintf(_('Write %d different part numbers in any order, separated by commas.'), $count));
            }
            // Preserve authored directions. Only these two catalog starters
            // refer to the 3D viewer rather than the numbered descriptions.
            $prompt = $xpath->query('preceding-sibling::*[1][self::p]', $help->parentNode)->item(0);
            if ($prompt && $prompt->childNodes->length === 1 && $prompt->firstChild instanceof DOMText) {
                if ($flower && $prompt->textContent === 'On the 3D flower, select the part that develops into the fruit and the part that develops into a seed.') {
                    $prompt->textContent = _('Identify the part that develops into the fruit and the part that develops into a seed.');
                } elseif (!$flower && $prompt->textContent === 'In the 3D cell, select the organelle that captures light for photosynthesis and the one that produces most ATP during aerobic respiration.') {
                    $prompt->textContent = _('Identify the organelle that captures light for photosynthesis and the one that produces most ATP during aerobic respiration.');
                }
            }
        } elseif ($kind === 'studio-location') {
            $directions = _('Mark one point with an X, or write its position as percentages across and down from the top left of the image.');
            $image = $xpath->query('following-sibling::*[1][self::img]', $help)->item(0);
            // A fixed width and print height limit can letterbox a tall
            // picture. Keep its edges aligned with the percentage scale.
            if ($image) $image->setAttribute('style', 'display:block;max-width:100%;height:auto;outline:1px solid #777');
        } elseif ($kind === 'studio-angle-measure') {
            $directions = _('Use a protractor on the diagram. Write the measure in whole degrees from 0° to 180°.');
        } elseif (preg_match('/^studio-angle-draw-(left|right)-([15])$/D', $kind, $match)) {
            $directions = $match[2] === '5' ?
                _('Use a protractor to draw the angle. Write its measure from 0° to 180° in steps of 5°.') :
                _('Use a protractor to draw the angle. Write its measure in whole degrees from 0° to 180°.');
            // A neutral starting ray and working space. The second ray is
            // always drawn by the student, never derived from the key.
            $right = $match[1] === 'right';
            $ray = $doc->createElement('div');
            $ray->setAttribute('style', 'height:9em;position:relative;width:42%;border-bottom:2px solid black;margin-left:' .
                ($right ? '50%' : '8%'));
            $dot = $ray->appendChild($doc->createElement('span'));
            $dot->setAttribute('style', 'position:absolute;bottom:-5px;border:4px solid black;border-radius:50%;' .
                ($right ? 'left' : 'right') . ':-4px');
            $help->parentNode->appendChild($ray);
        } else {
            continue;
        }
        $help->textContent = $directions;
        $help->removeAttribute('class');
    }

    // Keep each bank local to its diagram. A separator distinguishes
    // adjacent multiword choices after removing the draggable buttons.
    $previous = null;
    foreach ($xpath->query('//*[@class="studio-label"]') as $label) {
        $group = $label->parentNode;
        if ($group !== $previous) {
            $previous = $group;
            $group->insertBefore($doc->createElement('strong', _('Word bank')), $label);
            $intro = $group->firstChild;
            if ($intro instanceof DOMText && $intro->data === 'Cross Tt × Tt. Enter each genotype or drag a label to each cell.') {
                $intro->data = _('Cross Tt × Tt. Write one genotype in each cell. A choice may be used more than once.');
            }
            $prefix = ' ';
        } else {
            $prefix = ' · ';
        }
        $group->replaceChild($doc->createTextNode($prefix . $label->textContent . ' '), $label);
    }
}
