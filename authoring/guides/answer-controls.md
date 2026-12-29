# Answer controls for standalone fields

## Rules

- Keep the original response type, number and order of parts, units, weights, precision, tolerance, shuffle rules and answer keys. The wrapper changes how a student enters an answer. It supplies no grading logic.
- Follow what the prompt asks for in **every** version. Use the same public range for every student. A proportion, a percent, a percentile rank and a percentile cutoff are different quantities. A sum of overlapping percentages can exceed 100. Use a plain number for that sum.
- One field gets one interaction. Keep existing graphs, number lines, intervals, matching, hypotheses and linked inputs intact. Leave worksheet cells in their table. Use the original answer box once. Never add a second input or serialize marks made to rule out choices.
- Keep an exact typing path, a short reader label and instructions that work with a keyboard or without the extra controls. Keep correctness feedback, hints and the worked solution separate from the submission.
- Use `answer-controls` in the plan's interaction column. For hints and worked steps also use `guided-practice`. In Assessment Studio, draft ordinary supported fields. Add the markup below in the question editor's HTML mode.

For coefficients, Lewis structures, molecular geometry and gas measurements, see [Chemistry](chemistry.md). Those models can share the original fields and their exact entry controls.

## Question code

Wrap a single `number` or `calculated` box in `<span class="stem-entry">…</span>`. For a single-part question use `$answerbox`. The optional `data-mode` and `data-places` attributes belong on that span. Choose between 0 and 9 places. For example, 3 places gives a step of 0.001. Preserve all meaningful digits the student types.

| Mode | Use it for | Default step |
|---|---|---|
| omitted or `number` | Measurements, differences or another unbounded value | Last decimal place typed, initially 1 |
| `count` | Nonnegative whole counts | 1 |
| `probability` | Proportions, probabilities, areas or p-values between 0 and 1 | 0.0001 |
| `percent` | Quantities from 0 to 100 percent | 0.01 |
| `percentile` | Percentile ranks from 0 through 100 | 1 |
| `correlation` | Signed correlation coefficients from −1 to 1 | 0.0001 |
| `zscore` | Standardized values on a symmetric scale that expands beyond ±4 | 0.01 |
| `term` | One short `string` answer with Clear and Undo | Omit places |

For example, use a percent scale when 35 means 35 percent. Use a probability scale when the answer should be 0.35. For an actual cutoff, use the observation's units and see the [distribution guide](distributions.md). Never infer a range from the keyed result.

```qtext response-tools
<div class="stem-responses">
  <p>A box contains $total tiles, including $green green tiles. Each tile is equally likely to be drawn.</p>
  <p>Find the probability of drawing green. Round to 2 decimal places.
  <span class="stem-entry" data-mode="probability" data-places="2">$answerbox[0]</span></p>
  <p>How many tiles are a different color?
  <span class="stem-entry" data-mode="count">$answerbox[1]</span></p>
  <p>Which statements follow? Select all that apply.</p>
  $answerbox[2]
</div>
```

```control response-tools
$anstypes = array("number","number","multans")
$readerlabel = array("Probability of green","Count of other colors","Statements about the draw")
$total = 40
$green = 14
$answer[0] = $green/$total
$answer[1] = $total-$green
$abstolerance[0] = 0.005
$abstolerance[1] = 0.5
$questions[2] = array("Green is a possible outcome.","Exactly half the tiles are green.","Over half the tiles are not green.")
$answers[2] = "0,2"
```

The wrapper `<div class="stem-responses">` enables tools for ordinary choices and worksheets inside it. For long statements, students can rule out an option locally, restore it or select it. A mark never changes the radio value. Short choices sit side by side when space permits. An eligible dropdown still has its native select and gains a second tap to clear a selection. Checkboxes show a selected count and Clear selections. An ordinary `table.stats` or `table.stem-contingency` with at least three editable answer fields gets a filled count and Next blank. The count includes zero and ignores whitespace.

Test both paths. Type a fraction into a Calculated field, drag a scale, use the arrow keys and press Delete. Enter zero, leave a different box blank, then save and resume. Clear and restore a dropdown, leave a partial checkbox group, and test final locking. A fixed step must reach an accepted value. Keep the answers valid without the widgets. See [the teacher example](../../docs/intro-statistics.html#response-tools) for a second complete question.
