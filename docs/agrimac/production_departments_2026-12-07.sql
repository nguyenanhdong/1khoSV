-- 1Kho CMS – 07/12/2026: gom về 3 bộ phận (Kinh doanh / Kho vận / Lắp ráp) + công nợ nhà cung cấp
-- + phiếu trả hàng NCC nhiều dòng.
-- Chạy SAU production_payment_2026-11-05.sql. DB MariaDB >= 10.3. Chạy lại nhiều lần không lỗi.

SET NAMES utf8mb4;

-- =====================================================================
-- 1. Vai trò: Kế toán công nợ (kt_congno) gộp vào Kinh doanh (sale);
--    Nhân viên giao hàng (delivery) đổi tên thành Kho vận (giữ mã delivery cho hoa hồng / dữ liệu cũ).
-- =====================================================================

-- Người đã có vai trò sale thì chỉ xoá kt_congno; còn lại chuyển kt_congno → sale
DELETE a FROM `auth_assignment` a
JOIN `auth_assignment` s ON s.user_id = a.user_id AND s.item_name = 'sale'
WHERE a.item_name = 'kt_congno';
UPDATE `auth_assignment` SET `item_name` = 'sale' WHERE `item_name` = 'kt_congno';

UPDATE `auth_item` SET `description` = 'Kinh doanh' WHERE `name` = 'sale';
UPDATE `auth_item` SET `description` = 'Kho vận' WHERE `name` = 'delivery';
UPDATE `auth_item` SET `description` = 'Lắp ráp' WHERE `name` = 'assembly';
DELETE FROM `auth_item_child` WHERE `parent` = 'kt_congno' OR `child` = 'kt_congno';
DELETE FROM `auth_item` WHERE `name` = 'kt_congno';

-- =====================================================================
-- 2. Công nợ nhà cung cấp (mình nợ NCC = phải trả)
--    Nhập hàng có NCC → tăng nợ; phiếu chi trả NCC → giảm nợ; trả hàng NCC (chọn trừ nợ) → giảm nợ;
--    điều chỉnh (số dư đầu kỳ, chiết khấu...) → tăng / giảm.
-- =====================================================================

ALTER TABLE `supplier`
    ADD COLUMN IF NOT EXISTS `current_debt` BIGINT NOT NULL DEFAULT 0 COMMENT 'Đang nợ NCC (phải trả), đồng bộ theo supplier_ledger' AFTER `tax_code`;

