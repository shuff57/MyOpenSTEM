# Areas, tails and intervals

## Rules

- Give the model, units and event in the text. Use fixed cuts for given limits. To label a sketch with two limits students calculate, link it to their interval entries. Keep any quantity students must calculate out of the plot attributes, field labels and other prompts.
- Use plain decimal numbers in the attributes. A vertical bar separates values in a list. Each value can come from the question's version variables.
- Use the exact option labels below with ordinary vertical radio buttons or checkboxes. The player finds the regions by label even when the engine shuffles the list. Each answer still goes through the engine's regular grading and saving.
- Label the fields and give the rounding rule. Keep the problem solvable using just the text and ordinary inputs. Give a fixed picture a text description that includes its scale and any shading.

## Question code

**Build a pair of hypotheses.** Use two independent `choices` parts with the same six symbols.
Keep them in the same order so students can compare the statements. Set each part's answer
from the version. The player only echoes the selections. Both statements also work as plain
radio groups. Escape the less-than and greater-than signs.

    $questions[0] = array("=","≠","≥","&lt;","≤","&gt;")
    $questions[1] = $questions[0]
    $displayformat[0] = "vert"
    $displayformat[1] = "vert"
    $noshuffle[0] = "all"
    $noshuffle[1] = "all"

    <div class="stem-hypotheses">
      <p>Choose one symbol for each hypothesis.</p>
      <div class="stem-relation" role="group" aria-label="Null hypothesis">
        <div class="stem-expression"><b>H<sub>0</sub> · Null</b>
          <span>μ <span class="stem-operator">?</span> $value</span></div>
        $answerbox[0]
      </div>
      <div class="stem-relation" role="group" aria-label="Alternative hypothesis">
        <div class="stem-expression"><b>H<sub>a</sub> · Alternative</b>
          <span>μ <span class="stem-operator">?</span> $value</span></div>
        $answerbox[1]
      </div>
    </div>

When students supply the value, put the numeric part inside `.stem-claim` in the same wrapper.
Replace both given values with `<span class="stem-value">claimed value</span>`.
An optional `.stem-parameter` choice can start each label with the AsciiMath expression
`mu`, `p`, `bar x` or `hat p`. Use `<span class="stem-symbol">parameter</span>` in both
expressions to show the selection. Keep the prompts meaningful before the student enters anything.

**Shade an event.** Supply one `choices` part for a single region or one `multans` part for
several regions. Give one cutoff for two regions or two increasing cutoffs for three. Cutoffs
must lie inside the support. Leave `data-shade` off a graded choice. Ask for the numerical
probability separately if the task requires it.

    $questions[0] = array("Left","Right")
    $questions[1] = array("Left","Middle","Right")

    <p>Shade the area above 12. Choose the region to the left or right of the mark.</p>
    <div class="stem-density" data-kind="normal" data-mean="10" data-sd="2" data-cuts="12">$answerbox[0]</div>
    <p>Shade the area outside the interval from 2 to 5. Select all that apply.</p>
    <div class="stem-density" data-kind="uniform" data-min="0" data-max="8" data-cuts="2|5">$answerbox[1]</div>

| Distribution | `data-kind` | Parameters |
|---|---|---|
| Normal | `normal` | `data-mean` and positive `data-sd`, default 0 and 1 |
| Student t | `t` | positive `data-df` |
| Uniform | `uniform` | `data-min` below `data-max` |
| Exponential | `exponential` | positive `data-rate` in inverse units |
| Chi-square | `chi` | positive `data-df` |
| F | `f` | positive numerator `data-df` and denominator `data-df2` |

**Read a fixed graph.** Place the graded question outside the plot. Set `data-shade` to `left`, `right`, `middle` or `tails`. The last two require two cutoffs. Omit shading and cutoffs to show just the shape. The vertical scale shows relative densities.

    <div class="stem-density" data-kind="normal" data-cuts="-1|1" data-shade="middle">
      <span class="stem-plot-alt">A bell curve centered at zero with the area between −1 and 1 shaded.</span>
    </div>

**Choose a tail.** Ask which tail or tails give the p-value. Use one `choices` part.
The pictures show direction only. Omit cutoffs. To shade the selected tail as a
student moves the statistic, link the picker to a precision axis in `simulations.md`.

    $questions[2] = array("Left tail","Right tail","Two tails")

    <div class="stem-tail" data-kind="t" data-df="12">$answerbox[2]</div>

