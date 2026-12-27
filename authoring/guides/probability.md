# Interactive probability questions

## Rules

- For an event in a list of possible outcomes, use `stem-events` in `simulations.md`.
- Give the sets, events and units in the prompt. Define A and B explicitly for a Venn diagram.
- Use ordinary graded parts inside these wrappers. Keep labels and directions meaningful when the student uses the plain controls.
- Ask for each value once. A later part can ask for an interpretation or a probability derived from the diagram. Check that no completed table or option reveals an earlier answer.
- Use short labels and give the rounding rule. Set `$answeights` so a large set of routine placements leaves enough credit for reasoning.

## Question code

**Shade regions.** Wrap one `multans` part, or one `choices` part for a single region. Use exactly these four labels. The player matches the labels even when shuffled.

    $questions[0] = array("A only","Both","B only","Neither")

    <div class="stem-venn">$answerbox[0]</div>

**Place outcomes.** Give each outcome a short, unique name in bold and one `choices` part with the same four labels and `$displayformat[$i] = "select"`. Students can tap an outcome and its region or edit the lists.

    <div class="stem-sortvenn">
      <div><b>H</b> $answerbox[0]</div>
      <div><b>T</b> $answerbox[1]</div>
    </div>

**Fill regions.** Supply exactly four numeric parts in this order. Specify counts or probabilities.

    <div class="stem-fillvenn">
      <div>A only $answerbox[0]</div>
      <div>Both $answerbox[1]</div>
      <div>B only $answerbox[2]</div>
      <div>Neither $answerbox[3]</div>
    </div>

**Complete a two-stage tree.** Explain the branch order and any replacement rule. Give the two first-stage probabilities, then the conditional probabilities under the first branch, then those under the second. Use two or three children per branch, the same number on both sides. Label each branch in bold. Ask for path products separately.

    <div class="stem-probtree">
      <div><b>H</b> $answerbox[0]</div>
      <div><b>T</b> $answerbox[1]</div>
      <div><b>H</b> $answerbox[2]</div>
      <div><b>T</b> $answerbox[3]</div>
      <div><b>H</b> $answerbox[4]</div>
      <div><b>T</b> $answerbox[5]</div>
    </div>

**Complete a table.** Use a single header row and row labels in the first column. Put numeric parts directly in the missing cells. Aim for four columns or fewer including labels, with `$answerboxsize[$i] = 4`.

    <table class="stem-contingency">
      <tr><th>Day</th><th>Wet</th><th>Dry</th><th>Total</th></tr>
      <tr><th>Mon</th><td>3</td><td>$answerbox[0]</td><td>10</td></tr>
      <tr><th>Tue</th><td>$answerbox[1]</td><td>4</td><td>10</td></tr>
    </table>

**Select cells.** Use one `multans` or single-answer `choices` part. Include every interior cell once in a complete 2×2, 2×3 or 3×2 grid. Omit totals. Reserve the slash and parentheses for the separators shown here. Ask which cells count toward an event or form the denominator.
Rows and columns follow the first appearance of each label. Keep the options in row order when the sequence matters.

    $questions[0] = array("Mon / Wet (3)","Mon / Dry (7)","Tue / Wet (6)","Tue / Dry (4)")
    $noshuffle[0] = "all"

    <div class="stem-cells">$answerbox[0]</div>
