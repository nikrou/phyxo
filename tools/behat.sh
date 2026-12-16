#!/bin/sh
# Behat on a test database emptied and created again by the migrations.
#
# Usage: tools/behat.sh mysql|pgsql|sqlite [<behat arguments>...]
#   tools/behat.sh sqlite
#   tools/behat.sh pgsql features/album.feature
#
# The databases are read in .env.test.local (ignored by git, so that no credentials are committed):
#   BEHAT_MYSQL_URL    MySQL database; DATABASE_URL when it is not defined and DATABASE_URL is a MySQL one
#   BEHAT_PGSQL_URL    PostgreSQL database; DATABASE_URL when it is not defined and DATABASE_URL is a PostgreSQL one
#   BEHAT_SQLITE_URL   SQLite database; db/phyxo_test.db by default
#   DATABASE_PREFIX    prefix of the tables; phyxo_ by default
# The name of the database must contain "test": all its tables are dropped.

cd "$(dirname "$0")/.." || exit 1

ENV_FILE=.env.test.local

usage() {
    echo "Usage: $0 mysql|pgsql|sqlite [<behat arguments>...]" >&2
    exit 1
}

# value of a variable of $ENV_FILE, without its quotes: the file is read, never executed
env_value() {
    [ -r "$ENV_FILE" ] || return 0
    sed -n "s/^$1=//p" "$ENV_FILE" | tail -n 1 | sed -e "s/^['\"]//" -e "s/['\"]\$//"
}

[ $# -ge 1 ] || usage
PLATFORM=$1
shift

case "$PLATFORM" in
    mysql) SCHEMES='mysql mariadb' ;;
    pgsql) SCHEMES='pgsql postgres postgresql' ;;
    sqlite) SCHEMES='sqlite' ;;
    *) usage ;;
esac

URL=$(env_value "BEHAT_$(echo "$PLATFORM" | tr '[:lower:]' '[:upper:]')_URL")
if [ -z "$URL" ]; then
    DEFAULT_URL=$(env_value DATABASE_URL)
    for scheme in $SCHEMES; do
        case "$DEFAULT_URL" in
            "$scheme:"*) URL=$DEFAULT_URL ;;
        esac
    done
fi

if [ -z "$URL" ] && [ "$PLATFORM" = sqlite ]; then
    URL="sqlite:///$(pwd)/db/phyxo_test.db"
fi

if [ -z "$URL" ]; then
    echo "No $PLATFORM database: define BEHAT_$(echo "$PLATFORM" | tr '[:lower:]' '[:upper:]')_URL in $ENV_FILE" >&2
    exit 1
fi

PREFIX=$(env_value DATABASE_PREFIX)
PREFIX=${PREFIX:-phyxo_}

php ./tools/prepare_test_database.php "$URL" "$PREFIX" || exit 1

if ! DATABASE_URL="$URL" ./bin/behat --stop-on-failure -c behat.dist.php --suite=web -vvv "$@"; then
    echo "BEHAT ($PLATFORM) Fix the error before push."
    exit 1
fi
