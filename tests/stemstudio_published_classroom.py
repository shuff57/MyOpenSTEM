"""Exercise assigned-question reuse with a real teacher, co-teacher and student.

python3 -B tests/stemstudio_published_classroom.py --image <local NAS image> --width 320
Uses stemstudio_player.py's private disposable MySQL and app. No remote URL,
existing database, model or host data directory is accepted.
"""
import argparse
from contextlib import contextmanager
import re
from unittest.mock import patch

from playwright.sync_api import expect, sync_playwright

import stemstudio_player as player
from stemstudio_player import SUBMIT


@contextmanager
def two_teachers(image):
    # Extend only the throwaway seed sent to the lab's PHP CLI. Keep the
    # original sandbox/database assertions and use real logins for both users.
    run_container = player.container

    def seed_colleague(*args, data=None, **kwargs):
        if 'STEM_STUDIO_DISPOSABLE_TEST=1' in args:
            roles = "'teacher'=>40,'student'=>10"
            enroll = "seedRow('INSERT INTO imas_teachers (courseid,userid) VALUES (?,?)', [$cid,$users['teacher'][2]]);"
            assert data.count(roles) == data.count(enroll) == 1
            data = data.replace(roles, roles + ",'colleague'=>40")
            data = data.replace(enroll, enroll + '\n' + enroll.replace("'teacher'", "'colleague'"))
        return run_container(*args, data=data, **kwargs)

    with patch.object(player, 'container', seed_colleague), player.classroom(image) as lab:
        yield lab


ELEMENT = dict(type='string', title='Element names', prompt='Name the element represented by Fe. ___',
               points=1, blankanswer='iron', worksheetImport=True, sourceLabel='Private review sheet',
               referenceKey='Private reference for the teacher')
VARIANT = dict(type='number', title='Double a reading', prompt='Double {{value}}.', points=1,
               number='8', variants='4,8\n9,18')
APPROVE = 'I checked the source, response type and answer'


def headers(page):
    return {'X-STEM-STUDIO': page.locator('#stem-studio').get_attribute('data-token')}


def spectrum(page, api):
    # Re-encode the actual book PNG through the same private image store as
    # the editor. Pin positions and the published recipe must survive together.
    slug = 'meteorite-neon-spectrum'
    path = player.ROOT / 'img' / 'studio' / 'bar-chart.png'
    saved = page.request.post(api + 'saveIllustration', headers=headers(page),
                              multipart={'file': dict(name=path.name, mimeType='image/png', buffer=path.read_bytes())})
    assert saved.ok and re.fullmatch('studio-[0-9a-f]{64}', saved.json()['id'])
    recipe = dict(book='chem-11', slug=slug, revision='abcdef0123456789abcdef0123456789abcdef01',
                  params=dict(source='Custom isotopes', custom='20:91.84,21:0.47,22:7.69',
                              custom_name='Meteorite neon', show_name=False, label_size='Large', xtitle='Nominal m/z'))
    return dict(type='multipart', title='Neon ions', points=3,
                prompt='Model 20,000 singly charged ions. Use the printed percentages as exact values.',
                diagram=dict(id=saved.json()['id'], bookRecipe=recipe,
                             alt='The abundances for masses 20, 21 and 22 are 91.84%, 0.47% and 7.69%.'),
                parts=[dict(type='number', number='94', points=1, pin=dict(x=72, y=15, width=37),
                            prompt='How many ions have mass number 21?'),
                       dict(type='number', number='92.31', points=2, pin=dict(x=72, y=35, width=37),
                            prompt='What percentage of ions have mass number 20 or 21?')])


def action(page, name):
    return page.expect_response(lambda r: 'action=' + name in r.url and r.request.method == 'POST')


def publish(page, count):
    with action(page, 'check') as checked:
        page.locator('#studio-check').click()
    checks = checked.value.json()['checks']
    assert len(checks) == count and all('error' not in c for c in checks), [c.get('error') for c in checks]
    with action(page, 'publish') as added:
        page.locator('#studio-publish').click()
    ids = added.value.json()['saved']['document']['published']
    assert len(set(ids)) == len(ids) == count
    expect(page.locator('#studio-published-note')).to_be_visible()
    return ids


