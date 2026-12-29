"""Allow only self-contained, labelled illustrations in the private Studio index."""

import base64
from collections import Counter, defaultdict
import hashlib
import math
import os
import re
from dataclasses import dataclass
from functools import lru_cache

from bs4 import Comment, NavigableString
from playwright.sync_api import sync_playwright
import soupsieve
import tinycss2


class Skip(ValueError):
    """A stable, non-content reason for the private coverage report."""


# No active elements, links, embedded HTML, images, SMIL or external resources.
TAGS = set("""
    svg title desc style defs g text tspan path rect circle ellipse line polygon
    polyline clippath lineargradient radialgradient stop mask pattern marker use
""".split())
ATTRS = set("""
    class id role xmlns aria-label aria-labelledby aria-describedby viewbox width height style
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
COLOR_PROPERTIES = set("fill stroke color stop-color background background-color".split())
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
    r"(?:student|learner|user)[\s_\u2010-\u2015-]+(?:id|name|email|submission|submitted|uploaded)\b|"
    r"(?:submitted|uploaded)[\s_\u2010-\u2015-]+by\b|submission[\s_\u2010-\u2015-]+notes?\b|"
    r"mermaid source\s*:|"
    r"(?:solution|answer)\s*[:=])|"
    r"[\w.+-]+@[\w.-]+\.[a-z]{2,}|<\s*/?\s*[a-z][^<>]*>|[\x00-\x08\x0b\x0c\x0e-\x1f\x7f"
    r"\u202a-\u202e\u2066-\u2069]", re.I,
)
MOTION_CUE = re.compile(
    r"\b(?:animation|animated|fades? (?:in|out|from|to)|sweeps? (?:over|across|from)|"
    r"(?:arrow|point|highlight|line|box|label|ring) (?:pulses|flashes|moves)|"
    r"(?:arrow|point|highlight|line|box|label) appears|ring appears(?=[.!?]|$)|"
    r"lights? up|playback|replays?|reduced.motion|slides? (?:across|into))\b", re.I,
)


def clean(value):
    return " ".join(value.split())


def utf16_length(value):
    return len(value.encode("utf-16-le")) // 2


def declarations(css):
    return tinycss2.parse_blocks_contents(css, skip_comments=True, skip_whitespace=True)


def hides(nodes):
    """Look through CSS comments and escapes, including hidden CSS variables."""
    for decl in nodes:
        if decl.type != "declaration":
            continue
        prop = decl.lower_name
        if prop not in {"display", "visibility", "content-visibility", "opacity", "font-size"}:
            continue
        tokens = [t for t in decl.value if t.type not in {"whitespace", "comment"}]
        if any(t.type == "function" and t.lower_name == "var" for t in tokens):
            return True
        if prop in {"display", "visibility", "content-visibility"}:
            if any(t.type == "ident" and t.lower_value in {"none", "hidden", "collapse"} for t in tokens):
                return True
        elif any(t.type in {"number", "percentage", "dimension"} and t.value <= 0 for t in tokens):
            return True
    return False


def split_selectors(tokens):
    """Split only at top-level commas, keeping groups inside :is(...) intact."""
    group = []
    for token in tokens:
        if token == ",":
            yield group
            group = []
        else:
            group.append(token)
    yield group


@lru_cache(maxsize=256)
def hiding_selectors(css):
    """Collect potentially hiding rules from any media mode. No CSS is loaded in a page."""
    selectors = []
    rules = [(r, False) for r in tinycss2.parse_stylesheet(css, skip_comments=True, skip_whitespace=True)]
    while rules:
        rule, nested = rules.pop()
        if rule.type == "at-rule":
            if rule.lower_at_keyword == "import":
                raise Skip("unsupported-stylesheet")
            if rule.content and rule.lower_at_keyword not in {"keyframes", "-webkit-keyframes", "font-face"}:
                body = declarations(rule.content)
                if nested and hides(body):
                    raise Skip("unsupported-visibility-rule")
                rules.extend((r, nested) for r in body if r.type in {"at-rule", "qualified-rule"})
        elif rule.type == "qualified-rule":
            body = declarations(rule.content)
            if hides(body):
                if nested:
                    # Resolving CSS nesting without a cascade can expose text.
                    raise Skip("unsupported-visibility-rule")
                for group in split_selectors(rule.prelude):
                    # A top-level pseudo-element cannot select a reader
                    # node, even after :is(). Inside a forgiving selector
                    # list, however, a different arm may select real content.
                    if any(a == ":" and b == ":" for a, b in zip(group, group[1:])):
                        continue
                    # Let the selector parser distinguish quoted strings
                    # from unsupported selectors inside functions.
                    selectors.append(tinycss2.serialize(group).strip())
            rules.extend((r, True) for r in body if r.type in {"at-rule", "qualified-rule"})
    return selectors


def hide_styled_content(soup, styles):
    """Exclude hidden content, even if a rule is loaded from a local reader stylesheet."""
    owners = {selector: None for css in styles for selector in hiding_selectors(css)}
    # An inline SVG's stylesheet also applies to its siblings and the reader.
    # Defer a rule to the standalone still only within its unique owning SVG.
    for style in soup.select("svg style"):
        if style.find_parent(["template", "noscript"]):
            continue
        owner = id(style.find_parent("svg"))
        for selector in hiding_selectors(style.get_text()):
            owners[selector] = owner if owners.get(selector, owner) == owner else None
    groups = defaultdict(list)
    for selector, owner in owners.items():
        groups[owner].append(selector)
    restricted = {}
    for owner, selectors in groups.items():
        try:
            hidden = soupsieve.select(",".join(sorted(selectors)), soup)
        except (soupsieve.SelectorSyntaxError, NotImplementedError):
            raise Skip("unsupported-visibility-rule") from None
        for tag in hidden:
            root = tag if tag.name == "svg" else tag.find_parent("svg")
            if not root:
                restricted[id(tag)] = tag
            elif id(root) != owner and (tag.name in {"text", "tspan", "title", "desc"}
                                        or tag.find(["text", "tspan"])):
                restricted[id(root)] = root
    # Do not mutate the document until all selectors have run.
    for tag in restricted.values():
        tag["hidden"] = ""


def marked(tag):
    """Check an individual element, including reader controls outside the SVG."""
    if tag.name in {"details", "summary", "template", "script", "noscript", "nav",
                    "aside", "button", "form", "footer", "header", "dialog"}:
        return True
    if tag.has_attr("hidden") or tag.has_attr("inert") or tag.get("aria-hidden", "").lower() == "true":
        return True
    if "style" in tag.attrs and hides(declarations(tag["style"])):
        return True
    if tag.get("opacity") == "0" and (tag.name in {"text", "tspan", "svg"} or tag.find("text")):
        return True
    return any(PRIVATE.search(k) or (k in {"class", "id", "role", "data-type", "data-kind"}
                                    and PRIVATE.search(str(v)))
               for k, v in tag.attrs.items())


def exercise(tag):
    markers = " ".join(str(tag.get(k, "")) for k in ("class", "id", "role", "data-type", "data-kind"))
    # Readers also use compound markers such as problemset and exerciseSection.
    return re.search(r"(?<![a-z])(?:problem|exercise|quiz|assessment|practice|question)", markers, re.I)


def context(tag):
    """Do not promote material from answers, exercises, or hidden reader panels."""
    for node in (tag, *tag.parents):
        if marked(node):
            return "restricted-context"
        if exercise(node):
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
            if COLOR.match(token.value):
                raise Skip("ambiguous-color-reference")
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


def paint_colors(svg, elements):
    """The editor replaces hex strings globally. Only count real paint tokens."""
    colors = Counter()

    def collect(tokens):
        tokens = list(tokens)
        while tokens:
            token = tokens.pop()
            if token.type == "hash" and COLOR.fullmatch("#" + token.value):
                colors["#" + token.value] += 1
            elif token.type == "function" and token.lower_name == "var":
                args = [a for a in token.arguments if a.type not in {"whitespace", "comment"}]
                if (len(args) >= 3 and args[0].type == "ident" and args[0].value.startswith("--")
                        and args[1] == ","):
                    tokens.extend(args[2:])
            elif token.type == "function" and token.lower_name == "color-mix":
                tokens.extend(token.arguments)
            elif token.type == "function" and token.lower_name in {"rgb", "rgba", "hsl", "hsla"}:
                args = [a for a in token.arguments if a.type not in {"whitespace", "comment"}]
                # Relative colors have a source paint followed by the three
                # channels. A hex token alone is not a valid RGB channel.
                if len(args) >= 5 and args[0].type == "ident" and args[0].lower_value == "from":
                    tokens.append(args[1])

    for tag in [svg, *elements]:
        for name in COLOR_PROPERTIES & tag.attrs.keys():
            collect(tinycss2.parse_component_value_list(tag[name], skip_comments=True))
        rules = declarations(tag["style"]) if tag.has_attr("style") else []
        if tag.name == "style":
            rules.extend(tinycss2.parse_stylesheet(str(tag.string or ""), skip_comments=True, skip_whitespace=True))
        while rules:
            rule = rules.pop()
            if rule.type in {"qualified-rule", "at-rule"} and rule.content:
                rules.extend(declarations(rule.content))
            elif rule.type == "declaration" and (
                    rule.lower_name in COLOR_PROPERTIES or rule.name.startswith("--")):
                collect(rule.value)
    return colors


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
    if svg.get("aria-labelledby"):
        aria = clean(" ".join(svg.find(id=key).get_text() for key in svg["aria-labelledby"].split()))
        if aria and utf16_length(aria) <= limit:
            return aria, "aria-labelledby"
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


def still_description(svg, motion):
    """Use source wording and visible labels. Never infer relations from pixel positions."""
    prefix = "Final frame. " if motion == "final-frame" else ""
    limit = 500 - len(prefix)
    label, source = alternative(svg, limit)
    if motion != "static" and MOTION_CUE.search(label):
        # Preserve only complete opening sentences before playback instructions.
        # The original accessible text remains in the editable SVG.
        choices = []
        originals = [(label, source)]
        originals.extend((clean(tag.get_text()), tag.name) for tag in svg.find_all(["title", "desc"]))
        for text, basis in originals:
            match = MOTION_CUE.search(text)
            if match or utf16_length(text) > limit:
                end = min(match.start() if match else len(text), limit)
                sentences = [text[:m.end()] for m in re.finditer(r"[.!?](?=\s|$)", text)
                             if m.end() <= end and utf16_length(text[:m.end()]) <= limit]
                text = sentences[-1] if sentences else ""
            if text:
                choices.append((text, basis + "-still"))
        if not choices:
            raise Skip("missing-still-description")
        label, source = max(choices, key=lambda item: len(item[0]))
    # A short caption can omit both axes of a plot or all the stage names.
    # Include compact literal labels in document order when they fit. Omit
    # isolated numbers, which could be mistaken for a series of data points.
    texts = [clean(t.get_text(" ")) for t in svg.find_all("text")]
    if len(texts) >= 6 and (len(label) < 100 or source.endswith("-still")):
        extra = list(dict.fromkeys(t for t in texts if 3 <= len(t) <= 40 and any(c.isalpha() for c in t)
                                  and t.casefold() not in label.casefold() and not MOTION_CUE.search(t)))
        if len(extra) >= 2:
            labels = ", ".join(extra[:-1]) + " and " + extra[-1]
            extended = label + ("" if label.endswith((".", "!", "?")) else ".")
            extended += " Visible labels include " + labels.rstrip(".") + "."
            if utf16_length(extended) <= limit:
                label, source = extended, source + "-with-labels"
    return prefix + label, source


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

    annotations = set()
    for tag in [svg, *elements]:
        if tag is not svg and marked(tag):
            raise Skip("restricted-svg")
        if exercise(tag):
            raise Skip("exercise-context")
        if tag.name not in {"title", "desc", "style", "text", "tspan"} and any(
                isinstance(c, NavigableString) and not isinstance(c, Comment) and c.strip()
                for c in tag.children):
            raise Skip("unexpected-svg-text")
        for name, value in tag.attrs.items():
            if name.startswith("data-"):
                if name not in {"data-ellipse", "data-explicit-path", "data-f", "data-figure",
                                "data-figure-plate", "data-fill", "data-g", "data-hydrogens",
                                "data-native-panel", "data-o", "data-panel-views", "data-plot-bounds",
                                "data-position", "data-projection-bounds", "data-projection-panel",
                                "data-symbol", "data-z"}:
                    raise Skip("unsupported-metadata")
                annotations.add(name)
            elif name not in ATTRS:
                raise Skip("unsupported-attribute")
            if name == "xmlns" and value != "http://www.w3.org/2000/svg":
                raise Skip("unsupported-namespace")
            if name in {"aria-labelledby", "aria-describedby"} and any(
                    key not in ids or ids[key].name not in {"title", "desc", "text", "tspan"}
                    for key in value.split()):
                raise Skip("unresolved-accessible-label")
            if name == "href":
                target = ids.get(value[1:])
                if (tag.name != "use" or not FRAGMENT.fullmatch(value) or target is None
                        or target.name not in {"path", "g", "circle", "rect"} or target.find("use")):
                    raise Skip("external-or-missing-reference")
                if COLOR.match(value):
                    raise Skip("ambiguous-color-reference")
            elif name == "style" or name in PAINT or name in COLOR_PROPERTIES:
                validate_css(value, ids)
            elif name != "xmlns" and SENSITIVE_TEXT.search(str(value)):
                raise Skip("sensitive-attribute")
        if tag.name == "style":
            validate_css(tag.get_text(), ids)
        elif tag.name in {"title", "desc", "text", "tspan"}:
            # Studio edits literal text nodes. A description can also join
            # adjacent spans with spaces, making a different phrase visible.
            if any(SENSITIVE_TEXT.search(clean(tag.get_text(sep))) for sep in ("", " ")):
                raise Skip("sensitive-label")
            if tag.name in {"text", "tspan"} and any(utf16_length(t) > 300 for t in tag.strings):
                raise Skip("oversize-label")

    # Reproduce studio_catalog.py's exact pre-freeze hash. Do not derive it
    # from a course name, DOM position or a newly rendered PNG.
    svg["viewBox"] = svg.attrs.pop("viewbox")
    for el in elements:
        el.name = {"lineargradient": "linearGradient", "clippath": "clipPath"}.get(el.name, el.name)
    original = str(svg)
    if len(original.encode()) > 512000:
        raise Skip("oversize-svg")
    # Strip internal annotations before hashing or looking up a legacy pair.
    # A previously published, annotated version must remain intact for drafts,
    # but it must not be promoted back into search by a compatibility shortcut.
    for comment in svg.find_all(string=lambda s: isinstance(s, Comment)):
        comment.extract()
    for tag in [svg, *elements]:
        for attr in list(tag.attrs):
            if attr.startswith("data-"):
                del tag[attr]
        if tag.name == "style":
            tag.string = re.sub(r"/\*.*?\*/", " ", tag.get_text(), flags=re.S)
        if tag.has_attr("style"):
            tag["style"] = re.sub(r"/\*.*?\*/", " ", tag["style"], flags=re.S)
    raw = str(svg)
    # The picker and student view cannot depend on a reader playback script.
    # Keep authored stills. For cumulative loops without one, hold the end
    # of one iteration so arrows and labels are not lost at time zero. A
    # changed rendering gets a distinct ID, preserving the original files.
    css = "\n".join(str(s.string or "") for s in svg.find_all("style"))
    if annotations.intersection(re.findall(r"\[\s*(?:\*?\|\s*)?(data-[\w-]+)", css.lower())):
        raise Skip("metadata-dependent-style")
    if Counter(COLOR.findall(raw)) != paint_colors(svg, elements):
        raise Skip("ambiguous-color-reference")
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
    label, source = still_description(svg, motion)
    # Accessible references can combine words from separate elements.
    if SENSITIVE_TEXT.search(label):
        raise Skip("sensitive-label")
    return Illustration(key, label, source, raw, math.floor(900 * (h / w) + 0.5), motion)


# No reader page ever runs. Inspect the filtered XML in a separate, sandboxed
# document with scripts and networking disabled. Rasterize as an image, using
# Studio's HTML-to-SVG namespace conversion and 900px canvas.
RENDER = """async ([raw, height, existing]) => {
    const svg = new DOMParser().parseFromString(raw, 'text/html').querySelector('svg');
    if (!svg || [...svg.querySelectorAll('*')].some(e => e.namespaceURI !== svg.namespaceURI))
        return {skip:'invalid-namespace'};
    svg.setAttribute('width', 900);
    svg.setAttribute('height', height);
    const encode = () => new XMLSerializer().serializeToString(svg);
    if (existing !== encode()) svg.style.backgroundColor = 'white';
    const xml = encode();
    const parsed = new DOMParser().parseFromString(xml,'image/svg+xml').documentElement;
    if (parsed.localName !== 'svg') return {skip:'invalid-xml'};
    const frame = document.querySelector('iframe');
    frame.width = 900;
    frame.height = height;
    // Use an actual SVG document root. The image decoder matches :root
    // against the SVG, which would fail inside an HTML wrapper.
    const doc = frame.contentDocument;
    const previous = doc.documentElement;
    doc.replaceChild(parsed, previous);
    try {
        const bounds = parsed.getBoundingClientRect();
        for (const text of parsed.querySelectorAll('text,tspan')) {
            // A wrapper may have no ink of its own and visible child tspans.
            // Test the same direct label nodes that Studio actually edits.
            if (![...text.childNodes].some(n => n.nodeType === Node.TEXT_NODE && n.textContent.trim()))
                continue;
            const box = text.getBoundingClientRect();
            if (text.closest('defs,mask,clipPath,marker,pattern') || !box.width || !box.height ||
                box.bottom <= bounds.top || box.top >= bounds.bottom ||
                box.right <= bounds.left || box.left >= bounds.right)
                return {skip:'hidden-svg-label'};
            const paint = frame.contentWindow.getComputedStyle(text);
            const absent = color => color === 'none' || color.endsWith(', 0)');
            if ((absent(paint.fill) || Number(paint.fillOpacity) === 0) &&
                (absent(paint.stroke) || Number(paint.strokeOpacity) === 0 || paint.strokeWidth === '0px'))
                return {skip:'hidden-svg-label'};
            for (let el = text; el; el = el.parentElement) {
                const s = frame.contentWindow.getComputedStyle(el);
                if (s.display === 'none' || s.visibility !== 'visible' || Number(s.opacity) === 0 ||
                    s.contentVisibility === 'hidden' || s.fontSize === '0px')
                    return {skip:'hidden-svg-label'};
            }
        }
    } finally {
        doc.replaceChild(previous, parsed);
    }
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
                content="default-src 'none'; img-src data:; style-src 'unsafe-inline'">
                <iframe sandbox="allow-same-origin" title="Isolated still"></iframe>""")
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
