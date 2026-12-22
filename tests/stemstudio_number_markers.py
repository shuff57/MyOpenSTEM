"""Match synthetic numbered crops locally without sending a picture or answers."""
import base64
import os
from playwright.sync_api import expect, sync_playwright
from stemstudio_plot_copy import load_questions

MARKERS = ["3", "4", "5", "7", "8", "10", "11", "12"]
IMAGE = "studio-" + "7" * 64
# Deliberately unrelated to part order. The editor also accepts skipped numbers.
ORDER = [7, 2, 5, 0, 4, 6, 1, 3]
PICTURE = """ids => {
    const canvas=document.createElement('canvas');
    canvas.width=720;
    canvas.height=540;
    const ctx=canvas.getContext('2d');
    ctx.fillStyle='white';
    ctx.fillRect(0,0,720,540);
    ctx.fillStyle='#1d2334';
    ctx.font='32px sans-serif';
    ctx.textAlign='center';
    ctx.textBaseline='middle';
    ctx.beginPath();
    ctx.ellipse(360,270,200,112,0,0,2*Math.PI);
    ctx.stroke();
    const coords={};
    for (const [i,id] of ids.entries()) {
        const x=i===8?360:90+180*(i%4),y=i===8?270:i<4?60:480;
        if (typeof id==='object') {
            // A second, less legible copy competes with one clear marker.
            ctx.save();
            ctx.translate(x,y);
            ctx.rotate(id.angle || 0);
            ctx.fillStyle=id.color || '#1d2334';
            ctx.font=(id.size || 32)+'px sans-serif';
            ctx.fillText(id.number,0,0);
            if (id.leader) ctx.fillRect(-1,10,2,58);
            ctx.restore();
            continue;
        }
        ctx.fillText(id,x,y);
        if (i===8) continue;
        ctx.beginPath();
        ctx.moveTo(x,y+(y<270?38:-38));
        ctx.lineTo((x+360)/2,y<270?220:320);
        ctx.stroke();
        coords[id]=[x/7.2,y/5.4];
    }
    return [canvas.toDataURL(),coords];
}"""


