// Recipes: what the book does to a verSHion generator's SVG before it publishes it.
//
// A recipe is a port of the Python that built the published figure
// (projects/CHEM 11/factory/figures/science-upgrades/build.py). With the book's own values it reproduces the published
// SVG byte for byte (tests hold it to that); with other values it redraws the same figure from what the generator drew,
// and says so when it cannot (RecipeError). Everything here is pure: strings in, string out.
//
// Python's number formatting is part of the byte-for-byte contract: a coordinate that was an integer in the original
// prints as an integer here (fmt() below). Do not "tidy" a value.

import { parse as etParse, indent as etIndent, tostring as etTostring, element as etElement, EtreeError } from './etree.js';
import { PALETTES } from './palettes.js';

const INK = '#182d43';
const TEAL = '#007364';

// The approved light inks and the reader's dark counterpart, in the order build.py applies them.
// The three liquid-* rows are NOT from the author's build.py: it only ever drew blue liquid. They are the same
// darkening the author applied to blue (saturation x0.62, lightness 0.38; green at 0.35 for 4.5:1 against the dark scale ink),
// derived here and approved by the author on 2026-12-19 after a light/dark side-by-side (dark page contrast: gray 2.5,
// red 2.0, green 2.7, against blue's own 2.6).
export const PALETTE = [
  ['#182d43', 'ink', '#f4eee4'],
  ['#111', 'scale', '#f4eee4'],
  ['#444', 'edge', '#c2d5df'],
  ['#006592', 'blue', '#93d5ff'],
  ['#a53d16', 'rust', '#ffac85'],
  ['#007364', 'teal', '#82e2ce'],
  ['#d9edf9', 'pale', '#163e55'],
  ['#ffeddf', 'peach', '#532b1e'],
  ['#fff', 'paper', '#202529'],
  ['#c4d4dc', 'line', '#607580'],
  ['#bad4dd', 'frame', '#8da9b8'],
  ['#f3f8fa', 'tray', '#243846'],
  ['#4096cf', 'stock', '#3175ad'],
  ['#99cfec', 'dilute', '#95c6e5'],
  ['#9ccbf0', 'liquid', '#35698e'],
  ['#dcdcdc', 'liquid-gray', '#626262'],
  ['#f09aa0', 'liquid-red', '#8e353b'],
  ['#a5dcab', 'liquid-green', '#417246'],
  ['#75548c', 'equal', '#75548c'],
  ['#4d4840', 'stone', '#cabba6'],
  ['#7d766b', 'rock', '#a39586'],
  ['#b9b2a6', 'sand', '#796d61'],
];

/** A recipe cannot draw what it was asked for (the generator's layout is not the one it was written against, or the
 *  values put the figure out of its canvas). The message is for a teacher. */
export class RecipeError extends Error {}

/** Python's html.escape(s) with quote=True. */
export function pyEscape(s) {
  return s.replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#x27;');
}

/** A coordinate the way Python's f-string printed it in the original: integers without a decimal point. */
const fmt = (n) => String(Math.round(n * 100) / 100);

const line = (x, y, a, b, c = INK, w = 3) =>
  `<path d="M${x} ${y} L${a} ${b}" stroke="${c}" stroke-width="${w}" stroke-linecap="round"/>`;
const dot = (x, y, r, c, b = 'none') => `<circle cx="${x}" cy="${y}" r="${r}" fill="${c}" stroke="${b}" stroke-width="2"/>`;
const text = (x, y, v, z = 20, c = INK) =>
  `<text x="${x}" y="${y}" fill="${c}" font-size="${z}" font-weight="600" text-anchor="middle">${v}</text>`;
const group = (x, y, s, k = 1) => `<g transform="translate(${x} ${y}) scale(${k})">${s}</g>`;

/** What build.py's draw() keeps of a generator's SVG: everything after the white background rect, up to </svg>. */
export function drawBody(rawSvg) {
  const marker = '<rect width="100%" height="100%" fill="#fff"/>';
  const at = rawSvg.indexOf(marker);
  if (at < 0) throw new RecipeError('the generator’s drawing no longer starts the way this recipe expects');
  return rawSvg.slice(at + marker.length).split('</svg>')[0];
}

