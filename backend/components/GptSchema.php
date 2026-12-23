<?php

namespace backend\components;

use yii\db\Connection;
use yii\db\Query;

/**
 * API chỉ đọc cho ChatGPT (Custom GPT Actions): phạm vi dữ liệu, tài liệu hệ thống, mẫu báo cáo.
 *
 * - TABLES: các bảng GPT được SELECT (bảng khác bị chặn bởi quyền MySQL của user chỉ đọc).
 *   'hide' = cột không cấp quyền (mật khẩu, token, SĐT / địa chỉ khách lẻ...).
 * - Mô tả cột lấy từ COMMENT trong DB, bổ sung bằng NOTES khi cần giải thích nghiệp vụ.
 * - Quyền MySQL sinh từ chính danh sách này: `php yii gpt/grants` (xem docs/gpt/README.md).
 */
class GptSchema
{
    /** Tên user MySQL chỉ đọc mặc định */
    const DB_USER = 'gpt_readonly';

    /** Số dòng tối đa trả về một lần truy vấn */
    const MAX_ROWS = 500;

    const TABLES = [
        // ---- Danh mục chung ----
        'province' => ['group' => 'Danh mục', 'desc' => 'Tỉnh / thành phố.'],
        'district' => ['group' => 'Danh mục', 'desc' => 'Quận / huyện, thuộc province.', 'hide' => ['polygon', 'long_lat']],
        'category' => ['group' => 'Sản phẩm', 'desc' => 'Danh mục sản phẩm dạng cây (parent_id = danh mục cha). is_delete = 1 là đã xoá.', 'hide' => ['image']],
        'product'  => ['group' => 'Sản phẩm', 'desc' => 'Sản phẩm / máy (dùng chung cho CMS phân phối và sàn 1kho). Mã hiển thị = code (SPxxxxx). Tồn kho máy = quantity_in_stock. is_delete = 1 là đã xoá — luôn lọc is_delete = 0.', 'hide' => ['description', 'image', 'video']],
        'part_category' => ['group' => 'Sản phẩm', 'desc' => 'Nhóm linh kiện.'],
        'part'     => ['group' => 'Sản phẩm', 'desc' => 'Linh kiện lắp ráp / thay thế (mã LKxxx). Tồn kho = stock, giá vốn = cost_price (theo phiếu nhập gần nhất). status = 1 đang dùng.'],
        'product_bom' => ['group' => 'Sản phẩm', 'desc' => 'Định mức linh kiện (BOM): 1 máy product_id cần qty linh kiện part_id.'],

        // ---- Nhân sự ----
        'employee' => ['group' => 'Nhân sự', 'desc' => 'Tài khoản nhân viên CMS. Tên hiển thị = fullname. Vai trò xem auth_assignment.',
            'hide' => ['password', 'password_reset_token', 'auth_key', 'device_id', 'ip', 'phone', 'email']],
        'auth_assignment' => ['group' => 'Nhân sự', 'desc' => 'Vai trò của nhân viên: item_name = sale (Kinh doanh) / delivery (Kho vận) / assembly (Lắp ráp). employee.is_admin = 1 là CEO / quản trị.',
            'only' => ['item_name', 'user_id']],
        'commission' => ['group' => 'Nhân sự', 'desc' => 'Hoa hồng phát sinh khi đơn bán hoàn thành: role sale (Kinh doanh phụ trách) / delivery (nhân viên kho đi gửi hàng). amount = base_amount × rate%.'],
        'commission_payout' => ['group' => 'Nhân sự', 'desc' => 'Phiếu chi trả hoa hồng cho nhân viên.'],

        // ---- Bán hàng phân phối ----
        'dealer' => ['group' => 'Đại lý & công nợ', 'desc' => 'Đại lý phân phối (mã DLxxx). current_debt = dư nợ hiện tại (phải thu), credit_limit = hạn mức nợ, total_purchase = tổng đã mua. status = 1 đang hoạt động.', 'hide' => ['phone', 'address']],
        'dealer_ledger' => ['group' => 'Đại lý & công nợ', 'desc' => 'Sổ công nợ đại lý. amount luôn dương: debit/adjust = tăng nợ, credit = thu tiền, debit_reverse = giảm nợ. balance_after = dư nợ sau giao dịch.'],
        'dealer_order' => ['group' => 'Đơn hàng phân phối', 'desc' => 'Đơn hàng của CMS (mã DH+năm+số). type: new = đơn bán, assembly = đơn lắp ráp (nhập kho máy thành phẩm, không có khách), warranty = đơn bảo hành (xuất linh kiện). Doanh thu ghi nhận khi type = new và status = delivered (theo delivered_at).',
            'hide' => ['customer_phone', 'customer_address', 'receiver_phone', 'ship_images']],
        'dealer_order_item' => ['group' => 'Đơn hàng phân phối', 'desc' => 'Dòng hàng của đơn: item_type product (máy, product_id) hoặc part (linh kiện lẻ, part_id). line_total = qty × unit_price − discount_amount.'],
        'dealer_order_part' => ['group' => 'Đơn hàng phân phối', 'desc' => 'Linh kiện thực xuất cho đơn lắp ráp / bảo hành (qty_total, unit_cost = giá vốn lúc xuất).'],
        'dealer_order_payment' => ['group' => 'Đại lý & công nợ', 'desc' => 'Phiếu thu tiền theo đơn (mã PT...). voided_at khác NULL = phiếu đã huỷ — luôn lọc voided_at IS NULL khi cộng tiền.'],
        'dealer_order_log' => ['group' => 'Đơn hàng phân phối', 'desc' => 'Lịch sử chuyển trạng thái đơn (ai làm, lúc nào). from_status = to_status là dòng ghi thanh toán. note chứa "xác nhận thay kho" khi Kinh doanh bấm thay kho.'],
        'carrier' => ['group' => 'Đơn hàng phân phối', 'desc' => 'Nhà xe vận chuyển (gửi hàng cho khách). is_delete = 1 là đã xoá.', 'hide' => ['phone', 'address']],

        // ---- Kho & nhà cung cấp ----
        'stock_voucher' => ['group' => 'Kho & nhà cung cấp', 'desc' => 'Phiếu kho: NK... = nhập, XK... = xuất. type import/export/adjust/return; reason purchase (mua NCC), assembly_issue (xuất LK lắp ráp), assembly_finish (nhập máy lắp xong), sale (xuất bán), warranty (xuất LK bảo hành), other.'],
        'stock_voucher_item' => ['group' => 'Kho & nhà cung cấp', 'desc' => 'Dòng hàng của phiếu kho: item_type product/part, item_id trỏ product.id hoặc part.id; stock_after = tồn sau phiếu.'],
        'supplier' => ['group' => 'Kho & nhà cung cấp', 'desc' => 'Nhà cung cấp (mã NCCxx). current_debt = số mình đang nợ NCC (phải trả).', 'hide' => ['phone', 'email', 'address']],
        'supplier_ledger' => ['group' => 'Kho & nhà cung cấp', 'desc' => 'Sổ công nợ nhà cung cấp. amount CÓ DẤU: dương = tăng nợ phải trả (import, payment_void, adjust tăng), âm = giảm (payment, return, adjust giảm).'],
        'supplier_payment' => ['group' => 'Kho & nhà cung cấp', 'desc' => 'Phiếu chi trả NCC (mã PC...). voided_at khác NULL = đã huỷ.'],
        'supplier_return' => ['group' => 'Kho & nhà cung cấp', 'desc' => 'Phiếu trả hàng NCC (mã hiển thị TH + id 3 số). status pending (chờ gửi) → sent (đã xuất kho) → done (NCC đã nhận). deduct_debt = 1 trừ vào công nợ NCC khi done.'],
        'supplier_return_item' => ['group' => 'Kho & nhà cung cấp', 'desc' => 'Dòng hàng của phiếu trả NCC.'],

        // ---- CRM & bảo hành ----
        'crm_lead' => ['group' => 'CRM & bảo hành', 'desc' => 'Khách tiềm năng. stage approach (tiếp cận) → interested → quoted (báo giá) → won (chốt đơn) / lost.', 'hide' => ['phone']],
        'crm_lead_note' => ['group' => 'CRM & bảo hành', 'desc' => 'Ghi chú trao đổi với khách tiềm năng.'],
        'warranty' => ['group' => 'CRM & bảo hành', 'desc' => 'Sổ bảo hành theo serial máy (sinh khi xuất bán). status unactivated / active / expired / void.', 'hide' => ['qr_token', 'customer_phone', 'customer_address']],
        'warranty_claim' => ['group' => 'CRM & bảo hành', 'desc' => 'Phiếu khiếu nại bảo hành (mã KC...). status pending / processing / resolved / rejected.', 'hide' => ['images']],

        // ---- Sàn 1kho (khách mua qua app) ----
        'order' => ['group' => 'Sàn 1kho', 'desc' => 'Đơn hàng khách mua trên sàn 1kho (app/web). Tên bảng là từ khoá SQL: luôn viết `order` trong dấu backtick. Doanh thu sàn = status 3 (đã mua).'],
        'order_product' => ['group' => 'Sàn 1kho', 'desc' => 'Sản phẩm trong đơn sàn.'],
        'order_refund' => ['group' => 'Sàn 1kho', 'desc' => 'Yêu cầu trả hàng / hoàn tiền của đơn sàn.'],
        'agent' => ['group' => 'Sàn 1kho', 'desc' => 'Đại lý bán trên sàn 1kho (khác bảng dealer của hệ thống phân phối).',
            'only' => ['id', 'fullname', 'district', 'province', 'create_at', 'status', 'is_verify_account', 'follow_count']],
        'user' => ['group' => 'Sàn 1kho', 'desc' => 'Khách hàng app sàn 1kho (chỉ cấp tên, tỉnh, ngày tạo, trạng thái).',
            'only' => ['id', 'fullname', 'district', 'province', 'create_at', 'status']],
        'voucher' => ['group' => 'Sàn 1kho', 'desc' => 'Voucher khuyến mại sàn.'],
        'product_review' => ['group' => 'Sàn 1kho', 'desc' => 'Đánh giá sản phẩm của khách sàn (rating_point 1–5).', 'hide' => ['video_image']],
    ];

