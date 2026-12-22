"""Replay one saved, incomplete chemistry table through both teacher decisions.

Run with a local draft.json path. No document conversion, remote calls, or
saved changes. Report counts only. This is a workflow check, not blind scoring.
"""
import argparse
from copy import deepcopy
import json
from pathlib import Path

from playwright.sync_api import expect, sync_playwright
from stemstudio_plot_copy import load_questions
from stemstudio_rounded_mass import php


def prepare(draft):
    result = php(r"""
        $input=json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR);
        $draft=stemStudioRecoverWorksheetFields($input);
        $items=$draft['questions'];
        if (!$items || count($items)>10) throw new InvalidArgumentException();
        $missing=0;
        foreach ($items as $item) {
            if ($item['type']!=='table' || !empty($item['approved']) || isset($item['diagram']) ||
                empty($item['table']['roundedSource'])) throw new InvalidArgumentException();
            foreach ($item['table']['rows'] as $row) foreach ($row as $cell) {
                if (!is_array($cell) || $cell['answer']!=='') continue;
                if (!isset($cell['roundedSuggestion'])) throw new InvalidArgumentException();
                ++$missing;
            }
            try {
                stemStudioCompileQuestion(['approved'=>true]+$item,true);
                throw new RuntimeException('Unresolved keys compiled.');
            } catch (InvalidArgumentException $e) {}
        }
        echo json_encode([$missing,$items],JSON_THROW_ON_ERROR);
    """, draft)
    assert result[0] > 0
    return result


def assess(items):
    return php(r"""
        require_once 'includes/stemstudiotrial.php';
        $items=json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR);
        $result=['cards'=>count($items),'automatic'=>0,'written'=>0,'points'=>0,'held'=>0];
        foreach ($items as $item) {
            $draft=stemStudioNormalizeDraft(['questions'=>[$item]]);
            if (!empty($draft['questions'][0]['verified']) || !empty($draft['questions'][0]['approved']))
                throw new RuntimeException('Teacher review bypassed.');
            if (isset(stemStudioCheckDraft($DBH,$draft,true)[0]['error'])) $result['held']++;
            $draft['questions'][0]['approved']=true;
            $review=stemStudioCheckDraft($DBH,$draft,true,true)[0];
            if (isset($review['error']) || preg_match('/roundedSource|roundedSuggestion|roundedDirections/',$review['html']))
                throw new RuntimeException('Check or privacy failure.');
            // CheckDraft runs every automatic key and the empty attempt.
            // A trial independently distinguishes written credit from zero.
            $scores=stemStudioTrial($DBH,$item,[],true)['parts'];
            $scored=0;
            foreach ($scores as $field) {
                if ($field['credit']===null) ++$result['written'];
                elseif ($field['credit']===0.0) ++$scored;
                else throw new RuntimeException('Empty trial received credit.');
            }
            if ($scored!==$review['scoredParts'] || count($scores)!==count(stemStudioResponsePlan($item)))
                throw new RuntimeException('Scoring coverage mismatch.');
            $result['automatic']+=$scored;
            $result['points']+=$review['points'];
        }
        echo json_encode($result,JSON_THROW_ON_ERROR);
    """, items)


def check_integrity(before, after, mode):
    assert len(before) == len(after)
    changed = 0
    for original, edited in zip(before, after):
        assert not any(edited.get(k) for k in ['answerCheck', 'sourceCheck', 'answerSeal', 'approved', 'verified'])
        assert original['table']['sourceRows'] == edited['table']['sourceRows']
        assert original['points'] == edited['points']
        actual = edited['table']['rows']
        expected = deepcopy(original['table']['rows'])
        for row in expected:
            for cell in row:
                if not isinstance(cell, dict) or cell['answer']:
                    continue
                changed += 1
                if mode == 'written':
                    cell['grading'] = 'written'
                else:
                    cell['answer'] = cell.pop('roundedSuggestion')
        assert actual == expected
        if mode == 'written':
            assert edited['prompt'] == original['prompt']
        else:
            assert edited['prompt'].startswith(original['prompt'] + '\n')
            assert 'standard atomic weight' in edited['prompt']
    return changed


def exercise(browser, width, items, mode):
    page, saves, errors = load_questions(browser, width, items)
    page.set_default_timeout(30000)
    cards = page.locator('#studio-draft-questions > fieldset')
    expect(cards).to_have_count(len(items))
    for i in range(len(items)):
        card = cards.nth(i)
        previous = len(saves)
        if mode == 'written':
            card.get_by_role('button', name='Review blank keys').click()
            modal = page.get_by_role('dialog', name='Review blank keys')
            modal.get_by_role('checkbox', name='Select all eligible cells').check()
            modal.get_by_role('button', name='Use written review').click()
        else:
            details = card.locator('details[data-rounded-mass]')
            details.locator('summary').click()
            details.get_by_role('button', name='Use rounded estimates').click()
        expect(page.locator('#studio-sync')).to_have_text('Saved', timeout=30000)
        assert not errors and len(saves) > previous
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth + 1')
    page.close()
    return saves[-1]


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('draft', type=Path)
    args = parser.parse_args()
    missing, items = prepare(json.loads(args.draft.read_bytes()))
    results = {}
    with sync_playwright() as playwright:
        browser = playwright.chromium.launch()
        for mode in ['written', 'estimates']:
            for width in [320, 1180]:
                edited = exercise(browser, width, items, mode)
                assert check_integrity(items, edited, mode) == missing
                score = assess(edited)
                assert score['held'] == score['cards']
                if mode in results:
                    assert results[mode] == score
                results[mode] = score
        browser.close()
    assert results['written']['written'] - results['estimates']['written'] == missing
    assert results['estimates']['automatic'] - results['written']['automatic'] == missing
    print(json.dumps(dict(unresolved=missing, **results)))


if __name__ == '__main__':
    main()
