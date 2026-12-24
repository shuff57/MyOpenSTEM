"""Teacher-guided transfer of written worksheet tables. Entirely offline."""
import base64
from copy import deepcopy
import json
from math import isclose
import os
from subprocess import check_output
from urllib.parse import urlsplit, parse_qs

from playwright.sync_api import expect, sync_playwright
from stemstudio_plot_copy import ROOT, load_questions


def engine(code, data):
    setup = """
    define('SIM_NAME','figuregrid');
    require_once 'tests/sim_engine.php';
    require_once 'includes/stemstudio.php';
    require_once 'includes/stemstudioauthor.php';
    require_once 'includes/stemstudioconversion.php';
    $data=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
    """
    return json.loads(check_output([os.environ.get('PHP_BIN','php'),'-r',setup+code],
                                   input=json.dumps(data).encode(),cwd=ROOT))


def fixtures():
    small = dict(type='essay', worksheetImport=True, points=2, title='Ramp speeds',
        prompt='Complete the table of speeds.\nTrial | Distance (m) | Time (s) | Speed (m/s)\n'
               'Example | 6 | 2 | 3\nA | 16 | 4 | ___\nB | 48 | ___ | 8\nC | ___ | 3 | 7',
        referenceKey='Trial | Distance (m) | Time (s) | Speed (m/s)\nB | 48 | 6 | 8\nC | 21 | 3 | 7\nA | 16 | 4 | 9',
        sourceLabel='Ramp lab · Page 2', sourcePage=2, librarySection='Motion', sourceWarning='Check the original scale.',
        diagram=dict(id='motion-graphs',alt='Position as a function of time.'),
        verified=True, answerVerified=True, answerSeal='old', answerCheck='blind',
        verification='Old check', sourceCheck={'version':1})
    # One printed example and eleven response rows force a split at 80
    # answers. Neither an example nor a given earns a point.
    lines=['Complete the practice grid.', 'Number | '+' | '.join('ABCDEFGH'),
           'Example | 1 | 2 | 3 | 4 | 5 | 6 | 7 | 8']
    lines += [str(i)+' | '+' | '.join(['___']*8) for i in range(2,13)]
    large=dict(type='essay', worksheetImport=True, points=4, title='Practice grid',
        prompt='\n'.join(lines), referenceKey='Keep the private worksheet note <b>for the teacher</b>.',
        sourceLabel='Practice · Page 3',sourcePage=3,librarySection='Patterns')
    options=dict(type='essay', worksheetImport=True, points=4, title='States and formulas',
        prompt='Complete the table at room temperature.\nSubstance | Solid or Liquid | Formula\nWater | ___ | ___\nGlucose | ___ | ___',
        referenceKey='Substance | Solid or Liquid | Formula\nGlucose | Solid | C6H12O6\nWater | Solid | H2O2')
    untitled=dict(type='essay', worksheetImport=True, points=2,
        prompt='Complete the table.\nValue | Result\n3 | A. ___\n5 | B. ___',referenceKey='B. 10; A. 6')
    # A one-point written response cannot become two native questions
    # without increasing the total. All 101 answers have independent keys.
    def keyed(rows,points):
        lines=['Complete the practice grid.', 'Number | '+' | '.join('ABCDEFGHIJ')]
        lines += [str(i)+' | '+' | '.join(['___']*10) for i in range(1,rows+1)]
        lines += [str(rows+1)+' | '+' | '.join(['___']+['0']*9)]
        return dict(type='essay', worksheetImport=True, points=points, title='Practice',
            prompt='\n'.join(lines), referenceKey=json.dumps([str(i) for i in range(1,rows*10+2)]))
    return engine("""
        $drawing=stemStudioTableDrawing($data[1]['prompt']);
        if (!$drawing) throw new RuntimeException('Missing generated table drawing.');
        $data[1]['diagram']=['source'=>$drawing['id'],'params'=>$drawing['params'],'id'=>'parallel-lines','alt'=>'Table drawing'];
        $pairs=[];
        foreach ($data as $item) $pairs[]=[$item,stemStudioTableTransfer($item)];
        echo json_encode($pairs,JSON_THROW_ON_ERROR);
    """,[small,large,options,untitled,keyed(10,1),keyed(16,16),dict(keyed(10,1),sourceTablePoints=True)])


