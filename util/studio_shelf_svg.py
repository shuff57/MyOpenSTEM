"""Allow only self-contained, labelled illustrations in the private Studio index."""

import base64
import hashlib
import math
import os
import re
from dataclasses import dataclass

from bs4 import Comment
from playwright.sync_api import sync_playwright
import tinycss2


class Skip(ValueError):
    """A stable, non-content reason for the private coverage report."""


# No active elements, links, embedded HTML, images, SMIL or external resources.
TAGS = set("""
    svg title desc style defs g text tspan path rect circle ellipse line polygon
    polyline clippath lineargradient radialgradient stop mask pattern marker use
""".split())
ATTRS = set("""
    class id role xmlns aria-label aria-describedby viewbox width height style
    preserveaspectratio x y x1 y1 x2 y2 cx cy r rx ry dx dy d points transform
    fill fill-opacity fill-rule stroke stroke-width stroke-linecap stroke-linejoin
    stroke-opacity stroke-dasharray stroke-dashoffset opacity color clip-path
    clip-rule mask maskunits marker-end marker-start marker-mid markerunits
    markerwidth markerheight orient refx refy gradientunits gradienttransform
    patternunits patterntransform offset stop-color stop-opacity shape-rendering
    vector-effect text-anchor font-size font-family font-weight font-style
    dominant-baseline textlength lengthadjust pathlength xml:space href
""".split())
PAINT = set("fill stroke clip-path mask marker-end marker-start marker-mid".split())
FRAGMENT = re.compile(r"#[A-Za-z_][A-Za-z0-9_.-]*\Z")
COLOR = re.compile(r"#[a-f0-9]{6}\b", re.I | re.ASCII)
REDUCE = re.compile(r"@media\s*\(prefers-reduced-motion:\s*reduce\)")
PRIVATE = re.compile(
    r"(?<![a-z])(?:answers?|answer[-_ ]?key|solution(?:s|[-_ ]content)?|teacher[-_ ]?only|"
    r"instructor|keys|hidden|private|student[-_ ]?(?:id|name|data)|correct|rubric|draft)(?![a-z])",
    re.I,
)
# Match explicit marking, not legitimate subject terms such as "chemical solution".
SENSITIVE_TEXT = re.compile(
    r"\b(?:answer\s*key|teacher[- ]only|model answer|correct answer|worked solution|"
    r"student (?:id|name|email)|(?:solution|answer)\s*[:=])|"
    r"[\w.+-]+@[\w.-]+\.[a-z]{2,}|<\s*/?\s*[a-z][^<>]*>|[\x00-\x08\x0b\x0c\x0e-\x1f\x7f"
    r"\u202a-\u202e\u2066-\u2069]", re.I,
)


def clean(value):
    return " ".join(value.split())


def utf16_length(value):
    return len(value.encode("utf-16-le")) // 2


def marked(tag):
    """Check an individual element, including reader controls outside the SVG."""
    if tag.name in {"details", "summary", "template", "script", "noscript", "nav",
                    "aside", "button", "form", "footer", "header", "dialog"}:
        return True
    if tag.has_attr("hidden") or tag.has_attr("inert") or tag.get("aria-hidden", "").lower() == "true":
        return True
    if re.search(r"(?:display\s*:\s*none|visibility\s*:\s*hidden|opacity\s*:\s*0(?:\s|;|$))",
                 tag.get("style", ""), re.I):
        return True
    return any(PRIVATE.search(k) or (k in {"class", "id", "role", "data-type", "data-kind"}
                                    and PRIVATE.search(str(v)))
               for k, v in tag.attrs.items())


def context(tag):
    """Do not promote material from answers, exercises, or hidden reader panels."""
    for node in (tag, *tag.parents):
        if marked(node):
            return "restricted-context"
        if re.search(r"\b(?:problem|exercise|quiz|assessment|practice|question)(?:s|\b)",
                     " ".join(node.get("class", [])), re.I):
            return "exercise-context"
    return None


def validate_css(css, ids):
    # Tokenize CSS, including custom properties and nested functions. Checking
    # the raw text for 'url(' alone misses escapes and quoted function values.
    if re.search(r"\\|[\0<]|\b(?:javascript|data|https?|file):|//", css, re.I):
        raise Skip("unsafe-css")
    tokens = tinycss2.parse_component_value_list(css, skip_comments=True)
    while tokens:
        token = tokens.pop()
        if token.type == "error":
            raise Skip("invalid-css")
        if token.type == "at-keyword" and token.lower_value not in {"media", "keyframes"}:
            raise Skip("unsupported-css-rule")
        if token.type == "url":
            if not FRAGMENT.fullmatch(token.value) or token.value[1:] not in ids:
                raise Skip("external-or-missing-reference")
        if token.type == "function":
            if token.lower_name not in {
                "var", "translate", "translatex", "translatey", "scale", "scalex", "scaley",
                "rotate", "skewx", "skewy", "calc", "min", "max", "minmax", "clamp", "matrix",
                "steps", "cubic-bezier", "rgb", "rgba", "hsl", "hsla", "color-mix", "inset",
                "not", "has", "is", "where", "nth-child", "media",
            }:
                raise Skip("unsupported-css-function")
            tokens.extend(token.arguments)
        elif hasattr(token, "content"):
            tokens.extend(token.content)


