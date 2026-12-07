# 1Kho – Tài liệu dữ liệu cho trợ lý báo cáo

## Bối cảnh
- Công ty phân phối máy nông nghiệp (máy cày, máy kéo...) và linh kiện; tiền tệ VND, số tiền lưu là số nguyên đồng (BIGINT). Múi giờ Việt Nam.
- Hai mảng dữ liệu: (1) Hệ thống phân phối "1Kho CMS" — bán cho đại lý / khách lẻ, lắp ráp, kho, công nợ, bảo hành (bảng dealer_*, stock_*, supplier_*, part*, warranty*, crm_*, commission*). (2) Sàn 1kho — khách mua qua app (bảng `order`, order_product, agent, user, voucher).
- 3 bộ phận: Kinh doanh (bán hàng, tạo/duyệt đơn, nhập số liệu kho, công nợ đại lý & nhà cung cấp), Kho vận (xuất/nhập kho, gửi nhà xe), Lắp ráp (lắp máy từ linh kiện). CEO xem báo cáo.
- Doanh thu phân phối = SUM(dealer_order.total_amount) với type = 'new' AND status = 'delivered', lọc theo delivered_at. Lợi nhuận gộp = total_amount − total_cost.
- Phải thu = SUM(dealer.current_debt) (status = 1). Phải trả nhà cung cấp = SUM(supplier.current_debt) (status = 1).
- Giá trị tồn kho máy = SUM(product.quantity_in_stock × product.cost_price) với is_delete = 0; linh kiện = SUM(part.stock × part.cost_price) với status = 1.
- Tiền đã thu theo đơn: dealer_order_payment (voided_at IS NULL). Thu chung không gắn đơn: dealer_ledger type = 'credit' AND order_id IS NULL.
- Mã hiển thị: đơn DHyyyyNNN (dealer_order.code), đại lý DLxxx (dealer.code), sản phẩm SPxxxxx (product.code), linh kiện LKxxx (part.code), NCC NCCxx (supplier.code). Khi trả lời hãy dùng mã và tên, không dùng id nội bộ.

## Quy tắc truy vấn
- Chỉ một câu SELECT (hoặc WITH ... SELECT). Không dấu ; giữa câu, không comment (--, #, /* */). Mọi lệnh ghi đều bị từ chối.
- CSDL MariaDB 10.4 (cú pháp MySQL): có CTE (WITH), window function, DATE_FORMAT, TIMESTAMPDIFF, GROUP_CONCAT.
- Tối đa 500 dòng mỗi lần: hãy GROUP BY / SUM / LIMIT thay vì lấy dữ liệu thô.
- Chỉ dùng bảng / cột có trong tài liệu; cột bị ẩn (mật khẩu, SĐT khách lẻ...) không truy cập được. Với employee, auth_assignment, dealer_order, dealer, supplier, carrier, crm_lead, warranty, warranty_claim, product, category, district, agent, user, product_review: KHÔNG dùng SELECT * — liệt kê tên cột.
- Lỗi "command denied" = bảng / cột không được phép: bỏ cột đó rồi chạy lại, không thử cách khác để lấy.
- Bảng `order` phải đặt trong dấu backtick.
- Luôn loại bản ghi đã xoá / huỷ khi tính tổng: product.is_delete = 0, dealer_order.status <> 'cancelled', phiếu thu / phiếu chi voided_at IS NULL.

## Mẫu báo cáo có sẵn (gọi runReport với key)

| key | Báo cáo | Nội dung |
|---|---|---|
| `tong_quan` | Tổng quan kinh doanh | Doanh thu, lợi nhuận gộp, số đơn trong kỳ; phải thu đại lý, phải trả NCC, giá trị tồn kho, đơn đang xử lý (hiện tại). |
| `doanh_thu_theo_thang` | Doanh thu & lợi nhuận theo tháng | Doanh thu phân phối, lợi nhuận gộp, số đơn từng tháng trong kỳ (nên chọn kỳ 12 tháng). |
| `doanh_thu_theo_dai_ly` | Doanh thu theo đại lý / khách | Xếp hạng đại lý (và khách lẻ) theo doanh thu trong kỳ, kèm dư nợ hiện tại. |
| `hieu_suat_kinh_doanh` | Hiệu suất nhân viên Kinh doanh | Số đơn, doanh thu, lợi nhuận, hoa hồng của từng nhân viên Kinh doanh trong kỳ; số khách tiềm năng đang theo. |
| `san_pham_ban_chay` | Sản phẩm / linh kiện bán chạy | Số lượng, doanh thu, lợi nhuận ước tính (theo giá vốn hiện tại) của từng mặt hàng bán trong kỳ. |
| `cong_no_dai_ly` | Công nợ đại lý (phải thu) | Dư nợ hiện tại, hạn mức, % sử dụng hạn mức, lần thu tiền gần nhất của từng đại lý. |
| `cong_no_nha_cung_cap` | Công nợ nhà cung cấp (phải trả) | Số đang nợ từng NCC, giá trị nhập và số đã trả trong kỳ. |
| `canh_bao_ton_kho` | Cảnh báo tồn kho thấp | Máy và linh kiện có tồn ≤ tồn tối thiểu (cần nhập thêm). |
| `gia_tri_ton_kho` | Giá trị tồn kho | Tồn kho và giá trị tồn (theo giá vốn) theo danh mục máy và nhóm linh kiện. |
| `don_dang_xu_ly` | Đơn đang xử lý / bị kẹt | Đơn chưa hoàn thành, đang ở bước nào và đã chờ bao nhiêu ngày (hiện tại, không theo kỳ). |
| `nhap_xuat_kho` | Nhập – xuất kho trong kỳ | Tổng số phiếu, số lượng, giá trị theo loại phiếu và lý do. |
| `nang_suat_lap_rap` | Năng suất lắp ráp | Theo thợ: số đơn, số máy lắp xong, tổng / trung bình thời gian lắp mỗi máy trong kỳ. |
| `bao_hanh` | Bảo hành & khiếu nại | Khiếu nại phát sinh trong kỳ theo sản phẩm và trạng thái xử lý. |
| `crm_pipeline` | Pipeline khách tiềm năng (CRM) | Số khách tiềm năng và giá trị dự kiến theo giai đoạn và nhân viên Kinh doanh (hiện tại). |
| `don_san_1kho` | Đơn hàng sàn 1kho | Đơn khách mua qua app trong kỳ theo trạng thái (0 chờ xác nhận, 1 đã xác nhận, 2 đang giao, 3 đã mua, 4 hoàn tiền, 5 huỷ). |
| `dong_tien` | Dòng tiền thu – chi | Tiền thu từ đại lý (phiếu thu theo đơn + thu chung) và tiền chi (trả NCC, hoa hồng) theo hình thức trong kỳ. |

## Quan hệ giữa các bảng
- dealer_order.dealer_id → dealer.id
- dealer_order.sale_id / delivery_id / assembler_id / created_by → employee.id
- dealer_order.carrier_id → carrier.id
- dealer_order.claim_id → warranty_claim.id
- dealer_order.lead_id → crm_lead.id
- dealer_order_item.order_id → dealer_order.id; product_id → product.id (item_type = product); part_id → part.id (item_type = part)
- dealer_order_part.order_id → dealer_order.id; part_id → part.id
- dealer_order_payment.order_id → dealer_order.id
- dealer_order_log.order_id → dealer_order.id; employee_id → employee.id
- dealer_ledger.dealer_id → dealer.id; order_id → dealer_order.id
- dealer.province_id → province.id; sale_id → employee.id
- commission.order_id → dealer_order.id; employee_id → employee.id
- stock_voucher.supplier_id → supplier.id; order_id → dealer_order.id
- stock_voucher_item.voucher_id → stock_voucher.id; item_id → product.id hoặc part.id theo item_type
- supplier_ledger.supplier_id → supplier.id; voucher_id → stock_voucher.id; payment_id → supplier_payment.id; return_id → supplier_return.id
- supplier_return_item.return_id → supplier_return.id
- product.category_id → category.id; product.supplier_id → supplier.id
- part.category_id → part_category.id
- product_bom.product_id → product.id; part_id → part.id
- warranty.product_id → product.id; order_id → dealer_order.id; dealer_id → dealer.id
- warranty_claim.warranty_id → warranty.id
- crm_lead.sale_id → employee.id; dealer_id → dealer.id; product_id → product.id
- auth_assignment.user_id → employee.id
- `order`.user_id → user.id; agent_id → agent.id; voucher_id → voucher.id
- order_product.order_id → `order`.id; product_id → product.id
- district.province_id → province.id

## Danh mục

### `province`
Tỉnh / thành phố.

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) |  |
| province_name | varchar(50) |  |

