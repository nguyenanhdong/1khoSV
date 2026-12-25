-- =====================================================================
-- 1Kho – KIỂM TRA SAU KHI GỘP TỈNH 63 → 34 (25/12/2026). CHỈ ĐỌC, KHÔNG SỬA DỮ LIỆU.
-- Chạy SAU production_province_34_2026-12-25.sql và production_address_2026-12-25.sql.
-- phpMyAdmin → chọn DB → tab SQL → dán toàn bộ file → Thực hiện.
-- Mỗi bảng kết quả ghi rõ giá trị đúng; bảng nào "phải rỗng" mà có dòng thì chụp gửi lại.
-- =====================================================================

-- (1) Tổng quan. Đúng: so_tinh = 34, huyen_mo_coi = 0, dai_ly_mo_coi = 0, dia_chi_cong_ty có "Tề Lỗ - Phú Thọ"
SELECT
    (SELECT COUNT(*) FROM province) AS so_tinh,
    (SELECT COUNT(*) FROM district) AS so_huyen,
    (SELECT COUNT(*) FROM district d LEFT JOIN province p ON p.id = d.province_id WHERE p.id IS NULL) AS huyen_mo_coi,
    (SELECT COUNT(*) FROM dealer dl LEFT JOIN province p ON p.id = dl.province_id WHERE dl.province_id IS NOT NULL AND p.id IS NULL) AS dai_ly_mo_coi,
    (SELECT CASE WHEN `value` LIKE '%Tề Lỗ - Phú Thọ%' THEN 'OK: Tề Lỗ - Phú Thọ'
                 WHEN `value` LIKE '%Vĩnh Phúc%' THEN 'CHƯA ĐỔI: còn Vĩnh Phúc' ELSE 'Khác' END
     FROM config WHERE `key` = 'CONTACT' LIMIT 1) AS dia_chi_cong_ty;

-- (2) Tỉnh trong DB không thuộc 34 tỉnh mới. PHẢI RỖNG.
SELECT p.id, p.province_name
FROM province p
WHERE CONVERT(p.province_name USING utf8mb4) COLLATE utf8mb4_bin NOT IN (SELECT CONVERT(n.name USING utf8mb4) COLLATE utf8mb4_bin FROM (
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
) n);

