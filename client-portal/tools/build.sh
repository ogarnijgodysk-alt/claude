#!/usr/bin/env bash
# Pakuje wtyczkę do pliku .zip gotowego do wgrania w WordPressie.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
VERSION="$(sed -n 's/^ \* Version: *//p' "$ROOT/plugin/amp-client-portal/amp-client-portal.php" | tr -d '[:space:]')"
for f in $(cd "$ROOT/plugin" && find amp-client-portal -name '*.php'); do php -l "$ROOT/plugin/$f" >/dev/null; done
for f in "$ROOT"/plugin/amp-client-portal/assets/*.js; do node --check "$f"; done
cp "$ROOT/WEBHOOK.md" "$ROOT/plugin/amp-client-portal/WEBHOOK.md"
mkdir -p "$ROOT/dist"
ZIP="$ROOT/dist/amp-client-portal-$VERSION.zip"
rm -f "$ZIP"
(cd "$ROOT/plugin" && zip -qr "$ZIP" amp-client-portal -x '*.DS_Store')
echo "$ZIP"
