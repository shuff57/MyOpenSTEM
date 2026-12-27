# Areas, tails and intervals

## Rules

- Give the model, units and event in the text. Ask students to shade only when the cutoffs are given. Keep any quantity students must calculate out of the plot attributes, field labels and other prompts.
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

**Shade an event.** Supply a single `choices` part for one region or a `multans` part when more than one region can be selected. Give one cutoff for two regions or two increasing cutoffs for three. Cutoffs must lie inside the support.

    $questions[0] = array("Left","Right")
    $questions[1] = array("Left","Middle","Right")

    <p>Shade the area above 12. Choose the region to the left or right of the mark.</p>
    <div class="stem-density" data-kind="normal" data-mean="10" data-sd="2" data-cuts="12">$answerbox[0]</div>
    <p>Shade the area outside the interval from 2 to 5. Select every region that applies.</p>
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

**Choose a tail.** Ask which tail or tails give the p-value. Use one `choices` part. The pictures show direction only. Omit cutoffs.

    $questions[2] = array("Left tail","Right tail","Two tails")

    <div class="stem-tail" data-kind="t" data-df="12">$answerbox[2]</div>

**Place a value.** Wrap one `number` part. Use a positive step, default 1, that divides the range into at most 200 equal steps. In each version the value at the requested precision must fall on a stop and earn full credit. Students can tap, drag or type.

    <div class="stem-axis" data-min="-4" data-max="4" data-step="0.1">
      <div>Place the z score or enter it to one decimal place. $answerbox[3]</div>
    </div>

**Enter bounds.** Wrap two numeric parts in order. The segment updates as the student types decimal values. The player warns about reversed bounds and leaves both entries intact.

    <div class="stem-interval">
      <div>Lower bound, round to 2 decimal places. $answerbox[4]</div>
      <div>Upper bound, round to 2 decimal places. $answerbox[5]</div>
    </div>
