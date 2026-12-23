-- Đơn web trừ kho: phiếu kho ghi được mã đơn web (bảng `order`). Chỉ thêm cột, mã cũ vẫn chạy bình thường. Chạy TRƯỚC khi chép mã mới.
CREATE TABLE `bak1223_stock_voucher` AS SELECT * FROM `stock_voucher`;
ALTER TABLE `stock_voucher` ADD COLUMN `market_order_id` INT NULL DEFAULT NULL COMMENT 'Đơn web liên quan (order.id)' AFTER `order_id`, ADD KEY `idx_sv_market_order` (`market_order_id`);
