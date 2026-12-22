"""Exercise the teacher's combined numeric review and native scoring with synthetic questions."""
import os
import re

from playwright.sync_api import expect, sync_playwright
from stemstudio_graph_question import engine
from stemstudio_measurement_answer import check_native
from stemstudio_plot_copy import load_questions


def questions():
    imported = dict(type='essay', worksheetImport=True, approved=False, verified=True, answerVerified=True,
                    sourcePage=2, sourceLabel='Synthetic teacher worksheet', sourceWarning='Compare with the printed sheet.',
                    verification='Earlier verification', answerSeal='old', answerCheck={'status': 'review'},
                    sourceCheck={'version': 1})
    return [
        dict(imported, title='Missing angle', points=2, prompt='Find the missing angle y.',
             referenceKey='y = 72°', diagram={'id': 'angles', 'alt': 'An angle labeled y'}),
        dict(imported, title='Distance', points=3, prompt='How far did Sal walk?', referenceKey='20 m'),
        dict(imported, title='Reasoning', points=1, prompt='How far did Sal walk? Explain how you know.',
             referenceKey='20 m'),
        dict(imported, title='Parallel lines', points=4, prompt='Find the missing angle x.',
             referenceKey='x = 36°', diagram={'id': 'parallel-lines', 'alt': 'An angle labeled x'}),
        dict(imported, title='Approved', points=1, prompt='How far did Lee walk?',
             referenceKey='10 m', approved=True),
    ]


def score(angle, distance):
    # Check what students will actually see and what the native trial scores.
    preview = engine(item=angle, preview=True)
    assert preview['scoredParts'] == 1 and preview['points'] == angle['points']
    assert angle['diagram']['alt'] in preview['html'] and 'without the degree sign' in preview['html']
    assert not re.search(r'\b72\b', preview['html']) and angle['sourceLabel'] not in preview['html']
    for answer, credit in [('72', 1), ('71.75', 1), ('72.25', 1), ('71.7499', 0), ('72.2501', 0), ('', 0)]:
        result = engine(item=angle, responses={'qn0': answer})
        assert result['parts'] == [{'credit': credit, 'points': 2}], (answer, result)
    check_native(distance, {'20 m': 1, '2000 cm': 1, '19.5 m': 1, '2050 cm': 1,
                            '19.4999 m': 0, '2050.01 cm': 0, '20': 0, '20 min': 0, '': 0})


def button(parent, name):
    return parent.get_by_role('button', name=name, exact=True)


def fit(dialog):
    assert dialog.evaluate('d=>d.scrollWidth<=d.clientWidth+1')
    assert dialog.page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')


