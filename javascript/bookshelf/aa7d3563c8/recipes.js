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
 *   animated   the body carries anim()'s <style> rules: each is kept once, prefixed with the figure's class, and the print
 *              rule that hides the page's animation controls is added (build.py did this for motion Add/Revise figures).
 *              A body without them is refused the other way round, as build.py's check did.
 *   light      variables that come first on the light line (figure 2.3.1's --hot and --cold)
 */
export function themeWrap({ cls, width, height, title, alt, body, animated = false, light: first = [] }) {
  let s = body;
  const light = [...first];
  const dark = [];
  for (const [color, token, night] of PALETTE) {
    if (!s.includes(color)) continue;
    light.push(`--${token}:${color}`);
    dark.push(`--${token}:${night}`);
    s = s.replaceAll(color, `var(--${token})`);
  }
  s = s.replaceAll('cut0', `${cls}-cut0`).replaceAll('cut1', `${cls}-cut1`);
  let css = '';
  if (animated) {
    const rules = [...new Set([...s.matchAll(/<style>(.*?)<\/style>/g)].map((m) => m[1]))];
    if (!rules.length) throw new Error('an animated figure needs its animation rules');
    s = s.replace(/<style>.*?<\/style>/g, '').replaceAll('class="chem', `class="${cls}-`);
    css = rules.join('\n').replaceAll('.chem', `.${cls}-`).replaceAll('animation:k', `animation:${cls}-`).replaceAll('@keyframes k', `@keyframes ${cls}-`);
    css += `\n@media print {.figure-svg-wrap:has(.${cls}) .figure-anim-controls{display:none!important}}`;
  } else if (/<style>/.test(s)) {
    throw new RecipeError('a static recipe cannot carry its own <style>');
  }
  const t = pyEscape(title);
  const a = pyEscape(alt);
  return `<svg xmlns="http://www.w3.org/2000/svg" width="${width}" height="${height}" viewBox="0 0 ${width} ${height}" role="img" class="${cls}" aria-label="${a}">
<title>${t}</title><desc>${a}</desc>
<style>
.${cls} {font-family:"DejaVu Sans",sans-serif;${light.join(';')}}
[data-theme="dark"] .${cls} {${dark.join(';')}}
${css}
</style>
${s}
</svg>
`;
}

/** build.py's anim(): a group that runs `keys` as a 6 s loop, unless the reader prefers reduced motion. */
const anim = (s, name, keys) =>
  `<g class="chem${name}"><style>@media screen and (prefers-reduced-motion:no-preference){.chem${name}{animation:k${name} 6s linear infinite}@keyframes k${name}{${keys}}}</style>${s}</g>`;

/** build.py's move(): start `x`, `y` away, and slide into place. */
const move = (s, name, x, y) => anim(s, name, `0%,15%{transform:translate(${x}px,${y}px)}85%,100%{transform:translate(0px,0px)}`);

/** build.py's bond(): a line between two atoms that stops at their outlines (radius 16). */
const bond = (x, y, a, b) => {
  const length = Math.hypot(a - x, b - y);
  const dx = ((a - x) * 16) / length;
  const dy = ((b - y) * 16) / length;
  return line(pyNum(x + dx), pyNum(y + dy), pyNum(a - dx), pyNum(b - dy));
};

/** A number as Python's repr() prints it: whole floats keep ".0" when `float` says Python held a float. */
function pyNum(n, float = true) {
  if (!float && Number.isInteger(n)) return String(n);
  if (Number.isInteger(n)) return `${n}.0`;
  return String(n);
}

// ---- typed labels --------------------------------------------------------------------------------------------------
//
// A label a teacher types has to fit the place the build gave it. Widths are estimated from DejaVu Sans Bold (the
// figures' font, weight 600) advance widths in 1/2048 em; a label that does not fit is set smaller, down to 14 px, and
// refused below that. The book's own labels all fit at their own size (tests hold every recipe to its published SVG).

const BOLD_ADVANCE = {
  ' ': 713, a: 1382, b: 1466, c: 1214, d: 1466, e: 1389, f: 891, g: 1466, h: 1458, i: 702, j: 702, k: 1362, l: 702, m: 2134,
  n: 1458, o: 1407, p: 1466, q: 1466, r: 1010, s: 1219, t: 979, u: 1458, v: 1335, w: 1886, x: 1325, y: 1335, z: 1192,
  A: 1585, B: 1562, C: 1499, D: 1700, E: 1403, F: 1403, G: 1655, H: 1708, I: 760, J: 760, K: 1593, L: 1300, M: 2030, N: 1708,
  O: 1747, P: 1499, Q: 1747, R: 1608, S: 1478, T: 1403, U: 1700, V: 1585, W: 2264, X: 1585, Y: 1503, Z: 1415,
  '.': 780, ',': 780, ':': 780, ';': 780, '(': 936, ')': 936, '-': 852, '–': 1024, '—': 2048, '/': 754, "'": 625, '’': 625,
};
const DIGIT_ADVANCE = 1425;
const OTHER_ADVANCE = 1500; // subscripts, symbols, letters outside ASCII: wide enough not to underestimate

/** The estimated width of a label, in px, at `size`. */
export function labelWidth(s, size) {
  let units = 0;
  for (const ch of s) units += BOLD_ADVANCE[ch] ?? (/\d/.test(ch) ? DIGIT_ADVANCE : OTHER_ADVANCE);
  return (units / 2048) * size;
}

/** The size a typed label is set at to fit `width` px: its own size when it fits, smaller (not under 14) when not. */
export function fitSize(label, size, width, what) {
  const w = labelWidth(label, size);
  if (w <= width) return size;
  const smaller = Math.floor((size * width) / w);
  if (smaller < 14) throw new RecipeError(`“${label}” is too long for ${what}; shorten it`);
  return smaller;
}

/** A typed label, trimmed, as SVG text (never markup), or a RecipeError when it is empty or very long. */
function labelText(values, key, what) {
  const v = String(values[key] ?? '').trim();
  if (!v) throw new RecipeError(`type ${what}`);
  if (v.length > 60) throw new RecipeError(`keep ${what} to 60 characters`);
  return xmlText(v);
}

/** A text control. */
const textInput = (key, label, value) => ({ key, label, kind: { type: 'text' }, default: value });

/** The changed labels the book's description never quotes, so followAlt cannot move them (their control labels). */
export function altGaps(bookAlt, schema, values) {
  return schema.params
    .filter((p) => p.kind.type === 'text' && values[p.key] !== p.default)
    .filter((p) => !new RegExp(`(?<![\\w])${String(p.default).replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}(?![\\w])`, 'i').test(bookAlt))
    .map((p) => p.label);
}

/**
 * The book's description with each changed label put where the old one was quoted (whole words, a capital first
 * letter kept). Used by the recipes whose figures are labelled diagrams: the description is the author's prose, so
 * only the words a teacher changed move.
 */
export function followAlt(bookAlt, schema, values) {
  let alt = bookAlt;
  for (const p of schema.params) {
    if (p.kind.type !== 'text' || values[p.key] === p.default) continue;
    const was = String(p.default);
    const now = String(values[p.key]).trim();
    const esc = was.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    alt = alt.replace(new RegExp(`(?<![\\w])(${esc})(?![\\w])`, 'gi'), (m) => {
      if (!now) return now;
      if (m[0] !== m[0].toLowerCase()) return now[0].toUpperCase() + now.slice(1); // "Sulfate gives …"
      // mid-sentence: a capitalised word goes lower case, an acronym or symbol ("HCl", "NaCl") stays as typed
      return now.length > 1 && now[1] === now[1].toLowerCase() ? now[0].toLowerCase() + now.slice(1) : now;
    });
  }
  return alt;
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

// ---------------------------------------------------------------------------------------------------------------
// Recipes with their own controls (geometry-diagram figures).
//
// geometry-diagram's one real setting is the drawing itself (its nodes and paths as JSON), which no teacher can usefully
// edit. A recipe with `inputs` owns its figure's controls instead:
//   inputs              a schema in the shape of a generator's param_schema (controls.js reads either). Its defaults are
//                       the book's figure, so the book's entry stores `params: {}`.
//   params(values)      the generator params that draw these values (the build's Diagram, below)
//   compose(raw, values) what the build drew around the generator's drawing
//   describe(values)    the figure's description (alt text) for these values; the book's values give the book's
// While the figure keeps its generator, its `params` (in figure_editor.yaml and in a draft) are these inputs, changed from
// the defaults; a draft that swaps to another generator stores that generator's params as before.

/** Python's repr() of a float that may be whole: build.py computed these as floats, so 150 prints as "150.0". */
const pyFloat = (n) => (Number.isInteger(n) ? `${n}.0` : String(n));

/** The chapter-2-redraws build's Diagram: a geometry-diagram spec, nodes named p0, p1, … in the order they are added. */
class Diagram {
  constructor(width, height) {
    this.width = width;
    this.height = height;
    this.spec = { nodes: {}, paths: [], ellipses: [], labels: [] };
  }

  node(xy) {
    const name = `p${Object.keys(this.spec.nodes).length}`;
    this.spec.nodes[name] = xy;
    return name;
  }

  path(points, { color = '#141413', width = 2, fill = null } = {}) {
    const entry = { nodes: points.map((p) => this.node(p)), color, width };
    if (fill !== null) entry.fill = fill;
    this.spec.paths.push(entry);
  }

  box(x, y, w, h, color = '#516877', fill = null) {
    this.path([[x, y], [x + w, y], [x + w, y + h], [x, y + h], [x, y]], { color, fill });
  }

  arrow(x1, x2, y, color = '#b44937') {
    this.path([[x1, y], [x2, y]], { color, width: 3 });
    this.path([[x2 - 10, y - 7], [x2, y], [x2 - 10, y + 7]], { color, width: 3 });
  }

  /** build.py's geo(): the generator params that draw this diagram. */
  params() {
    return { width: this.width, height: this.height, font: 'Sans', diagram: JSON.stringify(this.spec) };
  }
}

// ---- molecular-prefixes (Definition 3.2.6) -------------------------------------------------------------------------
//
// Two molecules of the same two elements side by side: each formula in a box, an arrow down, a row of dots per element
// (one per atom, 49 px apart as the build drew them; six are set 43 apart to stay clear of the divider), the counts
// ("1 N  +  2 O"), and the name. The formula is written from the counts, so the dots, the formula and the description
// cannot disagree; the name is typed, because naming is what the section teaches.

const PREFIX_ELEMENTS = ['B', 'C', 'N', 'O', 'F', 'Si', 'P', 'S', 'Cl', 'Se', 'Br', 'I', 'Xe'];
const PREFIX_MAX_ATOMS = 6; // six dots (43 px apart) still clear the divider between the two halves; hepta- and up do not fit
const PREFIX_NAME = { size: 22, fits: 20, min: 14 }; // a name over 20 characters is set smaller, so it stays in its half
const NUMBER_WORDS = ['zero', 'one', 'two', 'three', 'four', 'five', 'six'];
const SUBSCRIPT = '₀₁₂₃₄₅₆₇₈₉';

const PREFIX_INPUTS = {
  id: 'molecular-prefixes',
  title: 'Molecular prefixes',
  blurb: 'Two molecules made of the same two elements. The formula, the dots and the description follow the atom counts; type each molecule’s name.',
  params: [
    { key: 'first', label: 'First element', kind: { type: 'choice', options: PREFIX_ELEMENTS }, default: 'N' },
    { key: 'second', label: 'Second element', kind: { type: 'choice', options: PREFIX_ELEMENTS }, default: 'O' },
    { key: 'left_first', label: 'Left molecule: atoms of the first element', kind: { type: 'int', min: 1, max: PREFIX_MAX_ATOMS }, default: 1 },
    { key: 'left_second', label: 'Left molecule: atoms of the second element', kind: { type: 'int', min: 1, max: PREFIX_MAX_ATOMS }, default: 2 },
    { key: 'left_name', label: 'Left molecule: name', kind: { type: 'text' }, default: 'nitrogen dioxide' },
    { key: 'right_first', label: 'Right molecule: atoms of the first element', kind: { type: 'int', min: 1, max: PREFIX_MAX_ATOMS }, default: 2 },
    { key: 'right_second', label: 'Right molecule: atoms of the second element', kind: { type: 'int', min: 1, max: PREFIX_MAX_ATOMS }, default: 4 },
    { key: 'right_name', label: 'Right molecule: name', kind: { type: 'text' }, default: 'dinitrogen tetroxide' },
  ],
};

/** A formula written from its counts: N + 2 -> "NO₂" (a count of one has no subscript). */
export function formulaOf(first, n, second, o) {
  const sub = (k) => (k === 1 ? '' : String(k).split('').map((d) => SUBSCRIPT[Number(d)]).join(''));
  return `${first}${sub(n)}${second}${sub(o)}`;
}

/** The values the prefixes recipe can draw, or a RecipeError a teacher can act on. */
function prefixValues(v) {
  if (!PREFIX_ELEMENTS.includes(v.first) || !PREFIX_ELEMENTS.includes(v.second)) throw new RecipeError('choose each element from the list');
  if (v.first === v.second) throw new RecipeError('the two elements must differ');
  const sides = [['left', 150], ['right', 450]].map(([side, x]) => {
    const n = v[`${side}_first`];
    const o = v[`${side}_second`];
    for (const k of [n, o]) {
      if (!Number.isInteger(k) || k < 1 || k > PREFIX_MAX_ATOMS) throw new RecipeError(`each atom count must be a whole number from 1 to ${PREFIX_MAX_ATOMS}`);
    }
    const name = String(v[`${side}_name`] ?? '').trim();
    if (!name) throw new RecipeError(`type the ${side} molecule’s name`);
    if (name.length > 40) throw new RecipeError(`keep the ${side} molecule’s name to 40 characters`);
    return { x, n, o, name, formula: formulaOf(v.first, n, v.second, o) };
  });
  if (sides[0].n === sides[1].n && sides[0].o === sides[1].o) throw new RecipeError('the two molecules have the same atom counts; change one of them');
  return { first: v.first, second: v.second, sides };
}

function prefixParams(values) {
  prefixValues(values);
  const g = new Diagram(600, 330);
  g.path([[300, 20], [300, 311]], { color: '#bad4dd' });
  for (const x of [150, 450]) {
    g.box(x - 123, 16, 246, 63, '#006592', '#d9edf9');
    g.path([[x, 88], [x, 101]], { color: '#006592' });
    g.path([[x - 6, 95], [x, 101], [x + 6, 95]], { color: '#006592' });
  }
  return g.params();
}

/** XML text: the three characters text content cannot hold as they are (a typed name; the book's have none). */
const xmlText = (s) => s.replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;');

function prefixBody(rawSvg, values) {
  const { first, second, sides } = prefixValues(values);
  let s = drawBody(rawSvg);
  for (const { x, n, o, name, formula } of sides) {
    s += text(x, 59, formula, 34, '#006592');
    for (const [y, count, symbol, color, fill] of [[134, n, first, '#006592', '#d9edf9'], [190, o, second, '#a53d16', '#ffeddf']]) {
      for (let k = 0; k < count; k++) {
        const u = pyFloat(x + (count > 5 ? 43 : 49) * (k - (count - 1) / 2));
        s += dot(u, y, 19, fill, color) + text(u, y + 7, symbol, 20, color);
      }
    }
    const size = name.length > PREFIX_NAME.fits ? Math.max(PREFIX_NAME.min, Math.floor((PREFIX_NAME.size * PREFIX_NAME.fits) / name.length)) : PREFIX_NAME.size;
    s += text(x, 249, `${n} ${first}  +  ${o} ${second}`, 22, TEAL) + text(x, 297, xmlText(name), size);
  }
  return s;
}

function prefixAlt(values) {
  const { first, second, sides } = prefixValues(values);
  return sides
    .map(({ n, o, name, formula }) => `${formula} has ${NUMBER_WORDS[n]} ${first} and ${NUMBER_WORDS[o]} ${second} atom${o === 1 ? '' : 's'}. Its name is ${name}.`)
    .join(' ');
}

// ---- labelled geometry-diagram figures -----------------------------------------------------------------------------
//
// Each is a port of its block in build.py: the Diagram (the generator draws the lines, boxes and arrows) plus the text and
// shapes the build drew over it. Their controls are mostly the labels; a control that changes the drawing is said so.

/** A recipe whose controls are all text labels (a choice or number is added by the recipe itself). */
const inputsOf = (id, title, blurb, params) => ({ id, title, blurb, params });

const BLUE = '#006592';
const RUST = '#a53d16';
const PALE = '#d9edf9';
const PEACH = '#ffeddf';

// def_3.2.7 acid-name-patterns: the state of HCl, then two oxyanion endings, each "formula -> name" in its colour.
const ACID_ROWS = [[80, 'state_1', INK], [135, 'state_2', BLUE], [253, 'anion_1', BLUE], [313, 'anion_2', RUST]];
const ACID_INPUTS = inputsOf('acid-name-patterns', 'Acid name patterns', 'Two pairs: how the state changes a name, and how an anion ending changes the acid’s name. Each row is what you start from and its name.', [
  textInput('state_heading', 'Top heading', 'Check the state'),
  textInput('state_1_from', 'Row 1: start', 'HCl(g)'),
  textInput('state_1_name', 'Row 1: name', 'hydrogen chloride'),
  textInput('state_2_from', 'Row 2: start', 'HCl(aq)'),
  textInput('state_2_name', 'Row 2: name', 'hydrochloric acid'),
  textInput('anion_heading', 'Bottom heading', 'Check the anion ending'),
  textInput('anion_1_from', 'Row 3: start', 'sulfate'),
  textInput('anion_1_name', 'Row 3: name', 'sulfuric acid'),
  textInput('anion_2_from', 'Row 4: start', 'sulfite'),
  textInput('anion_2_name', 'Row 4: name', 'sulfurous acid'),
]);

function acidParams() {
  const g = new Diagram(604, 365);
  g.path([[20, 172], [584, 172]], { color: '#bad4dd' });
  for (const y of [80, 135, 253, 313]) g.arrow(228, 280, y, TEAL);
  return g.params();
}

function acidBody(rawSvg, v) {
  const fit = (key, what, size, width) => {
    const label = labelText(v, key, what);
    return [label, fitSize(String(v[key]).trim(), size, width, what)];
  };
  const [top, topSize] = fit('state_heading', 'the top heading', 24, 560);
  const [bottom, bottomSize] = fit('anion_heading', 'the bottom heading', 24, 560);
  let s = drawBody(rawSvg) + text(302, 35, top, topSize, TEAL) + text(302, 211, bottom, bottomSize, TEAL);
  ACID_ROWS.forEach(([y, row, color], i) => {
    const [from, fromSize] = fit(`${row}_from`, `row ${i + 1}’s start`, 25, 186);
    const [name, nameSize] = fit(`${row}_name`, `row ${i + 1}’s name`, 25, 296);
    s += text(125, y + 8, from, fromSize, color) + text(438, y + 8, name, nameSize, color);
  });
  return s;
}

// 2.3.1 thermal-equilibrium: three panels, two blocks each (warm/cool, then in contact with an arrow, then equal).
const THERMAL_PANELS = [[110, 'before'], [330, 'contact'], [550, 'equal']];
const THERMAL_INPUTS = inputsOf('thermal-equilibrium', 'Heat transfer until equilibrium', 'Three panels: before contact, in contact, at equilibrium. Every label can be reworded.', [
  textInput('before_title', 'Panel 1: title', 'Before contact'),
  textInput('before_note', 'Panel 1: note', 'Different temperatures'),
  textInput('warm', 'Warm block', 'Warm'),
  textInput('cool', 'Cool block', 'Cool'),
  textInput('contact_title', 'Panel 2: title', 'In contact'),
  textInput('contact_note', 'Panel 2: note', 'Net heat transfer'),
  textInput('equal_title', 'Panel 3: title', 'Equilibrium'),
  textInput('equal_note', 'Panel 3: note', 'No net heat transfer'),
  textInput('equal_block', 'Panel 3: blocks', 'T'),
  textInput('equal_label', 'Panel 3: under the blocks', 'Same temperature'),
]);

function thermalParams() {
  const g = new Diagram(660, 234);
  for (const x of [220, 440]) g.path([[x, 16], [x, 214]], { color: '#c4d4dc', width: 1 });
  g.arrow(297, 363, 111, RUST);
  return g.params();
}

function thermalBody(rawSvg, v) {
  const fit = (key, what, size, width) => [labelText(v, key, what), fitSize(String(v[key]).trim(), size, width, what)];
  let s = drawBody(rawSvg);
  for (const [x, panel] of THERMAL_PANELS) {
    const n = x === 110 ? 1 : x === 330 ? 2 : 3;
    const [title, titleSize] = fit(`${panel}_title`, `panel ${n}’s title`, 20, 216);
    const [note, noteSize] = fit(`${panel}_note`, `panel ${n}’s note`, 16, 216);
    s += text(x, 32, title, titleSize) + text(x, 201, note, noteSize, TEAL);
    for (const j of [-1, 1]) {
      const a = x + j * (x === 110 ? 49 : 42);
      const c = x !== 550 ? (j < 0 ? RUST : BLUE) : '#75548c';
      const key = x === 110 ? (j < 0 ? 'warm' : 'cool') : x === 550 ? 'equal_block' : null;
      const [label, size] = key ? fit(key, `the “${v[key]}” block`, 19, 76) : ['', 19];
      s += `<rect x="${a - 42}" y="64" width="84" height="95" fill="${c}" rx="4"/>` + text(a, 117, label, size, 'white');
    }
  }
  const [same, sameSize] = fit('equal_label', 'the label under the equal blocks', 15, 216);
  s += line(301, 111, 360, 111, 'white', 4) + line(360, 111, 348, 101, 'white') + line(360, 111, 348, 121, 'white') + text(550, 181, same, sameSize);
  // the blocks carry white text in either theme, so their reds and blues are their own variables
  return s.replaceAll('fill="#a53d16"', 'fill="var(--hot)"').replaceAll('fill="#006592"', 'fill="var(--cold)"');
}

// def_4.3.3 mass-moles-entities: three boxes joined by M and N_A arrows (the symbols stay: they are the definition).
const MOLE_BOXES = [[90, 'mass'], [380, 'amount'], [670, 'count']];
const MOLE_INPUTS = inputsOf('mass-moles-entities', 'Mass, moles and entities', 'Three quantities joined by the molar mass M and the Avogadro constant. Each box’s name and unit can be reworded.', [
  textInput('mass', 'Box 1: quantity', 'Mass'),
  textInput('mass_unit', 'Box 1: unit', 'grams'),
  textInput('amount', 'Box 2: quantity', 'Amount'),
  textInput('amount_unit', 'Box 2: unit', 'moles'),
  textInput('count', 'Box 3: quantity', 'Count'),
  textInput('count_unit', 'Box 3: unit', 'entities'),
]);

function moleDiagram() {
  const g = new Diagram(760, 214);
  for (const [x] of MOLE_BOXES) g.box(x - 79, 61, 158, 92, BLUE, PALE);
  // build.py drew the boxes and the arrows in one loop each; the arrows follow the boxes
  for (const x of [235, 525]) {
    for (const f of [1, -1]) {
      const y = 107 - f * 25;
      const a = x - 49 * f;
      const b = x + 49 * f;
      g.path([[a, y], [b, y], [b - 10 * f, y - 7], [b, y], [b - 10 * f, y + 7]], { width: 3, color: f === 1 ? TEAL : RUST });
    }
  }
  return g;
}

function moleBody(rawSvg, v) {
  let s = drawBody(rawSvg);
  for (const [x, key] of MOLE_BOXES) {
    const n = x === 90 ? 1 : x === 380 ? 2 : 3;
    s += text(x, 101, labelText(v, key, `box ${n}’s quantity`), fitSize(String(v[key]).trim(), 25, 148, `box ${n}`), INK);
    s += text(x, 132, labelText(v, `${key}_unit`, `box ${n}’s unit`), fitSize(String(v[`${key}_unit`]).trim(), 21, 148, `box ${n}`), BLUE);
  }
  for (const [x, symbol] of [[235, 'M'], [525, 'N<tspan dy="7" font-size="17">A</tspan>']]) {
    for (const f of [1, -1]) {
      const y = 107 - f * 25;
      s += text(x, y + (f === 1 ? -18 : 36), ((x === 235) === (f === 1) ? '÷ ' : '× ') + symbol, 25, f === 1 ? TEAL : RUST);
    }
  }
  return s;
}

// def_5.1.1 valence-transfer: a group 1 metal gives its one outer electron to a group 17 nonmetal (animated). Any pair
// from those groups draws the same way: one electron and seven.
const METALS = { Li: 'lithium', Na: 'sodium', K: 'potassium', Rb: 'rubidium', Cs: 'cesium' };
const HALOGENS = { F: ['fluorine', 'fluoride'], Cl: ['chlorine', 'chloride'], Br: ['bromine', 'bromide'], I: ['iodine', 'iodide'] };
const VALENCE_INPUTS = inputsOf('valence-transfer', 'Valence electrons in an ionic pair', 'A group 1 metal gives its one outer electron to a group 17 nonmetal. Choose the pair.', [
  { key: 'metal', label: 'Metal (group 1)', kind: { type: 'choice', options: Object.keys(METALS) }, default: 'Na' },
  { key: 'nonmetal', label: 'Nonmetal (group 17)', kind: { type: 'choice', options: Object.keys(HALOGENS) }, default: 'Cl' },
]);

function valencePair(v) {
  if (!METALS[v.metal] || !HALOGENS[v.nonmetal]) throw new RecipeError('choose a group 1 metal and a group 17 nonmetal from the lists');
  return { metal: v.metal, nonmetal: v.nonmetal };
}

function valenceParams(v) {
  valencePair(v);
  const g = new Diagram(620, 370);
  g.arrow(192, 395, 102, TEAL);
  g.path([[40, 191], [580, 191]], { color: '#c4d4dc' });
  return g.params();
}

function valenceBody(rawSvg, v) {
  const { metal, nonmetal } = valencePair(v);
  let s = drawBody(rawSvg) + text(310, 32, 'Neutral atoms', 23) + text(310, 83, 'One electron', 18, TEAL) + text(310, 229, 'Electron transfer', 23);
  for (const y of [102, 290]) {
    s += text(130, y + 11, metal, 34) + text(478, y + 11, nonmetal, 34);
    for (const [dx, dy] of [[-8, -35], [8, -35], [-8, 35], [8, 35], [38, -8], [38, 8], [-38, -8]]) s += dot(478 + dx, y + dy, 5, INK);
  }
  s += dot(168, 102, 6, RUST) + text(130, 169, '1 outer electron') + text(478, 169, '7 outer electrons');
  const bracket = '<path d="M434 245 H423 V335 H434 M522 245 H533 V335 H522" fill="none" stroke="#182d43" stroke-width="3"/>';
  s += move(dot(440, 298, 6, RUST), 'eTransfer', -272, 0) + anim(
    bracket + text(552, 256, '−', 25) + text(166, 275, '+', 24) + text(130, 360, 'One fewer electron', 18) + text(478, 360, '8 outer electrons', 18),
    'ionShow',
    '0%,84%{opacity:0}90%,100%{opacity:1}',
  );
  return s;
}

function valenceAlt(v) {
  const { metal, nonmetal } = valencePair(v);
  const [element, ion] = HALOGENS[nonmetal];
  return `Neutral ${METALS[metal]} has one valence electron and neutral ${element} has seven. An arrow shows one electron moving from ${METALS[metal]} to ${element}. After transfer the ${METALS[metal]} symbol is ${metal} plus with its outer dot removed, and the ${ion} symbol is bracketed with eight outer dots and a minus charge.`;
}

// def_6.2.3 dilution-comparison: a stock aliquot, then the same solute in more solvent (animated: the liquid rises and pales).
const DILUTION_INPUTS = inputsOf('dilution-comparison', 'More solvent with the same solute', 'The second cylinder ends with more solution of the same solute. Choose how many times the volume grows; the labels can be reworded.', [
  { key: 'factor', label: 'Final volume (times the stock’s)', kind: { type: 'choice', options: ['1.5', '2'] }, default: '2' },
  textInput('solute', 'Solute', 'copper nitrate'),
  textInput('stock', 'Cylinder 1: title', 'Stock aliquot'),
  textInput('stock_note', 'Cylinder 1: under it', 'Smaller volume'),
  textInput('diluted', 'Cylinder 2: title', 'Adding solvent'),
  textInput('diluted_note', 'Cylinder 2: under it', 'Larger volume'),
  textInput('step', 'Over the arrow', 'Add solvent'),
]);

function dilutionDiagram() {
  const g = new Diagram(620, 386);
  g.arrow(232, 388, 177, TEAL);
  for (const x of [132, 488]) {
    g.path([[x - 56, 66], ...Array.from({ length: 10 }, (_, k) => [x - 56, 84 + 20 * k]), [x - 56, 287], [x + 56, 287], [x + 56, 66]], { width: 3, color: INK });
    g.box(x - 76, 287, 152, 12, INK, PALE);
    for (let k = 0; k < 10; k++) g.path([[x - 56, 84 + 20 * k], [x - 56 + (k % 2 === 0 ? 26 : 15), 84 + 20 * k]], { color: INK });
  }
  // build.py renamed each path's nodes to the last node at the same point (a dict keyed by coordinates)
  const last = new Map(Object.entries(g.spec.nodes).map(([name, xy]) => [xy.join(','), name]));
  for (const p of g.spec.paths) p.nodes = p.nodes.map((n) => last.get(g.spec.nodes[n].join(',')));
  return g;
}

function dilutionBody(rawSvg, v) {
  if (!['1.5', '2'].includes(v.factor)) throw new RecipeError('choose 1.5 or 2 times the stock’s volume');
  const sized = (key, what, size, width) => [labelText(v, key, what), fitSize(String(v[key]).trim(), size, width, what)];
  let s = '';
  const [step, stepSize] = sized('step', 'the label over the arrow', 20, 150);
  s += text(310, 151, step, stepSize, TEAL);
  [[132, 'stock'], [488, 'diluted']].forEach(([x, key], j) => {
    let liquid = `<path d="M${x - 54} -90 q54 12 108 0 V0 H${x - 54}Z" fill="currentColor"/>`;
    if (j) {
      liquid = anim(liquid, 'dilute', `0%,15%{transform:scaleY(1);color:#4096cf}85%,100%{transform:scaleY(${v.factor});color:#99cfec}`)
        .replace('<g class', `<g transform="scale(1 ${v.factor})" color="#99cfec" class`);
    } else {
      liquid = liquid.replace('currentColor', '#4096cf');
    }
    const [title, titleSize] = sized(key, `cylinder ${j + 1}’s title`, 22, 230);
    const [note, noteSize] = sized(`${key}_note`, `the label under cylinder ${j + 1}`, 19, 230);
    s += group(0, 285, liquid) + text(x, 39, title, titleSize) + text(x, 329, note, noteSize);
  });
  const solute = labelText(v, 'solute', 'the solute');
  const footer = `Same amount of dissolved ${String(v.solute).trim()}`;
  return s + drawBody(rawSvg) + text(310, 377, `Same amount of dissolved ${solute}`, fitSize(footer, 21, 600, 'the line under the cylinders'), TEAL);
}

// def_7.1.2 boyle-comparison: P against V (a curve) and P against 1/V (a line), with a dot riding each (animated).
const BOYLE_INPUTS = inputsOf('boyle-comparison', 'Boyle’s law on two axes', 'The two graphs are the law itself; their titles and the notes can be reworded.', [
  textInput('title', 'Title', 'Fixed temperature and amount'),
  textInput('left', 'Left graph', 'Pressure vs. volume'),
  textInput('right', 'Right graph', 'Pressure vs. inverse volume'),
  textInput('note', 'Under the graphs', 'Both dots show the same gas sample at the same pressure.'),
]);

/**
 * Python's format(x, ".{digits}f"): the double's exact value rounded half to even (JavaScript's toFixed rounds an exact
 * tie up: -40.03125 is "-40.0313" there and "-40.0312" in the build). A negative value keeps its sign at zero ("-0.0000").
 */
export function pyFixed(x, digits) {
  const view = new DataView(new ArrayBuffer(8));
  view.setFloat64(0, Math.abs(x));
  const bits = view.getBigUint64(0);
  const exp = Number((bits >> 52n) & 0x7ffn);
  let mant = bits & ((1n << 52n) - 1n);
  let e = -1074;
  if (exp) {
    mant |= 1n << 52n;
    e = exp - 1075;
  }
  // |x| = num / 10^k exactly
  const [num, k] = e >= 0 ? [mant << BigInt(e), 0] : [mant * 5n ** BigInt(-e), -e];
  let scaled;
  if (k <= digits) {
    scaled = num * 10n ** BigInt(digits - k);
  } else {
    const div = 10n ** BigInt(k - digits);
    scaled = num / div;
    const twice = 2n * (num % div);
    if (twice > div || (twice === div && scaled % 2n === 1n)) scaled += 1n;
  }
  const str = scaled.toString().padStart(digits + 1, '0');
  const whole = str.slice(0, str.length - digits);
  return `${x < 0 || Object.is(x, -0) ? '-' : ''}${whole}${digits ? `.${str.slice(str.length - digits)}` : ''}`;
}

/** build.py's pos(j): the gas at step j of 100, on each graph (v from 1 to 5). */
function boylePos(j) {
  const v = 1 + (4 * j) / 100;
  return [[60 + 50 * v, 308 - 210 / v], [440 + 250 / v, 308 - 210 / v]];
}

function boyleParams() {
  const g = new Diagram(760, 380);
  for (const x of [60, 440]) g.path([[x, 84], [x, 308], [x + 274, 308]], { color: INK, width: 3 });
  g.path(Array.from({ length: 101 }, (_, j) => boylePos(j)[0]), { width: 4, color: BLUE });
  g.path([[440, 308], [690, 98]], { width: 4, color: TEAL });
  return g.params();
}

function boyleBody(rawSvg, v) {
  const sized = (key, what, size, width) => [labelText(v, key, what), fitSize(String(v[key]).trim(), size, width, what)];
  const [title, titleSize] = sized('title', 'the title', 23, 740);
  const [left, leftSize] = sized('left', 'the left graph’s title', 19, 350);
  const [right, rightSize] = sized('right', 'the right graph’s title', 19, 360);
  const [note, noteSize] = sized('note', 'the note under the graphs', 19, 740);
  let s = drawBody(rawSvg) + text(380, 32, title, titleSize) + text(188, 69, left, leftSize, BLUE) + text(575, 69, right, rightSize, TEAL);
  for (const j of [0, 1]) {
    const [x, y] = boylePos(100)[j];
    let keys = '';
    for (let k = 0; k <= 100; k++) {
      const [px, py] = boylePos(k)[j];
      keys += `${pyFixed(10 + k * 0.8, 1)}%{transform:translate(${pyFixed(px - x, 4)}px,${pyFixed(py - y, 4)}px)}`;
    }
    keys = '0%' + keys.split('%').slice(1).join('%').split('}')[0] + '}' + keys + '100%{transform:translate(0,0)}';
    s += anim(dot(pyNum(x), pyNum(y), 9, RUST, 'white'), `gas${j}`, keys) + text(34 + 380 * j, 99, 'P', 24) + text(336 + 380 * j, 335, ['V', '1/V'][j], 23);
  }
  return s + text(380, 369, note, noteSize, RUST);
}

// def_4.4.2 limiting-particle-counts: four reacting pairs before and after (animated: the bonds swap partners), and the
// two molecules of the excess reactant left over in a tray. Choose the halogen, and which reactant is in excess.
//
// build.py's react() read where science-comparison (model Reaction, count 1, progress 100) puts its eight atoms. They are
// pinned here (REACT_ATOMS); tests/figure_editor_recipes.test.mjs checks them against the vendored wasm, so a generator
// change is caught rather than drawn wrong.
export const REACT_ATOMS = [[110, 129], [150, 129], [110, 199], [150, 199], [355, 144], [425, 144], [355, 184], [425, 184]];
const SUB2 = '₂';
const LIMIT_INPUTS = inputsOf('limiting-particle-counts', 'Limiting reactant by particle count', 'Six molecules of one reactant meet four of the other; each pair makes two molecules of product, and two of the reactant in excess are left. Choose the halogen and which reactant is in excess.', [
  { key: 'halogen', label: 'Halogen', kind: { type: 'choice', options: Object.keys(HALOGENS) }, default: 'Cl' },
  { key: 'excess', label: 'Reactant in excess', kind: { type: 'choice', options: ['Hydrogen', 'Halogen'] }, default: 'Hydrogen' },
]);

function limitValues(v) {
  if (!HALOGENS[v.halogen]) throw new RecipeError('choose the halogen from the list');
  if (!['Hydrogen', 'Halogen'].includes(v.excess)) throw new RecipeError('choose which reactant is in excess');
  const X = v.halogen;
  const extra = v.excess === 'Hydrogen' ? 'H' : X;
  const other = v.excess === 'Hydrogen' ? X : 'H';
  return { X, extra, other };
}

function limitParams(v) {
  limitValues(v);
  const g = new Diagram(710, 480);
  g.arrow(324, 386, 173, TEAL);
  for (const x of [160, 550]) g.box(x - 136, 313, 272, 84, '#bad4dd', '#f3f8fa');
  return g.params();
}

/** build.py's react(): one pair of molecules before (A–A and B–B) and after (two A–B), with the bonds' animation. */
function react(A, B) {
  const start = REACT_ATOMS.slice(0, 4).map(([x, y]) => [x - 130, y - 164]);
  const end = REACT_ATOMS.slice(4).map(([x, y]) => [x - 390, y - 164]);
  const f = (n) => pyNum(n); // react() read the points as floats
  const atom = (j, x, y) => dot(f(x), f(y), 16, j < 2 ? PALE : PEACH, j < 2 ? BLUE : RUST) + text(f(x), f(y + 6), j < 2 ? A : B, 17);
  let before = [0, 2].map((j) => bond(...start[j], ...start[j + 1])).join('');
  let after = anim(before, 'oldbond', '0%,15%{opacity:1}27%,100%{opacity:0}').replace('<g class', '<g opacity="0" class')
    + anim([0, 1].map((j) => bond(...end[j], ...end[j + 2])).join(''), 'newbond', '0%,73%{opacity:0}85%,100%{opacity:1}');
  start.forEach(([x, y], j) => {
    const [u, w] = end[j];
    before += atom(j, x, y);
    after += move(atom(j, u, w), `r${j}`, f(x - u), f(y - w));
  });
  return [before, after];
}

function limitBody(rawSvg, v) {
  const { X, extra, other } = limitValues(v);
  // the halogen's atoms are always the peach ones; react() colours its first pair blue, so hydrogen goes first
  const [a, b] = react('H', X);
  const hx = `H${X}`;
  const [e2, o2] = [`${extra}${SUB2}`, `${other}${SUB2}`];
  const before = extra === 'H' ? `6 H${SUB2} + 4 ${X}${SUB2}` : `4 H${SUB2} + 6 ${X}${SUB2}`;
  let s = drawBody(rawSvg) + text(160, 34, before, 24) + text(550, 34, `8 ${hx} + 2 ${e2}`, 24);
  for (let j = 0; j < 4; j++) {
    for (const [x, model] of [[160, a], [550, b]]) s += group(pyNum(x + ((j % 2) - 0.5) * 138), 111 + 127 * Math.floor(j / 2), model, 1.08);
  }
  const [fill, edge] = extra === 'H' ? [PALE, BLUE] : [PEACH, RUST];
  for (const x of [160, 550]) {
    for (const c of [x - 60, x + 60]) {
      s += bond(c - 20, 355, c + 20, 355);
      for (const u of [c - 20, c + 20]) s += dot(u, 355, 16, fill, edge) + text(u, 361, extra, 17);
    }
  }
  return s + text(160, 430, `Two extra ${e2} molecules`, 19, edge) + text(550, 430, `Two ${e2} remain`, 19, edge) + text(550, 459, `No ${o2} remains`, 18, extra === 'H' ? RUST : BLUE);
}

function limitAlt(v) {
  const { X, extra } = limitValues(v);
  const [element, ion] = HALOGENS[X];
  const words = { H: 'two-hydrogen', [X]: `two-${element}` };
  const other = extra === 'H' ? X : 'H';
  const [n, m] = extra === 'H' ? ['six', 'four'] : ['four', 'six'];
  const gone = other === 'H' ? 'hydrogen' : element;
  return `Before reaction there are ${n} two-hydrogen molecules and ${m} ${words[X]} molecules. After the reaction there are eight hydrogen ${ion} molecules and two remaining ${words[extra]} molecules. No ${gone} molecules remain. Each H${SUB2} and ${X}${SUB2} pair yields two H${X} molecules in the count model.`;
}

const labelAlt = (inputs) => (values, bookAlt) => followAlt(bookAlt, inputs, values);
const labelGaps = (inputs) => (values, bookAlt) => altGaps(bookAlt, inputs, values);
const fromDiagram = (make) => () => make().params();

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
  // Owns its controls (see "Recipes with their own controls"): two elements, each molecule's atom counts and its name.
  'molecular-prefixes': {
    generator: 'geometry-diagram',
    free: '*',
    inputs: PREFIX_INPUTS,
    width: 600,
    height: 330,
    params: prefixParams,
    compose: prefixBody,
    describe: prefixAlt,
  },
  // Labelled diagrams (see "labelled geometry-diagram figures"): their labels, plus what each says it changes.
  'acid-name-patterns': { generator: 'geometry-diagram', free: '*', inputs: ACID_INPUTS, width: 604, height: 365, params: acidParams, compose: acidBody, describe: labelAlt(ACID_INPUTS), gaps: labelGaps(ACID_INPUTS) },
  'thermal-equilibrium': {
    generator: 'geometry-diagram', free: '*', inputs: THERMAL_INPUTS, width: 660, height: 226, params: thermalParams, compose: thermalBody,
    describe: labelAlt(THERMAL_INPUTS), gaps: labelGaps(THERMAL_INPUTS), light: ['--hot:#a53d16', '--cold:#006592'],
  },
  'mass-moles-entities': { generator: 'geometry-diagram', free: '*', inputs: MOLE_INPUTS, width: 760, height: 214, params: fromDiagram(moleDiagram), compose: moleBody, describe: labelAlt(MOLE_INPUTS), gaps: labelGaps(MOLE_INPUTS) },
  'valence-transfer': { generator: 'geometry-diagram', free: '*', inputs: VALENCE_INPUTS, width: 620, height: 380, params: valenceParams, compose: valenceBody, describe: valenceAlt, animated: true },
  'dilution-comparison': {
    generator: 'geometry-diagram', free: '*', inputs: DILUTION_INPUTS, width: 620, height: 394, params: fromDiagram(dilutionDiagram), compose: dilutionBody,
    describe: labelAlt(DILUTION_INPUTS), gaps: labelGaps(DILUTION_INPUTS), animated: true,
  },
  'boyle-comparison': { generator: 'geometry-diagram', free: '*', inputs: BOYLE_INPUTS, width: 760, height: 386, params: boyleParams, compose: boyleBody, describe: labelAlt(BOYLE_INPUTS), gaps: labelGaps(BOYLE_INPUTS), animated: true },
  'limiting-particle-counts': { generator: 'geometry-diagram', free: '*', inputs: LIMIT_INPUTS, width: 710, height: 480, params: limitParams, compose: limitBody, describe: limitAlt, animated: true },
  theme: {
    generator: '*', // any generator
    free: '*', // every setting: it follows the drawing it is given
    size: viewSize,
    compose: themeBody,
  },
};

/** Apply a recipe to the generator's raw SVG. `meta` carries the figure's class, title and alt text; `values` are a
 *  recipe's own inputs (all of them, defaults included) when it owns its controls. Throws RecipeError. */
export function applyRecipe(name, rawSvg, meta, values = null) {
  const r = RECIPES[name];
  if (!r) throw new Error(`no recipe named ${name}`);
  if (r.inputs && !values) throw new Error(`the ${name} recipe draws from its own controls: pass their values`);
  if (r.full) return r.full(rawSvg, meta);
  const { width, height } = r.size ? r.size(rawSvg) : r;
  return themeWrap({ cls: meta.cls, width, height, title: meta.title, alt: meta.alt, body: r.compose(rawSvg, values), animated: !!r.animated, light: r.light });
}

/** Whether a recipe owns the controls of a figure drawn by this generator (it has `inputs` and draws the generator). */
export function ownsControls(name, generator) {
  return Boolean(RECIPES[name]?.inputs) && recipeFits(name, generator);
}

/** A recipe's own controls, in the shape of a generator's param_schema (a copy: callers may not change the recipe). */
export function recipeSchema(name) {
  const inputs = RECIPES[name]?.inputs;
  return inputs ? structuredClone(inputs) : null;
}

/** The generator params that draw a recipe's input values (all of them, defaults included). Throws RecipeError. */
export function generatorParams(name, values) {
  return RECIPES[name].params(values);
}

/** The changed controls a recipe's description cannot follow (the teacher rewords the description), or []. */
export function recipeAltGaps(name, values, bookAlt = '') {
  const r = RECIPES[name];
  return r?.gaps ? r.gaps(values, bookAlt) : [];
}

/** The description a recipe writes for its input values (from the book's, `bookAlt`, for a labelled diagram), or null
 *  when it does not write one. Throws RecipeError. */
export function recipeAlt(name, values, bookAlt = '') {
  const r = RECIPES[name];
  return r?.describe ? r.describe(values, bookAlt) : null;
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