/**
 * build.py's save(): map the approved inks to CSS variables (light values on the figure's class, dark values under
 * [data-theme="dark"]), then wrap in the published <svg> with its title and description.
 */
export function themeWrap({ cls, width, height, title, alt, body }) {
  let s = body;
  const light = [];
  const dark = [];
  for (const [color, token, night] of PALETTE) {
    if (!s.includes(color)) continue;
    light.push(`--${token}:${color}`);
    dark.push(`--${token}:${night}`);
    s = s.replaceAll(color, `var(--${token})`);
  }
  s = s.replaceAll('cut0', `${cls}-cut0`).replaceAll('cut1', `${cls}-cut1`);
  if (/<style>/.test(s)) throw new RecipeError('a static recipe cannot carry its own <style>');
  const t = pyEscape(title);
  const a = pyEscape(alt);
  return `<svg xmlns="http://www.w3.org/2000/svg" width="${width}" height="${height}" viewBox="0 0 ${width} ${height}" role="img" class="${cls}" aria-label="${a}">
<title>${t}</title><desc>${a}</desc>
<style>
.${cls} {font-family:"DejaVu Sans",sans-serif;${light.join(';')}}
[data-theme="dark"] .${cls} {${dark.join(';')}}

</style>
${s}
</svg>
`;
}

// ---------------------------------------------------------------------------------------------------------------
// density-by-displacement (Figure 1.3.1)
//
// The generator draws two cylinders on a 280 x 570 canvas, at x = 62 and x = 218, each 36 wide with the same meniscus
// curve whatever the size; only the pixels per mL and the height of the water change. The recipe puts the figure on a
// 674 x 570 canvas and adds, beside each cylinder, a circular inset magnifying the meniscus 3x with the cylinder's own
// graduations around it, joined to the water level by a line. It reads everything it needs (the meniscus, the ticks,
// which ticks are long, their numbers, the liquid colour) out of the generator's SVG, so it follows any reading, scale
// or liquid colour; it refuses (RecipeError) when that SVG is not the layout it was written against.

const CANVAS = { width: 674, height: 570 };
const INSET = { r: 94, x: [118, 556], zoom: 3, margin: 4 };
const CYL = { halfWidth: 18, shiftX: 197, numeralDX: 25 };
// the generator's meniscus, relative to the bottom of the curve (centre x, y): [start, first control, second control]
const MENISCUS = { start: [-18, -4.32], c1: [-16.56, -1.73], c2: [-10.08, 0] };

/** The two liquid paths, with each cylinder's ticks and numerals, read from the generator's SVG. */
function readCylinders(raw) {
  const liquid = /<path d="M([\d.]+),([\d.]+) C([\d.]+),([\d.]+) ([\d.]+),([\d.]+) ([\d.]+),([\d.]+) C[^"]*" fill="(#[0-9a-fA-F]{3,6})" stroke="none"/g;
  const cyls = [];
  for (const m of raw.matchAll(liquid)) {
    const [x0, y0, c1x, c1y, c2x, c2y, x, y] = m.slice(1, 9).map(Number);
    const near = (a, b) => Math.abs(a - b) < 0.011;
    const shaped =
      near(x0, x + MENISCUS.start[0]) && near(y0, y + MENISCUS.start[1]) && near(c1x, x + MENISCUS.c1[0]) &&
      near(c1y, y + MENISCUS.c1[1]) && near(c2x, x + MENISCUS.c2[0]) && near(c2y, y + MENISCUS.c2[1]);
    if (!shaped) throw new RecipeError('the generator now draws the water surface differently; this recipe needs updating');
    cyls.push({ x, y, fill: m[9] });
  }
  if (cyls.length !== 2) throw new RecipeError(`expected two cylinders in the drawing, found ${cyls.length}`);
  for (const c of cyls) {
    const wall = (c.x - CYL.halfWidth).toFixed(2);
    const ticks = [...raw.matchAll(new RegExp(`<line x1="${wall}" y1="([\\d.]+)" x2="[\\d.]+" y2="[\\d.]+" stroke="#111" stroke-width="([\\d.]+)"`, 'g'))];
    const labels = [...raw.matchAll(new RegExp(`<text x="${(c.x + 1.56).toFixed(2)}" y="([\\d.]+)"[^>]*>([^<]*)</text>`, 'g'))];
    c.ticks = ticks.map((t) => {
      const y = Number(t[1]);
      const label = labels.find((l) => Math.abs(Number(l[1]) - y) < 0.011);
      return { y, long: t[2] === '1.5', label: label ? label[2].trim() : '' };
    });
  }
  return cyls;
}