@dataclass(frozen=True)
class Illustration:
    key: str
    label: str
    label_source: str
    markup: str
    height: int
    motion: str


def alternative(svg, limit=500):
    """Prefer a description over a numbered title, within the student field limit."""
    aria = clean(svg.get("aria-label", ""))
    title = clean(svg.title.get_text()) if svg.title else ""
    desc = clean(svg.desc.get_text()) if svg.desc else ""
    if (aria == title and title.endswith((".", "!", "?")) and desc
            and not desc.startswith(title) and utf16_length(title + " " + desc) <= limit):
        return title + " " + desc, "title-and-desc"
    # Prefer complete sentences from the accessible label over a production
    # note in desc. The full original stays in the SVG.
    for text, source in ((aria, "aria-label"), (desc, "desc")):
        if not text or text == title:
            continue
        if utf16_length(text) <= limit:
            return text, source
        for end in reversed(list(re.finditer(r"[.!?](?=\s|$)", text[:limit + 1]))):
            prefix = text[:end.end()]
            if utf16_length(prefix) <= limit:
                return prefix, source + "-sentences"
    if title and utf16_length(title) <= limit:
        return title, "title"
    raise Skip("missing-safe-label")


def illustration(svg):
    if not svg.get("viewbox"):
        raise Skip("missing-viewbox")
    try:
        x, y, w, h = map(float, svg["viewbox"].replace(",", " ").split())
    except ValueError:
        raise Skip("invalid-viewbox") from None
    if not (all(math.isfinite(v) and abs(v) <= 100000 for v in (x, y, w, h))
            and w > 100 and 0.1 < h / w < 4):
        raise Skip("invalid-viewbox")

    elements = svg.find_all(True, limit=5001)
    if len(elements) > 5000:
        raise Skip("oversize-svg")
    if svg.find("image"):
        raise Skip("embedded-image")
    if svg.find("foreignobject"):
        raise Skip("embedded-html")
    if svg.find("svg"):
        raise Skip("nested-svg")
    ids = {}
    for tag in elements:
        if tag.name not in TAGS:
            raise Skip("unsupported-element")
        if "id" in tag.attrs:
            if tag["id"] in ids:
                raise Skip("duplicate-svg-id")
            ids[tag["id"]] = tag

    for tag in [svg, *elements]:
        if tag is not svg and marked(tag):
            raise Skip("restricted-svg")
        for name, value in tag.attrs.items():
            if name.startswith("data-"):
                if name not in {"data-ellipse", "data-explicit-path", "data-f", "data-figure",
                                "data-figure-plate", "data-fill", "data-g", "data-hydrogens",
                                "data-native-panel", "data-o", "data-panel-views", "data-plot-bounds",
                                "data-position", "data-projection-bounds", "data-projection-panel",
                                "data-symbol", "data-z"}:
                    raise Skip("unsupported-metadata")
            elif name not in ATTRS:
                raise Skip("unsupported-attribute")
            if name == "xmlns" and value != "http://www.w3.org/2000/svg":
                raise Skip("unsupported-namespace")
            if name == "href":
                target = ids.get(value[1:])
                if (tag.name != "use" or not FRAGMENT.fullmatch(value) or target is None
                        or target.name not in {"path", "g", "circle", "rect"} or target.find("use")):
                    raise Skip("external-or-missing-reference")
            elif name == "style" or name in PAINT:
                validate_css(value, ids)
            elif name != "xmlns" and SENSITIVE_TEXT.search(str(value)):
                raise Skip("sensitive-attribute")
        if tag.name == "style":
            validate_css(tag.get_text(), ids)
        elif tag.name in {"title", "desc", "text", "tspan"}:
            if SENSITIVE_TEXT.search(clean(tag.get_text())):
                raise Skip("sensitive-label")
            if tag.name in {"text", "tspan"} and any(utf16_length(t) > 300 for t in tag.strings):
                raise Skip("oversize-label")

    # Reproduce studio_catalog.py's exact pre-freeze hash. Do not derive it
    # from a course name, DOM position or a newly rendered PNG.
    svg["viewBox"] = svg.attrs.pop("viewbox")
    for el in elements:
        el.name = {"lineargradient": "linearGradient", "clippath": "clipPath"}.get(el.name, el.name)
    raw = str(svg)
    if len(raw.encode()) > 512000:
        raise Skip("oversize-svg")
    if SENSITIVE_TEXT.search(" ".join(str(t) for t in svg.find_all(string=lambda s: isinstance(s, Comment)))):
        raise Skip("sensitive-comment")
    # The picker and student view cannot depend on a reader playback script.
    # Keep authored stills. For cumulative loops without one, hold the end
    # of one iteration so arrows and labels are not lost at time zero. A
    # changed rendering gets a distinct ID, preserving the original files.
    css = "\n".join(s.get_text() for s in svg.find_all("style"))
    motion = "static"
    identity = raw
    if REDUCE.search(css):
        motion = "authored-reduced"
        raw = REDUCE.sub("@media all", raw)
    elif re.search(r"@keyframes\b", css, re.I):
        if "no-preference" in css:
            motion, rule = "motion-disabled", "animation:none!important"
        else:
            motion = "final-frame"
            rule = ("animation-duration:1s!important;animation-iteration-count:1!important;"
                    "animation-delay:-1s!important;animation-play-state:paused!important;"
                    "animation-fill-mode:both!important")
        identity = raw = raw.removesuffix("</svg>") + "<style>*{" + rule + "}</style></svg>"
    key = "shelf-" + hashlib.sha256(identity.encode()).hexdigest()[:20]
    prefix = "Final frame. " if motion == "final-frame" else ""
    label, source = alternative(svg, 500 - len(prefix))
    return Illustration(key, prefix + label, source, raw, math.floor(900 * (h / w) + 0.5), motion)


