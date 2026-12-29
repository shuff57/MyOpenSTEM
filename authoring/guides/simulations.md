# Interactive statistics and sampling

## Rules

- Grade responses from the stated model. Random draws can change on every run.
- State the model, units and rounding. Draw only givens and student entries. Keep solutions
  out of settings, scale limits, alternative text and later parts.
- The ordinary inputs carry the answers. Use one box per graded quantity and label it so
  students can complete the task by typing or choosing options alone.
- Choose a positive step matching the requested precision. For precision axes and series, the
  range must divide into at most 10 million whole steps. Use the same scale across versions
  when possible. Leave room around answers unless the model fixes the limits.

## Question code

These are multipart fragments. Define version data and keys in CONTROL. Place each
`$answerbox[i]` once in QTEXT. For a single part use `$answerbox` and unindexed settings.
Use a `div` for each control. Each `data-source` name identifies one element in the question.
For complete working pairs, see the [teacher examples](../../docs/intro-statistics.html).
Match the response format and requested precision. Keep the original field order and
weights when improving an existing question. Verify that changing one entry never
writes another answer, even when both contribute to the same figure.

**Place a statistic or cutoff.** Use one `number` on a precision axis with a short `data-label`.
For a z test give the claim, sample mean, sample size and known population standard deviation.
Derive `$tailIndex` from the alternative hypothesis in each version.

```control statistic
$anstypes = array("choices","number")
$questions[0] = array("Left tail","Right tail","Two tails")
$displayformat[0] = "vert"
$answer[0] = $tailIndex
$answer[1] = ($mean-$mu0)*sqrt($n)/$sigma
$abstolerance[1] = 0.005
```

```qtext statistic
<p>Which tail or tails give the p-value?</p>
<div class="stem-tail" data-kind="normal">$answerbox[0]</div>
<div class="stem-axis" data-precision="1" data-min="-5" data-max="5" data-step="0.01"
  data-label="Test statistic" data-kind="normal" data-shade="choice">
  <div>Place the z statistic or enter it to 2 decimal places. $answerbox[1]</div>
</div>
```

`data-shade="choice"` follows one `stem-tail` part. With several tests, put the same
`data-tail="test1"` on the axis and its tail picker. Give each pair a distinct name.
The two responses earn credit independently. The drawing computes no probability.
If the direction is given, use `left` or `right`. Use `tails` only for a fixed normal or t model.
Omit `data-shade` for an unshaded curve.

Match `data-kind` to the model. A `normal` curve uses `data-mean` and `data-sd` (defaults 0 and 1).
Use `data-df` for `t` or `chi`, both `data-df` and `data-df2` for `f`, and `data-rate` for
`exponential`. Standard deviations, degrees of freedom and rates must be positive.
Start `chi`, `f` and `exponential` axes at zero or above. For `uniform` use the support limits.

For a parameter the student supplies, link a number box outside the axis. Here the
t curve uses their degrees of freedom. Omit the fixed `data-df`. Leave graded
parameters off any separate `stem-tail` sketch too.

```qtext df
<p>Degrees of freedom <span data-source="df">$answerbox[0]</span></p>
<div class="stem-axis" data-precision="1" data-min="-6" data-max="6" data-step="0.001"
  data-label="Critical value" data-kind="t" data-df-from="df" data-shade="right">
  <div>Place the upper critical value or enter it to 3 decimal places. $answerbox[1]</div>
</div>
```

The same pattern works with `data-mean-from`, `data-sd-from`, `data-df2-from` and `data-rate-from`.
Place a percentile cutoff in the original units and a z score on the standard scale.
For a normal curve of sample means, give the population standard deviation in `data-sd`
and the sample size in `data-n`. If students must find the standard error, omit `data-n`
and link `data-sd-from` to their answer or ask for a prediction in the experiment below.

**Choose the distribution.** Wrap a separate vertical `choices` part in
`<div data-source="model">$answerbox[0]</div>`. Give each option exactly one model span, as in
`<span data-model='t' data-df='14'>Student t, 14 df</span>`. Set
`data-kind="selected" data-model-from="model"` on the single precision axis.
The drawing follows the selected label even after shuffling.

- Use `normal`, `t`, `chi` or `f`. A chi-square or F curve requires a nonnegative scale.
  Use `data-model="scale"` for an option without enough information to draw a curve.
- Set shared parameters on the axis. An option's `data-mean`, `data-sd`, `data-df` or
  `data-df2` overrides the matching parameter. For a normal option `data-n` on the
  axis still scales the spread. Link graded parameters to their own fields. Leave them
  out of the options. Use `data-shade="choice"` for a separate tail selection.
  Only normal and t models show two-tail shading.