CREATE TABLE IF NOT EXISTS `supplier_ledger` (
    `id`            INT          NOT NULL AUTO_INCREMENT COMMENT 'Khoá chính',
    `supplier_id`   INT          NOT NULL COMMENT 'Nhà cung cấp (supplier.id)',
    `type`          ENUM('import','payment','payment_void','return','adjust') NOT NULL
                    COMMENT 'import = nhập hàng (tăng nợ), payment = trả tiền NCC (giảm), payment_void = huỷ phiếu chi (tăng), return = trả hàng trừ nợ (giảm), adjust = điều chỉnh',
    `amount`        BIGINT       NOT NULL COMMENT 'Số tiền có dấu: dương = tăng nợ, âm = giảm nợ',
    `balance_after` BIGINT       NOT NULL DEFAULT 0 COMMENT 'Số nợ NCC sau giao dịch',
    `voucher_id`    INT          NULL COMMENT 'Phiếu nhập kho (stock_voucher.id)',
    `return_id`     INT          NULL COMMENT 'Phiếu trả hàng (supplier_return.id)',
    `payment_id`    INT          NULL COMMENT 'Phiếu chi (supplier_payment.id)',
    `note`          VARCHAR(300) NULL COMMENT 'Diễn giải',
    `created_by`    INT          NOT NULL COMMENT 'Người ghi sổ (employee.id)',
    `created_at`    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm phát sinh',
    PRIMARY KEY (`id`),
    KEY `idx_sl_supplier` (`supplier_id`, `created_at`),
    KEY `idx_sl_voucher` (`voucher_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_vietnamese_ci COMMENT='1Kho – Sổ công nợ nhà cung cấp';

CREATE TABLE IF NOT EXISTS `supplier_payment` (
    `id`          INT          NOT NULL AUTO_INCREMENT COMMENT 'Khoá chính',
    `code`        VARCHAR(20)  NOT NULL COMMENT 'Mã phiếu chi: PC + năm + số (VD PC20260001)',
    `supplier_id` INT          NOT NULL COMMENT 'Nhà cung cấp (supplier.id)',
    `voucher_id`  INT          NULL COMMENT 'Trả ngay cho phiếu nhập (stock_voucher.id), NULL = trả chung',
    `amount`      BIGINT       NOT NULL COMMENT 'Số tiền trả',
    `method`      VARCHAR(30)  NOT NULL COMMENT 'Tiền mặt / Chuyển khoản',
    `paid_at`     DATE         NOT NULL COMMENT 'Ngày trả',
    `note`        VARCHAR(300) NULL COMMENT 'Ghi chú (số UNC...)',
    `created_by`  INT          NOT NULL COMMENT 'Người lập (employee.id)',
    `created_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `voided_at`   DATETIME     NULL COMMENT 'Thời điểm huỷ (NULL = còn hiệu lực)',
    `voided_by`   INT          NULL COMMENT 'Người huỷ',
    `void_reason` VARCHAR(300) NULL COMMENT 'Lý do huỷ',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_sp_code` (`code`),
    KEY `idx_sp_supplier` (`supplier_id`, `paid_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_vietnamese_ci COMMENT='1Kho – Phiếu chi trả nhà cung cấp';

-- Phiếu nhập cũ có NCC: không tự ghi nợ (chưa biết đã trả hay chưa). Nhập số dư đầu kỳ bằng nút
-- "Điều chỉnh công nợ" ở trang Nhà cung cấp.

-- =====================================================================
-- 3. Phiếu trả hàng NCC nhiều dòng
-- =====================================================================

CREATE TABLE IF NOT EXISTS `supplier_return_item` (
    `id`         INT    NOT NULL AUTO_INCREMENT COMMENT 'Khoá chính',
    `return_id`  INT    NOT NULL COMMENT 'Phiếu trả (supplier_return.id)',
    `item_type`  ENUM('product','part') NOT NULL COMMENT 'product = máy, part = linh kiện',
    `item_id`    INT    NOT NULL COMMENT 'product.id hoặc part.id',
    `qty`        INT    NOT NULL COMMENT 'Số lượng trả',
    `unit_price` BIGINT NOT NULL DEFAULT 0 COMMENT 'Giá trị / đơn vị (mặc định giá vốn lúc tạo phiếu) — dùng để trừ công nợ NCC',
    PRIMARY KEY (`id`),
    KEY `idx_sri_return` (`return_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_vietnamese_ci COMMENT='1Kho – Dòng hàng của phiếu trả NCC';

ALTER TABLE `supplier_return`
    MODIFY COLUMN `item_type` ENUM('product','part') NULL COMMENT '(cũ, phiếu 1 dòng) — dòng hàng nằm ở supplier_return_item',
    MODIFY COLUMN `item_id`   INT NULL COMMENT '(cũ, phiếu 1 dòng)',
    MODIFY COLUMN `qty`       INT NULL COMMENT '(cũ, phiếu 1 dòng)',
    ADD COLUMN IF NOT EXISTS `total_amount` BIGINT NOT NULL DEFAULT 0 COMMENT 'Tổng giá trị hàng trả' AFTER `reason`,
    ADD COLUMN IF NOT EXISTS `deduct_debt`  TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = trừ vào công nợ NCC khi NCC đã nhận hàng' AFTER `total_amount`;

-- Chuyển phiếu trả cũ (1 dòng) sang bảng dòng, giá trị theo giá vốn hiện tại
INSERT INTO `supplier_return_item` (`return_id`, `item_type`, `item_id`, `qty`, `unit_price`)
SELECT r.id, r.item_type, r.item_id, r.qty,
       COALESCE(IF(r.item_type = 'part', (SELECT pt.cost_price FROM `part` pt WHERE pt.id = r.item_id), (SELECT p.cost_price FROM `product` p WHERE p.id = r.item_id)), 0)
FROM `supplier_return` r
WHERE r.item_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `supplier_return_item` i WHERE i.return_id = r.id);

UPDATE `supplier_return` r
SET r.total_amount = (SELECT COALESCE(SUM(i.qty * i.unit_price), 0) FROM `supplier_return_item` i WHERE i.return_id = r.id)
WHERE r.total_amount = 0;