    /** Giải thích bổ sung cho cột (ghép sau COMMENT của DB) */
    const NOTES = [
        'dealer_order.total_amount' => 'Giá trị đơn sau chiết khấu (doanh thu khi hoàn thành).',
        'dealer_order.total_cost' => 'Giá vốn của đơn (ghi lúc xuất kho). Lợi nhuận gộp = total_amount − total_cost.',
        'dealer_order.debt_amount' => 'Số còn nợ của đơn = total_amount − tổng phiếu thu còn hiệu lực.',
        'dealer_order.sale_id' => 'Nhân viên Kinh doanh phụ trách (employee.id).',
        'dealer_order.delivery_id' => 'Nhân viên Kho vận đã gửi hàng (employee.id).',
        'product.price' => 'Giá bán lẻ niêm yết.',
        'product.quantity_in_stock' => 'Tồn kho máy hiện tại.',
        'product.source_type' => 'import = nhập nguyên chiếc, assembly = tự lắp từ linh kiện, both = cả hai.',
        'employee.is_admin' => '1 = CEO / quản trị.',
        'order.create_at' => 'Thời điểm đặt đơn.',
    ];

    /** Quan hệ chính giữa các bảng */
    const RELATIONS = [
        'dealer_order.dealer_id → dealer.id', 'dealer_order.sale_id / delivery_id / assembler_id / created_by → employee.id',
        'dealer_order.carrier_id → carrier.id', 'dealer_order.claim_id → warranty_claim.id', 'dealer_order.lead_id → crm_lead.id',
        'dealer_order_item.order_id → dealer_order.id; product_id → product.id (item_type = product); part_id → part.id (item_type = part)',
        'dealer_order_part.order_id → dealer_order.id; part_id → part.id', 'dealer_order_payment.order_id → dealer_order.id',
        'dealer_order_log.order_id → dealer_order.id; employee_id → employee.id',
        'dealer_ledger.dealer_id → dealer.id; order_id → dealer_order.id', 'dealer.province_id → province.id; sale_id → employee.id',
        'commission.order_id → dealer_order.id; employee_id → employee.id',
        'stock_voucher.supplier_id → supplier.id; order_id → dealer_order.id; market_order_id → order.id (đơn web)',
        'stock_voucher_item.voucher_id → stock_voucher.id; item_id → product.id hoặc part.id theo item_type',
        'supplier_ledger.supplier_id → supplier.id; voucher_id → stock_voucher.id; payment_id → supplier_payment.id; return_id → supplier_return.id',
        'supplier_return_item.return_id → supplier_return.id', 'product.category_id → category.id; product.supplier_id → supplier.id',
        'part.category_id → part_category.id', 'product_bom.product_id → product.id; part_id → part.id',
        'warranty.product_id → product.id; order_id → dealer_order.id; dealer_id → dealer.id', 'warranty_claim.warranty_id → warranty.id',
        'crm_lead.sale_id → employee.id; dealer_id → dealer.id; product_id → product.id',
        'auth_assignment.user_id → employee.id', '`order`.user_id → user.id; agent_id → agent.id; voucher_id → voucher.id',
        'order_product.order_id → `order`.id; product_id → product.id', 'district.province_id → province.id',
    ];

