"""Compare persisted content to source-reviewed Round 61 math and source-first science.

Run with BENCHMARK ROUND_61_DIRECTORY OUTPUT_CSV. No AI calls. A question
must match as a whole. Unknown formats and missing questions get zero credit.
Figure rendering, solution correctness and label recovery are separate measures.
"""

import csv
import json
import re
import sys
from collections import Counter
from hashlib import sha256
from pathlib import Path

from stemstudio_first_pass import above_target, audit, require

REFERENCE = "78fc379861fe4fbf3b1c1e7de80767ea0735e0752fcff33350323e7d23be613c"
REVIEW = "81cf87ca3c6be509902845a80110c1c54363550593f80bf1a36448214c7000de"


def read(path, digest=None):
    data = path.read_bytes()
    if digest:
        require(sha256(data).hexdigest() == digest, f"Evidence changed: {path}")
    return json.loads(data)


def tokens(text):
    """Preserve numbers, grouping, signs, case and units. Never evaluate math."""
    # Parenthesized prose heading in the reference, or the same words alone
    # on the heading line. Never strip parentheses inside equations.
    text = re.sub(
        r"(?m)^\(([A-Z][a-z]+(?: [A-Za-z]{2,})+)\) (?=[A-Z][a-z]+ )", r"\1 ", text
    )
    text = re.sub(r"\\prime\b", "'", text)
    text = re.sub(r"\\mathrm\{([a-zA-Z]+)\}", r"\1", text)
    text = text.translate(str.maketrans("−’‘“”", "-''\"\""))
    text = re.sub(r"(?<!\\)\\ +", " ", text)
    text = re.sub(r"\\(cos|sin|tan)\b", r"\1 ", text)
    text = re.sub(r"(?<!\\)\bpi\b", "π", text)
    text = text.replace(r"\%", "%").replace(r"\,", " ").replace("…", "...")
    text = re.sub(r"(?<!\\)\$(?!\s)([^$\n]+?)(?<!\s)\$(?![\w$])", r" \1 ", text)
    text = re.sub(r"\\(?:left|right)(?=[()\[\]|])", "", text)
    text = re.sub(
        r"\\(geq|leq|theta|pi|Delta|sim|times)\b",
        lambda m: {
            "geq": r"\ge",
            "leq": r"\le",
            "theta": "θ",
            "pi": "π",
            "Delta": "Δ",
            "sim": "~",
            "times": "×",
        }[m[1]],
        text,
    )
    text = re.sub(r"(?<=\d)\s+x\s+(?=10[⁻⁰¹²³⁴⁵⁶⁷⁸⁹^])", " × ", text)
    text = re.sub(
        "[⁻⁰¹²³⁴⁵⁶⁷⁸⁹]+",
        lambda m: (
            "^{" + m[0].translate(str.maketrans("⁻⁰¹²³⁴⁵⁶⁷⁸⁹", "-0123456789")) + "}"
        ),
        text,
    )
    text = re.sub("[₀₁₂₃₄₅₆₇₈₉]", lambda m: "_" + str(ord(m[0]) - ord("₀")), text)
    text = re.sub(r"([_^])\{([a-zA-Z0-9+-])\}(?![0-9])", r"\1\2", text)
    text = re.sub(
        r"\\frac\{((?:[^{}]|\{[^{}]*\})+)\}\{((?:[^{}]|\{[^{}]*\})+)\}",
        r"(\1)/(\2)",
        text,
    )
    text = re.sub(r"_{3,}", "___", text)
    text = re.sub(r"\*\*([^*\n]+)\*\*", r"\1", text)
    return re.findall(r"\\[A-Za-z]+|[0-9]+(?:\.[0-9]+)?|[A-Za-z]+|[^\s]", text)


def visible(q):
    kind = q["kind"]
    rows = [q["stem"]]
    if "Multipart" in kind:
        for part in kind["Multipart"]["parts"]:
            rows.extend(visible(part))
    elif "Mc" in kind:
        rows.extend(a["text"] for a in kind["Mc"]["answers"])
    elif not ("Short" in kind or "Blank" in kind):
        raise ValueError("Unrecognized response format")
    return rows


def science(ref):
    rows = [ref["source_body"] or "___"]
    if "table" in ref:
        table = ref["table"]
        for cells in [table["header"], *table["rows"]]:
            if cells:
                rows[0] += "\n" + " | ".join(
                    str(x) if x != "" else "___" for x in cells
                )
    for part in ref.get("parts", []):
        rows.append(part["label"] + ") " + part["body"])
    return rows


def questions(base, row):
    if row["status"] != "completed":
        return {}
    store = base / "documents" / row["document"] / "store"
    page = read(store / "trace.json", row["trace_sha256"])["pages"][row["page_index"]]
    (bank,) = read(store / "banks.json", row["bank_sha256"])
    saved = {q["id"]: q for q in bank["questions"]}
    result = {}
    for label, item in zip(row["question_numbers"], page["items"], strict=True):
        i = item.get("question_index")
        if i is not None and label is not None:
            require(label not in result, "Duplicate question number")
            result[label] = saved[page["questions"][i]["id"]]
    return result


