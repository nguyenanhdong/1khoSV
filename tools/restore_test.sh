#!/bin/bash
# Khôi phục bản sao lưu vào một DB MỚI để thử; không đụng DB đang chạy.  ./tools/restore_test.sh db_xxx.sql.gz ten_db_moi
set -euo pipefail
F=$1; NEW=$2; CNF=${MYSQL_CNF:-$HOME/.my.cnf}; M="${MYSQL:-mysql} --defaults-extra-file=$CNF"
if [ -n "$($M -N -e "show databases like '$NEW'")" ]; then echo "DB $NEW đã tồn tại, dừng lại để không ghi đè" >&2; exit 1; fi
$M -e "create database \`$NEW\` character set utf8mb4 collate utf8mb4_vietnamese_ci"
gunzip -c "$F" | $M "$NEW"
echo "Đã khôi phục vào $NEW: $($M -N -e "select count(*) from information_schema.tables where table_schema='$NEW'") bảng"
for t in product category dealer dealer_order employee config; do echo "$t: $($M -N "$NEW" -e "select count(*) from \`$t\`") dòng"; done
