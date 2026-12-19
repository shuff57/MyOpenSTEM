#!/bin/sh
# Checks docs/sim-starter-pack.imas by importing it through the app's own importer (admin/importlib.php), as the
# administrator, into an isolated throwaway stack: own network, own MySQL, own app container, a free local port.
# Always tears everything down. Needs podman (or DOCKER=docker), python3 playwright, and an app image that matches
# the tree. The image mounts in only the sim libraries (assessment/libs/<name>.php and .html for every sim).
#
#   sh tests/sim_pack.sh
#   APP_IMAGE=localhost/my-app:latest sh tests/sim_pack.sh
#
# Steps: the pack is up to date with the docs (util/makesimpack.php --check); upload and import it (4 libraries,
# one question and one library item per sample question and per predict-first variant); import it again and expect no new and no updated rows; then compare every imported
# question with its doc and render each one from the database row through the real question engine.
set -eu

here=$(cd "$(dirname "$0")" && pwd)
root=$(dirname "$here")
ctr=${DOCKER:-podman}
app_image=${APP_IMAGE:-localhost/studio-release-app:latest}
db_image=${DB_IMAGE:-docker.io/library/mysql:8.4}
php_image=${PHP_IMAGE:-docker.io/library/php:8.4-apache-bookworm}
pack=$root/docs/sim-starter-pack.imas
tag=simp$$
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
[ -f "$pack" ] || { echo "$pack not found; run php util/makesimpack.php" >&2; exit 2; }
python3 -c "import playwright" 2>/dev/null || { echo "python3 playwright is required." >&2; exit 2; }

echo "Checking the pack is up to date with the docs ..."
$ctr run --rm -v "$root":/app:z -w /app "$php_image" php util/makesimpack.php --check

sims=$(for f in "$root"/docs/*-sim.md; do basename "$f" -sim.md; done | sort | tr '\n' ' ')
mounts=""
for s in $sims; do
    [ -f "$root/assessment/libs/$s.php" ] && [ -f "$root/assessment/libs/$s.html" ] || { echo "Missing library or help page for $s." >&2; exit 2; }
    mounts="$mounts -v $root/assessment/libs/$s.php:/var/www/html/assessment/libs/$s.php:ro,z -v $root/assessment/libs/$s.html:/var/www/html/assessment/libs/$s.html:ro,z"
done

dbpw=$(rand 20); rootpw=$(rand 20); adminpw="Pv$(rand 16)"
printf '%s' "$adminpw" > "$work/adminpw"
port=$(python3 -c "import socket; s=socket.socket(); s.bind(('127.0.0.1', 0)); print(s.getsockname()[1])")
base="http://127.0.0.1:$port"

echo "Starting isolated stack $tag on $base ..."
$ctr network create "$tag" >/dev/null
$ctr run -d --name "$tag-db" --network "$tag" --network-alias db \
    -e MYSQL_DATABASE=imathas -e MYSQL_USER=imathas -e MYSQL_PASSWORD="$dbpw" -e MYSQL_ROOT_PASSWORD="$rootpw" \
    "$db_image" >/dev/null
# shellcheck disable=SC2086
$ctr run -d --name "$tag-app" --network "$tag" -p "127.0.0.1:$port:80" \
    -e IMATHAS_URL="$base" -e IMATHAS_DB_PASSWORD="$dbpw" \
    -e IMATHAS_FILE_PRESECRET="pre$dbpw" -e IMATHAS_FILE_SIGSECRET="sig$dbpw" \
    $mounts "$app_image" >/dev/null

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
[ $ok -ge 3 ] || { echo "MySQL did not come up." >&2; exit 1; }
i=0
until curl -fsS -o /dev/null "$base/index.php" 2>/dev/null; do
    i=$((i + 1)); [ $i -lt 30 ] || { echo "App did not answer on $base." >&2; exit 1; }
    sleep 1
done

echo "Applying migrations ..."
$ctr exec -i --user www-data "$tag-app" php /opt/imathas/bootstrap.php < "$work/adminpw" > "$work/bootstrap.log" 2>&1 || true
grep -q "Database setup complete" "$work/bootstrap.log" || { echo "Bootstrap failed:" >&2; tail -5 "$work/bootstrap.log" >&2; exit 1; }

echo "Importing through admin/importlib.php ..."
PROJV_BASE="$base" PROJV_ADMINPW="$adminpw" PROJV_DB="$tag-db" PROJV_APP="$tag-app" PROJV_PACK="$pack" PROJV_ROOT="$root" CTR="$ctr" \
    python3 "$here/sim_pack_import.py"
