/* Modern controls over the engine's own answer boxes.
 *
 * Matching and drop-down questions keep their <select> elements: saving, scoring, locking and screen readers all
 * still use them. What is added here is a layer to tap or drag that sets their values. Graphs a student builds work
 * the same way over number boxes, lists of choices become cards, and tables get column alignment.
 * Loaded by header.php on pages that show questions.
 */
(function () {
  'use strict';

  var MARKS = ['ansgrn', 'ansred', 'ansyel', 'ansorg'];
  var widgets = []; // {root, sync}

  function t(s) {
    return typeof window._ === 'function' ? window._(s) : s;
  }

  function make(tag, cls, text) {
    var el = document.createElement(tag);
    if (cls) { el.className = cls; }
    if (text !== undefined) { el.textContent = text; }
    return el;
  }

  // the same events a person's own pick would fire, so autosave and "you changed this" notice it
  function choose(select, value) {
    if (select.disabled || select.value === value) { return; }
    select.setAttribute('data-lastval', select.value);
    select.value = value;
    select.dispatchEvent(new Event('input', { bubbles: true }));
    select.dispatchEvent(new Event('change', { bubbles: true }));
  }

  function filled(select) {
    return select.value !== '-' && select.value !== 'NA' && select.value !== '';
  }

  // right/wrong marks and locking are put on the select by the player; show them on what is visible
  function mirror(select, el) {
    MARKS.forEach(function (m) { el.classList.toggle(m.replace('ans', 'stem-'), select.classList.contains(m)); });
    el.classList.toggle('stem-disabled', select.disabled);
  }

  // a press on a link, a zoomable picture or a player inside an answer is for that, not for choosing
  function forSomethingElse(e) {
    return !!e.target.closest('a, button, input, textarea, video, audio, select');
  }

  function watch(select, sync) {
    select.addEventListener('change', sync);
    new MutationObserver(sync).observe(select, { attributes: true, attributeFilter: ['disabled', 'readonly', 'class'] });
  }

  /* ---------- matching ---------- */

  function answerText(li) {
    var copy = li.cloneNode(true);
    copy.querySelectorAll('.matchletter').forEach(function (n) { n.remove(); });
    return copy.textContent.trim();
  }

  // the answer as shown: its letter (the answer key is given in letters) and its wording, math and pictures too
  function answerNodes(li) {
    var frag = document.createDocumentFragment();
    var letter = li.querySelector('.matchletter');
    if (letter) {
      frag.appendChild(make('span', 'stem-badge', letter.textContent.replace(t('Choice'), '').replace(/[\s.]/g, '')));
    }
    var body = make('span', 'stem-text');
    li.childNodes.forEach(function (n) {
      if (n.nodeType === 1 && n.classList.contains('matchletter')) { return; }
      body.appendChild(n.cloneNode(true));
    });
    frag.appendChild(body);
    return frag;
  }

  // a drop-down-only matching question has no printed list of answers, so make one from the options
  function listFromOptions(wrap, select) {
    var box = make('div', 'match');
    var ul = make('ul', 'nomark matchans');
    box.setAttribute('aria-hidden', 'true');
    Array.prototype.slice.call(select.options, 1).forEach(function (o) {
      ul.appendChild(make('li', '', o.textContent.trim()));
    });
    box.appendChild(ul);
    wrap.appendChild(box);
  }

  function buildMatching(wrap) {
    var selects = Array.prototype.slice.call(wrap.querySelectorAll('.match li > select'));
    if (!selects.length) { return; }
    wrap.setAttribute('data-stem', '1');
    if (!wrap.querySelector('ul.matchans')) { listFromOptions(wrap, selects[0]); }
    var tiles = Array.prototype.slice.call(wrap.querySelectorAll('ul.matchans > li'));
    var items = selects.map(function (s) { return s.parentNode; });
    var longest = Math.max.apply(null, tiles.map(function (li) { return answerText(li).length; }));
    var pictured = tiles.some(function (li) { return li.querySelector('img, svg, canvas, table, embed, video, audio'); });
    var pills = !pictured && tiles.length <= 5 && longest <= 32;

    wrap.classList.add('stemmatch', pills ? 'stemmatch-pills' : 'stemmatch-cards');
    selects.forEach(function (s) { s.classList.add('stem-hidden'); });
    items.forEach(function (li) { li.classList.add('stem-item'); li.classList.remove('nowrap'); });
    selects.forEach(function (s) { // the space between the drop-down and its label would be a blank line now
      if (s.nextSibling && s.nextSibling.nodeType === 3 && !s.nextSibling.textContent.trim()) { s.nextSibling.textContent = ''; }
    });

    if (pills) {
      buildPillRows(wrap, selects, items, tiles);
    } else {
      buildCards(wrap, selects, items, tiles);
    }
  }

  // a few short answers: every choice sits beside its item
  function buildPillRows(wrap, selects, items, tiles) {
    var list = tiles[0].closest('.match');
    list.classList.add('stem-offscreen');
    var rows = items.map(function (li, i) {
      var row = make('span', 'stem-pills');
      row.setAttribute('aria-hidden', 'true');
      tiles.forEach(function (tile, j) {
        var pill = make('span', 'stem-pill');
        pill.addEventListener('click', function () {
          choose(selects[i], selects[i].value === String(j) ? '-' : String(j));
        });
        row.appendChild(pill);
      });
      li.appendChild(row);
      return row;
    });

    function fill() { // again when math in the list is drawn
      rows.forEach(function (row) {
        Array.prototype.forEach.call(row.children, function (pill, j) {
          pill.textContent = '';
          pill.appendChild(answerNodes(tiles[j]));
        });
      });
    }
    function sync() {
      selects.forEach(function (s, i) {
        mirror(s, items[i]);
        Array.prototype.forEach.call(rows[i].children, function (pill, j) {
          pill.classList.toggle('stem-on', s.value === String(j));
        });
      });
    }
    selects.forEach(function (s) { watch(s, sync); });
    new MutationObserver(function () { fill(); sync(); })
      .observe(list, { childList: true, subtree: true, characterData: true });
    fill();
    sync();
    widgets.push({ root: wrap, sync: sync });
  }

  // longer answers: a slot on each item, and the answers as cards to tap or drag into it
  function buildCards(wrap, selects, items, tiles) {
    var active = null; // the item waiting for an answer
    var picked = null; // or an answer waiting for its item
    // on a phone the list of answers would be a long way below, so they open inside the item instead
    var narrow = window.matchMedia('(max-width: 720px)');

    var hint = make('p', 'stem-hint');
    hint.setAttribute('aria-hidden', 'true');
    wrap.insertBefore(hint, wrap.firstChild);

    var slots = items.map(function (li) {
      var slot = make('span', 'stem-slot');
      slot.setAttribute('aria-hidden', 'true');
      li.appendChild(slot);
      return slot;
    });
    var pickers = items.map(function (li) {
      var picker = make('span', 'stem-picker');
      picker.setAttribute('aria-hidden', 'true');
      li.appendChild(picker);
      return picker;
    });
    tiles.forEach(function (tile) {
      tile.classList.add('stem-tile');
      var letter = tile.querySelector('.matchletter'); // "a." is a badge now, without its full stop
      if (letter && letter.lastChild && letter.lastChild.nodeType === 3) {
        letter.lastChild.textContent = letter.lastChild.textContent.replace(/\.\s*$/, '');
      }
    });

    function nextEmpty(from) {
      for (var k = 1; k <= selects.length; k++) {
        var i = (from + k) % selects.length;
        if (!filled(selects[i])) { return i; }
      }
      return null;
    }
    function locked() {
      return selects.every(function (s) { return s.disabled; });
    }
    function place(i, j) {
      if (selects[i].disabled) { return; }
      picked = null;
      choose(selects[i], String(j));
      active = nextEmpty(i);
      sync();
    }

    function sync() {
      var isLocked = locked();
      var uses = tiles.map(function () { return 0; });
      wrap.classList.toggle('stem-locked', isLocked);
      wrap.classList.toggle('stem-narrow', narrow.matches);
      hint.textContent = narrow.matches ? t('Tap an item, then pick its answer.') :
        t('Tap an item, then tap its answer. You can also drag an answer onto an item.');
      selects.forEach(function (s, i) {
        var li = items[i];
        var j = filled(s) ? Number(s.value) : null;
        var on = !isLocked && active === i;
        mirror(s, li);
        fillPicker(i, on && narrow.matches);
        li.classList.toggle('stem-active', on);
        li.classList.toggle('stem-filled', j !== null);
        if (j !== null && tiles[j]) { uses[j]++; }
        var key = j === null ? 'empty' + (on ? 'on' : '') + (isLocked ? 'x' : '') : j + '|' + tiles[j].innerHTML + isLocked;
        if (slots[i].stemKey === key) { return; }
        slots[i].stemKey = key;
        slots[i].textContent = '';
        slots[i].draggable = j !== null && !isLocked;
        if (j === null) {
          slots[i].appendChild(make('span', 'stem-empty',
            isLocked ? t('Not answered') : on ? t('Now pick an answer') : t('Choose an answer')));
          return;
        }
        slots[i].appendChild(answerNodes(tiles[j]));
        if (!isLocked) {
          var clear = make('span', 'stem-clear', '\u00d7');
          clear.title = t('Remove');
          clear.addEventListener('click', function (e) {
            e.stopPropagation();
            active = i;
            choose(s, '-');
            sync();
          });
          slots[i].appendChild(clear);
        }
      });
      tiles.forEach(function (tile, j) {
        tile.classList.toggle('stem-used', uses[j] > 0);
        tile.classList.toggle('stem-picked', picked === j);
        tile.draggable = !isLocked;
      });
    }

    function fillPicker(i, open) {
      var key = open ? selects[i].value + '|' + tiles.map(function (li) { return li.innerHTML; }).join('') : '';
      if (pickers[i].stemKey === key) { return; }
      pickers[i].stemKey = key;
      pickers[i].textContent = '';
      if (!open) { return; }
      tiles.forEach(function (tile, j) {
        var option = make('span', 'stem-option' + (selects[i].value === String(j) ? ' stem-on' : ''));
        option.appendChild(answerNodes(tile));
        option.addEventListener('click', function (e) {
          e.preventDefault();
          e.stopPropagation();
          place(i, j);
        });
        pickers[i].appendChild(option);
      });
    }

    items.forEach(function (li, i) {
      li.addEventListener('click', function (e) {
        if (forSomethingElse(e) || selects[i].disabled) { return; }
        e.preventDefault(); // the label would open the hidden drop-down
        if (picked !== null) {
          place(i, picked);
        } else {
          active = i;
          sync();
        }
      });
      li.addEventListener('dragover', function (e) {
        if (!selects[i].disabled) { e.preventDefault(); li.classList.add('stem-over'); }
      });
      li.addEventListener('dragleave', function () { li.classList.remove('stem-over'); });
      li.addEventListener('drop', function (e) {
        e.preventDefault();
        li.classList.remove('stem-over');
        var data = e.dataTransfer.getData('text/plain').split(':');
        if (data[0] === 'tile' && tiles[data[1]]) {
          place(i, Number(data[1]));
        } else if (data[0] === 'item' && selects[data[1]] && Number(data[1]) !== i) {
          var from = selects[data[1]];
          var moved = from.value;
          choose(from, selects[i].value);
          place(i, Number(moved));
        }
      });
      slots[i].addEventListener('dragstart', function (e) {
        e.dataTransfer.setData('text/plain', 'item:' + i);
      });
    });

    tiles.forEach(function (tile, j) {
      tile.addEventListener('click', function (e) {
        if (forSomethingElse(e) || locked()) { return; }
        if (active !== null) {
          place(active, j);
        } else {
          picked = picked === j ? null : j;
          sync();
        }
      });
      tile.addEventListener('dragstart', function (e) {
        e.dataTransfer.setData('text/plain', 'tile:' + j);
      });
    });

    selects.forEach(function (s, i) {
      watch(s, sync);
      s.addEventListener('focus', function () { active = i; picked = null; sync(); });
    });
    new MutationObserver(sync).observe(tiles[0].parentNode, { childList: true, subtree: true, characterData: true });
    if (narrow.addEventListener) { narrow.addEventListener('change', sync); }
    active = nextEmpty(-1);
    sync();
    widgets.push({ root: wrap, sync: sync });
  }

  /* ---------- drop-downs that stand on their own ---------- */

  // what the player itself puts after an answer box: ticks, "Show answer", points. None of it is the question's text.
  var ADDED = '.scoremarker, .keywrap, .question-part-points, .afterquestion';

  // a drop-down in the middle of a sentence stays a drop-down
  function inSentence(select) {
    var node = select;
    while (node) {
      for (var n = node.nextSibling; n; n = n.nextSibling) {
        if (n.nodeType === 3) {
          if (n.textContent.trim() !== '') { return true; }
        } else if (n.nodeType === 1) {
          if (n.matches(ADDED)) { continue; }
          if (n.matches('br, div, p, ul, ol, table')) { return false; }
          if (n.textContent.trim() !== '') { return true; }
        }
      }
      node = node.parentNode && node.parentNode.matches('span, strong, em, b, i, label') ? node.parentNode : null;
    }
    return false;
  }

  function buildChoice(select) {
    if (select.closest('.match, table, .mqinnerfillin, .mqinnerselect, .mqfillin, .mq-math-mode') || !select.options.length ||
      select.options[0].value !== 'NA') { return; }
    var options = Array.prototype.slice.call(select.options, 1);
    if (options.length < 2 || options.length > 8 || inSentence(select)) { return; }
    select.setAttribute('data-stem', '1');
    var longest = Math.max.apply(null, options.map(function (o) { return o.textContent.trim().length; }));
    var group = make('span', 'stem-choice ' + (longest <= 28 ? 'stem-choice-pills' : 'stem-choice-rows'));
    group.setAttribute('aria-hidden', 'true');
    options.forEach(function (o) {
      var pill = make('span', 'stem-pill');
      pill.appendChild(make('span', 'stem-text', o.textContent.trim()));
      pill.addEventListener('click', function () { choose(select, o.value); });
      group.appendChild(pill);
    });
    select.classList.add('stem-hidden');

    // the points stay on the line of the prompt, above the choices
    var after = select;
    var next = select.nextElementSibling;
    while (next && next.matches(ADDED)) {
      after = next;
      next = next.nextElementSibling;
    }
    select.classList.add('stem-picked-from'); // the chosen button carries the tick or cross
    after.parentNode.insertBefore(group, after.nextSibling);

    function sync() {
      mirror(select, group);
      Array.prototype.forEach.call(group.children, function (pill, k) {
        pill.classList.toggle('stem-on', select.value === options[k].value);
      });
    }
    watch(select, sync);
    select.addEventListener('focus', function () { group.classList.add('stem-focus'); });
    select.addEventListener('blur', function () { group.classList.remove('stem-focus'); });
    sync();
    widgets.push({ root: group, sync: sync });
  }

  /* ---------- long lists of very short choices (numbers, single words) sit side by side ---------- */

  function chipList(ul) {
    var items = Array.prototype.slice.call(ul.children);
    var short = items.length >= 5 && items.every(function (li) {
      var box = li.firstElementChild;
      return box && box.matches('input[type="radio"], input[type="checkbox"]') &&
        li.textContent.trim().length <= 8 && !li.querySelector('img, svg, canvas, table');
    });
    ul.setAttribute('data-stem', '1');
    if (short) { ul.classList.add('stem-chips'); }
    choiceCards(ul);
  }

  /* ---------- tables ---------- */

  function looksNumeric(text) {
    return text === '' || /^[\s$(\u2212+-]*\.?\d[\d\s,./:%()\u2013\u2212-]*(?:\s?[A-Za-z%\u00b0]{1,3})?$/.test(text);
  }

  // numbers line up on the right, words on the left, and each heading sits over its own column
  function alignTable(table) {
    table.setAttribute('data-stem', '1');
    var rows = Array.prototype.slice.call(table.rows);
    if (table.querySelector('[colspan], [rowspan]')) { return; }
    var cols = [];
    rows.forEach(function (row) {
      var cells = row.cells;
      if (cells.length && /^total/i.test(cells[0].textContent.trim())) { row.classList.add('stem-total'); }
      if (!row.querySelector('td') || row.classList.contains('stem-total')) { return; }
      Array.prototype.forEach.call(cells, function (cell, c) {
        if (cell.tagName !== 'TD') { return; }
        var kind = cell.querySelector('input, select, .mq-editable-field, .mathquill-math-field') ? 'box' :
          looksNumeric(cell.textContent.trim()) ? 'num' : 'txt';
        cols[c] = cols[c] === 'box' || kind === 'box' ? 'box' : cols[c] === 'txt' || kind === 'txt' ? 'txt' : 'num';
      });
    });
    rows.forEach(function (row) {
      var headings = !row.querySelector('td');
      Array.prototype.forEach.call(row.cells, function (cell, c) {
        if (cols[c] && (headings || cell.tagName === 'TD')) { cell.classList.add('stem-col-' + cols[c]); }
        if (cell.tagName === 'TH' && !headings && cell.textContent.trim().length <= 12) { cell.classList.add('stem-short'); }
      });
    });
  }

  /* ---------- "12 (1 point) %" reads as "12 % (1 point)" ---------- */

  function placeUnit(label) {
    label.setAttribute('data-stem', '1');
    var n = label.nextSibling;
    while (n && n.nodeType === 1 && n.matches('.afterquestion')) { n = n.nextSibling; }
    if (n && n.nodeType === 3 && /^\s*%/.test(n.textContent)) {
      n.textContent = n.textContent.replace(/^\s*%/, '');
      label.parentNode.insertBefore(document.createTextNode('% '), label);
    }
  }

  /* ---------- graphs the student builds ---------- */

  // <div class="stem-graph" data-type="bars|line|box|dots|stem" ...> holds ordinary number boxes. The graph reads and writes
  // those boxes, so saving, scoring, locking and screen readers work as they do without it.
  var SVG = 'http://www.w3.org/2000/svg';

  function draw(parent, tag, attrs, text) {
    var el = document.createElementNS(SVG, tag);
    Object.keys(attrs).forEach(function (k) { el.setAttribute(k, attrs[k]); });
    if (text !== undefined) { el.textContent = text; }
    parent.appendChild(el);
    return el;
  }

  // Number('') is zero. A missing entry or cutoff must never draw a zero on a student's graph.
  function plotNumber(value, fallback) {
    if (value === undefined) { return fallback === undefined ? NaN : fallback; }
    if (!/^[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?$/.test(value.trim())) { return NaN; }
    var number = Number(value);
    return Number.isFinite(number) ? number : NaN;
  }

  function read(input) {
    var v = plotNumber(input.value);
    return Number.isFinite(v) ? v : null;
  }

  function write(input, value) {
    var next = value === null ? '' : typeof value === 'string' ? value : String(Math.round(value * 1000) / 1000);
    if (input.disabled || input.readOnly || input.value === next) { return; }
    input.value = next;
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new Event('change', { bubbles: true }));
  }

  function mark(input) {
    return MARKS.filter(function (m) { return input.classList.contains(m); }).map(function (m) {
      return ' ' + m.replace('ans', 'stem-');
    }).join('');
  }

  // the first of 1, 2, 5, 10, ... that gives no more than `most` gaps
  function tickStep(span, most) {
    var unit = Math.pow(10, Math.floor(Math.log(span / most) / Math.LN10));
    var found = [1, 2, 5, 10].filter(function (m) { return span / (m * unit) <= most; })[0];
    return found * unit;
  }

  function clamp(v, lo, hi) { return Math.max(lo, Math.min(hi, v)); }
  function snap(v, step) { return Math.round(v / step) * step; }

  function buildGraph(root) {
    var type = root.getAttribute('data-type');
    if (type === 'stem') { buildStem(root); return; }
    var line = type === 'line';
    if (line) { type = 'bars'; }
    var inputs = Array.prototype.slice.call(root.querySelectorAll('input[type="text"]'));
    var list = function (name) { var a = root.getAttribute(name); return a ? a.split('|') : []; };
    var num = function (name, other) { var a = root.getAttribute(name); return a === null ? other : Number(a); };
    var labels = list('data-labels');
    var edges = list('data-edges');
    var lo = num('data-min', 0);
    var hi = num('data-max', 10);
    var step = num('data-step', 1);
    var width = 360;
    var height = type === 'box' ? 190 : 260;
    var left = type === 'bars' ? 46 : 14;
    var right = width - 12;
    var top = 12;
    var base = height - 44;
    if (!inputs.length || !(hi > lo) || !(step > 0) || (type === 'box' && inputs.length !== 5) ||
      (type !== 'box' && inputs.length !== (edges.length ? edges.length - 1 : labels.length))) { return; }
    root.setAttribute('data-stem', '1');

    var hint = make('p', 'stem-hint');
    hint.setAttribute('aria-hidden', 'true');
    var holder = make('div', 'stem-plot stem-plot-' + (line ? 'line' : type));
    holder.setAttribute('aria-hidden', 'true');
    var svg = draw(holder, 'svg', { viewBox: '0 0 ' + width + ' ' + height, focusable: 'false' });
    root.insertBefore(holder, root.firstChild);
    root.insertBefore(hint, holder);

    var count = inputs.length;
    var slot = (right - left) / (type === 'box' ? 1 : count);
    var across = function (v) { return left + 8 + (v - lo) / (hi - lo) * (right - left - 16); };
    var up = function (v) { return base - (clamp(v, 0, hi) / hi) * (base - top); };
    var dotGap = (base - top) / hi;
    // A question about identifying the five parts may use neutral point labels.
    var NAMES = type === 'box' && labels.length === 5 && labels.every(function (s) { return s.trim(); })
      ? labels : [t('min'), t('Q1'), t('med'), t('Q3'), t('max')];

    function locked() { return inputs.every(function (i) { return i.disabled || i.readOnly; }); }

    function axis() {
      draw(svg, 'line', { x1: left, x2: right, y1: base, y2: base, 'class': 'stem-axis' });
      var x = root.getAttribute('data-xlabel');
      if (x) { draw(svg, 'text', { x: (left + right) / 2, y: height - 6, 'class': 'stem-name' }, x); }
    }

    function drawBars() {
      var every = tickStep(hi, 8);
      for (var v = 0; v <= hi + 1e-9; v += every) {
        var y = up(v);
        draw(svg, 'line', { x1: left, x2: right, y1: y, y2: y, 'class': 'stem-grid' });
        draw(svg, 'text', { x: left - 6, y: y + 4, 'class': 'stem-tick stem-end' }, String(Math.round(v * 1000) / 1000));
      }
      var name = root.getAttribute('data-ylabel');
      if (name) {
        draw(svg, 'text', { x: 11, y: (top + base) / 2, 'class': 'stem-name',
          transform: 'rotate(-90 11 ' + (top + base) / 2 + ')' }, name);
      }
      var gap = edges.length ? 0 : slot * 0.15;
      if (line) { // the points, and the line between neighbours that both have one
        var at = inputs.map(read);
        for (var j = 1; j < count; j++) {
          if (at[j] === null || at[j - 1] === null) { continue; }
          draw(svg, 'line', { x1: left + (j - 0.5) * slot, y1: up(at[j - 1]), x2: left + (j + 0.5) * slot, y2: up(at[j]), 'class': 'stem-shape' });
        }
      }
      inputs.forEach(function (input, i) {
        var value = read(input);
        var x = left + i * slot + gap;
        draw(svg, 'rect', { x: x, y: top, width: slot - 2 * gap, height: base - top, 'class': 'stem-lane' });
        if (value === null) {
          draw(svg, 'rect', { x: x + 2, y: base - 7, width: slot - 2 * gap - 4, height: 6, 'class': 'stem-ghost' });
        } else if (line) {
          draw(svg, 'circle', { cx: left + (i + 0.5) * slot, cy: up(value), r: 7, 'class': 'stem-handle' + mark(input) });
        } else {
          draw(svg, 'rect', { x: x, y: up(value), width: slot - 2 * gap, height: base - up(value),
            'class': 'stem-column' + mark(input) });
          draw(svg, 'line', { x1: x, x2: x + slot - 2 * gap, y1: up(value), y2: up(value), 'class': 'stem-lid' + mark(input) });
        }
        if (!edges.length) { draw(svg, 'text', { x: left + (i + 0.5) * slot, y: base + 17, 'class': 'stem-tick' }, labels[i]); }
      });
      edges.forEach(function (edge, i) {
        draw(svg, 'text', { x: left + i * slot, y: base + 19, 'class': 'stem-tick' }, edge); // clear of the axis's 0
      });
      axis();
    }

    function drawDots() {
      var r = Math.min(9, dotGap / 2 - 1, slot / 2 - 2);
      inputs.forEach(function (input, i) {
        var value = read(input) || 0;
        var x = left + (i + 0.5) * slot;
        draw(svg, 'rect', { x: left + i * slot + 2, y: top, width: slot - 4, height: base - top, 'class': 'stem-lane' });
        for (var k = 0; k < hi; k++) {
          var on = k < value;
          draw(svg, 'circle', { cx: x, cy: base - (k + 0.5) * dotGap, r: on ? r : 2,
            'class': on ? 'stem-dot' + mark(input) : 'stem-place' });
        }
        draw(svg, 'text', { x: x, y: base + 17, 'class': 'stem-tick' }, labels[i]);
      });
      axis();
    }

    function drawBox() {
      var every = tickStep(hi - lo, 10);
      for (var v = Math.ceil(lo / every) * every; v <= hi + 1e-9; v += every) {
        var x = across(v);
        draw(svg, 'line', { x1: x, x2: x, y1: top + 14, y2: base, 'class': 'stem-grid' });
        draw(svg, 'text', { x: x, y: base + 17, 'class': 'stem-tick' }, String(Math.round(v * 1000) / 1000));
      }
      var at = inputs.map(read);
      var mid = 74;
      var line = function (a, b, y1, y2) { draw(svg, 'line', { x1: across(a), x2: across(b), y1: y1, y2: y2, 'class': 'stem-shape' }); };
      if (at[1] !== null && at[3] !== null) {
        draw(svg, 'rect', { x: Math.min(across(at[1]), across(at[3])), y: mid - 22,
          width: Math.abs(across(at[3]) - across(at[1])), height: 44, 'class': 'stem-box' });
      }
      if (at[0] !== null && at[1] !== null) { line(at[0], at[1], mid, mid); }
      if (at[3] !== null && at[4] !== null) { line(at[3], at[4], mid, mid); }
      if (at[2] !== null) { line(at[2], at[2], mid - 22, mid + 22); }
      axis();
      // the five points, each with its name, in two rows so close values stay apart;
      // names that would still collide move aside, the points stay where their values are
      var names = at.map(function (value) { return value === null ? null : across(clamp(value, lo, hi)); });
      [[0, 2, 4], [1, 3]].forEach(function (row) {
        var here = row.filter(function (i) { return names[i] !== null; })
          .sort(function (a, b) { return names[a] - names[b]; });
        here.forEach(function (i, k) { if (k) { names[i] = Math.max(names[i], names[here[k - 1]] + 30); } });
        for (var k = here.length - 1, most = width - 14; k >= 0; k--, most = names[here[k + 1]] - 30) {
          names[here[k]] = Math.min(names[here[k]], most);
        }
      });
      at.forEach(function (value, i) {
        if (value === null) { return; }
        var x = across(clamp(value, lo, hi));
        var high = i % 2 === 0;
        var y = handleAt(value, i).y;
        draw(svg, 'line', { x1: x, x2: x, y1: mid, y2: y, 'class': 'stem-stalk' });
        draw(svg, 'circle', { cx: x, cy: y, r: 9, 'class': 'stem-handle' + mark(inputs[i]) });
        draw(svg, 'text', { x: names[i], y: high ? y - 14 : y + 22, 'class': 'stem-tick' }, NAMES[i]);
      });
    }

    function sync() {
      var next = inputs.map(read).indexOf(null);
      while (svg.firstChild) { svg.removeChild(svg.firstChild); }
      holder.classList.toggle('stem-locked', locked());
      if (type === 'bars') { drawBars(); } else if (type === 'dots') { drawDots(); } else { drawBox(); }
      hint.textContent = locked() ? '' : line ? t('Drag each point to its height, or type it below.') :
        type === 'bars' ? t('Drag each bar to its height, or type it below.') :
        type === 'dots' ? t('Tap a column to stack dots up to that height. Tap the top dot to remove it.') :
          next < 0 ? t('Drag a point to move it, or type its value below.') :
            t('Tap the graph to place:') + ' ' + NAMES[next];
    }

    function point(e) {
      var box = svg.getBoundingClientRect();
      return { x: (e.clientX - box.left) * width / box.width, y: (e.clientY - box.top) * height / box.height };
    }

    var held = null; // the box being dragged
    var was = null; // and what it held, to put back if the touch turns out to be a scroll
    // where each box plot point's circle is drawn: two rows, taking turns
    function handleAt(value, i) { return { x: across(clamp(value, lo, hi)), y: i % 2 === 0 ? 32 : 116 }; }
    function column(p) { return clamp(Math.floor((p.x - left) / slot), 0, count - 1); }
    function drag(p) {
      if (type === 'box') {
        write(inputs[held], clamp(snap(lo + (p.x - left - 8) / (right - left - 16) * (hi - lo), step), lo, hi));
      } else if (type === 'bars') {
        write(inputs[held], clamp(snap((base - p.y) / (base - top) * hi, step), 0, hi));
      }
      sync();
    }
    if (type === 'dots') {
      // a click, not a press, so a finger scrolling past does not add dots
      svg.addEventListener('click', function (e) {
        if (locked()) { return; }
        var p = point(e);
        // a graph once touched is a whole graph: the other columns are none, not unanswered
        inputs.forEach(function (input) { if (read(input) === null) { write(input, 0); } });
        var i = column(p);
        var k = clamp(Math.ceil((base - p.y) / dotGap), 0, hi);
        write(inputs[i], k === read(inputs[i]) ? Math.max(0, k - 1) : k);
        sync();
      });
    } else {
      svg.addEventListener('pointerdown', function (e) {
        var p = point(e);
        if (locked() || (e.button && e.button !== 0)) { return; }
        e.preventDefault();
        if (type === 'box') {
          var at = inputs.map(read);
          var away = at.map(function (v, i) {
            if (v === null) { return Infinity; }
            var h = handleAt(v, i);
            return Math.sqrt((h.x - p.x) * (h.x - p.x) + (h.y - p.y) * (h.y - p.y));
          });
          var near = away.indexOf(Math.min.apply(null, away));
          var next = at.indexOf(null);
          // while points are missing, a press places the next one unless it lands on a circle
          held = next >= 0 && !(away[near] <= 12) ? next : near;
        } else {
          held = column(p);
        }
        was = read(inputs[held]);
        if (svg.setPointerCapture) { svg.setPointerCapture(e.pointerId); }
        drag(p);
      });
      svg.addEventListener('pointermove', function (e) { if (held !== null) { drag(point(e)); } });
      svg.addEventListener('pointerup', function () { held = null; });
      svg.addEventListener('pointercancel', function () {
        if (held !== null) { write(inputs[held], was); sync(); }
        held = null;
      });
    }

    inputs.forEach(function (input) {
      input.addEventListener('input', sync);
      input.addEventListener('change', sync);
      new MutationObserver(sync).observe(input, { attributes: true, attributeFilter: ['disabled', 'readonly', 'class', 'value'] });
    });
    sync();
    widgets.push({ root: root, sync: sync });
  }

  /* ---------- stem-and-leaf plots ---------- */

  // one answer box per row, holding that row's leaves as a string of digits; "-" is a row with none
  function buildStem(root) {
    var inputs = Array.prototype.slice.call(root.querySelectorAll('input[type="text"]'));
    var a = root.getAttribute('data-stems');
    var stems = a ? a.split('|') : [];
    if (!inputs.length || inputs.length !== stems.length) { return; }
    root.setAttribute('data-stem', '1');
    var hint = make('p', 'stem-hint');
    var table = make('div', 'stem-leaves');
    var pad = make('div', 'stem-pad');
    var chosen = 0;
    var leaves = function (input) { return input.value.replace(/[^0-9]/g, ''); };
    var shut = function (input) { return input.disabled || input.readOnly; };
    function locked() { return inputs.every(shut); }
    function touched() { // a plot once started has no unanswered rows, only empty ones
      inputs.forEach(function (input) { if (!shut(input) && input.value.trim() === '') { write(input, '-'); } });
    }
    function put(digit) {
      var input = inputs[chosen];
      if (shut(input)) { return; }
      touched();
      var now = leaves(input);
      write(input, (digit === null ? now.slice(0, -1) : now + digit) || '-');
      sync();
    }
    var rows = stems.map(function (stem, i) {
      var row = make('button', 'stem-row');
      row.type = 'button';
      row.appendChild(make('span', 'stem-stem', stem));
      var out = row.appendChild(make('span', 'stem-leaf'));
      row.addEventListener('click', function () { chosen = i; sync(); });
      row.addEventListener('keydown', function (e) {
        if (/^[0-9]$/.test(e.key)) { e.preventDefault(); chosen = i; put(e.key); }
        if (e.key === 'Backspace') { e.preventDefault(); chosen = i; put(null); }
      });
      table.appendChild(row);
      return { button: row, out: out };
    });
    var keys = [];
    for (var d = 0; d <= 9; d++) { keys.push(String(d)); }
    keys.push(null);
    var buttons = keys.map(function (key) {
      var button = make('button', 'stem-key', key === null ? '\u232b' : key);
      button.type = 'button';
      if (key === null) { button.setAttribute('aria-label', t('Remove the last leaf')); }
      button.addEventListener('click', function () { put(key); });
      pad.appendChild(button);
      return button;
    });

    function sync() {
      if (shut(inputs[chosen])) {
        var open = inputs.findIndex(function (input) { return !shut(input); });
        if (open >= 0) { chosen = open; }
      }
      rows.forEach(function (row, i) {
        var list = leaves(inputs[i]).split('').join(' ');
        row.out.textContent = list;
        row.button.className = 'stem-row' + (i === chosen && !locked() ? ' stem-on' : '') + mark(inputs[i]);
        row.button.disabled = shut(inputs[i]);
        row.button.setAttribute('aria-pressed', i === chosen ? 'true' : 'false');
        row.button.setAttribute('aria-label', t('Stem') + ' ' + stems[i] + ', ' + t('leaves') + ' ' + (list || t('none')));
      });
      buttons.forEach(function (b) { b.disabled = locked(); });
      pad.hidden = locked();
      hint.textContent = locked() ? '' : t('Pick a row, then add its leaves one digit at a time.');
    }

    root.insertBefore(pad, root.firstChild);
    root.insertBefore(table, pad);
    root.insertBefore(hint, table);
    inputs.forEach(function (input) {
      input.addEventListener('input', sync);
      input.addEventListener('change', sync);
      new MutationObserver(sync).observe(input, { attributes: true, attributeFilter: ['disabled', 'readonly', 'class', 'value'] });
    });
    sync();
    widgets.push({ root: root, sync: sync });
  }

  /* ---------- probability ---------- */

  // Match by visible label, since the engine may shuffle choices separately in every part.
  var regions = ['A only', 'Both', 'B only', 'Neither'];
  function regionIndex(node) {
    return regions.indexOf(node.textContent.trim());
  }

  function probabilityWidget(root, sync, controls) {
    root.setAttribute('data-stem', '1');
    controls.forEach(function (input) {
      watch(input, sync);
      input.addEventListener('input', sync);
    });
    sync();
    widgets.push({ root: root, sync: sync });
  }

  function picks(root) {
    return Array.from(root.querySelectorAll('input[type="radio"], input[type="checkbox"]'));
  }

  // Four disjoint paths, including the outside of both circles. The same geometry works
  // for shading an event, sorting outcomes, and inspecting the values entered below.
  function vennCanvas(activate) {
    var panel = make('div', 'stem-venn-panel');
    var svg = draw(panel, 'svg', { viewBox: '0 0 400 270', role: 'group', 'aria-label': t('Venn diagram') });
    var left = 'M200 26 A106 106 0 1 0 200 202 ';
    var right = 'A106 106 0 1 0 200 26 ';
    var paths = [left + 'A106 106 0 0 1 200 26Z',
      'M200 26 A106 106 0 0 1 200 202 A106 106 0 0 1 200 26Z',
      'M200 202 ' + right + 'A106 106 0 0 1 200 202Z',
      'M1 1 H399 V269 H1 Z ' + left + right + 'Z'];
    var zones = paths.map(function (d, i) {
      var x = [96, 200, 304, 200][i], y = i === 3 ? 244 : 114;
      var g = draw(svg, 'g', { 'class': 'stem-zone', role: 'button', tabindex: 0 });
      draw(g, 'path', { d: d, 'fill-rule': 'evenodd' });
      var title = draw(g, 'text', { x: x, y: y - 5 }, t(regions[i]));
      var value = draw(g, 'text', { x: x, y: y + 17, 'class': 'stem-zone-value' });
      function press() {
        if (g.getAttribute('aria-disabled') !== 'true') { activate(i); }
      }
      g.addEventListener('click', press);
      g.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); press(); }
      });
      return function (detail, pressed, disabled, input) {
        value.textContent = detail;
        title.setAttribute('dy', detail ? 0 : 11);
        g.setAttribute('aria-label', t(regions[i]) + (detail ? ', ' + detail : ''));
        g.setAttribute('aria-disabled', String(disabled));
        g.setAttribute('tabindex', disabled ? '-1' : '0');
        if (pressed !== null) { g.setAttribute('aria-pressed', String(pressed)); }
        if (input) { mirror(input, g); }
      };
    });
    return { panel: panel, zones: zones };
  }

  function shadeVenn(root) {
    var controls = picks(root);
    if (controls.length !== 4 || !controls.every(function (c) { return c.labels.length; })) { return; }
    var ordered = [];
    controls.forEach(function (c) { ordered[regionIndex(c.labels[0])] = c; });
    if (ordered.filter(Boolean).length !== 4) { return; }
    var ui = vennCanvas(function (i) { ordered[i].click(); });
    root.prepend(ui.panel);
    probabilityWidget(root, function () {
      ordered.forEach(function (input, i) {
        ui.zones[i](input.checked ? '✓' : '', input.checked, input.disabled, input);
      });
    }, controls);
  }

  function sortVenn(root) {
    var items = Array.from(root.children).filter(function (el) { return el.querySelector('select'); });
    var selects = items.map(function (el) { return el.querySelector('select'); });
    if (!items.length || !items.every(function (el, i) {
      var options = Array.from(selects[i].options).map(regionIndex);
      return el.querySelector('b') && regions.every(function (_, j) { return options.includes(j); });
    })) { return; }
    var active = -1;
    var selecting = false;
    var tray = make('div', 'stem-outcomes');
    var hint = make('div', 'stem-prob-hint');
    hint.setAttribute('aria-live', 'polite');
    var names = items.map(function (el) { return el.querySelector('b').textContent.trim(); });
    var tiles = selects.map(function (sel, i) {
      sel.setAttribute('data-stem', '1');
      sel.setAttribute('aria-label', names[i]);
      var button = make('button', 'stem-outcome');
      button.type = 'button';
      button.appendChild(make('b', '', names[i]));
      button.appendChild(make('small'));
      button.addEventListener('click', function () { active = i; selecting = true; sync(); });
      tray.appendChild(button);
      return button;
    });
    var ui = vennCanvas(function (j) {
      if (active < 0 || selects[active].disabled) { return; }
      var select = selects[active];
      var option = Array.from(select.options).find(function (o) { return regionIndex(o) === j; });
      selecting = false;
      choose(select, option.value);
      active = selects.findIndex(function (s) { return !s.disabled && !filled(s); });
      sync();
    });
    function sync() {
      if (!selecting || active < 0 || selects[active].disabled) {
        active = selects.findIndex(function (s) { return !s.disabled && !filled(s); });
      }
      var placed = [[], [], [], []];
      selects.forEach(function (sel, i) {
        var dest = sel.selectedIndex < 0 ? -1 : regionIndex(sel.options[sel.selectedIndex]);
        if (dest >= 0) { placed[dest].push(names[i]); }
        tiles[i].lastChild.textContent = dest < 0 ? '—' : t(regions[dest]);
        tiles[i].setAttribute('aria-pressed', String(active === i));
        tiles[i].disabled = sel.disabled;
        mirror(sel, tiles[i]);
      });
      hint.textContent = active >= 0 ? t('Choose a region for') + ' ' + names[active] + '.' :
        (selects.every(function (s) { return s.disabled; }) ? '' : t('Select an outcome to move it.'));
      placed.forEach(function (list, i) {
        var text = list.join(', ');
        ui.zones[i](text.length > (i === 1 ? 8 : 11) ? list.length + ' ' + t('items') : text, null, active < 0);
      });
    }
    var details = make('details', 'stem-prob-details');
    details.appendChild(make('summary', '', t('Edit as a list')));
    items.forEach(function (el) { details.appendChild(el); });
    root.append(tray, hint, ui.panel, details);
    probabilityWidget(root, sync, selects);
  }

  function fillVenn(root) {
    var boxes = Array.from(root.querySelectorAll('input[type="text"], input[data-mq]'));
    if (boxes.length !== 4) { return; }
    var ui = vennCanvas(function (i) {
      var editable = boxes[i].parentNode.querySelector('.mq-editable-field textarea');
      (editable || boxes[i]).focus();
    });
    root.prepend(ui.panel);
    boxes.forEach(function (input, i) { input.setAttribute('aria-label', t(regions[i])); });
    probabilityWidget(root, function () {
      boxes.forEach(function (input, i) {
        var s = input.value.trim();
        ui.zones[i](s.length > 8 ? s.slice(0, 7) + '…' : s || '—', null, input.disabled || input.readOnly, input);
      });
    }, boxes);
  }

  // Preserve the actual fields (including equation editors, marks and tips) in the branches.
  function probabilityTree(root) {
    var nodes = Array.from(root.children).filter(function (el) { return el.matches('div') && el.querySelector('input[type="text"], input[data-mq]'); });
    if (![6, 8].includes(nodes.length) || !nodes.every(function (n) { return n.querySelector('b'); })) { return; }
    var depth = (nodes.length - 2) / 2;
    var panel = make('div', 'stem-tree-grid');
    var lines = draw(panel, 'svg', { viewBox: '0 0 100 100', preserveAspectRatio: 'none', 'aria-hidden': 'true' });
    draw(lines, 'path', { d: 'M27 25 L3 50 L27 75' });
    nodes.forEach(function (el, i) {
      var first = i < 2;
      var parent = Math.floor((i - 2) / depth);
      var row = first ? i * depth + 1 : i - 1;
      el.classList.add('stem-branch');
      el.style.gridRow = row + ' / span ' + (first ? depth : 1);
      el.style.gridColumn = first ? 1 : 2;
      var label = el.querySelector('b').textContent.trim();
      if (!first) {
        draw(lines, 'line', { x1: 34, y1: 25 + 50 * parent, x2: 80, y2: 50 * (row - 0.5) / depth });
        label += ' ' + t('given') + ' ' + nodes[parent].querySelector('b').textContent.trim();
      }
      el.querySelector('input[type="text"], input[data-mq]').setAttribute('aria-label', t('Probability of') + ' ' + label);
      panel.appendChild(el);
    });
    root.prepend(panel);
    root.setAttribute('data-stem', '1');
  }

  function selectCells(root) {
    var controls = picks(root), rows = [], cols = [], grid = new Map();
    if (!controls.length || !controls.every(function (input) {
      var label = input.labels[0];
      var m = label && label.textContent.trim().match(/^([^/]+?)\s*\/\s*([^/]+?)\s*\(([^()]+)\)$/);
      if (!m) { return false; }
      if (!rows.includes(m[1])) { rows.push(m[1]); }
      if (!cols.includes(m[2])) { cols.push(m[2]); }
      grid.set(m[1] + '/' + m[2], { input: input, text: m[3] });
      return true;
    }) || grid.size !== controls.length || grid.size !== rows.length * cols.length || rows.length < 2 || cols.length < 2) { return; }
    var table = make('table', 'stats stem-select-table');
    var head = table.createTHead().insertRow();
    head.appendChild(make('td'));
    cols.forEach(function (col) { head.appendChild(make('th', '', col)).scope = 'col'; });
    var body = table.createTBody();
    rows.forEach(function (row) {
      var tr = body.insertRow();
      tr.appendChild(make('th', '', row)).scope = 'row';
      cols.forEach(function (col) {
        var cell = grid.get(row + '/' + col);
        var b = make('button', 'stem-cell', cell.text);
        b.type = 'button';
        b.setAttribute('aria-label', row + ', ' + col + ', ' + cell.text);
        b.addEventListener('click', function () { cell.input.click(); });
        tr.insertCell().appendChild(b);
        cell.button = b;
      });
    });
    root.prepend(table);
    probabilityWidget(root, function () {
      grid.forEach(function (cell) {
        cell.button.setAttribute('aria-pressed', String(cell.input.checked));
        cell.button.disabled = cell.input.disabled;
        mirror(cell.input, cell.button);
      });
    }, controls);
  }

  function fillTable(table) {
    if (!table.rows.length) { return; }
    table.classList.add('stats');
    table.querySelectorAll('td input[type="text"], td input[data-mq]').forEach(function (input) {
      var cell = input.closest('td');
      var header = table.rows[0].cells[cell.cellIndex];
      if (header) {
        input.setAttribute('aria-label', cell.parentNode.cells[0].textContent.trim() + ', ' + header.textContent.trim());
      }
    });
    alignTable(table);
  }

  // Keep the original radio groups as the actual controls. The two statements
  // reflect the student's choices independently, including an incomplete pair.
  function hypotheses(root) {
    var rows = Array.from(root.querySelectorAll('.stem-relation'));
    var claim = root.querySelector('.stem-claim input[type="text"]');
    var parameters = Array.from(root.querySelectorAll('.stem-parameter input[type="radio"]'));
    var symbols = ['=', '≠', '≥', '<', '≤', '>'];
    var names = [t('Equal to'), t('Not equal to'), t('Greater than or equal to'),
      t('Less than'), t('Less than or equal to'), t('Greater than')];
    var groups = rows.map(function (row) { return orderedPicks(row, symbols); });
    if (rows.length !== 2 || !rows.every(function (row, i) {
      return row.querySelector('.stem-operator') && groups[i] && groups[i][0].type === 'radio';
    }) || groups[0][0].name === groups[1][0].name) { return; }

    // Read the student's selected symbol, even when the options were shuffled
    // or a saved response was restored before MathJax typeset its label.
    var notation = new Map([['mu', 'μ'], ['p', 'p'], ['bar x', 'x̄'], ['hat p', 'p̂']]);
    function parameter() {
      var picked = parameters.find(function (input) { return input.checked; });
      var label = picked && picked.labels[0];
      if (!label) { return; }
      var math = label.querySelector('[data-asciimath]');
      return notation.get(math ? math.dataset.asciimath : label.textContent.split(',')[0].trim().replace(/`/g, ''));
    }
    var statements = rows.map(function (row, i) {
      var op = row.querySelector('.stem-operator');
      var list = groups[i][0].closest('ul.nomark');
      if (list) { list.classList.add('stem-signs'); }
      var lhs = row.querySelector('.stem-symbol');
      var prompt = lhs && lhs.textContent;
      var rhs = claim && row.querySelector('.stem-value');
      var placeholder = rhs && rhs.textContent;
      groups[i].forEach(function (radio, j) {
        if (!radio.hasAttribute('aria-label')) { radio.setAttribute('aria-label', names[j]); }
      });
      return function (symbol) {
        var selected = groups[i].findIndex(function (radio) { return radio.checked; });
        op.textContent = selected < 0 ? '?' : symbols[selected];
        op.classList.toggle('stem-filled', selected >= 0);
        if (lhs) { lhs.textContent = symbol || prompt; }
        if (rhs) { rhs.textContent = claim.value.trim() || placeholder; }
      };
    });
    probabilityWidget(root, function () {
      var symbol = parameter();
      statements.forEach(function (update) { update(symbol); });
    }, groups[0].concat(groups[1], parameters, claim ? [claim] : []));
  }

  /* ---------- continuous distributions ---------- */

  // The area controls draw relative heights only. No answers or probabilities are
  // computed here. The question engine owns the cutoffs, units and grading.
  function densityModel(data, cuts) {
    var kind = data.kind || 'normal';
    var df = plotNumber(data.df), df2 = plotNumber(data.df2), rate = plotNumber(data.rate);
    var mean = plotNumber(data.mean, 0), sd = plotNumber(data.sd, 1);
    var lo, hi, logDensity, labels = [];
    if (!cuts.every(Number.isFinite) || cuts.length > 2 || (cuts.length === 2 && cuts[0] >= cuts[1])) { return; }
    if (kind === 'normal' && sd > 0) {
      lo = mean - 3.6 * sd;
      hi = mean + 3.6 * sd;
      logDensity = function (x) { return -0.5 * Math.pow((x - mean) / sd, 2); };
    } else if (kind === 't' && df > 0) {
      lo = -4.5;
      hi = 4.5;
      logDensity = function (x) { return -0.5 * (df + 1) * Math.log1p(x * x / df); };
    } else if (kind === 'uniform') {
      lo = plotNumber(data.min);
      hi = plotNumber(data.max);
      logDensity = function () { return 0; };
      labels = [lo, hi];
    } else if (kind === 'exponential' && rate > 0) {
      lo = 0;
      hi = 5 / rate;
      logDensity = function (x) { return -rate * x; };
      labels = [0];
    } else if (kind === 'chi' && df > 0) {
      lo = 0;
      hi = df + 4 * Math.sqrt(2 * df);
      logDensity = function (x) { return (df / 2 - 1) * Math.log(x) - x / 2; };
      labels = [0];
    } else if (kind === 'f' && df > 0 && df2 > 0) {
      lo = 0;
      hi = 1 + 4 * Math.sqrt(2 / df + 2 / df2);
      logDensity = function (x) { return (df / 2 - 1) * Math.log(x) - (df + df2) / 2 * Math.log1p(df * x / df2); };
      labels = [0];
    } else { return; }
    if (!Number.isFinite(hi - lo) || !(hi > lo)) { return; }
    if (cuts.length) {
      var pad = (hi - lo) * 0.08;
      if (!labels.length) { lo = Math.min(lo, cuts[0] - pad); }
      if (kind !== 'uniform') { hi = Math.max(hi, cuts[cuts.length - 1] + pad); }
      if (cuts[0] <= lo || cuts[cuts.length - 1] >= hi) { return; }
    }
    var span = hi - lo;
    if (!Number.isFinite(span)) { return; }
    function height(x) {
      if (x === 0 && (kind === 'chi' || kind === 'f')) {
        // The boundary density is zero above two df, finite at two, and
        // singular below two. Approximate only the singular case.
        if (df >= 2) { return df === 2 ? 0 : -Infinity; }
        return logDensity(span / 480);
      }
      return logDensity(x);
    }
    var max = -Infinity;
    for (var i = 0; i <= 240; i++) { max = Math.max(max, height(lo + span * i / 240)); }
    if (!Number.isFinite(max)) { return; }
    return {
      lo: lo, hi: hi, labels: labels,
      y: function (x) { return Math.min(1, Math.exp(height(x) - max)); }
    };
  }

  // Draw each region separately, sharing the exact coordinates at its boundaries.
  function curve(holder, model, cuts, shaded, small) {
    var svg = draw(holder, 'svg', { viewBox: small ? '0 0 300 126' : '0 0 420 204', 'aria-hidden': true });
    var base = small ? 116 : 142, left = small ? 7 : 34, right = small ? 293 : 386;
    var span = model.hi - model.lo;
    function x(v) { return left + (v - model.lo) / span * (right - left); }
    function y(v) { return base - (base - 14) * model.y(v); }
    var edges = [model.lo].concat(cuts, [model.hi]);
    var paths = edges.slice(1).map(function (hi, k) {
      var lo = edges[k];
      var n = Math.max(2, Math.ceil((hi - lo) / span * 180));
      var line = 'M' + x(lo) + ' ' + y(lo);
      for (var i = 1; i <= n; i++) {
        var v = i === n ? hi : lo + (hi - lo) * i / n;
        line += 'L' + x(v).toFixed(2) + ' ' + y(v).toFixed(2);
      }
      var path = draw(svg, 'path', { d: line + 'L' + x(hi) + ' ' + base + 'H' + x(lo) + 'Z', 'class': 'stem-area' });
      path.classList.toggle('stem-shaded', shaded.includes(k));
      draw(svg, 'path', { d: line, 'class': 'stem-curve-line' });
      return path;
    });
    draw(svg, 'path', { d: 'M6 ' + base + 'H' + (left + right - 6), 'class': 'stem-baseline' });
    var last = [-Infinity, -Infinity];
    model.labels.concat(cuts).sort(function (a, b) { return a - b; }).forEach(function (v) {
      var px = x(v);
      draw(svg, 'line', { x1: px, x2: px, y1: Math.min(base - 10, y(v)), y2: base + 5,
        'class': cuts.includes(v) ? 'stem-cutoff' : 'stem-edge' });
      if (small) { return; }
      var label = String(Number(v.toPrecision(7)));
      var half = Math.min(49, label.length * 5.5);
      var center = clamp(px, half + 4, 416 - half);
      var row = center - half < last[0] ? 1 : 0;
      center = Math.max(center, last[row] + half);
      last[row] = center + half + 6;
      var pos = { x: center, y: base + 24 + 23 * row };
      if (label.length > 9) { pos.textLength = 98; pos.lengthAdjust = 'spacingAndGlyphs'; }
      draw(svg, 'text', pos, label);
    });
    return { svg: svg, paths: paths, breaks: cuts.map(x) };
  }

  // Never depend on the engine's shuffled display order. Unexpected labels leave
  // the ordinary radio buttons or checkboxes in place.
  function orderedPicks(root, names) {
    var controls = picks(root);
    if (controls.length !== names.length || controls.some(function (input) {
      return input.type !== controls[0].type || (input.type === 'radio' && input.name !== controls[0].name);
    })) { return; }
    var ordered = names.map(function (name) {
      return controls.find(function (control) {
        return control.labels[0] && control.labels[0].textContent.trim() === name;
      });
    });
    return ordered.every(Boolean) ? ordered : null;
  }

  function pictureButtons(root, holder, names, inputs, preview, areas) {
    var bar = make('div', 'stem-regions');
    var group = inputs[0].closest('[id^=qnwrap]');
    if (group && group.hasAttribute('aria-label')) {
      bar.setAttribute('role', 'group');
      bar.setAttribute('aria-label', group.getAttribute('aria-label'));
    }
    var buttons = inputs.map(function (input, i) {
      var button = make('button', 'stem-region');
      button.type = 'button';
      // The decorative check mark must not change the name when a toggle is pressed.
      button.setAttribute('aria-label', t(names[i]));
      if (preview) { preview(button, i); }
      button.appendChild(make('span', '', t(names[i])));
      button.addEventListener('click', function () { input.click(); });
      bar.appendChild(button);
      return button;
    });
    holder.appendChild(bar);
    root.prepend(holder);
    probabilityWidget(root, function () {
      inputs.forEach(function (input, i) {
        buttons[i].setAttribute('aria-pressed', String(input.checked));
        buttons[i].disabled = input.disabled;
        mirror(input, buttons[i]);
        if (areas) { areas[i].classList.toggle('stem-shaded', input.checked); }
      });
    }, inputs);
  }

  function density(root) {
    var data = root.dataset;
    var cuts = data.cuts === undefined ? [] : data.cuts.split('|').map(function (v) { return plotNumber(v); });
    var model = densityModel(data, cuts);
    if (!model) { return; }
    var holder = make('div', 'stem-curve');
    var shade = { left: [0], right: [cuts.length], middle: [1], tails: [0, 2] };
    if (!picks(root).length) {
      if (!root.querySelector('.stem-plot-alt') || root.querySelector('select, input, textarea')) { return; }
      if (data.shade && (!cuts.length || !Object.hasOwn(shade, data.shade) ||
        ((data.shade === 'middle' || data.shade === 'tails') && cuts.length !== 2))) { return; }
      curve(holder, model, cuts, shade[data.shade] || [], false);
      root.prepend(holder);
      root.dataset.stem = '1';
      return;
    }
    if (!cuts.length || data.shade) { return; }
    var names = cuts.length === 1 ? ['Left', 'Right'] : ['Left', 'Middle', 'Right'];
    var inputs = orderedPicks(root, names);
    if (!inputs) { return; }
    var plot = curve(holder, model, cuts, [], false);
    plot.svg.addEventListener('click', function (e) {
      var box = plot.svg.getBoundingClientRect();
      var px = (e.clientX - box.left) * 420 / box.width;
      var region = plot.breaks.filter(function (v) { return px >= v; }).length;
      if (!inputs[region].disabled) { inputs[region].click(); }
    });
    pictureButtons(root, holder, names, inputs, null, plot.paths);
  }

  function tails(root) {
    var names = ['Left tail', 'Right tail', 'Two tails'];
    var inputs = orderedPicks(root, names);
    var model = densityModel(root.dataset, []);
    if (!inputs || inputs[0].type !== 'radio' || !model) { return; }
    // These are diagrams of direction. There are no numerical critical values.
    var a = model.lo + (model.hi - model.lo) * 0.31;
    var b = model.lo + (model.hi - model.lo) * 0.69;
    if (root.dataset.kind === 'chi' || root.dataset.kind === 'f') {
      var mode = root.dataset.kind === 'chi' ? Math.max(0, Number(root.dataset.df) - 2) : 1;
      a = Math.max(model.hi * 0.055, mode * 0.6);
      b = Math.min(model.hi * 0.87, mode + (model.hi - mode) * 0.32);
    }
    pictureButtons(root, make('div', 'stem-tail-plots'), names, inputs, function (button, i) {
      curve(button, model, [a, b], [[0], [2], [0, 2]][i], true);
    });
  }

  /* ---------- numerical scales ---------- */

  function numberLine(root) {
    var lo = plotNumber(root.dataset.min), hi = plotNumber(root.dataset.max), step = plotNumber(root.dataset.step, 1);
    var n = Math.round((hi - lo) / step);
    var fields = root.querySelectorAll('input[type="text"]');
    if (fields.length !== 1 || !(n > 0 && n <= 200 && step > 0 && Math.abs(n * step - hi + lo) < step * 1e-6)) { return; }
    var input = fields[0];
    var holder = make('div', 'stem-scale');
    var svg = draw(holder, 'svg', { viewBox: '0 0 420 100', 'aria-hidden': true });
    function pos(value) { return 34 + (value - lo) / (hi - lo) * 352; }
    function tickText(value) { return String(Number(value.toPrecision(10))); }
    draw(svg, 'path', { d: 'M34 54H386', 'class': 'stem-baseline' });
    var every = 1;
    while (n / every > 6 || n % every !== 0) { every++; }
    for (var i = 0; i <= n; i++) {
      var at = lo + step * i;
      var big = i % every === 0;
      var x = pos(at);
      if (big || n <= 80 || i % 5 === 0) {
        draw(svg, 'line', { x1: x, x2: x, y1: big ? 44 : 49, y2: big ? 64 : 59, 'class': 'stem-baseline' });
      }
      if (big) { draw(svg, 'text', { x: x, y: 86 }, tickText(Math.abs(at) < step * 1e-6 ? 0 : at)); }
    }
    var group = draw(svg, 'g', {});
    var point = draw(group, 'circle', { cy: 54, r: 11 });
    var value = draw(group, 'text', { y: 27 });
    function sync() {
      var v = read(input);
      group.style.display = v === null || v < lo || v > hi ? 'none' : '';
      if (v !== null) {
        point.setAttribute('cx', pos(v));
        value.setAttribute('x', clamp(pos(v), 44, 376));
        value.textContent = tickText(v);
      }
      holder.classList.toggle('stem-locked', input.disabled || input.readOnly);
      mirror(input, point);
    }
    // Only commit on release. Vertical swipes scroll without changing an answer.
    var pointer = null;
    function indexAt(e) {
      var box = svg.getBoundingClientRect();
      var index = Math.round(n * (((e.clientX - box.left) * 420 / box.width) - 34) / 352);
      return clamp(index, 0, n);
    }
    function preview(e) {
      var v = lo + step * indexAt(e);
      group.style.display = '';
      point.setAttribute('cx', pos(v));
      value.setAttribute('x', clamp(pos(v), 44, 376));
      value.textContent = tickText(Math.abs(v) < step * 1e-6 ? 0 : v);
    }
    svg.addEventListener('pointerdown', function (e) {
      if (pointer !== null || input.disabled || input.readOnly || e.button !== 0) { return; }
      pointer = e.pointerId;
      svg.setPointerCapture(pointer);
      preview(e);
    });
    svg.addEventListener('pointermove', function (e) { if (pointer === e.pointerId) { preview(e); } });
    function cancel(e) { if (pointer === e.pointerId) { pointer = null; sync(); } }
    svg.addEventListener('pointercancel', cancel);
    svg.addEventListener('lostpointercapture', cancel);
    svg.addEventListener('pointerup', function (e) {
      if (pointer !== e.pointerId) { return; }
      pointer = null;
      var v = lo + step * indexAt(e);
      write(input, tickText(Math.abs(v) < step * 1e-6 ? 0 : v));
      sync();
    });
    root.prepend(holder);
    probabilityWidget(root, sync, [input]);
  }

  function interval(root) {
    var boxes = Array.from(root.querySelectorAll('input[type="text"], input[data-mq]'));
    if (boxes.length !== 2) { return; }
    var holder = make('div', 'stem-range');
    var svg = draw(holder, 'svg', { viewBox: '0 0 420 96', 'aria-hidden': true });
    draw(svg, 'path', { d: 'M15 58H405', 'class': 'stem-baseline' });
    var band = draw(svg, 'path', { d: 'M88 58H332', 'class': 'stem-band' });
    var labels = [t('Lower bound'), t('Upper bound')];
    var ends = boxes.map(function (input, i) {
      var x = i ? 332 : 88;
      if (!input.hasAttribute('aria-label') && !input.hasAttribute('aria-labelledby')) {
        input.setAttribute('aria-label', labels[i]);
      }
      return {
        point: draw(svg, 'circle', { cx: x, cy: 58, r: 9 }),
        value: draw(svg, 'text', { x: x, y: 33 })
      };
    });
    var warning = make('div', 'stem-range-warning');
    warning.setAttribute('role', 'status');
    holder.appendChild(warning);
    root.prepend(holder);
    probabilityWidget(root, function () {
      var values = boxes.map(read);
      var complete = !values.includes(null);
      var reversed = complete && values[0] > values[1];
      band.classList.toggle('stem-complete', complete && !reversed);
      warning.textContent = reversed ? t('The lower bound is greater than the upper bound.') : '';
      ends.forEach(function (end, i) {
        end.value.textContent = values[i] === null ? labels[i] : String(Number(values[i].toPrecision(10)));
        end.point.classList.toggle('stem-complete', values[i] !== null);
        mirror(boxes[i], end.point);
      });
    }, boxes);
  }

  /* ---------- scatter plots and residuals ---------- */

  // Leave malformed or incomplete questions in their original table/field form.
  function coordinates(list) {
    if (!list) { return []; }
    var values = list.split('|').map(function (v) { return plotNumber(v); });
    return values.length <= 500 && values.every(Number.isFinite) ? values : [];
  }

  function scatterScale(values, min, max, count) {
    // For a plot students build, only the supplied bounds define the vertical scale.
    var low = values.length ? Math.min.apply(null, values) : plotNumber(min);
    var high = values.length ? Math.max.apply(null, values) : plotNumber(max);
    var pad = (high - low) * 0.08 || Math.abs(low) * 0.1 || 1;
    var lo = plotNumber(min, low - pad), hi = plotNumber(max, high + pad);
    if (!Number.isFinite(hi - lo) || hi <= lo || lo > low || hi < high) { return; }
    var step = tickStep(hi - lo, count);
    if (!(step > 0)) { return; }
    var first = Math.ceil(lo / step - 1e-9);
    var ticks = [];
    for (var i = 0; i <= count && (first + i) * step <= hi + step * 1e-9; i++) {
      ticks.push(Number(((first + i) * step).toPrecision(10)));
    }
    return { lo: lo, hi: hi, ticks: ticks };
  }

  function scatter(root) {
    var data = root.dataset;
    var xs = coordinates(data.x), ys = coordinates(data.y);
    var fields = Array.from(root.querySelectorAll('input[type="text"]'));
    var build = data.y === undefined;
    var given = data.slope !== undefined || data.intercept !== undefined;
    var fit = !build && fields.length === 2;
    var slope = plotNumber(data.slope), intercept = plotNumber(data.intercept);
    var step = plotNumber(data.step);
    var n = (plotNumber(data.ymax) - plotNumber(data.ymin)) / step;
    if (xs.length < 2 || picks(root).length || root.querySelector('select, textarea')) { return; }
    if (build) {
      if (given || xs.length > 12 || xs.length !== fields.length || new Set(xs).size !== xs.length ||
        !(step > 0 && n >= 1 && n <= 100.000001 && Math.abs(n - Math.round(n)) < 1e-6)) { return; }
      n = Math.round(n);
    } else if (xs.length !== ys.length || (fields.length && !fit) ||
      (given && (fit || !Number.isFinite(intercept) || !Number.isFinite(slope)))) { return; }
    var xScale = scatterScale(xs, data.xmin, data.xmax, 5);
    var yScale = scatterScale(ys, data.ymin, data.ymax, 5);
    if (!xScale || !yScale) { return; }

    var holder = make('div', 'stem-scatter-plot');
    var left = 80, right = 422, top = 16, bottom = 243;
    var width = 460, height = 290;
    function X(value) { return left + (value - xScale.lo) * (right - left) / (xScale.hi - xScale.lo); }
    function Y(value) { return bottom - (value - yScale.lo) * (bottom - top) / (yScale.hi - yScale.lo); }
    // HTML captions can wrap independently of the SVG, including on narrow displays.
    holder.appendChild(make('div', 'stem-y-caption', data.ylabel || 'y'));
    var svg = draw(holder, 'svg', { viewBox: '0 0 ' + width + ' ' + height, 'aria-hidden': true });
    holder.appendChild(make('div', 'stem-x-caption', data.xlabel || 'x'));
    function segment(parent, cls, x1, y1, x2, y2) {
      return draw(parent, 'line', { 'class': cls, x1: x1, x2: x2, y1: y1, y2: y2 });
    }
    function tick(v, x, y, cls) {
      var label = draw(svg, 'text', { 'class': cls, x: x, y: y }, String(v));
      if (String(v).length > 6) {
        label.setAttribute('textLength', '61');
        label.setAttribute('lengthAdjust', 'spacingAndGlyphs');
      }
    }
    var labels = xs.slice().sort(function (a, b) { return a - b; });
    if (!build || !labels.every(function (v, i) {
      return i === 0 || X(v) - X(labels[i - 1]) >= 13 * Math.max(String(v).length, String(labels[i - 1]).length) + 5;
    })) { labels = xScale.ticks; }
    labels.forEach(function (v) {
      segment(svg, 'stem-grid-line', X(v), top, X(v), bottom);
      tick(v, X(v), bottom + 32, 'stem-x-tick');
    });
    yScale.ticks.forEach(function (v) {
      segment(svg, 'stem-grid-line', left, Y(v), right, Y(v));
      tick(v, left - 10, Y(v) + 6, 'stem-y-tick');
    });
    segment(svg, 'stem-baseline', left, top, left, bottom);
    segment(svg, 'stem-baseline', left, bottom, right, bottom);

    var line, gaps, toggle;
    if (given || fit) {
      line = segment(svg, 'stem-fit-line', 0, 0, 0, 0);
      gaps = xs.map(function (x, i) { return segment(svg, 'stem-residual', X(x), Y(ys[i]), X(x), 0); });
      toggle = make('button', 'stem-show-residuals', t('Show residuals'));
      toggle.type = 'button';
      toggle.setAttribute('aria-label', toggle.textContent);
      toggle.setAttribute('aria-pressed', 'false');
      toggle.addEventListener('click', function () {
        toggle.setAttribute('aria-pressed', String(toggle.getAttribute('aria-pressed') !== 'true'));
        sync();
      });
      holder.appendChild(toggle);
    }
    var points = xs.map(function (x, i) {
      if (build) { segment(svg, 'stem-point-guide', X(x), top, X(x), bottom); }
      var point = draw(svg, 'circle', { cx: X(x), cy: build ? bottom : Y(ys[i]), r: build ? 8 : 5 });
      if (!build) { draw(point, 'title', {}, '(' + x + ', ' + ys[i] + ')'); }
      return point;
    });
    function syncLine(a, b) {
      var valid = Number.isFinite(a) && Number.isFinite(b);
      var show = valid && toggle.getAttribute('aria-pressed') === 'true';
      toggle.disabled = !valid;
      // Intersect the line with the plot in data units before mapping it to pixels.
      var lo = xScale.lo, hi = xScale.hi;
      if (valid && b !== 0) {
        var x1 = (yScale.lo - a) / b, x2 = (yScale.hi - a) / b;
        lo = Math.max(lo, Math.min(x1, x2));
        hi = Math.min(hi, Math.max(x1, x2));
      }
      var visible = valid && (b === 0 ? a >= yScale.lo && a <= yScale.hi : lo <= hi);
      line.style.display = visible ? '' : 'none';
      if (visible) {
        line.setAttribute('x1', X(lo));
        line.setAttribute('x2', X(hi));
        line.setAttribute('y1', Y(clamp(a + b * lo, yScale.lo, yScale.hi)));
        line.setAttribute('y2', Y(clamp(a + b * hi, yScale.lo, yScale.hi)));
      }
      gaps.forEach(function (gap, i) {
        gap.style.display = show ? '' : 'none';
        if (show) { gap.setAttribute('y2', Y(clamp(a + b * xs[i], yScale.lo, yScale.hi))); }
      });
    }
    var hint, pointer = null, active;
    function locked(input) { return input.disabled || input.readOnly; }
    function sync() {
      if (build) {
        fields.forEach(function (input, i) {
          var v = read(input);
          var inRange = v !== null && v >= yScale.lo && v <= yScale.hi;
          points[i].style.display = inRange ? '' : 'none';
          if (inRange) { points[i].setAttribute('cy', Y(v)); }
          mirror(input, points[i]);
        });
        var allLocked = fields.every(locked);
        holder.classList.toggle('stem-locked', allLocked);
        hint.hidden = allLocked;
        hint.textContent = t('Tap or drag on a guide, or enter each height below.');
      } else if (fit || given) {
        syncLine(fit ? read(fields[0]) : intercept, fit ? read(fields[1]) : slope);
      }
    }
    if (build) {
      holder.classList.add('stem-place-points');
      hint = make('div', 'stem-scatter-hint');
      holder.appendChild(hint);
      // Pick the nearest guide once. Horizontal drift while dragging cannot edit a neighbor.
      function preview(e) {
        var rect = svg.getBoundingClientRect();
        var py = (e.clientY - rect.top) * height / rect.height;
        var index = clamp(Math.round(n * (bottom - py) / (bottom - top)), 0, n);
        var value = yScale.lo + step * index;
        value = Math.abs(value) < step * 1e-8 ? 0 : Number(value.toPrecision(12));
        points[active].style.display = '';
        points[active].setAttribute('cy', Y(value));
        hint.textContent = '(' + xs[active] + ', ' + value + ')';
        return String(value);
      }
      svg.addEventListener('pointerdown', function (e) {
        if (pointer !== null || e.button !== 0) { return; }
        var rect = svg.getBoundingClientRect();
        var px = (e.clientX - rect.left) * width / rect.width;
        var py = (e.clientY - rect.top) * height / rect.height;
        if (px < left - 12 || px > right + 12 || py > bottom + 12) { return; }
        active = 0;
        xs.forEach(function (x, i) {
          if (Math.abs(px - X(x)) < Math.abs(px - X(xs[active]))) { active = i; }
        });
        if (locked(fields[active])) { return; }
        pointer = e.pointerId;
        svg.setPointerCapture(pointer);
        preview(e);
      });
      svg.addEventListener('pointermove', function (e) { if (pointer === e.pointerId) { preview(e); } });
      function cancel(e) { if (pointer === e.pointerId) { pointer = null; sync(); } }
      svg.addEventListener('pointercancel', cancel);
      svg.addEventListener('lostpointercapture', cancel);
      svg.addEventListener('pointerup', function (e) {
        if (pointer !== e.pointerId) { return; }
        pointer = null;
        write(fields[active], preview(e));
        sync();
      });
    }
    root.prepend(holder);
    probabilityWidget(root, sync, fields);
  }

  /* ---------- lists of choices as cards ---------- */

  // ASCIIsvg draws in pixels. Give its static graphs a coordinate system so
  // they can shrink with the question or choice card without clipping axes.
  function fitStaticGraph(svg) {
    var width = Number(svg.getAttribute('width')), height = Number(svg.getAttribute('height'));
    if (!(width > 0 && height > 0 && Number.isFinite(width) && Number.isFinite(height))) { return; }
    svg.setAttribute('viewBox', '0 0 ' + width + ' ' + height);
    svg.classList.add('stem-static-graph');
  }

  function choiceCards(ul) {
    var items = Array.prototype.slice.call(ul.children);
    if (!items.length || !items.every(function (li) {
      var box = li.firstElementChild;
      return box && box.matches('input[type="radio"], input[type="checkbox"]');
    })) { return; }
    ul.classList.add('stem-cards');
    if (items.every(function (li) { return li.querySelector('svg, img, canvas, table, embed[type="image/svg+xml"]'); })) {
      ul.classList.add('stem-pictures');
    }
    items.forEach(function (li) { // the whole card picks it, not only the words
      li.addEventListener('click', function (e) {
        if (e.target === li) { li.firstElementChild.click(); }
      });
    });
  }

  /* ---------- start ---------- */

  function each(root, selector, fn) {
    root.querySelectorAll(selector).forEach(function (el) {
      try {
        fn(el);
      } catch (e) { // the plain control is still there to use
        if (window.console) { window.console.error(e); }
      }
    });
  }

  function enhance() {
    var d = document;
    each(d, '[id^="qnwrap"]:not([data-stem])', buildMatching);
    each(d, '.question .stem-hypotheses:not([data-stem])', hypotheses);
    each(d, '.question div.stem-scatter:not([data-stem])', scatter);
    each(d, '.question div.stem-density:not([data-stem])', density);
    each(d, '.question div.stem-tail:not([data-stem])', tails);
    each(d, '.question div.stem-axis:not([data-stem])', numberLine);
    each(d, '.question div.stem-interval:not([data-stem])', interval);
    each(d, '.question .stem-venn:not([data-stem])', shadeVenn);
    each(d, '.question .stem-sortvenn:not([data-stem])', sortVenn);
    each(d, '.question .stem-fillvenn:not([data-stem])', fillVenn);
    each(d, '.question .stem-probtree:not([data-stem])', probabilityTree);
    each(d, '.question .stem-cells:not([data-stem])', selectCells);
    each(d, '.question .stem-contingency:not([data-stem])', fillTable);
    each(d, '.question select[name^="qn"]:not([data-stem])', buildChoice);
    each(d, '.question .stem-graph:not([data-stem])', buildGraph);
    each(d, '.question svg[data-script][data-noexplore][width][height]:not([viewBox])', fitStaticGraph);
    each(d, '.question ul.nomark:not([data-stem])', chipList);
    each(d, 'table.stats:not([data-stem])', alignTable);
    each(d, '.question-part-points:not([data-stem])', placeUnit);
  }

  function syncAll() {
    widgets = widgets.filter(function (w) { return document.contains(w.root); });
    widgets.forEach(function (w) { w.sync(); });
  }

  var queued = false;
  function soon() {
    if (queued) { return; }
    queued = true;
    window.setTimeout(function () {
      queued = false;
      enhance();
    }, 0);
  }

  document.documentElement.classList.add('stemui');

  // the player fills saved answers in here, without events, so look again afterwards
  if (window.imathasAssess && window.imathasAssess.init) {
    var init = window.imathasAssess.init;
    window.imathasAssess.init = function () {
      var result = init.apply(this, arguments);
      enhance();
      syncAll();
      return result;
    };
  }

  function start() {
    new MutationObserver(soon).observe(document.body, { childList: true, subtree: true });
    enhance();
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
  } else {
    start();
  }
})();
