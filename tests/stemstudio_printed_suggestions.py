"""Offline check for teacher-reviewed measurements, tissue labels and prose.
Set PHP_BIN to a PHP CLI with SQLite and mbstring, BROWSER to a Playwright engine.
"""
import os
from playwright.sync_api import expect, sync_playwright
from stemstudio_label_handoff import engine
from stemstudio_manual_parts import recovered
from stemstudio_plot_copy import load_questions


def cases():
    # The stock leaf art has answers. Test the warning and keep it unapproved.
    for points, picture, heading, first, gap, second, final in [
        (1, 'rectangle', 'Measure the planting bed in the diagram.',
         'Perimeter: ____ m', '   ', 'Area: ____ m²', 'Describe why a fence along one edge changes the order.'),
        (4, 'motion-graphs', 'Read the positions from the graph.',
         'Position at 7 s: ____ m', '    ', 'Position at 10 s: [blank] m',
         'In one sentence, explain how the graph shows a stop.'),
        (4, 'bar-chart', 'Find the percentages from the bar chart.',
         'Walked: ___ %', '\n', 'Rode a bus: ___ %', 'Compare these groups in words.'),
        (5, None, 'Two pots lose water. One has a cover.',
         'Uncovered loss: ____ g', ' ', '→ Covered loss: ____ g', 'Explain one way to improve the comparison.'),
        (4, 'leaf-cross-section', 'Use the arrows in the diagram to identify the tissues.',
         'Water to leaves → ___', '    ', 'Sugars from leaves → ____', 'Describe the effect of a blocked sugar pathway.')
    ]:
        item = dict(type='essay', title='Observation', points=points, worksheetImport=True,
                    prompt=heading+'\n'+first+gap+second+'\n'+final, sourcePage=3, sourceLabel='Practice',
                    referenceKey='Private teacher guide', sourceCheck=dict(version=1,pageHash='e'*64))
        if picture:
            item.update(diagram=dict(id=picture, alt='Original diagram'),
                        sourceWarning='This image is a source crop. Check for visible answers.')
        yield item, heading, [first, second, final]


