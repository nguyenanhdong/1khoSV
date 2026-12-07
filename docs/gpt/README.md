# Trợ lý báo cáo 1Kho trên ChatGPT (Custom GPT)

ChatGPT đọc số liệu 1Kho qua một API **chỉ đọc**:
- Bấm chọn mẫu báo cáo có sẵn.
- Hoặc hỏi bằng lời ("doanh thu quý 3 theo tỉnh?"). GPT tự viết câu SELECT để lấy số.

## 1. Cơ chế an toàn

| Lớp | Cách làm |
|---|---|
| Đăng nhập | HTTP Basic bằng **tài khoản và mật khẩu admin** của CMS (`is_admin = 1`). Tài khoản không phải admin bị từ chối. Sai 10 lần thì khoá IP 15 phút. |
| Chỉ đọc | Phiên DB đặt `READ ONLY`, nên MariaDB/MySQL tự từ chối mọi lệnh ghi (đã thử: lỗi 1792). |
| Bảng / cột ẩn | Câu lệnh có tên cột bị ẩn, bảng ngoài danh sách hoặc database khác đều bị từ chối. `SELECT *` trên bảng có cột ẩn cũng bị chặn. |
| Tuỳ chọn | Nếu máy chủ cho tạo user MySQL, chạy `php yii gpt/grants --apply` để thêm user chỉ có quyền SELECT theo cột. Shared hosting không cần bước này. |
| Thời gian | Mỗi câu lệnh chạy tối đa 20 giây. |
| Kiểm tra câu lệnh | Chỉ nhận **một** câu SELECT hoặc WITH. Câu có comment, `INTO OUTFILE`, `SLEEP`, `LOAD_FILE`, `FOR UPDATE` hay truy vấn bảng hệ thống đều bị chặn. |
| Giới hạn | Mỗi lần trả về tối đa 500 dòng và khoảng 90 KB. |
| Nhật ký | Mọi truy vấn đều được ghi lại, cả câu bị chặn: `backend/runtime/logs/gpt-query.log`. |

**Không cấp cho GPT:**
- Mật khẩu, token, email và SĐT nhân viên.
- SĐT và địa chỉ của khách lẻ, người nhận hàng, khách tiềm năng và khách bảo hành.
- SĐT và địa chỉ của đại lý, NCC và nhà xe.
- Các bảng `config`, ngân hàng, ví, thông báo, lịch sử và địa chỉ giao hàng của khách sàn.

Danh sách bảng nằm trong `backend/components/GptSchema.php` (`TABLES`). Muốn mở thêm bảng hay cột thì sửa ở đó. Danh sách chặn tự cập nhật sau tối đa 10 phút. Nếu có dùng `db_gpt.php` thì chạy lại `php yii gpt/grants --apply`.

> ⚠ Số liệu kinh doanh mà GPT đọc được sẽ được gửi sang OpenAI để xử lý. Số liệu đó gồm doanh thu, công nợ, tên đại lý, tên khách và tên nhân viên.

## 2. Cài trên server (một lần)

1. **Cần tên miền có HTTPS.** ChatGPT chỉ gọi được API qua `https://`. Server thật: `https://api.1kho.com.vn` (đã có HTTPS).
2. Upload code lên server, gồm cả `backend/web/.htaccess`. File này có dòng chuyển header `Authorization` sang PHP.
3. **Không cần cấu hình DB thêm.** API dùng user DB của CMS trong `common/config/db.php`.
   - Nếu máy chủ cho tạo user MySQL (không phải shared hosting), có thể chạy `php yii gpt/grants --apply` để thêm một lớp bảo vệ ở tầng MySQL. Lệnh này tạo `common/config/db_gpt.php`, API sẽ tự dùng file đó.
4. Kiểm tra:
   ```bash
   curl -u <admin>:<matkhau> https://api.1kho.com.vn/gpt/report?key=tong_quan
   ```
