"""Use one offline PDF drawing for three different activities in a disposable class.

Pass --editor "Worksheet images.html" (or set WORKSHEET_EDITOR) with the
disposable classroom arguments used by stemstudio_player.py. No existing
account, uploaded document or prepared activity is needed. Use --grouped
or QA_GROUPED=1 to assign one homework file instead of three activities.
"""
import argparse
import base64
from hashlib import sha256
from io import BytesIO
import json
from math import atan2, degrees
import os
from pathlib import Path
import re

from PIL import Image, ImageChops
from playwright.sync_api import Error as PlaywrightError, expect, sync_playwright

from stemstudio_player import classroom, login
from stemstudio_vector_classroom import CASES, COLOR, assert_ink, glyph, pixels, same_image
from stemstudio_vector_pages import CROP, PREVIEW, pdf_page


TITLE = 'A side and its opposite vertex'
PROMPT = 'Mark the vertex opposite the highlighted side.'
ALT = 'Triangle PBC with side PB highlighted.'
PRIVATE_NAME = 'teacher-only-v1-source.pdf'
# With a 4x page and CROP origin (200,320), C is at (1016,780) or
# (63.5%,81.25%). Test an exact area and a wider, lower-credit area.
ZONES = [dict(x=64,y=81,rx=4,ry=6,credit=100),
         dict(x=64,y=81,rx=10,ry=12,credit=40)]
PRIVATE = re.compile(r'OUTSIDE-(?:TOP|BOTTOM)|teacher-only-v1|pdfDrawing|vectorDrawing|'
                     r'worksheet-image-draft|"(?:zones|originalCrop|paths|layers|stamp|blankanswer|blankalt1)"|'
                     r'figuretarget(?:score|partial|key)|#bd2354|\[64,81,(?:4,6,100|10,12,40)',re.I)
ANSWER = re.compile(r'64% across, 81% down',re.I)


def button(scope, label):
    return scope.get_by_role('button',name=label,exact=True)


def download(page, control):
    with page.expect_download() as transfer:
        control.click()
    return transfer.value.path().read_bytes()


LABEL_PROMPT = 'Name each indicated side of the right triangle.'
LABEL_ALT = 'Triangle PBC with the left pin on side PB and the other on PC.'
ANGLE_PROMPT = 'Measure angle PCB to the nearest degree.'
ANGLE_ALT = 'At C, ray CB extends left and ray CP rises to the left.'
# The two independent sides of V1 have lengths 146 and 192 PDF points.
ANGLE = round(degrees(atan2(146,192)))


def add_exercises(page):
    dialog=page.locator('dialog[open]')
    button(page,'Label this diagram…').click()
    dialog.get_by_text('Paste a list of names', exact=True).click()
    dialog.get_by_label('Names to place').fill('Leg\nHypotenuse')
    button(dialog,'Use these names').click()
    for i,(x,y,points) in enumerate([(15.5,61,.5),(49,63,1.5)]):
        if i:
            button(dialog,'Next').click()
        dialog.get_by_label('Left (%)').fill(str(x))
        dialog.get_by_label('Top (%)').fill(str(y))
        dialog.get_by_label('Points for this label').fill(str(points))
        if not i:
            dialog.get_by_text('Alternatives and printed marker',exact=True).click()
            dialog.get_by_label('Also accept 1').fill('Cathetus')
    dialog.get_by_label('Question for students').fill(LABEL_PROMPT)
    dialog.get_by_label('Image description for students').fill(LABEL_ALT)
    dialog.get_by_label('I checked each pin').check()
    button(dialog,'Save label exercise').click()
    expect(dialog).to_have_count(0)

    button(page,'Measure an angle…').click()
    dialog.get_by_label('New student prompt').fill(ANGLE_PROMPT)
    dialog.get_by_label('Student image description').fill(ANGLE_ALT)
    dialog.get_by_label('Correct angle in degrees').fill(str(ANGLE))
    dialog.get_by_label('Full-credit tolerance in degrees').fill('1')
    dialog.get_by_label('I checked that the angle').check()
    button(dialog,'Save measurement').click()
    expect(dialog).to_have_count(0)
    button(page,'Edit protractor and credit…').click()
    dialog.get_by_label('Give partial credit for close answers').check()
    dialog.get_by_label('Near-credit tolerance').fill('4')
    dialog.get_by_label('Near credit percent').fill('50')
    for delta,result in ((5,'No credit'),(4,'50% credit'),(1,'Full credit')):
        dialog.get_by_label('Trial answer in degrees').fill(str(ANGLE+delta))
        expect(dialog.locator('.ae-score')).to_contain_text(result)
    dialog.get_by_label('I checked the scale').check()
    button(dialog,'Save measurement').click()
    expect(dialog).to_have_count(0)


