"""Offline best-of trials against forms and scores from an in-memory assignment.

PHP_BIN=php BROWSER=chromium python3 -B tests/stemstudio_trial_bestof.py
"""
import json
import os
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_activity_browser import ROOT, page_html
from stemstudio_figure_copies import API, load_response
from stemstudio_prism_grading_browser import php


def fixture():
    parts = [
        dict(type='number', prompt='5 − 5', number='0', points=1),
        dict(type='number', prompt='Negate 2.7.', number='-2.7', points=2),
        dict(type='number', prompt='Estimate 1/4 within 0.05.', number='.25', tolerance='.05', points=1),
        dict(type='number', prompt='A million', number='1e6', points=2),
        dict(type='number', prompt='Subtract 7 from 50.', number='43', points=1),
    ]
    item = dict(type='multipart', prompt='Record the readings.', bestOf=3, points=7, parts=parts)
    return dict(revision=1, document=dict(title='Best of five', questions=[item]))


def exercise(browser, width, html):
    mobile = width < 500
    context = browser.new_context(viewport=dict(width=width, height=850), has_touch=mobile, service_workers='block')
    teacher, student = context.new_page(), context.new_page()
    saved = fixture()
    errors, trials, submissions = [], [], []
    fail = False
    for page in (teacher, student):
        page.set_default_timeout(8000)
        page.on('pageerror', lambda exc: errors.append(str(exc)))

    def assignment(route):
        # The published SQLite row supplies the native controls and scorer.
        # The learner submits the actual HTML form, independently of Trial.
        request = route.request
        is_post = request.method == 'POST'
        if is_post:
            submitted = parse_qs(request.post_data, keep_blank_values=True, strict_parsing=True)
            assert all(len(values) == 1 for values in submitted.values())
            submissions.append({name: values[0] for name, values in submitted.items()})
        body = dict(revision=saved['revision'], draft=saved['document'])
        result = php(API, dict(action='publish', body=body, saved=saved,
                               attempts=submissions[-1:] if is_post else []))
        row, = result['rows']
        form = row['student']['html']
        assert 'qn1004' in form and 'studio-trial' not in form
        score = json.dumps(row['scores'][0]) if is_post else ''
        response = ('<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width">'
                    '<form method="post">' + form + '<button>Submit</button></form><output>' + score + '</output>')
        return route.fulfill(content_type='text/html', body=response)

    def serve(route):
        nonlocal saved
        req = route.request
        url = urlsplit(req.url)
        if url.hostname != 'studio.test':
            errors.append('Unexpected host ' + str(url.hostname))
            return route.abort()
        if url.path == '/assignment':
            return assignment(route)
        if url.path == '/course/stemstudio.php':
            return route.fulfill(content_type='text/html', body=html)
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'load':
                return route.fulfill(json=load_response(saved))
            if action not in ('previewItem', 'check', 'trialItem', 'autosave'):
                errors.append('Unexpected action ' + action)
                return route.abort()
            body = req.post_data_json
            if action == 'trialItem' and fail:
                return route.fulfill(status=422, json={'error': 'Retry this attempt.'})
            result = php(API, dict(action=action, body=body, saved=saved))
            if action == 'trialItem':
                trials.append((body, result))
            if action == 'autosave':
                saved = result['saved']
                return route.fulfill(json={'revision': saved['revision']})
            return route.fulfill(json=result)
        path = (ROOT / url.path.lstrip('/')).resolve()
        if req.method == 'GET' and path.is_relative_to(ROOT) and path.is_file():
            return route.fulfill(path=path)
        return route.abort()

    def press(control):
        control.tap() if mobile else control.click()

    def button(scope, label):
        return scope.get_by_role('button', name=label, exact=True)

    def box(scope, i):
        return scope.locator(f'[data-trial-field="qn{1000+i}"]')

    def status(scope):
        return scope.locator('.studio-trial [role=status]')

    def start():
        student.goto('https://studio.test/assignment')
        expect(student.locator('form input')).to_have_count(5)
        expect(button(live, 'Check trial score')).to_be_visible()
        expect(live.locator('[data-trial-field]')).to_have_count(5)
        assert not live.locator('[name^=qn]').count()
        assert teacher.evaluate('document.documentElement.scrollWidth <= innerWidth + 1')
        assert not errors, errors

    def compare(scope, values, expected, label, enter=False):
        old = len(trials)
        for i, value in enumerate(values):
            box(scope, i).fill(value)
            student.locator(f'input[name=qn{1000+i}]').fill(value)
        if enter:
            box(scope, 4).press('Enter')
        else:
            press(button(scope, 'Check trial score'))
        expect(status(scope)).to_contain_text(label)
        assert len(trials) == old + 1
        body, result = trials[-1]
        with student.expect_response('https://studio.test/assignment'):
            press(button(student, 'Submit'))
        expect(student.locator('output')).to_have_text(json.dumps(expected))
        assert submissions[-1] == body['responses'] == {f'qn{1000+i}': v for i, v in enumerate(values)}
        weights = [7] if len(expected) == 1 else [1, 2, 1, 2, 1]
        assert result == {'parts': [dict(credit=c, points=w) for c, w in zip(expected, weights)]}
        if len(expected) == 1:
            expect(scope.locator('.studio-trial details')).to_be_hidden()
            expect(scope.locator('.studio-trial summary')).to_have_count(0)
        assert not errors, errors

    context.route('**/*', serve)
    teacher.goto('https://studio.test/course/stemstudio.php')
    live = teacher.locator('#studio-live')
    editor = teacher.locator('#studio-draft-questions > fieldset')
    rule = editor.get_by_role('combobox', name='Full credit for')
    sync = teacher.locator('#studio-sync')
    start()
    expect(rule).to_have_value('any3')
    expect(live.locator('.studio-trial')).to_contain_text('one score for the whole question')
    expect(student.locator('form')).to_contain_text('Get any 3 of 5')
    box(live, 0).focus()
    teacher.keyboard.press('Tab')
    expect(box(live, 1)).to_be_focused()
    empty = [''] * 5
    compare(live, empty, [0], '0 of 7 points')
    compare(live, ['', '', '', '', '43'], [.333], '2.331 of 7 points (33.3%)', enter=True)
    compare(live, ['0', '', '0.31', '999', '43'], [.667], '4.669 of 7 points (66.7%)')
    press(button(live, 'Reset response'))
    expect(box(live, 0)).to_be_focused()
    assert all(box(live, i).input_value() == '' for i in range(5))
    press(teacher.locator('#studio-check'))
    card = teacher.locator('#studio-preview article')
    expect(card.locator('.studio-trial')).to_contain_text('any 3 of 5')
    compare(card, ['0', '-2.7', '0.30', 'bad', '-43'], [1], '7 of 7 points (100%)')
    box(card, 0).fill('1')
    expect(status(card)).to_contain_text('Response changed')
    fail = True
    press(button(card, 'Check trial score'))
    expect(status(card)).to_contain_text('Retry this attempt')
    fail = False
    compare(card, ['1', '-2.7', '0.30', '1e6', '43'], [1], '7 of 7 points', enter=True)
    compare(card, empty, [0], '0 of 7 points')
    assert saved['revision'] == 1

    # A teacher changes both a key and the rule, then reopens the saved
    # question. Trial answers, results and per-field weights stay separate.
    editor.get_by_label('Correct number', exact=True).last.fill('44')
    expect(card).to_have_count(0)
    editor.get_by_label('Prompt', exact=True).last.fill('Subtract 7 from 51.')
    rule.select_option('any2')
    expect(sync).to_have_text('Saved')
    item = saved['document']['questions'][0]
    assert item['parts'][4]['number'] == '44' and item['bestOf'] == 2
    assert [p['points'] for p in item['parts']] == [1, 2, 1, 2, 1]
    assert 'qn100' not in json.dumps(saved)
    teacher.reload()
    start()
    expect(live.locator('.studio-trial')).to_contain_text('any 2 of 5')
    expect(status(live)).to_contain_text('Try the student grading rules')
    expect(box(live, 4)).to_have_value('')
    compare(live, ['', '', '', '', '43'], [0], '0 of 7 points')
    compare(live, ['', '', '', '', '44'], [.5], '3.5 of 7 points')
    compare(live, ['', '−2.7', '', '1,000,000', ''], [1], '7 of 7 points')
    compare(live, ['', '', '', '1 000 000', ''], [.5], '3.5 of 7 points')
    compare(live, ['', '', '', '1,00,0000', ''], [0], '0 of 7 points')

    rule.select_option('all')
    expect(sync).to_have_text('Saved')
    assert 'bestOf' not in saved['document']['questions'][0]
    teacher.reload()
    start()
    expect(rule).to_have_value('all')
    expect(live.locator('.studio-trial')).not_to_contain_text('one score')
    compare(live, ['', '−2.7', '', '1,000,000', '44'], [0, 1, 0, 1, 1], '5 of 7 points')
    expect(live.locator('.studio-trial details button')).to_have_count(5)
    assert not errors and len(trials) == len(submissions), errors
    print(width, 'px passed', len(trials), 'teacher and native student score comparisons')
    context.close()


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        template = page_html()
        for pixels in (320, 1180):
            exercise(browser, pixels, template)
        browser.close()
