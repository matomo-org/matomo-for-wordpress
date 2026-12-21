#!/usr/bin/env bash
#
# Warns when the declared and bundled versions are behind the latest upstream releases.
#
set -euo pipefail

cd "$(dirname "$0")/.."

warn() {
  echo "::warning::$*"
}

header() {
  grep -m1 -oP "^\s*\*?\s*$1:\s*\K\S+" "$2"
}

normalize() {
  echo "$1" | sed -E 's/(\.0)+$//'
}

latest=$(curl -fsSL https://api.matomo.org/1.0/getLatestVersion)
bundled=$(grep -oP "const VERSION\s*=\s*'\K[^']+" app/core/Version.php)
[ "$latest" = "$bundled" ] \
  || warn "Bundled Matomo core ($bundled) is not the latest release ($latest)."

latest=$(curl -fsSL https://api.wordpress.org/core/version-check/1.7/ | jq -r '.offers[0].version')
tested=$(header 'Tested up to' readme.txt)
[ "$(normalize "$latest")" = "$(normalize "$tested")" ] \
  || warn "readme.txt Tested up to ($tested) is not the latest WordPress ($latest)."

latest=$(curl -fsSL https://api.wordpress.org/plugins/info/1.0/woocommerce.json | jq -r '.version')
tested=$(header 'WC tested up to' matomo.php)
[ "$(normalize "$latest")" = "$(normalize "$tested")" ] \
  || warn "matomo.php WC tested up to ($tested) is not the latest WooCommerce ($latest)."

pin=$(grep -oP '^WOOCOMMERCE_PLUGIN_VERSION=\K\S+' .env.default)
[ "$(printf '%s\n' "$tested" "$pin" | sort -V | head -1)" = "$tested" ] \
  || warn ".env.default WOOCOMMERCE_PLUGIN_VERSION ($pin) is older than matomo.php WC tested up to ($tested)."

last_updated=$(curl -fsSL https://api.wordpress.org/plugins/info/1.0/matomo.json | jq -r '.last_updated' | cut -c1-10)
[ "$(date -d "$last_updated" +%s)" -gt "$(date -d '6 months ago' +%s)" ] \
  || warn "The last release ($last_updated) is more than 6 months old. Make a release so the plugin does not look abandoned."

