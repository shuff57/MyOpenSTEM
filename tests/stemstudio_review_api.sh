#!/bin/sh
# Fix, page check and the correction log over real HTTP: real login, request
# token, multipart upload, page rendering, publication and private storage.
#
#   sh tests/stemstudio_review_api.sh
#
# Builds its own stack (internal network with no way out, own MySQL, own app
# container with this tree's includes/ and course/ mounted) and a stand-in for
# the model router that answers from a script, so no model is ever called. It
# removes only what it created. Needs podman and an app image.
set -eu
root=$(cd "$(dirname "$0")/.." && pwd)
ctr=${DOCKER:-podman}
app_image=${APP_IMAGE:-localhost/studio-release-app:latest}
php_image=${PHP_IMAGE:-localhost/stem-test-webp:latest}
db_image=${DB_IMAGE:-docker.io/library/mysql:8.4}
tag=reviewapi$$
work=$(mktemp -d)
chmod 755 "$work"
cleanup() {
    status=$?
    [ $status -eq 0 ] || $ctr logs "$tag-app" 2>&1 | grep -iE 'php|error' | tail -8 >&2 || true
    $ctr rm -f "$tag-app" "$tag-db" "$tag-router" >/dev/null 2>&1 || true
    $ctr network rm -f "$tag" >/dev/null 2>&1 || true
    rm -rf "$work"
    exit $status
}
trap cleanup EXIT INT TERM
rand() { head -c 48 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | head -c "$1"; }
dbpw=$(rand 20); adminpw="Pv$(rand 16)"
printf '%s' "$adminpw" > "$work/adminpw"
printf 'synthetic-key' > "$work/key"; chmod 644 "$work/key"
# The page offers worksheet tools only where the drawing engine is installed.
# Nothing here draws, so an empty stand-in is enough.
printf '#!/bin/sh\nexit 1\n' > "$work/engine"; chmod 755 "$work/engine"
printf 'log_errors=On\nerror_log=/dev/stderr\n' > "$work/errors.ini"; chmod 644 "$work/errors.ini"

$ctr network create --internal "$tag" >/dev/null
$ctr run -d --name "$tag-db" --network "$tag" --network-alias db --pull=never \
    -e MYSQL_DATABASE=imathas -e MYSQL_USER=imathas -e MYSQL_PASSWORD="$dbpw" -e MYSQL_ROOT_PASSWORD="$(rand 20)" \
    "$db_image" >/dev/null
$ctr run -d --name "$tag-router" --network "$tag" --network-alias worksheet-router --pull=never \
    --security-opt label=disable -v "$root/tests/review_router.php":/router.php:ro \
    --entrypoint php "$php_image" -S 0.0.0.0:8080 /router.php >/dev/null
$ctr run -d --name "$tag-app" --network "$tag" --pull=never --security-opt label=disable \
    -e IMATHAS_URL=http://localhost -e IMATHAS_DB_PASSWORD="$dbpw" -e IMATHAS_WORKSHEET_GATEWAY=1 \
    -e IMATHAS_FILE_PRESECRET="pre$dbpw" -e IMATHAS_FILE_SIGSECRET="sig$dbpw" \
    -v "$work/key":/run/secrets/worksheet_inference_key:ro \
    -v "$work/engine":/opt/vershion/vershion:ro \
    -v "$work/errors.ini":/usr/local/etc/php/conf.d/zz-test-errors.ini:ro \
    "$app_image" >/dev/null

# The image may be older than this tree: lay the tree's code over it. The
# image keeps its generated config.php, which is not part of the repository.
git -C "$root" ls-files -z -co --exclude-standard -- includes course javascript assessment i18n filter \
    | tar -C "$root" --null -T - -cf - | $ctr exec -i "$tag-app" tar -xf - -C /var/www/html --no-same-owner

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
until $ctr exec "$tag-app" curl -fsS -o /dev/null http://127.0.0.1/index.php 2>/dev/null; do
    i=$((i + 1)); [ $i -lt 30 ] || { echo "App did not answer." >&2; exit 1; }
    sleep 1
done
$ctr exec -i --user www-data "$tag-app" php /opt/imathas/bootstrap.php < "$work/adminpw" > "$work/bootstrap.log" 2>&1 || true
grep -q "Database setup complete" "$work/bootstrap.log" || { echo "Bootstrap failed:" >&2; tail -5 "$work/bootstrap.log" >&2; exit 1; }
$ctr exec -i -e STEM_STUDIO_DISPOSABLE_TEST=1 --user www-data -w /var/www/html "$tag-app" php -d display_errors=1 < "$root/tests/stemstudio_review_api.php"
