#!/usr/bin/env bash
# Pakuje wtyczkę do pliku .zip gotowego do wgrania w WordPressie.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
VERSION="$(sed -n 's/^ \* Version: *//p' "$ROOT/plugin/amp-team-panel/amp-team-panel.php" | tr -d '[:space:]')"
grep -q "define( 'AMPTP_VERSION', '$VERSION' )" "$ROOT/plugin/amp-team-panel/amp-team-panel.php" || { echo "Wersja w nagłówku i w AMPTP_VERSION różnią się" >&2; exit 1; }
for f in $(cd "$ROOT/plugin" && find amp-team-panel -name '*.php'); do php -l "$ROOT/plugin/$f" >/dev/null; done
php "$ROOT/tests/logic-test.php"
mkdir -p "$ROOT/dist"
ZIP="$ROOT/dist/amp-team-panel-$VERSION.zip"
rm -f "$ZIP"
(cd "$ROOT/plugin" && zip -qr "$ZIP" amp-team-panel -x '*.DS_Store')
echo "$ZIP"