def restore_exercises(page, before, image):
    packed=download(page,button(page,'Save private draft'))
    private=json.loads(packed)
    assert private['applied'] and private['grading']==dict(prompt=PROMPT,zones=ZONES)
    assert private['drawing']['labels'][0]['text']=='P'
    assert PRIVATE_NAME not in json.dumps(private) and 'OUTSIDE-' not in json.dumps(private)
    assert private['measurement']['target']==ANGLE and len(private['labeling']['parts'])==2
    page.reload()
    with page.expect_file_chooser() as choose:
        button(page,'Open draft').click()
    choose.value.set_files(dict(name='worksheet.draft.json',mimeType='application/json',buffer=packed))
    expect(page.locator('#editVector')).to_be_enabled()
    same_image(image,pixels(page.locator('#picture')))
    button(page,'Edit location grading…').click()
    location=download(page,button(page,'Download graded activity'))
    assert json.loads(location)==json.loads(before)
    labels,measure=[download(page,button(page.locator('#'+tool+'Files'),'Private homework activity'))
                    for tool in ('labels','measure')]
    lab,angle=map(json.loads,(labels,measure))
    assert lab['prompt']==LABEL_PROMPT and lab['points']==2 and lab['type']=='figurelabels'
    assert lab['parts']==[
        dict(type='string',prompt='___',blankanswer='Leg',blankalt1='Cathetus',points=.5,pin=dict(x=15.5,y=61)),
        dict(type='string',prompt='___',blankanswer='Hypotenuse',points=1.5,pin=dict(x=49,y=63))]
    assert angle['prompt']==ANGLE_PROMPT and angle['points']==1 and angle['type']=='figureangle'
    assert angle['target']==ANGLE and angle['tolerance']==1 and angle['near']==dict(percent=50,tolerance=4)
    png=json.loads(location)['targetImage']['png']
    assert lab['diagram']==dict(alt=LABEL_ALT,png=png)
    assert angle['targetImage']==dict(alt=ANGLE_ALT,png=png)
    assert private['original']!=png and all(private['original'] not in raw.decode() for raw in (location,labels,measure))
    return location,labels,measure


LOCATION_REVIEW='Check the full and partial credit areas against this drawing before assigning.'


def grouped_download(page, activities):
    button(page,'Export homework…').click()
    dialog=page.get_by_role('dialog',name='Export homework',exact=True)
    for name in ('Location','Diagram labels','Angle measurement'):
        option=dialog.get_by_role('checkbox',name=re.compile('^'+name+r'\b'))
        expect(option).to_be_checked()
    points=dialog.get_by_label('Location points',exact=True)
    points.fill('0')
    expect(button(dialog,'Download private homework')).to_be_disabled()
    points.fill('5')
    dialog.get_by_label('Angle points',exact=True).fill('4')
    labels=dialog.get_by_role('checkbox',name='Diagram labels')
    labels.uncheck()
    expect(dialog.get_by_role('status')).to_contain_text('2 questions · 9 points')
    labels.check()
    expect(dialog.get_by_role('status')).to_contain_text('3 questions · 11 points')
    assert dialog.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
    with page.expect_download() as transfer:
        button(dialog,'Download private homework').click()
    assert transfer.value.suggested_filename=='worksheet.homework.json'
    packet=transfer.value.path().read_bytes()

    # Check the complete file against the same activities exported separately.
    # One shared flattened picture, no PDF, editing state or repeated title.
    questions=list(map(json.loads,activities))
    png=questions[0]['targetImage']['png']
    for item,points in zip(questions,(5,2,4)):
        assert item.pop('title')==TITLE
        image=item.get('diagram') or item['targetImage']
        assert image.pop('png')==png
        item['points']=points
    assert json.loads(packet)==dict(format='worksheet-homework-1',title=TITLE,png=png,questions=questions)
    print('One homework file matches three individual activities, 5 + 2 + 4 points',flush=True)
    return packet


