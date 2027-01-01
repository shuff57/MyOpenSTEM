/* Copy buttons, the page of new passwords (it asks before it is left), and the join link's "Show on screen".
   Used by course/addstudents.php and course/newsignins.php. */
(function () {
	function copy(text) {
		if (navigator.clipboard && window.isSecureContext) { return navigator.clipboard.writeText(text); }
		// a site without https has no clipboard to write to
		var box = document.createElement('textarea');
		box.value = text;
		box.style.position = 'fixed';
		box.style.opacity = '0';
		document.body.appendChild(box);
		box.select();
		var done = document.execCommand('copy');
		box.remove();
		return done ? Promise.resolve() : Promise.reject();
	}
	/** New words on a button, in the room it had */
	function say(button, words) {
		button.style.minInlineSize = button.getBoundingClientRect().width + 'px';
		button.textContent = words;
	}
	/** then: what follows a copy that must be kept; its button keeps the tick */
	function copyFrom(button, text, then) {
		var words = button.dataset.words = button.dataset.words || button.textContent;
		copy(text).then(function () {
			say(button, '✓ ' + _('Copied'));
			if (then) { then(); } else { setTimeout(function () { button.textContent = words; }, 3000); }
		}, function () { button.textContent = _('Could not copy'); });
	}
	document.querySelectorAll('button[data-copy]').forEach(function (button) {
		button.addEventListener('click', function () { copyFrom(button, button.dataset.copy); });
	});

	// ---- the new passwords ----
	var page = document.querySelector('.stem-signins');
	if (page) {
		// Hide only the on-screen list. The print cards and the copy source stay intact.
		var hide = page.querySelector('input[name="hidecards"]'), list = page.querySelector('#stem-signin-list');
		if (hide && list) {
			hide.setAttribute('aria-controls', list.id);
			hide.addEventListener('change', function () {
				list.hidden = hide.checked;
			});
		}
		var kept = false, triedPrint = false;
		var print = page.querySelector('.stem-signins-print'), copyAll = page.querySelector('.stem-signins-copy');
		var notice = page.querySelector('.stem-signins-keep'), next = page.querySelector('.stem-signins-next');
		var keep = function (words, sure) {
			kept = sure;
			notice.textContent = words;
			notice.classList.toggle('stem-why', !sure);
			notice.classList.toggle('stem-done', sure);
			// the buttons stay where they are; only the filled one changes
			print.classList.remove('primary');
			next.classList.add('primary');
		};
		print.addEventListener('click', function () {
			window.print();
			triedPrint = true;
			say(print, notice.dataset.again); // the browser does not tell whether anything was printed
			if (!kept) { keep(notice.dataset.printed, false); } // a copy made before still stands
		});
		copyAll.addEventListener('click', function () {
			var rows = Array.from(page.querySelectorAll('table tr')).map(function (row) {
				return Array.from(row.cells).map(function (cell) { return cell.textContent.trim(); }).join('\t');
			});
			copyFrom(copyAll, rows.join('\n') + '\n\n' + page.dataset.site, function () { keep(notice.dataset.copied, true); });
		});
		// the passwords cannot be shown again, so leaving without them asks first
		stemSaveBar.guard({
			dirty: function () { return !kept; },
			words: function () {
				if (triedPrint) {
					return {title: page.dataset.check, body: page.dataset.printWhy, stay: page.dataset.stay, leave: page.dataset.go};
				}
				return {title: page.dataset.ask, body: page.dataset.why, stay: page.dataset.stay, leave: page.dataset.leave};
			}
		});
	}

	// ---- the join link ----
	var join = document.getElementById('join');
	if (!join) { return; }
	function openIfAsked() {
		if (location.hash === '#join') { join.closest('details').open = true; join.scrollIntoView(); }
	}
	window.addEventListener('hashchange', openIfAsked);
	openIfAsked(); // a closed class explains how to open it instead
	if (!join.querySelector('.stem-join-ways')) { return; }
	var ways = JSON.parse(join.querySelector('.stem-join-ways').textContent), way = ways[0];
	var screen = join.querySelector('.stem-join-screen'), code = join.querySelector('.stem-join-code');
	var pick = document.getElementById('stem-join-key');
	if (pick) {
		pick.addEventListener('change', function () {
			way = ways[pick.value];
			join.querySelector('.stem-join-link').textContent = way.link;
			join.querySelector('.stem-join-copy').dataset.copy = way.link;
			join.querySelector('.stem-join-copy-all').dataset.copy = way.say;
			join.querySelectorAll('.stem-join-word').forEach(function (word) { word.textContent = way.code; });
		});
	}
	join.querySelector('.stem-join-show').addEventListener('click', function () {
		code.textContent = '';
		jQuery(code).qrcode({width: 480, height: 480, text: way.link});
		screen.showModal();
	});
}());
