<?php

require_once __DIR__ . '/stemstudioauthor.php';

function stemStudioRubric(string $text): array {
    $criteria = [];
    foreach (preg_split('/\R/u', trim($text)) as $line) {
        if (!preg_match('/^(.+?)\s*\|\s*([1-9][0-9]?)$/u', trim($line), $match)) {
            throw new InvalidArgumentException(_('Enter one rubric criterion per line as Criterion | points.'));
        }
        $criteria[] = ['criterion' => stemStudioText($match[1], 250, true), 'max' => (int)$match[2]];
    }
    if (count($criteria) > 10) {
        throw new InvalidArgumentException(_('Use ten or fewer rubric criteria.'));
    }
    return $criteria;
}

function stemStudioResolveRubric(array $settings, int $qid, int $questionSetId, int $part): array {
    $override = $settings['rubricOverrides'][$qid] ?? [];
    if (($override['questionSetId'] ?? null) === $questionSetId) {
        if (!empty($override['parts'][$part])) {
            return ['text' => $override['parts'][$part], 'scope' => 'part'];
        }
        if (!empty($override['rubric'])) {
            return ['text' => $override['rubric'], 'scope' => 'question'];
        }
    }
    return ['text' => $settings['rubric'], 'scope' => 'assignment'];
}

function stemStudioWrittenParts(array $render): array {
    $parts = [];
    if (empty($render['errors'])) {
        foreach ($render['jsparams'] as $ref => $params) {
            if (is_int($ref) && ($params['qtype'] ?? null) === 'essay') {
                $part = $ref % 1000;
                if (($render['weights'][$part] ?? 0) > 0) {
                    $parts[] = $part;
                }
            }
        }
    }
    return $parts;
}

function stemStudioRubricQuestions(PDO $db, AssessInfo $info): array {
    $questions = [];
    $slot = 1;
    foreach ($info->getSetting('itemorder') as $entry) {
        $group = is_array($entry);
        $members = $group ? ($entry['qids'] ?? []) : [$entry];
        foreach ($members as $index => $qid) {
            $setting = $info->getQuestionSettings($qid);
            if (!$setting || $setting['withdrawn'] || $setting['points_possible'] <= 0) {
                continue;
            }
            $questionSetId = (int)$setting['questionsetid'];
            $question = $info->getQuestionSetData($questionSetId);
            if (!$question) {
                continue;
            }
            $variants = [$question];
            if (!empty($question['a11yalt'])) {
                $alternative = $info->getQuestionSetData($question['a11yalt']);
                if ($alternative) {
                    $variants[] = $alternative;
                }
            }
            $written = [];
            $isMultipart = false;
            foreach ($variants as $variant) {
                // Use the stored variant directly, independently of the viewing teacher's display preferences.
                $variant['a11yalttype'] = 0;
                if (in_array($variant['qtype'], ['essay', 'conditional'], true)) {
                    $written[] = 0;
                } else if ($variant['qtype'] === 'multipart') {
                    $isMultipart = true;
                    foreach ($info->getQuestionSetting($qid, 'fixedseeds') ?: [7, 99, 4242] as $seed) {
                        $render = stemStudioRender($db, $variant, $seed, false, false);
                        $written = array_merge($written, stemStudioWrittenParts($render));
                    }
                }
            }
            if (!$written) {
                continue;
            }
            $parts = array_values(array_unique($written));
            sort($parts, SORT_NUMERIC);
            $position = $group ? sprintf(_('Question pool at %1$d, option %2$d'), $slot, $index + 1) : sprintf(_('Question %d'), $slot);
            $questions[(int)$qid] = ['qid' => (int)$qid, 'questionSetId' => $questionSetId,
                'label' => $position . ' · ' . $question['description'], 'parts' => $isMultipart ? $parts : []];
        }
        $slot += $group ? (int)($entry['n'] ?? 0) : 1;
    }
    return $questions;
}

function stemStudioValidateRubricOverrides($overrides, array $questions): array {
    if (!is_array($overrides)) {
        throw new InvalidArgumentException(_('Enter rubrics for the listed questions and parts.'));
    }
    $validated = [];
    foreach ($overrides as $qid => $entry) {
        $question = $questions[$qid] ?? null;
        if (!$question || !is_array($entry) || ($entry['questionSetId'] ?? null) !== $question['questionSetId']) {
            throw new StemStudioConflict(_('The rubric question changed. Reload the assignment before saving its rubrics.'));
        }
        $rubric = stemStudioText($entry['rubric'] ?? '', 3000);
        $parts = $entry['parts'] ?? [];
        if (!is_array($parts) || array_diff(array_keys($parts), $question['parts'])) {
            throw new InvalidArgumentException(sprintf(_('Choose a written part for %s.'), $question['label']));
        }
        $partRubrics = [];
        try {
            if ($rubric !== '') {
                stemStudioRubric($rubric);
            }
            foreach ($parts as $part => $text) {
                $text = stemStudioText($text, 3000);
                if ($text !== '') {
                    stemStudioRubric($text);
                    $partRubrics[$part] = $text;
                }
            }
        } catch (InvalidArgumentException $error) {
            throw new InvalidArgumentException($question['label'] . ' — ' . $error->getMessage());
        }
        if ($rubric !== '' || $partRubrics) {
            $validated[$qid] = ['questionSetId' => $question['questionSetId'], 'rubric' => $rubric, 'parts' => $partRubrics];
        }
    }
    return $validated;
}
