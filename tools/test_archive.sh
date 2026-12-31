#!/bin/sh
# New installation from a release archive: an update hides the files missing from an archive, the old ones stay in place.
#
# Usage: tools/test_archive.sh <archive.zip|archive.tgz>
#
#   PHP    PHP command; php by default
#   PORT   port of the local server; 1081 by default

set -eu

[ $# -eq 1 ] && [ -r "$1" ] || { echo "Usage: $0 <archive.zip|archive.tgz>" >&2; exit 1; }

PHP=${PHP:-php}
PORT=${PORT:-1081}
BASE_URL="http://127.0.0.1:$PORT"
WORK_DIR=$(mktemp -d)
SERVER_PID=

clean_up() {
    [ -z "$SERVER_PID" ] || kill "$SERVER_PID" 2>/dev/null || true
    rm -rf "$WORK_DIR"
}
trap clean_up EXIT

fail() {
    echo "ARCHIVE: $1" >&2
    cat "$WORK_DIR/server.log" "$WORK_DIR"/phyxo/var/log/*.log 2>/dev/null | tail -n 30 >&2
    exit 1
}

check_page_and_its_assets() {
    page="$WORK_DIR/page.html"
    status=$(curl -sL -o "$page" -w '%{http_code}' "$BASE_URL$1")
    [ "$status" = 200 ] || fail "$2: HTTP $status"

    assets=$(grep -oE '(href|src)="[^"]+\.(css|js)(\?[^"]*)?"' "$page" | sed -e 's/^[a-z]*="//' -e 's/"$//' | sort -u)
    echo "$assets" | grep -q '\.css' || fail "$2: no style sheet"

    for asset in $assets; do
        case "$asset" in
            "$BASE_URL"/*) url=$asset ;;
            http*|//*) continue ;;
            /*) url="$BASE_URL$asset" ;;
            *) url="$BASE_URL/$asset" ;;
        esac
        status=$(curl -s -o /dev/null -w '%{http_code}' "$url")
        [ "$status" = 200 ] || fail "$2: HTTP $status for $asset"
    done
    echo "$2: OK ($(echo "$assets" | wc -l) assets)"
}

case "$1" in
    *.zip) unzip -q "$1" -d "$WORK_DIR" ;;
    *) tar xzf "$1" -C "$WORK_DIR" ;;
esac

# the environment of the caller must not replace the .env of the archive
unset APP_ENV APP_DEBUG DATABASE_URL

cd "$WORK_DIR/phyxo"
mkdir -p db

# without a router, PHP answers 404 to the routes below an existing directory, such as /admin/install
cat > "$WORK_DIR/router.php" <<'EOF'
<?php
if (is_file($_SERVER['DOCUMENT_ROOT'] . rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)))) {
    return false;
}
$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $_SERVER['DOCUMENT_ROOT'] . '/index.php';
require $_SERVER['SCRIPT_FILENAME'];
EOF

"$PHP" -S "127.0.0.1:$PORT" -t public "$WORK_DIR/router.php" >"$WORK_DIR/server.log" 2>&1 &
SERVER_PID=$!
sleep 2
kill -0 "$SERVER_PID" 2>/dev/null || fail "port $PORT is not available"

check_page_and_its_assets / 'Web installer'

DATABASE_URL="sqlite:///$WORK_DIR/phyxo/db/phyxo.db" "$PHP" bin/console phyxo:install --no-interaction
"$PHP" bin/console phyxo:user:create --username guest --password '' --mail_address '' --status guest --no-interaction

check_page_and_its_assets / 'Home page'