### `district`
Quận / huyện, thuộc province.

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(10) |  |
| district_name | varchar(50) |  |
| province_id | int(2) |  |

## Sản phẩm

### `category`
Danh mục sản phẩm dạng cây (parent_id = danh mục cha). is_delete = 1 là đã xoá.

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) |  |
| name | varchar(255) |  |
| status | tinyint(1) | Trạng thái: 1: Active / 0: Inactive |
| parent_id | int(11) | Loại danh mục: 0: Danh mục cha / > 0: Id danh mục cha |
| is_delete | tinyint(1) | 1: Đã xoá / 0: Chưa xoá |
| sort_order | int(11) | sort_order dùng cho thứ tự category con |
| show_in_header | tinyint(1) |  |
| show_in_home | tinyint(1) |  |
| home_position | int(11) | dùng cho thứ tự block category cha ở trang chủ |

### `product`
Sản phẩm / máy (dùng chung cho CMS phân phối và sàn 1kho). Mã hiển thị = code (SPxxxxx). Tồn kho máy = quantity_in_stock. is_delete = 1 là đã xoá — luôn lọc is_delete = 0.

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) |  |
| code | varchar(30) | Mã sản phẩm, VD: SP00015 (tự sinh theo id khi tạo mới) |
| name | varchar(255) | Tên sản phẩm |
| category_id | int(11) | Ngành hàng (id bảng category) |
| supplier_id | int(11) | Nhà cung cấp máy (supplier.id), NULL nếu tự lắp ráp |
| create_at | timestamp |  |
| price | bigint(20) | Giá bán — Giá bán lẻ niêm yết. |
| price_discount | bigint(20) | Giá khuyến mại |
| price_dealer | bigint(20) | Giá bán cho đại lý (giá chung mọi đại lý); 0 = chưa có, khi tạo đơn dùng giá bán lẻ |
| unit | varchar(10) | Đơn vị tính: Cái / Bộ |
| cost_price | bigint(20) | Giá vốn / 1 máy (nhập nguyên chiếc hoặc tổng BOM) |
| source_type | enum('import','assembly','both') | import = nhập nguyên chiếc, assembly = tự lắp từ linh kiện, both = cả hai. |
| horsepower | smallint(6) | Công suất (HP) |
| drive_type | varchar(10) | Hệ dẫn động: 2WD / 4WD |
| specs | varchar(255) | Mô tả thông số ngắn, VD: 34HP · 4WD · 1450kg |
| quantity_in_stock | int(11) | Số lượng trong kho hàng. Mỗi lần mua sẽ trừ đi 1 — Tồn kho máy hiện tại. |
| min_stock | int(11) | Ngưỡng cảnh báo sắp hết hàng |
| origin | varchar(255) | Xuất xứ |
| state | tinyint(1) | Tình trạng sản phẩm: 1: Mới / 2: Đã sử dụng |
| weight | float | Cân nặng |
| width | float | Chiều rộng (cm) |
| height | float | Chiều cao (cm) |
| length | float | Chiều dài (cm) |
| fee_ship | bigint(20) | Phí vận chuyển (Tính theo cân nặng) |
| is_highlight | tinyint(1) | Là sản phẩm nổi bật: 1: YES / 0: NO |
| status | tinyint(1) | Trạng thái sản phẩm: 0: Không hoạt động (Inactive) / 1: Hoạt động (active) |
| star | tinyint(1) | Số sao đánh giá trung bình |
| total_rate | int(11) | Tổng lượt đánh giá |
| total_rate_point | int(11) | Tổng điểm đánh giá |
| view_count | int(11) | Số lượt xem sản phẩm (Dùng để sort sản phẩm phổ biến, thống kê) |
| quantity_sold | int(11) | Số lượng đã bán (Dùng để sort sản phẩm bán chạy + hiển thị tại chi tiết sản phẩm) |
| agent_id | int(11) | Mã đại lý |
| is_delete | tinyint(1) |  |

