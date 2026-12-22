-- Hoàn tác production_web_2026-12-22b.sql (mất nhật ký và dữ liệu các cột này). Chạy sau khi đã chép lại mã cũ.
DROP TABLE `audit_log`, `login_attempt`;
ALTER TABLE `crm_lead` DROP COLUMN `source`, DROP COLUMN `province`, DROP COLUMN `source_url`;
ALTER TABLE `product` DROP COLUMN `price_contact`, DROP COLUMN `spec_table`, DROP COLUMN `faq`;
ALTER TABLE `category` DROP KEY `uq_category_slug`, DROP COLUMN `slug`;
ALTER TABLE `employee` DROP COLUMN `totp_secret`;
