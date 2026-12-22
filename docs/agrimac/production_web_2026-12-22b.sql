-- Đợt 2: chạy SAU production_web_2026-12-22.sql, trước khi chép mã nguồn. Sao lưu DB trước.
ALTER TABLE `category`
  ADD COLUMN `slug` varchar(80) NULL COMMENT 'Alias, khoá sau khi tạo',
  ADD UNIQUE KEY `uq_category_slug` (`slug`);
ALTER TABLE `product`
  ADD COLUMN `price_contact` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1: web hiện "Liên hệ" thay cho giá, không cho đặt hàng',
  ADD COLUMN `spec_table` text NULL COMMENT 'Bảng thông số, mỗi dòng: Tên | Giá trị',
  ADD COLUMN `faq` text NULL COMMENT 'Hỏi đáp, mỗi dòng: Câu hỏi | Trả lời';
ALTER TABLE `crm_lead`
  ADD COLUMN `source` varchar(20) NOT NULL DEFAULT 'cms' COMMENT 'cms / web',
  ADD COLUMN `province` varchar(100) NULL,
  ADD COLUMN `source_url` varchar(500) NULL COMMENT 'Trang gửi yêu cầu + UTM';
CREATE TABLE `audit_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL COMMENT '0 = khách / hệ thống',
  `username` varchar(60) NOT NULL DEFAULT '',
  `action` varchar(60) NOT NULL,
  `target` varchar(120) NOT NULL DEFAULT '',
  `changes` mediumtext NULL COMMENT 'JSON [{bảng, id, trước, sau}]',
  `ip` varchar(45) NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`), KEY `ix_audit_time` (`created_at`), KEY `ix_audit_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_vietnamese_ci COMMENT='Nhật ký thao tác CMS, chỉ thêm';
CREATE TABLE `login_attempt` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(100) NOT NULL,
  `ip` varchar(45) NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`), KEY `ix_attempt` (`username`, `created_at`), KEY `ix_attempt_ip` (`ip`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_vietnamese_ci COMMENT='Đăng nhập CMS sai';
ALTER TABLE `employee` ADD COLUMN `totp_secret` varchar(40) NULL COMMENT 'Khoá xác thực hai lớp, NULL = chưa bật';
