# Đợt 1 (P0): báo cáo từng mục

Ngày 22/12/2026, làm trên bản local. Chưa đưa lên staging hay sản xuất. Kiểm thử chạy trên DB bản sao `1kho_test`.

## Trạng thái

| Mã | Đã làm | Bằng chứng | Còn lại |
|---|---|---|---|
| A1 | Bỏ 4 trang chép, thay bằng bản nháp (`noi-dung/`). Trang còn chữ "[CẦN XÁC NHẬN" tự ẩn khỏi web | 0 kết quả MyClip/Viettel/Tiki/MoMo/M_Service trên 7 trang nội dung và bảng `config` | **Chờ chủ sở hữu** điền và duyệt |
| A2 | Xoá tài khoản ngân hàng mẫu. Thêm ô mã số thuế, giờ làm việc, link Facebook/Shopee, link Bộ Công Thương; hiện ở Liên hệ và chân trang | Chân trang hiện tên và địa chỉ; ô trống không hiện | **Chờ thông tin thật.** Hotline web `0912.345.567` khác hotline CMS `1900 6868` (`AgrimacData::HOTLINE`), email `nongnghiep123@gmail.com` cần xác nhận |
| A3 | Có bản nháp điều khoản; Tuyển dụng trống nên ẩn | `/dieu-khoan`, `/tuyen-dung` không có ở chân trang | **Chờ duyệt**; duyệt xong trang tự hiện ở chân trang |
| A4 | Hết ngày 01-01-1970; thêm ô liên kết và alt | Kiểm thử `A4` | **Chưa thay ảnh**: banner id 30 "SỞ HỮU XE SANG" vẫn đang hiện, cần ảnh đúng ngành |
| A5 | Xuất `danh-sach-duyet/*.csv`: 6.001 sản phẩm nghi tự sinh, 57 chuyên mục nghi tên mẫu. Lệnh ẩn tự bỏ qua sản phẩm đang có đơn/BOM/bảo hành | Chạy thử 3 dòng: giữ 2 dòng có tham chiếu, ẩn 1 | **Chờ đánh dấu** `giu`/`bo`. Chưa ẩn sản phẩm nào. Chưa thay mô tả và ảnh dùng chung. Chuyên mục "bo" ẩn tay trong CMS |
| A6 | Sao, đã bán, % giảm chỉ lấy từ đơn hoàn thành, đánh giá của khách đã mua, chương trình giảm giá còn hạn | Kiểm thử `A6` | App dùng chung hàm nên cũng đổi theo |
| A8 | Ô đồng ý + link chính sách ở đăng nhập, tài khoản, giỏ hàng, kích hoạt bảo hành (kiểm ở máy chủ). Banner cookie: chưa đồng ý thì không tải GA4 | Thử trên trình duyệt: trước/từ chối = không có GA, đồng ý = có GA | Thông báo Bộ Công Thương và nghĩa vụ pháp lý do 1Kho/luật sư xác nhận. Không còn tải SDK Facebook ở mọi trang |
| B1 | `?role=` chỉ có tác dụng với super admin; người khác luôn dùng vai trò thật ở máy chủ. Nhãn đổi thành "Xem với tư cách (chỉ super admin)" | `role_matrix.php`: 327 trường hợp, 0 sai | Chạy lại trên staging |
| B2 | Mặc định vai trò thấp nhất (Lắp ráp); chặn username/email/mật khẩu sai; super admin hạ quyền được super admin khác | Kiểm thử `B2` | **Chờ chốt** danh sách khoá: 9 super admin đang mở. Chưa khoá tài khoản nào |
| B3 | nosniff, X-Frame-Options, Referrer-Policy, CSP Report-Only, HSTS (chỉ khi HTTPS, 1 ngày) | Kiểm thử `B3` + `curl -I` | HSTS chưa kiểm được ở local. Tăng `hstsMaxAge` sau khi chạy ổn. API trả lỗi sớm bằng `exit` không có header này |
| B4 | Bỏ `Access-Control-Allow-Origin: *`; danh sách ở `common/config/params.php` → `corsOrigins` | Kiểm thử `B4` | Nếu app chạy trong webview, thêm origin của app |
| B5 | 30 bảng sang utf8mb4; sửa 2 ô lỗi mã hoá | "Nguyễn Trường Đức, Ấp Bắc" đúng qua form → DB → trang | Tệp xuất kế toán mới kiểm mã UTF-8 hợp lệ, chưa mở bằng Excel |
| C1 | `/sitemap.xml` tách trang, chuyên mục, sản phẩm; có lastmod; khai trong robots.txt | 4 file trả 200 | Gửi lên Search Console |
| C2 | noindex,follow: tìm kiếm có từ khoá, giỏ hàng, đăng nhập, tài khoản, trang có sắp xếp | `curl` từng trang | |
| C3–C4 | Title, description, canonical, og, một H1; JSON-LD Product + BreadcrumbList, không aggregateRating | Kiểm thử `C4` | Chưa chạy Rich Results Test của Google |
| C5 | H1, title, description, canonical, ô giới thiệu, phân trang có link | Trang 1, 2 kiểm bằng `curl` | Nháp giới thiệu 8 chuyên mục: `gioi-thieu-chuyen-muc.md`, **chờ duyệt** |
| C6 | Mô tả `/lien-he`; `/category/index-sale` noindex khi không có chương trình | `curl` | |
| D1 | Alias tự sinh, chặn trùng, khoá sau khi đăng; sản phẩm mới mặc định Tắt; chặn bật khi thiếu dữ liệu | Kiểm thử `D1` | URL vẫn dạng `?id=` (C7 thuộc P1). Alias mới lưu, chưa dùng trong URL |
| E1 | Trang công khai: `public, s-maxage=300`; có phiên/đăng nhập: `private, no-store` | Kiểm thử `E1` | Chưa có xoá đệm khi sửa sản phẩm: trang cũ tối đa 5–6 phút. Cần biết CDN |