def check_native(question):
    result = engine("""
        $draft=stemStudioNormalizeDraft(['questions'=>[$data]]);
        $review=stemStudioCheckDraft($DBH,$draft,true)[0];
        $draft['questions'][0]['approved']=true;
        $check=stemStudioCheckDraft($DBH,$draft,true,true)[0];
        echo json_encode([$review['error']??'',$check],JSON_THROW_ON_ERROR);
    """,question)
    assert 'approve' in result[0], result[0]
    return result[1]


def check_points(questions, expected, counts):
    assert [q['points'] for q in questions]==expected
    results=engine("""
        require_once 'includes/stemstudiotrial.php';
        $draft=stemStudioNormalizeDraft(['questions'=>$data]);
        $out=[];
        foreach ($draft['questions'] as $item) {
            if ($item['approved'] || $item['verified']) throw new RuntimeException('Approval leaked.');
            $responses=[];
            foreach (stemStudioTableAnswerCells($item) as $i=>$cell) $responses['qn'.(1000+$i)]=$cell['answer'];
            $full=stemStudioTrial($DBH,$item,$responses,true)['parts'];
            unset($responses['qn1000']);
            $partial=stemStudioTrial($DBH,$item,$responses,true)['parts'];
            $item['approved']=true;
            $compiled=stemStudioCheckDraft($DBH,['questions'=>[$item]],true,true)[0];
            $out[]=[$compiled['points'],$compiled['scoredParts'],$full,$partial];
        }
        echo json_encode($out,JSON_THROW_ON_ERROR);
    """,questions)
    assert len(results)==len(counts)==len(expected)
    for (points,n,full,partial),target,count in zip(results,expected,counts):
        assert points==target and n==len(full)==len(partial)==count
        assert all(cell['credit']==1 and isclose(cell['points'],target/count) for cell in full)
        assert [cell['credit'] for cell in partial]==[0]+[1]*(count-1)
        assert isclose(sum(cell['credit']*cell['points'] for cell in partial),target*(count-1)/count)


def local_page(browser, width, questions, reply):
    page,saves,errors=load_questions(browser,width,questions)
    page.set_default_timeout(20000)
    calls=[]
    def transfer(route):
        req=route.request
        action=parse_qs(urlsplit(req.url).query)['action'][0]
        if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
        if action!='tableTransfer':
            return route.fallback()
        calls.append(req.post_data_json)
        if callable(reply):
            return reply(route)
        return route.fulfill(json=reply)
    page.route('**/course/stemstudio-api.php*',transfer)
    return page,saves,errors,calls


def control(root, name):
    return root.get_by_role('button',name=name,exact=True)


def expect_fits(dialog):
    assert dialog.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
    assert dialog.evaluate('''el=>Array.from(el.querySelectorAll('input,textarea,select,button')).every(field=>{
        const bounds=field.getBoundingClientRect(), rect=el.getBoundingClientRect();
        return bounds.left>=rect.left-1 && bounds.right<=rect.right+1;
    })''')


