Index: box | median, quartiles and spread | chartdata "12,15,..." (raw values, at least 5), charttitle (axis label)

## Rules

- Quartiles are the medians of the two halves, leaving the median out when the count is odd (the TI rule).
  Key every quartile with that same rule.
- The five values are printed on the plot, so ask what needs them interpreted: IQR, range, spread, comparison.

## Question code

- `showvals` prints the values even when set to false: to hide them leave the key out, as any question that
  asks for those values must.
- Printed values closer than 1/12 of the axis range overlap: then drop `showvals` and give them in a table.

    loadlibrary("stats")
    $graph = boxplot($data,"Minutes",array("showvals"=>true,"qmethod"=>"TI","width"=>340))
    $q1 = TIquartile($data,1)          // same rule as the plot
    // two plots: boxplot(array($a,$b),"Minutes",array("datalabels"=>array("Day","Night"),...))

- `quartile()` uses a different rule. Do not mix them.
- To draw a given five-number summary pass `array($min,$q1,$q1,$med,$q3,$q3,$max)`.

## App fields

`chart`: "box". `chartdata`: at least five raw values. `charttitle`: axis label. Compute quartiles with the rule above.