### `part_category`
Nhóm linh kiện.

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) | Khoá chính |
| name | varchar(100) | Tên nhóm: Động cơ, Hộp số, Thủy lực, Thân máy, Lốp & Bánh, Điện, Lọc, Làm mát... |
| sort_order | int(11) | Thứ tự hiển thị |
| status | tinyint(1) | 1: hiển thị / 0: ẩn |

### `part`
Linh kiện lắp ráp / thay thế (mã LKxxx). Tồn kho = stock, giá vốn = cost_price (theo phiếu nhập gần nhất). status = 1 đang dùng.

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) | Khoá chính |
| code | varchar(20) | Mã linh kiện, VD: LK001 |
| name | varchar(255) | Tên linh kiện |
| category_id | int(11) | Nhóm linh kiện (part_category.id) |
| supplier_id | int(11) | Nhà cung cấp mặc định (supplier.id) |
| unit | varchar(20) | Đơn vị tính: cái, bộ... |
| cost_price | bigint(20) | Giá vốn hiện tại / 1 đơn vị (cập nhật theo phiếu nhập gần nhất) |
| stock | int(11) | Số lượng tồn kho |
| min_stock | int(11) | Ngưỡng cảnh báo sắp hết |
| status | tinyint(1) | 1: đang dùng / 0: ngừng |
| created_at | timestamp | Ngày tạo |

### `product_bom`
Định mức linh kiện (BOM): 1 máy product_id cần qty linh kiện part_id.

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) | Khoá chính |
| product_id | int(11) | Máy thành phẩm (product.id) |
| part_id | int(11) | Linh kiện (part.id) |
| qty | int(11) | Số lượng linh kiện cho 1 máy |

## Nhân sự

### `employee`
Tài khoản nhân viên CMS. Tên hiển thị = fullname. Vai trò xem auth_assignment.

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) |  |
| fullname | varchar(100) |  |
| create_date | int(11) |  |
| is_active | int(11) | 1:active / 0: banned |
| last_update | timestamp |  |
| last_login | datetime | Thời điểm đăng nhập gần nhất |
| can_use_app | tinyint(1) | 1: được dùng app di động (Sale, giao hàng) / 0: chỉ dùng CMS |
| is_admin | int(11) | 1 = CEO / quản trị. |
| username | varchar(30) |  |

### `auth_assignment`
Vai trò của nhân viên: item_name = sale (Kinh doanh) / delivery (Kho vận) / assembly (Lắp ráp). employee.is_admin = 1 là CEO / quản trị.

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| item_name | varchar(64) | tên item |
| user_id | int(11) |  |

### `commission`
Hoa hồng phát sinh khi đơn bán hoàn thành: role sale (Kinh doanh phụ trách) / delivery (nhân viên kho đi gửi hàng). amount = base_amount × rate%.

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) | Khoá chính |
| order_id | int(11) | Đơn hàng (dealer_order.id) |
| employee_id | int(11) | Nhân viên hưởng (employee.id) |
| role | enum('sale','delivery') | Vai trò hưởng hoa hồng |
| base_amount | bigint(20) | Doanh thu làm căn cứ tính |
| rate | decimal(5,2) | Tỉ lệ % áp dụng (lấy từ config lúc tính) |
| amount | bigint(20) | Tiền hoa hồng = base_amount × rate / 100 |
| period | char(7) | Kỳ lương YYYY-MM |
| is_paid | tinyint(1) | 1: đã chi trả |
| paid_at | datetime | Ngày chi trả |
| created_at | timestamp | Ngày tính |

### `commission_payout`
Phiếu chi trả hoa hồng cho nhân viên.

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) | Khoá chính |
| employee_id | int(11) | Nhân viên nhận (employee.id) |
| role | enum('sale','delivery') | Loại hoa hồng được chi |
| amount | bigint(20) | Số tiền chi |
| method | varchar(30) | Chuyển khoản / Tiền mặt / Cộng vào lương |
| note | varchar(300) | Số chứng từ / kỳ lương |
| paid_at | date | Ngày chi |
| created_by | int(11) | Người lập phiếu chi (employee.id) |
| created_at | timestamp | Thời điểm lập |

## Đại lý & công nợ

