#!/usr/bin/env bash
#
# Switches on compression and long caching of the built CSS and JS in nginx.
# Run once on the server:   sudo bash docs/nginx-speed.sh
# To undo it:               sudo bash docs/nginx-speed.sh remove
#
# It adds one file, /etc/nginx/conf.d/apna-speed.conf, for every site on this
# server. nginx checks the file before it is used: if nginx refuses it, the
# file is taken out again and nothing changes. Ubuntu's nginx already has
# "gzip on", which covers HTML only; this adds the other text types.
set -euo pipefail

CONF="${NGINX_SPEED_CONF:-/etc/nginx/conf.d/apna-speed.conf}"

if [ "${1:-}" = "remove" ]; then
    rm -f "$CONF"
    nginx -t && systemctl reload nginx
    echo "Removed $CONF."
    exit 0
fi

BEFORE=""
[ -f "$CONF" ] && BEFORE="$(cat "$CONF")"

cat > "$CONF" <<'CONF'
# Added by Apna Invoice (docs/nginx-speed.sh). Delete this file to undo it.
gzip_vary on;
gzip_proxied any;
gzip_comp_level 6;
gzip_min_length 1024;
gzip_types
    text/plain text/css text/xml text/csv text/javascript
    application/javascript application/json application/ld+json
    application/manifest+json application/xml application/rss+xml
    image/svg+xml image/x-icon font/ttf font/otf;

# File names under /build/assets change with their content: keep them a year.
map $uri $apna_expires {
    default             off;
    ~^/build/assets/    1y;
}
expires $apna_expires;
CONF

if ! nginx -t; then
    if [ -n "$BEFORE" ]; then printf '%s\n' "$BEFORE" > "$CONF"; else rm -f "$CONF"; fi
    echo "nginx did not accept it, so nothing was changed."
    echo "This usually means /etc/nginx/nginx.conf has its own gzip_types line: use docs/nginx-speed.inc instead."
    exit 1
fi
systemctl reload nginx
echo "Done. Check with:"
echo "  curl -sI -H 'Accept-Encoding: gzip' https://apnainvoice.com/build/assets/<file>.css | grep -i 'content-encoding\|cache-control'"
