"""Offline V2 assignment, autosave, retry and persisted score from a real browser.

Set PHP_BIN and BROWSER. Only the AJAX transport is replaced with a local PHP
CLI bridge to the same endpoints. All actors and the SQLite database are local
fixtures. The browser runs the source store and component methods without Vue.
"""
import json
import os
from pathlib import Path
import re
from subprocess import PIPE, Popen

from playwright.sync_api import expect, sync_playwright

from figure_autosave import SOURCE, bind, flush
from figuresegments_browser import choice, mount, tap_line


def request(process, action, post=None):
    process.stdin.write(json.dumps([action, post or {}]) + '\n')
    process.stdin.flush()
    line = process.stdout.readline()
    assert line, f'{action} did not return a local session'
    return json.loads(line)


def submit(page):
    # Let the real store collect field names, text, timers and verification.
    return page.evaluate("""()=>{
        const {actions}=nativeSessionApp;
        window.MQeditor={resetEditor(){}};
        window.imathasAssess.clearTips=()=>{};
        let post=null;
        window.$.ajax=settings=>{
            if (post) throw new Error('Duplicate submission');
            post=Object.fromEntries(settings.data);
            return {done(){return this;},fail(){return this;},always(){return this;}};
        };
        actions.submitQuestion([0]);
        return post;
    }""")


def exercise(page, process):
    component = (SOURCE/'components/question/Question.vue').read_text()
    lock = re.search(r'^    disableOutOfTries \(\) \{.*?^    \},', component, re.M | re.S).group()
    attempts = []

    def restore(action='startassess', post=None):
        case = request(process, action, post)
        session = case['session']
        assert session['try'] == len(attempts) and session['tries_max'] == 2
        if attempts:
            assert case['teacher'] == {'answers': attempts, 'raw': len(attempts)-1}, case['teacher']
        else:
            assert 'teacher' not in case
        session['jsparams'] = [case['params']]
        box, board = mount(page, case)
        bind(page, case['params'], session)
        page.evaluate("""method=>{
            const lock=new Function('return ({'+method+'}).disableOutOfTries;')();
            lock.call({qn:0,questionData:nativeSessionApp.store.assessInfo.questions[0],
                $refs:{thisqwrap:document.querySelector('.question')}});
        }""", lock)
        assert box.is_disabled() == (len(attempts) == 2)
        flush(page)
        return box, board

    def save(value):
        data = flush(page, 0)
        assert data['qn0'] == value, data
        return restore('autosave', data)

    def score(value):
        data = submit(page)
        assert data['qn0'] == value, data
        attempts.append(value)
        return restore('scorequestion', data)

    box, board = restore()
    expect(box).to_have_value('')
    assert page.evaluate("""()=>{
        const send=imathasAssess.preSubmitString;
        return send('qn0',' μ ')===' μ ' && send('qn1',' μ ')==='mu' &&
            send('qn0','A'.repeat(31000)).length===30000;
    }""")
    choice(board, 'AB').press('Enter')
    box, board = save('AB')
    expect(choice(board, 'AB')).to_have_attribute('aria-pressed', 'true')
    board.get_by_role('button', name='Clear selection').tap()
    box, board = save('')
    expect(box).to_have_value('')

    # Joining two pasted letters would silently grant full credit.
    invalid = 'A\tB,CD'
    # The isolated question has no submit button after its last input.
    # Give Tab a real target so Firefox commits the change before the save.
    box.evaluate("""field => {
        const next = document.createElement('button');
        next.type = 'button';
        next.textContent = 'Continue to next question';
        field.after(next);
    }""")
    box.fill(invalid)
    box.press('Tab')
    expect(page.get_by_role('button', name='Continue to next question')).to_be_focused()
    box, board = save(invalid)
    expect(box).to_have_value(invalid)
    expect(board.get_by_role('status')).to_contain_text('Check')
    box, board = score(invalid)
    expect(box).to_have_value(invalid)
    expect(choice(board, 'AB')).to_be_disabled()
    board.get_by_role('button', name='Clear selection').press('Space')
    box, board = save('')
    choice(board, 'AB').press('Space')
    box, board = save('AB')
    tap_line(page, board, 'CD')
    box, board = save('AB,CD')
    box, board = score('AB,CD')

    # Out of attempts, the real Vue condition on the text input must lock
    # the drawing too. Neither an injected event nor a tap may queue a save.
    for pair in ('AB', 'CD', 'DE'):
        expect(choice(board, pair)).to_be_disabled()
        choice(board, pair).dispatch_event('click')
    expect(board.get_by_role('button', name='Clear selection')).to_be_disabled()
    tap_line(page, board, 'AB')
    expect(box).to_have_value('AB,CD')
    flush(page)
    box, board = restore()
    expect(choice(board, 'CD')).to_have_attribute('aria-pressed', 'true')
    expect(choice(board, 'DE')).to_be_disabled()


if __name__ == '__main__':
    cmd = [os.environ.get('PHP_BIN', 'php'), '-d', 'allow_url_fopen=0',
           str(Path(__file__).with_suffix('.php')), '--browser']
    with sync_playwright() as pw:
        engine = os.environ.get('BROWSER', 'chromium')
        browser = getattr(pw, engine).launch()
        for width in (320, 1180):
            errors = []
            page = browser.new_page(offline=True, viewport={'width': width, 'height': 740}, has_touch=True)
            page.set_default_timeout(4500)
            page.on('pageerror', lambda e: errors.append(str(e)))
            with Popen(cmd, stdin=PIPE, stdout=PIPE, text=True) as process:
                exercise(page, process)
            assert not errors and process.returncode == 0, errors
            page.close()
            print(engine, width, 'px V2 persisted autosave, retry, answer history, scores and lock passed')
        browser.close()