-- (3) Tỉnh mới bị thiếu trong DB. PHẢI RỖNG.
SELECT n.name AS tinh_thieu
FROM (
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
LEFT JOIN province p ON CONVERT(p.province_name USING utf8mb4) COLLATE utf8mb4_bin = CONVERT(n.name USING utf8mb4) COLLATE utf8mb4_bin
WHERE p.id IS NULL;

-- (4) Địa chỉ người dùng / shop còn ghi tên tỉnh cũ. PHẢI RỖNG.
SELECT 'user' AS bang, t.province, COUNT(*) AS so_dong FROM `user` t
WHERE CONVERT(t.province USING utf8mb4) COLLATE utf8mb4_bin IN (SELECT CONVERT(o.name USING utf8mb4) COLLATE utf8mb4_bin FROM (
    SELECT 'Bà Rịa - Vũng Tàu' AS name
    UNION ALL
    SELECT 'Bình Dương'
    UNION ALL
    SELECT 'Bình Phước'
    UNION ALL
    SELECT 'Bình Thuận'
    UNION ALL
    SELECT 'Bình Định'
    UNION ALL
    SELECT 'Bạc Liêu'
    UNION ALL
    SELECT 'Bắc Giang'
    UNION ALL
    SELECT 'Bắc Kạn'
    UNION ALL
    SELECT 'Bến Tre'
    UNION ALL
    SELECT 'Hà Giang'
    UNION ALL
    SELECT 'Hà Nam'
    UNION ALL
    SELECT 'Hòa Bình'
    UNION ALL
    SELECT 'Hải Dương'
    UNION ALL
    SELECT 'Hậu Giang'
    UNION ALL
    SELECT 'Kiên Giang'
    UNION ALL
    SELECT 'Kon Tum'
    UNION ALL
    SELECT 'Long An'
    UNION ALL
    SELECT 'Nam Định'
    UNION ALL
    SELECT 'Ninh Thuận'
    UNION ALL
    SELECT 'Phú Yên'
    UNION ALL
    SELECT 'Quảng Bình'
    UNION ALL
    SELECT 'Quảng Nam'
    UNION ALL
    SELECT 'Sóc Trăng'
    UNION ALL
    SELECT 'Thái Bình'
    UNION ALL
    SELECT 'Thừa Thiên Huế'
    UNION ALL
    SELECT 'Tiền Giang'
    UNION ALL
    SELECT 'Trà Vinh'
    UNION ALL
    SELECT 'Vĩnh Phúc'
    UNION ALL
    SELECT 'Yên Bái'
    UNION ALL
    SELECT 'Đak Nông'
    UNION ALL
    SELECT 'Đăk Lăk'
    UNION ALL
    SELECT 'Đắk Nông'
) o) GROUP BY t.province
UNION ALL
SELECT 'agent', t.province, COUNT(*) FROM agent t
WHERE CONVERT(t.province USING utf8mb4) COLLATE utf8mb4_bin IN (SELECT CONVERT(o.name USING utf8mb4) COLLATE utf8mb4_bin FROM (
    SELECT 'Bà Rịa - Vũng Tàu' AS name
    UNION ALL
    SELECT 'Bình Dương'
    UNION ALL
    SELECT 'Bình Phước'
    UNION ALL
    SELECT 'Bình Thuận'
    UNION ALL
    SELECT 'Bình Định'
    UNION ALL
    SELECT 'Bạc Liêu'
    UNION ALL
    SELECT 'Bắc Giang'
    UNION ALL
    SELECT 'Bắc Kạn'
    UNION ALL
    SELECT 'Bến Tre'
    UNION ALL
    SELECT 'Hà Giang'
    UNION ALL
    SELECT 'Hà Nam'
    UNION ALL
    SELECT 'Hòa Bình'
    UNION ALL
    SELECT 'Hải Dương'
    UNION ALL
    SELECT 'Hậu Giang'
    UNION ALL
    SELECT 'Kiên Giang'
    UNION ALL
    SELECT 'Kon Tum'
    UNION ALL
    SELECT 'Long An'
    UNION ALL
    SELECT 'Nam Định'
    UNION ALL
    SELECT 'Ninh Thuận'
    UNION ALL
    SELECT 'Phú Yên'
    UNION ALL
    SELECT 'Quảng Bình'
    UNION ALL
    SELECT 'Quảng Nam'
    UNION ALL
    SELECT 'Sóc Trăng'
    UNION ALL
    SELECT 'Thái Bình'
    UNION ALL
    SELECT 'Thừa Thiên Huế'
    UNION ALL
    SELECT 'Tiền Giang'
    UNION ALL
    SELECT 'Trà Vinh'
    UNION ALL
    SELECT 'Vĩnh Phúc'
    UNION ALL
    SELECT 'Yên Bái'
    UNION ALL
    SELECT 'Đak Nông'
    UNION ALL
    SELECT 'Đăk Lăk'
    UNION ALL
    SELECT 'Đắk Nông'
) o) GROUP BY t.province
UNION ALL
SELECT 'user_delivery_address', t.province, COUNT(*) FROM user_delivery_address t
WHERE CONVERT(t.province USING utf8mb4) COLLATE utf8mb4_bin IN (SELECT CONVERT(o.name USING utf8mb4) COLLATE utf8mb4_bin FROM (
    SELECT 'Bà Rịa - Vũng Tàu' AS name
    UNION ALL
    SELECT 'Bình Dương'
    UNION ALL
    SELECT 'Bình Phước'
    UNION ALL
    SELECT 'Bình Thuận'
    UNION ALL
    SELECT 'Bình Định'
    UNION ALL
    SELECT 'Bạc Liêu'
    UNION ALL
    SELECT 'Bắc Giang'
    UNION ALL
    SELECT 'Bắc Kạn'
    UNION ALL
    SELECT 'Bến Tre'
    UNION ALL
    SELECT 'Hà Giang'
    UNION ALL
    SELECT 'Hà Nam'
    UNION ALL
    SELECT 'Hòa Bình'
    UNION ALL
    SELECT 'Hải Dương'
    UNION ALL
    SELECT 'Hậu Giang'
    UNION ALL
    SELECT 'Kiên Giang'
    UNION ALL
    SELECT 'Kon Tum'
    UNION ALL
    SELECT 'Long An'
    UNION ALL
    SELECT 'Nam Định'
    UNION ALL
    SELECT 'Ninh Thuận'
    UNION ALL
    SELECT 'Phú Yên'
    UNION ALL
    SELECT 'Quảng Bình'
    UNION ALL
    SELECT 'Quảng Nam'
    UNION ALL
    SELECT 'Sóc Trăng'
    UNION ALL
    SELECT 'Thái Bình'
    UNION ALL
    SELECT 'Thừa Thiên Huế'
    UNION ALL
    SELECT 'Tiền Giang'
    UNION ALL
    SELECT 'Trà Vinh'
    UNION ALL
    SELECT 'Vĩnh Phúc'
    UNION ALL
    SELECT 'Yên Bái'
    UNION ALL
    SELECT 'Đak Nông'
    UNION ALL
    SELECT 'Đăk Lăk'
    UNION ALL
    SELECT 'Đắk Nông'
) o) GROUP BY t.province;

-- (5) Huyện được thêm hậu tố tỉnh cũ do trùng tên. Đúng: 7 dòng "H. Châu Thành (...)" (Kiên Giang, Long An, Hậu Giang, Sóc Trăng, Bến Tre, Trà Vinh, Tiền Giang)
SELECT p.province_name AS tinh_moi, d.id, d.district_name
FROM district d JOIN province p ON p.id = d.province_id
WHERE d.district_name LIKE '%(%)'
ORDER BY p.province_name, d.district_name;

-- (6) Số huyện và số đại lý theo từng tỉnh mới (đối chiếu: Phú Thọ 35 huyện, TP HCM 44, TP Cần Thơ 31...)
SELECT p.id, p.province_name,
       (SELECT COUNT(*) FROM district d WHERE d.province_id = p.id) AS so_huyen,
       (SELECT COUNT(*) FROM dealer dl WHERE dl.province_id = p.id) AS so_dai_ly
FROM province p
ORDER BY p.province_name;
