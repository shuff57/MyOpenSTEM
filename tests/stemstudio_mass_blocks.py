"""One confirmed worksheet, private rounded mass choices and no external requests."""
from copy import deepcopy
import os
from pathlib import Path
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright
from stemstudio_activity_browser import ROOT, page_html
from stemstudio_rounded_mass import php
from stemstudio_table_modes import native_modes

ACTION='Review mass and neutron pairs'
PROMPT='Use your periodic table to complete the chart.'


def fixture(total=101):
    # Two actual importer blocks, with a repeated worked row. Some element
    # labels are themselves answers, never available as printed row names.
    items = php(r"""
        $text="Use your periodic table to complete the chart.\nName of element | Element symbol | Mass number | Atomic number | Protons | Neutrons | Electrons";
        $text.="\nHydrogen | H | 1 | 1 | 1 | 0 | 1";
        $answers=[];
        foreach (explode(' ','He Li Be B C N O F Ne Na Mg Al Si P S Ar K Ca Sc Ti V Cr') as $i=>$s) {
            $n=$i+1;
            $atom=stemStudioLetteredElement($s);
            $z=$atom['number'];
            $m=(int)round(stemStudioFormulaMass($s));
            $unknown=in_array($n,[3,7,16,18,19,20,22],true);
            $given=[$n===16||$n===18?0:1,$unknown?4:2];
            if ($n>8 && $n<=17) $given[]=6;
            $row=[$atom['name'],$s,$m,$z,$z,$m-$z,$z];
            foreach ($row as $c=>$v) {
                if (in_array($c,$given,true)) continue;
                $answers[]=$unknown&&in_array($c,[2,5],true)?'?':(string)$v;
                $row[$c]='___';
            }
            $text.="\n".implode(' | ',$row);
        }
        $key=stemStudioTableReference(stemStudioSourceResponseTable($text),$answers);
        $total=json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR);
        $source=['worksheetImport'=>true,'type'=>'essay','title'=>'Elements',
            'sourcePage'=>1,'sourceLabel'=>'Demo · Chart 1','points'=>$total??1,
            'prompt'=>$text,'tableCells'=>$answers,'referenceKey'=>$key];
        if ($total!==null) $source['sourceTablePoints']=true;
        $items=stemStudioTableBlocks($source);
        echo json_encode(stemStudioNormalizeDraft(['questions'=>$items])['questions'],JSON_THROW_ON_ERROR);
    """,total)
    expected={101:[76,25],None:[76,25],7:[5,2],1:[1,1]}
    assert len(items)==2 and [q['points'] for q in items]==expected[total]
    assert [len(proposals(q)) for q in items]==[3,4]
    for i,q in enumerate(items):
        assert q['prompt']==PROMPT
        q.update(verified=True,answerVerified=True,approved=True,verification='Old review',answerCheck='Old',
                 sourceCheck={'version':1},answerSeal='PRIVATE SEAL',rubric='Teacher notes | 1')
        # Existing shares already in the saved source must survive the review.
        for data in (q['table']['rows'],q['table']['roundedSource']):
            first=proposals(q)[0]
            data[first][2]['weight']=i+2
            data[first][5]['weight']=i+3
    return items


def proposals(q):
    return [r for r,row in enumerate(q['table']['rows'])
            if isinstance(row[2],dict) and 'roundedSuggestion' in row[2]]


def held_tables(tables):
    # None of the estimates is an answer yet. Preserve the uploaded data
    # and previous check evidence until the teacher actually edits it.
    return [dict(q,approved=False,verified=False,answerVerified=False,verification='') for q in tables]


def native_check(items):
    return php(r"""
        require_once 'includes/stemstudiotrial.php';
        $qs=json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR);
        $draft=stemStudioNormalizeDraft(['questions'=>$qs]);
        $held=stemStudioCheckDraft($DBH,$draft,true);
        $out=[];
        foreach ($draft['questions'] as $index=>$q) {
            $q['approved']=true;
            $check=stemStudioCheckDraft($DBH,['questions'=>[$q]],true)[0];
            if (isset($check['error'])) throw new RuntimeException($check['error']);
            $cells=stemStudioTableAnswerCells($q);
            $post=[]; $wrong=[]; $targets=[];
            foreach ($cells as $i=>$cell) {
                if (!in_array($cell['col'],[2,5],true)) continue;
                $targets[$i]=[$cell['row'],$cell['col']];
                $field='qn'.(1000+$i);
                $post[$field]=$cell['answer']!==''?$cell['answer']:'Needs review';
                $wrong[$field]='999';
            }
            $out[]=['held'=>isset($held[$index]['error']),'scored'=>$check['scoredParts'],
                'stable'=>$draft['questions'][$index]===$qs[$index],
                'html'=>$check['html'],'targets'=>$targets,
                'trial'=>stemStudioTrial($DBH,$q,$post,true)['parts'],
                'wrong'=>stemStudioTrial($DBH,$q,$wrong,true)['parts']];
        }
        echo json_encode($out,JSON_THROW_ON_ERROR);
    """,items)