    /** Bối cảnh hệ thống cho GPT */
    const OVERVIEW = [
        'Công ty phân phối máy nông nghiệp (máy cày, máy kéo...) và linh kiện; tiền tệ VND, số tiền lưu là số nguyên đồng (BIGINT). Múi giờ Việt Nam.',
        'Hai mảng dữ liệu: (1) Hệ thống phân phối "1Kho CMS" — bán cho đại lý / khách lẻ, lắp ráp, kho, công nợ, bảo hành (bảng dealer_*, stock_*, supplier_*, part*, warranty*, crm_*, commission*). (2) Sàn 1kho — khách mua qua app (bảng `order`, order_product, agent, user, voucher).',
        '3 bộ phận: Kinh doanh (bán hàng, tạo/duyệt đơn, nhập số liệu kho, công nợ đại lý & nhà cung cấp), Kho vận (xuất/nhập kho, gửi nhà xe), Lắp ráp (lắp máy từ linh kiện). CEO xem báo cáo.',
        'Doanh thu phân phối = SUM(dealer_order.total_amount) với type = \'new\' AND status = \'delivered\', lọc theo delivered_at. Lợi nhuận gộp = total_amount − total_cost.',
        'Phải thu = SUM(dealer.current_debt) (status = 1). Phải trả nhà cung cấp = SUM(supplier.current_debt) (status = 1).',
        'Giá trị tồn kho máy = SUM(product.quantity_in_stock × product.cost_price) với is_delete = 0; linh kiện = SUM(part.stock × part.cost_price) với status = 1.',
        'Tiền đã thu theo đơn: dealer_order_payment (voided_at IS NULL). Thu chung không gắn đơn: dealer_ledger type = \'credit\' AND order_id IS NULL.',
        'Mã hiển thị: đơn DHyyyyNNN (dealer_order.code), đại lý DLxxx (dealer.code), sản phẩm SPxxxxx (product.code), linh kiện LKxxx (part.code), NCC NCCxx (supplier.code). Khi trả lời hãy dùng mã và tên, không dùng id nội bộ.',
    ];

