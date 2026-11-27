#!/bin/sh
# Porta questa versione del motore dentro il repository di un marchio (cartella core/ + workflow).
# Uso: sh tools/sync.sh <radice del repository del marchio>
# La cartella core/ del marchio non va mai modificata a mano: si corregge qui e si risincronizza.
set -eu
HERE=$(cd "$(dirname "$0")/.." && pwd); DEST=$(cd "$1" && pwd)
rm -rf "$DEST/core"; mkdir -p "$DEST/core" "$DEST/.github/workflows"
for d in site booking tools; do cp -a "$HERE/$d" "$DEST/core/$d"; done
cp "$HERE/VERSION" "$DEST/core/VERSION"
REV=$(cd "$HERE" && git rev-parse --short HEAD 2>/dev/null || echo "locale")
echo "club-website $(cat "$HERE/VERSION") ($REV)" > "$DEST/core/VERSION"
cp "$HERE"/workflows/*.yml "$DEST/.github/workflows/"
(cd "$DEST/core" && find . -type f ! -name MANIFEST | LC_ALL=C sort | xargs sha256sum > MANIFEST)
echo "sincronizzato: $(cat "$DEST/core/VERSION") → $DEST/core ($(wc -l < "$DEST/core/MANIFEST") file)"
