# Native teacher imports

Assessment Studio keeps question authoring, rubric review, and worksheet layout in MyOpenSTEM. These imports use the existing question editor, grading queue, and worksheet storage.

| Source | Where to use it | What comes in |
| --- | --- | --- |
| DAD | **Assessment studio → Question drafts → Open a DAD question file** | A marked-up DAD question file fills the native question editor with its type, description, Common Control, prompt, and solution. Review and save it from the editor. |
| OGRE | **Assessment studio → AI settings and grading** | Paste point-based rubric text into the assignment, question, or part rubric field. Criterion names and descriptions are preserved. Fractional points are converted to equivalent integer weights when the native rubric can represent the same ratio. Convert percentage-weighted rubrics to points before pasting. |
| verSHion | **Assessment studio → Worksheet → Open MyOpenSTEM or verSHion worksheet** | Open a JSON question bank or single-exam package. The editable worksheet keeps exam question order, supplied points, answer text, TeX equations, and embedded PNG or JPEG figures. Use MyOpenSTEM’s print view or DOCX download. **Download verSHion package** provides a portable copy. |

The verSHion import creates a worksheet layout. Use the native question editor for changes to online scoring. The worksheet starts with the package’s questions and uses MyOpenSTEM’s print layout.

## AI question composer

Open **Assessment studio → Question drafts**. Choose **New questions** to draft a set, or choose a draft question under **Work on** to revise it. For new questions, **Question type**, **Difficulty**, and **Graph or figure** default to **Let AI choose**. Choose **Radian trig graph** as the question type for a graph students plot on. Use **Graph or figure** to select a reference image such as the wave graph.

Ask follow-up questions or request changes before using **Add to draft** or **Use revision in draft**. The conversation stays in the open Studio page. **Save draft** saves the questions you accepted. **Check and preview** verifies the draft before you add questions to the assessment.

## Vendored source

- [DAD question parser](../includes/vendor/dad/momformat.php) comes from `engine/momformat.php` in D.A.D at `5a210ebf3b2030af1dc926609abde461ac4e9063`. The parser uses the engine’s GPL-2.0-only license. MyOpenSTEM adapts its parsed fields for the question editor in [dadquestionimport.php](../includes/dadquestionimport.php).
- [OGRE point rubric parser](../includes/vendor/ogre/rubric-text.php) adapts the point-based format from `ogre-desktop/src/lib/rubric-utils.ts` at `6a8c0853cee827c9aba66f34432ce6ffb6c1dd99`. MyOpenSTEM converts those points to its own rubric weights before saving.
- [verSHion worksheet package reader](../includes/vendor/vershion/worksheet-package.php) adapts the package, document, and media handling in `src/formats.rs` at `62265c89be5876162f9a3f2b6428035ca9e2375a` under the [MIT license](../includes/vendor/vershion/LICENSE).

Run `php tests/stemstudio_tests.php` against a configured install to check the import mappings and the existing Studio workflows.

The staging rehearsal saved a DAD question through the native editor and saved an OGRE rubric with fractional points at the exact equivalent 3:5 ratio. The pilot’s existing trig and science package opened as six worksheet questions with four source diagrams, survived reordering and reopening, and exported to DOCX and back to a verSHion package with figures embedded.