### `dealer`
Đại lý phân phối (mã DLxxx). current_debt = dư nợ hiện tại (phải thu), credit_limit = hạn mức nợ, total_purchase = tổng đã mua. status = 1 đang hoạt động.

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) | Khoá chính |
| code | varchar(20) | Mã đại lý, VD: DL001 |
| name | varchar(255) | Tên đại lý |
| contact_name | varchar(255) | Người liên hệ |
| province_id | int(11) | Tỉnh/thành (province.id) |
| tax_code | varchar(20) | Mã số thuế (xuất hoá đơn) |
| level | enum('gold','silver','bronze') | Cấp đại lý: gold = Vàng, silver = Bạc, bronze = Đồng |
| credit_limit | bigint(20) | Hạn mức công nợ tối đa |
| current_debt | bigint(20) | Dư nợ hiện tại (cache = tổng dealer_ledger, cập nhật cùng giao dịch) |
| total_purchase | bigint(20) | Tổng giá trị đã mua (cache) |
| sale_id | int(11) | Sale phụ trách (employee.id) |
| status | tinyint(1) | 1: hoạt động / 0: ngừng |
| created_at | timestamp | Ngày tạo |

### `dealer_ledger`
Sổ công nợ đại lý. amount luôn dương: debit/adjust = tăng nợ, credit = thu tiền, debit_reverse = giảm nợ. balance_after = dư nợ sau giao dịch.

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) | Khoá chính |
| dealer_id | int(11) | Đại lý (dealer.id) |
| type | enum('debit','credit','adjust','debit_reverse') | debit = phát sinh nợ theo đơn, credit = thu tiền, adjust = điều chỉnh / số dư đầu kỳ (tăng nợ), debit_reverse = giảm nợ do sửa công nợ của đơn đã giao |
| amount | bigint(20) | Số tiền (luôn dương; chiều tăng/giảm nợ theo type) |
| balance_after | bigint(20) | Dư nợ sau giao dịch |
| order_id | int(11) | Đơn hàng liên quan (dealer_order.id) |
| method | varchar(30) | Hình thức thu: cash / bank |
| note | varchar(300) | Ghi chú |
| created_by | int(11) | Người ghi sổ (employee.id) |
| created_at | timestamp | Thời điểm ghi sổ |

## Đơn hàng phân phối

### `dealer_order`
Đơn hàng của CMS (mã DH+năm+số). type: new = đơn bán, assembly = đơn lắp ráp (nhập kho máy thành phẩm, không có khách), warranty = đơn bảo hành (xuất linh kiện). Doanh thu ghi nhận khi type = new và status = delivered (theo delivered_at).

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) | Khoá chính |
| code | varchar(20) | Mã đơn, VD: DH2025001 |
| type | enum('new','assembly','warranty') | Loại đơn: new = đơn bán, assembly = đơn lắp ráp (lắp xong nhập kho), warranty = đơn bảo hành (gửi linh kiện thay thế) |
| dealer_id | int(11) | Đại lý đặt hàng (dealer.id); NULL với khách lẻ và đơn lắp ráp |
| customer_type | enum('dealer','retail') | Khách của đơn bán / bảo hành: dealer = đại lý, retail = khách lẻ |
| customer_name | varchar(255) | Tên khách lẻ |
| lead_id | int(11) | Khách tiềm năng nguồn (crm_lead.id) |
| claim_id | int(11) | Phiếu khiếu nại gốc khi type = warranty (warranty_claim.id) |
| status | enum('pending','confirmed','exported','received','assembling','assembled','shipping','delivered','cancelled') | Đơn bán / bảo hành: pending Chờ duyệt → confirmed Chờ xuất kho → exported Chờ gửi hàng → shipping Đang vận chuyển → delivered Khách đã nhận. Đơn lắp ráp: pending → confirmed Chờ xuất linh kiện → exported Chờ nhận linh kiện → received Đã nhận linh kiện → assembling Đang lắp → assembled Chờ nhập kho → delivered Đã nhập kho. cancelled = huỷ |
| total_amount | bigint(20) | Doanh thu (tổng dealer_order_item.line_total) — Giá trị đơn sau chiết khấu (doanh thu khi hoàn thành). |
| subtotal | bigint(20) | Tổng các dòng (đã trừ chiết khấu dòng), trước chiết khấu cuối đơn |
| discount_type | enum('percent','amount') | Kiểu chiết khấu cuối đơn |
| discount_value | decimal(15,2) |  |
| discount_amount | bigint(20) | Số tiền chiết khấu cuối đơn |
| total_cost | bigint(20) | Giá vốn linh kiện (chốt khi gửi lắp ráp) — Giá vốn của đơn (ghi lúc xuất kho). Lợi nhuận gộp = total_amount − total_cost. |
| debt_mode | enum('full','partial','paid') | Hình thức thanh toán: full = ghi nợ cả đơn, partial = nợ một phần, paid = đã thanh toán đủ; NULL = chưa chọn (khi giao xong tự ghi nợ cả đơn) |
| debt_amount | bigint(20) | Số tiền của đơn đang ghi nợ cho đại lý (đã cộng vào dealer.current_debt) — Số còn nợ của đơn = total_amount − tổng phiếu thu còn hiệu lực. |
| debt_recorded | bigint(20) | Số nợ của đơn đã ghi vào sổ công nợ (dealer_ledger / dealer.current_debt); chỉ phát sinh khi đơn đã giao |
| paid_method | varchar(30) | Hình thức trả phần không ghi nợ: Tiền mặt / Chuyển khoản |
| debt_note | varchar(300) | Ghi chú thanh toán / công nợ của đơn |
| debt_updated_at | datetime | Lần sửa công nợ gần nhất |
| debt_updated_by | int(11) | Người sửa công nợ gần nhất (employee.id) |
| sale_id | int(11) | Sale phụ trách (employee.id); đơn lắp ráp là người tạo — Nhân viên Kinh doanh phụ trách (employee.id). |
| created_by | int(11) | Người tạo đơn (employee.id) |
| approved_by | int(11) | KT bán hàng duyệt đơn (employee.id) |
| approved_at | datetime | Thời điểm duyệt |
| assembler_id | int(11) | Người lắp ráp (employee.id) |
| parts_received_at | datetime | Lắp ráp: thời điểm bộ phận lắp ráp nhận linh kiện |
| started_at | datetime | Lắp ráp: thời điểm bắt đầu lắp |
| finished_at | datetime | Lắp ráp: thời điểm lắp xong |
| stocked_at | datetime | Lắp ráp: thời điểm nhập máy thành phẩm vào kho |
| stocked_by | int(11) | Lắp ráp: người nhập kho (employee.id) |
| exporter_id | int(11) | KT xuất kho (employee.id) |
| exported_at | datetime | Thời điểm xuất kho (máy / linh kiện) |
| delivery_id | int(11) | Nhân viên giao hàng (employee.id) — Nhân viên Kho vận đã gửi hàng (employee.id). |
| carrier_id | int(11) | Nhà xe gửi hàng (carrier.id) |
| shipped_at | datetime | Thời điểm gửi hàng cho nhà xe |
| invoice_no | varchar(50) | Số hoá đơn |
| invoice_date | date | Ngày hoá đơn |
| assembly_note | text | Ghi chú lắp ráp |
| note | varchar(500) | Ghi chú đơn hàng |
| cancel_reason | varchar(300) | Lý do huỷ |
| cancelled_at | datetime | Thời điểm huỷ |
| ordered_at | datetime | Ngày đặt hàng |
| delivered_at | datetime | Ngày giao xong |
| receiver_name | varchar(255) | Người nhận hàng tại đại lý |
| received_by | int(11) | Người xác nhận khách đã nhận hàng (employee.id) |
| delivery_note | varchar(500) | Ghi chú giao hàng |
| created_at | timestamp | Ngày tạo bản ghi |
| updated_at | datetime | Ngày cập nhật gần nhất |

