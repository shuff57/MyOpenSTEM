#!/bin/sh
# The role test (tests/sim_pack_roles.py) against a site that is already running and already has the starter pack, such as the
# pilot. It WRITES to that site's database: it creates a throwaway teacher (projteach), student (projstu) and course, lets the
# teacher build assessments in the browser and the student play them, then removes everything. Every table's row count and
# checksum is taken before and after, and the run fails if anything but php_sessions differs.
#
#   PILOT_CONFIRM=yes PILOT_BASE=https://hw.oerbookshelf.app PILOT_SSH=minisforum sh tests/pilot_roles.sh
#   PILOT_ONLY="freefall titration"   play only some sims as the student
#
#   PILOT_BASE      the site's URL (required)
#   PILOT_CONFIRM   must be "yes": this is a write run
#   PILOT_SSH       ssh host that runs the container engine; when unset, the engine runs here
#   PILOT_ENGINE    docker (default) or podman
#   PILOT_APP / PILOT_DB   container names (default imathas-pilot-app-1 / imathas-pilot-db-1)
#
# No administrator password is used and none is needed: the pack must already be imported (it is checked). The site's own
# secrets are never read. If the run is interrupted the cleanup still runs, from the ids the seed printed.
set -u
here=$(cd "$(dirname "$0")" && pwd)
root=$(dirname "$here")
[ "${PILOT_CONFIRM:-}" = "yes" ] || { echo "This writes to the site's database. Set PILOT_CONFIRM=yes to run it." >&2; exit 2; }
base=${PILOT_BASE:?set PILOT_BASE to the site URL}
app=${PILOT_APP:-imathas-pilot-app-1}
db=${PILOT_DB:-imathas-pilot-db-1}
engine=${PILOT_ENGINE:-docker}
work=$(mktemp -d)
chmod 700 "$work"

# the container engine, here or over ssh with every argument shell-quoted; the tests take it from DOCKER
if [ -n "${PILOT_SSH:-}" ]; then
    cat > "$work/engine" <<EOF
#!/usr/bin/env python3
import shlex, subprocess, sys
sys.exit(subprocess.run(["ssh", "-o", "BatchMode=yes", "-o", "ControlMaster=auto", "-o", "ControlPath=$work/ctl", "-o", "ControlPersist=600",
                         "$PILOT_SSH", "$engine " + shlex.join(sys.argv[1:])]).returncode)
EOF
else
    printf '#!/bin/sh\nexec %s "$@"\n' "$engine" > "$work/engine"
fi
chmod 700 "$work/engine"
export DOCKER="$work/engine" PROJV_DB="$db"
dbsql() { "$DOCKER" exec "$db" sh -c "MYSQL_PWD=\"\$MYSQL_PASSWORD\" mysql --protocol=tcp -h 127.0.0.1 -u imathas -D imathas -Nse \"$1\""; }

ids=""
status=0
cleanup() {
    trap - EXIT INT TERM
    if [ -n "$ids" ]; then
        echo; echo "== cleanup"
        python3 -I "$here/pilot_roles_db.py" cleanup "$ids" "$work/stats.json" || status=1
        python3 -I "$here/pilot_roles_db.py" snapshot "$work/after.txt" || status=1
        if diff "$work/before.txt" "$work/after.txt" > "$work/diff.txt"; then
            echo "every table is identical to the snapshot taken before the run"
        else
            # php_sessions also changes by itself: other visitors' sessions are added and expired
            rest=$(grep -v 'php_sessions' "$work/diff.txt" | grep -c '^[<>]')
            if [ "$rest" -eq 0 ]; then
                echo "only php_sessions differs from the snapshot (other visitors' sessions come and go):"; cat "$work/diff.txt"
            else
                echo "FAIL: tables differ from the snapshot taken before the run:"; cat "$work/diff.txt"; status=1
            fi
        fi
    fi
    [ -n "${PILOT_SSH:-}" ] && ssh -O exit -o ControlPath="$work/ctl" "$PILOT_SSH" 2>/dev/null
    rm -rf "$work"
    exit $status
}
trap cleanup EXIT INT TERM

# gates, before anything is written
want=$(grep -c '^START QUESTION$' "$root/docs/sim-starter-pack.imas")
[ "$(dbsql "SELECT COUNT(*) FROM imas_questionset WHERE uniqueid>=9000000000000000")" = "$want" ] || { echo "The site does not have the $want questions of this tree's pack: deploy the libraries and import docs/sim-starter-pack.imas first." >&2; status=2; exit 2; }
[ "$(dbsql "SELECT COUNT(*) FROM imas_users WHERE SID IN ('projteach','projstu')")" = "0" ] || { echo "Accounts projteach or projstu already exist on the site; not touching them." >&2; status=2; exit 2; }
rolepw="Pv$(head -c 48 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | head -c 18)"
python3 -I "$here/pilot_roles_db.py" snapshot "$work/before.txt" || { status=2; exit 2; }
python3 -I "$here/pilot_roles_db.py" stats-save "$work/stats.json" || { status=2; exit 2; }

echo "Creating a teacher, a student and a course on $base ..."
ids=$("$DOCKER" exec -i -e ROLEPW="$rolepw" --user www-data "$app" php < "$here/sim_pack_roles_seed.php") || { ids=""; echo "The seed failed; nothing was created." >&2; status=2; exit 2; }
echo "  $ids"

echo "Running the role checks against $base ..."
PROJV_BASE="$base" PROJV_ROLEPW="$rolepw" PROJV_APP="$app" PROJV_ROOT="$root" PROJV_IDS="$ids" PROJV_ONLY="${PILOT_ONLY:-}" \
    PYTHONPATH="$here" python3 "$here/sim_pack_roles.py" || status=1
exit $status
