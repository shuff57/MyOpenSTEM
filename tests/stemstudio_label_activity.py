"""Synthetic teacher copy, autosave and native student labeling, entirely offline."""
import json
import os
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright
from figure_pointer import interrupted_drag
from stemstudio_activity_browser import ROOT, page_html
from stemstudio_label_handoff import engine
from stemstudio_figure_browser import HELPERS

SOURCE = dict(type='essay', title='Original', points=4, prompt='Explain the diagram.',
              worksheetImport=True, approved=True, sourceLabel='Synthetic worksheet', sourcePage=3,
              referenceKey='PRIVATE SOURCE', diagram=dict(id='cell-diagram', alt='Original picture.'))


def exercise(browser, width):
    phone = width < 500
    context = browser.new_context(viewport={'width': width, 'height': 810}, has_touch=phone, service_workers='block')
    context.set_default_timeout(5500)
    errors, saves = [], []
    context.on('weberror', lambda event: errors.append(str(event.error)))
    teacher = context.new_page()
    # Force the local render route on even without the verSHion binary.
    html = page_html().replace(b'data-engine="0"', b'data-engine="1"')
    original = dict(title='Review a diagram', questions=[SOURCE])

    def respond(route):
        req = route.request
        url = urlsplit(req.url)
        if url.hostname != 'studio.test':
            errors.append('Unexpected route')
            return route.abort()
        if url.path == '/course/stemstudio.php':
            return route.fulfill(content_type='text/html', body=html)
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
            if action == 'load':
                return route.fulfill(json={
                    'draft': {'document': saves[-1] if saves else original, 'revision': len(saves)},
                    'worksheet': {'document': None, 'revision': 0}, 'courseBooks': [], 'coursePdfs': [],
                    'settings': {'revision': 0, 'document': {'grading': False, 'rubricOverrides': {},
                                                           'hints': 'none', 'rubric': '', 'hintNotes': ''}}})
            if action == 'autosave':
                assert req.post_data_json['revision'] == len(saves)
                saves.append(req.post_data_json['draft'])
                return route.fulfill(json={'revision': len(saves)})
            if action == 'importCost':
                return route.fulfill(json={'usage': {'calls': 0, 'total': 0, 'latest': 0}})
            if action == 'previewItem':
                return route.fulfill(json={'check': engine(dict(req.post_data_json['item'], approved=True))})
            if action == 'renderFigure':
                assert req.post_data_json['id'] == 'cell-diagram'
                assert req.post_data_json['params']['show_answers'] is False
                return route.fulfill(json={'id': 'studio-' + '6'*64})
            errors.append(action)
            return route.abort()
        if url.path.startswith('/assessment/qimages/'):
            return route.fulfill(path=ROOT/'img/studio/cell-diagram.png')
        asset = (ROOT / url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    context.route('**/*', respond)
    teacher.goto('https://studio.test/course/stemstudio.php')
    cards = teacher.locator('#studio-draft-questions > fieldset')
    expect(cards).to_have_count(1)
    dialog = teacher.get_by_role('dialog', name='Label this diagram')
    launch = 'Make a diagram labeling copy…'

    def start(card, hide=False):
        card.get_by_role('button', name=launch, exact=True).click()
        review = teacher.get_by_role('dialog', name='Check answer labels')
        expect(review.or_(dialog)).to_be_visible()
        if review.is_visible():
            review.get_by_role('button', name='Hide answers on a copy' if hide else 'Use current labels').click()
        expect(dialog).to_be_visible()
        expect(dialog.locator('img')).to_be_visible()
        expect(action('Place at center')).to_be_enabled()

    def action(label):
        return dialog.get_by_role('button', name=label, exact=True)

    def field(label):
        return dialog.get_by_label(label, exact=True)

    def fits():
        assert not errors, errors
        assert dialog.evaluate('d=>d.scrollWidth<=d.clientWidth+1')
        assert teacher.evaluate('document.documentElement.scrollWidth<=innerWidth+1')

    def point(fx, fy):
        img = dialog.locator('img')
        img.scroll_into_view_if_needed()
        b = img.bounding_box()
        x, y = b['x']+b['width']*fx, b['y']+b['height']*fy
        if phone:
            teacher.touchscreen.tap(x, y)
        else:
            teacher.mouse.click(x, y)

    start(cards.first)
    expect(dialog.locator('h2')).to_be_focused()
    assert dialog.locator('.sla-pin:visible').count() == 0
    fits()
    action('Place at center').click()
    expect(action('Move label 1')).to_be_focused()
    interrupted_drag(teacher, action('Move label 1'))
    expect(field('Left (%)')).to_have_value('50')
    expect(field('Top (%)')).to_have_value('50')
    action('Move label 1').press('Shift+ArrowLeft')
    expect(field('Left (%)')).to_have_value('45')
    action('Undo').click()
    expect(field('Left (%)')).to_have_value('50')
    action('Redo').click()
    expect(field('Left (%)')).to_have_value('45')
    action('Cancel').click()
    expect(dialog).to_have_count(0)
    assert not saves and not errors, (saves, errors)
    start(cards.first)
    dialog.get_by_text('Paste a list of names', exact=True).click()
    paste = field('Names to place')
    paste.fill('Wall, WALL')
    expect(action('Use these names')).to_be_disabled()
    paste.fill('Wall\nNucleus')
    action('Use these names').click()
    expect(field('Correct name')).to_have_value('Wall')
    bank = field('Offer a draggable word bank to students')
    bank.check()
    terms = dialog.locator('.sla-terms span')
    expect(terms).to_have_count(2)
    order = terms.all_text_contents()
    action('Mix again').click()
    assert terms.all_text_contents() == order[::-1]
    action('Undo').click()
    assert terms.all_text_contents() == order
    action('Redo').click()
    assert terms.all_text_contents() == order[::-1]
    bank.uncheck()
    point(.2, .2)
    expect(field('Correct name')).to_have_value('Nucleus')
    point(.73, .6)
    expect(dialog.locator('.sla-pin:visible')).to_have_count(2)
    action('Zoom in').click()
    assert dialog.locator('.sla-scroll').evaluate('e=>e.scrollWidth>e.clientWidth')
    action('Fit image').click()
    expect(action('Fit image')).to_be_disabled()
    action('Add label').click()
    field('Correct name').fill('Other')
    action('Remove label').click()
    expect(action('Remove label')).to_be_disabled()
    expect(field('Correct name')).to_have_value('Nucleus')
    first = action('Move label 1')
    first.scroll_into_view_if_needed()
    before = first.bounding_box()
    assert before['width'] >= 44 and before['height'] >= 44
    x, y = before['x'] + before['width']/2, before['y'] + before['height']/2
    teacher.mouse.move(x, y)
    teacher.mouse.down()
    teacher.mouse.move(x+35, y+15, steps=6)
    teacher.mouse.up()
    assert float(field('Left (%)').input_value()) > 22
    action('Undo').click()
    assert 19 <= float(field('Left (%)').input_value()) <= 21
    field('Points for this label').fill('0.5')
    dialog.get_by_text('Alternatives and printed marker', exact=True).click()
    field('Also accept 1').fill('Cell wall')
    field('Printed marker (optional)').fill('A')
    action('Next').click()
    field('Printed marker (optional)').fill('A')
    dialog.get_by_text('Alternatives and printed marker', exact=True).click()
    action('Previous').click()
    action('Review label 2').click()
    expect(field('Printed marker (optional)')).to_be_focused()
    expect(field('Correct name')).to_have_value('Nucleus')
    field('Printed marker (optional)').fill('B')
    field('Points for this label').fill('1.5')
    alt = field('Image description for students')
    alt.fill('A is the cell wall.')
    confirm = dialog.get_by_label('I checked each pin')
    expect(confirm).to_be_disabled()
    alt.fill('A plant cell with markers at the upper left and lower right.')
    expect(confirm).to_be_enabled()
    confirm.check()
    submit = action('Add labeling question')
    expect(submit).to_be_enabled()
    bank.check()
    expect(confirm).not_to_be_checked()
    extras = field('Distractors (optional)')
    extras.fill('CELL WALL')
    expect(confirm).to_be_disabled()
    extras.fill('Chloroplast, Vacuole')
    expect(dialog.locator('.sla-terms span')).to_have_count(4)
    assert sorted(dialog.locator('.sla-terms span').all_text_contents()) == ['Chloroplast', 'Nucleus', 'Vacuole', 'Wall']
    confirm.check()
    action('Mix again').click()
    expect(confirm).not_to_be_checked()
    confirm.check()
    fits()
    submit.click()
    expect(cards).to_have_count(2)
    expect(teacher.locator('#studio-sync')).to_have_text('Saved')
    assert not errors, errors
    assert len(saves) == 1
    source, question = saves[-1]['questions']
    assert source == SOURCE, source
    assert question['worksheetImport'] and not question['approved']
    assert question['sourcePage'] == SOURCE['sourcePage'] and question['sourceLabel'] == SOURCE['sourceLabel']
    expect(teacher.locator('.worksheet-review-list > details > summary').last).to_contain_text('Page 3 · Needs review')
    assert question['points'] == 2 and [p['points'] for p in question['parts']] == [.5, 1.5]
    assert 'PRIVATE' not in json.dumps(question)
    assert engine(question) == {'needsReview': True}

    teacher.reload()
    expect(cards).to_have_count(2)
    start(cards.last)
    action('Use 2 saved answers').click()
    expect(dialog.locator('.sla-pin:visible')).to_have_count(2)
    expect(field('Correct name')).to_have_value('Wall')
    expect(field('Points for this label')).to_have_value('0.5')
    expect(field('Also accept 1')).to_have_value('Cell wall')
    bank.check()
    extras.fill('Vacuole, Chloroplast')
    alt.fill('Same drawing, with two markers.')
    expect(confirm).to_be_disabled()
    expect(dialog.get_by_text('That labeling exercise is already', exact=False)).to_be_visible()
    action('Mix again').click()
    expect(confirm).to_be_disabled()
    action('Cancel').click()
    start(cards.last, hide=True)
    action('Use 2 saved answers').click()
    expect(dialog.locator('.sla-pin:visible')).to_have_count(0)
    expect(field('Correct name')).to_have_value('Wall')
    expect(field('Left (%)')).to_have_value('')
    expect(field('Top (%)')).to_have_value('')
    expect(field('Printed marker (optional)')).to_have_value('')
    expect(confirm).to_be_disabled()
    action('Cancel').click()
    assert len(saves) == 1

    approved = dict(question, approved=True)
    render = engine(approved)
    assert 'PRIVATE' not in json.dumps(render) and 'Cell wall' not in json.dumps(render)
    assert list(map(float, render['weights'])) == [.5, 1.5]
    student = context.new_page()
    student.set_content('<base href="https://studio.test/"><form>'+render['html']+'</form>')
    student.add_script_tag(path=str(ROOT/'javascript/stemstudio-labels.js'))
    marker = student.locator('.studio-pin-number')
    if not marker.count():
        student.locator('.studio-answer-layout').click()
    expect(marker).to_have_count(2)
    chip = student.get_by_role('button', name='Nucleus', exact=True)
    if phone:
        chip.tap()
        marker.nth(1).tap()
    else:
        chip.drag_to(marker.nth(1))
    expect(student.locator('#qn1001')).to_have_value('Nucleus')
    student.get_by_role('button', name='Wall', exact=True).press('Enter')
    marker.nth(0).press('Enter')
    expect(student.locator('#qn1000')).to_have_value('Wall')
    responses = student.evaluate("Object.fromEntries(new FormData(document.querySelector('form')))")
    assert engine(approved, responses=responses)['scores'] == [.25, .75]
    responses['qn1000'] = 'Cell wall'
    assert engine(approved, responses=responses)['scores'] == [.25, .75]
    responses['qn1001'] = 'Vacuole'
    assert engine(approved, responses=responses)['scores'] == [.25, 0]
    assert not errors, errors
    student.close()

    # Exercise the offline hook with a real saved question and a fresh image
    # URL. The host has no draft model and receives only confirmed changes.
    core = {k: question[k] for k in ('type', 'title', 'prompt', 'points', 'diagram', 'parts')}
    teacher.evaluate("""async saved=>{
        const {openLabelActivity,offerLabelActivity}=await import('/javascript/stemstudio-label-activity.js');
        const root=document.createElement('div');
        document.body.append(root);
        root.className='stem-studio';
    """+HELPERS+"""
        const tools={root,node,field,button};
        window.book=()=>openLabelActivity({...tools,id:saved.diagram.id,src:'/img/studio/cell-diagram.png',saved,
            apply:q=>{window.returned=q;}});
        const item=structuredClone(saved);
        const card=node('div',null,root);
        const state=window.harness={draft:{questions:[item]}};
        offerLabelActivity({...tools,card,actions:card,state,item,active:()=>true,
            byId:()=>card,imageUrl:()=>'/img/studio/cell-diagram.png',studentImage:callback=>callback(item.diagram.id),
            append:q=>state.added=q,message:m=>state.warning=m});
        window.testStart=()=>card.querySelector('button').click();
    }""", core)
    teacher.evaluate("()=>{book();}")
    expect(action('Place at center')).to_be_enabled()
    expect(field('Correct name')).to_have_value('Wall')
    expect(alt).to_have_value(core['diagram']['alt'])
    expect(bank).to_be_checked()
    assert [s.strip() for s in extras.input_value().splitlines()] == [
        s for s in core['diagram']['labels'].split(', ') if s in ('Vacuole', 'Chloroplast')]
    expect(confirm).not_to_be_checked()
    confirm.check()
    action('Save label exercise').click()
    assert teacher.evaluate('returned') == core
    expect(dialog).to_have_count(0)
    teacher.evaluate("()=>{book();}")
    bank.uncheck()
    confirm.check()
    action('Save label exercise').click()
    typed = teacher.evaluate('returned')
    assert typed['parts'] == core['parts'] and 'labels' not in typed['diagram']
    assert 'Wall' not in json.dumps(engine(typed))

    def open_test():
        teacher.evaluate('testStart()')
        expect(action('Place at center')).to_be_enabled()
        action('Use 2 saved answers').click()
        alt.fill('A plant cell with two marks.')
        confirm.check()
        expect(submit).to_be_enabled()

    open_test()
    teacher.evaluate("harness.draft.extra='Z'.repeat(2500001);true")
    submit.click()
    expect(dialog.get_by_text('This would exceed the draft size', exact=False)).to_be_visible()
    assert not teacher.evaluate('harness.added||null')
    action('Cancel').click()
    teacher.evaluate("delete harness.draft.extra")
    open_test()
    teacher.evaluate("harness.draft.questions[0].prompt+=' updated'")
    submit.click()
    expect(dialog.get_by_text('The original question changed.', exact=False)).to_be_visible()
    assert not teacher.evaluate('harness.added||null')
    action('Cancel').click()
    teacher.evaluate('harness.draft.questions.length=100')
    teacher.evaluate('testStart()')
    assert '100 questions' in teacher.evaluate('harness.warning')
    assert not teacher.evaluate('harness.added||null')
    teacher.evaluate('harness.draft.questions.length=1')
    open_test()
    submit.click()
    expect(dialog).to_have_count(0)
    independent = teacher.evaluate('harness.added')
    assert independent == dict(typed, diagram=dict(typed['diagram'], alt='A plant cell with two marks.'))
    # Native math aliases cannot be plausible distractors if the grader
    # actually awards them credit. Exercise all 26 fields together.
    symbols = [('β-actin', 'beta-actin'), ('Na−', 'Na-'), ('H₂O', 'H_2O'), ('Ca²', 'Ca^2'),
               ('O’Connor', "O'Connor"), ('50°', '50degree'), ('√2', 'sqrt2'), ('Ω', 'omega')]
    pairs = symbols + [(f'Term {i}', f'Term {i}') for i in range(len(symbols), 24)] + [('Co', 'Co'), ('CO', 'CO')]
    dense = teacher.evaluate("""async pairs=>{
        const {labelQuestion}=await import('/javascript/stemstudio-label-activity.js');
        const rows=pairs.map(([name],i)=>({name,x:(i%5)*25,y:Math.floor(i/5)*20,points:1,matchCase:i>=24}));
        const setup={id:'cell-diagram',rows,prompt:'Label each location.',alt:'A diagram with markers.',bank:true};
        return {question:labelQuestion(setup).question,
            errors:pairs.map(([,extra])=>labelQuestion({...setup,extra}).error)};
    }""", pairs)
    assert all('distractor repeats' in err for err in dense['errors'])
    assert len(engine(dense['question'])['weights']) == 26
    responses = {f'qn{1000+i}': alias for i, (_, alias) in enumerate(pairs)}
    # Native scores are rounded to four decimals per field. The raw
    # acceptance flags are exact for a 26-way split.
    assert engine(dense['question'], responses=responses)['raw'] == [1]*26
    responses.update(qn1024='CO', qn1025='Co')
    assert engine(dense['question'], responses=responses)['raw'] == [1]*24 + [0, 0]
    assert not errors, errors
    assert len(saves) == 1
    context.close()
    print(width, 'px: independent label exercise, bank, native approval, scoring, saved copy and stale guards passed')


if __name__ == '__main__':
    with sync_playwright() as api:
        browser = getattr(api, os.environ.get('BROWSER', 'chromium')).launch()
        for size in (320, 1180):
            exercise(browser, size)
        browser.close()