def apply_small(browser,width,pair):
    source,reply=pair
    other=dict(type='number',title='Unrelated score',points=11,prompt='Six squared',number='36')
    questions=[other,source]
    page,saves,errors,calls=local_page(browser,width,questions,reply)
    card=page.locator('#studio-draft-questions > fieldset').last
    open_button=control(card,'Create answer cells')
    dialog=page.get_by_role('dialog',name='Create answer cells')
    undo=page.locator('#studio-undo-draft')
    sync=page.locator('#studio-sync')
    original=dialog.get_by_label('Original key (teacher only)',exact=True)
    first=dialog.get_by_label('Row 2, Column 4 · Speed (m/s)',exact=True)
    second=dialog.get_by_label('Row 3, Column 3 · Time (s)',exact=True)
    third=dialog.get_by_label('Row 4, Column 2 · Distance (m)',exact=True)
    apply=control(dialog,'Apply to draft')
    jump=control(dialog,'Next empty')
    open_button.press('Enter')
    expect(dialog).to_be_visible()
    expect(dialog.get_by_role('heading').first).to_be_focused()
    expect(original).to_have_value(source['referenceKey'])
    assert original.evaluate('el=>el.readOnly')
    expect(dialog).to_contain_text('Total stays at 2 points')
    control(dialog,'1 point per cell').click()
    expect(dialog).to_contain_text('from 2 points to 3 points')
    expect(dialog).to_contain_text('Worksheet row 1 · Example')
    expect(dialog).to_contain_text('Trial = B')
    expect(first).to_have_value('9')
    expect(second).to_have_value('6')
    expect(third).to_have_value('21')
    expect_fits(dialog)
    control(dialog,'Keep 2 points').press('Enter')
    expect(dialog.get_by_label('Total points')).to_have_value('2')
    expect(dialog).to_contain_text('Total stays at 2 points')
    first.fill('5')
    page.keyboard.press('Escape')
    expect(dialog).to_have_count(0)
    expect(open_button).to_be_focused()
    expect(card.get_by_text('Old check',exact=True)).to_be_visible()
    expect(card.get_by_label('Teacher reference only',exact=True)).to_have_value(source['referenceKey'])
    expect(undo).to_be_disabled()
    assert not saves and calls==[{'item':source}]

    open_button.click()
    expect(first).to_have_value('9')
    expect(dialog.get_by_label('Total points')).to_have_value('2')
    control(dialog,'1 point per cell').click()
    expect(dialog.get_by_label('Total points')).to_have_value('3')
    first.fill('?')
    apply.click()
    expect(first).to_be_focused()
    expect(dialog.get_by_role('alert')).to_contain_text('120')
    first.fill('4')
    second.fill('')
    jump.press('Enter')
    expect(second).to_be_focused()
    second.fill('6')
    expect(jump).to_be_disabled()
    expect(undo).to_be_disabled()
    apply.press('Enter')
    expect(dialog).to_have_count(0)
    expect(sync).to_have_text('Saved')
    assert len(saves)==1 and len(calls)==2
    kept,table=saves[-1]
    assert kept==other and table['type']=='table' and table['points']==3
    assert table['table']['rows'][2][3]['answer']=='4'
    assert table['table']['rows'][3][2]['answer']=='6'
    assert table['table']['rows'][4][1]['answer']=='21'
    for key in ['sourcePage','sourceLabel','title','librarySection','referenceKey','diagram']:
        assert table[key]==source[key],key
    assert not any(table.get(k) for k in ['answerCheck','answerVerified','verified','approved','sourceCheck','answerSeal','verification'])
    expect(card.get_by_label('I checked the source, response type and answer')).not_to_be_checked()
    expect(card.get_by_label('Teacher reference only',exact=True)).to_have_value(source['referenceKey'])
    if width==1180:
        native=check_native(table)
        assert 'error' not in native and native['scoredParts']==3,native
        assert 'motion-graphs.png' in native['html'] and 'A | 16 | 4 | 9' not in native['html']
    undo.click()
    expect(sync).to_have_text('Saved')
    assert saves[-1]==questions
    page.locator('#studio-redo-draft').click()
    expect(sync).to_have_text('Saved')
    assert saves[-1]==[other,table]
    questions[:]=deepcopy(saves[-1])
    page.reload(timeout=30000)
    expect(card.get_by_label('Answer, row 2, column 4',exact=True)).to_have_value('4')
    expect(open_button).to_have_count(0)
    assert not errors,errors
    page.close()
    print(width,'px · review, correction, cancel, held approval, grading, autosave, undo and reload passed')


def attach(page,card,name):
    # A one-pixel local file exercises weak source links without an upload.
    pixel=base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=')
    card.get_by_label('Title',exact=True).focus()
    page.locator('#studio-compare-file').set_input_files(dict(name=name,mimeType='image/png',buffer=pixel))