def worksheet_activity(browser, editor, width, grouped=False):
    # WebKit's offline emulation also prevents local file and Blob reads.
    # Permit the single editor and its in-memory URLs, block network traffic.
    local_editor = editor.resolve().as_uri()
    context = browser.new_context(service_workers='block', has_touch=width<500,
                                  viewport={'width':width,'height':850},accept_downloads=True)
    context.route('**/*',lambda route: route.continue_() if route.request.url==local_editor
                  or route.request.url.startswith(('blob:', 'data:')) else route.abort())
    context.route_web_socket('**/*', lambda socket: socket.close())
    page = context.new_page()
    errors = []
    page.on('pageerror',lambda error: errors.append(type(error).__name__))
    page.on('request',lambda req: errors.append('Network request') if req.url.startswith(('http:', 'https:')) else None)
    page.set_default_timeout(12000)
    try:
        page.goto(local_editor)
        with page.expect_file_chooser() as choose:
            button(page,'Open PDF').click()
        choose.value.set_files(dict(name=PRIVATE_NAME,mimeType='application/pdf',buffer=pdf_page('V1')))
        crop = page.get_by_role('dialog',name='Crop a PDF figure')
        expect(button(crop,'Start crop')).to_be_enabled(timeout=35000)
        assert crop.locator('.wpc-sheet').evaluate('e=>[e.width,e.height]') == list(PREVIEW)
        button(crop,'Start crop').press('Enter')
        if not crop.locator('details').evaluate('el=>el.open'):
            crop.locator('summary').press('Enter')
        for label,value in zip(('Left','Top','Width','Height'),CROP):
            crop.get_by_label(label,exact=True).fill(str(value))
        button(crop,'Review crop').press('Enter')
        review = page.get_by_role('dialog',name='Review your crop')
        before = pixels(review.locator('canvas:visible'))
        case = CASES['V1']
        assert_ink(before,case)
        button(review,'Use crop').click()
        expect(page.locator('#editVector')).to_be_enabled(timeout=35000)
        picture = page.locator('#picture')
        same_image(before,pixels(picture))

        page.locator('#title').fill(TITLE)
        button(page,'Edit PDF drawing').click()
        edits = page.get_by_role('dialog',name='Edit PDF drawing')
        choice = edits.get_by_role('combobox',name='Drawing object',exact=True)
        choice.select_option(label='Label 1 · A')
        edits.get_by_label('Label text',exact=True).fill('P')
        choice.select_option(label='Line 1')
        edits.get_by_label('Stroke color',exact=True).fill(COLOR)
        button(edits,'Undo edit').click()
        expect(edits.get_by_label('Stroke color',exact=True)).to_have_value('#000000')
        button(edits,'Redo edit').click()
        edits.get_by_label('Image description for students').fill(ALT)
        edits.get_by_label('I checked the drawing and its labels').check()
        button(edits,'Apply drawing').click()
        expect(edits).to_have_count(0)
        expect(page.locator('#status')).to_contain_text('Drawing applied')
        after = pixels(picture)
        assert_ink(after,case,edited=True)
        anchor = case['labels']['A']
        assert ImageChops.difference(glyph(before,anchor),glyph(after,anchor)).getbbox()

        button(page,'Grade a location…').click()
        grading = page.get_by_role('dialog',name='Grade a location')
        grading.get_by_label('Question for students').fill(PROMPT)
        expect(grading.get_by_label('Image description for students')).to_have_value(ALT)
        names = ('Across (%)','Down (%)','Horizontal radius (%)','Vertical radius (%)','Credit (%)')
        for index,zone in enumerate(ZONES):
            if index:
                button(grading,'Add area').click()
            for name,key in zip(names,('x','y','rx','ry','credit')):
                grading.get_by_label(name,exact=True).fill(str(zone[key]))
        raw = download(page,button(grading,'Download graded activity'))
        activity = json.loads(raw)
        png = activity['targetImage']['png']
        assert activity == dict(format='figure-activity-1',type='figuretarget',title=TITLE,
                                points=1,prompt=PROMPT,zones=ZONES,targetImage=dict(png=png,alt=ALT))
        assert png.startswith('data:image/png;base64,')
        same_image(after,Image.open(BytesIO(base64.b64decode(png.split(',')[1]))).convert('RGB'))
        add_exercises(page)
        activities=restore_exercises(page,raw,after)
        packet=grouped_download(page,activities) if grouped else None
        assert not errors, errors
        print('Edited PDF draft reopened with three private activities and one shared image',flush=True)
        return activities, after, packet
    finally:
        context.close()


