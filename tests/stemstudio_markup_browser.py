"""Check the non-destructive crop editor through the assignment builder."""
import base64
import hashlib
import os
from urllib.parse import urlsplit
from playwright.sync_api import sync_playwright, expect
from stemstudio_figure_browser import HTML, ROOT, PNG


def exercise(browser, width):
    pg=browser.new_page(viewport={'width':width,'height':900},has_touch=True)
    pg.set_default_timeout(4500)
    errors=[]
    pg.on('pageerror', lambda e:errors.append(str(e)))
    key='studio-'+hashlib.sha256(PNG).hexdigest()
    saved={key: PNG}
    html=HTML.replace("id:'cell-diagram'", "id:'"+key+"'")
    if browser.browser_type.name=='webkit':
        # WebKit can omit file bytes from intercepted multipart requests.
        # Retain the actual submitted blob across the local test transport.
        html=html.replace("const api=async(action,body)=>{", """const api=async(action,body)=>{
            if (action==='saveIllustration') window.savedIllustration=body.get('file');
        """)
    def respond(route):
        path=urlsplit(route.request.url).path
        if path=='/':
            return route.fulfill(content_type='text/html',body=html)
        if path.startswith('/assessment/qimages/'):
            return route.fulfill(body=saved[path.split('/')[-1][:-4]],content_type='image/png')
        if path=='/saveIllustration':
            body=route.request.post_data_buffer
            if b'\x89PNG' not in (body or b'') and browser.browser_type.name=='webkit':
                encoded=pg.evaluate("""()=>new Promise((ok,fail)=>{
                    const reader=new FileReader();
                    reader.onload=()=>ok(reader.result.split(',')[1]);
                    reader.onerror=fail;
                    reader.readAsDataURL(window.savedIllustration);
                })""")
                data=base64.b64decode(encoded,validate=True)
                assert data.startswith(b'\x89PNG\r\n') and data.endswith(b'IEND\xaeB\x60\x82')
            else:
                data=body[body.index(b'\x89PNG'):body.index(b'IEND\xaeB\x60\x82')+8]
            assert data[16:24]==PNG[16:24]
            name='studio-'+hashlib.sha256(data).hexdigest()
            saved[name]=data
            return route.fulfill(json={'id':name})
        asset=(ROOT/path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        route.abort()
    pg.route('**/*',respond)
    pg.goto('https://studio.test/')
    button=lambda name: pg.get_by_role('button', name=name,exact=True)
    dialog=pg.locator('.studio-markup')
    button('Edit image').click()
    button('Label').click()
    pg.get_by_label('Label text').fill('Point A')
    button('Move label').press('Shift+ArrowRight')
    assert pg.evaluate('item.verified && changes===0')
    button('Cancel').click()
    assert pg.evaluate('item.verified && changes===0') and len(saved)==1
    button('Edit image').click()
    button('Label').click()
    pg.get_by_label('Label text').fill('Point B')
    button('Move label').press('Shift+ArrowRight')
    button('Arrow').click()
    pg.get_by_label('Dashed').check()
    button('Move end').press('ArrowDown')
    for action in ['Oval','White cover','Line']:
        button(action).click()
        button('Undo').click()
    assert dialog.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
    button('Student preview').tap()
    assert not button('Move end').is_visible()
    before=pg.locator('.mark-board canvas').evaluate('canvas=>canvas.toDataURL()')
    button('Apply image changes').tap()
    expect(dialog).to_have_count(0)
    result=pg.evaluate('item')
    marks=result['diagram']['markup']
    assert result['diagram']['id']!=key and len(saved)==2 and marks['original']==key
    assert len(marks['layers'])==2 and marks['layers'][0]['x']==.55
    assert marks['layers'][1]['dashed'] and marks['layers'][1]['v']==.615
    assert not result['verified'] and result['pin']=={'x':20,'y':25}
    assert 'figureAnswerReview' not in result, 'The worksheet already requires approval'
    pg.evaluate('item.diagram=JSON.parse(JSON.stringify(item.diagram))')
    pg.evaluate('document.querySelector("#studio-draft-questions").innerHTML=""')
    pg.reload()
    pg.evaluate("(data)=>{Object.assign(window.item,data);}",result)
    # The original event closure points at the previous object until the builder mounts again.
    pg.evaluate('startMultipart()')
    button('Edit image').click()
    button('Student preview').click()
    assert pg.locator('.mark-board canvas').evaluate('canvas=>canvas.toDataURL()')==before
    button('Resume editing').click()
    button('Restore original').click()
    button('Apply image changes').click()
    expect(dialog).to_have_count(0)
    assert pg.evaluate('item.diagram.id')==key and not pg.evaluate('item.diagram.markup')
    # A newer edit to an existing object must survive the older dialog.
    button('Edit image').click()
    button('Callout').click()
    pg.evaluate("item.diagram.alt='Newer teacher description'")
    button('Apply image changes').click()
    expect(dialog).to_contain_text('The draft changed')
    assert pg.evaluate('item.diagram.alt')=='Newer teacher description' and not pg.evaluate('item.diagram.markup')
    button('Cancel').click()
    # Refuse to reinterpret unknown saved pointers. Keep their data intact.
    data={'original':key,'layers':[dict(marks['layers'][0],tool='callout',anchor='unknown')]}
    pg.evaluate('markup=>item.diagram.markup=markup',data)
    button('Edit image').click()
    expect(dialog).to_contain_text('These marks could not be opened')
    expect(button('Apply image changes')).to_have_count(0)
    button('Cancel').click()
    assert pg.evaluate('item.diagram.markup')==data
    assert len(saved)==2 and not errors,errors
    # Teacher-authored questions lack the worksheet approval step. Changing
    # the drawing must not leave their old, potentially stale key ready to use.
    pg.reload()
    pg.evaluate("""()=>{
        delete item.worksheetImport;
        Object.assign(item,{number:'5',prompt:'How many arrows point at the cell?'});
        reopenDrawing();
    }""")
    review=pg.locator('[data-review-field="figureAnswers"]')
    button('Edit image').click()
    dialog.get_by_label('Image description for students').fill('Cell cross section')
    button('Apply image changes').click()
    expect(dialog).to_have_count(0)
    assert pg.evaluate('item.diagram.alt==="Cell cross section" && !("figureAnswerReview" in item)')
    button('Edit image').click()
    button('Arrow').click()
    button('Apply image changes').click()
    expect(review).to_be_visible()
    assert pg.evaluate('item.figureAnswerReview===true && item.number==="5" && !!item.pin')
    pg.evaluate('reopenDrawing()')
    review.click()
    assert pg.evaluate('!("figureAnswerReview" in item) && item.number==="5"')
    button('Edit image').click()
    button('Restore original').click()
    button('Apply image changes').click()
    expect(review).to_be_visible()
    assert pg.evaluate('item.diagram.id')==key
    review.click()
    button('Remove figure').click()
    expect(review).to_be_visible()
    assert pg.evaluate('item.figureAnswerReview===true && !item.diagram && !item.pin')
    review.click()
    expect(review).to_have_count(0)
    assert pg.evaluate('!("figureAnswerReview" in item) && item.number==="5"')
    assert not errors,errors
    pg.close()
    print(width,'px annotated image, cancel, review invalidation, Undo, reload, restore and stale data guards passed')


with sync_playwright() as pw:
    browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
    for width in (320,800,1180):
        exercise(browser,width)
    browser.close()