def apply_split(browser,width,pair):
    source,reply=pair
    other=dict(type='essay',title='Unrelated response',points=6,prompt='Describe a change.',
               worksheetImport=True,sourceLabel='Other · Page 1',sourcePage=1)
    questions=[source,other]
    page,saves,errors,calls=local_page(browser,width,questions,reply)
    cards=page.locator('#studio-draft-questions > fieldset')
    sync=page.locator('#studio-sync')
    dialog=page.get_by_role('dialog',name='Create answer cells')
    attach(page,cards.first,'grid.png')
    attach(page,cards.last,'other.png')
    link=page.locator('#studio-original a')
    expect(link).to_have_attribute('download','other.png')
    # Give the source panel its final height before tapping a control below
    # it. Focusing this card switches the image being decoded on phones.
    cards.first.get_by_label('Title',exact=True).focus()
    expect(link).to_have_attribute('download','grid.png')
    expect(page.locator('#studio-original img')).to_have_js_property('complete',True)
    control(cards.first,'Create answer cells').click()
    expect(dialog).to_contain_text('2 table questions')
    expect(dialog).to_contain_text('Total stays at 4 points')
    control(dialog,'1 point per cell').click()
    expect(dialog).to_contain_text('from 4 points to 88 points')
    expect(dialog).to_contain_text('replace the table image')
    expect(dialog.locator('input:not([type="number"])')).to_have_count(88)
    expect(dialog.get_by_role('status')).to_contain_text('88 empty')
    expect(dialog.locator('b')).to_have_count(0)
    expect_fits(dialog)
    control(dialog,'Keep 4 points').click()
    expect(dialog).to_contain_text('Rows 2–11 · 80 cells · 3 points')
    expect(dialog).to_contain_text('Row 12 · 8 cells · 1 point')
    control(dialog,'1 point per cell').click()
    expect(dialog.get_by_role('status')).to_contain_text('88 points')
    last=dialog.get_by_label('Row 12, Column 9 · H',exact=True)
    last.fill('0')
    control(dialog,'Next empty').click()
    expect(dialog.get_by_label('Row 2, Column 2 · A',exact=True)).to_be_focused()
    page.keyboard.type('1')
    expect(dialog.get_by_role('status')).to_contain_text('86 empty')
    control(dialog,'Apply to draft').click()
    expect(cards).to_have_count(3)
    expect(cards.first.get_by_label('Answer, row 2, column 3', exact=True)).to_be_focused()
    expect(sync).to_have_text('Saved')
    first,second,unchanged=saves[-1]
    assert unchanged==other and len(calls)==1
    assert first['points']==80 and second['points']==8
    assert first['table']['rows'][2][1]['answer']=='1'
    assert second['table']['rows'][2][8]['answer']=='0'
    for i,q in enumerate((first,second)):
        assert q['title']==reply['blocks'][i]['title'] and 'diagram' not in q
        for key in ('sourceLabel','sourcePage','librarySection','referenceKey'):
            assert q[key]==source[key]
        assert not q.get('approved') and not q.get('verified')
        for card,name in [(cards.last,'other.png'),(cards.nth(i),'grid.png')]:
            card.get_by_label('Title',exact=True).focus()
            expect(link).to_have_attribute('download',name)
    if width==1180:
        assert 'error' in check_native(second)
    page.locator('#studio-undo-draft').click()
    expect(cards).to_have_count(2)
    expect(sync).to_have_text('Saved')
    assert saves[-1]==questions and not errors,errors
    page.close()
    print(width,'px · split range, missing keys, source links, point totals and restoration passed')


