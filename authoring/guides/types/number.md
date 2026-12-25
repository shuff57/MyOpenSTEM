# Number and calculated

## Rules

- One value per box. State the unit in the prompt, not in the answer.
- Exact answers stay exact. Otherwise say how many decimal places, in the same sentence as the box.

## Question code

- Always set a tolerance: the default 0.1% accepts near misses (2,337 for 2,338).

    $answer = $total/$n
    $abstolerance = 0.005        // with "Round to 2 decimal places": half a step of the last place asked
    $abstolerance = 0.5          // counts and whole numbers

- Fractions or percents with several correct forms use `calculated`, and the prompt says so.
- Compute answers in code from the version's data. Never type a computed result by hand.
- `calculated` accepts `3/9` and `0.3333`; set `$answerformat` only when one form is required.
