"""Teacher-chosen intervals for imported figure parts. Run via the local Playwright + PHP fixture."""
import os

from playwright.sync_api import expect, sync_playwright

from stemstudio_graph_question import engine
from stemstudio_precision import activate, button, fits, opened, panel, saved


def focused(control):
    expect(control).to_be_focused()
    # A focused field behind a sticky image or footer cannot be corrected.
    expect(control).to_be_in_viewport()
    assert control.evaluate('''e=>{
        const r=e.getBoundingClientRect();
        return document.elementFromPoint(r.left+r.width/2,r.top+r.height/2)===e;
    }''')


def exercise(browser, width):
    chart = dict(type='multipart', worksheetImport=True, approved=True, title='Two readings',
                 points=3, prompt='Read both positions from the diagram.',
                 diagram=dict(id='motion-graphs', alt='Motion on two scales'),
                 parts=[dict(type='essay', points=1, prompt='Estimate the initial position: ___ cm', referenceKey='−1.2'),
                        dict(type='essay', points=2, prompt='Approximate the other position: ___ cm', referenceKey='+6.75')])
    page, cards, saves, errors = opened(browser, width, [chart])
    card = cards.first
    launch = button(card, 'Convert written answers')
    form = page.get_by_role('dialog', name='Convert written answers')
    submit = button(form, 'Apply answers')
    approval = card.get_by_label('I checked the source')
    mode = [form.get_by_role('combobox', name=f'Grading for part {n}') for n in (1, 2)]
    answer = form.get_by_label('Answer for part 1')
    margin = [form.get_by_label(f'Absolute tolerance for part {n}') for n in (1, 2)]
    undo = page.locator('#studio-undo-draft')

    activate(launch)
    expect(margin[0]).to_be_hidden()
    mode[0].select_option('number')
    expect(form).to_contain_text('Enter how far')
    activate(submit)
    focused(margin[0])
    for invalid in ('-1', '1e3', '3 cm', '1.0000000000001', '9999999999999'):
        margin[0].fill(invalid)
        activate(submit)
        focused(margin[0])
    margin[0].fill('.2')
    expect(form).to_contain_text('Accept -1.4 through -1, including both limits')
    answer.fill('−.1')
    margin[0].fill('.2')
    expect(form).to_contain_text('Accept -0.3 through 0.1, including both limits')
    # A double alone would collapse both ends into one.
    answer.fill('999999999999.999999999999')
    margin[0].fill('0.000000000001')
    expect(form).to_contain_text('Accept 999999999999.999999999998 through 1000000000000')
    fits(form)
    answer.fill('0.0000000000001')
    activate(submit)
    focused(answer)
    activate(button(form, 'Cancel'))
    expect(approval).to_be_checked()
    expect(undo).to_be_disabled()
    assert not saves

    # An invalid margin must never override the teacher's choice to grade by hand.
    activate(launch)
    mode[0].select_option('number')
    margin[0].fill('-1')
    mode[0].select_option('essay')
    mode[1].select_option('number')
    margin[1].fill('0')
    expect(form).to_contain_text('Target 6.75')
    activate(submit)
    edited = saved(page, saves)[0]
    assert edited['parts'][0] == chart['parts'][0]
    assert edited['parts'][1]['tolerance'] == '0'
    assert not edited['approved']
    activate(undo)
    assert saved(page, saves) == [chart]

    activate(launch)
    for choice in mode:
        choice.select_option('number')
    margin[0].fill('.2')
    activate(submit)
    focused(margin[1])
    margin[1].fill('0.25')
    expect(form).to_contain_text('Accept 6.5 through 7, including both limits')
    activate(submit)
    draft = saved(page, saves)[0]
    assert draft['prompt'] == chart['prompt'] and draft['diagram'] == chart['diagram']
    assert draft['parts'] == [
        dict(type='number', prompt=chart['parts'][0]['prompt'], points=1, number='-1.2', tolerance='0.2'),
        dict(type='number', prompt=chart['parts'][1]['prompt'], points=2, number='6.75', tolerance='0.25')]
    expect(approval).not_to_be_checked()
    assert 'approve' in engine(item=draft)['error'].lower()
    approval.check()
    approved = saved(page, saves)[0]
    preview = engine(item=approved)
    assert preview['scoredParts'] == 2 and preview['points'] == 3
    assert not any(x in preview['html'] for x in ('6.75', '-1.2', 'through 7', 'including both limits'))
    for a, b, credits in (('-1.4', '6.5', (1, 1)), ('-1', '7', (1, 1)),
                          ('-1.400000000001', '7.000000000001', (0, 0)), ('-.9999', '6.75', (0, 1)),
                          ('-1.2', '6.499999999999', (1, 0)), ('', '', (0, 0))):
        parts = engine(item=approved, responses={'qn1000': a, 'qn1001': b})['parts']
        assert parts == [dict(points=i+1, credit=c) for i,c in enumerate(credits)], (a, b, parts)
    assert not errors, errors
    page.close()

    # Reopen from the actual autosaved object. Changing either input refreshes the bounds.
    page, cards, saves, errors = opened(browser, width, [approved])
    first = cards.first.locator('.studio-parts > fieldset').first
    activate(panel(first))
    expect(first).to_contain_text('Accept -1.4 through -1, including both limits')
    assert not saves
    key = first.get_by_label('Correct number', exact=True)
    tol = first.get_by_label('Absolute tolerance', exact=True)
    # The separate answer correction dialog moves the same input out of the part.
    activate(button(cards.first, 'Check answers with figure'))
    check = page.get_by_role('dialog', name='Check answers with figure')
    check.get_by_label('Correct number', exact=True).first.fill('-0.1')
    activate(button(check, 'Done'))
    expect(key).to_have_value('-0.1')
    expect(first).to_contain_text('Accept -0.3 through 0.1')
    tol.fill('.1')
    expect(first).to_contain_text('Accept -0.2 through 0')
    expect(cards.first.get_by_label('I checked the source')).not_to_be_checked()
    tol.fill('')
    expect(first).to_contain_text('Only the exact value is accepted for this estimate')
    for unsupported in ('', '1e-3', 'invalid', '-1'):
        tol.fill(unsupported)
        expect(first).not_to_contain_text('including both limits')
    tol.fill('0.1')
    first.get_by_label('Significant figures').fill('2')
    expect(first).not_to_contain_text('including both limits')
    expect(first).to_contain_text('ignored')
    first.get_by_label('Significant figures').fill('')
    expect(first).to_contain_text('Accept -0.2 through 0')
    fits(first)
    assert not errors, errors
    page.close()

    # Ordinary questions retain their existing default. Only explicit margins add a setting.
    ordinary = dict(chart, parts=[dict(p, prompt='Position: ___ cm') for p in chart['parts']])
    page, cards, saves, errors = opened(browser, width, [ordinary])
    activate(button(cards.first, 'Convert written answers'))
    form = page.get_by_role('dialog', name='Convert written answers')
    form.get_by_role('combobox', name='Grading for part 1').select_option('number')
    expect(form).to_contain_text('Leave blank for the default')
    activate(button(form, 'Apply answers'))
    edited = saved(page, saves)[0]
    assert 'tolerance' not in edited['parts'][0] and edited['parts'][1] == ordinary['parts'][1]
    assert not errors, errors
    page.close()
    # Show the range only for one applicable target. Preserve exact-unit requirements.
    fixed = dict(type='number', points=1, number='3.2', tolerance='0.3', units='cm',
                 exactUnit=True, prompt='Enter a number followed by the unit symbol cm.')
    page, cards, saves, errors = opened(browser, width, [fixed])
    activate(panel(cards.first))
    expect(cards.first).to_contain_text('Accept 2.9 cm through 3.5 cm')
    expect(cards.first.get_by_label('Require this exact unit symbol')).to_be_checked()
    expect(cards.first).to_contain_text('Students must type cm')
    for raw, expected in [('2.9 cm', 1), ('3.5001 cm', 0), ('32 mm', 0), ('3.2', 0)]:
        assert engine(item=fixed, responses={'qn0': raw})['parts'][0]['credit'] == expected
    activate(cards.first.get_by_text('Randomize values per student', exact=True))
    pairs = cards.first.get_by_label('One pair per line')
    pairs.fill('1, 2\n3, 4')
    expect(cards.first).not_to_contain_text('including both limits')
    pairs.fill('')
    expect(cards.first).to_contain_text('Accept 2.9 cm through 3.5 cm')
    assert not errors, errors
    page.close()
    print(width, 'px signed estimates, per-part choice, reopen, privacy and native boundaries passed', flush=True)


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for width in (320, 1180):
            exercise(browser, width)
        browser.close()
