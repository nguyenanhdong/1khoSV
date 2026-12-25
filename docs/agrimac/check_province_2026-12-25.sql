-- =====================================================================
-- 1Kho – KIỂM TRA TRƯỚC KHI GỘP TỈNH 63 → 34 (25/12/2026). CHỈ ĐỌC, KHÔNG SỬA DỮ LIỆU.
-- Chạy trên DB prod: cPanel → phpMyAdmin → chọn DB → tab SQL → dán toàn bộ file → Go.
-- phpMyAdmin hiện từng bảng kết quả (1) → (6); chụp lại gửi để đối chiếu trước khi chạy
-- production_province_34_2026-12-25.sql.
-- Danh mục 34 tỉnh/thành theo Nghị quyết 202/2025/QH15 (hiệu lực 12/6/2025, chính quyền 2 cấp từ 01/7/2025).
-- Tên tỉnh khớp CHÍNH XÁC từng ký tự (utf8mb4_bin) để không gộp nhầm tên gần giống nhau.
-- =====================================================================

-- (1) Số tỉnh hiện có (chưa gộp: 63; đã gộp: 34)
SELECT COUNT(*) AS so_tinh_hien_tai FROM province;

-- (2) Tên tỉnh trong bảng province KHÔNG có trong danh sách ghép và cũng không phải 1 trong 34 tỉnh mới.
--     Phải RỖNG. Có dòng nào thì gửi lại để bổ sung trước khi chạy file gộp.
SELECT p.id, p.province_name, HEX(p.province_name) AS hex_ten
FROM province p
WHERE CONVERT(p.province_name USING utf8mb4) COLLATE utf8mb4_bin NOT IN (SELECT CONVERT(m.old_name USING utf8mb4) COLLATE utf8mb4_bin FROM (
    SELECT 'Hà Giang' AS old_name, 'Tuyên Quang' AS new_name, 'merge' AS kind
    UNION ALL
    SELECT 'Yên Bái', 'Lào Cai', 'merge'
    UNION ALL
    SELECT 'Bắc Kạn', 'Thái Nguyên', 'merge'
    UNION ALL
    SELECT 'Vĩnh Phúc', 'Phú Thọ', 'merge'
    UNION ALL
    SELECT 'Hòa Bình', 'Phú Thọ', 'merge'
    UNION ALL
    SELECT 'Bắc Giang', 'Bắc Ninh', 'merge'
    UNION ALL
    SELECT 'Thái Bình', 'Hưng Yên', 'merge'
    UNION ALL
    SELECT 'Hải Dương', 'TP Hải Phòng', 'merge'
    UNION ALL
    SELECT 'Hà Nam', 'Ninh Bình', 'merge'
    UNION ALL
    SELECT 'Nam Định', 'Ninh Bình', 'merge'
    UNION ALL
    SELECT 'Quảng Bình', 'Quảng Trị', 'merge'
    UNION ALL
    SELECT 'Quảng Nam', 'TP Đà Nẵng', 'merge'
    UNION ALL
    SELECT 'Kon Tum', 'Quảng Ngãi', 'merge'
    UNION ALL
    SELECT 'Bình Định', 'Gia Lai', 'merge'
    UNION ALL
    SELECT 'Ninh Thuận', 'Khánh Hòa', 'merge'
    UNION ALL
    SELECT 'Đak Nông', 'Lâm Đồng', 'merge'
    UNION ALL
    SELECT 'Đắk Nông', 'Lâm Đồng', 'merge'
    UNION ALL
    SELECT 'Bình Thuận', 'Lâm Đồng', 'merge'
    UNION ALL
    SELECT 'Phú Yên', 'Đắk Lắk', 'merge'
    UNION ALL
    SELECT 'Bình Dương', 'TP HCM', 'merge'
    UNION ALL
    SELECT 'Bà Rịa - Vũng Tàu', 'TP HCM', 'merge'
    UNION ALL
    SELECT 'Bình Phước', 'Đồng Nai', 'merge'
    UNION ALL
    SELECT 'Long An', 'Tây Ninh', 'merge'
    UNION ALL
    SELECT 'Sóc Trăng', 'TP Cần Thơ', 'merge'
    UNION ALL
    SELECT 'Hậu Giang', 'TP Cần Thơ', 'merge'
    UNION ALL
    SELECT 'Bến Tre', 'Vĩnh Long', 'merge'
    UNION ALL
    SELECT 'Trà Vinh', 'Vĩnh Long', 'merge'
    UNION ALL
    SELECT 'Tiền Giang', 'Đồng Tháp', 'merge'
    UNION ALL
    SELECT 'Bạc Liêu', 'Cà Mau', 'merge'
    UNION ALL
    SELECT 'Kiên Giang', 'An Giang', 'merge'
    UNION ALL
    SELECT 'Thừa Thiên Huế', 'TP Huế', 'rename'
    UNION ALL
    SELECT 'Đăk Lăk', 'Đắk Lắk', 'rename'
) m)
  AND CONVERT(p.province_name USING utf8mb4) COLLATE utf8mb4_bin NOT IN (SELECT CONVERT(n.name USING utf8mb4) COLLATE utf8mb4_bin FROM (
    SELECT 'Hà Nội' AS name
    UNION ALL
    SELECT 'TP Huế'
    UNION ALL
    SELECT 'Lai Châu'
    UNION ALL
    SELECT 'Điện Biên'
    UNION ALL
    SELECT 'Sơn La'
    UNION ALL
    SELECT 'Lạng Sơn'
    UNION ALL
    SELECT 'Quảng Ninh'
    UNION ALL
    SELECT 'Thanh Hóa'
    UNION ALL
    SELECT 'Nghệ An'
    UNION ALL
    SELECT 'Hà Tĩnh'
    UNION ALL
    SELECT 'Cao Bằng'
    UNION ALL
    SELECT 'Tuyên Quang'
    UNION ALL
    SELECT 'Lào Cai'
    UNION ALL
    SELECT 'Thái Nguyên'
    UNION ALL
    SELECT 'Phú Thọ'
    UNION ALL
    SELECT 'Bắc Ninh'
    UNION ALL
    SELECT 'Hưng Yên'
    UNION ALL
    SELECT 'TP Hải Phòng'
    UNION ALL
    SELECT 'Ninh Bình'
    UNION ALL
    SELECT 'Quảng Trị'
    UNION ALL
    SELECT 'TP Đà Nẵng'
    UNION ALL
    SELECT 'Quảng Ngãi'
    UNION ALL
    SELECT 'Gia Lai'
    UNION ALL
    SELECT 'Khánh Hòa'
    UNION ALL
    SELECT 'Lâm Đồng'
    UNION ALL
    SELECT 'Đắk Lắk'
    UNION ALL
    SELECT 'TP HCM'
    UNION ALL
    SELECT 'Đồng Nai'
    UNION ALL
    SELECT 'Tây Ninh'
    UNION ALL
    SELECT 'TP Cần Thơ'
    UNION ALL
    SELECT 'Vĩnh Long'
    UNION ALL
    SELECT 'Đồng Tháp'
    UNION ALL
    SELECT 'Cà Mau'
    UNION ALL
    SELECT 'An Giang'
) n)
ORDER BY p.province_name;