**Place a value.** Wrap one `number` part. Use a positive step, default 1, that divides the range into at most 200 equal steps. In each version the value at the requested precision must fall on a stop and earn full credit. Students can tap, drag or type.
For a statistic or cutoff moving on a distribution, see `simulations.md`.

    <div class="stem-axis" data-min="-4" data-max="4" data-step="0.1">
      <div>Place the z score or enter it to one decimal place. $answerbox[3]</div>
    </div>

**Draw an interval.** Wrap two `number` parts in lower, upper order. Choose a scale
in the units of the problem. Keep the same scale when comparing intervals.
Students can drag across the ruler, tap one bound at a time or enter exact numbers.
The two boxes are the only submitted values. Reversed entries stay intact with a warning.

```qtext interval
<div class="stem-interval" data-min="0" data-max="20" data-step="0.01">
  <div>Lower bound, round to 2 decimal places. $answerbox[0]</div>
  <div>Upper bound, round to 2 decimal places. $answerbox[1]</div>
</div>
```

Use a positive step that matches the requested precision and divides the range into
at most 10 million whole steps. Zoom is available above 200 steps. Select a bound and use the
minus and plus buttons or arrow keys to move one step. Page Up and Page Down move
ten steps. Home and End select the extremes. A single `stem-axis` with
`data-precision="1"` and an explicit step also supports fine entry. With no scale
attributes, a legacy `stem-interval` just labels the two values as they are typed.

- Set `data-marker` only for a reference value supplied in the problem.
- An optional `data-kind="normal"` draws and shades the distribution in the same
  units. Supply `data-mean` and `data-sd` (defaults 0 and 1). For a sampling
  distribution of means with known population standard deviation, also give
  `data-n` for the sample size. For a standard t curve use `data-kind="t"`
  and `data-df`. Leave off the curve if these parameters are graded.
- For a scale you choose, keep the midpoint and ends independent of the answers.
  Check all versions.

**Find the center and margin of error.** For `data-mode="estimate"`, give both
endpoints in the prompt. Students place the center, then drag either end of their own interval
to set its margin. Use two `number` parts in center, margin order.

```qtext estimate
<div class="stem-interval" data-mode="estimate" data-min="$lo" data-max="$hi" data-step="0.01">
  <div>Point estimate, to 2 decimal places. $answerbox[0]</div>
  <div>Margin of error, to 2 decimal places. $answerbox[1]</div>
</div>
```

**Set a symmetric cutoff.** Use one `number` for the distance from a known center.
The marker must be halfway across the ruler, on a stop. Both points move together.

```qtext distance
<div class="stem-axis" data-precision="1" data-mode="distance"
  data-min="-4" data-max="4" data-step="0.001" data-marker="0" data-kind="normal">
  <div>Positive critical value, to 3 decimal places. $answerbox[0]</div>
</div>
```

**Link a sketch.** To use a student's limits as the labels on a separate area
question, put the same unique `data-bounds` name on the interval and a normal or
t sketch in that question. Omit `data-cuts`. The drawing is schematic. Describe
the marks as the lower and upper limits and ask for a region. Follow the rules
above for the three region choices, or use a fixed shading and text description.
Describe `$event` in words, such as "below the lower limit".

```control link
$questions[2] = array("Left","Middle","Right")
```

```qtext link
<div class="stem-interval" data-bounds="survey" data-min="-4" data-max="4" data-step="0.1">
  <div>Lower bound, to 1 decimal place. $answerbox[0]</div>
  <div>Upper bound, to 1 decimal place. $answerbox[1]</div>
</div>
<p>The two marks are your lower and upper limits. Shade the area $event.</p>
<div class="stem-density" data-bounds="survey" data-kind="normal">$answerbox[2]</div>
```

**Predict coverage, then explore.** Set the initial confidence level as a percentage (90, 95,
98 or 99). The experiment uses a separate normal population with mean 50
and standard deviation 10. Changing the level reuses the same samples. Sample
sizes 25 and 100 share the first 25 observations. The chart and expandable
table show the latest 20 intervals on a common scale. The coverage count uses
all draws and unrounded bounds. Draws are temporary and do not enter the grade.
Keep the graded part outside the experiment. Specify the level in the prompt
so changing it during exploration leaves the task clear. Choose a number of
intervals that makes the expected count a whole number.

```control coverage
$answer[0] = $trials*$level/100
$answerformat[0] = "integer"
$abstolerance[0] = 0.5
```

```qtext coverage
<p>For $trials confidence intervals at the $level% level, how many do you
  expect to contain the true mean? Predict first, then explore.</p>
<div class="stem-axis" data-precision="1" data-min="0" data-max="$trials" data-step="1">
  <div>Predicted count out of $trials (whole number). $answerbox[0]</div>
</div>
<div class="stem-coverage" data-level="$level"></div>
```
