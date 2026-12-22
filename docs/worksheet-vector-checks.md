# Editable PDF figure checks

This check covers the teacher’s request to edit an existing worksheet figure and let a student type answers on it. It uses original synthetic pages. The reference is the geometry and printed label positions in those pages. The historical import benchmark and the bookSHelf figures have separate evidence.

The starting revision is `252a5d753`. On December 20, 2026, the Studio crop dialog retained a bitmap. A teacher could mark up the picture or trace a simple outline. The original paths and typeset labels could not be edited as objects. The following checks were unverified at the start. Each case needs separate evidence in the editor and a disposable classroom.

| Figure | Expected drawing |
| --- | --- |
| V1 | A math diagram with distinct straight edges and vertex labels |
| V2 | A science diagram with curved outlines, a coloured region and numbered callouts |

| Check | Weight | Observable result on each drawing |
| --- | ---: | --- |
| C1 | 5 | Select a PDF crop in the normal editor. The drawing recovers the geometry and labels in the right places. Text outside the selection stays out. |
| C2 | 5 | After assignment the student sees the teacher’s edited picture with a field on it. A correct entry earns credit, an incorrect one does not. The private key and editing data stay out of the student view. |
| E1 | 4 | Edit one printed label and one stroke independently. Saving and reopening preserves both changes and the ability to edit the same objects again. |
| V3 | 3 | Compare with the source, cancel and undo. The saved image, key and positions survive cancellation. Replacing the crop clears obsolete positions. |
| I1 | 2 | Pick a visible object on the picture and select it using a keyboard control. Both target the same object on small and large screens. |
| O1 | 1 | Worksheet and key outputs show the edited image. The student printout contains no answer. |

There are 20 points per drawing. Count only independently demonstrated results at the tested revision. Unsupported scans, unsupported paint operations, malformed data, a failed render and a changed selection must preserve the original question and allow cropping or cancellation. No extra credit is available for these safety checks. A failure blocks readiness.

These cases measure editing and delivery in Studio. They cannot establish how often the importer correctly interprets a new worksheet. They do not cover every PDF drawing operation. The teacher must compare the local redraw with the source before applying it.

## Independent classroom check on December 20, 2026

The reference generator in [stemstudio_vector_pages.py](../tests/stemstudio_vector_pages.py) has SHA-256 `c79ea0c8ddad5847c39e1533790636aabfec1ba344dbffa99df051e0d87c240a`. The first integrated candidate was `209911cd6a6d1e6f44ef669e024ebbe2d6a87f89`, app image `275b423d1277`. The [independent check](../tests/stemstudio_vector_classroom.py) used new local classrooms with prefilled questions and generated the two source PDFs in memory. Each browser opened the normal Studio editor and an authenticated student session at both 320 and 1180 CSS pixels.

| Case | C1 | C2 | E1 | V3 | I1 | O1 | Earned |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| V1, right triangle | 5 | 5 | 4 | 3 | 2 | 1 | 20/20 |
| V2, cell diagram | 5 | 5 | 4 | 3 | 2 | 1 | 20/20 |

Chromium, Firefox and WebKit each reproduced 40/40 at both widths. The score counts each drawing once. All twelve student sessions with a drawing field returned zero for the wrong entry and full credit for the correct one. The two grade checks covered numeric and text responses. The student image, the original positions of the other labels and the unedited paths matched. The student HTML and handout omitted private editing data and unreleased answers. Only the key printout showed answers. The print test checks the browser output, including scaling, margins and the numbered field marker.

1. Open **Crop from worksheet**. Select the 1600 × 960 rectangle at (200, 320) on the 2000 × 1600 page. Check three lines and three letters on V1, four paths and two numbers on V2. Outside words must be absent.
2. Pick a line with the pointer and keyboard, change it to `#bd2354` and edit one label. V1 changes A to P. V2 changes 1 to 3. Compare, undo, redo, save and reopen. Check pixels against the independent edge and curve coordinates in the test.
3. Place the field, cancel a further change, replace the crop and undo. Check the original saved question and pin. Publish and compare both print modes. Submit the incorrect and correct entries in the student player and check the actual scores.

The first print assertion expected a full-size bitmap. The handout fits its picture to 1200 pixels wide and adds the numbered marker and margins. The corrected check independently generates that expected size and verifies the artwork outside the marker. WebKit's intercepted multipart fault simulation needed a stored synthetic response. The real upload checks remained in place. Two parallel phone test connections closed during autosave inspection. Both passed separately with the same assertions and image. A scan, a gradient, malformed drawing data, a changed crop, an extraction error and a second-upload failure all preserved the question.

## Checking a proposed drawing before replacement

For a structured import with an original crop, the crop must match the audited page, rectangle and image before a local drawing can be proposed. In the offline structured test all five supported crops reopened with their originals. Four clipped or hidden-label controls retained the original image. On Poppler 22.12, a raster outside the drawing can appear without explicit coordinates. Only skip it when its bounds put it entirely outside the crop. An image touching the crop or a placement that cannot be resolved requires review.

For supported PDF pages the importer can prepare a proposal during local page processing. The original crop remains the question image during transcription, solving and independent review. A proposal earns no editable-figure credit until a teacher verifies the drawing and applies it. Replacing the crop with an unrelated image also invalidates its proposal.

The extractor compares the positions and contents of labels from two Poppler text paths. In nine negative cases the PDF supplied replacement text that disagreed with the visible glyph. Each was refused. An original glyph and a replacement of the same length can still disagree. A text count alone is insufficient.

During comparison the editor checks the saved crop, label positions and ink coverage in both directions. It also tests whether each label has visible support. Check for an omitted symbol, an altered scale, a solid line where a dash was intended or a vertical title read backwards. Preserve the original if anything is uncertain. The checks can reject a damaged proposal but cannot establish legibility or scientific accuracy.

The local tests also cover exact taps on nearby strokes, labels obscured by later paint, copies near the private save limit and stale changes while an upload is in progress.

Run these checks using an isolated app image built from this checkout and the test database image used by `stemstudio_player.py`.

```sh
php tests/stemstudio_vector_extract.php
php tests/stemstudio_structured_vectors.php
php tests/stemstudio_vector_paper.php
PHP_BIN=php python3 -B tests/stemstudio_vector_operators.py
php tests/stemstudio_vector_privacy.php
php tests/stemstudio_vector_routes.php
PHP_BIN=php python3 -B tests/stemstudio_vector_import.py
node tests/stemstudio_vector_drawing.mjs
for browser in chromium firefox webkit; do
  for check in proposals axes dashes pan; do
    PHP_BIN=php BROWSER="$browser" python3 -B "tests/stemstudio_vector_$check.py"
  done
  BROWSER="$browser" python3 -B tests/stemstudio_vector_canvas.py
  BROWSER="$browser" python3 -B tests/stemstudio_vector_safety.py
  for width in 320 1180; do
    python3 -B tests/stemstudio_vector_classroom.py --image "$LOCAL_STUDIO_IMAGE" --browser "$browser" --width "$width"
  done
done
```
