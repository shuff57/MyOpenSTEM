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
	function copyFrom(button, text, then) {
		var words = button.dataset.words = button.dataset.words || button.textContent;
		copy(text).then(function () {
			button.textContent = '✓ ' + _('Copied');
			setTimeout(function () { button.textContent = words; }, 3000);
			if (then) { then(); }
		}, function () { button.textContent = _('Could not copy'); });
	}
	document.querySelectorAll('button[data-copy]').forEach(function (button) {
		button.addEventListener('click', function () { copyFrom(button, button.dataset.copy); });
	});

	// ---- the new passwords ----
	var page = document.querySelector('.stem-signins');
	if (page) {
		var kept = false;
		var print = page.querySelector('.stem-signins-print'), copyAll = page.querySelector('.stem-signins-copy');
		var notice = page.querySelector('.stem-signins-keep'), next = page.querySelector('.stem-signins-next');
		var keep = function (words) {
			kept = true;
			notice.textContent = words;
			notice.classList.remove('stem-why');
			notice.classList.add('stem-done');
			print.classList.remove('primary');
			copyAll.classList.remove('primary');
			next.classList.add('abutton', 'primary');
		};
		if (matchMedia('(max-width: 600px)').matches) { // a phone copies or shares more often than it prints
			print.classList.remove('primary');
			copyAll.classList.add('primary');
			print.before(copyAll);
		}
		print.addEventListener('click', function () {
			window.print();
			keep(notice.dataset.printed);
		});
		copyAll.addEventListener('click', function () {
			var rows = Array.from(page.querySelectorAll('table tr')).map(function (row) {
				return Array.from(row.cells).map(function (cell) { return cell.textContent.trim(); }).join('\t');
			});
			copyFrom(copyAll, rows.join('\n'), function () { keep(notice.dataset.copied); });
		});
		// The passwords cannot be shown again, so leaving without them asks first: a link here asks in our words,
		// anything else (Back, reload, closing the tab) gets the browser's own question.
		document.addEventListener('click', function (event) {
			var link = event.target.closest('a[href]');
			if (kept || event.defaultPrevented || !link || link.target === '_blank' || event.ctrlKey || event.metaKey ||
				event.shiftKey || /^(#|javascript:)/.test(link.getAttribute('href'))) { return; }
			if (confirm(page.dataset.ask)) {
				kept = true;
				setTimeout(function () { kept = false; }, 3000);
			} else {
				event.preventDefault();
			}
		});
		window.addEventListener('beforeunload', function (event) {
			if (!kept) { event.preventDefault(); event.returnValue = ''; }
		});
	}

	// ---- the join link ----
	var join = document.getElementById('join');
	if (!join || !join.querySelector('.stem-join-ways')) { return; }
	var ways = JSON.parse(join.querySelector('.stem-join-ways').textContent), way = ways[0];
	var screen = join.querySelector('.stem-join-screen'), code = join.querySelector('.stem-join-code');
	var pick = document.getElementById('stem-join-key');
	if (pick) {
		pick.addEventListener('change', function () {
			way = ways[pick.value];
			join.querySelector('.stem-join-link').textContent = way.link;
			join.querySelector('.stem-join-copy').dataset.copy = way.link;
			join.querySelector('.stem-join-copy-all').dataset.copy = way.say;
			join.querySelectorAll('.stem-join-word').forEach(function (word) { word.textContent = way.key; });
		});
	}
	join.querySelector('.stem-join-show').addEventListener('click', function () {
		code.textContent = '';
		jQuery(code).qrcode({width: 480, height: 480, text: way.link});
		screen.showModal();
	});
	function openIfAsked() {
		if (location.hash === '#join') { join.open = true; join.scrollIntoView(); }
	}
	window.addEventListener('hashchange', openIfAsked);
	openIfAsked();
}());
