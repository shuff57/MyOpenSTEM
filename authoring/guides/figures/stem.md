Index: stem | a small whole-number data set, digits kept | chartdata "23,25,31" (whole numbers), charttitle (what they measure)

## Rules

- Whole numbers from 0 up, at most about 40 of them, over 30 stems or fewer.
- The stem is every digit but the last. Always show a key.
- Decimal data needs rescaling first, and the key must say what a leaf means.

## Question code

    loadlibrary("stats")
    $graph = stem_plot($data,array("customkey"=>"Key: 2|3 = 23 minutes"))

- Always set `customkey`: the default picks a random row. Values are rounded to whole numbers.

## App fields

`chart`: "stem". `chartdata`: whole numbers. `charttitle`: what they measure (used in the key).