def exercise(browser, width, examples):
    originals = [row[0] for row in examples]
    protected = dict(originals[0], approved=True)
    ambiguous = dict(originals[0], prompt='Record either unit.\nVolume: ____ mL or ____ L\nExplain your choice.')
    original = [*originals, protected, ambiguous]
    page, saves, errors = load_questions(browser, width, original)
    cards = page.locator('#studio-draft-questions > fieldset')
    expect(cards).to_have_count(len(original))
    sync = page.locator('#studio-sync')
    undo = page.locator('#studio-undo-draft')

    def activate(control):
        if width < 500:
            control.tap()
        else:
            control.press('Space')

    def toggle(card):
        return card.get_by_role('button', name='Split printed responses', exact=True)

    for i in [len(originals),len(originals)+1]:
        expect(toggle(cards.nth(i))).to_have_count(0)
    for i, (item, heading, parts) in enumerate(examples):
        card = cards.nth(i)
        button = toggle(card)
        group = card.get_by_role('group', name='Split printed responses')
        boxes = group.get_by_role('checkbox')
        apply = group.get_by_role('button', name='Use 3 written parts')
        activate(button)
        expect(group).to_contain_text('Review the three suggested parts')
        expect(boxes).to_have_count(4)
        expect(boxes.first).to_be_focused()
        expect(boxes.first).not_to_be_checked()
        for j in [1,2,3]:
            expect(boxes.nth(j)).to_be_checked()
            assert boxes.nth(j).evaluate('el=>el.parentNode.getBoundingClientRect().height>=44')
        if item['prompt'].count('\n')==2:
            for j, word in [(1,'first'),(2,'second')]:
                assert word+' blank on line 2' in boxes.nth(j).get_attribute('aria-label')
            assert 'on line 3' in boxes.last.get_attribute('aria-label')
        total = item['points']
        label = str(total)+(' point total' if total==1 else ' points total')
        shares = [(total*100//3+(j<total*100%3))/100 for j in range(3)]
        expect(group).to_contain_text(f'{shares[0]:g} point')
        expect(group.get_by_role('status')).to_have_text('3 written parts · '+label)
        if 'diagram' in item:
            expect(group).to_contain_text('Check the diagram for visible answers')
        assert 'Private' not in group.inner_text()
        assert group.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
        if i==0:
            if width>=500:
                page.keyboard.press('Tab')
                expect(boxes.nth(1)).to_be_focused()
                page.keyboard.press('Tab')
                expect(boxes.nth(2)).to_be_focused()
            activate(boxes.nth(2))
            expect(group.get_by_role('status')).to_contain_text('two blanks')
            expect(group.get_by_role('button',name='Use written parts')).to_be_disabled()
            activate(boxes.nth(2))
            activate(boxes.last)
            expect(group.get_by_role('status')).to_have_text('2 written parts · '+label)
            expect(group).to_contain_text('Continue part 2')
            expect(undo).to_be_disabled()
            if width<500:
                group.get_by_role('button',name='Keep one response').tap()
            else:
                page.keyboard.press('Escape')
            expect(button).to_be_focused()
            assert not saves
            activate(button)
        stale = apply.element_handle()
        activate(apply)
        rows = card.locator('.studio-parts > fieldset')
        expect(rows).to_have_count(3)
        expect(rows.first.locator('[data-review-field="prompt"]')).to_be_focused()
        expect(sync).to_have_text('Saved')
        current = saves[-1][i]
        assert current['type']=='multipart' and current['prompt']==heading and current['sourcePointsReview']
        assert current['parts']==[dict(type='essay',prompt=p,points=v,referenceKey='')
                                  for p,v in zip(parts,shares)]
        for k in ['diagram','sourcePage','sourceLabel','referenceKey','points','title']:
            assert current.get(k)==item.get(k), k
        assert not any(current.get(k) for k in ['approved','verified','answerVerified','sourceCheck','answerCheck','answerSeal'])
        if 'diagram' in item:
            assert current['sourceWarning']==item['sourceWarning']
        assert engine(current)=={'needsReview':True}
        assert recovered(current)['parts']==current['parts']
        if i==0:
            activate(undo)
            expect(sync).to_have_text('Saved')
            assert saves[-1]==original
            stale.evaluate('el=>el.click()')
            expect(rows).to_have_count(0)
            activate(button)
            activate(apply)
            expect(sync).to_have_text('Saved')
            assert saves[-1][i]==current
    result = saves[-1]
    assert result[-2:]==[protected,ambiguous] and not errors, errors
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    page.close()

    # On reopen only an explicitly selected graph measurement is auto-graded.
    page,saves,errors = load_questions(browser,width,[recovered(q) for q in result[:-2]])
    cards = page.locator('#studio-draft-questions > fieldset')
    expect(cards).to_have_count(len(examples))
    expect(cards.locator('.studio-parts > fieldset')).to_have_count(3*len(examples))
    card = cards.nth(1)
    approval = card.get_by_label('I checked the source, response type and answer')
    expect(approval).not_to_be_checked()
    activate(approval)
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    manual = saves[-1][1]
    native = engine(manual)
    assert native['html'].count('<textarea')==3 and 'Private teacher guide' not in str(native)
    part = card.locator('.studio-parts > fieldset').first
    part.get_by_role('combobox', name='Type',exact=True).select_option('number')
    expect(approval).not_to_be_checked()
    answer = part.locator('[data-review-field="number"]')
    expect(answer).to_have_value('')
    answer.fill('20')
    activate(approval)
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    mixed = recovered(saves[-1][1])
    assert [p['type'] for p in mixed['parts']]==['number','essay','essay']
    for value,grade in [('20',1),('30',0)]:
        student = engine(mixed,responses={'qn1000':value,'qn1001':'30','qn1002':'The line is level.'})
        assert student['raw']==[grade,-2,-2],student
    assert not saves[-1][-1].get('approved') and not errors,errors
    page.close()
    print(width,'px all five proposals, keyboard or touch, cancellation, undo, reopen, approval and selective scoring passed')


if __name__=='__main__':
    expect.set_options(timeout=12000)
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            exercise(browser,width,list(cases()))
        browser.close()
