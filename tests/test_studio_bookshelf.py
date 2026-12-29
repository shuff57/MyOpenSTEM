"""Offline unit and Chromium tests. All reader inputs live in a temporary Git repository."""

import hashlib
import json
from io import BytesIO
from pathlib import Path
import struct
import subprocess
import sys
import tempfile
import unittest
import zlib

from bs4 import BeautifulSoup, Comment
from PIL import Image

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / "util"))
import studio_bookshelf as shelf
from studio_shelf_svg import Skip, alternative, context, hide_styled_content, illustration, utf16_length

PAGE = "docs/demo/chapter-0-lab/0.1_private_fields.html"
LINK = "../../demo/chapter-0-lab/0.1_private_fields.html"
INDEX = "docs/shelf/demo/index.html"
HISTORICAL = "shelf-" + "7" * 20
SVG = """<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 720 330" role="img"
aria-label="Lemon &amp; lime"><title>Fruit</title><desc>Two shapes</desc>
<style>.box {fill:#336699} @media (prefers-reduced-motion: reduce) {.box{opacity:1}}</style>
<!-- discarded annotation -->
<rect class="box" x="10" y="20" width="400" height="200"/>
<text x="25" y="100" fill="#ffffff">Lemon &amp; <tspan>lime</tspan></text></svg>"""
GOALS = """<main><div class="learning-objectives"><ul>
<li>Compare <code>x</code>, <em>y</em> &amp; z.</li><li>Compare x, y &amp; z.</li>
<li>Line<br>break</li>
<li class="answer">PRIVATE1</li><li>Mixed <span hidden>PRIVATE2</span></li>
<li><script>PRIVATE3</script></li><li>student name PRIVATE4</li>
<li><a href="https://invalid.example">PRIVATE5</a></li>
</ul></div></main>"""


def tag(markup=SVG):
    return BeautifulSoup(markup, "html.parser").svg


def entry(num="0.1", link=LINK, **kwargs):
    return {"title": "Local labels", "num": num, "read": link, "built": True, **kwargs}


def save(path, data):
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(data, encoding="utf-8")


def sha_files(root):
    return {p.relative_to(root): hashlib.sha256(p.read_bytes()).hexdigest()
            for p in root.rglob("*") if p.is_file()}