def verify(source, updated, selected, score=False):
    assert len(source)==len(updated)==2
    for i,(old,new,automatic) in enumerate(zip(source,updated,selected)):
        assert new['prompt'].startswith(old['prompt'])
        assert ('standard atomic weight' in new['prompt']) == bool(automatic)
        assert not any(new.get(k) for k in ('sourceCheck','answerSeal','answerCheck','verified','answerVerified','approved','verification'))
        for key in ('title','points','sourcePage','sourceLabel','sourceWarning','rubric'):
            assert old[key]==new[key]
        expected=deepcopy(old['table']['rows'])
        for r in proposals(old):
            for c in (2,5):
                cell=expected[r][c]
                suggested=cell.pop('roundedSuggestion')
                if r in automatic:
                    cell['answer']=suggested
                else:
                    cell['grading']='written'
        assert new['table']=={'rows':expected,'sourceRows':old['table']['sourceRows']}
    if not score:
        return
    reports=native_check(updated)
    for i,(old,new,automatic,result) in enumerate(zip(source,updated,selected,reports)):
        assert result['held'] and result['stable'], result.keys()
        fields=sum(isinstance(c,dict) for row in old['table']['rows'] for c in row)
        assert result['scored']==fields-2*(len(proposals(old))-len(automatic))
        assert len(result['trial'])==fields
        assert abs(sum(t['points'] for t in result['trial'])-old['points'])<.00001
        assert ('standard atomic weight' in result['html'])==bool(automatic)
        assert not any(t in result['html'] for t in ['PRIVATE SEAL','roundedSuggestion','roundedSource','Teacher notes',
                                                      'sourceLinks','sourceGroups'])
        table=new['table']['rows']
        total=sum(c.get('weight',1) for row in table for c in row if isinstance(c,dict))
        for key,(r,c) in result['targets'].items():
            if r not in proposals(old): continue
            trial=result['trial'][int(key)]
            expected=new['points']*table[r][c].get('weight',1)/total
            assert abs(trial['points']-expected)<.00001,(trial['points'],expected)
            assert trial['credit']==(1 if r in automatic else None)
            assert result['wrong'][int(key)]['credit']==(0 if r in automatic else None)
    print('native ·',sum(r['scored'] for r in reports),'automatic and',
          sum(len(r['trial'])-r['scored'] for r in reports),'written, exact shares and private keys passed')


def boundaries(page,source):
    """Check the private file, header, examples, exact ranges and unmodified estimates."""
    page.evaluate("""async source=>{
        const {mountMassBlocks}=await import('/javascript/stemstudio-mass-blocks.js?v=1');
        function offered(change,kind) {
            const questions=structuredClone(source);
            change?.(questions);
            const [item]=questions;
            const upload={},another={};
            const state={draft:{questions,published:kind==='published'}};
            const editor={confirmedSource:q=>kind==='unlinked'?null:
                kind==='other' && q!==item?another:upload};
            const root=document.createElement('div');
            const card=document.createElement('fieldset');
            root.append(card);
            const tools=document.createElement('div');
            card.append(tools);
            mountMassBlocks({root,item,card,wrap:tools,tools,state,editor,byId:()=>root,
                button:(text,parent)=>{const b=document.createElement('button');parent.append(b);return b;}});
            const result=!tools.querySelector('button').hidden;
            card.dispatchEvent(new Event('studio-remove'));
            return result;
        }
        if (!offered()) throw Error('Missing intact table');
        for (const kind of ['published','unlinked','other'])
            if (offered(null,kind)) throw Error('Incorrect ownership '+kind);
        const changes=[
            qs=>qs.reverse(),
            qs=>qs.push(structuredClone(qs[1])),
            qs=>qs.splice(1,0,{type:'essay'}),
            qs=>qs[1].sourcePage++,
            qs=>qs[1].sourceLabel='Other worksheet section',
            qs=>qs[1].table.sourceRows.first++,
            qs=>{qs[1].table.sourceRows.first--;qs[1].table.sourceRows.last--;},
            qs=>qs[0].table.sourceRows.last--,
            qs=>delete qs[1].table.sourceRows,
            qs=>qs[1].table.rows[2][5].weight=7,
            qs=>qs[0].table.rows[2][0].answer='Different',
            qs=>qs[1].table.rows[2][2].grading='written',
            qs=>qs[0].prompt+=' Use a different convention.',
            qs=>{for(const q of qs) q.table.roundedDirections=q.prompt='Use the periodic table without rounding.';},
            qs=>{for(const rows of [qs[1].table.rows, qs[1].table.roundedSource]) rows[1][2]='Other example';},
            qs=>{for(const rows of [qs[1].table.rows, qs[1].table.roundedSource]) rows[0][0]='Different label';},
            qs=>{for(const rows of [qs[1].table.rows, qs[1].table.roundedSource]) rows[2][5].grading='written';},
            qs=>{for(const rows of [qs[1].table.rows, qs[1].table.roundedSource]) rows[2][5].roundedSuggestion='999';}
        ];
        changes.forEach((change,i)=>{if(offered(change))throw Error('Unsafe grouped table '+i);});
    }""",source)


