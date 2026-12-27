Index: histogram | shape or counts of numeric data in classes | chartdata "12,15,..." (raw values), chartstart, chartwidth, charttitle (axis label)

## Rules

- For quantitative data. Equal class widths, 4 to 12 classes, a labelled axis.
- A value on a shared edge counts in the class to its right. The last class includes both of its ends. Say so
  in the question whenever the student has to sort values into classes.
- Ask what is read from the graph (a class count, the total, the shape), not what the text already states.
- Screen readers get the class counts as a table; that is intended.

## Question code

    loadlibrary("stats")
    $freq = array(3,7,12,8,2)                     // one count per class; counts come from the version
    $graph = fdhistogram($freq,"Minutes",0,5,false,false,340,230)   // first lower edge, class width, ..., width, height

- Keep every graph 340 pixels wide or less so it fits a phone.
- Decimal values on the vertical axis are covered by the first bar: graph percents instead.
- The text shrinks when the gridlines are close together: use a height of 300 when the tallest bar is over 12.

- Prefer `fdhistogram` with counts. `histogram($data,...)` adds an extra class when the largest value falls
  on the last edge, which breaks the both-ends rule.
- Put `$graph` in the question text.

## App fields

`chart`: "histogram". `chartdata`: the raw values, comma separated (the app counts them). `chartstart`: first
lower edge. `chartwidth`: class width. `charttitle`: axis label. Compute answers from these same values.
