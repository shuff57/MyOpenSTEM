# Spreadsheet-graded density labs

Use an Assessment 2 question of type **File upload**. Enter this common control.

```php
$scoremethod = "densityspreadsheet";
$answerformat = ".csv,.xlsx";
```

In the question text, add the file answer box and tell students to submit a comma-delimited CSV or a one-sheet XLSX workbook. Use `mass_g,volume_ml,density_g_ml` as the three column headers in order. Students should include 3 to 50 measurement rows, provide positive masses and volumes, and calculate density in g/mL in the last column. The file limit is 256 KB.

MyOpenSTEM recomputes mass divided by volume from each row. The file question earns the fraction of rows with a correct density to four decimal places. XLSX formulas must have a saved numerical result. The grader reads the saved result without running any formula. A missing density in an otherwise valid measurement row earns zero for that row. A file that cannot be read from storage stays available for instructor review.

Keep explanations and observations in a separate written-response question if you want to grade them with a rubric.

## Other spreadsheet lab calculations

Use the same **File upload** type and answer format. Choose the score method and column headers for the calculation.

| Score method | Column headers, in order | Calculation |
| --- | --- | --- |
| `plantgrowthspreadsheet` | `start_cm,end_cm,change_cm` | Ending height minus starting height, in centimeters. A decrease is negative. |
| `propagationspreadsheet` | `started,successful,success_pct` | Successful plants divided by plants started, multiplied by 100. Use whole numbers for counts. |
| `descriptivespreadsheet` | `observation,mean,median,sample_sd` | Arithmetic mean, median, and sample standard deviation with the n − 1 denominator. |
| `regressionspreadsheet` | `x,y,slope,intercept` | Ordinary least-squares slope and intercept for predicting y from x. |
| `ratespreadsheet` | `start_x,end_x,start_y,end_y,rate` | Change in y divided by change in x. Use an increasing x interval. |
| `pressurevolumespreadsheet` | `pressure_kpa,volume_ml,pv_kpa_ml` | Multiply pressure in kPa by volume in mL. |
| `rectanglespreadsheet` | `width,height,rectangle_area` | Multiply positive widths by nonnegative heights. |
| `ledgerspreadsheet` | `change,balance` | Add signed changes in order. Enter the opening balance as the first change. |
| `financialratiosspreadsheet` | `current_assets,current_liabilities,sales,net_income,current_ratio,net_margin_pct` | Current assets divided by current liabilities, and net income divided by sales times 100. |
| `chisquarecontributionspreadsheet` | `observed,expected,contribution` | Square the difference between observed and expected counts, then divide by the positive expected count. |

For row calculations, use 3 to 50 rows. Average rates, running balances, financial ratios, and chi-square contributions accept 2 to 50. Each calculation earns an equal share of the points. For statistics, use 3 to 200 observations or pairs, with the summary results on the first data row only. A regression sheet needs at least two different x values. The grade is the fraction of correct results. Keep four decimal places or more in the calculated cells. Enter percentages in percentage points, such as 75 for 75 percent.

The grade checks the calculations against the submitted observations. Review the data source, graphs, interpretations, and experimental conclusions in the written report.
