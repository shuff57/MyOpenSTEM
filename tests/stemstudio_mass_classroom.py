"""Publish two linked periodic-table blocks and grade them in an offline V2 class.

python3 -B tests/stemstudio_mass_classroom.py --image <local image> --width 320
Uses only stemstudio_player's disposable database, app and synthetic accounts.
"""
import argparse
from contextlib import contextmanager
import json
import math
import re
from unittest.mock import patch

from playwright.sync_api import Error as PlaywrightError, expect, sync_playwright

import stemstudio_mass_blocks as blocks
import stemstudio_player as player
from stemstudio_balance_classroom import studio_api
from stemstudio_book_diagram_classroom import public_response
from stemstudio_sketch_v2 import form
from stemstudio_vector_classroom import action, button


# Independently rounded (mass number, neutron count) by local table row,
# counting the worked example. Columns are zero-based in the draft.
PAIRS = ({4: (9, 5), 8: (16, 8), 17: (40, 22)},
         {2: (40, 20), 3: (45, 24), 4: (48, 26), 6: (52, 28)})
CELLS = (76, 25)
SHARES = (79, 30)
POINTS = (5, 2)
PRIVATE = re.compile(r'roundedSuggestion|roundedSource|roundedDirections|sourceLinks|sourceCheck|'
                     r'referenceKey|worksheetImport|Teacher notes|sourceWarning|answerSeal')


@contextmanager
def linked_classroom(image):
    # Identify only the container that the existing classroom helper seeds.
    # Its PHP process signs source membership, never answers or approvals.
    run = player.container
    app = None

    def identify(*args, **kwargs):
        nonlocal app
        if 'STEM_STUDIO_DISPOSABLE_TEST=1' in args:
            assert args[-1] == 'php' and re.fullmatch('studio-class-[0-9a-f]+-app', args[-2])
            app = args[-2]
        return run(*args, **kwargs)

    with patch.object(player, 'container', identify), player.classroom(image) as (base, seed):
        def php(code, payload):
            setup = r"""
            if (getenv('IMATHAS_URL')!==getenv('STUDIO_EXPECTED_LOCAL_URL') ||
                !preg_match('#^http://127\.0\.0\.1:[0-9]+$#',getenv('IMATHAS_URL'))) exit(2);
            chdir('/var/www/html');
            require 'config.php';
            require_once 'includes/sanitize.php';
            require_once 'includes/stemstudio.php';
            require_once 'includes/stemstudioauthor.php';
            require_once 'includes/stemstudioconversion.php';
            require_once 'includes/stemstudioimportrequest.php';
            """
            out = run('exec', '-i', '--user', 'www-data', '-e', 'STUDIO_EXPECTED_LOCAL_URL='+base,
                      app, 'php', '-r', setup+code, data=json.dumps(payload))
            return json.loads(out.stdout)

        # Reuse the importer's split, example, missing pairs and unequal shares.
        with patch.object(blocks, 'php', php):
            questions = blocks.fixture(total=7)
        for q in questions:
            for field in ('approved', 'verified', 'answerVerified', 'verification',
                          'answerCheck', 'sourceCheck', 'answerSeal'):
                q.pop(field, None)
        draft = php(r"""
            [$items,$aid,$owner]=json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR);
            $draft=stemStudioNormalizeDraft(['title'=>'Element chart','questions'=>$items]);
            stemStudioRememberSource($draft,'Synthetic element chart',false,1,1,$aid,$owner);
            echo json_encode($draft,JSON_THROW_ON_ERROR);
        """, [questions, seed['aid'], seed['users']['teacher'][2]])
        assert len(draft['sourceLinks']) == 1
        yield base, seed, draft


def expected(index, item):
    cells = []
    for r, row in enumerate(item['table']['rows']):
        for c, cell in enumerate(row):
            if not isinstance(cell, dict):
                continue
            adopted = r in PAIRS[index] and c in (2, 5)
            answer = str(PAIRS[index][r][int(c == 5)]) if adopted else cell['answer']
            assert answer and cell['answer'] == answer
            cells.append((answer, cell.get('weight', 1), adopted))
    assert len(cells) == CELLS[index] and sum(w for _, w, _ in cells) == SHARES[index]
    assert sum(adopted for _, _, adopted in cells) == 2 * len(PAIRS[index])
    return cells


