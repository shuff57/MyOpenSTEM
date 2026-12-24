"""Duplicate and independently score two pinned questions, including the assignment rows.

PHP_BIN=php python3 tests/stemstudio_figure_copies.py
Offline Chromium (or BROWSER=firefox/webkit) and PHP with SQLite. The render endpoint returns two distinct
bundled grid assets. No writes to the site's image store or a configured database.
"""
import base64
import json
import os
from pathlib import Path
from tempfile import TemporaryDirectory
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_activity_browser import ROOT, page_html
from stemstudio_activity_preview import fixture as activity_fixture
from stemstudio_prism_grading_browser import php


# Adapt the few MySQL statements in the real save/publish paths to isolated SQLite.
# Reload the previous revision on each local request, just like a separate PHP process.
API = r"""
class_alias(class_exists(\Pdo\Sqlite::class) ? \Pdo\Sqlite::class : PDO::class, 'FigureCopyDriver');
class FigureCopyDB extends FigureCopyDriver {
    function prepare(string $query,array $options=[]): PDOStatement|false {
        return parent::prepare(str_replace([' FOR UPDATE','INSERT IGNORE','DEFAULT(license)'],
            ['','INSERT OR IGNORE','0'],$query),$options);
    }
}
$DBH=new FigureCopyDB('sqlite::memory:');
$create=method_exists($DBH,'createFunction')?'createFunction':'sqliteCreateFunction';
$DBH->$create('CONCAT',fn(...$values)=>implode('',$values));
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$DBH->exec('CREATE TABLE imas_stemstudio (assessmentid,ownerid,kind,revision INTEGER,document,modified,
    UNIQUE (assessmentid,ownerid,kind))');
['action'=>$action,'body'=>$body,'saved'=>$previous]=$draft;
$DBH->prepare("INSERT INTO imas_stemstudio VALUES (?,?,'draft',?,?,0)")
    ->execute([1,4,$previous['revision'],json_encode($previous['document'],JSON_THROW_ON_ERROR)]);
$revision=$body['revision']??null;
$doc=isset($body['draft'])?stemStudioNormalizeDraft($body['draft']):null;
switch ($action) {
    case 'settings':
        $out=['checks'=>stemStudioCheckDraft($DBH,$doc,true)];
        foreach ($doc['questions'] as $item)
            $out['student'][]=stemStudioRender($DBH,stemStudioCompileQuestion($item,true),7,true,false);
        break;
    case 'trialItem':
        require 'includes/stemstudiotrial.php';
        $out=stemStudioTrial($DBH,$body['item'],$body['responses'],true);
        break;
    case 'previewItem':
        $body['item']['approved']=true;
        $out=['check'=>stemStudioCheckDraft($DBH,['questions'=>[$body['item']]],true)[0]];
        break;
    case 'saveLibrary':
        require 'includes/stemstudiolibrary.php';
        $out=['added'=>count(stemStudioLibraryEntries($DBH,$doc,true)),'existing'=>0];
        break;
    case 'autosave':
    case 'check':
    case 'saveDraft':
        $out=[];
        if ($action!=='autosave') $out['checks']=stemStudioCheckDraft($DBH,$doc,true);
        if ($action!=='check') {
            stemStudioSave($DBH,1,4,'draft',$revision,$doc);
            $out['saved']=stemStudioLoad($DBH,1,4,'draft');
        }
        break;
    case 'publish':
        $DBH->exec("CREATE TABLE imas_assessments (id INTEGER,courseid INTEGER,itemorder,viddata,defpoints,submitby,displaymethod,ver,ptsposs);
            INSERT INTO imas_assessments VALUES (1,1,'[41]','',1,'by_question','one',2,5);
            CREATE TABLE imas_questions (id INTEGER PRIMARY KEY,assessmentid INTEGER,questionsetid,points NUMERIC,showhints,extracredit DEFAULT 0);
            INSERT INTO imas_questions VALUES (41,1,99,5,-1,0);
            CREATE TABLE imas_assessment_records (assessmentid,userid);
            CREATE TABLE imas_students (userid,courseid);
            CREATE TABLE imas_users (id INTEGER,LastName,FirstName);
            INSERT INTO imas_users VALUES (4,'Teacher','Test');
            CREATE TABLE imas_library_items (libid,qsetid,ownerid,lastmoddate);
            CREATE TABLE imas_questionset (id INTEGER PRIMARY KEY,uniqueid,adddate,lastmoddate,description,ownerid,author,userights,
                qtype,control,qtext,qcontrol,answer,solution,extref,ancestors,ancestorauthors,otherattribution,isrand,license,
                solnopts DEFAULT 0,hasimg DEFAULT 0,a11yalttype DEFAULT 0,a11yalt DEFAULT 0,solutionopts DEFAULT 0)");
        $out=stemStudioPublishDraft($DBH,1,1,4,$revision,$doc);
        $out['assignment']=$DBH->query('SELECT itemorder,ptsposs FROM imas_assessments')->fetch(PDO::FETCH_ASSOC);
        $rows=$DBH->query('SELECT s.*,q.id AS qid FROM imas_questions q JOIN imas_questionset s ON s.id=q.questionsetid ORDER BY q.id');
        foreach ($rows->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $student=stemStudioRender($DBH,$row,7,false,false);
            if (!empty($student['errors'])) throw new RuntimeException(json_encode($student['errors']));
            $scores=[];
            foreach ($draft['attempts'] as $response) {
                $_POST=$response;
                $attempt=stemStudioStandalone($DBH,$row,7,false)->scoreQuestion(0);
                if (!empty($attempt['errors'])) throw new RuntimeException(json_encode($attempt['errors']));
                $scores[]=$attempt['raw'];
            }
            $out['rows'][]=['qid'=>$row['qid'],'id'=>$row['id'],'student'=>$student,'scores'=>$scores];
        }
        break;
}
echo json_encode($out,JSON_THROW_ON_ERROR);
"""

