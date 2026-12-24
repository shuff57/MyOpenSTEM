"""Offline teacher trials. PHP_BIN=php BROWSER=chromium python3 -B tests/stemstudio_trial_fields.py"""
import os
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_activity_browser import ROOT, page_html
from stemstudio_trial_preview import engine


def fixture():
    matching = dict(type='matching', points=3, prompt='Match groups to their sizes.',
                    item1='Zero', match1='0', item3='Pair', match3='2', item4='Trio', match4='3')
    other = dict(type='matching', points=2, prompt='Match the compass directions to a map.',
                 item2='East', match2='Right', item4='West', match4='Left')
    expression = dict(type='numfunc', points=2, prompt='Give a form equivalent to x(x + 2).',
                      variables='x', expression='x^2+2x')
    reaction = dict(type='chemeqn', points=4, prompt='Balance the formation of water.',
                    equation='2H2 + O2 -> 2H2O')
    mixed = dict(type='multipart', points=15, prompt='Complete each task.', parts=[
        matching, expression, other, reaction,
        dict(type='choices', points=1, prompt='Pick zero.', correct='0', wrong1='1', wrong3='2'),
        dict(type='multans', points=2, prompt='Pick the even numbers.', correct2='0', correct6='4', wrong4='1'),
        dict(type='essay', points=1, prompt='Explain your choices.', referenceKey='Private teacher explanation'),
    ])
    return dict(title='Trial fields', questions=[matching, expression, reaction, mixed])


def render(items):
    # The shared fixture appends a separate coefficient question.
    checks = engine(ROOT, {'questions': items})['checks'][:len(items)]
    assert all('html' in check for check in checks), checks
    return checks