-- (3) Từng dòng ghép: tỉnh cũ có trong DB không, tỉnh đích có không, số dòng bị ảnh hưởng
--     Dòng kind = merge mà tinh_cu_id có giá trị thì tinh_dich_id cũng phải có giá trị,
--     trừ tỉnh đích sinh ra từ bước đổi tên (TP Huế, Đắk Lắk): các tên này chưa có trước khi chạy file gộp là đúng.
--     tinh_cu_id = NULL nghĩa là DB không có tên đó (VD chỉ có 1 trong 2 cách viết Đak Nông / Đắk Nông) — bình thường.
SELECT m.kind, m.old_name, po.id AS tinh_cu_id, m.new_name, pn.id AS tinh_dich_id,
       (SELECT COUNT(*) FROM district d WHERE d.province_id = po.id) AS so_huyen,
       (SELECT COUNT(*) FROM dealer dl WHERE dl.province_id = po.id) AS so_dai_ly,
       (SELECT COUNT(*) FROM `user` u WHERE CONVERT(u.province USING utf8mb4) COLLATE utf8mb4_bin = CONVERT(m.old_name USING utf8mb4) COLLATE utf8mb4_bin) AS so_user,
       (SELECT COUNT(*) FROM agent a WHERE CONVERT(a.province USING utf8mb4) COLLATE utf8mb4_bin = CONVERT(m.old_name USING utf8mb4) COLLATE utf8mb4_bin) AS so_shop,
       (SELECT COUNT(*) FROM user_delivery_address x WHERE CONVERT(x.province USING utf8mb4) COLLATE utf8mb4_bin = CONVERT(m.old_name USING utf8mb4) COLLATE utf8mb4_bin) AS so_dia_chi_giao
