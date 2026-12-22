"""A detached worksheet picture stays on the review list after duplication and reload."""
import base64
import json
import os
import re
import subprocess

from playwright.sync_api import expect, sync_playwright
from stemstudio_label_context import verify
from stemstudio_plot_copy import ROOT, load_questions


def questions():
    common = dict(worksheetImport=True, points=2, sourceLabel='Synthetic worksheet', sourcePage=1)
    motion = dict(id='motion-graphs', alt='Distance over time.')
    angles = dict(id='angles', alt='Two angles at a point.')
    imported = [
        dict(common, type='essay', prompt='Use the graph. How many minutes did the walker rest?',
             diagram=motion, referenceKey='4 min', title='Motion'),
        dict(common, type='essay', prompt='Find the missing angle y.', diagram=angles,
             referenceKey='y = 72°', title='Angles')
    ]
    script = """
        import {numericProposals,numericChoice} from './javascript/stemstudio-numeric-review.js';
        import {readFileSync} from 'node:fs';
        const ready=numericProposals(JSON.parse(readFileSync(0,'utf8')));
        console.log(JSON.stringify(ready.map(row=>{
            if (row.angle) row.checkedPrompt=row.prompt;
            const result=numericChoice(row);
            if (!result.next) throw Error('Invalid conversion');
            return {...result.next,approved:true};
        })));
    """
    rows = json.loads(subprocess.check_output(
        ['node', '--input-type=module', '-e', script], cwd=ROOT, input=json.dumps(imported).encode()))
    assert len(rows) == 2
    rows.extend([
        dict(common, type='table', approved=True, title='Table', diagram=motion,
             prompt='Complete the table from the graph.',
             table={'rows': [['Time (min)', 'Distance (km)'], ['2', {'answer': '20'}], ['10', {'answer': '40'}]]}),
        dict(common, type='multipart', approved=True, title='Read the graph', diagram=motion, prompt='A walker travels.',
             parts=[dict(type='choices', prompt='Use the graph. Did the walker stop?', correct='Yes', wrong1='No', points=1),
                    dict(type='essay', prompt='Explain your answer.', points=1)])
    ])
    assert all('<img' in check.get('html', '') for check in verify(rows))
    return rows


def exercise(browser, width):
    rows = questions()
    page, saves, errors = load_questions(browser, width, rows)
    cards = page.locator('#studio-draft-questions > fieldset')
    sync = page.locator('#studio-sync')
    approval = 'I checked the source, response type and answer'
    for i in range(len(rows)):
        cards.nth(2*i).get_by_role('button', name='Duplicate', exact=True).click()
        card = cards.nth(2*i+1)
        checkbox = card.get_by_label(approval)
        expect(checkbox).to_be_checked()
        remove = card.get_by_role('button', name='Remove figure', exact=True)
        remove.tap() if width == 320 else remove.press('Enter')
        expect(checkbox).not_to_be_checked()
        expect(checkbox).to_be_disabled()
        expect(checkbox).to_have_accessible_description('This question still needs the missing figure. '
                                                       'Attach it or rewrite the prompt with all the information students need.')
        if i == 0:
            page.locator('#studio-undo-draft').click()
            expect(checkbox).to_be_checked()
            expect(checkbox).to_be_enabled()
            page.locator('#studio-redo-draft').click()
            expect(checkbox).to_be_disabled()
    expect(sync).to_have_text('Saved')
    saved = saves[-1]
    assert all('diagram' not in row and row['missingImage'] and not row['approved'] for row in saved[1::2])
    assert all(row.get('diagram') and 'missingImage' not in row for row in saved[::2])
    checks = verify([dict(row, approved=True, verified=True) for row in saved])
    assert all('<img' in check.get('html', '') for check in checks[::2])
    assert all('needs the missing figure' in check.get('error', '') for check in checks[1::2])
    assert not errors, errors
    page.close()

    page, saves, errors = load_questions(browser, width, saved[1::2])
    cards = page.locator('#studio-draft-questions > fieldset')
    expect(cards).to_have_count(len(rows))
    for i in range(len(rows)):
        expect(cards.nth(i).get_by_label(approval)).to_be_disabled()
    field = cards.first.locator('[data-review-field=prompt]').first
    field.fill('A walker rests from minute 3 to minute 7. How many minutes did they rest? Include units.')
    checkbox = cards.first.get_by_label(approval + '. Students can answer this question without the source figure.')
    expect(checkbox).to_be_enabled()
    checkbox.check()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    restored = verify(saves[-1])[0]
    assert restored.get('scoredParts') == 1 and 'missing figure' not in restored['html']
    field.fill(rows[0]['prompt'])
    expect(cards.first.get_by_label(approval)).to_be_disabled()
    expect(cards.first.get_by_label(approval)).not_to_be_checked()
    assert not errors, errors
    page.close()