class ReaderTests(unittest.TestCase):
    def setUp(self):
        self.reader = shelf.Reader.__new__(shelf.Reader)
        self.reader.blobs = {PAGE: ("oid", 0), "docs/other/0.1.html": ("oid", 0)}

    def test_current_reader_links(self):
        for link in (LINK, LINK + "?v=08#part", LINK[5:], LINK[:-5],
                     LINK.replace("private", "%70rivate")):
            with self.subTest(link=link):
                self.assertEqual(self.reader.resolve("demo", link), PAGE)
        path = "docs/student-success/0.1.html"
        self.reader.blobs[path] = ("oid", 0)
        self.assertEqual(self.reader.resolve("student-success", "/student-success/0.1"), path)

    def test_path_boundary(self):
        for link in ("", None, 3, "https://invalid.test/book", "//invalid.test/book", "file:/etc/passwd",
                     "../../other/0.1.html", "../../../demo/0.1.html", "../../demo/../other/0.1.html",
                     "../../demo/%2e%2e/other/0.1.html", "../../demo/a%2fb.html", "../../demo/x\\y",
                     "../../demo/%255csecret", "../../demo/./x", "../../demo//x", "../../demo/.x",
                     LINK + "?preview=yes", LINK + "?%70review=yes", LINK.replace("lab", "\0"),
                     LINK.replace("lab", "\n"), "../../demo/0.1_solutions_v2.html",
                     "../../demo/0.1_solutions.html", "../../demo/drafts/0.1.html", "../../demo/404.html"):
            with self.subTest(link=link), self.assertRaises(Skip):
                self.reader.resolve("demo", link)

    def test_full_hash_required(self):
        for name in ("HEAD", "origin/desktop", "abcdef12", "--help", "../private"):
            with self.assertRaisesRegex(ValueError, "full local commit"):
                shelf.Reader(ROOT, name)

    def test_hidden_content_is_not_an_objective(self):
        row = {}
        self.assertEqual(shelf.objectives(BeautifulSoup(GOALS, "html.parser"), row),
                         ["Compare x, y & z.", "Line break"])
        self.assertEqual(sum(row["objective_skips"].values()), 6)
        for hidden in ('hidden', 'aria-hidden="true"', 'inert', 'style="display:none"',
                       'style="display:/**/none"', 'style="opacity:0.0"', r'style="d\69 splay:none"',
                       'class="solution-content"', 'id="answer-key"', 'data-solution="true"'):
            soup = BeautifulSoup(f"<section {hidden}>{GOALS}</section>", "html.parser")
            self.assertEqual(shelf.objectives(soup, {}), [], hidden)
        nested = '<div class="learning-objectives"><li>Visible<span class="exercise">Hidden</span></li></div>'
        self.assertEqual(shelf.objectives(BeautifulSoup(nested, "html.parser"), {}), [])

    def test_stylesheet_hidden_content(self):
        doc = BeautifulSoup('<div class="folded">' + GOALS + "</div>" + SVG, "html.parser")
        hide_styled_content(doc, ["@media screen {.folded,svg text { display:/**/none }}"])
        self.assertEqual(shelf.objectives(doc, {}), [])
        self.assertEqual(context(doc.svg), "restricted-context")
        with self.assertRaises(Skip):
            hide_styled_content(doc, ["@import 'separate.css';"])

    def test_nested_hiding_rules_and_grouped_pseudo_elements(self):
        for css in (".learning-objectives { & li { display:none } }",
                    ".learning-objectives { @media screen { opacity: 0 } }",
                    ":is(.learning-objectives li, ::before) {display:none}"):
            with self.subTest(css=css), self.assertRaisesRegex(Skip, "unsupported-visibility-rule"):
                hide_styled_content(BeautifulSoup(GOALS, "html.parser"), [css])
        doc = BeautifulSoup(GOALS, "html.parser")
        hide_styled_content(doc, [":is(details.fold, details.more) > summary::before {opacity:0}"])
        hide_styled_content(doc, ['.unused[data-id="unit::description"] {display:none}'])
        self.assertEqual(len(shelf.objectives(doc, {})), 2)
        hide_styled_content(doc, [".empty::before, :is(.learning-objectives, .lesson) li {display:none}"])
        self.assertEqual(shelf.objectives(doc, {}), [])

    def test_reader_style_can_cross_illustration_boundaries(self):
        other = '<svg><style>.withheld{display:none}</style></svg>'
        doc = BeautifulSoup(other + SVG.replace("<text ", '<text class="withheld" '), "html.parser")
        hide_styled_content(doc, [])
        self.assertEqual(context(doc.find_all("svg")[1]), "restricted-context")
        self.assertIsNone(context(doc.svg))

    def test_inert_styles_do_not_skip_a_reader(self):
        for wrapper in ("template", "noscript"):
            inactive = '<link rel="stylesheet" href="/missing.css"><style>@import "missing";</style>'
            doc = BeautifulSoup(f"<{wrapper}>{inactive}</{wrapper}>" + GOALS, "html.parser")
            hide_styled_content(doc, self.reader.styles(doc, PAGE))
            self.assertEqual(len(shelf.objectives(doc, {})), 2)

    def test_reject_ambiguous_json(self):
        for data in ('{"version":1,"version":2}', '[Infinity]', '[NaN]'):
            with self.assertRaises(ValueError):
                shelf.decode(data)

    def test_reviews_and_references_are_distinct(self):
        self.assertEqual(shelf.kind("0.1", "0.1_preview_of_graphs.html"), "section")
        self.assertEqual(shelf.kind("3.1", "3.1_chapter_review.html"), "review")
        self.assertEqual(shelf.kind("E.1", "E.1_extra.html"), "appendix")
        self.assertEqual(shelf.kind("", "book/Chapter_1_assembled.html"), "assembled")


