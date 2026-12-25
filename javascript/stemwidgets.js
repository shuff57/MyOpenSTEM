/* Modern controls over the engine's own answer boxes.
 *
 * Matching and drop-down questions keep their <select> elements: saving, scoring, locking and screen readers all
 * still use them. What is added here is a layer to tap or drag that sets their values. Tables get column alignment.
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
    new MutationObserver(sync).observe(select, { attributes: true, attributeFilter: ['disabled', 'class'] });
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
    each(d, '.question select[name^="qn"]:not([data-stem])', buildChoice);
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