/** One inset: the magnified water surface, graduations around it, and the line to the cylinder. */
function inset(c, j) {
  const a = INSET.x[j];
  if (c.y - INSET.r < INSET.margin || c.y + INSET.r > CANVAS.height - INSET.margin) {
    throw new RecipeError('a reading this close to the top or bottom of the cylinder puts the magnified inset off the figure');
  }
  let water = `<path d="M-54 -12.96 C-49.68 -5.13 -30.24 0 0 0 C30.24 0 49.68 -5.13 54 -12.96 V96 H-54 Z" fill="${c.fill}"/>`;
  water += line(-54, -96, -54, 96, '#111', 5) + line(54, -96, 54, 96, '#111', 5);
  const shown = c.ticks
    .map((t) => ({ ...t, dy: INSET.zoom * (t.y - c.y) }))
    .filter((t) => Math.abs(t.dy) < 94)
    .sort((p, q) => p.dy - q.dy);
  for (const t of shown) water += line(-54, fmt(t.dy), t.long ? -5 : -30, fmt(t.dy), '#111', 4);
  let out =
    `<clipPath id="cut${j}"><circle cx="${a}" cy="${fmt(c.y)}" r="${INSET.r}"/></clipPath><g clip-path="url(#cut${j})">` +
    group(a, fmt(c.y), water) +
    '</g>' +
    dot(a, fmt(c.y), INSET.r, 'none', TEAL) +
    line(a + (j === 0 ? INSET.r : -INSET.r), fmt(c.y), fmt(c.x + CYL.shiftX + (j === 0 ? -21 : 21)), fmt(c.y), TEAL, 2);
  for (const t of shown) if (t.long && t.label) out += text(a - 69, fmt(c.y + t.dy + 7), t.label, 19);
  return out;
}

function displacementBody(rawSvg) {
  const cyls = readCylinders(rawSvg);
  let s = drawBody(rawSvg);
  // the scale numerals move right, clear of the connector (63.56 -> 87, 219.56 -> 243 in the original)
  for (const c of cyls) s = s.replaceAll(`x="${(c.x + 1.56).toFixed(2)}"`, `x="${fmt(c.x + CYL.numeralDX)}"`);
  return group(CYL.shiftX, 0, s) + cyls.map(inset).join('');
}

/** Things a teacher should know about the figure that was just drawn (it is valid, but not what they might expect). */
function displacementNotes(rawSvg) {
  return readCylinders(rawSvg).flatMap((c, j) => {
    const numbered = c.ticks.some((t) => t.long && t.label && Math.abs(INSET.zoom * (t.y - c.y)) < 94);
    return numbered ? [] : [`the ${j === 0 ? 'first' : 'second'} magnifier shows no numbered mark at this reading, so it carries no number`];
  });
}

/** "10.0 mL": a reading as the book prints it under a cylinder (one decimal, two when the reading has two). */
function readingLabel(v, unit) {
  const t = String(Math.round(Number(v) * 100) / 100);
  return `${t.includes('.') ? t : `${t}.0`} ${unit || 'mL'}`;
}

// ---------------------------------------------------------------------------------------------------------------
// lab-apparatus figures (build.py figures 1 and 2): Definition 1.1.1's balance and Figure 1.1.1's eye-level reading.

/** The water surface of the lab-apparatus cylinder: `M 127 <edge> Q <centre> <edge+12> 201 <edge> V 314 H 127 Z`.
 *  Returns the centre x and the lowest point of the curve (half way between the edge and the control point). */
function readMeniscus(raw) {
  const m = raw.match(/<path d="M 127 ([\d.]+) Q ([\d.]+) ([\d.]+) 201 ([\d.]+) V 314 H 127 Z" fill="#d9edf9"/);
  if (!m) throw new RecipeError('the generator now draws the cylinder’s water differently; this recipe needs updating');
  const [edge, x, ctrl, edge2] = m.slice(1).map(Number);
  if (edge !== edge2 || Math.abs(ctrl - edge - 12) > 0.011) {
    throw new RecipeError('the generator now draws the water surface differently; this recipe needs updating');
  }
  return { x, y: (edge + ctrl) / 2 };
}

