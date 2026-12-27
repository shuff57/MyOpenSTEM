# Options that do not give the answer away

## Rules

- The right option must not be the longest, the most detailed or the only hedged one. Match the lengths.
- Every option fits the stem grammatically (a/an, singular/plural).
- Wrong options are mistakes a real student makes, not jokes.
- No "all of the above" and no option that repeats words from the stem when the others do not.
- Options are distinct in meaning, not only in wording.

## Question code

- For `choices` and `multans`, key the original zero-based indexes in `$questions`. The engine
  handles shuffling. Avoid referring to an option by letter or list position.
  Use `$noshuffle[$i] = "all"` for part `$i` when the displayed order matters.

- A wrong graph or table keeps as many items as the right one, or counting them gives the answer away.

- A graph used as an answer option is 290 pixels wide at most, or a phone cuts it off.

- Across versions, change which category or option is correct, so an answer cannot be passed to a friend.
