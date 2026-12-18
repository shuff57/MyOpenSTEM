#!/bin/sh
# Live test of the projectile sim in the real app, as a student, in a real browser.
#
# Builds an isolated stack (own network, own MySQL, own app container, a free local port), seeds a course with the
# sample question from docs/projectile-sim.md, runs tests/projectile_live.py, and always tears everything down.
# It never touches other containers. Needs podman (or docker via DOCKER=docker), python3 playwright, and an app
# image that matches the tree (the app image mounts in only the library files under test).
#
#   sh tests/projectile_live.sh
#   APP_IMAGE=localhost/my-app:latest PROJV_SHOTS=/tmp/shots sh tests/projectile_live.sh
#   PROJV_LIB=/path/to/other/projectile.php sh tests/projectile_live.sh     (test a different copy of the library)
set -eu

here=$(cd "$(dirname "$0")" && pwd)
root=$(dirname "$here")
ctr=${DOCKER:-podman}
app_image=${APP_IMAGE:-localhost/studio-release-app:latest}
db_image=${DB_IMAGE:-docker.io/library/mysql:8.4}
lib=${PROJV_LIB:-$root/assessment/libs/projectile.php}
tag=projv$$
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
    -v "$lib":/var/www/html/assessment/libs/projectile.php:ro,Z \
    -v "$root/assessment/libs/projectile.html":/var/www/html/assessment/libs/projectile.html:ro,Z \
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

echo "Seeding the sample question ..."
$ctr cp "$root/docs/projectile-sim.md" "$tag-app":/tmp/projectile-sim.md
ids=$($ctr exec -i -e STUPW="$stupw" --user www-data "$tag-app" php < "$here/projectile_live_seed.php")
echo "  $ids"

echo "Running live checks against $base ..."
PROJV_BASE="$base" PROJV_STUPW="$stupw" PROJV_DB="$tag-db" PROJV_APP="$tag-app" PROJV_IDS="$ids" \
    python3 "$here/projectile_live.py"
