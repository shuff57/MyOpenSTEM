"""Measure a local teacher-reviewed pilot. No uploads, telemetry or release decision.

    python3 -B util/studio_teacher_pilot.py pilot.csv --new 6
    python3 -B util/studio_teacher_pilot.py pilot.csv

Open the new CSV in a spreadsheet. Keep one pair of rows per numbered task.
Keep the generated task numbers and build names. Never enter names, notes, URLs,
worksheet text, keys or filenames. The report goes to stdout as aggregate JSON.

Before either build, count the same workload once, on either row of the pair.
  items             Required questions, including any the tool may omit.
  positions         Student responses, including each part, table answer,
                    matching pair and written response. Count a select-all
                    group once. Exclude printed givens and worked examples.
  figures           Required pictures or graphs. Enter 0 when none are needed.
  edits_required    Of those, how many must be editable for this lesson?
                    Agree on the specific drawings before starting. Enter 0
                    for a lesson that only needs usable student pictures.
  points            Total possible points for the assignment.

Use a practice class without students. The same teacher starts from scratch
twice with the same source, grading plan and device. Follow the alternating
order in the CSV to reduce practice effects. Do not copy the first build.
Manual means building in Studio without worksheet import. Assisted means
using the import and then reviewing every question. Keep failed attempts.

Record whole numbers for EACH build. Leave missing measurements empty.
  seconds           Wall time from starting work through reopening the result.
                    Include upload, waiting, retries, review, fixes, student
                    preview, scoring checks and publish. If stopped, record
                    time spent and mark the uncompleted checks 0.
  corrected_items   Questions fixed at least once after the initial entry or
                    import. Count a missing question restored, transcription,
                    answer, points, pin or figure fix once per item. Exclude
                    initial manual entry and optional polish.
  positions_ok      Expected responses in the right places with correct keys
                    or grading instructions on the final student copy.
  figures_kept      Required figures clear and usable in the final copy.
  editable_figures  Of the planned edits, figures whose controls you changed
                    visibly and whose edit survived saving and reopening.
                    Exclude crops and drawings outside that planned set.
  scores_points_ok  1 if item weights and totals match and correct, wrong,
                    blank and partial trials score as intended, including any
                    teacher grading. Otherwise 0. Never record actual scores.
  published         1 if the checked assignment published intact, otherwise 0.
  reopened          1 if that published version reopened intact, otherwise 0.
  disputed          Items with an approval still in dispute.
  incorrect         Items approved incorrectly, even if subsequently fixed.
                    Count each item in at most one of these two categories.
  unresolved        Items still wrong, missing or unverified. Include extra
                    content against its source item. Never publish unsafe work.

Zero means measured none or a failed check. Blank means unknown. Observed
counts retain partial work. Only pairs with both times appear in all_timed.
Time saved is manual minus assisted, only for fully checked pairs without
gaps or unsafe approvals. Exit 0 means complete pilot data without gaps,
1 means gaps remain, and 2 means invalid data or a file error.
"""
import argparse
from collections import Counter
import csv
import io
import json
import os
from pathlib import Path
import re
from statistics import median
import sys


BUILDS = ('manual', 'assisted')
WORK = ('items', 'positions', 'figures', 'edits_required', 'points')
CHECKS = ('scores_points_ok', 'published', 'reopened')
ISSUES = ('disputed', 'incorrect', 'unresolved')
COVERAGE = {'corrected_items': 'items', 'positions_ok': 'positions',
            'figures_kept': 'figures', 'editable_figures': 'edits_required'}
MEASUREMENTS = ('seconds', *COVERAGE, *CHECKS, *ISSUES)
HEADER = ('task', 'build', *WORK, *MEASUREMENTS)
MAX_TASKS = 1000


class ChecklistError(ValueError):
    """Safe to print. Include only fixed column names and numeric ordinals."""


def create(path, count):
    if not 1 <= count <= MAX_TASKS:
        raise ChecklistError('Choose 1 to 1000 task pairs.')
    # Never replace existing notes or make a teacher's checklist public.
    with os.fdopen(os.open(path, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600),
                   'w', encoding='utf-8', newline='') as stream:
        writer = csv.writer(stream)
        writer.writerow(HEADER)
        for task in range(1, count + 1):
            for build in BUILDS if task % 2 else reversed(BUILDS):
                writer.writerow([task, build] + [''] * (len(HEADER) - 2))


def read_pairs(path):
    if not path.is_file():
        raise ChecklistError('Choose an existing local checklist file.')
    with path.open('rb') as stream:
        data = stream.read(1_000_001)
    if len(data) > 1_000_000:
        raise ChecklistError('Check the file size and pair count.')
    rows = csv.reader(io.StringIO(data.decode('utf-8-sig')), strict=True)
    if next(rows, []) != list(HEADER):
        raise ChecklistError('Keep the original CSV header and column order.')
    pairs = {}
    for line, row in enumerate(rows, 2):
        if len(row) != len(HEADER) or row[1] not in BUILDS:
            raise ChecklistError(f'Check the columns and build on row {line}.')
        values = {}
        for name, cell in zip(HEADER, row):
            if name == 'build' or cell == '':
                continue
            if not re.fullmatch('[0-9]{1,7}', cell):
                raise ChecklistError(f'Use a whole number of up to seven digits for {name} on row {line}.')
            values[name] = int(cell)
        task = values.pop('task', 0)
        if not 1 <= task <= MAX_TASKS or row[1] in pairs.get(task, {}):
            raise ChecklistError(f'Check for a missing task number or duplicate build on row {line}.')
        pairs.setdefault(task, {})[row[1]] = values
    if not pairs or set(pairs) != set(range(1, len(pairs) + 1)):
        raise ChecklistError('Keep consecutive task numbers starting at 1.')
    return pairs