    /**
     * Mẫu báo cáo: key => [title, desc, sql]. Tham số :from / :to (YYYY-MM-DD) — mặc định đầu tháng đến hôm nay.
     * Doanh thu phân phối tính theo ngày khách nhận (delivered_at).
     */
    const REPORTS = [
        'tong_quan' => ['Tổng quan kinh doanh', 'Doanh thu, lợi nhuận gộp, số đơn trong kỳ; phải thu đại lý, phải trả NCC, giá trị tồn kho, đơn đang xử lý (hiện tại).', "
SELECT
  (SELECT COUNT(*) FROM dealer_order WHERE type='new' AND status='delivered' AND delivered_at >= :from AND delivered_at < DATE_ADD(:to, INTERVAL 1 DAY)) AS so_don_ban_hoan_thanh,
  (SELECT COALESCE(SUM(total_amount),0) FROM dealer_order WHERE type='new' AND status='delivered' AND delivered_at >= :from AND delivered_at < DATE_ADD(:to, INTERVAL 1 DAY)) AS doanh_thu_phan_phoi,
  (SELECT COALESCE(SUM(total_amount - total_cost),0) FROM dealer_order WHERE type='new' AND status='delivered' AND delivered_at >= :from AND delivered_at < DATE_ADD(:to, INTERVAL 1 DAY)) AS loi_nhuan_gop,
  (SELECT COALESCE(SUM(total_price),0) FROM `order` WHERE status=3 AND create_at >= :from AND create_at < DATE_ADD(:to, INTERVAL 1 DAY)) AS doanh_thu_san_1kho,
  (SELECT COALESCE(SUM(amount),0) FROM dealer_order_payment WHERE voided_at IS NULL AND paid_at BETWEEN :from AND :to) AS da_thu_theo_don,
  (SELECT COALESCE(SUM(current_debt),0) FROM dealer WHERE status=1) AS phai_thu_dai_ly_hien_tai,
  (SELECT COALESCE(SUM(GREATEST(current_debt,0)),0) FROM supplier WHERE status=1) AS phai_tra_ncc_hien_tai,
  (SELECT COALESCE(SUM(quantity_in_stock*cost_price),0) FROM product WHERE is_delete=0) AS gia_tri_ton_may,
  (SELECT COALESCE(SUM(stock*cost_price),0) FROM part WHERE status=1) AS gia_tri_ton_linh_kien,
  (SELECT COUNT(*) FROM dealer_order WHERE status NOT IN ('delivered','cancelled')) AS don_dang_xu_ly"],

        'doanh_thu_theo_thang' => ['Doanh thu & lợi nhuận theo tháng', 'Doanh thu phân phối, lợi nhuận gộp, số đơn từng tháng trong kỳ (nên chọn kỳ 12 tháng).', "
SELECT DATE_FORMAT(delivered_at,'%Y-%m') AS thang, COUNT(*) AS so_don, SUM(total_amount) AS doanh_thu, SUM(total_amount - total_cost) AS loi_nhuan_gop,
  ROUND(100*SUM(total_amount - total_cost)/NULLIF(SUM(total_amount),0),1) AS bien_loi_nhuan_pct
FROM dealer_order WHERE type='new' AND status='delivered' AND delivered_at >= :from AND delivered_at < DATE_ADD(:to, INTERVAL 1 DAY)
GROUP BY thang ORDER BY thang"],

        'doanh_thu_theo_dai_ly' => ['Doanh thu theo đại lý / khách', 'Xếp hạng đại lý (và khách lẻ) theo doanh thu trong kỳ, kèm dư nợ hiện tại.', "
SELECT COALESCE(d.code,'KHÁCH LẺ') AS ma, COALESCE(d.name, o.customer_name) AS khach_hang, COUNT(*) AS so_don, SUM(o.total_amount) AS doanh_thu,
  SUM(o.total_amount - o.total_cost) AS loi_nhuan_gop, MAX(d.current_debt) AS du_no_hien_tai, MAX(d.credit_limit) AS han_muc
FROM dealer_order o LEFT JOIN dealer d ON d.id = o.dealer_id
WHERE o.type='new' AND o.status='delivered' AND o.delivered_at >= :from AND o.delivered_at < DATE_ADD(:to, INTERVAL 1 DAY)
GROUP BY ma, khach_hang ORDER BY doanh_thu DESC"],

        'hieu_suat_kinh_doanh' => ['Hiệu suất nhân viên Kinh doanh', 'Số đơn, doanh thu, lợi nhuận, hoa hồng của từng nhân viên Kinh doanh trong kỳ; số khách tiềm năng đang theo.', "
SELECT e.fullname AS nhan_vien, COUNT(o.id) AS so_don, COALESCE(SUM(o.total_amount),0) AS doanh_thu, COALESCE(SUM(o.total_amount - o.total_cost),0) AS loi_nhuan_gop,
  (SELECT COALESCE(SUM(c.amount),0) FROM commission c JOIN dealer_order oc ON oc.id = c.order_id WHERE c.employee_id = e.id AND c.role='sale'
     AND oc.delivered_at >= :from AND oc.delivered_at < DATE_ADD(:to, INTERVAL 1 DAY)) AS hoa_hong,
  (SELECT COUNT(*) FROM crm_lead l WHERE l.sale_id = e.id AND l.stage NOT IN ('won','lost')) AS lead_dang_theo
FROM employee e JOIN auth_assignment a ON a.user_id = e.id AND a.item_name='sale'
LEFT JOIN dealer_order o ON o.sale_id = e.id AND o.type='new' AND o.status='delivered' AND o.delivered_at >= :from AND o.delivered_at < DATE_ADD(:to, INTERVAL 1 DAY)
GROUP BY e.id, e.fullname ORDER BY doanh_thu DESC"],

        'san_pham_ban_chay' => ['Sản phẩm / linh kiện bán chạy', 'Số lượng, doanh thu, lợi nhuận ước tính (theo giá vốn hiện tại) của từng mặt hàng bán trong kỳ.', "
SELECT i.item_type AS loai, COALESCE(p.code, pt.code) AS ma, COALESCE(p.name, pt.name) AS ten, SUM(i.qty) AS so_luong, SUM(i.line_total) AS doanh_thu,
  SUM(i.line_total) - SUM(i.qty * COALESCE(p.cost_price, pt.cost_price)) AS loi_nhuan_uoc_tinh
FROM dealer_order_item i JOIN dealer_order o ON o.id = i.order_id
LEFT JOIN product p ON i.item_type='product' AND p.id = i.product_id LEFT JOIN part pt ON i.item_type='part' AND pt.id = i.part_id
WHERE o.type='new' AND o.status='delivered' AND o.delivered_at >= :from AND o.delivered_at < DATE_ADD(:to, INTERVAL 1 DAY)
GROUP BY loai, ma, ten ORDER BY doanh_thu DESC LIMIT 50"],

        'cong_no_dai_ly' => ['Công nợ đại lý (phải thu)', 'Dư nợ hiện tại, hạn mức, % sử dụng hạn mức, lần thu tiền gần nhất của từng đại lý.', "
SELECT d.code AS ma, d.name AS dai_ly, d.current_debt AS du_no, d.credit_limit AS han_muc,
  ROUND(100*d.current_debt/NULLIF(d.credit_limit,0),1) AS pct_han_muc, IF(d.current_debt > d.credit_limit,'VƯỢT HẠN MỨC','') AS canh_bao,
  (SELECT MAX(l.created_at) FROM dealer_ledger l WHERE l.dealer_id = d.id AND l.type='credit') AS lan_thu_gan_nhat,
  (SELECT MAX(p.paid_at) FROM dealer_order_payment p WHERE p.dealer_id = d.id AND p.voided_at IS NULL) AS phieu_thu_gan_nhat
FROM dealer d WHERE d.status=1 ORDER BY d.current_debt DESC"],

        'cong_no_nha_cung_cap' => ['Công nợ nhà cung cấp (phải trả)', 'Số đang nợ từng NCC, giá trị nhập và số đã trả trong kỳ.', "
SELECT s.code AS ma, s.name AS nha_cung_cap, s.current_debt AS dang_no,
  (SELECT COALESCE(SUM(l.amount),0) FROM supplier_ledger l WHERE l.supplier_id = s.id AND l.type='import' AND l.created_at >= :from AND l.created_at < DATE_ADD(:to, INTERVAL 1 DAY)) AS nhap_hang_trong_ky,
  (SELECT COALESCE(SUM(p.amount),0) FROM supplier_payment p WHERE p.supplier_id = s.id AND p.voided_at IS NULL AND p.paid_at BETWEEN :from AND :to) AS da_tra_trong_ky
FROM supplier s WHERE s.status=1 ORDER BY s.current_debt DESC"],

        'canh_bao_ton_kho' => ['Cảnh báo tồn kho thấp', 'Máy và linh kiện có tồn ≤ tồn tối thiểu (cần nhập thêm).', "
SELECT 'Máy' AS loai, code AS ma, name AS ten, quantity_in_stock AS ton, min_stock AS ton_toi_thieu, unit AS don_vi
FROM product WHERE is_delete=0 AND min_stock > 0 AND quantity_in_stock <= min_stock
UNION ALL
SELECT 'Linh kiện', code, name, stock, min_stock, unit FROM part WHERE status=1 AND stock <= min_stock
ORDER BY ton ASC"],

        'gia_tri_ton_kho' => ['Giá trị tồn kho', 'Tồn kho và giá trị tồn (theo giá vốn) theo danh mục máy và nhóm linh kiện.', "
SELECT 'Máy' AS loai, COALESCE(c.name,'(chưa phân loại)') AS nhom, COUNT(*) AS so_mat_hang, SUM(p.quantity_in_stock) AS so_luong_ton, SUM(p.quantity_in_stock*p.cost_price) AS gia_tri_ton
FROM product p LEFT JOIN category c ON c.id = p.category_id WHERE p.is_delete=0 AND p.quantity_in_stock > 0 GROUP BY nhom
UNION ALL
SELECT 'Linh kiện', pc.name, COUNT(*), SUM(pt.stock), SUM(pt.stock*pt.cost_price)
FROM part pt JOIN part_category pc ON pc.id = pt.category_id WHERE pt.status=1 AND pt.stock > 0 GROUP BY pc.name
ORDER BY gia_tri_ton DESC"],

        'don_dang_xu_ly' => ['Đơn đang xử lý / bị kẹt', 'Đơn chưa hoàn thành, đang ở bước nào và đã chờ bao nhiêu ngày (hiện tại, không theo kỳ).', "
SELECT o.code AS ma_don, o.type AS loai, o.status AS trang_thai, COALESCE(d.name, o.customer_name, 'Lắp ráp nhập kho') AS khach_hang,
  e.fullname AS kinh_doanh, o.ordered_at AS ngay_tao, COALESCE(o.updated_at, o.ordered_at) AS cap_nhat_cuoi,
  DATEDIFF(NOW(), COALESCE(o.updated_at, o.ordered_at)) AS so_ngay_cho
FROM dealer_order o LEFT JOIN dealer d ON d.id = o.dealer_id LEFT JOIN employee e ON e.id = o.sale_id
WHERE o.status NOT IN ('delivered','cancelled') ORDER BY so_ngay_cho DESC"],

        'nhap_xuat_kho' => ['Nhập – xuất kho trong kỳ', 'Tổng số phiếu, số lượng, giá trị theo loại phiếu và lý do.', "
SELECT v.type AS loai_phieu, v.reason AS ly_do, COUNT(DISTINCT v.id) AS so_phieu, SUM(i.qty) AS so_luong, SUM(i.qty*i.unit_price) AS gia_tri
FROM stock_voucher v JOIN stock_voucher_item i ON i.voucher_id = v.id
WHERE v.created_at >= :from AND v.created_at < DATE_ADD(:to, INTERVAL 1 DAY)
GROUP BY v.type, v.reason ORDER BY v.type, gia_tri DESC"],

        'nang_suat_lap_rap' => ['Năng suất lắp ráp', 'Theo thợ: số đơn, số máy lắp xong, tổng / trung bình thời gian lắp mỗi máy trong kỳ.', "
SELECT e.fullname AS tho_lap, COUNT(*) AS so_don, SUM((SELECT SUM(i.qty) FROM dealer_order_item i WHERE i.order_id = o.id)) AS so_may,
  ROUND(SUM(TIMESTAMPDIFF(MINUTE, o.started_at, o.finished_at))/60,1) AS tong_gio,
  ROUND(SUM(TIMESTAMPDIFF(MINUTE, o.started_at, o.finished_at)) / NULLIF(SUM((SELECT SUM(i.qty) FROM dealer_order_item i WHERE i.order_id = o.id)),0)) AS phut_moi_may
FROM dealer_order o LEFT JOIN employee e ON e.id = o.assembler_id
WHERE o.type='assembly' AND o.finished_at >= :from AND o.finished_at < DATE_ADD(:to, INTERVAL 1 DAY)
GROUP BY e.id, e.fullname ORDER BY so_may DESC"],

        'bao_hanh' => ['Bảo hành & khiếu nại', 'Khiếu nại phát sinh trong kỳ theo sản phẩm và trạng thái xử lý.', "
SELECT p.code AS ma_sp, p.name AS san_pham, COUNT(*) AS so_khieu_nai,
  SUM(c.status='resolved') AS da_xu_ly, SUM(c.status IN ('pending','processing')) AS dang_xu_ly, SUM(c.status='rejected') AS tu_choi
FROM warranty_claim c JOIN warranty w ON w.id = c.warranty_id JOIN product p ON p.id = w.product_id
WHERE c.created_at >= :from AND c.created_at < DATE_ADD(:to, INTERVAL 1 DAY)
GROUP BY p.id, p.code, p.name ORDER BY so_khieu_nai DESC"],

        'crm_pipeline' => ['Pipeline khách tiềm năng (CRM)', 'Số khách tiềm năng và giá trị dự kiến theo giai đoạn và nhân viên Kinh doanh (hiện tại).', "
SELECT e.fullname AS kinh_doanh, l.stage AS giai_doan, COUNT(*) AS so_khach, SUM(l.expected_value) AS gia_tri_du_kien
FROM crm_lead l LEFT JOIN employee e ON e.id = l.sale_id
GROUP BY e.fullname, l.stage ORDER BY e.fullname, FIELD(l.stage,'approach','interested','quoted','won','lost')"],

        'don_san_1kho' => ['Đơn hàng sàn 1kho', 'Đơn khách mua qua app trong kỳ theo trạng thái (0 chờ xác nhận, 1 đã xác nhận, 2 đang giao, 3 đã mua, 4 hoàn tiền, 5 huỷ).', "
SELECT status AS trang_thai, COUNT(*) AS so_don, SUM(total_price) AS tong_tien, SUM(type_payment=2) AS so_don_cod
FROM `order` WHERE create_at >= :from AND create_at < DATE_ADD(:to, INTERVAL 1 DAY)
GROUP BY status ORDER BY status"],

        'dong_tien' => ['Dòng tiền thu – chi', 'Tiền thu từ đại lý (phiếu thu theo đơn + thu chung) và tiền chi (trả NCC, hoa hồng) theo hình thức trong kỳ.', "
SELECT 'Thu theo đơn' AS loai, method AS hinh_thuc, COUNT(*) AS so_phieu, SUM(amount) AS so_tien FROM dealer_order_payment
  WHERE voided_at IS NULL AND paid_at BETWEEN :from AND :to GROUP BY method
UNION ALL
SELECT 'Thu chung đại lý', method, COUNT(*), SUM(amount) FROM dealer_ledger
  WHERE type='credit' AND order_id IS NULL AND created_at >= :from AND created_at < DATE_ADD(:to, INTERVAL 1 DAY) GROUP BY method
UNION ALL
SELECT 'Chi trả NCC', method, COUNT(*), -SUM(amount) FROM supplier_payment WHERE voided_at IS NULL AND paid_at BETWEEN :from AND :to GROUP BY method
UNION ALL
SELECT 'Chi hoa hồng', method, COUNT(*), -SUM(amount) FROM commission_payout WHERE paid_at BETWEEN :from AND :to GROUP BY method"],
    ];

    /** Cột thật của các bảng được phép (bỏ cột bị ẩn), đọc từ information_schema */
    public static function columns(Connection $db)
    {
        $rows = (new Query())->select(['table_name' => 'TABLE_NAME', 'column_name' => 'COLUMN_NAME', 'type' => 'COLUMN_TYPE', 'comment' => 'COLUMN_COMMENT'])
            ->from('information_schema.COLUMNS')->where(['TABLE_SCHEMA' => new \yii\db\Expression('DATABASE()'), 'TABLE_NAME' => array_keys(self::TABLES)])
            ->orderBy(['TABLE_NAME' => SORT_ASC, 'ORDINAL_POSITION' => SORT_ASC])->all($db);
        $out = [];
        foreach ($rows as $r) {
            $t = self::TABLES[$r['table_name']];
            if (isset($t['only']) && !in_array($r['column_name'], $t['only'], true)) {
                continue;
            }
            if (in_array($r['column_name'], $t['hide'] ?? [], true)) {
                continue;
            }
            $note = self::NOTES[$r['table_name'] . '.' . $r['column_name']] ?? '';
            $comment = self::cleanComment($r['comment']);
            $out[$r['table_name']][] = [
                'name' => $r['column_name'], 'type' => $r['type'],
                'desc' => trim($comment . ($note && $comment ? ' — ' : '') . $note),
            ];
        }
        return $out;
    }

    /** Bỏ COMMENT hỏng mã hoá (mojibake) để GPT không đọc nhầm */
    private static function cleanComment($c)
    {
        $c = trim(preg_replace('/\s+/', ' ', (string)$c));
        return preg_match('/Ã|Æ|Â¡|áº/u', $c) ? '' : $c;
    }

    /** Tài liệu đầy đủ (JSON) cho GPT: bối cảnh, quy tắc SQL, bảng – cột, quan hệ, mẫu báo cáo */
    public static function guide(Connection $db)
    {
        $columns = self::columns($db);
        $tables = [];
        foreach (self::TABLES as $name => $t) {
            if (!isset($columns[$name])) {
                continue;
            }
            $tables[] = ['table' => $name, 'group' => $t['group'], 'desc' => $t['desc'], 'columns' => $columns[$name]];
        }
        return [
            'overview' => self::OVERVIEW,
            'sqlRules' => self::sqlRules(),
            'tables' => $tables,
            'relations' => self::RELATIONS,
            'reports' => self::reportList(),
        ];
    }

    public static function sqlRules()
    {
        return [
            'Chỉ một câu SELECT (hoặc WITH ... SELECT). Không dấu ; giữa câu, không comment (--, #, /* */). Mọi lệnh ghi đều bị từ chối.',
            'CSDL MariaDB 10.4 (cú pháp MySQL): có CTE (WITH), window function, DATE_FORMAT, TIMESTAMPDIFF, GROUP_CONCAT.',
            'Tối đa ' . self::MAX_ROWS . ' dòng mỗi lần: hãy GROUP BY / SUM / LIMIT thay vì lấy dữ liệu thô.',
            'Chỉ dùng bảng / cột có trong tài liệu; cột bị ẩn (mật khẩu, SĐT khách lẻ...) không truy cập được. Với employee, auth_assignment, dealer_order, dealer, supplier, carrier, crm_lead, warranty, warranty_claim, product, category, district, agent, user, product_review: KHÔNG dùng SELECT * — liệt kê tên cột.',
            'Lỗi "command denied" = bảng / cột không được phép: bỏ cột đó rồi chạy lại, không thử cách khác để lấy.',
            'Bảng `order` phải đặt trong dấu backtick.',
            'Luôn loại bản ghi đã xoá / huỷ khi tính tổng: product.is_delete = 0, dealer_order.status <> \'cancelled\', phiếu thu / phiếu chi voided_at IS NULL.',
        ];
    }

    public static function reportList()
    {
        $out = [];
        foreach (self::REPORTS as $key => [$title, $desc]) {
            $out[] = ['key' => $key, 'title' => $title, 'desc' => $desc];
        }
        return $out;
    }

    /** Tài liệu dạng Markdown (để tải lên Knowledge của GPT hoặc đọc) */
    public static function markdown(Connection $db)
    {
        $g = self::guide($db);
        $md = "# 1Kho – Tài liệu dữ liệu cho trợ lý báo cáo\n\n## Bối cảnh\n";
        foreach ($g['overview'] as $line) {
            $md .= "- {$line}\n";
        }
        $md .= "\n## Quy tắc truy vấn\n";
        foreach ($g['sqlRules'] as $line) {
            $md .= "- {$line}\n";
        }
        $md .= "\n## Mẫu báo cáo có sẵn (gọi runReport với key)\n\n| key | Báo cáo | Nội dung |\n|---|---|---|\n";
        foreach ($g['reports'] as $r) {
            $md .= "| `{$r['key']}` | {$r['title']} | {$r['desc']} |\n";
        }
        $md .= "\n## Quan hệ giữa các bảng\n";
        foreach ($g['relations'] as $line) {
            $md .= "- {$line}\n";
        }
        $group = null;
        foreach ($g['tables'] as $t) {
            if ($t['group'] !== $group) {
                $group = $t['group'];
                $md .= "\n## {$group}\n";
            }
            $md .= "\n### `{$t['table']}`\n{$t['desc']}\n\n| Cột | Kiểu | Ý nghĩa |\n|---|---|---|\n";
            foreach ($t['columns'] as $c) {
                $md .= "| {$c['name']} | {$c['type']} | " . str_replace('|', '/', $c['desc']) . " |\n";
            }
        }
        return $md;
    }

    /**
     * Kiểm tra câu SQL: chỉ đọc + chỉ dùng bảng / cột được phép.
     * @param array|null $guard kết quả guard(): tên cột ẩn, bảng không được phép, database khác
     * @return string|null thông báo lỗi, null nếu hợp lệ
     */
    public static function validateSql($sql, array $guard = null)
    {
        $sql = trim((string)$sql);
        if ($sql === '') {
            return 'Thiếu câu SQL';
        }
        if (mb_strlen($sql) > 8000) {
            return 'Câu SQL quá dài (tối đa 8000 ký tự)';
        }
        if (preg_match('/--|#|\/\*/', self::stripStrings($sql))) {
            return 'Không dùng comment trong SQL';
        }
        $bare = self::stripStrings(rtrim($sql, "; \t\n\r"));
        if (strpos($bare, ';') !== false) {
            return 'Chỉ được một câu lệnh';
        }
        if (!preg_match('/^\s*\(?\s*(SELECT|WITH)\b/i', $bare)) {
            return 'Chỉ cho phép câu SELECT (hoặc WITH ... SELECT)';
        }
        $deny = '/\b(INSERT|UPDATE|DELETE|REPLACE|MERGE|UPSERT|CREATE|ALTER|DROP|TRUNCATE|RENAME|GRANT|REVOKE|CALL|EXEC|EXECUTE|PREPARE|DEALLOCATE|HANDLER|LOAD|LOCK|UNLOCK|SET|DO|INTO|OUTFILE|DUMPFILE|LOAD_FILE|SLEEP|BENCHMARK|GET_LOCK|RELEASE_LOCK|SHUTDOWN|KILL|FLUSH|PROCEDURE|SHARE|TABLE|CURRENT_USER|SESSION_USER|SYSTEM_USER|PASSWORD)\b|\bUSER\s*\(|FOR\s+UPDATE|@@|\b(information_schema|mysql|performance_schema|sys)\s*\./i';
        if (preg_match($deny, $bare, $m)) {
            return 'Từ khoá không được phép trong truy vấn chỉ đọc: ' . strtoupper(trim($m[0]));
        }
        if ($guard) {
            // So khớp trên tên định danh (bỏ dấu backtick): `employee`.`password` → employee.password
            $ids = str_replace('`', '', $bare);
            foreach (['tables' => 'Bảng không được phép truy cập: ', 'cols' => 'Cột bị ẩn, không được truy cập: ', 'dbs' => 'Chỉ truy vấn trong CSDL 1Kho, không dùng database khác: '] as $k => $label) {
                if ($guard[$k] && preg_match('/(?<![\w$])(' . implode('|', array_map('preg_quote', $guard[$k])) . ')(?![\w$])/i', $ids, $m)) {
                    return $label . $m[1] . ($k === 'cols' ? ' — bỏ cột này khỏi câu lệnh' : '');
                }
            }
            // SELECT * / t.* trên bảng có cột ẩn → buộc liệt kê cột
            if (preg_match('/(\bSELECT\s+(?:(?:ALL|DISTINCT|DISTINCTROW|STRAIGHT_JOIN|SQL_\w+)\s+)*|,\s*|\.\s*)\*/i', $ids)
                && preg_match('/(?<![\w$])(' . implode('|', array_map('preg_quote', $guard['restricted'])) . ')(?![\w$])/i', $ids, $m)) {
                return 'Bảng ' . $m[1] . ' có cột bị ẩn: không dùng SELECT * — liệt kê tên cột cần lấy';
            }
        }
        return null;
    }

    /**
     * Danh sách chặn cho validateSql, lấy từ CSDL thật (cache 10 phút):
     * cols = cột bị ẩn (không trùng tên cột được phép), tables = bảng ngoài danh sách, dbs = database khác,
     * restricted = bảng có cột ẩn (cấm SELECT *).
     */
    public static function guard(Connection $db)
    {
        return \Yii::$app->cache->getOrSet(['gpt-guard', md5(serialize([self::TABLES, $db->dsn]))], function () use ($db) {
            $allowed = self::allowedColumns($db);
            $allowedCols = [];
            foreach ($allowed as $cols) {
                $allowedCols += array_fill_keys($cols, true);
            }
            $hidden = [];
            $restricted = [];
            foreach ($allowed as $table => $cols) {
                $diff = array_diff($db->getTableSchema($table, true)->columnNames, $cols);
                if ($diff) {
                    $restricted[] = $table;
                }
                foreach ($diff as $c) {
                    if (!isset($allowedCols[$c])) {
                        $hidden[$c] = true;
                    }
                }
            }
            $names = array_merge(array_keys($allowedCols), array_keys($allowed));
            $tables = array_values(array_diff($db->createCommand('SHOW TABLES')->queryColumn(), array_keys($allowed), array_keys($allowedCols)));
            $dbs = array_values(array_diff($db->createCommand('SHOW DATABASES')->queryColumn(), $names));
            return ['cols' => array_keys($hidden), 'tables' => $tables, 'dbs' => $dbs, 'restricted' => $restricted];
        }, 600);
    }

    /** Thay chuỗi '...' / "..." bằng '' để kiểm tra từ khoá không bị nhầm với nội dung chuỗi */
    private static function stripStrings($sql)
    {
        return preg_replace(['/\'(?:[^\'\\\\]|\\\\.|\'\')*\'/s', '/"(?:[^"\\\\]|\\\\.|"")*"/s'], "''", $sql);
    }

    /**
     * Cột được phép của từng bảng (bỏ cột ẩn), theo DB hiện tại của $db.
     * @return array [table => [col, ...]] theo thứ tự TABLES
     */
    public static function allowedColumns(Connection $db)
    {
        $all = (new Query())->select(['TABLE_NAME', 'COLUMN_NAME'])->from('information_schema.COLUMNS')
            ->where(['TABLE_SCHEMA' => new \yii\db\Expression('DATABASE()'), 'TABLE_NAME' => array_keys(self::TABLES)])
            ->orderBy(['TABLE_NAME' => SORT_ASC, 'ORDINAL_POSITION' => SORT_ASC])->all($db);
        $byTable = [];
        foreach ($all as $r) {
            $byTable[$r['TABLE_NAME']][] = $r['COLUMN_NAME'];
        }
        $out = [];
        foreach (self::TABLES as $table => $t) {
            if (!isset($byTable[$table])) {
                continue;
            }
            $out[$table] = array_values(array_filter($byTable[$table], function ($c) use ($t) {
                return (!isset($t['only']) || in_array($c, $t['only'], true)) && !in_array($c, $t['hide'] ?? [], true);
            }));
        }
        return $out;
    }

    /**
     * Tuỳ chọn (máy chủ riêng, có quyền CREATE USER): user MySQL chỉ đọc + GRANT SELECT theo cột — thêm lớp bảo vệ ở tầng MySQL.
     * @param Connection $db kết nối quản trị
     */
    public static function grantSql(Connection $db, $user, $host, $password)
    {
        $schema = $db->createCommand('SELECT DATABASE()')->queryScalar();
        $q = function ($s) use ($db) { return $db->quoteValue($s); };
        $sql = [
            "CREATE USER IF NOT EXISTS {$q($user)}@{$q($host)} IDENTIFIED BY {$q($password)};",
            "ALTER USER {$q($user)}@{$q($host)} IDENTIFIED BY {$q($password)};",
            // Thu hồi quyền cũ (nếu có) để danh sách luôn khớp với GptSchema
            "REVOKE ALL PRIVILEGES, GRANT OPTION FROM {$q($user)}@{$q($host)};",
        ];
        foreach (self::allowedColumns($db) as $table => $cols) {
            $full = count($cols) === count($db->getTableSchema($table, true)->columnNames);
            $sql[] = $full
                ? "GRANT SELECT ON `{$schema}`.`{$table}` TO {$q($user)}@{$q($host)};"
                : 'GRANT SELECT (' . self::colList($cols) . ") ON `{$schema}`.`{$table}` TO {$q($user)}@{$q($host)};";
        }
        $sql[] = 'FLUSH PRIVILEGES;';
        return $sql;
    }

    private static function colList(array $cols)
    {
        return implode(', ', array_map(function ($c) { return "`{$c}`"; }, $cols));
    }
}
