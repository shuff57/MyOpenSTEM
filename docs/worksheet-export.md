# Print an assignment as a worksheet

Open the assignment in **Assessment Studio → Worksheet**. Only **Print student sheet / PDF** and **Student DOCX** produce files to share with students. Everything under **Teacher files** can contain answers.

## Make a copy for paper

1. Choose **Assessment questions** for the existing assignment or **Current draft** for the questions currently in the builder. Pick one to eight **Versions**, then **Load questions**. The worksheet is a separate copy. Loading or saving it leaves the online assignment, scores and student attempts unchanged.
2. Check the worksheet title and directions. Uncheck questions to leave them out. Drag selected questions or use the up and down arrows to reorder them. Check section directions after moving questions. They travel with the question they introduce.
3. Open a question to edit its printed wording or optional heading. Choose ruled lines, blank space or a square grid and set **Lines** from 0 to 20. Zero removes extra working space. Inline blanks and diagram fields remain. Use **Set space for selected questions → Apply** for a group. Choose **Start on a new page** before a question that needs its own page.
4. Resolve each flagged item. An interactive tool may need a paper equivalent. Enter the complete task in **Paper replacement**, choose **Use replacement**, then enter a new answer under **Teacher key**. Alternatively, uncheck the item. A replacement clears its previous key. Selected questions must be printable in every version.
5. Use **Actual size**, **Previous** and **Next** to check the student pages. Check the order, units, captions, equations, part scores and room to write. Open **Teacher key** for each changed question. **Editing a prompt or figure does not recalculate its answer.** Replace any “Teacher review” placeholder before using the key.
6. Choose **Save worksheet** to return to this private copy in Studio. **Reload questions** replaces the current layout with a new snapshot. Download an editable copy first if you want to keep both.

**Versions** use the assignment's seed and grouping rules or the draft's available variants. Short lists may repeat. Selection, order, printed headings, extra space and page breaks apply across versions. The question text, figure and answer belong to the version shown. Review each version before printing. Clear **Print all versions** to print only the one on screen.

**Part points** appear when the assignment grades parts separately. In Studio, PDF and Word, the ≈ sign marks repeated values rounded for display. For example, three equal shares of 10 points display as ≈ 3.3333 points each. The verSHion download notice flags rounding separately. Use the question total when adding scores.

When the key says **One score for all parts**, follow the original question's scoring rule. Some questions allow partial credit. Others require every answer to be correct. The verSHion package keeps these parts together as one written response with a suggested answer for manual grading. Older saved worksheets keep their existing allocations. Use **Reload questions** to take a fresh copy from the assignment after saving any edits you want to keep.

## Check blank graphs

When you load questions, Studio can add a blank number line or graph to the shared directions. A pair of matching grids of the same kind stays together in one picture. Each version keeps its own scale, and the original answer fields and point values stay in place.

Check the labels, bounds and exact-value blanks in each version. A fine scale may show fewer ticks than the on-screen control. Its picture description lists the printed spacing. An existing illustration or a second kind of graph can still require a separate paper graph. With illustrated opening or closing directions, Studio asks you to check all graphs manually. This keeps the directions intact in verSHion when you uncheck questions. Replace directions for dragging, tapping or typing with instructions your students can use on paper. For a graph with supplied points, a fitted line or linked controls, check that the necessary data is visible. A chemistry activity may also rely on an instrument that only appears on screen. Check the questions Studio names. Supply the missing graphs or readings on paper or leave those questions out. Saving the worksheet keeps your edits and the printable picture. Reloading questions creates a new copy from the assignment.

## Choose an output

| Control | Result |
| --- | --- |
| **Print student sheet / PDF** | Opens a separate print view. Allow the popup, choose **Print or save as PDF**, then select the printer or **Save as PDF**. Use Letter paper, 100% scale and turn browser headers and footers off. Inspect print preview before saving. |
| **Student DOCX** | Downloads the version shown, with editable text, Word equations, table cells and space for work. Use this file for typing or copying code. Check page breaks in the word processor because fonts and spacing can change the layout. |
| **Teacher files → Print teacher key / PDF** | Opens a separate, labeled key for the chosen versions. Check the version letter and question numbers against the student sheet. |
| **Teacher files → Teacher key DOCX** | Downloads an editable answer key for the version on screen, even when **Print all versions** is checked. It contains the numbered answers, headings and point values. Use the student copy alongside it for the prompts and pictures. Keep files ending in `TEACHER KEY.docx` private. |
| **Teacher files → Editable worksheet JSON** | Downloads a private `.worksheet.json` project with the versions, unchecked items, answer text, layout, pictures and available editing settings. |
| **Teacher files → verSHion package** | Downloads a private `.parrot.json` file for the selected questions and the version shown. It includes a question bank, a test with ordered positions and the answers. |

In a student Word file, a label like `f(x) = ____` keeps the function editable as an equation. The equals sign sits beside it as ordinary text so the blank works in LibreOffice Writer. Type your answer after the sign.

Check the **TEACHER KEY** label, version and scores on the printed pages. If an equation cannot be converted reliably, Studio names the affected question. Check the equation in the print preview and use **Print teacher key / PDF** for layouts such as aligned equations and ruled arrays. Editing the downloaded answer key leaves the worksheet in Studio unchanged.

Use **Open worksheet file** to reopen the editable project, a single-test verSHion package or a Test Parrot question bank record. Change the layout or answers, save and export again. Keep the editable project for future work and the original `.parrot.json` to reopen the test in Studio. The desktop app's separate bank backup uses a different JSON format and omits the test layout. A Word document or PDF cannot restore the worksheet settings.

