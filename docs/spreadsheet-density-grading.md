# Spreadsheet-graded density labs

Use an Assessment 2 question of type **File upload**. Enter this common control.

```php
$scoremethod = "densityspreadsheet";
$answerformat = ".csv,.xlsx";
```

In the question text, add the file answer box and tell students to submit a comma-delimited CSV or a one-sheet XLSX workbook. Use `mass_g,volume_ml,density_g_ml` as the three column headers in order. Students should include 3 to 50 measurement rows, provide positive masses and volumes, and calculate density in g/mL in the last column. The file limit is 256 KB.

MyOpenSTEM recomputes mass divided by volume from each row. The file question earns the fraction of rows with a correct density to four decimal places. XLSX formulas must have a saved numerical result. The grader reads the saved result without running any formula. A missing density in an otherwise valid measurement row earns zero for that row. A file that cannot be read from storage stays available for instructor review.

Keep explanations and observations in a separate written-response question if you want to grade them with a rubric.