FROM (
    SELECT 'Hà Giang' AS old_name, 'Tuyên Quang' AS new_name, 'merge' AS kind
    UNION ALL
    SELECT 'Yên Bái', 'Lào Cai', 'merge'
    UNION ALL
    SELECT 'Bắc Kạn', 'Thái Nguyên', 'merge'
    UNION ALL
    SELECT 'Vĩnh Phúc', 'Phú Thọ', 'merge'
    UNION ALL
    SELECT 'Hòa Bình', 'Phú Thọ', 'merge'
    UNION ALL
    SELECT 'Bắc Giang', 'Bắc Ninh', 'merge'
    UNION ALL
    SELECT 'Thái Bình', 'Hưng Yên', 'merge'
    UNION ALL
    SELECT 'Hải Dương', 'TP Hải Phòng', 'merge'
    UNION ALL
    SELECT 'Hà Nam', 'Ninh Bình', 'merge'
    UNION ALL
    SELECT 'Nam Định', 'Ninh Bình', 'merge'
    UNION ALL
    SELECT 'Quảng Bình', 'Quảng Trị', 'merge'
    UNION ALL
    SELECT 'Quảng Nam', 'TP Đà Nẵng', 'merge'
    UNION ALL
    SELECT 'Kon Tum', 'Quảng Ngãi', 'merge'
    UNION ALL
    SELECT 'Bình Định', 'Gia Lai', 'merge'
    UNION ALL
    SELECT 'Ninh Thuận', 'Khánh Hòa', 'merge'
    UNION ALL
    SELECT 'Đak Nông', 'Lâm Đồng', 'merge'
    UNION ALL
    SELECT 'Đắk Nông', 'Lâm Đồng', 'merge'
    UNION ALL
    SELECT 'Bình Thuận', 'Lâm Đồng', 'merge'
    UNION ALL
    SELECT 'Phú Yên', 'Đắk Lắk', 'merge'
    UNION ALL
    SELECT 'Bình Dương', 'TP HCM', 'merge'
    UNION ALL
    SELECT 'Bà Rịa - Vũng Tàu', 'TP HCM', 'merge'
    UNION ALL
    SELECT 'Bình Phước', 'Đồng Nai', 'merge'
    UNION ALL
    SELECT 'Long An', 'Tây Ninh', 'merge'
    UNION ALL
    SELECT 'Sóc Trăng', 'TP Cần Thơ', 'merge'
    UNION ALL
    SELECT 'Hậu Giang', 'TP Cần Thơ', 'merge'
    UNION ALL
    SELECT 'Bến Tre', 'Vĩnh Long', 'merge'
    UNION ALL
    SELECT 'Trà Vinh', 'Vĩnh Long', 'merge'
    UNION ALL
    SELECT 'Tiền Giang', 'Đồng Tháp', 'merge'
    UNION ALL
    SELECT 'Bạc Liêu', 'Cà Mau', 'merge'
    UNION ALL
    SELECT 'Kiên Giang', 'An Giang', 'merge'
    UNION ALL
    SELECT 'Thừa Thiên Huế', 'TP Huế', 'rename'
    UNION ALL
    SELECT 'Đăk Lăk', 'Đắk Lắk', 'rename'
) m
LEFT JOIN province po ON CONVERT(po.province_name USING utf8mb4) COLLATE utf8mb4_bin = CONVERT(m.old_name USING utf8mb4) COLLATE utf8mb4_bin
LEFT JOIN province pn ON CONVERT(pn.province_name USING utf8mb4) COLLATE utf8mb4_bin = CONVERT(m.new_name USING utf8mb4) COLLATE utf8mb4_bin
ORDER BY m.new_name, m.old_name;