/** The cylinder's scale numbers (0, 10, ... 50), each with its baseline. */
function scaleNumbers(raw) {
  return [...raw.matchAll(/<text x="104\.00" y="([\d.]+)" font-size="15" text-anchor="end"[^>]*>(\d+)<\/text>/g)].map((m) => ({ y: Number(m[1]), n: m[2] }));
}

// The sight line (2 px stroke) must clear a scale number's digits (15 px type: about 11 px of digit above the baseline)
// by 1.5 px, the gap that still reads as clear at 3x zoom. On the 4.8 px-per-mL scale that refuses a reading from about
// 1.6 mL below to 1.8 mL above a numbered mark (0, 10, ... 50); the book's 24.3 mL is far from either.
const DIGIT = { above: 11, stroke: 1, clear: 1.5 };

/** Figure 1.1.1: the generator's cylinder, plus an eye on the left, a dashed eye-level line to the bottom of the meniscus,
 *  a dot where it meets it, and "Eye level". Everything the build placed at y = 177.36 (the meniscus at 24.3 mL) follows
 *  the meniscus; the other heights keep their offsets from it (the eye's lids at -27.36 and +26.64, the words at -27.36). */
function meniscusBody(rawSvg) {
  const { x, y } = readMeniscus(rawSvg);
  for (const { y: base, n } of scaleNumbers(rawSvg)) {
    const reach = DIGIT.stroke + DIGIT.clear;
    if (y + reach > base - DIGIT.above && y - reach < base) {
      throw new RecipeError(`at this reading the eye-level line would run through the “${n}” on the scale; a reading about 2 mL away from a numbered mark keeps it clear`);
    }
  }
  const Y = fmt(y);
  const X = fmt(x);
  return (
    drawBody(rawSvg) +
    `<path d="M9 ${Y} Q34 ${fmt(y - 27.36)} 59 ${Y} Q34 ${fmt(y + 26.64)} 9 ${Y} Z" fill="none" stroke="${INK}" stroke-width="2"/>` +
    dot(34, Y, 8, '#006592') +
    line(59, Y, X, Y, TEAL, 2).replace('/>', ' stroke-dasharray="5 4"/>') +
    dot(X, Y, 3, TEAL) +
    text(41, fmt(y - 27.36), 'Eye level', 15, TEAL)
  );
}

/** The balance's display reading, as the generator prints it (three decimals: "24.820"), and as the book prints it
 *  (build.py rewrote "24.820 g" to "24.82 g": the number as recorded, without the trailing zero). */
function balanceReading(raw) {
  const shown = [...raw.matchAll(/<text x="210\.00" y="225\.00" font-size="18"[^>]*>(\d+\.\d{3}) g<\/text>/g)];
  if (shown.length !== 1) throw new RecipeError('the generator now draws the balance display differently; this recipe needs updating');
  const digits = shown[0][1];
  return { digits, book: String(Number(digits)) };
}

/** Definition 1.1.1: the generator's balance with a larger display, moved up 64 px onto a 420 x 270 canvas, without its
 *  labels, and "Record 24.82 g" under it. */
function balanceBody(rawSvg) {
  const { digits, book } = balanceReading(rawSvg);
  const s = drawBody(rawSvg)
    .replaceAll(`${digits} g`, `${book} g`)
    .replaceAll('font-size="18"', 'font-size="24"')
    .replaceAll('y="225.00"', 'y="228.00"')
    .split('<polyline')[0]
    .split('<text x="210.00" y="364')[0];
  return group(0, -64, s) + text(152, 249, 'Record', 21, TEAL) + text(260, 249, `${book} g`, 21, TEAL);
}

// ---------------------------------------------------------------------------------------------------------------
// theme: any generator's own drawing, made a book figure (build.py's save()): the white background goes, the approved
// inks become the light/dark variables, and the figure keeps the generator's own size. It is what a figure becomes when a
// draft swaps its generator, or changes a setting the figure's own recipe cannot follow. A colour with no dark-mode pair
// in PALETTE is refused (it would print dark on dark), naming the colours, so the palette is extended on purpose.

