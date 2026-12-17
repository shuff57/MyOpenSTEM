import unittest

from stemstudio_holdout import meets_target, score_holdout


class HoldoutTests(unittest.TestCase):
    def setUp(self):
        self.doc = {
            "id": "a",
            "labels": ["1", "2", "3"],
            "sha256": "abc",
            "original": "def",
        }
        self.run = {
            "id": "a",
            "draft": "signed",
            "rows": [{"ready": True}, {"ready": False}],
        }
        self.review = [
            {
                "id": "a",
                "label": str(i),
                "draft": "signed",
                "index": str(i) if i < 3 else "",
                "verdict": "pass" if i < 3 else "missing",
                "basis": "compared to the publisher",
            }
            for i in (1, 2, 3)
        ]

    def score(self):
        return score_holdout([self.doc], [self.run], self.review)

    def test_missing(self):
        self.assertEqual(
            self.score(),
            {"worksheets": 1, "complete": 0, "expected": 3, "approved": 1, "confirmed": 1, "held": 1, "missing": 1},
        )

    def test_wrong(self):
        self.review[0]["verdict"] = "wrong"
        self.assertEqual(self.score()["unsafe"], 1)
        self.assertEqual(self.score()["confirmed"], 0)

    def test_split_exercise(self):
        self.run["rows"].append({"ready": False})
        self.review[0]["index"] = "1 3"
        self.assertEqual(self.score()["confirmed"], 0)
        self.assertEqual(self.score()["held"], 2)
        self.run["rows"][2]["ready"] = True
        self.assertEqual(self.score()["confirmed"], 1)
        self.review[0]["index"] = "1 1"
        with self.assertRaises(ValueError):
            self.score()

    def test_extra(self):
        self.run["rows"].append({"ready": True})
        self.assertEqual(self.score()["extra_approved"], 1)

    def test_changed(self):
        for field, value in [
            ("draft", "x"),
            ("index", "0"),
            ("label", "2"),
            ("basis", ""),
            ("verdict", ""),
        ]:
            with self.subTest(field=field), self.assertRaises(ValueError):
                changed = dict(self.review[0], **{field: value})
                score_holdout([self.doc], [self.run], [changed, *self.review[1:]])

    def test_whole_worksheet(self):
        self.run["rows"][1]["ready"] = True
        self.review[2].update(index="2", verdict="pass")
        self.assertTrue(meets_target(self.score()))
        self.run["rows"].append({"ready": False})
        self.assertEqual(self.score()["complete"], 0)
        self.assertFalse(meets_target(self.score()))

    def test_failed_import(self):
        self.run.update(rows=[], draft=None)
        for row in self.review:
            row.update(index="", verdict="missing")
        self.assertEqual(self.score()["missing"], 3)
        self.assertEqual(self.score()["complete"], 0)

    def test_strict_threshold_and_unsafe(self):
        counts = dict(complete=49, worksheets=50, confirmed=999, expected=1000,
                      unsafe=0, extra_approved=0)
        self.assertFalse(meets_target(counts))
        counts.update(complete=50, worksheets=51)
        self.assertTrue(meets_target(counts))
        for field in ("unsafe", "extra_approved"):
            self.assertFalse(meets_target(dict(counts, **{field: 1})))
