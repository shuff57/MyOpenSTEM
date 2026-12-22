"""Keep an example visible without attaching a student input to it."""
import html
import os
import re

from playwright.sync_api import expect, sync_playwright
from stemstudio_label_handoff import engine
from stemstudio_plot_copy import load_questions


def type_change(browser, width):
    source = 'Context (for reference only)\nFirst example ___\n\nQuestion\nIdentify Δ [blank].'
    part = dict(type='essay', prompt='Identify Δ ___.', points=1)
    references = [
        'The symbol "___" is the placeholder on the screen. How many underscores does it contain?',
        'Read the sentence “The sample was ___ before heating.” Count the words before the placeholder.']
    items = [
        dict(worksheetImport=True, type='essay', points=1, prompt=source, approved=True),
        dict(worksheetImport=True, type='multipart', points=2, prompt='Use the key.', approved=True,
             parts=[dict(part, prompt='Identify Δ __.'), dict(part, prompt='Write A [blank] and B ___.')])]
    items.extend(dict(part, worksheetImport=True, prompt=p+space, approved=True)
                 for p, space in zip(references, [' ___', '']))
    page, saves, errors = load_questions(browser, width, items)
    cards = page.locator('#studio-draft-questions > fieldset')
    sync = page.locator('#studio-sync')
    cards.first.get_by_role('combobox', name='Type', exact=True).select_option('string')
    expect(sync).to_have_text('Saved')
    changed = saves[-1][0]
    assert not changed.get('approved') and changed['prompt'] == source.replace('[blank]', '___')
    expect(cards.first.get_by_role('group', name='Separate printed blanks')).to_have_count(0)
    parts = cards.nth(1).locator('.studio-parts > fieldset')
    parts.first.get_by_role('combobox', name='Type', exact=True).select_option('string')
    expect(sync).to_have_text('Saved')
    assert saves[-1][1]['parts'][0]['prompt'] == part['prompt']
    parts.last.get_by_role('combobox', name='Type', exact=True).select_option('string')
    expect(sync).to_have_text('Saved')
    assert saves[-1][1]['parts'][1]['prompt'] == items[1]['parts'][1]['prompt']
    expect(cards.nth(1).get_by_role('group', name='Separate printed blanks')).to_be_visible()
    for i, prefix in enumerate(references, 2):
        card = cards.nth(i)
        card.get_by_role('combobox', name='Type', exact=True).select_option('string')
        expect(sync).to_have_text('Saved')
        field = saves[-1][i]
        assert field['prompt'] == prefix+' ___' and not field.get('approved')
        expect(card.get_by_role('group', name='Separate printed blanks')).to_have_count(0)
        view = engine(dict(field, blankanswer='3', approved=True))['html']
        assert view.count('___') == 1 and view.index('___') < view.index('qn0')
    assert not errors, errors
    page.close()


def exercise(browser, width):
    one = dict(worksheetImport=True, type='number', points=3, number='3', tolerance='0',
               prompt='The screen shows the example "___". How many underscores does it contain? ___')
    pair = dict(worksheetImport=True, type='multipart', points=5, prompt='Study the examples.', parts=[
        dict(type='number', points=2, number='7', prompt='Add four and three.'),
        dict(type='string', points=3, blankanswer='Co', blankalt1='Cobalt', casesensitive=True,
             prompt='Example: “The first sample was ___ before heating.”\r\nRead the key.\r\nWrite the cobalt symbol [blank].')])
    page, saves, errors = load_questions(browser, width, [one, pair])
    cards = page.locator('#studio-draft-questions > fieldset')
    sync = page.locator('#studio-sync')
    undo = page.locator('#studio-undo-draft')
    for i, item in enumerate([one, pair]):
        card = cards.nth(i)
        details = card.locator('details').filter(has=page.get_by_text('Keep an example for reference', exact=True)).last
        details.get_by_text('Keep an example for reference', exact=True).click()
        check = details.get_by_role('checkbox')
        apply = details.get_by_role('button', name='Keep one graded blank')
        expect(apply).to_be_disabled()
        assert 'Cobalt' not in details.inner_text()
        check.check()
        if i:
            details.get_by_label('Start of the graded question').select_option('1')
            expect(apply).to_be_disabled()
            expect(check).not_to_be_checked()
            check.check()
        expect(apply).to_be_enabled()
        assert details.evaluate('e => e.scrollWidth <= e.clientWidth + 1')
        apply.click()
        expect(sync).to_have_text('Saved')
        expect(card.get_by_role('group', name='Separate printed blanks')).to_have_count(0)
        expect(card.get_by_label('I checked the source')).not_to_be_checked()
        changed = saves[-1][i]
        assert changed['points'] == item['points'] and not changed.get('approved')
        assert engine(changed) == {'needsReview': True}
        approved = dict(changed, approved=True)
        view = engine(approved)['html']
        visible = html.unescape(re.sub('<[^>]+>', '', view))
        assert visible.count('___') == 1 and 'Context (for reference only)' in visible
        if i:
            assert changed['parts'][0] == pair['parts'][0]
            assert changed['parts'][1] == dict(pair['parts'][1],
                prompt='Context (for reference only)\nExample: “The first sample was ___ before heating.”\nRead the key.\n\nQuestion\nWrite the cobalt symbol ___.')
            assert 'Cobalt' not in view and view.index('Write the cobalt') < view.index('qn1001')
            for response, score in [('Co', 1), ('Cobalt', 1), ('CO', 0), ('', 0)]:
                result = engine(approved, responses={'qn1000': '7', 'qn1001': response})
                assert list(map(float, result['raw'])) == [1, score]
        else:
            assert changed['number'] == '3' and changed['tolerance'] == '0'
            assert view.index('How many underscores') < view.index('qn0')
            for response, score in [('3', 1), ('2', 0), ('', 0)]:
                assert float(engine(approved, responses={'qn0': response})['raw'][0]) == score
        reopened, _, page_errors = load_questions(browser, width, [changed])
        expect(reopened.locator('#studio-draft-questions > fieldset')).to_have_count(1)
        expect(reopened.get_by_role('group', name='Separate printed blanks')).to_have_count(0)
        assert not page_errors, page_errors
        reopened.close()
        undo.click()
        expect(sync).to_have_text('Saved')
        expect(card.get_by_role('group', name='Separate printed blanks')).to_be_visible()
        assert saves[-1][i] == item
    assert not errors, errors
    page.close()
    print(width, 'px explicit examples, preserved keys, approval, reopen, student scoring and undo passed')


if __name__ == '__main__':
    expect.set_options(timeout=15000)
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for width in (320, 1180):
            type_change(browser, width)
            exercise(browser, width)
        browser.close()