def publish(page,base,route,activities,packet):
    def request(action):
        return page.expect_response(lambda r: 'action='+action in r.url)

    page.goto(base+'/course/stemstudio.php?'+route)
    cards = page.locator('#studio-draft-questions > fieldset')
    card=cards.first
    pictures=[]
    writes=[]
    def record(request):
        if packet is not None:
            for key in ('saveIllustration','autosave'):
                if 'action='+key in request.url:
                    writes.append(key)
    page.on('request', record)
    uploads=[packet] if packet is not None else activities
    for index,activity in enumerate(uploads):
        with page.expect_file_chooser() as choose:
            button(page,'Import figure activity').click()
        with request('saveIllustration') as upload, request('autosave') as initial:
            name='worksheet.homework.json' if packet is not None else f'question-{index}.activity.json'
            choose.value.set_files(dict(name=name,mimeType='application/json',buffer=activity))
        assert upload.value.ok and initial.value.ok
        pictures.append(upload.value.json()['id'])
        expect(cards).to_have_count(3 if packet is not None else index+1)
        expect(page.locator('#studio-sync')).to_have_text('Saved')
    page.remove_listener('request',record)
    if packet is not None:
        assert writes==['saveIllustration','autosave'], writes
        imported=initial.value.request.post_data_json['draft']['questions']
        assert [q['type'] for q in imported]==['figuretarget','multipart','figureangle']
        assert [q['points'] for q in imported]==[5,2,4]
        assert all(q['worksheetImport'] and q['approved'] is False for q in imported)
        assert imported[0]['sourceWarning']==LOCATION_REVIEW
        with request('check') as held:
            page.locator('#studio-check').click()
        checks=held.value.json()['checks']
        issues=[c.get('error','') for c in checks]
        assert len(issues)==3 and all('approve' in reason.lower() for reason in issues), issues
        print('Single upload and save, all three held for independent teacher review',flush=True)
    assert len(set(pictures))==1, 'One drawing became different pictures'
    picture=pictures[0]
    # Each exercise retains its own directions, keys and review, despite one shared PNG.
    def change(control, value=None):
        with request('autosave') as saved:
            if value is None:
                expect(control).not_to_be_checked()
                control.check()
            else:
                control.fill(value)
                control.blur()
        assert saved.value.ok
        expect(page.locator('#studio-sync')).to_have_text('Saved')

    if packet is None:
        change(card.get_by_label('Points',exact=True),'5')
        change(cards.nth(2).get_by_label('Points',exact=True),'4')
    else:
        expect(card.get_by_label('Points',exact=True)).to_have_value('5')
        expect(cards.nth(2).get_by_label('Points',exact=True)).to_have_value('4')
    review=range(3) if packet is not None else (1,2)
    for index in review:
        change(cards.nth(index).get_by_label('I checked the source, response type and answer'))
    with request('load') as reopened:
        page.reload()
    expect(cards).to_have_count(3)
    questions=reopened.value.json()['draft']['document']['questions']
    item,lab,angle=questions
    expected=dict(type='figuretarget',title=TITLE,prompt=PROMPT,points=5,
                  targetImage=dict(id=picture,alt=ALT),zones=ZONES)
    if packet is not None:
        expected.update(worksheetImport=True,approved=True,sourceWarning=LOCATION_REVIEW,
                        answerVerified=False,verified=False,verification='')
    assert item==expected
    for index in review:
        assert questions[index]['approved'] and questions[index]['worksheetImport']
        assert not questions[index]['verified'] and not questions[index]['answerVerified']
        expect(cards.nth(index).get_by_label('I checked the source, response type and answer')).to_be_checked()
    assert lab['type']=='multipart' and lab['prompt']==LABEL_PROMPT and lab['points']==2
    assert lab['diagram']==dict(id=picture,alt=LABEL_ALT) and lab['parts']==json.loads(activities[1])['parts']
    assert angle['type']=='figureangle' and angle['prompt']==ANGLE_PROMPT and angle['points']==4
    assert angle['targetImage']==dict(id=picture,alt=ANGLE_ALT)
    assert all(angle[k]==json.loads(activities[2])[k] for k in ('angle','target','tolerance','near'))

    button(card,'Edit target areas').click()
    dialog = page.locator('dialog.studio-target')
    expect(dialog.locator('.target-zone')).to_have_count(2)
    button(dialog,'Try as student').click()
    trial = dialog.locator('[id^=qntarget_trial_]')
    for pair,credit in [('15.5,20.4',0),('56,81',40),('64,81',100)]:
        trial.fill(pair)
        button(dialog,'Check location').click()
        expect(dialog.get_by_text(f'Practice score · {credit}%')).to_be_visible()
    button(dialog,'Cancel').click()
    with request('check') as checked:
        page.locator('#studio-check').click()
    checks = checked.value.json()['checks']
    assert len(checks)==3 and all('error' not in c for c in checks),[c.get('error') for c in checks]
    with request('publish') as published:
        page.locator('#studio-publish').click()
    stored = published.value.json()['saved']['document']
    assert len(set(stored['published']))==3 and stored['questions']==questions
    print('Teacher import, points, saved copy, preview and publication verified',flush=True)
    return picture


