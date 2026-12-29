# Question file

One question per file, `q/<ID>.q`:

    ID: 2.2-p01                  (equals the file name)
    TITLE: 2.2 Problem 1: Cars sold per week      (book label, colon, short topic)
    TYPE: multipart              (number | calculated | numfunc | interval | calcinterval | choices | multans | matching | string | essay | multipart)
    NOTES: optional, one line: anything the teacher should know
    === CONTROL
    question code (PHP-like; statements on their own lines)
    === QTEXT
    HTML of the question; `$answerbox` where the box goes (`$answerbox[0]` ... for multipart)
    === SOLUTION
    optional worked example for this exact version, shown with released answers
    === RESOURCES
    optional help links, one plain label | https://... per line
    === BOOK
    the item's wording and the book's answer, shortened only if very long

Omit unused blocks, including their headings. Keep BOOK last. For guided practice, define
`$hints[0]`, `$hints[1]` and `$hints[2]` in CONTROL and put `$hintloc` once in QTEXT.
Each new hint replaces the previous one. SOLUTION can read variables from CONTROL and must
contain no answer fields, scripts or hint placeholders. Put only links safe for a student
to open during a try in RESOURCES. See `guided-practice.md` for an example.

## Versions

- CONTROL has exactly one line `$v = rand(0,N)` with N of 3 or more. Every other value comes from `$v`
  (`$x = array(...)`, then `$y = $x[$v]`). No other random calls; options are shuffled by the engine.
- Version 0 is the book's own scenario and numbers. Versions 1..N are new ones testing the same idea at the
  same difficulty. Check the answer for every version.
- Four or more data sets (six is better for computation). Keep answers clean; tables add up.
- A header `FIXED: reason` allows fewer than 4 versions, only when variation is meaningless.
- Each part's right answer differs in meaning between versions, not only in wording or in the numbers it
  repeats: change which conclusion, category or option is right. Where it cannot, say why in `NOTES`.
- In every version exactly the keyed options can be defended. State the facts that rule out the others.
- Write class intervals as "a to under b".
- A table must fit a phone: about four columns with short headers, or turn it on its side.
- Where a calculator and a printed table give different answers, say how to round and accept both.

## Code and text

- A literal dollar sign is `\$` in both CONTROL strings and QTEXT.
- Math goes in backticks as AsciiMath (`` `bar x = 3.2` ``).
- Join a list for display with `arraytolist($a,true)`; `implode` and `array_slice` are rejected.
- Only `loadlibrary("stats")` may be loaded. Do not set `$showanswer`. No JavaScript, custom stylesheets or outside images.
  Keep keys and worked steps out of the prompt, including hidden elements.

## Done means

The check command reports `failed 0`, you have read every version's keyed answer in the dump against the
item, and each WARN line is fixed or explained in `NOTES`.