class SafetyTests(unittest.TestCase):
    def test_sensitive_phrases_split_across_nodes(self):
        extra = ('<text><tspan>Submission</tspan><tspan>note: placeholder</tspan></text>'
                 + '<text>Shape</text>' * 4)
        with self.assertRaisesRegex(Skip, "sensitive-label"):
            illustration(tag(SVG.replace("</svg>", extra + "</svg>")))
        svg = tag(SVG.replace("<title>Fruit", '<title id="a">Student')
                  .replace("<desc>Two shapes", '<desc id="b">name'))
        svg["aria-labelledby"] = "a b"
        with self.assertRaisesRegex(Skip, "sensitive-label"):
            illustration(svg)
        soup = BeautifulSoup('<div class="learning-objectives"><li><b>Uploaded</b><i>by</i> X</li></div>',
                             "html.parser")
        self.assertEqual(shelf.objectives(soup, {}), [])

    def test_reject_active_and_failed_art(self):
        for extra in (
            '<script>1</script>', '<foreignObject><span>Hidden</span></foreignObject>',
            '<image href="data:image/png;base64,AAAA"/>', '<a href="https://invalid.test"/>',
            '<use href="//invalid.test"/>', '<use href="#missing"/>',
            '<g id="loop"><use href="#loop"/></g>', '<g id="dup"/><line id="dup"/>',
            '<animate attributeName="x"/>', '<rect onclick="x"/>', '<path fill="url(//invalid.test)"/>',
            '<text data-secret="omit">Label</text>', '<g aria-hidden="true"><text>hidden</text></g>',
            '<text class="answer">Hidden</text>', '<text>Answer key</text>',
            '<desc>Student submitted a diagram.</desc>', '<desc>Mermaid source: placeholder</desc>',
            '<desc>Student-submitted diagram.</desc>', '<desc>Submission note: placeholder</desc>',
            '<text style="display:none">Hidden</text>', '<g data-student-id="1"/>',
            '<style>@import "site";</style>', '<style>@font-face { font-family: other }</style>',
            '<style>.x { background: image-set("x" 1x) }</style>',
            '<style>.x { fill:u\\72l(https://invalid.test) }</style>',
            '<style>.x { --mix:url("//invalid.test") }</style>',
            '<rect style="fill:url(&quot;https://invalid.test&quot;)"/>',
            '<svg><title>nested</title></svg>',
            '<linearGradient id="abcdef"/><rect fill="url(#abcdef)"/>',
            '<path id="abcdef"/><use href="#abcdef"/>',
            '<g class="exercise"><text>Later step</text></g>',
            '<g id="exercise"><text>Later step</text></g>',
            '<g class="problemset"><text>Later step</text></g>',
            '<g class="questionSet"><text>Later step</text></g>',
            '<g class="exerciseSection"><text>Later step</text></g>',
            '<g role="assessment"><text>Later step</text></g>',
            '<g>Internal note</g>',
            '<text data-position="later">Later step</text><style>text[data-position]{display:none}</style>',
            '<style>#abcdef{text-anchor:middle}</style><text id="abcdef">Label</text>',
            '<text>Match #abcdef</text>',
            '<g aria-labelledby="absent"/>',
        ):
            with self.subTest(extra=extra), self.assertRaises(Skip):
                illustration(tag(SVG.replace("</svg>", extra + "</svg>")))

    def test_only_local_fragment_links(self):
        extra = '<defs><path id="p" d="M0 0h1"/></defs><use href="#p"/>'
        illustration(tag(SVG.replace("</svg>", extra + "</svg>")))

    def test_editor_colors_must_be_paint(self):
        raw = '<svg viewBox="0 0 700 250" aria-label="Label"><style>#abcdef{text-anchor:middle}</style>' \
              '<text id="abcdef">Label</text></svg>'
        with self.assertRaisesRegex(Skip, "ambiguous-color-reference"):
            illustration(tag(raw))
        css = "text{--ink:#abcdef;fill:var(--ink)}"
        illustration(tag(raw.replace("#abcdef{text-anchor:middle}", css)))
        for style in ('fill="var(--ink,#abcdef)"', 'style="fill:var(--ink,#abcdef)"',
                      'fill="rgb(from #abcdef r g b)"', 'fill="hsl(from #abcdef h s l)"'):
            illustration(tag(SVG.replace('fill="#ffffff"', style)))
        for style in ('fill="rgb(#abcdef)"', 'fill="var(ink,#abcdef)"', 'style="fill:rgba(#abcdef)"'):
            with self.subTest(style=style), self.assertRaisesRegex(Skip, "ambiguous-color-reference"):
                illustration(tag(SVG.replace('fill="#ffffff"', style)))

    def test_scope_rejects_keys_and_exercises(self):
        for outer in ("<details>", '<div id="answerKey">', '<section class="teacher-only">',
                      '<div class="problem-set">', '<form>', '<aside>', '<div class="draft">'):
            with self.subTest(outer=outer):
                self.assertTrue(context(tag(outer + SVG)))

    def test_dimensions_and_legacy_identity(self):
        legacy = tag()
        for comment in legacy.find_all(string=lambda x: isinstance(x, Comment)):
            comment.extract()
        image = illustration(tag())
        legacy["viewBox"] = legacy.attrs.pop("viewbox")
        self.assertEqual(image.key, "shelf-" + hashlib.sha256(str(legacy).encode()).hexdigest()[:20])
        self.assertEqual(image.height, 413)  # Math.round(412.5), not Python's round-to-even
        self.assertEqual(image.motion, "authored-reduced")
        self.assertIn("@media all", image.markup)
        for box in ("NaN 0 700 300", "0 0 100 40", "0 0 inf 12", "0 0 120 490", "0 0 500 0", "0 0 300"):
            with self.subTest(box=box), self.assertRaises(Skip):
                illustration(tag(SVG.replace("0 0 720 330", box)))

    def test_internal_annotations_do_not_reuse_a_privileged_source(self):
        svg = tag(SVG.replace("<rect", '<rect data-figure="private note"'))
        legacy = tag(str(svg))
        legacy["viewBox"] = legacy.attrs.pop("viewbox")
        art = illustration(svg)
        self.assertNotEqual(art.key, "shelf-" + hashlib.sha256(str(legacy).encode()).hexdigest()[:20])
        self.assertEqual(art.key, illustration(tag()).key)
        self.assertNotIn("private note", art.markup)
        self.assertNotIn("discarded annotation", art.markup)

    def test_aria_labelledby(self):
        svg = tag(SVG.replace("<title>", '<title id="name">').replace("<desc>", '<desc id="extra">'))
        svg["aria-labelledby"] = "name extra"
        self.assertEqual(illustration(svg).label, "Fruit Two shapes")

    def test_alt_fallback_is_not_a_cut_off_word(self):
        svg = tag()
        svg["aria-label"] = "Fruit"
        self.assertEqual(alternative(svg), ("Two shapes", "desc"))
        svg["aria-label"] = "Short sentence. " + "\N{LEMON}" * 250
        svg.desc.string = "a" * 501
        self.assertEqual(alternative(svg), ("Short sentence.", "aria-label-sentences"))
        self.assertGreater(utf16_length(svg["aria-label"]), 500)
        with self.assertRaises(Skip):
            illustration(tag('<svg viewBox="0 0 200 110"></svg>'))

    def test_still_descriptions_retain_source_without_playback_instructions(self):
        pulse = tag(SVG.replace("Lemon &amp; lime", "Pulse width is 4 ms."))
        self.assertEqual(illustration(pulse).label, "Pulse width is 4 ms.")
        for action in ("pulses", "flashes", "moves", "appears"):
            ring = tag(SVG.replace("Lemon &amp; lime", f"Two rings. The ring {action}."))
            with self.subTest(action=action):
                self.assertEqual(illustration(ring).label, "Two rings.")
        color = "Two rings. The outer ring appears blue."
        self.assertEqual(illustration(tag(SVG.replace("Lemon &amp; lime", color))).label, color)
        visible = '<text>Length</text><text>Width</text>' + '<text>42</text>' * 4
        svg = tag(SVG.replace("Lemon &amp; lime", "Two axes. The line fades in.")
                  .replace("Two shapes", "A chart. The arrow sweeps across.")
                  .replace("</svg>", visible + "</svg>"))
        art = illustration(svg)
        self.assertTrue(art.label.startswith("Two axes."))
        self.assertIn("Length and Width", art.label)
        self.assertNotIn("42", art.label)
        self.assertNotIn("fades", art.label)
        self.assertIn("fades", art.markup)
        self.assertTrue(art.label_source.endswith("-still-with-labels"))
        self.assertLessEqual(utf16_length(art.label), 500)

    def test_motion_has_its_own_id_and_editor_still(self):
        source = SVG.replace("@media (prefers-reduced-motion: reduce) {.box{opacity:1}}",
                             ".box{animation:a 4s infinite} @keyframes a {from{opacity:0}to{opacity:1}}")
        art = illustration(tag(source))
        self.assertEqual(art.motion, "final-frame")
        self.assertTrue(art.label.startswith("Final frame. "))
        original = tag(source)
        original["viewBox"] = original.attrs.pop("viewbox")
        self.assertNotEqual(art.key, "shelf-" + hashlib.sha256(str(original).encode()).hexdigest()[:20])
        with shelf.Renderer() as renderer:
            xml, png, _ = renderer.render(art)
            with Image.open(BytesIO(png)) as im:
                self.assertEqual(im.getpixel((100, 70)), (51, 102, 153, 255))
                self.assertEqual(im.getpixel((0, 0)), (255, 255, 255, 255))
            self.assertEqual(renderer.render(art, xml)[:2], (xml, None))
            with self.assertRaisesRegex(ValueError, "source mismatch"):
                renderer.render(art, "<svg/>")
            hidden = illustration(tag(SVG.replace(".box {", "text {display:none} .box {")))
            with self.assertRaisesRegex(Skip, "hidden-svg-label"):
                renderer.render(hidden)
            # An initial hidden animation state that is visible in the
            # authored still should be accepted.
            revealed = illustration(tag(SVG.replace(".box {", "text {opacity:0} .box {")
                                        .replace(".box{opacity:1}", "text{opacity:1}")))
            xml, _, controls = renderer.render(revealed)
            self.assertEqual(controls["labels"], 2)
            self.assertIn("@media all", xml)
            root = illustration(tag(SVG.replace(".box {", "svg:root text{display:none} .box {")))
            with self.assertRaisesRegex(Skip, "hidden-svg-label"):
                renderer.render(root)
            for hidden in ('<text fill="transparent">Later</text>',
                           '<text fill-opacity="0">Later</text>',
                           '<text x="950" y="30">Later</text>',
                           '<defs><text>Later</text></defs>'):
                art = illustration(tag(SVG.replace("</svg>", hidden + "</svg>")))
                with self.subTest(hidden=hidden), self.assertRaisesRegex(Skip, "hidden-svg-label"):
                    renderer.render(art)
            document = BeautifulSoup(SVG.replace(".box {", "svg{opacity:0} .box {")
                                     .replace(".box{opacity:1}", "svg{opacity:1}"), "html.parser")
            hide_styled_content(document, [])
            self.assertIsNone(context(document.svg))
            renderer.render(illustration(document.svg))
            wrapper = SVG.replace('fill="#ffffff">Lemon &amp; <tspan>', 'fill="none"><tspan fill="#abcdef">')
            self.assertEqual(renderer.render(illustration(tag(wrapper)))[2]["labels"], 1)
        no_preference = source.replace(".box{animation:a 4s infinite}",
                                       "@media (prefers-reduced-motion:no-preference){.box{animation:a 4s infinite}}")
        self.assertEqual(illustration(tag(no_preference)).motion, "motion-disabled")


