Index: bar | counts for categories | chartlabels "Walk|Bus|Car", chartdata "12,9,6" (counts), charttitle (axis label)

## Rules

- For categories. Gaps between bars. The value axis always starts at zero: for a question about a cut-off
  axis, give the values in a table and describe the axis in words.
- Up to 8 bars with short labels.
- At 290 pixels, labels longer than about 4 characters run together with 5 bars: abbreviate them.

## Question code

    loadlibrary("stats")
    $graph = fdbargraph($labels,$counts,"Travel",340,230,array("gap"=>0.3,"vertlabel"=>"Students"))

- Bars touch unless `gap` is set. Keep it 340 pixels wide or less; use short labels.
- The third argument names the categories (horizontal axis); `vertlabel` names the values. They differ.

## App fields

`chart`: "bar". `chartlabels`: category names separated by `|`. `chartdata`: their counts in the same order.
`charttitle`: what the categories are.
