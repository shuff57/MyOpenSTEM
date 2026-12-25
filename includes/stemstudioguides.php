<?php
// The guides in authoring/guides/ that AI drafting reads. Only what a request needs is sent: one line per
// chart, and the full guide for the type or chart the teacher picked or the draft already uses.
// A missing guide is skipped, so drafting still works without the folder.

function stemStudioGuide(string $name): string {
    $path = __DIR__ . "/../authoring/guides/$name.md";
    return is_file($path) ? (string)file_get_contents($path) : '';
}

function stemStudioGuideSections(string $guide, array $wanted): string {
    $parts = preg_split('/^## (.+)$/m', $guide, -1, PREG_SPLIT_DELIM_CAPTURE);
    $out = [];
    for ($i = 1; $i < count($parts); $i += 2) {
        if (in_array(trim($parts[$i]), $wanted, true)) {
            $out[] = trim($parts[$i + 1]);
        }
    }
    return implode("\n", $out);
}

// $types and $charts are the ones this request is about; unknown names are ignored.
function stemStudioGuideInstruction(array $types, array $charts): string {
    $index = [];
    foreach (array_keys(stemStudioChartTypes()) as $chart) {
        if (preg_match('/^Index: (.+)$/m', stemStudioGuide("figures/$chart"), $m)) {
            $index[] = trim($m[1]);
        }
    }
    $out = [];
    if ($index) {
        $out[] = "A question may show one chart drawn from values you supply. To use one, set chart to its name and its fields on the question object, never on a part, and do not also set figure. Otherwise omit chart. Compute every answer from the same values.\n"
            . implode("\n", $index);
    }
    $rules = [];
    $seen = [];
    foreach (array_values(array_unique($types)) as $type) {
        if (!is_string($type) || !preg_match('/^[a-z]+$/D', $type)) {
            continue;
        }
        $guide = stemStudioGuide("types/$type");
        $rules[$type] = stemStudioGuideSections($guide, ['Rules']);
        if (preg_match('/^Needs: (.+)$/m', $guide, $needs)) {
            foreach (preg_split('/[\s,]+/', trim($needs[1])) as $name) {
                $seen[$name] = stemStudioGuideSections(stemStudioGuide($name), ['Rules']);
            }
        }
    }
    foreach (array_values(array_unique($charts)) as $chart) {
        if (is_string($chart) && isset(stemStudioChartTypes()[$chart])) {
            $rules["$chart chart"] = stemStudioGuideSections(stemStudioGuide("figures/$chart"), ['Rules', 'App fields']);
        }
    }
    foreach (array_filter($rules + $seen) as $name => $text) {
        $out[] = ucfirst($name) . " rules:\n" . $text;
    }
    return implode("\n\n", $out);
}
