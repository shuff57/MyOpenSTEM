# Multipart

## Rules

- Give the shared setup once. Each part asks one thing. Refer to an earlier result by name
  ("your sample mean") and keep its answer out of later prompts, options and diagrams.
- At most one written part, last.

## Question code

    $anstypes = array("choices","number")    // ONE line, literal strings

    $questions[0] = array("a","b")
    $answer[0] = 1
    $answer[1] = $mean
    $abstolerance[1] = 0.005

- Settings are indexed by part (`$questions[i]`, `$answer[i]`, `$answers[i]`, `$matchlist[i]`, ...).
  Boxes are `$answerbox[0]`, `$answerbox[1]`, ... and every part needs its box in the question text.

- Group related calculations in a narrow table. Put units and rounding in the headings. Keep each
  original answer index with its quantity, even when arranging the inputs side by side. Row and
  column headers label the fields for screen readers.

    <div class="stem-work">
      <table class="stem-contingency"><caption>Travel time in minutes</caption>
        <thead><tr><th scope="col">Route</th><th scope="col">Mean</th><th scope="col">Median</th></tr></thead>
        <tbody>
          <tr><th scope="row">East</th><td>$answerbox[0]</td><td>$answerbox[2]</td></tr>
          <tr><th scope="row">West</th><td>$answerbox[1]</td><td>$answerbox[3]</td></tr>
        </tbody>
      </table>
    </div>

- When each scenario needs a choice and a follow-up calculation, keep them together. Use
  `"vert"` for the choice and wrap short options in `.stem-options` to fit them across the page.

    <fieldset class="stem-case">
      <legend>At most three arrivals</legend>
      <div class="stem-options">$answerbox[0]</div>
      <div>Probability to 4 decimal places $answerbox[1]</div>
    </fieldset>