-- (4) Huyện TRÙNG TÊN sau khi gộp (VD "H. Châu Thành" của Tiền Giang và Đồng Tháp).
--     File gộp sẽ thêm hậu tố tên tỉnh cũ cho huyện của tỉnh bị gộp: "H. Châu Thành (Tiền Giang)".
SELECT g.new_name AS tinh_moi, d.district_name, GROUP_CONCAT(p.province_name ORDER BY p.province_name SEPARATOR ', ') AS thuoc_tinh_cu, COUNT(*) AS so_huyen
FROM district d
JOIN province p ON p.id = d.province_id
JOIN (
    SELECT CONVERT(m.old_name USING utf8mb4) COLLATE utf8mb4_bin AS nm, m.new_name FROM (
    SELECT 'Hà Giang' AS old_name, 'Tuyên Quang' AS new_name, 'merge' AS kind
    UNION ALL
    SELECT 'Yên Bái', 'Lào Cai', 'merge'
    UNION ALL
    SELECT 'Bắc Kạn', 'Thái Nguyên', 'merge'
    UNION ALL
    SELECT 'Vĩnh Phúc', 'Phú Thọ', 'merge'
    UNION ALL
    SELECT 'Hòa Bình', 'Phú Thọ', 'merge'
    UNION ALL
    SELECT 'Bắc Giang', 'Bắc Ninh', 'merge'
    UNION ALL
    SELECT 'Thái Bình', 'Hưng Yên', 'merge'
    UNION ALL
    SELECT 'Hải Dương', 'TP Hải Phòng', 'merge'
    UNION ALL
    SELECT 'Hà Nam', 'Ninh Bình', 'merge'
    UNION ALL
    SELECT 'Nam Định', 'Ninh Bình', 'merge'
    UNION ALL
    SELECT 'Quảng Bình', 'Quảng Trị', 'merge'
    UNION ALL
    SELECT 'Quảng Nam', 'TP Đà Nẵng', 'merge'
    UNION ALL
    SELECT 'Kon Tum', 'Quảng Ngãi', 'merge'
    UNION ALL
    SELECT 'Bình Định', 'Gia Lai', 'merge'
    UNION ALL
    SELECT 'Ninh Thuận', 'Khánh Hòa', 'merge'
    UNION ALL
    SELECT 'Đak Nông', 'Lâm Đồng', 'merge'
    UNION ALL
    SELECT 'Đắk Nông', 'Lâm Đồng', 'merge'
    UNION ALL
    SELECT 'Bình Thuận', 'Lâm Đồng', 'merge'
    UNION ALL
    SELECT 'Phú Yên', 'Đắk Lắk', 'merge'
    UNION ALL
    SELECT 'Bình Dương', 'TP HCM', 'merge'
    UNION ALL
    SELECT 'Bà Rịa - Vũng Tàu', 'TP HCM', 'merge'
    UNION ALL
    SELECT 'Bình Phước', 'Đồng Nai', 'merge'
    UNION ALL
    SELECT 'Long An', 'Tây Ninh', 'merge'
    UNION ALL
    SELECT 'Sóc Trăng', 'TP Cần Thơ', 'merge'
    UNION ALL
    SELECT 'Hậu Giang', 'TP Cần Thơ', 'merge'
    UNION ALL
    SELECT 'Bến Tre', 'Vĩnh Long', 'merge'
    UNION ALL
    SELECT 'Trà Vinh', 'Vĩnh Long', 'merge'
    UNION ALL
    SELECT 'Tiền Giang', 'Đồng Tháp', 'merge'
    UNION ALL
    SELECT 'Bạc Liêu', 'Cà Mau', 'merge'
    UNION ALL
    SELECT 'Kiên Giang', 'An Giang', 'merge'
    UNION ALL
    SELECT 'Thừa Thiên Huế', 'TP Huế', 'rename'
    UNION ALL
    SELECT 'Đăk Lăk', 'Đắk Lắk', 'rename'
    ) m WHERE m.kind = 'merge'
    UNION
    SELECT CONVERT(n.name USING utf8mb4) COLLATE utf8mb4_bin, n.name FROM (
    SELECT 'Hà Nội' AS name
    UNION ALL
    SELECT 'TP Huế'
    UNION ALL
    SELECT 'Lai Châu'
    UNION ALL
    SELECT 'Điện Biên'
    UNION ALL
    SELECT 'Sơn La'
    UNION ALL
    SELECT 'Lạng Sơn'
    UNION ALL
    SELECT 'Quảng Ninh'
    UNION ALL
    SELECT 'Thanh Hóa'
    UNION ALL
    SELECT 'Nghệ An'
    UNION ALL
    SELECT 'Hà Tĩnh'
    UNION ALL
    SELECT 'Cao Bằng'
    UNION ALL
    SELECT 'Tuyên Quang'
    UNION ALL
    SELECT 'Lào Cai'
    UNION ALL
    SELECT 'Thái Nguyên'
    UNION ALL
    SELECT 'Phú Thọ'
    UNION ALL
    SELECT 'Bắc Ninh'
    UNION ALL
    SELECT 'Hưng Yên'
    UNION ALL
    SELECT 'TP Hải Phòng'
    UNION ALL
    SELECT 'Ninh Bình'
    UNION ALL
    SELECT 'Quảng Trị'
    UNION ALL
    SELECT 'TP Đà Nẵng'
    UNION ALL
    SELECT 'Quảng Ngãi'
    UNION ALL
    SELECT 'Gia Lai'
    UNION ALL
    SELECT 'Khánh Hòa'
    UNION ALL
    SELECT 'Lâm Đồng'
    UNION ALL
    SELECT 'Đắk Lắk'
    UNION ALL
    SELECT 'TP HCM'
    UNION ALL
    SELECT 'Đồng Nai'
    UNION ALL
    SELECT 'Tây Ninh'
    UNION ALL
    SELECT 'TP Cần Thơ'
    UNION ALL
    SELECT 'Vĩnh Long'
    UNION ALL
    SELECT 'Đồng Tháp'
    UNION ALL
    SELECT 'Cà Mau'
    UNION ALL
    SELECT 'An Giang'
    ) n
) g ON g.nm = CONVERT(p.province_name USING utf8mb4) COLLATE utf8mb4_bin
GROUP BY g.new_name, d.district_name
HAVING COUNT(DISTINCT d.province_id) > 1
ORDER BY g.new_name, d.district_name;

