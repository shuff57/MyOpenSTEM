"""No-JS segment entry with the actual filtered native question and PHP scorer."""
import json
import os
from pathlib import Path
from subprocess import check_output

from playwright.sync_api import expect, sync_playwright


def native(flag, **request):
    return json.loads(check_output(
        [os.environ.get('PHP_BIN', 'php'), '-d', 'allow_url_fopen=0',
         str(Path(__file__).with_name('figuresegments_question.php')), flag],
        input=json.dumps(request).encode()))


def exercise(browser, width, pick):
    one = pick == 'one'
    # The longest allowed unbroken axis label must fit on a narrow device.
    ylabel = 'Distance (m)' if one else 'W' * 26
    item = dict(
        type='figurepoints', labels='ZQKM', prompt='Select the matching intervals.', points=4,
        graph=dict(mode='segments', pick=pick,
                   x=dict(label='Time (min)', min=0, max=6, step=1, divisions=2),
                   y=dict(label=ylabel, min=-4, max=4, step=1, divisions=2),
                   vertices=[[0, -1], [1.5, 1], [3, 1], [6, -1]]),
        targets=[[2, 1]] if one else [[1, 1], [3, 3]], scoring='all' if one else 'segment')
    page = browser.new_page(java_script_enabled=False, offline=True, has_touch=width < 500,
                            viewport={'width': width, 'height': 720})
    requests = []
    page.on('request', lambda req: requests.append(req.url))
    for saved in (None, 'kq' if one else 'MK,qz'):
        data = native('--item', item=item, saved=saved)
        page.set_content('<meta name="viewport" content="width=device-width">'
                         '<script>document.documentElement.id="scripted"</script>'
                         '<form>' + data['html'] + '</form>')
        assert page.locator('#scripted,.fseg-board').count() == 0
        expect(page.locator('form')).to_contain_text('Time (min)')
        expect(page.locator('form')).to_contain_text(ylabel)
        expect(page.locator('form')).to_contain_text('Z (0, -1), Q (1.5, 1), K (3, 1), M (6, -1)')
        expect(page.locator('form')).to_contain_text('Choose one segment' if one else 'Separate pairs with commas.')
        field = page.get_by_role('textbox', name='Question 1 ' + ('One segment' if one else 'Selected segments'))
        expect(field).to_be_visible()
        expect(field).to_have_value(saved or '')
        page.keyboard.press('Tab')
        expect(field).to_be_focused()
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
        # The form itself supplies the learner answer. No script or graph
        # widget translates its letters before the native question reads it.
        cases = [('kq', 1), ('QK,ZQ', 0), ('Q K', 0)] if one else [
            ('MK,qz', 1), ('km', .75), ('ZQ', .25), ('km,qk', 0), ('ZQ,qz', 0)]
        for typed, fraction in cases + [('', 0)]:
            page.keyboard.press('Control+a')
            page.keyboard.press('Backspace')
            page.keyboard.type(typed)
            post = page.locator('form').evaluate('form=>Object.fromEntries(new FormData(form))')
            assert post == {'qn0': typed}
            assert native('--grade', item=item, responses=post) == {'native': fraction, 'trial': fraction}
    assert not requests
    page.close()


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for size in (320, 1180):
            for mode in ('one', 'many'):
                exercise(browser, size, mode)
            print(size, 'px, no-JS graph instructions, keyboard entry, saved value and native credit passed')
        browser.close()