### `dealer_order_item`
Dòng hàng của đơn: item_type product (máy, product_id) hoặc part (linh kiện lẻ, part_id). line_total = qty × unit_price − discount_amount.

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) | Khoá chính |
| order_id | int(11) | Đơn hàng (dealer_order.id) |
| item_type | enum('product','part') | Loại dòng: product = máy, part = linh kiện |
| product_id | int(11) | Máy (product.id) khi item_type = product |
| part_id | int(11) | Linh kiện (part.id) khi item_type = part |
| qty | int(11) | Số lượng máy |
| unit_price | bigint(20) | Đơn giá bán / 1 máy |
| discount_type | enum('percent','amount') | Kiểu chiết khấu dòng: percent = %, amount = số tiền |
| discount_value | decimal(15,2) |  |
| discount_amount | bigint(20) | Số tiền chiết khấu của dòng |
| line_total | bigint(20) | Thành tiền = qty × unit_price |

### `dealer_order_part`
Linh kiện thực xuất cho đơn lắp ráp / bảo hành (qty_total, unit_cost = giá vốn lúc xuất).

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) | Khoá chính |
| order_id | int(11) | Đơn hàng (dealer_order.id) |
| order_item_id | int(11) | Dòng sản phẩm dùng linh kiện này (dealer_order_item.id) |
| part_id | int(11) | Linh kiện (part.id) |
| qty_per_unit | int(11) | Số lượng / 1 máy (đơn lắp ráp); đơn bảo hành = số lượng gửi |
| qty_total | int(11) | Tổng số lượng = qty_per_unit × số máy |
| unit_cost | bigint(20) | Giá vốn / 1 đơn vị, chốt tại thời điểm chọn BOM |
| is_picked | tinyint(1) | 1: bộ phận lắp ráp đã nhận linh kiện |
| picked_by | int(11) | Người nhận (employee.id) |
| picked_at | datetime | Thời điểm nhận |

## Đại lý & công nợ

### `dealer_order_payment`
Phiếu thu tiền theo đơn (mã PT...). voided_at khác NULL = phiếu đã huỷ — luôn lọc voided_at IS NULL khi cộng tiền.

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) | Khoá chính |
| code | varchar(20) | Mã phiếu thu: PT + năm + số (VD PT20260001) |
| order_id | int(11) | Đơn hàng (dealer_order.id) |
| dealer_id | int(11) | Đại lý (dealer.id) |
| amount | bigint(20) | Số tiền trả lần này |
| method | varchar(30) | Tiền mặt / Chuyển khoản |
| paid_at | date | Ngày đại lý trả |
| note | varchar(300) | Ghi chú (số UNC, người nộp...) |
| ledger_id | int(11) | Dòng sổ công nợ (dealer_ledger.id) khi trả sau lúc giao hàng |
| created_by | int(11) | Người ghi nhận (employee.id) |
| created_at | timestamp |  |
| voided_at | datetime | Thời điểm huỷ phiếu (NULL = còn hiệu lực) |
| voided_by | int(11) | Người huỷ |
| void_reason | varchar(300) | Lý do huỷ |

## Đơn hàng phân phối

### `dealer_order_log`
Lịch sử chuyển trạng thái đơn (ai làm, lúc nào). from_status = to_status là dòng ghi thanh toán. note chứa "xác nhận thay kho" khi Kinh doanh bấm thay kho.

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) | Khoá chính |
| order_id | int(11) | Đơn hàng (dealer_order.id) |
| from_status | varchar(20) | Trạng thái trước |
| to_status | varchar(20) | Trạng thái sau |
| employee_id | int(11) | Người thao tác (employee.id) |
| note | varchar(300) | Ghi chú |
| created_at | timestamp | Thời điểm chuyển trạng thái |