def saved_source(document, sign=False, separate=False):
    """Round-trip the real import membership and draft storage without a live course."""
    return php(r"""
        require_once 'includes/stemstudioimportrequest.php';
        $CFG['GEN']['filesigsecret']=[hash('sha256','Synthetic table source fixture')];
        [$source,$sign,$separate]=json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR);
        if ($sign) {
            $source['sourceLinks']=[];
            $uploads=$separate?array_chunk($source['questions'],1):[$source['questions']];
            foreach ($uploads as $cards) {
                $upload=['questions'=>$cards];
                stemStudioRememberSource($upload,'same test file bytes',false,1,1,4,9);
                $source['sourceLinks'][]=$upload['sourceLinks'][0];
            }
        }
        $draft=stemStudioRetainSourceLinks(stemStudioNormalizeDraft($source),$source['sourceLinks']??[]);
        $DBH->exec("CREATE TABLE imas_stemstudio (assessmentid INTEGER,ownerid INTEGER,kind TEXT,revision INTEGER,document TEXT,modified INTEGER)");
        $DBH->exec("INSERT INTO imas_stemstudio VALUES (4,9,'draft',1,'{}',0)");
        stemStudioSave($DBH,4,9,'draft',1,$draft);
        $doc=stemStudioLoad($DBH,4,9,'draft')['document'];
        if (stemStudioReconnectGroups($doc,4,10) || stemStudioReconnectGroups($doc,5,9))
            throw new LogicException('Table membership changed owner.');
        echo json_encode([$doc,stemStudioReconnectGroups($doc,4,9)],JSON_THROW_ON_ERROR);
    """,[document,sign,separate])