def exercise(browser, base, seed, width):
    errors = []
    route = 'cid={cid}&aid={aid}'.format(**seed)
    studio = base + '/course/stemstudio.php?' + route
    api = base + '/course/stemstudio-api.php?' + route + '&action='
    phone = width <= 480
    teacher, other, student = [player.login(browser, base, seed['users'][role], width, errors, touch=phone)
                               for role in ('teacher', 'colleague', 'student')]
    for page in (teacher, other, student):
        page.set_default_timeout(15000)
    reuse = teacher.locator('#studio-reuse')
    picker = teacher.locator('.studio-published-picker')
    rows = picker.locator('.studio-published-row')
    search = picker.locator('input[type=search]')
    cards = teacher.locator('#studio-draft-questions > fieldset')
    sync = teacher.locator('#studio-sync')
    approval = teacher.get_by_label(APPROVE)

    def current():
        response = teacher.request.get(api + 'load', headers=headers(teacher))
        assert response.ok
        return response.json()['draft']

    def open_list(ids):
        with action(teacher, 'publishedQuestions') as opened:
            reuse.press('Enter')
        assert opened.value.ok and 'no-store' in opened.value.headers['cache-control']
        options = opened.value.json()['questions']
        assert [q['id'] for q in options] == ids
        assert all(set(q) == {'id','points','title'} for q in options)
        expect(picker).to_have_accessible_name('Reuse assigned questions')
        expect(search).to_be_focused()
        expect(rows).to_have_count(len(ids))
        assert picker.evaluate('el => el.scrollWidth <= el.clientWidth + 1')
        return options

    def copy_from_list(ids, title, expected_id):
        open_list(ids)
        search.fill(title.upper())
        return copy_selected(title, expected_id)

    def copy_selected(title, expected_id):
        expect(rows).to_have_count(1)
        copy = rows.get_by_role('button', name='Copy to draft · ' + title, exact=True)
        with action(teacher, 'copyPublished') as source, action(teacher, 'autosave') as saved:
            if phone:
                copy.tap()
            else:
                copy.press('Enter')
        assert source.value.request.post_data_json['id'] == expected_id
        assert source.value.ok and 'no-store' in source.value.headers['cache-control'] and saved.value.ok
        expect(picker).to_have_count(0)
        expect(sync).to_have_text('Saved')
        return source.value.json()['question']

    teacher.goto(studio)
    expect(reuse).to_be_enabled()
    chart = spectrum(teacher, api)
    original = [ELEMENT, chart, VARIANT]
    saved = teacher.request.post(api + 'autosave', headers=headers(teacher),
                                 data=dict(revision=0, draft=dict(title='Chemistry and algebra', questions=original)))
    assert saved.ok and saved.json()['revision'] == 1
    teacher.reload()
    expect(approval).not_to_be_checked()
    with action(teacher, 'autosave'):
        approval.check()
    expect(sync).to_have_text('Saved')
    ids = publish(teacher, 3)
    print('Published three questions, including the re-encoded textbook figure', flush=True)
    teacher.reload()
    expect(teacher.locator('#studio-published-note')).to_be_visible()
    before = current()
    assert before['document']['published'] == ids
    assert open_list(ids) == [dict(id=i, title=q['title'], points=q['points']) for i, q in zip(ids, original)]
    search.fill('Private reference')
    expect(rows).to_have_count(0)
    search.fill('')
    teacher.keyboard.press('Escape')
    expect(picker).to_have_count(0)
    expect(reuse).to_be_focused()
    assert current() == before

    # A direct copy from the most recent publication should start a fresh
    # draft too. Let it autosave over that publication before asking for a sibling.
    with action(teacher, 'autosave'):
        cards.first.get_by_role('button', name='Copy to new draft').click()
    expect(cards).to_have_count(1)
    expect(approval).not_to_be_checked()
    expect(sync).to_have_text('Saved')
    editor = cards.first
    editor.get_by_label('Title', exact=True).fill('Copper names')
    editor.locator('[data-review-field=prompt]').fill('Name the element represented by Cu. ___')
    with action(teacher, 'autosave'):
        editor.locator('[data-review-field=blankanswer]').fill('copper')
    expect(sync).to_have_text('Saved')
    teacher.reload()
    expect(editor.get_by_label('Title', exact=True)).to_have_value('Copper names')
    expect(approval).not_to_be_checked()
    one = current()
    assert 'published' not in one['document'] and one['document']['questions'][0]['blankanswer'] == 'copper'
    open_list(ids)
    search.fill('neon')
    expect(rows).to_have_count(1)
    picker.get_by_role('button', name='Close', exact=True).click()
    expect(picker).to_have_count(0)
    assert current() == one
    print('Dismissed the picker and reloaded an independent edit', flush=True)

    assert copy_from_list(ids, 'Neon ions', ids[1]) == chart
    teacher.reload()
    expect(cards).to_have_count(2)
    assert current()['document']['questions'][1] == chart
    assert copy_from_list(ids, 'Element names', ids[0]) == ELEMENT
    expect(cards).to_have_count(3)
    expect(approval).to_have_count(2)
    expect(approval.first).not_to_be_checked()
    expect(approval.last).not_to_be_checked()
    expect(teacher.locator('#studio-publish')).to_be_disabled()
    draft = current()['document']['questions']
    assert [q.get('blankanswer') for q in draft] == ['copper', None, 'iron']
    assert draft[1] == chart and all(not q.get('approved') and not q.get('verified') for q in draft)
    # Keep the exact title and credit but vary the prompt so selecting the
    # wrong row after a search is detectable beyond the posted ID alone.
    revised = dict(chart, prompt='A detector counted 20,000 singly charged ions. Treat the printed percentages as exact.')
    cards.nth(1).locator('[data-review-field=prompt]').first.fill(revised['prompt'])
    with action(teacher, 'autosave'):
        approval.first.check()
        approval.last.check()
    expect(sync).to_have_text('Saved')
    second = publish(teacher, 3)
    assert set(ids).isdisjoint(second)
    teacher.reload()
    expect(teacher.locator('#studio-published-note')).to_be_visible()
    open_list(ids + second)
    search.fill('neon')
    expect(rows).to_have_count(2)
    for position, question_id in enumerate((ids[1], second[1])):
        row = rows.nth(position)
        details = f'#{question_id} · 3 points assigned'
        expect(row).to_contain_text(details)
        expect(row.get_by_role('button', name='Copy to draft · Neon ions', exact=True)).to_have_accessible_description(details)
    search.fill('#' + str(second[1]))
    assert copy_selected('Neon ions', second[1]) == revised
    assert copy_from_list(ids + second, 'Double a reading', ids[2]) == VARIANT
    teacher.reload()
    expect(cards).to_have_count(2)
    assert current()['document']['questions'] == [revised, VARIANT]
    print('Selected a duplicate by assigned ID and reopened an older randomized sibling', flush=True)

    other.goto(studio)
    expect(other.locator('#studio-reuse')).to_be_enabled()
    with action(other, 'publishedQuestions') as empty:
        other.locator('#studio-reuse').click()
    assert empty.value.json()['questions'] == []
    expect(other.locator('.studio-published-picker [role=status]')).to_contain_text('No editable copies')
    for actor, status in ((other, 422), (student, 403)):
        denied = actor.request.post(api + 'copyPublished', headers=headers(other if actor is other else teacher),
                                    data={'id': ids[1], 'ownerid': seed['users']['teacher'][2]})
        assert denied.status == status and 'bookRecipe' not in denied.text() and 'question' not in denied.json()
    for action_name in ('copyPublished', 'publishedQuestions'):
        denied = teacher.request.get(api + action_name, headers=headers(teacher))
        assert denied.status == 405 and 'bookRecipe' not in denied.text()
    print('Denied the co-teacher, student and GET routes', flush=True)

    student.goto(base + '/assess2/?' + route)
    with student.expect_response(lambda r: 'startassess.php' in r.url) as started:
        student.get_by_role('button', name=re.compile(r'^Start')).first.click()
    assert started.value.ok and not re.search('bookRecipe|Private|92[.]31|answerSeal', started.value.text())
    expect(student.locator('.question:visible').first).to_contain_text('represented by Fe')
    student.locator('#qn0').fill('iron')
    student.get_by_role('button', name=SUBMIT).click()
    expect(student.locator('.scoreresult:visible').first).to_contain_text(
        re.compile(r'Score on last try: \u2068?1\u2069? of \u2068?1'))
    student.get_by_role('link', name=re.compile('Next question', re.I)).first.click()
    expect(student.locator('.studio-answer-pin input:visible')).to_have_count(2)
    expect(student.locator('img[src*="' + chart['diagram']['id'] + '"]:visible').first).to_be_visible()
    assert not errors, errors


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--image', required=True)
    parser.add_argument('--browser', choices=['chromium','firefox','webkit'], default='chromium')
    parser.add_argument('--width', type=int, default=1180)
    args = parser.parse_args()
    with two_teachers(args.image) as (base, seed), sync_playwright() as pw:
        browser = getattr(pw, args.browser).launch()
        try:
            exercise(browser, base, seed, args.width)
            print(args.browser, args.width, 'two batches, independent edits, co-teacher denial and original grading passed')
        finally:
            browser.close()


if __name__ == '__main__':
    main()
