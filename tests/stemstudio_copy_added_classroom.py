"""Copy from an added draft that has no per-question copies, then reload.

python3 -B tests/stemstudio_copy_added_classroom.py --image <local NAS image>
Publications made before per-question sources kept one editable copy of the
questions: the added draft itself. Deleting the new source rows reproduces
such an assignment. Uses stemstudio_player.py's private disposable app.
"""
import argparse
from contextlib import contextmanager
from unittest.mock import patch

from playwright.sync_api import expect, sync_playwright

import stemstudio_player as player

COUNT = 8
ELEMENTS = [('Fe', 'iron'), ('Cu', 'copper'), ('Ag', 'silver'), ('Au', 'gold'),
            ('Sn', 'tin'), ('Pb', 'lead'), ('Zn', 'zinc'), ('Ni', 'nickel')]
QUESTIONS = [dict(type='string', title='Element ' + symbol, points=1, blankanswer=name,
                  prompt='Name the element represented by %s. ___' % symbol) for symbol, name in ELEMENTS]
TITLES = [q['title'] for q in QUESTIONS]
# Runs inside the disposable app only.
OLD_RELEASE = '''<?php
if (getenv('STEM_STUDIO_DISPOSABLE_TEST') !== '1') exit(2);
chdir('/var/www/html');
require 'init_without_validate.php';
if ($argv[1] === 'forget') $DBH->exec("DELETE FROM imas_stemstudio WHERE kind LIKE 'p%'");
echo $DBH->query("SELECT COUNT(*) FROM imas_stemstudio WHERE kind LIKE 'p%'")->fetchColumn();
'''


@contextmanager
def lab(image):
    run_container, app = player.container, []

    def remember(*args, data=None, **kwargs):
        if 'STEM_STUDIO_DISPOSABLE_TEST=1' in args:
            app.append(args[-2])
        return run_container(*args, data=data, **kwargs)

    def sources(command='count'):
        return int(run_container('exec', '-i', '--user', 'www-data', '-e', 'STEM_STUDIO_DISPOSABLE_TEST=1',
                                 app[0], 'php', '--', command, data=OLD_RELEASE).stdout)

    with patch.object(player, 'container', remember), player.classroom(image) as room:
        yield room + (sources,)


def exercise(browser, base, seed, sources):
    errors = []
    route = 'cid={cid}&aid={aid}'.format(**seed)
    studio = base + '/course/stemstudio.php?' + route
    api = base + '/course/stemstudio-api.php?' + route + '&action='
    page = player.login(browser, base, seed['users']['teacher'], 1180, errors)
    page.set_default_timeout(15000)
    cards = page.locator('#studio-draft-questions > fieldset')
    published = page.locator('#studio-published-note')
    copy_all = page.locator('#studio-copy-all')
    rows = page.locator('.studio-published-picker .studio-published-row')

    def headers():
        return {'X-STEM-STUDIO': page.locator('#stem-studio').get_attribute('data-token')}

    def post(action, data):
        response = page.request.post(api + action, headers=headers(), data=data)
        assert response.ok, response.text()
        return response.json()

    def draft():
        response = page.request.get(api + 'load', headers=headers())
        assert response.ok
        return response.json()['draft']

    def add_as_old_release():
        """Add the stored draft, then drop what only the new code saves."""
        saved = draft()
        post('publish', dict(revision=saved['revision'], draft=saved['document']))
        sources('forget')
        assert sources() == 0
        page.reload()
        expect(published).to_be_visible()

    def reuse_titles():
        page.locator('#studio-reuse').click()
        expect(rows.first).to_be_visible()
        titles = rows.locator('strong').all_inner_texts()
        page.keyboard.press('Escape')
        expect(rows).to_have_count(0)
        return titles

    def card_titles():
        return [cards.nth(i).get_by_label('Title', exact=True).input_value() for i in range(cards.count())]

    page.goto(studio)
    expect(page.locator('#studio-reuse')).to_be_enabled()
    post('autosave', dict(revision=0, draft=dict(title='Elements', questions=QUESTIONS)))
    add_as_old_release()
    expect(cards).to_have_count(COUNT)

    # One copy replaces the added draft. Every other question must survive it.
    with page.expect_response(lambda r: 'action=autosave' in r.url) as saved:
        cards.nth(2).get_by_role('button', name='Copy to new draft').click()
    assert saved.value.ok
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    expect(page.locator('#studio-message')).to_contain_text('Reuse assigned questions')
    page.reload()
    expect(published).to_be_hidden()
    expect(copy_all).to_be_hidden()
    expect(cards).to_have_count(1)
    assert card_titles() == ['Element Ag']
    assert reuse_titles() == TITLES
    assert sources() == COUNT
    page.locator('#studio-reuse').click()
    with page.expect_response(lambda r: 'action=autosave' in r.url):
        rows.last.get_by_role('button').click()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    page.reload()
    expect(cards).to_have_count(2)
    assert draft()['document']['questions'][1]['blankanswer'] == 'nickel'
    print('One copy kept all eight after a reload', flush=True)

    # Writing a new question over an added draft must not lose it either.
    post('autosave', dict(revision=draft()['revision'], draft=dict(title='Elements', questions=QUESTIONS)))
    page.reload()
    add_as_old_release()
    with page.expect_response(lambda r: 'action=autosave' in r.url):
        page.locator('#studio-add-draft').click()
    page.reload()
    expect(cards).to_have_count(1)
    assert sources() == COUNT
    assert reuse_titles() == TITLES
    print('A blank question over an added draft kept all eight', flush=True)

    post('autosave', dict(revision=draft()['revision'], draft=dict(title='Elements', questions=QUESTIONS)))
    page.reload()
    add_as_old_release()
    expect(copy_all).to_be_visible()
    with page.expect_response(lambda r: 'action=autosave' in r.url) as saved:
        copy_all.click()
    assert saved.value.ok
    expect(cards).to_have_count(COUNT)
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    page.reload()
    expect(published).to_be_hidden()
    expect(cards).to_have_count(COUNT)
    assert card_titles() == TITLES
    kept = draft()['document']
    assert 'published' not in kept and kept['title'] == 'Elements'
    assert [q['blankanswer'] for q in kept['questions']] == [name for _, name in ELEMENTS]
    print('Copy all kept eight cards after a reload', flush=True)

    # Opening the list is enough: no copy or script has to run first.
    add_as_old_release()
    assert reuse_titles() == TITLES
    assert not errors, errors


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--image', required=True)
    parser.add_argument('--browser', choices=['chromium', 'firefox', 'webkit'], default='chromium')
    args = parser.parse_args()
    with lab(args.image) as (base, seed, sources), sync_playwright() as pw:
        browser = getattr(pw, args.browser).launch()
        try:
            exercise(browser, base, seed, sources)
            print('PASS copy added questions', args.browser)
        finally:
            browser.close()


if __name__ == '__main__':
    main()
