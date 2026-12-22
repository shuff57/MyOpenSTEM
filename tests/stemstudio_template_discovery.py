"""Find real starters in the Studio picker, using only local assets and draft saves."""
import os

from playwright.sync_api import sync_playwright, expect
from stemstudio_plot_copy import load_questions


def discover(browser,width):
    page,saves,errors=load_questions(browser,width,[])
    page.set_default_timeout(18000)
    picker=page.locator('#studio-picker')
    form=picker.locator('#studio-filter')
    def choose(name):
        return form.get_by_role('combobox',name=name,exact=True)
    browse=choose('Browse')
    subject=choose('Subject')
    kind=choose('Question format')
    search=form.get_by_label('Search topics and objectives',exact=True)
    status=picker.locator('#studio-matches')
    result=picker.locator('#studio-results button')
    more=picker.locator('#studio-more')
    reset=form.get_by_role('button',name='Clear filters',exact=True)
    def open_picker():
        page.locator('#studio-browse').click()
        expect(picker).to_be_visible()
        expect(search).to_be_focused()
        expect(kind).to_have_count(1)
    def fits():
        assert picker.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
        assert picker.evaluate('''el=>[...el.querySelectorAll('select, input, button')].every(input=>{
            if (input.hidden) return true;
            const bounds=input.getBoundingClientRect(), outer=el.getBoundingClientRect();
            return bounds.left>=outer.left-1 && bounds.right<=outer.right+1;
        })''')

    def all_batches(selector,minimum):
        # At desktop width also walk through the entire unfiltered picker.
        # Compare distinct identities with the announced total, including
        # same-caption illustrations. A search should reset to 18 results.
        if width<1000:
            return
        total=int(status.inner_text().split()[0])
        assert total>=minimum
        more.evaluate('''(button,total)=>{
            for(let i=18;i<total;i+=18) {
                if(button.hidden) throw Error('Stopped at '+i);
                button.click();
            }
        }''',total)
        expect(more).to_be_hidden()
        expect(status).to_have_text(str(total)+' results')
        values=result.locator(selector).evaluate_all("els=>els.map(el=>el.getAttribute('src') || el.textContent)")
        assert len(values)==len(set(values))==total

    def chemistry11(field):
        for alias in ['CHEM 11','chemistry 11','CHEM11','bookSHelf CHEM-11']:
            field.fill(alias)
            expect(status).to_have_text('13 results')
            ids=result.locator('img').evaluate_all('images=>images.map(img=>img.getAttribute("src"))')
            assert len(set(ids))==13 and all('/book-chem-11-' in src for src in ids),alias
        field.fill('Reading a digital balance' if browse.input_value()=='questions' else 'Water lost by a hydrate')
        expect(result).to_have_count(1)
        expect(result.locator('img')).to_have_attribute('src','/img/studio/book-chem-11-definition-measurement.png')
        field.fill('')

    open_picker()
    fits()
    # On phones the stack of dropdowns must not hide the result count.
    expect(status).to_be_in_viewport()
    all_batches('strong',720)
    chemistry11(search)
    subject_name='Algebra 1 / IM1'
    search.fill('IM1')
    expect(result).to_have_count(18)
    count=status.inner_text()
    expected=result.locator('strong').all_text_contents()
    for label in ['Algebra I','Integrated Math 1','IM 1','Math 1','Algebra 1']:
        search.fill(label)
        expect(status).to_have_text(count)
        assert result.locator('strong').all_text_contents()==expected
    result.nth(17).focus()
    page.keyboard.press('Tab')
    expect(more).to_be_focused()
    page.keyboard.press('Enter')
    expect(result).to_have_count(36)
    expect(result.nth(18)).to_be_focused()
    expect(result.nth(18)).to_be_in_viewport()
    expect(status).to_contain_text('36 shown')
    page.keyboard.press('Tab')
    expect(result.nth(19)).to_be_focused()
    assert all(subject_name in text for text in result.locator('small:first-of-type').all_text_contents())
    # The last partial batch hides Show more. Space still goes to the
    # first newly available card, and focus stays inside the modal.
    search.fill('Financial math')
    more.press('Space')
    expect(more).to_be_hidden()
    expect(result.nth(18)).to_be_focused()
    expect(result.nth(18)).to_be_in_viewport()
    # A fast search and activation can finish before the browser applies
    # the previous caret scroll. Exercise that order in one rendering frame.
    for return_to_search in (False, True):
        search.fill('Algebra 1')
        result.nth(17).focus()
        picker.evaluate('''async (el,back)=>{
            const input=el.querySelector('input[type=search]');
            const more=el.querySelector('#studio-more');
            input.focus();
            input.value='Financial math';
            input.dispatchEvent(new Event('input',{bubbles:true}));
            more.focus();
            more.click();
            if (back) input.focus();
            await new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)));
        }''',return_to_search)
        destination=search if return_to_search else result.nth(18)
        expect(destination).to_be_focused()
        expect(destination).to_be_in_viewport()
    search.fill('Algebra 1')
    kind.select_option(label='Tables')
    expect(more).to_be_hidden()
    expect(result).to_have_count(3)
    expect(status).to_have_text('3 results')
    assert set(result.locator('strong').all_text_contents())=={
        'Water tank readings','Add or multiply?','When a square overtakes a line'}
    search.fill('Integrated Math 1 tank')
    expect(result).to_have_count(1)
    expect(result).to_contain_text('Water tank readings')
    expect(result).to_contain_text('Table · 3 answer cells · 3 points')
    expect(result).to_contain_text('A tank fills at a constant rate. Fill in the missing readings and times.')
    expect(status).to_have_text('1 result')
    fits()

    # Filtering in either order keeps the other constraints, including a
    # sliced curriculum. Selecting a new course clears only its descendants.
    search.fill('')
    subject.select_option(label=subject_name)
    expect(subject).to_be_focused()
    expect(kind).to_have_value('table')
    choose('Unit').select_option(label='Linear relationships')
    choose('Topic').select_option(label='Rate of change')
    choose('Difficulty').select_option(label='Foundation')
    expect(choose('Difficulty')).to_be_focused()
    kind.select_option(label='Multipart')
    expect(status).to_contain_text('No matches')
    expect(result).to_have_count(0)
    expect(reset).to_be_visible()
    kind.select_option(label='Tables')
    expect(reset).to_have_count(0)
    expect(choose('Topic')).to_have_value('Rate of change')
    expect(choose('Difficulty')).to_have_value('Foundation')
    expect(result).to_have_count(1)
    subject.select_option(label='Chemistry')
    expect(kind).to_have_value('table')
    expect(choose('Unit')).to_have_value('')
    expect(choose('Topic')).to_have_value('')
    expect(choose('Difficulty')).to_have_value('')
    assert 'Atomic number' not in result.locator('strong').all_text_contents()
    expect(result.filter(has_text='Symbols and ion charges')).to_contain_text('6 answer cells')
    search.fill('no such chemistry topic')
    reset.press('Enter')
    expect(search).to_be_focused()
    for field in [search,subject,kind,choose('Topic')]:
        expect(field).to_have_value('')

    # Figures and book sections retain their own controls and never receive
    # the template-specific query conversion or scoring filters.
    kind.select_option(label='Interactive figures')
    search.fill('A candle burns down')
    expect(result).to_have_count(1)
    browse.select_option(label='Figures')
    expect(browse).to_be_focused()
    expect(kind).to_have_count(0)
    expect(choose('Source')).to_be_visible()
    figures=form.get_by_label('Search figures and settings')
    expect(figures).to_have_value('')
    all_batches('img',924)
    chemistry11(figures)
    for query,asset in [('Integrated Math 3 series','sequences-series'),('Algebra II complex','complex-plane'),
                        ('Physical science pendulum','pendulum'),('Phys sci net force','free-body-diagram')]:
        figures.fill(query)
        expect(result).to_have_count(1)
        expect(result.locator('img')).to_have_attribute('src','/img/studio/'+asset+'.png')
    figures.fill('Math 1')
    expect(result).to_have_count(18)
    count=status.inner_text()
    assert int(count.split()[0])>300,count
    figures.fill('IM1')
    expect(status).to_have_text(count)
    duplicate='Four panels, A to D, each with a blue triangle and an orange triangle.'
    figures.fill(duplicate)
    expect(result).to_have_count(2)
    for i in range(2):
        version='Version '+str(i+1)+' of 2'
        expect(result.nth(i)).to_contain_text(version)
        result.nth(i).press('Enter')
        expect(picker.locator('.studio-figure-inspect')).to_contain_text(version)
        picker.get_by_role('button',name='Back to results').press('Enter')
        expect(result.nth(i)).to_be_focused()
    figures.fill('Chem heating curve')
    expect(result.locator('img[src="/img/quickscience/heating-curve.png"]')).to_have_count(1)
    figures.fill('no such illustration')
    reset.press('Enter')
    expect(figures).to_be_focused()
    expect(figures).to_have_value('')
    figures.fill('parallel lines')
    expect(result.first).to_be_visible()
    browse.select_option(label='bookSHelf curriculum')
    expect(search).to_have_value('')
    expect(kind).to_have_count(0)
    expect(choose('Course')).to_be_visible()
    expect(choose('Chapter')).to_be_visible()
    expect(choose('Section')).to_be_visible()
    chemistry11(search)
    choose('Course').select_option(label='CHEM 11')
    search.fill('chemistry')
    expect(status).to_have_text('13 results')
    search.fill('CHEM11 digital balance')
    expect(result).to_have_count(1)
    expect(result).to_contain_text('Reading a digital balance')
    assert not page.evaluate("performance.getEntriesByType('resource').some(r=>r.name.includes('.wasm'))")
    choose('Course').select_option('')
    search.fill('IM1')
    expect(result.first).to_contain_text('Integrated Math 1')
    browse.select_option(label='Figures')
    expect(figures).to_have_value('parallel lines')
    browse.select_option(label='Ready-to-use questions')
    expect(search).to_have_value('A candle burns down')
    expect(kind).to_have_value('')
    search.fill('Chem MCQ')
    kind.select_option(label='Choice or matching')
    expect(result.filter(has_text='Identify the limiting reactant')).to_contain_text('Multiple choice')
    search.fill('physics')
    kind.select_option(label='Answers on a figure')
    expect(result.filter(has_text='Voltage drops in series')).to_contain_text('4 parts · 4 points')
    expect(result.filter(has_text='Wavelength')).to_contain_text('Answer on figure')
    assert not saves and not errors,errors
    fits()

    # Empty-format filters and search metadata must never reach a student
    # draft. Verify ordinary keyboard activation, autosave and a fresh picker.
    result.filter(has_text='Voltage drops in series').press('Enter')
    expect(picker).to_be_hidden()
    added=page.locator('#studio-draft-questions > fieldset').last
    expect(added).to_be_focused()
    expect(added).to_be_in_viewport()
    page.keyboard.press('Tab')
    assert added.evaluate('card=>card.contains(document.activeElement)')
    sync=page.locator('#studio-sync')
    expect(sync).to_have_text('Saved')
    first=saves[-1][0]
    assert first['type']=='multipart' and len(first['parts'])==4
    assert sum('pin' in p for p in first['parts'])==3
    assert not set(first)&{'formatSummary','formats','description'}
    open_picker()
    expect(kind).to_have_value('')
    search.fill('chemistry interactive figures')
    expect(result.filter(has_text='Mark the nucleus').locator('img')).to_have_attribute('src','/img/studio/bohr-model.png')
    result.filter(has_text='Mark the nucleus').click()
    expect(added).to_be_focused()
    expect(sync).to_have_text('Saved')
    assert saves[-1][0]==first and saves[-1][1]['type']=='figuretarget'
    open_picker()
    search.fill('Algebra II')
    kind.select_option(label='Randomized numbers')
    expect(result.first).to_contain_text('4 versions')
    expect(result.first).to_contain_text('Algebra 2 / IM3')
    expect(result.first).not_to_contain_text('{{value}}')
    search.fill('')
    # Test the visible catalog through every subject choice. Two activities
    # on one drawing would not give a teacher a second visual model.
    subjects=subject.locator('option:not([value=""])').all_text_contents()
    assert len(subjects)>=19
    for name in subjects:
        subject.select_option(label=name)
        expect(result.first).to_contain_text('4 versions')
        kind.select_option(label='Answers on a figure')
        pictures=result.locator('img').evaluate_all('images=>images.map(img=>img.src)')
        assert len(set(pictures))>=2,(name,pictures)
        kind.select_option(label='Tables')
        assert len(set(result.locator('strong').all_text_contents()))>=2,name
        kind.select_option(label='Randomized numbers')
    page.locator('#studio-close-picker').click()
    # Replacing artwork returns to its own card, even when that card is
    # not the last question. The version is only a picker distinction.
    replace=page.locator('#studio-draft-questions > fieldset').first.get_by_role('button',name='Replace figure',exact=True)
    replace.press('Enter')
    figures.fill(duplicate)
    second=result.filter(has_text='Version 2 of 2')
    selected=second.locator('img').get_attribute('src').split('/')[-1].removesuffix('.png')
    second.press('Enter')
    expect(picker).to_contain_text('Replacing the figure clears answer positions')
    picker.get_by_role('button',name='Replace figure',exact=True).press('Enter')
    expect(replace).to_be_focused()
    expect(replace).to_be_in_viewport()
    expect(sync).to_have_text('Saved')
    edited=saves[-1][0]
    assert edited['diagram']=={'id':selected,'alt':duplicate}
    assert edited['title']==first['title'] and edited['prompt']==first['prompt']
    assert not any('pin' in part for part in edited['parts'])
    assert saves[-1][1]==saves[-2][1]
    assert not errors,errors
    page.close()
    print(width,'px · aliases, format filters, empty states, keyboard selection, other library modes and saves passed')


if __name__=='__main__':
    expect.set_options(timeout=15000)
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            discover(browser,width)
        browser.close()
