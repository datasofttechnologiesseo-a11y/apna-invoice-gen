# Apna Invoice: compression and caching for nginx, ready to include.
#
# In the site's `server { ... }` block for apnainvoice.com (port 443) add:
#     include /var/www/html/apna-invoice/docs/nginx-speed.inc;
# (the folder is wherever the app is deployed), then:
#     sudo nginx -t && sudo systemctl reload nginx
#
# If `nginx -t` reports a duplicate location or directive, the site already has
# that block: remove one of the two. For HTTP/2, the same server block needs
# `listen 443 ssl http2;`.
#
# Check it worked (should print "content-encoding: gzip" and a max-age):
#     curl -sI -H "Accept-Encoding: gzip" https://apnainvoice.com/build/assets/<file>.css
#
# Why: without this, nginx on Ubuntu compresses HTML only, so every first visit
# downloads about 200 KB of CSS and JS that would be about 45 KB.

# Compression — text responses shrink ~85% (the ~213 KB home page → ~30 KB).
# gzip_proxied any: without it nginx skips compression for any request
# that arrived through a proxy/CDN (it carries a Via header).
# Images, woff/woff2 and PDFs are already compressed; leave them out.
gzip on;
gzip_vary on;
gzip_proxied any;
gzip_comp_level 6;
gzip_min_length 1024;
gzip_types
    text/plain text/css text/xml text/csv text/javascript
    application/javascript application/json application/ld+json
    application/manifest+json application/xml application/rss+xml
    application/xhtml+xml image/svg+xml image/x-icon font/ttf font/otf;
# If ngx_brotli is compiled in, prefer it:
# brotli on;
# brotli_types text/plain text/css text/javascript application/javascript application/json image/svg+xml;

# Static files never reach Laravel's SecurityHeaders middleware (HTML gets
# the full set from the app), so each static location below sends nosniff
# itself. It is not set at server level because the app already sends it
# on HTML, and nginx would append a duplicate to PHP responses.

# Vite emits content-hashed filenames under /build/assets — safe to cache
# forever. One Cache-Control header (expires + add_header would send two).
location /build/assets/ {
    add_header Cache-Control "public, max-age=31536000, immutable";
    add_header X-Content-Type-Options "nosniff" always;
    access_log off;
    try_files $uri =404;
}

# Brand assets + user uploads: a month is plenty (filenames are stable;
# uploaded logos get a new random name when replaced).
location ~* ^/(brand|storage)/.*\.(webp|avif|png|jpe?g|gif|svg|ico|woff2?)$ {
    add_header Cache-Control "public, max-age=2592000";
    add_header X-Content-Type-Options "nosniff" always;
    access_log off;
    try_files $uri =404;
}

# Stable names that must be re-checked on every visit, or a new service
# worker / web manifest sits unseen behind the browser cache.
location = /service-worker.js {
    add_header Cache-Control "no-cache";
    add_header X-Content-Type-Options "nosniff" always;
    try_files $uri =404;
}
location = /manifest.json {
    add_header Cache-Control "no-cache";
    add_header X-Content-Type-Options "nosniff" always;
    try_files $uri =404;
}
