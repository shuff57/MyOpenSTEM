# Scatter plots and residuals

## Rules

- Give the pairs as a table or list alongside the graph. Include short axis titles with units. The question should remain answerable using the text and fields alone.
- Use plain decimal numbers separated by vertical bars. The values may come from version variables. List each pair's x and y in the same position in the two lists.
- When students must fit a line, keep its coefficients out of the attributes and prompts.
  To compare with a given starting line or mark a residual, see `simulations.md`.
  Check each version for meaningful scales and for agreement between the plotted pattern and the interpretation being assessed.

## Question code

**Show a plot.** Supply 2 to 500 pairs. Repeated x values are allowed. By default the plot includes all the data. Optional `data-xmin`, `data-xmax`, `data-ymin` and `data-ymax` must still include every point.

    <div class="stem-scatter" data-x="1|2|3|4|5" data-y="4|8|9|10|14" data-xlabel="Hours" data-ylabel="Points">
      <span class="stem-plot-alt">Scatter plot of the five pairs in the table.</span>
    </div>

To show a line given in the question, add both `data-intercept="3"` and `data-slope="2"`. Students can toggle the vertical residuals. Use a horizontal line with both attributes equal to zero for a plot of supplied residuals.

**Fit a line.** Specify least squares when grading unique coefficients. Use at least two distinct x values.
Put exactly two `number` parts inside the plot, intercept first and slope second. Omit `data-intercept`
and `data-slope`. A line appears when both entries are numeric. Label each field, including its precision.

    <div class="stem-scatter" data-x="1|2|3|4|5" data-y="4|8|9|10|14" data-xlabel="Hours" data-ylabel="Points">
      <div>Intercept, round to 2 decimal places. $answerbox[0]</div>
      <div>Slope, round to 2 decimal places. $answerbox[1]</div>
    </div>

**Plot points.** Supply 2 to 12 distinct x values and omit `data-y`. Give one `number` part for each height in x-list order. Choose vertical bounds and a positive step that cover all the supplied heights exactly in at most 100 steps. Spread the guides far enough apart to tap them on a phone. Students can also type each height.

    <div class="stem-scatter" data-x="2|4|6" data-ymin="0" data-ymax="10" data-step="1" data-xlabel="Days" data-ylabel="Count">
      <div>At 2 days $answerbox[0]</div>
      <div>At 4 days $answerbox[1]</div>
      <div>At 6 days $answerbox[2]</div>
    </div>