/** The colours a drawing paints with that the palette has no light/dark pair for. */
export function unthemedColours(body) {
  const known = new Set(PALETTE.map(([c]) => c.toLowerCase()));
  const used = new Set([...body.matchAll(/(?:fill|stroke|stop-color|color)="(#[0-9a-fA-F]{3,8})"/g)].map((m) => m[1].toLowerCase()));
  return [...used].filter((c) => !known.has(c)).sort();
}

function themeBody(rawSvg) {
  const body = drawBody(rawSvg);
  const missing = unthemedColours(body);
  if (missing.length) throw new RecipeError(`these colours have no dark-mode pair in the book’s palette yet: ${missing.join(', ')}`);
  return body;
}

/** The generator's own canvas size, from its viewBox. */
function viewSize(rawSvg) {
  const m = rawSvg.match(/viewBox="0 0 ([\d.]+) ([\d.]+)"/);
  if (!m) throw new RecipeError('the generator’s drawing has no viewBox');
  return { width: m[1], height: m[2] };
}

// ---------------------------------------------------------------------------------------------------------------
// ElementTree builds: figures whose build parses the generator's SVG with Python's ElementTree, recolours it, and writes it
// with ET.indent + ET.tostring (etree.js is a copy of that for this input). Palettes come from the builds
// (palettes.js, written by scripts/workflows/figure_editor_palettes.py).

/** Python's format(x, "g"): six significant digits, trailing zeros dropped, an exponent outside 1e-4 .. 1e6. */
export function pyG(x) {
  if (!Number.isFinite(x)) return String(x);
  if (x === 0) return Object.is(x, -0) ? '-0' : '0';
  const exp = Math.floor(Math.log10(Math.abs(Number(x.toPrecision(6)))));
  if (exp < -4 || exp >= 6) {
    const [m, e] = x.toExponential(5).split('e');
    const mant = m.includes('.') ? m.replace(/0+$/, '').replace(/\.$/, '') : m;
    const n = Number(e);
    return `${mant}e${n < 0 ? '-' : '+'}${String(Math.abs(n)).padStart(2, '0')}`;
  }
  const t = x.toFixed(Math.max(0, 5 - exp));
  return t.includes('.') ? t.replace(/0+$/, '').replace(/\.$/, '') : t;
}

/** chapter-2-redraws render(): the generator's SVG as a tree, without its full-size white background rect. */
function bridgeRender(rawSvg) {
  let svg;
  try {
    svg = etParse(rawSvg);
  } catch (e) {
    if (e instanceof EtreeError) throw new RecipeError(`the generator’s drawing is not in the form this recipe reads (${e.message})`);
    throw e;
  }
  const first = svg.children[0];
  if (first && first.tag === 'rect' && first.get('width') === '100%' && first.get('height') === '100%') svg.remove(first);
  if (/Error:/.test(textOf(svg))) throw new RecipeError('the generator reported an error for these settings');
  return svg;
}

function textOf(el) {
  let t = el.text || '';
  for (const c of el.children) t += textOf(c) + (c.tail || '');
  return t;
}

