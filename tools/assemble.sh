#!/bin/sh
# Compone la cartella da pubblicare: motore (core/site) + modulo prenotazioni (core/booking) + file del marchio (public/).
# Uso: sh core/tools/assemble.sh <radice del repository del marchio> <cartella di uscita> [id del locale]
# Con l'id del locale: restano solo la sua cartella in venues/ e i suoi file di radice (venues/<id>/webroot/),
# e il modulo prenotazioni viene incluso solo se in venues.json quel locale ha "booking": true.
set -eu
ROOT=$(cd "$1" && pwd); OUT=$2; VENUE=${3:-}
CORE="$ROOT/core"
[ -d "$CORE/site" ] || { echo "manca $CORE/site"; exit 1; }
rm -rf "$OUT"; mkdir -p "$OUT"
cp -a "$CORE/site/." "$OUT/"
BOOKING=yes
if [ -n "$VENUE" ] && [ -f "$ROOT/venues.json" ]; then
  BOOKING=$(php -r '$v=json_decode(file_get_contents($argv[1]),true); foreach($v as $x) if($x["id"]===$argv[2]) { echo empty($x["booking"])?"no":"yes"; exit; } echo "no";' "$ROOT/venues.json" "$VENUE")
fi
if [ "$BOOKING" = yes ]; then mkdir -p "$OUT/booking"; cp -a "$CORE/booking/." "$OUT/booking/"; fi
# file del marchio sopra il motore (schede dei locali, caratteri, stile, loghi del modulo prenotazioni…)
cp -a "$ROOT/public/." "$OUT/"
[ "$BOOKING" = yes ] || rm -rf "$OUT/booking"
rm -rf "$OUT/venues/_template" "$OUT/config.php"
if [ -n "$VENUE" ]; then
  [ -d "$OUT/venues/$VENUE" ] || { echo "locale sconosciuto: $VENUE"; exit 1; }
  for d in "$OUT"/venues/*/; do n=$(basename "$d"); [ "$n" = "$VENUE" ] || rm -rf "$d"; done
  if [ -d "$OUT/venues/$VENUE/webroot" ]; then cp -a "$OUT/venues/$VENUE/webroot/." "$OUT/"; fi
fi
rm -rf "$OUT"/venues/*/webroot
echo "composto: $OUT (locale: ${VENUE:-tutti}, prenotazioni: $BOOKING)"
