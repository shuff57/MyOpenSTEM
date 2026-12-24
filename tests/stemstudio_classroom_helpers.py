"""Checks shared by the classroom tests."""
import re
from base64 import b64decode
from io import BytesIO
from PIL import Image
from stemstudio_vector_classroom import pixels as canvas_pixels, same_image


PRIVATE = re.compile(r'bookRecipe|bookReview|private classroom|\.figure\.json', re.I)


def pixels(node,size):
    # WebKit can resolve decode() before the first paint. In that interval
    # a canvas copy can be completely black even for a correct, loaded PNG.
    # Require a stable source across two frames and compare each local
    # preview blob independently with the full, visible raster.
    blob=node.evaluate("""async img=>{
        await img.decode();
        const src=img.currentSrc;
        await new Promise(done=>requestAnimationFrame(()=>requestAnimationFrame(done)));
        if (!src || !img.complete || src!==img.currentSrc) throw Error('Picture changed during display');
        if (!src.startsWith('blob:'+location.origin+'/')) return null;
        const file=await (await fetch(src)).blob();
        return new Promise((done,fail)=>{
            const reader=new FileReader();
            reader.onload=()=>done(reader.result.split(',')[1]);
            reader.onerror=fail;
            reader.readAsDataURL(file);
        });
    }""")
    result=canvas_pixels(node,size)
    if blob:
        same_image(result,Image.open(BytesIO(b64decode(blob,validate=True))).convert('RGB'))
    return result


def public_response(response,hidden):
    assert response.ok and not PRIVATE.search(response.text())
    questions=response.json()['questions']
    for q in (questions.values() if isinstance(questions,dict) else questions):
        if q and hidden:
            assert 'ans' not in q.get('jsparams',{}),'Unreleased response exposed the answer key'
