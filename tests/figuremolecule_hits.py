"""Exercise visible atom choices through the real offline scoring and autosave path."""
import os

from playwright.sync_api import expect, sync_playwright

from figure_autosave import bind, flush, native
from figuremolecule_native_browser import PAIR, action, atom, boot, field


def task(name, target):
    return dict(PAIR, molecule=name, showLonePairs=True, points=10, criteria=[
        dict(check='shape', weight=1), dict(check='pair', weight=9, target=target)])


def orient(board, steps):
    stage = board.locator('.fm-stage')
    stage.press('Home')
    for key in steps:
        stage.press('Arrow' + key)
    stage.evaluate("el=>el.scrollIntoView({block:'center',behavior:'instant'})")


def measured(board, kind):
    # Use the painted SVG geometry independently of the player's hit logic.
    # Taking the element at the tap pixel also detects scroll clipping.
    return board.locator('.fm-scene').evaluate("""(svg,kind)=>{
        const disk=c=>{
            const local=new DOMPoint(c.cx.baseVal.value,c.cy.baseVal.value);
            const p=local.matrixTransform(c.getScreenCTM());
            return {x:p.x,y:p.y,r:c.r.baseVal.value*svg.getScreenCTM().a};
        };
        const ball=i=>disk(svg.querySelector('[data-atom="'+i+'"] circle[fill^=url]'));
        const point=(x,y)=>[Math.round(x),Math.round(y)];
        const d=(a,b)=>Math.hypot(a.x-b.x,a.y-b.y);
        if (kind==='dot') {
            const outer=ball(4);
            for (const dot of svg.querySelectorAll('.fm-lone circle')) {
                const c=disk(dot), pos=point(c.x,c.y);
                if (d(c,outer)<21 && document.elementFromPoint(...pos)?.closest('.fm-lone')) return pos;
            }
            throw Error('The visible dot should be close to atom 4');
        }
        const front=ball(1), back=ball(2);
        if (d(front,back)+back.r>=front.r || svg.querySelector('[data-badge="2"]'))
            throw Error('Atom 2 should be fully covered by atom 1');
        if (kind==='face') return point(front.x,front.y);
        if (kind==='badge') {
            const p=disk(svg.querySelector('[data-badge="1"] circle'));
            return point(p.x,p.y);
        }
        for(let j=0;j<24;j++) {
            const t=j*Math.PI/12;
            const p=point(front.x+19.9*Math.cos(t),front.y+19.9*Math.sin(t));
            if (Math.hypot(p[0]-front.x,p[1]-front.y)>front.r+1 &&
                document.elementFromPoint(...p)===svg) return p;
        }
        throw Error('Missing open space beside the foreground atom');
    }""", kind)


def lone_pair(page):
    q = task('XeF4', 90)
    history = []
    box, board = boot(page, native(q, []))
    bind(page)
    flush(page)
    field(board, 'Molecular shape').select_option('8')
    history.append(flush(page, 0))
    for i in (1, 4):
        atom(board, i).press('Space')
        history.append(flush(page, 0))
    saved = native(q, history)
    assert saved['credit'] == 1
    box, board = boot(page, saved)
    bind(page)
    flush(page)
    orient(board, ['Up', 'Up', 'Right', 'Right'])
    page.touchscreen.tap(*measured(board, 'dot'))
    expect(box).to_have_value(saved['value'])
    expect(action(board, 'Undo answer')).to_be_disabled()
    assert not page.evaluate('changes')
    flush(page)
    # An intentional edit and its undo must still produce real, distinct grades.
    atom(board, 4).press('Enter')
    history.append(flush(page, 0))
    assert native(q, history)['credit'] == .1
    action(board, 'Undo answer').press('Enter')
    history.append(flush(page, 0))
    assert native(q, history)['credit'] == 1


