-- Hoàn tác các cột của production_web_2026-12-22.sql (mất dữ liệu đã nhập ở các cột này — sao lưu trước khi chạy).
-- Chỉ chạy sau khi đã đưa mã nguồn về bản trước đó.
ALTER TABLE `product`
  MODIFY `status` tinyint(1) DEFAULT 1 COMMENT 'Trạng thái sản phẩm: 0: Không hoạt động (Inactive) / 1: Hoạt động (active)',
  DROP KEY `uq_product_slug`, DROP COLUMN `slug`, DROP COLUMN `meta_title`, DROP COLUMN `meta_description`, DROP COLUMN `brand`,
  DROP COLUMN `model`, DROP COLUMN `image_alt`, DROP COLUMN `published_at`, DROP COLUMN `content_updated_at`;
ALTER TABLE `category` DROP COLUMN `meta_title`, DROP COLUMN `meta_description`, DROP COLUMN `intro`, DROP COLUMN `updated_at`;
ALTER TABLE `banner` DROP COLUMN `link`, DROP COLUMN `alt`;