An editable project can contain up to 150 questions and 150 distinct pictures. Studio checks the assembled file before downloading it. The encoded pictures together must fit in 2 MB and the whole file in 2.5 MB. If the file is too large, save the worksheet in Studio first, then make smaller copies. Unchecking an item keeps it in the editable file.

## Review pictures and accessibility

Studio can copy a simple static drawing from a native question. It turns a single visible diagram in the prompt into a PNG for that version. Check tick marks, labels and units against the online question. If you see a warning, leave the question out or supply a complete paper replacement. Drawings in answer choices, staged reveals, hidden content and unsupported graphics still need review. If Studio cannot verify the pictures, your questions still load with their paper replacement warnings. If you saved a worksheet before this feature was available, keep a copy before using **Reload questions**.

For a standalone picture embedded in the question, use **Student description for this picture** to provide the information a student can see. Keep the solution out of the description. Studio omits the drawing’s internal label. Built-in grids, planes and other reference artwork keep their standard descriptions. Changing the description clears the picture check. Review each version again before distributing it. The editable worksheet, Word file and verSHion package keep the description. Check your PDF separately for accessibility.

- **Edit figure** uses the available Studio controls for that picture. Apply changes to the worksheet copy and recheck its description and answer. Hiding answer labels or guides can clear an outdated description. For a picture without editable settings, including a local upload, inspect the student preview for visible answers before confirming the picture check. Check again after replacing a picture or reopening a file. This check applies only to the open copy and leaves the original question's approval unchanged.
- With **Print all versions** selected, use **Review version** to open each version that still needs a picture check. Wait for its pages to appear, inspect the listed pictures and confirm **I checked these pictures for visible answers**. Both DOCX downloads and the verSHion package use only the version on screen.
- After a library update, an older picture may still be visible even though its ID no longer matches a generator. Inspect that picture just as you would a local upload. The editable file keeps the original image.
- **Move numbered spaces** changes where students write. Numbered fields must stay with their picture and cannot overlap. The original covered region stays opaque when a space moves. Use **Undo** if an edit separates a field from its picture. Word and verSHion receive a single flattened picture. The private editable project keeps the positions.
- New MyOpenSTEM verSHion packages keep the student description for each picture in directions, prompts and choices, even when two choices use the same image. Review the descriptions beside the reopened text. If removing a picture leaves a choice empty, add text or a picture and check the key before exporting again. Older packages and pictures without a public description may read as “Figure”. **Student DOCX** restores a typing line for each numbered space. Keep the editable worksheet to change the drawing, edit the description or move the spaces.
- Keep student directions, public descriptions and visible picture labels free of hints, answer text and private notes. For a measurement task, check whether the description supplies information students should estimate. Offer an equivalent accessible task if a student cannot read the diagram.
- The print view keeps MathML on screen. Where the browser supports local workers and tagged PDFs, the print view supplies spoken math labels. Check the saved PDF with the student's reading software. Other PDF writers may drop labels or separate exponents from their bases. The Word file keeps native equations.

## Open the package in verSHion

Import the package and select the **test** to see the ordered questions and response space. Builds with MyOpenSTEM worksheet support retain writing rows, grid or blank space, explicit page breaks and matching order. Check the prepared PDF because automatic page breaks depend on local paper settings. Older versions can reset space or display matching choices in answer order. Use the Studio student printout if the desktop version lacks worksheet support.

Keep pictures in their own paragraphs, with at most one in the main prompt and one per top-level choice. Use simple tables. If verSHion cannot preserve a nested picture, a merged cell or lines of code that look like a table, Studio identifies the question. Save the editable project and print directly, or simplify the affected part for transfer. Review any notices about choices converted to written responses, part scoring or text formatting.

Studio includes **Circle one** or **Circle all that apply** in the package so students can tell which rule to follow on paper, even when only one checkbox is correct.

When the key matches a single list of pictured choices, Studio follows complete choices as you reorder them and updates the key after a simple caption edit. The private worksheet keeps the original captions during editing so saving halfway through a swap still lets Studio detect the change.

Swapping captions separately from their pictures, changing pictured choices in a multipart question or editing a list with a handwritten key can require review. Open **Teacher key**, correct the answer and choose **Confirm answer for these choices**. For select-all questions, use one letter and its matching choice text per line so Studio can restore the selections. Until you confirm, you can save and print the worksheet. Both the printed key and the Word key mark the question for review and the verSHion download waits for confirmation. For pictures inside a part’s choices, keep the editable worksheet and print from Studio.

Editing the wording above a select-all list keeps its selected letters. Check the key again after editing the choices or the key itself. Studio tracks separate parts independently when it can identify their boundaries. It keeps the selections private when reopening a structured verSHion question, including one with the word “or” as a choice.

For a select-all question with several acceptable sets of answers, Studio keeps the alternatives in the teacher key. The verSHion package uses a written response with the alternatives as its suggested answer. Check the suggested answer when Studio warns that it could not pair choices. If an older file uses an answer letter for the word “or” between choices, the printed key may say **Teacher review**. Compare the original key in the editable file with the assignment and correct it or reload the question before use.

An older or edited select-all key can contain a translated separator that looks like a selected choice. If a line between selections is ambiguous, Studio sends the list to verSHion as a written response when the layout permits. Check the suggested answer. Studio can still pair a picture, number or simple math expression between choices. Check those selections when prompted. To retain automatic grading for an ambiguous list, reload the original assignment item or reopen a package that records the correct choices.

If a key lists only the caption of a pictured option, Studio may ask whether all the listed choices are required together. Check the letters against the original assignment. Choose **Cancel** if the key lists alternatives or you are unsure. **OK** confirms that single set for this export only. The original worksheet stays unchanged.