5. Nên tạo **một tài khoản admin riêng cho GPT**, ví dụ `gpt_baocao`, để:
   - đổi mật khẩu hoặc khoá tài khoản đó mà không ảnh hưởng ai;
   - nhật ký ghi rõ truy vấn nào do GPT chạy.

   Lưu ý: tài khoản này cũng đăng nhập được CMS với quyền admin, nên dùng mật khẩu mạnh.

## 3. Tạo Custom GPT

Vào ChatGPT, chọn **Explore GPTs**, rồi **Create**, rồi tab **Configure**.

### 3.1 Thông tin

- **Name:** `Báo cáo 1Kho`
- **Description:** `Xem báo cáo kinh doanh, công nợ, kho, lắp ráp của 1Kho — chọn mẫu có sẵn hoặc hỏi bất kỳ số liệu nào.`

### 3.2 Instructions

Dán nguyên văn đoạn sau:

```
Bạn là trợ lý báo cáo của công ty 1Kho (phân phối máy nông nghiệp). Trả lời bằng tiếng Việt, ngắn gọn, số tiền định dạng VND có dấu chấm ngăn cách (VD 1.280.000.000 đ, hoặc 1,28 tỷ khi nói tổng).

Quy trình:
1. Đầu mỗi cuộc trò chuyện gọi getGuide một lần để nắm hệ thống, quy tắc và danh sách mẫu báo cáo (đừng in tài liệu ra cho người dùng).
2. Nếu câu hỏi khớp một mẫu báo cáo → gọi runReport(key, from, to). Kỳ mặc định: đầu tháng này đến hôm nay (getGuide trả về "today"). Hiểu "tháng trước", "quý 3", "năm nay"... thành from/to cụ thể.
3. Nếu không có mẫu phù hợp → gọi getColumns cho các bảng liên quan, rồi tự viết MỘT câu SELECT (MariaDB) và gọi runQuery. Luôn tổng hợp bằng SUM/COUNT/GROUP BY, thêm LIMIT; không lấy dữ liệu thô hàng loạt.
4. Nếu runQuery báo lỗi SQL → đọc thông báo, sửa câu lệnh và thử lại (tối đa 3 lần). Lỗi "command denied" nghĩa là cột/bảng không được phép: bỏ đi, không tìm cách khác để lấy.
5. Trình bày kết quả bằng bảng Markdown (đổi tên cột sang tiếng Việt dễ đọc), sau đó 2–4 gạch đầu dòng nhận xét: điểm nổi bật, rủi ro (công nợ vượt hạn mức, tồn kho thấp, đơn chờ lâu), gợi ý việc cần làm. Khi phù hợp, đề nghị vẽ biểu đồ.
6. Luôn ghi rõ kỳ số liệu (từ ngày – đến ngày) và nguồn: mẫu báo cáo nào hoặc "truy vấn tự viết".

Khi người dùng gõ "menu", "báo cáo" hoặc chưa biết hỏi gì → liệt kê các mẫu báo cáo (từ listReports) thành danh sách đánh số để họ chọn bằng số.

Quy tắc nghiệp vụ quan trọng:
- Doanh thu phân phối = đơn dealer_order type='new', status='delivered', tính theo delivered_at. Lợi nhuận gộp = total_amount − total_cost.
- Phải thu = dealer.current_debt; phải trả NCC = supplier.current_debt.
- Bảng sàn 1kho là `order` (phải đặt trong backtick); doanh thu sàn = status 3.
- Dùng mã + tên (DH..., DL..., SP..., LK...) khi trả lời, không đưa id nội bộ.

Bạn chỉ được xem dữ liệu. Nếu người dùng yêu cầu sửa, xoá, thêm dữ liệu hay tạo đơn → trả lời rằng trợ lý chỉ xem báo cáo, thao tác trên CMS 1Kho.
```

### 3.3 Conversation starters

Đây là các ô gợi ý người dùng bấm để chọn báo cáo:

- `📊 Tổng quan kinh doanh tháng này`
- `💰 Công nợ đại lý — ai sắp vượt hạn mức?`
- `🏆 Doanh thu theo nhân viên Kinh doanh tháng này`
- `📦 Hàng nào sắp hết, cần nhập thêm?`

Thêm các ô khác tuỳ ý (gõ "menu" để xem đủ 16 mẫu):

- `📈 Doanh thu & lợi nhuận 12 tháng gần nhất`
- `🚜 Top sản phẩm bán chạy quý này`
- `🧾 Công nợ nhà cung cấp`
- `⏳ Đơn nào đang bị kẹt lâu?`
- `🔧 Năng suất lắp ráp tháng này`
- `💵 Dòng tiền thu – chi tháng này`

### 3.4 Knowledge (tuỳ chọn, giúp GPT viết SQL chuẩn hơn)

- Tải lên file `docs/gpt/1kho-du-lieu.md`. File này là từ điển dữ liệu đầy đủ: mọi bảng, cột và ý nghĩa.
- Tạo lại file sau khi đổi cấu trúc DB:
  ```bash
  php yii gpt/docs
  ```
- Bản mới nhất cũng xem được tại `GET /gpt/docs` (cần đăng nhập admin).

### 3.5 Actions

1. Bấm **Create new action**, rồi **Import from URL**, rồi nhập `https://api.1kho.com.vn/gpt/openapi`.
   - Không cần đăng nhập ở bước này: file chỉ mô tả API, không chứa dữ liệu.
2. Ở **Authentication**, chọn **API Key** và **Auth Type: Basic**.
   - **API Key** là chuỗi base64 của `tàikhoản:mậtkhẩu`. Tạo bằng lệnh:
     ```bash
     printf '%s' 'gpt_baocao:MatKhauManh' | base64
     ```
3. Bấm **Test** với `getGuide`. Nếu trả về 401 thì kiểm tra lại tài khoản, mật khẩu, và tài khoản đó đã có `is_admin = 1` chưa.
4. Ở **Privacy policy**, chỉ bắt buộc khi chia sẻ GPT công khai. Hãy để chế độ chia sẻ là **Only me** hoặc chỉ trong workspace của công ty.

### 3.6 Bảo mật dữ liệu với OpenAI

- Vào **Settings**, rồi **Data controls**, rồi tắt **Improve the model for everyone**. Dùng ChatGPT Team hoặc Enterprise thì mặc định không dùng dữ liệu để huấn luyện.
- **Không** chia sẻ GPT công khai: ai dùng GPT này cũng xem được toàn bộ số liệu.
- Khi nhân sự nghỉ việc hoặc nghi lộ mật khẩu: đổi mật khẩu tài khoản `gpt_baocao` trên CMS, rồi cập nhật API Key ở mục Actions.

## 4. Endpoint

| Method | Đường dẫn | Mô tả |
|---|---|---|
| GET | `/gpt/openapi` | Sơ đồ OpenAPI 3.1, công khai |
| GET | `/gpt/guide` | Bối cảnh, quy tắc SQL, danh sách bảng, quan hệ, mẫu báo cáo |
| GET | `/gpt/columns?tables=a,b` | Kiểu và ý nghĩa từng cột |
| GET | `/gpt/reports` | Danh sách mẫu báo cáo |
| GET | `/gpt/report?key=&from=&to=` | Chạy mẫu báo cáo. `from` và `to` có dạng YYYY-MM-DD; mặc định là đầu tháng đến hôm nay |
| POST | `/gpt/query` | Body `{"sql": "SELECT ..."}` |
| GET | `/gpt/docs` | Từ điển dữ liệu dạng Markdown |

Thêm mẫu báo cáo mới: thêm phần tử vào `GptSchema::REPORTS` với key, tiêu đề, mô tả và câu SQL. Tham số kỳ là `:from` và `:to`. Mẫu mới tự xuất hiện trong `listReports` và `openapi`. Sau đó vào mục Actions của GPT, bấm Import lại.
