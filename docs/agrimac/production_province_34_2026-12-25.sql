-- =====================================================================
-- 1Kho – GỘP DANH MỤC TỈNH 63 → 34 (25/12/2026)
-- Danh mục 34 tỉnh/thành theo Nghị quyết 202/2025/QH15 (hiệu lực 12/6/2025, chính quyền 2 cấp từ 01/7/2025).
-- Tên tỉnh khớp CHÍNH XÁC từng ký tự (utf8mb4_bin) để không gộp nhầm tên gần giống nhau.
--
-- Làm gì:
--   • Đổi tên: Thừa Thiên Huế → TP Huế, Đăk Lăk → Đắk Lắk.
--   • 29 tỉnh bị gộp: chuyển huyện (district) và đại lý (dealer) sang tỉnh mới rồi xoá tỉnh cũ.
--     Huyện trùng tên trong tỉnh mới được thêm hậu tố tên tỉnh cũ, VD "H. Châu Thành (Tiền Giang)".
--   • Địa chỉ lưu bằng tên tỉnh ở user / agent / user_delivery_address: đổi tên tỉnh cũ → tỉnh mới.
--   • Không đụng địa chỉ dạng văn bản tự do (dealer.address, dealer_order.customer_address, warranty.customer_address).
--
-- Cách chạy trên prod (cPanel):
--   1. Chạy check_province_2026-12-25.sql trước, bảng (2) phải rỗng.
--   2. Backup: phpMyAdmin → Export → Quick → SQL (hoặc cPanel → Backup → tải DB).
--   3. phpMyAdmin → chọn DB → tab SQL (hoặc Import) → dán / chọn file này → Go.
-- Chạy lại nhiều lần không lỗi (lần 2 không còn tỉnh cũ nên không đổi gì).
-- Chạy được trên MySQL 5.7+/8 và MariaDB 10.x. Cần quyền CREATE TEMPORARY TABLES (cPanel mặc định có).
-- =====================================================================

SET NAMES utf8mb4;

-- Tên huyện có thêm hậu tố tỉnh cũ có thể dài hơn 50 ký tự
ALTER TABLE `district` MODIFY `district_name` VARCHAR(100) NULL DEFAULT NULL;

START TRANSACTION;

-- 1. Bảng ghép tên tỉnh cũ → mới
DROP TEMPORARY TABLE IF EXISTS tmp_pm;
CREATE TEMPORARY TABLE tmp_pm (
    old_name VARCHAR(50) NOT NULL,
    new_name VARCHAR(50) NOT NULL,
    kind     VARCHAR(10) NOT NULL,
    PRIMARY KEY (old_name)
) DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_bin;
INSERT INTO tmp_pm (old_name, new_name, kind) VALUES
    ('Hà Giang', 'Tuyên Quang', 'merge'),
    ('Yên Bái', 'Lào Cai', 'merge'),
    ('Bắc Kạn', 'Thái Nguyên', 'merge'),
    ('Vĩnh Phúc', 'Phú Thọ', 'merge'),
    ('Hòa Bình', 'Phú Thọ', 'merge'),
    ('Bắc Giang', 'Bắc Ninh', 'merge'),
    ('Thái Bình', 'Hưng Yên', 'merge'),
    ('Hải Dương', 'TP Hải Phòng', 'merge'),
    ('Hà Nam', 'Ninh Bình', 'merge'),
    ('Nam Định', 'Ninh Bình', 'merge'),
    ('Quảng Bình', 'Quảng Trị', 'merge'),
    ('Quảng Nam', 'TP Đà Nẵng', 'merge'),
    ('Kon Tum', 'Quảng Ngãi', 'merge'),
    ('Bình Định', 'Gia Lai', 'merge'),
    ('Ninh Thuận', 'Khánh Hòa', 'merge'),
    ('Đak Nông', 'Lâm Đồng', 'merge'),
    ('Đắk Nông', 'Lâm Đồng', 'merge'),
    ('Bình Thuận', 'Lâm Đồng', 'merge'),
    ('Phú Yên', 'Đắk Lắk', 'merge'),
    ('Bình Dương', 'TP HCM', 'merge'),
    ('Bà Rịa - Vũng Tàu', 'TP HCM', 'merge'),
    ('Bình Phước', 'Đồng Nai', 'merge'),
    ('Long An', 'Tây Ninh', 'merge'),
    ('Sóc Trăng', 'TP Cần Thơ', 'merge'),
    ('Hậu Giang', 'TP Cần Thơ', 'merge'),
    ('Bến Tre', 'Vĩnh Long', 'merge'),
    ('Trà Vinh', 'Vĩnh Long', 'merge'),
    ('Tiền Giang', 'Đồng Tháp', 'merge'),
    ('Bạc Liêu', 'Cà Mau', 'merge'),
    ('Kiên Giang', 'An Giang', 'merge'),
    ('Thừa Thiên Huế', 'TP Huế', 'rename'),
    ('Đăk Lăk', 'Đắk Lắk', 'rename');

-- 2. Đổi tên tỉnh giữ nguyên địa giới (chỉ khi tên mới chưa có)
UPDATE province p
JOIN tmp_pm m ON m.kind = 'rename' AND CONVERT(p.province_name USING utf8mb4) COLLATE utf8mb4_bin = m.old_name
LEFT JOIN province p2 ON CONVERT(p2.province_name USING utf8mb4) COLLATE utf8mb4_bin = m.new_name
SET p.province_name = m.new_name
WHERE p2.id IS NULL;

