<?php

/* @var $this yii\web\View */
/* @var $page array trang đầu của danh sách sản phẩm */
/* @var $categories array */
/* @var $suppliers array */
/* @var $parts array */
/* @var $boms array */
/* @var $brands string[] */

use yii\helpers\Url;
use yii\web\View;
use backend\assets\AgrimacAsset;
use backend\components\AgrimacData as D;

$this->registerJsVar('AM_PRODUCTS', [
    'page'        => $page,
    'categories'  => $categories,
    'suppliers'   => $suppliers,
    'parts'       => $parts,
    'boms'        => (object)$boms,
    'sourceTypes' => D::SOURCE_TYPES,
    'uploadUrl'   => Url::to(['agrimac/upload-image']),
    'maxImages'   => 8,
    'brands'      => $brands,
    'types'       => D::PRODUCT_TYPES,
    'states'      => D::PUBLISH_STATES,
    'isAdmin'     => $this->params['amRole'] === 'admin',
], View::POS_HEAD);
$this->registerJsFile('@web/agrimac/js/am-products.js', ['depends' => AgrimacAsset::class]);

$field = function ($label, $input, $full = false, $hint = '') {
    return '<div class="am-field' . ($full ? ' am-field-full' : '') . '"><label>' . $label . '</label>' . $input
        . ($hint ? '<div class="am-field-hint">' . $hint . '</div>' : '') . '<div class="am-field-error"></div></div>';
};
?>
<div class="am-prod-layout" style="display:flex;gap:14px">
    <div class="am-prod-cats" style="width:200px;flex-shrink:0">
        <div class="am-card" style="overflow:hidden">
            <div class="am-prod-cats-head" style="padding:12px 14px;border-bottom:1px solid #f3f4f6;font-weight:700;font-size:13px">📂 Danh mục</div>
            <div id="am-cat-list"></div>
            <div style="padding:10px 14px;border-top:1px solid #f3f4f6">
                <button class="am-btn" data-action="new-category" style="width:100%;padding:7px;font-size:11px">+ Thêm danh mục</button>
            </div>
        </div>
    </div>

    <div class="am-prod-main" style="flex:1;min-width:0">
        <div class="am-row-between am-prod-toolbar" style="margin-bottom:12px;gap:10px">
            <input id="am-product-search" class="am-input" placeholder="🔍 Tìm theo tên hoặc mã sản phẩm..." style="max-width:360px">
            <select id="am-product-state" class="am-input" style="width:150px" aria-label="Lọc trạng thái đăng"><option value="">Mọi trạng thái</option><?php foreach (D::PUBLISH_STATES as $k => $l): ?><option value="<?= $k ?>"><?= $l ?></option><?php endforeach; ?></select>
            <span id="am-product-count" style="font-size:13px;color:#6b7280;margin-left:auto"></span>
            <a class="am-btn" href="<?= Url::to(['/agrimac/product-import']) ?>" style="text-decoration:none">Nhập / xuất Excel</a>
            <button class="am-btn" data-action="new-product">+ Thêm sản phẩm</button>
        </div>
        <div id="am-product-grid" class="am-grid-cards"></div>
        <div id="am-product-pager"></div>
    </div>
</div>