def signed_reopen(browser,width,source):
    from stemstudio_plot_copy import load_questions
    page,_,errors=load_questions(browser,width,[])
    initial={'title':'Chart','questions':source}
    signed,groups=saved_source(initial,True)
    split,distinct=saved_source(initial,True,separate=True)
    assert [g['indices'] for g in groups]==[[0,1]] and [g['indices'] for g in distinct]==[[0],[1]]
    assert [q['points'] for q in signed['questions']]==[5,2]
    changed=deepcopy(signed)
    changed['questions'][1]['points']+=1
    edited,remaining=saved_source(changed)
    assert [g['indices'] for g in remaining]==[[0]]
    revision=0
    state=[split,distinct]

    def serve(route):
        nonlocal revision
        req=route.request
        action=parse_qs(urlsplit(req.url).query)['action'][0]
        if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
        if action=='load':
            return route.fulfill(json={'draft':{'document':state[0],'revision':revision},'sourceGroups':state[1],
                'tableModes':native_modes(state[0])[0],'worksheet':{'document':None,'revision':0},
                'courseBooks':[],'coursePdfs':[],'settings':{'revision':0,'document':{
                'grading':False,'rubricOverrides':{},'hints':'none','rubric':'','hintNotes':''}}})
        if action=='autosave':
            data=req.post_data_json
            assert data['revision']==revision
            state[:]=saved_source(data['draft'])
            revision+=1
            return route.fulfill(json={'revision':revision,'tableModes':native_modes(state[0])[0]})
        return route.fallback()

    page.route('**/course/stemstudio-api.php*',serve)
    cards=page.locator('#studio-draft-questions > fieldset')
    launch=page.get_by_role('button',name=ACTION+' (7 rows)')
    dialog=page.get_by_role('dialog',name=ACTION)
    sync=page.locator('#studio-sync')
    for source_doc,membership,count in [(split,distinct,0),(signed,[],0),(edited,remaining,0),(signed,groups,2)]:
        state[:]=[source_doc,membership]
        page.reload()
        expect(cards).to_have_count(2)
        expect(launch).to_have_count(count)
        expect(page.locator('details[data-rounded-mass]')).to_have_count(2)
        expect(cards.first.get_by_label('I checked the source')).to_be_disabled()
    assert not revision
    launch.first.click()
    expect(dialog).to_contain_text('Question 1 · 5 points · 79 shares')
    expect(dialog).to_contain_text('Question 2 · 2 points · 30 shares')
    expect(dialog).to_contain_text('0 automatic estimates · 14 written answers')
    dialog.get_by_role('checkbox',name='Use rounded estimates for all').check()
    dialog.get_by_role('checkbox',name='Worksheet row 8 ·').uncheck()
    expect(dialog).to_contain_text('12 automatic estimates · 2 written answers')
    dialog.get_by_role('checkbox',name='I checked the estimates').check()
    dialog.get_by_role('button',name='Apply grading').click()
    expect(sync).to_have_text('Saved')
    updated=state[0]['questions']
    assert revision==1 and not state[1] and state[0]['sourceLinks']==signed['sourceLinks']
    assert [q['points'] for q in updated]==[5,2]
    verify(source,updated,[[4,17],proposals(source[1])],score=True)
    page.locator('#studio-undo-draft').click()
    expect(sync).to_have_text('Saved')
    expect(launch).to_have_count(2)
    assert state[1]==groups
    page.locator('#studio-redo-draft').click()
    expect(sync).to_have_text('Saved')
    assert state[0]['questions']==updated
    page.reload()
    expect(cards).to_have_count(2)
    expect(launch).to_have_count(0)
    expect(cards.first.get_by_label('I checked the source')).not_to_be_checked()
    expect(cards.nth(1).get_by_label('I checked the source')).not_to_be_checked()
    assert not errors,errors
    page.close()
    print(width,'px · signed source reload, separate uploads, exact seven-point total, Undo and native trial passed')