### `carrier`
Nhà xe vận chuyển (gửi hàng cho khách). is_delete = 1 là đã xoá.

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) | Khoá chính |
| name | varchar(255) | Tên nhà xe |
| note | varchar(500) | Ghi chú |
| is_delete | tinyint(1) | 1: đã xoá (ẩn khỏi danh sách chọn, giữ lịch sử đơn) |
| created_by | int(11) | Người tạo (employee.id) |
| created_at | timestamp | Ngày tạo |
| updated_at | datetime | Ngày cập nhật |

## Kho & nhà cung cấp

### `stock_voucher`
Phiếu kho: NK... = nhập, XK... = xuất. type import/export/adjust/return; reason purchase (mua NCC), assembly_issue (xuất LK lắp ráp), assembly_finish (nhập máy lắp xong), sale (xuất bán), warranty (xuất LK bảo hành), other.

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) | Khoá chính |
| code | varchar(20) | Mã phiếu: NK001 (nhập) / XK001 (xuất) |
| type | enum('import','export','adjust','return') | import = nhập, export = xuất, adjust = kiểm kê điều chỉnh, return = trả NCC |
| reason | enum('purchase','assembly_issue','assembly_finish','sale','warranty','other') | purchase = mua từ NCC, assembly_issue = xuất LK cho lắp ráp, assembly_finish = nhập máy lắp xong, sale = xuất giao đại lý, warranty = xuất LK bảo hành |
| supplier_id | int(11) | Nhà cung cấp (phiếu nhập mua / trả hàng) |
| order_id | int(11) | Đơn hàng liên quan (dealer_order.id) |
| employee_id | int(11) | Nhân viên liên quan (VD: NV giao hàng khi xuất giao) |
| total_amount | bigint(20) | Tổng giá trị phiếu |
| note | varchar(500) | Ghi chú lô hàng |
| created_by | int(11) | Người lập phiếu (employee.id) |
| created_at | timestamp | Ngày lập phiếu |

### `stock_voucher_item`
Dòng hàng của phiếu kho: item_type product/part, item_id trỏ product.id hoặc part.id; stock_after = tồn sau phiếu.

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) | Khoá chính |
| voucher_id | int(11) | Phiếu kho (stock_voucher.id) |
| item_type | enum('product','part') | product = máy thành phẩm, part = linh kiện |
| item_id | int(11) | product.id hoặc part.id theo item_type |
| qty | int(11) | Số lượng (luôn dương; chiều theo stock_voucher.type) |
| unit_price | bigint(20) | Đơn giá (giá vốn khi nhập / giá bán khi xuất giao) |
| stock_after | int(11) | Tồn kho sau khi ghi phiếu (đối soát) |

### `supplier`
Nhà cung cấp (mã NCCxx). current_debt = số mình đang nợ NCC (phải trả).

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) | Khoá chính |
| code | varchar(20) | Mã NCC, VD: NCC01 |
| name | varchar(255) | Tên nhà cung cấp |
| tax_code | varchar(20) | Mã số thuế |
| current_debt | bigint(20) | Đang nợ NCC (phải trả), đồng bộ theo supplier_ledger |
| status | tinyint(1) | 1: đang hợp tác / 0: ngừng |
| created_at | timestamp | Ngày tạo |

### `supplier_ledger`
Sổ công nợ nhà cung cấp. amount CÓ DẤU: dương = tăng nợ phải trả (import, payment_void, adjust tăng), âm = giảm (payment, return, adjust giảm).

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) | Khoá chính |
| supplier_id | int(11) | Nhà cung cấp (supplier.id) |
| type | enum('import','payment','payment_void','return','adjust') | import = nhập hàng (tăng nợ), payment = trả tiền NCC (giảm), payment_void = huỷ phiếu chi (tăng), return = trả hàng trừ nợ (giảm), adjust = điều chỉnh |
| amount | bigint(20) | Số tiền có dấu: dương = tăng nợ, âm = giảm nợ |
| balance_after | bigint(20) | Số nợ NCC sau giao dịch |
| voucher_id | int(11) | Phiếu nhập kho (stock_voucher.id) |
| return_id | int(11) | Phiếu trả hàng (supplier_return.id) |
| payment_id | int(11) | Phiếu chi (supplier_payment.id) |
| note | varchar(300) | Diễn giải |
| created_by | int(11) | Người ghi sổ (employee.id) |
| created_at | timestamp | Thời điểm phát sinh |

### `supplier_payment`
Phiếu chi trả NCC (mã PC...). voided_at khác NULL = đã huỷ.

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) | Khoá chính |
| code | varchar(20) | Mã phiếu chi: PC + năm + số (VD PC20260001) |
| supplier_id | int(11) | Nhà cung cấp (supplier.id) |
| voucher_id | int(11) | Trả ngay cho phiếu nhập (stock_voucher.id), NULL = trả chung |
| amount | bigint(20) | Số tiền trả |
| method | varchar(30) | Tiền mặt / Chuyển khoản |
| paid_at | date | Ngày trả |
| note | varchar(300) | Ghi chú (số UNC...) |
| created_by | int(11) | Người lập (employee.id) |
| created_at | timestamp |  |
| voided_at | datetime | Thời điểm huỷ (NULL = còn hiệu lực) |
| voided_by | int(11) | Người huỷ |
| void_reason | varchar(300) | Lý do huỷ |