def student_payload(response, hidden, index=0, first_pin_solved=False):
    assert response.ok and not PRIVATE.search(response.text()), 'Private activity data reached a student'
    # A completed question may disclose its key on the last attempt.
    # Unanswered and in-progress questions must keep their own keys private.
    questions=response.json()['questions']
    for i,question in enumerate(questions.values() if isinstance(questions,dict) else questions):
        if not question:
            continue
        text=json.dumps(question,ensure_ascii=False)
        prompts=(PROMPT,LABEL_PROMPT,ANGLE_PROMPT)
        number=next((n for n,prompt in enumerate(prompts) if prompt in text),i)
        if number>index or (number==index and hidden):
            assert 'ans' not in question.get('jsparams',{}), 'Premature key release'
            assert not ANSWER.search(text) and not re.search(r'37(?:°|&deg;) \(36',text)
            if number==1:
                # Native after_lastattempt can release a correctly answered
                # part immediately. The other label stays hidden. Submit in
                # lowercase to distinguish saved input from the printed key.
                if not first_pin_solved:
                    assert not re.search(r'\b(?:Leg|Cathetus)\b',text), 'First label released prematurely'
                assert not re.search(r'\bHypotenuse\b',text), 'Second label released prematurely'
            if number==2:
                assert not re.search(r'"(?:target|near|tolerance)"\s*:',text), 'Measurement rule exposed'
        if number>index and number==1:
            assert not re.search(r'\b(?:Hypotenuse|Cathetus)\b',text,re.I)


