# Đợt 2 (phần còn lại) và Đợt 3: tình trạng ngày 22/12/2026

Mã nguồn chỉ có ở máy local, chưa commit. DB prod đã có cấu trúc mới.

## Đã làm trên DB prod

1. Sao lưu 6 bảng thành `bak1222c_*` (product, category, config, product_review, dealer, employee), số dòng khớp bảng gốc.
2. Nhập `docs/agrimac/production_web_2026-12-22c.sql`: 14/14 lệnh thành công. KHÔNG chạy lại.
3. Sau khi nhập, web prod (code cũ) vẫn mở bình thường.

Hoàn tác: chép lại mã cũ, rồi chạy `production_web_2026-12-22c_rollback.sql`.

## Đã làm trong mã nguồn

Kiểm tra lại: `tests/dot-3/features.php` (68 ca), `tests/dot-3/report_data.php` (G4), `tests/dot-1/role_matrix.php` (393 ca), `tests/dot-2/features.php` (60 ca), `tests/dot-1/features.php` (61 ca). Lần chạy cuối: 0 sai. Chỉ chạy trên DB bản sao.

| Mục | Đã làm | Việc còn lại |
|---|---|---|
| B6 | CEO phải đổi mật khẩu sau 90 ngày | |
| B10 | `tools/backup.sh`, `tools/restore_test.sh`; đã thử ở local, bản khôi phục giống hệt bản gốc | Đặt cron, nơi lưu ngoài máy chủ, staging |
| B11 | Bỏ header X-Powered-By, chặn chạy PHP trong `uploads/` | Header Server do hosting đặt; quét ZAP cần staging |
| C8 | FAQPage chỉ khi có hỏi đáp hiển thị | |
| C12 | Bài hướng dẫn `/bai-viet`, trang hãng `/thuong-hieu/{hãng}` | Viết bài |
| D1 | Loại sản phẩm, ảnh chia sẻ, canonical, noindex, từ khoá, alt từng ảnh, video, PDF, sản phẩm liên quan, duyệt SEO | |
| D2, D3 | Noindex cho chuyên mục; tiêu đề, mô tả SEO cho trang chủ và trang nội dung | |
| D4 | Mẫu thông số cho máy, phụ tùng, dầu mỡ | Chủ sở hữu duyệt danh sách trường |
| D5 | Phụ tùng theo model: `/phu-tung-cho/{model}` | Nhập model cho phụ tùng |
| D6 | Nháp, Chờ duyệt, Hẹn giờ, Đã đăng, Ẩn. Chỉ CEO đăng | |
| D7 | Lịch sử giá | |
| D9, E4 | Ảnh mới: tên không dấu, bản thu nhỏ, srcset | WebP cần GD trên máy chủ hỗ trợ; ảnh cũ giữ nguyên |
| D10 | Chuyển hướng 301, danh sách link hỏng: `/agrimac/redirects` | |
| D11 | Thứ tự chuyên mục ở trang chủ, ẩn chuyên mục trống | |
| E2, E3 | CSS 1.858 KB → 281 KB (gzip 43 KB) | Chưa đo Lighthouse |
| E6 | Cache ảnh, font, css, js trong `.htaccess`; đã thử trên Apache | Tên miền ảnh riêng: điền `imageUrl` trong `common/config/params.php` |
| E7 | GA4 tải không chặn hiển thị | jQuery giữ lại vì Yii và script hiện tại còn dùng |
| F3 | view_item, add_to_cart, begin_checkout | Kiểm bằng DebugView khi có mã GA4 |
| F4 | Trạng thái hàng, video, PDF, sản phẩm liên quan | |
| F5 | `/dai-ly`, chỉ hiện đại lý được bật "Hiện trên web" | Xin phép từng đại lý |
| F7 | Đánh giá theo serial, duyệt ở `/agrimac/reviews` | |
| F8 | So sánh 2–3 sản phẩm, đặt lịch xem máy | Trả góp: cần đối tác và điều kiện thật |
| G2 | Nhắc đơn quá 3 ngày cho người phụ trách, hiện trong CMS | Chốt số ngày; chưa gửi ra ngoài CMS |
| G3 | Kiểm số điện thoại, email, mã số thuế, số lượng, giá thấp hơn giá vốn | |
| G4 | 40 đơn giả qua đúng luồng nghiệp vụ, 28 đơn đã giao; báo cáo khớp số tính lại theo từng ngày | |
| G6 | Sản phẩm: tìm, lọc, phân trang, xuất CSV | |

## Chưa làm, cần chủ sở hữu

- A7: giữ hay gỡ phần sàn cũ. B9: tên miền admin, api, ảnh (DNS). C11: tài khoản Google. F9: cổng đại lý. G5: kênh Zalo hoặc email và nội dung tin.
- Khoá 6 tài khoản super admin thử nghiệm.
- Trạng thái "đặt trước" của sản phẩm chưa có.
- Mật khẩu email nằm trong `frontend/config/main.php` và `console/config/main.php`: nên đổi và chuyển ra ngoài mã nguồn.

## Đưa mã lên máy chủ

1. Chép mã. Không chép `common/config/db.php` của máy local, `common/config/debug.flag`, `tests/`. DB không cần chạy thêm lệnh nào.
2. Nếu sửa CSS hoặc class trong view: chạy `php yii web-release/css` ở local rồi mới chép.
3. Kiểm tra: trang chủ, SP06002, form báo giá, đăng nhập CMS, `/sitemap.xml`.

## B10: sao lưu hằng ngày

Để tài khoản DB trong `~/.my.cnf` (chmod 600). Thêm cron 2 giờ sáng:

    0 2 * * * DB_NAME=<tên DB> UPLOADS=<đường dẫn>/backend/web/uploads DEST=$HOME/backup_1kho OFFSITE='<lệnh chép {} ra ngoài>' <đường dẫn>/tools/backup.sh

Thử khôi phục: `tools/restore_test.sh <file db_*.sql.gz> <tên DB mới>`. Trên cPanel phải tạo DB qua giao diện, nên script này dùng cho máy local hoặc staging.

## Đơn web trừ kho (23/12/2026)

- Xác nhận đơn (hoặc chuyển thẳng sang Đang giao, Đã mua) thì trừ tồn kho một lần, có phiếu XK ghi "Đơn web #...". Thiếu tồn thì báo lỗi, đơn giữ nguyên.
- Hủy đơn hoặc đưa về Chờ xử lý: tự nhập lại kho (phiếu NK). Hoàn tiền: chỉ cộng tồn khi chọn "Đã nhận lại".
- Kinh doanh xem và xử lý được đơn web. Hoàn tiền vẫn chỉ CEO.
- DB: `docs/agrimac/production_web_2026-12-23.sql` (thêm cột `stock_voucher.market_order_id`), phải có trước khi chép mã mới. Hoàn tác: file `_rollback.sql` cùng tên, sau khi chép lại mã cũ.
- Kiểm tra lại: `tests/dot-3/cart_order.php` (40 ca), chạy trên DB bản sao.
