#!/usr/bin/env bash
# Ежемесячная проверка бэкапа: восстанавливает последний дамп во временный контейнер MySQL
# и проверяет, что в нём есть таблицы. Боевую базу не трогает.
# Запуск: ./restore-test.sh [backups/db-XXXX.sql.gz]
set -euo pipefail

cd "$(dirname "$0")"
FILE="${1:-$(ls -1t backups/db-*.sql.gz | head -n 1)}"
NAME="restore-test-$$"

trap 'docker rm -f "$NAME" >/dev/null 2>&1 || true' EXIT

docker run -d --name "$NAME" -e MYSQL_ROOT_PASSWORD=restore -e MYSQL_DATABASE=restore mysql:8.0 >/dev/null
for _ in $(seq 1 60); do
    docker exec "$NAME" mysqladmin ping -h 127.0.0.1 -uroot -prestore --silent >/dev/null 2>&1 && break
    sleep 2
done

gzip -dc "$FILE" | docker exec -i "$NAME" mysql -uroot -prestore restore
TABLES="$(docker exec "$NAME" mysql -uroot -prestore -N -e 'SHOW TABLES' restore | wc -l)"

if [ "$TABLES" -lt 1 ]; then
    echo "Восстановление из $FILE не дало таблиц" >&2
    exit 1
fi
echo "OK: $FILE восстановлен, таблиц: $TABLES"