**Mark several statistics.** Use `stem-marks` for 2 to 5 independent `number` parts
on a common scale. Set `data-min`, `data-max` and `data-step` as on a precision axis.
List a short label per field in document order, such as `data-labels="Mean|Median"`.
An optional `data-points` strip shows given observations.

For an existing table, mark each field with its own source name, such as
`<span data-source="a">$answerbox[0]</span>`. Set `data-inputs="a|b"` on an empty
`stem-marks` wrapper in label order. A single `stem-axis` uses `data-input="a"`.
Each name must point to one distinct number box. Omit `data-mode` on `stem-marks`.

```qtext markers
<p>Compare the mean and median for these queue lengths in people. $data</p>
<div class="stem-marks" data-min="0" data-max="10" data-step="0.1"
  data-labels="Mean|Median" data-points="$data">
  <div>Mean, to one decimal place $answerbox[0]</div>
  <div>Median, to one decimal place $answerbox[1]</div>
</div>
```

Use the [box plot recipe](../../docs/intro-statistics.html#quartiles) and `build.md`
for a five-number summary with whiskers ending at the minimum and maximum.

**Plan a sample size.** Ask for the smallest whole sample size meeting a target margin.
Use one `number` part with step 1. For a two-sided interval for a mean, state the confidence
level, known population standard deviation and target margin in the original units.

```control planning
loadlibrary("stats")
$z = invnormalcdf((100+$level)/200,8)
$answer[0] = ceil(($z*$sigma/$goal)^2)
$answerformat[0] = "integer"
$abstolerance[0] = 0.5
```

```qtext planning
<div class="stem-axis" data-precision="1" data-min="1" data-max="1000" data-step="1"
  data-label="Sample size" data-goal="$goal" data-sigma="$sigma" data-level="$level">
  <div>Smallest sample size, whole number. $answerbox[0]</div>
</div>
```

- Use a percentage level of 80, 90, 93, 95, 98 or 99. If a rounded z is given, replace
  `data-level` with `data-critical` and use the same z in CONTROL.
- For a proportion replace `data-sigma` with a given `data-proportion="0.5"` or a student's
  `data-proportion-from="p"`. Use a decimal proportion strictly between 0 and 1 and a
  `data-goal` in percentage points. Key `ceil(($z/($goal/100))^2*$p*(1-$p))` from version data.
- For `data-proportion-from="p"`, place one number box or radio group above the axis
  in a wrapper with `data-source="p"`. Use decimal option labels or a span in each
  label, as in `<span data-proportion='0.4'>40%</span>`.
  For a choice without a numerical estimate, use `data-proportion="none"` on the span.
  The sample size scale stays available without a planning curve.
- Add `data-compare="3"` for a second given target margin in the same units.
  Both margins must be positive. The axis submits only one sample size.
- For a given full interval width, the target margin is half that width. If the
  margin is graded separately, use a plain axis for sample size to avoid revealing it.
- Start at 1 and set the maximum no higher than 1,000,000. Check the unrounded margin
  meets the goal at the keyed size. For a size above 1, verify one fewer misses the goal.

**Compare given quantities.** For a submitted percentage, use a precision axis from 0 to 100.
Show whole counts with `data-inside="6" data-total="20"` (total 1 to 200, inside count
0 to total) or two positive interval half-widths with `data-widths="1.96|2.13"`
(reference first). Give these values in the prompt.

```qtext width
<p>A larger sample reduces the margin of error from $old minutes to $new minutes.
By what percent does the full confidence interval width decrease?</p>
<div class="stem-axis" data-precision="1" data-min="0" data-max="100"
  data-step="0.1" data-widths="$old|$new" data-label="Decrease (%)">
  <div>Percent decrease, to one decimal place $answerbox[0]</div>
</div>
```

For this version choose `0 < $new < $old` and key `100*($old-$new)/$old`.
Keep the reference first if you change the wording to an increase.

**Build a probability bar chart or step graph.** Use `stem-series` for 2 to 12 categories.
Use `bars` for individual probabilities or counts and `steps` for cumulative probabilities.
The scale starts at zero. Supply a maximum and a step. Keep fields in label order.
Slots are equally spaced. Labels over six characters display as row numbers.

```qtext cdf
<p>Build the cumulative distribution. At each x enter `P(X <= x)` to 2 decimal places.</p>
<div class="stem-series" data-type="steps" data-max="1" data-step="0.01" data-labels="0|1|2">
  <div>At 0 $answerbox[0]</div>
  <div>At 1 $answerbox[1]</div>
  <div>At 2 $answerbox[2]</div>
</div>
```

- Give the observations or model. Use one `number` part per height. Put steps in
  increasing x order. Each height includes the mass at its left endpoint. Include the
  final entry. Before rounding, verify that masses sum to 1 and the cumulative values
  never decrease and end at 1.
- Keep an existing table inside the wrapper. If it contains other answers, wrap each height
  in `<span class="stem-value">$answerbox[0]</span>`, adjusting indexes. When students also
  enter the x values, omit `data-labels` and mark every x field with `class="stem-x"` on its span.
- For expected bars, `data-observed="23,@wet,16"` shows two given counts and one from
  the student's number box marked `data-source="wet"`. Use `data-shared="1"` with
  just one height field for a common expected count.
- To build bars from a given cumulative distribution, use `data-cumulative="0.1,0.65,1"`.
  Use only one of these lists. Include one value per label within the scale. Repeat all
  givens in the prompt or table. Step plots accept neither overlays nor shared entries.

**Select outcomes.** Wrap one `multans` part. Include all distractors. The player follows
the labels, even if shuffled. Keep a natural numerical order with `$noshuffle`.

```control counts
$questions[0] = array("0","1","2","3","4")
$answers[0] = $countIndexes
$noshuffle[0] = "all"
```

```qtext counts
<p>Which counts give at least $k successes in four trials? Select all that apply.</p>
<div class="stem-events" data-view="counts">$answerbox[0]</div>
```

Set `$countIndexes` to a comma-separated string of matching zero-based option indexes.
Use 2 to 36 distinct, short, nonempty plain-text labels subject to the view's limits.
For `multans` include at least two correct options and one distractor in every version.

| `data-view` | Labels |
|---|---|
| `counts` | Numbers or `X = 3` style labels, including decimals or negatives |
| `die` | Integers from 1 through the number of faces |
| `coins` | HH, HT, TH, TT or all eight ordered triples of H and T |
| `spinner` | 2 to 12 labels for equal sectors |
| `tiles`, `grid` | General outcomes |

For tiles, grids or spinners, `data-order="A|B|C"` fixes the picture order even when options
shuffle. Include each label exactly once. Optional `data-details="first|second|third"`
follows this order. Repeat any essential detail in the prompt.

For `counts`, optionally link one source of relative bar heights. Grade any total probability separately.

- `data-heights-from="mass"` reads a table marked `data-source="mass"` with exactly one
  numeric entry per offered count, in increasing count order.
- For Poisson use `data-lambda-from="rate"`. For binomial use `data-trials-from="n"`
  and `data-chance-from="p"`. Link each to a student entry as for degrees of freedom.
  Use nonnegative integer counts through 500 and a positive mean or trial count up to 500.
  For binomial use a whole trial count and a probability from 0 to 1 inclusive.

**Predict, then explore.** A student enters an expected count before running trials.
Use 1 to 1,000 trials with 2 to 100 equally likely outcomes numbered from 1. Use exactly
one of `data-above` or `data-below` for a strict inequality with a cutoff in that range.
Run the scale from 0 to the trial count in steps of 1. Choose a whole expected count
and key it from the probability and trial count.

```qtext trials
<div class="stem-axis" data-precision="1" data-min="0" data-max="30" data-step="1"
  data-trials="30" data-faces="6" data-above="4">
  <div>In 30 rolls of a fair six-sided die, how many results above 4 do you
    expect? Enter a whole number. $answerbox[0]</div>
</div>
```

**Predict the spread of sample means.** Use `stem-sampling` for random samples. Give
the population mean, positive standard deviation and an integer sample size from 2 to 500.
Choose a positive step that divides 1 evenly and keeps the rounded standard error positive.

```control sampling
$answer[0] = $sigma/sqrt($n)
$abstolerance[0] = 0.005
```

```qtext sampling
<p>Drying times are normal with mean $mu minutes and standard deviation $sigma minutes.
  Consider independent random samples of size $n. Enter your prediction first.
  As an optional check, simulate 100 samples and compare the standard deviation
  of the 100 sample means with your prediction.</p>
<div class="stem-sampling" data-mean="$mu" data-sd="$sigma" data-n="$n" data-step="0.01">
  <div>Standard error of the sample mean in minutes, to 2 decimal places. $answerbox[0]</div>
</div>
```

- One `number` part grades the standard error. For center and spread add `data-center="1"`
  and use two `number` parts in that order. A positive spread and any required center
  enable the experiment. Only the predictions are graded.
- The default population is normal. For a lognormal model with positive mean, set
  `data-population="positive"`. For resampling with replacement, omit `data-population`
  and use `data-points="2,2,4,8"`. List 2 to 200 observations in the prompt, including
  repeats. Set `data-mean` and `data-sd` to the list's mean and population standard deviation.
- For repeated confidence intervals use the coverage experiment in `distributions.md`.

**Use grouped or raw data.** Repeat the given frequency table or observations in the prompt.
State the quartile convention or grouped-data interpolation rule when it affects grading.
For grouped data, place an empty histogram immediately before the precision axes.
Put each answer box in its own axis outside the histogram.
Use 2 to 20 equal-width classes with increasing edges and one
more edge than counts. Counts are nonnegative integers with positive total.
Students can highlight bins for reference. Only the axis entries are submitted.

For example, supply three version-specific counts `$first`, `$second` and `$third`.
Keep the cut at a bin edge so the data determine the answer.

```control grouped
$answer[0] = 100*($second+$third)/($first+$second+$third)
$abstolerance[0] = 0.05
$readerlabel[0] = "Percent waiting at least ten minutes"
```

```qtext grouped
<p>Waits in minutes were grouped as follows. There were $first under 10,
$second from 10 to under 20 and $third from 20 to under 30.
What percent waited at least 10 minutes? Round to one decimal place.</p>
<div class="stem-bins" data-edges="0|10|20|30" data-frequencies="$first|$second|$third"></div>
<div class="stem-axis" data-precision="1" data-min="0" data-max="100" data-step="0.1" data-label="Percent">
  <div>Percent $answerbox[0]</div>
</div>
```

For a dot strip above a precision axis, add `data-points="1,2,3,4,4"` to it. Keep repeats.
Use up to 200 values within the scale.
To count observations, wrap one `number` box in
`<div class="stem-observations" data-points="1,2,3,4,4">` and close with `</div>`.
Supply 2 to 200 observations with at least two distinct values. Only the count is saved.
Use a selection part if the individual identities matter.

**Compare lines or residuals.** To refit a line, use `stem-scatter` with the supplied
`data-x`, `data-y`, `data-intercept` and `data-slope`. Add `data-refit="1"` and
a positive step such as `data-step="0.001"`. Put two `number` parts inside for the new
intercept and slope, in that order. Students can temporarily omit one point and adjust
the line themselves. State the fitting rule and any point to exclude. Only the coefficients
are submitted.
For a prediction give x and ask for a response in y units.

- For a signed residual use a plain precision axis with `data-orientation="vertical"`.
- For a residual band, put `data-source="fit"` on the `stem-scatter` with given pairs
  and two coefficient fields. Put `data-residuals-from="fit"` on a symmetric precision
  axis with `data-mode="distance"` and `data-marker="0"`. The strip uses all listed pairs
  and the student's intercept and slope. The submitted number is the nonnegative distance.

```qtext residual
<p>A model predicts $fit minutes for a trip that took $actual minutes.
Find the residual (observed time minus predicted time) in minutes.</p>
<div class="stem-axis" data-precision="1" data-orientation="vertical"
  data-min="-10" data-max="10" data-step="0.1" data-label="Residual" data-marker="0">
  <div>Residual, to one decimal place $answerbox[0]</div>
</div>
```

Key `$actual-$fit`. Keep a scale spanning zero even when a particular answer is positive.
For a line with an omitted observation, see the [refit recipe](../../docs/intro-statistics.html#refit).

**Check each version.** Read the text-only dump from the brief's check command. Solve it from
the givens and compare by part and label. Verify that the requested rounded value is reachable
on the scale and earns full credit. Check that entries one unit of the requested precision
above and below it fail. Check both endpoints of a discrete event and verify option indexes
against the original list.

## App fields

For statistics questions, preserve the requested count and types. Use only supported JSON
fields and plain-text prompts. Never add HTML, scripts, engine code or new chart or question types.
For an interval, ask for lower and upper bounds in separate number parts when multipart is allowed.
For a cutoff, prediction or minimum sample size, ask for the value with units and precision.
Distinguish proportions from percentages and percentile ranks from cutoffs in the original units.
For a requested entry scale or choice tool, describe the answer and its unit in plain text.
For a discrete event, ask which outcomes qualify or ask for its probability. For sampling or coverage,
ask for the predicted standard error or expected coverage. Never grade a random run. Keep answers
out of later prompts. For a requested statistics control, draft ordinary inputs with directions
that work as written. In the composer reply, explain that the control requires a manual edit
and point to Interactive statistics examples in the question editor.
For guided practice, keep the solution and later hints out of the student prompt.
In the composer reply, suggest a conceptual hint, a method and a setup using the given
numbers. Name a likely mistake. Point the teacher to “Add hints and a worked solution”
in that guide for the manual steps. Only suggest lesson links the teacher supplied.