### `supplier_return`
Phiếu trả hàng NCC (mã hiển thị TH + id 3 số). status pending (chờ gửi) → sent (đã xuất kho) → done (NCC đã nhận). deduct_debt = 1 trừ vào công nợ NCC khi done.

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) | Khoá chính |
| supplier_id | int(11) | Nhà cung cấp (supplier.id) |
| item_type | enum('product','part') | (cũ, phiếu 1 dòng) — dòng hàng nằm ở supplier_return_item |
| item_id | int(11) | (cũ, phiếu 1 dòng) |
| qty | int(11) | (cũ, phiếu 1 dòng) |
| reason | varchar(300) | Lý do trả hàng |
| total_amount | bigint(20) | Tổng giá trị hàng trả |
| deduct_debt | tinyint(1) | 1 = trừ vào công nợ NCC khi NCC đã nhận hàng |
| status | enum('pending','sent','done','rejected') | Chờ gửi / Đã gửi / NCC đã nhận / Bị từ chối |
| voucher_id | int(11) | Phiếu kho xuất trả (stock_voucher.id) |
| created_by | int(11) | Người tạo yêu cầu (employee.id) |
| created_at | timestamp | Ngày tạo |

### `supplier_return_item`
Dòng hàng của phiếu trả NCC.

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) | Khoá chính |
| return_id | int(11) | Phiếu trả (supplier_return.id) |
| item_type | enum('product','part') | product = máy, part = linh kiện |
| item_id | int(11) | product.id hoặc part.id |
| qty | int(11) | Số lượng trả |
| unit_price | bigint(20) | Giá trị / đơn vị (mặc định giá vốn lúc tạo phiếu) — dùng để trừ công nợ NCC |

## CRM & bảo hành

### `crm_lead`
Khách tiềm năng. stage approach (tiếp cận) → interested → quoted (báo giá) → won (chốt đơn) / lost.

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) | Khoá chính |
| name | varchar(255) | Tên khách / tổ chức |
| dealer_id | int(11) | Đại lý giới thiệu (dealer.id), NULL = khách trực tiếp |
| sale_id | int(11) | Sale phụ trách (employee.id) |
| product_id | int(11) | Sản phẩm quan tâm (product.id) |
| expected_value | bigint(20) | Giá trị dự kiến |
| stage | enum('approach','interested','quoted','won','lost') | Giai đoạn: Tiếp cận / Quan tâm / Báo giá / Chốt đơn / Thất bại |
| order_id | int(11) | Đơn hàng tạo ra khi chốt (dealer_order.id) |
| created_at | timestamp | Ngày tạo |
| updated_at | datetime | Ngày cập nhật gần nhất |

### `crm_lead_note`
Ghi chú trao đổi với khách tiềm năng.

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) | Khoá chính |
| lead_id | int(11) | Khách tiềm năng (crm_lead.id) |
| content | text | Nội dung trao đổi |
| created_by | int(11) | Người ghi (employee.id) |
| created_at | timestamp | Thời điểm ghi |

### `warranty`
Sổ bảo hành theo serial máy (sinh khi xuất bán). status unactivated / active / expired / void.

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) | Khoá chính |
| serial | varchar(50) | Số serial máy, VD: SP001-A3KX |
| product_id | int(11) | Máy (product.id) |
| order_id | int(11) | Đơn xuất máy (dealer_order.id) |
| dealer_id | int(11) | Đại lý bán (dealer.id) |
| customer_name | varchar(255) | Tên khách cuối (điền khi kích hoạt) |
| activated_at | datetime | Thời điểm kích hoạt |
| expires_at | date | Ngày hết hạn bảo hành |
| claim_count | int(11) | Số lần khiếu nại (cache) |
| status | enum('unactivated','active','expired','void') | Chưa kích hoạt / Đang bảo hành / Hết hạn / Huỷ |
| created_at | timestamp | Ngày tạo (lúc xuất kho) |

### `warranty_claim`
Phiếu khiếu nại bảo hành (mã KC...). status pending / processing / resolved / rejected.

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) | Khoá chính |
| code | varchar(20) | Mã khiếu nại, VD: KC001 |
| warranty_id | int(11) | Máy được khiếu nại (warranty.id) |
| issue | varchar(500) | Mô tả sự cố |
| status | enum('pending','processing','resolved','rejected') | Chờ xử lý / Đang xử lý / Đã xử lý / Từ chối |
| assignee_id | int(11) | Kỹ thuật viên phụ trách (employee.id) |
| order_id | int(11) | Đơn bảo hành gửi linh kiện (dealer_order.id) |
| note | varchar(500) | Ghi chú xử lý |
| resolved_at | datetime | Thời điểm xử lý xong |
| created_at | timestamp | Ngày tạo |

## Sàn 1kho

### `order`
Đơn hàng khách mua trên sàn 1kho (app/web). Tên bảng là từ khoá SQL: luôn viết `order` trong dấu backtick. Doanh thu sàn = status 3 (đã mua).

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) |  |
| create_at | timestamp | Thời điểm đặt đơn. |
| user_id | int(11) |  |
| price | bigint(20) | Tổng giá gốc các sản phẩm của đơn hàng |
| price_voucher | bigint(20) | Số tiền được giảm khi dùng voucher |
| price_wallet | bigint(20) | Số điểm trong ví dùng để thanh toán nếu use_wallet_payment = 1 |
| fee_ship | bigint(20) | Phí vận chuyển |
| total_price | bigint(20) | Tổng tiền đơn hàng = (price + fee_ship) - price_voucher - price_wallet |
| voucher_id | int(11) |  |
| voucher_point_refundable | float | Số xu hoàn vào ví tích điểm khi đơn hàng giao thành công |
| use_wallet_payment | tinyint(1) |  |
| delivery_address_id | int(11) |  |
| type_payment | tinyint(1) | Phương thức thanh toán: 1: Chuyển khoản / 2: Thanh toán khi nhận hàng (COD) |
| status | tinyint(1) | Trạng thái đơn hàng: 0: Chờ xác nhận / 1: Đã xác nhận / 2: Đang giao / 3: Đã mua (Thanh toán) / 4: Trả hàng/Hoàn tiền / 5: Huỷ đơn hàng |
| is_review | tinyint(1) | Khách hàng đã đánh giá sản phẩm đơn này hay chưa? 1: YES / 0: NO . Lưu ý: Chỉ đơn hàng trạng thái đã giao mới đc đánh giá |
| agent_id | int(11) | Mã id đại lý |
| updated_at | datetime |  |
| time_payment | datetime | Thời gian cập nhật trạng thái đã mua (thanh toán) dùng tính thời gian trả hàng/hoàn tiền |
| type_cancel | tinyint(1) | Người huỷ: 1: Khách hàng / 2: Đại lý / 3: 1Kho |
| reason_cancel | varchar(255) | Lý do huỷ |
| time_cancel | datetime | Thời gian huỷ |

