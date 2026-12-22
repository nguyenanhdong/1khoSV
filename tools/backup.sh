#!/bin/bash
# Sao lưu cơ sở dữ liệu + ảnh. Chạy hằng ngày bằng cron trên máy chủ (xem docs/dot-3/README.md, mục B10).
#   DB_NAME=ten_db MYSQL_CNF=~/.my.cnf UPLOADS=/duong/dan/backend/web/uploads DEST=~/backup_1kho ./tools/backup.sh
#   OFFSITE='rclone copy {} remote:1kho'  lệnh chép ra ngoài máy chủ, {} là file vừa tạo (không bắt buộc nhưng nên có)
# Mật khẩu DB để trong MYSQL_CNF (chmod 600), không ghi vào lệnh hay mã nguồn. DEST phải nằm ngoài thư mục web.
set -euo pipefail
umask 077
: "${DB_NAME:?thiếu DB_NAME}" "${UPLOADS:?thiếu UPLOADS}" "${DEST:?thiếu DEST}"
CNF=${MYSQL_CNF:-$HOME/.my.cnf}; KEEP=${KEEP_DAYS:-14}; DUMP=${MYSQLDUMP:-mysqldump}
case "$(cd "$(dirname "$DEST")" && pwd)/" in */public_html/*|*/web/*) echo "DEST nằm trong thư mục web, dừng lại" >&2; exit 1;; esac
mkdir -p "$DEST"; T=$(date +%Y%m%d_%H%M%S)
"$DUMP" --defaults-extra-file="$CNF" --single-transaction --routines --triggers --default-character-set=utf8mb4 "$DB_NAME" | gzip > "$DEST/db_$T.sql.gz.part"
gzip -t "$DEST/db_$T.sql.gz.part"
gunzip -c "$DEST/db_$T.sql.gz.part" | tail -1 | grep -q 'Dump completed' || { echo "File dump bị cụt" >&2; exit 1; }
mv "$DEST/db_$T.sql.gz.part" "$DEST/db_$T.sql.gz"
tar -czf "$DEST/uploads_$T.tar.gz" -C "$(dirname "$UPLOADS")" "$(basename "$UPLOADS")"
if [ -n "${OFFSITE:-}" ]; then for f in "$DEST/db_$T.sql.gz" "$DEST/uploads_$T.tar.gz"; do bash -c "${OFFSITE//\{\}/\"\$1\"}" _ "$f"; done; fi
find "$DEST" -maxdepth 1 -type f \( -name 'db_*.sql.gz' -o -name 'uploads_*.tar.gz' \) -mtime +"$KEEP" -delete
echo "OK $DEST/db_$T.sql.gz $(du -h "$DEST/db_$T.sql.gz" | cut -f1), uploads_$T.tar.gz $(du -h "$DEST/uploads_$T.tar.gz" | cut -f1)"
