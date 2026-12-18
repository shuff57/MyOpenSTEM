<?php
if (PHP_SAPI !== 'cli') exit(2);
//Writes a static page that renders real projectile.php output the way a question
//would, with stand-in answer boxes and an initstack runner. Used by projectile_browser.py.
if (!function_exists('_')) { function _($s) { return $s; } }
$allowedmacros = array();
require __DIR__ . '/../assessment/libs/projectile.php';
$ops = array('v0' => 20, 'target' => 35, 'tol' => 1);
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title>projectile harness</title>
<style>.sr-only{position:absolute;left:-9999px}body{font-family:sans-serif;max-width:700px;margin:1em auto}</style>
<script>var initstack=[];</script></head><body>
<h2>A: question 1, empty answer</h2>
<?php echo projsetup('', 1, null, $ops); ?>
<p>Answer: <input type="text" id="qn0" name="qn0" size="8"></p>
<h2>B: question 2, saved angle 62.5</h2>
<?php echo projsetup('62.5', 2, null, $ops + array('h' => 3)); ?>
<p>Answer: <input type="text" id="qn1" name="qn1" size="8" value="62.5"></p>
<h2>C: question 3, part 1 of a multipart</h2>
<?php echo projsetup('', 3, 1, $ops); ?>
<p>Answer: <input type="text" id="qn3001" name="qn3001" size="8"></p>
<script>
var events = {};
['qn0','qn1','qn3001'].forEach(function (id) {
  ['input','change'].forEach(function (t) {
    document.getElementById(id).addEventListener(t, function () { events[id + ':' + t] = (events[id + ':' + t] || 0) + 1; });
  });
});
function runInit() { for (var i = 0; i < initstack.length; i++) { initstack[i](); } }
runInit();
</script>
</body></html>
