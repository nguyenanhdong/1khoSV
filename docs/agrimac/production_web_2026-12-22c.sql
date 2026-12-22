-- Đợt 2 (phần còn lại) và đợt 3: chạy SAU production_web_2026-12-22b.sql, trước khi chép mã nguồn. Chỉ thêm cột / bảng, code cũ vẫn chạy.
ALTER TABLE `product`
  ADD COLUMN `publish_state` varchar(12) NOT NULL DEFAULT 'draft' COMMENT 'draft / pending / scheduled / published / hidden; status = 1 khi published',
  ADD COLUMN `publish_at` datetime NULL COMMENT 'Giờ hẹn đăng (scheduled)',
  ADD COLUMN `product_type` varchar(12) NULL COMMENT 'machine / part / oil',
  ADD COLUMN `og_image` varchar(255) NULL COMMENT 'Ảnh chia sẻ 1200x630; trống = ảnh đầu tiên',
  ADD COLUMN `canonical_url` varchar(500) NULL COMMENT 'Trống = URL chính của sản phẩm',
  ADD COLUMN `noindex` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `focus_keyword` varchar(120) NULL COMMENT 'Nội bộ, để cảnh báo SEO',
  ADD COLUMN `image_alts` text NULL COMMENT 'Alt ảnh thứ 2 trở đi, mỗi dòng một ảnh',
  ADD COLUMN `videos` text NULL COMMENT 'Mỗi dòng: Tiêu đề | Link YouTube / MP4',
  ADD COLUMN `documents` text NULL COMMENT 'Mỗi dòng: Tiêu đề | Link PDF',
  ADD COLUMN `related_codes` varchar(255) NULL COMMENT 'Mã sản phẩm liên quan, cách nhau dấu phẩy; trống = tự gợi ý',
  ADD COLUMN `seo_approved` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Người duyệt đánh dấu; chỉ sản phẩm đã duyệt mới vào sitemap',
  ADD KEY `ix_product_publish` (`publish_state`, `publish_at`);
UPDATE `product` SET `publish_state` = IF(`status` = 1, 'published', IF(`published_at` IS NULL, 'draft', 'hidden')), `seo_approved` = IF(`status` = 1, 1, 0);
CREATE TABLE `product_compat` (
  `product_id` int(11) NOT NULL COMMENT 'Phụ tùng / dầu mỡ',
  `model` varchar(60) NOT NULL,
  `model_slug` varchar(80) NOT NULL,
  PRIMARY KEY (`product_id`, `model_slug`), KEY `ix_compat_model` (`model_slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_vietnamese_ci COMMENT='Phụ tùng dùng cho model máy nào';
CREATE TABLE `product_price_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `product_id` int(11) NOT NULL,
  `field` varchar(20) NOT NULL COMMENT 'price / price_dealer / cost_price',
  `old_value` bigint(20) NOT NULL DEFAULT 0,
  `new_value` bigint(20) NOT NULL DEFAULT 0,
  `created_by` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`), KEY `ix_price_log` (`product_id`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_vietnamese_ci COMMENT='Lịch sử đổi giá';
ALTER TABLE `category` ADD COLUMN `noindex` tinyint(1) NOT NULL DEFAULT 0;
ALTER TABLE `config`
  ADD COLUMN `meta_title` varchar(120) NULL COMMENT 'Tiêu đề SEO của trang nội dung',
  ADD COLUMN `meta_description` varchar(320) NULL;
CREATE TABLE `url_redirect` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `from_path` varchar(190) NOT NULL COMMENT 'Đường dẫn cũ, bắt đầu bằng /, không gồm tên miền',
  `to_url` varchar(500) NOT NULL,
  `hits` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`), UNIQUE KEY `uq_redirect` (`from_path`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin COMMENT='Chuyển hướng 301';
CREATE TABLE `not_found_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `path` varchar(190) NOT NULL,
  `hits` int(11) NOT NULL DEFAULT 1,
  `referer` varchar(300) NULL,
  `last_at` datetime NOT NULL,
  PRIMARY KEY (`id`), UNIQUE KEY `uq_not_found` (`path`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin COMMENT='Đường dẫn 404 trên web';
ALTER TABLE `product_review`
  ADD COLUMN `is_approved` tinyint(1) NOT NULL DEFAULT 0 COMMENT '0 chờ duyệt / 1 hiện trên web / 2 từ chối',
  ADD COLUMN `warranty_id` int(11) NULL COMMENT 'Đánh giá theo serial (không cần đơn trên web)',
  ADD COLUMN `reviewer_name` varchar(100) NULL,
  ADD UNIQUE KEY `uq_review_warranty` (`warranty_id`);
UPDATE `product_review` SET `is_approved` = 1;
ALTER TABLE `dealer` ADD COLUMN `show_on_web` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Đại lý đồng ý hiện tên, địa chỉ, số điện thoại trên web';
ALTER TABLE `employee` ADD COLUMN `password_changed_at` datetime NULL;
UPDATE `employee` SET `password_changed_at` = NOW();
CREATE TABLE `article` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `slug` varchar(80) NOT NULL,
  `title` varchar(200) NOT NULL,
  `summary` varchar(500) NULL,
  `content` mediumtext NULL,
  `image` varchar(255) NULL,
  `meta_title` varchar(120) NULL,
  `meta_description` varchar(320) NULL,
  `status` tinyint(1) NOT NULL DEFAULT 0 COMMENT '0 nháp / 1 đăng',
  `published_at` datetime NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`), UNIQUE KEY `uq_article_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_vietnamese_ci COMMENT='Bài hướng dẫn trên web';
