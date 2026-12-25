# Matching and sorting

Needs: options

## Rules

- Options are distinct. When several items share a category it is a sorting task: say a category may repeat.

## Question code

    $questions = array("item one","item two","item three")
    $answers = array("option A","option B")
    $matchlist = "1,0,1"         // STRING: the option index for each item
    $noshuffle = "answers"       // sorting tasks: keep category order

- `$matchlist` must be a string (or `$x[$v]` from an array of strings). An array is silently ignored:
  item 1 gets option 1, and scoring still looks consistent.