def exercise(browser, width):
    originals = questions()
    page, saves, errors = load_questions(browser, width, originals)
    cards = page.locator('#studio-draft-questions > fieldset')
    launch = button(page, 'Review numeric grading (3)')
    dialog = page.get_by_role('dialog', name='Review numeric grading', exact=True)
    prompt = dialog.get_by_label('Student prompt', exact=True)
    answer = dialog.get_by_label('Correct angle in degrees', exact=True)
    degrees = dialog.get_by_label('Absolute tolerance in degrees', exact=True)
    meters = dialog.get_by_label('Absolute tolerance in m', exact=True)
    use = button(dialog, 'Use number and continue')
    keep = button(dialog, 'Keep written and continue')
    previous = button(dialog, 'Previous')
    cancel = button(dialog, 'Cancel')
    review = button(dialog, 'Review choices')
    apply = button(dialog, 'Apply 2 changes')
    undo = page.locator('#studio-undo-draft')
    edited_prompt = 'The outer angle is a right angle. Find y.'

    def activate(control):
        control.tap() if width == 320 else control.click()

    def saved():
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        assert not errors, errors
        return saves[-1]

    def choose():
        activate(launch)
        expect(dialog).to_be_visible()
        expect(prompt).to_have_value(originals[0]['prompt'])
        expect(answer).to_have_value('72')
        expect(degrees).to_have_value('0')
        expect(dialog.get_by_alt_text(originals[0]['diagram']['alt'])).to_be_visible()
        prompt.fill(edited_prompt)
        degrees.fill('0.25')
        expect(dialog.get_by_role('status')).to_contain_text('71.75° through 72.25°')
        activate(use)
        expect(dialog).to_contain_text(originals[1]['prompt'])
        expect(dialog).to_contain_text('20 m')
        expect(answer).to_have_count(0)
        expect(meters).to_have_value('0')
        meters.fill('0.5')
        expect(dialog.get_by_role('status')).to_contain_text('19.5 m through 20.5 m')
        activate(use)
        expect(answer).to_have_value('36')
        expect(prompt).to_have_value(originals[3]['prompt'])
        activate(keep)
        expect(apply).to_be_enabled()
        expect(button(dialog, 'Change question 1')).to_be_visible()
        expect(button(dialog, 'Change question 2')).to_be_visible()
        expect(button(dialog, 'Change question 3')).to_have_count(0)
        expect(button(dialog, 'Change question 4')).to_be_visible()
        expect(button(dialog, 'Change question 5')).to_have_count(0)
        expect(dialog).to_contain_text('Question 4 · Keep written')
        fit(dialog)

    expect(launch).to_be_visible()
    launch.press('Enter')
    expect(dialog).to_be_visible()
    context=dialog.get_by_label('Angle information in the source')
    expect(use).to_be_disabled()
    expect(context).to_have_value('')
    context.select_option('straight')
    expect(prompt).to_have_value('The angles lie on a straight line. '+originals[0]['prompt'])
    expect(use).to_be_enabled()
    prompt.fill(originals[0]['prompt'])
    expect(use).to_be_disabled()
    expect(previous).to_be_disabled()
    review.press('Enter')
    expect(button(dialog, 'Apply 0 changes')).to_be_disabled()
    button(dialog, 'Change question 1').press('Enter')
    context.select_option('visible')
    for value in ('0', '360', '72.0001', '72'):
        answer.fill(value)
        expect(use).to_be_enabled()
    degrees.fill('.0001')
    expect(dialog.get_by_role('status')).to_contain_text('71.9999° through 72.0001°')
    degrees.fill('0')
    for field, value in [(prompt, ''), (answer, '-1'), (answer, '361'), (answer, '7.2e1'),
                         (answer, '72.00001'), (degrees, '-1'), (degrees, '361'), (degrees, '288'),
                         (degrees, '0.00001')]:
        original = field.input_value()
        field.fill(value)
        expect(use).to_be_disabled()
        expect(field).to_have_attribute('aria-invalid', 'true')
        if value == '288':
            expect(dialog).to_contain_text('accept every angle')
        field.fill(original)
        if field is prompt:
            expect(use).to_be_disabled()
            context.select_option('visible')
        expect(use).to_be_enabled()
    fit(dialog)
    use.press('Enter')
    for value in ('-1', '.00001', '1e2'):
        meters.fill(value)
        expect(use).to_be_disabled()
        expect(meters).to_have_attribute('aria-invalid', 'true')
        expect(dialog).to_contain_text('nonnegative tolerance')
    meters.fill('.5')
    expect(use).to_be_enabled()
    fit(dialog)
    previous.press('Enter')
    expect(answer).to_have_value('72')
    page.keyboard.press('Escape')
    expect(dialog.get_by_role('alert').filter(has_text='Unsaved changes')).to_be_focused()
    cancel.press('Enter')
    expect(dialog).not_to_be_visible()
    expect(undo).to_be_disabled()
    assert not saves

    choose()
    # Editing a previously confirmed choice invalidates the old decision.
    activate(button(dialog, 'Change question 1'))
    expect(prompt).to_have_value(edited_prompt)
    expect(degrees).to_have_value('0.25')
    answer.fill('73')
    review.press('Enter')
    expect(button(dialog, 'Apply 1 change')).to_be_enabled()
    expect(dialog).to_contain_text('Question 1 · No change · written')
    button(dialog, 'Change question 1').press('Enter')
    expect(answer).to_have_value('73')
    expect(use).to_be_enabled()
    use.press('Enter')
    review.press('Enter')
    expect(apply).to_be_enabled()
    expect(dialog).to_contain_text('72.75° through 73.25°')
    button(dialog, 'Change question 2').press('Enter')
    expect(meters).to_have_value('0.5')
    meters.fill('1')
    review.press('Enter')
    expect(button(dialog, 'Apply 1 change')).to_be_enabled()
    expect(dialog).to_contain_text('Question 2 · No change · written')
    activate(cancel)
    expect(dialog).not_to_be_visible()
    expect(undo).to_be_disabled()
    assert not saves

    choose()
    assert not saves
    activate(apply)
    expect(dialog).not_to_be_visible()
    edited = saved()
    expect(cards.first.locator('[data-tolerance]')).to_be_focused()
    for index in (0, 1):
        approval = cards.nth(index).get_by_label('I checked the source')
        expect(approval).to_be_visible()
        expect(approval).not_to_be_checked()
    assert len(saves) == 1 and len(edited) == len(originals)
    assert edited[2:] == originals[2:]
    angle, distance = edited[:2]
    for before, after in zip(originals, edited[:2]):
        for key in ('title', 'points', 'diagram', 'sourcePage', 'sourceLabel', 'sourceWarning', 'worksheetImport'):
            assert after.get(key) == before.get(key), (key, after)
        assert after['type'] == 'number'
        assert not any(after.get(key) for key in ('approved', 'verified', 'answerVerified', 'verification',
                                                 'answerCheck', 'sourceCheck', 'answerSeal'))
    assert angle['number'] == '72' and angle['tolerance'] == '0.25' and 'referenceKey' not in angle
    assert angle['prompt'].startswith(edited_prompt + '\n') and angle['prompt'].count('without the degree sign') == 1
    assert distance['number'] == '20' and distance['units'] == 'm' and distance['tolerance'] == '0.5'
    assert distance['referenceKey'] == originals[1]['referenceKey']
    assert distance['prompt'].startswith(originals[1]['prompt'] + '\n') and 'Include units' in distance['prompt']
    expect(page.get_by_role('button', name=re.compile('^Review numeric grading'))).not_to_be_visible()
    score(angle, distance)
    activate(undo)
    assert saved() == originals
    expect(launch).to_be_visible()
    expect(undo).to_be_disabled()

    # One explicitly kept angle and one undecided angle. A teacher can
    # jump to the summary and apply only the measurement in between.
    revision = len(saves)
    activate(launch)
    activate(keep)
    expect(meters).to_have_value('0')
    activate(use)
    expect(answer).to_have_value('36')
    activate(review)
    expect(dialog).to_contain_text('Question 1 · Keep written')
    expect(dialog).to_contain_text('Question 4 · No change · written')
    assert len(saves) == revision
    activate(button(dialog, 'Apply 1 change'))
    partial = saved()
    assert len(saves) == revision + 1
    assert partial[0] == originals[0] and partial[2:] == originals[2:]
    assert partial[1] == dict(distance, tolerance='0')
    expect(cards.nth(1).locator('[data-tolerance]')).to_be_focused()
    expect(button(page, 'Review numeric grading (2)')).to_be_visible()
    check_native(partial[1], {'20 m': 1, '2000 cm': 1, '20.0001 m': 0})
    activate(undo)
    assert saved() == originals
    activate(page.locator('#studio-redo-draft'))
    assert saved() == partial
    activate(undo)
    assert saved() == originals

    # A concurrent change on an earlier card cannot be overwritten by Apply.
    choose()
    reference = cards.nth(1).locator('[data-review-field=referenceKey]')
    reference.evaluate("""el=>{
        el.value='21 m';
        el.dispatchEvent(new Event('input',{bubbles:true}));
    }""")
    activate(apply)
    expect(dialog.get_by_role('alert').filter(has_text='The draft changed')).to_be_focused()
    activate(cancel)
    current = saved()
    assert current[1]['referenceKey'] == '21 m' and current[1]['type'] == 'essay'
    assert current[0] == originals[0] and current[2:] == originals[2:]
    activate(undo)
    assert saved() == originals
    assert not errors, errors
    page.close()