def exercise(browser, width, source):
    html=page_html().replace(b'disabled>Draft questions from worksheet', b'>Draft questions from worksheet')
    page=browser.new_page(viewport={'width':width,'height':840},has_touch=width<500,service_workers='block')
    page.set_default_timeout(8500)
    errors,saves,uploads=[],[],[]
    page.on('pageerror',lambda e:errors.append(str(e)))
    other=dict(type='essay',title='Unrelated',prompt='Describe.',points=1,
               worksheetImport=True,approved=False,referenceKey='Leave untouched.')
    bundle=source+[other]
    legacy=False

    def serve(route):
        req=route.request
        url=urlsplit(req.url)
        if req.url.startswith('blob:https://studio.test/'):
            return route.continue_()
        assert url.hostname=='studio.test'
        if url.path=='/course/stemstudio.php':
            return route.fulfill(content_type='text/html',body=html)
        if url.path=='/course/stemstudio-api.php':
            action=parse_qs(url.query)['action'][0]
            if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
            if action=='load':
                return route.fulfill(json={'draft':{'document':saves[-1] if saves else None,'revision':len(saves)},
                    'tableModes':native_modes(saves[-1])[0] if legacy else [],
                    'worksheet':{'document':None,'revision':0},'courseBooks':[],'coursePdfs':[],
                    'settings':{'revision':0,'document':{'grading':False,'rubricOverrides':{},
                    'hints':'none','rubric':'','hintNotes':''}}})
            if action=='convertWorksheet':
                uploads.append(1)
                return route.fulfill(json={'draft':{'title':'Demo','sourceLabel':'Demo','questions':bundle},
                    'tableModes':native_modes({'questions':bundle})[0] if legacy else [],
                    'usage':{'calls':0,'total':0,'latest':0}})
            if action=='importCost':
                return route.fulfill(json={'usage':{'calls':0,'total':0,'latest':0}})
            if action=='autosave':
                data=req.post_data_json
                assert data['revision']==len(saves)
                saves.append(data['draft'])
                return route.fulfill(json={'revision':len(saves),
                    'tableModes':native_modes(saves[-1])[0] if legacy else []})
            if action=='previewItem':
                return route.fulfill(json={'check':{'points':1,'seeds':[7],'html':'Table'}})
            errors.append(action)
            return route.abort()
        asset=(ROOT/url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    page.route('**/*',serve)
    page.goto('https://studio.test/course/stemstudio.php')
    cards=page.locator('#studio-draft-questions > fieldset')
    dialog=page.get_by_role('dialog',name=ACTION)
    label=ACTION+' (7 rows)'
    button=lambda scope,name:scope.get_by_role('button',name=name,exact=True)
    box=lambda text:dialog.get_by_role('checkbox',name=text)

    def click(scope,name):
        target=button(scope,name)
        target.tap() if width<500 else target.click()

    def saved():
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        assert not errors, errors
        return saves[-1]['questions']

    def fits():
        assert dialog.evaluate('el=>el.scrollWidth<=el.clientWidth+1 && document.body.scrollWidth<=innerWidth+1')

    # Even a second identical upload with the same filename and page must
    # have its own private identity. A draft reload has neither association.
    for i in range(2):
        page.locator('#studio-upload').click()
        form=page.locator('#studio-worksheet-source')
        form.locator('input[type=file]').set_input_files({'name':'periodic.png','mimeType':'image/png',
            'buffer':(ROOT/'img/studio/triangle.png').read_bytes()})
        form.locator('button[type=submit]').click()
        expect(cards).to_have_count(3*(i+1))
        page.locator('#studio-close-compare').click()

    original=saved()
    held=held_tables(source)+[other]
    assert original==held*2 and len(uploads)==2
    for index in (0,1,3,4):
        expect(cards.nth(index).locator('.studio-review-badge')).to_have_text('Needs review')
        expect(cards.nth(index).get_by_label('I checked the source')).to_be_disabled()
    boundaries(page,source)
    expect(button(page,label)).to_have_count(4)
    click(cards.first,label)
    expect(dialog).to_contain_text('Questions 1–2')
    expect(dialog).to_contain_text('Worksheet page 1')
    expect(dialog).to_contain_text('Worksheet row 19')
    expect(dialog).to_contain_text('Table row 2')
    expect(dialog).to_contain_text('2 of 79 shares')
    expect(dialog).to_contain_text('4 of 30 shares')
    expect(dialog).to_contain_text('0 automatic estimates · 14 written answers')
    expect(button(dialog,'Apply grading')).to_be_disabled()
    fits()
    box('Use rounded estimates for all').check()
    expect(dialog).to_contain_text('14 automatic estimates · 0 written answers')
    page.keyboard.press('Escape')
    expect(dialog).to_contain_text('Unsaved changes')
    click(dialog,'Cancel')
    assert saved()==original

    click(cards.nth(1),label)
    box('Use rounded estimates for all').check()
    box('I checked the estimates').check()
    box('Worksheet row 8 ·').uncheck()
    expect(button(dialog,'Apply grading')).to_be_disabled()
    box('Worksheet row 20 ·').uncheck()
    box('Worksheet row 23 ·').uncheck()
    expect(dialog).to_contain_text('8 automatic estimates · 6 written answers')
    expect(dialog).to_contain_text('only for rows 4, 17 of this table')
    expect(dialog).to_contain_text('only for rows 2, 4 of this table')
    expect(dialog).to_contain_text('Include the worked example.')
    expect(dialog).to_contain_text('nearest whole number')
    fits()
    box('I checked the estimates').check()
    click(dialog,'Apply grading')
    updated=saved()
    assert updated[2:]==original[2:]
    verify(source,updated[:2],[[4,17],[2,4]],score=True)
    expect(button(page,label)).to_have_count(2)
    page.locator('#studio-undo-draft').click()
    assert saved()==original
    expect(button(page,label)).to_have_count(4)
    page.locator('#studio-redo-draft').click()
    assert saved()==updated
    page.locator('#studio-undo-draft').click()
    assert saved()==original

    click(cards.first,label)
    box('Use rounded estimates for all').check()
    box('I checked the estimates').check()
    # A sibling changes while the modal is open. No row may be overwritten.
    cards.nth(1).locator('[data-review-field=prompt]').first.evaluate("""input=>{
        input.value='Use the periodic table with different rules.';
        input.dispatchEvent(new Event('input',{bubbles:true}));
    }""")
    click(dialog,'Apply grading')
    expect(dialog).to_contain_text('source changed')
    click(dialog,'Cancel')
    unchanged=saved()
    assert unchanged[0]==original[0] and unchanged[1]['table']==original[1]['table']
    expect(button(page,label)).to_have_count(2)
    page.locator('#studio-undo-draft').click()
    assert saved()==original

    for all_rows in (False,True):
        click(cards.nth(4),label)
        expect(dialog).to_contain_text('Questions 4–5')
        if all_rows:
            box('Use rounded estimates for all').check()
        box('I checked the estimates').check()
        click(dialog,'Apply grading')
        result=saved()
        assert result[:3]==held and result[5:]==[other]
        verify(source,result[3:5],list(map(proposals,source)) if all_rows else [[],[]],score=width==1180)
        page.locator('#studio-undo-draft').click()
        assert saved()==original

    # Reopen one reviewed table and one unresolved table. Only the private
    # File identity disappears. Both cards' choices and weights persist.
    click(cards.first,label)
    box('Worksheet row 4 ·').check()
    box('I checked the estimates').check()
    click(dialog,'Apply grading')
    reviewed=saved()
    verify(source,reviewed[:2],[[4],[]])
    page.reload()
    expect(cards).to_have_count(6)
    expect(button(page,label)).to_have_count(0)
    expect(page.locator('details[data-rounded-mass]')).to_have_count(2)
    expect(cards.first.get_by_label('Prompt',exact=True)).to_have_value(reviewed[0]['prompt'])
    expect(cards.nth(1).get_by_label('Prompt',exact=True)).to_have_value(PROMPT)
    expect(cards.first.get_by_label('Answer, row 4, column 3',exact=True)).to_have_value(
        reviewed[0]['table']['rows'][4][2]['answer'])
    expect(cards.first.get_by_text('2 shares',exact=True)).to_be_visible()
    expect(cards.nth(1).get_by_text('4 shares',exact=True)).to_be_visible()

    # A saved import can still contain proposals made before the worksheet's
    # required format was checked. Retain them for private reference only.
    legacy=True
    bundle=deepcopy(source)
    for q in bundle:
        q['prompt']=q['table']['roundedDirections']=PROMPT+' Show your work.'
    modes,summary=native_modes({'questions':bundle})
    assert sum(len(row) for row in modes)==14 and summary['missingTableKeys']==14
    page.locator('#studio-upload').click()
    form=page.locator('#studio-worksheet-source')
    form.locator('input[type=file]').set_input_files({'name':'periodic.png','mimeType':'image/png',
        'buffer':(ROOT/'img/studio/triangle.png').read_bytes()})
    form.locator('button[type=submit]').click()
    expect(cards).to_have_count(8)
    expect(button(page,label)).to_have_count(0)
    assert saved()[-2:]==held_tables(bundle)
    for reopen in (False,True):
        if reopen:
            page.reload()
            expect(cards).to_have_count(8)
        for i in [6,7]:
            details=cards.nth(i).locator('details[data-rounded-mass]')
            expect(details.locator('summary')).to_have_text('Check grading for these estimates')
            details.locator('summary').click()
            expect(details).to_contain_text('For your reference only')
            expect(details).to_contain_text('choose a written response')
            blocked=button(details,'Use rounded estimates')
            expect(blocked).to_be_disabled()
            blocked.dispatch_event('click')
            row=proposals(bundle[i-6])[0]
            expect(cards.nth(i).get_by_label(f'Answer, row {row}, column 3',exact=True)).to_have_value('')
        # The separately uploaded compatible table is still eligible.
        safe=cards.nth(3).locator('details[data-rounded-mass]')
        expect(safe.locator('summary')).to_contain_text('Review rounded mass estimates')
    assert saves[-1]['questions'][-2:]==held_tables(bundle) and 'reviewEstimate' not in str(saves)
    assert not errors, errors
    page.close()
    print(width,'px · upload boundaries, partial adoption, shares, stale holds, undo and redo passed')


if __name__=='__main__':
    source=fixture()
    supplied=fixture(7)
    assert [q['points'] for q in fixture(None)]==[76,25]
    assert all('Original total 1.' in q['sourceWarning'] and 'new total is 2.' in q['sourceWarning']
               for q in fixture(1))
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            exercise(browser,width,source)
            signed_reopen(browser,width,supplied)
        browser.close()
