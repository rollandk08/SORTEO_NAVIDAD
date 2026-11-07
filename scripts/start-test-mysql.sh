#!/usr/bin/env bash
set -euo pipefail
# Only for a disposable GitHub runner; never receives Wasmer credentials.
: "${RUNNER_TEMP:?}" "${GITHUB_ENV:?}"
[[ "${GITHUB_ACTIONS:-}" == "true" ]]
root=$(mktemp -d "$RUNNER_TEMP/santa-mysql84.XXXXXX")
version=8.4.13
archive="mysql-$version-linux-glibc2.28-x86_64-minimal.tar.xz"
curl --fail --location --retry 3 "https://cdn.mysql.com/Downloads/MySQL-8.4/$archive" -o "$root/mysql.tar.xz"
echo "5dfbb764f731df40ef9e4f5d69aed32bdac8ba1af20bd96b7d40a942d83d4ed2  $root/mysql.tar.xz" | sha256sum --check
mkdir "$root/server"
tar -xJf "$root/mysql.tar.xz" -C "$root/server" --strip-components=1
sudo apt-get update -qq
sudo apt-get install -y libaio1t64 libnuma1
# Oracle's generic binary requires the libaio.so.1 ABI on Ubuntu 24.04.
mkdir "$root/lib"
ln -s /usr/lib/x86_64-linux-gnu/libaio.so.1t64 "$root/lib/libaio.so.1"
export LD_LIBRARY_PATH="$root/lib${LD_LIBRARY_PATH:+:$LD_LIBRARY_PATH}"
openssl req -x509 -newkey rsa:2048 -nodes -keyout "$root/ca-key.pem" -out "$root/ca.pem" -days 2 -subj '/CN=Santa test CA' 2>/dev/null
openssl req -newkey rsa:2048 -nodes -keyout "$root/server-key.pem" -out "$root/server.csr" -subj '/CN=127.0.0.1' 2>/dev/null
printf 'subjectAltName=IP:127.0.0.1,DNS:localhost\nextendedKeyUsage=serverAuth\n' > "$root/server.ext"
openssl x509 -req -in "$root/server.csr" -CA "$root/ca.pem" -CAkey "$root/ca-key.pem" -CAcreateserial -out "$root/server-cert.pem" -days 2 -extfile "$root/server.ext" 2>/dev/null
"$root/server/bin/mysqld" --no-defaults --initialize-insecure --basedir="$root/server" --datadir="$root/data" > "$root/init.log" 2>&1
"$root/server/bin/mysqld" --no-defaults --basedir="$root/server" --datadir="$root/data" --port=33484 --bind-address=127.0.0.1 --mysqlx=OFF --skip-log-bin --socket="$root/mysql.sock" --pid-file="$root/mysql.pid" --require-secure-transport=ON --ssl-ca="$root/ca.pem" --ssl-cert="$root/server-cert.pem" --ssl-key="$root/server-key.pem" --log-error="$root/server.log" &
mysql=("$root/server/bin/mysql" --no-defaults --host=127.0.0.1 --port=33484 --user=root --ssl-mode=VERIFY_IDENTITY --ssl-ca="$root/ca.pem")
ready=false
for attempt in {1..60}; do
    if "${mysql[@]}" -e 'SELECT 1' >/dev/null 2>&1; then ready=true; break; fi
    sleep 1
done
if [[ "$ready" != true ]]; then cat "$root/server.log"; exit 1; fi
"${mysql[@]}" <<'SQL'
CREATE DATABASE santa_test_ci CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE santa_test_ci_migration CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'santa_test_ci'@'127.0.0.1' IDENTIFIED BY 'local-ci-only' REQUIRE SSL;
GRANT ALL ON santa_test_ci.* TO 'santa_test_ci'@'127.0.0.1';
GRANT ALL ON santa_test_ci_migration.* TO 'santa_test_ci'@'127.0.0.1';
ALTER USER 'root'@'localhost' IDENTIFIED BY 'ephemeral-ci-admin-only';
SQL
{
    echo 'DB_CONNECTION=mysql'
    echo 'DB_HOST=127.0.0.1'
    echo 'DB_PORT=33484'
    echo 'DB_NAME=santa_test_ci'
    echo 'DB_USERNAME=santa_test_ci'
    echo 'DB_PASSWORD=local-ci-only'
    echo 'DB_URL='
    echo 'MYSQL_REQUIRE_TLS=true'
    echo "MYSQL_ATTR_SSL_CA=$root/ca.pem"
} >> "$GITHUB_ENV"