## Kiểm tra lại

Tạo DB `1kho_test` từ bản sao lưu, chạy hai máy chủ thử theo hướng dẫn đầu file `tests/dot-1/router.php`, rồi:

```bash
php tests/dot-1/role_matrix.php http://127.0.0.1:9292 admin=admin sale=hai.nv delivery=tuan.tm assembly=loi.nt
php tests/dot-1/features.php http://127.0.0.1:9292 http://127.0.0.1:9291 2
php tests/dot-1/order_flow.php http://127.0.0.1:9292 hai.nv x tuan.tm SP005
```

## Đưa lên máy chủ (sau khi được duyệt)

1. Sao lưu DB.
2. Chạy `docs/agrimac/production_web_2026-12-22.sql` **trước** khi chép mã nguồn.
3. Chép mã nguồn, trừ `tests/`. Kiểm `siteUrl`, `frontendUrl`, `corsOrigins` đúng tên miền.
4. `php yii web-release/slugs --apply`, rồi `encoding` và `content` (xem trước, đúng thì thêm `--apply`).
5. Nhập thông tin thật ở CMS → Nội dung website.
6. Nếu dùng CDN: bỏ qua đệm khi có cookie `advanced-frontend` hoặc `_identity-frontend`.

**Hoàn tác:** chép lại mã cũ, chạy `docs/agrimac/production_web_2026-12-22_rollback.sql` (đã chạy thử; bỏ cột mới, giữ utf8mb4). Nội dung `config` lấy lại từ bản sao lưu.

## Phát hiện ngoài phạm vi, chưa sửa

- (Đã sửa ở đợt 2: tải file tuỳ ý, YII_DEBUG, Gii.)
- Mật khẩu nhân viên băm bằng md5; token Telegram, khoá SMTP nằm trong mã nguồn.
- `/assignment/index` và `/assignment/create` (trang tài khoản cũ, không còn trong menu) lỗi 500 từ trước; dùng `/agrimac/users`.
