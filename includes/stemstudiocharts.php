<?php
// Charts drawn by the stats library from values a teacher or the drafting model supplies.
// What each chart is for, and its fields: authoring/guides/figures/<type>.md
// The macros write labels straight into the graph script and its text alternative, and loop over the
// axis range, so every value is checked here before it becomes question code.

function stemStudioChartTypes(): array {
    return ['histogram' => _('Histogram'), 'bar' => _('Bar graph'), 'pie' => _('Pie chart'), 'box' => _('Box plot'),
        'dot' => _('Dot plot'), 'stem' => _('Stem-and-leaf plot')];
}

function stemStudioChartFields(): array {
    return ['chart', 'chartdata', 'chartlabels', 'charttitle', 'chartstart', 'chartwidth'];
}

function stemStudioChartNumber($value): float {
    $value = trim((string)$value);
    if (!preg_match('/^-?(\d{1,7}(\.\d{0,6})?|\.\d{1,6})$/D', $value) || abs((float)$value) > 1000000) {
        throw new InvalidArgumentException(_('Chart values must be numbers no larger than a million.'));
    }
    return round((float)$value, 4);
}

function stemStudioChartNumbers(string $text, int $min, int $max): array {
    $items = preg_split('/[\s,;]+/', trim($text), -1, PREG_SPLIT_NO_EMPTY);
    if (count($items) < $min || count($items) > $max) {
        throw new InvalidArgumentException(sprintf(_('This chart needs %d to %d numbers.'), $min, $max));
    }
    return array_map('stemStudioChartNumber', $items);
}

function stemStudioChartLabel(string $text): string {
    // A straight apostrophe would become a quote inside the graph script.
    $text = str_replace("'", '’', trim($text));
    if (mb_strlen($text) > 40 || !preg_match('~^[\p{L}\p{M}\p{N} .,:?()%/+=°’\-–]*$~uD', $text)
        || str_contains($text, '//')) {
        throw new InvalidArgumentException(_('Chart labels take up to 40 letters, numbers, spaces and simple punctuation.'));
    }
    return $text;
}