def adjust_points(browser,width,pair):
    source,reply=pair
    page,saves,errors,calls=local_page(browser,width,[source],reply)
    dialog=page.get_by_role('dialog',name='Create answer cells')
    sync=page.locator('#studio-sync')
    points=dialog.get_by_role('spinbutton',name='Total points')
    apply=control(dialog,'Apply to draft')
    control(page,'Create answer cells').click()
    expect(dialog).to_contain_text('from 1 point to 101 points')
    expect(dialog).to_contain_text('Each of the 2 new questions needs at least 1 whole point')
    expect(dialog).to_contain_text('the minimum total is 2 points')
    expect(control(dialog,'Keep 1 point')).to_have_count(0)
    expect(points).to_have_value('101')
    expect_fits(dialog)
    for value in ('1','2.5','19997',''):
        points.fill(value)
        expect(points).to_have_attribute('aria-invalid','true')
        apply.click()
        expect(points).to_be_focused()
        expect(dialog.get_by_role('alert')).to_contain_text('whole number from 2 to 19996')
        expect(dialog.get_by_role('status')).to_contain_text('Check total points')
        assert not saves
    control(dialog,'Use minimum · 2 points').press('Enter')
    expect(points).to_have_attribute('aria-invalid','false')
    expect(dialog).to_contain_text('Rows 1–8 · 80 cells · 1 point')
    expect(dialog).to_contain_text('Rows 9–11 · 21 cells · 1 point')
    points.fill('19996')
    expect(dialog).to_contain_text('Rows 1–8 · 80 cells · 9998 points')
    expect(dialog).to_contain_text('Rows 9–11 · 21 cells · 9998 points')
    points.fill('15000')
    expect(dialog).to_contain_text('Rows 9–11 · 21 cells · 5002 points')
    points.fill('8')
    expect(dialog).to_contain_text('Total changes from 1 point to 8 points')
    expect(dialog.get_by_role('heading',level=3).first).to_contain_text('6 points')
    expect(dialog.get_by_role('heading',level=3).last).to_contain_text('2 points')
    expect(dialog.get_by_role('status')).to_contain_text('8 points · 101 filled')
    expect_fits(dialog)
    apply.click()
    expect(sync).to_have_text('Saved')
    assert saves[-1][0]['referenceKey']==saves[-1][1]['referenceKey']==source['referenceKey']
    check_points(saves[-1],[6,2],[80,21])
    page.locator('#studio-undo-draft').click()
    expect(sync).to_have_text('Saved')
    assert saves[-1]==[source]
    control(page,'Create answer cells').click()
    expect(points).to_have_value('101')
    control(dialog,'Use minimum · 2 points').click()
    apply.click()
    expect(sync).to_have_text('Saved')
    check_points(saves[-1],[1,1],[80,21])
    assert len(calls)==2 and len(saves)==3 and not errors,errors
    page.close()
    print(width,'px · 101-cell total, minimum, bounds, whole shares, undo and native partial credit passed')


def keep_split(browser,pair):
    source,reply=pair
    page,saves,errors,calls=local_page(browser,320,[source],reply)
    dialog=page.get_by_role('dialog',name='Create answer cells')
    control(page,'Create answer cells').click()
    expect(dialog.get_by_label('Total points')).to_have_value('16')
    # Two groups tie over the remaining 15 points. The earlier rows receive
    # the extra point and the one-cell tail still has a valid question.
    expect(dialog).to_contain_text('Total stays at 16 points')
    expect(dialog).to_contain_text('Rows 1–8 · 80 cells · 8 points')
    expect(dialog).to_contain_text('Rows 9–16 · 80 cells · 7 points')
    expect(dialog).to_contain_text('Row 17 · 1 cell · 1 point')
    expect_fits(dialog)
    control(dialog,'Apply to draft').press('Enter')
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    check_points(saves[-1],[8,7,1],[80,80,1])
    assert len(calls)==len(saves)==1 and not errors,errors
    page.close()
    print('Preserved total across three questions, tied shares and a single-cell tail passed')


def minimum_split(browser,pair):
    source,reply=pair
    page,saves,errors,calls=local_page(browser,320,[source],reply)
    dialog=page.get_by_role('dialog',name='Create answer cells')
    control(page,'Create answer cells').click()
    expect(dialog.get_by_label('Total points')).to_have_value('2')
    expect(dialog).to_contain_text('Total changes from 1 point to 2 points')
    expect(dialog).to_contain_text('the minimum total is 2 points')
    expect(dialog).to_contain_text('Rows 1–8 · 80 cells · 1 point')
    expect(dialog).to_contain_text('Rows 9–11 · 21 cells · 1 point')
    control(dialog,'Apply to draft').click()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    check_points(saves[-1],[1,1],[80,21])
    assert len(calls)==len(saves)==1 and not errors,errors
    page.close()
    print('An explicit total below the native minimum now starts at one point per question')