/** Map every fill/stroke the palette knows to its variable; a colour it does not know stops the recipe, naming it. */
function paintVars(svg, paints, prefix) {
  const used = new Set();
  const unknown = new Set();
  for (const node of svg.iter()) {
    for (const attr of ['fill', 'stroke']) {
      const c = node.get(attr) || '';
      if (Object.hasOwn(paints, c)) {
        used.add(paints[c]);
        node.set(attr, `var(--${prefix}-${paints[c]})`);
      } else if (/^#[\da-fA-F]{3,8}$/.test(c)) unknown.add(c);
    }
  }
  if (unknown.size) throw new RecipeError(`these colours have no dark-mode pair in the book’s palette yet: ${[...unknown].sort().join(', ')}`);
  return used;
}

/** 3.1-figure-build write_figure(): its own class, the chem31 palette (only the inks used), ET.indent with two spaces. */
function chem31Write(svg, { cls, title, desc }) {
  for (const old of svg.children.filter((n) => n.tag === 'title' || n.tag === 'desc')) svg.remove(old);
  svg.update({ class: cls, role: 'img', 'aria-label': desc });
  const used = paintVars(svg, PALETTES.chem31.paints, 'chem31');
  const style = [['light', `.${cls}`], ['dark', `[data-theme="dark"] .${cls}`]].map(([theme, selector]) =>
    `    ${selector} { ${[...used].sort().map((k) => `--chem31-${k}: ${PALETTES.chem31[theme][k]};`).join(' ')} }`);
  [['title', title], ['desc', desc], ['style', '\n' + style.join('\n') + '\n  ']].forEach(([tag, text], i) => {
    const n = etElement(tag);
    n.text = text;
    svg.insert(i, n);
  });
  etIndent(svg, '  ');
  return etTostring(svg) + '\n';
}

/** chapter-2-redraws write() with 6-solutions-figure-pass's palette: class from the file name, every palette entry. */
function chem2Write(svg, { cls, title, desc }) {
  svg.update({ class: cls, role: 'img', 'aria-label': desc });
  paintVars(svg, PALETTES.chem2_6.paints, 'chem2');
  [['title', title], ['desc', desc], ['style', '']].forEach(([tag, text], i) => {
    const n = etElement(tag);
    n.text = text;
    svg.insert(i, n);
  });
  const css = [0, 1].map((mode) => `${mode === 0 ? `.${cls}` : `[data-theme="dark"] .${cls}`} { ${Object.entries(PALETTES.chem2_6.palette).map(([k, v]) => `--chem2-${k}: ${v[mode]};`).join(' ')} }`);
  svg.children[2].text = '\n    ' + css.join('\n    ') + '\n  ';
  etIndent(svg);
  return etTostring(svg) + '\n';
}

/** Figure def_3.1.4: isotope_chart() is the generator's own drawing; write_figure() themes it as "chem31-spectrum". */
function neonSpectrum(rawSvg, meta) {
  return chem31Write(bridgeRender(rawSvg), { cls: 'chem31-spectrum', title: meta.title, desc: meta.alt });
}

/** Figure def_6.1.4: solubility() enlarges the text, bolds the legend and marks each bar's value approximate ("≈30",
 *  3 px higher); the book's write() themes it. The chart must keep the build's 640 x 416 canvas. */
function solubilityBars(rawSvg, meta) {
  const svg = bridgeRender(rawSvg);
  if (svg.get('viewBox') !== '0 0 640 416') throw new RecipeError('these settings change the chart’s size, which the book’s layout was made for');
  const legend = new Set(['20 °C', '60 °C']);
  for (const node of svg.iter()) {
    if (node.tag !== 'text') continue;
    node.set('font-size', '23');
    if (legend.has(node.text)) node.set('font-weight', 'bold');
    if (node.get('text-anchor') === 'middle' && node.get('x') && Number(node.get('y') || 0) < 363 && /^\d+$/.test(node.text || '')) {
      node.text = '≈' + node.text;
      node.set('y', pyG(Number(node.get('y')) - 3));
    }
  }
  return chem2Write(svg, { cls: meta.cls, title: meta.title, desc: meta.alt });
}

/**
 * The recipes the editor knows.
 *   free   params a teacher may change with the recipe still valid. Everything else must equal the book's value:
 *          `object` (only the rock has dark-mode colours in the book's palette), `mag_show`/`mag_marks` (the generator's own
 *          magnifier would clash with the insets) and `answer` (its extra text is unchecked against the insets).
 *   links  a label that is typed text but really names a reading: it follows the reading while it still shows the old one.
 */
export const RECIPES = {
  'density-by-displacement': {
    generator: 'volume-by-displacement',
    ...CANVAS,
    free: ['size', 'color', 'before', 'after', 'marks', 'numbered', 'unit', 'dotted', 'arrow', 'count', 'lab_before', 'lab_after', 'title', 'title_style'],
    links: [
      { label: 'lab_before', reading: 'before', default: 4 },
      { label: 'lab_after', reading: 'after', default: 6 },
    ],
    compose: displacementBody,
    notes: displacementNotes,
  },
  // Free: volume (the eye, the line, the dot and "Eye level" follow the meniscus; a reading that would put the line
  // through a scale number is refused). mass and temperature do not change the cylinder, and description only changes
  // the generator's <desc>, which the recipe replaces with the book's (tests hold all three to that).
  // Locked: instrument (the overlays are drawn for this cylinder), labels (the build kept the generator's labels: the
  // magnifier's "Meniscus (mL)" and the word "Cylinder"), show_answers (it writes on the figure the reading the example
  // asks the student for), theme (the recipe themes the Light inks itself).
  'meniscus-at-eye-level': {
    generator: 'lab-apparatus',
    width: 420,
    height: 380,
    free: ['volume', 'mass', 'temperature', 'description'],
    compose: meniscusBody,
  },
  // Free: mass (the display and the "Record" line both show it, as the book writes it: 24.820 -> 24.82). volume,
  // temperature and show_answers do not change the balance, and description only changes the <desc>.
  // Locked: instrument (the display and the "Record" line are placed for the balance), labels (the build cuts the
  // generator's labels off, so turning them on would show nothing; with the recipe off the editor shows them),
  // theme (as above).
  'definition-measurement': {
    generator: 'lab-apparatus',
    width: 420,
    height: 270,
    free: ['mass', 'volume', 'temperature', 'show_answers', 'description'],
    compose: balanceBody,
  },
  'neon-spectrum': {
    generator: 'mass-spectrum',
    free: '*', // it only themes the drawing; a colour it cannot theme is refused
    input: 'raw', // the build read the generator's own drawing, without the editor's title, description and role
    full: neonSpectrum,
  },
  'solubility-bars': {
    generator: 'bar-chart',
    free: '*', // the text changes follow any data; a different canvas size is refused
    input: 'raw',
    full: solubilityBars,
  },
  theme: {
    generator: '*', // any generator
    free: '*', // every setting: it follows the drawing it is given
    size: viewSize,
    compose: themeBody,
  },
};

/** Apply a recipe to the generator's raw SVG. `meta` carries the figure's class, title and alt text. Throws RecipeError. */
export function applyRecipe(name, rawSvg, meta) {
  const r = RECIPES[name];
  if (!r) throw new Error(`no recipe named ${name}`);
  if (r.full) return r.full(rawSvg, meta);
  const { width, height } = r.size ? r.size(rawSvg) : r;
  return themeWrap({ cls: meta.cls, width, height, title: meta.title, alt: meta.alt, body: r.compose(rawSvg) });
}

/** What a recipe draws from: 'raw' (the wasm's render_raw: the generator's own drawing) or 'svg' (render_svg, with the
 *  accessible title, description and role). Each matches what the build that made the published figure started from. */
export function recipeInput(name) {
  return (RECIPES[name] && RECIPES[name].input) || 'svg';
}

/** The generator's drawing a recipe needs, from the wasm module. */
export function drawFor(wasm, name, generator, paramsJson) {
  return recipeInput(name) === 'raw' ? wasm.render_raw(generator, paramsJson) : wasm.render_svg(generator, paramsJson);
}

/** Whether a recipe draws figures of this generator ('*': any). */
export function recipeFits(name, generator) {
  const r = RECIPES[name];
  return Boolean(r) && (r.generator === '*' || r.generator === generator);
}

/** Notes about a figure the recipe just drew (empty for the book's own values). */
export function recipeNotes(name, rawSvg) {
  const r = RECIPES[name];
  return r?.notes ? r.notes(rawSvg) : [];
}

/** Whether the current generator params still match the ones a recipe was built for, apart from its free params. */
export function recipeApplies(name, bookParams, currentParams) {
  if (RECIPES[name].free === '*') return true;
  const free = new Set(RECIPES[name].free);
  const keys = new Set([...Object.keys(bookParams), ...Object.keys(currentParams)]);
  for (const k of keys) {
    if (free.has(k)) continue;
    if (bookParams[k] !== currentParams[k]) return false;
  }
  return true;
}

/**
 * Labels that follow a reading: after `key` changed from `before.values` to `after.values` (full value maps, defaults
 * included), return the label values to set. A label follows only while it still shows the old reading, so a label a
 * teacher typed by hand is left alone.
 */
export function relinkLabels(name, key, beforeValues, afterValues) {
  const out = {};
  for (const l of RECIPES[name].links ?? []) {
    if (l.reading !== key && key !== 'unit') continue;
    const was = readingLabel(beforeValues[l.reading], beforeValues.unit);
    if (beforeValues[l.label] === was) {
      const now = readingLabel(afterValues[l.reading], afterValues.unit);
      if (now !== afterValues[l.label]) out[l.label] = now;
    }
  }
  return out;
}
