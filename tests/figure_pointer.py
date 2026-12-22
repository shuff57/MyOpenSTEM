"""Shared browser test for loss of pointer capture mid-drag."""


def interrupted_drag(page, marker, dx=50, dy=-35, start=None):
    if not start:
        marker.evaluate("b=>b.scrollIntoView({block:'center',inline:'nearest',behavior:'instant'})")
        box=marker.bounding_box()
        start=box['x']+box['width']/2,box['y']+box['height']/2
    # Release after one preview step. In Firefox, releasing over the picture
    # can also dispatch a trusted click to the common ancestor.
    marker.evaluate("""el=>{
        window.captureLost=false;
        el.addEventListener('pointerdown',e=>{
            el.addEventListener('lostpointercapture',()=>window.captureLost=true,{once:true});
            el.addEventListener('pointermove',()=>el.releasePointerCapture(e.pointerId),{once:true});
        },{once:true});
    }""")
    x,y=start
    page.mouse.move(x,y)
    page.mouse.down()
    page.mouse.move(x+dx,y+dy,steps=5)
    page.mouse.up()
    assert page.evaluate('window.captureLost'), 'Did not release a captured pointer'