// Returns [question code that sets $stemchart, extra HTML for the question text].
function stemStudioChartCode(array $item): array {
    $type = $item['chart'];
    if (!is_string($type) || !isset(stemStudioChartTypes()[$type])) {
        throw new InvalidArgumentException(_('Choose a supported chart.'));
    }
    $field = static fn(string $key): string => is_scalar($item[$key] ?? null) ? trim((string)$item[$key]) : '';
    $title = stemStudioChartLabel($field('charttitle'));
    $quoted = quoteQuickQuestionString($title);
    $list = static fn(array $values): string => 'array(' . implode(',', array_map('json_encode', $values)) . ')';

    if ($type === 'bar' || $type === 'pie') {
        $labels = array_map('stemStudioChartLabel', explode('|', $field('chartlabels')));
        $counts = stemStudioChartNumbers($field('chartdata'), 2, $type === 'pie' ? 8 : 12);
        if (count($labels) !== count($counts) || in_array('', $labels, true) || count(array_unique($labels)) !== count($labels)) {
            throw new InvalidArgumentException(_('Give one distinct label for each value, separated by |.'));
        }
        if (min($counts) < 0 || max($counts) <= 0) {
            throw new InvalidArgumentException(_('Counts cannot be negative, and at least one must be above zero.'));
        }
        $names = 'array(' . implode(',', array_map('quoteQuickQuestionString', $labels)) . ')';
        if ($type === 'bar') {
            $width = max(340, 55 * count($labels));
            return ['$stemchart = fdbargraph(' . $names . ',' . $list($counts) . ',' . $quoted . ',' . $width
                . ',250,array("gap"=>0.3,"vertlabel"=>"Frequency"))', ''];
        }
        $total = array_sum($counts);
        $percents = array_map(fn($n) => round(100 * $n / $total, 1), $counts);
        // Google draws the pie in the browser and gives it no text alternative.
        $spoken = implode(', ', array_map(fn($label, $p) => $label . ' ' . $p . '%', $labels, $percents));
        return ['$stemchart = piechart(' . $list($percents) . ',' . $names . ',340,210)',
            '<span class="sr-only">' . encodeQuickQuestionText($spoken) . '</span>'];
    }

    if ($type === 'histogram') {
        $data = stemStudioChartNumbers($field('chartdata'), 2, 200);
        $start = stemStudioChartNumber($field('chartstart'));
        $width = stemStudioChartNumber($field('chartwidth'));
        if ($width <= 0 || $start > min($data) || (max($data) - $start) / $width > 30) {
            throw new InvalidArgumentException(_('Start at or below the smallest value, with a class width that gives at most 30 classes.'));
        }
        $classes = max(1, (int)ceil((max($data) - $start) / $width - 1e-9));
        $counts = array_fill(0, $classes, 0);
        foreach ($data as $value) {
            // A value on an edge counts to the right; the last class includes both of its ends.
            $counts[min($classes - 1, (int)floor(($value - $start) / $width + 1e-9))]++;
        }
        return ['$stemchart = fdhistogram(' . $list($counts) . ',' . $quoted . ',' . json_encode($start) . ','
            . json_encode($width) . ',false,false,340,230)', ''];
    }

    if ($type === 'box') {
        $data = stemStudioChartNumbers($field('chartdata'), 5, 200);
        if (max($data) <= min($data) || max($data) - min($data) > 1000) {
            throw new InvalidArgumentException(_('A box plot needs a range above 0 and at most 1000.'));
        }
        return ['$stemchart = boxplot(' . $list($data) . ',' . $quoted . ',array("showvals"=>true,"qmethod"=>"TI","width"=>340))', ''];
    }

    if ($type === 'dot') {
        $data = stemStudioChartNumbers($field('chartdata'), 2, 60);
        $step = $field('chartwidth') === '' ? 1.0 : stemStudioChartNumber($field('chartwidth'));
        $span = $step > 0 ? (max($data) - min($data)) / $step : 0;
        $off = $step > 0 ? array_filter($data, fn($v) => abs($v / $step - round($v / $step)) > 1e-6) : $data;
        if ($span < 1 || $span > 60 || $off) {
            throw new InvalidArgumentException(_('Dot plot values must differ, sit on the step, and span at most 60 steps.'));
        }
        return ['$stemchart = dotplot(' . $list($data) . ',' . $quoted . ',' . json_encode($step) . ','
            . json_encode($step * max(1, (int)ceil($span / 10))) . ',340,160)', ''];
    }

    $data = stemStudioChartNumbers($field('chartdata'), 2, 60);
    if (min($data) < 0 || max($data) > 9999 || array_filter($data, fn($v) => floor($v) !== $v)
        || intdiv((int)max($data), 10) - intdiv((int)min($data), 10) > 30) {
        throw new InvalidArgumentException(_('A stem-and-leaf plot takes whole numbers from 0 to 9999 over at most 30 stems.'));
    }
    $first = (int)$data[0];
    $key = 'Key: ' . intdiv($first, 10) . '|' . ($first % 10) . ' = ' . $first . ($title === '' ? '' : ' (' . $title . ')');
    return ['$stemchart = stem_plot(' . $list(array_map('intval', $data)) . ',array("customkey"=>'
        . quoteQuickQuestionString($key) . '))', ''];
}

// Adds the chart named by $item to an already compiled question.
function stemStudioApplyChart(array $item, array $q): array {
    foreach (is_array($item['parts'] ?? null) ? $item['parts'] : [] as $part) {
        if (is_array($part) && !empty($part['chart'])) {
            throw new InvalidArgumentException(_('Put the chart on the question, not on one part.'));
        }
    }
    if (empty($item['chart'])) {
        return $q;
    }
    if (!empty($item['figure']) || isset($item['diagram']) || array_key_exists('bestOf', $item)
        || !in_array($item['type'] ?? '', ['number', 'numfunc', 'string', 'choices', 'multans', 'matching', 'essay', 'multipart'], true)) {
        throw new InvalidArgumentException(_('A chart cannot be combined with this figure or question type.'));
    }
    [$code, $extra] = stemStudioChartCode($item);
    $q['control'] .= "\n" . 'loadlibrary("stats")' . "\n" . $code;
    $q['text'] = '<div class="studio-chart" style="overflow-x:auto">$stemchart' . $extra . '</div>' . "\n\n" . $q['text'];
    return $q;
}
