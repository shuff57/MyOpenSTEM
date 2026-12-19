"""Check the non-destructive crop editor through the assignment builder."""
import hashlib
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
    html=HTML.replace("id:'cell-diagram'", "id:'"+key+"'").replace(
        "body:JSON.stringify(body)", "body:body instanceof FormData?body:JSON.stringify(body)")
    def respond(route):
        path=urlsplit(route.request.url).path
        if path=='/':
            return route.fulfill(content_type='text/html',body=html)
        if path.startswith('/assessment/qimages/'):
            return route.fulfill(body=saved[path.split('/')[-1][:-4]],content_type='image/png')
        if path=='/saveIllustration':
            body=route.request.post_data_buffer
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
    assert len(saved)==2 and not errors,errors
    pg.close()
    print(width,'px annotated image, cancel, review invalidation, undo, reload and restore passed')


with sync_playwright() as pw:
    browser=pw.chromium.launch()
    for width in (320,800,1180):
        exercise(browser,width)
    browser.close()
