"""Check magnified graph inputs against real autosaves and scores, offline."""
import os

from playwright.sync_api import expect, sync_playwright
from figure_autosave import bind, flush, native
from figuregrid_browser import mount as mount_grid
from figurepoints_browser import mount as mount_points
from figuresegments_browser import mount as mount_segments
from stemstudio_sketch_browser import LINE, board, button, student


def axis(label, limit):
    return dict(label=label, min=0, max=limit, step=1, divisions=1)


POINTS = dict(type='figurepoints', labels='AB', points=1, prompt='Plot a point.', scoring='point',
              graph=dict(x=axis('Time', 10), y=axis('Distance', 10), locks=[[None, None], [9, 9]]),
              targets=[[2, 7, 1], [9, 9, 1]])
SEGMENTS = dict(type='figurepoints', labels='ABCDE', prompt='Choose the third segment.', points=1,
                graph=dict(mode='segments', pick='one', x=axis('Time', 8), y=axis('Height', 8),
                           vertices=[[0, 8], [2, 6], [4, 4], [6, 2], [8, 0]]),
                targets=[[3, 1]], scoring='all')
GRID = dict(type='figuregrid', title='Outline', prompt='Make the area 75.', points=4,
            grid=[3, 7, 8, 13, 13, 3], solution=[3, 8, 8, 13, 13, 3], showMeasurements=True,
            criteria=[dict(measure='area', tolerance=0, weight=3),
                      dict(measure='perimeter', tolerance=0, weight=1)], partial=True)


def magnify(host, zoom, transform):
    host.evaluate('(el,z)=>el.style.zoom=z', zoom)
    svg = host.locator('svg')
    svg.evaluate("""async (s,t)=>{
        s.parentNode.style.transform=t;
        await new Promise(done=>requestAnimationFrame(()=>requestAnimationFrame(done)));
        s.scrollIntoView({block:'center',behavior:'instant'});
    }""", transform)
    return svg


def location(svg, x, y):
    # A small, temporary circle provides the displayed position independently
    # of getScreenCTM, which can be wrong even at a visible tick intersection.
    return svg.evaluate("""(s,[x,y])=>{
        const c=document.createElementNS(s.namespaceURI,'circle');
        c.setAttribute('r','1'); c.setAttribute('cx',x); c.setAttribute('cy',y);
        s.append(c);
        const r=c.getBoundingClientRect();
        c.remove();
        return [r.left+r.width/2,r.top+r.height/2];
    }""", [x,y])


def check(page, item, mount, selector, zoom, transform):
    page.goto('about:blank')
    mount(page, native(item, []))
    bind(page)
    flush(page)
    host = page.locator(selector)
    box = page.locator('#qn0')
    svg = magnify(host, zoom, transform)
    history = []

    def score(value, credit):
        expect(box).to_have_value(value)
        history.append(flush(page, 0))
        assert history[-1]['qn0'] == value
        saved = native(item, history)
        assert saved['credit'] == credit and saved['value'] == value
        return saved

    if item is POINTS:
        # One tick is 36 units on the 360-unit plotting square.
        page.touchscreen.tap(*location(svg, 72, 108))
        answer = '2,7;9,9'
        score(answer, 1)
        for x in [3,4]:
            svg.press('ArrowRight')
            svg.press('Enter')
            score(f'{x},7;9,9', 0)
        undo = button(host, 'Undo move')
        undo.press('Enter')
        score('3,7;9,9', 0)
        undo.press('Enter')
    elif item is SEGMENTS:
        # Verify the actual browser event landed on CD. A zoomed tap here
        # used to submit DE instead or miss the selection altogether.
        svg.evaluate("s=>s.addEventListener('click',e=>window.tapped=e.target.dataset.segment,{once:true})")
        line = svg.locator('.fseg-line[data-segment=CD]').bounding_box()
        page.touchscreen.tap(line['x']+line['width']/2, line['y']+line['height']/2)
        assert page.evaluate('tapped') == 'CD'
        answer = 'CD'
        score(answer, 1)
        for pair in ['AB', 'DE']:
            host.locator('.fseg-choice[data-segment='+pair+']').press('Space')
            score(pair, 0)
        undo = button(host, 'Undo')
        undo.press('Enter')
        score('AB', 0)
        undo.press('Enter')
    else:
        page.mouse.move(*location(svg, 7, 5.5))
        page.mouse.down()
        page.mouse.move(*location(svg, 8, 5.5), steps=5)
        page.mouse.up()
        answer = '3,8,8,13,13,3'
        score(answer, 1)
        side = host.get_by_role('button', name='Right →')
        side.press('ArrowRight')
        score('3,9,8,13,13,3', .25)
        side.press('ArrowLeft')
    saved = score(answer, 1)
    page.goto('about:blank')
    mount(page, saved)
    expect(box).to_have_value(answer)


def sketch(browser, zoom, transform):
    page, errors, params = student(browser, 320, LINE)
    bind(page, params['0'])
    flush(page)
    area = board(page)
    svg = magnify(area, zoom, transform)
    snap = area.get_by_role('checkbox').first
    snap.check()
    for xy in [(53,77), (173,149)]:
        page.touchscreen.tap(*location(svg, *xy))
    raw = flush(page, 0)['qn0']
    assert raw.startswith(';;;;;;(5,53,77,173,149);;') and '(-3,2),(2,-1)' in raw, raw
    button(area, 'Undo').press('Enter')
    assert flush(page, 0)['qn0'] == ''
    button(area, 'Redo').press('Enter')
    assert flush(page, 0)['qn0'] == raw
    assert not errors, errors
    page.close()


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        page = browser.new_page(offline=True, has_touch=True, reduced_motion='reduce',
                                viewport={'width':320, 'height':480}, device_scale_factor=2)
        errors = []
        page.on('pageerror', lambda exc: errors.append(str(exc)))
        for zoom, transform in [(1,'none'), (1.25,'none'), (2,'none'),
                                (1,'rotate(12deg)'), (2,'rotate(-9deg) skewX(11deg) scale(.9)')]:
            for args in [(POINTS,mount_points,'.fp-board'), (SEGMENTS,mount_segments,'.fseg-board'),
                         (GRID,mount_grid,'.fg-board')]:
                check(page, *args, zoom, transform)
            sketch(browser, zoom, transform)
            print(browser.browser_type.name, zoom, transform, 'points, segments, outline and sketch passed')
        assert not errors, errors
        browser.close()