def instruction_forms(directions, case, introduction=""):
    # The decay-chain caption is printed once beside the first question.
    # Require its complete transcription there before allowing the other
    # items to carry the activity directions without repeating the caption.
    if introduction and directions.startswith(introduction):
        prefix, _, caption = introduction.partition("The following image ")
        if caption:
            for ref in case["question_expectations"].values():
                other = ref["instruction"]
                if other.startswith(introduction + " ") and other.startswith(
                    directions
                ):
                    yield prefix + other[len(introduction) :]
    # Include both conventional notations of a product with indexed factors
    # over a single indexed denominator. Preserve the factors and their order.
    yield directions
    grouped = re.sub(
        r"([A-Za-z][₀-₉](?:[A-Za-z][₀-₉])+)/([A-Za-z][₀-₉])", r"(\1)/(\2)", directions
    )
    if grouped != directions:
        yield grouped
    # A complete, independently transcribed document direction may be repeated
    # on a standalone item. Never drop a required clause from the source.
    if directions:
        for ref in case.get("question_expectations", {}).values():
            other = ref["instruction"]
            if other.startswith(directions + " "):
                yield other


def matches(expected, actual, directions=""):
    if len(expected) != len(actual):
        return False
    if directions:
        expected = [directions + "\n" + expected[0], *expected[1:]]
    return all(tokens(a) == tokens(b) for a, b in zip(expected, actual))


def layout_equivalent(case, expected, actual, question):
    """Keep differences from the strict comparison visible in the CSV."""
    if not actual or len(actual) != len(expected):
        return None
    # A single terminal answer line can be a native short-answer input.
    # Never waive a labeled blank, an internal blank, or one of several.
    if "Short" in question["kind"] and len(expected) == 1:
        line = re.fullmatch(r"([^_]+\?)\s*_{3,}", expected[0])
        if line and matches([line[1]], actual):
            return "terminal input"
    # Optional worksheet subtitle already present in the sealed source metadata.
    subtitle = case.get("title", "").partition(": ")[2]
    if subtitle and matches(expected, actual, subtitle):
        return "printed subtitle"
    return None


def compare(root, refdir):
    review = read(refdir / "independent-full-candidate-report.json", REVIEW)
    require(
        review["run_report_sha256"] == REFERENCE
        and review["counts"]["content_status"] == {"pass": 353},
        "Reference audit mismatch",
    )
    base = refdir / "sonnet-full-corpus"
    reviewed = {r["id"]: r for r in read(base / "report.json", REFERENCE)["cases"]}
    report = read(root / "live/report.json")
    cases = read(root / "cases.json")["cases"]
    introductions = {}
    for case, row in zip(cases, report["cases"], strict=True):
        current = questions(root / "live", row)
        math = case["id"] in reviewed
        if math:
            original = reviewed[case["id"]]
            require(
                original["document"] == case["source_id"],
                "Incorrect reference document",
            )
            reference = questions(base, original)
        for number in case["question_numbers"]:
            directions = ""
            if math:
                expected = visible(reference[number])
            else:
                ref = case["question_expectations"][str(number)]
                expected = science(ref)
                directions = ref["instruction"]
                if re.fullmatch(
                    r"[A-Za-z]+ \d+ Worksheet # \d+: [A-Za-z ]+", directions
                ):
                    directions = ""  # document title only
            actual = visible(current[number]) if number in current else []
            ok = any(
                matches(expected, actual, form)
                for page in cases
                if page["source_id"] == case["source_id"]
                for form in instruction_forms(
                    directions, page, introductions.get(case["source_id"])
                )
            )
            if ok and number == 1 and "The following image " in directions:
                introductions[case["source_id"]] = directions
            status = "match" if ok else "unresolved"
            if not ok and not directions and number in current:
                status = (
                    layout_equivalent(case, expected, actual, current[number])
                    or "unresolved"
                )
            # Keep a diagram-dependent task out of the numerator if its
            # recorded media is absent. Visual fidelity needs separate review.
            if number in case["required_figure_numbers"] or (
                not math and ref.get("source_figure")
            ):
                file = (current.get(number, {}).get("image") or {}).get("file", "")
                media = root / "live/documents" / case["source_id"] / "store" / file
                if (
                    not re.fullmatch(r"media/[0-9a-f]{64}\.\w+", file)
                    or not media.is_file()
                    or sha256(media.read_bytes()).hexdigest() != media.stem
                ):
                    status = "unresolved"
            subject = "math" if math or case["subject"] == "Statistics" else "science"
            yield [case["id"], number, subject, status, directions, expected, actual]


def run(root, refdir, output):
    require(audit(root), "Question recovery below target")
    rows = list(compare(root, refdir))
    with output.open("w", newline="") as f:
        writer = csv.writer(f)
        writer.writerow(
            ["page", "number", "group", "result", "directions", "expected", "saved"]
        )
        writer.writerows(rows)
    require(
        Counter(r[2] for r in rows) == {"math": 357, "science": 53}, "Coverage changed"
    )
    accepted = True
    for group in ["math", "science", "overall"]:
        items = [r for r in rows if r[2] == group or group == "overall"]
        passed = sum(r[3] != "unresolved" for r in items)
        print(dict(Counter(r[3] for r in items)))
        print(f"{group}: {passed}/{len(items)} ({passed / len(items):.3%})")
        accepted &= above_target(passed, len(items))
    return accepted


if __name__ == "__main__":
    sys.exit(0 if run(*map(Path, sys.argv[1:])) else 1)