### `order_product`
Sản phẩm trong đơn sàn.

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) |  |
| order_id | int(11) |  |
| product_id | int(11) | Mã sản phẩm bảng product |
| price_origin | bigint(20) | Giá gốc (Chưa khuyến mại) |
| price | bigint(20) | Đơn giá |
| quantity | int(11) | Số lượng |
| total_price | bigint(20) | Tổng tiền (price*quantity) |
| product_classification_id | int(11) | Mã tổ hợp phân loại hàng |

### `order_refund`
Yêu cầu trả hàng / hoàn tiền của đơn sàn.

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) |  |
| order_id | int(11) |  |
| user_id | int(11) |  |
| price_refund | bigint(20) | Số tiền hoàn cho khách |
| type_situation | tinyint(1) | Tình huống đang gặp: 1 (Tôi đã nhận hàng và hàng có vấn đề) / 2 (Tôi chưa nhận hàng/nhận thiếu hàng) |
| created_at | timestamp | Thời gian yêu cầu |
| reason | varchar(255) | Lý do |
| note | varchar(400) | Ghi chú thêm |
| status | tinyint(1) | Tình trạng xử lý: 0: Đang chờ / 1: Đồng ý trả hàng/hoàn tiền / 2: Từ chối |
| reason_cancel | varchar(400) | Lý do từ chối trả hàng/hoàn tiền (Admin hoặc Đại lý) |
| time_process | datetime | Thời gian xử lý |

### `agent`
Đại lý bán trên sàn 1kho (khác bảng dealer của hệ thống phân phối).

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) |  |
| fullname | varchar(255) | Tên đại lý |
| district | varchar(300) | Quận/Huyện |
| province | varchar(300) | Thành phố |
| create_at | timestamp | Ngày tạo |
| is_verify_account | tinyint(1) | Tài khoản đã xác thực hay chưa?: 1: Đã xác thực / 0 :Chưa xác thực |
| status | tinyint(1) | Trạng thái tài khoản:0: Chờ duyệt (Xác thực tài khoản) / 1: Hoạt động (Có thể hiển thị trên App KH) / 2: Khoá tài khoản (Toàn bộ thông tin đại lý + Sản phẩm của đại lý này sẽ không đc hiển thị trên app + Không thể login ở app đại lý) |
| follow_count | int(11) | Tổng số người theo dõi |

### `user`
Khách hàng app sàn 1kho (chỉ cấp tên, tỉnh, ngày tạo, trạng thái).

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) |  |
| fullname | varchar(255) | Họ tên |
| district | varchar(300) | Quận/Huyện |
| province | varchar(300) | Thành phố |
| create_at | timestamp | Ngày tạo tài khoản |
| status | tinyint(1) | Trạng thái tài khoản: 1: Hoạt động (Active) / 2: Khoá (Banned) |

### `voucher`
Voucher khuyến mại sàn.

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) |  |
| name | varchar(255) | Tên chương trình (K hiển thị với người mua) |
| type_voucher | tinyint(1) | Loại voucher: 1: Giảm tiền (Số tiền cố định, %) / 2: Hoàn xu (Số xu cố định, % giá trị đơn hàng) |
| type_price | tinyint(1) | Loại giảm: 1: Giảm theo số tiền / 2: Giảm theo % |
| price | float | Nếu type_price = 1 thì là số tiền, Số xu / type_price = 2 thì là phần trăm |
| max_price_by_percent | float | Số tiền hoặc xu hoàn tối đa nếu có. Khi type_price = 2 (% giá trị đơn hàng) |
| minimum_order | float | Số tiền đơn hàng tối thiểu để áp dụng đc voucher |
| total_maximum_use | int(11) | Tổng lượt sử dụng tối đa |
| maximum_use_by_user | int(11) | Lượt sử dụng tối đa/Người mua |
| date_start | datetime | Ngày bắt đầu |
| date_end | datetime | Ngày kết thúc |
| agent_id | int(11) | Mã đại lý (Nếu đại lý tự tạo voucher) |
| product_id | varchar(300) | Mã sản phẩm áp dụng (cách nhau dấu chấm phảy). Ví dụ: ;1;2;3;4; Trường hợp không có mã sản phẩm là áp dụng toàn bộ sản phẩm của đại lý |

### `product_review`
Đánh giá sản phẩm của khách sàn (rating_point 1–5).

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| id | int(11) |  |
| user_id | int(11) | Mã khách hàng |
| order_id | int(11) |  |
| product_id | int(11) | Mã sản phẩm |
| rating_point | float | Điểm đánh giá: 1 -> 5 |
| content | varchar(400) | Nội dung đánh giá |
| create_at | timestamp | Ngày đánh giá |
