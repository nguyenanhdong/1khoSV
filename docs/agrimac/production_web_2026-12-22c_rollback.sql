-- Hoàn tác production_web_2026-12-22c.sql (mất dữ liệu đã nhập vào các cột / bảng này). Chép lại mã nguồn cũ trước.
DROP TABLE IF EXISTS `article`, `not_found_log`, `url_redirect`, `product_price_log`, `product_compat`;
ALTER TABLE `employee` DROP COLUMN `password_changed_at`;
ALTER TABLE `dealer` DROP COLUMN `show_on_web`;
ALTER TABLE `product_review` DROP KEY `uq_review_warranty`, DROP COLUMN `is_approved`, DROP COLUMN `warranty_id`, DROP COLUMN `reviewer_name`;
ALTER TABLE `config` DROP COLUMN `meta_title`, DROP COLUMN `meta_description`;
ALTER TABLE `category` DROP COLUMN `noindex`;
ALTER TABLE `product` DROP KEY `ix_product_publish`, DROP COLUMN `publish_state`, DROP COLUMN `publish_at`, DROP COLUMN `product_type`, DROP COLUMN `og_image`, DROP COLUMN `canonical_url`, DROP COLUMN `noindex`,
  DROP COLUMN `focus_keyword`, DROP COLUMN `image_alts`, DROP COLUMN `videos`, DROP COLUMN `documents`, DROP COLUMN `related_codes`, DROP COLUMN `seo_approved`;
