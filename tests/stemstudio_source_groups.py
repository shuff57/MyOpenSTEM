"""Only combine split labels and their optional table from the same upload."""
import base64
import os
from copy import deepcopy
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_activity_browser import ROOT
from stemstudio_plot_copy import load_questions
from stemstudio_source_reconnect import server
from stemstudio_specimen_copy import fixture as flower
from stemstudio_split_labels import fixture as functions
from stemstudio_wordbank import example, recover


def signed(rows, data):
    document = dict(title='Plant review', sourceLabel='Worksheet', questions=rows)
    return server(document, image=base64.b64encode(data).decode(), page=1)['doc']


def exercise(browser, width):
    page, saves, errors = load_questions(browser, width, [])
    cards = page.locator('#studio-draft-questions > fieldset')
    panel = page.locator('#studio-reconnect')
    saved = None

    def respond(route):
        # The initial empty draft may still be loading when the route is installed.
        if saved is None or parse_qs(urlsplit(route.request.url).query)['action'][0] != 'load':
            return route.fallback()
        return route.fulfill(json={'draft':{'document':saved['doc'],'revision':len(saves)},
            'sourceGroups':saved['groups'],'tableModes':[],
            'worksheet':{'document':None,'revision':0},'courseBooks':[],'coursePdfs':[],
            'settings':{'revision':0,'document':{'grading':False,'rubricOverrides':{},
                'hints':'none','rubric':'','hintNotes':''}}})

    page.route('blob:https://studio.test/**', lambda route: route.continue_())
    page.route('**/course/stemstudio-api.php*', respond)

    def reopen(doc):
        nonlocal saved
        # Finish each comparison without a pending preview request. WebKit
        # can report a cancelled, intercepted fetch as an access-control
        # failure when the next fixture immediately reloads the entire app.
        page.locator('#studio-live-toggle').uncheck()
        saved = server(doc)
        page.reload()
        expect(cards).to_have_count(len(doc['questions']))
        page.locator('#studio-live-toggle').uncheck()
        return sorted(len(group['indices']) for group in saved['groups'])

    def activate(button):
        expect(button).to_be_enabled()
        button.tap() if width == 320 else button.press('Enter')

    def reconnect(index, data, count):
        page.locator('#studio-compare').click()
        cards.nth(index).locator('[data-review-field=prompt]').first.focus()
        expect(panel).to_be_visible()
        panel.locator('input').set_input_files(dict(name='Worksheet.png', mimeType='image/png', buffer=data))
        confirm = panel.get_by_role('button', name='Reconnect')
        expect(confirm).to_have_text(f'Reconnect {count} question'+('s' if count != 1 else ''))
        activate(confirm)
        expect(panel).to_be_hidden()
        page.locator('#studio-close-compare').click()

    original = (ROOT/'img/studio/periodic-table.png').read_bytes()
    alternate = (ROOT/'img/studio/motion-graphs.png').read_bytes()
    for rows in (flower()[:-1], recover(example()), functions()):
        for row in rows:
            row.setdefault('sourceLabel', 'Worksheet')
        size = len(rows)
        table = rows[-1]['type'] == 'table'
        count = size - int(table)
        review = cards.first.get_by_role('button', name=f'Review {count} split labels')
        before = len(saves)
        first = signed(rows, original)
        assert reopen(first) == [size]
        expect(review).to_be_visible()
        activate(review)
        dialog = page.get_by_role('dialog', name='Review label fields')
        expect(dialog).to_be_visible()
        activate(dialog.get_by_role('button', name='Cancel', exact=True))
        reconnect(0, original, size)
        expect(review).to_be_visible()
        # A teacher can choose another file for one question only, even
        # with the same filename. Re-evaluate a previously available run.
        page.locator('#studio-compare').click()
        cards.last.locator('[data-review-field=prompt]').first.focus()
        page.locator('#studio-compare-file').set_input_files(
            dict(name='Worksheet.png', mimeType='image/png', buffer=alternate))
        page.locator('#studio-close-compare').click()
        expect(review).to_have_count(0)

        # Same drawing, same page and uninterrupted numbering. In the cell
        # example only the final table belongs to the second upload.
        others = deepcopy(rows)
        for row in others:
            row['points'] += 3
        second = signed(others, alternate)
        cut = count if table else size // 2
        mixed = dict(first, questions=rows[:cut]+others[cut:],
                     sourceLinks=first['sourceLinks']+second['sourceLinks'])
        assert reopen(mixed) == sorted([cut, size-cut])
        expect(review).to_have_count(0)
        reconnect(0, original, cut)
        expect(review).to_have_count(0)
        reconnect(cut, alternate, size-cut)
        expect(review).to_have_count(0)

        # One unproven member or two indistinguishable memberships must
        # not be treated as evidence that all rows came from one upload.
        partial = deepcopy(first)
        partial['questions'][1]['points'] += 1
        assert reopen(partial) == [size-1]
        expect(review).to_have_count(0)
        duplicate = signed(rows, alternate)
        assert reopen(dict(first,sourceLinks=first['sourceLinks']+duplicate['sourceLinks'])) == []
        expect(review).to_have_count(0)
        legacy = deepcopy(first)
        del legacy['sourceLinks']
        assert reopen(legacy) == []
        expect(review).to_be_visible()
        assert len(saves) == before and not errors, errors

        # Before reconnecting, an edit elsewhere in the run invalidates
        # its saved proof, and Undo restores the original membership.
        assert reopen(first) == [size]
        points = cards.nth(1).locator('[data-review-field=points]').first
        points.fill('9')
        points.press('Tab')
        expect(review).to_have_count(0)
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        assert len(saves) == before+1
        page.locator('#studio-undo-draft').click()
        expect(review).to_be_visible()
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        assert len(saves) == before+2 and not errors, errors
        print(width, 'px verified', count, 'labels, linked table:', table, flush=True)
    page.close()


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for width in (320, 1180):
            exercise(browser, width)
        browser.close()
