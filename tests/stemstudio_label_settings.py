"""Copy a verSHion drawing, re-open it, and check native grading and image identity.

Run offline with a disposable assessment/qimages and the packaged renderer.
"""
import json
import os
from types import SimpleNamespace

from playwright.sync_api import expect, sync_playwright
from stemstudio_place_answers import Picker, button, label, native
from stemstudio_plot_copy import ROOT, load_questions


def exercise(browser, width):
    fixture = SimpleNamespace(assets={}, renders=[])

    def render(request):
        return Picker.render(fixture, request)

    source = 'lab-apparatus'
    settings = dict(instrument='Cylinder', volume=22.4, show_answers=True)
    original_id = render(dict(id=source, params=settings))['id']
    original = dict(type='essay', points=4, title='PRIVATE heading', prompt='PRIVATE prompt',
                    referenceKey='PRIVATE answer', worksheetImport=True, approved=True,
                    diagram=dict(id=original_id, source=source, params=settings,
                                 labels='PRIVATE bank', alt='PRIVATE description'))
    items = [original]
    page, saves, errors = load_questions(browser, width, items, assets=fixture.assets, renderer=render)
    page.set_default_timeout(15000)
    cards = page.locator('#studio-draft-questions > fieldset')
    edit = 'Edit figure parameters'
    dialog = page.get_by_role('dialog', name='Label this diagram')
    sync = page.locator('#studio-sync')

    def copy(hide, keys=(('Graduations', 22, 61), ('Liquid', 39, 70))):
        button(cards.first, 'Make a diagram labeling copy…').click()
        if hide:
            review = page.get_by_role('dialog', name='Check answer labels')
            button(review, 'Hide answers on a copy').click()
        expect(button(dialog, 'Place at center')).to_be_enabled()
        expect(label(dialog, 'Correct name')).to_have_value('')
        expect(label(dialog, 'Image description for students')).to_have_value('')
        for i, (key, left, top) in enumerate(keys):
            if i:
                button(dialog, 'Next').click()
            label(dialog, 'Correct name').fill(key)
            label(dialog, 'Left (%)').fill(str(left))
            label(dialog, 'Top (%)').fill(str(top))
        label(dialog, 'Image description for students').fill('A drawing with two numbered markers.')
        dialog.get_by_label('I checked each pin').check()
        button(dialog, 'Add labeling question').click()
        expect(cards).to_have_count(2)
        expect(sync).to_have_text('Saved')
        assert saves[-1][0] == items[0]
        q = saves[-1][1]
        assert q['worksheetImport'] and not q['approved']
        assert not q.get('verified') and not q.get('answerVerified')
        assert not {'answerCheck', 'sourceCheck', 'answerSeal', 'referenceKey'} & q.keys()
        assert 'PRIVATE' not in json.dumps(q) and 'labels' not in q['diagram']
        return q

    fresh = copy(True)
    art = fresh['diagram']
    expected = dict(settings, show_answers=False)
    assert art['source'] == source and art['params'] == expected and art['id'] != original_id
    assert 'approve' in native(fresh)['error'].lower()
    reviewed = dict(fresh, approved=True)
    result = native(reviewed, ['Graduations', 'Liquid'], ['Liquid', 'Graduations'], [])
    assert result['earned'] == [2, 0, 0] and result['item']['diagram'] == art
    assert art['id'] in result['html']
    for text in ('PRIVATE', 'Graduations', 'Liquid', 'show_answers', 'lab-apparatus'):
        assert text not in result['html']
    for replacement in (dict(id=original_id), dict(params=dict(expected, volume=19.8))):
        assert 'student copy' in native(dict(reviewed, diagram={**art, **replacement}))['error']

    # Copy an already-edited picture without re-rendering. The two items
    # may share a PNG, but their figure settings and keys are independent.
    items[:] = [dict(reviewed, prompt='Label the two features.',
                    parts=[dict(part, blankanswer='PRIVATE '+str(i)) for i, part in enumerate(reviewed['parts'])])]
    page.reload()
    unchanged = copy(False)
    assert unchanged['diagram'] == art
    assert len([r for r in fixture.renders if not r.get('preview')]) == 2
    items[:] = saves[-1]
    page.reload()
    cards.last.get_by_text(edit, exact=True).click()
    volume = label(cards.last, 'Volume reading (mL)')
    expect(volume).to_have_value('22.4')
    expect(label(cards.last, 'Show answers')).not_to_be_checked()
    volume.fill('19.8')
    button(cards.last, 'Apply figure changes').click()
    expect(cards.last.get_by_text(edit, exact=True).locator('..')).not_to_have_attribute('open', '')
    expect(sync).to_have_text('Saved')
    first, revised = saves[-1]
    assert first == items[0] and first['diagram'] == art
    assert revised['diagram']['id'] != art['id'] and revised['diagram']['params'] == dict(expected, volume=19.8)
    assert not revised['approved'] and revised['parts'] == unchanged['parts']
    # Classroom presets use a pinned public filename and matching settings.
    name = 'starter-coordinate-grid'
    params = json.loads((ROOT/'img/studio/hidden-starters.json').read_text())[name]['params']
    items[:] = [dict(original, diagram=dict(id=name, source='coordinate-grid', params=params, alt='PRIVATE grid'))]
    page.reload()
    starter = copy(False, [('Horizontal axis', 15, 50), ('Vertical axis', 50, 14)])
    assert starter['diagram'] == {**items[0]['diagram'], 'alt': art['alt']}
    assert native(dict(starter, approved=True), ['Horizontal axis', 'Vertical axis'])['earned'] == [2]
    assert not errors, errors
    page.close()
    print(width, 'px student render, image proof, label grading, private keys, and independent re-edit passed')


if __name__ == '__main__':
    with sync_playwright() as api:
        browser = getattr(api, os.environ.get('BROWSER', 'chromium')).launch()
        for width in (320, 1180):
            exercise(browser, width)
        browser.close()
