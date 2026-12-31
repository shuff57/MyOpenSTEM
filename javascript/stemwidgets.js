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
    var reversible = ordinaryAnswer(select);
    if (reversible) { group.classList.add('stem-reversible'); }
    options.forEach(function (o) {
      var pill = make('span', 'stem-pill');
      pill.appendChild(make('span', 'stem-text', o.textContent.trim()));
      pill.addEventListener('click', function () {
        choose(select, reversible && select.value === o.value ? 'NA' : o.value);
      });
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
        var on = select.value === options[k].value;
        pill.classList.toggle('stem-on', on);
        if (reversible) { pill.title = on ? t('Choose again to clear') : ''; }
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
    tableProgress(table);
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
    // The player's change handler compares with the value recorded on focus.
    // A graphical edit (especially Clear) can occur without focusing the box.
    input.setAttribute('data-lastval', input.value);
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

  // Link to the learner's input, never a key or a field in a neighboring question.
  function sourceElement(root, name) {
    if (!name) { return; }
    var sources = Array.from(root.closest('.question').querySelectorAll('[data-source]')).filter(function (el) {
      return el.dataset.source === name;
    });
    return sources.length === 1 ? sources[0] : null;
  }

  function sourceFields(root, name) {
    var el = sourceElement(root, name);
    return el ? Array.from(el.querySelectorAll('input[type="text"]')) : [];
  }

  function numberFields(root) {
    var fields = root.querySelectorAll('.stem-value input[type="text"]');
    return Array.from(fields.length ? fields : root.querySelectorAll('input[type="text"]'));
  }

  function action(parent, name, cls, click) {
    var b = make('button', cls, name);
    b.type = 'button';
    b.addEventListener('click', click);
    parent.appendChild(b);
    return b;
  }

  function optionLabel(input) {
    var label = input.labels[0];
    if (!label) { return ''; }
    var math = label.querySelector('[data-asciimath], [data-original], math[title]');
    var text = math && (math.dataset.asciimath || math.dataset.original || math.getAttribute('title'));
    return (text || label.textContent).replace(/`/g, '').trim();
  }

  // The outcome travels with its checkbox through shuffling. In particular, a
  // missing count or an implausible distractor must never disappear from a plot.
  function events(root) {
    var data = root.dataset, view = data.view, inputs = picks(root), n = inputs.length;
    var labels = inputs.map(optionLabel);
    if (!['counts', 'spinner', 'die', 'coins', 'grid', 'tiles'].includes(view) ||
        n < 2 || n > 36 || labels.includes('') || new Set(labels).size !== n ||
        inputs.some(function (box) { return box.type !== 'checkbox' || box.name.split('[')[0] !== inputs[0].name.split('[')[0]; })) { return; }
    var items = inputs.map(function (box, i) {
      var label = labels[i], number = plotNumber(label.replace(/^x\s*=\s*/i, ''));
      return { box: box, label: label, number: number };
    });
    if (view === 'counts' || view === 'die') {
      if (!items.every(function (item) { return Number.isFinite(item.number); }) ||
          new Set(items.map(function (item) { return item.number; })).size !== n) { return; }
      items.sort(function (a, b) { return a.number - b.number; });
      if (view === 'die' && items.some(function (item, i) { return item.number !== i + 1; })) { return; }
    } else if (view === 'coins') {
      if (![4, 8].includes(n) || !labels.every(function (l) { return /^[HT]+$/.test(l) && l.length === Math.log2(n); })) { return; }
      items.sort(function (a, b) { return a.label.localeCompare(b.label); });
    } else if (data.order) {
      var order = data.order.split('|');
      if (order.length !== n || labels.some(function (label) { return !order.includes(label); })) { return; }
      items.sort(function (a, b) { return order.indexOf(a.label) - order.indexOf(b.label); });
    }
    var details = data.details && data.details.split('|');
    var heights = sourceFields(root, data.heightsFrom);
    var lambda = sourceFields(root, data.lambdaFrom);
    var trials = sourceFields(root, data.trialsFrom), chance = sourceFields(root, data.chanceFrom);
    var models = [heights, lambda, trials].filter(function (a) { return a.length; }).length;
    if ((details && (!data.order || details.length !== n)) || (view === 'spinner' && n > 12) ||
        models > 1 || (models && view !== 'counts') ||
        (data.heightsFrom && heights.length !== n) || (data.lambdaFrom && lambda.length !== 1) ||
        ((data.trialsFrom || data.chanceFrom) && (trials.length !== 1 || chance.length !== 1))) { return; }

    var panel = make('div', 'stem-event-panel stem-editor');
    var group = make('div', 'stem-event-options');
    if (!['counts', 'coins', 'grid'].includes(view)) {
      group.style.setProperty('--sw-wide', n <= 6 ? n : Math.ceil(n / 2));
      group.style.setProperty('--sw-compact', n <= 5 ? n : (n % 3 === 0 ? 3 : Math.ceil(n / 2)));
    }
    panel.setAttribute('role', 'group');
    panel.setAttribute('aria-label', data.label || t('Select outcomes'));
    var steps = view === 'counts' && (heights.length || lambda.length || trials.length);
    var graphic;
    if (view === 'spinner') {
      graphic = draw(panel, 'svg', { viewBox: '-110 -110 220 220', 'aria-hidden': true });
      draw(graphic, 'circle', { r: 100, 'class': 'stem-wheel' });
    }
    panel.appendChild(group);
    if (view === 'coins') {
      var tree = draw(group, 'svg', { viewBox: '0 0 100 100', preserveAspectRatio: 'none', 'aria-hidden': true });
      // A leaf for each complete sequence, sharing the prefix up to each fork.
      for (var depth = 1; depth <= Math.log2(n); depth++) {
        var nodes = Math.pow(2, depth);
        for (var child = 0; child < nodes; child++) {
          var x = 94 * depth / Math.log2(n);
          var y = 100 * (child + 0.5) / nodes;
          var parent = 100 * (2 * Math.floor(child / 2) + 1) / nodes;
          draw(tree, 'path', { d: 'M' + (x - 94 / Math.log2(n)) + ' ' + parent + 'L' + x + ' ' + y });
        }
      }
    }
    items.forEach(function (item, i) {
      var b = action(group, '', 'stem-pick', function () { item.box.click(); });
      b.setAttribute('aria-label', item.label + (details ? ', ' + details[i] : ''));
      item.button = b;
      if (view === 'spinner') {
        var delta = 2 * Math.PI / n;
        function xy(a, r) { return (r * Math.sin(a)) + ' ' + (-r * Math.cos(a)); }
        item.wedge = draw(graphic, 'path', { d: 'M0 0L' + xy(delta * i, 100) + 'A100 100 0 0 1 ' + xy(delta * (i + 1), 100) + 'Z' });
        var mid = delta * (i + 0.5);
        draw(graphic, 'text', { x: 66 * Math.sin(mid), y: 66 * -Math.cos(mid) + 6 }, item.label);
        item.wedge.addEventListener('click', function () { b.click(); });
      }
      if (view === 'die' && n <= 6) {
        var face = draw(b, 'svg', { viewBox: '0 0 40 40', 'aria-hidden': true });
        ['4', '26', '246', '0268', '02468', '023568'][i].split('').forEach(function (dot) {
          draw(face, 'circle', { cx: 8 + (dot % 3) * 12, cy: 8 + Math.floor(dot / 3) * 12, r: 3.4 });
        });
      }
      if (view === 'counts') {
        var track = make('span', steps ? 'stem-event-track' : 'stem-event-tick');
        item.bar = make('span');
        track.appendChild(item.bar);
        b.appendChild(track);
      }
      b.appendChild(make('span', '', view === 'counts' ? String(item.number) : item.label));
      if (details) { b.appendChild(make('strong', '', details[i])); }
    });
    if (view === 'spinner') { draw(graphic, 'circle', { r: 6, 'class': 'stem-hub' }); }
    var info = make('div', 'stem-event-note');
    panel.appendChild(info);
    root.prepend(panel);
    // Relative heights only. Do not compute a selected total or give a value
    // for a probability that is itself a separate response.
    // Compare on a log scale. Starting a recurrence at P(X=0) can round
    // every column to zero even for ordinary counts near the mean.
    function logWeight(item, i) {
      if (heights.length) {
        var height = read(heights[i]);
        return height !== null && height >= 0 ? Math.log(height) : null;
      }
      var k = item.number;
      if (!Number.isInteger(k) || k < 0 || k > 500) { return null; }
      var m = lambda.length ? read(lambda[0]) : read(trials[0]);
      var p = chance.length ? read(chance[0]) : 0;
      if (!(m > 0 && m <= 500)) { return null; }
      var w;
      if (lambda.length) {
        w = k * Math.log(m);
        for (var j = 2; j <= k; j++) { w -= Math.log(j); }
      } else {
        if (!Number.isInteger(m) || p === null || p < 0 || p > 1) { return null; }
        if (k > m || p === 0 || p === 1) { return k === m * p ? 0 : -Infinity; }
        w = k * Math.log(p) + (m - k) * Math.log1p(-p);
        for (var r = 1; r <= k; r++) { w += Math.log((m - r + 1) / r); }
      }
      return w;
    }
    probabilityWidget(root, function () {
      var weights = steps ? items.map(logWeight) : [];
      var max = Math.max.apply(null, weights.filter(Number.isFinite));
      items.forEach(function (item, i) {
        var b = item.button, box = item.box;
        b.disabled = box.disabled;
        b.setAttribute('aria-pressed', String(box.checked));
        mirror(box, b);
        if (item.wedge) { item.wedge.classList.toggle('stem-selected', box.checked); }
        if (steps) {
          item.bar.style.height = (Number.isFinite(weights[i]) ? 100 * Math.exp(weights[i] - max) : 0) + '%';
          item.bar.parentNode.classList.toggle('stem-missing', weights[i] === null);
        }
      });
      info.textContent = steps ? (weights.every(function (w) { return w === null; }) ?
        t('Enter your values above to see the relative heights.') : t('Relative heights from your entries. Select all that apply.')) :
        view === 'counts' ? t('Offered values in order, equally spaced.') : '';
    }, inputs.concat(heights, lambda, trials, chance));
  }

  // The table stays in reading order. Each response edits a single bar or
  // right-continuous step. Neither a final height nor a total is inferred.
  function series(root) {
    var data = root.dataset, steps = data.type === 'steps', shared = data.shared === '1';
    var boxes = numberFields(root);
    var xs = Array.from(root.querySelectorAll('.stem-x input[type="text"]'));
    var labels = data.labels ? data.labels.split('|') : [];
    var n = xs.length || labels.length, hi = plotNumber(data.max), step = plotNumber(data.step);
    var count = Math.round(hi / step), active = 0, drag = null;
    var observed = (data.observed || '').split(',').filter(Boolean).map(function (s) {
      if (s[0] !== '@') { return plotNumber(s); }
      var sources = sourceFields(root, s.slice(1));
      return sources.length === 1 ? sources[0] : NaN;
    });
    var given = data.cumulative && data.cumulative.split(',').map(function (s) { return plotNumber(s); });
    if ((!steps && data.type !== 'bars') || n < 2 || n > 12 || labels.includes('') ||
        (xs.length && labels.length) || (shared && steps) || boxes.length !== (shared ? 1 : n) ||
        !(hi > 0 && step > 0 && count >= 1 && count <= 1e7 && Math.abs(hi / step - count) < 1e-6) ||
        boxes.some(function (box) { return box.hasAttribute('data-mq') || xs.includes(box); }) ||
        (observed.length && (steps || observed.length !== n || observed.some(function (v) { return typeof v === 'number' && !(v >= 0 && v <= hi); }))) ||
        (given && (steps || observed.length || given.length !== n || given.some(function (v, i) { return !(v >= 0 && v <= hi) || (i && v < given[i - 1]); })))) { return; }
    var panel = make('div', 'stem-range stem-editor stem-series-panel');
    var head = make('div', 'stem-editor-head');
    var hint = make('span', 'stem-editor-help');
    var bar = make('div', 'stem-adjust');
    var info = make('div', 'stem-range-warning');
    info.setAttribute('role', 'status');
    head.appendChild(hint);
    panel.appendChild(head);
    var clear = action(head, t('Clear'), 'stem-clear', function () {
      drag = null;
      boxes.forEach(function (b) { write(b, null); });
      sync();
    });
    var frame = make('div', 'stem-series-frame');
    panel.append(frame, bar, info);
    var width = Math.max(350, 70 + 46 * n), start = 54, bottom = 193, top = 18;
    var slot = (width - start - 12) / n;
    var svg = draw(frame, 'svg', { viewBox: '0 0 ' + width + ' 230', 'aria-hidden': true });
    // Keep a whole week in view on a phone. Wider tables scroll inside the
    // plot so the answer controls and table remain on screen.
    svg.style.minWidth = (n > 7 ? 40 * n + 54 : 218) + 'px';
    function locked(i) { return boxes[i].disabled || boxes[i].readOnly; }
    function label(i) {
      if (shared) { return t('Each category'); }
      if (!xs.length) { return labels[i]; }
      var v = read(xs[i]);
      return v === null ? t('Row') + ' ' + (i + 1) : String(v);
    }
    function display(i) {
      if (!xs.length) { return labels[i]; }
      return read(xs[i]) === null ? '—' : String(read(xs[i]));
    }
    function x(i) { return start + (i + 0.5) * slot; }
    function y(v) { return bottom - (bottom - top) * clamp(v / hi, 0, 1); }
    function value(k) { return String(Number((clamp(k, 0, count) * step).toPrecision(12))); }
    function update(i, delta) {
      if (locked(i)) { return; }
      var v = read(boxes[i]);
      var k = v === null ? (delta > 0 ? 0 : count) : Math.round(v / step) + delta;
      write(boxes[i], value(k));
      focus(i);
    }
    function focus(i) { active = i; sync(); }
    function segment(parent, i, height, cls) {
      var a = x(i), b = Math.min(x(i + 1), width - 6);
      draw(parent, 'path', { d: 'M' + a + ' ' + y(height) + 'H' + b, 'class': cls });
      draw(parent, 'circle', { cx: a, cy: y(height), r: 4, 'class': cls + ' stem-closed' });
      if (i + 1 < n) { draw(parent, 'circle', { cx: b, cy: y(height), r: 4, 'class': cls }); }
    }
    var less = action(bar, '−', 'stem-less', function () { update(active, -1); });
    var current = action(bar, '', 'stem-end', function () { boxes[active].focus(); });
    var more = action(bar, '+', 'stem-more', function () { update(active, 1); });
    current.addEventListener('keydown', function (e) {
      var delta = stepKey(e);
      if (!delta || locked(active)) { return; }
      e.preventDefault();
      update(active, delta);
    });
    var ticks = draw(svg, 'g', {});
    for (var line = 0; line <= 4; line++) {
      var v = hi * line / 4;
      draw(ticks, 'path', { d: 'M' + start + ' ' + y(v) + 'H' + (width - 12), 'class': line ? 'stem-grid-line' : 'stem-baseline' });
      draw(ticks, 'text', { x: start - 8, y: y(v) + 5, 'class': 'stem-height' }, Number(v.toPrecision(5)));
    }
    var plot = draw(svg, 'g', {});
    function paint(values, selected) {
      plot.replaceChildren();
      var outside = false;
      if (!shared) {
        draw(plot, 'rect', { x: x(selected) - slot * 0.47, y: top - 6, width: slot * 0.94, height: bottom - top + 6, rx: 5, 'class': 'stem-current-slot' });
      }
      for (var i = 0; i < n; i++) {
        var ix = shared ? 0 : i, val = values[ix], chosen = ix === selected;
        var center = x(i), barWidth = slot * (observed.length ? 0.34 : 0.63);
        if (observed.length) {
          var seen = typeof observed[i] === 'number' ? observed[i] : read(observed[i]);
          if (seen !== null) {
            draw(plot, 'rect', { x: center - barWidth - 1, y: y(seen), width: barWidth, height: bottom - y(seen), 'class': 'stem-observed' });
          }
        }
        if (val !== null) {
          outside = outside || val < 0 || val > hi;
          var cls = 'stem-height-value' + mark(boxes[ix]);
          if (steps) {
            segment(plot, i, val, cls);
          } else {
            var a = center + (observed.length ? 1 : -barWidth / 2);
            draw(plot, 'rect', { x: a, y: y(val), width: barWidth, height: bottom - y(val), rx: 2, 'class': cls });
            draw(plot, 'path', { d: 'M' + a + ' ' + y(val) + 'h' + barWidth, 'class': cls });
          }
        } else {
          draw(plot, 'path', { d: 'M' + (center - 6) + ' ' + (bottom - 8) + 'h12m-6 -6v12', 'class': 'stem-empty-height' });
        }
        var name = display(i);
        draw(plot, 'text', { x: center, y: 216, 'class': chosen ? 'stem-reference' : '' }, name.length > 6 ? String(i + 1) : name);
      }
      if (given) { given.forEach(function (v, j) { segment(plot, j, v, 'stem-given-step'); }); }
      current.textContent = label(selected) + '  ·  ' + (values[selected] === null ? '—' : values[selected]);
      info.textContent = outside ? t('A value is outside the scale.') : '';
    }
    function sync() {
      if (locked(active)) { active = Math.max(0, boxes.findIndex(function (_, i) { return !locked(i); })); }
      var values = boxes.map(read), fixed = locked(active);
      panel.classList.toggle('stem-locked', fixed);
      hint.textContent = fixed ? t('Submitted values') : steps ? t('Set each step at its left endpoint.') :
        shared ? t('Drag to set a common height.') : t('Tap or drag to set each height.');
      current.disabled = fixed;
      clear.disabled = !boxes.some(function (box, i) { return !locked(i) && box.value !== ''; });
      less.disabled = fixed || (values[active] !== null && values[active] <= 0);
      more.disabled = fixed || (values[active] !== null && values[active] >= hi);
      less.setAttribute('aria-label', t('Decrease') + ' ' + label(active) + ' ' + t('by') + ' ' + step);
      more.setAttribute('aria-label', t('Increase') + ' ' + label(active) + ' ' + t('by') + ' ' + step);
      paint(values, active);
    }
    function preview(e) {
      var rect = svg.getBoundingClientRect();
      var h = (e.clientY - rect.top) * 230 / rect.height;
      var values = boxes.map(read);
      drag.value = value(Math.round(count * (bottom - h) / (bottom - top)));
      values[drag.i] = Number(drag.value);
      paint(values, drag.i);
    }
    svg.addEventListener('pointerdown', function (e) {
      if (drag || e.button !== 0) { return; }
      var rect = svg.getBoundingClientRect();
      var pos = (e.clientX - rect.left) * width / rect.width;
      var i = shared ? 0 : clamp(Math.floor((pos - start) / slot), 0, n - 1);
      if (locked(i) || pos < start) { return; }
      if ((e.clientY - rect.top) * 230 > (bottom + 7) * rect.height) { focus(i); return; }
      drag = { id: e.pointerId, i: i };
      svg.setPointerCapture(e.pointerId);
      preview(e);
    });
    svg.addEventListener('pointermove', function (e) { if (drag && drag.id === e.pointerId) { preview(e); } });
    svg.addEventListener('pointerup', function (e) {
      if (!drag || drag.id !== e.pointerId) { return; }
      preview(e);
      var d = drag;
      drag = null;
      write(boxes[d.i], d.value);
      focus(d.i);
    });
    function cancel(e) { if (drag && drag.id === e.pointerId) { drag = null; sync(); } }
    svg.addEventListener('pointercancel', cancel);
    svg.addEventListener('lostpointercapture', cancel);
    boxes.forEach(function (box, i) { box.addEventListener('focus', function () { focus(i); }); });
    if (observed.length || given) {
      var key = make('div', 'stem-series-key');
      key.append(make('span', '', given ? t('Given cumulative probability') : t('Observed')),
        make('span', '', given ? t('Your probabilities') : t('Your expected counts')));
      panel.insertBefore(key, bar);
    }
    root.prepend(panel);
    probabilityWidget(root, sync, boxes.concat(xs, observed.filter(function (el) { return typeof el !== 'number'; })));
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

  // A worked solution compares two normal models on the same axes. Keep these
  // controls independent of the graded plots, even when the answers are locked.
  var curvePanelId = 0;
  function curvePair(root) {
    if (root.querySelector('input, select, textarea, button')) { return; }
    var panels = Array.from(root.querySelectorAll(':scope > div.stem-density'));
    if (panels.length !== 2 || (panels[0].dataset.label || '').trim() === (panels[1].dataset.label || '').trim()) { return; }
    var models = panels.map(function (panel) {
      var d = panel.dataset;
      var caption = panel.querySelector('.stem-plot-alt');
      if (d.kind !== 'normal' || d.bounds !== undefined || !d.label || !d.label.trim() ||
          !caption || !caption.textContent.trim()) { return; }
      var cuts = d.cuts === undefined ? [] : d.cuts.split('|').map(function (v) { return plotNumber(v); });
      var shape = densityModel(d, cuts);
      var side = d.shade || '';
      if (!shape || !['', 'left', 'middle', 'right', 'tails'].includes(side) ||
          (side && !cuts.length) || (['middle', 'tails'].includes(side) && cuts.length !== 2)) { return; }
      return { shape: shape, cuts: cuts, mean: plotNumber(d.mean, 0), sd: plotNumber(d.sd, 1),
        shade: { left: [0], middle: [1], right: [cuts.length], tails: [0, 2] }[side] || [] };
    });
    if (!models.every(Boolean)) { return; }
    var lo = Math.min(models[0].shape.lo, models[1].shape.lo);
    var hi = Math.max(models[0].shape.hi, models[1].shape.hi);
    if (!Number.isFinite(hi - lo) || hi <= lo) { return; }
    var narrow = Math.min(models[0].sd, models[1].sd);
    var buttons = make('div', 'stem-models');
    buttons.setAttribute('role', 'group');
    buttons.setAttribute('aria-label', t('Compare curves'));
    var switches = panels.map(function (panel, index) {
      var button = make('button', 'stem-region', panel.dataset.label);
      button.type = 'button';
      var caption = panel.querySelector('.stem-plot-alt');
      if (!panel.id) { panel.id = 'stem-curve-panel-' + (++curvePanelId); }
      if (!caption.id) { caption.id = panel.id + '-caption'; }
      button.setAttribute('aria-controls', panel.id);
      button.setAttribute('aria-describedby', caption.id);
      button.addEventListener('click', function () { select(index); });
      buttons.appendChild(button);
      var m = models[index], holder = make('div', 'stem-curve');
      // A density's peak is inversely proportional to its standard deviation.
      function y(x) { return narrow / m.sd * Math.exp(-0.5 * Math.pow((x - m.mean) / m.sd, 2)); }
      // Leave the two tick label rows for the cutoffs when they cluster.
      var near = m.cuts.filter(function (x) { return Math.abs(x - m.mean) < (hi - lo) * 0.2; });
      var labels = m.cuts.includes(m.mean) || near.length === 2 ? [] : [m.mean];
      curve(holder, { lo: lo, hi: hi, labels: labels, y: y }, m.cuts, m.shade, false);
      panel.prepend(holder);
      panel.dataset.stem = '1';
      return button;
    });
    function select(index) {
      panels.forEach(function (panel, i) {
        panel.hidden = i !== index;
        switches[i].setAttribute('aria-pressed', String(i === index));
      });
    }
    root.prepend(buttons);
    select(0);
    root.dataset.stem = '1';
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

  // The sketch's fixed shading targets are schematic. Its labels, however,
  // must agree with the student's interval, including after restoring an attempt.
  function labelCuts(captions, bounds) {
    var values = bounds.map(read);
    var ordered = !values.includes(null) && values[0] < values[1];
    captions.forEach(function (caption, i) {
      var label = ordered ? String(Number(values[i].toPrecision(12))) : (i ? t('Upper') : t('Lower'));
      caption.textContent = label;
      if (label.length > 10) {
        caption.setAttribute('textLength', 108);
        caption.setAttribute('lengthAdjust', 'spacingAndGlyphs');
      } else { caption.removeAttribute('textLength'); }
    });
  }

  function pictureButtons(root, holder, names, inputs, preview, areas, bounds) {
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
    var captions = bounds && holder.querySelectorAll('svg text');
    probabilityWidget(root, function () {
      if (bounds) { labelCuts(captions, bounds); }
      inputs.forEach(function (input, i) {
        buttons[i].setAttribute('aria-pressed', String(input.checked));
        buttons[i].disabled = input.disabled;
        mirror(input, buttons[i]);
        if (areas) { areas[i].classList.toggle('stem-shaded', input.checked); }
      });
    }, inputs.concat(bounds || []));
  }

  function density(root) {
    if (root.closest('.stem-curve-pair')) { return; } // A malformed pair keeps both written descriptions.
    var data = root.dataset;
    var cuts = data.cuts === undefined ? [] : data.cuts.split('|').map(function (v) { return plotNumber(v); });
    var bounds;
    if (data.bounds !== undefined) {
      if (!data.bounds || cuts.length || !['normal', 't'].includes(data.kind)) { return; }
      var linked = Array.from(root.closest('.question').querySelectorAll('.stem-interval[data-bounds]'))
        .filter(function (el) { return el.dataset.bounds === data.bounds; });
      if (linked.length !== 1) { return; }
      bounds = Array.from(linked[0].querySelectorAll('input[type="text"]'));
      if (bounds.length !== 2) { return; }
      cuts = [-1.6, 1.6];
      if (data.kind === 'normal') {
        var center = plotNumber(data.mean, 0), spread = plotNumber(data.sd, 1);
        cuts = cuts.map(function (z) { return center + z * spread; });
      }
    }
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
      if (bounds) {
        var captions = holder.querySelectorAll('svg text');
        probabilityWidget(root, function () { labelCuts(captions, bounds); }, bounds);
      } else { root.dataset.stem = '1'; }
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
    pictureButtons(root, holder, names, inputs, null, plot.paths, bounds);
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

  function dotStrip(group, values, x) {
    var pixels = values.map(x).sort(function (a, b) { return a - b; });
    var gap = 10, rows, spots;
    // Stack neighbors instead of hiding repeated observations behind one dot.
    do {
      rows = [];
      spots = pixels.map(function (px) {
        var row = rows.findIndex(function (last) { return px >= last + gap; });
        if (row === -1) { row = rows.length; }
        rows[row] = px;
        return row;
      });
      if (rows.length * gap <= 76) { break; }
      gap *= 0.8;
    } while (gap > 0.25);
    pixels.forEach(function (px, i) {
      draw(group, 'circle', { cx: px, cy: 23 - gap * spots[i], r: gap * 0.43, 'class': 'stem-dot' });
    });
  }

  function markers(root) {
    var boxes = numberFields(root);
    if (root.dataset.inputs) {
      boxes = [];
      if (!root.dataset.inputs.split('|').every(function (name) {
        var result = sourceFields(root, name);
        if (result.length !== 1) { return false; }
        boxes.push(result[0]);
        return true;
      })) { return; }
    }
    responseScale(root, boxes);
  }

  // A count has no stored set of point identities. After a typed answer or a
  // restore, show the saved number and never invent which observations it meant.
  function observations(root) {
    var values = (root.dataset.points || '').split(',').map(function (s) { return plotNumber(s); });
    var boxes = numberFields(root);
    if (boxes.length !== 1 || values.length < 2 || values.length > 200 || !values.every(Number.isFinite)) { return; }
    var box = boxes[0], chosen = new Set(), drag = null;
    var lo = Math.min.apply(null, values), hi = Math.max.apply(null, values);
    if (!(hi > lo)) { return; }
    var panel = make('div', 'stem-editor stem-range stem-observation-panel');
    var head = make('div', 'stem-editor-head'), note = make('span', 'stem-editor-help');
    var state = make('strong', 'stem-selection-size');
    state.setAttribute('role', 'status');
    head.appendChild(note);
    var clear = action(head, t('Clear'), 'stem-clear', function () {
      chosen.clear();
      write(box, null);
      sync();
    });
    panel.appendChild(head);
    var width = 480, left = 50, right = width - left;
    var svg = draw(panel, 'svg', { 'aria-hidden': true });
    var details = make('details', 'stem-observation-list');
    var list = make('div');
    details.append(make('summary', '', t('Select individual observations')), list);
    panel.append(state, details);
    function locked() { return box.readOnly || box.disabled; }
    function across(v) { return left + (right - left) * (v - lo) / (hi - lo); }
    // Use exact x coordinates, stacking close or repeated observations.
    var rows = [], points = [];
    values.map(function (v, i) { return { x: across(v), i: i }; }).sort(function (a, b) { return a.x - b.x; }).forEach(function (p) {
      var row = rows.findIndex(function (last) { return p.x > last + 15; });
      if (row === -1) { row = rows.length; }
      rows[row] = p.x;
      p.row = row;
      points[p.i] = p;
    });
    var base = Math.max(107, rows.length * 17 + 18);
    svg.setAttribute('viewBox', '0 0 ' + width + ' ' + (base + 39));
    draw(svg, 'path', { d: 'M' + left + ' ' + base + 'H' + right, 'class': 'stem-baseline' });
    [lo, (hi + lo) / 2, hi].forEach(function (v) {
      draw(svg, 'text', { x: across(v), y: base + 25 }, v.toLocaleString());
    });
    var brush = draw(svg, 'rect', { y: 3, height: base - 3, 'class': 'stem-brush' });
    function toggle(i) {
      if (locked()) { return; }
      if (chosen.has(i)) { chosen.delete(i); } else { chosen.add(i); }
      write(box, String(chosen.size));
      sync();
    }
    points.forEach(function (p, i) {
      p.y = base - 14 - 17 * p.row;
      p.dot = draw(svg, 'circle', { cx: p.x, cy: p.y, r: 6.5 });
      var caption = (i + 1) + ' · ' + values[i].toLocaleString();
      draw(p.dot, 'title', {}, caption);
      p.button = action(list, caption, '', function () { toggle(i); });
    });
    function paint(set) {
      points.forEach(function (p, i) {
        p.dot.classList.toggle('stem-complete', set.has(i));
        p.button.setAttribute('aria-pressed', String(set.has(i)));
        p.button.disabled = locked();
      });
    }
    function sync() {
      var count = read(box);
      if (count !== chosen.size) { chosen.clear(); }
      paint(chosen);
      brush.setAttribute('width', 0);
      clear.disabled = locked() || !box.value;
      panel.classList.toggle('stem-locked', locked());
      note.textContent = locked() ? t('Submitted count') : t('Drag across a range or tap individual points.');
      state.textContent = t('Count') + ' · ' + (count === null ? '—' : count) +
        (count && !chosen.size ? ' · ' + t('Only the count is saved.') : '');
    }
    function preview(e) {
      var rect = svg.getBoundingClientRect();
      var x = width * (e.clientX - rect.left) / rect.width;
      if (drag.start === undefined) { drag.start = x; }
      if (Math.abs(drag.start - x) < 5) {
        drag.points = null;
        var y = (base + 39) * (e.clientY - rect.top) / rect.height;
        var near = 16;
        drag.nearest = null;
        points.forEach(function (p, i) {
          var distance = Math.hypot(x - p.x, y - p.y);
          if (distance < near) { drag.nearest = i; near = distance; }
        });
        sync();
        return;
      }
      var a = Math.min(x, drag.start), b = Math.max(x, drag.start);
      brush.setAttribute('x', a);
      brush.setAttribute('width', b - a);
      drag.points = new Set();
      points.forEach(function (p, i) { if (a <= p.x && p.x <= b) { drag.points.add(i); } });
      paint(drag.points);
      state.textContent = t('Count') + ' · ' + drag.points.size;
    }
    svg.addEventListener('pointerdown', function (e) {
      if (drag || locked() || e.button !== 0) { return; }
      drag = { id: e.pointerId };
      svg.setPointerCapture(e.pointerId);
      preview(e);
    });
    svg.addEventListener('pointermove', function (e) { if (drag && drag.id === e.pointerId) { preview(e); } });
    svg.addEventListener('pointerup', function (e) {
      if (!drag || drag.id !== e.pointerId) { return; }
      preview(e);
      var result = drag;
      drag = null;
      if (!locked() && result.points) {
        chosen = result.points;
        write(box, String(chosen.size));
      } else if (result.nearest !== null && !result.points) { toggle(result.nearest); }
      sync();
    });
    function cancel(e) { if (drag && drag.id === e.pointerId) { drag = null; sync(); } }
    svg.addEventListener('pointercancel', cancel);
    svg.addEventListener('lostpointercapture', cancel);
    root.prepend(panel);
    probabilityWidget(root, sync, boxes);
  }

  // Highlighting bins is scratch work. The submitted percentage or count is
  // always chosen independently on its own scale.
  function bins(root) {
    var data = root.dataset;
    var edges = (data.edges || '').split('|').map(function (v) { return plotNumber(v); });
    var frequencies = (data.frequencies || '').split('|').map(function (v) { return plotNumber(v); });
    var n = frequencies.length, max = Math.max.apply(null, frequencies);
    if (n < 2 || n > 20 || edges.length !== n + 1 || !(max > 0) ||
        !frequencies.every(function (v) { return Number.isInteger(v) && v >= 0; }) ||
        !edges.every(function (v, j) {
          return Number.isFinite(v) && (!j || (v > edges[j - 1] && Math.abs(v - edges[j - 1] - edges[1] + edges[0]) < 1e-7));
        })) { return; }
    var panel = make('div', 'stem-editor stem-range stem-bin-panel');
    var head = make('div', 'stem-editor-head');
    head.appendChild(make('span', 'stem-editor-help', t('Highlight the bins to use. Set each answer separately.')));
    var clear = action(head, t('Clear highlights'), 'stem-clear', function () {
      buttons.forEach(function (b) { b.setAttribute('aria-pressed', 'false'); });
      sync();
    });
    var graph = make('div', 'stem-bin-plot');
    var keys = make('div', 'stem-bin-edges');
    edges.forEach(function (v) { keys.appendChild(make('span', '', v)); });
    var chart = make('div', 'stem-bin-frame');
    chart.append(graph, keys);
    graph.style.minWidth = keys.style.minWidth = (n * 28) + 'px';
    var details = make('details', 'stem-observation-list');
    var list = make('div');
    details.append(make('summary', '', t('Select bins by range')), list);
    panel.append(head, chart, details);
    var choices = [];
    var buttons = frequencies.map(function (v, i) {
      var button = action(graph, '', 'stem-bin', function () {
        button.setAttribute('aria-pressed', String(button.getAttribute('aria-pressed') !== 'true'));
        sync();
      });
      var label = edges[i] + ' – ' + edges[i + 1] + ', ' + t('frequency') + ' ' + v;
      button.setAttribute('aria-label', label);
      button.title = label;
      button.setAttribute('aria-pressed', 'false');
      choices.push(action(list, label, 'stem-bin-choice', function () { button.click(); }));
      var bar = make('span');
      bar.style.height = (v / max * 80) + '%';
      button.append(make('strong', '', v), bar);
      return button;
    });
    function sync() {
      buttons.forEach(function (b, i) { choices[i].setAttribute('aria-pressed', b.getAttribute('aria-pressed')); });
      clear.disabled = !buttons.some(function (b) { return b.getAttribute('aria-pressed') === 'true'; });
    }
    root.prepend(panel);
    sync();
    root.setAttribute('data-stem', '1');
  }

  function numberLine(root) {
    var lo = plotNumber(root.dataset.min), hi = plotNumber(root.dataset.max), step = plotNumber(root.dataset.step, 1);
    var n = Math.round((hi - lo) / step);
    var fields = root.dataset.input ? sourceFields(root, root.dataset.input) : numberFields(root);
    if (root.hasAttribute('data-precision') && fields.length === 1) {
      responseScale(root, [fields[0]]);
      return;
    }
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

  // A distribution on a ruler uses the same units as its answers. Cache the
  // outline at the current zoom, then fill only the part between the two grips.
  function rulerCurve(plot) {
    var area = draw(plot, 'path', { 'class': 'stem-area stem-shaded' });
    var line = draw(plot, 'path', { 'class': 'stem-curve-line' });
    var points, left, right;
    function point(x) { return x.toFixed(2) + ' ' + points[Math.round(180 * (x - left) / (right - left))]; }
    return {
      scale: function (model, min, max, a, b) {
        points = [];
        if (!model) { line.setAttribute('d', ''); return; }
        left = a;
        right = b;
        var path = '';
        for (var j = 0; j <= 180; j++) {
          points.push((42 - 90 * model.y(min + (max - min) * j / 180)).toFixed(2));
          path += (j ? 'L' : 'M') + point(a + (b - a) * j / 180);
        }
        line.setAttribute('d', path);
      },
      shade: function (regions) {
        var path = '';
        regions.forEach(function (range) {
          var a = Math.max(left, range[0]), b = Math.min(right, range[1]);
          if (!points.length || !(b > a)) { return; }
          path += 'M' + a + ' 42L' + point(a);
          for (var j = 1; j < 180; j++) {
            var px = left + (right - left) * j / 180;
            if (px > a && px < b) { path += 'L' + point(px); }
          }
          path += 'L' + point(b) + 'V42Z';
        });
        area.setAttribute('d', path);
      }
    };
  }

  // Parameters that are also questions come from ordinary, separately graded
  // fields. A missing parameter leaves the scale usable without a curve.
  function referenceModel(root, single) {
    var data = root.dataset, fields = {}, controls = [], tails = [];
    var series = sourceElement(root, data.modelFrom);
    var choices = series ? picks(series) : [];
    var selected = data.kind === 'selected';
    if (selected && (choices.length < 2 || !choices.every(function (choice) {
      return choice.type === 'radio' && choice.name === choices[0].name &&
        choice.labels[0] && choice.labels[0].querySelectorAll('[data-model]').length === 1;
    }))) { return; }
    var n = plotNumber(data.n, 1);
    var symmetric = data.kind === 'normal' || data.kind === 't';
    if ((!single && (!symmetric || data.shade)) || !Number.isInteger(n) || n < 1 ||
        (data.shade && !['left', 'right', 'tails', 'choice'].includes(data.shade)) ||
        (data.shade === 'tails' && !symmetric) ||
        (['chi', 'f', 'exponential'].includes(data.kind) && plotNumber(data.min) < 0)) { return; }
    if (!['normal', 't', 'f', 'chi', 'uniform', 'exponential', 'selected'].includes(data.kind)) { return; }
    var params = { normal: ['mean', 'sd'], t: ['df'], chi: ['df'], f: ['df', 'df2'], exponential: ['rate'],
      uniform: [], selected: ['mean', 'sd', 'df', 'df2'] }[data.kind];
    if (!params.every(function (key) {
      var source = data[key + 'From'];
      if (!source) { return true; }
      var matches = sourceFields(root, source);
      if (matches.length !== 1 || data[key] !== undefined || root.contains(matches[0])) { return false; }
      fields[key] = matches[0];
      controls.push(matches[0]);
      return true;
    })) { return; }
    function currentChoice() {
      var current = choices.find(function (el) { return el.checked; });
      return current && current.labels[0].querySelector('[data-model]').dataset;
    }
    function get() {
      var options = { kind: data.kind, min: data.min, max: data.max };
      params.forEach(function (key) { options[key] = fields[key] ? fields[key].value : data[key]; });
      if (selected) {
        var picked = currentChoice();
        if (!picked) { return; }
        options.kind = picked.model;
        params.forEach(function (key) {
          if (picked[key] !== undefined) { options[key] = picked[key]; }
        });
        if (['chi', 'f'].includes(options.kind) && plotNumber(data.min) < 0) { return; }
        if (!['normal', 't', 'chi', 'f'].includes(options.kind)) { return; }
      }
      if (options.kind === 'normal') { options.sd = String(plotNumber(options.sd, 1) / Math.sqrt(n)); }
      return densityModel(options, []);
    }
    if (!selected && !controls.length && !get()) { return; }
    if (data.shade === 'choice') {
      var group = Array.from(root.closest('.question').querySelectorAll('.stem-tail')).filter(function (el) {
        return !data.tail || el.dataset.tail === data.tail;
      });
      if (group.length !== 1) { return; }
      tails = orderedPicks(group[0], ['Left tail', 'Right tail', 'Two tails']);
      if (!tails || tails[0].type !== 'radio') { return; }
    }
    return {
      inputs: controls.concat(tails, choices),
      get: get,
      hint: function () {
        var picked = selected && currentChoice();
        if (selected && !picked) { return t('Choose a distribution to preview its curve.'); }
        if (picked && picked.model === 'scale') { return t('This choice uses the scale without a curve.'); }
        return t('Enter the distribution parameters to preview the curve.');
      },
      regions: function (v, x) {
        var side = tails.length ? ['left', 'right', 'tails'][tails.findIndex(function (el) { return el.checked; })] : data.shade;
        if (side === 'left') { return [[-Infinity, x(v)]]; }
        if (side === 'right') { return [[x(v), Infinity]]; }
        var picked = selected && currentChoice();
        var kind = picked ? picked.model : data.kind;
        if (side === 'tails' && (kind === 'normal' || kind === 't')) {
          var center = kind === 't' ? 0 : picked && picked.mean !== undefined ? plotNumber(picked.mean) :
            fields.mean ? read(fields.mean) : plotNumber(data.mean, 0);
          var offset = Math.abs(v - center);
          return [[-Infinity, x(center - offset)], [x(center + offset), Infinity]];
        }
        return [];
      }
    };
  }

  // The reference is a target margin, never the n that attains it. A survey
  // uses percentage points on both the curve and the target line.
  function planning(root) {
    var d = root.dataset, target = plotNumber(d.goal), other = plotNumber(d.compare, target);
    var levels = { 80: 1.2815515655446, 90: 1.64485362695147, 93: 1.8119106729526,
      95: 1.95996398454005, 98: 2.32634787404084, 99: 2.5758293035489 };
    var z = d.critical === undefined ? levels[plotNumber(d.level)] : plotNumber(d.critical);
    var sigma = plotNumber(d.sigma), survey = d.sigma === undefined;
    var source = sourceElement(root, d.proportionFrom);
    var fields = sourceFields(root, d.proportionFrom);
    var radios = source ? picks(source) : [];
    if (!(z > 0 && target > 0 && other > 0) || (d.level && d.critical) ||
        [d.proportion, d.proportionFrom, d.sigma].filter(function (v) { return v !== undefined; }).length !== 1 ||
        plotNumber(d.min) !== 1 || plotNumber(d.max) > 1e6 || plotNumber(d.step) !== 1 ||
        (d.proportionFrom && (!source || (radios.length ? fields.length || radios.length < 2 || radios.some(function (r) {
          return r.type !== 'radio' || r.name !== radios[0].name || !r.labels[0];
        }) : fields.length !== 1 || root.contains(fields[0])))) ||
        (!survey && !(sigma > 0)) || (survey && !source && !(plotNumber(d.proportion) > 0 && plotNumber(d.proportion) < 1))) { return; }
    var caption = make('div', 'stem-planning-note');
    var units = survey ? ' ' + t('percentage points') : '';
    var targetLabel = make('span', '', t('Target') + ' ' + target + units);
    var readout = make('strong');
    caption.append(targetLabel, readout);
    var path, goal, secondary, dot, guide, factor, max, min, last, left, right;
    function chosen() {
      if (!source) { return plotNumber(d.proportion); }
      if (fields.length) { return read(fields[0]); }
      var selected = radios.find(function (el) { return el.checked; });
      if (!selected) { return null; }
      var value = selected.labels[0].querySelector('[data-proportion]');
      return plotNumber(value ? value.dataset.proportion : optionLabel(selected));
    }
    function y(v) { return 42 - 90 * clamp(v / max, 0, 1); }
    function x(n) { return left + (n - min) * (right - left) / (last - min); }
    function margin(n) { return factor / Math.sqrt(n); }
    return {
      inputs: fields.concat(radios),
      mount: function (plot, panel) {
        panel.prepend(caption);
        path = draw(plot, 'path', { 'class': 'stem-curve-line' });
        goal = draw(plot, 'path', { 'class': 'stem-target' });
        if (d.compare) {
          secondary = draw(plot, 'path', { 'class': 'stem-other-target' });
          caption.appendChild(make('span', '', t('Other target') + ' ' + other + units));
        }
        guide = draw(plot, 'path', { 'class': 'stem-guide' });
        dot = draw(plot, 'circle', { r: 5, 'class': 'stem-complete' });
      },
      scale: function (a, b, l, r) {
        min = a; last = b; left = l; right = r;
        var p = chosen();
        factor = survey ? (p > 0 && p < 1 ? 100 * z * Math.sqrt(p * (1 - p)) : null) : z * sigma;
        max = 2.5 * Math.max(target, other);
        goal.setAttribute('d', 'M' + l + ' ' + y(target) + 'H' + r);
        if (secondary) { secondary.setAttribute('d', 'M' + l + ' ' + y(other) + 'H' + r); }
        var line = '';
        if (factor) {
          // Clip high margins at the frame edge, without suggesting a plateau.
          var first = Math.max(min, Math.pow(factor / max, 2));
          if (first < last) {
            for (var i = 0; i <= 180; i++) {
              var n = first + (last - first) * i / 180;
              line += (i ? 'L' : 'M') + x(n).toFixed(2) + ' ' + y(margin(n)).toFixed(2);
            }
          }
        }
        path.setAttribute('d', line);
      },
      paint: function (v) {
        var valid = factor && Number.isInteger(v) && v >= 1;
        var visible = valid && v >= min && v <= last && margin(v) <= max;
        dot.style.display = visible ? '' : 'none';
        guide.setAttribute('d', visible ? 'M' + x(v) + ' ' + y(margin(v)) + 'V42' : '');
        if (visible) {
          dot.setAttribute('cx', x(v));
          dot.setAttribute('cy', y(margin(v)));
        }
        readout.textContent = !factor ? (radios.some(function (r) { return r.checked; }) ?
          t('This choice has no numerical estimate. You can still set a sample size.') :
          t('Choose or enter a planning proportion above.')) :
          valid ? t('Margin') + ' ≈ ' + Number(margin(v).toPrecision(6)) + units : t('Set a whole sample size.');
      }
    };
  }

  function comparison(data) {
    var panel = make('div', 'stem-comparison');
    var widths = data.widths && data.widths.split('|').map(function (s) { return plotNumber(s); });
    var inside = plotNumber(data.inside), total = plotNumber(data.total);
    if (widths && widths.length === 2 && widths.every(function (w) { return w > 0; })) {
      widths.forEach(function (w, i) {
        var row = make('div');
        row.appendChild(make('span', '', (i ? t('Comparison') : t('Reference')) + ' · ±' + w));
        var line = make('i');
        line.style.width = (w / Math.max.apply(null, widths) * 92) + '%';
        row.appendChild(line);
        panel.appendChild(row);
      });
    } else if (!widths && Number.isInteger(inside) && Number.isInteger(total) && inside >= 0 && inside <= total && total > 0 && total <= 200) {
      var strip = make('div', 'stem-frequencies');
      strip.setAttribute('aria-hidden', 'true');
      for (var i = 0; i < total; i++) { strip.appendChild(make('i', i < inside ? 'stem-in' : '')); }
      panel.append(make('span', '', t('Inside') + ' ' + inside + ' · ' + t('Total') + ' ' + total), strip);
    } else { return; }
    return panel;
  }

  function normalDraw() {
    return Math.sqrt(-2 * Math.log(1 - Math.random())) * Math.cos(2 * Math.PI * Math.random());
  }

  function sampling(root) {
    var fields = numberFields(root), d = root.dataset, center = d.center === '1';
    var mu = plotNumber(d.mean), sd = plotNumber(d.sd), step = plotNumber(d.step), n = plotNumber(d.n);
    var points = d.points && d.points.split(',').map(function (s) { return plotNumber(s); });
    if (fields.length !== (center ? 2 : 1) || !(sd > 0) || !Number.isFinite(mu) ||
        !Number.isInteger(n) || n < 2 || n > 500 || !(step > 0 && Math.abs(1 / step - Math.round(1 / step)) < 1e-6) ||
        (points && (points.length < 2 || points.length > 200 || !points.every(Number.isFinite))) ||
        (d.population && (d.population !== 'positive' || mu <= 0 || points))) { return; }
    var unit = Math.max(step, Math.pow(10, Math.floor(Math.log10(sd))));
    var radius = Math.ceil(3 * sd / unit) * unit;
    var plot = { min: String(mu - radius), max: String(mu + radius), step: d.step, mode: center ? 'estimate' : 'distance' };
    if (!center) { plot.marker = d.mean; }
    // For positive quantities use a lognormal example with the stated mean and
    // standard deviation. When actual observations are given, resample those.
    var variance = d.population ? Math.log1p(Math.pow(sd / mu, 2)) : 0;
    function sample() {
      var sum = 0;
      for (var i = 0; i < n; i++) {
        if (points) { sum += points[Math.floor(Math.random() * points.length)]; }
        else if (variance) { sum += mu * Math.exp(Math.sqrt(variance) * normalDraw() - variance / 2); }
        else { sum += mu + sd * normalDraw(); }
      }
      return sum / n;
    }
    responseScale(root, fields, {
      plot: plot, draw: sample, size: n, mean: mu, sd: sd,
      prompt: points ? t('Resample the listed observations with replacement.') :
        variance ? t('Try a positive, lognormal population with the given mean and spread.') :
          t('Try a normal population with the given mean and spread.')
    });
  }

  function trialModel(d) {
    var n = plotNumber(d.trials), faces = plotNumber(d.faces), above = d.above !== undefined;
    var cut = plotNumber(above ? d.above : d.below);
    if (above === (d.below !== undefined) || !Number.isInteger(n) || n < 1 || n > 1000 || n !== plotNumber(d.max) ||
        plotNumber(d.min) !== 0 || plotNumber(d.step) !== 1 || !Number.isInteger(faces) || faces < 2 || faces > 100 ||
        !(cut >= 1 && cut <= faces)) { return; }
    return {
      discrete: true, size: n,
      prompt: t('Each run counts hits in a new set of fair trials.'),
      draw: function () {
        var hits = 0;
        for (var i = 0; i < n; i++) {
          var face = 1 + Math.floor(Math.random() * faces);
          if (above ? face > cut : face < cut) { hits++; }
        }
        return hits;
      }
    };
  }

  // Simulations use no answer boxes of their own. They can only read a
  // prediction, so rerunning the experiment cannot overwrite a submission.
  function experiment(model, panel, plot, ready) {
    var controls = make('div', 'stem-experiment-controls');
    var info = make('span', 'stem-editor-help', model.prompt + ' ' + t('Sample size') + ' ' + model.size + '.');
    var results = make('div', 'stem-experiment-results');
    results.setAttribute('role', 'status');
    var layer = draw(plot, 'g', { 'class': 'stem-trial-plot' });
    var values = [], lo, hi, left, right;
    function x(v) { return left + (v - lo) / (hi - lo) * (right - left); }
    function render() {
      layer.replaceChildren();
      if (!model.discrete) {
        var a = x(model.mean - model.sd), b = x(model.mean + model.sd);
        var span = 'M' + Math.max(a, left) + ' 16H' + Math.min(b, right);
        if (a > left) { span += 'M' + a + ' 11v10'; }
        if (b < right) { span += 'M' + b + ' 11v10'; }
        if (a <= right && b >= left) { draw(layer, 'path', { d: span, 'class': 'stem-given' }); }
      }
      var enabled = ready();
      controls.querySelectorAll('.stem-run').forEach(function (b) { b.disabled = !enabled; });
      reset.disabled = !values.length;
      if (!values.length) {
        results.textContent = enabled ? t('Compare your prediction with a simulation. Only your prediction is graded.') :
          t('Enter a prediction to run the simulation.');
        return;
      }
      var bins = model.discrete ? Math.min(101, hi - lo + 1) : 40;
      var counts = Array(bins).fill(0);
      var outside = 0;
      var spacing = (right - left) / (model.discrete ? bins - 1 : bins);
      values.forEach(function (v) {
        if (v < lo || v > hi) { outside++; return; }
        var i = (x(v) - left) / spacing;
        counts[model.discrete ? Math.round(i) : Math.min(bins - 1, Math.floor(i))]++;
      });
      var peak = Math.max.apply(null, counts);
      counts.forEach(function (count, i) {
        if (!count) { return; }
        var h = 55 * count / peak;
        draw(layer, 'rect', { x: left + (i - (model.discrete ? 0.5 : 0)) * spacing,
          y: 7 - h, width: Math.max(1, spacing - 0.6), height: h, 'class': 'stem-trial-bin' });
      });
      var latest = values.slice(-5).map(function (v) { return Number(v.toPrecision(4)); });
      results.textContent = (model.discrete ? t('Runs') : t('Samples')) + ' ' + values.length + ' · ' +
        (model.discrete ? t('Recent hit counts') : t('Recent means')) + ' ' + latest.join(', ') +
        (outside ? ' · ' + t('Outside the view') + ' ' + outside : '');
    }
    function run(n) {
      if (!ready()) { return; }
      for (var i = 0; i < n; i++) { values.push(model.draw()); }
      if (values.length > 2000) { values = values.slice(-2000); }
      render();
    }
    controls.appendChild(info);
    action(controls, model.discrete ? t('Run once') : t('10 samples'), 'stem-run', function () { run(model.discrete ? 1 : 10); });
    action(controls, model.discrete ? t('Run 50') : t('100 samples'), 'stem-run', function () { run(model.discrete ? 50 : 100); });
    var reset = action(controls, t('Start over'), 'stem-reset', function () { values = []; render(); });
    panel.append(controls, results);
    return {
      scale: function (a, b, l, r) { lo = a; hi = b; left = l; right = r; render(); },
      sync: function () {
        if (!ready()) { values = []; }
        render();
      }
    };
  }

  function stepKey(e) {
    if (e.altKey || e.metaKey || e.ctrlKey) { return 0; }
    return { ArrowLeft: -1, ArrowRight: 1, ArrowUp: 1, ArrowDown: -1, PageUp: 10, PageDown: -10 }[e.key] || 0;
  }

  // Keep the scale in integer stops. Hundreds of thousands of equally valid
  // answers may share a few hundred screen pixels. Zoom and the step buttons
  // resolve those stops without rounding them to the generic plot precision.
  function responseScale(root, boxes, sample) {
    var data = sample ? sample.plot : root.dataset;
    var experimentModel = sample || (data.trials && trialModel(data));
    if (data.trials && !experimentModel) { return; }
    var lo = plotNumber(data.min), hi = plotNumber(data.max), step = plotNumber(data.step);
    var span = (hi - lo) / step, count = Math.round(span);
    var marker = plotNumber(data.marker);
    var group = root.classList.contains('stem-marks');
    var pair = !group && boxes.length === 2;
    var vertical = data.orientation === 'vertical';
    // A given interval can be reconstructed with a center and a margin.
    // With a given center, just the (nonnegative) distance is submitted.
    var estimate = data.mode === 'estimate' && pair;
    var distance = data.mode === 'distance' && !pair;
    var radius = estimate ? 1 : distance ? 0 : -1;
    var bounds = pair && !estimate;
    var model = data.kind && referenceModel(root, !pair && !distance && !group);
    var fit = sourceElement(root, data.residualsFrom);
    var coefficients = sourceFields(root, data.residualsFrom);
    if (data.residualsFrom && (!fit || coefficients.length !== 2 || !fit.matches('.stem-scatter[data-x][data-y]'))) { return; }
    var plan = data.goal && planning(root);
    var compare = (data.widths || data.total) && comparison(data);
    if ((data.goal && (!plan || model || vertical || boxes.length !== 1 || data.mode)) ||
        ((data.widths || data.total) && (!compare || lo !== 0 || hi !== 100))) { return; }
    if ((data.kind && (!model || estimate)) || (data.shade && !model) ||
        (vertical && (pair || model || data.mode || data.points))) { return; }
    if (!(step > 0 && count >= 1 && count <= 1e7 && Math.abs(span - count) < 1e-6) ||
        (data.marker !== undefined && !(marker >= lo && marker <= hi)) ||
        (data.mode && radius === -1) || (estimate && data.marker !== undefined) ||
        (distance && !(marker > lo && marker < hi && Math.abs((marker - lo) / step - count / 2) < 1e-6 && !(count % 2))) ||
        boxes.some(function (box) { return box.type !== 'text' || box.hasAttribute('data-mq'); })) { return; }

    var names = pair ? [t('Lower'), t('Upper')] : [data.label || t('Your value')];
    var labels = pair ? [t('Lower bound'), t('Upper bound')] : names;
    if (estimate) { names = [t('Center'), t('Margin')]; labels = [t('Center'), t('Margin of error')]; }
    if (distance) { names = labels = [data.label || t('Distance')]; }
    if (sample) { names = labels = pair ? [t('Center'), t('Spread')] : [t('Spread')]; }
    if (group) {
      names = labels = (data.labels || '').split('|');
      if (boxes.length < 2 || boxes.length > 5 || boxes.length !== labels.length || names.includes('') ||
          new Set(boxes).size !== boxes.length || data.mode) { return; }
    }
    var active = 0, start = 0, length = count, width = 440, pad = 30;
    var drag = null;
    var panel = make('div', 'stem-range stem-editor');
    var head = make('div', 'stem-editor-head');
    var help = make('span', 'stem-editor-help');
    var bar = make('div', 'stem-adjust');
    var warning = make('div', 'stem-range-warning');
    warning.setAttribute('role', 'status');
    panel.append(head);
    var svg = draw(panel, 'svg', { 'aria-hidden': true });
    var lift = model || data.points || fit || plan || experimentModel ? 76 : 0;
    var plot = draw(svg, 'g', { transform: 'translate(0 ' + lift + ')' });
    var distribution = model && rulerCurve(plot);
    var hasCurve = false;
    if (plan) { plan.mount(plot, panel); }
    if (compare) { panel.prepend(compare); }
    var dots = data.points && data.points.split(',').map(function (s) { return plotNumber(s); });
    if (dots && (dots.length > 200 || !dots.every(function (v) { return v >= lo && v <= hi; }))) { return; }
    var region = (dots || fit) && distance && draw(plot, 'rect', { y: -55, height: 97, 'class': 'stem-band-area' });
    var residuals = fit && draw(plot, 'g', {});
    var scale = draw(plot, 'g', {});
    var band = draw(plot, 'path', { 'class': 'stem-band' });
    panel.append(bar, warning);
    var simulation = experimentModel && experiment(experimentModel, panel, plot, function () {
      var values = boxes.map(read);
      if (experimentModel.discrete) { return Number.isInteger(values[0]) && values[0] >= lo && values[0] <= hi; }
      return (!pair || values[0] !== null) && values[radius] > 0;
    });
    head.appendChild(help);
    function locked(i) { return boxes[i].disabled || boxes[i].readOnly; }
    function number(v) { return String(Number(v.toPrecision(12))); }
    function value(k) {
      var v = lo + step * k;
      return Math.abs(v) < step * 1e-8 ? 0 : Number(number(v));
    }
    function index(v) { return (v - lo) / step; }
    function limit(i) { return distance && i === radius ? count / 2 : count; }
    function stop(i, v) { return i === radius ? v / step : index(v); }
    function answer(i, k) { return i === radius ? Number(number(step * k)) : value(k); }
    function positions(values) {
      if (radius < 0) { return values; }
      var center = estimate ? values[0] : marker;
      var r = values[radius];
      if (center === null || r === null || r < 0) { return [null, null]; }
      return [center - r, center + r];
    }
    function selected(i) {
      var values = boxes.map(read);
      var v = i === radius ? positions(values)[1] : values[i];
      return v === null ? start + length / 2 : index(v);
    }
    function x(k) { return pad + (width - pad * 2) * (k - start) / length; }
    function atValue(v) { return x(index(v)); }
    function redrawCurve() {
      var curve = model.get();
      hasCurve = !!curve;
      distribution.scale(curve, value(start), value(start + length), pad, width - pad);
    }
    function redrawResiduals() {
      residuals.replaceChildren();
      var a = read(coefficients[0]), b = read(coefficients[1]);
      if (a !== null && b !== null) {
        var xs = coordinates(fit.dataset.x), ys = coordinates(fit.dataset.y);
        var errors = xs.map(function (v, i) { return ys[i] - a - b * v; });
        dotStrip(residuals, errors.filter(function (v) { return inView(index(v)); }), atValue);
      }
    }
    function inView(k) { return k >= start - 1e-6 && k <= start + length + 1e-6; }
    function ticks() {
      svg.setAttribute('viewBox', vertical ? '0 0 174 ' + width : '0 0 ' + width + ' ' + (104 + lift));
      if (vertical) { plot.setAttribute('transform', 'translate(0 ' + width + ') rotate(-90)'); }
      scale.replaceChildren();
      var first = value(start), last = value(start + length);
      var chars = Math.max(number(first).length, number(last).length, number(step).length);
      pad = Math.min(width / 4, Math.max(24, chars * 4.5 + 5));
      if (distribution) { redrawCurve(); }
      if (plan) { plan.scale(first, last, pad, width - pad); }
      if (simulation) { simulation.scale(first, last, pad, width - pad); }
      if (dots) { dotStrip(scale, dots.filter(function (v) { return v >= first && v <= last; }), atValue); }
      if (fit) { redrawResiduals(); }
      var gaps = Math.max(1, Math.min(6, Math.floor((width - 2 * pad) / (chars * 9 + 22))));
      var spacing = Math.max(1, Math.round(tickStep(length, gaps)));
      draw(scale, 'path', { d: 'M' + pad + ' 62H' + (width - pad), 'class': 'stem-baseline' });
      function tick(k, major) {
        draw(scale, 'path', { d: 'M' + x(k) + ' 62v' + (major ? 9 : 4), 'class': 'stem-baseline' });
        if (major) {
          var label = draw(scale, 'text', { x: x(k), y: 91 }, number(value(k)));
          if (vertical) { label.setAttribute('transform', 'rotate(90 ' + x(k) + ' 91)'); }
        }
      }
      tick(start, true);
      tick(start + length, true);
      var minor = spacing % 5 === 0 ? spacing / 5 : spacing % 2 === 0 ? spacing / 2 : spacing;
      for (var k = minor; k < length; k += minor) {
        tick(start + k, k % spacing === 0 && length - k >= length / gaps);
      }
      if (Number.isFinite(marker) && inView(index(marker))) {
        var mx = x(index(marker));
        draw(scale, 'path', { d: 'M' + mx + ' ' + (23 - lift) + 'V62', 'class': 'stem-cutoff' });
        var note = draw(scale, 'text', { x: mx, y: 16 - lift, 'class': 'stem-reference' }, number(marker));
        if (vertical) { note.setAttribute('transform', 'rotate(90 ' + mx + ' 16)'); }
      }
      if (estimate && !sample) {
        draw(scale, 'path', { d: 'M' + pad + ' 17H' + (width - pad) + (start === 0 ? 'M' + pad + ' 12v10' : '') +
          (start + length === count ? 'M' + (width - pad) + ' 12v10' : ''), 'class': 'stem-given' });
      }
    }
    function view(center, size) {
      length = size;
      start = clamp(Math.round(center - size / 2), 0, count - size);
      ticks();
    }
    function focus(i) {
      active = i;
      var k = selected(i);
      if (!inView(k)) { view(k, length); }
      sync();
    }
    var zoom = action(head, t('Zoom in'), 'stem-zoom', function () {
      view(selected(active), Math.max(40, Math.ceil(length / 10)));
      sync();
    });
    var full = action(head, t('Full scale'), 'stem-full', function () { view(0, count); sync(); });
    var clear = action(head, t('Clear'), 'stem-clear', function () {
      drag = null;
      boxes.forEach(function (box) { write(box, null); });
      view(0, count);
      focus(Math.max(0, boxes.findIndex(function (_, i) { return !locked(i); })));
    });
    function put(i, k) {
      if (locked(i)) { return; }
      write(boxes[i], number(answer(i, clamp(k, 0, limit(i)))));
    }
    function move(i, delta) {
      if (locked(i)) { return; }
      var v = read(boxes[i]);
      var k = v === null ? (delta > 0 ? 0 : limit(i)) : Math.round(stop(i, v)) + delta;
      put(i, k);
      focus(i);
    }
    var less = action(bar, '−', 'stem-less', function () { move(active, -1); });
    function handle(center) {
      var g = draw(plot, 'g', { 'class': center ? 'stem-center' : 'stem-grip' });
      draw(g, 'path', { d: 'M0 42V62', 'class': 'stem-guide' });
      var point = draw(g, 'circle', { cy: 42, r: 9, 'class': 'stem-complete' });
      return function (v, i) {
        var visible = v !== null && inView(index(v));
        g.style.display = visible ? '' : 'none';
        if (visible) { g.setAttribute('transform', 'translate(' + x(index(v)) + ' 0)'); }
        point.classList.toggle('stem-active', active === i);
        mirror(boxes[i], point);
      };
    }
    var left = radius >= 0 ? handle() : null;
    var ends = boxes.map(function (box, i) {
      if (!box.hasAttribute('aria-labelledby') && !box.hasAttribute('aria-label')) {
        box.setAttribute('aria-label', labels[i]);
      }
      var b = action(bar, names[i], 'stem-end', function () { focus(i); });
      var output = make('strong');
      b.appendChild(output);
      b.addEventListener('keydown', function (e) {
        if (e.altKey || e.metaKey || e.ctrlKey || locked(i)) { return; }
        var delta = stepKey(e);
        if (delta) { move(i, delta); }
        else if (e.key === 'Home' || e.key === 'End') { put(i, e.key === 'Home' ? 0 : count); focus(i); }
        else { return; }
        e.preventDefault();
      });
      box.addEventListener('focus', function () { focus(i); });
      return { button: b, output: output, show: handle(estimate && i === 0) };
    });
    var more = action(bar, '+', 'stem-more', function () { move(active, 1); });

    function paint(values) {
      var points = positions(values);
      var complete = !group && points.length === 2 && !points.includes(null);
      var reversed = complete && points[0] > points[1];
      var off = values.some(function (v, i) { return v !== null && (stop(i, v) < -1e-6 || stop(i, v) > limit(i) + 1e-6); });
      var valid = complete && !reversed && !off;
      if (plan) { plan.paint(values[0]); }
      band.classList.toggle('stem-complete', valid);
      var a = valid ? clamp(x(index(points[0])), pad, width - pad) : 0;
      var b = valid ? clamp(x(index(points[1])), pad, width - pad) : 0;
      band.setAttribute('d', valid ? 'M' + a + ' 42H' + b : '');
      if (region) { region.setAttribute('x', a); region.setAttribute('width', b - a); }
      if (distribution) {
        distribution.shade(valid ? [[a, b]] : !off && values[0] !== null ? model.regions(values[0], atValue) : []);
      }
      if ((vertical || group) && Number.isFinite(marker) && !off && values[active] !== null) {
        band.setAttribute('d', 'M' + clamp(atValue(marker), pad, width - pad) + ' 42H' + clamp(atValue(values[active]), pad, width - pad));
        band.classList.add('stem-complete');
      }
      warning.textContent = reversed ? t('The lower bound is greater than the upper bound.') :
        off ? t('A value is outside the scale.') : estimate && complete && (points[0] < lo - step * 1e-6 || points[1] > hi + step * 1e-6) ?
          t('Your interval extends beyond the given limits.') : '';
      if (left) { left(points[0], radius); }
      ends.forEach(function (end, i) {
        var v = values[i];
        end.show(i === radius ? points[1] : v, i);
        end.output.textContent = v === null ? '—' : number(v);
        end.button.setAttribute('aria-label', labels[i] + ', ' + (v === null ? t('not set') : number(v)));
        end.button.setAttribute('aria-pressed', String(active === i));
        end.button.disabled = locked(i);
      });
    }
    function sync() {
      if (locked(active)) { active = Math.max(0, boxes.findIndex(function (_, i) { return !locked(i); })); }
      var values = boxes.map(read);
      var fixed = locked(active);
      panel.classList.toggle('stem-locked', fixed);
      help.textContent = fixed ? t('Submitted values') : sample ? t('Gray shows one standard deviation each side for individual values. Set your prediction for sample means.') :
        fit && coefficients.some(function (box) { return read(box) === null; }) ? t('Enter your intercept and slope above to see residuals. Drag either end to set the distance.') :
        model && !hasCurve ? model.hint() + ' ' + t('You can still set your value.') :
        group ? t('Select a label, then place its marker.') :
        estimate ? t('Place the center, then adjust the margin to match the bar above.') :
        distance ? t('Drag either end to set the distance from the center.') : pair && values.every(function (v) { return v === null; }) ?
        t('Drag across the scale or tap each bound.') : pair ? t('Tap or drag to set the selected bound.') : t('Tap or drag to set your value.');
      zoom.hidden = count <= 200;
      zoom.disabled = length <= 40;
      full.hidden = length === count;
      clear.disabled = !boxes.some(function (box, i) { return !locked(i) && box.value !== ''; });
      less.disabled = fixed || (values[active] !== null && stop(active, values[active]) <= 1e-6);
      more.disabled = fixed || (values[active] !== null && stop(active, values[active]) >= limit(active) - 1e-6);
      less.setAttribute('aria-label', t('Decrease') + ' ' + labels[active] + ' ' + t('by') + ' ' + number(step));
      more.setAttribute('aria-label', t('Increase') + ' ' + labels[active] + ' ' + t('by') + ' ' + number(step));
      paint(values);
      if (simulation) { simulation.sync(); }
    }

    // A drag on an empty ruler draws the whole segment. After that, each
    // endpoint is independent, including when only one part is still editable.
    function pointer(e) { return vertical ? e.clientY : e.clientX; }
    function at(e) {
      var box = svg.getBoundingClientRect();
      var pos = vertical ? (box.bottom - e.clientY) / box.height : (e.clientX - box.left) / box.width;
      var fraction = (pos * width - pad) / (width - pad * 2);
      return start + clamp(Math.round(length * fraction), 0, length);
    }
    function preview(e) {
      var k = at(e), values = boxes.map(read);
      // Merely selecting a grip must preserve its exact value. One pixel can
      // span thousands of stops, especially at the initial zoom.
      if (drag.grip && Math.abs(pointer(e) - drag.x) < 3) {
        drag.stop = null;
        paint(values);
        return;
      }
      if (drag.i === radius) { k = Math.round(Math.abs(k - drag.center)); }
      drag.stop = k;
      drag.both = drag.empty && Math.abs(pointer(e) - drag.x) >= 5 && drag.from !== k;
      if (drag.both) {
        values = [value(Math.min(k, drag.from)), value(Math.max(k, drag.from))];
      } else { values[drag.i] = answer(drag.i, k); }
      paint(values);
    }
    svg.addEventListener('pointerdown', function (e) {
      if (drag || e.button !== 0 || locked(active)) { return; }
      var k = at(e), i = active, values = boxes.map(read);
      // A named marker is selected by its button. Placing it on an existing
      // marker must not select or move that other answer.
      if (bounds && !locked(1 - i) && values[i] !== null && values[1 - i] !== null) {
        var other = Math.abs(x(index(values[1 - i])) - x(k));
        if (other < 22 && other + 2 < Math.abs(x(index(values[i])) - x(k))) { i = 1 - i; }
      }
      var center = estimate ? values[0] : marker;
      if (estimate && center === null) { i = 0; }
      if (estimate && !values.includes(null) && !locked(0) && !locked(1)) {
        var dx = Math.abs(x(index(center)) - x(k)), dr = Math.abs(dx - values[1] * (width - 2 * pad) / (length * step));
        if (Math.min(dx, dr) < 22 && Math.abs(dx - dr) > 2) { i = dx < dr ? 0 : 1; }
      }
      if (locked(i)) { return; }
      var grip = e.target.closest('.stem-grip, .stem-center');
      drag = { id: e.pointerId, x: pointer(e), from: k, i: i, center: index(center),
        grip: values[i] !== null && grip && (!group || grip.querySelector('.stem-active')),
        empty: bounds && boxes.every(function (box) { return !box.value && !box.disabled && !box.readOnly; }) };
      svg.setPointerCapture(e.pointerId);
      preview(e);
    });
    svg.addEventListener('pointermove', function (e) { if (drag && drag.id === e.pointerId) { preview(e); } });
    function cancel(e) {
      if (drag && drag.id === e.pointerId) { drag = null; sync(); }
    }
    svg.addEventListener('pointercancel', cancel);
    svg.addEventListener('lostpointercapture', cancel);
    svg.addEventListener('pointerup', function (e) {
      if (!drag || drag.id !== e.pointerId) { return; }
      preview(e);
      var d = drag, k = drag.stop;
      drag = null;
      if (d.both && !locked(0) && !locked(1)) {
        put(0, Math.min(d.from, k));
        put(1, Math.max(d.from, k));
        active = k > d.from ? 1 : 0;
      } else if (!d.both && !locked(d.i)) {
        if (k !== null) { put(d.i, k); }
        active = pair && !locked(1 - d.i) && !boxes[1 - d.i].value ? 1 - d.i : d.i;
      }
      sync();
    });
    root.classList.add('stem-precision');
    root.prepend(panel);
    function measured(w) { return vertical ? 260 : Math.max(220, Math.round(w)); }
    width = measured(svg.getBoundingClientRect().width || width);
    ticks();
    if (window.ResizeObserver) {
      // Updating the SVG viewBox also changes its height. Do that outside the
      // observer callback so a resize cannot trigger a second layout in it.
      var resizeFrame;
      new ResizeObserver(function (entries) {
        var w = measured(entries[0].contentRect.width);
        window.cancelAnimationFrame(resizeFrame);
        if (width === w || !entries[0].contentRect.width) { return; }
        resizeFrame = window.requestAnimationFrame(function () {
          width = w;
          ticks();
          sync();
        });
      }).observe(svg);
    }
    probabilityWidget(root, function () {
      if (model && model.inputs.length) { redrawCurve(); }
      if (fit) { redrawResiduals(); }
      if (plan && plan.inputs.length) { plan.scale(value(start), value(start + length), pad, width - pad); }
      sync();
    }, boxes.concat(model ? model.inputs : [], plan ? plan.inputs : [], coefficients));
  }

  function interval(root) {
    var boxes = Array.from(root.querySelectorAll('input[type="text"], input[data-mq]'));
    if (boxes.length !== 2) { return; }
    if (root.matches('[data-min], [data-max], [data-step], [data-mode]')) {
      responseScale(root, boxes);
      return;
    }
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

  /* ---------- repeated sampling ---------- */

  // Explore a known normal population, separate from the data being graded.
  // Store only the last 20 draws and running counts for each comparison.
  function coverage(root) {
    var levels = [90, 95, 98, 99];
    var critical = [1.644853627, 1.959963985, 2.326347874, 2.575829304];
    var sizes = [25, 100];
    var level = levels.indexOf(plotNumber(root.dataset.level));
    if (level < 0 || root.querySelector('input, select, textarea')) { return; }
    var initial = level, sample = 0, total = 0, counts, recent;
    var controls = make('div', 'stem-experiment');
    root.appendChild(make('strong', '', t('Repeated samples')));
    root.appendChild(make('p', '', t('Try a normal population with mean 50 and standard deviation 10. Each dot is a sample mean. Each line is its confidence interval.')));
    root.appendChild(controls);
    function add(parent, name, fn) {
      var button = make('button', '', name);
      button.type = 'button';
      button.addEventListener('click', fn);
      parent.appendChild(button);
      return button;
    }
    function options(name, items, select) {
      var group = make('div', 'stem-sim-options');
      group.setAttribute('role', 'group');
      group.setAttribute('aria-label', name);
      group.appendChild(make('span', '', name));
      controls.appendChild(group);
      return items.map(function (text, i) {
        return add(group, text, function () { select(i); render(); });
      });
    }
    var confidence = options(t('Confidence level'), levels.map(function (n) { return n + '%'; }), function (i) { level = i; });
    var samples = options(t('Sample size'), sizes, function (i) { sample = i; });
    var actions = make('div', 'stem-sim-actions');
    root.appendChild(actions);
    add(actions, t('Draw 20'), function () { run(20); });
    add(actions, t('Draw 100'), function () { run(100); });
    add(actions, t('Start over'), reset);
    var result = make('div', 'stem-sim-result');
    result.setAttribute('role', 'status');
    var chart = make('div', 'stem-sim-chart');
    var svg = draw(chart, 'svg', { viewBox: '0 0 400 288', 'aria-hidden': true });
    var legend = make('div', 'stem-sim-legend');
    var details = make('details', 'stem-sim-data');
    var table = make('table');
    details.append(make('summary', '', t('Inspect interval values')), table);
    table.createCaption().textContent = t('Latest 20 samples, oldest first. Coverage uses unrounded limits.');
    var header = table.createTHead().insertRow();
    [t('Mean'), t('Lower'), t('Upper'), t('Covers 50?')].forEach(function (label) {
      var cell = make('th', '', label);
      cell.scope = 'col';
      header.appendChild(cell);
    });
    var rows = table.createTBody();
    chart.append(legend, details);
    root.append(result, chart);
    function reset() {
      level = initial;
      sample = total = 0;
      counts = sizes.map(function () { return levels.map(function () { return 0; }); });
      recent = [];
      render();
    }
    function run(n) {
      for (var i = 0; i < n; i++) {
        // The second sample includes the first 25 plus 75 more observations.
        // For normal data the standardized means can be sampled directly.
        var z = normalDraw();
        var pair = [z, (z + Math.sqrt(3) * normalDraw()) / 2];
        pair.forEach(function (score, j) {
          critical.forEach(function (cut, k) { if (Math.abs(score) <= cut) { counts[j][k]++; } });
        });
        if (i >= n - 20) { recent[i - (n - 20)] = pair; }
      }
      total += n;
      render();
    }
    function render() {
      confidence.forEach(function (b, i) { b.setAttribute('aria-pressed', String(level === i)); });
      samples.forEach(function (b, i) { b.setAttribute('aria-pressed', String(sample === i)); });
      chart.hidden = !total;
      svg.replaceChildren();
      rows.replaceChildren();
      if (!total) {
        details.open = false;
        legend.textContent = '';
        result.textContent = t('Draw samples, then change the settings to compare the same draws.');
        return;
      }
      var se = 10 / Math.sqrt(sizes[sample]), cut = critical[level];
      // Keep the same horizontal units as students compare levels and sample
      // sizes. Include the widest interval for every draw at either size.
      var extent = 8;
      recent.forEach(function (row) {
        row.forEach(function (z, i) {
          var reach = (Math.abs(z) + critical[critical.length - 1]) * 10 / Math.sqrt(sizes[i]);
          extent = Math.max(extent, Math.ceil(reach));
        });
      });
      function x(delta) { return 200 + 163 * delta / extent; }
      draw(svg, 'path', { d: 'M200 24V261', 'class': 'stem-cutoff' });
      draw(svg, 'text', { x: 200, y: 17 }, t('True mean') + ' = 50');
      draw(svg, 'path', { d: 'M37 261H363', 'class': 'stem-baseline' });
      [-extent, 0, extent].forEach(function (d) { draw(svg, 'text', { x: x(d), y: 282 }, 50 + d); });
      var misses = 0;
      recent.forEach(function (row, i) {
        var z = row[sample], y = 31 + 11.7 * i;
        var miss = Math.abs(z) > cut;
        var entry = rows.insertRow();
        [z, z - cut, z + cut].forEach(function (v) {
          entry.insertCell().textContent = (50 + v * se).toFixed(2);
        });
        entry.insertCell().textContent = miss ? t('No') : t('Yes');
        var group = draw(svg, 'g', { 'class': miss ? 'stem-miss' : 'stem-hit' });
        draw(group, 'line', { x1: x((z - cut) * se), y1: y, x2: x((z + cut) * se), y2: y });
        draw(group, 'circle', { cx: x(z * se), cy: y, r: 3.5 });
        if (miss) {
          misses++;
          draw(group, 'path', { d: 'M11 ' + (y - 4) + 'l8 8m-8 0l8 -8' });
        }
      });
      var hits = counts[sample][level];
      result.textContent = hits + ' ' + t('of') + ' ' + total + ' ' + t('intervals contain 50') +
        ' (' + (100 * hits / total).toFixed(1) + '%). ' + t('Interval width') + ' ≈ ' + (2 * cut * se).toFixed(2) + '.';
      legend.textContent = t('Latest 20') + ' · ' + (20 - misses) + ' ' + t('cover 50') +
        ' · ' + misses + ' ' + t('miss') + '\u00a0(×)';
    }
    root.dataset.stem = '1';
    reset();
  }

  /* ---------- scatter plots and residuals ---------- */

  // Optional chemistry guides use the very same scales as the visible plot.
  // Keep the geometry local to the mounted question, including after a retry.
  var scatterPlots = new WeakMap();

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
    var refit = data.refit === '1';
    var slope = plotNumber(data.slope), intercept = plotNumber(data.intercept);
    var step = plotNumber(data.step);
    var n = (plotNumber(data.ymax) - plotNumber(data.ymin)) / step;
    if (xs.length < 2 || picks(root).length || root.querySelector('select, textarea')) { return; }
    if (refit && (!fit || !given || !(step > 0) || fields.some(function (b) { return b.hasAttribute('data-mq'); }))) { return; }
    if (build) {
      if (given || xs.length > 12 || xs.length !== fields.length || new Set(xs).size !== xs.length ||
        !(step > 0 && n >= 1 && n <= 100.000001 && Math.abs(n - Math.round(n)) < 1e-6)) { return; }
      n = Math.round(n);
    } else if (xs.length !== ys.length || (fields.length && !fit) ||
      (given && ((fit && !refit) || !Number.isFinite(intercept) || !Number.isFinite(slope)))) { return; }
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

    var line, gaps, toggle, excluded = -1, updateFit;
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
        gap.style.display = show && excluded !== i ? '' : 'none';
        if (show) { gap.setAttribute('y2', Y(clamp(a + b * xs[i], yScale.lo, yScale.hi))); }
      });
    }
    var hint, pointer = null, active;
    // The heating-curve editor also accepts simple fractions on its scale.
    // Its line and the original point must represent the same reading.
    var readHeight = root.closest('.stem-chem[data-kind="heating-curve"][data-display="plot"]') ? scaleValue : read;
    function locked(input) { return input.disabled || input.readOnly; }
    function sync() {
      if (build) {
        fields.forEach(function (input, i) {
          var v = readHeight(input);
          var inRange = v !== null && v >= yScale.lo && v <= yScale.hi;
          points[i].style.display = inRange ? '' : 'none';
          if (inRange) { points[i].setAttribute('cy', Y(v)); }
          mirror(input, points[i]);
        });
        var allLocked = fields.every(locked);
        holder.classList.toggle('stem-locked', allLocked);
        hint.hidden = allLocked;
        hint.textContent = t('Tap or drag on a guide, or enter each height below.');
      } else if (refit) {
        updateFit(fields.map(read));
      } else if (fit || given) {
        syncLine(fit ? read(fields[0]) : intercept, fit ? read(fields[1]) : slope);
      }
    }
    if (refit) {
      // Keep the supplied fit as a stationary reference. Omitting a point is
      // exploratory and must not solve for either coefficient or change a pick.
      syncLine(intercept, slope);
      var reference = line.cloneNode(false);
      reference.setAttribute('class', 'stem-original-line');
      svg.insertBefore(reference, line);
      holder.classList.add('stem-editor', 'stem-refit');
      var choosePoint = make('details', 'stem-observation-list');
      var summary = make('summary');
      var list = make('div');
      choosePoint.append(summary, list);
      var edit = make('div', 'stem-adjust');
      var description = make('div', 'stem-editor-help');
      var instructions = make('div', 'stem-editor-help',
        t('Tap a point to omit or restore it. Select a coefficient and drag on the plot to adjust the line.'));
      holder.prepend(instructions);
      holder.append(choosePoint, edit, description);
      active = 0;
      function omit(i) {
        excluded = excluded === i ? -1 : i;
        sync();
      }
      var choices = points.map(function (point, i) {
        point.addEventListener('click', function () { omit(i); });
        return action(list, '(' + xs[i] + ', ' + ys[i] + ')', 'stem-omit', function () { omit(i); });
      });
      var original = [intercept, slope];
      var names = [t('Intercept'), t('Slope')];
      function rounded(v) { return Number((Math.round(v / step) * step).toPrecision(12)); }
      function adjust(i, delta) {
        if (locked(fields[i])) { return; }
        active = i;
        var v = read(fields[i]);
        write(fields[i], String(rounded((v === null ? original[i] : v) + step * delta)));
      }
      var less = action(edit, '−', 'stem-less', function () { adjust(active, -1); });
      var controls = names.map(function (name, i) {
        fields[i].addEventListener('focus', function () { active = i; sync(); });
        var button = action(edit, name, 'stem-end', function () { active = i; sync(); });
        button.appendChild(make('strong'));
        button.addEventListener('keydown', function (e) {
          var delta = stepKey(e);
          if (delta) { e.preventDefault(); adjust(i, delta); }
        });
        return button;
      });
      var more = action(edit, '+', 'stem-more', function () { adjust(active, 1); });
      var clear = action(holder, t('Clear new line'), 'stem-clear', function () {
        pointer = null;
        fields.forEach(function (field) { write(field, null); });
        sync();
      });
      updateFit = function (values) {
        if (locked(fields[active]) && !locked(fields[1 - active])) { active = 1 - active; }
        var empty = values.every(function (v) { return v === null; });
        syncLine(values[0] === null ? intercept : values[0], values[1] === null ? slope : values[1]);
        reference.style.visibility = empty ? 'hidden' : '';
        summary.textContent = excluded < 0 ? t('All points included') : t('Omitted') + ' ' + choices[excluded].textContent;
        choices.forEach(function (button, i) {
          button.setAttribute('aria-pressed', String(i === excluded));
          points[i].classList.toggle('stem-omitted', i === excluded);
        });
        controls.forEach(function (button, i) {
          button.querySelector('strong').textContent = values[i] === null ? '—' : values[i];
          button.setAttribute('aria-pressed', String(active === i));
          button.disabled = locked(fields[i]);
        });
        description.textContent = empty ? t('The given line is shown. No coefficients have been entered.') :
          values.includes(null) ? t('The preview uses the given value for the missing coefficient.') :
          t('Dashed line: original fit. Solid line: your fit.');
        if (line.style.display === 'none') { description.textContent = t('The new line lies outside the plot.'); }
        less.setAttribute('aria-label', t('Decrease') + ' ' + names[active] + ' ' + t('by') + ' ' + step);
        more.setAttribute('aria-label', t('Increase') + ' ' + names[active] + ' ' + t('by') + ' ' + step);
        less.disabled = more.disabled = locked(fields[active]);
        holder.classList.toggle('stem-locked', less.disabled);
        clear.disabled = fields.every(function (field) { return locked(field) || field.value === ''; });
      };
      function moveFit(e) {
        var rect = svg.getBoundingClientRect(), values = fields.map(read);
        var px = clamp((e.clientX - rect.left) * width / rect.width, left, right);
        var py = clamp((e.clientY - rect.top) * height / rect.height, top, bottom);
        var x = xScale.lo + (xScale.hi - xScale.lo) * (px - left) / (right - left);
        var y = yScale.lo + (yScale.hi - yScale.lo) * (bottom - py) / (bottom - top);
        if (active && Math.abs(x) < (xScale.hi - xScale.lo) / 100) {
          description.textContent = t('Move away from x = 0 to set the slope.');
          return null;
        }
        var other = values[1 - active] === null ? original[1 - active] : values[1 - active];
        values[active] = rounded(active ? (y - other) / x : y - other * x);
        updateFit(values);
        return values[active];
      }
      svg.addEventListener('pointerdown', function (e) {
        if (pointer !== null || e.button !== 0 || e.target.closest('circle') || locked(fields[active])) { return; }
        pointer = e.pointerId;
        svg.setPointerCapture(pointer);
        moveFit(e);
      });
      svg.addEventListener('pointermove', function (e) { if (pointer === e.pointerId) { moveFit(e); } });
      function cancelFit(e) { if (pointer === e.pointerId) { pointer = null; sync(); } }
      svg.addEventListener('pointercancel', cancelFit);
      svg.addEventListener('lostpointercapture', cancelFit);
      svg.addEventListener('pointerup', function (e) {
        if (pointer !== e.pointerId) { return; }
        pointer = null;
        var v = moveFit(e);
        if (v !== null) { write(fields[active], String(v)); }
        sync();
      });
    } else if (build) {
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
    scatterPlots.set(root, {svg, xs, ys, X, Y, xScale, yScale, points, fields});
  }

  /* ---------- exact entries and short scales ---------- */

  // Keep the engine's input in place. MathQuill uses this same field and
  // listens for change, but its own edits can arrive as jQuery-only events.
  function entryEvents(root, fields, sync) {
    var observer = new MutationObserver(sync);
    fields.forEach(function (field) {
      if (window.jQuery) { window.jQuery(field).on('input.stem change.stem', sync); }
      else {
        field.addEventListener('input', sync);
        field.addEventListener('change', sync);
      }
      observer.observe(field, { attributes: true, attributeFilter: ['disabled', 'readonly', 'type'] });
    });
    sync();
    widgets.push({ root: root, sync: sync });
  }

  function lockedEntry(input) {
    return input.disabled || input.readOnly || input.matches(':disabled');
  }

  // A fraction can be shown as a position without replacing the student's
  // expression with a decimal. Never try to evaluate general expressions.
  function scaleValue(input) {
    var n = read(input);
    if (n !== null) { return n; }
    var terms = input.value.trim().split('/');
    if (terms.length !== 2) { return null; }
    var pair = terms.map(function (term) {
      var part = term.trim().replace(/^\(([+-]?\d+)\)$/, '$1');
      return /^[+-]?\d+$/.test(part) ? Number(part) : NaN;
    });
    var value = pair[0] / pair[1];
    return Number.isFinite(value) ? value : null;
  }

  function entryScale(root, input, mode, places, range) {
    var lo = range.min;
    var hi = range.max;
    var unit = mode === 'percent' ? '%' : '';
    var factor = Math.pow(10, places);
    var node = make('span', 'stem-entry-scale');
    var track = make('span', 'stem-entry-track');
    var fill = make('span', 'stem-entry-fill');
    var thumb = make('span', 'stem-entry-thumb');
    var preview = make('span', 'stem-entry-preview');
    var axis = make('span', 'stem-entry-ticks');
    var pointer = null;
    node.setAttribute('role', 'slider');
    node.setAttribute('aria-label', range.label + ' · ' + (input.getAttribute('aria-label') || t('Answer')));
    node.setAttribute('aria-valuemin', String(lo));
    node.setAttribute('aria-valuemax', String(hi));
    [lo, (lo + hi) / 2, hi].forEach(function (v) { axis.appendChild(make('span', '', v + unit)); });
    track.append(fill, thumb, preview);
    node.append(track, axis);
    root.prepend(node);

    function ratio(v) { return (v - lo) / (hi - lo); }
    function paint(v, label) {
      var pos = ratio(clamp(v === null ? 0 : v, lo, hi));
      var show = v !== null && v >= lo && v <= hi;
      var empty = pointer === null && !input.value.trim() && !lockedEntry(input);
      var middle = empty ? t('Tap or drag') : (lo + hi) / 2 + unit;
      if (axis.children[1].textContent !== middle) { axis.children[1].textContent = middle; }
      node.setAttribute('aria-valuenow', String(show ? v : 0));
      node.setAttribute('aria-valuetext', label);
      thumb.hidden = fill.hidden = !show;
      thumb.style.left = (100 * pos) + '%';
      fill.style.left = (100 * Math.min(pos, ratio(0))) + '%';
      fill.style.width = (100 * Math.abs(pos - ratio(0))) + '%';
      preview.hidden = pointer === null;
      if (pointer !== null) {
        preview.style.left = 'clamp(3.25rem, ' + thumb.style.left + ', 100% - 3.25rem)';
        preview.textContent = label;
      }
    }
    function sync() {
      var locked = lockedEntry(input);
      var raw = input.value.trim();
      var v = scaleValue(input);
      pointer = null;
      // Standard scores have no fixed endpoints. Expand from zero without
      // using the expected answer to choose a range or assuming normality.
      if (mode === 'zscore') {
        var extent = Math.abs(v) || 0;
        var edge = 4;
        while (extent > edge && edge < 65536) { edge *= 2; }
        if (edge !== hi) {
          lo = -edge;
          hi = edge;
          axis.firstChild.textContent = String(lo);
          axis.lastChild.textContent = String(hi);
          node.setAttribute('aria-valuemin', String(lo));
          node.setAttribute('aria-valuemax', String(hi));
        }
      }
      node.tabIndex = locked ? -1 : 0;
      node.setAttribute('aria-disabled', String(locked));
      paint(v, raw ? raw + unit : t('No answer entered'));
    }
    function commit(value) {
      if (mode !== 'zscore') { value = clamp(value, lo, hi); }
      if (lockedEntry(input) || !Number.isFinite(value)) { return; }
      write(input, (Math.round(value * factor) / factor).toFixed(places));
      sync();
    }
    function valueAt(e) {
      var rect = track.getBoundingClientRect();
      if (!rect.width) { return NaN; }
      var fraction = clamp((e.clientX - rect.left) / rect.width, 0, 1);
      return Math.round((lo + fraction * (hi - lo)) * factor) / factor;
    }
    function move(e) {
      if (e.pointerId !== pointer) { return; }
      var value = valueAt(e);
      if (Number.isFinite(value)) { paint(value, value.toFixed(places) + unit); }
    }
    node.addEventListener('pointerdown', function (e) {
      if (pointer !== null || e.button !== 0 || lockedEntry(input)) { return; }
      pointer = e.pointerId;
      node.setPointerCapture(pointer);
      move(e);
    });
    node.addEventListener('pointermove', move);
    node.addEventListener('pointerup', function (e) {
      if (e.pointerId === pointer) { commit(valueAt(e)); }
    });
    function cancel(e) { if (pointer === e.pointerId) { sync(); } }
    node.addEventListener('pointercancel', cancel);
    node.addEventListener('lostpointercapture', cancel);
    node.addEventListener('keydown', function (e) {
      if (lockedEntry(input) || e.altKey || e.ctrlKey || e.metaKey) { return; }
      var n = scaleValue(input) || 0;
      var ticks = { ArrowLeft: -1, ArrowDown: -1, ArrowRight: 1, ArrowUp: 1, PageDown: -10, PageUp: 10 };
      if (e.key === 'Home') { n = lo; }
      else if (e.key === 'End') { n = hi; }
      else if (Object.prototype.hasOwnProperty.call(ticks, e.key)) { n += ticks[e.key] / factor; }
      else if (e.key === 'Backspace' || e.key === 'Delete') { n = null; }
      else { return; }
      e.preventDefault();
      if (n === null) { write(input, null); }
      else { commit(n); }
    });
    return sync;
  }

  function entry(root) {
    var fields = root.querySelectorAll('input[name^="qn"], select, textarea[name^="qn"]');
    if (fields.length !== 1 || !fields[0].matches('input.text') || root.querySelector('.stem-entry') ||
        root.parentElement.closest('.stem-entry')) { return; }
    var input = fields[0];
    var mode = root.dataset.mode === undefined ? 'number' : root.dataset.mode;
    var scales = {
      probability: { min: 0, max: 1, places: 4, label: t('Scale from 0 to 1') },
      percent: { min: 0, max: 100, places: 2, label: t('Percent') },
      percentile: { min: 0, max: 100, places: 0, label: t('Percentile') },
      correlation: { min: -1, max: 1, places: 4, label: t('Correlation') },
      zscore: { min: -4, max: 4, places: 2, label: t('Standard score') }
    };
    var range = Object.prototype.hasOwnProperty.call(scales, mode) ? scales[mode] : null;
    if (!range && !['count', 'number', 'term'].includes(mode)) { return; }
    var places = root.dataset.places;
    if (places !== undefined && (!/^[0-9]$/.test(places) || mode === 'term' || (mode === 'count' && places !== '0'))) { return; }
    if (mode === 'count') { places = '0'; }
    if (range && places === undefined) { places = range.places; }
    var scale = range ? entryScale(root, input, mode, Number(places), range) : null;
    var pad = make('span', 'stem-entry-pad');
    var sync;
    if (mode === 'term') {
      var previous = '';
      var clear = action(pad, t('Clear'), 'stem-entry-clear', function () {
        if (lockedEntry(input)) { return; }
        previous = input.value || previous;
        write(input, input.value ? '' : previous);
        input.focus();
      });
      sync = function () {
        if (input.value) { previous = ''; }
        var label = previous ? t('Undo') : t('Clear');
        if (clear.textContent !== label) { clear.textContent = label; }
        clear.disabled = lockedEntry(input) || !(input.value || previous);
      };
    } else {
      // With no explicit precision the last decimal place entered sets
      // the increment. Keep extra typed digits. Do not round on blur.
      function adjust(direction) {
        var text = input.value.trim();
        if (text && !/^[+-]?(?:\d+\.?\d*|\.\d+)$/.test(text)) { return null; }
        var decimals = (text.split('.')[1] || '').length;
        var precision = Number(places === undefined ? decimals : places);
        var digits = Math.max(decimals, precision);
        if (digits > 10) { return null; }
        var base = Math.pow(10, digits);
        var value = Math.round(Number(text) * base) + direction * Math.pow(10, digits - precision);
        if (!Number.isSafeInteger(value) || (mode === 'count' && value < 0)) { return null; }
        if (range && mode !== 'zscore' && (value < range.min * base || value > range.max * base)) {
          return null;
        }
        return (value / base).toFixed(digits);
      }
      function step(direction, label) {
        var button = action(pad, direction < 0 ? '−' : '+', 'stem-entry-step', function () {
          var value = adjust(direction);
          if (!lockedEntry(input) && value !== null) { write(input, value); }
        });
        return function () {
          var digits = places === undefined ? Math.min(10, (input.value.trim().split('.')[1] || '').length) : Number(places);
          button.title = label + ' ' + Math.pow(10, -digits).toFixed(digits);
          button.setAttribute('aria-label', button.title + ' · ' + (input.getAttribute('aria-label') || t('Answer')));
          button.disabled = lockedEntry(input) || adjust(direction) === null;
        };
      }
      var minus = step(-1, t('Decrease by'));
      var plus = step(1, t('Increase by'));
      sync = function () {
        minus();
        plus();
        if (scale) { scale(); }
      };
    }
    root.setAttribute('data-stem', '1');
    // Follow the visible editor and leave answer keys, previews and points intact.
    var editor = root.querySelector('.mq-editable-field, .mq-math-mode');
    (editor || input).after(pad);
    // Keep an authored percentage unit beside the editor even when a scale
    // occupies its own row. Leave following sentences and punctuation alone.
    var suffix = root.nextSibling;
    if (mode === 'percent' && suffix && suffix.nodeType === 3 && /^\s*(%|percent)\s*$/i.test(suffix.data)) {
      pad.before(make('span', 'stem-entry-unit', suffix.data.trim()));
      suffix.data = '';
    }
    entryEvents(root, [input], sync);
  }

  /* ---------- tools for ordinary answers ---------- */

  // A response set can contain graphs, hypotheses or other widgets with their
  // own controls. Leave their choices and tables entirely in their hands.
  function ordinaryAnswer(node) {
    for (var el = node.parentElement; el; el = el.parentElement) {
      if (el.classList.contains('stem-responses')) { return true; }
      if (el.matches('.question, table, .match, .stem-hypotheses, .stem-case, .stem-options, .stem-model,' +
          '.stem-axis, .stem-density, .stem-tail, .stem-graph, .stem-scatter, .stem-interval, .stem-coverage,' +
          '.stem-events, .stem-cells, .stem-venn, .stem-sortvenn, .stem-fillvenn, .stem-bins, .stem-probtree,' +
          '.stem-sampling, .stem-series, .stem-observations, .stem-marks, .stem-walkthrough, .stem-coach')) { return false; }
    }
    return false;
  }

  function responseStatus(target, message, label, activate) {
    var bar = make('span', 'stem-response-status');
    var status = make('span');
    status.setAttribute('role', 'status');
    bar.appendChild(status);
    var button = action(bar, label, 'stem-response-action', activate);
    target.before(bar);
    return function (count, available, locked) {
      var text = message + ' ' + count;
      if (status.textContent !== text) { status.textContent = text; }
      bar.hidden = locked;
      button.disabled = !available;
    };
  }

  function tableProgress(table) {
    if (!ordinaryAnswer(table)) { return; }
    var cells = Array.from(table.querySelectorAll('td input.text[name^="qn"]'));
    if (cells.length < 3) { return; }
    var last = -1;
    function blank(input) { return !lockedEntry(input) && !input.value.trim(); }
    cells.forEach(function (input, i) {
      input.closest('td').addEventListener('focusin', function () { last = i; });
    });
    var status = responseStatus(table, t('Filled'), t('Next blank'), function () {
      var input = cells.slice(last + 1).concat(cells.slice(0, last + 1)).find(blank);
      if (!input) { return; }
      var math = document.getElementById('mqinput-' + input.id);
      if (input.type === 'hidden' && math && window.MQ && window.MQ(math)) { window.MQ(math).focus(); }
      else { input.focus(); }
      input.closest('td').scrollIntoView({ block: 'nearest', inline: 'nearest' });
    });
    table.classList.add('stem-response-table');
    entryEvents(table, cells, function () {
      status(cells.filter(function (input) { return input.value.trim(); }).length + ' / ' + cells.length,
        cells.some(blank), cells.every(lockedEntry));
    });
  }

  function checkboxStatus(group, fields) {
    // Click the original checkboxes to keep the player's empty-group marker
    // and autosave in sync, including when the last selection is removed.
    var status = responseStatus(group, t('Selected'), t('Clear selections'), function () {
      fields.forEach(function (field) {
        if (field.checked && !lockedEntry(field)) { field.click(); }
      });
    });
    entryEvents(group, fields, function () {
      status(fields.filter(function (field) { return field.checked; }).length,
        fields.some(function (field) { return field.checked && !lockedEntry(field); }), fields.every(lockedEntry));
    });
  }

  function horizontalChecks(group) {
    if (!ordinaryAnswer(group)) { return; }
    var fields = Array.from(group.querySelectorAll(':scope > .choice > input[type="checkbox"]'));
    if (!fields.length) { return; }
    group.setAttribute('data-stem', '1');
    if (fields.every(function (field) { return /^\d{1,3}$/.test(field.parentNode.textContent.trim()); })) {
      group.classList.add('stem-position-grid');
    }
    checkboxStatus(group, fields);
  }

  function responseOptions(ul, items) {
    if (!ordinaryAnswer(ul)) { return; }
    var fields = items.map(function (li) { return li.firstElementChild; });
    var multi = fields[0].type === 'checkbox';
    var words = items.every(function (li) { return li.querySelector('label') && !li.querySelector('img, svg, canvas, table, embed'); });
    var short = words && items.every(function (li) { return li.textContent.trim().length <= (items.length === 2 ? 52 : 24); });
    if (words && (short || items.length === 2) && !ul.classList.contains('stem-chips')) {
      ul.classList.add('stem-paired');
      if (!short) { ul.classList.add('stem-statements'); }
      if (items.length === 2 && items.every(function (li) { return li.textContent.trim().length <= 14; })) {
        ul.classList.add('stem-binary');
      }
    }
    if (multi) {
      checkboxStatus(ul, fields);
    } else if (words && !short && items.length > 2) {
      // Pencil marks are local to this view. Neither marking nor undoing
      // selects a response. Picking a marked option always brings it back.
      ul.classList.add('stem-compare');
      var buttons = items.map(function (li, i) {
        var button = action(li, '', 'stem-rule-out', function () {
          if (!fields[i].checked && !lockedEntry(fields[i])) { markChoice(i, !li.classList.contains('stem-eliminated')); }
        });
        button.title = t('Rule out this option');
        button.setAttribute('aria-label', t('Rule out option') + ' ' + (i + 1));
        var icon = draw(button, 'svg', { width: 20, height: 20, viewBox: '0 0 20 20', fill: 'none',
          stroke: 'currentColor', 'stroke-width': 1.7, 'stroke-linecap': 'round', 'aria-hidden': 'true' });
        draw(icon, 'circle', { cx: 10, cy: 10, r: 8 });
        draw(icon, 'path', { d: 'M6 10h8' });
        draw(icon, 'path', { d: 'M10 6v8', class: 'stem-restore' });
        return button;
      });
      function markChoice(i, marked) {
        items[i].classList.toggle('stem-eliminated', marked);
        buttons[i].setAttribute('aria-pressed', String(marked));
        buttons[i].title = marked ? t('Restore this option') : t('Rule out this option');
      }
      entryEvents(ul, fields, function () {
        fields.forEach(function (field, i) {
          var locked = lockedEntry(field);
          buttons[i].hidden = locked;
          buttons[i].disabled = field.checked || locked;
          markChoice(i, !buttons[i].disabled && items[i].classList.contains('stem-eliminated'));
        });
      });
    }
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
    responseOptions(ul, items);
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

  // Only load the optional models for a question that uses them. Asset URLs
  // come from the app header, never from the HTML supplied by an author.
  var loader = document.currentScript;
  var loadingChemistry = false;
  var chemistry;
  function enhanceChemistry(d) {
    var selector = '.question div.stem-chem:not([data-stem])';
    if (!d.querySelector(selector)) { return; }
    if (!chemistry && typeof window.stemChemistry === 'function') {
      chemistry = window.stemChemistry({
        t: t, make: make, draw: draw, action: action, choose: choose, optionLabel: optionLabel,
        locked: lockedEntry, listen: entryEvents, read: scaleValue, write: write, clamp: clamp,
        scatterPlot: function (root) { return scatterPlots.get(root); }
      });
    }
    if (chemistry) {
      each(d, selector, chemistry);
    } else if (!loadingChemistry && loader && loader.dataset.chemJs && loader.dataset.chemCss) {
      loadingChemistry = true;
      var style = make('link');
      style.rel = 'stylesheet';
      style.href = loader.dataset.chemCss;
      var script = make('script');
      script.src = loader.dataset.chemJs;
      script.onload = soon;
      d.head.append(style, script);
    }
  }

  function enhance() {
    var d = document;
    each(d, '[id^="qnwrap"]:not([data-stem])', buildMatching);
    each(d, '.question span.stem-entry:not([data-stem])', entry);
    each(d, '.question .stem-responses [id^=qnwrap].clearfix:not([data-stem])', horizontalChecks);
    each(d, '.question .stem-hypotheses:not([data-stem])', hypotheses);
    each(d, '.question div.stem-scatter:not([data-stem])', scatter);
    each(d, '.question div.stem-curve-pair:not([data-stem])', curvePair);
    each(d, '.question div.stem-density:not([data-stem])', density);
    each(d, '.question div.stem-tail:not([data-stem])', tails);
    each(d, '.question div.stem-axis:not([data-stem])', numberLine);
    each(d, '.question div.stem-marks:not([data-stem])', markers);
    each(d, '.question div.stem-interval:not([data-stem])', interval);
    each(d, '.question div.stem-coverage:not([data-stem])', coverage);
    each(d, '.question div.stem-sampling:not([data-stem])', sampling);
    each(d, '.question .stem-venn:not([data-stem])', shadeVenn);
    each(d, '.question .stem-sortvenn:not([data-stem])', sortVenn);
    each(d, '.question .stem-fillvenn:not([data-stem])', fillVenn);
    each(d, '.question .stem-probtree:not([data-stem])', probabilityTree);
    each(d, '.question .stem-cells:not([data-stem])', selectCells);
    each(d, '.question div.stem-events:not([data-stem])', events);
    each(d, '.question div.stem-series:not([data-stem])', series);
    each(d, '.question div.stem-observations:not([data-stem])', observations);
    each(d, '.question div.stem-bins:not([data-stem])', bins);
    each(d, '.question .stem-contingency:not([data-stem])', fillTable);
    each(d, '.question select[name^="qn"]:not([data-stem])', buildChoice);
    each(d, '.question .stem-graph:not([data-stem])', buildGraph);
    each(d, '.question svg[data-script][data-noexplore][width][height]:not([viewBox])', fitStaticGraph);
    each(d, '.question ul.nomark:not([data-stem])', chipList);
    each(d, 'table.stats:not([data-stem])', alignTable);
    each(d, '.question-part-points:not([data-stem])', placeUnit);
    enhanceChemistry(d);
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
