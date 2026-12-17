#!/bin/sh
# Package a trusted local x86-64 Linux build and matching loader outside the web root.
set -eu
src=${1:?Pass the verSHion checkout}
out=${2:?Pass a new runtime directory}
test "$(git -C "$src" rev-parse HEAD)" = 62265c89be5876162f9a3f2b6428035ca9e2375a
cache=${TMPDIR:-${XDG_CACHE_HOME:-$HOME/.cache}}
mkdir -p "$cache"
build=$(mktemp -d "$cache/studio-build.XXXXXXXX")
trap 'rm -rf "$build"' EXIT
git -C "$src" archive HEAD | tar -x -C "$build"
patch -d "$build" -p1 < "$(dirname "$0")/vershion-claude.patch"
patch -d "$build" -p1 < "$(dirname "$0")/vershion-figures.patch"
patch -d "$build" -p1 < "$(dirname "$0")/vershion-holdout.patch"
patch -d "$build" -p1 < "$(dirname "$0")/vershion-vision.patch"
# PC2 feat/science-figures through e2bf140a427a0dee085c1de63c4bcd44e090db32
patch -d "$build" -p1 < "$(dirname "$0")/vershion-science.patch"
cp "$(dirname "$0")/worksheet-cache.rs" "$build/src/ai/"
target=${CARGO_TARGET_DIR:-"$build/target"}
cargo build --manifest-path "$build/Cargo.toml" --locked --target-dir "$target" --bin vershion
mkdir -m 755 "$out"
install -s -m755 "$target/debug/vershion" "$out/engine"
cp -L /lib64/ld-linux-x86-64.so.2 /lib64/libc.so.6 /lib64/libm.so.6 /lib64/libgcc_s.so.1 "$out/"
cp "$src/LICENSE" "$out/"
cat > "$out/vershion" <<'EOF'
#!/bin/sh
dir=$(dirname "$0")
# Use the same per-page deadline for the harness and teacher document uploads.
if [ -n "${VERSHION_IMPORT_DOCUMENT:-}" ]; then
    pages=$(awk 'NF { n++ } END { print n+0 }' "$VERSHION_IMPORT_DOCUMENT")
    [ "$pages" -gt 0 ] || exit 2
    budget=$((840 / pages))
    if [ "$budget" -gt 330 ]; then budget=330; fi
    export VERSHION_DOCUMENT_PAGE_SECONDS=$budget
    # Unwrap Markdown around JSON before the normal schema and image checks.
    export CHEAPIMPORT_TOLERANT_JSON=1
fi
exec "$dir/ld-linux-x86-64.so.2" --library-path "$dir" "$dir/engine"
EOF
chmod 755 "$out/vershion"
VERSHION_FIGURE_CATALOG=1 "$out/vershion" >/dev/null
