#!/usr/bin/env bash
# Installs the game into a throwaway MariaDB, builds the wiki pages from that fresh install and stops the database
# again (docs/WIKI-GENERATOR.md). The pages then match what players see on a new game, with none of a host's edits.
#
#   scripts/wiki/fresh-build.sh [--port 3340] [--out DIR]
#
# It needs php, mariadbd and mariadb-install-db on the PATH (WSL's Ubuntu has them). The database lives in a temporary
# folder, listens on 127.0.0.1 only, and is stopped by its own process id on exit, whatever happens.
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
port="${WIKI_DB_PORT:-3340}"
out="$root/wiki-build"
while [ $# -gt 0 ]; do
    case "$1" in
        --port) port="$2"; shift 2 ;;
        --out) out="$2"; shift 2 ;;
        *) echo "Usage: scripts/wiki/fresh-build.sh [--port 3340] [--out DIR]" >&2; exit 2 ;;
    esac
done

work="$(mktemp -d /tmp/logd-wiki-XXXXXX)"
chmod 755 "$work"
pidfile="$work/db.pid"
dbpid=""

stop_database() {
    if [ -z "$dbpid" ] && [ -s "$pidfile" ]; then
        dbpid="$(cat "$pidfile")"
    fi
    if [ -n "$dbpid" ] && kill -0 "$dbpid" 2>/dev/null; then
        kill "$dbpid"
        for _ in $(seq 1 50); do
            kill -0 "$dbpid" 2>/dev/null || break
            sleep 0.2
        done
    fi
    rm -rf "$work"
}
trap stop_database EXIT

if [ "$(id -u)" = "0" ]; then
    owner="mysql"
else
    owner="$(id -un)"
fi
chown "$owner" "$work" 2>/dev/null || true
mkdir "$work/data"
chown -R "$owner" "$work/data" 2>/dev/null || true
mariadb-install-db --no-defaults --user="$owner" --datadir="$work/data" --auth-root-authentication-method=normal >"$work/init.log" 2>&1 \
    || { cat "$work/init.log" >&2; exit 1; }
mariadbd --no-defaults --user="$owner" --datadir="$work/data" --port="$port" --bind-address=127.0.0.1 \
    --socket="$work/db.sock" --pid-file="$pidfile" >"$work/db.log" 2>&1 &
dbpid=$!

for _ in $(seq 1 100); do
    mariadb --no-defaults -uroot -S "$work/db.sock" -e 'SELECT 1' >/dev/null 2>&1 && break
    kill -0 "$dbpid" 2>/dev/null || { cat "$work/db.log" >&2; echo "The scratch database did not start (is port $port in use?)." >&2; exit 1; }
    sleep 0.3
done
password="$(head -c 18 /dev/urandom | base64 | tr -dc 'A-Za-z0-9')"
mariadb --no-defaults -uroot -S "$work/db.sock" -e \
    "CREATE DATABASE wiki_scratch; CREATE USER 'wiki'@'127.0.0.1' IDENTIFIED BY '$password'; GRANT ALL ON wiki_scratch.* TO 'wiki'@'127.0.0.1';"

export DB_HOST="127.0.0.1:$port" DB_USER=wiki DB_PASS="$password" DB_NAME=wiki_scratch DB_PREFIX=
export RESURRECTION_ADMIN_LOGIN=WikiScratch RESURRECTION_ADMIN_PASSWORD="$password-scratch"
php "$root/scripts/install.php" --write-config --modules=recommended "$work/dbconnect.php" >/dev/null
php "$root/scripts/wiki/build.php" --config "$work/dbconnect.php" --out "$out"
