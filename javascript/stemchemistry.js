/* Interactive chemistry models for ordinary MyOpenSTEM answers. The model
 * never owns the response. Its state comes from the original controls after
 * every edit, attempt, or restoration of a saved question. */
window.stemChemistry = function (ui) {
  'use strict';

  const {t, make, draw, action, choose, optionLabel, locked, listen, read, write, clamp} = ui;

  function add(parent, tag, cls, text) {
    const node = make(tag, cls, text);
    parent.appendChild(node);
    return node;
  }

  function text(node, value) {
    if (node.textContent !== String(value)) { node.textContent = value; }
  }

  function label(el, name) { el.setAttribute('aria-label', name); }
  function pressed(el, active) { el.setAttribute('aria-pressed', String(active)); }
  function list(value) { return value ? value.split('|').map(s => s.trim()) : []; }
  function valid(value) {
    return typeof value === 'string' && value.trim() && value.length <= 64;
  }

  function button(parent, name, callback, cls = '') {
    return action(parent, name, 'sc-btn ' + cls, callback);
  }

  function panel(model, title, help) {
    const head = add(model, 'div', 'sc-head');
    add(head, 'strong', 'sc-title', title);
    const indicator = add(head, 'span', 'sc-caption');
    label(model, title);
    add(model, 'div', 'sc-help', help);
    return indicator;
  }

  function svgFrame(parent, w, h, cls) {
    const svg = draw(parent, 'svg', {viewBox: '0 0 ' + w + ' ' + h, class: cls, 'aria-hidden': 'true'});
    svg.setAttribute('focusable', 'false');
    return svg;
  }

  function group(parent, name, cls = '') {
    const g = add(parent, 'div', 'sc-tools ' + cls);
    g.setAttribute('role', 'group');
    label(g, name);
    return g;
  }

  function integer(input, lo, hi) {
    const n = read(input);
    return Number.isInteger(n) && n >= lo && n <= hi ? n : null;
  }

  // Write strings to preserve precision beyond the default graph rounding.
  function enter(input, value) {
    if (!locked(input)) { write(input, value === null ? null : String(value)); }
  }

  // An explicit zero is a response. The adjacent clear button always restores
  // the unanswered state, even if the value came from a previous session.
  function counter(parent, name, input, min = 0, max = 999, offerZero = false) {
    const wrap = group(parent, name, 'sc-counter');
    const title = add(wrap, 'span', 'sc-counter-label', name);
    function change(delta) {
      const field = input();
      const v = integer(field, min, max);
      enter(field, clamp((v ?? 0) + delta, min, max));
    }
    const minus = button(wrap, '−', () => change(-1));
    const amount = add(wrap, 'output', 'sc-readout');
    const plus = button(wrap, '+', () => change(1));
    const zero = offerZero ? button(wrap, '0', () => enter(input(), 0)) : null;
    const clear = button(wrap, t('Clear'), () => enter(input(), null), 'sc-clear');
    return function sync(current = name) {
      const field = input();
      text(title, current);
      label(wrap, current);
      label(amount, current);
      const value = integer(field, min, max);
      text(amount, value === null ? (field.value.trim() ? '?' : '—') : value);
      label(minus, t('Decrease') + ' ' + current);
      label(plus, t('Increase') + ' ' + current);
      label(clear, t('Clear') + ' ' + current);
      minus.disabled = locked(field) || value === min || (value === null && min > 0);
      plus.disabled = locked(field) || value === max;
      if (zero) {
        label(zero, t('Set to zero') + ' · ' + current);
        zero.disabled = locked(field) || value === 0;
      }
      clear.disabled = locked(field) || !field.value;
    };
  }

  /* Parse the printed formula, including nested groups and ionic charges.
   * Coefficients come exclusively from the student. Unsupported notation
   * leaves the original question intact instead of displaying partial counts. */
  function composition(raw) {
    const atoms = Object.create(null);
    const formula = raw.replace(/\((aq|g|s|l)\)$/, '').replace(/[\u2080-\u2089]/g, c => c.charCodeAt(0) - 8320);
    const suffix = formula.match(/([⁰¹²³⁴⁵⁶⁷⁸⁹]*)([⁺⁻])$/);
    const body = suffix ? formula.slice(0, suffix.index) : formula;
    const tokens = body.match(/[A-Z][a-z]?|\d+|[()]/g);
    if (!tokens || tokens.join('') !== body || tokens.length > 80) { return null; }
    const stack = [atoms];
    for (let i = 0; i < tokens.length; i++) {
      const token = tokens[i];
      if (token === '(') { stack.push(Object.create(null)); continue; }
      let parts;
      if (token === ')') {
        if (stack.length === 1) { return null; }
        parts = stack.pop();
        if (!Object.keys(parts).length) { return null; }
      } else {
        if (!/^[A-Z]/.test(token)) { return null; }
        parts = {[token]: 1};
      }
      const factor = /^\d+$/.test(tokens[i + 1]) ? Number(tokens[++i]) : 1;
      if (factor < 1 || factor > 999) { return null; }
      const target = stack[stack.length - 1];
      for (const atom of Object.keys(parts)) {
        target[atom] = (target[atom] || 0) + parts[atom] * factor;
        if (target[atom] > 1000000) { return null; }
      }
    }
    if (stack.length !== 1 || !Object.keys(atoms).length) { return null; }
    if (suffix) {
      const magnitude = Number([...suffix[1]].map(c => '⁰¹²³⁴⁵⁶⁷⁸⁹'.indexOf(c)).join('') || '1');
      if (!magnitude || magnitude > 99) { return null; }
      atoms.charge = (suffix[2] === '⁻' ? -1 : 1) * magnitude;
    }
    return atoms;
  }

  function equation(value, printed = false) {
    const sides = (value || '').split(/\s*→\s*/);
    if (sides.length !== 2) { return null; }
    const terms = [];
    for (let side = 0; side < 2; side++) {
      for (const term of sides[side].split(/\s*\+\s*/)) {
        const formula = printed ? term.replace(/^\d+\s*/, '') : term;
        if (!valid(formula)) { return null; }
        const atoms = composition(formula);
        if (!atoms || terms.length >= 12) { return null; }
        terms.push({side, term, formula, atoms});
      }
    }
    return terms;
  }

  function symbols(terms) {
    return [...new Set(terms.flatMap(term => Object.keys(term.atoms)))];
  }

  function separator(parent, terms, index) {
    if (index > 0) {
      add(parent, 'span', 'sc-operator', terms[index - 1].side === terms[index].side ? '+' : '→');
    }
  }

  // A single □ stands for a product the student picks from the radio group in
  // the same wrapper. Its atoms come from that choice, right or wrong.
  function balance({data, model, numbers, choices, selects}) {
    const terms = equation((data.equation || '').replace(/→\s*□\s*$/, '→ H'));
    if (!terms || terms.length !== numbers.length || selects.length) { return; }
    const open = /→\s*□\s*$/.test(data.equation) ? terms[terms.length - 1] : null;
    if (!!open !== !!choices.length || (open && choices.some(f =>
      f.type !== 'radio' || f.name !== choices[0].name || !composition(optionLabel(f))))) { return; }
    const candidates = choices.map(f => ({atoms:composition(optionLabel(f))}));
    const compare = data.display === 'compare';
    const caption = panel(model, t('Atom balance'), t('Choose a formula and change its coefficient. The subscripts stay fixed.'));
    let active = 0;
    const strip = group(model, t('Equation'), 'sc-equation');
    const tokens = terms.map((term, i) => {
      separator(strip, terms, i);
      const pick = button(strip, '', () => { active = i; sync(); }, 'sc-term');
      const count = add(pick, 'span', 'sc-coefficient');
      const name = add(pick, 'span', '', term.formula);
      return {pick, count, name};
    });
    const step = counter(model, t('Coefficient'), () => numbers[active], 1);
    const chart = add(model, 'div', 'sc-ledger');
    const legend = add(chart, 'div', 'sc-sides');
    add(legend, 'span', '', t('Reactants'));
    add(legend, 'span', '', t('Products'));
    const printed = terms.filter(term => term !== open).concat(candidates);
    const elements = symbols(printed).filter(e => e !== 'charge');
    if (printed.some(term => term.atoms.charge)) { elements.push('charge'); }
    const rows = elements.map(element => {
      const row = add(chart, 'div', 'sc-row');
      const left = add(row, 'span', 'sc-n');
      const lbar = add(row, 'span', 'sc-measure');
      add(row, 'strong', 'sc-element', element === 'charge' ? t('Charge') : element);
      const rbar = add(row, 'span', 'sc-measure sc-product');
      const right = add(row, 'span', 'sc-n');
      return {element, row, left, lbar, rbar, right};
    });
    const summary = add(model, 'div', 'sc-note');
    summary.setAttribute('role', 'status');
    function sync() {
      const values = numbers.map(f => integer(f, 1, 999));
      const filled = values.filter(v => v !== null).length;
      const chosen = open && choices.find(f => f.checked);
      if (open) {
        open.formula = open.term = chosen ? optionLabel(chosen) : t('Product');
        open.atoms = chosen ? composition(open.formula) : null;
        text(tokens[terms.length - 1].name, open.formula);
      }
      const complete = filled === numbers.length && (!open || !!chosen);
      tokens.forEach(({pick, count}, i) => {
        const empty = !numbers[i].value.trim();
        const v = values[i] ?? (empty ? '□' : '?');
        text(count, v);
        label(pick, (terms[i].side ? t('Product') : t('Reactant')) + ' ' + terms[i].term + ', ' + t('coefficient') + ' ' + (empty ? t('unset') : v));
        pressed(pick, active === i);
      });
      step(terms[active].formula);
      let equal = true;
      rows.forEach(({element, row, left, lbar, rbar, right}) => {
        const totals = [0, 0], known = [true, true];
        terms.forEach(({atoms, side}, i) => {
          if (!atoms) { known[side] = false; return; }
          if (!atoms[element]) { return; }
          if (values[i] === null) { known[side] = false; }
          else { totals[side] += atoms[element] * values[i]; }
        });
        const ready = known.every(Boolean);
        const match = ready && totals[0] === totals[1];
        equal = equal && match;
        row.classList.toggle('sc-even', match);
        // When a separate question asks for totals, show equality only.
        const masked = compare || element === 'charge';
        [left, right].forEach((target, side) => {
          const v = totals[side];
          text(target, !known[side] ? '–' : masked ? (match ? '=' : '•') : v);
          const ratio = Math.abs(v) / Math.max(1, ...totals.map(Math.abs));
          const pct = !known[side] ? 0 : masked ? (match ? 100 : 45) : 100 * ratio;
          [lbar, rbar][side].style.setProperty('--sc-fill', pct + '%');
        });
        label(row, (element === 'charge' ? t('Charge') : element) + ' · ' +
          (ready ? (match ? t('equal') : t('unequal')) : t('incomplete')));
      });
      text(caption, filled + ' / ' + numbers.length);
      text(summary, numbers.some((f, i) => f.value.trim() && values[i] === null) ?
        t('Use positive whole coefficients up to 999 for this model.') :
        open && !chosen ? t('Choose the product below to compare atoms.') :
        !complete ? t('Include a 1 for any unchanged formula.') :
        equal ? t('Both sides agree. Check the smallest whole-number ratio.') : t('The two sides still differ.'));
    }
    numbers.forEach((f, i) => f.addEventListener('focus', () => { active = i; sync(); }));
    return sync;
  }


  // Highlight complete element symbols in an equation without disclosing
  // the requested atom totals. A selected equation can itself be incorrect.
  function trace({data, model, numbers, choices, selects}) {
    const elements = list(data.elements);
    const sides = data.display === 'sides';
    const fixed = list(data.equation);
    const checklist = fixed.length && !numbers.length && choices.length &&
      choices.every(f => f.type === 'checkbox' && f.name.split('[')[0] === choices[0].name.split('[')[0]);
    const equations = (fixed.length ? fixed : choices.map(optionLabel)).map(s => equation(s, true));
    if (!equations.length || equations.some(terms => !terms) ||
        (sides ? numbers.length !== 2 : elements.length !== numbers.length)) { return; }
    const symbolsHere = [...new Set(equations.flatMap(symbols))].filter(e => e !== 'charge');
    if (elements.some(e => !symbolsHere.includes(e)) ||
        (!fixed.length && (!choices.every(f => f.type === 'radio' && f.name === choices[0].name) ||
          equations.some(terms => elements.some(e => !symbols(terms).includes(e)))))) { return; }
    const caption = panel(model, t('Trace an element'), !fixed.length ?
      t('Pick an equation below. Highlight a symbol and record your count for one side.') :
      sides ? t('Switch equations and follow one symbol. Record your counts for the unequal pair.') :
      numbers.length ? t('Follow a symbol from left to right. Tally the atoms on one side.') :
        selects.length ? t('Pick a symbol and compare its place on both sides of the arrow. Then answer below.') :
        t('Pick a symbol to follow its atoms through the change. Use the printed coefficients in your explanation.'));
    if (checklist) {
      model.classList.add('sc-checklist');
      caption.setAttribute('aria-live', 'polite');
    }
    const tabs = group(model, t('Equation'));
    let index = 0, active = 0;
    const tabButtons = fixed.length > 1 ? fixed.map((s, j) =>
      button(tabs, String.fromCharCode(65 + j), () => { index = j; sync(); })) : [];
    tabs.hidden = !tabButtons.length;
    const formula = add(model, 'div', 'sc-equation sc-trace');
    const picks = group(model, t('Highlight an element'));
    const options = elements.length ? elements : symbolsHere;
    const keys = options.map((e, j) => button(picks, e, () => { active = j; sync(); }, 'sc-symbol'));
    const counters = sides ?
      [counter(model, t('Left'), () => numbers[0]), counter(model, t('Right'), () => numbers[1])] :
      numbers.length ? [counter(model, '', () => numbers[active])] : [];
    let last = '';
    function sync() {
      if (!fixed.length) { index = choices.findIndex(f => f.checked); }
      const terms = equations[index];
      tabButtons.forEach((b, j) => pressed(b, j === index));
      const available = terms ? symbols(terms) : [];
      if (terms && !available.includes(options[active])) {
        const next = options.findIndex(el => available.includes(el));
        if (next >= 0) { active = next; }
      }
      const symbol = options[active];
      text(caption, checklist ? symbol + ' · ' + choices.filter(f => f.checked).length + ' ' + t('selected') : symbol || '');
      keys.forEach((b, j) => {
        b.hidden = !!terms && !available.includes(options[j]);
        pressed(b, active === j);
      });
      const token = index + '/' + active;
      if (last !== token) {
        formula.replaceChildren();
        if (!terms) { text(formula, t('Your selected equation will appear here.')); }
        else {
          terms.forEach(({term}, j) => {
            separator(formula, terms, j);
            const piece = add(formula, 'span', 'sc-molecule');
            term.split(/([A-Z][a-z]?[₀-₉0-9]*)/).filter(Boolean).forEach(part => {
              const selected = part.replace(/[₀-₉0-9]+$/, '') === symbol;
              add(piece, selected ? 'mark' : 'span', '', part);
            });
          });
        }
        last = token;
      }
      if (sides) { counters.forEach(show => show()); }
      else if (counters.length) { counters[0](symbol + ' · ' + t('atoms')); }
    }
    if (!sides) {
      numbers.forEach((input, j) => input.addEventListener('focus', () => { active = j; sync(); }));
    }
    return sync;
  }

  // Interpret only the printed alternatives. Use whole formula units for
  // the counts, so a 2:1 salt never looks like equal numbers of ions.
  function particleView(parent, solute, value) {
    const svg = svgFrame(parent, 128, 76, 'sc-solution');
    draw(svg, 'path', {d:'M3 4 V64 Q3 73 12 73 H116 Q125 73 125 64 V4', class:'sc-outline'});
    if (/solid/i.test(value)) {
      bar(svg, 16, 39, 96, 30, 'sc-core', 3);
      draw(svg, 'text', {x:64, y:58, class:'sc-sign'}, solute);
      return;
    }
    const particles = [];
    if (/[⁻⁺]/.test(value)) {
      for (const piece of value.split(/\s*\+\s*/)) {
        const match = piece.match(/^(\d*)([^\s]+?)([⁰¹²³⁴⁵⁶⁷⁸⁹]*[⁺⁻])(?:\(aq\))?$/);
        if (!match || +match[1] > 6 || !composition(match[2])) { return; }
        const sign = match[3].replace(/[⁰¹²³⁴⁵⁶⁷⁸⁹]/g, c => '⁰¹²³⁴⁵⁶⁷⁸⁹'.indexOf(c))
          .replace('⁺', '+').replace('⁻', '−');
        for (let i = 0; i < +(match[1] || 1); i++) { particles.push(sign); }
      }
    } else if (/neutral/i.test(value)) {
      const atoms = composition(solute);
      if (!atoms) { return; }
      for (const [element, count] of Object.entries(atoms)) {
        if (element === 'charge' || count > 6) { return; }
        for (let i = 0; i < count; i++) { particles.push(element); }
      }
    }
    if (!particles.length || particles.length > 6) { return; }
    const sites = [[22, 17], [104, 19], [64, 25], [32, 51], [97, 51], [65, 57]];
    const count = Math.floor(6 / particles.length) * particles.length;
    for (let i = 0; i < count; i++) {
      const mark = particles[i % particles.length], [cx, cy] = sites[i];
      const color = mark.endsWith('−') ? 'sc-warm' : mark.endsWith('+') ? 'sc-cool' : 'sc-core';
      draw(svg, 'circle', {cx, cy, r:11, class:color});
      draw(svg, 'text', {x:cx, y:cy + 4, class:'sc-sign'}, mark);
    }
  }

  function ions({data, model, choices}) {
    const spectator = data.kind === 'ions';
    if (choices.length < 2 || choices.some(f => f.type !== (spectator ? 'checkbox' : 'radio'))) { return; }
    if (!spectator && !valid(data.solute)) { return; }
    if (choices.some(f => !valid(optionLabel(f)) || f.name.split('[')[0] !== choices[0].name.split('[')[0])) { return; }
    const caption = panel(model, spectator ? t('Spectator ions') : data.solute,
      spectator ? t('Tap an ion to cross it out as a spectator. Tap again to bring it back.') :
        t('Choose a particle view for the dissolved salt. Your selection also marks the answer below.'));
    const tray = group(model, spectator ? t('Cross out spectator ions') : t('Particle views'), 'sc-particles');
    const tiles = choices.map(field => {
      const value = optionLabel(field);
      const pick = button(tray, '', () => { if (!locked(field)) { field.click(); } }, 'sc-particle');
      if (!spectator) { particleView(pick, data.solute, value); }
      add(pick, 'span', 'sc-ion', value);
      return pick;
    });
    if (!spectator) { add(model, 'div', 'sc-note', t('The labels show charges or neutral atom symbols. Particle sizes are schematic.')); }
    return function sync() {
      tiles.forEach((b, i) => {
        b.disabled = locked(choices[i]);
        pressed(b, choices[i].checked);
        b.classList.toggle('sc-crossed', spectator && choices[i].checked);
      });
      const count = choices.filter(f => f.checked).length;
      text(caption, spectator ? count + ' ' + t('crossed out') : count ? t('Selected') : t('Choose one'));
    };
  }


  /* Lewis structures. The answer list may shuffle independently of the
   * printed skeleton, so associate each line count with the visible option. */
  function lewis({data, model, numbers, selects, choices}) {
    const atoms = list(data.atoms);
    const hydrogen = data.layout === 'hydrogen';
    const mirror = data.layout === 'symmetric';
    const radio = choices.length === 3 && choices.every(f => f.type === 'radio' && f.name === choices[0].name);
    if (!valid(data.species) || !['', 'symmetric', 'hydrogen'].includes(data.layout || '') ||
        !atoms.every(valid) || numbers.length !== 3 ||
        atoms.length !== (hydrogen ? 1 : 2) || selects.length !== (hydrogen || radio ? 0 : 1) ||
        (choices.length && (!radio || hydrogen))) { return; }
    const bond = hydrogen ? numbers[1] : selects[0];
    const pairs = hydrogen ? numbers.slice(2) : numbers.slice(1);
    const orders = [radio ? '' : null, null, null, null];
    if (!hydrogen) {
      for (const opt of radio ? choices : bond.options) {
        const s = radio ? optionLabel(opt) : opt.text.trim();
        const n = /^[–—-]|^single\b/i.test(s) ? 1 : /^=|^double\b/i.test(s) ? 2 : /^≡|^triple\b/i.test(s) ? 3 : 0;
        if (orders[n] !== null) { return; }
        orders[n] = opt.value;
      }
      if (orders.includes(null) || !['NA', '-', ''].includes(orders[0])) { return; }
    }
    const caption = panel(model, data.species, hydrogen ?
      t('Tap an H to add or remove its bond. Tap the center to place lone pairs.') : mirror ?
        t('Tap either bond to change both. The two outer atoms share a lone-pair setting.') :
        t('Tap the bond to change its order. Tap an atom to add a lone pair.'));
    const board = group(model, data.species, 'sc-lewis' + (mirror ? ' sc-symmetric' : ''));
    const tokens = [];
    const lines = [];

    function orderOfBond() {
      if (hydrogen) { return integer(bond, 0, 4); }
      const current = radio ? choices.find(f => f.checked) : bond;
      return current ? orders.indexOf(current.value) || null : null;
    }
    function bondLocked() {
      return radio ? choices.some(locked) : locked(bond);
    }
    function changeOrder() {
      if (bondLocked()) { return; }
      const current = orderOfBond() || 0;
      if (radio) {
        // Native radio groups allow moving to another choice, not clearing.
        choices.find(f => f.value === orders[current % 3 + 1]).click();
      } else { choose(bond, orders[(current + 1) % 4]); }
    }

    function atom(index, side) {
      const field = pairs[index];
      const token = button(board, '', () => {
        const n = integer(field, 0, 4);
        enter(field, n === 4 ? 0 : (n || 0) + 1);
      }, 'sc-atom');
      const symbol = atoms[index];
      add(token, 'span', 'sc-atom-name', symbol);
      const slots = [0, 1, 2, 3].map(j => {
        const slot = add(token, 'span', 'sc-pair sc-slot-' + j);
        slot.setAttribute('aria-hidden', 'true');
        return slot;
      });
      tokens.push({token, field, slots, side, symbol});
    }

    function connector() {
      const pick = button(board, '', changeOrder, 'sc-bond');
      const lineset = [1, 2, 3].map(() => add(pick, 'span', 'sc-line'));
      lines.push({pick, lineset});
    }

    // The count is the submitted answer. Keep a student's choice of
    // equivalent sites locally as long as it agrees with the saved count.
    const hydrogens = [];
    const slots = [0, 2, 1, 3];
    const attached = new Set();
    if (hydrogen) {
      board.classList.add('sc-hydride');
      atom(0, t('Center'));
      slots.forEach(site => {
        hydrogens.push(button(board, 'H', () => {
          if (locked(bond)) { return; }
          if (!attached.delete(site)) { attached.add(site); }
          enter(bond, attached.size);
        }, 'sc-h sc-slot-' + site));
      });
    } else {
      atom(mirror ? 1 : 0, t('Left'));
      connector();
      atom(mirror ? 0 : 1, mirror ? t('Center') : t('Right'));
      if (mirror) { connector(); atom(1, t('Right')); }
    }

    const key = group(model, t('Edit structure'), 'sc-lewis-key');
    const erase = radio ? null : button(key, t('Clear bonds'), () => {
      if (locked(bond)) { return; }
      if (hydrogen) { enter(bond, null); }
      else { choose(bond, orders[0]); }
    }, 'sc-clear');
    const controls = pairs.map((field, i) => {
      const name = hydrogen ? atoms[0] : mirror ? (i ? t('Outer') : t('Center')) : (i ? t('Right') : t('Left'));
      const control = button(key, '', () => {
        const n = integer(field, 0, 4);
        enter(field, n === 0 ? null : 0);
      }, 'sc-pair-control');
      return {field, name, control};
    });
    const message = add(model, 'div', 'sc-note');
    message.setAttribute('role', 'status');

    return function sync() {
      const order = orderOfBond();
      const count = Math.max(0, order || 0);
      if (erase) { erase.disabled = locked(bond) || (hydrogen ? !bond.value : order === null); }
      const description = order === null ? t('Bond unset') : hydrogen ? count + ' ' + t('bonded H') :
        [null, t('Single bond'), t('Double bond'), t('Triple bond')][count];
      text(caption, description);
      lines.forEach(({pick, lineset}) => {
        pick.disabled = bondLocked();
        pick.classList.toggle('sc-empty', order === null);
        label(pick, description + '. ' + t('Change bond order'));
        lineset.forEach((el, j) => { el.hidden = j >= count; });
      });
      if (hydrogen && attached.size !== count) {
        attached.clear();
        slots.slice(0, count).forEach(site => attached.add(site));
      }
      hydrogens.forEach((el, j) => {
        el.disabled = locked(bond);
        const site = slots[j], on = attached.has(site);
        el.classList.toggle('sc-connected', on);
        pressed(el, on);
        label(el, [t('Top'), t('Right'), t('Bottom'), t('Left')][site] + ' H · ' + t('Single bond'));
      });
      tokens.forEach(({token, field, slots, side, symbol}) => {
        const n = integer(field, 0, 4);
        const position = hydrogen ? [0, 2, 1, 3].filter(site => !attached.has(site)) :
          side === t('Left') ? [3, 0, 2] : side === t('Right') ? [1, 0, 2] : [0, 2];
        token.disabled = locked(field);
        token.classList.toggle('sc-empty', n === null);
        label(token, side + ' ' + symbol + ', ' + t('lone pairs') + ' ' +
          (n === null ? t('unset') : n) + '. ' + t('Change lone pairs'));
        slots.forEach((slot, j) => { slot.hidden = !position.slice(0, n || 0).includes(j); });
      });
      controls.forEach(({field, name, control}) => {
        const n = integer(field, 0, 4);
        control.disabled = locked(field);
        text(control, name + ' · ' + (n === 0 ? t('Clear zero') : t('Set zero')));
        label(control, control.textContent + ' ' + t('lone pairs'));
      });
      const counts = pairs.map(f => integer(f, 0, 4));
      const overflow = counts.some((n, j) => n !== null && n > (hydrogen ? 4 - count : mirror && !j ? 2 : 3));
      const tally = counts.map((n, j) => (controls[j].name + ' ' + (n === null ? '—' : n))).join(' · ');
      text(message, overflow ? t('Some pairs have no free position. Check your entries below.') : t('Lone pairs') + ' · ' + tally);
    };
  }


  /* Unit directions for ideal electron domains. For five domains the
   * equatorial sites go first. For six, put the first two lone pairs
   * opposite one another. Their positions are never read from the key. */
  function directions(n) {
    const x = [1, 0, 0], y = [0, 1, 0], z = [0, 0, 1];
    const neg = v => v.map(a => -a);
    const plane = [x, [-0.5, Math.sqrt(3) / 2, 0], [-0.5, -Math.sqrt(3) / 2, 0]];
    switch (n) {
      case 2: return [x, neg(x)];
      case 3: return plane;
      case 4: return [[-1, 1, -1], [1, 1, 1], [-1, -1, 1], [1, -1, -1]]
        .map(v => v.map(a => a / Math.sqrt(3)));
      case 5: return [...plane, z, neg(z)];
      case 6: return [z, neg(z), y, neg(y), x, neg(x)];
      default: return [];
    }
  }

  function orbit(surface, redraw) {
    let pointer = null;
    surface.addEventListener('pointerdown', e => {
      if (e.button !== 0 || pointer) { return; }
      surface.setPointerCapture(e.pointerId);
      pointer = {x:e.clientX, y:e.clientY, id:e.pointerId};
    });
    surface.addEventListener('pointermove', e => {
      if (!pointer || pointer.id !== e.pointerId) { return; }
      redraw((e.clientX - pointer.x) * 0.015, (e.clientY - pointer.y) * 0.015);
      pointer.x = e.clientX;
      pointer.y = e.clientY;
    });
    surface.addEventListener('lostpointercapture', e => {
      if (pointer && pointer.id === e.pointerId) { pointer = null; }
    });
    surface.addEventListener('keydown', e => {
      const delta = {ArrowLeft:[-1, 0], ArrowRight:[1, 0], ArrowUp:[0, -1], ArrowDown:[0, 1]}[e.key];
      if (!delta || e.altKey || e.ctrlKey || e.metaKey) { return; }
      e.preventDefault();
      redraw(delta[0] * 0.28, delta[1] * 0.28);
    });
  }

  function geometry({data, model, numbers}) {
    const species = list(data.species), centers = list(data.centers);
    const build = data.model === 'build', directed = data.model === 'directions';
    const fixed = data.pairs === undefined ? 0 : Number(data.pairs);
    if (!['', 'build', 'directions'].includes(data.model || '') || (build && data.pairs !== undefined) ||
        !species.length || species.length !== centers.length ||
        !species.every(valid) || !centers.every(c => /^[A-Z][a-z]?$/.test(c)) ||
        !Number.isInteger(fixed) || fixed < 0 || fixed > 4 ||
        (build || directed ? numbers.length !== (build ? 3 : 2) || centers.length !== 1 :
          numbers.length !== centers.length)) { return; }

    let selected = 0;
    let showPairs = true;
    const badge = panel(model, t('Explore the shape'), build ?
      t('Set the neighbor and lone-pair counts. Rotate your model and compare the two views.') :
      t('Set a count for your model. Drag or use the arrow keys to rotate it.'));
    const choices = group(model, t('Species'));
    const tabs = species.map((name, j) => button(choices, name, () => { selected = j; sync(); }));
    choices.hidden = species.length === 1;
    const body = add(model, 'div', 'sc-geometry');
    const figure = add(body, 'div', 'sc-figure');
    const sphere = add(figure, 'div', 'sc-orbit');
    sphere.tabIndex = 0;
    sphere.setAttribute('role', 'group');
    label(sphere, t('Rotate the model with the arrow keys'));
    const plot = svgFrame(sphere, 300, 232, 'sc-space');
    const view = group(figure, t('View controls'), 'sc-rotate');
    const reset = button(view, '↺', () => { spin = pitch = 0; render(); });
    label(reset, t('Reset rotation'));
    const pairToggle = button(view, t('Lone pairs'), () => { showPairs = !showPairs; render(); });
    const control = add(body, 'div', 'sc-geometry-tools');
    const adjust = [];
    if (build) {
      adjust.push(counter(control, t('Neighbors'), () => numbers[0], 0, 6));
      adjust.push(counter(control, t('Lone pairs'), () => numbers[1], 0, 4));
    } else {
      add(control, 'strong', 'sc-label', directed ? t('Bonding directions') : t('Electron domains'));
      const groupN = group(control, directed ? t('Bonding directions') : t('Electron domains'), 'sc-domains');
      const buttons = [2, 3, 4, 5, 6].map(n => button(groupN, String(n), () => {
        const field = numbers[selected];
        enter(field, integer(field, 2, 6) === n ? null : n);
      }));
      adjust.push(() => {
        const field = numbers[selected];
        buttons.forEach((b, j) => {
          b.disabled = locked(field);
          pressed(b, integer(field, 2, 6) === j + 2);
        });
      });
    }
    const legend = add(control, 'div', 'sc-legend');
    add(legend, 'span', 'sc-neighbor', t('Bonded neighbor'));
    const pairKey = add(legend, 'span', 'sc-lone', t('Lone pair'));
    const status = add(control, 'div', 'sc-note');
    status.setAttribute('role', 'status');
    add(model, 'div', 'sc-small', t('Ideal directions around the center. Bond lengths and angles are schematic.'));

    let spin = 0, pitch = 0;
    // Orthographic projection keeps opposite bonds collinear. Sort by
    // rotated depth so the front bonds can pass in front of the center.
    function render() {
      const count = integer(numbers[selected], 0, 6);
      const pairs = build ? integer(numbers[1], 0, 4) : fixed;
      const n = count === null || pairs === null ? null : count + (build || directed ? pairs : 0);
      const vectors = n === null || n - pairs < 1 ? [] : directions(n);
      // Keep the center and each direction visible on first inspection.
      const yaw = spin + (n === 6 ? 0.68 : n === 5 ? 0.33 : 0.12);
      const tilt = pitch + (n >= 5 ? 0.55 : 0.19);
      const cx = 150, cy = 116;
      plot.replaceChildren();
      draw(plot, 'circle', {cx, cy, r:96, class:'sc-orbit-guide'});
      draw(plot, 'ellipse', {cx, cy, rx:96, ry:32, class:'sc-orbit-guide'});
      const points = vectors.map(([x, y, z], j) => {
        const u = x * Math.cos(yaw) + z * Math.sin(yaw);
        const w = z * Math.cos(yaw) - x * Math.sin(yaw);
        const v = y * Math.cos(tilt) + w * Math.sin(tilt);
        const depth = w * Math.cos(tilt) - y * Math.sin(tilt);
        const lone = j < pairs;
        const radius = lone ? 63 : 89;
        return {x:cx + u * radius, y:cy - v * radius, depth, lone};
      });
      points.push({x:cx, y:cy, depth:0, center:true});
      points.sort((a, b) => a.depth - b.depth);
      for (const p of points) {
        if (p.lone && !showPairs) { continue; }
        const r = p.center ? 21 : 15 + 4 * p.depth;
        const g = draw(plot, 'g', {opacity:p.depth < -0.2 ? 0.76 : 1});
        if (p.lone) {
          const angle = Math.atan2(p.y - cy, p.x - cx) * 180 / Math.PI;
          const length = Math.hypot(p.x - cx, p.y - cy);
          const lobe = draw(g, 'g', {transform:'translate(' + cx + ' ' + cy + ') rotate(' + angle + ')'});
          draw(lobe, 'ellipse', {cx:(length + 30) / 2, cy:0, rx:Math.max(8, (length - 6) / 2), ry:15, class:'sc-lobe'});
          for (const y of [-5, 5]) { draw(lobe, 'circle', {cx:length, cy:y, r:3.7, class:'sc-warm'}); }
        } else {
          if (!p.center) {
            const length = Math.max(1, Math.hypot(p.x - cx, p.y - cy));
            const start = Math.min(1, 19 / length);
            draw(g, 'line', {x1:cx + (p.x - cx) * start, y1:cy + (p.y - cy) * start,
              x2:p.x, y2:p.y, class:'sc-stick', 'stroke-width':6 + p.depth * 2});
          }
          draw(g, 'circle', {cx:p.x, cy:p.y, r, class:p.center ? 'sc-core' : 'sc-cool'});
          draw(g, 'circle', {cx:p.x - r * 0.29, cy:p.y - r * 0.35, r:r * 0.38, class:'sc-glint'});
        }
      }
      draw(plot, 'text', {x:cx, y:cy + 5.5, class:'sc-center-label'}, centers[selected]);
      pressed(pairToggle, showPairs);
      pairToggle.hidden = pairKey.hidden = pairs === 0 || pairs === null;
      text(status, n === null ? t('Enter the counts to build your model.') :
        !vectors.length ? t('This model needs 2 to 6 directions and a bonded neighbor.') :
        (pairs && !showPairs ? t('Only the atom positions are shown.') : t('Showing your proposed arrangement.')));
      const description = vectors.length ? (n - pairs) + ' ' + t('bonded neighbors') + ', ' +
        (showPairs ? pairs : 0) + ' ' + t('visible lone pairs') + '. ' : '';
      label(sphere, species[selected] + ' · ' + description + status.textContent + ' ' + t('Rotate with arrow keys.'));
    }
    orbit(sphere, (dx, dy) => { spin += dx; pitch += dy; render(); });
    function sync() {
      text(badge, species[selected]);
      tabs.forEach((b, j) => pressed(b, j === selected));
      adjust.forEach(update => update());
      render();
    }
    if (tabs.length > 1) {
      numbers.forEach((input, j) => input.addEventListener('focus', () => { selected = j; sync(); }));
    }
    return sync;
  }


  /* Chemistry measurements. Only commit on pointer release, so a drag creates
   * one change for autosave. Keyboard edits use the same precision. */
  function instrument(surface, svg, config, paint, dragTarget = surface) {
    let drag = null;
    surface.setAttribute('role', 'slider');
    surface.tabIndex = 0;
    // An exploratory reading follows the answer's lock but can never write it.
    const current = c => c.trial ? c.trial.value : read(c.field);
    function send(c, v) {
      const decimals = c.digits;
      const next = c.lo + Math.round((v - c.lo) / c.step) * c.step;
      const value = clamp(next, c.lo, c.hi).toFixed(decimals);
      if (c.trial) { c.trial.value = Number(value); sync(); }
      else { enter(c.field, value); }
    }
    function scale(e, c) {
      const matrix = svg.getScreenCTM();
      if (!matrix) { return null; }
      const point = new DOMPoint(e.clientX, e.clientY).matrixTransform(matrix.inverse());
      const v = c.map(point);
      if (!Number.isFinite(v)) { return null; }
      return clamp(c.lo + Math.round((v - c.lo) / c.step) * c.step, c.lo, c.hi);
    }
    function sync() {
      const c = config();
      const disabled = locked(c.field);
      if (disabled || (drag && c.field !== drag.field)) { drag = null; }
      const v = drag ? drag.value : current(c);
      const show = drag || c.trial ? v.toFixed(c.digits) : c.field.value.trim();
      const display = show ? show + ' ' + c.unit : t('Unset');
      label(surface, c.title);
      surface.setAttribute('aria-disabled', String(disabled));
      surface.setAttribute('aria-valuemin', c.lo);
      surface.setAttribute('aria-valuemax', c.hi);
      surface.setAttribute('aria-valuenow', v === null ? c.lo : clamp(v, c.lo, c.hi));
      surface.setAttribute('aria-valuetext', display);
      paint(c, v === null ? null : clamp(v, c.lo, c.hi), display,
        !!show && (v === null || v < c.lo || v > c.hi));
    }
    dragTarget.addEventListener('pointerdown', e => {
      const c = config();
      if (e.button !== 0 || drag || locked(c.field)) { return; }
      const value = scale(e, c);
      if (value === null) { return; }
      surface.setPointerCapture(e.pointerId);
      surface.focus({preventScroll:true});
      drag = {id:e.pointerId, field:c.field, value};
      sync();
    });
    surface.addEventListener('pointermove', e => {
      if (!drag || drag.id !== e.pointerId) { return; }
      const value = scale(e, config());
      if (value !== null && value !== drag.value) { drag.value = value; sync(); }
    });
    surface.addEventListener('pointerup', e => {
      if (!drag || drag.id !== e.pointerId) { return; }
      const c = config(), v = scale(e, c) ?? drag.value;
      const field = drag.field;
      drag = null;
      if (field === c.field && !locked(field)) { send(c, v); }
      sync();
    });
    function cancel(e) {
      if (drag && drag.id === e.pointerId) { drag = null; sync(); }
    }
    surface.addEventListener('pointercancel', cancel);
    surface.addEventListener('lostpointercapture', cancel);
    surface.addEventListener('keydown', e => {
      const c = config();
      if (locked(c.field) || e.altKey || e.metaKey || e.ctrlKey) { return; }
      const steps = {ArrowUp:1, ArrowRight:1, ArrowDown:-1, ArrowLeft:-1, PageUp:10, PageDown:-10};
      if (e.key === 'Escape' && drag) { drag = null; sync(); }
      else if (['Delete', 'Backspace'].includes(e.key)) {
        if (c.trial) { send(c, c.start); }
        else { enter(c.field, null); }
      }
      else if (e.key === 'Home') { send(c, c.lo); }
      else if (e.key === 'End') { send(c, c.hi); }
      else if (steps[e.key]) { send(c, (current(c) ?? c.start ?? c.lo) + steps[e.key] * c.step); }
      else { return; }
      e.preventDefault();
      e.stopPropagation();
    });
    return sync;
  }

  function adjustments(edit, config) {
    const value = add(edit, 'output', 'sc-instrument-value');
    const fine = group(edit, t('Fine adjustment'), 'sc-fine');
    function stepBy(delta) {
      const c = config();
      const v = (read(c.field) ?? c.start ?? c.lo) + delta * c.step;
      enter(c.field, clamp(v, c.lo, c.hi).toFixed(c.digits));
    }
    const minus = button(fine, '−', () => stepBy(-1));
    const plus = button(fine, '+', () => stepBy(1));
    const clear = button(fine, t('Clear'), () => enter(config().field, null), 'sc-clear');
    return function (c, v, display) {
      text(value, display);
      label(value, c.title);
      label(minus, t('Decrease') + ' ' + c.title);
      label(plus, t('Increase') + ' ' + c.title);
      label(clear, t('Clear') + ' ' + c.title);
      minus.disabled = locked(c.field) || (v !== null && v <= c.lo);
      plus.disabled = locked(c.field) || (v !== null && v >= c.hi);
      clear.disabled = locked(c.field) || !c.field.value.trim();
    };
  }

  function bar(svg, x, y, w, h, cls, r = 0) {
    return draw(svg, 'rect', {x, y, width:w, height:h, rx:r, class:cls});
  }
  function line(svg, x1, y1, x2, y2, cls = 'sc-tick') {
    draw(svg, 'line', {x1, y1, x2, y2, class:cls});
  }
  function word(svg, x, y, caption, align = 'middle') {
    draw(svg, 'text', {x, y, 'text-anchor':align, class:'sc-tick-text'}, caption);
  }
  function level(svg, config, value, x, top, height) {
    const {lo, hi} = config;
    for (let k = 0; k <= 10; k++) {
      const y = top + (1 - k / 10) * height;
      line(svg, x, y, x + (k % 5 ? 6 : 13), y);
      if (k % 5 === 0) { word(svg, x + 18, y + 4, +((hi - lo) * k / 10 + lo).toFixed(3), 'start'); }
    }
    if (value !== null) {
      const y = top + height * (1 - (value - lo) / (hi - lo));
      draw(svg, 'path', {d:'M' + (x - 11) + ' ' + (y - 6) + ' l10 6 -10 6 Z', class:'sc-warm'});
    }
  }

  // A fixed number of particles stays inside the piston as volume changes.
  function piston(svg, x, bottom, width, height, proportion, showParticles = true) {
    const y = bottom - height;
    bar(svg, x, y, width, height, 'sc-glass', 5);
    if (proportion === null) { word(svg, x + width / 2, y + height / 2 + 3, '?'); return; }
    const depth = proportion * height;
    const top = bottom - depth;
    if (depth > 0) { bar(svg, x + 2, top, width - 4, depth - 2 > 0 ? depth - 2 : 0, 'sc-vapor'); }
    const radius = Math.min(width / 26, depth / 9, 4);
    for (let j = 0; showParticles && j < 18; j++) {
      const cx = x + width * (0.12 + (j % 6) * 0.15 + 0.03 * Math.sin(j + depth / 31));
      const cy = top + depth * (0.19 + Math.floor(j / 6) * 0.30 + 0.05 * Math.cos(j + depth / 39));
      draw(svg, 'circle', {cx, cy, r:radius, class:'sc-cool'});
    }
    bar(svg, x + width * 0.45, y - 13, width * 0.1, top - y + 13, 'sc-plunger');
    bar(svg, x + width * 0.31, y - 16, width * 0.38, 6, 'sc-plunger', 3);
    bar(svg, x + 1, top - 6, width - 2, 9, 'sc-core', 3);
    line(svg, x + width * 0.36, top - 2, x + width * 0.64, top - 2, 'sc-handle');
  }

  function volume(svg, data, c, v) {
    const fraction = v === null ? null : v / c.hi;
    if (data.kind === 'piston') {
      piston(svg, 84, 169, 138, 138, fraction);
      const initial = Number(data.initial);
      if (initial > 0 && initial <= c.hi) {
        const y = 169 - 138 * initial / c.hi;
        line(svg, 68, y, 238, y, 'sc-reference');
        word(svg, 62, y + 4, t('Start'), 'end');
      }
    } else {
      // Display volume as a sphere. Using a linear radius would exaggerate
      // the change in volume by a factor that depends on the current value.
      const r = 67 * Math.cbrt(fraction || 0);
      draw(svg, 'circle', {cx:147, cy:98, r:67, class:'sc-orbit-guide'});
      if (r) {
        const cy = 165 - r;
        draw(svg, 'circle', {cx:147, cy, r, class:'sc-balloon'});
        draw(svg, 'ellipse', {cx:147 - r * 0.34, cy:cy - r * 0.45, rx:r * 0.17, ry:r * 0.23, class:'sc-glint'});
        draw(svg, 'path', {d:'M147 163l-5 9h10Z', class:'sc-cool'});
        draw(svg, 'path', {d:'M147 172q-5 6 0 12', class:'sc-outline'});
      } else { word(svg, 147, 105, v === null ? '?' : '0'); }
    }
    level(svg, c, v, 250, 31, 138);
  }

  function manometer(svg, data, c, v) {
    const reference = +data.reference;
    const half = 49 / Math.max(reference - c.lo, c.hi - reference);
    const delta = v === null ? 0 : (v - reference) * half;
    const x = 90, end = 238, mid = 91;
    word(svg, x, 17, t('Sample'));
    word(svg, end, 17, reference ? t('Room') : t('Closed'));
    const tube = (a, b) => 'M90 ' + a + ' V144 Q90 171 119 171 H209 Q238 171 238 144 V' + b;
    draw(svg, 'path', {d:tube(29, 29), class:'sc-tube'});
    draw(svg, 'path', {d:tube(29, 29), class:'sc-bore'});
    if (!reference) { line(svg, end - 13, 30, end + 13, 30, 'sc-outline'); }
    if (v !== null) {
      const a = mid + delta, b = mid - delta;
      draw(svg, 'path', {d:tube(a, b), class:'sc-liquid'});
      line(svg, x - 11, a, x + 11, a, 'sc-meniscus');
      line(svg, end - 11, b, end + 11, b, 'sc-meniscus');
      line(svg, x + 13, a, 160, a, 'sc-reference');
      line(svg, 168, b, end - 13, b, 'sc-reference');
      line(svg, 164, a, 164, b, 'sc-outline');
    } else { word(svg, 164, 102, '?'); }
    for (let j = 0; j <= 12; j++) {
      line(svg, 61 - (j % 3 ? 5 : 11), 38 + j * 10, 61, 38 + j * 10);
    }
    word(svg, 286, 93, reference || '0');
    word(svg, 286, 111, 'torr');
  }

  function dial(svg, c, v, initial, cx, cy, r) {
    const point = (fraction, distance) => {
      const theta = Math.PI * (1 - fraction);
      return [cx + Math.cos(theta) * distance, cy - Math.sin(theta) * distance];
    };
    const ratio = value => (value - c.lo) / (c.hi - c.lo);
    draw(svg, 'path', {d:'M' + (cx - r) + ' ' + cy + ' a' + r + ' ' + r + ' 0 0 1 ' + 2 * r + ' 0', class:'sc-gauge'});
    for (let i = 0; i <= 20; i++) {
      line(svg, ...point(i / 20, r - (i % 5 ? 5 : 11)), ...point(i / 20, r + 4));
    }
    word(svg, cx - r, cy + 23, c.lo);
    word(svg, cx + r, cy + 23, c.hi);
    word(svg, cx, cy - r - 13, (c.lo + c.hi) / 2);
    if (initial > c.lo && initial <= c.hi) {
      line(svg, ...point(ratio(initial), r - 17), ...point(ratio(initial), r + 7), 'sc-reference');
    }
    if (v !== null) {
      line(svg, cx, cy, ...point(ratio(v), r - 10), 'sc-needle');
      draw(svg, 'circle', {cx, cy, r:8, class:'sc-core'});
    } else { word(svg, cx, cy - 10, '?'); }
    word(svg, cx, cy + 24, c.unit);
  }

  function dialValue({x, y}, lo, hi, cx, cy) {
    if (Math.hypot(x - cx, cy - y) < 8) { return null; }
    return hi - Math.atan2(Math.max(0, cy - y), x - cx) * (hi - lo) / Math.PI;
  }

  function contact(svg, data, c, v) {
    const areas = list(data.areas).map(Number);
    const max = Math.max(...areas);
    areas.forEach((area, j) => {
      const x = 76 + j * 120;
      const width = 82 * area / max;
      word(svg, x, 25, area + ' mm²');
      line(svg, x, 37, x, 64, 'sc-needle');
      draw(svg, 'path', {d:'M' + x + ' 72l-8 -12h16Z', class:'sc-warm'});
      bar(svg, x - width / 2, 77, width, 17, 'sc-core', 2);
      line(svg, x - 49, 96, x + 49, 96, 'sc-outline');
      if (j || v !== null) {
        bar(svg, x - 34, 105, 68, 64 * (j ? 1 : v) / c.hi, 'sc-vapor');
      }
      word(svg, x, 187, j ? t('Reference') : t('Prediction'));
    });
    level(svg, c, v, 282, 28, 134);
  }


  function gas({data, root, model, numbers}) {
    const kind = data.kind, scientific = data.format === 'scientific';
    const sample = kind === 'samples', multi = kind === 'pressure';
    const units = list(data.units), volumes = list(data.volumes).map(Number);
    const axes = root.querySelector('.stem-axis, .stem-scatter');
    const limits = {torr:1200, 'mm Hg':1200, atm:1.6, kPa:160, mbar:1600, bar:1.6, Pa:160000, psi:24};
    const title = {piston:t('Gas piston'), balloon:t('Balloon volume'), gauge:t('Pressure gauge'),
      manometer:t('Mercury levels'), contact:t('Equal force'), samples:t('Pressure by volume'),
      pressure:t('Pressure scales')};
    if (multi) {
      if (units.length !== numbers.length || units.some(u => !Object.hasOwn(limits, u))) { return; }
    } else if (sample) {
      if (!axes || volumes.length !== numbers.length || volumes.some(v => !Number.isFinite(v) || v <= 0)) { return; }
    } else if (kind === 'contact') {
      const values = list(data.areas).map(Number);
      if (values.length !== 2 || values.some(v => !Number.isFinite(v) || v <= 0) || numbers.length !== 1) { return; }
    } else if (scientific) {
      if (numbers.length !== 2 || !['piston','balloon'].includes(kind)) { return; }
    } else if (!axes || numbers.length !== 1) { return; }
    if (!numbers.length || !title[kind] || (data.format !== undefined && !scientific) ||
        (scientific && !['piston', 'balloon'].includes(kind)) ||
        (kind === 'manometer' && (!valid(data.reference) || !Number.isFinite(+data.reference) || +data.reference < 0)) ||
        (!multi && !['manometer', 'contact'].includes(kind) && !valid(data.unit)) ||
        (data.initial !== undefined && (!Number.isFinite(+data.initial) || +data.initial <= 0))) { return; }

    const help = {
      piston:t('Slide the piston up or down to set the volume.'),
      balloon:t('Drag up to inflate the balloon or down to reduce its volume.'),
      gauge:data.initial ? t('Move the needle to predict the final pressure. The dashed mark shows the starting pressure.') :
        t('Move the needle to predict the final pressure.'),
      manometer:t('Move the sample surface on the left. Compare your prediction with the levels given in the problem.'),
      contact:t('The two arrows show equal force. Slide up or down to set your predicted pressure ratio.'),
      samples:t('Choose a volume. Set the pressure on the dial or move its point on the graph below.'),
      pressure:t('Choose a unit and move its needle. Each reading is independent. Use the boxes below for exact values.')
    };
    const caption = panel(model, title[kind], scientific ?
      t('Drag up or down to set the coefficient. Set the power of ten separately.') : help[kind]);
    const select = group(model, sample ? t('Volume in mL') : t('Unit'), 'sc-units');
    let active = 0;
    const tabs = (multi ? units : volumes).map((unit, j) =>
      button(select, unit + (sample ? ' mL' : ''), () => { active = j; sync(); }));
    select.hidden = !tabs.length;
    const box = add(model, 'div', 'sc-instrument');
    const surface = add(box, 'div', 'sc-surface');
    const svg = svgFrame(surface, 340, 198, 'sc-apparatus');
    const edit = add(box, 'div', 'sc-instrument-edit');
    const adjust = adjustments(edit, config);
    const exponent = scientific ? counter(edit, t('Exponent'), () => numbers[1], -99, 99) : null;
    const message = add(edit, 'div', 'sc-note');
    const cx = sample ? 221 : 170, cy = sample ? 133 : 151;
    const range = axes ? axes.dataset : {};
    function config(index = active) {
      const field = numbers[index];
      const places = field.closest('.stem-entry')?.dataset.places;
      const digits = sample ? 2 : scientific ? 2 : Number(range.precision ?? places ?? 0);
      const step = Number(range.step || Math.pow(10, -digits));
      const unit = sample ? data.unit : multi ? units[index] : kind === 'manometer' ? 'torr' :
        kind === 'contact' ? '×' : scientific ? '' : data.unit;
      const lo = scientific ? 1 : Number(range.min || range.ymin || 0);
      const hi = scientific ? 10 - step : multi ? limits[unit] : kind === 'contact' ? 12 : Number(range.max || range.ymax);
      const fieldTitle = scientific ? t('Volume coefficient') :
        (sample ? volumes[index] + ' mL' : title[kind]) + ' · ' + unit;
      function map({x, y}) {
        if (kind === 'gauge' || sample || multi) {
          if (sample && x < 104) { return null; }
          return dialValue({x, y}, lo, hi, cx, cy);
        }
        if (kind === 'manometer') {
          const ref = +data.reference;
          return ref + (x < 164 ? y - 91 : 91 - y) * Math.max(ref - lo, hi - ref) / 49;
        }
        if (kind === 'contact') { return hi * (162 - y) / 134; }
        return hi * (169 - y) / 138;
      }
      return {field, lo, hi, step, digits, map, title:fieldTitle, unit};
    }
    for (let index = 0; index < Math.max(1, tabs.length); index++) {
      const {lo, hi, step, digits} = config(index);
      if (![lo, hi, step].every(Number.isFinite) || step <= 0 || lo < 0 || lo >= hi ||
          !Number.isInteger(digits) || digits < 0 || digits > 9 ||
          (kind === 'manometer' && (+data.reference < lo || +data.reference > hi))) { return; }
    }
    const sync = instrument(surface, svg, config, (c, v, display, outside) => {
      text(caption, scientific ? t('Coefficient') : sample ? volumes[active] + ' mL' :
        data.initial ? t('Start') + ' ' + data.initial + ' ' + c.unit : t('Your prediction'));
      adjust(c, v, display);
      if (exponent) { exponent(); }
      tabs.forEach((b, j) => {
        pressed(b, j === active);
        b.classList.toggle('sc-answered', !!numbers[j].value.trim());
      });
      let note = t('Use arrow keys to adjust. Type below for exact entry.');
      if (scientific) {
        const power = integer(numbers[1], -99, 99);
        note = t('Volume') + ' · ' + (v === null ? '—' : display.trim()) + ' × 10^(' + (power ?? '—') + ') ' + data.unit;
      }
      if (outside) { note = t('Outside the drawing range. The typed response is kept.'); }
      text(message, note);
      svg.replaceChildren();
      if (kind === 'piston' || kind === 'balloon') { volume(svg, data, c, v); }
      else if (kind === 'manometer') { manometer(svg, data, c, v); }
      else if (kind === 'contact') { contact(svg, data, c, v); }
      else {
        if (sample) {
          piston(svg, 12, 156, 77, 117, volumes[active] / Math.max(...volumes));
          word(svg, 50, 179, volumes[active] + ' mL');
        }
        dial(svg, c, v, Number(data.initial), cx, cy, sample ? 85 : 112);
      }
    });
    if (tabs.length) {
      numbers.forEach((input, j) => input.addEventListener('focus', () => { active = j; sync(); }));
    }
    return sync;
  }

  /* A vertical scale always sets the requested quantity. The neighboring
   * readings are givens or the student's own entries, never a computed key. */
  function measureScale(svg, c, v) {
    const x = 242, y = 32, width = 26, height = 152;
    const bottom = y + height;
    const at = v === null ? null : bottom - height * v / c.hi;
    word(svg, x + width / 2, 18, c.unit);
    bar(svg, x, y - 4, width, height + 8, 'sc-glass', 6);
    if (at !== null && v > 0) {
      bar(svg, x + 2, at, width - 4, bottom - at + 2, 'sc-fill', 2);
      line(svg, x + 2, at, x + width - 2, at, 'sc-meniscus');
    }
    for (let j = 0; j <= 20; j++) {
      const ty = bottom - height * j / 20;
      line(svg, x + width + 2, ty, x + width + (j % 5 ? 8 : 15), ty);
      if (j % 10 === 0) {
        word(svg, x + width + 19, ty + 5, +(c.hi * j / 20).toFixed(6), 'start');
      }
    }
    const handle = at ?? y + height / 2;
    const cls = at === null ? 'sc-unset' : 'sc-cool';
    draw(svg, 'path', {d:'M210 ' + (handle - 13) + ' h16 l13 13 -13 13 h-16 q-5 0 -5 -5 v-16 q0 -5 5 -5Z', class:cls});
    for (const dy of [-3, 3]) { line(svg, 213, handle + dy, 224, handle + dy, 'sc-handle'); }
    if (at === null) { word(svg, x + width / 2, 209, t('Unset')); }
  }

  // A student sets the mass independently of water level. Dots and crystals
  // are qualitative, with no conversion from water mass to solution volume.
  function beaker(svg, x, dissolved, solid, hi) {
    const glass = draw(svg, 'g', {transform:'translate(' + x + ',49)'});
    draw(glass, 'path', {d:'M-38 1 H35 L44 -6 H-41Z', class:'sc-rim'});
    bar(glass, -37, 0, 74, 118, 'sc-glass', 7);
    draw(glass, 'path', {d:'M-35 29 Q0 35 35 29 V110 Q35 116 29 116 H-29 Q-35 116 -35 110Z', class:'sc-water'});
    draw(glass, 'path', {d:'M-35 29 Q0 35 35 29', class:'sc-waterline'});
    for (let k = 0; k < 8; k++) { line(glass, -36, 99 - 11*k, k % 2 ? -29 : -24, 99 - 11*k); }
    const grains = solid > 0 ? Math.ceil(solid / hi * 24) : 0;
    const dots = dissolved > 0 ? Math.ceil(dissolved / hi * 31) : 0;
    for (let k = 0; k < dots; k++) {
      const index = k * 13 % 35;
      draw(glass, 'circle', {cx:-19 + index % 5 * 11 + (index % 3),
        cy:40 + Math.floor(index / 5) * (10.5 - Math.ceil(grains / 8) * 1.25), r:2.65, class:'sc-cool'});
    }
    for (let k = 0; k < grains; k++) {
      const row = Math.floor(k / 8);
      const left = -29 + (k * 3 % 8) * 8 + (row % 2) * 3;
      draw(glass, 'path', {d:'M' + left + ' ' + (107 - row * 7) + ' l4 4 -4 4 -4 -4Z', class:'sc-warm'});
    }
    line(glass, 30, 9, 30, 107, 'sc-reflection');
  }

  function soluteScene(svg, data, c, values, active) {
    const [a, b, crystals] = values;
    if (data.mode === 'cooling' || data.mode === 'seed') {
      const cooling = data.mode === 'cooling';
      const temps = list(data.temperatures);
      word(svg, 57, 27, cooling ? temps[0] + ' °C' : t('Before'));
      word(svg, 152, 27, cooling ? temps[1] + ' °C' : t('After'));
      beaker(svg, 57, cooling ? a : Math.min(+data.added, c.hi), null, c.hi);
      beaker(svg, 152, cooling ? b : a, cooling ? crystals : b, c.hi);
      const x = cooling && active === 0 ? 57 : 152;
      line(svg, x - 34, 175, x + 34, 175, 'sc-active-vessel');
    } else {
      const split = data.mode === 'split';
      const more = !split && active === 1;
      word(svg, 103, 27, split ? t('At equilibrium') : more ? t('Extra solute') : t('At the limit'));
      beaker(svg, 103, more ? b : a, split ? b : null, c.hi);
    }
    word(svg, 105, 198, data.water + ' g ' + t('water'));
  }

  // Draw the two fixed buret readings on scales increasing downwards.
  // The student's prediction uses a separate volume scale increasing upwards.
  function buretScene(svg, initial, final) {
    [initial, final].forEach((reading, i) => {
      const x = i ? 149 : 55;
      word(svg, x, 18, i ? t('Final') : t('Initial'));
      bar(svg, x - 12, 27, 24, 135, 'sc-glass', 3);
      const y = 32 + 116 * Number(reading) / 50;
      draw(svg, 'path', {d:'M' + (x - 10) + ' ' + (y - 3) + ' q10 6 20 0 V160 h-20Z', class:'sc-fill'});
      for (let j = 0; j <= 10; j++) {
        const ty = 32 + 11.6*j;
        line(svg, x - 12, ty, x - (j % 2 ? 5 : 1), ty);
        if (j % 5 === 0) { word(svg, x - 17, ty + 4, j * 5, 'end'); }
      }
      draw(svg, 'path', {d:'M' + (x - 11) + ' ' + (y - 3) + ' q11 6 22 0', class:'sc-waterline'});
      draw(svg, 'path', {d:'M' + (x + 13) + ' ' + y + ' l11 -6 v12Z', class:'sc-warm'});
      bar(svg, x - 4, 162, 8, 17, 'sc-core', 2);
      bar(svg, x - 13, 165, 26, 6, 'sc-cool', 2);
      word(svg, x, 200, reading + ' mL');
    });
  }

  // The neck and taper here show the shape of the flask. The calibrated
  // scale alongside it is the precise volume control.
  function flask(svg, x, y, fill, liquid, swirl) {
    const g = draw(svg, 'g', {transform:'translate(' + x + ' ' + y + ')'});
    const profile = 'M-14 0 V44 L-47 106 Q-54 120 -39 120 H39 Q54 120 47 106 L14 44 V0 Z';
    draw(g, 'path', {d:profile, class:'sc-glass'});
    if (fill > 0) {
      // Cross sections in the tapered portion are circular. Invert the
      // frustum volume so equal changes near the top move the level farther.
      const radius = Math.cbrt(46**3 - fill * (46**3 - 13**3));
      const top = 44 + (radius - 13) * 62 / 33;
      const r = radius.toFixed(2);
      draw(g, 'path', {d:'M-' + r + ' ' + top + ' q' + r + ' 5 ' + (radius * 2) +
        ' 0 L45 106 Q51 118 38 118 H-38 Q-51 118 -45 106Z', class:liquid});
      if (swirl) {
        draw(g, 'path', {d:'M-26 96 Q-2 106 18 90 Q35 78 7 81 Q-11 83 1 89', class:'sc-streak ' + swirl});
      }
    }
    bar(g, -18, -4, 36, 7, 'sc-glass', 3);
    line(g, -14, 18, 14, 18, 'sc-mark');
    line(g, -34, 95, -15, 58, 'sc-reflection');
    for (let n = 0; n < 4; n++) { line(g, 19 + 5*n, 63 + 10*n, 11 + 5*n, 63 + 10*n); }
  }

  function volumeScene(svg, data, c, v, active) {
    const reagent = data.kind === 'reagent';
    const water = data.mode === 'water' || (data.mode === 'mix' && active === 1);
    const fraction = v === null ? 0 : v / c.hi;
    const liquid = water ? 'sc-water' : 'sc-fill';
    // Show only the quantity being entered. Do not add the proposed stock
    // and water volumes or fill the other response from their difference.
    word(svg, 101, 24, reagent ? data.reagent : water ? t('Water') :
      data.mode === 'final' ? t('Solution') : t('Stock'));
    flask(svg, 101, 49, fraction, liquid);
    if (v === null) {
      word(svg, 101, 147, '?');
    } else if (v === 0) {
      word(svg, 101, 147, '0');
    }
    line(svg, 43, 171, 159, 171, 'sc-bench');
    word(svg, 101, 198, reagent ? t('Sample') + ' ' + data.sample + ' mL' :
      data.mode === 'final' ? t('Stock') + ' ' + data.stock : t('Target') + ' ' + data.mark);
  }

  function observationCards({data, model, numbers, selects, choices}) {
    const moments = list(data.labels), observations = list(data.observations), colors = list(data.colors);
    const count = moments.length;
    const palette = ['clear', 'pink', 'deep-pink', 'pink-flash', 'blue', 'blue-flash'];
    if (numbers.length || selects.length || count < 2 || count > 6 || choices.length !== count ||
        new Set(moments).size !== count || observations.length !== count || colors.length !== count ||
        moments.some(s => !s) || observations.some(s => !s) || colors.some(s => !palette.includes(s)) ||
        choices.some(f => f.type !== 'radio' || f.name !== choices[0].name)) { return; }
    // Chronology is fixed. The same radio labels can be shuffled on each attempt.
    const fields = moments.map(name => choices.find(f => optionLabel(f) === name));
    if (fields.some(f => !f)) { return; }
    const caption = panel(model, t('Indicator observations'),
      t('Follow the observations in order. Choose the first end point by tapping a flask or its description.'));
    const tray = group(model, t('Observation in time order'), 'sc-moments');
    const tiles = fields.map((field, i) => {
      const tile = button(tray, '', () => { if (!locked(field)) { field.click(); } }, 'sc-moment');
      add(tile, 'strong', 'sc-moment-name', moments[i]);
      const figure = svgFrame(tile, 132, 142, 'sc-moment-art');
      const flash = colors[i].endsWith('-flash');
      flask(figure, 66, 10, .91, flash ? 'sc-clear-sample' : 'sc-' + colors[i] + '-sample',
        flash ? 'sc-' + colors[i] : '');
      add(tile, 'span', 'sc-observation', observations[i]);
      return tile;
    });
    return function sync() {
      const selected = fields.findIndex(f => f.checked);
      text(caption, selected === -1 ? t('Unset') : moments[selected]);
      tiles.forEach((tile, i) => {
        pressed(tile, i === selected);
        tile.disabled = locked(fields[i]);
      });
    };
  }

  function labSetup(data, n) {
    const {kind, mode} = data;
    const positive = v => valid(v) && Number.isFinite(+v) && +v > 0;
    const volume = v => valid(v) && /^\d+(?:\.\d+)? (?:mL|L)$/.test(v) && parseFloat(v) > 0;
    if (kind === 'solubility') {
      if (!positive(data.water)) { return; }
      const temps = list(data.temperatures);
      const stages = {
        capacity:[t('Dissolving limit'), t('Additional mass')],
        split:[t('Dissolved'), t('Solid remaining')],
        seed:[t('Capacity'), t('New solid')],
        cooling:[temps[0] + ' °C', temps[1] + ' °C', t('Crystals')]
      };
      if (!Object.hasOwn(stages, mode) || stages[mode].length !== n) { return; }
      if (mode === 'cooling') {
        if (temps.length !== 2 || temps.some(v => !v || !Number.isFinite(+v)) || +temps[0] <= +temps[1]) { return; }
      } else if (!valid(data.added) || !Number.isFinite(+data.added) || +data.added < 0) { return; }
      return {
        title:mode === 'cooling' ? t('Cooling and crystallization') : mode === 'seed' ?
          t('Seeding a solution') : t('Solubility'),
        context:mode === 'cooling' ? t('Fixed water mass') : data.added + ' g ' + t('solute'),
        help:mode === 'cooling' ? t('Select a temperature to set the dissolved mass. Predict the crystals separately.') :
          t('Choose a quantity and move the mass marker. Each prediction is independent.'),
        stages:stages[mode], unit:'g', digits:0
      };
    }
    if (kind === 'buret') {
      const starts = list(data.initial), ends = list(data.final);
      if (!n || n > 6 || starts.length !== n || ends.length !== n ||
          starts.some((v, i) => !v || !ends[i] || !Number.isFinite(+v) || !Number.isFinite(+ends[i]) ||
            +v < 0 || +v > +ends[i] || +ends[i] > 50)) { return; }
      return {
        title:t('Buret readings'), context:t('Volume delivered'),
        help:t('Read each buret from the top down. Move the marker on the separate scale to enter the delivered volume.'),
        stages:starts.map((v, i) => n === 1 ? t('Delivered') : t('Trial') + ' ' + (i + 1)),
        starts, ends, unit:'mL', digits:2
      };
    }
    if (!/^[0-6]$/.test(data.precision)) { return; }
    const digits = +data.precision;
    if (kind === 'reagent') {
      if (n !== 1 || !positive(data.sample) || !valid(data.reagent)) { return; }
      return {
        title:t('Reagent volume'), context:data.reagent,
        help:t('Move the marker to predict the volume of reagent needed for the given sample.'),
        stages:[t('Reagent') + ' · ' + data.reagent], unit:'mL', digits
      };
    }
    const stages = {
      stock:[t('Stock aliquot')], final:[t('Final volume')], water:[t('Water added')],
      mix:[t('Stock aliquot'), t('Water added')]
    };
    if (!Object.hasOwn(stages, mode) || stages[mode].length !== n || !['L', 'mL'].includes(data.unit) ||
        (mode !== 'final' && !volume(data.mark)) ||
        (['final', 'water'].includes(mode) && !volume(data.stock))) { return; }
    return {
      title:t('Dilution'), context:mode === 'water' ? t('Stock') + ' ' + data.stock : t('Volume prediction'),
      help:mode === 'mix' ? t('Measure each volume separately. Switch between the stock sample and the water you would add.') :
        mode === 'final' ? t('Use the scale to set the final solution volume.') :
        mode === 'water' ? t('Use the scale to estimate the amount of water added.') :
        t('Use the scale to measure out the stock sample.'),
      stages:stages[mode], unit:data.unit, digits
    };
  }

  function aqueous({data, model, numbers, choices, selects}) {
    const lab = labSetup(data, numbers.length);
    if (!lab || selects.length || (choices.length && (!['capacity', 'seed', 'mix'].includes(data.mode) ||
        choices.length < 2 || choices.some(f => f.type !== 'radio' || f.name !== choices[0].name)))) { return; }
    const {kind} = data;
    const {unit, digits, stages} = lab;
    const settings = numbers.map((field, i) => {
      const axis = field.closest('.stem-axis');
      const max = kind === 'buret' ? '50' : kind === 'solubility' || !axis ? data.max : axis.dataset.max;
      const hi = Number(max);
      return {field, lo:0, hi, digits, step:10**(-digits), unit, title:stages[i] + ' · ' + unit,
        map:point => (184 - point.y) * hi / 152};
    });
    if (settings.some(({hi}) => !Number.isFinite(hi) || hi <= 0 || hi > 1000000 ||
        Math.abs(+hi.toFixed(digits) - hi) > 1e-9)) { return; }
    text(panel(model, lab.title, lab.help), lab.context);
    let active = 0;
    const config = () => settings[active];
    const tabs = [];
    if (stages.length > 1) {
      const controls = group(model, t('Measurement'), 'sc-lab-select');
      stages.forEach((stage, i) => {
        const tab = button(controls, '', () => { active = i; sync(); }, 'sc-stage');
        add(tab, 'span', '', stage);
        tabs.push({tab, value:add(tab, 'span', 'sc-stage-value')});
      });
    }
    const box = add(model, 'div', 'sc-instrument');
    const surface = add(box, 'div', 'sc-surface');
    surface.setAttribute('aria-orientation', 'vertical');
    surface.classList.add('sc-lab-surface');
    // Keep a stable HTML touch target over the scale. Repainting the SVG during
    // a drag must not release the gesture to the browser's page scroller.
    const board = add(surface, 'div', 'sc-lab-board');
    const svg = svgFrame(board, 340, 220, 'sc-apparatus');
    const dragTarget = add(board, 'div', 'sc-measure-hit');
    const edit = add(box, 'div', 'sc-instrument-edit');
    const name = add(edit, 'div', 'sc-label');
    const adjust = adjustments(edit, config);
    const note = add(edit, 'div', 'sc-note');
    if (kind === 'solubility') {
      const legend = add(model, 'div', 'sc-legend sc-substances');
      add(legend, 'span', '', t('Dissolved solute'));
      if (data.mode !== 'capacity') { add(legend, 'span', 'sc-grain', t('Solid')); }
      add(legend, 'span', 'sc-schematic', t('Schematic amounts'));
    }
    const sync = instrument(surface, svg, config, (c, v, display, outside) => {
      text(name, stages[active]);
      adjust(c, v, display);
      text(note, outside ? t('Outside the drawing range. The typed response is kept.') :
        t('Drag or tap the scale on the right. Use the arrow keys for fine adjustments or type below.'));
      tabs.forEach(({tab, value}, j) => {
        pressed(tab, j === active);
        const entry = numbers[j].value.trim();
        text(value, j === active ? display : entry ? entry + ' ' + unit : t('Unset'));
      });
      svg.replaceChildren();
      if (kind === 'solubility') {
        const values = numbers.map((f, j) => {
          const x = j === active ? v : read(f);
          return x === null ? null : clamp(x, 0, c.hi);
        });
        soluteScene(svg, data, c, values, active);
      } else if (kind === 'buret') { buretScene(svg, lab.starts[active], lab.ends[active]); }
      else { volumeScene(svg, data, c, v, active); }
      measureScale(svg, c, v);
    }, dragTarget);
    numbers.forEach((field, i) => field.addEventListener('focus', () => { active = i; sync(); }));
    return sync;
  }

  // These models compare different amounts of gas. Fixed particle counts
  // would suggest equal amounts, so only the cylinder heights encode volume.
  function gasVolumes({data, model, numbers, choices, selects}) {
    const formula = data.kind === 'gas-formula';
    const names = list(data.labels), elements = list(data.elements), conditions = list(data.conditions);
    const given = formula ? list(data.volumes) : data.initial === undefined ? [] : [data.initial];
    const hi = formula ? Math.ceil(Math.max(...given.map(Number))) : Number(data.max);
    const digits = Number(data.precision);
    if (choices.length || selects.length || !valid(data.unit) || !names.every(valid) ||
        new Set(names).size !== names.length || !conditions.every(valid) ||
        (conditions.length > 1 && conditions.length !== names.length) ||
        !Number.isFinite(hi) || hi <= 0 || hi > 1000000 ||
        given.some(v => !Number.isFinite(+v) || +v <= 0 || +v > hi)) { return; }
    if (formula) {
      if (given.length !== 3 || names.length !== 3 || numbers.length !== 2 ||
          elements.length !== 2 || elements[0] === elements[1] ||
          !elements.every(e => /^[A-Z][a-z]?$/.test(e))) { return; }
    } else if (elements.length || !numbers.length || numbers.length > 2 || names.length !== given.length + numbers.length ||
        !/^[0-6]$/.test(data.precision) || +hi.toFixed(digits) !== hi) { return; }

    const heading = panel(model, formula ? t('Measured gas volumes') : t('Gas volumes'),
      formula ? t('Compare the volumes on the same scale. Set the atom counts for one starting molecule.') :
        t('Drag a piston to predict a volume. Use the arrow keys or type below for an exact value.'));
    text(heading, conditions.length === 1 ? conditions[0] : t('Volume') + ' · ' + data.unit);
    const rack = add(model, 'div', 'sc-rack');
    rack.style.gridTemplateColumns = 'repeat(' + names.length + ', minmax(0, 1fr))';
    const controls = add(model, 'div', 'sc-volume-tools');
    const updates = [];
    names.forEach((name, i) => {
      const fixed = i < given.length;
      const head = add(rack, 'div', 'sc-vessel-head');
      add(head, 'strong', '', name);
      if (conditions.length > 1) { add(head, 'div', 'sc-small', conditions[i]); }
      const surface = add(rack, 'div', fixed ? 'sc-vessel sc-fixed' : 'sc-vessel sc-surface');
      const svg = svgFrame(surface, 120, 186, 'sc-cylinder');
      const reading = add(rack, 'div', 'sc-vessel-value');
      function paint(value) {
        svg.replaceChildren();
        piston(svg, 12, 160, 70, 134, value === null ? null : value / hi, false);
        for (let j = 0; j <= 10; j++) {
          const y = 160 - 13.4 * j;
          line(svg, 83, y, j % 5 ? 89 : 95, y);
        }
        word(svg, 117, 21, hi, 'end');
        word(svg, 108, 176, '0');
      }
      if (fixed) {
        paint(+given[i]);
        text(reading, given[i] + ' ' + data.unit);
        add(reading, 'div', 'sc-small', t('Given'));
        return;
      }
      reading.setAttribute('role', 'status');
      const field = numbers[i - given.length];
      const config = () => ({field, lo:0, hi, digits, step:10 ** -digits, unit:data.unit,
        title:name + ' · ' + data.unit, map:point => (160 - point.y) * hi / 134});
      surface.setAttribute('aria-orientation', 'vertical');
      const tools = add(controls, 'div', 'sc-volume-edit');
      add(tools, 'span', 'sc-label', name);
      const adjust = adjustments(tools, config);
      updates.push(instrument(surface, svg, config, (c, v, display, outside) => {
        paint(v);
        text(reading, display);
        adjust(c, v, display);
        if (outside) { add(reading, 'div', 'sc-small', t('Outside scale')); }
      }));
    });
    elements.forEach((symbol, i) => {
      const name = symbol + ' ' + t('atoms');
      updates.push(counter(controls, name, () => numbers[i], 1));
    });
    return () => updates.forEach(sync => sync());
  }

  // Keep paired amounts, as well as coefficients and powers of ten, fully
  // independent. The scale for a coefficient never represents absolute volume.
  function quantities({data, model, numbers, choices, selects}) {
    const scientific = data.format === 'scientific';
    const names = list(data.labels), units = list(data.units), places = list(data.precision);
    if (choices.length || selects.length || names.length < 1 || names.length > 2 ||
        numbers.length !== names.length * (scientific ? 2 : 1) ||
        !names.every(valid) || new Set(names).size !== names.length ||
        units.length !== names.length || !units.every(valid) ||
        places.length !== names.length || !places.every(v => /^[0-6]$/.test(v)) ||
        (data.conditions !== undefined && !valid(data.conditions)) ||
        (scientific ? data.max !== undefined : data.format !== undefined || !Number.isFinite(+data.max) ||
          +data.max <= 0 || +data.max > 1000000 || places.some(p => +(+data.max).toFixed(+p) !== +data.max))) {
      return;
    }
    const heading = panel(model, scientific ? t('Scientific notation') : t('Compare amounts'), scientific ?
      t('Move each coefficient on its scale. Set the exponent separately, including zero.') :
      t('Set each amount independently. Use the boxes below to enter all the requested digits.'));
    text(heading, data.conditions || '');
    const row = add(model, 'div', 'sc-quantities');
    const updates = names.map((name, i) => {
      const field = numbers[scientific ? 2 * i : i];
      const digits = +places[i], step = 10 ** -digits;
      const lo = scientific ? 1 : 0, hi = scientific ? 10 - step : +data.max;
      const title = name + ' · ' + (scientific ? t('Coefficient') : units[i]);
      const config = () => ({field, digits, step, lo, hi, title, unit:scientific ? '' : units[i],
        map:point => lo + (hi - lo) * (point.x - 30) / 240});
      const item = add(row, 'div', 'sc-quantity');
      add(item, 'strong', '', name);
      const surface = add(item, 'div', 'sc-surface sc-ruler');
      const svg = svgFrame(surface, 300, 60, 'sc-apparatus');
      line(svg, 30, 21, 270, 21);
      for (let j = 0; j <= 20; j++) {
        const x = 30 + 12 * j;
        line(svg, x, 21, x, j % 5 ? 27 : 33);
      }
      word(svg, 30, 51, lo);
      word(svg, 270, 51, hi);
      const pointer = draw(svg, 'circle', {cy:21, r:10, class:'sc-warm'});
      const adjust = adjustments(item, config);
      const exponent = numbers[2 * i + 1];
      const power = scientific ? counter(item, name + ' · ' + t('Exponent'), () => exponent, -99, 99, true) : null;
      const note = add(item, 'div', 'sc-note');
      return instrument(surface, svg, config, (c, v, display, outside) => {
        pointer.setAttribute('visibility', v === null ? 'hidden' : 'visible');
        if (v !== null) { pointer.setAttribute('cx', 30 + (v - lo) * 240 / (hi - lo)); }
        adjust(c, v, display);
        if (power) { power(); }
        const exp = power ? integer(exponent, -99, 99) : null;
        if (outside || (power && exp === null && exponent.value.trim())) {
          text(note, t('Outside the drawing range. The typed response is kept.'));
        } else if (power) {
          text(note, (v === null ? '—' : display.trim()) + ' × 10');
          add(note, 'sup', '', exp ?? '—');
          add(note, 'span', '', ' ' + units[i]);
        } else {
          text(note, '');
        }
      });
    });
    return () => updates.forEach(sync => sync());
  }

  // Only the dial is editable. Both printed pressures stay visible, including
  // the water vapor reading, which can be far below the dial's lower limit.
  function gasCollection({data, model, numbers, choices, selects}) {
    if (numbers.length !== 1 || choices.length || selects.length || !valid(data.unit) ||
        !(+data.mixture > +data.vapor && +data.vapor > 0) || !Number.isFinite(+data.mixture)) { return; }
    const field = numbers[0], axis = field.closest('.stem-axis');
    if (!axis) { return; }
    const {min, max, precision, step} = axis.dataset;
    const lo = Number(min), hi = Number(max), digits = Number(precision);
    if (![lo, hi, +step].every(Number.isFinite) || lo < 0 || hi <= lo ||
        !/^[0-6]$/.test(precision) || +step <= 0 || +step > hi - lo) { return; }
    const name = t('Dry gas pressure');
    text(panel(model, t('Gas collected over water'),
      t('Read both pressures. Move the needle to set the pressure of the dry gas.')), data.unit);
    const box = add(model, 'div', 'sc-instrument sc-collection');
    const given = add(box, 'div', 'sc-wet-gas');
    const tube = svgFrame(given, 118, 150, 'sc-trap');
    bar(tube, 7, 91, 104, 53, 'sc-water', 5);
    draw(tube, 'path', {d:'M6 80v64h106V80', class:'sc-outline'});
    bar(tube, 32, 8, 54, 101, 'sc-vapor', 12);
    bar(tube, 32, 91, 54, 32, 'sc-water');
    draw(tube, 'path', {d:'M32 122V20Q32 8 44 8H74Q86 8 86 20V122', class:'sc-outline'});
    line(tube, 7, 91, 111, 91, 'sc-waterline');
    for (const [x, y] of [[44,25],[67,35],[46,52],[73,64],[54,78],[68,19],[48,39],[60,57],[40,70],[73,79]]) {
      draw(tube, 'circle', {cx:x, cy:y, r:3, class:'sc-cool'});
    }
    const readings = add(given, 'div');
    for (const [key, value] of [[t('Mixture'), data.mixture], [t('Water vapor'), data.vapor]]) {
      add(readings, 'div', 'sc-small', key);
      add(readings, 'strong', '', value + ' ' + data.unit);
    }
    const editor = add(box, 'div', 'sc-instrument-edit');
    add(editor, 'div', 'sc-label', name);
    const surface = add(editor, 'div', 'sc-surface');
    const svg = svgFrame(surface, 300, 168, 'sc-apparatus');
    const config = () => ({field, digits, step:+step, lo, hi, title:name + ' · ' + data.unit, unit:data.unit,
      map:point => dialValue(point, lo, hi, 150, 130)});
    const adjust = adjustments(editor, config);
    const note = add(editor, 'div', 'sc-note');
    return instrument(surface, svg, config, (c, v, display, outside) => {
      svg.replaceChildren();
      dial(svg, c, v, null, 150, 130, 100);
      adjust(c, v, display);
      text(note, outside ? t('Outside the drawing range. The typed response is kept.') : '');
    });
  }

  function distinctLabels(data, count) {
    const names = list(data.labels);
    return names.length === count && new Set(names).size === count && names.every(valid) ? names : null;
  }

  function moleRatio({data, model, numbers, choices, selects}) {
    const names = distinctLabels(data, 2);
    if (!names || numbers.length !== 2 || choices.length || selects.length) { return; }
    const head = panel(model, t('Build the mole ratio'),
      t('Use the printed coefficients. Set the numerator and denominator separately, including any ones.'));
    text(head, names[1] + ' → ' + names[0]);
    const fraction = add(model, 'div', 'sc-factor');
    const values = names.map((species, i) => {
      const term = add(fraction, 'div', 'sc-factor-term');
      add(term, 'span', 'sc-small', i ? t('Denominator') : t('Numerator'));
      return counter(term, 'mol ' + species, () => numbers[i], 1);
    });
    return () => values.forEach(sync => sync());
  }

  // A common scale makes the student's predictions comparable. Draw only
  // entries made by the student and the fixed 100% reference for yields.
  function reactionScales({data, model, numbers, choices, selects}) {
    const percent = data.kind === 'yield';
    const names = distinctLabels(data, numbers.length);
    if (!names || choices.length || selects.length || !numbers.length || numbers.length > 2 ||
        (!percent && numbers.length !== 2)) { return; }
    const ranges = numbers.map(field => {
      const axis = field.closest('.stem-axis');
      if (percent !== !!axis) { return null; }
      const source = percent ? axis.dataset : data;
      const hi = Number(source.max), digits = Number(source.precision), step = 10 ** -digits;
      if (!/^[0-6]$/.test(source.precision) || !(hi > 0 && hi <= 1000000) ||
          +hi.toFixed(digits) !== hi || (percent && (+source.min !== 0 || hi <= 100 ||
            Math.abs(+source.step / step - 1) > 1e-9 || !(+source.step > 0)))) { return null; }
      return {field, digits, step, lo:0, hi, unit:percent ? '%' : 'mol'};
    });
    if (ranges.some(c => !c || c.hi !== ranges[0].hi)) { return; }

    const head = panel(model, percent ? t('Percent yield') : t('Compare reactants'), percent ?
      t('Move each marker to your estimate. The dashed line marks the theoretical yield.') :
      t('Divide each amount in moles by its coefficient. Set both bars, then compare their lengths.'));
    text(head, percent ? t('Theoretical') + ' = 100%' : t('Moles ÷ coefficient'));
    const updates = ranges.map((range, i) => {
      const box = add(model, 'div', 'sc-comparison');
      const tools = add(box, 'div', 'sc-comparison-tools');
      add(tools, 'strong', '', names[i]);
      const surface = add(box, 'div', 'sc-surface');
      const svg = svgFrame(surface, 360, 58, 'sc-strip');
      const left = 34, width = 292;
      const x = value => left + width * value / range.hi;
      const config = () => ({...range, title:names[i] + ' · ' + range.unit,
        map:point => (point.x - left) * range.hi / width});
      bar(svg, left, 12, width, 16, 'sc-track', 8);
      const fill = bar(svg, left, 12, 0, 16, i ? 'sc-warm' : 'sc-cool', 8);
      for (let j = 0; j <= 10; j++) {
        const tick = x(j * range.hi / 10);
        line(svg, tick, 29, tick, j % 5 ? 33 : 37);
      }
      word(svg, left, 52, '0');
      word(svg, left + width, 52, range.hi + (percent ? '%' : ''));
      if (percent) {
        line(svg, x(100), 0, x(100), 37, 'sc-reference');
        if (x(100) > left + 45 && x(100) < left + width - 46) { word(svg, x(100), 52, '100%'); }
      }
      const handle = draw(svg, 'circle', {cy:20, r:10, class:'sc-thumb'});
      const adjust = adjustments(tools, config);
      const note = add(box, 'div', 'sc-note');
      return instrument(surface, svg, config, (c, value, display, outside) => {
        fill.setAttribute('width', value === null ? 0 : x(value) - left);
        handle.setAttribute('visibility', value === null ? 'hidden' : 'visible');
        if (value !== null) { handle.setAttribute('cx', x(value)); }
        adjust(c, value, display);
        text(note, outside ? t('Outside the drawing range. The typed response is kept.') : '');
      });
    });
    return () => updates.forEach(sync => sync());
  }

  // Matching rows and their lettered answers can shuffle independently.
  // Find each reagent by its visible label and keep the native option values.
  function reactantRoles({root, data, model, numbers, choices, selects}) {
    const names = distinctLabels(data, 2), amounts = list(data.amounts);
    const roles = [...root.querySelectorAll('.matchans > li')].map(item => {
      const copy = item.cloneNode(true);
      copy.querySelector('.matchletter')?.remove();
      return copy.textContent.trim();
    });
    if (!names || numbers.length || choices.length || selects.length !== 2 ||
        amounts.length !== 2 || amounts.some(v => !(+v > 0) || !Number.isFinite(+v)) ||
        roles.length !== 2 || roles[0] === roles[1] || !roles.every(valid) ||
        selects.some(field => field.options.length !== 3 ||
          [...field.options].some((o, j) => o.value !== ['-', '0', '1'][j]))) { return; }
    const fields = names.map(name => selects.find(s => optionLabel(s) === name));
    if (fields.some(s => !s)) { return; }
    panel(model, t('Assign reactant roles'),
      t('Use the balanced equation. Choose a role for each starting amount. Select it again to clear.'));
    const cards = add(model, 'div', 'sc-role-cards');
    const updates = fields.map((field, i) => {
      const card = group(cards, names[i], 'sc-role');
      add(card, 'strong', '', names[i] + ' · ' + amounts[i] + ' mol');
      const buttons = roles.map((role, j) => {
        const value = String(j);
        const pick = button(card, role, () => {
          if (!locked(field)) { choose(field, field.value === value ? '-' : value); }
        });
        label(pick, names[i] + ' · ' + role);
        return pick;
      });
      return () => buttons.forEach((pick, j) => {
        pick.disabled = locked(field);
        pressed(pick, field.value === String(j));
      });
    });
    return () => updates.forEach(sync => sync());
  }

  // Show the inventory the student has used. Do not stop at the smaller
  // supply or infer either of the student's separate leftover answers.
  function particlePairs({data, model, numbers, choices, selects}) {
    const names = distinctLabels(data, 3), counts = list(data.counts).map(Number);
    if (!names || counts.length !== 2 || counts.some(n => !Number.isInteger(n) || n < 1 || n > 60) ||
        numbers.length !== 2 || selects.length || choices.length < 2 ||
        choices.some(f => f.type !== 'radio' || f.name !== choices[0].name) ||
        names.slice(0, 2).some(name => !choices.some(o => optionLabel(o) === name))) { return; }
    const max = Math.max(...counts);
    if (numbers.some(field => {
      const axis = field.closest('.stem-axis')?.dataset;
      return !axis || +axis.min !== 0 || +axis.max !== max || +axis.step !== 1 || axis.precision !== '0';
    })) { return; }
    const product = numbers[0];
    panel(model, t('Pair the molecules'),
      t('Tap one tray and then the other to make a pair. Use minus to undo one pair. Set the leftover count separately.'));
    let active = -1;
    const rack = add(model, 'div', 'sc-trays');
    const dots = [];
    const trays = counts.map((n, i) => {
      const tray = button(rack, '', () => {
        if (locked(product)) { return; }
        if (active < 0 || active === i) {
          active = active === i ? -1 : i;
        } else {
          active = -1;
          enter(product, Math.min(max, (integer(product, 0, max) ?? 0) + 1));
        }
        sync();
      }, 'sc-tray');
      add(tray, 'strong', '', names[i] + ' · ' + n);
      const supply = add(tray, 'span', 'sc-supply');
      supply.setAttribute('aria-hidden', 'true');
      dots.push(Array.from({length:n}, () => add(supply, 'span', 'sc-dot')));
      return tray;
    });
    const status = add(model, 'div', 'sc-note');
    status.setAttribute('role', 'status');
    const result = add(model, 'div', 'sc-products');
    result.setAttribute('aria-hidden', 'true');
    const paired = counter(model, names[2] + ' · ' + t('Pairs formed'), () => product, 0, max, true);
    const left = counter(model, t('Molecules left over'), () => numbers[1], 0, max, true);
    let previous;
    function sync() {
      const n = integer(product, 0, max);
      if (locked(product) || previous !== product.value) { active = -1; }
      previous = product.value;
      paired();
      left();
      trays.forEach((tray, i) => {
        tray.disabled = locked(product) || n === max;
        pressed(tray, active === i);
        dots[i].forEach((dot, j) => dot.classList.toggle('sc-used', j < n));
      });
      result.replaceChildren();
      for (let j = 0; j < n; j++) {
        const pair = add(result, 'span', 'sc-couple');
        counts.forEach(m => add(pair, 'span', 'sc-dot' + (j >= m ? ' sc-used' : '')));
      }
      text(status, active >= 0 ? t('Now select') + ' ' + names[1 - active] :
        n === null && product.value.trim() ? t('Outside the drawing range. The typed response is kept.') :
        n > Math.min(...counts) ? t('An outline shows a molecule missing from a pair.') :
        t('Pairing changes only the product count.'));
    }
    return sync;
  }

  // A movable rider with a separate range and resolution for each answer.
  // Swapping a sample changes the target field, never its submitted value.
  function massBeam(parent, config, steps = false) {
    const item = add(parent, 'div', 'sc-beam');
    const name = add(item, 'strong');
    const surface = add(item, 'div', 'sc-surface sc-ruler');
    const svg = svgFrame(surface, 320, 78, 'sc-apparatus');
    bar(svg, 32, 24, 256, 6, 'sc-core', 3);
    for (let k = 0; k <= 20; k++) {
      const x = 32 + k * 12.8;
      line(svg, x, 32, x, k % 5 ? 38 : 45);
    }
    word(svg, 32, 65, '0');
    const maximum = draw(svg, 'text', {x:305, y:65, 'text-anchor':'end', class:'sc-tick-text'});
    const rider = draw(svg, 'g', {});
    bar(rider, -11, 6, 22, 28, 'sc-warm', 4);
    line(rider, 0, 13, 0, 27, 'sc-handle');
    draw(rider, 'path', {d:'M-6 34H6L0 42Z', class:'sc-warm'});
    const range = () => {
      const c = config();
      return {...c, title:c.title + ' · ' + c.unit, lo:0, step:10 ** -c.digits, map:point => (point.x - 32) * c.hi / 256};
    };
    // Large readings may need hundreds of grams and hundredths on the same
    // balance. Changing the button increment never rounds the current answer.
    let increment;
    const sizes = [];
    const edit = add(item, 'div', 'sc-tools sc-beam-edit');
    const adjust = adjustments(edit, () => {
      const c = range();
      return increment ? {...c, step:increment} : c;
    });
    if (steps) {
      const chooser = group(item, t('Button step') + ' · ' + config().title, 'sc-steps');
      add(chooser, 'span', 'sc-label', t('± step'));
      increment = 0.01;
      for (const step of [0.01, 0.1, 1, 10]) {
        const pick = button(chooser, step + ' g', () => {
          if (!locked(config().field)) { increment = step; sync(); }
        });
        sizes.push({step, pick});
      }
    }
    const note = add(item, 'div', 'sc-note');
    const sync = instrument(surface, svg, range, (c, v, display, outside) => {
      text(name, c.title);
      text(maximum, c.hi);
      rider.setAttribute('visibility', v === null || outside ? 'hidden' : 'visible');
      if (v !== null) { rider.setAttribute('transform', 'translate(' + (32 + 256 * v / c.hi) + ' 0)'); }
      adjust(c, v, display);
      for (const {step, pick} of sizes) {
        pressed(pick, step === increment);
        pick.disabled = locked(c.field);
      }
      text(note, outside ? t('Outside the drawing range. The typed response is kept.') : '');
    });
    return sync;
  }

  function measureLimit(max, precision) {
    return /^[0-6]$/.test(precision) && /^(?:\d+\.?\d*|\.\d+)$/.test(max) &&
      +max > 0 && +max <= 1000000 && +(+max).toFixed(+precision) === +max;
  }

  // Keep the instruments on the same row as a typed or stepped answer.
  function followPair(numbers, select, columns = false) {
    numbers.forEach((field, i) => {
      const activate = () => select(columns ? i % (numbers.length / 2) : Math.floor(i / 2));
      field.addEventListener('focus', activate);
      field.addEventListener('input', activate);
    });
  }

  function moleConversion({data, model, numbers, choices, selects}) {
    const size = numbers.length, columns = data.order === 'columns';
    const names = distinctLabels(data, size), samples = distinctLabels({labels:data.samples}, size / 2);
    const units = list(data.units), limits = list(data.max), places = list(data.precision);
    if (!names || !samples || (data.order !== undefined && !columns) || choices.length || selects.length || ![2, 4, 6].includes(size) ||
        [units, limits, places].some(a => a.length !== size) || units.some(u => !['u', 'g', 'g/mol', 'mol'].includes(u)) ||
        limits.some((v, i) => !measureLimit(v, places[i]))) { return; }
    const caption = panel(model, t('Mass and amount'),
      t('Set each reading independently. Check its unit and scale. Type below for exact values.'));
    let active = 0;
    function select(i) { if (active !== i) { active = i; sync(); } }
    const tabs = samples.length > 1 ? group(model, t('Samples'), 'sc-samples') : null;
    const picks = tabs ? samples.map((s, i) => button(tabs, s, () => select(i))) : [];
    if (!tabs) { text(caption, samples[0]); }
    const pair = add(model, 'div', 'sc-beams');
    const updates = [0, 1].map(offset => massBeam(pair, () => {
      const i = columns ? active + offset * samples.length : active * 2 + offset;
      return {field:numbers[i], digits:+places[i], hi:+limits[i], title:names[i], unit:units[i]};
    }));
    function sync() {
      picks.forEach((pick, i) => pressed(pick, i === active));
      updates.forEach(update => update());
    }
    followPair(numbers, select, columns);
    return sync;
  }

  // Keep the printed subscripts. A group is a visual cue to its scope, never
  // a computed atom total. Only support neutral formulas with simple groups.
  function formulaTokens(raw) {
    if (!valid(raw) || !/^(?:[A-Z][a-z]?[₀-₉0-9]*|\((?:[A-Z][a-z]?[₀-₉0-9]*)+\)[₀-₉0-9]*)+$/.test(raw) ||
        /[0-9₀-₉]{4}/.test(raw) || !composition(raw)) { return null; }
    return raw.match(/[A-Z][a-z]?[₀-₉0-9]*|\(|\)[₀-₉0-9]*/g);
  }

  function tokenSymbol(token) {
    return token.replace(/[₀-₉0-9]+$/, '');
  }

  // Each press represents ONE independently entered atom or group, even
  // when the printed token has a subscript. The original count stays editable.
  function countStrip(parent, tokens, target, field) {
    const strip = group(parent, t('Formula'), 'sc-formula');
    const marks = [];
    // In a condensed chain students can mark the actual positions in any
    // order. Only the count is submitted, so restore it in reading order.
    const positions = tokens.filter(token => tokenSymbol(token) === target);
    const separate = positions.length > 1 && positions.every(token => token === target) &&
      !tokens.includes('(');
    const selected = new Set();
    for (const token of tokens) {
      if (tokenSymbol(token) !== target) {
        add(strip, 'span', '', token);
        continue;
      }
      const mark = button(strip, token, () => {
        const input = field();
        const count = integer(input, 0, 999) ?? 0;
        const remove = separate && selected.has(mark);
        if (remove) { selected.delete(mark); }
        else if (separate) { selected.add(mark); }
        enter(input, clamp(count + (remove ? -1 : 1), 0, 999));
      });
      marks.push(mark);
      label(mark, (separate ? t('Mark position') : t('Count one')) + ' ' + target + ' · ' + marks.length);
    }
    return () => {
      const input = field(), count = integer(input, 0, 999);
      if (separate && selected.size !== Math.min(count ?? 0, marks.length)) {
        selected.clear();
        marks.slice(0, count ?? 0).forEach(mark => selected.add(mark));
      }
      marks.forEach(mark => {
        mark.disabled = locked(input) || (count === 999 && !separate);
        if (separate) { pressed(mark, selected.has(mark)); }
      });
    };
  }

  function formulaCount({data, model, numbers, choices, selects}) {
    const tokens = formulaTokens(data.formula);
    const target = data.group ? '(' + data.group + ')' : data.element;
    if (!tokens || numbers.length !== 1 || choices.length || selects.length ||
        !!data.group === !!data.element || (data.element && !/^[A-Z][a-z]?$/.test(data.element))) { return; }
    const parts = data.group ? data.formula.match(/\([^)]+\)[₀-₉0-9]*|[A-Z][a-z]?[₀-₉0-9]*/g) : tokens;
    if (!parts.some(x => tokenSymbol(x) === target)) { return; }
    const name = target + ' · ' + (data.group ? t('Groups') : t('Atoms'));
    panel(model, data.group ? t('Count groups') : t('Count atoms'), data.group ?
      t('Tap the highlighted group once for each copy you count. Use minus to undo.') :
      t('Tap the highlighted symbol once for each atom you count. Use minus to undo.'));
    const field = () => numbers[0];
    const strip = countStrip(model, parts, target, field);
    const count = counter(model, name, field, 0, 999, true);
    return () => { strip(); count(); };
  }

  function formulaMass({data, model, numbers, choices, selects}) {
    const names = distinctLabels(data, numbers.length / 2);
    const masses = list(data.masses), element = data.element;
    if (!names || !names.length || names.length > 8 || choices.length || selects.length ||
        !!element === !!data.formula || !measureLimit(data.max, data.precision) ||
        masses.length !== (element ? 1 : names.length) ||
        masses.some(m => !valid(m) || !/^(?:\d+\.?\d*|\.\d+)$/.test(m) || +m <= 0)) { return; }
    const formulas = (element ? names : [data.formula]).map(formulaTokens);
    if (formulas.some(parts => !parts)) { return; }
    const symbols = new Set(formulas[0].filter(t => /^[A-Z]/.test(t)).map(tokenSymbol));
    if (element ? !/^[A-Z][a-z]?$/.test(element) || formulas.some(parts => !parts.some(x => tokenSymbol(x) === element)) :
        symbols.size !== names.length || names.some(name => !symbols.has(name))) { return; }
    const caption = panel(model, t('Build the formula mass'), element ?
      t('Choose a formula. Count each atom by tapping its symbol, then set the mass contribution.') :
      t('Pick an element in the formula. Set its atom count and mass contribution separately.'));
    let active = 0;
    const picks = [], strips = [];
    const field = () => numbers[2 * active];
    function select(i) { if (active !== i) { active = i; sync(); } }
    if (element) {
      const row = group(model, t('Formulas'), 'sc-samples');
      names.forEach((name, i) => {
        picks.push([button(row, name, () => select(i)), i]);
        const holder = add(model, 'div');
        const update = countStrip(holder, formulas[i], element, field);
        strips.push(() => { holder.hidden = active !== i; if (!holder.hidden) { update(); } });
      });
    } else {
      const row = group(model, t('Choose an element'), 'sc-formula');
      let scope = row;
      for (const token of formulas[0]) {
        if (token === '(') {
          scope = add(row, 'div', 'sc-scope');
          add(scope, 'span', '', token);
        } else if (token.startsWith(')')) {
          add(scope, 'span', '', token);
          scope = row;
        } else {
          const i = names.indexOf(tokenSymbol(token));
          picks.push([button(scope, token, () => select(i)), i]);
        }
      }
    }
    const count = counter(model, t('Atoms'), field, 0, 999, true);
    const beam = massBeam(model, () => ({
      field:numbers[2 * active + 1], digits:+data.precision, hi:+data.max, unit:'u',
      title:names[active] + ' · ' + t('Mass contribution')
    }));
    function sync() {
      const atom = element || names[active];
      text(caption, atom + ' · ' + masses[element ? 0 : active] + ' ' + t('u per atom'));
      picks.forEach(([pick, i]) => pressed(pick, i === active));
      strips.forEach(update => update());
      count(atom + ' · ' + t('Atoms'));
      beam();
    }
    followPair(numbers, select);
    return sync;
  }

  // Break an ion into its body, charge and sign. Keep polyatomic groups whole.
  function ionParts(raw) {
    const match = valid(raw) && raw.match(/^([A-Z][A-Za-z₀-₉0-9]*)([⁰¹²³⁴⁵⁶⁷⁸⁹]*)([⁺⁻])$/);
    const atoms = match && composition(raw);
    return atoms ? {name:raw, body:match[1], sign:match[3], charge:Math.abs(atoms.charge),
      group:match[1].replace(/[a-z]/g, '').length > 1} : null;
  }

  function subscript(n) { return [...String(n)].map(d => '₀₁₂₃₄₅₆₇₈₉'[d]).join(''); }
  function ionCount(ion, n) {
    return n === 1 ? ion.body : (ion.group ? '(' + ion.body + ')' : ion.body) + subscript(n);
  }

  // Pair a cation with an anion. With checkboxes each pair toggles the salt
  // that has the same ions. With radio choices the counts are only a sketch,
  // so never compare the sketch with the choices or say whether it is neutral.
  function ionExchange({data, model, numbers, choices, selects}) {
    const ions = list(data.ions).map(ionParts);
    const several = choices.length > 0 && choices[0].type === 'checkbox';
    if (ions.length !== 4 || ions.some((ion, i) => !ion || ion.sign !== (i % 2 ? '⁻' : '⁺') || ion.charge > 4) ||
        new Set(ions.map(ion => ion.name)).size !== 4 || numbers.length || selects.length || choices.length < 2 ||
        choices.some(f => f.type !== choices[0].type || f.name.split('[')[0] !== choices[0].name.split('[')[0])) { return; }
    const salts = [];
    if (several) {
      for (const cation of [ions[0], ions[2]]) {
        for (const anion of [ions[1], ions[3]]) {
          let divisor = cation.charge;
          while (anion.charge % divisor || cation.charge % divisor) { divisor--; }
          const formula = ionCount(cation, anion.charge / divisor) + ionCount(anion, cation.charge / divisor);
          salts.push({cation, anion, field:choices.find(f => optionLabel(f) === formula)});
        }
      }
      if (choices.length !== 4 || salts.some(salt => !salt.field)) { return; }
    }
    const caption = panel(model, t('Swap partners'), several ?
      t('Pick a positive ion and a negative ion to mark that salt. Pick the same pair again to remove it.') :
      t('Pick a positive ion and a negative ion. Change how many of each you use and compare the charges.'));
    const beakers = add(model, 'div', 'sc-beakers');
    let cation = null, anion = null;
    const picks = ions.map((ion, i) => {
      if (i % 2 === 0) {
        const tray = group(beakers, t('Solution') + ' ' + (i / 2 + 1), 'sc-beaker');
        add(tray, 'strong', '', t('Solution') + ' ' + (i / 2 + 1));
      }
      return button(beakers.lastChild, ion.name, () => {
        if (i % 2) { anion = anion === ion ? null : ion; }
        else { cation = cation === ion ? null : ion; }
        if (several && cation && anion) {
          const {field} = salts.find(salt => salt.cation === cation && salt.anion === anion);
          cation = anion = null;
          if (!locked(field)) { field.click(); }
        }
        sync();
      }, 'sc-ion-pick ' + (i % 2 ? 'sc-anion' : 'sc-cation'));
    });
    const board = add(model, 'div', 'sc-charge-board');
    board.hidden = several;
    const formula = add(board, 'div', 'sc-built');
    formula.setAttribute('role', 'status');
    // Each pair keeps its own counts while the student compares both swaps.
    const sketches = new Map();
    const rows = several ? [] : ['⁺', '⁻'].map(sign => {
      const row = add(board, 'div', 'sc-charge-row');
      const field = make('input');
      field.type = 'text';
      const change = counter(row, '', () => field, 1, 6);
      row.querySelector('.sc-clear').hidden = true;
      const marks = add(row, 'div', 'sc-charges ' + (sign === '⁺' ? 'sc-cation' : 'sc-anion'));
      marks.setAttribute('aria-hidden', 'true');
      field.addEventListener('input', () => {
        if (cation && anion) { sketches.get(cation.name + anion.name)[sign] = integer(field, 1, 6) || 1; }
        sync();
      });
      return {sign, row, field, change, marks};
    });
    if (!several) { add(model, 'div', 'sc-note', t('This is scratch work and is not submitted. Choose your answer below.')); }
    function sync() {
      const shut = choices.every(locked);
      picks.forEach((pick, i) => {
        pick.disabled = several && shut;
        pressed(pick, ions[i] === cation || ions[i] === anion);
      });
      const count = choices.filter(f => f.checked).length;
      text(caption, several ? count + ' ' + t('selected') : t('Scratch work'));
      if (several) { return; }
      const ready = cation && anion;
      if (ready && !sketches.has(cation.name + anion.name)) { sketches.set(cation.name + anion.name, {'⁺':1, '⁻':1}); }
      const sketch = ready ? sketches.get(cation.name + anion.name) : null;
      rows.forEach(({sign, row, field, change, marks}) => {
        const ion = sign === '⁺' ? cation : anion;
        row.hidden = !ready;
        if (!ready) { return; }
        field.value = sketch[sign];
        change(ion.name);
        const total = sketch[sign] * ion.charge;
        if (marks.children.length !== total) {
          marks.replaceChildren(...Array.from({length:total}, () => make('span', '', sign === '⁺' ? '+' : '−')));
        }
      });
      text(formula, ready ? ionCount(cation, sketch['⁺']) + ionCount(anion, sketch['⁻']) :
        cation || anion ? t('Now pick an ion with the opposite charge.') : t('Pick one ion of each charge.'));
    }
    return sync;
  }

  // The choices combine a proton move with an arrow. Read both from the
  // printed equations and select one only after the student has set both.
  function protonTransfer({data, model, numbers, choices, selects}) {
    if (numbers.length || selects.length || choices.length !== 4 || !valid(data.acid) ||
        choices.some(f => f.type !== 'radio' || f.name !== choices[0].name)) { return; }
    const options = choices.map(field => {
      const match = optionLabel(field).match(/^(\S+)\(aq\) \+ H₂O\(l\) ([⇌→]) (\S+)\(aq\) \+ (H₃O⁺|OH⁻)\(aq\)$/);
      return match && match[1] === data.acid ?
        {field, arrow:match[2], left:match[3], right:match[4], donor:match[4] === 'H₃O⁺' ? 0 : 1} : null;
    });
    if (options.some(o => !o) || new Set(options.map(o => o.arrow + o.donor)).size !== 4 ||
        [0, 1].some(d => new Set(options.filter(o => o.donor === d).map(o => o.left)).size !== 1)) { return; }
    const caption = panel(model, t('Move a proton'),
      t('Pick the molecule that gives up H⁺. Then pick an arrow for how far the reaction goes.'));
    let donor = null, arrow = null;
    function commit() {
      const match = options.find(o => o.donor === donor && o.arrow === arrow);
      if (match && !match.field.checked && !locked(match.field)) { match.field.click(); }
      sync();
    }
    const givers = group(model, t('Gives up H⁺'), 'sc-givers');
    const molecules = [data.acid, 'H₂O'].map((name, i) => {
      const pick = button(givers, '', () => { donor = i; commit(); }, 'sc-molecule-pick');
      add(pick, 'span', '', name);
      add(pick, 'span', 'sc-proton', 'H⁺').setAttribute('aria-hidden', 'true');
      label(pick, t('Take H⁺ from') + ' ' + name);
      return pick;
    });
    const arrows = group(model, t('Reaction arrow'), 'sc-arrows');
    const directions = [['→', t('One way')], ['⇌', t('Both ways')]].map(([mark, name]) => {
      const pick = button(arrows, mark + ' ' + name, () => { arrow = mark; commit(); });
      return {pick, mark};
    });
    const result = add(model, 'div', 'sc-equation');
    result.setAttribute('role', 'status');
    function sync() {
      const chosen = options.find(o => o.field.checked);
      if (chosen) { donor = chosen.donor; arrow = chosen.arrow; }
      const shut = choices.some(locked);
      molecules.forEach((pick, i) => { pressed(pick, donor === i); pick.disabled = shut; });
      directions.forEach(({pick, mark}) => { pressed(pick, arrow === mark); pick.disabled = shut; });
      const after = options.find(o => o.donor === donor);
      text(result, data.acid + ' + H₂O ' + (arrow || '…') + ' ' + (after ? after.left + ' + ' + after.right : '□ + □'));
      text(caption, chosen ? t('Selected') : donor === null && arrow === null ? '' : t('Choose both'));
    }
    return sync;
  }

  // A tally of the student's own count. Electron marks repeat that number and
  // never come from an oxidation state or a neighboring answer.
  function electrons({data, model, numbers, choices, selects}) {
    const names = distinctLabels(data, numbers.length);
    if (!names || numbers.length > 4 || choices.length || selects.length) { return; }
    panel(model, t('Count electrons'), numbers.length > 1 ?
      t('Add one electron at a time or type a number below. Set each count separately.') :
      t('Add one electron at a time or type a number below.'));
    const rows = names.map((name, i) => {
      const row = add(model, 'div', 'sc-electron-row');
      const change = counter(row, name, () => numbers[i], 0, 60, true);
      const marks = add(row, 'div', 'sc-electrons');
      marks.setAttribute('aria-hidden', 'true');
      const note = add(row, 'div', 'sc-note');
      return () => {
        change();
        const n = integer(numbers[i], 0, 60);
        if (marks.children.length !== (n || 0)) {
          marks.replaceChildren(...Array.from({length:n || 0}, () => make('span', '', 'e⁻')));
        }
        text(note, n === null && numbers[i].value.trim() ? t('Outside the drawing range. The typed response is kept.') : '');
      };
    });
    return () => rows.forEach(sync => sync());
  }

  // An element can end up in two products. "H₂O + CO₂" shows both of them.
  function atomsIn(species, element) {
    const parts = species.split(/\s*\+\s*/).map(formula => valid(formula) && composition(formula)?.[element]);
    return parts.every(Boolean) ? parts.reduce((a, b) => a + b, 0) : 0;
  }

  // One signed scale from -8 to 8. The range never changes, so it cannot hint
  // at an answer. A caller can draw its own view of the value above the scale.
  function signedLine(parent, config, view) {
    const item = add(parent, 'div', 'sc-beam sc-state');
    const name = add(item, 'strong');
    const show = view ? view(item) : null;
    const surface = add(item, 'div', 'sc-surface sc-ruler');
    const svg = svgFrame(surface, 336, 66, 'sc-apparatus');
    const x = v => 168 + 18 * v;
    line(svg, x(-8), 28, x(8), 28);
    for (let v = -8; v <= 8; v++) {
      line(svg, x(v), 28, x(v), v % 4 ? 34 : 39, v ? 'sc-tick' : 'sc-mark');
      if (v % 4 === 0) { word(svg, x(v), 57, v < 0 ? '−' + -v : v); }
    }
    const thumb = draw(svg, 'circle', {cy:28, r:9, class:'sc-thumb'});
    const range = () => {
      const c = config();
      // Step away from zero, never from the end of the scale.
      return {...c, unit:'', lo:-8, hi:8, start:0, step:1, digits:0, map:point => (point.x - 168) / 18};
    };
    const tools = add(item, 'div', 'sc-tools sc-beam-edit');
    const adjust = adjustments(tools, range);
    const zero = button(tools.querySelector('.sc-fine'), '0', () => enter(range().field, 0));
    tools.querySelector('.sc-clear').before(zero);
    const note = add(item, 'div', 'sc-note');
    return instrument(surface, svg, range, (c, v, display, outside) => {
      const known = v !== null && !outside && Number.isInteger(v);
      text(name, c.title);
      if (show) { show(c, known ? v : null); }
      thumb.setAttribute('visibility', v === null || outside ? 'hidden' : 'visible');
      if (v !== null) { thumb.setAttribute('cx', x(v)); }
      adjust(c, v, display.trim().replace(/^-/, '−'));
      label(zero, t('Set to zero') + ' · ' + c.title);
      zero.disabled = locked(c.field) || v === 0;
      text(note, outside ? t('Outside the drawing range. The typed response is kept.') : '');
    });
  }

  // Show the student's value on each printed atom without adding the values.
  function oxidationLine(parent, config) {
    return signedLine(parent, config, item => {
      const printed = add(item, 'div', 'sc-state-formula');
      const atoms = add(item, 'div', 'sc-state-atoms');
      atoms.setAttribute('aria-hidden', 'true');
      let last = '';
      return (c, v) => {
        const key = c.species + '/' + c.element + '/' + (v ?? '');
        if (key === last) { return; }
        printed.replaceChildren();
        c.species.split(/([A-Z][a-z]?[₀-₉0-9]*)/).filter(Boolean).forEach(piece => {
          add(printed, tokenSymbol(piece) === c.element ? 'mark' : 'span', '', piece);
        });
        atoms.replaceChildren(...Array.from({length:atomsIn(c.species, c.element)}, () => {
          const atom = make('span', 'sc-state-atom');
          add(atom, 'span', '', c.element);
          add(atom, 'span', 'sc-state-value', v === null ? '□' : v < 0 ? '−' + -v : v);
          return atom;
        }));
        last = key;
      };
    });
  }

  // One field per printed species, or before and after pairs for an element.
  function oxidation({data, model, numbers, choices, selects}) {
    const species = list(data.species), elements = list(data.elements), change = data.display === 'change';
    const size = change ? 2 : 1, count = numbers.length / size;
    if (choices.length || selects.length || !numbers.length || numbers.length > 12 || !Number.isInteger(count) ||
        !['', 'change'].includes(data.display || '') ||
        species.length !== numbers.length || elements.length !== numbers.length ||
        species.some((s, i) => !/^[A-Z][a-z]?$/.test(elements[i]) ||
          atomsIn(s, elements[i]) < 1 || atomsIn(s, elements[i]) > 12) ||
        (change && elements.some((e, i) => e !== elements[i - i % 2]))) { return; }
    const titles = species.map((s, i) => elements[i] + ' ' + t('in') + ' ' + s);
    const names = change ? elements.filter((e, i) => i % 2 === 0) : titles;
    if (new Set(names).size !== count) { return; }
    const caption = panel(model, t('Oxidation state per atom'), change ?
      t('Pick an element. Set the state of one atom before and after the reaction.') :
      t('Set the state of one atom of the marked element. Zero and blank are different answers.'));
    let active = 0;
    function select(i) { if (active !== i) { active = i; sync(); } }
    const tabs = count > 1 ? group(model, change ? t('Elements') : t('Species'), 'sc-samples') : null;
    const picks = tabs ? names.map((name, i) => button(tabs, name, () => select(i))) : [];
    const pair = add(model, 'div', 'sc-beams');
    const updates = Array.from({length:size}, (_, offset) => oxidationLine(pair, () => {
      const i = active * size + offset;
      const when = change ? (offset ? t('After') : t('Before')) + ' · ' : '';
      return {field:numbers[i], species:species[i], element:elements[i], title:when + titles[i]};
    }));
    function sync() {
      text(caption, names[active]);
      picks.forEach((pick, i) => {
        pressed(pick, i === active);
        const done = numbers.slice(i * size, (i + 1) * size).every(f => f.value.trim());
        pick.classList.toggle('sc-answered', done);
        label(pick, names[i] + (done ? ' · ' + t('answered') : ''));
      });
      updates.forEach(update => update());
    }
    numbers.forEach((field, i) => {
      const activate = () => select(Math.floor(i / size));
      field.addEventListener('focus', activate);
      field.addEventListener('input', activate);
    });
    return sync;
  }

  // Tabs for a model that edits one row at a time. A dot marks a row with no
  // blanks left. It does not say whether the row is right.
  function rowTabs(model, title, names, rows, select, cls = '') {
    const tabs = names.length > 1 ? group(model, title, 'sc-samples ' + cls) : null;
    const picks = tabs ? names.map((name, i) => button(tabs, name, () => select(i))) : [];
    rows.forEach((fields, i) => fields.forEach((field, k) => {
      field.addEventListener('focus', () => select(i, k));
      field.addEventListener('input', () => select(i, k));
    }));
    return active => picks.forEach((pick, i) => {
      const done = rows[i][0].type === 'radio' ? rows[i].some(f => f.checked) :
        rows[i].every(f => f.value.trim() && (f.tagName !== 'SELECT' || f.value !== '-'));
      pressed(pick, i === active);
      pick.classList.toggle('sc-answered', done);
      label(pick, names[i] + (done ? ' · ' + t('answered') : ''));
    });
  }

  function superscript(n) {
    if (!n) { return n === 0 ? '⁰' : ''; }
    const size = Math.abs(n) === 1 ? '' : '⁰¹²³⁴⁵⁶⁷⁸⁹'[Math.abs(n)];
    return size + (n < 0 ? '⁻' : '⁺');
  }

  // Add whole ions to a formula. A tile carries a charge only when the prompt
  // prints it or the student has entered it. Never total the charges here,
  // because that sum tells the student whether the formula is neutral.
  function ionRatio({data, model, numbers, choices, selects}) {
    const entered = data.display === 'charges';
    const countsOnly = data.display === 'counts';
    const ions = list(data.ions).map(raw => /^[A-Z][a-z]?$/.test(raw) ? {name:raw, body:raw, sign:''} : ionParts(raw));
    const counts = entered ? numbers.slice(-2) : numbers;
    if (choices.length || selects.length || !['', 'charges', 'counts'].includes(data.display || '') ||
        !ions.length || ions.length > 12 || ions.length % 2 || counts.length !== ions.length ||
        (entered && ![4, 5].includes(numbers.length)) ||
        ions.some((ion, i) => !ion || (ion.sign && (entered || ion.sign !== (i % 2 ? '⁻' : '⁺'))) ||
          (i % 2 && (ion.body === ions[i - 1].body || !ion.sign !== !ions[i - 1].sign)))) { return; }
    const pairs = Array.from({length:ions.length / 2}, (_, i) => ions.slice(2 * i, 2 * i + 2));
    const names = pairs.map(([a, b]) => a.name + ' + ' + b.name);
    if (new Set(names).size !== names.length) { return; }
    panel(model, countsOnly ? t('Count whole ions') : t('Build a formula from ions'), countsOnly ?
      t('Add whole ions to each row. Decide how many of each you need for one neutral unit.') : entered ?
      t('Set the charge of each ion. Then add ions one at a time and check the charges yourself.') :
      t('Add ions one at a time. The formula shows the counts you set, including any that do not balance.'));
    let active = 0;
    function select(i) { if (active !== i) { active = i; sync(); } }
    const rows = pairs.map((_, i) => counts.slice(2 * i, 2 * i + 2));
    const tabs = rowTabs(model, t('Ion pairs'), names, rows, select);
    const scales = entered ? add(model, 'div', 'sc-beams') : null;
    const charges = entered ? ions.map((ion, i) =>
      signedLine(scales, () => ({field:numbers[i], title:ion.name + ' · ' + t('Charge')}))) : [];
    // A question about parentheses must leave that notation to the student.
    const formula = !countsOnly && add(model, 'div', 'sc-built');
    if (formula) { formula.setAttribute('role', 'status'); }
    const trays = [0, 1].map(side => {
      const row = add(model, 'div', 'sc-charge-row');
      const change = counter(row, '', () => rows[active][side], 1, 12);
      const tiles = add(row, 'div', 'sc-ions ' + (side ? 'sc-anion' : 'sc-cation'));
      tiles.setAttribute('aria-hidden', 'true');
      const note = add(row, 'div', 'sc-note');
      return {change, tiles, note};
    });
    function sync() {
      tabs(active);
      charges.forEach(update => update());
      const built = trays.map(({change, tiles, note}, side) => {
        const ion = pairs[active][side], field = rows[active][side];
        const n = integer(field, 1, 12);
        const name = ion.name + (entered ? superscript(integer(numbers[side], -8, 8)) : '');
        change(name);
        if (tiles.children.length !== (n || 0) || tiles.textContent !== name.repeat(n || 0)) {
          tiles.replaceChildren(...Array.from({length:n || 0}, () => make('span', '', name)));
        }
        text(note, n === null && field.value.trim() ? t('Outside the drawing range. The typed response is kept.') : '');
        if (formula) { return n === null ? ion.body + '□' : ionCount(ion, n); }
      });
      if (formula) { text(formula, built.join('')); }
    }
    return sync;
  }

  // Signed charges, with an optional count of outer electrons beside each one.
  // The electron moves in "transfer" are scratch work and never set a charge.
  function ionCharge({data, model, numbers, choices, selects}) {
    const mode = data.display || '', valence = mode === 'valence';
    const size = valence ? 2 : 1, names = distinctLabels(data, numbers.length / size);
    if (!names || !['', 'valence', 'transfer'].includes(mode) || names.length > (valence ? 8 : 4) ||
        choices.length || selects.length) { return; }
    panel(model, valence ? t('Outer electrons and charge') : t('Set each charge'), valence ?
      t('Pick an atom. Count the outer electrons of the neutral atom, then set the charge of its ion.') :
      mode ? t('Try the electron changes, then set each charge yourself. Zero and blank are different answers.') :
        t('Set each signed charge. Zero and blank are different answers.'));
    let active = 0;
    function select(i) { if (active !== i) { active = i; sync(); } }
    const rows = names.map((_, i) => numbers.slice(size * i, size * (i + 1)));
    const updates = [];
    const tabs = valence ? rowTabs(model, t('Atoms'), names, rows, select) : null;
    if (valence) {
      const row = add(model, 'div', 'sc-electron-row');
      const change = counter(row, '', () => rows[active][0], 0, 8, true);
      const marks = add(row, 'div', 'sc-electrons');
      marks.setAttribute('aria-hidden', 'true');
      const note = add(row, 'div', 'sc-note');
      updates.push(() => {
        const field = rows[active][0], n = integer(field, 0, 8);
        change(names[active] + ' · ' + t('Outer electrons'));
        if (marks.children.length !== (n || 0)) {
          marks.replaceChildren(...Array.from({length:n || 0}, () => make('span', '', 'e⁻')));
        }
        text(note, n === null && field.value.trim() ? t('Outside the drawing range. The typed response is kept.') : '');
      });
      const beam = add(model, 'div', 'sc-beams');
      updates.push(signedLine(beam, () => ({field:rows[active][1], title:names[active] + ' · ' + t('Charge')})));
    } else {
      if (mode) {
        const board = add(model, 'div', 'sc-moves');
        names.forEach(name => {
          let moved = 0;
          const row = group(board, name + ' · ' + t('Electron changes'), 'sc-move');
          add(row, 'strong', '', name);
          const less = button(row, t('Remove') + ' e⁻', () => { moved--; show(); });
          const more = button(row, t('Add') + ' e⁻', () => { moved++; show(); });
          const result = add(row, 'output', 'sc-small');
          label(less, t('Remove an electron from') + ' ' + name);
          label(more, t('Add an electron to') + ' ' + name);
          function show() {
            less.disabled = moved <= -8;
            more.disabled = moved >= 8;
            text(result, !moved ? t('No change yet') : Math.abs(moved) + ' e⁻ ' + (moved < 0 ? t('removed') : t('added')));
          }
          show();
        });
        add(model, 'div', 'sc-note', t('The electron changes are scratch work and are not submitted.'));
      }
      const beams = add(model, 'div', 'sc-beams');
      names.forEach((name, i) => updates.push(signedLine(beams, () =>
        ({field:numbers[i], title:name + ' · ' + t('Charge')}))));
    }
    function sync() {
      if (tabs) { tabs(active); }
      updates.forEach(update => update());
    }
    return sync;
  }

  // Lines come only from the pair count and dots only from the electron count,
  // so neither answer gives away the other. Bonds to H are never drawn.
  function sharedPairs({data, model, numbers, choices, selects}) {
    const measures = list(data.count), size = measures.length;
    const names = distinctLabels(data, numbers.length / size);
    const atoms = data.atoms === undefined ? (names || []).map(() => '–') : list(data.atoms);
    if (!names || !['pairs', 'electrons', 'pairs|electrons'].includes(data.count) || names.length > 6 ||
        choices.length || selects.length || atoms.length !== names.length ||
        (data.atoms !== undefined && atoms.some(a => !/^[A-Z][a-z]?(?:–[A-Z][a-z]?)?$/.test(a)))) { return; }
    panel(model, t('Shared electrons'), size > 1 ?
      t('Each line is one shared pair. Each dot is one shared electron. Set the two counts separately.') :
      measures[0] === 'pairs' ? t('Each line is one shared pair. Add one at a time.') :
        t('Each dot is one shared electron. Add one at a time.'));
    let active = 0;
    function select(i) { if (active !== i) { active = i; sync(); } }
    const tray = group(model, t('Molecules'), 'sc-bonds');
    const tiles = names.map((name, i) => {
      const pick = names.length > 1 ? button(tray, '', () => select(i), 'sc-bond-tile') :
        add(tray, 'div', 'sc-bond-tile');
      const svg = svgFrame(pick, 96, 74, 'sc-bond-art');
      const ends = atoms[i].split('–');
      const marks = draw(svg, 'g', {});
      ends.forEach((symbol, k) => {
        const cx = ends.length > 1 ? 18 + 60 * k : 48;
        draw(svg, 'circle', {cx, cy:28, r:13, class:'sc-core'});
        draw(svg, 'text', {x:cx, y:33, class:'sc-sign'}, symbol);
      });
      add(pick, 'span', '', name);
      return {pick, marks, lone:ends.length === 1, last:''};
    });
    const limits = {pairs:8, electrons:16};
    const titles = {pairs:t('Shared pairs'), electrons:t('Shared electrons')};
    const steps = measures.map((m, k) => counter(model, '', () => numbers[active * size + k], 0, limits[m], true));
    const note = add(model, 'div', 'sc-note');
    // Fixed places around one atom, so the sketch does not suggest a shape.
    const places = [[1, 0], [-1, 0], [0, -1], [0, 1], [.7, -.7], [-.7, .7], [.7, .7], [-.7, -.7]];
    function sync() {
      tiles.forEach((tile, i) => {
        const value = m => measures.includes(m) ?
          integer(numbers[i * size + measures.indexOf(m)], 0, limits[m]) || 0 : 0;
        const pairs = value('pairs'), dots = value('electrons'), key = pairs + '/' + dots;
        if (key !== tile.last) {
          tile.marks.replaceChildren();
          for (let k = 0; k < pairs; k++) {
            const [dx, dy] = places[k], y = 28 + 5 * (k - (pairs - 1) / 2);
            if (tile.lone) { line(tile.marks, 48 + 13 * dx, 28 + 13 * dy, 48 + 26 * dx, 28 + 26 * dy, 'sc-pair-line'); }
            else { line(tile.marks, 30, y, 66, y, 'sc-pair-line'); }
          }
          for (let k = 0; k < dots; k++) {
            draw(tile.marks, 'circle', {cx:48 + 5.5 * (k - (dots - 1) / 2), cy:65, r:2.2, class:'sc-warm'});
          }
          tile.last = key;
        }
        if (names.length > 1) {
          const done = numbers.slice(i * size, (i + 1) * size).every(f => f.value.trim());
          pressed(tile.pick, i === active);
          label(tile.pick, names[i] + (done ? ' · ' + t('answered') : ''));
        }
      });
      steps.forEach((step, k) => step(names[active] + ' · ' + titles[measures[k]]));
      text(note, measures.some((m, k) => {
        const field = numbers[active * size + k];
        return field.value.trim() && integer(field, 0, limits[m]) === null;
      }) ? t('Outside the drawing range. The typed response is kept.') : '');
    }
    numbers.forEach((field, i) => {
      field.addEventListener('focus', () => select(Math.floor(i / size)));
      field.addEventListener('input', () => select(Math.floor(i / size)));
    });
    return sync;
  }

  // Place both atoms of a bond on the printed scale. The student sets the gap
  // on a second scale of the same length. Never print the gap, a cutoff or a
  // partial charge. The order list repeats the student's own ranks.
  function bondGap({data, root, model, numbers, choices, selects}) {
    const bonds = list(data.bonds).map(name => ({name, ends:name.split('–')}));
    const ranked = data.display === 'rank', size = ranked ? 2 : 1;
    const values = Object.create(null);
    for (const entry of list(data.values)) {
      const match = entry.match(/^([A-Z][a-z]?) ([0-3](?:\.\d)?|4(?:\.0)?)$/);
      if (!match || match[1] in values) { return; }
      values[match[1]] = match[2];
    }
    // One field inside a native axis keeps that axis as its control.
    const view = numbers.length === 1 && root.contains(numbers[0].closest('.stem-axis'));
    if (choices.length || selects.length || !['', 'rank'].includes(data.display || '') || !bonds.length ||
        bonds.length > 8 || new Set(bonds.map(b => b.name)).size !== bonds.length || (view && ranked) ||
        (!view && numbers.length !== bonds.length * size) ||
        bonds.some(({ends}) => ends.length !== 2 || ends.some(e => !(e in values)))) { return; }
    panel(model, t('Electronegativity scale'), view ?
      t('Both atoms sit at their printed values. Read the distance between them and set your answer below.') :
      ranked ? t('Pick a bond and compare its two atoms. Set the difference on the lower scale, then give the bond a rank.') :
        t('Pick a bond and compare its two atoms. Set the difference on the lower scale.'));
    let active = 0;
    function select(i) { if (active !== i) { active = i; sync(); } }
    const rows = bonds.map((_, i) => view ? [] : numbers.slice(i * size, (i + 1) * size));
    const tabs = view && bonds.length > 1 ? group(model, t('Bonds'), 'sc-samples') : null;
    const picks = tabs ? bonds.map((b, i) => button(tabs, b.name, () => select(i))) : [];
    const mark = view ? null : rowTabs(model, t('Bonds'), bonds.map(b => b.name), rows, select);
    const x = v => 28 + 71 * v;
    const item = add(model, 'div', 'sc-beam sc-gap');
    const name = add(item, 'strong');
    item.setAttribute('role', 'group');
    const board = svgFrame(item, 340, view ? 112 : 92, 'sc-apparatus sc-gap-art');
    function ruler(svg, y, numbersAt) {
      line(svg, x(0), y, x(4), y);
      for (let k = 0; k <= 40; k++) { line(svg, x(k / 10), y, x(k / 10), y + (k % 10 ? k % 5 ? 4 : 7 : 11)); }
      if (numbersAt) { for (let k = 0; k <= 4; k++) { word(svg, x(k), numbersAt, k); } }
    }
    ruler(board, 46, view ? 106 : 0);
    // One atom above the scale and one below, so equal values stay readable.
    const atoms = [0, 1].map(side => {
      const g = draw(board, 'g', {});
      draw(g, 'path', {d:side ? 'M0 47L-6 60H6Z' : 'M0 45L-6 32H6Z', class:side ? 'sc-warm' : 'sc-cool'});
      const caption = draw(g, 'text', {y:side ? 79 : 25, 'text-anchor':'middle', class:'sc-tick-text'});
      return {g, caption};
    });
    let gap = null, rank = null, order = null;
    if (!view) {
      const surface = add(item, 'div', 'sc-surface sc-ruler');
      const svg = svgFrame(surface, 340, 58, 'sc-apparatus sc-gap-art');
      ruler(svg, 20, 47);
      const span = bar(svg, x(0), 16, 0, 8, 'sc-warm', 2);
      const thumb = draw(svg, 'circle', {cy:20, r:9, class:'sc-thumb'});
      const config = () => ({field:rows[active][0], digits:1, step:.1, lo:0, hi:4, unit:'',
        title:bonds[active].name + ' · ' + t('Difference'), map:point => (point.x - 28) / 71});
      const tools = add(item, 'div', 'sc-tools sc-beam-edit');
      const adjust = adjustments(tools, config);
      const zero = button(tools.querySelector('.sc-fine'), '0', () => enter(rows[active][0], '0.0'));
      tools.querySelector('.sc-clear').before(zero);
      const note = add(item, 'div', 'sc-note');
      gap = instrument(surface, svg, config, (c, v, display, outside) => {
        const hidden = v === null || outside;
        thumb.setAttribute('visibility', hidden ? 'hidden' : 'visible');
        span.setAttribute('width', hidden ? 0 : 71 * v);
        if (v !== null) { thumb.setAttribute('cx', x(v)); }
        adjust(c, v, display);
        label(zero, t('Set to zero') + ' · ' + c.title);
        zero.disabled = locked(c.field) || v === 0;
        text(note, outside ? t('Outside the drawing range. The typed response is kept.') : '');
      });
      if (ranked) {
        rank = counter(model, '', () => rows[active][1], 1, 9);
        order = add(model, 'ol', 'sc-order');
        label(order, t('Your order'));
      }
    }
    let last = null;
    function sync() {
      const bond = bonds[active];
      picks.forEach((pick, i) => pressed(pick, i === active));
      if (mark) { mark(active); }
      text(name, bond.name);
      atoms.forEach(({g, caption}, side) => {
        const symbol = bond.ends[side];
        g.setAttribute('transform', 'translate(' + x(+values[symbol]) + ' 0)');
        text(caption, symbol + ' ' + values[symbol]);
      });
      label(item, bond.name + ' · ' + bond.ends.map(e => e + ' ' + values[e]).join(' · '));
      if (gap) { gap(); }
      if (!rank) { return; }
      rank(bond.name + ' · ' + t('Rank'));
      const given = rows.map(fields => integer(fields[1], 1, 9)), key = given.join();
      if (key === last) { return; }
      last = key;
      order.replaceChildren(...[...new Set(given)].filter(n => n !== null).sort((a, b) => a - b).map(n => {
        const li = make('li');
        add(li, 'strong', '', n);
        bonds.forEach((b, i) => { if (given[i] === n) { add(li, 'span', '', b.name); } });
        return li;
      }));
      order.hidden = !order.children.length;
    }
    return sync;
  }

  // The same number line can edit different fields, including a signed charge.
  // Get the current field on every event so changing rows cancels a pending drag.
  function atomScale(parent, config, marks, filled = false) {
    const item = add(parent, 'div', 'sc-beam sc-atom-scale');
    const title = add(item, 'strong');
    const surface = add(item, 'div', 'sc-surface sc-ruler');
    const svg = svgFrame(surface, 340, 68, 'sc-apparatus');
    const fill = filled && bar(svg, 28, 16, 0, 16, 'sc-fill', 3);
    const ticks = draw(svg, 'g', {});
    const thumb = draw(svg, 'circle', {cy:32, r:9, class:'sc-thumb'});
    const tools = add(item, 'div', 'sc-tools sc-beam-edit');
    function range() {
      const c = config();
      return {unit:'', digits:0, start:0, ...c, step:10 ** -(c.digits || 0),
        map:p => c.lo + (p.x - 28) * (c.hi - c.lo) / 284};
    }
    const adjust = adjustments(tools, range);
    const zero = button(tools.querySelector('.sc-fine'), '0', () => {
      const c = range();
      enter(c.field, (0).toFixed(c.digits));
    });
    tools.querySelector('.sc-clear').before(zero);
    const note = add(item, 'div', 'sc-note');
    let previous = '';
    return instrument(surface, svg, range, (c, v, display, outside) => {
      const x = n => 28 + 284 * (n - c.lo) / (c.hi - c.lo);
      const key = [c.lo, c.hi].join();
      if (key !== previous) {
        ticks.replaceChildren();
        line(ticks, x(c.lo), 32, x(c.hi), 32);
        const intervals = c.lo < 0 ? 16 : 20;
        for (let k = 0; k <= intervals; k++) {
          const n = c.lo + k / intervals * (c.hi - c.lo);
          line(ticks, x(n), 32, x(n), k % (intervals / 4) ? 37 : 43);
          if (k % (intervals / 2) === 0) { word(ticks, x(n), 60, String(n).replace(/^-/, '−')); }
        }
        if (marks) { marks(ticks, x); }
        previous = key;
      }
      text(title, c.title);
      if (fill) { fill.setAttribute('width', v === null || outside ? 0 : x(v) - x(c.lo)); }
      thumb.setAttribute('visibility', v === null || outside ? 'hidden' : 'visible');
      if (v !== null) { thumb.setAttribute('cx', x(v)); }
      adjust(c, v, display.trim().replace(/^-/, '−'));
      zero.hidden = c.lo > 0;
      zero.disabled = locked(c.field) || v === 0 || zero.hidden;
      label(zero, t('Set to zero') + ' · ' + c.title);
      text(note, outside ? t('Outside the drawing range. The typed response is kept.') : '');
    });
  }

  // A counting board keeps each particle count independent, even in neutral atoms.
  function particleCounts({data, model, numbers, choices, selects}) {
    const types = list(data.count);
    const names = distinctLabels(data, numbers.length / types.length);
    const titles = {protons:t('Protons'), neutrons:t('Neutrons'), electrons:t('Electrons'), difference:t('Difference')};
    if (!names || !names.length || names.length > 4 || choices.length || selects.length || data.display ||
        !['protons|neutrons|electrons', 'neutrons|electrons', 'protons|neutrons', 'difference'].includes(data.count)) { return; }
    const single = data.count === 'difference', limit = single ? 20 : 200;
    const badge = panel(model, single ? t('Compare the counts') : t('Count the particles'), single ?
      t('Show how much the count changes. Each dot represents one unit of difference.') :
      t('Choose a particle and move the marker. Each full row has 20 dots in two groups of ten.'));
    const rows = names.map((_, i) => numbers.slice(i * types.length, (i + 1) * types.length));
    let active = 0, part = 0;
    const tabs = rowTabs(model, t('Samples'), names, rows, (i, k = part) => { active = i; part = k; sync(); });
    const tray = !single && group(model, t('Particle counts'), 'sc-tallies');
    const buttons = single ? [] : types.map((type, k) => {
      const pick = button(tray, '', () => { part = k; sync(); }, 'sc-tally');
      add(pick, 'span', '', titles[type]);
      const amount = add(pick, 'strong');
      return () => {
        const f = rows[active][k];
        text(amount, integer(f, 0, limit) ?? (f.value.trim() ? '?' : '—'));
        pressed(pick, part === k);
        label(pick, names[active] + ' · ' + titles[type] + ' · ' + (f.value.trim() || t('Unset')));
      };
    });
    const board = svgFrame(model, 320, single ? 68 : 114, 'sc-count-board');
    const dots = Array.from({length:limit}, (_, i) => draw(board, 'circle', {
      cx:single ? 25 + i % 10 * 30 : 12 + i % 20 * 15 + (i % 20 >= 10 ? 11 : 0),
      cy:single ? 19 + Math.floor(i / 10) * 30 : 8 + Math.floor(i / 20) * 11, r:single ? 9 : 3.9
    }));
    const scale = atomScale(model, () => ({field:rows[active][part], title:titles[types[part]], lo:0, hi:limit}));
    let last = -1;
    function sync() {
      text(badge, names[active]);
      tabs(active);
      buttons.forEach(update => update());
      scale();
      const value = integer(rows[active][part], 0, limit) ?? 0;
      board.dataset.particle = types[part];
      if (value !== last) {
        dots.forEach((dot, k) => dot.classList.toggle('sc-counted', k < value));
        last = value;
      }
    }
    return sync;
  }

  // Read matching labels after shuffling. Never guess the element, family
  // or letter from the row index, an atomic number or another answer.
  function atomMatches(root, selects, names, optionLength = 64) {
    const options = [...root.querySelectorAll('.matchans > li')].map(item => {
      const copy = item.cloneNode(true);
      copy.querySelector('.matchletter')?.remove();
      return copy.textContent.trim();
    });
    const fields = names.map(name => selects.find(s => optionLabel(s) === name));
    if (fields.length !== selects.length || options.length < 2 || options.length > 12 ||
        new Set(selects.map(f => f.name.split('-')[0])).size !== 1 ||
        new Set(options).size !== options.length || options.some(s => !s || s.length > optionLength) ||
        fields.some(f => !f || f.options.length !== options.length + 1 ||
          [...f.options].some((opt, j) => opt.value !== (j === 0 ? '-' : String(j - 1))))) { return null; }
    return {fields, options};
  }

  function atomOptions(parent, matches, active, observations) {
    const holder = group(parent, '', 'sc-atom-options');
    const buttons = matches.options.map((name, i) => {
      const b = button(holder, name, () => {
        const f = matches.fields[active()];
        if (!locked(f)) { choose(f, f.value === String(i) ? '-' : String(i)); }
      });
      // Each category lists the student's own assignments. Keep the category
      // buttons and the original fields in a stable focus order as items move.
      const members = observations && add(b, 'span', 'sc-sorted-names');
      return {b, members};
    });
    return name => {
      label(holder, name);
      const f = matches.fields[active()];
      buttons.forEach(({b, members}, i) => {
        b.disabled = locked(f);
        let caption = name + ' · ' + matches.options[i];
        if (members) {
          const assigned = observations.filter((s, j) => matches.fields[j].value === String(i));
          text(members, assigned.join('\n') || '—');
          if (assigned.length) { caption += ' · ' + assigned.join(', '); }
        }
        label(b, caption);
        pressed(b, f.value === String(i));
      });
    };
  }

  function isotopeSymbol({data, model, root, numbers, choices, selects}) {
    const partial = data.display === 'match-atomic', size = partial ? 2 : 3;
    const names = distinctLabels(data, numbers.length / size);
    if (!names || !names.length || names.length > 4 || choices.length ||
        !['', 'match', 'match-atomic'].includes(data.display || '')) { return; }
    const matches = data.display ? atomMatches(root, selects, names) : null;
    const symbol = /^[A-Z][a-z]?$/;
    if (data.display ? !matches || matches.options.some(o =>
      !(partial ? /^[₁-₉][₀-₉]{0,2}[A-Z][a-z]?$/ : symbol).test(o)) :
      selects.length || !names.every(s => symbol.test(s))) { return; }
    panel(model, t('Build the isotope symbol'), matches ?
      t('Pick an element for each row. Tap a position on the symbol and set its value below.') :
      t('Tap a position on the symbol and set its value below. Enter zero for a neutral charge.'));
    const rows = names.map((_, i) => numbers.slice(i * size, (i + 1) * size));
    let active = 0, part = 0;
    const fields = matches ? rows.map((row, i) => row.concat(matches.fields[i])) : rows;
    const tabs = rowTabs(model, t('Particles'), names, fields, (i, k) => {
      active = i;
      if (k < size) { part = k; }
      sync();
    });
    const diagram = group(model, t('Isotope notation'), 'sc-nuclide');
    const center = add(diagram, 'strong', 'sc-symbol');
    const lower = partial ? add(diagram, 'span', 'sc-atomic') : null;
    const positions = [
      {name:t('Mass number'), cls:'sc-mass', lo:0, hi:300},
      ...(partial ? [] : [{name:t('Atomic number'), cls:'sc-atomic', lo:0, hi:120}]),
      {name:t('Charge'), cls:'sc-charge', lo:-8, hi:8}
    ];
    const picks = positions.map(({name, cls, lo, hi}, k) => {
      const b = button(diagram, '', () => { part = k; sync(); }, cls);
      return () => {
        const f = rows[active][k], n = integer(f, lo, hi);
        text(b, n === null ? (f.value.trim() ? '?' : '□') :
          lo < 0 && n ? (Math.abs(n) === 1 ? '' : Math.abs(n)) + (n < 0 ? '−' : '+') : n);
        pressed(b, part === k);
        label(b, names[active] + ' · ' + name + ' · ' + (f.value.trim() || t('Unset')));
      };
    });
    const options = matches && atomOptions(model, matches, () => active);
    const scale = atomScale(model, () => {
      const p = positions[part];
      return {field:rows[active][part], lo:p.lo, hi:p.hi, title:names[active] + ' · ' + p.name};
    });
    function sync() {
      tabs(active);
      if (matches) {
        const picked = matches.options[matches.fields[active].value] || '';
        text(center, picked.replace(/^[₀-₉]+/, '') || '□');
        if (lower) { text(lower, picked.replace(/[A-Za-z]/g, '').normalize('NFKC') || '□'); }
        options(names[active] + ' · ' + t('Element'));
      } else { text(center, names[active]); }
      picks.forEach(update => update());
      scale();
    }
    return sync;
  }

  // Keep the printed distribution and the student's estimate separate.
  // In the inverse problem both percentages are independently editable.
  function isotopeMass({data, root, model, numbers, choices, selects}) {
    const mode = data.display || '', split = mode === 'shares', compare = mode === 'compare';
    const masses = list(data.masses), shares = list(data.shares);
    const names = distinctLabels(data, masses.length);
    const digits = Number(data.precision), decimal = /^\d+(?:\.\d+)?$/;
    const axes = [...root.querySelectorAll('.stem-axis')];
    if (choices.length || selects.length || !['', 'shares', 'compare'].includes(mode) ||
        !names || names.length < 2 || names.length > (mode ? 2 : 4) ||
        numbers.length !== (mode ? 2 : 1) || !/^[0-4]$/.test(data.precision) ||
        masses.some((m, i) => !decimal.test(m) || m.length > 12 || +m <= 0 || +m > 400 ||
          (i && +m <= +masses[i - 1])) ||
        (split ? shares.length || !decimal.test(data.mean) || data.mean.length > 12 ||
          +data.mean < +masses[0] || +data.mean > +masses[1] :
          data.mean !== undefined || shares.length !== names.length ||
          shares.some(s => !decimal.test(s) || s.length > 10 || +s > 100) ||
          (!compare && Math.abs(shares.reduce((a, s) => a + +s, 0) - 100) > 0.00001))) { return; }
    if (axes.length) {
      const axis = axes[0].dataset;
      if (!split || axes.length !== 1 || !axes[0].contains(numbers[0]) || axes[0].contains(numbers[1]) ||
          +axis.min !== 0 || +axis.max !== 100 || axis.precision !== data.precision ||
          Math.abs(+axis.step - 10 ** -digits) > 1e-10 || !Number.isFinite(+axis.step)) { return; }
    }
    panel(model, split ? t('Set the isotope shares') : t('Locate the average mass'), split ?
      t('Use the two masses and the given mean. Set each percentage separately.') :
      compare ? t('The bars show the share given for each sample. Place the two means independently.') :
        t('Compare the shares. The orange marks show the isotope masses. Set the average on the scale.'));
    const chart = add(model, 'div', 'sc-isotopes');
    if (split) { add(chart, 'strong', 'sc-given-mean', t('Given mean') + ' · ' + data.mean + ' u'); }
    names.forEach((name, i) => {
      const row = add(chart, 'div', 'sc-isotope');
      add(row, 'strong', '', compare ? name + ' · ' + (i ? t('heavier') : t('lighter')) : name);
      add(row, 'span', '', masses[i] + ' u');
      if (!split) {
        add(row, 'span', '', shares[i] + '%');
        const track = add(row, 'span', 'sc-share');
        track.setAttribute('aria-hidden', 'true');
        add(track, 'span').style.width = shares[i] + '%';
      }
    });
    const most = +masses[masses.length - 1], least = +masses[0];
    const pad = Math.max(1, Math.ceil((most - least) / 3));
    const lo = Math.max(0, Math.floor(least) - pad), hi = Math.ceil(most) + pad;
    const marks = (ticks, x) => masses.forEach(m => {
      line(ticks, x(+m), 10, x(+m), 29, 'sc-isotope-tick');
      draw(ticks, 'circle', {cx:x(+m), cy:10, r:4, class:'sc-warm'});
    });
    const updates = numbers.map((field, i) => atomScale(model, () => ({
      field, digits, lo:split ? 0 : lo, hi:split ? 100 : hi, start:split ? 0 : lo, unit:split ? '%' : 'u',
      title:split ? names[i] + ' · ' + t('Share') :
        (compare ? names[i] + ' · ' : '') + t('Average mass')
    }), split ? null : marks));
    return () => updates.forEach(update => update());
  }

  // Trace only the printed piece of the table. Guide marks are reversible,
  // local to the view and never select a matching answer.
  function periodGrid({data, model, numbers, choices, selects}) {
    const groups = list(data.groups), periods = list(data.periods), symbols = list(data.symbols);
    const ordered = (values, max) => values.length >= 2 && values.length <= 4 &&
      values.every((v, i) => /^[1-9]\d?$/.test(v) && +v <= max && (!i || +v > +values[i - 1]));
    if (numbers.length || choices.length || !selects.length || !ordered(groups, 18) || !ordered(periods, 7) ||
        symbols.length !== groups.length * periods.length || new Set(symbols).size !== symbols.length ||
        symbols.some(s => !/^[A-Z][a-z]?$/.test(s))) { return; }
    panel(model, t('Trace a period and group'),
      t('Tap an element to highlight its row and column. The highlight is scratch work. Match your answers below.'));
    const table = add(model, 'table', 'sc-period-grid');
    add(table, 'caption', '', t('Periods down the side, groups across the top'));
    const header = add(add(table, 'thead'), 'tr');
    add(header, 'td');
    const columns = groups.map(g => {
      const th = add(header, 'th', '', g);
      th.scope = 'col';
      return th;
    });
    const body = add(table, 'tbody');
    let active = -1;
    const updates = [];
    periods.forEach((period, p) => {
      const row = add(body, 'tr'), heading = add(row, 'th', '', period);
      heading.scope = 'row';
      groups.forEach((g, k) => {
        const i = p * groups.length + k;
        const pick = button(add(row, 'td'), symbols[i], () => {
          active = active === i ? -1 : i;
          sync();
        });
        label(pick, symbols[i] + ' · ' + t('Period') + ' ' + period + ' · ' + t('Group') + ' ' + g);
        updates.push(() => {
          pressed(pick, i === active);
          pick.classList.toggle('sc-guide', active >= 0 &&
            (Math.floor(active / groups.length) === p || active % groups.length === k));
        });
      });
    });
    function sync() {
      columns.forEach((th, i) => th.classList.toggle('sc-guide', active >= 0 && active % groups.length === i));
      [...body.rows].forEach((row, i) => row.cells[0].classList.toggle('sc-guide', Math.floor(active / groups.length) === i));
      updates.forEach(update => update());
    }
    return sync;
  }

  // For supplied groups, order the elements by their printed column. When
  // group numbers are graded, every marker instead follows the student's field.
  function periodicTable(context) {
    const {data, root, model, numbers, choices, selects} = context;
    if (data.display === 'locate') { return periodGrid(context); }
    const place = data.display === 'place', groups = list(data.groups);
    const names = distinctLabels(data, place ? numbers.length : selects.length);
    if (!names || !names.length || names.length > 6 || names.some(s => !/^[A-Z][a-z]?$/.test(s)) ||
        choices.length || !['', 'place'].includes(data.display || '') ||
        (place ? data.groups !== undefined || selects.length : numbers.length || groups.length !== names.length ||
          groups.some(n => !/^([1-9]|1[0-8])$/.test(n)))) { return; }
    const matches = place ? null : atomMatches(root, selects, names);
    if (!place && !matches) { return; }
    const fields = place ? numbers : matches.fields;
    panel(model, place ? t('Place the elements') : t('Compare periodic groups'), place ?
      t('Choose an element, then choose its group from 1 to 18. Tap the same group again to clear it.') :
      t('The elements are arranged by group. Choose an element and assign its category. Tap again to clear.'));
    let active = 0;
    const rack = group(model, t('Elements'), 'sc-elements');
    const order = names.map((_, i) => i);
    if (!place) { order.sort((a, b) => +groups[a] - +groups[b]); }
    const tiles = order.map(i => {
      const pick = button(rack, '', () => { active = i; sync(); }, 'sc-element');
      const column = add(pick, 'span');
      add(pick, 'strong', '', names[i]);
      const tag = place ? null : add(pick, 'span', 'sc-category');
      const select = () => { if (active !== i) { active = i; sync(); } };
      fields[i].addEventListener('focus', select);
      fields[i].addEventListener('input', select);
      return () => {
        const f = fields[i], n = place ? integer(f, 1, 18) : groups[i];
        text(column, t('Group') + ' ' + (n ?? (f.value.trim() ? '?' : '—')));
        if (tag) { text(tag, matches.options[f.value] || '—'); }
        label(pick, names[i] + ' · ' + column.textContent + (tag ? ' · ' + tag.textContent : ''));
        pressed(pick, active === i);
      };
    });
    const title = add(model, 'strong', 'sc-group-title');
    const options = matches && atomOptions(model, matches, () => active);
    const grid = place && group(model, t('Choose a group'), 'sc-group-grid');
    const picks = place && Array.from({length:18}, (_, i) => button(grid, String(i + 1), () => {
      const f = fields[active];
      enter(f, integer(f, 1, 18) === i + 1 ? null : i + 1);
    }));
    const note = add(model, 'div', 'sc-note');
    function sync() {
      tiles.forEach(update => update());
      text(title, names[active] + ' · ' + (place ? t('Group') : t('Category')));
      if (options) { options(names[active]); return; }
      const f = fields[active], value = integer(f, 1, 18);
      picks.forEach((pick, i) => {
        pick.disabled = locked(f);
        pressed(pick, value === i + 1);
        label(pick, names[active] + ' · ' + t('Group') + ' ' + (i + 1));
      });
      text(note, value === null && f.value.trim() ? t('Outside the drawing range. The typed response is kept.') : '');
    }
    return sync;
  }

  // Keep each column independent. A total is an inventory of atoms across
  // several units, so displaying it as the subscript of one molecule misleads.
  function formulaBuilder({data, model, numbers, choices, selects}) {
    const mode = data.display, binary = mode === 'binary', compare = mode === 'compare';
    const scaled = compare || mode === 'units';
    const elements = list(data.elements);
    const names = binary ? distinctLabels(data, elements.length / 2) : null;
    const columns = compare ? 3 : scaled ? 2 : 1;
    if (choices.length || selects.length || !['compare', 'units', 'inventory', 'binary'].includes(mode) ||
        !elements.length || numbers.length !== columns * elements.length ||
        elements.some(e => !/^[A-Z][a-z]?$/.test(e)) ||
        (scaled ? !/^(?:[2-9]|[1-9]\d)$/.test(data.copies) : data.copies !== undefined) ||
        (binary ? !names || names.length > 6 || elements.some((s, i) => i % 2 && s === elements[i - 1]) :
          elements.length > 6 || data.labels !== undefined || new Set(elements).size !== elements.length)) { return; }
    const titles = binary ? names : compare ? [t('Molecular'), t('Empirical'), data.copies + ' ' + t('molecules')] :
      scaled ? [t('One unit'), data.copies + ' ' + t('units')] : [t('Atoms')];
    const rows = titles.map((_, i) => binary ? numbers.slice(i * 2, i * 2 + 2) :
      elements.map((_, k) => numbers[k * columns + i]));
    const badge = panel(model, binary ? t('Build molecular formulas') : compare ? t('Compare formulas and counts') :
      t('Count atoms'), binary ? t('Choose a name. Set each subscript, including 1 for an unwritten subscript.') :
      compare ? t('Set each formula and the totals separately. Enter 1 for an unwritten subscript.') :
      scaled ? t('Set each count for one unit and for the whole sample independently.') :
      t('Use one counter for each element. The dots show only the counts you enter.'));
    let active = 0;
    const tabs = rowTabs(model, t('Edit counts'), titles, rows, i => { active = i; sync(); });
    const symbol = k => elements[binary ? 2 * active + k : k];
    const preview = add(model, 'div', 'sc-constructed');
    preview.setAttribute('role', 'status');
    const counters = rows[0].map((_, k) => {
      const wrap = add(model, 'div', 'sc-formula-row');
      const update = counter(wrap, '', () => rows[active][k], 0, 200);
      const dots = add(wrap, 'div', 'sc-inventory');
      dots.setAttribute('aria-hidden', 'true');
      return n => {
        update(symbol(k));
        if (dots.childElementCount !== (n || 0)) {
          dots.replaceChildren(...Array.from({length:n || 0}, () => make('span')));
        }
      };
    });
    const note = add(model, 'div', 'sc-note');
    function sync() {
      tabs(active);
      const formula = binary || (compare && active < 2);
      const counts = rows[active].map(f => integer(f, 0, 200));
      const invalid = k => counts[k] === null && rows[active][k].value.trim();
      text(badge, formula ? t('Formula') : t('Atom totals'));
      const terms = counts.map((n, k) => {
        counters[k](n);
        const mark = n === null ? (invalid(k) ? '?' : '□') : n;
        return symbol(k) + (formula ? n === null ? mark : n === 1 ? '' : subscript(n) : ' × ' + mark);
      });
      text(preview, terms.join(formula ? '' : ' · '));
      text(note, counts.some((_, k) => invalid(k)) ? t('Outside the drawing range. The typed response is kept.') : '');
    }
    return sync;
  }

  // The printed choices supply the symbols. Neither a proton count nor a
  // charge identifies an element on the student's behalf.
  function ionSymbol({model, numbers, choices, selects}) {
    const symbols = choices.map(optionLabel);
    if (numbers.length !== 1 || selects.length || choices.length < 2 || choices.length > 6 ||
        choices.some(f => f.type !== 'radio' || f.name !== choices[0].name) ||
        new Set(symbols).size !== symbols.length || symbols.some(s => !/^[A-Z][a-z]?$/.test(s))) { return; }
    panel(model, t('Build an ion symbol'), t('Choose an element and set its signed charge. You can edit either part first.'));
    const preview = add(model, 'div', 'sc-constructed sc-ion-symbol');
    preview.setAttribute('role', 'status');
    const holder = group(model, t('Element'), 'sc-atom-options');
    const picks = choices.map((f, i) => button(holder, symbols[i], () => {
      if (!locked(f) && !f.checked) { f.click(); }
    }));
    const field = numbers[0];
    const charge = signedLine(model, () => ({field, title:t('Charge')}));
    return () => {
      charge();
      const name = symbols[choices.findIndex(f => f.checked)] || '□';
      const n = integer(field, -8, 8);
      text(preview, name + (n === null ? field.value.trim() ? '?' : '□' : superscript(n)));
      picks.forEach((pick, i) => {
        pick.disabled = locked(choices[i]);
        pressed(pick, choices[i].checked);
      });
    };
  }

  // A matching question can shuffle both the row order and the key letters.
  // Keep the original selectors in charge of every placement.
  function formulaSort({data, model, root, numbers, choices, selects}) {
    const mode = data.display, diagrams = mode === 'models', compare = mode === 'reduce';
    const names = diagrams ? distinctLabels(data, numbers.length) : selects.map(optionLabel);
    const shapes = list(data.models);
    const formula = s => valid(s) && /^(?:[A-Z][a-z]?[₀-₉]*)+$/.test(s);
    if (choices.length || !names || names.length < 2 || names.length > 8 ||
        !['types', 'reduce', 'models'].includes(mode) || new Set(names).size !== names.length ||
        (diagrams ? shapes.length !== 3 || new Set(shapes).size !== 3 :
          numbers.length || data.models !== undefined || data.labels !== undefined || !names.every(formula))) { return; }
    const matches = atomMatches(root, selects, names);
    if (!matches || (diagrams ? matches.options.length !== 3 || shapes.some(s => !matches.options.includes(s)) :
      compare ? !matches.options.every(formula) : matches.options.length !== 2)) { return; }
    const badge = panel(model, diagrams ? t('Match the particle models') :
      compare ? t('Compare formula ratios') : t('Sort the formulas'), diagrams ?
      t('Choose a label and its model. Set the atom count separately. Tap the same model to clear it.') :
      compare ? t('Pick a molecular formula, then try an empirical formula alongside it. Tap the same choice to clear it.') :
      t('Choose a formula and place it in a group. Choose the other group to move it or the same group to remove it.'));
    let active = 0;
    const rows = matches.fields.map((f, k) => diagrams ? [f, numbers[k]] : [f]);
    const tabs = rowTabs(model, t('Formulas'), names, rows, i => { active = i; sync(); });
    const preview = compare && add(model, 'div', 'sc-compare-formulas');
    const labels = compare && [t('Molecular'), t('Empirical')].map(title => {
      const half = add(preview, 'div');
      add(half, 'span', '', title);
      return add(half, 'strong');
    });
    const update = atomOptions(model, matches, () => active);
    const options = model.querySelector('.sc-atom-options');
    const bins = [];
    if (diagrams) {
      options.classList.add('sc-model-options');
      [...options.children].forEach((pick, k) => {
        const shape = shapes.indexOf(matches.options[k]);
        const svg = svgFrame(pick, 72, 32, 'sc-pictogram');
        if (shape === 1) { line(svg, 26, 16, 46, 16, 'sc-link'); }
        const centers = [[36], [26, 46], [14, 58]][shape];
        centers.forEach(cx => draw(svg, 'circle', {cx, cy:16, r:9}));
      });
    } else if (!compare) {
      options.classList.add('sc-sort-bins');
      for (const pick of options.children) { bins.push(add(pick, 'span')); }
    }
    const count = diagrams && counter(model, t('Atoms'), () => numbers[active], 0, 200);
    function sync() {
      tabs(active);
      text(badge, names[active]);
      update(names[active]);
      if (count) { count(); }
      if (compare) {
        text(labels[0], names[active]);
        text(labels[1], matches.options[matches.fields[active].value] || '□');
      }
      bins.forEach((bin, k) => {
        const contents = names.filter((_, i) => matches.fields[i].value === String(k)).join(' · ');
        text(bin, contents || '—');
        label(bin.parentElement, names[active] + ' · ' + matches.options[k] + ' · ' + (contents || t('Empty')));
      });
    }
    return sync;
  }

  // Split the visible options, never the answer key. Both halves vary, and
  // every possible pair must identify exactly one existing radio button.
  function nameBuilder({data, model, numbers, choices, selects}) {
    const modes = {
      'prefix': [/^([a-z]+) ([a-z]+)$/i, ' ', t('First element'), t('Second element')],
      'hydrate-name': [/^(.+) ([a-z]+hydrate)$/i, ' ', t('Salt name'), t('Hydrate ending')],
      'hydrate-formula': [/^([A-Z][A-Za-z₀-₉()]*)·([1-9]\d?H₂O)$/, '·', t('Salt formula'), t('Water of hydration')],
      'acid-formula': [/^(H[₂-₉]?)([A-Z][a-z]?O[₂-₉]?\(aq\))$/, '', t('Hydrogen'), t('Oxygen group')]
    };
    if (!Object.hasOwn(modes, data.display) || numbers.length || selects.length ||
        !choices.length || choices.some(f => f.type !== 'radio')) { return; }
    const [pattern, join, left, right] = modes[data.display];
    const groups = [...new Set(choices.map(f => f.name))].map(name => choices.filter(f => f.name === name));
    const names = distinctLabels(data, groups.length);
    if (!names || names.length > 6) { return; }
    const rows = [];
    for (const fields of groups) {
      const labels = fields.map(optionLabel);
      const pairs = labels.map(s => valid(s) && s.match(pattern));
      if (fields.length !== 4 || new Set(labels).size !== 4 || pairs.some(p => !p)) { return; }
      const sides = [1, 2].map(k => [...new Set(pairs.map(p => p[k]))]);
      if (sides.some(list => list.length !== 2)) { return; }
      rows.push({fields, labels, sides, draft:['', '']});
    }
    const words = join === ' ';
    panel(model, words ? t('Assemble the name') : t('Assemble the formula'),
      t('Choose both pieces to record your answer. One piece alone is scratch work. Change either piece to revise.'));
    let active = 0;
    const tabs = rowTabs(model, t('Compounds'), names, groups, i => { active = i; sync(); });
    const prompt = add(model, 'strong', 'sc-group-title');
    const result = add(model, 'div', 'sc-constructed' + (words ? ' sc-name' : ''));
    result.setAttribute('role', 'status');
    function pick(k, index) {
      const row = rows[active];
      if (row.fields.some(locked)) { return; }
      const next = row.sides[k][index];
      const draft = row.draft;
      draft[k] = draft[k] === next && !draft[1 - k] ? '' : next;
      if (draft.every(Boolean)) {
        const f = row.fields[row.labels.indexOf(draft.join(join))];
        if (!f.checked) { f.click(); }
      }
      sync();
    }
    const buttons = [left, right].map((title, k) => {
      add(model, 'div', 'sc-part-title', title);
      const pair = group(model, title, 'sc-pieces');
      return [0, 1].map(i => button(pair, '', () => pick(k, i)));
    });
    function sync() {
      tabs(active);
      text(prompt, names[active]);
      const row = rows[active];
      const selected = row.fields.findIndex(f => f.checked);
      const disabled = row.fields.some(locked);
      if (selected >= 0) { row.draft = row.labels[selected].match(pattern).slice(1); }
      else if (disabled || row.draft.every(Boolean)) { row.draft = ['', '']; }
      text(result, row.draft.map(s => s || '□').join(join));
      buttons.forEach((pair, k) => pair.forEach((b, i) => {
        text(b, row.sides[k][i]);
        pressed(b, row.draft[k] === row.sides[k][i]);
        b.disabled = disabled;
      }));
    }
    return sync;
  }

  // A card follows its printed sample through independent shuffles. Each
  // column uses the letters in its own list, even when option text repeats.
  function sampleSort({data, model, root, numbers, choices, selects}) {
    const names = list(data.samples), notes = list(data.observations), titles = list(data.labels);
    const paired = data.display === 'paired';
    const evidenceSort = data.display === 'evidence';
    const blocks = [...root.querySelectorAll(':scope > div.stem-work')];
    if (numbers.length || choices.length || !['sort', 'paired', 'evidence'].includes(data.display) ||
        names.length < 2 || names.length > 8 || new Set(names).size !== names.length || !names.every(valid) ||
        !titles.length || titles.length > 2 || !distinctLabels(data, titles.length) ||
        (data.observations !== undefined && (notes.length !== names.length || notes.some(s => !s || s.length > 200))) ||
        blocks.length !== (paired ? 1 : titles.length) || selects.length !== names.length * blocks.length) { return; }
    const matches = blocks.map((block, k) => atomMatches(block, selects.filter(s => block.contains(s)), names,
      evidenceSort && k === 1 ? 200 : 64));
    if (matches.some(m => !m) || (evidenceSort && matches[0].options.length !== 2) ||
        new Set(matches.map(m => m.fields[0].name.split('-')[0])).size !== matches.length) { return; }
    const pieces = list(data.pieces);
    let pairs = list(data.pairs);
    if (paired) {
      if (titles.length !== 2 || pieces.length !== 4 || !pieces.every(valid) ||
          pieces[0] === pieces[1] || pieces[2] === pieces[3]) { return; }
      if (data.pairs === undefined) {
        pairs = pieces.slice(0, 2).flatMap(a => pieces.slice(2).map(b => a + ' · ' + b));
      }
      if (pairs.length !== 4 || new Set(pairs).size !== 4 || matches[0].options.length !== 4 ||
          pairs.some(s => !matches[0].options.includes(s))) { return; }
    } else if (data.pieces !== undefined || data.pairs !== undefined) { return; }

    const badge = evidenceSort ? panel(model, t('Sort observations'),
      t('Select a report, then choose its category. Choose it again to remove the report from that group.')) :
      panel(model, paired ? t('Build a sample label') : t('Sort the samples'), paired ?
      t('Choose one piece from each group. Only a complete pair is saved. Tap a selected piece to remove it.') :
      t('Select a sample and give it a label. Choose another label to move it or the same label to clear it.'));
    let active = 0;
    const cards = group(model, evidenceSort ? t('Reports') : t('Samples'), 'sc-sample-cards');
    const rows = names.map((name, i) => {
      const card = button(cards, '', () => { active = i; sync(); }, 'sc-sample-card');
      add(card, 'strong', '', name);
      const cells = titles.map(title => {
        const cell = add(card, 'span');
        add(cell, 'small', '', title);
        return add(cell, 'span');
      });
      return {card, cells, draft:[null, null]};
    });
    const evidence = notes.length && add(model, 'div', 'sc-evidence');
    if (evidence) { evidence.setAttribute('role', 'status'); }
    const editors = add(model, 'div', 'sc-sample-editors');
    const controls = titles.map((title, k) => {
      const section = add(editors, 'div');
      add(section, 'div', 'sc-part-title', title);
      if (!paired) {
        return atomOptions(section, matches[k], () => active, evidenceSort && k === 0 ? names : null);
      }
      const side = group(section, title, 'sc-pieces');
      const picks = pieces.slice(k * 2, k * 2 + 2).map((name, j) => button(side, name, () => {
        const {fields, options} = matches[0], field = fields[active];
        if (locked(field)) { return; }
        const draft = rows[active].draft;
        draft[k] = draft[k] === j ? null : j;
        const value = draft.includes(null) ? '-' : String(options.indexOf(pairs[2 * draft[0] + draft[1]]));
        choose(field, value);
        sync();
      }));
      return name => {
        label(side, name);
        picks.forEach((pick, j) => {
          pressed(pick, rows[active].draft[k] === j);
          pick.disabled = locked(matches[0].fields[active]);
        });
      };
    });
    for (const match of matches) {
      match.fields.forEach((field, i) => {
        const follow = () => { active = i; sync(); };
        field.addEventListener('focus', follow);
        field.addEventListener('input', follow);
      });
    }
    function sync() {
      rows.forEach((row, i) => {
        pressed(row.card, i === active);
        if (paired) {
          const {fields, options} = matches[0];
          const n = pairs.indexOf(options[fields[i].value]);
          if (n >= 0) { row.draft = [Math.floor(n / 2), n % 2]; }
          else if (locked(fields[i]) || !row.draft.includes(null)) { row.draft = [null, null]; }
        }
        row.cells.forEach((cell, k) => {
          const value = paired ? (row.draft[k] === null ? '' : pieces[k * 2 + row.draft[k]]) :
            matches[k].options[matches[k].fields[i].value];
          text(cell, value || '—');
        });
      });
      const count = evidenceSort && matches[0].fields.filter(f => f.value !== '-').length;
      text(badge, evidenceSort ? count + ' / ' + names.length : names[active]);
      if (evidence) { text(evidence, names[active] + ' · ' + notes[active]); }
      controls.forEach((update, k) => update(names[active] + ' · ' + titles[k]));
    }
    return sync;
  }

  // The available space is proportional to the reading. Don't draw a particle
  // count or an inferred state of the comparison liquid.
  function volumeTrial(model, field, readings, unit, tank) {
    const [start, end] = readings.map(Number), digits = Math.max(...readings.map(s => (s.split('.')[1] || '').length));
    const title = tank ? t('Available volume') : t('Plunger reading');
    const trial = {value:start};
    const lo = Math.min(start, end), hi = Math.max(start, end);
    const wrap = add(model, 'div', 'sc-trial');
    const display = add(wrap, 'output', 'sc-instrument-value');
    label(display, title);
    const surface = add(wrap, 'div', 'sc-surface');
    const svg = svgFrame(surface, 340, 96, 'sc-apparatus');
    const x = n => 24 + 260 * n / hi;
    const config = () => ({title, trial, start, field, lo, hi, digits, unit, step:10 ** -digits,
      map:point => (point.x - 24) * hi / 260});
    const controls = group(wrap, title, 'sc-trial-stops');
    const names = tank ? [t('Bag'), t('Tank')] : [t('Before'), t('After')];
    const stops = readings.map((s, k) => button(controls, names[k] + ' · ' + s + ' ' + unit, () => {
      if (!locked(field)) { trial.value = Number(s); sync(); }
    }));
    const sync = instrument(surface, svg, config, (c, v, caption) => {
      text(display, caption);
      stops.forEach((b, k) => { b.disabled = locked(field); pressed(b, v === Number(readings[k])); });
      svg.replaceChildren();
      if (!tank) {
        bar(svg, 5, 40, 23, 13, 'sc-glass', 3);
        bar(svg, 3, 37, 7, 19, 'sc-core', 2);
        line(svg, 285, 10, 285, 84, 'sc-tick');
      }
      bar(svg, 24, 19, 260, 56, 'sc-glass', tank ? 14 : 4);
      bar(svg, 25, 21, Math.max(0, x(v) - 25), 52, 'sc-vapor', tank ? 12 : 3);
      for (let j = 1; j < 20; j++) { line(svg, 24 + 13 * j, 75, 24 + 13 * j, j % 5 ? 68 : 61); }
      line(svg, x(start), 9, x(start), 85, 'sc-reference');
      if (!tank) {
        bar(svg, x(v), 42, 324 - x(v), 9, 'sc-plunger', 3);
        bar(svg, 317, 28, 8, 37, 'sc-plunger', 3);
      }
      bar(svg, x(v) - 6, 20, 12, 54, 'sc-core', 4);
      line(svg, x(v), 37, x(v), 57, 'sc-handle');
    });
    return sync;
  }

  function measurement(s) {
    return /^\d+(?:\.\d{1,6})?$/.test(s) && +s > 0 && +s <= 1000000;
  }

  // The student decides where to round. A decimal point, an unfinished
  // reading and significant final zeros all have to survive as typed.
  function densityReading({data, model, numbers, choices, selects}) {
    const readings = list(data.readings);
    if (numbers.length !== 1 || choices.length || selects.length ||
        readings.length !== 2 || !readings.every(measurement) ||
        data.precision !== undefined || data.max !== undefined || data.unit !== undefined) { return; }
    const field = numbers[0];
    panel(model, t('Report the density'),
      t('Use the keys or type in the answer box. Include any final zeros your measurement needs.'));
    const body = add(model, 'div', 'sc-density');
    const record = add(body, 'div', 'sc-record');
    for (const [i, title] of [t('Mass'), t('Volume')].entries()) {
      const item = add(record, 'div');
      add(item, 'span', 'sc-small', title);
      add(item, 'strong', '', readings[i] + (i ? ' mL' : ' g'));
    }
    const display = add(record, 'div', 'sc-density-value');
    add(display, 'span', 'sc-label', t('Your density'));
    const value = add(display, 'output');
    label(value, t('Density in grams per milliliter'));
    add(display, 'span', '', ' g/mL');
    const clear = button(display, t('Clear'), () => enter(field, null), 'sc-clear');
    label(clear, t('Clear density'));
    const pad = group(body, t('Density keypad'), 'sc-keypad');
    const keys = Array.from('7894561230.', s => button(pad, s, () => {
      enter(field, field.value + s);
    }));
    label(keys[10], t('Decimal point'));
    const erase = button(pad, '⌫', () => enter(field, field.value.slice(0, -1)));
    label(erase, t('Delete last character'));
    return () => {
      const raw = field.value;
      text(value, raw || '—');
      const disabled = locked(field);
      const full = field.maxLength >= 0 && raw.length >= field.maxLength;
      const decimal = /^\d*\.?\d*$/.test(raw);
      keys.forEach(b => {
        b.disabled = disabled || full || !decimal || (b.textContent === '.' && raw.includes('.'));
      });
      clear.disabled = erase.disabled = disabled || !raw;
    };
  }

  function matterMeasure({data, model, numbers, choices, selects}) {
    const mode = data.display, names = distinctLabels(data, numbers.length);
    const gas = mode === 'syringe' || mode === 'tank';
    const readings = list(data.readings), limits = list(data.max), digits = list(data.precision);
    const sizes = {syringe:1, tank:1, volume:1, 'mass-change':1, density:3, fractions:4,
      mass:Math.min(2, numbers.length), phases:Math.min(2, numbers.length)};
    if (!numbers.length || choices.length || selects.length || !names || !Object.hasOwn(sizes, mode) ||
        numbers.length !== sizes[mode] || (gas || mode === 'volume' ? !['mL', 'L'].includes(data.unit) : data.unit !== undefined) ||
        readings.length !== (gas ? 2 : mode === 'density' ? 3 : 0) || data.readings === '' ||
        !readings.every(measurement) ||
        (gas && (+readings[0] === +readings[1] || (mode === 'tank' && +readings[0] > +readings[1])))) { return; }
    if (mode === 'phases') {
      if (data.max !== undefined || data.precision !== undefined) { return; }
      panel(model, t('Count the phases'), t('Set each count from the observations. Each mark represents one phase in your answer.'));
      const rows = numbers.map((field, i) => {
        const update = counter(model, names[i], () => field, 0, 20, true);
        const marks = add(model, 'div', 'sc-phase-marks');
        marks.setAttribute('aria-hidden', 'true');
        return () => {
          update();
          const count = integer(field, 0, 20) ?? 0;
          while (marks.childElementCount > count) { marks.lastChild.remove(); }
          while (marks.childElementCount < count) { add(marks, 'span'); }
        };
      });
      return () => rows.forEach(update => update());
    }
    if (limits.length !== numbers.length || digits.length !== numbers.length ||
        limits.some((s, i) => !measureLimit(s, digits[i])) ||
        (mode === 'fractions' && (+limits[0] !== 1 || +limits[2] !== 1))) { return; }
    if (mode === 'mass-change') {
      panel(model, t('Set the mass change'), t('Move left or right from zero. Use the arrow keys for a smaller step.'));
      return atomScale(model, () => ({field:numbers[0], lo:-limits[0], hi:+limits[0], digits:+digits[0],
        title:names[0] + ' · g', unit:'g'}));
    }
    const titles = {syringe:t('Move the plunger'), tank:t('Compare the two spaces'),
      mass:numbers.length === 1 ? t('Set the balance') : t('Set each balance'),
      volume:t('Set the occupied volume'), fractions:t('Compare mass fractions'), density:t('Compare equal volumes')};
    const help = gas ? t('Drag between the two readings or tap an endpoint. Only the separate factor below records an answer.') :
      mode === 'density' ? t('Set each density on its own scale. Work out the ratio separately using unrounded values.') :
      mode === 'fractions' ? t('Compare the fractions on the same scale. Set each mass separately.') :
      t('Drag the marker or use the arrow keys. You can also type directly in the answer box.');
    panel(model, titles[mode], help);
    const updates = [];
    if (gas) { updates.push(volumeTrial(model, numbers[0], readings, data.unit, mode === 'tank')); }
    const pair = ['density', 'fractions'].includes(mode) && add(model, 'div', 'sc-beams');
    const masses = mode === 'fractions' && add(model, 'div', 'sc-beams');
    numbers.forEach((field, i) => {
      const mass = mode === 'mass' || (mode === 'fractions' && i % 2);
      const density = mode === 'density' && i < 2;
      const unit = mass ? 'g' : density ? 'g/mL' : mode === 'volume' ? data.unit : '';
      const title = names[i] + (mass || !unit ? '' : ' · ' + unit);
      const config = () => ({field, lo:0, hi:+limits[i], digits:+digits[i], title, unit});
      if (mass) {
        const steps = mode === 'mass' && +digits[i] === 2 && +limits[i] >= 10;
        updates.push(massBeam(masses || model, config, steps));
        return;
      }
      const parent = density || mode === 'fractions' ? add(pair, 'div', 'sc-matter-row') : model;
      if (density) {
        add(parent, 'div', 'sc-given', readings[i] + ' g · ' + readings[2] + ' mL');
      }
      updates.push(atomScale(parent, config, null, mode === 'fractions' || mode === 'volume'));
    });
    return () => updates.forEach(update => update());
  }

  // Contact between two samples. Give both directions the same treatment.
  // Use the labels on the shuffled fields, never the numerical option values.
  function thermalContact({data, model, root, numbers, choices, selects}) {
    const samples = list(data.samples), readings = list(data.readings), options = list(data.options);
    const compare = data.display === 'compare', names = distinctLabels(data, 2);
    if (numbers.length || samples.length !== 2 || new Set(samples).size !== 2 || !samples.every(valid) ||
        readings.length !== 2 || readings.some(v => !/^-?\d{1,4}(?:\.\d{1,3})?$/.test(v) || +v < -273.15) ||
        !options.every(valid) || new Set(options).size !== options.length) { return; }
    const matches = compare && names && atomMatches(root, selects, names);
    const radios = options.map(name => choices.find(f => optionLabel(f) === name));
    if (compare) {
      if (choices.length || !matches || options.length !== 1 || samples.includes(options[0]) ||
          matches.options.length !== 3 || ![...samples, ...options].every(s => matches.options.includes(s))) { return; }
    } else if (data.display !== 'flow' || data.labels !== undefined || selects.length ||
        choices.length !== 3 || options.length !== 3 || new Set(choices.map(f => f.name)).size !== 1 ||
        radios.some(f => !f || f.type !== 'radio')) { return; }

    panel(model, compare ? t('Compare the samples') : t('Choose the initial heat flow'), compare ?
      t('Choose a sample or a tie for each comparison. Tap a selection again to clear it.') :
      t('Choose a direction or no net transfer. The arrow shows your choice.'));
    const pair = add(model, 'div', 'sc-contact');
    const arrow = make('span', 'sc-direction');
    arrow.setAttribute('aria-hidden', 'true');
    samples.forEach((name, i) => {
      if (i && !compare) { pair.appendChild(arrow); }
      const card = add(pair, 'div', 'sc-material');
      add(card, 'strong', '', name);
      add(card, 'span', '', readings[i] + ' °C');
    });
    if (compare) {
      const rows = names.map((name, i) => {
        const row = add(model, 'div', 'sc-compare-row');
        add(row, 'strong', '', name);
        return atomOptions(row, matches, () => i);
      });
      return () => rows.forEach((sync, i) => sync(names[i]));
    }
    const tray = group(model, t('Initial direction'), 'sc-flow');
    const buttons = radios.map((field, i) => button(tray, options[i], () => {
      if (!locked(field) && !field.checked) { field.click(); }
    }));
    return () => {
      const selected = radios.findIndex(f => f.checked);
      text(arrow, ['→', '←', '∅'][selected] || '·');
      buttons.forEach((b, i) => {
        b.disabled = locked(radios[i]);
        pressed(b, i === selected);
      });
    };
  }

  // Each reading owns its precision and button step. Changing instruments
  // or the active row never initializes, converts or copies a response.
  function thermalEditor(model, rows, heading, help, annotate) {
    const badge = panel(model, heading, help);
    let active = 0;
    const tabs = rows.length > 1 && group(model, t('Choose a reading'), 'sc-readings');
    const cards = rows.map((c, i) => {
      c.title = c.name + ' · ' + c.unit;
      c.start = 0;
      c.step = 10 ** -c.digits;
      c.map = p => c.lo + (p.x - 40) * (c.hi - c.lo) / 280;
      const select = () => { active = i; sync(); };
      c.field.addEventListener('input', select);
      c.field.addEventListener('focus', select);
      if (!tabs) { return; }
      const card = button(tabs, '', select, 'sc-reading');
      add(card, 'span', '', c.name);
      return {card, reading:add(card, 'strong')};
    });
    const config = () => rows[active];
    const box = add(model, 'div', 'sc-beam sc-thermometer');
    const title = add(box, 'strong');
    const surface = add(box, 'div', 'sc-surface sc-ruler');
    const svg = svgFrame(surface, 360, 76, 'sc-apparatus');
    const dial = draw(svg, 'g', {});
    const mark = draw(svg, 'path', {class:'sc-heat-mark'});
    const thumb = draw(svg, 'circle', {cy:27, r:8, class:'sc-thumb'});
    const tools = add(box, 'div', 'sc-tools sc-beam-edit');
    const adjust = adjustments(tools, () => ({...config(), step:config().increment || config().step}));
    const fine = tools.querySelector('.sc-fine');
    const zero = button(fine, '0', () => enter(config().field, (0).toFixed(config().digits)));
    const sign = button(fine, '±', () => {
      const c = config(), value = read(c.field);
      if (value !== null && value !== 0 && Math.abs(value) <= c.hi && c.lo < 0) {
        // Keep decimal zeros and any parentheses around a fraction's numerator.
        const raw = c.field.value.trim();
        enter(c.field, raw.replace(/^(\(?)([+-]?)/, (_, open, prefix) => open + (prefix === '-' ? '' : '-')));
      }
    });
    fine.appendChild(fine.querySelector('.sc-clear'));
    const steps = group(box, '', 'sc-steps');
    add(steps, 'span', 'sc-label', t('± step'));
    const picks = [1, 10, 100, 1000].map(factor => button(steps, '', () => {
      const c = config();
      if (!locked(c.field)) { c.increment = factor * c.step; sync(); }
    }));
    const note = add(box, 'div', 'sc-note');
    let previous;
    const sync = instrument(surface, svg, config, (c, value, display, outside) => {
      const x = v => 40 + 280 * (v - c.lo) / (c.hi - c.lo);
      const energy = c.unit === 'kJ' || c.unit === 'J';
      if (previous !== c) {
        dial.replaceChildren();
        bar(dial, 40, 20, 280, 14, 'sc-glass', 7);
        if (!energy && c.lo === 0) { draw(dial, 'circle', {cx:35, cy:27, r:13, class:'sc-rim'}); }
        for (let k = 0; k <= 20; k++) {
          const px = 40 + k * 14;
          line(dial, px, 36, px, k % 5 ? 41 : 46);
          if (k % 10 === 0) {
            const n = c.lo + k * (c.hi - c.lo) / 20;
            word(dial, px, 64, String(+n.toPrecision(10)).replace(/^-/, '−'));
          }
        }
        if (c.lo < 0) { line(dial, x(0), 9, x(0), 41, 'sc-mark'); }
        previous = c;
      }
      text(title, c.title);
      text(badge, rows.filter(r => r.field.value.trim()).length + ' / ' + rows.length);
      cards.forEach((item, i) => {
        if (!item) { return; }
        const r = rows[i], v = r.field.value.trim();
        text(item.reading, v ? v.replace(/^-/, '−') + ' ' + r.unit : '— ' + r.unit);
        pressed(item.card, active === i);
      });
      const v = outside ? null : value;
      const start = x(0), end = x(v || 0), delta = Math.sign(end - start);
      mark.setAttribute('d', !v ? '' : 'M' + start + ' 27H' + end +
        (energy && Math.abs(end - start) > 14 ? 'm' + (-10 * delta) + ' -8l' + (10 * delta) + ' 8l' + (-10 * delta) + ' 8' : ''));
      thumb.setAttribute('visibility', v === null ? 'hidden' : 'visible');
      thumb.setAttribute('cx', end);
      adjust(c, value, display.replace(/^-/, '−'));
      label(zero, t('Set to zero') + ' · ' + c.title);
      label(sign, t('Change sign') + ' · ' + c.title);
      zero.disabled = locked(c.field) || v === 0;
      sign.hidden = c.lo >= 0;
      sign.disabled = locked(c.field) || !v || sign.hidden;
      steps.hidden = (c.hi - c.lo) / c.step <= 100;
      label(steps, t('Button step') + ' · ' + c.title);
      picks.forEach((pick, i) => {
        const size = c.step * 10 ** i;
        pick.hidden = size > c.hi / 2;
        pick.disabled = locked(c.field) || pick.hidden;
        pressed(pick, size === (c.increment || c.step));
        text(pick, +size.toFixed(c.digits) + ' ' + c.unit);
      });
      const hint = annotate && annotate(active, v);
      text(note, outside ? t('Outside the drawing range. The typed response is kept.') : hint || '');
    });
    return sync;
  }

  function thermalFields(rows) {
    return rows.every(({field, digits, lo, hi}) => {
      const entry = field.closest('.stem-entry')?.dataset, axis = field.closest('.stem-axis')?.dataset;
      return (!entry || ((entry.places === undefined || entry.places === String(digits)) &&
        (!entry.mode || entry.mode === 'number' || (entry.mode === 'count' && !lo && !digits)))) &&
        (!axis || (+axis.min === lo && +axis.max === hi && axis.precision === String(digits) &&
          Math.abs(+axis.step - 10 ** -digits) <= 1e-10));
    });
  }

  function thermalMeasure({data, model, numbers, choices, selects}) {
    const names = distinctLabels(data, numbers.length), units = list(data.units);
    const low = list(data.min), high = list(data.max), digits = list(data.precision);
    if (!names || !numbers.length || numbers.length > 4 || choices.length || selects.length ||
        data.display !== undefined || data.unit !== undefined ||
        [units, low, high, digits].some(a => a.length !== numbers.length) ||
        units.some((u, i) => !['°C', 'K', 'J', 'kJ'].includes(u) || !measureLimit(high[i], digits[i]) ||
          !/^-?(?:\d+\.?\d*|\.\d+)$/.test(low[i]) || !(+low[i] === -high[i] || (+low[i] === 0 && !u.endsWith('J'))))) { return; }
    const rows = numbers.map((field, i) => ({field, name:names[i], unit:units[i],
      lo:+low[i], hi:+high[i], digits:+digits[i]}));
    if (!thermalFields(rows)) { return; }
    return thermalEditor(model, rows, units.every(u => u.endsWith('J')) ? t('Heat transfer') :
      units.some(u => u.endsWith('J')) ? t('Temperature and heat') : t('Temperature readings'),
      t('Set each value independently. Drag the marker or use the arrow keys. The step size changes only the − and + buttons.'));
  }

  // Keep the original plot and its pointer handling. Add straight segments
  // only between adjacent readings. A missing height must leave a gap.
  function heatingCurve({data, root, model, numbers, choices, selects}) {
    const build = data.display === 'plot', rates = data.display === 'rates';
    const sources = build ? root.querySelectorAll('.stem-scatter') :
      root.closest('.question')?.querySelectorAll('.stem-scatter[data-y]');
    if (choices.length || selects.length || !numbers.length || sources?.length !== 1 ||
        ['units', 'labels', 'min', 'precision'].some(k => data[k] !== undefined)) { return; }
    const plot = ui.scatterPlot?.(sources[0]);
    if (!plot || sources[0].matches('[data-refit],[data-slope],[data-intercept]')) { return; }
    const {svg, xs, ys, X, Y, xScale, yScale, points, fields} = plot;
    const last = xs[xs.length - 1], hi = yScale.hi, lo = yScale.lo;
    if (xs.length > (build ? 12 : 50) || xs[0] !== 0 || last > 10000 ||
        xs.some((x, j) => !Number.isInteger(x) || (j && x <= xs[j - 1]))) { return; }
    let rows;
    if (build) {
      if (data.max !== undefined || sources[0].hasAttribute('data-y') || +sources[0].dataset.step !== 1 ||
          !Number.isInteger(hi) || hi <= 0 || (lo !== 0 && lo !== -hi) || hi - lo > 100 ||
          numbers.length !== xs.length || numbers.some((f, i) => f !== fields[i])) { return; }
      rows = fields.map((field, i) => ({field, name:xs[i] + ' min', unit:'°C', digits:0, lo, hi}));
    } else {
      const limits = list(data.max);
      if ((!rates && data.display !== 'interval') || fields.length || numbers.length !== (rates ? 4 : 3) ||
          limits.length !== (rates ? 2 : 1) || !limits.every(v => measureLimit(v, '0')) ||
          ys.length !== xs.length || Math.min(...ys) < 0 || Math.max(...ys) > +limits[0] ||
          Math.min(...ys) === Math.max(...ys) || numbers.some(f => f.closest('.stem-axis'))) { return; }
      const titles = rates ? [t('Melting point'), t('Duration'), t('Solid rate'), t('Liquid rate')] :
        [t('Melting point'), t('Start time'), t('End time')];
      rows = numbers.map((field, i) => ({field, name:titles[i], unit:i === 0 ? '°C' : rates && i > 1 ? '°C/min' : 'min',
        digits:0, lo:0, hi:i === 0 ? +limits[0] : rates && i > 1 ? +limits[1] : last}));
    }
    if (!thermalFields(rows)) { return; }

    const path = draw(svg, 'path', {class:'sc-heating-line'});
    svg.insertBefore(path, points[0]);
    const guide = draw(svg, 'path', {class:'sc-heating-guide'});
    const point = (x, y) => X(x) + ' ' + Y(y);
    const segment = (x1, y1, x2, y2) => 'M' + point(x1, y1) + 'L' + point(x2, y2);
    function show(active, v) {
      const values = build ? fields.map((f, i) => i === active ? v : read(f)) : ys;
      const visible = y => y !== null && y >= lo && y <= hi;
      path.setAttribute('d', values.map((y, i) => !visible(y) ? '' :
        (visible(values[i - 1]) ? 'L' : 'M') + point(xs[i], y)).join(''));
      let line = '';
      if (build) {
        line = segment(xs[active], lo, xs[active], hi);
        points.forEach((node, i) => node.classList.toggle('sc-selected-time', i === active));
      } else if (v !== null) {
        if (!active && visible(v)) { line = segment(xScale.lo, v, xScale.hi, v); }
        else if (!rates && active) { line = segment(v, lo, v, hi); }
        else if (rates && active === 1) { line = segment(0, hi, v, hi); }
        else if (rates && active > 1) {
          // A reference slope through the corner, independent of the phase.
          const run = v ? Math.min(last, (hi - lo) / v) : last;
          line = segment(0, lo, run, lo + v * run);
        }
      }
      guide.setAttribute('d', line);
      if (!build && !active && v !== null && !visible(v)) {
        return t('This temperature is outside the plot. Your reading is kept.');
      }
    }
    return thermalEditor(model, rows, build ? t('Plot temperatures') : t('Read the heating curve'), build ?
      t('Choose a time, then set its temperature. You can also plot directly or type below.') : rates ?
      t('Set each value. The dashed guide shows your temperature, elapsed time from zero or slope on the plot above.') :
      t('Set each value. The dashed guide marks your selected reading on the plot above.'), show);
  }

  const builders = {balance, trace, ions, solution:ions, lewis, geometry, pressure:gas, piston:gas,
    'thermal-contact':thermalContact, 'thermal-measure':thermalMeasure, 'heating-curve':heatingCurve,
    'sample-sort':sampleSort, 'matter-measure':matterMeasure, 'density-reading':densityReading,
    'formula-sort':formulaSort, 'name-builder':nameBuilder,
    'formula-builder':formulaBuilder, 'ion-symbol':ionSymbol,
    'particle-counts':particleCounts, 'isotope-symbol':isotopeSymbol, 'isotope-mass':isotopeMass, 'periodic-table':periodicTable,
    'ion-exchange':ionExchange, 'proton-transfer':protonTransfer, electrons, oxidation,
    'ion-ratio':ionRatio, 'ion-charge':ionCharge, 'shared-pairs':sharedPairs, 'bond-gap':bondGap,
    'formula-count':formulaCount, 'formula-mass':formulaMass, 'mole-conversion':moleConversion,
    'mole-ratio':moleRatio, 'reactant-comparison':reactionScales, yield:reactionScales,
    'reactant-roles':reactantRoles, 'particle-pairs':particlePairs,
    'gas-volumes':gasVolumes, 'gas-formula':gasVolumes, 'gas-collection':gasCollection, quantities,
    gauge:gas, balloon:gas, manometer:gas, contact:gas, samples:gas,
    solubility:aqueous, dilution:aqueous, reagent:aqueous, buret:aqueous, indicator:observationCards};

  return function attach(root) {
    const data = root.dataset;
    if (!Object.hasOwn(builders, data.kind) || root.querySelector('.stem-chem') ||
        root.parentElement.closest('.stem-chem')) { return; }
    const numbers = [...root.querySelectorAll('input.text[name^="qn"]')];
    const choices = [...root.querySelectorAll('input[type="radio"][name^="qn"],input[type="checkbox"][name^="qn"]')];
    const selects = [...root.querySelectorAll('select[name^="qn"]')];
    const fields = [...numbers, ...choices, ...selects];
    if (!fields.length || numbers.some(f => f.type !== 'text' || f.hasAttribute('data-mq')) ||
        fields.some(f => f.closest('.question') !== root.closest('.question'))) { return; }
    const model = make('section', 'sc-model');
    const sync = builders[data.kind]({data, root, model, numbers, choices, selects});
    if (!sync) { return; }
    listen(root, fields, sync);
    // The alternative zoomable scale is still useful for fine adjustments.
    // Fold only its generated duplicate controls, never the submitted fields.
    const scales = root.querySelectorAll('.stem-axis > .stem-range.stem-editor');
    for (const scale of scales) {
      if ((!model.querySelector('.sc-surface') && data.kind !== 'particle-pairs') || scale.querySelector('[name]')) { continue; }
      const advanced = make('details', 'sc-precision');
      add(advanced, 'summary', '', t('Use the precision scale'));
      scale.before(advanced);
      advanced.appendChild(scale);
    }
    root.prepend(model);
    root.dataset.stem = '1';
  };
};