def workload(pair):
    work = {}
    for row in pair.values():
        for key in WORK:
            if key in row and work.setdefault(key, row[key]) != row[key]:
                raise ChecklistError(f'Both builds must have the same planned {key}.')
    if any(work.get(k) == 0 for k in ('items', 'positions', 'points')):
        raise ChecklistError('Items, positions and points must be positive.')
    if 'figures' in work and work.get('edits_required', 0) > work['figures']:
        raise ChecklistError('Planned edits cannot exceed required figures.')
    return work


def record(row, work, result):
    if row.get('seconds') == 0 or any(row.get(k, 0) > 1 for k in CHECKS):
        raise ChecklistError('Use positive elapsed seconds and 0 or 1 for each check.')
    if row.get('reopened') and row.get('published') == 0:
        raise ChecklistError('A published version must exist before reopening it.')
    for field, limit in [*COVERAGE.items(), ('unresolved', 'items'),
                         ('editable_figures', 'figures_kept')]:
        upper = work.get(limit, row.get(limit))
        if upper is not None and row.get(field, 0) > upper:
            raise ChecklistError(f'{field} cannot exceed {limit}.')
    if 'items' in work and row.get('disputed', 0) + row.get('incorrect', 0) > work['items']:
        raise ChecklistError('Approval issues cannot exceed the planned items.')

    missing = [k for k in MEASUREMENTS if k not in row]
    result['missing'].update(missing)
    for key in ('seconds', *CHECKS, *ISSUES):
        if key in row:
            result['observed'][key] += row[key]
    gaps = [k for k in CHECKS if row.get(k) == 0] + [k for k in ISSUES if row.get(k)]
    for field, expected in COVERAGE.items():
        if field in row and expected in work:
            result[field]['count'] += row[field]
            result[field]['out_of'] += work[expected]
            if field != 'corrected_items' and row[field] < work[expected]:
                gaps.append(field)
    result['tasks_with_gaps'].update(gaps)
    return not missing and not gaps and len(work) == len(WORK)


def timing(pairs):
    manual = sum(m for m, _ in pairs)
    assisted = sum(a for _, a in pairs)
    differences = [m - a for m, a in pairs]
    return dict(pairs=len(pairs), manual_seconds=manual, assisted_seconds=assisted,
                net_seconds_saved=manual - assisted if pairs else None,
                median_seconds_saved=median(differences) if pairs else None,
                percent_saved=round(100 * (manual - assisted) / manual, 2) if pairs else None,
                faster=sum(d > 0 for d in differences), tied=differences.count(0),
                slower=sum(d < 0 for d in differences))


def assess(path):
    pairs = read_pairs(path)
    builds = {name: dict(observed=Counter(), missing=Counter(), tasks_with_gaps=Counter(),
                         **{key: dict(count=0, out_of=0) for key in COVERAGE}) for name in BUILDS}
    missing_work, planned, timed, checked = Counter(), Counter(), [], []
    for task, pair in pairs.items():
        try:
            work = workload(pair)
            complete = [record(pair.get(name, {}), work, builds[name]) for name in BUILDS]
        except ChecklistError as error:
            raise ChecklistError(f'Check task {task}. {error}') from None
        missing_work.update(k for k in WORK if k not in work)
        if len(work) == len(WORK):
            planned.update(work)
        if all('seconds' in pair.get(name, {}) for name in BUILDS):
            times = tuple(pair[name]['seconds'] for name in BUILDS)
            timed.append(times)
            if all(complete):
                checked.append(times)
    return dict(scope='Self-reported teacher pilot only. No first-upload accuracy or release decision.',
                limits='Practice effects and task selection can affect timing. Only fully checked pairs count toward savings.',
                tasks=len(pairs), planned_complete_workloads=planned, missing_workload=missing_work,
                builds=builds, tasks_with_gaps=len(pairs) - len(checked),
                all_timed=dict(pairs=len(timed), manual_seconds=sum(m for m, _ in timed),
                               assisted_seconds=sum(a for _, a in timed)),
                fully_checked=timing(checked))


class PilotParser(argparse.ArgumentParser):
    def error(self, message):
        self.exit(2, 'Check the command arguments. Use --help for the checklist format.\n')


def main():
    parser = PilotParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument('checklist', type=Path)
    parser.add_argument('--new', type=int, metavar='PAIRS', help='create a new blank CSV with 1–1000 pairs')
    args = parser.parse_args()
    try:
        if args.new is not None:
            create(args.checklist, args.new)
            return 0
        report = assess(args.checklist)
        print(json.dumps(report, indent=2))
        return 1 if report['tasks_with_gaps'] else 0
    except ChecklistError as error:
        print(error, file=sys.stderr)
    except (OSError, ValueError, csv.Error):
        print('Check the local CSV file and permissions. Existing files are never replaced.', file=sys.stderr)
    return 2


if __name__ == '__main__':
    sys.exit(main())
