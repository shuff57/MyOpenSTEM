<?php
// Studio sends a chart index and the relevant drafting rules from authoring/guides/.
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

// Match the same topics as the local planner, including on revisions and source-based drafts.
// Only the guide's JSON advice may enter the instruction. The source and draft stay in user content.
function stemStudioSubjectGuides(array $content): array {
    $source = $content['source'] ?? [];
    $text = [$content['brief'] ?? '', $source['title'] ?? '', $source['chapterTitle'] ?? ''];
    foreach ($source['sections'] ?? $source['pages'] ?? [] as $section) {
        $text[] = $section['title'] ?? '';
        $text[] = $section['text'] ?? '';
    }
    foreach ($content['existing_draft']['questions'] ?? [] as $question) {
        $text[] = $question['title'] ?? '';
        $text[] = $question['prompt'] ?? '';
        foreach ($question['parts'] ?? [] as $part) {
            $text[] = $part['prompt'] ?? '';
        }
    }
    $subject = preg_replace('/\s+/u', ' ', implode(' | ', $text));
    $rules = [];
    foreach (['statistics' => ['stats', 'simulations'], 'chemistry' => ['chemistry', 'chemistry']] as $name => [$file, $guide]) {
        $path = __DIR__ . "/../authoring/$file-topics.json";
        $topics = is_file($path) ? json_decode((string)file_get_contents($path), true) : null;
        if (!is_array($topics) || !$topics) {
            continue;
        }
        $words = implode('|', array_merge(...array_values($topics)));
        if (preg_match('~\b(?:' . $words . ')\b~iu', $subject)) {
            $rules[$name] = stemStudioGuideSections(stemStudioGuide($guide), ['App fields']);
        }
    }
    return $rules;
}

// $types and $charts are the ones this request is about; unknown names are ignored.
function stemStudioGuideInstruction(array $types, array $charts, array $content = []): string {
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
    if ($content) {
        $rules += stemStudioSubjectGuides($content);
    }
    foreach (array_filter($rules + $seen) as $name => $text) {
        $out[] = ucfirst($name) . " rules:\n" . $text;
    }
    return implode("\n\n", $out);
}