# Never attach source nodes to the live page. Use the same HTML-to-SVG
# namespace conversion and 900px canvas as Studio's original catalog builder.
RENDER = """async ([raw, height, existing]) => {
    const svg = new DOMParser().parseFromString(raw, 'text/html').querySelector('svg');
    if (!svg || [...svg.querySelectorAll('*')].some(e => e.namespaceURI !== svg.namespaceURI))
        return {skip:'invalid-namespace'};
    svg.setAttribute('width', 900);
    svg.setAttribute('height', height);
    const encode = () => new XMLSerializer().serializeToString(svg);
    if (existing !== null && existing === encode()) return {xml:existing};
    svg.style.backgroundColor = 'white';
    const comments = document.createTreeWalker(svg, NodeFilter.SHOW_COMMENT);
    const remove = [];
    while (comments.nextNode()) remove.push(comments.currentNode);
    remove.forEach(n => n.remove());
    for (const node of [svg, ...svg.querySelectorAll('*')]) {
        for (const attr of node.getAttributeNames()) {
            if (attr.startsWith('data-')) node.removeAttribute(attr);
        }
    }
    for (const style of svg.querySelectorAll('style')) {
        style.textContent = style.textContent.replace(/\\/\\*[\\s\\S]*?\\*\\//g, ' ');
    }
    const xml = encode();
    if (existing !== null) return {xml};
    const img = new Image();
    img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(xml);
    await Promise.race([img.decode(), new Promise((_,reject) => setTimeout(reject,5000))]);
    const canvas = document.createElement('canvas');
    canvas.width = 900;
    canvas.height = height;
    canvas.getContext('2d').drawImage(img,0,0);
    return {xml,png:canvas.toDataURL('image/png').split(',')[1]};
}"""


class Renderer:
    """One offline page, no links, scripts from the reader, network or parallel jobs."""

    def __enter__(self):
        self.play = sync_playwright().start()
        try:
            self.browser = self.play.chromium.launch(executable_path=os.environ.get("STUDIO_CHROMIUM"), args=["--disable-background-networking"])
            self.page = self.browser.new_page(offline=True, service_workers="block",
                                              reduced_motion="reduce", color_scheme="light")
            self.page.route("**/*", lambda route: route.abort())
            self.page.set_content("""<meta http-equiv="Content-Security-Policy"
                content="default-src 'none'; img-src data:; style-src 'unsafe-inline'">""")
        except Exception:
            self.play.stop()
            raise
        return self

    def __exit__(self, *exc):
        try:
            self.browser.close()
        finally:
            self.play.stop()

    def render(self, art, existing=None):
        result = self.page.evaluate(RENDER, [art.markup, art.height, existing])
        if "skip" in result:
            raise Skip(result["skip"])
        xml = result["xml"]
        if existing is not None and existing != xml:
            raise ValueError("existing illustration source mismatch: " + art.key)
        labels = self.page.evaluate("""xml => {
            const svg = new DOMParser().parseFromString(xml,'image/svg+xml').documentElement;
            if (svg.localName !== 'svg') return -1;
            return [...svg.querySelectorAll('text,tspan')].flatMap(el => [...el.childNodes])
                .filter(n => n.nodeType === Node.TEXT_NODE && n.textContent.trim()).length;
        }""", xml)
        if labels < 0:
            raise Skip("invalid-xml")
        colors = len(set(COLOR.findall(xml)))
        if not (labels and colors):
            raise Skip("no-label-and-color-controls")
        png = base64.b64decode(result["png"], validate=True) if existing is None else None
        if png is not None and len(png) > 4000000:
            raise Skip("oversize-png")
        return xml, png, {"labels": labels, "colors": colors}
