"""Keep the prompt and its response names paired through edits and reopening."""
import os

from playwright.sync_api import expect, sync_playwright
from stemstudio_plot_copy import load_questions
from stemstudio_shared_blank import native


def exercise(browser,width):
    prompt='Mass (Response A) g. Length (Response B) cm.'
    item=dict(type='multipart',worksheetImport=True,points=3,approved=True,prompt=prompt,
              sharedResponses=['Response A','Response B'],
              parts=[dict(type='number',prompt='Response B. Length in centimetres.',points=2,number='5'),
                     dict(type='number',prompt='Response A. Mass in grams.',points=1,number='4')])
    page,saves,errors=load_questions(browser,width,[item])
    card=page.locator('#studio-draft-questions > fieldset').first
    approval=card.get_by_label('I checked the source, response type and answer')
    group=card.get_by_role('group',name='Resolve a shared blank')
    repair=group.get_by_role('button',name='Edit the response link')
    text=card.locator('[data-review-field="prompt"]').first
    part=card.locator('.studio-parts > fieldset').nth(1).locator('[data-review-field="prompt"]')
    sync=page.locator('#studio-sync')
    expect(approval).to_be_checked()
    expect(group).to_have_count(0)
    for wrong,where,notice in [
            ('Mass in grams. Length (Response B) cm.',part,'Part 2 has lost its link'),
            (prompt+' Extra (Response A).',text,'Keep just one (Response A)')]:
        text.fill(wrong)
        expect(group).to_contain_text(notice)
        expect(approval).not_to_be_checked()
        expect(approval).to_be_disabled()
        expect(group.get_by_role('combobox')).to_have_count(0)
        repair.tap() if width<500 else repair.press('Enter')
        expect(where).to_be_focused()
        assert 'Response A' in where.evaluate('el=>el.value.slice(el.selectionStart,el.selectionEnd)')
        expect(sync).to_have_text('Saved')
        saved=saves[-1][0]
        assert saved['prompt']==wrong and saved['parts']==item['parts'] and not saved['approved']
        blocked=native(dict(saved,approved=True))
        assert blocked['error'] and blocked['checked'] and not blocked['approved']
        text.fill(prompt)
        expect(group).to_have_count(0)
        expect(approval).to_be_enabled()
        expect(approval).not_to_be_checked()
        approval.check()
        expect(sync).to_have_text('Saved')
        assert native(saves[-1][0])['count']==2
    assert not errors,errors
    page.close()
    print(width,'missing and repeated response links held through edits, focus and deliberate approval')


if __name__=='__main__':
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            exercise(browser,width)
        browser.close()
