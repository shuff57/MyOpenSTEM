"""Exercise grading sources through the real teacher form and local PHP scorer.

Use PHP_BIN with SQLite, a disposable question image store and local verSHion.
"""
import json
import os
import re
from subprocess import check_output
from types import SimpleNamespace

from playwright.sync_api import expect, sync_playwright

from stemstudio_graph_question import engine
from stemstudio_label_handoff import engine as student
from stemstudio_place_answers import Picker
from stemstudio_plot_copy import ROOT, load_questions


def button(scope, name):
    return scope.get_by_role('button', name=name, exact=True)


def approval(card):
    return card.get_by_label('I checked the source, response type and answer')


def scores(item, *answers):
    start = 1000 if item['type'] == 'multipart' else 0
    result = engine(item=item, responses={f'qn{start+i}': v for i, v in enumerate(answers)})
    return [part['credit'] for part in result['parts']]


def exercise(browser, width, originals):
    # A hidden student copy needs the exact PNG for its selected settings.
    # A fixed catalog ID cannot stand in for the output of verSHion.
    fixture = SimpleNamespace(assets={}, renders=[])
    def render(request):
        assert request['id'] == 'punnett-square'
        return Picker.render(fixture, request)

    page, saves, errors = load_questions(browser, width, originals, assets=fixture.assets, renderer=render)
    page.set_default_timeout(15000)
    cards = page.locator('#studio-draft-questions > fieldset')
    expect(cards).to_have_count(2)
    button(cards.first, 'Duplicate').click()
    expect(cards).to_have_count(3)
    original, labels, number = cards.first, cards.nth(1), cards.last

    def saved():
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        assert saves[-1][0] == originals[0]
        expect(approval(original)).to_be_checked()
        assert not errors, errors
        return saves[-1]

    fixed = number.get_by_label('Correct number', exact=True)
    rows = number.get_by_label('One pair per line')
    prompt = number.get_by_label('Prompt', exact=True)
    note = number.locator('[id^="studio-variants-"]')
    expect(fixed).to_be_hidden()
    expect(fixed).to_be_disabled()
    expect(note).to_contain_text('answer on its own line')
    expect(approval(number)).to_be_checked()

    # Seed 7 picks the same row each time. The answer must follow the value,
    # even when that row moves and the previous fixed answer is unrelated.
    rows.fill('21,10\n17,8\n13,6\n9,4')
    expect(approval(number)).not_to_be_checked()
    edited = saved()[-1]
    assert 'approve' in engine(item=edited)['error']
    approval(number).check()
    edited = saved()[-1]
    assert engine(item=edited)['scoredParts'] == 1
    assert '2x + 1 = 9' in student(edited)['html']
    assert scores(edited, '4') == [1] and scores(edited, '10') == [0]

    rows.fill('')
    expect(fixed).to_be_enabled()
    expect(fixed).to_have_value('4')
    expect(note).to_contain_text('Replace {{value}}')
    fixed.fill('15')
    approval(number).check()
    bare = saved()[-1]
    assert '{{value}}' in engine(item=bare)['error']
    prompt.fill('Solve 2x + 1 = 31 for x.')
    expect(approval(number)).not_to_be_checked()
    approval(number).check()
    static = saved()[-1]
    assert engine(item=static)['scoredParts'] == 1 and scores(static, '15') == [1]
    rows.fill(originals[1]['variants'])
    expect(fixed).to_be_hidden()
    expect(note).to_contain_text('Add {{value}}')
    assert '{{value}}' in engine(item=saved()[-1], preview=True)['error']
    prompt.fill(originals[1]['prompt'])
    approval(number).check()
    varied = saved()[-1]
    assert varied['number'] == '15'
    assert '2x + 1 = 21' in student(varied)['html']
    assert scores(varied, '10') == [1] and scores(varied, '15') == [0]

    bank = labels.get_by_label('Optional draggable labels, separated by commas')
    message = labels.locator('[id^="studio-bank-coverage-"]')
    part = labels.locator('.studio-parts > fieldset').first
    key = part.get_by_label('Correct text', exact=True)
    alternate = part.get_by_label('Alternate answer').last
    strict = part.get_by_label('Case sensitive')
    words = 'tt, Tt, TT'
    bank.fill(words)
    expect(message).to_be_hidden()
    expect(approval(labels)).not_to_be_checked()
    approval(labels).check()
    reordered = saved()[1]
    assert scores(reordered, 'TT', 'Tt', 'Tt', 'tt') == [1, 1, 1, 1]
    key.fill('PRIVATE')
    expect(approval(labels)).not_to_be_checked()
    expect(message).to_contain_text('part 1.')
    expect(message).not_to_contain_text('PRIVATE')
    alternate.fill('tT')
    expect(message).to_be_visible()
    strict.uncheck()
    expect(message).to_be_hidden()
    strict.check()
    expect(message).to_be_visible()
    bank.fill('')
    expect(message).to_be_hidden()
    bank.fill(words)
    approval(labels).check()
    typed = saved()[1]
    assert engine(item=typed)['scoredParts'] == 4
    assert 'PRIVATE' not in student(typed)['html']
    assert scores(typed, 'TT', 'Tt', 'Tt', 'tt') == [0, 1, 1, 1]
    assert scores(typed, 'PRIVATE', 'Tt', 'Tt', 'tt') == [1, 1, 1, 1]
    alternate.fill('TT')
    expect(message).to_be_hidden()
    approval(labels).check()

    # Both artwork replacement routes clear old coordinates, keep the
    # teacher's public words and private grading rules and revoke approval.
    if width < 500:
        button(labels, 'Replace figure').click()
        page.get_by_label('Search figures and settings').fill('Punnett')
        page.locator('#studio-results button').get_by_text('Blank Punnett square', exact=True).click()
        dialog = page.locator('.studio-figure-inspect')
        expect(dialog).to_contain_text('draggable labels will stay')
        button(dialog, 'Replace figure').click()
    else:
        with page.expect_file_chooser() as selection:
            button(labels, 'Open figure JSON').click()
        spec = {'id': 'punnett-square', 'params': {'filled': False, 'geno_ratio': False, 'pheno_ratio': False}}
        selection.value.set_files({'name': 'blank.json', 'mimeType': 'application/json',
                                   'buffer': json.dumps(spec).encode()})
        dialog = page.get_by_role('dialog', name='Import a figure')
        expect(dialog).to_contain_text('draggable labels will stay')
        button(dialog, 'Apply figure changes').click()
    expect(approval(labels)).not_to_be_checked()
    expect(approval(number)).to_be_checked()
    expect(bank).to_have_value(words)
    approval(labels).check()
    replaced = saved()[1]
    if width == 1180:
        assert replaced['diagram']['id'].startswith('studio-')
        assert '/assessment/qimages/' + replaced['diagram']['id'] + '.png' in fixture.assets
    assert replaced['diagram']['labels'] == words
    assert not any('pin' in p for p in replaced['parts'])
    assert replaced['parts'][0]['blankanswer'] == 'PRIVATE' and replaced['parts'][0]['blankalt2'] == 'TT'
    html = student(replaced)['html']
    assert 'PRIVATE' not in html and re.findall(r'class="studio-label"[^>]*>([^<]+)', html) == words.split(', ')
    assert scores(replaced, 'TT', 'Tt', 'Tt', 'tt') == [1, 1, 1, 1]
    part.get_by_role('combobox', name='Type', exact=True).select_option('essay')
    expect(approval(labels)).not_to_be_checked()
    approval(labels).check()
    snapshot = saved()
    manual = snapshot[1]
    assert engine(item=manual)['scoredParts'] == 3
    assert scores(manual, 'PRIVATE', 'Tt', 'Tt', 'tt') == [None, 1, 1, 1]
    assert 'PRIVATE' not in student(manual)['html']
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth+1')
    page.close()

    # A copied legacy part can retain a key and stale pairs. Never score
    # that part as a fixed answer while its prompt is still unresolved.
    stale = dict(type='number', prompt='Double {{value}}.', number='8', points=1, variants='2,4\n3,6')
    legacy = dict(type='multipart', points=2, prompt='Calculate.', worksheetImport=True, approved=True,
                  parts=[stale, dict(type='number', prompt='2 + 1', number='3', points=1)])
    assert 'part 1' in engine(item=legacy)['error']
    page, saves, errors = load_questions(browser, width, [*snapshot, legacy], assets=fixture.assets)
    cards = page.locator('#studio-draft-questions > fieldset')
    expect(cards).to_have_count(4)
    expect(cards.nth(1).get_by_label('Optional draggable labels, separated by commas')).to_have_value(words)
    number = cards.nth(2)
    expect(number.get_by_label('Correct number', exact=True)).to_be_hidden()
    number.get_by_label('One pair per line').fill('')
    expect(number.get_by_label('Correct number', exact=True)).to_have_value('15')
    expect(approval(number)).not_to_be_checked()
    expect(approval(cards.nth(1))).to_be_checked()
    part = cards.last.locator('.studio-parts > fieldset').first
    archived = part.get_by_label('Saved value and answer pairs')
    expect(archived).to_have_value(stale['variants'])
    archived.fill('')
    expect(approval(cards.last)).not_to_be_checked()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert 'part 1' in engine(item=saves[-1][-1], preview=True)['error']
    part.get_by_label('Prompt', exact=True).fill('Double 4.')
    approval(cards.last).check()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    fixed_parts = saves[-1][-1]
    assert engine(item=fixed_parts)['scoredParts'] == 2 and scores(fixed_parts, '8', '3') == [1, 1]
    assert not errors, errors
    page.close()
    print(width, 'px fixed and randomized answers, word banks, image replacement, manual grading and reload passed')


if __name__ == '__main__':
    templates = json.loads(check_output(['node', 'tests/stemstudio_templates.mjs'], cwd=ROOT))
    examples = [dict(next(q for q in templates if q['title'] == title), worksheetImport=True, approved=True)
                for title in ('Complete a Punnett square', 'Solve a linear equation')]
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for width in (320, 1180):
            exercise(browser, width, examples)
        browser.close()
