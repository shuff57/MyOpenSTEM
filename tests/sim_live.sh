#!/bin/sh
# Live test of a sim in the real app, as a student, in a real browser.
#
#   SIM=freefall sh tests/sim_live.sh
#
# Builds an isolated stack (own network, own MySQL, own app container, a free local port), seeds a course with the
# sample question from docs/$SIM-sim.md, runs tests/${SIM}_live.py, and always tears everything down. It never touches
# other containers. Needs podman (or DOCKER=docker), python3 playwright, and an app image that matches the tree
# (the app image mounts in only the library files under test, assessment/libs/$SIM.php and .html).
#
#   APP_IMAGE=localhost/my-app:latest PROJV_SHOTS=/tmp/shots SIM=freefall sh tests/sim_live.sh
#   PROJV_LIB=/path/to/other/freefall.php SIM=freefall sh tests/sim_live.sh   (test a different copy of the library)
#   SIM_VARIANT=predict SIM=spring sh tests/sim_live.sh     (the predict-first variant of the question; runs tests/spring_predict_live.py)
#
# The test script gets PROJV_BASE, PROJV_STUPW, PROJV_DB, PROJV_APP, PROJV_IDS (and PROJV_SHOTS if set);
# tests/sim_live_lib.py wraps them.
set -eu

here=$(cd "$(dirname "$0")" && pwd)
root=$(dirname "$here")
sim=${SIM:?Set SIM=<library name>, for example SIM=freefall}
case "$sim" in *[!A-Za-z0-9_]*) echo "SIM must be letters, digits and underscores." >&2; exit 2 ;; esac
ctr=${DOCKER:-podman}
app_image=${APP_IMAGE:-localhost/studio-release-app:latest}
db_image=${DB_IMAGE:-docker.io/library/mysql:8.4}
lib=${PROJV_LIB:-$root/assessment/libs/$sim.php}
helppage=$root/assessment/libs/$sim.html
doc=$root/docs/$sim-sim.md
variant=${SIM_VARIANT:-}
case "$variant" in ""|predict) ;; *) echo "SIM_VARIANT must be empty or predict." >&2; exit 2 ;; esac
if [ "$variant" = predict ]; then default_script=$here/${sim}_predict_live.py; else default_script=$here/${sim}_live.py; fi
script=${SIM_LIVE_SCRIPT:-$default_script}
tag=simv$$
work=$(mktemp -d)
chmod 700 "$work"

cleanup() {
    status=$?
    $ctr rm -f "$tag-app" "$tag-db" >/dev/null 2>&1 || true
    $ctr network rm -f "$tag" >/dev/null 2>&1 || true
    rm -rf "$work"
    exit $status
}
trap cleanup EXIT INT TERM

rand() { head -c 48 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | head -c "$1"; }

$ctr image exists "$app_image" 2>/dev/null || { echo "App image $app_image not found. Set APP_IMAGE." >&2; exit 2; }
[ -f "$lib" ] || { echo "Library $lib not found." >&2; exit 2; }
[ -f "$helppage" ] || { echo "Help page $helppage not found (libhelp.php only lists libraries that have one)." >&2; exit 2; }
[ -f "$doc" ] || { echo "Sample question doc $doc not found." >&2; exit 2; }
[ -f "$script" ] || { echo "Live test $script not found." >&2; exit 2; }
python3 -c "import playwright" 2>/dev/null || { echo "python3 playwright is required." >&2; exit 2; }

dbpw=$(rand 20); rootpw=$(rand 20); adminpw="Pv$(rand 16)"; stupw="Pv$(rand 16)"
printf '%s' "$adminpw" > "$work/adminpw"

# The app builds its absolute links from IMATHAS_URL, so the port has to be chosen before it starts
port=$(python3 -c "import socket; s=socket.socket(); s.bind(('127.0.0.1', 0)); print(s.getsockname()[1])")
base="http://127.0.0.1:$port"

echo "Starting isolated stack $tag on $base ..."
$ctr network create "$tag" >/dev/null
$ctr run -d --name "$tag-db" --network "$tag" --network-alias db \
    -e MYSQL_DATABASE=imathas -e MYSQL_USER=imathas -e MYSQL_PASSWORD="$dbpw" -e MYSQL_ROOT_PASSWORD="$rootpw" \
    "$db_image" >/dev/null
$ctr run -d --name "$tag-app" --network "$tag" -p "127.0.0.1:$port:80" \
    -e IMATHAS_URL="$base" -e IMATHAS_DB_PASSWORD="$dbpw" \
    -e IMATHAS_FILE_PRESECRET="pre$dbpw" -e IMATHAS_FILE_SIGSECRET="sig$dbpw" \
    -v "$lib":/var/www/html/assessment/libs/$sim.php:ro,Z \
    -v "$helppage":/var/www/html/assessment/libs/$sim.html:ro,Z \
    "$app_image" >/dev/null

# MySQL answers on a temporary server during first-time setup, then restarts: wait for it to stay up
ok=0; i=0
while [ $i -lt 60 ]; do
    if $ctr exec "$tag-db" sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" mysql --protocol=tcp -h 127.0.0.1 -u imathas -D imathas -Nse "SELECT 1"' >/dev/null 2>&1; then
        ok=$((ok + 1))
    else
        ok=0
    fi
    [ $ok -ge 3 ] && break
    i=$((i + 1)); sleep 2
done
[ $ok -ge 3 ] || { echo "MySQL did not come up." >&2; $ctr logs "$tag-db" 2>&1 | tail -5 >&2; exit 1; }

i=0
until curl -fsS -o /dev/null "$base/index.php" 2>/dev/null; do
    i=$((i + 1)); [ $i -lt 30 ] || { echo "App did not answer on $base." >&2; exit 1; }
    sleep 1
done

echo "Applying migrations ..."
$ctr exec -i --user www-data "$tag-app" php /opt/imathas/bootstrap.php < "$work/adminpw" > "$work/bootstrap.log" 2>&1 || true
grep -q "Database setup complete" "$work/bootstrap.log" || { echo "Bootstrap failed:" >&2; tail -5 "$work/bootstrap.log" >&2; exit 1; }

echo "Seeding the sample question from docs/$sim-sim.md ..."
$ctr cp "$doc" "$tag-app":/tmp/sim.md
ids=$($ctr exec -i -e STUPW="$stupw" -e SIM_VARIANT="$variant" --user www-data "$tag-app" php < "$here/sim_live_seed.php")
echo "  $ids"

echo "Running live checks against $base ..."
PROJV_BASE="$base" PROJV_STUPW="$stupw" PROJV_DB="$tag-db" PROJV_APP="$tag-app" PROJV_IDS="$ids" \
    python3 "$script"
