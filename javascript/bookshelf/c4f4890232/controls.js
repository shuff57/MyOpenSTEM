// Controls for a verSHion figure generator, built from the schema its WASM exports (param_schema).
//
// The first half is pure (no DOM) so node can test it: it knows how to start from a generator's defaults, apply the
// values a book or a draft stores, turn what a control produced back into a typed value, and keep only what differs
// from the defaults (the same "changed params only" shape a verSHion share link uses).
//
// The second half builds the form. Nothing here talks to the network, the wasm or storage.

/** Start from the generator's defaults and lay `overrides` over them. Unknown keys are returned, not applied. */
export function initialValues(schema, overrides = {}) {
  const values = {};
  for (const p of schema.params) values[p.key] = p.default;
  const unknown = [];
  for (const [key, value] of Object.entries(overrides || {})) {
    if (Object.hasOwn(values, key)) values[key] = value;
    else unknown.push(key);
  }
  return { values, unknown };
}

/** Only the params whose value differs from the generator's default, in the generator's own order. */
export function changedParams(schema, values) {
  const out = {};
  for (const p of schema.params) {
    if (!Object.hasOwn(values, p.key)) continue;
    if (!sameValue(values[p.key], p.default)) out[p.key] = values[p.key];
  }
  return out;
}

function sameValue(a, b) {
  if (typeof a === 'number' && typeof b === 'number') return Math.abs(a - b) < 1e-12;
  return a === b;
}

/** Turn what a form control reports into the typed value the generator expects, or null when it is not one yet. */
export function coerce(param, raw) {
  const t = param.kind.type;
  if (t === 'bool') return raw === true || raw === 'true' || raw === 'on';
  if (t === 'float' || t === 'int') {
    if (raw === '' || raw === null || raw === undefined) return null;
    const n = Number(raw);
    if (!Number.isFinite(n)) return null;
    return t === 'int' ? Math.trunc(n) : n;
  }
  return String(raw ?? '');
}

/** Problems with a value for this control (empty when fine). The generator also clamps; this is for the form. */
export function problems(param, value) {
  const k = param.kind;
  switch (k.type) {
    case 'choice':
      return k.options.includes(value) ? [] : [`${param.label}: “${value}” is not one of the choices`];
    case 'float':
    case 'int':
      if (typeof value !== 'number' || !Number.isFinite(value)) return [`${param.label}: needs a number`];
      if (value < k.min || value > k.max) return [`${param.label}: ${value} is outside ${k.min} to ${k.max}`];
      return [];
    case 'bool':
      return typeof value === 'boolean' ? [] : [`${param.label}: needs yes or no`];
    default:
      return typeof value === 'string' ? [] : [`${param.label}: needs text`];
  }
}

/** Every problem across a set of values, keyed by control. */
export function allProblems(schema, values) {
  const out = {};
  for (const p of schema.params) {
    const found = problems(p, values[p.key]);
    if (found.length) out[p.key] = found;
  }
  return out;
}

// ---------------------------------------------------------------------------------------------------------------
// DOM

/**
 * Fill `container` with one labelled control per param. `onChange(key, value)` fires with a typed value; a control
 * showing something that is not yet a valid value (an emptied number box) reports nothing until it is one.
 * Returns `{ set(values) }` to push new values back into the form (reset, swap).
 */
export function renderControls(container, schema, values, onChange, doc = container.ownerDocument) {
  container.textContent = '';
  const inputs = new Map();
  for (const p of schema.params) {
    const id = `ctl-${schema.id}-${p.key}`;
    const row = doc.createElement('div');
    row.className = 'ctl';
    row.dataset.key = p.key;

    const label = doc.createElement('label');
    label.htmlFor = id;
    label.textContent = p.label;

    let input;
    const k = p.kind;
    if (k.type === 'choice' || k.type === 'color') {
      input = doc.createElement('select');
      for (const opt of k.type === 'choice' ? k.options : k.palette) {
        const o = doc.createElement('option');
        o.value = o.textContent = opt;
        input.append(o);
      }
    } else if (k.type === 'bool') {
      input = doc.createElement('input');
      input.type = 'checkbox';
      row.classList.add('ctl-bool');
    } else if (k.type === 'float' || k.type === 'int') {
      input = doc.createElement('input');
      input.type = 'number';
      input.min = k.min;
      input.max = k.max;
      input.step = k.type === 'int' ? 1 : k.step;
      input.inputMode = 'decimal';
    } else if (k.type === 'long' || k.type === 'list' || k.type === 'data') {
      input = doc.createElement('textarea');
      input.rows = 4;
      input.spellcheck = false;
    } else {
      input = doc.createElement('input');
      input.type = 'text';
    }
    input.id = id;
    input.name = p.key;
    if (p.hint) {
      const hint = doc.createElement('small');
      hint.id = `${id}-hint`;
      hint.textContent = p.hint;
      input.setAttribute('aria-describedby', hint.id);
      row.append(label, input, hint);
    } else {
      row.append(label, input);
    }

    const read = () => (k.type === 'bool' ? input.checked : input.value);
    const send = () => {
      const typed = coerce(p, read());
      if (typed === null) return;
      onChange(p.key, typed);
    };
    input.addEventListener(k.type === 'bool' || k.type === 'choice' || k.type === 'color' ? 'change' : 'input', send);
    inputs.set(p.key, { input, p });
    container.append(row);
  }

  const set = (next) => {
    for (const [key, { input, p }] of inputs) {
      if (!Object.hasOwn(next, key)) continue;
      if (p.kind.type === 'bool') input.checked = !!next[key];
      else input.value = String(next[key]);
    }
  };
  set(values);
  return { set };
}