def enter(scope, cells, correct, trial=False):
    attr = 'data-trial-field' if trial else 'name'
    inputs = scope.locator(f'table.gridded input[{attr}^="qn"]:visible')
    expect(inputs).to_have_count(len(cells))
    before = inputs.evaluate_all('els=>els.map(el=>el.value)')
    values = [key if correct or not adopted else '999' for key, _, adopted in cells]
    for i, value in enumerate(values):
        if before[i] != value:
            inputs.nth(i).fill(value)
    return values


def trial(page, card, index, item):
    cells = expected(index, item)
    for correct in (False, True):
        enter(card, cells, correct, trial=True)
        with action(page, 'trialItem') as result:
            button(card, 'Check trial score').click()
        assert result.value.ok
        for part, (_, weight, adopted) in zip(result.value.json()['parts'], cells, strict=True):
            assert part['credit'] == int(correct or not adopted)
            assert math.isclose(part['points'], POINTS[index] * weight / SHARES[index])
    print('Teacher trial', index+1, len(cells), 'cell scores and weights passed', flush=True)


def author(page, base, route, draft):
    page.goto(base+'/course/stemstudio.php?'+route)
    call = studio_api(page, base, route)
    cards = page.locator('#studio-draft-questions > fieldset')
    launch = button(page, blocks.ACTION+' (7 rows)')
    dialog = page.get_by_role('dialog', name=blocks.ACTION)
    sync = page.locator('#studio-sync')
    publish = page.locator('#studio-publish')
    approvals = [cards.nth(i).get_by_label('I checked the source, response type and answer') for i in range(2)]

    def read():
        expect(sync).to_have_text('Saved', timeout=20000)
        return call('load')['draft']['document']['questions']

    assert call('autosave', dict(draft=draft, revision=0))['revision'] == 1
    page.reload()
    expect(launch).to_have_count(2)
    before = read()
    assert before == draft['questions']
    assert [blocks.proposals(q) for q in before] == [list(pairs) for pairs in PAIRS]
    for approval in approvals:
        expect(approval).to_be_disabled()
    launch.last.click()
    apply = button(dialog, 'Apply grading')
    expect(dialog).to_contain_text('0 automatic estimates · 14 written answers')
    expect(apply).to_be_disabled()
    dialog.get_by_role('checkbox', name='Use rounded estimates for all').check()
    expect(dialog).to_contain_text('14 automatic estimates · 0 written answers')
    expect(dialog).to_contain_text('nearest whole number')
    for i, rows in enumerate(PAIRS):
        expect(dialog).to_contain_text(f'Question {i+1} · {POINTS[i]} points · {SHARES[i]} shares')
        expect(dialog).to_contain_text('only for rows '+', '.join(map(str, rows))+' of this table')
    expect(apply).to_be_disabled()
    assert read() == before
    dialog.get_by_role('checkbox', name='I checked the estimates').check()
    apply.click()
    changed = read()
    blocks.verify(before, changed, [list(pairs) for pairs in PAIRS])
    expect(launch).to_have_count(0)
    page.locator('#studio-undo-draft').click()
    assert read() == before
    expect(launch).to_have_count(2)
    page.locator('#studio-redo-draft').click()
    assert read() == changed
    page.reload()
    expect(cards).to_have_count(2)
    assert read() == changed
    expect(publish).to_be_disabled()
    for approval in approvals:
        expect(approval).not_to_be_checked()
        approval.check()
    approved = read()
    assert approved == [dict(q, approved=True) for q in changed]
    with action(page, 'check') as checked:
        page.locator('#studio-check').click()
    assert [q['scoredParts'] for q in checked.value.json()['checks']] == list(CELLS)
    previews = page.locator('#studio-preview article')
    expect(previews).to_have_count(2)
    for i, q in enumerate(approved):
        trial(page, previews.nth(i), i, q)
    assert read() == approved
    with action(page, 'publish') as published:
        publish.click()
    document = published.value.json()['saved']['document']
    assert document['questions'] == approved and len(set(document['published'])) == 2
    page.reload()
    expect(sync).to_have_text('Added to assessment')
    assert call('load')['draft']['document'] == document
    print('Linked repair, explicit consent, Undo/Redo, approval, publication and reload passed', flush=True)
    return document