def missing_images(browser, width):
    originals = questions()[:2]
    for item in originals:
        item['diagram'] = {'id': 'missing-fixture', 'alt': 'Unavailable worksheet figure'}
    page, saves, errors = load_questions(browser, width, originals)
    button(page, 'Review numeric grading (2)').press('Enter')
    dialog = page.get_by_role('dialog', name='Review numeric grading', exact=True)
    for index, label in enumerate(('Correct angle in degrees', 'Absolute tolerance in m')):
        expect(dialog.get_by_label(label, exact=True)).to_be_visible()
        expect(dialog.get_by_role('alert').filter(has_text='Worksheet figure unavailable')).to_be_visible()
        expect(button(dialog, 'Use number and continue')).to_be_disabled()
        fit(dialog)
        if index == 0:
            button(dialog, 'Keep written and continue').press('Enter')
    button(dialog, 'Cancel').press('Enter')
    expect(dialog).not_to_be_visible()
    expect(page.locator('#studio-undo-draft')).to_be_disabled()
    assert not saves and not errors, (saves, errors)
    page.close()


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for width in (320, 1180):
            exercise(browser, width)
            missing_images(browser, width)
            print(width, 'px numeric review, cancel, approval, native scoring, Undo, stale and missing figures passed')
        browser.close()