def attempts(page,teacher,base,route,student_id,picture,edited):
    gradebook = base+'/assess2/gbviewassess.php?'+route+'&uid='+str(student_id)
    start = page.get_by_role('button',name=re.compile('^(Start|Resume|Continue)$')).first
    question = page.locator('.question:visible').first
    figure = question.locator('div[id^="figuretarget_"][data-ready="1"]')
    field = question.locator('input[id^="qn"]')
    img = figure.locator('img')
    marker = button(figure,'Move marker with arrow keys')

    def open_question(value=''):
        with page.expect_response(lambda r:'startassess.php' in r.url) as response:
            start.click()
        student_payload(response.value,True)
        expect(figure).to_have_count(1)
        expect(question).to_contain_text(PROMPT)
        expect(field).to_have_value(value)
        expect(img).to_have_attribute('alt',ALT)
        url=base+'/assessment/qimages/'+picture+'.png'
        assert img.evaluate('e=>e.currentSrc.split("?")[0]')==url
        if not value:
            # Match the exact published resource as well as the rendered pixels.
            # A correct-looking screenshot alone would miss a private attachment.
            response=page.request.get(url,max_redirects=0)
            assert response.ok
            asset=response.body()
            assert picture=='studio-'+sha256(asset).hexdigest()
            assert asset.endswith(b'IEND\xaeB\x60\x82') and b'%PDF-' not in asset
            with Image.open(BytesIO(asset)) as image:
                assert not PRIVATE.search(str(image.info))
                same_image(edited,image.convert('RGB'))
        same_image(edited,pixels(img))
        assert not PRIVATE.search(question.inner_html()) and not ANSWER.search(question.inner_text())
        if value:
            expect(marker).to_be_visible()
            assert marker.evaluate("""(el,text)=>{
              const img=el.parentElement.querySelector('img').getBoundingClientRect();
              const r=el.getBoundingClientRect();
              const [x,y]=text.split(',').map(Number);
              return Math.abs(r.x+r.width/2-img.x-img.width*x/100)<1 &&
                Math.abs(r.y+r.height/2-img.y-img.height*y/100)<1;
            }""",value)

    def go(index):
        if index:
            page.locator('#qnav').click()
            page.locator('#qnav_wrap').get_by_role('menuitem').nth(index).click()
        prompt,alt=[(PROMPT,ALT),(LABEL_PROMPT,LABEL_ALT),(ANGLE_PROMPT,ANGLE_ALT)][index]
        expect(question).to_contain_text(prompt)
        image = question.locator('img[src*="'+picture+'"]:visible')
        expect(image).to_have_attribute('alt',alt)
        same_image(edited,pixels(image))

    def resume(index, first_pin_solved=False):
        page.reload()
        with page.expect_response(lambda r:'startassess.php' in r.url) as response:
            start.click()
        student_payload(response.value,True,index,first_pin_solved)
        go(index)

    def submit(score, index=0):
        with page.expect_response(lambda r:'scorequestion.php' in r.url) as response:
            page.get_by_role('button',name='Submit Question').click()
        total=[5,2,4][index]
        student_payload(response.value,score!=total,index,first_pin_solved=index==1 and score>0)
        expected = re.compile(rf'Score on last try: \u2068?{re.escape(str(score))}\u2069? of \u2068?{total}')
        expect(page.locator('.scoreresult:visible').first).to_contain_text(expected)
        teacher.goto(gradebook)
        earned=[0,5,7][index]+score
        for label in ('Score in Gradebook','Score on this attempt'):
            expect(teacher.locator('body')).to_contain_text(f'{label}: {earned}/11')
        print('Question',index+1,score,'/',total,'gradebook',earned,'/ 11',flush=True)

    page.goto(base+'/assess2/?'+route)
    open_question()
    img.scroll_into_view_if_needed()
    r=img.bounding_box()
    wrong=dict(x=r['width']*.155,y=r['height']*.204)
    if page.viewport_size['width']<500:
        img.tap(position=wrong)
    else:
        img.click(position=wrong)
    expect(marker).to_be_visible()
    first=field.input_value()
    x,y=map(float,first.split(','))
    assert abs(x-15.5)<1 and abs(y-20.4)<1
    page.reload()
    open_question(first)
    submit(0)
    field.fill('56,81')
    field.blur()
    page.reload()
    open_question('56,81')
    submit(2)
    marker.press('Shift+ArrowRight')
    for _ in range(3):
        marker.press('ArrowRight')
    expect(field).to_have_value('64,81')
    # Move to the printed vertex with fine keyboard steps. Its coordinates
    # differ from the zone centre, so the student's own live position cannot
    # be mistaken for an answer disclosure when testing the resumed page.
    marker.press('Space')
    for _ in range(5):
        marker.press('ArrowLeft')
    marker.press('ArrowDown')
    marker.press('ArrowDown')
    expect(field).to_have_value('63.5,81.2')
    page.reload()
    open_question('63.5,81.2')
    submit(5)

    resume(1)
    pins=question.locator('.studio-answer-pin input:visible')
    expect(pins).to_have_count(2)
    assert pins.evaluate_all('''fields=>fields.map(f=>{
        const pin=f.closest('.studio-answer-pin');
        return [pin.style.left,pin.style.top];
    })''')==[['15.5%','61%'],['49%','63%']]
    expect(pins.nth(0)).to_have_value('')
    expect(pins.nth(1)).to_have_value('')
    assert not re.search(r'\b(?:Hypotenuse|Cathetus)\b',question.inner_text(),re.I)
    for i,value in enumerate(('base','median')):
        pins.nth(i).fill(value)
        pins.nth(i).blur()
    submit(0,1)
    pins.nth(0).fill('cathetus')
    pins.nth(0).blur()
    resume(1)
    expect(pins.nth(0)).to_have_value('cathetus')
    expect(pins.nth(1)).to_have_value('median')
    submit(.5,1)
    pins.nth(1).fill('hypotenuse')
    pins.nth(1).blur()
    resume(1,first_pin_solved=True)
    expect(pins.nth(1)).to_have_value('hypotenuse')
    submit(2,1)

    resume(2)
    protractor=question.locator('.fangle-instrument')
    expect(protractor).to_be_visible()
    expect(field).to_have_value('')
    protractor.get_by_label('Move protractor center',exact=True).press('ArrowLeft')
    expect(field).to_have_value('')
    for delta,score in [(5,0),(4,2),(1,4)]:
        degrees_text=str(ANGLE+delta)
        field.fill(degrees_text)
        field.blur()
        resume(2)
        expect(field).to_have_value(degrees_text)
        submit(score,2)