<div id="am-product-modal" class="am-modal am-hidden">
    <div class="am-modal-dialog" style="width:620px">
        <div class="am-modal-head am-dark-gradient">
            <div>
                <div id="am-pm-title" style="font-weight:800;font-size:15px;color:#fff">🚜 Thêm sản phẩm mới</div>
                <div id="am-pm-sub" style="font-size:11px;color:rgba(255,255,255,0.5);margin-top:2px">Tồn kho ban đầu = 0, tăng khi tạo phiếu nhập kho hoặc hoàn tất lắp ráp</div>
            </div>
            <button type="button" class="am-modal-close" data-action="close-modal">✕</button>
        </div>
        <form id="am-product-form" class="am-modal-body" novalidate>
            <div class="am-form-grid">
                <?= $field('Tên sản phẩm <span class="am-req">*</span>', '<input name="name" class="am-input" placeholder="VD: Kubota L3408">', true) ?>
                <?= $field('Mã sản phẩm', '<input name="code" class="am-input" readonly style="background:#f8fafc;color:#6b7280">', false, 'Tự sinh khi lưu') ?>
                <?= $field('Danh mục <span class="am-req">*</span><button type="button" class="am-quick-link" data-quick="category">+ Thêm nhanh</button>', '<select name="catId" class="am-input"></select>'
                    . '<div class="am-quick am-hidden" data-quick-box="category"><select data-quick-parent class="am-input"></select>'
                    . '<input data-quick-name class="am-input" placeholder="Tên danh mục mới">'
                    . '<div class="am-quick-actions"><button type="button" class="am-btn" data-quick-save>Lưu</button><button type="button" class="am-cancel" data-quick-cancel>Hủy</button></div></div>') ?>
                <?= $field('Nguồn hàng', '<select name="sourceType" class="am-input"></select>') ?>
                <?= $field('Nhà cung cấp<button type="button" class="am-quick-link" data-quick="supplier">+ Thêm nhanh</button>', '<select name="supId" class="am-input"></select>'
                    . '<div class="am-quick am-hidden" data-quick-box="supplier"><input data-quick-name class="am-input" placeholder="Tên nhà cung cấp mới">'
                    . '<input data-quick-phone class="am-input" placeholder="Số điện thoại (không bắt buộc)">'
                    . '<div class="am-quick-actions"><button type="button" class="am-btn" data-quick-save>Lưu</button><button type="button" class="am-cancel" data-quick-cancel>Hủy</button></div></div>', false, 'Bắt buộc khi nhập nguyên chiếc') ?>
                <?= $field('Giá bán lẻ (đ) <span class="am-req">*</span>', '<input name="price" type="text" inputmode="numeric" autocomplete="off" class="am-input am-money" placeholder="VD: 285.000.000">', false, 'Dùng cho đơn khách lẻ') ?>
                <?= $field('Giá đại lý (đ)', '<input name="dealerPrice" type="text" inputmode="numeric" autocomplete="off" class="am-input am-money" placeholder="VD: 260.000.000">', false, 'Giá chung cho mọi đại lý. Để trống = dùng giá bán lẻ') ?>
                <?= $field('Giá vốn (đ)', '<input name="cost" type="text" inputmode="numeric" autocomplete="off" class="am-input am-money" placeholder="VD: 240.000.000">', false, 'Tự lắp: có thể để trống, tính theo BOM') ?>
                <?= $field('Đơn vị tính <span class="am-req">*</span>', '<select name="unit" class="am-input">' . implode('', array_map(function ($u) { return '<option value="' . $u . '">' . $u . '</option>'; }, \backend\components\AgrimacData::PRODUCT_UNITS)) . '</select>') ?>
                <?= $field('Trọng lượng (kg)', '<input name="weight" type="number" min="0" class="am-input" placeholder="VD: 1450">') ?>
                <?= $field('Tồn tối thiểu', '<input name="minStock" type="number" min="0" class="am-input" value="3">', false, 'Dưới mức này sẽ cảnh báo sắp hết') ?>
                <div class="am-field am-field-full" data-field="images">
                    <label>Ảnh sản phẩm <span style="font-weight:400;color:#9ca3af">(tối đa 8 ảnh · JPG, PNG, WEBP · ≤ 5MB/ảnh · kéo thả để sắp xếp · ảnh đầu tiên là ảnh đại diện)</span></label>
                    <div id="am-pm-images" class="am-img-grid"></div>
                    <input type="file" id="am-pm-file" accept="image/jpeg,image/png,image/webp" multiple class="am-hidden">
                    <div class="am-field-error"></div>
                </div>
                <div class="am-field am-field-full am-hidden" data-field="bom" id="am-pm-bom">
                    <label>🔩 Linh kiện cấu thành / 1 <span data-bom-unit>máy</span> <span style="font-weight:400;color:#9ca3af">(BOM — kế toán bấm "Lấy tự động theo định mức" khi xuất kho cho đơn lắp ráp)</span></label>
                    <input type="hidden" name="bom">
                    <div id="am-pm-bom-box"></div>
                    <div class="am-field-error"></div>
                </div>
                <?= $field('Mô tả', '<textarea name="description" class="am-textarea" style="height:64px" placeholder="Mô tả ngắn về sản phẩm, trang bị đi kèm..."></textarea>', true) ?>
                <div class="am-field-full" style="border-top:1px solid #e5e7eb;padding-top:12px;font-weight:800;font-size:13px">🌐 Hiển thị web &amp; SEO</div>
                <input type="hidden" name="webSent" value="1">
                <?= $field('Trạng thái đăng', '<select name="publishState" class="am-input"></select>', false, 'Cần đủ: danh mục, thương hiệu, mô tả, ảnh chính có alt') ?>
                <?= $field('Giờ hẹn đăng', '<input name="publishAt" type="datetime-local" class="am-input">', false, 'Chỉ dùng khi chọn "Hẹn giờ đăng"') ?>
                <?= $field('Loại sản phẩm<button type="button" class="am-quick-link" data-spec-template>Chèn mẫu thông số</button>', '<select name="productType" class="am-input"><option value="">— Chưa chọn —</option>' . implode('', array_map(function ($k, $t) { return '<option value="' . $k . '">' . $t['label'] . '</option>'; }, array_keys(D::PRODUCT_TYPES), D::PRODUCT_TYPES)) . '</select>', false, 'Quyết định bộ thông số gợi ý') ?>
                <?= $field('Alias (đường dẫn)', '<input name="slug" class="am-input" maxlength="75" placeholder="Để trống: tự sinh từ tên">', false, 'Không dấu, tối đa 75 ký tự; khoá sau khi đã đăng') ?>
                <?= $field('Giá trên web', '<select name="priceContact" class="am-input"><option value="0">Hiện giá bán</option><option value="1">Ẩn giá, hiện "Liên hệ"</option></select>', true, 'Chọn "Liên hệ" thì khách không đặt hàng trực tiếp mà gửi yêu cầu báo giá') ?>
                <?= $field('Thương hiệu', '<input name="brand" class="am-input" maxlength="60" list="am-brand-list" placeholder="VD: Kubota"><datalist id="am-brand-list"></datalist>') ?>
                <?= $field('Model', '<input name="model" class="am-input" maxlength="60" placeholder="VD: L3408">') ?>
                <?= $field('Bảng thông số', '<textarea name="specTable" class="am-textarea" style="height:84px" placeholder="Công suất | 34 HP"></textarea>', true, 'Mỗi dòng một thông số: Tên | Giá trị') ?>
                <?= $field('Dùng cho model máy', '<input name="compatModels" class="am-input" placeholder="VD: L3408, M7040">', true, 'Cho phụ tùng, dầu mỡ. Cách nhau bằng dấu phẩy; web có trang "Phụ tùng cho {model}"') ?>
                <?= $field('Câu hỏi thường gặp', '<textarea name="faq" class="am-textarea" style="height:84px" placeholder="Máy dùng dầu gì? | Dầu diesel"></textarea>', true, 'Mỗi dòng: Câu hỏi | Trả lời') ?>
                <?= $field('Alt ảnh chính', '<input name="imageAlt" class="am-input" maxlength="255" placeholder="VD: Máy cày Kubota L3408 màu cam">', true, 'Mô tả nội dung ảnh đại diện') ?>
                <?= $field('Alt các ảnh còn lại', '<textarea name="imageAlts" class="am-textarea" style="height:52px" placeholder="Mỗi dòng cho một ảnh, từ ảnh thứ 2"></textarea>', true) ?>
                <?= $field('Video', '<textarea name="videos" class="am-textarea" style="height:52px" placeholder="Máy chạy thực tế | https://www.youtube.com/watch?v=..."></textarea>', true, 'Mỗi dòng: Tiêu đề | link YouTube hoặc file .mp4') ?>
                <?= $field('Tài liệu PDF<button type="button" class="am-quick-link" data-doc-upload>+ Tải file PDF</button>', '<textarea name="documents" class="am-textarea" style="height:52px" placeholder="Hướng dẫn sử dụng | /uploads/..."></textarea><input type="file" id="am-pm-doc" accept="application/pdf" class="am-hidden">', true, 'Mỗi dòng: Tiêu đề | link file .pdf') ?>
                <?= $field('Sản phẩm liên quan', '<input name="relatedCodes" class="am-input" placeholder="VD: SP00012, SP00015">', true, 'Nhập mã, cách nhau bằng dấu phẩy. Để trống: tự gợi ý cùng danh mục') ?>
                <?= $field('Từ khóa chính', '<input name="focusKeyword" class="am-input" maxlength="120" placeholder="VD: máy cày kubota l3408">', true, 'Nội bộ, chỉ để kiểm tra SEO bên dưới') ?>
                <?= $field('Tiêu đề SEO <span data-count="metaTitle" style="font-weight:400;color:#9ca3af"></span>', '<input name="metaTitle" class="am-input" maxlength="120" placeholder="Để trống: tự sinh từ tên + thương hiệu/model">', true, 'Tối đa 60 ký tự') ?>
                <?= $field('Mô tả SEO <span data-count="metaDescription" style="font-weight:400;color:#9ca3af"></span>', '<textarea name="metaDescription" class="am-textarea" maxlength="320" style="height:52px"></textarea>', true, '120–160 ký tự, không trùng sản phẩm khác') ?>
                <?= $field('Ảnh chia sẻ mạng xã hội<button type="button" class="am-quick-link" data-og-upload>+ Tải ảnh lên</button>', '<input name="ogImage" class="am-input" maxlength="255" placeholder="Để trống: lấy ảnh đại diện">'
                    . '<input type="file" id="am-pm-og" accept="image/jpeg,image/png,image/webp" class="am-hidden">'
                    . '<div data-og-preview class="am-hidden" style="margin-top:6px"><img alt="" style="max-width:100%;max-height:120px;border-radius:6px;border:1px solid #e5e7eb;display:block"></div>', false, 'Nên 1200×630 · JPG, PNG, WEBP ≤ 5MB · hoặc dán link /uploads/... | https://...') ?>
                <?= $field('Canonical', '<input name="canonicalUrl" class="am-input" maxlength="500" placeholder="Để trống: URL của sản phẩm">', false, 'Chỉ sửa trong trường hợp đặc biệt') ?>
                <?= $field('Công cụ tìm kiếm', '<select name="noindex" class="am-input"><option value="0">Cho lập chỉ mục (Index)</option><option value="1">Không lập chỉ mục (Noindex)</option></select>') ?>
                <?= $field('Đã duyệt SEO', '<select name="seoApproved" class="am-input"><option value="0">Chưa duyệt</option><option value="1">Đã duyệt</option></select>', false, 'Chỉ sản phẩm đã duyệt mới vào sitemap; CEO đánh dấu') ?>
                <div class="am-field-full" id="am-pm-seo"></div>
                <details class="am-field-full" id="am-pm-prices"><summary style="cursor:pointer;font-weight:700;font-size:12px">Lịch sử đổi giá</summary><div style="font-size:12px;padding:8px 0"></div></details>
            </div>
            <div id="am-pm-preview" class="am-pm-preview"></div>
        </form>
        <div class="am-modal-foot">
            <button type="button" class="am-cancel" data-action="close-modal">Hủy</button>
            <button type="submit" form="am-product-form" class="am-btn" id="am-pm-submit">💾 Lưu sản phẩm</button>
        </div>
    </div>
</div>

<div id="am-category-modal" class="am-modal am-hidden">
    <div class="am-modal-dialog" style="width:400px">
        <div class="am-modal-head am-dark-gradient">
            <div style="font-weight:800;font-size:15px;color:#fff">📂 Thêm danh mục</div>
            <button type="button" class="am-modal-close" data-action="close-modal">✕</button>
        </div>
        <form id="am-category-form" class="am-modal-body" novalidate>
            <?= $field('Tên danh mục <span class="am-req">*</span>', '<input name="name" class="am-input" placeholder="VD: Máy gặt đập liên hợp">', true) ?>
            <div style="height:12px"></div>
            <?= $field('Thuộc danh mục cha', '<select name="parentId" class="am-input"></select>', true, 'Để trống nếu là danh mục cấp 1') ?>
        </form>
        <div class="am-modal-foot">
            <button type="button" class="am-cancel" data-action="close-modal">Hủy</button>
            <button type="submit" form="am-category-form" class="am-btn">💾 Lưu danh mục</button>
        </div>
    </div>
</div>
