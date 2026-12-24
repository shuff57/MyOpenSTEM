"""Case advice and teacher spellings for a locally simulated Punnett square."""
import os

from playwright.sync_api import expect,sync_playwright
from stemstudio_table_modes import native_modes, load_questions

source=dict(type="table",prompt="Complete the Punnett square for a Tt × Tt cross.",worksheetImport=True,points=4,approved=True,
            table=dict(rows=[["Gamete","T","t"],["T",dict(answer="TT"),dict(answer="Tt")],["t",dict(answer="Tt"),dict(answer="tt")]]))
with sync_playwright() as pw:
    for name in [os.environ.get('BROWSER', 'chromium')]:
        browser=getattr(pw,name).launch()
        for width in (320,1180):
            page,saves,errors=load_questions(browser,width,[source],table_modes=lambda d:native_modes(d)[0])
            card=page.locator('#studio-draft-questions > fieldset')
            review=card.locator('.studio-cell-review')
            target=card.get_by_role('button',name="Edit grading, row 1, column 3",exact=True)
            if width==320: target.tap()
            else: target.press("Enter")
            expect(review).to_contain_text('uppercase and lowercase letters')
            mode=review.get_by_label('Grade this answer as')
            expect(mode).to_be_focused()
            approve=card.get_by_label('I checked the source, response type and answer')
            expect(approve).to_be_checked()
            accept=review.get_by_label('Also accept, comma separated, row 1, column 3',exact=True)
            accept.fill('tT')
            expect(approve).not_to_be_checked()
            expect(page.locator('#studio-sync')).to_have_text('Saved')
            assert saves[-1][0]['table']['rows'][1][2]==dict(answer='Tt',accept=['tT'])
            assert 'tableModes' not in saves[-1][0]
            expect(review).to_contain_text('uppercase and lowercase letters')
            mode.select_option("text")
            expect(page.locator('#studio-sync')).to_have_text('Saved')
            expect(review).not_to_contain_text('uppercase and lowercase letters')
            assert saves[-1][0]['table']['rows'][1][2]==dict(answer='Tt',accept=['tT'],grading='text')
            assert not errors,errors
            assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
            page.close()
            print(name,width,'case hint, touch/keyboard choices, alternate, approval invalidation and save OK',flush=True)
        browser.close()
