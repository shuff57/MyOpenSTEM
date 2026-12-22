# CHEM 11 drawing checks

On December 20, 2026 the starting Studio revision `32189833d` offered five CHEM 11 drawings. The next eight were absent. The reference is the bookSHelf editor preview at `aa7d3563c8f84d1204f0d3d4d90fa053b5c998c8`, under `docs/_figure-editor`. The eight changes below were generated independently with that version before integration. The two hash columns give the first eight characters of each original and edited SVG's SHA-256. The full reference manifest digest is `8fbc7795b1ad68468686f97b7df4db182ceebc0a2bf20c3274304b7cd0a8a69b`.

| Reference ID | Teacher change to check | Original | Edited |
| --- | --- | --- | --- |
| def_3.2.6 | Use 5 as the right second count and name the compound dinitrogen pentoxide | 0cac1dd4 | 084a3b6e |
| def_3.2.7 | Set the first anion to nitrate and the name to nitric acid | 920e9005 | 970322d0 |
| 2.3.1 | Use Unequal temperatures and Hot, then update the description | 2dfb086b | 6369a2b3 |
| def_4.3.3 | Change the count unit to particles | 79447e39 | ac3d65c2 |
| def_4.4.2 | Choose bromine with excess halogen and check the molecule counts | f17d072f | ec34ade9 |
| def_5.1.1 | Change the metal to K and the nonmetal to F, then check the ions | 2bb38bae | dd471479 |
| def_6.2.3 | Choose copper sulfate and a factor of 1.5, then describe the volumes | 37503e81 | ff4a6df1 |
| def_7.1.2 | Label the right graph Pressure vs. 1/V and update the description | 5f3272d5 | 6f7cd0ed |

Use the same 20 points for each drawing. Score each row independently once across the small and desktop screens. An unverified row earns no credit. An exposed key, an incorrect score or a lost teacher edit blocks readiness.

| Check | Points | Acceptance case |
| --- | ---: | --- |
| C1 | 5 | Open the published starter in Studio. Its baseline rendering and the specified edit match the corresponding reference. |
| C2 | 5 | In a disposable class the student receives the edited picture without private fields. A wrong entry receives zero and a correct entry receives full credit. |
| E1 | 4 | Save, reopen and change the same setting again. Reopening the exported figure retains the settings. |
| V3 | 3 | Cancel and reset are safe. The teacher can review the new key and description. Missing description changes prevent applying a misleading edit. |
| I1 | 2 | The controls and response work on a 320-pixel screen and a desktop screen. Keep fields clear of necessary ink. Test on-picture positions for 5.1, 6.2 and 7.1 and below-picture fields for the other five. |
| O1 | 1 | The student and key printouts preserve the edited picture. Only the key shows the answer. |

The five earlier figures must retain their original readings, saved edits and ability to reopen. They form a separate regression check. These tests measure textbook figure use in assignments. They give no credit toward first-upload accuracy.

## Recorded classroom checks

All thirteen CHEM 11 activities can update the student description from their visible readings or diagram properties. Test both a generated description and one written by the teacher. Change a value, import a saved recipe and return to the published settings. A generated description should follow the figure. A custom description should stay available for revision. Check the words again if the unit, element or reading changes. The offline suite in `tests/stemstudio_book_description_changes.py` exercises these paths, including reopening the editor with a custom description.

All eight edited diagrams met the five criteria, earning 160 of 160 points. Each ran in Chromium, Firefox and WebKit at 320 and 1,180 pixels, with one score per diagram. Each classroom gave zero for the wrong entries and eight of eight for the corrected work. A static student image and an editable teacher recipe are separate deliverables.

A second classroom used all 13 published starters together. It covered 46 student responses in 43 parts worth 50 points. Each browser and width returned zero for a wrong submission, 19 points for the partial submission and 50 for the corrected submission. The saved gradebook total was 50 of 50. The exercise also covered cancelled changes, held edits, trial grading, reset, handouts and withheld answers. These are controlled examples using the published recipes.

For the five measurement starters, changing the reading must also update the generated student description. A custom description needs a fresh check when the reading changes. Test a whitespace-only edit to the old default, a different unit, a custom description, a color change, a saved copy and a reloaded draft. An equivalent mass written in milligrams can describe a reading in grams. Replacing the unit while keeping the same digits can describe a different mass. These checks catch stale readings and some direct contradictions. The teacher still needs to read the complete description.

Run the checks on a disposable local installation with the pinned renderer and the images required by the classroom runner.

```sh
python3 -B tests/stemstudio_book_diagram_pngs.py
node tests/stemstudio_book_descriptions.mjs
for browser in chromium firefox webkit; do
  PHP_BIN=php BROWSER="$browser" python3 -B tests/stemstudio_book_editor.py
  PHP_BIN=php BROWSER="$browser" python3 -B tests/stemstudio_book_safety.py
  PHP_BIN=php BROWSER="$browser" python3 -B tests/stemstudio_book_replacement.py
  for width in 320 1180; do
    for check in book_classroom book_diagram_classroom book_starters_classroom; do
      python3 -B "tests/stemstudio_$check.py" --image "$LOCAL_STUDIO_IMAGE" --browser "$browser" --width "$width"
    done
  done
done
```
