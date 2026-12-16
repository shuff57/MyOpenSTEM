"""Offline mutation tests. Run python3 tests/test_stemstudio_transcription.py."""

import unittest

from stemstudio_transcription import (
    above_target,
    instruction_forms,
    layout_equivalent,
    matches,
    science,
    visible,
)


class ContentTests(unittest.TestCase):
    def test_meaning_preserved(self):
        for raw, saved in [
            (r"$x^{2} \geq -3$", "x^2 \\ge −3"),
            (r"\frac{a+b}{c}", "(a+b)/(c)"),
            ("3.00 x 10⁻² kg", r"3.00 $\times$ $10^{-2}$ kg"),
            ("P₁ V₁", "P_1 V_1"),
            ("Calculate ___", "Calculate ________"),
            (r"$\lim_{x \to 0^+} f(x)$", r"\lim_{x\to 0^{+}} f(x)"),
        ]:
            with self.subTest(raw=raw):
                self.assertTrue(matches([raw], [saved]))

    def test_changed_content(self):
        for raw, changed in [
            ("x-y", "x+y"),
            ("x^2", "x_2"),
            ("a+(b/c)", "(a+b)/c"),
            ("x^2", "x2"),
            ("x^{12}", "x^12"),
            ("f(t)", "f(T)"),
            ("mL", "ml"),
            ("2.00 N", "2 N"),
            ("5.0 m/s", "5.0 m/s²"),
            ("x ≤ 2", "x < 2"),
            ("3.0 x 10⁻²", "3.0 x 10²"),
            ("3.0 kg", "3.0 g"),
            ("P₁ V₁", "P₂ V₁"),
            ("A | 1 | 2", "A | 2 | 1"),
            ("1 23", "12 3"),
            ("Use the graph. Find x.", "Find x."),
            ("Rocks A and B", "Rocks B and A"),
            ("Draw ___ and ___", "Draw ___"),
            ("sin x", "cos x"),
            ("10%", "10"),
            ("A = (x+y)²", "A = x+y²"),
            ("0^-", "0^+"),
        ]:
            with self.subTest(raw=raw):
                self.assertFalse(matches([raw], [changed]))

    def test_table_and_parts(self):
        ref = {
            "source_body": "Compare.",
            "table": {"header": ["A", "B"], "rows": [["1", ""], ["2", "30"]]},
            "parts": [
                {"label": "a", "body": "Calculate."},
                {"label": "b", "body": "Explain."},
            ],
        }
        rows = science(ref)
        self.assertEqual(
            rows, ["Compare.\nA | B\n1 | ___\n2 | 30", "a) Calculate.", "b) Explain."]
        )
        self.assertFalse(matches(rows, rows[:-1]))
        self.assertFalse(matches(rows, [rows[0].replace("30", "3"), *rows[1:]]))
        self.assertFalse(matches(rows, [rows[0], rows[2], rows[1]]))

    def test_choices(self):
        q = {
            "stem": "Pick one.",
            "kind": {"Mc": {"answers": [{"text": "Yes"}, {"text": "No"}]}},
        }
        self.assertFalse(matches(visible(q), ["Pick one.", "Yes"]))

    def test_context_is_required(self):
        intro = "Read. The following image shows a cycle."
        longer = intro + " Observe the demonstration."
        case = {
            "question_expectations": {
                "1": {"instruction": intro},
                "2": {"instruction": longer},
            }
        }
        partial = "Read.  Observe the demonstration."
        self.assertNotIn(partial, instruction_forms(longer, case))
        self.assertIn(partial, instruction_forms(longer, case, intro))
        self.assertNotIn("Read.", instruction_forms(longer, case, intro))

    def test_terminal_input(self):
        short = {"kind": {"Short": {}}}
        prompt = ["How long? ______"]
        self.assertEqual(
            layout_equivalent({}, prompt, ["How long?"], short), "terminal input"
        )
        for raw, display in [
            ("____", ""),
            ("How ___ long? ___", "How long?"),
            ("How long? ___", "How fast?"),
            ("How long? ___ kg", "How long?"),
        ]:
            self.assertIsNone(layout_equivalent({}, [raw], [display], short))
        self.assertIsNone(
            layout_equivalent({}, prompt, ["How long?"], {"kind": {"Mc": {}}})
        )

    def test_subtitle(self):
        case = {"title": "Activity: Angles"}
        self.assertEqual(
            layout_equivalent(
                case, ["Draw."], ["Angles Draw."], {"kind": {"Short": {}}}
            ),
            "printed subtitle",
        )
        self.assertIsNone(
            layout_equivalent(
                case, ["Draw."], ["Angles Solve."], {"kind": {"Short": {}}}
            )
        )

    def test_threshold(self):
        for count, total in [(349, 357), (51, 53), (401, 410), (98, 100)]:
            self.assertFalse(above_target(count, total))
            self.assertTrue(above_target(count + 1, total))


if __name__ == "__main__":
    unittest.main()
