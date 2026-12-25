-- 1Kho – 25/12/2026: cập nhật địa chỉ công ty theo đơn vị hành chính sau sáp nhập (từ 01/7/2025).
-- Tỉnh Vĩnh Phúc nhập vào tỉnh Phú Thọ, bỏ cấp huyện; xã Tề Lỗ thuộc tỉnh Phú Thọ.
-- Chạy lại nhiều lần không lỗi.

SET NAMES utf8mb4;

UPDATE `config`
SET `value` = REPLACE(`value`, 'Đường 303 - Tề Lỗ - Yên Lạc - Vĩnh Phúc', 'Đường 303 - Tề Lỗ - Phú Thọ')
WHERE `key` = 'CONTACT';
