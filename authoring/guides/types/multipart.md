# Multipart

## Rules

- One shared setup, then parts that each ask one thing. A part that needs an earlier result states it.
- At most one written part, last.

## Question code

    $anstypes = array("choices","number")    // ONE line, literal strings

    $questions[0] = array("a","b")
    $answer[0] = 1
    $answer[1] = $mean
    $abstolerance[1] = 0.005

- Settings are indexed by part (`$questions[i]`, `$answer[i]`, `$answers[i]`, `$matchlist[i]`, ...).
  Boxes are `$answerbox[0]`, `$answerbox[1]`, ... and every part needs its box in the question text.
