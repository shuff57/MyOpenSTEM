/* course/listusers.php: the bar for ticked students, and on a phone the Sort list and choosing several students. */
(function () {
	var form = document.getElementById('qform');
	var table = document.getElementById('myTable');
	var bar = form.querySelector('.stem-roster-bar');
	var all = document.getElementById('stemtickall');
	var pick = document.querySelector('.stem-roster-pick > a'); // in the page's More menu, on a phone
	var sort = document.getElementById('stem-roster-sort');

	function boxes() { return Array.prototype.slice.call(form.querySelectorAll('input[name="checked[]"]')); }
	function update() {
		var list = boxes().filter(function (box) {
			if (box.closest('tr').hidden) { box.checked = false; return false; } // "Select all" means the ones on the page
			return true;
		});
		var ticked = list.filter(function (box) { return box.checked; }).length;
		all.checked = ticked > 0 && ticked === list.length;
		all.indeterminate = ticked > 0 && ticked < list.length;
		bar.querySelector('.stem-ticked').textContent = ticked;
		bar.hidden = ticked === 0 && !form.classList.contains('stem-selecting');
		bar.querySelectorAll(':scope > button:not(.stem-roster-clear), :scope > .dropdown > button').forEach(function (button) { button.disabled = ticked === 0; });
	}

	// only the students who may need help
	var show = document.getElementById('stem-roster-show');
	if (show) {
		var narrow = function () {
			Array.prototype.forEach.call(table.tBodies[0].rows, function (row) {
				row.hidden = show.value !== '' && !row.querySelector('.stem-help-mark');
			});
			update();
		};
		show.addEventListener('change', narrow);
	}
	// "Select all" and "Clear" tick the boxes in their own click handlers, so count after those have run
	form.addEventListener('click', function () { setTimeout(update, 0); });
	form.addEventListener('change', update);

	function selecting(on) {
		form.classList.toggle('stem-selecting', on);
		if (!on) {
			boxes().forEach(function (box) { box.checked = false; });
		}
		update();
	}
	if (pick) {
		pick.addEventListener('click', function (event) {
			event.preventDefault();
			pick.closest('details').open = false;
			selecting(true);
			boxes()[0].focus();
		});
	}
	bar.querySelector('.stem-roster-done').addEventListener('click', function () {
		selecting(false);
		if (pick) { pick.closest('details').querySelector('summary').focus(); }
	});
	// coming back with Back: the browser keeps the ticks
	selecting(boxes().some(function (box) { return box.checked; }));
	if (show) { narrow(); }

	// The Sort list presses the column's own button, in the heading row that a phone does not show.
	// The students to look at come first; pressing the heading itself starts at the same end.
	function aim(cell) { cell.direction = cell.dataset.sortFirst === 'descending' ? 'ascending' : 'descending'; }
	Array.prototype.forEach.call(table.tHead.rows[0].cells, function (cell, index) {
		var button = cell.querySelector('button.tsortbtn');
		if (!button) { return; }
		var start = cell.classList.contains('stem-roster-name');
		sort.add(new Option(cell.dataset.sortName || button.textContent.trim(), index, start, start));
		aim(cell);
	});
	// Keep the column names available to readers, but skip the clipped controls when Sort is on screen.
	function headingControls() {
		var clipped = getComputedStyle(table.tHead).position === 'absolute' && sort.getClientRects().length > 0;
		table.tHead.querySelectorAll('input, button.tsortbtn').forEach(function (control) {
			control.tabIndex = clipped ? -1 : 0;
		});
		if (clipped && table.tHead.contains(document.activeElement)) { sort.focus(); }
	}
	headingControls();
	window.addEventListener('resize', headingControls);
	sort.addEventListener('change', function () {
		var cell = table.tHead.rows[0].cells[sort.value];
		cell.removeAttribute('aria-sort');
		aim(cell);
		cell.querySelector('button.tsortbtn').click();
	});

	// A row's menu opens above the page: the table scrolls sideways on its own, which would cut the menu off.
	function place(menu) {
		var list = menu.querySelector('ul');
		var button = menu.querySelector('summary').getBoundingClientRect();
		var below = window.innerHeight - button.bottom - 8;
		var up = below < list.offsetHeight && button.top > below;
		list.style.top = Math.max(8, up ? button.top - list.offsetHeight - 4 : button.bottom + 4) + 'px';
		list.style.left = Math.max(8, button.right - list.offsetWidth) + 'px';
	}
	function placeOpen() { Array.prototype.forEach.call(table.querySelectorAll('.stem-roster-row-actions[open]'), place); }
	// placed as it opens and not at the later "toggle" event, so it is never drawn anywhere else first
	new MutationObserver(function (changes) {
		changes.forEach(function (change) {
			var menu = change.target;
			if (!menu.matches('.stem-roster-row-actions')) { return; }
			var list = menu.querySelector('ul');
			if (menu.open) {
				if (list.showPopover) {
					list.popover = 'manual';
					if (!list.matches(':popover-open')) { list.showPopover(); }
				}
				place(menu);
			} else if (list.popover && list.matches(':popover-open')) {
				list.hidePopover();
			}
		});
	}).observe(table, { subtree: true, attributeFilter: ['open'] });
	window.addEventListener('scroll', placeOpen, true);
	window.addEventListener('resize', placeOpen);
}());
