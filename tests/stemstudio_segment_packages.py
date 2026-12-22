"""Verify native one/many graph packages survive two verSHion round trips."""
from subprocess import check_output
import json
import os

from playwright.sync_api import sync_playwright
from stemstudio_starter_packages import ROOT, local_page, printable, round_trip


def run(browser):
    page = local_page(browser, {})
    sheet = json.loads(check_output([os.environ.get('PHP_BIN', 'php'), 'tests/stemstudio_paper_segments.php',
                                     '--sheet-json'], cwd=ROOT))
    before = printable(page, sheet)
    assert len(before)==2 and len(sheet['figures'])==1
    opened = sheet
    for generation in (1, 2):
        packed, opened, size = round_trip(page, opened)
        after = printable(page, opened)
        assert len(packed)==2 and list(opened['figures'])==list(sheet['figures'])
        for i, (src, record, q, initial, reopened) in enumerate(zip(
                sheet['questions'], packed, opened['questions'], before, after, strict=True)):
            key = ('WQ,TY','QT')[i]
            assert src['key']==q['key']==key
            assert src['points']==q['points']==record['points']==(5,2)[i]
            assert 'PRIVATE' not in json.dumps(record)
            assert key not in json.dumps(record['stem'])
            assert initial['images']==reopened['images'] and len(initial['images'])==1
            assert initial['images'][0]['ink']>5
            for output in (initial,reopened):
                assert output['overflow']<=1 and not output['failed'] and not output['live']
                text=output['text']
                assert text.count('__________')==1 and key not in text
                assert 'W (0, 0), Q (1, 2), T (2, 2), Y (3, 4)' in text
                assert ('Choose all matching segments','Choose one segment')[i] in text
                assert ('Separate pairs with commas' in text)==(i==0)
        print('Reopened version',generation,size,'bytes, two prompts with distinct keys and one shared drawing')
    page.close()


if __name__=='__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER','chromium')).launch()
        run(browser)
        browser.close()
