// Saving a figure draft from the editor: a Suggestion of kind 'figure' (POST /api/suggestions), which only the book's
// editors and the Admin may file and only the Admin accepts (functions/_lib/figure_drafts.js is the server side).
//
// Pure helpers, so node can test them. tieText and brokenTies mirror the server's (tests/figure_editor_drafts.test.mjs
// holds the two to the same answers): the editor uses them to warn as you change a value, the server recomputes them
// for what the author reads.

/** A value as the section text quotes it. `reading`: a cylinder reading, at least one decimal, with its unit. */
export function tieText(format, value, unit) {
  if (format === 'reading') {
    const n = Number(value);
    if (!Number.isFinite(n)) return String(value);
    const t = String(Math.round(n * 100) / 100);
    return `${t.includes('.') ? t : `${t}.0`} ${unit || 'mL'}`;
  }
  return String(value);
}

/** The part of a setting a tie quotes ('' when absent); the same answers as the server's and the build's. */
export function tieValue(format, value, unit) {
  if (format === 'reading') return tieText('reading', value, unit);
  if (format === 'value') return String(value ?? '');
  if (format.startsWith('item:')) {
    const key = format.slice(5);
    for (const part of String(value ?? '').split(',')) {
      const at = part.indexOf(':');
      if (at >= 0 && part.slice(0, at).trim() === key) return part.slice(at + 1).trim();
    }
    return '';
  }
  if (format.startsWith('cell:')) {
    const [, row, col] = format.split(':').map(Number);
    const rows = String(value ?? '').split('\n');
    if (rows.length <= row) return '';
    return rows[row].split(',').map((c) => c.trim())[col] ?? '';
  }
  return '';
}

/** How the section text writes a tie's value for these settings, or ''. */
export function tieQuote(tie, values) {
  const v = tieValue(tie.format, values[tie.param], values.unit);
  return v === '' ? '' : (tie.template || '{}').replace('{}', v);
}

/** The ties a figure's values break: [{ param, was, now, occurrences }]. A swapped generator breaks them all. */
export function brokenTies(entry, generator, values) {
  const ties = entry.ties || [];
  if (generator !== entry.generator) return ties.map((t) => ({ param: t.param, was: t.text, now: '', occurrences: t.occurrences || [] }));
  const out = [];
  for (const t of ties) {
    const now = tieQuote(t, values);
    if (now !== t.text) out.push({ param: t.param, was: t.text, now, occurrences: t.occurrences || [] });
  }
  return out;
}

/** The book's description with each changed quoted value replaced (whole values only, as the build matched them). */
export function proposedAlt(bookAlt, ties) {
  let alt = bookAlt;
  for (const t of ties) {
    if (!t.now) continue;
    const esc = t.was.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    alt = alt.replace(new RegExp(`(?<![\\w.])${esc}(?![\\w])`, 'g'), t.now);
  }
  return alt;
}

/** Whether there is anything to save: another generator, other values, or another description. */
export function hasChange(entry, generator, params, alt) {
  if (generator !== entry.generator) return true;
  const keys = new Set([...Object.keys(entry.params), ...Object.keys(params)]);
  for (const k of keys) if (entry.params[k] !== params[k]) return true;
  return alt.trim() !== entry.alt;
}

/** The request body for POST /api/suggestions. `params` are the changed-from-default values the editor shows. */
export function draftBody({ book, entry, generator, params, alt, reason, recipe, recipeNote, url }) {
  return {
    kind: 'figure',
    book,
    url,
    figure: entry.figure_number,
    base: { generator: entry.generator, params: entry.params },
    generator,
    params,
    alt: alt.trim(),
    reason: (reason || '').trim(),
    recipe: recipe || null,
    recipeNote: recipeNote || '',
  };
}

/** A draft link's data (`?draft=` from the Suggestions page), or null when it is not one. */
export function decodeDraft(b64url) {
  if (typeof b64url !== 'string' || !/^[\w-]{1,20000}$/.test(b64url)) return null;
  try {
    const b64 = b64url.replace(/-/g, '+').replace(/_/g, '/');
    const bytes = Uint8Array.from(atob(b64 + '='.repeat((4 - (b64.length % 4)) % 4)), (c) => c.charCodeAt(0));
    const d = JSON.parse(new TextDecoder().decode(bytes));
    if (!d || typeof d !== 'object' || typeof d.generator !== 'string' || !d.params || typeof d.params !== 'object' || Array.isArray(d.params)) return null;
    return { id: Number.isInteger(d.id) ? d.id : null, generator: d.generator, params: d.params, alt: typeof d.alt === 'string' ? d.alt : '' };
  } catch {
    return null;
  }
}

/** What to tell the teacher after a save, from the response status and its error text. */
export function saveMessage(status, body) {
  if (status === 201) return { kind: 'ok', text: `Saved as draft #${body.id}. The author reviews it with the book’s other suggestions; nothing changes in the book until they accept it.` };
  if (status === 401) return { kind: 'signin', text: 'Sign in as an editor of this book to save a draft.' };
  if (status === 403) return { kind: 'error', text: body.error || 'You are not an editor of this book.' };
  if (status === 409) return { kind: 'error', text: body.error || 'The figure changed in the book since this page loaded. Reload and make your change again.' };
  if (status === 429) return { kind: 'error', text: body.error || 'You have saved a lot of drafts today. Please try again tomorrow.' };
  return { kind: 'error', text: body.error || `The draft could not be saved (${status}). Please try again.` };
}