def exercise_missing(browser, width, short_pdf):
    # The original had seven pages. A teacher may reconnect a single-page
    # extract of the same worksheet. Do not silently attach its first page.
    grid = (ROOT / 'img/studio/coordinate-grid.png').read_bytes()
    corrected = 'studio-' + 'a'*64
    served = {f'/assessment/qimages/{corrected}.png':grid}
    missing = dict(worksheetImport=True, points=3, title='Graph reading', sourcePage=7,
                   sourceLabel='Water levels', type='number', prompt='From graph G2, read the height.',
                   number='4', approved=False, verified=False, answerVerified=True, missingImage=True,
                   sourceWarning='Check the original page and attach the correct figure.')
    other = dict(worksheetImport=True, sourcePage=7, points=2, type='number', number='5',
                 approved=True, title='Depth', prompt='What is 4 + 1?')
    page, saves, errors = load_questions(browser, width, [missing, other], assets=served)
    requests = []
    uploads = []

    def preview(route):
        data = route.request.post_data_buffer
        match = re.search(br'name="page"\r\n\r\n(\d+)', data)
        requests.append(int(match[1]))
        if short_pdf and requests[-1] > 1:
            route.fulfill(status=400, json={'error':'Choose a page in the worksheet.'})
        else:
            route.fulfill(json={'pages':1 if short_pdf else 8, 'png':base64.b64encode(grid).decode()})

    # Some WebKit builds omit a file part from Playwright's intercepted
    # request. Inspect the real FormData blob before browser serialization.
    page.evaluate("""() => {
        const set = FormData.prototype.set;
        FormData.prototype.set = function (...args) {
            if (args[2] === 'crop.png') window.cropUpload = args[1];
            return set.apply(this,args);
        };
    }""")

    def save_crop(route):
        uploads.append(route.request.url)
        route.fulfill(json={'id':corrected})

    page.route('**/*action=cropPreview*', preview)
    page.route('**/*action=saveIllustration*', save_crop)
    cards = page.locator('#studio-draft-questions > fieldset')
    check = 'I checked the source, response type and answer'
    control = cards.first.locator('[data-review-field="figure"]').first
    expect(control).to_have_text('Crop from worksheet')
    expect(cards.first.get_by_label(check)).to_be_disabled()
    expect(cards.nth(1).get_by_label(check)).to_be_checked()
    control.tap() if width == 320 else control.press('Enter')
    dialog = page.get_by_role('dialog', name='Crop from worksheet')
    expect(dialog).to_contain_text('page 7')
    dialog.locator('input[type=file]').set_input_files(
        dict(name='Worksheet.pdf', mimeType='application/pdf', buffer=b'%PDF-1.4\n%%EOF'))
    first = dialog.get_by_role('button', name='Open first page')
    use = dialog.get_by_role('button', name='Use crop', exact=True)
    if short_pdf:
        expect(first).to_be_enabled()
        expect(dialog.get_by_role('status')).to_contain_text('Try another page')
        expect(use).to_be_disabled()
        assert requests == [7] and not uploads
        first.tap() if width == 320 else first.press('Enter')
    expect(dialog.get_by_role('status')).to_contain_text('Worksheet.pdf')
    expect(first).to_be_hidden()
    expect(dialog.get_by_label('Page', exact=True)).to_have_value('1' if short_pdf else '7')
    assert requests == ([7, 1] if short_pdf else [7])
    dialog.get_by_label('Width (px)').fill('80')
    dialog.get_by_label('Height (px)').fill('80')
    dialog.get_by_label('Image description for students').fill('Water height over time')
    use.tap() if width == 320 else use.press('Enter')
    expect(dialog).to_be_hidden()
    expect(control).to_be_focused()
    expect(control).to_have_text('Replace figure')
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert len(uploads) == 1
    assert page.evaluate("""async () => {
        const blob = window.cropUpload;
        if (!blob || blob.type !== 'image/png') return false;
        const header = new DataView(await blob.slice(0,24).arrayBuffer());
        return header.getUint32(0) === 0x89504e47 && header.getUint32(12) === 0x49484452 &&
            header.getUint32(16) === 80 && header.getUint32(20) === 80;
    }""")
    saved, adjacent = saves[-1]
    assert saved['sourcePage'] == (1 if short_pdf else 7)
    assert not any(saved.get(key) for key in ('missingImage','verified','answerVerified','approved','answerSeal','sourceCheck'))
    assert saved['diagram'] == {'id':corrected, 'alt':'Water height over time'}
    assert saved['number'] == '4' and saved['points'] == 3 and adjacent == other
    expect(cards.first.get_by_label(check)).to_be_enabled()
    expect(cards.first.get_by_label(check)).not_to_be_checked()
    page.locator('#studio-undo-draft').click()
    expect(control).to_have_text('Crop from worksheet')
    expect(cards.first.get_by_label(check)).to_be_disabled()
    page.locator('#studio-redo-draft').click()
    expect(control).to_have_text('Replace figure')
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert saves[-1] == [saved,other] and not errors and len(uploads) == 1, errors
    page.close()

    page, saves, errors = load_questions(browser, width, [saved,other], assets=served)
    cards = page.locator('#studio-draft-questions > fieldset')
    expect(cards.first.get_by_role('button', name='Replace figure')).to_be_visible()
    expect(cards.first.get_by_label(check)).not_to_be_checked()
    expect(cards.nth(1).get_by_label(check)).to_be_checked()
    assert not errors, errors
    page.close()


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for width in (320, 1180):
            exercise(browser, width)
            exercise_missing(browser, width, False)
            exercise_missing(browser, width, True)
        browser.close()