def choice_checks(browser,pair):
    source,proposal=pair
    reply=deepcopy(proposal)
    rows=reply['blocks'][0]['table']['rows']
    # Include possible aliases from the draft's extended table metadata.
    # Any edits to the selected answer must invalidate its previous aliases.
    rows[1][2]['accept']=['H₂O₂']
    rows[2][2]['accept']=['C₆H₁₂O₆']
    page,saves,errors,calls=local_page(browser,320,[source],reply)
    dialog=page.get_by_role('dialog',name='Create answer cells')
    control(page,'Create answer cells').click()
    expect(dialog.locator('select')).to_have_count(2)
    expect(dialog).to_contain_text('Total stays at 4 points')
    expect_fits(dialog)
    state=dialog.get_by_label('Row 1, Column 2 · Solid or Liquid',exact=True)
    formula=dialog.get_by_label('Row 1, Column 3 · Formula',exact=True)
    expect(state).to_have_value('Solid')
    state.select_option('')
    expect(dialog.get_by_role('status')).to_contain_text('1 empty')
    state.select_option('Liquid')
    expect(formula).to_have_value('H2O2')
    expect(dialog).to_contain_text('Also accepted · H₂O₂')
    formula.fill('H2O')
    expect(dialog).to_contain_text('removes the previous alternate')
    control(dialog,'Apply to draft').click()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    table=saves[-1][0]
    changed=table['table']['rows'][1]
    assert changed[1]=={'answer':'Liquid','options':['Solid','Liquid']}
    assert changed[2]=={'answer':'H2O'}
    assert table['table']['rows'][2]==rows[2]
    assert table['referenceKey']==source['referenceKey']
    assert len(calls)==1 and not errors,errors
    assert 'error' not in check_native(table)
    page.close()
    print('Dropdown choices, stale alternative removal and private key retention passed')


def labeled_cells(browser,pair):
    source,reply=pair
    source=dict(source,points=7)
    reply=dict(reply,sourcePoints=source['points'])
    page,saves,errors,calls=local_page(browser,320,[source],reply)
    dialog=page.get_by_role('dialog',name='Create answer cells')
    control(page,'Create answer cells').click()
    expect(dialog.get_by_label('Row 1, Column 2 · Result · A.',exact=True)).to_have_value('6')
    expect(dialog.get_by_label('Row 2, Column 2 · Result · B.',exact=True)).to_have_value('10')
    control(dialog,'Keep 7 points').click()
    control(dialog,'Apply to draft').click()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    table=saves[-1][0]
    assert 'title' not in table and table['referenceKey']==source['referenceKey']
    assert table['table']['rows'][1][1]=={'label':'A.','answer':'6'}
    assert table['table']['rows'][2][1]=={'label':'B.','answer':'10'}
    check_points([table],[7],[2])
    assert len(calls)==1 and not errors,errors
    page.close()
    print('Untitled worksheet and reordered printed answer labels passed')