def student(page, base, route, questions):
    start = page.get_by_role('button', name=re.compile('^(Start|Resume|Continue)')).first
    page.bring_to_front()
    page.goto(base+'/assess2/?'+route)
    with page.expect_response(lambda r: 'startassess.php' in r.url) as opened:
        start.click()
    public_response(opened.value, True)
    assert not PRIVATE.search(opened.value.text())
    for i, item in enumerate(questions):
        if i:
            page.get_by_role('link', name=re.compile('Next question', re.I)).first.click()
        scope = page.locator(f'.question.qscope{i+1}:visible')
        expect(scope).to_contain_text('standard atomic weight')
        assert not PRIVATE.search(scope.inner_html())
        cells = expected(i, item)
        fields = scope.locator('table.gridded input[name^="qn"]:visible')
        expect(fields).to_have_count(CELLS[i])
        assert fields.evaluate_all('els=>els.every(el=>!el.value)')
        for correct in (False, True):
            values = enter(scope, cells, correct)
            with page.expect_response(lambda r: 'scorequestion.php' in r.url) as result:
                page.get_by_role('button', name='Submit Question').click()
            public_response(result.value, not correct)
            assert not PRIVATE.search(result.value.text())
            post = form(result.value.request)
            assert [post[k] for k in sorted(post) if re.fullmatch(r'qn\d+', k)] == values
            shares = sum(w for _, w, adopted in cells if correct or not adopted)
            earned = f'{round(POINTS[i]*shares/SHARES[i], 2):g}'
            score = re.compile(rf'Score on last try: \u2068?{re.escape(earned)}\u2069? of \u2068?{POINTS[i]}')
            expect(page.locator('.scoreresult:visible').first).to_contain_text(score)
            if not correct:
                page.reload()
                start.click()
                expect(page.locator('.question:visible').first).to_be_visible()
                if not scope.is_visible():
                    page.locator('#qnav').click()
                    page.locator('#qnav_wrap').get_by_role('menuitem').nth(i).click()
                expect(fields).to_have_count(CELLS[i])
                assert fields.evaluate_all('els=>els.map(el=>el.value)') == values
            print('Student question', i+1, earned, 'of', POINTS[i], flush=True)


def gradebook(teacher, base, route, uid, document):
    teacher.bring_to_front()
    url = base+'/assess2/gbviewassess.php?'+route+'&uid='+str(uid)
    for reload in (False, True):
        with teacher.expect_response(lambda r: 'gbloadassess.php' in r.url) as report:
            teacher.reload() if reload else teacher.goto(url)
        expect(teacher.locator('body')).to_contain_text('Score in Gradebook: 7/7')
        record = report.value.json()
        attempt, = record['assess_versions']
        assert record['gbscore'] == attempt['score'] == 7
        assert len(attempt['questions']) == 2
        for i, (q,) in enumerate(attempt['questions']):
            assert int(q['qid']) == document['published'][i] and q['score'] == POINTS[i]
            cells = expected(i, document['questions'][i])
            for part, (_, weight, _) in zip(q['parts'], cells, strict=True):
                assert part['rawscore'] == 1
                assert math.isclose(part['score'], POINTS[i]*weight/SHARES[i], abs_tol=.00051)
    print('Gradebook retained 101 weighted scores after reload', flush=True)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--image', required=True)
    parser.add_argument('--browser', choices=['chromium', 'firefox', 'webkit'], default='chromium')
    parser.add_argument('--width', type=int, default=1180)
    args = parser.parse_args()
    with linked_classroom(args.image) as (base, seed, draft), sync_playwright() as pw:
        browser = getattr(pw, args.browser).launch()
        errors = []
        try:
            route = 'cid={cid}&aid={aid}'.format(**seed)
            teacher, learner = [player.login(browser, base, seed['users'][role], args.width, errors,
                                             touch=args.width < 500) for role in ('teacher', 'student')]
            for page in (teacher, learner):
                page.set_default_timeout(20000)
            doc = author(teacher, base, route, draft)
            student(learner, base, route, doc['questions'])
            gradebook(teacher, base, route, seed['users']['student'][2], doc)
            assert not errors, errors
        finally:
            browser.close()
    print(args.browser, args.width, 'two linked tables, seven estimates and 7/7 passed')


if __name__ == '__main__':
    try:
        main()
    except PlaywrightError as exc:
        raise RuntimeError(str(exc).split('Call log:', 1)[0].strip()) from None