def exercise(browser, width, html):
    mobile = width < 500
    context = browser.new_context(viewport=dict(width=width, height=860), has_touch=mobile, service_workers='block')
    page = context.new_page()
    page.set_default_timeout(8000)
    errors, attempts, delayed, saves = [], [], [], []
    draft = fixture()
    hold = fail = False
    page.on('pageerror', lambda exc: errors.append(str(exc)))

    def serve(route):
        req = route.request
        url = urlsplit(req.url)
        if url.hostname != 'studio.test':
            errors.append('Unexpected host ' + str(url.hostname))
            return route.abort()
        if url.path == '/course/stemstudio.php':
            return route.fulfill(content_type='text/html', body=html)
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'load':
                return route.fulfill(json={
                    'draft': {'document': draft, 'revision': 1}, 'worksheet': {'document': None, 'revision': 0},
                    'courseBooks': [], 'coursePdfs': [], 'settings': {'revision': 0, 'document': {
                        'grading': False, 'rubricOverrides': {}, 'hints': 'none', 'rubric': '', 'hintNotes': ''}}})
            post = req.post_data_json
            if action == 'previewItem':
                return route.fulfill(json={'check': render([post['item']])[0]})
            if action == 'check':
                return route.fulfill(json={'checks': render(post['draft']['questions'])})
            if action == 'autosave':
                saves.append(post['draft'])
                return route.fulfill(json={'revision': len(saves) + 1})
            if action == 'trialItem':
                attempts.append(post)
                if fail:
                    return route.fulfill(status=422, json={'error': 'Please retry this trial.'})
                score = engine(ROOT, post)
                if hold:
                    delayed.append((route, score))
                    return
                return route.fulfill(json=score)
            errors.append('Unexpected API action ' + action)
            return route.abort()
        path = (ROOT / url.path.lstrip('/')).resolve()
        if req.method == 'GET' and path.is_relative_to(ROOT) and path.is_file():
            return route.fulfill(path=path)
        return route.abort()

    def button(scope, name):
        return scope.get_by_role('button', name=name, exact=True)

    def click(scope, name):
        control = button(scope, name)
        control.tap() if mobile else control.click()

    def answer(scope, name='qn0'):
        return scope.locator('[data-trial-field="' + name + '"]')

    def status(scope):
        return scope.locator('.studio-trial [role=status]')

    def score(scope, text, enter=None):
        prev = len(attempts)
        if enter is not None:
            enter.press('Enter')
        else:
            click(scope, 'Check trial score')
        expect(status(scope)).to_contain_text(text)
        assert len(attempts) == prev + 1
        return attempts[-1]['responses']

    def release():
        route, data = delayed.pop()
        with page.expect_response('**/*action=trialItem'):
            route.fulfill(json=data)
        page.evaluate('() => new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)))')

    def pair(scope, name, target):
        # Choose by the learner's visible names. The renderer may put the
        # answer in the select itself or in a separate lettered bank.
        select = scope.get_by_role('combobox', name=name, exact=True)
        group = select.locator('xpath=ancestor::div[@role="group"][1]')
        options = group.locator('ul.matchans > li').evaluate_all(
            'rows => rows.map(row=>row.lastChild.textContent.trim())')
        if options:
            select.select_option(value=str(options.index(target)))
        else:
            select.select_option(label=target)
        return select

    context.route('**/*', serve)
    page.goto('https://studio.test/course/stemstudio.php')
    live = page.locator('#studio-live')
    expect(button(live, 'Check trial score')).to_be_visible()
    zero = pair(live, 'Zero', '0')
    zero.focus()
    button(live, 'Check trial score').press('Space')
    expect(status(live)).to_contain_text('33.3%')
    assert len(attempts) == 1 and len(attempts[0]['responses']) == 3
    page.locator('#studio-check').click()
    cards = page.locator('#studio-preview article')
    expect(cards).to_have_count(4)
    single, algebra, chemistry, mixed = cards.all()
    for scope in (live, single, algebra, chemistry, mixed):
        expect(button(scope, 'Check trial score')).to_be_visible()
        expect(scope.locator('.studio-question-preview button.btn')).to_have_count(0)
        assert 'Private teacher explanation' not in scope.inner_text()
        assert scope.locator('.studio-trial').evaluate('el=>el.scrollWidth<=el.clientWidth+1')
    assert not page.locator('.studio-question-preview [name^=qn]').count()
    assert page.locator('.studio-question-preview [data-trial-field]').evaluate_all(
        'fields=>fields.every(f=>f.form===null) && new Set(fields.filter(f=>f.id).map(f=>f.id)).size==='
        'fields.filter(f=>f.id).length')
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    assert all(field.input_value() == '-' for field in single.locator('select').all())
    expect(status(live)).to_contain_text('33.3%')
    first_row = answer(single, 'qn0-0')
    first_row.press('ArrowDown')
    expect(first_row).to_have_value('0')
    page.keyboard.press('Tab')
    expect(answer(single, 'qn0-1')).to_be_focused()
    for name, target in [('Pair', '2'), ('Zero', '0'), ('Trio', '3')]:
        pair(single, name, target)
    answers = score(single, '3 of 3 points')
    assert set(answers) == {'qn0-0', 'qn0-1', 'qn0-2'} and sorted(answers.values()) == ['0', '1', '2']
    answer(single, 'qn0-0').select_option('-')
    score(single, '66.7%')
    for field in single.locator('select').all():
        field.select_option('0')
    score(single, '33.3%')
    click(single, 'Reset response')
    expect(answer(single, 'qn0-0')).to_be_focused()
    assert all(field.input_value() == '-' for field in single.locator('select').all())
    score(single, '0 of 3 points')

    # A late response cannot replace the result for the edited attempt.
    box = answer(algebra)
    box.fill('x(x+2)')
    hold = True
    with page.expect_request('**/*action=trialItem'):
        box.press('Enter')
    expect(status(algebra)).to_contain_text('Checking')
    box.fill('x^2+')
    hold = False
    score(algebra, '0 of 2 points', box)
    release()
    expect(status(algebra)).to_contain_text('0 of 2 points')
    box.fill('2*x+x²')
    assert score(algebra, '2 of 2 points', box) == {'qn0': '2*x+x²'}
    reaction = answer(chemistry)
    reaction.fill('2H2 + O2 ->')
    score(chemistry, '0 of 4 points', reaction)
    reaction.fill('O₂ + 2H₂ → 2H₂O')
    fail = True
    score(chemistry, 'Please retry')
    fail = False
    assert score(chemistry, '4 of 4 points') == {'qn0': 'O₂ + 2H₂ → 2H₂O'}

    # Alternate between both matching groups, then use the score breakdown
    # to return to the missing row. Neither bank may supply the other's key.
    for name, target in [('Trio', '3'), ('West', 'Left'), ('Pair', '2'), ('East', 'Right')]:
        pair(mixed, name, target)
    answer(mixed, 'qn1001').fill('x(x+2)')
    answer(mixed, 'qn1003').fill('O2+2H2 -> 2H2O')
    mixed.get_by_role('radio', name='0', exact=True).check()
    for name in ('4', '0'):
        mixed.get_by_role('checkbox', name=name, exact=True).check()
    answer(mixed, 'qn1006').fill('Learner explanation')
    sent = score(mixed, '13.01 of 14 points')
    assert len(sent) == 10 and len(sent['qn1005']) == 2 and sent['qn1006'] == 'Learner explanation'
    expect(status(mixed)).to_contain_text('A teacher reviews 1 point')
    mixed.locator('.studio-trial summary').click()
    expect(mixed.locator('.studio-trial details button')).to_have_count(7)
    click(mixed, 'Go to Part 1')
    expect(mixed.get_by_role('combobox', name='Zero', exact=True)).to_be_focused()
    pair(mixed, 'Zero', '0')
    expect(mixed.locator('.studio-trial details')).to_be_hidden()
    score(mixed, '14 of 14 points')
    click(mixed, 'Reset response')
    assert all(field.input_value() == '-' for field in mixed.locator('select').all())
    assert not mixed.locator('input:checked').count()
    score(mixed, '0 of 14 points')
    assert not saves and not errors, (saves, errors)

    # Simulate a control becoming unavailable in a mounted question.
    # Neither a pending score nor an older choice should survive the change.
    removed = pair(mixed, 'West', 'Left')
    hold = True
    with page.expect_request('**/*action=trialItem'):
        click(mixed, 'Check trial score')
    expect(status(mixed)).to_contain_text('Checking')
    removed.evaluate('el=>el.disabled=true')
    hold = False
    release()
    expect(status(mixed)).to_contain_text('Refresh the preview')
    expect(mixed.locator('.studio-trial details')).to_be_hidden()
    before = len(attempts)
    click(mixed, 'Check trial score')
    assert len(attempts) == before
    removed.evaluate('el=>el.remove()')
    click(mixed, 'Check trial score')
    assert len(attempts) == before

    # Changing the teacher's key removes the checked cards. An outstanding
    # score for the old key must not reach the newly mounted live preview.
    hold = True
    with page.expect_request('**/*action=trialItem'):
        box.press('Enter')
    expect(status(algebra)).to_contain_text('Checking')
    editor = page.locator('#studio-draft-questions > fieldset').nth(1)
    editor.get_by_label('Correct expression', exact=True).fill('x^2+3x')
    expect(cards).to_have_count(0)
    expect(answer(live)).to_have_value('')
    hold = False
    release()
    expect(status(live)).to_contain_text('Try the student grading rules')
    answer(live).fill('x(x+2)')
    score(live, '0 of 2 points')
    answer(live).fill('x(x+3)')
    score(live, '2 of 2 points')
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert saves[-1]['questions'][1]['expression'] == 'x^2+3x'
    assert 'Learner explanation' not in str(saves) and 'qn100' not in str(saves)
    assert not errors and not delayed, (errors, delayed)
    print(width, 'px passed', len(attempts), 'teacher trials with matching, algebra and chemistry')
    context.close()


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        template = page_html()
        for pixels in (320, 1180):
            exercise(browser, pixels, template)
        browser.close()
