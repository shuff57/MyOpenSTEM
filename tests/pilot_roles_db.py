"""Database helper for tests/pilot_roles.sh, the role test against a site that is already running (the pilot).

  pilot_roles_db.py snapshot FILE        row count and CHECKSUM TABLE of every table, one line each
  pilot_roles_db.py stats-save FILE      the statistics columns of the pack's questions, as JSON
  pilot_roles_db.py cleanup IDS STATS    remove what the throwaway accounts made, put the statistics back, and
                                         remove the accounts' session rows. IDS is the seed's JSON (cid, teacher, stuid)

It reaches MySQL through `$DOCKER exec $PROJV_DB` (see sim_live_lib.py), so DOCKER can be a script that forwards to a
container engine on another host. Everything it deletes is keyed on the three ids the seed just created.
"""
import json
import os
import subprocess
import sys

CTR = os.environ.get("DOCKER", "podman")
DB = os.environ["PROJV_DB"]
PACK_UID = 9000000000000000  # the pack's question uniqueids start here (docs/sim-starter-pack.md)
STAT_COLS = ["avgtime", "meantimen", "meantime", "vartime", "meanscoren", "meanscore", "varscore"]


def sql(q, batch=True):
    r = subprocess.run([CTR, "exec", DB, "sh", "-c", 'MYSQL_PWD="$MYSQL_PASSWORD" mysql --protocol=tcp -h 127.0.0.1 -u imathas -D imathas %s-e "%s"'
                        % ("-N " if batch else "", q.replace('"', '\\"'))], capture_output=True, text=True)
    if r.returncode != 0:
        raise SystemExit("SQL failed: %s\n%s" % (q[:120], r.stderr.strip()[:300]))
    return r.stdout.strip()


def snapshot(out):
    tabs = sql("SELECT table_name FROM information_schema.tables WHERE table_schema='imathas' ORDER BY 1").split()
    counts = sql(" UNION ALL ".join("SELECT '%s', COUNT(*) FROM %s" % (t, t) for t in tabs))
    sums = sql("CHECKSUM TABLE " + ",".join(tabs))
    open(out, "w").write(counts + "\n" + sums + "\n")
    print("snapshot: %d tables" % len(tabs))


def stats_save(out):
    rows = sql("SELECT id, %s FROM imas_questionset WHERE uniqueid>=%d ORDER BY id" % (", ".join("IFNULL(%s,'NULL')" % c for c in STAT_COLS), PACK_UID))
    data = {}
    for line in rows.splitlines():
        f = line.split("\t")
        data[f[0]] = dict(zip(STAT_COLS, f[1:]))
    json.dump(data, open(out, "w"))
    print("saved the statistics of %d pack questions" % len(data))


def cleanup(ids_json, stats_file):
    ids = json.loads(ids_json)
    t, s, c = ids["teacher"], ids["stuid"], ids["cid"]
    # these are the three ids the seed just created; refuse anything that looks like an old or shared row
    assert t > 1 and s > 1 and c > 0 and t != s, ids
    users = sql("SELECT id, SID FROM imas_users WHERE id IN (%d,%d) ORDER BY id" % (t, s)).splitlines()
    assert sorted(u.split("\t")[1] for u in users) == ["projstu", "projteach"], "refusing: ids %s are not the seed's accounts: %s" % ((t, s), users)
    assert sql("SELECT ownerid FROM imas_courses WHERE id=%d" % c) == str(t), "refusing: course %d is not the teacher's" % c
    aids = sql("SELECT id FROM imas_assessments WHERE courseid=%d" % c).split()
    assert all(a.isdigit() and int(a) > 0 for a in aids), aids
    cols = [l.split("\t") for l in sql("SELECT table_name, column_name FROM information_schema.columns WHERE table_schema='imathas' "
                                       "AND column_name IN ('userid','courseid','assessmentid')").splitlines()]
    total = 0
    for tab, col in cols:
        if tab in ("imas_users", "imas_courses"):
            continue
        if col == "assessmentid" and not aids:
            continue  # nothing to match; "IN (0)" would match site-wide rows that have assessmentid 0
        where = {"userid": "userid IN (%d,%d)" % (t, s), "courseid": "courseid=%d" % c, "assessmentid": "assessmentid IN (%s)" % ",".join(aids)}[col]
        n = int(sql("SELECT COUNT(*) FROM %s WHERE %s" % (tab, where)))
        if n > 500:
            raise SystemExit("refusing: %d rows match in %s (%s)" % (n, tab, where))
        if n:
            print("  delete %d rows from %s (%s)" % (n, tab, where))
            sql("DELETE FROM %s WHERE %s" % (tab, where))
            total += n
    sql("DELETE FROM imas_assessments WHERE courseid=%d" % c)
    sql("DELETE FROM imas_courses WHERE id=%d AND ownerid=%d" % (c, t))
    sql("DELETE FROM imas_users WHERE id IN (%d,%d) AND SID IN ('projteach','projstu')" % (t, s))
    # the app keeps the signed-in user in the session data as "userid|i:<id>;"
    sess = sql("DELETE FROM php_sessions WHERE data LIKE '%%userid|i:%d;%%' OR data LIKE '%%userid|i:%d;%%'; SELECT ROW_COUNT()" % (t, s))
    # the statistics a student's play adds to the pack's questions, put back to what they were
    saved = json.load(open(stats_file))
    for qid, vals in saved.items():
        sets = ", ".join("%s=%s" % (k, v if v == "NULL" else v) for k, v in vals.items())
        sql("UPDATE imas_questionset SET %s WHERE id=%s AND uniqueid>=%d" % (sets, qid, PACK_UID))
    print("cleanup done: %d rows, the course and two accounts, %s session rows, statistics of %d questions restored" % (total, sess or "0", len(saved)))


if __name__ == "__main__":
    cmd = sys.argv[1]
    if cmd == "snapshot":
        snapshot(sys.argv[2])
    elif cmd == "stats-save":
        stats_save(sys.argv[2])
    elif cmd == "cleanup":
        cleanup(sys.argv[2], sys.argv[3])
    else:
        raise SystemExit(__doc__)
