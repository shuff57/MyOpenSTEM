Index: pie | parts of one whole | chartlabels "Walk|Bus|Car", chartdata "12,9,6" (counts)

## Rules

- Only when the categories are parts of one whole and do not overlap. 2 to 6 sectors.
- Sector values are shown only on hover, so ask about comparisons or give the total in the text.

## Question code

    loadlibrary("stats")
    $graph = piechart(array(44,33,23),$labels,340,210)     // percents that total 100

- The chart is drawn by Google's script in the student's browser and has no text alternative: always add one,
  for example `<span class="sr-only">Walk 44 percent, Bus 33 percent, Car 23 percent.</span>`.

## App fields

`chart`: "pie". `chartlabels` separated by `|`. `chartdata`: counts in the same order (the app makes percents).
