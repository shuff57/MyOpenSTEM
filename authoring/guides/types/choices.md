# Multiple choice

Needs: options

## Rules

- Exactly one option is right. Use three to five options for ordinary choices. A hypothesis
  symbol picker uses the full set of six relations in the distributions guide.

## Question code

    $questions = array("first","second","third")
    $answer = 1                  // index of the right option, counted from 0
    $displayformat = "vert"      // or "select" for a drop-down

- The engine shuffles options. For a natural order (nominal, ordinal, ...) set `$noshuffle = "all"`.
- In versions, make `$answer` come from the version's data.