-- (5) Tên tỉnh đang lưu ở địa chỉ người dùng / shop mà không khớp bảng province (viết tắt, không dấu...).
--     Chỉ để tham khảo: file gộp KHÔNG sửa các giá trị này.
SELECT 'user' AS bang, t.province, COUNT(*) AS so_dong FROM `user` t
WHERE t.province IS NOT NULL AND t.province <> '' AND CONVERT(t.province USING utf8mb4) COLLATE utf8mb4_bin NOT IN (SELECT CONVERT(province_name USING utf8mb4) COLLATE utf8mb4_bin FROM province)
GROUP BY t.province
UNION ALL
SELECT 'agent', t.province, COUNT(*) FROM agent t
WHERE t.province IS NOT NULL AND t.province <> '' AND CONVERT(t.province USING utf8mb4) COLLATE utf8mb4_bin NOT IN (SELECT CONVERT(province_name USING utf8mb4) COLLATE utf8mb4_bin FROM province)
GROUP BY t.province
UNION ALL
SELECT 'user_delivery_address', t.province, COUNT(*) FROM user_delivery_address t
WHERE t.province IS NOT NULL AND t.province <> '' AND CONVERT(t.province USING utf8mb4) COLLATE utf8mb4_bin NOT IN (SELECT CONVERT(province_name USING utf8mb4) COLLATE utf8mb4_bin FROM province)
GROUP BY t.province
ORDER BY bang, so_dong DESC;

-- (6) Phiên bản DB và bảng mã các cột tên tỉnh / huyện (xem cột Collation)
--     Không đọc từ DB hệ thống chứa thông tin cột: phpMyAdmin thấy tên DB đó ở bất kỳ đâu trong khối lệnh
--     sẽ chạy cả khối trong DB đó (lỗi #1109 Unknown table 'province').
SELECT VERSION() AS db_version, DATABASE() AS db_dang_chon;
SHOW FULL COLUMNS FROM `province` LIKE 'province_name';
SHOW FULL COLUMNS FROM `district` LIKE 'district_name';
SHOW FULL COLUMNS FROM `user` LIKE 'province';
SHOW FULL COLUMNS FROM `user_delivery_address` LIKE 'province';
