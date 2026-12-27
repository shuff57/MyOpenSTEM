# Guided practice

## Rules

- Preserve the prompt, answer fields, scoring tolerances, weights and version order of an
  existing question. Add `$hintloc` between the setup and the first task. Use it outside a
  paragraph because a hint can contain a whole block of HTML.
- Give students a question to think about first. After a miss, offer a method. After a second
  miss, substitute the givens and leave the calculation to the student. The engine displays
  one hint at a time. Include earlier steps in each later hint so they stay available.
- Base feedback on a previous, submitted, incorrect answer. Check for a numeric value before
  comparing it, since a blank and a submitted zero are different. Use fixed author text.
  Never insert student input into HTML. If multiple fields are wrong, address one useful
  correction at a time. Reserve correctness feedback for practice with scores shown.
- Work through the same version using variables already in CONTROL. Include the units,
  requested rounding and an interpretation. Calculate with full precision. Put the result
  and any graph that discloses it only in SOLUTION. The engine releases it with answers.
- Use RESOURCES for relevant, verified HTTPS links that students can open while answering.
  Choose a short label for each reading, explanation or simulation. Check the destination,
  including the rest of the page and any narrated examples. Choose examples with
  different data from the assigned questions. Link to pages that give away an answer
  only in the released SOLUTION. Omit RESOURCES if there is no suitable source.
  Keep BOOK last and private.

## Question code

This invented number question has four versions. Put the usual ID, TITLE and TYPE headers
above these blocks. Replace the example link with an approved lesson or omit RESOURCES.

```text
=== CONTROL
$v = rand(0,3)
$sizes = array(9,16,36,144)
$n = $sizes[$v]
$mu = 48
$sigma = 12
$se = $sigma/sqrt($n)
$answer = $se
$readerlabel = "Standard error in grams"
$first = "<details><summary>Get a hint</summary><p>Does one point represent a parcel or a group average?</p></details>"
$method = "<details><summary>Choose a method</summary><p>Divide the individual spread by the square root of the group size.</p></details>"
$setup = "<details><summary>Use these numbers</summary><p>Calculate $sigma / √$n. The result is in grams.</p></details>"
$retry = ""
$entry = getstuans($stuanswers,$thisq,0)
if ($scoreiscorrect[$thisq] == 0 && is_numeric($entry) && $entry == $sigma) {
  $retry = "<div class='stem-retry'>That spread describes one parcel. How does averaging change it?</div>"
}
$hints[0] = "<div class='stem-coach'>$first</div>"
$hints[1] = "<div class='stem-coach'>$retry$first$method</div>"
$hints[2] = "<div class='stem-coach'>$retry$first$method$setup</div>"
=== QTEXT
<p>Parcel masses follow a normal distribution with mean $mu grams and standard deviation
$sigma grams. A sample contains $n independently chosen parcels.</p>
$hintloc
<p>What is the standard error of the sample mean, in grams? $answerbox</p>
=== SOLUTION
<div class="stem-walkthrough">
<details open><summary>Find the spread</summary>
<p>The mean stays at $mu grams. The standard error is $sigma / √$n = $se grams.</p></details>
<details><summary>Compare the curves</summary>
<p>Both curves use the same axes. Look at the width of each curve.</p>
<div class="stem-curve-pair">
<div class="stem-density" data-kind="normal" data-label="One parcel" data-mean="$mu" data-sd="$sigma">
<p class="stem-plot-alt">Individual masses have a standard deviation of $sigma grams.</p></div>
<div class="stem-density" data-kind="normal" data-label="Mean of $n" data-mean="$mu" data-sd="$se">
<p class="stem-plot-alt">Averages of $n masses have a smaller spread of $se grams.</p></div>
</div></details></div>
=== RESOURCES
Review sample means | https://example.org/lessons/sample-means
=== BOOK
Synthetic practice example.
```

For multipart part `i`, use `$scoreiscorrect[$thisq][i]` and `getstuans($stuanswers,$thisq,i)`
with the same zero-based index. For a choice, match its original option index. The engine
may shuffle what the student sees. Check a multiple selection with `stuansready` using the
`multans` type.

Use two distinct labels and a written description per pair. Set positive standard deviations.
Optional `data-cuts="3|5"` and `data-shade="middle"` or `"tails"` use two ordered limits.
For a single limit use `data-cuts="3"` with `"left"` or `"right"`. These switches never
submit an answer. Both descriptions should teach the comparison without the graph.

Run the checker with `--blind`. Verify the original keys and student text on each version.
In the preview, submit a blank, the individual spread, a different error and the correct
answer. Check that feedback follows the most recent try. With a student account, verify
that no solution arrives before answer release and that switching curves leaves scores intact.
