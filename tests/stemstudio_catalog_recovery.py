"""Exercise delayed, missing and invalid local figure catalogs in the real picker.

Run with BROWSER=chromium (or firefox/webkit) and the usual offline PHP_BIN.
All requests are intercepted by the in-memory Studio fixture.
"""
import os
import re

from playwright.sync_api import expect, sync_playwright
from stemstudio_plot_copy import ROOT, load_questions


def exercise(browser, width):
    original = [{'type': 'number', 'title': title, 'prompt': 'What is 1 + 1?',
                 'number': '2', 'points': 1} for title in ('First', 'Second')]
    page, saves, errors = load_questions(browser, width, original)
    page.set_default_timeout(20000)
    page.locator('#studio-live-toggle').uncheck()
    requests, wasm = [], []
    page.route('**/img/studio/catalog.json*', lambda route: requests.append(route))
    page.on('request', lambda r: wasm.append(r.url) if '.wasm' in r.url else None)
    picker = page.locator('#studio-picker')
    status = picker.locator('#studio-matches[role=status]')
    search = picker.get_by_role('searchbox')
    tiles = picker.locator('#studio-results button')
    mode = picker.get_by_role('combobox', name='Browse', exact=True)
    retry = picker.get_by_role('button', name='Retry catalog', exact=True)
    cards = page.locator('#studio-draft-questions > fieldset')
    saved = page.locator('#studio-sync')

    def failed():
        expect(status).to_contain_text('Figures and bookSHelf curriculum could not load.')
        expect(retry).to_be_visible()
        expect(retry).to_have_attribute('aria-describedby', 'studio-matches')
        assert picker.evaluate('el=>el.scrollWidth<=el.clientWidth+1')

    def request(button):
        before = len(requests)
        with page.expect_request('**/img/studio/catalog.json*'):
            button.press('Enter')
        expect(search).to_be_focused()
        assert len(requests) == before + 1
        return requests[-1]

    # Nothing from the catalog has arrived, including the course index.
    first = request(page.locator('#studio-browse'))
    expect(status).to_have_text(re.compile(r'^\d+ results · 18 shown$'))
    assert int(status.inner_text().split()[0]) >= 774
    search.fill('IM1')
    picker.locator('#studio-more').press('Enter')
    expect(tiles.nth(18)).to_be_focused()
    first.fulfill(status=404, body='No catalog')
    failed()
    expect(status).to_contain_text('36 shown')
    expect(status).to_contain_text('Ready-to-use questions are still available.')
    expect(tiles.nth(18)).to_be_focused()
    expect(search).to_have_value('IM1')
    subject = picker.get_by_role('combobox', name='Subject', exact=True)
    subject.select_option(label='Chemistry')
    search.fill('CHEM 11')
    expect(tiles).to_have_count(13)
    offline = request(retry)
    expect(status).to_contain_text('Loading figures')
    expect(tiles).to_have_count(13)
    offline.abort()
    failed()
    expect(subject).to_have_value('Chemistry')
    expect(search).to_have_value('CHEM 11')
    expect(tiles).to_have_count(13)

    # A 200 must contain a usable index. A half-parsed entry must never be
    # cached or indexed, including when a course refers to an absent figure.
    mode.select_option('course')
    search.fill('hydrate')
    expect(tiles).to_have_count(0)
    expect(status).not_to_contain_text('No matches')
    request(retry).fulfill(body='{"figures":', content_type='application/json')
    failed()
    bad = {'figures': {'broken': ['Incomplete', 'Chemistry', 'Draft', {'x': None}]}, 'sections': []}
    request(retry).fulfill(json=bad)
    failed()
    bad = {'figures': {'good': ['Title', 'Chemistry', 'Draft', {}]},
           'sections': [['Course', 'Unit', 'One', [], ['missing']]]}
    request(retry).fulfill(json=bad)
    failed()
    expect(search).to_have_value('hydrate')
    expect(tiles).to_have_count(0)
    mode.select_option('questions')
    expect(search).to_have_value('CHEM 11')
    tiles.filter(has_text='Water lost by a hydrate').press('Enter')
    expect(picker).to_be_hidden()
    expect(cards).to_have_count(3)
    expect(saved).to_have_text('Saved')
    assert saves[-1][:2] == original
    starter = saves[-1][2]
    assert starter['diagram']['id'] == 'book-chem-11-definition-measurement'
    assert starter['parts'][0]['number'] == '7.92'
    assert len(requests) == 5 and not wasm

    def insert(index):
        return cards.nth(index).get_by_role('button', name='Insert figure', exact=True)
    # Closing a pending picker must not reopen it or rewrite the hidden panel.
    late = request(insert(0))
    before = status.text_content()
    picker.get_by_role('button', name='Close', exact=True).press('Enter')
    expect(picker).to_be_hidden()
    with page.expect_event('requestfinished', predicate=lambda req: '/img/studio/catalog.json' in req.url):
        late.fulfill(status=503, body='Try later')
    page.evaluate('()=>new Promise(done=>requestAnimationFrame(()=>requestAnimationFrame(done)))')
    expect(picker).to_be_hidden()
    assert status.text_content() == before and saves[-1] == original + [starter]

    # The first card's retry finishes after closing and opening another card.
    # The second opening shares the request, never the previous target/search.
    request(insert(0)).fulfill(status=503, body='Try later')
    failed()
    expect(mode.locator('option[value=questions]')).to_have_count(0)
    search.fill('pendulum')
    pending = request(retry)
    expect(status).to_contain_text('Loading figures')
    expect(search).to_have_value('pendulum')
    mode.focus()  # Escape in a search input can clear the query first.
    page.keyboard.press('Escape')
    expect(picker).to_be_hidden()
    insert(1).press('Enter')
    expect(mode).to_have_value('figures')
    expect(search).to_have_value('')
    search.fill('CHEM11')
    search.evaluate('el=>el.setSelectionRange(2,4)')
    pending.fulfill(path=ROOT/'img/studio/catalog.json')
    expect(tiles).to_have_count(13)
    expect(search).to_have_value('CHEM11')
    expect(search).to_be_focused()
    assert search.evaluate('el=>[el.selectionStart,el.selectionEnd]') == [2, 4]
    expect(retry).to_have_count(0)
    mode.select_option('course')
    picker.get_by_role('combobox', name='Course', exact=True).select_option('CHEM 11')
    expect(tiles).to_have_count(13)
    mode.select_option('figures')
    expect(search).to_have_value('CHEM11')
    search.fill('Water lost by a hydrate')
    expect(tiles).to_have_count(1)
    tiles.first.press('Enter')
    picker.get_by_role('button', name='Insert figure', exact=True).press('Enter')
    expect(picker).to_be_hidden()
    expect(cards.nth(1).get_by_role('button', name='Replace figure', exact=True)).to_be_visible()
    expect(saved).to_have_text('Saved')
    assert saves[-1][0] == original[0] and saves[-1][2] == starter
    assert saves[-1][1]['diagram']['id'] == starter['diagram']['id']
    assert len(requests) == 8 and not wasm and not errors, (len(requests), wasm, errors)
    assert not page.evaluate("performance.getEntriesByType('resource').some(e=>e.name.includes('.wasm'))")
    page.close()
    print(width, 'px · immediate questions, invalid catalog retries, intact draft, filters and target passed')


if __name__ == '__main__':
    expect.set_options(timeout=18000)
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for width in (320, 1180):
            exercise(browser, width)
        browser.close()
