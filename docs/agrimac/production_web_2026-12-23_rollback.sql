-- Hoàn tác production_web_2026-12-23.sql. Chép lại mã nguồn cũ trước. Phiếu kho và tồn kho giữ nguyên, chỉ mất liên kết tới đơn web.
ALTER TABLE `stock_voucher` DROP KEY `idx_sv_market_order`, DROP COLUMN `market_order_id`;
