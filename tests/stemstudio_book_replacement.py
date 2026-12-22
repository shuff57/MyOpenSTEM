"""Replace textbook art in the real picker and check the native scoring contract offline."""
import json
import os
from subprocess import check_output

from playwright.sync_api import expect, sync_playwright
from stemstudio_book_safety import Editor
from stemstudio_reference_reading import originals
from stemstudio_vector_safety import ROOT, button


def native(item):
    # These are the printed and edited measurements of the hydrate starter.
    # Check must reject stale keys even though a private trial is available.
    php = """
    define('SIM_NAME','figuregrid');
    require 'tests/sim_engine.php';
    require_once 'includes/stemstudio.php';
    require_once 'includes/stemstudioworksheet.php';
    require_once 'includes/stemstudiotrial.php';
    $item=stemStudioNormalizeDraft(['questions'=>[json_decode(stream_get_contents(STDIN),true)]])['questions'][0];
    $check=stemStudioCheckDraft($DBH,['questions'=>[$item]],true)[0];
    $out=['error'=>$check['error']??null];
    foreach (['printed'=>['7.92','31.9'],'changed'=>['8.225','32.7']] as $name=>$values) {
        $result=stemStudioTrial($DBH,$item,['qn1000'=>$values[0],'qn1001'=>$values[1]],true);
        $out[$name]=array_column(array_slice($result['parts'],0,2),'credit');
    }
    echo json_encode($out,JSON_THROW_ON_ERROR);
    """
    return json.loads(check_output([os.environ.get('PHP_BIN','php'),'-r',php],
                                   input=json.dumps(item).encode(), cwd=ROOT))


def pick(editor, slug, insert=False):
    name = 'Insert figure' if insert else 'Replace figure'
    button(editor.cards.first, name).click()
    picker = editor.page.locator('#studio-picker')
    picker.get_by_label('Search figures and settings').fill('chem11 ' + slug.replace('-', ' '))
    match = picker.locator('#studio-results button').filter(
        has=editor.page.locator('img[src*="book-chem-11-'+slug+'"]'))
    expect(match).to_have_count(1, timeout=20000)
    match.click()
    button(picker, name).click()


def replacement(browser, width):
    original = originals()[1]
    editor = Editor(browser, [original], width)
    editor.open(0)
    editor.change_mass()
    editor.apply.click()
    changed = editor.saved(1)[0]
    assert [p['number'] for p in changed['parts'][:2]] == ['8.225', '32.7']
    pick(editor, 'definition-measurement')
    editor.ready()
    expect(editor.diff).to_have_text(['8.225 → 7.92', '32.7 → 31.9'])
    expect(editor.update).not_to_be_checked()
    expect(editor.description).to_have_value(original['diagram']['alt'])
    button(editor.dialog, 'Cancel').click()
    assert editor.saved(1)[0] == changed

    # Keeping existing answers holds the card. Rolling back returns diagram
    # and the full set of answers to the same version.
    pick(editor, 'definition-measurement')
    editor.ready()
    editor.review.check()
    editor.apply.click()
    held = editor.saved(2)[0]
    assert held['diagram']['bookReview'] and held['parts'] == changed['parts']
    assert native(held)['error']
    editor.undo.click()
    assert editor.saved(3)[0] == changed
    pick(editor, 'definition-measurement')
    editor.ready()
    editor.update.check()
    editor.review.check()
    editor.apply.click()
    restored = editor.saved(4)[0]
    assert restored['diagram'] == original['diagram'] and restored['parts'] == original['parts']
    scores = native(restored)
    assert scores['error'] is None and scores['printed'] == [1, 1] and scores['changed'] == [0, 0], scores
    assert len(editor.uploads) == 1

    # A different activity cannot inherit clearance, even via a delete.
    pick(editor, 'density-by-displacement')
    other = editor.saved(5)[0]
    assert other['diagram']['bookReview'] and other['parts'] == original['parts']
    assert native(other)['error']
    button(editor.cards.first, 'Remove figure').click()
    removed = editor.saved(6)[0]
    assert removed['removedBookFigure'] and 'diagram' not in removed
    assert 'without it' in native(removed)['error']
    editor.page.close()

    editor = Editor(browser, [removed], width)
    check = button(editor.cards.first,'Students can answer without this figure')
    expect(check).to_be_visible()
    pick(editor, 'definition-measurement', insert=True)
    attached = editor.saved(1)[0]
    assert 'removedBookFigure' not in attached and attached['diagram']['bookReview']
    assert native(attached)['error']
    button(editor.cards.first,'I checked this figure and its answers').click()
    assert native(editor.saved(2)[0]) == scores
    assert not editor.errors
    editor.page.close()


if __name__ == '__main__':
    with sync_playwright() as pw:
        engine = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for size in (320, 1180):
            replacement(engine, size)
            print(size, 'textbook reset, replacement, removal and native scoring passed')
        engine.close()