def guard_checks(browser,pair):
    source,reply=pair
    source=dict(source,verified=False,answerVerified=False)
    held=[]
    mode='pending'
    def handle(route):
        if mode=='pending':
            held.append(route)
        elif mode=='invalid':
            broken=deepcopy(reply)
            broken['blocks'][0]['points']+=1
            route.fulfill(json=broken)
        elif mode=='weight':
            broken=deepcopy(reply)
            broken['blocks'][0]['table']['rows'][2][3]['weight']=2
            route.fulfill(json=broken)
        elif mode=='conflict':
            broken=deepcopy(reply)
            # Even a correct answer would be misleading with an extra
            # accepted key on a dropdown scored strictly by selection.
            broken['blocks'][0]['table']['rows'][2][3]={
                'answer':'4','options':['3','4'],'accept':['3']}
            route.fulfill(json=broken)
        elif mode=='error':
            route.fulfill(status=422,json={'error':'Keep the written response. Check the printed headers.'})
        elif mode=='changed_points':
            route.fulfill(json=dict(reply,sourcePoints=9))
        else:
            route.fulfill(json=reply)

    ignored=[dict(source,**update) for update in [
        {'worksheetImport':False},{'approved':True},{'qid':20},{'rubric':'Preserve the reasoning.'},
        {'parts':[{'type':'essay','prompt':'Part'}]},{'variants':'1,2'},{'figure':'wave'},
        {'hintNotes':'Keep this hint.'},{'tolerance':'0.02'},{'sigfigs':'2'},{'tableCells':['6','7']},
        {'prompt':'This is a written response.'},{'prompt':'Given | Evidence\nA | B'}]]
    page,saves,errors,calls=local_page(browser,1180,[source,*ignored],handle)
    cards=page.locator('#studio-draft-questions > fieldset')
    open_button=control(page,'Create answer cells')
    dialog=page.get_by_role('dialog',name='Create answer cells')
    message=page.locator('#studio-message')
    expect(open_button).to_have_count(1)
    approval=cards.first.get_by_label('I checked the source, response type and answer')
    approval.check()
    expect(open_button).to_have_count(0)
    approval.uncheck()
    expect(open_button).to_have_count(1)
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    before=len(saves)

    # Closing while the local parser is still working discards the reply.
    with page.expect_request(lambda req:'action=tableTransfer' in req.url):
        open_button.click()
    expect(dialog.get_by_role('status')).to_contain_text('Reading')
    control(dialog,'Cancel').click()
    expect(dialog).to_have_count(0)
    held.pop().fulfill(json=reply)
    for mode in ('invalid','conflict','weight'):
        open_button.click()
        expect(dialog.get_by_role('alert')).to_contain_text('could not be matched')
        expect(control(dialog,'Apply to draft')).to_have_count(0)
        control(dialog,'Cancel').click()
    mode='changed_points'
    open_button.click()
    expect(dialog.get_by_role('alert')).to_contain_text('original points changed')
    expect(control(dialog,'Apply to draft')).to_have_count(0)
    control(dialog,'Cancel').click()
    mode='error'
    open_button.click()
    expect(dialog.get_by_role('alert')).to_contain_text('Check the printed headers')
    control(dialog,'Cancel').click()
    assert len(saves)==before and len(calls)==6

    # Simulate another local edit during parsing and again after review.
    mode='pending'
    with page.expect_request(lambda req:'action=tableTransfer' in req.url):
        open_button.click()
    change="""(input,value)=>{input.value=value;input.dispatchEvent(new Event('input',{bubbles:true}))}"""
    title=cards.first.get_by_label('Title',exact=True)
    title.evaluate(change,'Edited while loading')
    held.pop().fulfill(json=reply)
    expect(message).to_contain_text('question changed')
    expect(dialog).to_have_count(0)
    mode='ready'
    open_button.click()
    expect(control(dialog,'Apply to draft')).to_be_enabled()
    title.evaluate(change,'Latest change')
    control(dialog,'Apply to draft').click()
    expect(dialog).to_have_count(0)
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert saves[-1][0]['type']=='essay' and saves[-1][0]['title']=='Latest change'
    assert not errors,errors
    page.close()
    print('Eligibility, cancel during parsing, malformed data, endpoint error and stale question guards passed')


def capacity_check(browser,pair):
    source,reply=pair
    questions=[source]+[dict(type='essay',title='Short response',prompt='Explain your work.',points=2) for _ in range(99)]
    page,saves,errors,calls=local_page(browser,1180,questions,reply)
    control(page,'Create answer cells').click()
    expect(page.locator('#studio-message')).to_contain_text('100-question draft limit')
    expect(page.locator('#studio-draft-questions > fieldset')).to_have_count(100)
    expect(page.locator('#studio-undo-draft')).to_be_disabled()
    assert not saves and not errors and len(calls)==1,errors
    page.close()
    print('Draft capacity guard passed')


def exercise(small,large,options,untitled,hundred,tied,minimum):
    expect.set_options(timeout=15000)
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            apply_small(browser,width,small)
            apply_split(browser,width,large)
            adjust_points(browser,width,hundred)
        keep_split(browser,tied)
        minimum_split(browser,minimum)
        choice_checks(browser,options)
        labeled_cells(browser,untitled)
        guard_checks(browser,small)
        capacity_check(browser,large)
        browser.close()


if __name__=='__main__':
    exercise(*fixtures())
