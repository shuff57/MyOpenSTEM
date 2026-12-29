"""Exercise the real authenticated API on a disposable loopback installation.

Pass --port, --course and --assessment. Set STUDIO_TEST_TEACHER and
STUDIO_TEST_PASSWORD for a synthetic teacher. Run again with --no-figures
when the figure package is absent or mismatched. Never configure a provider.
"""
import argparse
import base64
import os

from playwright.sync_api import expect, sync_playwright

REQUEST = """async ([action, body]) => {
    const {api,token}=document.querySelector('#stem-studio').dataset;
    const headers={'X-STEM-STUDIO':token,'Content-Type':'application/json',Accept:'application/json'};
    if (window.CSRFP?._getAuthKey) headers['csrfp-token']=window.CSRFP._getAuthKey();
    const res=await fetch(api+'&action='+action,{method:'POST',headers,body:JSON.stringify(body)});
    return [res.status,await res.json()];
}"""


def exercise_api(browser, args):
    origin = f'http://127.0.0.1:{args.port}'
    context = browser.new_context(service_workers='block')
    context.route('**/*', lambda r: r.continue_() if r.request.url.startswith(origin + '/') else r.abort())
    page = context.new_page()
    page.set_default_timeout(15000)
    page.goto(origin + '/index.php')
    page.fill('input[name=username]', os.environ['STUDIO_TEST_TEACHER'])
    page.fill('input[name=password]', os.environ['STUDIO_TEST_PASSWORD'])
    page.locator('form').first.evaluate('form=>form.submit()')
    page.wait_for_selector('input[name=password]', state='detached')
    with page.expect_response(lambda r: 'action=load' in r.url and r.ok):
        page.goto(f'{origin}/course/stemstudio.php?cid={args.course}&aid={args.assessment}')
    studio = page.locator('#stem-studio')
    expect(studio).to_have_attribute('data-engine', '0' if args.no_figures else '1')
    contract = studio.get_attribute('data-figure-contract')
    assert contract and len(contract) == 64

    def rejected(action, request, phrase):
        code, result = page.evaluate(REQUEST, [action, request])
        assert code == 422 and phrase in result.get('error', ''), (action, code, result.get('error'))
        assert 'png' not in result and 'id' not in result

    base = dict(id='bar-chart', params={})
    for preview in (True, False):
        for fields in ({}, {'contract': None}, {'contract': 'stale'}):
            rejected('renderFigure', dict(base, preview=preview, **fields), 'Reload Studio')
    rejected('renderFigure', dict(base, contract=contract, params={'not_a_setting': True}), 'not_a_setting')
    if args.no_figures:
        expect(page.locator('#studio-worksheet-source button[type=submit]')).to_be_disabled()
        rejected('renderFigure', dict(base, contract=contract, preview=True), 'must match')
        # Empty requests have no worksheet or crop and cannot reach a model.
        for action in ('convertWorksheet', 'redrawCrop'):
            rejected(action, {}, 'worksheet and figure runtimes')
    else:
        code, result = page.evaluate(REQUEST, ['renderFigure', dict(base, contract=contract, preview=True)])
        assert code == 200 and base64.b64decode(result['png']).startswith(b'\x89PNG\r\n\x1a\n')
        assert 'id' not in result
    context.close()
    print('Authenticated contract, unknown setting and runtime checks passed',
          '(disabled)' if args.no_figures else '(enabled)')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    for option in ('port', 'course', 'assessment'):
        parser.add_argument('--' + option, type=int, required=True)
    parser.add_argument('--no-figures', action='store_true')
    args = parser.parse_args()
    with sync_playwright() as playwright:
        browser = playwright.chromium.launch()
        try:
            exercise_api(browser, args)
        finally:
            browser.close()
