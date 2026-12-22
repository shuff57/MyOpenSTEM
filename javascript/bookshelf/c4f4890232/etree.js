// A small copy of Python's xml.etree.ElementTree for the SVG the book's figure builds write.
//
// Several CHEM 11 builds (projects/CHEM 11/factory/figures/*/build.py) read a verSHion figure with ET.fromstring, change
// it, then write it with ET.indent and ET.tostring. A recipe that reproduces one of them byte for byte has to do the same
// here, so this mirrors CPython 3.12's ElementTree for exactly that input: elements in the SVG namespace (registered as
// the default, so no prefixes), double-quoted attributes, text and tails, no comments, processing instructions or other
// namespaces. Anything else is refused (EtreeError) rather than written differently.
//
//   parse(text)     -> Element { tag, attrib: Map, text, tail, children }   (ET.fromstring)
//   indent(el, sp)  ET.indent(el, sp), in place
//   tostring(el)    ET.tostring(el, encoding="unicode") with the SVG namespace registered as ""

export const SVG_NS = 'http://www.w3.org/2000/svg';

export class EtreeError extends Error {}

export class Element {
  constructor(tag, attrib = new Map()) {
    this.tag = tag;
    this.attrib = attrib;
    this.text = null;
    this.tail = null;
    this.children = [];
  }
  get(name) { return this.attrib.has(name) ? this.attrib.get(name) : null; }
  set(name, value) { this.attrib.set(name, value); }
  /** dict.update order: existing keys keep their place, new ones are appended */
  update(entries) { for (const [k, v] of Object.entries(entries)) this.attrib.set(k, v); }
  remove(child) {
    const i = this.children.indexOf(child);
    if (i < 0) throw new EtreeError('not a child');
    this.children.splice(i, 1);
  }
  insert(index, child) { this.children.splice(index, 0, child); }
  append(child) { this.children.push(child); }
  /** every element below and including this one, document order (Element.iter()) */
  *iter() {
    yield this;
    for (const c of this.children) yield* c.iter();
  }
}

const ENTITIES = { amp: '&', lt: '<', gt: '>', quot: '"', apos: "'" };

function unescape(s) {
  return s.replace(/&(#x[0-9a-fA-F]+|#[0-9]+|[a-z]+);/g, (m, e) => {
    if (e[0] === '#') return String.fromCodePoint(e[1] === 'x' ? parseInt(e.slice(2), 16) : parseInt(e.slice(1), 10));
    if (e in ENTITIES) return ENTITIES[e];
    throw new EtreeError(`unknown entity &${e};`);
  });
}

/** XML end-of-line handling and attribute-value normalisation, as expat does for ET.fromstring. */
function normaliseAttr(s) {
  return unescape(s.replace(/\r\n?/g, '\n').replace(/[\t\n\r]/g, ' '));
}

