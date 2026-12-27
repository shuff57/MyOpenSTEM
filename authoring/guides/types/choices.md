# Multiple choice

Needs: options

## Rules

- Exactly one option is right. Use three to five options for ordinary choices.

## Question code

- Follow the interaction guide's exact labels and count. A curve split once has two regions.
  A hypothesis symbol picker uses all six relations.

    $questions = array("first","second","third")
    $answer = 1                  // index of the right option, counted from 0
    $displayformat = "vert"      // or "select" for a drop-down

- The engine shuffles options. For a natural order (nominal, ordinal, ...) set `$noshuffle = "all"`.
- In versions, make `$answer` come from the version's data.
