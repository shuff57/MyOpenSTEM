"""Score sealed source exercises against signed native replay and a separate key review.

python3 tests/stemstudio_holdout.py MANIFEST SHA256 REPLAY_LOG REVIEW.csv
CSV columns are id,label,draft,index,verdict,basis. Index is one-based, or
blank for a missing exercise. Use a space-separated list for a split exercise.
Every component must pass for that source exercise to receive credit. A grouped prompt must be reviewed in full for
each source exercise it covers. No automatic credit for unmatched output.
"""

import csv
import hashlib
import json
import sys
from collections import Counter
from pathlib import Path

from stemstudio_first_pass import above_target, require


def score_holdout(docs, runs, review):
    expected = [(d["id"], str(label)) for d in docs for label in d["labels"]]
    require(expected and all(d["labels"] for d in docs), "Empty benchmark")
    require(len(set(expected)) == len(expected), "Duplicate exercise")
    for key in ("id", "sha256", "original"):
        require(len({d[key] for d in docs}) == len(docs), f"Repeated {key}")
    require([d["id"] for d in docs] == [r["id"] for r in runs], "Replay set changed")
    by_id = {r["id"]: r for r in runs}
    ledger = {(r["id"], r["label"]): r for r in review}
    require(len(review) == len(ledger) and set(ledger) == set(expected), "Review gap")
    counts = Counter(expected=len(expected))
    counts["worksheets"] = len(docs)
    incomplete = set()
    used = set()
    for key in expected:
        audit = ledger[key]
        run = by_id[key[0]]
        if not audit["index"]:
            require(audit["verdict"] == "missing", "Undocumented omission")
            incomplete.add(key[0])
            counts["missing"] += 1
            continue
        require(run["draft"] and run["draft"] == audit["draft"], "Stale review")
        indices = [int(n) - 1 for n in audit["index"].split()]
        require(indices and len(indices) == len(set(indices)), "Invalid component list")
        for i in indices:
            require(0 <= i < len(run["rows"]), "Unmatched review")
            used.add((key[0], i))
            require(type(run["rows"][i]["ready"]) is bool, "Invalid gate")
        require(audit["verdict"] in ("pass", "wrong", "uncertain"), "Unknown result")
        require(audit["basis"].strip(), "Missing review evidence")
        if all(run["rows"][i]["ready"] for i in indices):
            counts["approved"] += 1
            if audit["verdict"] == "pass":
                counts["confirmed"] += 1
            else:
                incomplete.add(key[0])
                counts["unsafe"] += 1
        else:
            incomplete.add(key[0])
            counts["held"] += 1
    for run in runs:
        for i, row in enumerate(run["rows"]):
            require(type(row["ready"]) is bool, "Invalid gate")
            if (run["id"], i) not in used:
                incomplete.add(run["id"])
                counts["extra"] += 1
                counts["extra_approved"] += int(row["ready"])
    counts["complete"] = len(docs) - len(incomplete)
    return counts


def meets_target(counts):
    return (above_target(counts["complete"], counts["worksheets"])
            and above_target(counts["confirmed"], counts["expected"])
            and not counts["unsafe"] and not counts["extra_approved"])


def main(manifest, digest, replay, ledger):
    raw = Path(manifest).read_bytes()
    require(hashlib.sha256(raw).hexdigest() == digest, "Changed manifest")
    runs = [
        json.loads(s)
        for s in Path(replay).read_text().splitlines()
        if s.startswith("{")
    ]
    with Path(ledger).open(newline="") as f:
        counts = score_holdout(json.loads(raw), runs, list(csv.DictReader(f)))
    print(dict(counts))
    for metric in ("approved", "confirmed"):
        print(
            f"{metric}: {counts[metric]}/{counts['expected']} ({counts[metric] / counts['expected']:.3%})"
        )
    print(f"complete worksheets: {counts['complete']}/{counts['worksheets']} "
          f"({counts['complete'] / counts['worksheets']:.3%})")
    return meets_target(counts)


if __name__ == "__main__":
    sys.exit(0 if main(*sys.argv[1:]) else 1)