/** ET.fromstring for the SVG a verSHion generator writes. */
export function parse(text) {
  text = text.replace(/\r\n?/g, '\n');
  let i = 0;
  const stack = [];
  let root = null;
  const name = /[A-Za-z_][\w.:-]*/y;
  const ws = /\s*/y;
  const skipWs = () => { ws.lastIndex = i; ws.exec(text); i = ws.lastIndex; };
  if (text.startsWith('<?xml')) i = text.indexOf('?>') + 2;
  let pending = ''; // text since the last tag
  const flushText = () => {
    if (!pending) return;
    const t = unescape(pending);
    pending = '';
    const cur = stack[stack.length - 1];
    if (!cur) { if (t.trim()) throw new EtreeError('text outside the root element'); return; }
    if (cur.children.length) {
      const last = cur.children[cur.children.length - 1];
      last.tail = (last.tail || '') + t;
    } else {
      cur.text = (cur.text || '') + t;
    }
  };
  while (i < text.length) {
    const lt = text.indexOf('<', i);
    if (lt < 0) { pending += text.slice(i); break; }
    pending += text.slice(i, lt);
    i = lt;
    if (text.startsWith('<!--', i) || text.startsWith('<?', i) || text.startsWith('<![CDATA[', i) || text.startsWith('<!', i)) {
      throw new EtreeError('comments, processing instructions, CDATA and doctypes are not supported');
    }
    flushText();
    if (text[i + 1] === '/') {
      name.lastIndex = i + 2;
      const m = name.exec(text);
      if (!m) throw new EtreeError('bad end tag');
      const el = stack.pop();
      if (!el || el.localName !== m[0]) throw new EtreeError(`mismatched </${m[0]}>`);
      i = text.indexOf('>', name.lastIndex) + 1;
      continue;
    }
    name.lastIndex = i + 1;
    const m = name.exec(text);
    if (!m) throw new EtreeError('bad start tag');
    i = name.lastIndex;
    const attrib = new Map();
    let xmlns = null;
    for (;;) {
      skipWs();
      if (text.startsWith('/>', i) || text[i] === '>') break;
      name.lastIndex = i;
      const a = name.exec(text);
      if (!a) throw new EtreeError(`bad attribute in <${m[0]}>`);
      i = name.lastIndex;
      skipWs();
      if (text[i] !== '=') throw new EtreeError('attribute without a value');
      i += 1;
      skipWs();
      const q = text[i];
      if (q !== '"' && q !== "'") throw new EtreeError('unquoted attribute');
      const end = text.indexOf(q, i + 1);
      const value = normaliseAttr(text.slice(i + 1, end));
      i = end + 1;
      if (a[0] === 'xmlns') { xmlns = value; continue; }
      if (a[0].includes(':')) throw new EtreeError(`namespaced attribute ${a[0]} is not supported`);
      attrib.set(a[0], value);
    }
    const parentNs = stack.length ? stack[stack.length - 1].ns : null;
    const ns = xmlns ?? parentNs;
    if (ns !== SVG_NS) throw new EtreeError(`element <${m[0]}> is not in the SVG namespace`);
    if (m[0].includes(':')) throw new EtreeError('prefixed elements are not supported');
    const el = new Element(m[0], attrib);
    el.localName = m[0];
    el.ns = ns;
    if (stack.length) stack[stack.length - 1].children.push(el);
    else if (root) throw new EtreeError('more than one root element');
    else root = el;
    if (text.startsWith('/>', i)) { i += 2; } else { i += 1; stack.push(el); }
  }
  flushText();
  if (stack.length || !root) throw new EtreeError('unclosed element');
  return root;
}

/** Make an element as ET.SubElement / ET.Element would, in the SVG namespace. */
export function element(tag, attrib = {}) {
  const el = new Element(tag, new Map(Object.entries(attrib)));
  el.localName = tag;
  el.ns = SVG_NS;
  return el;
}

/** ET.indent(tree, space, level=0), CPython 3.9+. */
export function indent(tree, space = '  ', level = 0) {
  if (!tree.children.length) return;
  const indentations = ['\n' + space.repeat(level)];
  const walk = (elem, lvl) => {
    const childLevel = lvl + 1;
    if (indentations.length <= childLevel) indentations.push(indentations[lvl] + space);
    const childIndentation = indentations[childLevel];
    if (!elem.text || !elem.text.trim()) elem.text = childIndentation;
    let child = null;
    for (child of elem.children) {
      if (child.children.length) walk(child, childLevel);
      if (!child.tail || !child.tail.trim()) child.tail = childIndentation;
    }
    if (!child.tail.trim()) child.tail = indentations[lvl];
  };
  walk(tree, 0);
}

function escapeCdata(s) {
  return s.replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;');
}

function escapeAttrib(s) {
  return s.replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;')
    .replaceAll('\r', '&#13;').replaceAll('\n', '&#10;').replaceAll('\t', '&#09;');
}

/** ET.tostring(el, encoding="unicode") with ET.register_namespace("", SVG_NS): the root declares the default namespace. */
export function tostring(el) {
  const out = [];
  const write = (e, root) => {
    out.push('<', e.tag);
    if (root) out.push(` xmlns="${escapeAttrib(SVG_NS)}"`);
    for (const [k, v] of e.attrib) out.push(` ${k}="${escapeAttrib(String(v))}"`);
    if (e.text || e.children.length) {
      out.push('>');
      if (e.text) out.push(escapeCdata(e.text));
      for (const c of e.children) write(c, false);
      out.push('</', e.tag, '>');
    } else {
      out.push(' />');
    }
    if (e.tail) out.push(escapeCdata(e.tail));
  };
  write(el, true);
  return out.join('');
}