# The second pair is in final part order, with the two-point part moved up.
ORIGINAL = [('northward', 'northerly', 'northbound'), ('eastward', 'easterly', 'eastbound')]
COPY = [('westward', 'westerly', 'westbound'), ('southward', 'southerly', 'southbound')]
ORIGINAL_PINS = [(23, 20, 28), (75, 60, 30)]
COPY_PINS = [(17.25, 56.5, 24), (42, 84, 32)]
GRIDS = {15:'coordinate-grid', 10:'starter-coordinate-grid'}


def responses(keys, spelling=0):
    return {'qn'+str(1000+i):row[spelling] for i,row in enumerate(keys)}


def fixture():
    parts = [dict(type='string', prompt=letter+' ___', points=i+1,
                  blankanswer=key, blankalt1=alt1, blankalt2=alt2, pin=dict(x=x, y=y, width=w))
             for i, (letter, (key, alt1, alt2), (x, y, w)) in enumerate(zip('AB', ORIGINAL, ORIGINAL_PINS))]
    question = dict(worksheetImport=True, approved=True, type='multipart', title='Map A',
                    prompt='Name each direction from the center of the map.', points=3,
                    referenceKey='Private map note', parts=parts, diagram={
                        'source':'coordinate-grid','id':'coordinate-grid', 'params':{'xmax':12},
                        'alt':'First map'})
    return {'document':{'title':'Directions', 'questions':[question]},'revision':1}


def edit_grid(card, value, pins):
    card.get_by_text('Edit figure parameters', exact=True).click()
    card.get_by_label('x-axis to', exact=True).fill(str(value))
    card.get_by_role('button', name='Apply figure changes', exact=True).click()
    expect(card.locator('.studio-board > img')).to_have_attribute('src', '/img/studio/'+GRIDS[value]+'.png')
    for i, pin in enumerate(pins):
        card.get_by_role('combobox', name='Place answer').select_option(str(i))
        for key, coord in zip(('Left (%)', 'Top (%)', 'Width (%)'), pin):
            card.get_by_label(key, exact=True).fill(str(coord))


def load_response(saved):
    return {'draft':saved,'worksheet':{'document':None,'revision':0},'courseBooks':[],'coursePdfs':[],
            'settings':{'revision':0,'document':{'grading':False,'rubricOverrides':{},
            'hints':'none','rubric':'','hintNotes':''}}}


