# Areas, tails and intervals

## Rules

- Give the model, units and event in the text. Ask students to shade only when the cutoffs are given. Keep any quantity students must calculate out of the plot attributes, field labels and other prompts.
- Use plain decimal numbers in the attributes. A vertical bar separates values in a list. Each value can come from the question's version variables.
- Use the exact option labels below with ordinary vertical radio buttons or checkboxes. The player finds the regions by label even when the engine shuffles the list. Each answer still goes through the engine's regular grading and saving.
- Label the fields and give the rounding rule. Keep the problem solvable using just the text and ordinary inputs. Give a fixed picture a text description that includes its scale and any shading.

## Question code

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
