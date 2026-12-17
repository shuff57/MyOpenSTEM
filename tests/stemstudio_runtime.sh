#!/bin/sh
# Offline regression tests for the packaged launcher and patched importer.
# Optional third argument points to the private December baseline benchmark.
set -eu
src=${1:?verSHion checkout}
runtime=${2:?packaged runtime}
here=$(dirname "$0")
test "$(git -C "$src" rev-parse HEAD)" = 62265c89be5876162f9a3f2b6428035ca9e2375a
dir=$(mktemp -d)
trap 'rm -rf "$dir"' EXIT
cp "$runtime/vershion" "$dir/"
printf '%s\n' '#!/bin/sh' 'test "$CHEAPIMPORT_TOLERANT_JSON" = 1 || exit 3' 'echo "$VERSHION_DOCUMENT_PAGE_SECONDS"' > "$dir/ld-linux-x86-64.so.2"
chmod +x "$dir/ld-linux-x86-64.so.2"
check_budget() {
    # Like the PHP document list, omit the trailing newline.
    awk -v n="$1" 'BEGIN {for (i=1;i<=n;i++) printf "%s%d.png", i==1?"":"\n", i}' > "$dir/pages.txt"
    test "$(VERSHION_IMPORT_DOCUMENT="$dir/pages.txt" "$dir/vershion")" = "$2"
}
check_budget 1 330
check_budget 2 330
check_budget 3 280
check_budget 4 210
check_budget 20 42
: > "$dir/pages.txt"
if VERSHION_IMPORT_DOCUMENT="$dir/pages.txt" "$dir/vershion"; then exit 1; fi
echo "Launcher deadlines passed"
git -C "$src" archive HEAD | tar -x -C "$dir"
patch -d "$dir" -p1 < "$here/../deploy/nas/vershion-claude.patch"
patch -d "$dir" -p1 < "$here/../deploy/nas/vershion-figures.patch"
patch -d "$dir" -p1 < "$here/../deploy/nas/vershion-holdout.patch"
patch -d "$dir" -p1 --fuzz=0 < "$here/../deploy/nas/vershion-vision.patch"
patch -d "$dir" -p1 --fuzz=0 < "$here/../deploy/nas/vershion-science.patch"
cp "$here/../deploy/nas/worksheet-cache.rs" "$dir/src/ai/"
cp "$here/stemstudio_boxes.rs" "$dir/src/ai/studio_boxes_test.rs"
printf '\n#[cfg(test)]\ninclude!("ai/studio_boxes_test.rs");\n' >> "$dir/src/ai.rs"
export VERSHION_STORE_DIR="$dir/store"
mkdir "$VERSHION_STORE_DIR"
if [ -n "${3:-}" ]; then
    export STUDIO_BASELINE="$(realpath "$3")"
    set -- --include-ignored
else
    set --
fi
cargo test --locked --manifest-path "$dir/Cargo.toml" --lib figures::science::
cargo test --locked --manifest-path "$dir/Cargo.toml" --lib studio_ -- "$@"