def overlap(page):
    q = task('SF4', 102)
    box, board = boot(page, native(q, []))
    bind(page)
    flush(page)
    for kind in ['near', 'face', 'badge']:
        orient(board, ['Up']*4)
        page.touchscreen.tap(*measured(board, kind))
        expect(box).to_have_value('-,-,-,1,-,-')
        assert flush(page, 0)['qn0'] == box.input_value()
        action(board, 'Undo answer').press('Enter')
        flush(page, 0)
    # Keyboard choices still reach an obscured atom without turning the model.
    orient(board, ['Up']*4)
    for n in [1, 2]:
        board.locator('.fm-stage').press(str(n))
        saved = flush(page, 0)
    expect(box).to_have_value('-,-,-,1,2,-')
    assert native(q, [saved])['credit'] == .9


def enlarged(page):
    # The screen transform in some engines omits the host's CSS zoom.
    # Locate the painted circles through their boxes, independently of CTM.
    box, board = boot(page, native(task('XeF4', 90), []))
    for scale in (1.25, 1.5, 2):
        board.evaluate('(el, scale) => el.style.zoom = scale', scale)
        orient(board, ['Up', 'Up', 'Right', 'Right'])
        dots, face = board.evaluate("""el=>{
            function center(node){
                const r=node.getBoundingClientRect(), x=r.x+r.width/2, y=r.y+r.height/2;
                return node.parentNode.contains(document.elementFromPoint(x,y)) ? [x,y] : null;
            }
            return [Array.from(el.querySelectorAll('.fm-lone circle'),center).filter(Boolean),
                center(el.querySelector('[data-atom="4"] circle[fill^=url]'))];
        }""")
        assert dots and face, (scale, dots, face)
        for point in dots:
            page.touchscreen.tap(*point)
        expect(box).to_have_value('')
        assert not page.evaluate('changes.splice(0)')
        page.touchscreen.tap(*face)
        expect(box).to_have_value('-,-,-,4,-,-')
        action(board, 'Undo answer').press('Enter')
        expect(box).to_have_value('')
        page.evaluate('changes.splice(0)')

    # A quarter-width drag should be two 30-degree keyboard steps,
    # including when the surrounding lesson is magnified.
    page.set_viewport_size({'width':360,'height':390})
    stage = board.locator('.fm-stage')
    centers = """el=>[...el.querySelectorAll('[data-atom]')].map(g=>{
        const c=g.querySelector('circle[fill^=url]');
        return [+g.dataset.atom,c.cx.baseVal.value,c.cy.baseVal.value];
    }).sort((a,b)=>a[0]-b[0])"""
    stage.press('Home')
    stage.press('Shift+ArrowRight')
    stage.press('Shift+ArrowRight')
    expected = stage.evaluate(centers)
    stage.press('Home')
    stage.evaluate("el=>el.scrollIntoView({block:'center',behavior:'instant'})")
    rect = stage.bounding_box()
    assert 220 <= rect['width'] <= 500
    x, y = round(rect['x']+rect['width']/3), round(rect['y']+rect['height']/2)
    page.mouse.move(x,y)
    page.mouse.down()
    page.mouse.move(x+round(rect['width']/4),y,steps=5)
    page.mouse.up()
    actual = stage.evaluate(centers)
    assert expected and len(actual)==len(expected)
    assert all(i==j and abs(x-u)<2 and abs(y-v)<2 for (i,x,y),(j,u,v) in zip(expected,actual))
    expect(box).to_have_value('')
    assert not page.evaluate('changes')


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for width, height in [(280, 390), (320, 250)]:
            page = browser.new_page(viewport=dict(width=width, height=height), offline=True,
                                    has_touch=True, reduced_motion='reduce')
            errors = []
            page.on('pageerror', lambda error: errors.append(str(error)))
            lone_pair(page)
            overlap(page)
            enlarged(page)
            assert not errors, errors
            print(width, height, 'molecule dots, overlapping atoms, keyboard, Undo and saved grades passed')
            page.close()
        browser.close()
