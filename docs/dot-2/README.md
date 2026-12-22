# Đợt 2: tình trạng ngày 22/12/2026

Quy ước: "Prod" là DB `gekbhbrchosting_1khosv`. Mã nguồn chỉ có ở máy local, chưa commit, chưa đẩy lên.

## Đã làm trên DB prod

1. Sao lưu 33 bảng thành `bak1222_*` ngay trong DB, số dòng khớp bảng gốc.
2. Chạy `production_web_2026-12-22.sql` và `production_web_2026-12-22b.sql` (gộp một lần, 39/39 lệnh thành công).
3. Chạy `production_noi_dung_2026-12-22.sql`: nội dung 5 trang gioi-thieu, chinh-sach-doi-tra, chinh-sach-bao-hanh, chinh-sach-bao-mat, dieu-khoan.

4. Đã xoá dữ liệu demo (`production_don_demo_1_sao_luu.sql`, `production_don_demo_2_xoa.sql`): còn SP06002 và chuyên mục Máy cày, đã có alias. Dữ liệu cũ nằm ở `bak1222_*`. Giữ bảng này tới khi chắc không cần lấy lại.

KHÔNG chạy lại các file này trên prod. Hoàn tác: `*_rollback.sql`; nội dung cũ ở `bak1222_config`.

## Chưa chạy, chờ chốt

- Khoá 6 tài khoản super admin thử nghiệm.

## Mã nguồn đã xong ở local

| Mục | Nội dung | Kiểm tra lại |
|---|---|---|
| B6 | Khoá 15 phút sau 5 lần sai, hết phiên sau 8 giờ không thao tác, xác thực hai lớp tự bật ở `/agrimac/security` | `tests/dot-2/features.php` |
| B7 | Nhật ký thao tác, giá trị trước và sau, chỉ CEO xem: `/agrimac/audit` | như trên |
| B8 | Chặn POST từ trang khác (`SameOriginGuard`), cookie SameSite | như trên |
| C7 | `/san-pham/{alias}`, `/danh-muc/{alias}`; URL cũ chuyển 301 một bước | như trên |
| C8 | JSON-LD Organization, WebSite | như trên |
| C10 | Tìm theo tên, mã, model, thương hiệu, mô tả, không dấu | như trên |
| D1, D7 | Bảng thông số, hỏi đáp, "Liên hệ" thay giá, cảnh báo bán dưới giá vốn | như trên |
| D8 | Nhập, xuất CSV: xem trước, báo lỗi từng dòng, ghi nhật ký | `/agrimac/product-import` |
| E5 | favicon 270 KB → 3,5 KB | |
| F1, F2 | Form báo giá vào CRM, nút gọi và Zalo nổi | như trên |
| F3 | Sự kiện click_call, click_zalo, generate_lead (chưa kiểm bằng DebugView) | |
| F6 | `/tra-cuu-bao-hanh`, không lộ thông tin khách | như trên |
| Bảo mật | Tải file chỉ nhận ảnh, MP4, PDF thật; tắt YII_DEBUG, Gii chỉ mở ở localhost | như trên |

G1 (chặn xuất khi thiếu tồn) và nhắc đơn quá 3 ngày trên trang tổng quan đã có sẵn từ trước.

## Phần còn lại

Xem `docs/dot-3/README.md`.

## Đưa mã lên máy chủ

1. Chép mã. Không chép `common/config/debug.flag`, `tests/`.
2. DB đã có cấu trúc, không chạy lại SQL. Alias của sản phẩm và chuyên mục còn lại đã có sẵn.
3. Nhân viên sẽ phải đăng nhập lại. Kiểm tra trang chủ, một sản phẩm, form báo giá, đăng nhập CMS.
4. Mất điện thoại xác thực: `php yii web-release/reset2fa <username> --apply`.