def teacher_keys(context):
    """Reopen the native activity types and a full table in a saved snapshot."""
    rows=[['Trial','Measurement','Reading']]
    for r in range(40):
        rows.append([str(r+1),{'answer':str(9400+r)},{'answer':f'station{r}'}])
    rows[1][1:] = [{'answer':'-347.25','grading':'number','tolerance':'0.02','weight':7},
                   {'answer':'Cobalt','grading':'text','accept':['Cerulean']}]
    rows[2][1:] = [{'answer':'Clear','options':['Clear','Cloudy']},{'answer':'Private notes','grading':'written'}]
    rows[3][2] = {'answer':'','grading':'written'}
    axis=dict(min=0,max=10,step=1,divisions=4)
    items=[
        dict(type='table',prompt='Complete the observations.',points=3,table={'rows':rows}),
        dict(type='figurepoints',prompt='Draw the graph.',points=4,labels='ABC',scoring='axis',
             graph={'x':dict(axis,label='Time'),'y':dict(axis,label='Height'),'locks':[[0,1],[1,None],[None,None]]},
             targets=[[0,1,99],[1,7.25,3],[3.75,9.25,6]]),
        dict(type='figuretriangle',prompt='Draw a triangle.',points=4,partial=True,
             triangle={'base':10,'offset':5,'height':7},solution={'offset':-1.25,'height':4.75},
             criteria=[{'measure':'area','weight':3,'tolerance':0},{'measure':'offset','weight':1,'tolerance':0.1}]),
        dict(type='figuregrid',prompt='Build an outline.',points=4,partial=False,showMeasurements=False,
             grid=[2,7,9,14,14,2],solution=[3,8,8,13,13,3],criteria=[{'measure':'perimeter','tolerance':2,'weight':3}]),
        dict(type='figureangle',prompt='Draw an angle.',points=3,target=125,tolerance=5,
             near={'tolerance':10,'percent':37},angle={'mode':'draw','start':0,'side':'right','scale':'double','step':5,'readout':True}),
        dict(type='figuretarget',prompt='Mark the spot.',points=2,targetImage={'id':'cell-diagram','alt':'Cell'},
             zones=[{'shape':'rectangle','x':53,'y':27,'rx':8,'ry':10,'credit':100},
                    {'x':74,'y':85,'rx':4,'ry':3,'credit':25}]),
        dict(type='plantcell',prompt='Choose two structures.',points=4,targets=['chloroplast','wall'],
             partial=True,partWeights={'chloroplast':3,'wall':1}),
        dict(type='flower3d',prompt='Select one flower part.',points=3,targets=['stalk'],partial=False),
        dict(type='number',prompt='Multiply {{value}} by 37.',points=2,number='6781234',
             variants='101,3737\n97,3589',tolerance='0'),
        dict(type='number',prompt='Give the distance to three significant figures.',points=2,
             number='20.0',units='m',tolerance='0.5',sigfigs='3'),
        dict(type='multipart',prompt='Report both readings.',points=3,parts=[
            dict(type='number',prompt='First reading to two significant figures.',points=1,
                 number='9.6',tolerance='0',sigfigs='2'),
            dict(type='number',prompt='Second reading.',points=2,number='47',tolerance='0.25')]),
        dict(type='figurepoints',prompt='When is the walker moving?',labels='WQTY',points=5,scoring='segment',
             graph=dict(mode='segments',pick='many',vertices=[[0,0],[1,2],[2,2],[3,4]],
                        x=dict(label='Time',min=0,max=3,step=1,divisions=2),
                        y=dict(label='Distance',min=0,max=4,step=1,divisions=2)),
             targets=[[1,17],[3,83]]),
    ]
    rendered=php(API,dict(action='settings',saved=fixture(),body={'draft':{'questions':items}}))
    checks=rendered['checks']
    assert not [q.get('error') for q in checks if 'error' in q],checks
    for native in rendered['student']:
        assert not native.get('errors') and not native.get('jsparams',{}).get('ans')
    # The views macro requires uploaded images. Use the same private, temporary
    # image store and real compiler as the existing activity-preview test.
    with TemporaryDirectory() as tmp:
        uploaded=activity_fixture(Path(tmp))
        items.append(uploaded['items'][1])
        checks.append(dict(uploaded['checks'][1],index=len(checks)))
        images={path.name:path.read_bytes() for path in (Path(tmp)/'assessment/qimages').glob('*.png')}

    document={'title':'Teacher review','questions':items,'published':list(range(81,81+len(items)))}
    page=context.new_page()
    unexpected=[]
    page.on('pageerror',lambda exc:unexpected.append(str(exc)))
    def respond(route):
        action=parse_qs(urlsplit(route.request.url).query)['action'][0]
        if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
        if action=='load':
            return route.fulfill(json=load_response({'revision':7,'document':document}))
        if action=='check':
            assert route.request.post_data_json['draft']==document
            return route.fulfill(json={'checks':checks})
        if action=='previewItem':
            return route.fulfill(json={'check':checks[items.index(route.request.post_data_json['item'])]})
        unexpected.append(action)
        route.abort()

    page.route('**/course/stemstudio-api.php*',respond)
    page.route('**/assessment/qimages/*',lambda route:route.fulfill(content_type='image/png',
        body=images[Path(urlsplit(route.request.url).path).name]))
    page.goto('https://studio.test/course/stemstudio.php')
    details=page.locator('#studio-draft-questions > fieldset > details')
    expect(details).to_have_count(len(items))
    assert not page.locator('#studio-draft-questions details[open]').count()
    expect(details.first.locator('li')).to_have_count(0)
    page.locator('#studio-live-toggle').uncheck()
    expected=[
        ['Row 1, column 2 · Measurement · Number ±0.02 · -347.25 · 7 shares','Case-sensitive text · Cobalt',
         'Also accepted · Cerulean','Choice · Clear','Written reference · Private notes','Written reference · No reference'],
        ['By coordinate','A (0, 1) · Given point','B (1, 7.25) · Enter y · 3 shares','C (3.75, 9.25) · Enter x and y · 6 shares'],
        ['offset -1.25, height 4.75','area ±0 · 3 shares','offset ±0.1 · 1 share'],
        ['3, 8, 8, 13, 13, 3','All or nothing','perimeter ±2'],
        ['125° ±5°','37% credit for other answers within 10°'],
        ['Rectangle · Center 53% across','Ellipse · Center 74% across','25% credit'],
        ['Chloroplast · 3 shares','Cell wall · 1 share'],['All or nothing','Flower stalk'],
        ['101 → 3737','97 → 3589','Absolute tolerance · 0'],
        ['Required units · m','Absolute tolerance · 0.5','Significant figures · 3'],
        ['Absolute tolerance · 0','Significant figures · 2','Absolute tolerance · 0.25'],
        ['Select all matching segments','By segment','WQ · 17 shares','TY · 83 shares'],
        ['Figure 1 · sphere · 0% credit','Figure 2 · cone · 37% credit','Figure 3 · cylinder · 100% credit'],
    ]
    for i, notes in enumerate(expected):
        disclosure=details.nth(i)
        disclosure.locator('summary').click()
        for note in notes:
            expect(disclosure).to_contain_text(note)
        if i==0:
            expect(disclosure.locator('li')).to_have_count(80)
        if i in (1,3):
            assert ('99 shares' if i==1 else '3 shares') not in disclosure.inner_text()
        if i==8:
            assert '6781234' not in disclosure.inner_text()
        # A stored tolerance (even zero) is inactive only on the part with
        # significant figures. The snapshot should match the editor warning.
        warning='The absolute tolerance is ignored.'
        assert disclosure.inner_text().count(warning)==int(i in (9,10))
        if i==10:
            assert warning in disclosure.inner_text().split('Part 2')[0]
        disclosure.locator('summary').click()
    page.locator('#studio-check').click()
    previews=page.locator('#studio-preview .studio-question-preview')
    expect(previews).to_have_count(len(items))
    # Spot-check both the public engine output and the DOM after mounting the
    # widgets. Public alternatives in a choice list are intentionally visible.
    secrets=[['-347.25','Cerulean','Private notes','station39'],['7.25','9.25','3 shares'],
             ['-1.25','4.75'],['3,8,8,13,13,3'],['125°','37% credit'],['53% across','25% credit'],
             ['Chloroplast · 3 shares'],['Flower stalk'],['6781234','3737','3589'],
             ['The absolute tolerance is ignored.'],['The absolute tolerance is ignored.'],
             ['17 shares','83 shares','WQ,TY','"targets"','"scoring"','figuresegmentscredit('],['37% credit']]
    expect(previews.nth(11).locator('.fseg-board')).to_be_visible()
    expect(previews.nth(11).locator('.fseg-choice[aria-pressed=true]')).to_have_count(0)
    for i, terms in enumerate(secrets):
        raw=json.dumps(rendered['student'][i]) if i<len(rendered['student']) else checks[i]['html']
        preview=previews.nth(i)
        content=preview.inner_html()
        if i==1:
            # All tick values are public choices. No missing coordinate may
            # start selected or appear anywhere else as a hidden hint.
            selected=preview.locator('select').evaluate_all('(boxes)=>boxes.map(box=>box.value)')
            assert selected and '7.25' not in selected and '9.25' not in selected
            content=preview.evaluate('''el=>{
                const exposed=el.cloneNode(true);
                exposed.querySelectorAll('option').forEach(option=>option.remove());
                return exposed.innerHTML;
            }''')
        assert all(term not in raw and term not in content for term in terms),i
    expect(page.locator('#studio-sync')).to_have_text('Added to assessment')
    assert not unexpected,unexpected
    page.close()


