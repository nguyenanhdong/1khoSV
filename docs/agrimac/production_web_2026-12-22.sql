-- Đợt 1 (P0) cải thiện CMS + web: trường SEO/hiển thị web, liên kết banner, chuẩn hoá utf8mb4.
-- Chạy SAU production_departments_2026-12-07.sql. BẮT BUỘC sao lưu DB trước khi chạy.
-- Hoàn tác phần thêm cột: production_web_2026-12-22_rollback.sql (phần utf8mb4 không cần hoàn tác; nếu cần thì khôi phục từ bản sao lưu).
-- Sau khi chạy: php yii web-release/slugs --apply

-- product.status chính là cờ "Hiển thị trên web" (web/app đã lọc status = 1 ở mọi nơi). Sản phẩm mới mặc định Tắt.
ALTER TABLE `product`
  MODIFY `status` tinyint(1) DEFAULT 0 COMMENT 'Hiển thị trên web/app: 0: Tắt / 1: Bật',
  ADD COLUMN `slug` varchar(80) NULL COMMENT 'Alias: không dấu, tối đa 75 ký tự, khoá sau khi đã đăng (published_at)',
  ADD COLUMN `meta_title` varchar(120) NULL COMMENT 'Tiêu đề SEO; trống = tự sinh',
  ADD COLUMN `meta_description` varchar(320) NULL COMMENT 'Mô tả SEO; trống = lấy từ mô tả',
  ADD COLUMN `brand` varchar(60) NULL COMMENT 'Thương hiệu',
  ADD COLUMN `model` varchar(60) NULL COMMENT 'Model',
  ADD COLUMN `image_alt` varchar(255) NULL COMMENT 'Alt của ảnh chính',
  ADD COLUMN `published_at` datetime NULL COMMENT 'Lần đầu bật hiển thị web (khoá alias)',
  ADD COLUMN `content_updated_at` datetime NULL COMMENT 'Ngày sửa nội dung (lastmod sitemap)',
  ADD UNIQUE KEY `uq_product_slug` (`slug`);
UPDATE `product` SET `content_updated_at` = `create_at`, `published_at` = IF(`status` = 1, `create_at`, NULL);

ALTER TABLE `category`
  ADD COLUMN `meta_title` varchar(120) NULL COMMENT 'Tiêu đề SEO; trống = tự sinh',
  ADD COLUMN `meta_description` varchar(320) NULL COMMENT 'Mô tả SEO; trống = tự sinh',
  ADD COLUMN `intro` text NULL COMMENT 'Đoạn mô tả đầu trang danh mục (80-150 chữ)',
  ADD COLUMN `updated_at` datetime NULL COMMENT 'Ngày sửa (lastmod sitemap)';

ALTER TABLE `banner`
  ADD COLUMN `link` varchar(500) NULL COMMENT 'Liên kết khi bấm banner; trống = theo chuyên mục',
  ADD COLUMN `alt` varchar(255) NULL COMMENT 'Mô tả ảnh (alt); trống = tên banner';

-- Chuẩn hoá bảng mã về utf8mb4
SET FOREIGN_KEY_CHECKS = 0;
ALTER TABLE `advertisement` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_vietnamese_ci;
ALTER TABLE `advertisement_category` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_vietnamese_ci;
ALTER TABLE `agent` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_vietnamese_ci;
ALTER TABLE `agent_bank` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_vietnamese_ci;
ALTER TABLE `auth_assignment` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_vietnamese_ci;
ALTER TABLE `auth_item` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_vietnamese_ci;
ALTER TABLE `auth_item_child` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_vietnamese_ci;
ALTER TABLE `bank` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_vietnamese_ci;
ALTER TABLE `category` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_vietnamese_ci;
ALTER TABLE `config` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_vietnamese_ci;
ALTER TABLE `district` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_vietnamese_ci;
ALTER TABLE `employee` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_vietnamese_ci;
ALTER TABLE `history_agent_account_balance` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_vietnamese_ci;
ALTER TABLE `history_wallet_point` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_vietnamese_ci;
ALTER TABLE `log_view` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_vietnamese_ci;
ALTER TABLE `order` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_vietnamese_ci;
ALTER TABLE `order_product` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_vietnamese_ci;
ALTER TABLE `order_refund` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_vietnamese_ci;
ALTER TABLE `product_review` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_vietnamese_ci;
ALTER TABLE `product_sale` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_vietnamese_ci;
ALTER TABLE `product_sold_together` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_vietnamese_ci;
ALTER TABLE `province` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_vietnamese_ci;
ALTER TABLE `queue` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_vietnamese_ci;
ALTER TABLE `user_favourite_advertisement` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_vietnamese_ci;
ALTER TABLE `user_favourite_product` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_vietnamese_ci;
ALTER TABLE `user_follow_agent` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_vietnamese_ci;
ALTER TABLE `user_use_voucher` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_vietnamese_ci;
ALTER TABLE `user_view_product` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_vietnamese_ci;
ALTER TABLE `voucher` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_vietnamese_ci;
SET FOREIGN_KEY_CHECKS = 1;
