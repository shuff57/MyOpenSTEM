"""Split a legacy imported response using only the printed prompt and total."""
import json
import os
import subprocess

from playwright.sync_api import expect, sync_playwright

from stemstudio_label_handoff import engine
from stemstudio_plot_copy import ROOT, load_questions


def proposal(body):
    php = """
        require 'includes/worksheetdemands.php';
        $input=json_decode(stream_get_contents(STDIN),true,8,JSON_THROW_ON_ERROR);
        echo json_encode(stemStudioRequestPreview($input),JSON_THROW_ON_ERROR);
    """
    return json.loads(subprocess.check_output([os.environ.get('PHP_BIN', 'php'), '-r', php],
        cwd=ROOT, input=json.dumps(body), text=True))


def exercise(browser, width):
    prompts = ['(a) Find the minimum.', '(b) What is the maximum?', '(c) Calculate the range.']
    body = dict(points=2, prompt='Use the data 3, 7, 8.\n' + '\n'.join(prompts))
    result = proposal(body)
    reference = 'Private combined solution goes here'
    issue = 'Check the wording.'
    item = dict(body, worksheetImport=True, type='essay', referenceKey=reference,
                sourceWarning=issue + ' ' + result['notice'], sourcePage=4,
                responseLayout=dict(owner=0, figureBox=[], fields=[dict(kind='written', box=[])]),
                sourceCheck=dict(version=1, pageHash='c' * 64), approved=True)
    page, saves, errors = load_questions(browser, width, [item])
    calls = []
    pending = []

    def handle(route):
        request = route.request.post_data_json
        assert request == body, request
        calls.append(request)
        if len(calls) == 1:
            pending.append(route)
        elif len(calls) == 2:
            route.fulfill(json=dict(result, parts=list(reversed(result['parts']))))
        else:
            route.fulfill(json=proposal(request))

    page.route('**/stemstudio-api.php?*action=previewRequests', handle)
    card = page.locator('#studio-draft-questions > fieldset').first
    open_button = card.get_by_role('button', name='Preview separate written parts')
    group = card.get_by_role('group', name='Suggested written parts')
    apply = group.get_by_role('button', name='Use 3 written parts')
    sync = page.locator('#studio-sync')
    undo = page.locator('#studio-undo-draft')
    with page.expect_request('**/stemstudio-api.php?*action=previewRequests'):
        open_button.click()
    expect(open_button).to_be_disabled()
    edited = card.locator('[data-review-field=referenceKey]')
    edited.fill(reference + ' revised')
    expect(sync).to_have_text('Saved')
    pending.pop().fulfill(json=result)
    expect(open_button).to_be_enabled()
    expect(group).to_have_count(0)
    before = saves[-1][0]
    open_button.click()
    expect(card).to_contain_text('The suggested parts do not match')
    expect(group).to_have_count(0)
    open_button.click()
    expect(apply).to_be_focused()
    assert reference not in group.inner_text()
    assert group.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
    for prompt in prompts:
        expect(group).to_contain_text(prompt)
    group.get_by_role('button', name='Keep one response').click()
    expect(open_button).to_be_focused()
    assert saves[-1][0] == before
    open_button.click()
    apply.click()
    parts = card.locator('.studio-parts > fieldset')
    expect(parts).to_have_count(3)
    expect(parts.first.locator('[data-review-field=prompt]')).to_be_focused()
    expect(sync).to_have_text('Saved')
    changed = saves[-1][0]
    assert not changed.get('approved') and not changed.get('verified')
    assert changed['type'] == 'multipart' and changed['parts'] == result['parts']
    assert changed['sourceWarning'] == issue and changed['sourcePage'] == 4
    assert changed['points'] == 2 and changed['referenceKey'] == reference + ' revised'
    assert not set(changed).intersection(('responseLayout', 'sourceCheck', 'answerSeal'))
    assert engine(changed) == {'needsReview': True}
    native = engine(dict(changed, approved=True))
    assert native['html'].count('<textarea') == 3 and reference not in str(native)
    assert all(prompt in native['html'] for prompt in prompts)
    assert list(map(float, native['weights'])) == [.67, .67, .66], native['weights']
    reopened, _, warnings = load_questions(browser, width, [changed])
    expect(reopened.locator('.studio-parts > fieldset')).to_have_count(3)
    expect(reopened.get_by_role('button', name='Preview separate written parts')).to_have_count(0)
    assert not warnings, warnings
    reopened.close()
    undo.click()
    expect(sync).to_have_text('Saved')
    assert saves[-1][0] == before and not errors, errors
    expect(open_button).to_be_visible()
    page.close()
    print(width, 'px printed requests, stale preview, save, grading, privacy, reopen and Undo passed')


if __name__ == '__main__':
    expect.set_options(timeout=15000)
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for width in (320, 1180):
            exercise(browser, width)
        browser.close()