def exercise(browser, html, width=1200):
    # Firefox and WebKit reject even fulfilled local navigation in offline mode.
    # All engines have the same deny-by-default route for network requests.
    context=browser.new_context(viewport={'width':width, 'height':850}, has_touch=width<500,
                                offline=browser.browser_type.name=='chromium', service_workers='block')
    context.set_default_timeout(10000)
    page=context.new_page()
    saved=fixture()
    errors, renders, assignment, trials = [], [], {}, []
    page.on('pageerror',lambda error:errors.append(str(error)))

    def serve(route):
        nonlocal saved
        url=urlsplit(route.request.url)
        if url.scheme=='blob' and url.path.startswith('https://studio.test/'):
            # WebKit routes the local image created by the crop dialog too.
            return route.continue_()
        if url.netloc!='studio.test':
            errors.append(url.netloc)
            return route.abort()
        if url.path=='/course/stemstudio.php':
            return route.fulfill(content_type='text/html',body=html.replace(b'data-engine="0"',b'data-engine="1"'))
        if url.path=='/course/stemstudio-api.php':
            action=parse_qs(url.query)['action'][0]
            if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
            if action=='load':
                return route.fulfill(json=load_response(saved))
            body=route.request.post_data_json
            if action=='renderFigure':
                assert body['id']=='coordinate-grid'
                limit=body['params']['xmax']
                asset=GRIDS[limit]
                if body.get('preview'):
                    png=(ROOT/'img/studio'/(asset+'.png')).read_bytes()
                    return route.fulfill(json={'png':base64.b64encode(png).decode()})
                renders.append(limit)
                return route.fulfill(json={'id':asset})
            assert action in ('previewItem','trialItem','autosave','saveDraft','check','publish','saveLibrary'), action
            if 'revision' in body:
                assert body['revision']==saved['revision']
            if action=='trialItem':
                trials.append(body)
            if action=='saveLibrary':
                assert body['draft']==dict(saved['document'],library={'book':'Map book','chapter':'Places','section':'Compass'})
            result=php(API,dict(action=action,body=body,saved=saved,
                                attempts=[responses(COPY,1), responses(ORIGINAL,2), {}]))
            if action=='previewItem' and 'html' in result['check']:
                # The native wrapper and its response labels share a localized prefix.
                result['check']['html']=result['check']['html'].replace('aria-label="Question 1',
                    'aria-label="Frage 1').replace(' Part 1 of 2',' Teil 1 von 2').replace(' Part 2 of 2',' Teil 2 von 2')
            if 'saved' in result:
                saved=result['saved']
            if action=='autosave':
                return route.fulfill(json={'revision':saved['revision']})
            if action=='publish':
                assignment.update({key:result.pop(key) for key in ('rows','assignment')})
            return route.fulfill(json=result)
        asset=(ROOT/url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    context.route('**/*',serve)
    page.goto('https://studio.test/course/stemstudio.php')
    cards=page.locator('#studio-draft-questions > fieldset')
    sync=page.locator('#studio-sync')
    first, second=cards.nth(0),cards.nth(1)
    approved=lambda card:card.get_by_label('I checked the source')
    expect(cards).to_have_count(1)
    page.locator('#studio-live-toggle').uncheck()
    expect(approved(first)).to_be_checked()
    edit_grid(first,15, ORIGINAL_PINS)
    expect(approved(first)).not_to_be_checked()
    approved(first).check()
    first.get_by_role('button',name='Duplicate',exact=True).click()
    expect(cards).to_have_count(2)
    expect(approved(first)).to_be_checked()
    edit_grid(second,10, COPY_PINS[::-1])
    expect(approved(second)).not_to_be_checked()
    expect(approved(first)).to_be_checked()
    second.get_by_label('Title',exact=True).first.fill('Map B')
    second.get_by_label('Image description for students').fill('Second map')
    second.get_by_label('Teacher reference only').fill('Private copy note')
    parts=second.locator('.studio-parts > fieldset')
    for i, answers in enumerate(COPY[::-1]):
        part=parts.nth(i)
        part.get_by_label('Correct text',exact=True).fill(answers[0])
        for j, alias in enumerate(answers[1:]):
            part.get_by_label('Alternate answer',exact=True).nth(j).fill(alias)
    approved(second).check()
    parts.last.get_by_role('button',name='Move up',exact=True).click()
    expect(approved(second)).not_to_be_checked()
    approved(second).check()
    second.get_by_role('button',name='Move up',exact=True).last.click()
    expect(first.get_by_label('Title',exact=True).first).to_have_value('Map B')
    expect(approved(first)).to_be_checked()
    expect(approved(second)).to_be_checked()
    expect(sync).to_have_text('Saved')
    assert renders==[15,10]
    autosaved=saved['document']
    page.locator('#studio-save-draft').click()
    expect(page.locator('#studio-message')).to_have_text('Checked draft saved.')
    assert saved['document']==autosaved
    page.reload()
    expect(cards).to_have_count(2)
    page.locator('#studio-live-toggle').uncheck()
    page.locator('#studio-check').click()
    previews=page.locator('#studio-preview > article')
    expect(previews).to_have_count(2)

    def check_map(i, limit, pins, keys, alt, title, note):
        card=cards.nth(i)
        item=saved['document']['questions'][i]
        assert item['title']==title and item['referenceKey']==note
        assert item['diagram']=={'source':'coordinate-grid','id':GRIDS[limit],'params':{'xmax':limit},'alt':alt}
        expect(approved(card)).to_be_checked()
        expect(card.get_by_label('Image description for students')).to_have_value(alt)
        card.get_by_text('Edit figure parameters',exact=True).click()
        expect(card.get_by_label('x-axis to',exact=True)).to_have_value(str(limit))
        card.get_by_text('Edit figure parameters',exact=True).click()
        expect(card.locator('.studio-board > img')).to_have_attribute('src','/img/studio/'+GRIDS[limit]+'.png')
        public=previews.nth(i).locator('.studio-question-preview')
        expect(public.get_by_role('region',name=f'Question {i+1}',exact=True)).to_have_count(1)
        expect(public.locator('img')).to_have_attribute('src','/img/studio/'+GRIDS[limit]+'.png')
        expect(public.locator('img')).to_have_attribute('alt',alt)
        no_keys(public.inner_html())
        expect(public.locator('[data-trial-field]')).to_have_count(2)
        for j, ((x,y,w), answers, letter) in enumerate(zip(pins,keys,'BA' if i==0 else 'AB')):
            part=item['parts'][j]
            assert part['prompt']==letter+' ___' and part['points']==(1 if letter=='A' else 2)
            assert part['pin']==dict(x=x,y=y,width=w)
            assert tuple(part[k] for k in ('blankanswer','blankalt1','blankalt2'))==answers
            editor=card.locator('.studio-parts > fieldset').nth(j)
            expect(editor.get_by_label('Correct text',exact=True)).to_have_value(answers[0])
            for k, alias in enumerate(answers[1:]):
                expect(editor.get_by_label('Alternate answer',exact=True).nth(k)).to_have_value(alias)
            slot=public.locator('.studio-answer-pin').nth(j)
            expect(slot.locator('input')).to_have_accessible_name(f'Question {i+1} Part {j+1} of 2')
            assert slot.evaluate('(el)=>[el.style.left,el.style.top,el.style.width]')==[f'{v}%' for v in (x,y,w)]
            expect(slot.locator('input')).to_have_attribute('data-trial-field','qn'+str(1000+j))
            expect(slot.locator('input')).to_have_value('')

    def no_keys(student):
        assert all(term not in student for pair in COPY+ORIGINAL for term in pair)
        assert 'Private' not in student

    check_map(0,10,COPY_PINS,COPY,'Second map','Map B','Private copy note')
    check_map(1,15,ORIGINAL_PINS,ORIGINAL,'First map','Map A','Private map note')
    checked=saved

    # A singleton preview comes back from the server at index zero, even on
    # the second card. Its accessible names must agree with the draft order.
    second.get_by_label('Title',exact=True).first.focus()
    page.locator('#studio-live-toggle').check()
    live=page.locator('#studio-live')
    expect(live).to_contain_text('Student view · Question 2')
    expect(live.get_by_role('region',name='Frage 2')).to_have_count(1)
    expect(live.locator('[data-trial-field="qn1000"]')).to_have_accessible_name('Frage 2 Teil 1 von 2')
    second.get_by_role('button',name='Preview answer placement').click()
    dialog=page.get_by_role('dialog',name='Preview answer placement')
    expect(dialog.locator('[data-trial-field="qn1001"]')).to_have_accessible_name('Frage 2 Teil 2 von 2')
    dialog.get_by_role('button',name='Close preview').click()
    page.locator('#studio-live-toggle').uncheck()

    def attempt(index, values, score):
        article=previews.nth(index)
        for field, value in values.items():
            article.locator(f'[data-trial-field="{field}"]').fill(value)
        before=len(trials)
        article.get_by_role('button',name='Check trial score').click()
        expect(article.locator('.studio-trial [role=status]')).to_contain_text(f'Trial score {score} of 3 points')
        assert len(trials)==before+1
        assert trials[-1]['item']==checked['document']['questions'][index]
        assert trials[-1]['responses']==values

    # Both cards use native qn1000 / qn1001 names. Checking or clearing one
    # must leave the other attempt alone, including a nonuniform partial score.
    for i, keys in enumerate((COPY,ORIGINAL)):
        attempt(i, responses(keys),3)
        attempt(i, responses(keys,1),3)
        attempt(i, responses(keys,2),3)
        attempt(i, responses(keys[::-1]),0)
        attempt(i, responses((ORIGINAL,COPY)[i]),0)
        attempt(i, {'qn1000':'','qn1001':''},0)
        attempt(i, {'qn1000':keys[0][1],'qn1001':''},2-i)
    previews.first.get_by_role('button',name='Reset response').click()
    expect(previews.first.locator('[data-trial-field="qn1000"]')).to_have_value('')
    expect(previews.last.locator('[data-trial-field="qn1000"]')).to_have_value(ORIGINAL[0][1])
    expect(previews.last.locator('.studio-trial [role=status]')).to_contain_text('1 of 3 points')
    assert saved==checked

    # The source belongs to this tab and this question alone. Publishing must
    # preserve its association without adding the file to the saved document.
    second.get_by_label('Title',exact=True).first.focus()
    page.locator('#studio-compare-file').set_input_files(dict(name='local-map.png',mimeType='image/png',
        buffer=(ROOT/'img/studio/coordinate-grid.png').read_bytes()))
    page.locator('#studio-publish').click()
    expect(sync).to_have_text('Added to assessment')
    assert saved['revision']==checked['revision']+1
    assert saved['document']==dict(checked['document'],published=[42,43])
    assert assignment['assignment']['itemorder']=='41,42,43'
    assert int(assignment['assignment']['ptsposs'])==11
    rows=assignment['rows']
    assert [q['qid'] for q in rows]==[42,43] and rows[0]['id']!=rows[1]['id']
    for i, grid in enumerate((10,15)):
        assert rows[i]['scores']==[[1,1] if i==j else [0,0] for j in range(3)]
        student=rows[i]['student']
        no_keys(json.dumps(student))
        assert '/img/studio/'+GRIDS[grid]+'.png' in student['html']
    published=saved

    # Reload in a second tab, leaving the first tab's local crop available.
    reopened=context.new_page()
    reopened.on('pageerror',lambda error:errors.append(str(error)))
    reopened.goto(page.url)
    for view in (page,reopened):
        snapshots=view.locator('#studio-draft-questions > fieldset')
        expect(view.locator('#studio-sync')).to_have_text('Added to assessment')
        expect(view.locator('#studio-published-note')).to_be_visible()
        expect(view.locator('#studio-draft-title')).not_to_be_editable()
        expect(snapshots).to_have_count(2)
        expect(snapshots.locator('input,select,textarea,[draggable="true"]')).to_have_count(0)
        expect(view.locator('#studio-order [draggable="true"]')).to_have_count(0)
        expect(view.locator('#studio-worksheet-review')).to_be_hidden()
        expect(view.locator('#studio-save-draft')).to_be_disabled()
        expect(view.locator('#studio-publish')).to_be_disabled()
        expect(view.locator('#studio-finish a').first).to_be_visible()
        expect(view.locator('#studio-add-draft')).to_be_enabled()
        expect(view.get_by_role('button',name='Copy to new draft',exact=True)).to_have_count(2)
        assert snapshots.evaluate_all('(els)=>els.every(el=>el.scrollWidth<=el.clientWidth+1)')
    reopened.locator('#studio-order button').last.click()
    trial=reopened.locator('#studio-live')
    expect(trial.get_by_role('region',name='Frage 2')).to_be_visible()
    no_keys(trial.inner_html())
    for field, value in responses(ORIGINAL,1).items():
        trial.locator(f'[data-trial-field="{field}"]').fill(value)
    trial.get_by_role('button',name='Check trial score').click()
    expect(trial.locator('.studio-trial [role=status]')).to_contain_text('3 of 3 points')
    reopened.locator('[data-tab="worksheet"]').click()
    expect(reopened.locator('#studio-load-sheet')).to_be_enabled()
    expect(reopened.locator('#studio-versions')).to_be_enabled()
    reopened.close()

    second.get_by_role('button',name='Preview question',exact=True).click()
    expect(live.get_by_role('region',name='Frage 2')).to_be_visible()
    page.locator('#studio-check').click()
    expect(previews).to_have_count(2)
    expect(page.locator('#studio-publish')).to_be_disabled()
    expect(page.locator('#studio-repair')).to_be_disabled()
    library=page.locator('#studio-library-form')
    library.locator('..').locator('summary').click()
    for name, destination in [('book','Map book'),('chapter','Places'),('section','Compass')]:
        library.locator(f'[name="{name}"]').fill(destination)
    page.locator('#studio-save-library').click()
    expect(page.locator('#studio-library-message')).to_contain_text('2 questions saved')
    expect(sync).to_have_text('Added to assessment')
    assert saved==published

    # Copying one published card must not silently re-add both originals or
    # restore an earlier published collection on Undo.
    second.get_by_role('button',name='Copy to new draft',exact=True).click()
    expect(cards).to_have_count(1)
    expect(first.locator('select').first).to_be_focused()
    expect(page.locator('#studio-draft-title')).to_be_editable()
    expect(page.locator('#studio-published-note')).to_be_hidden()
    expect(page.locator('#studio-undo-draft')).to_be_disabled()
    expect(live.get_by_role('region',name='Frage 1')).to_be_visible()
    expect(sync).to_have_text('Saved')
    # A copy is a new draft, so the teacher approves it again.
    copied={k:v for k,v in published['document']['questions'][1].items() if k!='approved'}
    assert saved['document']=={'title':'','questions':[copied]}
    expect(approved(first)).not_to_be_checked()
    approved(first).check()
    expect(sync).to_have_text('Saved')
    expect(first.get_by_role('button',name='Duplicate',exact=True)).to_be_enabled()
    first.get_by_label('Alternate answer',exact=True).first.fill('New alternate')
    expect(approved(first)).not_to_be_checked()
    page.locator('#studio-undo-draft').click()
    expect(approved(first)).to_be_checked()
    expect(first.get_by_label('Alternate answer',exact=True).first).to_have_value(ORIGINAL[0][1])
    # Undo steps back through the new approval too, and no further.
    page.locator('#studio-undo-draft').click()
    expect(approved(first)).not_to_be_checked()
    expect(page.locator('#studio-undo-draft')).to_be_disabled()
    approved(first).check()
    expect(sync).to_have_text('Saved')
    first.get_by_role('button',name='Crop from worksheet').click()
    crop=page.get_by_role('dialog',name='Crop from worksheet')
    expect(crop.get_by_role('status')).to_contain_text('local-map.png')
    crop.get_by_role('button',name='Cancel').click()
    page.locator('#studio-check').click()
    expect(previews).to_have_count(1)
    expect(page.locator('#studio-publish')).to_be_enabled()
    page.close()
    teacher_keys(context)
    assert not errors, errors
    context.close()


if __name__=='__main__':
    with sync_playwright() as playwright:
        browser=getattr(playwright,os.environ.get('BROWSER','chromium')).launch()
        exercise(browser,page_html())
        browser.close()
    print('Studio figure copies, reordered pins, independent trials and published assignment rows passed.')