def exercise(browser, width):
    gen = browser.new_page()
    data, coords = gen.evaluate(PICTURE, [MARKERS[i] for i in ORDER])
    gen.close()
    figure = base64.b64decode(data.split(",")[1])
    parts = [dict(type="string", prompt=marker+" ___", blankanswer="Term "+marker, points=1)
             for marker in MARKERS]
    original = dict(type="multipart", title="PRIVATE", points=len(parts), worksheetImport=True,
                    approved=True, sourcePage=3, sourceLabel="Sample", prompt="Label each printed number.",
                    diagram=dict(id=IMAGE, alt="An ellipse with eight leaders."), parts=parts)
    page, saves, errors = load_questions(browser, width, [original],
                                        assets={"/assessment/qimages/"+IMAGE+".png":figure})
    # Place answers on the imported question itself. Reviewing or canceling
    # must not change the saved key or its previous approval.
    direct = page.locator(".studio-art").get_by_role("button", name="Suggest pins from printed numbers")
    expect(page.locator(".studio-board img")).to_be_visible()
    direct.click()
    review = page.get_by_role("dialog", name="Review suggested pins")
    rings = review.locator(".studio-number-map span:visible")
    expect(rings).to_have_count(8)
    apply = review.get_by_role("button", name="Use suggested pins")
    expect(apply).to_be_disabled()
    review.get_by_label("Check position").select_option("p5")
    expect(rings).to_have_count(1)
    expect(rings).to_have_attribute("data-marker", MARKERS[5])
    review.get_by_role("button", name="Zoom in").click()
    assert review.evaluate("el=>el.scrollWidth<=el.clientWidth+1")
    review.get_by_role("button", name="Cancel").click()
    expect(page.get_by_label("I checked the source")).to_be_checked()
    assert not saves
    direct.click()
    review.get_by_label("I checked every suggested pin").check()
    apply.click()
    expect(page.get_by_label("I checked the source")).not_to_be_checked()
    expect(page.locator("#studio-sync")).to_have_text("Saved")
    assert len(saves[-1]) == 1 and saves[-1][0]["approved"] is False
    for item, base, marker in zip(saves[-1][0]["parts"], parts, MARKERS, strict=True):
        assert {k:v for k,v in item.items() if k != "pin"} == base
        x, y = coords[marker]
        assert abs(item["pin"]["x"] - x) < 1 and abs(item["pin"]["y"] - y) < 1
    expect(direct).to_have_count(0)
    page.locator("#studio-undo-draft").click()
    expect(direct).to_be_visible()
    expect(page.locator("#studio-sync")).to_have_text("Saved")
    assert all("pin" not in part for part in saves[-1][0]["parts"])
    assert not errors
    page.close()
    page, saves, errors = load_questions(browser, width, [original],
                                        assets={"/assessment/qimages/"+IMAGE+".png":figure})
    page.get_by_role("button", name="Make a diagram labeling copy…").click()
    dialog = page.get_by_role("dialog", name="Label this diagram")
    pins = dialog.locator(".sla-pin:visible")

    def action(name):
        return dialog.get_by_role("button", name=name, exact=True)

    scan = action("Suggest pins from printed numbers")
    expect(scan).to_have_count(0)
    action("Use 8 saved answers").click()
    expect(pins).to_have_count(0)
    expect(scan).to_be_enabled()
    scan.tap() if width == 320 else scan.click()
    expect(pins).to_have_count(8)
    expect(scan).to_have_count(0)
    expect(dialog.get_by_label("I checked each pin")).not_to_be_checked()
    assert not saves
    action("Hide pins").click()
    expect(pins).to_have_count(0)
    dialog.locator("img").click()
    action("Show pins").click()
    expect(pins).to_have_count(8)
    action("Undo").click()
    expect(pins).to_have_count(0)
    expect(scan).to_be_enabled()
    action("Redo").click()
    expect(pins).to_have_count(8)
    assert dialog.evaluate("el=>el.scrollWidth<=el.clientWidth+1")
    assert page.evaluate("document.documentElement.scrollWidth<=innerWidth+1")
    dialog.get_by_label("Image description for students").fill("Eight numbered lines pointing to an ellipse.")
    dialog.get_by_label("I checked each pin").check()
    action("Add labeling question").click()
    expect(page.locator("#studio-sync")).to_have_text("Saved")
    source, added = saves[-1]
    assert source == original and added["approved"] is False and "answerSeal" not in added
    assert added["diagram"]["id"] == IMAGE and added["sourcePage"] == 3
    for item, base, marker in zip(added["parts"], parts, MARKERS, strict=True):
        assert item["blankanswer"] == base["blankanswer"] and item["prompt"] == base["prompt"]
        x, y = coords[marker]
        assert abs(item["pin"]["x"] - x) < 1 and abs(item["pin"]["y"] - y) < 1
    # A teacher's earlier placement must survive when a scan is unavailable.
    page.locator("#studio-draft-questions > fieldset").first.get_by_role(
        "button", name="Make a diagram labeling copy…").click()
    action("Use 8 saved answers").click()
    action("Place at center").click()
    expect(scan).to_have_count(0)
    expect(pins).to_have_count(1)
    action("Undo").click()
    expect(scan).to_be_enabled()
    assert page.evaluate("""async ({ids,drawings})=>{
        const {numberedPins,canMatchNumbers}=await import('/javascript/stemstudio-number-markers.js');
        const impossible=[[],['1','2'],['A','2','3'],['1','1','3'],['0','2','3'],['01','2','3'],['1','2','100']];
        if(impossible.some(canMatchNumbers))return false;
        for(const src of drawings) {
            const image=new Image();
            image.src=src;
            await image.decode();
            if(numberedPins(image,ids)!==null)return false;
        }
        return numberedPins(new Image(),ids)===null;
    }""", dict(ids=MARKERS, drawings=[page.evaluate(PICTURE, ids)[0] for ids in
                                     [[], MARKERS[:-1], MARKERS[:-1]+["3"], MARKERS[:-1]+["19"], MARKERS+["19"],
                                      ["Figure 3"]+MARKERS[1:], ["3 kg"]+MARKERS[1:], ["3°"]+MARKERS[1:],
                                      ["+3"]+MARKERS[1:], MARKERS[:-1]+["1.2"]]]))
    if width == 320:
        # The additional scan is allowed to decline an uncertain map only.
        # The clear positions must remain usable, including upright 6 and 9.
        scan_image = """async ({ids,src})=>{
            const {numberedPins}=await import('/javascript/stemstudio-number-markers.js');
            const image=new Image();
            image.src=src;
            await image.decode();
            return numberedPins(image,ids);
        }"""
        clean = ["9", "2", "6", "3", "10", "4", "5", "7"]
        src, expected = page.evaluate(PICTURE, clean)
        actual = page.evaluate(scan_image, dict(ids=clean, src=src))
        assert actual and len(actual) == len(clean)
        for n, pin in zip(clean, actual, strict=True):
            assert abs(pin["x"]-expected[n][0]) < 1 and abs(pin["y"]-expected[n][1]) < 1
        for competing in [dict(number="3", color="#bbb"), dict(number="3", size=13),
                          dict(number="3", angle=.28), dict(number="3", leader=True),
                          dict(number="10", angle=3.141592653589793)]:
            src, _ = page.evaluate(PICTURE, [*clean, competing])
            assert page.evaluate(scan_image, dict(ids=clean, src=src)) is None, competing
    assert not errors
    page.close()
    print(width, "numbered markers, preserve source, undo, review, missing and ambiguous scans passed")


if __name__ == "__main__":
    with sync_playwright() as api:
        browser = getattr(api, os.environ.get("BROWSER", "chromium")).launch()
        for width in (320, 1180):
            exercise(browser, width)
        browser.close()
