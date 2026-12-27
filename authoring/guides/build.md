# Build-a-graph answers

The student drags or taps a graph into shape. The graph is a wrapper around ordinary answer boxes, so
scoring is per box and the boxes still work by typing. Use one whenever the source asks the student to
draw, construct, sketch or plot a graph.

## Rules

- Restructure, do not bolt on. The numbers the graph is made of (class counts, the five numbers) are the
  graph's boxes: do not also ask for them in separate boxes. Drop "which graph is correct" entirely. Reword
  any later part that relied on seeing the finished graph, and keep the parts that ask what it means.
- The graph must not hand over a later answer. If a part asks for a value the student places on the graph
  (the tallest count, the peak), drop that part.
- The axis must not leak answers: use a round `data-max` / `data-min` with headroom, never the tallest
  count, the minimum or the maximum, and keep the same limits in every version where the data allow.
- At most about 150 stops: `(max - min) / step`. Every right answer must be a stop, or say the rounding in
  the prompt and set a tolerance that accepts both the stop and the exact value and still rejects the
  likely wrong ones.
- Weights: the graph is about half the question. A column or stem row that holds nothing gets 0.1; other
  graph boxes get 1; the other parts together get the same total as the graph.
- Short labels on the axis; units in `data-xlabel` / `data-ylabel`. The prompt says "drag ... or type".
- At most about 8 bars or line points, 12 dot columns, 12 stem rows. Past that, ask about the graph instead.
- One `.stem-graph` per graph. Two graphs that are compared use the same `data-min` and `data-max`.
- Do not use a box plot graph where the whisker stops short of an outlier: its points are min to max.

## Question code

Bars (categories), `data-labels`; histogram, `data-edges` (one more edge than boxes):

    <div class="stem-graph" data-type="bars" data-labels="Bus|Car|Bike" data-max="30" data-xlabel="Travel"
      data-ylabel="Students"><div class="stem-boxes"><span>Bus: $answerbox[0]</span><span>Car: $answerbox[1]</span><span>Bike: $answerbox[2]</span></div></div>

    <div class="stem-graph" data-type="bars" data-edges="0|5|10|15" data-max="20" data-xlabel="Minutes"
      data-ylabel="Frequency"><div class="stem-boxes"><span>0 to under 5: $answerbox[0]</span>...</div></div>

- `data-step` (default 1) is the drag step: 0.01 for relative frequencies, with `data-max="0.5"`.
- Line graph: the same as bars with `data-type="line"` and `data-labels`.
- Dot plot: `data-type="dots"`, `data-labels` = every value on the axis, one box per value holding its
  count, `data-max` = most dots in a column (with headroom).
- Box plot: `data-type="box"`, `data-min`, `data-max`, `data-step`, `data-xlabel`, and exactly five
  `number` boxes in the order minimum, Q1, median, Q3, maximum. To ask students to identify
  the parts, set `data-labels="A|B|C|D|E"` and label the five inputs with the same letters.
  Omit the attribute for the standard statistical labels.
- Every graph box is a `number` part. Counts take `$abstolerance[i] = 0.5`.
- `$labels`, `$max` and so on may be variables: `data-labels="$labs"`.

### Stem-and-leaf plot

`data-type="stem"` with `data-stems="3|4|5"`, one `string` box per stem, holding that row's leaves. The
number of rows changes with the version, so build parts in a loop and write boxes as `[AB$k]`:

    for ($k=0..$m) {
      $anstypes[$k] = "string"
      $strflags[$k] = "remove_whitespace=true,ignore_commas=true"
      $answer[$k] = $leaves            // "0357": digits in order; "-" for a row with none
      $spans = $spans . "<span>Stem $stem: [AB$k]</span>"
    }
    $c = $m+1                          // later parts follow: $anstypes[$c] = "choices", $answerbox[$c]

    <div class="stem-graph" data-type="stem" data-stems="$stemlist"><div class="stem-boxes">$spans</div></div>

Say in the prompt: the key (for example 2|7 = 27), leaves smallest to largest, and a dash (-) marks a row
with no leaves. At most about 40 leaves in all.

## Checking

`check.sh` fails a graph whose box count is wrong or whose answer is off the axis or cannot be dragged to.
It cannot tell whether the graph shows the right labels: open the question and look.
