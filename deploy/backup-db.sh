#!/usr/bin/env bash
# Бэкап MySQL: mysqldump | gzip в backups/, хранение 7 дней, копия в Yandex Object Storage.
# Запускается на сервере из /opt/websitegenerator: по cron и из deploy.yml перед миграциями.
# При любой ошибке завершается с ненулевым кодом, и деплой останавливается.
#
# cron (ежедневно в 03:15, от пользователя deploy):
#   15 3 * * * cd /opt/websitegenerator && ./backup-db.sh >> backups/backup.log 2>&1
#
# Для выгрузки в S3 в .env задаются S3_BUCKET, S3_ACCESS_KEY_ID, S3_SECRET_ACCESS_KEY
# (S3_ENDPOINT по умолчанию https://storage.yandexcloud.net). Без S3_BUCKET копия остаётся только на сервере.
# Срок хранения в бакете (30 дней) задаётся lifecycle-правилом самого бакета.
set -euo pipefail

cd "$(dirname "$0")"
COMPOSE=(docker compose -f docker-compose.prod.yml)
BACKUP_DIR="backups"
KEEP_DAYS=7

# Значения из .env читаем построчно, а не через source: в паролях бывают спецсимволы
env_value() {
    grep -E "^$1=" .env | tail -n 1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//' || true
}

mkdir -p "$BACKUP_DIR"
FILE="$BACKUP_DIR/db-$(date +%Y%m%d-%H%M%S).sql.gz"
DB_NAME="$(env_value DB_DATABASE)"
DB_NAME="${DB_NAME:-laravel}"

# Пароль берётся из окружения контейнера mysql и не попадает в список процессов хоста
"${COMPOSE[@]}" exec -T mysql sh -c \
    "MYSQL_PWD=\"\$MYSQL_ROOT_PASSWORD\" mysqldump -uroot --single-transaction --routines --no-tablespaces \"$DB_NAME\"" \
    | gzip > "$FILE.tmp"

# Пустой или обрезанный дамп — ошибка, а не бэкап
if [ "$(gzip -dc "$FILE.tmp" | grep -c 'CREATE TABLE')" -lt 1 ] || ! gzip -dc "$FILE.tmp" | tail -n 5 | grep -q 'Dump completed'; then
    rm -f "$FILE.tmp"
    echo "Дамп не снялся или неполный" >&2
    exit 1
fi
mv "$FILE.tmp" "$FILE"
echo "Дамп готов: $FILE ($(du -h "$FILE" | cut -f1))"

find "$BACKUP_DIR" -name 'db-*.sql.gz' -mtime +"$KEEP_DAYS" -delete

S3_BUCKET="$(env_value S3_BUCKET)"
if [ -n "$S3_BUCKET" ]; then
    S3_ENDPOINT="$(env_value S3_ENDPOINT)"
    docker run --rm \
        -e AWS_ACCESS_KEY_ID="$(env_value S3_ACCESS_KEY_ID)" \
        -e AWS_SECRET_ACCESS_KEY="$(env_value S3_SECRET_ACCESS_KEY)" \
        -e AWS_DEFAULT_REGION=ru-central1 \
        -v "$PWD/$BACKUP_DIR:/backups:ro" \
        amazon/aws-cli:2 s3 cp "/backups/$(basename "$FILE")" "s3://$S3_BUCKET/db/$(basename "$FILE")" \
        --endpoint-url "${S3_ENDPOINT:-https://storage.yandexcloud.net}"
    echo "Копия загружена в s3://$S3_BUCKET/db/"
fi