class StageTests(unittest.TestCase):
    """Exercise the real CLI, pinned blobs, browser, files and exit status."""

    def git(self, *args):
        return subprocess.check_output(["git", "-C", str(self.book), "-c", "user.name=Fixture",
                                        "-c", "user.email=fixture@example.invalid", "-c", "commit.gpgsign=false",
                                        "-c", "core.hooksPath=/dev/null", *args], text=True).strip()

    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        self.book = self.root / "book"
        self.base = self.root / "base"
        self.out = self.root / "stage"
        self.book.mkdir()
        self.git("init", "-q")
        page = self.book / PAGE
        save(page, GOALS + SVG * 2 + '<details class="solution">' + SVG + "</details>"
             + '<img src="PRIVATE6"><svg role="img"><image href="PRIVATE7"/></svg>')
        (page.parent / "0.8.html").symlink_to(page)
        save(self.book / "docs/demo/0.2_chapter_review.html", "<main></main>")
        save(self.book / "docs/demo/attribution.html", GOALS + SVG)
        save(self.book / "docs/demo/A.1_appendix.html", GOALS + SVG)
        rows = [
            [0, "Lab", [entry("", LINK[:-5]), entry(), entry(), entry("0.2", "../../demo/0.2_chapter_review.html"),
                        entry("0.3", "../../demo/0.3.html"), entry("0.4", "/demo/private/0.4.html"),
                        entry("0.5", "https://invalid.example/PRIVATE8"), entry("0.6", None),
                        entry("0.7", "/demo/0.7.html", built=False),
                        entry("0.8", "../../demo/chapter-0-lab/0.8.html")], {}],
            ["", "Extra", [entry("A.1", "/demo/A.1_appendix.html"), entry("", "/demo/attribution.html")]],
        ]
        save(self.book / INDEX, "<script>\nconst UNITS = " + json.dumps(rows) + ";\n</script>")
        self.git("add", "docs")
        self.git("commit", "-qm", "Synthetic shelf")
        self.rev = self.git("rev-parse", "HEAD")
        page.write_text("PRIVATE9")  # Stale working tree must never be read.
        self.metadata = {"vershion": {"schema": 2, "contract": "v1"}, "other": ["ok"]}
        self.generator = ["Beam", "Design", "A beam", {"height": ["Size", "number", "1..4", 2,
                                                                    {"type": "number", "step": 1}]}]
        self.native = ["Light", "Design", "Light", {}]
        catalog = {**self.metadata, "sections": [["STALE", "", "", [], []]],
                   "figures": {HISTORICAL: ["OLD", "Demo", "STALE", {}], "beam": self.generator,
                               "native-light": self.native}}
        save(self.base / "vershion.lock.json", '{"ids": {}}\n')
        save(self.base / f"sources/{HISTORICAL}.json", json.dumps(SVG))
        for name in (HISTORICAL, "beam"):
            Image.new("RGB", (4, 4), color="white").save(self.base / f"{name}.png")
        payload = BytesIO()
        Image.new("RGB", (4, 4), color="orange").save(payload, format="PNG")
        identity = "vs-" + hashlib.sha256(payload.getvalue()).hexdigest()
        self.current = self.base / (identity + ".png")
        self.current.write_bytes(payload.getvalue())
        self.metadata["figureImages"] = {"beam": identity}
        save(self.base / "catalog.json", json.dumps({**catalog, **self.metadata}))

    def invoke(self, *flags, result=0, out=None, base=None, rev=None):
        cmd = [sys.executable, ROOT / "util/studio_bookshelf.py",
               "--bookshelf", self.book, "--revision", rev or self.rev,
               "--base", base or self.base, "--output", out or self.out, *flags]
        proc = subprocess.run(cmd, capture_output=True, text=True, timeout=45)
        self.assertEqual(proc.returncode, result, proc.stderr + proc.stdout)
        self.assertNotIn("PRIVATE", proc.stderr + proc.stdout)
        return proc.stdout + proc.stderr

    def test_modes_evidence_and_preservation(self):
        before = sha_files(self.base)
        self.assertIn("dry run", self.invoke())
        self.assertFalse(self.out.exists())
        self.invoke("--write")
        self.assertEqual(self.out.stat().st_mode & 0o777, 0o700)
        self.assertEqual(sha_files(self.base), before)
        stage = self.out / "studio"
        current = sha_files(stage)
        for name, sha in before.items():
            if name.name != "catalog.json":
                self.assertEqual(sha, current[name])
        catalog = json.loads((stage / "catalog.json").read_text())
        for k, v in self.metadata.items():
            self.assertEqual(catalog[k], v)
        self.assertEqual(catalog["figures"]["beam"], self.generator)
        self.assertEqual(catalog["figures"]["native-light"], self.native)
        self.assertNotIn(HISTORICAL, catalog["figures"])
        self.assertNotIn("STALE", str(catalog))
        self.assertEqual(len(catalog["sections"]), 2)
        course, chapter, _, goals, ids = catalog["sections"][0]
        self.assertEqual((course, chapter, len(goals), len(ids)), ("Demo", "0 · Lab", 2, 1))
        self.assertEqual(catalog["sections"][1][-1], ids)
        key = ids[0]
        self.assertEqual(catalog["figures"][key], ["Lemon & lime", "Demo", "0.1 Local labels", {}])
        with Image.open(stage / f"{key}.png") as im:
            self.assertEqual(im.size, (900, 413))
        svg = json.loads((stage / f"sources/{key}.json").read_text())
        self.assertNotIn("discarded annotation", svg)
        self.assertIn("Lemon &amp;", svg)
        for file in self.out.rglob("*.json"):
            self.assertNotIn("PRIVATE", file.read_text())
        report = json.loads((self.out / "report.json").read_text())
        self.assertEqual(report["revision"], self.rev)
        self.assertEqual(report["history_only"], [HISTORICAL])
        self.assertEqual(report["controls"][key]["labels"], 2)
        self.assertEqual(report["courses"]["demo"]["status"], {
            "indexed": 2, "duplicate-link": 1, "no-objective-or-illustration": 1,
            "missing-or-nonregular": 2, "restricted-path": 1, "unsafe-link": 1,
            "no-read-link": 1, "not-built-or-private": 1, "reference-only": 2,
        })
        self.assertEqual(report["pages"][1]["svg_skips"],
                         {"duplicate-svg": 1, "restricted-context": 1, "missing-viewbox": 1})
        self.assertEqual(report["pages"][1]["illustrations"], [
            {"position": 1, "id": key, "status": "indexed"},
            {"position": 2, "id": key, "status": "duplicate-svg"},
            {"position": 3, "status": "restricted-context"},
            {"position": 4, "status": "missing-viewbox"},
        ])
        hashes = sha_files(self.out)
        self.assertIn("clean:", self.invoke("--check"))
        self.assertEqual(sha_files(self.out), hashes)
        self.invoke("--write", result=2)
        other = self.root / "again"
        self.invoke("--write", out=other, base=stage)
        self.assertEqual(sha_files(other / "studio"), current)
        (self.out / "report.json").write_text("{}")
        (stage / f"{HISTORICAL}.png").unlink()
        (stage / "PRIVATE-EXTRA.txt").write_text("omit")
        self.assertIn("1 missing, 1 changed, 1 unexpected", self.invoke("--check", result=1))
        self.assertFalse((stage / f"{HISTORICAL}.png").exists())

    def test_no_in_place_git_or_symlink_writes(self):
        for path in (self.book / "output", self.base, self.base / "nested", ROOT / "unexpected"):
            with self.subTest(path=path):
                self.invoke("--write", out=path, result=2)
        self.out.symlink_to(self.root / "missing")
        self.invoke("--write", result=2)
        self.assertFalse((self.root / "missing").exists())
        (self.base / "other.png").symlink_to(self.base / "beam.png")
        self.assertRaises(ValueError, shelf.base_files, self.base)
        (self.base / "other.png").unlink()
        (self.base / f"{HISTORICAL}.png").unlink()
        self.assertRaises(ValueError, shelf.base_files, self.base)

    def test_private_descriptions_are_pinned_and_do_not_modify_artwork(self):
        self.invoke("--write")
        original = self.out / "studio"
        catalog = json.loads((original / "catalog.json").read_bytes())
        key = catalog["sections"][0][4][0]
        corrections = self.root / "labels.json"
        updated = self.root / "with-descriptions"
        description = "Two shapes side by side, shaded green and yellow."
        save(corrections, json.dumps({"revision": self.rev, "descriptions": {key: description}}))
        self.invoke("--write", "--descriptions", corrections, out=updated)
        self.invoke("--check", "--descriptions", corrections, out=updated)
        images = sha_files(original)
        changed = sha_files(updated / "studio")
        self.assertEqual(images.keys(), changed.keys())
        self.assertEqual([p.name for p in images if images[p] != changed[p]], ["catalog.json"])
        catalog["figures"][key][0] = description
        self.assertEqual(json.loads((updated / "studio/catalog.json").read_bytes()), catalog)
        report = json.loads((updated / "report.json").read_bytes())
        self.assertEqual(report["controls"][key]["alt"], "private-description")
        self.assertEqual(report["controls"][key]["original_alt"], "aria-label")
        self.assertNotIn(description, str(report))
        manifest = json.loads((updated / "manifest.json").read_bytes())
        self.assertEqual(manifest["inputs"]["descriptions"], hashlib.sha256(corrections.read_bytes()).hexdigest())
        save(corrections, json.dumps({"revision": self.rev, "descriptions": {key: "Two shapes."}}))
        self.invoke("--check", "--descriptions", corrections, out=updated, result=1)
        save(corrections, json.dumps({"revision": self.rev, "descriptions": {HISTORICAL: "Unavailable"}}))
        self.invoke("--descriptions", corrections, result=2)

    def test_description_file_requires_safe_current_strings(self):
        path = self.root / "labels.json"
        for value in ("", "   ", "PRIVATE <img>", "Submission note: PRIVATE", "Student-submitted diagram",
                      "Submission\u2011note: PRIVATE", "Uploaded\u2013by X", "Submitted\u2014by X",
                      "//example.invalid/path", "ftp://example.invalid/path", "See www.example.invalid",
                      "See (//example.invalid)", "See //host/path", "//host", "mailto:private", "X\x1fY",
                      "student name PRIVATE", "http://invalid.test", "a" * 501, None, [], "\N{LEMON}" * 251):
            save(path, json.dumps({"revision": self.rev, "descriptions": {HISTORICAL: value}}))
            with self.subTest(value=value), self.assertRaises(ValueError):
                shelf.read_descriptions(path, self.rev)
        valid = "Using integer division, a//b and a // b match a //b. Another example is (a + 1)//2."
        save(path, json.dumps({"revision": self.rev, "descriptions": {HISTORICAL: valid}}))
        self.assertEqual(shelf.read_descriptions(path, self.rev)[0], {HISTORICAL: valid})
        save(path, json.dumps({"revision": "1" * 40, "descriptions": {HISTORICAL: "Two shapes."}}))
        self.invoke("--write", "--descriptions", path, result=2)
        self.assertFalse(self.out.exists())

    def test_invalid_index_fails_without_stage(self):
        save(self.book / INDEX, "const UNITS = runReader();")
        self.git("commit", "-qam", "Invalid literal")
        self.invoke("--write", rev=self.git("rev-parse", "HEAD"), result=2)
        self.assertFalse(self.out.exists())

    def test_only_executable_index_literals(self):
        index = self.book / INDEX
        valid = index.read_text()
        for data in ("<!--" + valid + "-->", valid.replace("<script>", "<script>/*").replace("</script>", "*/</script>"),
                     valid.replace("<script>", '<script type="text/plain">'), f"<template>{valid}</template>",
                     valid.replace("<script>", "<script nomodule>")):
            save(index, data)
            self.git("commit", "-qam", "Inactive index")
            reader = shelf.Reader(self.book, self.git("rev-parse", "HEAD"))
            with self.assertRaises(ValueError):
                list(reader.units(INDEX))

    def test_committed_stylesheet_not_dirty_checkout(self):
        css = self.book / "docs/data.css"
        save(css, ".folded {display:none}")
        self.git("add", "docs/data.css")
        self.git("commit", "-qm", "Add reader stylesheet")
        css.write_text("")
        reader = shelf.Reader(self.book, self.git("rev-parse", "HEAD"))
        document = BeautifulSoup('<link rel="stylesheet" href="../../data.css?v=3">'
                                 '<section class="folded">' + GOALS + "</section>", "html.parser")
        hide_styled_content(document, reader.styles(document, PAGE))
        self.assertEqual(shelf.objectives(document, {}), [])
        for href in ("https://invalid.example/data.css", "../../missing.css", "../../../../other.css"):
            document.link["href"] = href
            with self.assertRaises(Skip):
                list(reader.styles(document, PAGE))

    def test_wrong_length_hex_ref_not_a_pin(self):
        ref = "d" * (64 if len(self.rev) == 40 else 40)
        self.git("branch", ref)
        with self.assertRaisesRegex(ValueError, "object format"):
            shelf.Reader(self.book, ref)

    def test_decode_legacy_png_payload(self):
        path = self.base / f"{HISTORICAL}.png"
        raw = bytearray(path.read_bytes())
        pos = raw.index(b"IDAT")
        size = int.from_bytes(raw[pos - 4:pos])
        raw[pos + 4] = 0
        crc = zlib.crc32(raw[pos:pos + size + 4])
        raw[pos + size + 4:pos + size + 8] = struct.pack(">I", crc)
        path.write_bytes(raw)
        with self.assertRaises(OSError):
            shelf.base_files(self.base)

    def test_mapped_images_must_exist_and_match_their_digest(self):
        self.current.write_bytes((self.base / "beam.png").read_bytes())
        with self.assertRaisesRegex(ValueError, "immutable figure image"):
            shelf.base_files(self.base)
        self.current.unlink()
        with self.assertRaisesRegex(ValueError, "immutable figure image"):
            shelf.base_files(self.base)


if __name__ == "__main__":
    unittest.main()
