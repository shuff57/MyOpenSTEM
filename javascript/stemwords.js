// How this site writes a percent and a score in the browser, the same on every page. The assignment player
// imports it too. includes/stemwords.php writes them the same way on the server, and writes every date.
window.stemWords = (function () {
	function translate(words) {
		return typeof window._ === 'function' ? window._(words) : words;
	}
	// "80%", a whole number. Never rounded up to 100, to a multiple of 5 (where grade lines and colors sit) or
	// to one of the marks (a pass mark, in percent), so 59.6% reads 59% and not a pass.
	function percent(got, possible, marks) {
		var exact = possible > 0 ? Math.round(1e8 * got / possible) / 1e6 : 0;
		var whole = Math.round(exact);
		[5 * Math.ceil(exact / 5)].concat(marks || []).forEach(function (mark) {
			if (exact < mark && mark <= whole) {
				whole = Math.floor(exact);
			}
		});
		return whole + '%';
	}
	// at most 3 decimals: a sum of tenths is 9.9, not 9.899999999999999. Words ("10 points") pass through.
	function tidy(number) {
		return isNaN(number) || number === '' || number === null ? number : Math.round(number * 1000) / 1000;
	}
	// "40 of 50". A score that is not a number ("N/A") stands alone.
	function points(got, possible) {
		return isNaN(got) ? String(got) : translate('%1 of %2').replace('%1', tidy(got)).replace('%2', tidy(possible));
	}
	// "40 of 50 (80%)"
	function score(got, possible, marks) {
		return points(got, possible) + (possible > 0 && !isNaN(got) ? ' (' + percent(got, possible, marks) + ')' : '');
	}
	return { percent: percent, points: points, score: score };
})();
