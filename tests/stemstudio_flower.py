"""Offline teacher authoring, live preview and native scoring of a 3D flower."""
import json
import os
from pathlib import Path
import sys
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright
from stemstudio_activity_browser import ROOT, page_html
from stemstudio_graph_question import engine

FLOWER = dict(type='flower3d', format='figure-activity-7', points=1, title='Flower model',
              prompt='Choose the two parts described in the observation notes.',
              targets=['stalk', 'sepal'], partial=True, partWeights={'stalk': 3, 'sepal': 1})
PARTS = json.loads((ROOT/'assessment/libs/flower3d/parts.json').read_text())


def exercise(browser, width, html, exported=None):
    mobile = width < 500
    page = browser.new_page(viewport={'width': width, 'height': 850}, has_touch=mobile, service_workers='block')
    page.set_default_timeout(7500)
    errors, saves, trials, catalogs = [], [], [], []
    mismatched = False
    page.on('pageerror', lambda error: errors.append(str(error)))

    def serve(route):
        req = route.request
        url = urlsplit(req.url)
        assert url.hostname == 'studio.test'
        if url.path == '/course/stemstudio.php':
            return route.fulfill(content_type='text/html', body=html)
        if url.path == '/assessment/libs/flower3d/parts.json':
            catalogs.append(req.url)
            return route.fulfill(json=list(reversed(PARTS)) if mismatched else PARTS)
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'load':
                return route.fulfill(json={'draft': {'document': saves[-1] if saves else None, 'revision': len(saves)},
                    'worksheet': {'document': None, 'revision': 0}, 'courseBooks': [], 'coursePdfs': [],
                    'settings': {'revision': 0, 'document': {'grading': False, 'rubricOverrides': {},
                        'hints': 'none', 'rubric': '', 'hintNotes': ''}}})
            body = req.post_data_json
            if action == 'autosave':
                assert body['revision'] == len(saves)
                saves.append(body['draft'])
                return route.fulfill(json={'revision': len(saves)})
            if action == 'previewItem':
                return route.fulfill(json={'check': engine(item=body['item'], preview=True)})
            if action == 'trialItem':
                trials.append(body)
                return route.fulfill(json=engine(**body))
            if action == 'check':
                checks = []
                for i, item in enumerate(body['draft']['questions']):
                    result = engine(item=item)
                    result['index'] = i
                    checks.append(result)
                return route.fulfill(json={'checks': checks})
            errors.append('Unexpected action '+action)
            return route.abort()
        path = (ROOT/url.path.lstrip('/')).resolve()
        if path.is_relative_to(ROOT) and path.is_file():
            return route.fulfill(path=path)
        return route.abort()

    def button(scope, name):
        return scope.get_by_role('button', name=name, exact=True)

    def activate(control):
        control.tap() if mobile else control.click()

    def click(scope, name):
        activate(button(scope, name))

    def upload(item):
        with page.expect_file_chooser() as chooser:
            click(page, 'Import figure activity')
        chooser.value.set_files({'name': 'flower.activity.json', 'mimeType': 'application/json',
                                 'buffer': json.dumps(item).encode()})

    def stored():
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        assert not errors, errors
        return saves[-1]['questions']

    def fits(el):
        assert el.evaluate('e=>e.scrollWidth<=e.clientWidth+1')
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')

    def compact(scope):
        # Sidebar and generic label styles must not override the viewer.
        buttons = scope.locator('.fl-plant-magnify button')
        assert buttons.evaluate_all('''els => {
            const [out, inside] = els.map(el=>el.getBoundingClientRect());
            return out.width>=44 && inside.width>=44 && out.right<=inside.left &&
                Math.abs(out.top-inside.top)<2;
        }''')
        expect(scope.locator('.fl-plant-jump')).to_have_css('display', 'grid')
        expect(scope.locator('.fl-plant-inspect-actions')).to_be_hidden()

    def point(scope, number):
        return scope.locator('.fl-plant-parts button').nth(number-1)

    def trial(scope, expected):
        click(scope, 'Check trial score')
        expect(scope.locator('.studio-trial [role=status]')).to_contain_text(expected)

    page.route('**/*', serve)
    page.goto('https://studio.test/course/stemstudio.php')
    expect(button(page, 'Import figure activity')).to_be_visible()
    page.evaluate("""() => {
        const start=window.plantcellStart;
        window.plantCalls=[];
        window.destroyed=0;
        window.plantcellStart=(config,host,box)=>{
            plantCalls.push(structuredClone(config));
            const model=start(config,host,box);
            if (model) {
                const destroy=model.destroy;
                model.destroy=()=>{ destroyed++;destroy(); };
            }
            return model;
        };
    }""")
    upload(FLOWER)
    cards = page.locator('#studio-draft-questions > fieldset')
    card = cards.first
    live = page.locator('#studio-live')
    answer = live.locator('[data-trial-field=qn0]')
    expect(cards).to_have_count(1)
    expected = {k: v for k, v in FLOWER.items() if k != 'format'}
    assert stored() == [expected]
    expect(live.locator('canvas')).to_be_visible()
    expect(live.locator('.fl-plant-parts button')).to_have_count(10)
    public = page.evaluate('plantCalls.at(-1)')
    assert public == dict(flower=True, count=2, parts=[
        dict(id='p'+str(i+1), clue=part['clue'], color=part['color']) for i, part in enumerate(PARTS)])
    assert 'Flower stalk' not in live.inner_text()
    assert '3 shares' not in live.inner_text()
    fits(live.locator('.fl-plant'))
    compact(live)
    revision = len(saves)
    live.locator('.fl-plant-jump select').select_option('10')
    expect(button(live, 'Select Part 10')).to_be_visible()
    expect(answer).to_have_value('')
    click(live, 'Back to view')
    compact(live)
    activate(point(live, 10))
    expect(answer).to_have_value('10')
    expect(live.locator('.fl-plant-info')).to_contain_text('1 of 2 selected')
    trial(live, '0.75 of 1 point')
    point(live, 2).press('Enter')
    expect(answer).to_have_value('2, 10')
    trial(live, '1 of 1 point')
    activate(point(live, 3))
    expect(live.locator('.fl-plant-info')).to_contain_text('3 selected. Choose 2.')
    expect(answer).to_have_value('2, 3, 10')
    trial(live, '0 of 1 point')
    answer.fill('10,10')
    expect(live).to_contain_text('Use different part numbers')
    trial(live, '0 of 1 point')
    click(live, 'Reset response')
    expect(answer).to_have_value('')
    assert not live.locator('.fl-plant-parts [aria-pressed=true]').count()
    assert len(saves) == revision and stored() == [expected]

    panel = card.locator('.studio-specimen')
    open_key = card.get_by_text('Choose answers on the 3D model', exact=True)
    activate(open_key)
    expect(panel.locator('canvas')).to_be_visible()
    expect(button(panel, 'Flower stalk')).to_have_attribute('aria-pressed', 'true')
    expect(button(panel, 'Sepal')).to_have_attribute('aria-pressed', 'true')
    fits(panel)
    compact(panel)
    panel.locator('.fl-plant-jump select').select_option('8')
    expect(button(panel, 'Add to key (Ovule)')).to_be_visible()
    expect(button(panel, 'Ovule')).to_have_attribute('aria-pressed', 'false')
    button(panel, 'Add to key (Ovule)').press('Escape')
    compact(panel)
    box = lambda name: card.get_by_role('checkbox', name=name, exact=True)
    expect(card.get_by_role('group', name='Correct structures')).to_be_visible()
    expect(card).to_contain_text('Answer key · 2 structures')
    expect(box('Flower stalk')).to_be_checked()
    expect(box('Ovule')).not_to_be_checked()
    button(panel, 'Ovary').press('ArrowRight')
    expect(button(panel, 'Ovule')).to_be_focused()
    button(panel, 'Ovule').press('PageUp')
    expect(panel.locator('canvas')).to_be_focused()
    expect(button(panel, 'Back to Ovule')).to_be_visible()
    panel.locator('canvas').press('Escape')
    expect(button(panel, 'Ovule')).to_be_focused()
    assert stored() == [expected]
    button(panel, 'Ovule').press('Enter')
    expect(box('Ovule')).to_be_checked()
    expect(card).to_contain_text('Answer key · 3 structures')
    expect(card.get_by_label('Ovule shares')).to_have_value('1')
    box('Sepal').uncheck()
    expect(button(panel, 'Sepal')).to_have_attribute('aria-pressed', 'false')
    card.get_by_label('Ovule shares').fill('0')
    expect(button(card, 'Try as student')).to_be_disabled()
    card.get_by_label('Ovule shares').fill('3')
    card.get_by_label('Flower stalk shares').fill('1')
    card.get_by_label('Points', exact=True).fill('8')
    expect(card).to_contain_text('Ovule 75%')
    expect(card).to_contain_text('Flower stalk 25%')
    updated = stored()[0]
    assert updated['targets'] == ['stalk', 'ovule'] and updated['partWeights'] == {'stalk': 1, 'ovule': 3}
    assert updated['points'] == 8
    partial = card.get_by_label('Allow partial credit')
    partial.uncheck()
    assert 'partWeights' not in stored()[0]
    partial.check()
    assert stored()[0] == updated
    activate(open_key)
    expect(panel.locator('canvas')).to_have_count(0)
    activate(open_key)
    expect(button(panel, 'Ovule')).to_have_attribute('aria-pressed', 'true')
    assert len(catalogs) == 1
    assert page.evaluate('destroyed') > 0
    click(card, 'Try as student')
    practice = page.get_by_role('dialog', name='Practice the question')
    expect(practice.locator('canvas')).to_be_visible()
    fits(practice)
    assert 'Flower stalk' not in practice.inner_text()
    activate(point(practice, 8))
    expect(practice.locator('.fl-plant-info')).to_contain_text('1 of 2 selected')
    if mobile:
        page.set_viewport_size({'width': 320, 'height': 568})
        click(practice, 'View model')
        expect(practice.locator('canvas')).to_be_focused()
        expect(button(practice, 'Back to Part 8')).to_be_visible()
        assert practice.locator('canvas').evaluate("""el=>{
            const r=el.getBoundingClientRect(), d=el.closest('dialog').getBoundingClientRect();
            return r.top>=d.top && r.bottom<=d.bottom && r.bottom<=innerHeight;
        }""")
        page.keyboard.press('Escape')
        expect(practice).to_be_visible()
        expect(point(practice, 8)).to_be_focused()
        page.set_viewport_size({'width': width, 'height': 850})
    click(practice, 'Check selection')
    expect(practice.locator('p[role=status]')).to_contain_text('75%')
    activate(point(practice, 10))
    click(practice, 'Check selection')
    expect(practice.locator('p[role=status]')).to_contain_text('100%')
    activate(point(practice, 1))
    expect(practice.locator('.fl-plant-info')).to_contain_text('3 selected. Choose 2.')
    click(practice, 'Check selection')
    expect(practice.locator('p[role=status]')).to_contain_text('· 0%')
    click(practice, 'Close')
    assert stored() == [updated]
    page.locator('#studio-check').click()
    engine_card = page.locator('#studio-preview article').first
    expect(engine_card.locator('canvas')).to_be_visible()
    activate(point(engine_card, 8))
    trial(engine_card, '6 of 8 points')
    assert trials[-1]['responses'] == {'qn0': '8'}
    expect(answer).to_have_value('')
    fits(engine_card.locator('.fl-plant'))

    # Simulate a stale parts.json with the wrong order. A guessed mapping
    # must never replace the accessible numbered list or lose a typed answer.
    mismatched = True
    page.reload()
    expect(button(live, 'Retry 3D view')).to_be_visible()
    expect(live.locator('canvas')).to_have_count(0)
    expect(live.locator('ul li')).to_have_count(10)
    answer.fill('10')
    trial(live, '2 of 8 points')
    mismatched = False
    # A partially mounted player can already have displaced the numbered
    # list. Retry must restore the list, answer and a usable mount location.
    page.evaluate("""() => {
        const start=window.plantcellStart;
        window.plantcellStart=(config,host,box)=>{
            window.plantcellStart=start;
            host.replaceChildren();
            host.dataset.ready='1';
            box.value='';
            throw Error('Simulated model initialization failure');
        };
    }""")
    click(live, 'Retry 3D view')
    expect(button(live, 'Retry 3D view')).to_be_visible()
    expect(live.locator('ul li')).to_have_count(10)
    expect(answer).to_have_value('10')
    click(live, 'Retry 3D view')
    expect(point(live, 10)).to_have_attribute('aria-pressed', 'true')
    expect(answer).to_have_value('10')
    assert stored() == [updated]
    assert len(catalogs) == 3

    # A single target should switch the player to replace instead of add.
    box('Ovule').uncheck()
    expect(partial).to_be_disabled()
    expect(partial).not_to_be_checked()
    single = stored()[0]
    assert 'partWeights' not in single and single['partial'] is True
    page.reload()
    expect(live).to_contain_text('Select one part')
    expect(card).to_contain_text('Answer key · 1 structure')
    activate(point(live, 2))
    activate(point(live, 10))
    expect(answer).to_have_value('10')
    trial(live, '8 of 8 points')
    box('Ovule').check()
    expect(partial).to_be_checked()
    assert stored()[0] == {**single, 'targets': ['stalk', 'ovule']}
    box('Flower stalk').uncheck()
    box('Ovule').uncheck()
    expect(card).to_contain_text('Answer key empty')
    expect(button(card, 'Try as student')).to_be_disabled()
    box('Flower stalk').check()
    box('Ovule').check()
    assert stored()[0] == {**single, 'targets': ['stalk', 'ovule']}
    if exported:
        upload(exported)
        expect(cards).to_have_count(2)
        assert stored()[1] == {k: v for k, v in exported.items() if k != 'format'}
        activate(cards.last.get_by_text('Choose answers on the 3D model', exact=True))
        expect(cards.last.locator('canvas')).to_be_visible()

    # Both model families can share one draft. A teacher should be able
    # to use the library, switch specimens and return to the saved key.
    before = stored()
    starters = [('Interactive 3D plant cell', 'plantcell', ['nucleus', 'chloroplast']),
                ('Interactive 3D flower', 'flower3d', ['anther', 'filament']),
                ('From flower to fruit', 'flower3d', ['ovary', 'ovule'])]
    for index, (title, kind, ids) in enumerate(starters, len(before)+1):
        activate(page.locator('#studio-browse'))
        picker = page.locator('#studio-filter')
        picker.get_by_role('combobox', name='Subject').select_option(label='Biology')
        picker.get_by_label('Search topics and objectives').fill(title)
        activate(page.locator('#studio-results').get_by_text(title, exact=True))
        expect(cards).to_have_count(index)
        item = stored()[-1]
        assert item['type'] == kind and item['targets'] == ids
        activate(cards.last.get_by_text('Choose answers on the 3D model', exact=True))
        choices = cards.last.locator('.fl-plant-parts')
        expect(choices.locator('button')).to_have_count(10 if kind == 'flower3d' else 7)
        expect(choices.locator('[aria-pressed=true]')).to_have_count(2)
        expect(choices).to_contain_text('Flower stalk' if kind == 'flower3d' else 'Cell wall')
    saved = stored()
    assert saved[:len(before)] == before
    page.locator('#studio-check').click()
    published = page.locator('#studio-preview article')
    expect(published).to_have_count(len(saved))
    for i, (_, kind, _) in enumerate(starters, len(before)):
        expect(published.nth(i).locator('.fl-plant-parts button')).to_have_count(10 if kind == 'flower3d' else 7)
    activate(point(published.last, 7))
    activate(point(published.last, 8))
    trial(published.last, '2 of 2 points')
    assert trials[-1]['responses'] == {'qn0': '7, 8'}
    assert stored() == saved
    assert not errors, errors
    print(width, 'px flower model selection, weighted scoring, rehearsal, fallback and reload passed')
    page.close()


if __name__ == '__main__':
    sample = json.loads(Path(sys.argv[1]).read_text()) if len(sys.argv) > 1 else None
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        template = page_html()
        for size in (320, 1180):
            exercise(browser, size, template, sample)
        browser.close()