def exercise(browser,base,seed,width,editor,grouped):
    activities,edited,packet = worksheet_activity(browser,editor,width,grouped)
    route='cid={cid}&aid={aid}'.format(**seed)
    errors=[]
    teacher,student=[login(browser,base,seed['users'][role],width,errors,touch=width<500)
                     for role in ('teacher','student')]
    try:
        for page in (teacher,student):
            page.set_default_timeout(15000)
        picture=publish(teacher,base,route,activities,packet)
        attempts(student,teacher,base,route,seed['users']['student'][2],picture,edited)
        assert not errors, 'Browser or request errors'
    finally:
        teacher.context.close()
        student.context.close()


def main():
    cli=argparse.ArgumentParser(description=__doc__)
    cli.add_argument('--editor',type=Path,default=os.getenv('WORKSHEET_EDITOR'))
    cli.add_argument('--grouped',action='store_true',default=os.getenv('QA_GROUPED')=='1',
                     help='Import the three questions together as one private homework file')
    cli.add_argument('--image',required=True)
    cli.add_argument('--browser',choices=['chromium','firefox','webkit'],default='chromium')
    cli.add_argument('--width',type=int,default=1180)
    args=cli.parse_args()
    if not args.editor or not args.editor.is_file():
        cli.error('Provide the offline Worksheet images.html file with --editor or WORKSHEET_EDITOR.')
    try:
        with classroom(args.image) as (base,seed),sync_playwright() as pw:
            browser=getattr(pw,args.browser).launch()
            try:
                exercise(browser,base,seed,args.width,args.editor,args.grouped)
            finally:
                browser.close()
    except PlaywrightError as error:
        # Leave local session data out of a failed test's browser diagnostics.
        raise RuntimeError(str(error).split('Call log:',1)[0].strip()) from None
    print(args.browser,args.width,'offline PDF to gradebook passed')


if __name__=='__main__':
    main()