-- 3. Cặp id tỉnh cũ → tỉnh mới (2 bản: MySQL không cho dùng 1 bảng tạm 2 lần trong 1 câu)
DROP TEMPORARY TABLE IF EXISTS tmp_pid;
CREATE TEMPORARY TABLE tmp_pid (
    old_id INT NOT NULL PRIMARY KEY, new_id INT NOT NULL, old_name VARCHAR(50) NOT NULL, KEY (new_id)
) DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_bin;
INSERT INTO tmp_pid (old_id, new_id, old_name)
SELECT po.id, pn.id, m.old_name
FROM tmp_pm m
JOIN province po ON CONVERT(po.province_name USING utf8mb4) COLLATE utf8mb4_bin = m.old_name
JOIN province pn ON CONVERT(pn.province_name USING utf8mb4) COLLATE utf8mb4_bin = m.new_name
WHERE m.kind = 'merge' AND po.id <> pn.id;

DROP TEMPORARY TABLE IF EXISTS tmp_pid2;
CREATE TEMPORARY TABLE tmp_pid2 (old_id INT NOT NULL PRIMARY KEY, new_id INT NOT NULL, KEY (new_id));
INSERT INTO tmp_pid2 (old_id, new_id) SELECT old_id, new_id FROM tmp_pid;

-- 4. Huyện của tỉnh bị gộp trùng tên với huyện khác trong cùng tỉnh mới → thêm hậu tố tỉnh cũ
DROP TEMPORARY TABLE IF EXISTS tmp_dd;
CREATE TEMPORARY TABLE tmp_dd (
    id INT NOT NULL PRIMARY KEY, old_dname VARCHAR(100) NOT NULL, new_dname VARCHAR(100) NOT NULL, old_name VARCHAR(50) NOT NULL
) DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_bin;
INSERT INTO tmp_dd (id, old_dname, new_dname, old_name)
SELECT d.id, d.district_name, CONCAT(d.district_name, ' (', t.old_name, ')'), t.old_name
FROM district d
JOIN tmp_pid t ON t.old_id = d.province_id
WHERE EXISTS (
    SELECT 1 FROM district d2
    WHERE d2.id <> d.id AND d2.province_id <> d.province_id
      AND CONVERT(d2.district_name USING utf8mb4) COLLATE utf8mb4_bin = CONVERT(d.district_name USING utf8mb4) COLLATE utf8mb4_bin
      AND (d2.province_id = t.new_id OR d2.province_id IN (SELECT t2.old_id FROM tmp_pid2 t2 WHERE t2.new_id = t.new_id))
);

-- 4a. Địa chỉ đang chọn huyện đó cũng đổi theo (so theo tỉnh cũ + tên huyện)
UPDATE `user` u JOIN tmp_dd x ON CONVERT(u.province USING utf8mb4) COLLATE utf8mb4_bin = x.old_name AND CONVERT(u.district USING utf8mb4) COLLATE utf8mb4_bin = x.old_dname SET u.district = x.new_dname;
UPDATE agent a JOIN tmp_dd x ON CONVERT(a.province USING utf8mb4) COLLATE utf8mb4_bin = x.old_name AND CONVERT(a.district USING utf8mb4) COLLATE utf8mb4_bin = x.old_dname SET a.district = x.new_dname;
UPDATE user_delivery_address a JOIN tmp_dd x ON CONVERT(a.province USING utf8mb4) COLLATE utf8mb4_bin = x.old_name AND CONVERT(a.district USING utf8mb4) COLLATE utf8mb4_bin = x.old_dname SET a.district = x.new_dname;
UPDATE district d JOIN tmp_dd x ON x.id = d.id SET d.district_name = x.new_dname;

-- 5. Chuyển huyện và đại lý sang tỉnh mới
UPDATE district d JOIN tmp_pid t ON t.old_id = d.province_id SET d.province_id = t.new_id;
UPDATE dealer dl JOIN tmp_pid t ON t.old_id = dl.province_id SET dl.province_id = t.new_id;

-- 6. Tên tỉnh lưu dạng chữ trong địa chỉ người dùng / shop
UPDATE `user` u JOIN tmp_pm m ON CONVERT(u.province USING utf8mb4) COLLATE utf8mb4_bin = m.old_name SET u.province = m.new_name;
UPDATE agent a JOIN tmp_pm m ON CONVERT(a.province USING utf8mb4) COLLATE utf8mb4_bin = m.old_name SET a.province = m.new_name;
UPDATE user_delivery_address a JOIN tmp_pm m ON CONVERT(a.province USING utf8mb4) COLLATE utf8mb4_bin = m.old_name SET a.province = m.new_name;

-- 7. Xoá tỉnh cũ đã gộp
DELETE p FROM province p JOIN tmp_pid t ON t.old_id = p.id;

COMMIT;

DROP TEMPORARY TABLE IF EXISTS tmp_dd;
DROP TEMPORARY TABLE IF EXISTS tmp_pid2;
DROP TEMPORARY TABLE IF EXISTS tmp_pid;
DROP TEMPORARY TABLE IF EXISTS tmp_pm;

-- Kết quả: phải còn 34 tỉnh
SELECT COUNT(*) AS so_tinh FROM province;
SELECT p.id, p.province_name, COUNT(d.id) AS so_huyen FROM province p LEFT JOIN district d ON d.province_id = p.id GROUP BY p.id, p.province_name ORDER BY p.province_name;
