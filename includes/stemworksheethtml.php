<?php

// A worksheet is a snapshot of the visible prompt. Never copy engine controls,
// arbitrary attributes, scripts, hidden hints or links into a printable document.
function stemWorksheetDom(string $html): DOMDocument {
    $doc = new DOMDocument();
    $doc->loadHTML('<!doctype html><html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>',
        LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    return $doc;
}

function stemWorksheetBody(DOMDocument $doc): string {
    $result = '';
    foreach ($doc->getElementsByTagName('body')->item(0)->childNodes as $node) {
        $result .= $doc->saveHTML($node);
    }
    return trim($result);
}

// Only these public, static types of question artwork can be used. In particular
// never turn an image from an imported document into an arbitrary authenticated GET.
function stemWorksheetImagePath(string $url): ?string {
    global $imasroot;
    $base = (string)$imasroot;
    if (preg_match('/^#stem-worksheet-figure-[a-f0-9]{64}$/D', $url)) return $url;
    if (!str_starts_with($url, $base . '/')) return null;
    $path = substr($url, strlen($base));
    if (in_array($path, ['/img/stem-worksheet-grid.svg', '/img/stem-worksheet-coordinates.svg'], true) ||
        preg_match('~^/(?:img/(?:studio|quickscience)|assessment/qimages|filter/graph/imgs)/[a-zA-Z0-9_-][a-zA-Z0-9_.-]*\.(?:png|jpe?g|gif|webp)$~iD', $path)) {
        return $path;
    }
    return null;
}

function stemWorksheetStyleRules(DOMElement $node): string {
    return preg_replace('/\s+|\/\*.*?\*\//s', '', strtolower($node->getAttribute('style')));
}

function stemWorksheetHidden(DOMElement $node): bool {
    $styles = stemWorksheetStyleRules($node);
    return $node->hasAttribute('hidden') || $node->hasAttribute('inert') ||
        $node->tagName === 'input' && strtolower(trim($node->getAttribute('type'))) === 'hidden' ||
        preg_match('/(?:^|;)(?:display:none|visibility:(?:hidden|collapse)|content-visibility:hidden)/', $styles) ||
        preg_match('/(?:^|\s)(?:hidden|d-none|drawtools|seqscoreresult|hint|showhint|solution|answerkey|answer-key|correctanswer|teacher(?:-only)?|teacher-notes?|private|feedback|scoring|question-part-points)(?:\s|$)/i',
            $node->getAttribute('class'));
}

function stemWorksheetVisuallyHidden(DOMElement $node): bool {
    return preg_match('/(?:^|\s)(?:sr-only|visually-hidden|screenreader)(?:\s|$)/i', $node->getAttribute('class')) ||
        preg_match('/(?:^|;)(?:opacity:0*(?:\.0+)?%?(?:!important)?(?:;|$)|font-size:0(?:px|pt|em|%)?(?:!important)?(?:;|$)|color:(?:transparent|white\b|#fff(?:fff)?\b|rgba\([^\)]*,0\))|text-indent:-|clip:|clip-path:|(?:top|left):-\d{3,}|transform:scale\(0\))/',
            stemWorksheetStyleRules($node));
}

// Native response fields sometimes include an empty equation preview.
// Accept only the matching placeholder, never a second field or caption.
function stemWorksheetTextEntry(DOMElement $node): bool {
    $field = $node->firstChild;
    if ($node->tagName !== 'span' || !($field instanceof DOMElement) ||
        $field->tagName !== 'input' || $field->getAttribute('type') !== 'text') return false;
    // A fixed value can be part of the problem. Keep it on hold.
    if ($field->hasAttribute('readonly') || $field->hasAttribute('disabled')) return false;
    $preview = $field->nextSibling;
    if (!$preview) return true;
    return $preview instanceof DOMElement && $preview->tagName === 'span' &&
        !$preview->nextSibling && !$preview->hasChildNodes() && $preview->attributes->length === 1 &&
        preg_match('/^qn([0-9]+)$/D', $field->getAttribute('id'), $id) &&
        $preview->getAttribute('id') === 'p' . $id[1];
}

// Only discard inline formatting we understand. Unknown visibility effects,
// including custom properties and escaped declarations, require a paper copy.
function stemWorksheetSafeFormatting(DOMElement $node, bool $entryWrapper = false): bool {
    $style = stemWorksheetStyleRules($node);
    $entry = $entryWrapper && stemWorksheetTextEntry($node);
    $pin = preg_match('/\bstudio-answer-pin\b/', $node->getAttribute('class'));
    $canvas = preg_match('/\b(?:canvasbg|drawcanvasholder)\b/', $node->getAttribute('class'));
    foreach (explode(';', $style) as $rule) {
        if ($rule === '') continue;
        if (!str_contains($rule, ':')) return false;
        [$name, $value] = explode(':', str_replace('!important', '', $rule), 2);
        $safe = match ($name) {
            'align-items' => $entry && $value === 'center',
            'flex-wrap' => $entry && $value === 'wrap',
            'gap' => $entry && preg_match('/^[0-9]{1,2}px$/D', $value),
            'display' => in_array($value, ['block', 'inline', 'inline-block', 'flex', 'inline-flex', 'grid', 'table', 'table-cell'], true),
            'position' => in_array($value, ['static', 'relative'], true) || (($pin || $canvas) && $value === 'absolute'),
            'left', 'top' => ($pin && preg_match('/^\d{1,3}(?:\.\d+)?%$/D', $value)) ||
                ($canvas && in_array($value, ['0', '0px'], true)),
            'z-index' => $canvas && ctype_digit($value),
            'transform' => $pin && preg_match('/^translate\(-?[\d.]+%,-?[\d.]+%\)$/D', $value),
            'width', 'height', 'max-width', 'max-height', 'min-width', 'min-height' =>
                $value === 'auto' || preg_match('/^[1-9]\d*(?:\.\d+)?(?:px|pt|%|em|ch|rem|in|cm)$/D', $value),
            'overflow', 'overflow-x', 'overflow-y' => in_array($value, ['auto', 'visible', 'scroll'], true),
            'overflow-wrap', 'word-break' => $value === 'normal',
            'hyphens' => $value === 'none',
            'color' => in_array($value, ['black', '#000', '#000000', 'navy', 'blue', 'red', 'green', 'maroon', 'purple'], true),
            'background', 'background-color' => in_array($value, ['white', '#fff', '#ffffff', 'transparent'], true),
            'font-size' => preg_match('/^(?:(?:[89]|[1-9]\d)(?:px|pt)|[12](?:\.\d+)?(?:em|rem)|(?:[89]\d|1\d\d)%)$/D', $value),
            'opacity' => in_array($value, ['1', '100%'], true),
            'align', 'caption-side', 'text-align', 'font-weight', 'font-style', 'font-family', 'white-space', 'vertical-align',
            'list-style-type', 'list-style-position', 'border-collapse', 'border-spacing', 'float', 'clear',
            'padding', 'padding-left', 'padding-top', 'padding-bottom', 'padding-right',
            'margin', 'margin-left', 'margin-top', 'margin-bottom', 'margin-right', 'text-decoration',
            'border', 'border-top', 'border-bottom', 'border-left', 'border-right', 'border-style', 'border-width' =>
                !preg_match('/[\\\\(){}]|-\d/', $value) && strlen($value) <= 100,
            default => false,
        };
        if (!$safe) return false;
    }
    return true;
}

function stemWorksheetUnavailable(): string {
    return '<span class="worksheet-unsupported">' . htmlspecialchars(_('Paper replacement needed')) . '</span>';
}

// The engine can arrange the same choices in a row, inline or in multiple
// columns. Give them one continuous letter sequence in their displayed order.
function stemWorksheetChoiceLists(DOMXPath $xp): void {
    foreach ($xp->query('//*[starts-with(@id,"qnwrap")][@role="group" or @role="radiogroup"]') as $group) {
        $parts = $xp->query('./div[@class="choice"] | ./span[@class="inline-choice"] | ' .
            './div[@class="match"]/*[self::ol or self::ul]/li[.//input[@type="radio" or @type="checkbox"]]', $group);
        if ($parts->length < 2) continue;
        $doc = $group->ownerDocument;
        $list = $doc->createElement('ol');
        $list->setAttribute('type', 'A');
        $first = $parts->item(0);
        $group->insertBefore($list, $first->tagName === 'li' ? $first->parentNode->parentNode : $first);
        foreach ($parts as $part) {
            $li = $list->appendChild($doc->createElement('li'));
            while ($part->firstChild) $li->appendChild($part->firstChild);
            $part->parentNode->removeChild($part);
        }
        foreach ($xp->query('./div[@class="match"][not(.//li) and not(normalize-space()) and not(.//*[not(self::ol or self::ul)])]', $group) as $empty) {
            $empty->parentNode->removeChild($empty);
        }
        if ($group->tagName === 'span') {
            $block = $doc->createElement('div');
            $block->setAttribute('role', $group->getAttribute('role'));
            while ($group->firstChild) $block->appendChild($group->firstChild);
            $group->parentNode->replaceChild($block, $group);
        }
    }
}

// Keep the visible sector labels and shares as an editable, accessible table.
// The browser draws a printable chart from those rows, without network calls.
function stemWorksheetPie(DOMElement $node, string $control): ?DOMElement {
    $data = json_decode($node->getAttribute('data-pie'), true);
    if (!is_array($data) || !array_is_list($data) || count($data) < 2 || count($data) > 8) return null;
    // Match this exact set of sectors to the chart generated by Studio.
    // A valid renderer script elsewhere in the question does not establish
    // that an arbitrary data attribute is part of the visible chart.
    foreach ($data as $row) {
        if (!is_array($row) || !array_is_list($row) || count($row) !== 2 || !is_string($row[0]) ||
            mb_strlen($row[0]) > 120 || (!is_int($row[1]) && !is_float($row[1])) || !is_finite($row[1]) ||
            $row[1] < 0 || $row[1] > 100) return null;
    }
    $percents = implode(',', array_map('json_encode', array_column($data, 1)));
    $names = implode(',', array_map('quoteQuickQuestionString', array_column($data, 0)));
    $line = '$stemchart = piechart(array(' . $percents . '),array(' . $names . '),340,210)';
    if (substr_count($control, '$stemchart') !== 1 || !in_array($line, preg_split('/\R/', $control), true)) return null;
    $doc = $node->ownerDocument;
    $table = $doc->createElement('table');
    $table->setAttribute('class', 'worksheet-pie');
    $head = $table->appendChild($doc->createElement('thead'))->appendChild($doc->createElement('tr'));
    foreach ([_('Sector'), _('Label'), _('Percent')] as $title) {
        $head->appendChild($doc->createElement('th'))->appendChild($doc->createTextNode($title));
    }
    $body = $table->appendChild($doc->createElement('tbody'));
    $total = 0;
    foreach ($data as $index => $values) {
        $total += $values[1];
        $row = $body->appendChild($doc->createElement('tr'));
        foreach ([chr(65 + $index), $values[0], $values[1] . '%'] as $label) {
            $row->appendChild($doc->createElement('td'))->appendChild($doc->createTextNode($label));
        }
    }
    return abs(100 - $total) <= 0.41 ? $table : null;
}

function stemStudioWorksheetHtml(string $html, bool $blankGraph = false, bool $coordinatePlane = false,
    string $origin = 'preview', ?string $pieControl = null, ?string $studentAlt = null, ?array &$staticDrawing = null,
    ?array &$blankPlot = null): string {
    global $imasroot;
    if (trim($html) === '') return '';
    // Inspect the original nodes before stripping attributes. Sanitizing first
    // would turn aria-hidden, for example, into visible text.
    $doc = stemWorksheetDom($html);
    $xp = new DOMXPath($doc);
    $native = $origin === 'native';
    if ($pieControl !== null && (!$native || $xp->query('//*[@data-pie]')->length !== 1)) return stemWorksheetUnavailable();
    $class = 'contains(concat(" ", normalize-space(@class), " "), "%s")';
    // A question stylesheet can hide arbitrary answer-bearing nodes. Removing
    // the stylesheet alone would reveal them. Require a paper replacement.
    if ($xp->query('//style | //link[@rel]')->length) return stemWorksheetUnavailable();
    // Removing hidden fields or captions must never turn a mixed wrapper
    // into a single response. Check its original shape and the cleaned one.
    $entryWrappers = [];
    if ($native) {
        foreach ($xp->query('//body//span[@style and input[@type="text"]]') as $node) {
            if (stemWorksheetTextEntry($node)) $entryWrappers[] = $node;
        }
    }
    // Inspect the complete drawing before removing any hidden subtree.
    // A partially cleaned picture could silently change a graph or a label.
    if ($native && $staticDrawing !== null) {
        require_once __DIR__ . '/stemworksheetdrawing.php';
        $staticDrawing = StemWorksheetDrawing::prepare($xp, $html);
    }
    foreach ($xp->query('//comment() | //processing-instruction() | //template | //noscript | //title | //head//script') as $node) {
        $node->parentNode->removeChild($node);
    }
    // Studio's legacy plain chart preview can show its accessibility text.
    // No imported or exportable document may promote concealed alternatives.
    if ($origin === 'preview') {
        foreach ($xp->query('//*[' . sprintf($class, ' studio-chart ') . ']') as $chart) {
            if ($xp->query('.//img', $chart)->length) continue;
            foreach ($xp->query('.//embed[@script or @sscr]', $chart) as $embed) $embed->parentNode->removeChild($embed);
            foreach ($xp->query('.//*[@class="sr-only"]', $chart) as $alternative) $alternative->removeAttribute('class');
        }
    }
    // A visible label can launch the picker even when the field or its
    // wrapper is hidden. Remember both forms of association while intact.
    $files = '//body//input[translate(@type,"FILE","file")="file"]';
    $fileIds = $fileLabels = [];
    foreach ($xp->query($files) as $upload) {
        if ($upload->getAttribute('id') !== '') $fileIds[$upload->getAttribute('id')] = true;
        $label = $xp->query('ancestor::label[1]', $upload)->item(0);
        if ($label) $fileLabels[] = $label;
    }
    foreach ($xp->query('//body//*') as $node) {
        if (stemWorksheetHidden($node)) $node->parentNode->removeChild($node);
    }
    $needsPaper = false;
    foreach ($xp->query($files) as $upload) {
        $needsPaper = true;
        $upload->parentNode->removeChild($upload);
    }
    foreach ($xp->query('//body//label') as $label) {
        if (isset($fileIds[$label->getAttribute('for')]) || in_array($label, $fileLabels, true)) $needsPaper = true;
    }
    foreach ($xp->query('//body//*[@style or @class]') as $node) {
        if (stemWorksheetVisuallyHidden($node)) $node->parentNode->removeChild($node);
    }
    // A student can open a disclosure after making a prediction. Neither
    // dropping the observation nor printing it early preserves the task.
    foreach ($xp->query('//body//*[@popover] | //details[not(@open)] | //dialog[not(@open)]') as $node) {
        $needsPaper = true;
        $node->parentNode->removeChild($node);
    }
    // aria-hidden content can still be visible to a sighted student. Preserve
    // plain blank cells and spacer rows (including their spans) but never
    // reveal a value or drop a potential diagram without warning.
    foreach ($xp->query('//body//*[@aria-hidden]') as $node) {
        if (strtolower(trim($node->getAttribute('aria-hidden'))) !== 'true') continue;
        if (preg_match('/\S/u', $node->textContent) ||
            $xp->query('descendant-or-self::*[not(self::tr or self::td or self::th or self::div or self::span) or ' .
                '@*[not(name()="aria-hidden" or name()="rowspan" or name()="colspan")]]', $node)->length) {
            $needsPaper = true;
            $node->parentNode->removeChild($node);
        } else {
            $node->removeAttribute('aria-hidden');
        }
    }
    foreach ($xp->query('//body//*[@style]') as $node) {
        if (!stemWorksheetSafeFormatting($node, in_array($node, $entryWrappers, true))) return stemWorksheetUnavailable();
    }
    if ($origin !== 'preview') {
        $pies = $xp->query('//*[@data-pie]');
        if ($pieControl !== null && $pies->length !== 1) return stemWorksheetUnavailable();
        foreach ($pies as $node) {
            if ($pieControl === null || $node->tagName !== 'div' || $node->hasChildNodes() ||
                $node->getAttribute('class') !== 'piechart' || !$xp->query('parent::div[@class="studio-chart"]', $node)->length ||
                !($table = stemWorksheetPie($node, $pieControl))) return stemWorksheetUnavailable();
            $node->parentNode->replaceChild($table, $node);
        }
    }
    // A graph conversion also strips roles and event handlers. Check the
    // original drawing, including each embed, while those are still visible.
    $drawing = '//*[' . sprintf($class, ' drawcanvas ') . ']';
    if ($xp->query($drawing . '/descendant-or-self::*[@role or @contenteditable or @tabindex or @*[starts-with(name(),"on")]]')->length) {
        return stemWorksheetUnavailable();
    }
    // Converting an embed discards its source visibility attributes. Convert
    // only after removing hidden content and only for native engine output.
    if ($native) {
        foreach ($xp->query('//embed[@script or @sscr]') as $embed) {
            if ($coordinatePlane && $xp->query('ancestor::*[' . sprintf($class, ' drawcanvas ') . ']', $embed)->length) continue;
            if (strtolower($embed->getAttribute('type')) !== 'image/svg+xml') continue;
            $rendered = forcefiltergraph($doc->saveHTML($embed));
            $image = stemWorksheetDom($rendered)->getElementsByTagName('img')->item(0);
            if ($image) $embed->parentNode->replaceChild($doc->importNode($image, true), $embed);
        }
    }
    foreach ($xp->query($drawing) as $element) {
        $background = $element->getElementsByTagName('img')->item(0);
        if ($element->tagName !== 'div' || $element->getAttribute('class') !== 'drawcanvas' ||
            $xp->query('.//*[not(self::div or self::span or self::img or self::canvas or self::embed)]', $element)->length ||
            $xp->query('.//text()[normalize-space()]', $element)->length ||
            $element->getElementsByTagName('img')->length > 1 ||
            (!$coordinatePlane && $xp->query('.//embed', $element)->length) ||
            ($native && !$background && !$coordinatePlane && !$blankGraph)) return stemWorksheetUnavailable();
        if (!$native && $origin !== 'preview') {
            // Keep a legacy drawing's image for the teacher. Its interactive
            // behavior cannot be verified from a file or directions alone.
            $warning = $doc->createElement('span', _('Paper replacement needed'));
            $warning->setAttribute('class', 'worksheet-unsupported');
            $element->parentNode->insertBefore($warning, $element);
        }
        $image = $background && !$blankGraph && !$coordinatePlane ? $background->cloneNode(true) : $doc->createElement('img');
        if (!$image->hasAttribute('src')) {
            $image->setAttribute('src', $imasroot . ($coordinatePlane ? '/img/stem-worksheet-coordinates.svg' : '/img/stem-worksheet-grid.svg'));
        }
        $element->parentNode->replaceChild($image, $element);
    }
    // Check the DOM after invisible content and comments are gone. Keep a
    // durable marker so reopening the sanitized project stays blocked.
    foreach ($xp->query('//body//script | //iframe | //canvas | //object | //embed | //applet | //svg | //audio | //video | //math | //button[not(@class="studio-label")]') as $node) {
        $needsPaper = true;
        $node->parentNode->removeChild($node);
    }
    // A marker inside a table, list or control may vanish during cleanup.
    // Check for one already in the project before flattening controls.
    if ($xp->query('//*[' . sprintf($class, ' worksheet-unsupported ') . ']')->length) $needsPaper = true;
    $bank = null;
    foreach ($xp->query('//button[@class="studio-label"]') as $label) {
        if ((!$native && $origin !== 'preview') || !$xp->query('ancestor::*[' . sprintf($class, ' studio-diagram ') . ']', $label)->length) {
            return stemWorksheetUnavailable();
        }
        // The native diagram renders draggable choices after the numbered
        // positions. Label this group before the button boundaries are lost.
        $first = $bank !== $label->parentNode;
        if ($first) {
            $bank = $label->parentNode;
            $title = $doc->createElement('strong');
            $title->appendChild($doc->createTextNode(_('Word bank')));
            $bank->insertBefore($title, $label);
        }
        $bank->replaceChild($doc->createTextNode(($first ? '   ' : '  ·  ') . $label->textContent), $label);
    }
    if ($native) stemWorksheetChoiceLists($xp);
    // Inspect only visible native widgets, before converting fields to blanks.
    // A saved worksheet and its student-facing HTML never contain a plot spec.
    if ($native && $blankPlot !== null && !$needsPaper && str_contains($html, 'stem-')) {
        require_once __DIR__ . '/stemworksheetblankplot.php';
        $blankPlot = StemWorksheetBlankPlot::collect($xp);
    }
    foreach ($xp->query('//input | //select | //textarea | //button') as $element) {
        $type = strtolower($element->getAttribute('type'));
        if (in_array($type, ['button', 'submit', 'reset', 'image', 'range', 'color'], true)) return stemWorksheetUnavailable();
        $line = in_array($element->tagName, ['select', 'textarea'], true) ||
            ($element->tagName === 'input' && !in_array($type, ['hidden', 'checkbox', 'radio', 'button', 'submit', 'reset'], true));
        $label = $line ? ' __________ ' : '';
        if ($element->tagName === 'select' && !$xp->query('ancestor::*[' . sprintf($class, ' match ') . ']', $element)->length) {
            $options = [];
            foreach ($element->getElementsByTagName('option') as $option) {
                $text = trim($option->textContent);
                if (!$option->hasAttribute('disabled') && $text !== '' && $option->getAttribute('value') !== '-') $options[] = $text;
            }
            if ($options) $label .= '(' . implode(' / ', $options) . ') ';
        }
        $element->parentNode->replaceChild($doc->createTextNode($label), $element);
    }
    $allowed = explode(' ', 'div p h1 h2 h3 h4 h5 h6 blockquote pre code kbd samp span br hr b strong i em u sub sup s small mark label ol ul li dl dt dd table thead tbody tfoot tr td th caption img');
    $classes = ['question', 'afterquestion', 'seqsep', 'seqsepwrap', 'match', 'matchans', 'matchletter',
        'studio-diagram', 'studio-chart', 'studio-answer-pin', 'worksheet-missing-figure', 'worksheet-unsupported', 'worksheet-pie'];
    if ($studentAlt !== null && $xp->query('//body//img')->length !== 1) $studentAlt = null;
    foreach ($xp->query('//body//*') as $node) {
        $tag = strtolower($node->tagName);
        if (!in_array($tag, $allowed, true)) {
            while ($node->firstChild) $node->parentNode->insertBefore($node->firstChild, $node);
            $node->parentNode->removeChild($node);
            continue;
        }
        $attrs = [];
        $classList = array_intersect($classes, preg_split('/\s+/', $node->getAttribute('class')));
        if ($classList) $attrs['class'] = implode(' ', $classList);
        if ($tag === 'img') {
            $src = $node->getAttribute('src');
            $path = stemWorksheetImagePath($src);
            if ($path === null) {
                $warning = $doc->createElement('span', _('Missing figure'));
                $warning->setAttribute('class', 'worksheet-missing-figure');
                $node->parentNode->replaceChild($warning, $node);
                continue;
            }
            $attrs['src'] = $src;
            // Never copy an HTML alt attribute. Engine descriptions can name the
            // answer. Restore a Studio description only for its single picture.
            $kind = match ($path) {
                '/img/stem-worksheet-coordinates.svg' => 'worksheet-plane',
                '/img/stem-worksheet-grid.svg' => 'worksheet-grid',
                '/img/quickscience/waves.png' => 'worksheet-wave',
                '/img/quickscience/heating-curve.png' => 'worksheet-heating',
                '/img/quickscience/punnett-square.png' => 'worksheet-punnett',
                default => str_starts_with($src, '#') && preg_match('/^worksheet-(?:plane|grid|wave|heating|punnett)$/D', $node->getAttribute('class'))
                    ? $node->getAttribute('class') : '',
            };
            if ($kind) $attrs['class'] = $kind;
            $attrs['alt'] = match ($kind) {
                'worksheet-plane' => _('Blank coordinate plane with unit squares. The horizontal x and vertical y axes both run from negative ten to ten.'),
                'worksheet-grid' => _('Blank rectangular grid, twenty columns and ten rows.'),
                'worksheet-wave' => _('Wave graph of displacement in centimeters against distance in meters.'),
                'worksheet-heating' => _('Heating curve of temperature in degrees Celsius against time in minutes.'),
                'worksheet-punnett' => _('Two by two Punnett square with capital T and lowercase t along both sides.'),
                default => _('Figure'),
            };
            if (!$kind && $studentAlt !== null && (str_starts_with($path, '/img/studio/') ||
                str_starts_with($path, '/assessment/qimages/studio-') || str_starts_with($path, '#stem-worksheet-figure-'))) {
                $attrs['alt'] = $studentAlt;
            }
        }
        if ($tag === 'ol') {
            $type = $node->getAttribute('type');
            if (preg_match('/list-style-type\s*:\s*upper-alpha/i', $node->getAttribute('style'))) $type = 'A';
            if (in_array($type, ['A', 'a', 'i', 'I', '1'], true)) $attrs['type'] = $type;
            if (preg_match('/^[1-9]\d{0,3}$/D', $node->getAttribute('start'))) $attrs['start'] = $node->getAttribute('start');
        }
        if (in_array($tag, ['th', 'td'], true)) {
            foreach (['rowspan', 'colspan'] as $key) {
                if (preg_match('/^[1-9]\d?$/D', $node->getAttribute($key))) $attrs[$key] = $node->getAttribute($key);
            }
        }
        $role = $node->getAttribute('role');
        if ($tag === 'div' && in_array($role, ['radiogroup', 'group'], true)) $attrs['role'] = $role;
        if (in_array('studio-answer-pin', $classList, true)) {
            $style = $node->getAttribute('style');
            if (preg_match('/left:\s*(\d{1,3}(?:\.\d{1,2})?)%/', $style, $left) &&
                preg_match('/top:\s*(\d{1,3}(?:\.\d{1,2})?)%/', $style, $top)) {
                $attrs['style'] = 'left:' . min(100, (float)$left[1]) . '%;top:' . min(100, (float)$top[1]) . '%';
            }
        }
        while ($node->attributes->length) $node->removeAttributeNode($node->attributes->item(0));
        foreach ($attrs as $key => $value) $node->setAttribute($key, $value);
    }
    $result = Sanitize::incomingHtml(stemWorksheetBody($doc), true);
    return $needsPaper && !str_contains($result, 'worksheet-unsupported') ? $result . stemWorksheetUnavailable() : $result;
}
