/* AgriMac – Sản phẩm: danh mục, lưới sản phẩm, form tạo/sửa */
(function ($, AM) {
    'use strict';

    var cfg = window.AM_PRODUCTS || {};
    var firstPage = cfg.page || { rows: [], total: 0, page: 1, pages: 1 };
    var products = firstPage.rows.slice(), categories = cfg.categories || [], suppliers = cfg.suppliers || [];
    var sourceTypes = cfg.sourceTypes || {};
    var parts = cfg.parts || [], boms = cfg.boms || {};
    var MAX_IMAGES = cfg.maxImages || 8, MAX_BYTES = 5 * 1024 * 1024;
    var IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
    var state = { cat: 'all', q: '', page: firstPage.page, pages: firstPage.pages, total: firstPage.total, editingId: null, images: [], uploads: [], xhr: null };

    function byId(list, id) {
        return list.filter(function (x) { return x.id === id; })[0] || null;
    }

    function specsOf(p) {
        var parts = [];
        if (p.hp) parts.push(p.hp + 'HP');
        if (p.drive) parts.push(p.drive);
        if (p.weight) parts.push(p.weight + 'kg');
        return parts.length ? parts.join(' · ') : (p.specs || '—');
    }

    /* ---------- Danh mục & lưới ---------- */
    /** Cây chuyên mục: mục cha luôn hiện, mục con chỉ hiện khi đang mở mục cha đó (hoặc một mục con của nó). */
    function renderCategories() {
        var active = byId(categories, state.cat), openParent = active ? (active.parent || active.id) : null;
        var total = categories.reduce(function (n, c) { return n + (c.parent ? 0 : c.count); }, 0);
        var html = '<div class="am-cat-item ' + (state.cat === 'all' ? 'active' : '') + '" data-cat="all">' +
            '<span class="am-cat-name">Tất cả sản phẩm</span><span class="am-count">' + total.toLocaleString('vi-VN') + '</span></div>';
        categories.forEach(function (c) {
            if (c.parent && c.parent !== openParent) return;
            var hasKids = !c.parent && categories.some(function (k) { return k.parent === c.id; });
            html += '<div class="am-cat-item ' + (c.parent ? 'am-cat-child ' : '') + (state.cat === c.id ? 'active' : '') + '" data-cat="' + c.id + '">' +
                '<span class="am-cat-name">' + (hasKids ? (openParent === c.id ? '▾ ' : '▸ ') : '') + AM.esc(c.name) + '</span>' +
                '<span class="am-count">' + c.count.toLocaleString('vi-VN') + '</span></div>';
        });
        $('#am-cat-list').html(html);
    }

    function loadPage(page) {
        if (state.xhr) state.xhr.abort();
        $('#am-product-grid').css('opacity', .5);
        state.xhr = AM.lookup('products', { q: state.q, state: state.publish || '', cat: state.cat === 'all' ? '' : state.cat, page: page || 1, perPage: 24 })
            .done(function (res) {
                AM.replace(products, res.rows);
                $.extend(state, { page: res.page, pages: res.pages, total: res.total });
                renderGrid();
            })
            .always(function () { $('#am-product-grid').css('opacity', ''); });
        return state.xhr;
    }

    function renderGrid() {
        var list = products;
        $('#am-product-count').text(state.total.toLocaleString('vi-VN') + ' sản phẩm');
        $('#am-product-pager').html(state.pages > 1 ? AM.pagerHtml(state.page, state.pages, state.total, 'sản phẩm') : '');
        if (!list.length) {
            $('#am-product-grid').html('<div class="am-empty" style="grid-column:1/-1;padding:40px;font-size:13px">Không có sản phẩm phù hợp</div>');
            return;
        }
        $('#am-product-grid').html(list.map(function (p) {
            var out = p.stock === 0, cat = byId(categories, p.catId), sup = byId(suppliers, p.supId);
            var stockText = out ? '⚠ Hết hàng' : 'Còn ' + p.stock + ' chiếc', cover = (p.images || [])[0];
            return '<div class="am-card am-product-card" data-card="' + AM.esc(p.id) + '" title="Xem chi tiết" style="cursor:pointer;overflow:hidden;border:1.5px solid ' + (out ? '#fecaca' : 'transparent') + '">' +
                (cover
                    ? '<div style="position:relative"><img class="am-product-thumb" src="' + AM.esc(cover) + '" alt="' + AM.esc(p.name) + '" loading="lazy" onerror="this.onerror=null;this.src=AM.NO_IMAGE">' +
                      '<span style="position:absolute;left:8px;top:8px;background:' + (out ? '#fee2e2' : 'rgba(15,32,39,.8)') + ';color:' + (out ? '#ef4444' : '#fbbf24') +
                      ';font-size:10px;font-weight:700;padding:2px 7px;border-radius:6px">' + stockText + '</span>' +
                      (p.images.length > 1 ? '<span style="position:absolute;right:8px;bottom:8px;background:rgba(15,32,39,.7);color:#fff;font-size:10px;padding:2px 6px;border-radius:6px">🖼 ' + p.images.length + '</span>' : '') + '</div>'
                    : '<div style="background:' + (out ? '#fef2f2' : 'linear-gradient(135deg,#0f2027,#1a3a4a)') + ';padding:18px 14px;text-align:center">' +
                      '<div style="font-size:34px">🚜</div>' +
                      '<div style="font-size:11px;color:' + (out ? '#ef4444' : '#fbbf24') + ';margin-top:4px;font-weight:700">' + stockText + '</div></div>') +
                '<div style="padding:12px 14px">' +
                '<div style="font-weight:800;font-size:12px;margin-bottom:3px;line-height:1.3">' + AM.esc(p.name) + '</div>' +
                '<div style="font-size:10px;color:#9ca3af;margin-bottom:4px">#' + AM.esc(p.id) + ' · ' + AM.esc(cat ? cat.name.split('(')[0].trim() : '—') + '</div>' +
                '<div style="font-size:10px;color:#6b7280;margin-bottom:6px">' + AM.esc(specsOf(p)) + ' · <b style="color:' + (p.webShow ? '#059669' : p.publishState === 'pending' ? '#d97706' : '#9ca3af') + '">' + (p.webShow ? '🌐 ' : '') + AM.esc((cfg.states || {})[p.publishState] || 'Nháp') + '</b></div>' +
                '<div style="font-size:13px;font-weight:800;color:#059669;margin-bottom:3px">' + AM.money(p.price) + ' <span style="font-size:10px;color:#9ca3af;font-weight:600">/' + AM.esc(p.unit || 'Cái') + '</span></div>' +
                (p.dealerPrice ? '<div style="font-size:10px;color:#6b7280;margin-bottom:3px">Giá đại lý: <b style="color:#0369a1">' + AM.money(p.dealerPrice) + '</b></div>' : '') +
                '<div style="font-size:10px;color:#9ca3af;margin-bottom:' + (canAssemble(p) ? 3 : 8) + 'px">Vốn: ' + AM.money(p.cost) + ' · NCC: ' + AM.esc(sup ? sup.name.split(' ')[0] : '—') + '</div>' +
                (canAssemble(p) ? '<div style="font-size:10px;margin-bottom:8px;color:' + ((boms[p.name] || []).length ? '#0369a1' : '#f59e0b') + '">🔩 ' +
                    ((boms[p.name] || []).length ? 'BOM ' + boms[p.name].length + ' linh kiện · ' + AM.money(bomCost(boms[p.name])) + '/máy' : 'Chưa khai báo BOM') + '</div>' : '') +
                '<div class="am-card-actions">' +
                '<button data-edit="' + AM.esc(p.id) + '" style="flex:1;padding:5px;background:#f1f5f9;border:none;border-radius:6px;cursor:pointer;font-size:10px;font-weight:600">Sửa</button>' +
                (canAssemble(p) ? '<button data-bom-edit="' + AM.esc(p.id) + '" style="flex:1;padding:5px;background:#e0f2fe;border:none;border-radius:6px;cursor:pointer;font-size:10px;font-weight:700;color:#0369a1">🔩 BOM</button>' : '') +
                (AM.canOpen('orders') ? '<button data-order="' + AM.esc(p.id) + '" style="flex:1;padding:5px;background:#0f2027;border:none;border-radius:6px;cursor:pointer;font-size:10px;font-weight:700;color:#fbbf24">Đặt hàng</button>' : '') +
                '</div></div></div>';
        }).join(''));
    }

    function canAssemble(p) {
        // Thẻ sản phẩm chỉ hiện dòng/nút BOM với hàng tự lắp hoặc đã khai báo linh kiện
        return p.sourceType !== 'import' || (boms[p.name] || []).length > 0;
    }

    function partById(id) {
        return parts.filter(function (x) { return x.id === id; })[0] || null;
    }

    function bomCost(bom) {
        return (bom || []).reduce(function (s, b) { var x = partById(b.id); return s + (x ? x.cost * b.qty : 0); }, 0);
    }

    /* ---------- BOM mặc định ---------- */
    var bomDraft = [];

    /** Bảng linh kiện + ô chọn thêm (dùng cho popup BOM và form sản phẩm) */
    function bomTableHtml(draft) {
        var rows = draft.map(function (b) {
            var x = partById(b.id);
            if (!x) return '';
            return '<tr><td style="padding:6px 8px"><div style="font-weight:600;font-size:12px">' + AM.esc(x.name) + '</div>' +
                '<div style="font-size:10px;color:#9ca3af">' + AM.esc(x.id + ' · ' + x.cat + ' · ' + AM.money(x.cost) + '/' + x.unit) + '</div></td>' +
                '<td style="padding:6px 8px;width:70px"><input type="number" min="1" value="' + b.qty + '" data-bom-qty="' + x.id + '" class="am-input" style="padding:4px 6px;text-align:center"></td>' +
                '<td style="padding:6px 8px;text-align:right;font-weight:700;font-size:12px;white-space:nowrap">' + AM.money(x.cost * b.qty) + '</td>' +
                '<td style="padding:6px 4px;width:30px"><button type="button" data-bom-del="' + x.id + '" style="background:#fee2e2;border:none;color:#ef4444;border-radius:5px;padding:2px 7px;cursor:pointer">✕</button></td></tr>';
        }).join('');
        var avail = parts.filter(function (x) { return !draft.some(function (b) { return b.id === x.id; }); });
        return '<div style="border:1.5px solid #e5e7eb;border-radius:8px;overflow:hidden">' +
            (rows ? '<table style="width:100%;border-collapse:collapse">' + rows + '</table>'
                  : '<div class="am-empty" style="padding:18px;font-size:12px">Chưa có linh kiện — thêm bên dưới</div>') +
            '<div style="display:flex;gap:6px;padding:8px;background:#f8fafc;border-top:1px solid #f3f4f6">' +
            '<select data-bom-pick class="am-input" style="flex:1"><option value="">— Chọn linh kiện để thêm —</option>' + avail.map(function (x) {
                return '<option value="' + x.id + '">' + AM.esc(x.cat + ' · ' + x.name + ' (' + AM.money(x.cost) + ')') + '</option>';
            }).join('') + '</select>' +
            '<input type="number" min="1" value="1" data-bom-pick-qty class="am-input" style="width:64px;text-align:center">' +
            '<button type="button" data-bom-add class="am-btn" style="padding:6px 12px">+ Thêm</button></div></div>';
    }

    /** Gắn sự kiện thêm / xoá / sửa SL cho bảng linh kiện trong $box; getDraft() trả mảng đang sửa */
    function bindBomEditor($box, getDraft, redraw) {
        $box.on('click', '[data-bom-add]', function () {
            var id = $box.find('[data-bom-pick]').val(), qty = Math.max(1, Math.floor(+$box.find('[data-bom-pick-qty]').val() || 1));
            if (!id) return;
            getDraft().push({ id: id, qty: qty });
            redraw();
        }).on('click', '[data-bom-del]', function () {
            var id = $(this).data('bom-del'), draft = getDraft();
            for (var i = draft.length - 1; i >= 0; i--) if (draft[i].id === id) draft.splice(i, 1);
            redraw();
        }).on('change', '[data-bom-qty]', function () {
            var id = $(this).data('bom-qty'), qty = Math.max(1, Math.floor(+this.value || 1));
            getDraft().forEach(function (b) { if (b.id === id) b.qty = qty; });
            redraw();
        });
    }

    function renderBomEditor(api, product) {
        var total = bomCost(bomDraft);
        api.html('bom', '<label style="display:block;font-size:12px;font-weight:700;color:#374151;margin-bottom:5px">Danh sách linh kiện / 1 máy</label>' + bomTableHtml(bomDraft));
        var diff = total - product.cost;
        api.preview(bomDraft.length
            ? '<div style="background:#f0f9ff;border:1.5px solid #bae6fd;border-radius:8px;padding:10px 14px;font-size:12px;color:#374151;line-height:1.7">' +
              '<div class="am-row-between"><span>Giá vốn theo BOM / máy</span><b style="font-size:15px;color:#0369a1">' + AM.money(total) + '</b></div>' +
              '<div class="am-row-between"><span>Giá vốn đang khai báo</span><b>' + AM.money(product.cost) + '</b></div>' +
              (product.cost && diff !== 0 ? '<div style="color:' + (diff > 0 ? '#ef4444' : '#059669') + '">Chênh lệch ' + (diff > 0 ? '+' : '−') + AM.money(Math.abs(diff)) + '</div>' : '') +
              '<div class="am-row-between"><span>Lãi gộp / máy theo BOM</span><b style="color:' + (product.price - total > 0 ? '#059669' : '#ef4444') + '">' + AM.money(product.price - total) + '</b></div></div>'
            : '');
    }

    function openBomForm(product) {
        bomDraft = (boms[product.name] || []).map(function (b) { return { id: b.id, qty: b.qty }; });
        var api = AM.form.open({
            title: '🔩 BOM mặc định — ' + product.name,
            sub: 'Kế toán bấm "⚡ Lấy tự động theo định mức" khi xuất linh kiện cho đơn lắp ráp; có thể sửa riêng từng đơn',
            width: 640,
            submitLabel: '💾 Lưu BOM',
            submitColor: '#0ea5e9',
            fields: [
                { name: 'bom', type: 'html' },
                { name: 'updateCost', label: 'Giá vốn sản phẩm', type: 'select', full: true,
                  options: [['1', 'Cập nhật giá vốn = tổng BOM'], ['0', 'Giữ nguyên giá vốn đang khai báo']] }
            ],
            values: { updateCost: product.cost ? '0' : '1' },
            onChange: function (a, name) { if (name === null) renderBomEditor(a, product); },
            validate: function () { return bomDraft.length ? {} : { updateCost: 'BOM cần ít nhất 1 linh kiện' }; },
            onSubmit: function (v) {
                return AM.api('bom.save', { productId: product.id, items: bomDraft, updateCost: v.updateCost === '1' ? 1 : 0 }).done(function (data) {
                    $.each(boms, function (k) { delete boms[k]; });
                    $.extend(boms, data.boms);
                    $.extend(product, data.product);
                    render();
                });
            }
        });
        bindBomEditor(api.$form, function () { return bomDraft; }, function () { renderBomEditor(api, product); });
    }

    /* ---------- BOM trong form sản phẩm ---------- */
    var pmBom = [];

    function renderPmBom() {
        // Luôn cho khai báo linh kiện cấu thành (kể cả hàng nhập nguyên chiếc — để lắp ráp / bảo hành theo định mức)
        var $f = $('#am-product-form'), show = true;
        $('#am-pm-bom').toggleClass('am-hidden', !show).find('[data-bom-unit]').text(($f.find('[name="unit"]').val() || 'Cái').toLowerCase());
        if (!show) return;
        var total = bomCost(pmBom);
        $('#am-pm-bom-box').html(bomTableHtml(pmBom) + (pmBom.length
            ? '<div style="font-size:12px;color:#0369a1;margin-top:6px">Giá vốn theo linh kiện: <b>' + AM.money(total) + '</b>' +
              (+$f.find('[name="cost"]').val() ? '' : ' — để trống ô Giá vốn thì hệ thống lấy số này') + '</div>'
            : '<div style="font-size:11px;color:#9ca3af;margin-top:6px">Có thể khai báo sau; đơn lắp ráp cần BOM để lấy linh kiện tự động.</div>'));
    }

    function render() {
        renderCategories();
        renderGrid();
    }

    /* ---------- Popup ---------- */
    function openModal(id) { $(id).removeClass('am-hidden').find('input:not([readonly]),select').first().trigger('focus'); }
    var closeModals = AM.closeModals;

    function categoryOptions(parentsOnly) {
        return categories.filter(function (c) { return !parentsOnly || !c.parent; }).map(function (c) {
            return '<option value="' + c.id + '">' + (c.parent ? '— ' : '') + AM.esc(c.name) + '</option>';
        }).join('');
    }

    function fillOptions() {
        var $f = $('#am-product-form');
        $f.find('[name="catId"]').html('<option value="">— Chọn danh mục —</option>' + categoryOptions());
        $f.find('[name="sourceType"]').html('<option value="">— Chưa xác định —</option>' + $.map(sourceTypes, function (label, key) {
            return '<option value="' + key + '">' + AM.esc(label) + '</option>';
        }).join(''));
        fillSuppliers();
    }

    function fillSuppliers() {
        $('#am-product-form [name="supId"]').html('<option value="">— Không có —</option>' + suppliers.map(function (s) {
            return '<option value="' + s.id + '">' + AM.esc(s.name) + '</option>';
        }).join(''));
    }

    /* ---------- Thêm nhanh danh mục / nhà cung cấp ngay trong form sản phẩm ---------- */
    function quickBox(kind) { return $('#am-product-form [data-quick-box="' + kind + '"]'); }

    function closeQuick(kind) { quickBox(kind).addClass('am-hidden').find('input').val(''); }

    function openQuick(kind) {
        var $box = quickBox(kind);
        if (!$box.hasClass('am-hidden')) return closeQuick(kind);
        if (kind === 'category') {
            $box.find('[data-quick-parent]').html('<option value="">— Danh mục cấp 1 —</option>' + categories.filter(function (c) { return !c.parent; }).map(function (c) {
                return '<option value="' + c.id + '">Thuộc: ' + AM.esc(c.name) + '</option>';
            }).join(''));
        }
        $box.removeClass('am-hidden').find('[data-quick-name]').trigger('focus');
    }

    function saveQuick(kind) {
        var $f = $('#am-product-form'), $box = quickBox(kind), name = $.trim($box.find('[data-quick-name]').val());
        var field = kind === 'category' ? 'catId' : 'supId';
        if (!name) return setError($f, field, kind === 'category' ? 'Nhập tên danh mục mới' : 'Nhập tên nhà cung cấp mới');
        var $btn = $box.find('[data-quick-save]').prop('disabled', true);
        var req = kind === 'category'
            ? AM.api('category.save', { name: name, parentId: $box.find('[data-quick-parent]').val() })
            : AM.api('supplier.save', { name: name, contact: $.trim($box.find('[data-quick-phone]').val()) });
        req.done(function (data) {
            if (kind === 'category') {
                AM.replace(categories, data.categories);
                $f.find('[name="catId"]').html('<option value="">— Chọn danh mục —</option>' + categoryOptions());
                renderCategories();
            } else {
                AM.replace(suppliers, data.suppliers);
                fillSuppliers();
            }
            $f.find('[name="' + field + '"]').val(String(data.id)).closest('.am-field').removeClass('has-error').find('.am-field-error').text('');
            closeQuick(kind);
        }).fail(function (err) {
            err.handled = true;
            var msg = $.map(err.errors || {}, function (m) { return m; })[0] || err.message;
            setError($f, field, msg);
        }).always(function () { $btn.prop('disabled', false); });
    }

    function clearErrors($form) {
        $form.find('.am-field').removeClass('has-error').find('.am-field-error').text('');
    }

    /** Ảnh xem trước của ô "Ảnh chia sẻ mạng xã hội" */
    function renderOgPreview() {
        var url = $.trim($('#am-product-form [name="ogImage"]').val()), $box = $('#am-product-form [data-og-preview]');
        var ok = /^(\/uploads\/|https:\/\/)\S+$/.test(url);
        $box.toggleClass('am-hidden', !ok).find('img').attr('src', ok ? url : '');
    }

    function setError($form, name, msg) {
        $form.find('[name="' + name + '"]').closest('.am-field').addClass('has-error').find('.am-field-error').text(msg);
    }

    function readForm($form) {
        var data = {};
        $.each($form.serializeArray(), function (_, f) { data[f.name] = $.trim(f.value); });
        return data;
    }

    /* ---------- Ảnh sản phẩm ---------- */
    function uploading() {
        return state.images.filter(function (img) { return img.uploading; }).length;
    }

    function renderImages() {
        var html = state.images.map(function (img, i) {
            return '<div draggable="true" class="am-img-tile' + (i === 0 ? ' cover' : '') + '" data-key="' + img.key + '">' +
                '<img src="' + AM.esc(img.preview || img.url) + '" alt="">' +
                (i === 0 ? '<span class="am-img-cover">ẢNH ĐẠI DIỆN</span>' : '') +
                (img.uploading
                    ? '<div class="am-img-progress">Đang tải ' + img.progress + '%<div class="am-bar"><div style="width:' + img.progress + '%"></div></div></div>'
                    : '<div class="am-img-actions">' + (i > 0 ? '<button type="button" data-img-cover="' + img.key + '">★ Đại diện</button>' : '<span></span>') +
                      '<button type="button" data-img-remove="' + img.key + '" title="Xoá ảnh">✕</button></div>') +
                '</div>';
        }).join('');
        if (state.images.length < MAX_IMAGES) {
            html += '<button type="button" class="am-img-add" data-img-add><span>＋</span>' +
                (state.images.length ? 'Thêm ảnh' : 'Chọn hoặc kéo thả ảnh') + '<em style="font-style:normal;font-weight:400">' + state.images.length + '/' + MAX_IMAGES + '</em></button>';
        }
        $('#am-pm-images').html(html);
    }

    function imageError(msg) {
        $('[data-field="images"]').addClass('has-error').find('.am-field-error').text(msg);
    }

    function uploadImage(file) {
        var img = { key: 'img' + Date.now() + Math.random().toString(36).slice(2, 7), preview: URL.createObjectURL(file), uploading: true, progress: 0 };
        state.images.push(img);
        var data = new FormData();
        data.append('file', file);
        var xhr = $.ajax({
            url: cfg.uploadUrl, type: 'POST', data: data, processData: false, contentType: false, dataType: 'json',
            xhr: function () {
                var x = new window.XMLHttpRequest();
                x.upload.addEventListener('progress', function (e) {
                    if (!e.lengthComputable) return;
                    img.progress = Math.round(e.loaded / e.total * 100);
                    $('.am-img-tile[data-key="' + img.key + '"] .am-img-progress').html('Đang tải ' + img.progress + '%<div class="am-bar"><div style="width:' + img.progress + '%"></div></div>');
                });
                return x;
            }
        }).done(function (res) {
            if (res && res.status) {
                img.url = res.url;
                img.uploading = false;
            } else {
                dropImage(img.key);
                imageError(file.name + ': ' + ((res && res.message) || 'tải ảnh thất bại'));
            }
        }).fail(function (x, status) {
            dropImage(img.key);
            if (status !== 'abort') imageError(file.name + ': tải ảnh thất bại (' + (x.status || 'mất kết nối') + ')');
        }).always(function () {
            URL.revokeObjectURL(img.preview);
            delete img.preview;
            state.uploads = state.uploads.filter(function (u) { return u !== xhr; });
            renderImages();
        });
        state.uploads.push(xhr);
    }

    function dropImage(key) {
        state.images = state.images.filter(function (img) { return img.key !== key; });
    }

    function addFiles(files) {
        $('[data-field="images"]').removeClass('has-error').find('.am-field-error').text('');
        var rejected = [];
        $.each(files, function (_, file) {
            if (IMAGE_TYPES.indexOf(file.type) < 0) return rejected.push(file.name + ': không phải JPG/PNG/WEBP');
            if (file.size > MAX_BYTES) return rejected.push(file.name + ': vượt 5MB');
            if (state.images.length >= MAX_IMAGES) return rejected.push(file.name + ': đã đủ ' + MAX_IMAGES + ' ảnh');
            uploadImage(file);
        });
        renderImages();
        if (rejected.length) imageError(rejected.join(' · '));
    }

    function openProductForm(id) {
        var $f = $('#am-product-form'), p = id ? byId(products, id) : null;
        state.editingId = id || null;
        state.uploads.forEach(function (x) { x.abort(); });
        state.images = ((p && p.images) || []).map(function (url, i) { return { key: 'saved' + i, url: url }; });
        renderImages();
        fillOptions();
        $f[0].reset();
        closeQuick('category');
        closeQuick('supplier');
        clearErrors($f);
        $('#am-pm-title').text(p ? '✏️ Sửa sản phẩm ' + p.id : '🚜 Thêm sản phẩm mới');
        $('#am-pm-sub').text(p ? 'Tồn kho hiện tại: ' + p.stock + ' chiếc (thay đổi qua phiếu kho)' : 'Tồn kho ban đầu = 0, tăng khi tạo phiếu nhập kho hoặc hoàn tất lắp ráp');
        $('#am-pm-submit').text(p ? '💾 Cập nhật' : '💾 Lưu sản phẩm');
        // Kinh doanh không tự đăng: chỉ thấy các trạng thái được phép + trạng thái hiện tại
        var current = p ? p.publishState : 'draft';
        $f.find('[name="publishState"]').html($.map(cfg.states || {}, function (label, k) {
            return cfg.isAdmin || k === current || ['published', 'scheduled'].indexOf(k) < 0 ? '<option value="' + k + '">' + AM.esc(label) + '</option>' : null;
        }).join(''));
        $f.find('[name="seoApproved"]').find('option').prop('disabled', false).filter(function () { return !cfg.isAdmin && this.value !== String(p ? p.seoApproved : 0); }).prop('disabled', true);
        $('#am-pm-prices').prop('open', false).toggle(!!p).find('div').text('');
        if (p) {
            $.each(['name', 'catId', 'sourceType', 'supId', 'price', 'dealerPrice', 'cost', 'unit', 'weight', 'minStock', 'description', 'publishState', 'publishAt', 'productType', 'compatModels', 'imageAlts', 'videos', 'documents', 'relatedCodes', 'focusKeyword', 'ogImage', 'canonicalUrl', 'noindex', 'seoApproved', 'slug', 'brand', 'model', 'imageAlt', 'metaTitle', 'metaDescription', 'priceContact', 'specTable', 'faq'], function (_, k) {
                $f.find('[name="' + k + '"]').val(p[k] === undefined || p[k] === null ? '' : p[k]);
            });
            $f.find('[name="code"]').val(p.id);
        } else {
            $f.find('[name="code"]').val('');
            $f.find('[name="catId"]').val(state.cat !== 'all' ? state.cat : '');
            $f.find('[name="minStock"]').val(3);
            $f.find('[name="unit"]').val('Cái');
        }
        $f.find('[name="slug"]').prop('readonly', !!(p && p.slugLocked));
        renderOgPreview();
        $('#am-brand-list').html((cfg.brands || []).map(function (b) { return '<option value="' + AM.esc(b) + '">'; }).join(''));
        renderCounters();
        pmBom = ((p && boms[p.name]) || []).map(function (b) { return { id: b.id, qty: b.qty }; });
        renderPmBom();
        renderPreview();
        renderSeoCheck();
        openModal('#am-product-modal');
    }

    /** Đếm ký tự tiêu đề / mô tả SEO, tô đỏ khi ngoài khoảng khuyến nghị */
    function renderCounters() {
        $.each({ metaTitle: [0, 60], metaDescription: [120, 160] }, function (k, range) {
            var n = $.trim($('#am-product-form [name="' + k + '"]').val()).length;
            $('[data-count="' + k + '"]').text(n ? '(' + n + '/' + range[1] + ')' : '').css('color', n && (n > range[1] || n < range[0]) ? '#ef4444' : '#9ca3af');
        });
    }

    /** Cảnh báo SEO (không chặn lưu): từ khóa chính có trong tiêu đề, mô tả, alt; độ dài */
    function renderSeoCheck() {
        var d = readForm($('#am-product-form')), kw = d.focusKeyword.toLowerCase(), warn = [];
        var has = function (v) { return (v || '').toLowerCase().indexOf(kw) >= 0; };
        if (kw) {
            if (!has(d.metaTitle || d.name)) warn.push('Tiêu đề chưa chứa từ khóa chính');
            if (!has(d.metaDescription || d.description)) warn.push('Mô tả chưa chứa từ khóa chính');
            if (!has(d.imageAlt)) warn.push('Alt ảnh chính chưa chứa từ khóa chính');
        }
        if (d.metaTitle.length > 60) warn.push('Tiêu đề SEO dài hơn 60 ký tự');
        if (d.metaDescription && (d.metaDescription.length < 120 || d.metaDescription.length > 160)) warn.push('Mô tả SEO nên dài 120–160 ký tự');
        $('#am-pm-seo').html(warn.length ? '<div style="font-size:12px;color:#b45309;background:#fffbeb;border-radius:8px;padding:8px 12px">⚠ ' + warn.map(AM.esc).join('<br>⚠ ') + '</div>'
            : kw ? '<div style="font-size:12px;color:#059669">✓ Tiêu đề, mô tả và alt đều có từ khóa chính</div>' : '');
    }

    function renderPreview() {
        var d = readForm($('#am-product-form')), price = +d.price || 0, cost = +d.cost || 0, html = '';
        var specs = specsOf({ weight: d.weight });
        if (specs !== '—') {
            html += '<div style="font-size:11px;color:#6b7280;margin-bottom:6px">Thông số hiển thị: <b style="color:#374151">' + AM.esc(specs) + '</b></div>';
        }
        if (price > 0 && cost > 0) {
            var profit = price - cost, pct = Math.round(profit / price * 100), ok = profit > 0;
            html += '<div style="background:' + (ok ? '#f0fdf4' : '#fff5f5') + ';border:1.5px solid ' + (ok ? '#bbf7d0' : '#fecaca') +
                ';border-radius:8px;padding:10px 14px;display:flex;justify-content:space-between;align-items:center">' +
                '<span style="font-size:12px;color:#6b7280">' + (ok ? '💹 Lãi gộp dự kiến / máy' : '⚠ Giá vốn đang cao hơn giá bán') + '</span>' +
                '<span style="font-weight:900;font-size:15px;color:' + (ok ? '#059669' : '#ef4444') + '">' + (ok ? AM.money(profit) : '-' + AM.money(-profit)) + ' (' + pct + '%)</span></div>';
        }
        if (cost > 0 && +d.dealerPrice > 0 && +d.dealerPrice < cost) {
            html += '<div style="color:#ef4444;font-weight:700;font-size:12px;margin-top:6px">⚠ Giá đại lý thấp hơn giá vốn ' + AM.money(cost - d.dealerPrice) + '</div>';
        }
        $('#am-pm-preview').html(html);
    }

    function validateProduct(d) {
        var errors = {}, name = d.name.toLowerCase();
        if (!d.name) errors.name = 'Vui lòng nhập tên sản phẩm';
        else if (d.name.length > 255) errors.name = 'Tên tối đa 255 ký tự';
        else if (products.some(function (p) { return p.id !== state.editingId && p.name.toLowerCase() === name; })) errors.name = 'Tên sản phẩm đã tồn tại';
        if (!d.catId) errors.catId = 'Vui lòng chọn danh mục';
        if (!(+d.price > 0)) errors.price = 'Giá bán phải lớn hơn 0';
        // Như server: chỉ bắt buộc khi tạo mới (sản phẩm cũ chưa có NCC vẫn sửa được)
        if (!state.editingId && d.sourceType === 'import' && !d.supId) errors.supId = 'Hàng nhập nguyên chiếc cần chọn nhà cung cấp';
        if (d.dealerPrice !== '' && +d.dealerPrice > +d.price && +d.price > 0) errors.dealerPrice = 'Giá đại lý đang cao hơn giá bán lẻ';
        $.each(['cost', 'dealerPrice', 'weight', 'minStock'], function (_, k) {
            if (d[k] !== '' && (isNaN(+d[k]) || +d[k] < 0 || Math.floor(+d[k]) !== +d[k])) errors[k] = 'Phải là số nguyên không âm';
        });
        return errors;
    }

    function saveProduct() {
        var $f = $('#am-product-form'), d = readForm($f), errors = validateProduct(d);
        clearErrors($f);
        if (uploading()) errors.images = 'Đang tải ' + uploading() + ' ảnh, vui lòng chờ tải xong rồi lưu';
        if (!$.isEmptyObject(errors)) {
            $.each(errors, function (k, msg) { k === 'images' ? imageError(msg) : setError($f, k, msg); });
            $f.find('.has-error').first().find('input,select').trigger('focus');
            return;
        }
        var $btn = $('#am-pm-submit'), label = $btn.text();
        $btn.prop('disabled', true).text('⏳ Đang lưu...');
        var bomTotal = bomCost(pmBom), floor = Math.max(+d.cost || 0, bomTotal);
        if (floor && +d.price < floor && !window.confirm('Giá bán ' + AM.money(+d.price) + ' thấp hơn giá vốn / định mức ' + AM.money(floor) + '. Vẫn lưu?')) {
            $btn.prop('disabled', false).text(label);
            return setError($f, 'price', 'Thấp hơn giá vốn / định mức ' + AM.money(floor));
        }
        AM.api('product.save', $.extend({}, d, {
            id: state.editingId || '', images: state.images.map(function (img) { return img.url; }),
            bomSent: 1, bom: pmBom
        })).done(function (data) {
            if (data.boms) {
                $.each(boms, function (k) { delete boms[k]; });
                $.extend(boms, data.boms);
            }
            var p = byId(products, data.product.id);
            if (p) {
                $.extend(p, data.product);
            } else {
                products.unshift(data.product);
                state.total += 1;
            }
            AM.replace(categories, data.categories);
            closeModals();
            render();
        }).fail(function (err) {
            err.handled = !$.isEmptyObject(err.errors);
            $.each(err.errors, function (k, msg) { k === 'images' ? imageError(msg) : setError($f, k, msg); });
        }).always(function () {
            $btn.prop('disabled', false).text(label);
        });
    }

    function saveCategory() {
        var $f = $('#am-category-form'), name = $.trim($f.find('[name="name"]').val());
        clearErrors($f);
        if (!name) return setError($f, 'name', 'Vui lòng nhập tên danh mục');
        AM.api('category.save', { name: name, parentId: $f.find('[name="parentId"]').val() }).done(function (data) {
            AM.replace(categories, data.categories);
            state.cat = data.id;
            closeModals();
            render();
            loadPage(1);
        }).fail(function (err) {
            err.handled = !$.isEmptyObject(err.errors);
            $.each(err.errors, function (k, msg) { setError($f, k, msg); });
        });
    }

    $(function () {
        render();

        $('#am-cat-list').on('click', '.am-cat-item', function () {
            state.cat = String($(this).data('cat'));
            renderCategories();
            loadPage(1);
        });
        $('#am-product-pager').on('click', '[data-page]:not(:disabled)', function () {
            loadPage(+$(this).data('page'));
            $('.am-content').scrollTop(0);
        });
        var searchTimer;
        $('#am-product-search').on('input', function () {
            var q = $.trim(this.value);
            clearTimeout(searchTimer);
            searchTimer = setTimeout(function () { state.q = q; loadPage(1); }, 300);
        });
        $('#am-product-state').on('change', function () { state.publish = this.value; loadPage(1); });
        $('#am-pm-prices').on('toggle', function () {
            if (!this.open || !state.editingId) return;
            var $box = $(this).find('div').text('Đang tải...');
            AM.lookup('price-log', { code: state.editingId }).done(function (res) {
                $box.html((res.rows || []).map(function (r) {
                    return '<div>' + AM.esc(r.date) + ' · ' + AM.esc(r.field) + ': ' + AM.money(r.price) + ' → <b>' + AM.money(r.newPrice) + '</b> · ' + AM.esc(r.by) + '</div>';
                }).join('') || 'Chưa có lần đổi giá nào');
            }).fail(function () { $box.text('Không tải được lịch sử giá'); });
        });
        $('#am-product-form').on('click', '[data-spec-template]', function (e) {
            e.preventDefault();
            var $f = $('#am-product-form'), type = (cfg.types || {})[$f.find('[name="productType"]').val()], $t = $f.find('[name="specTable"]');
            if (!type) return setError($f, 'productType', 'Chọn loại sản phẩm trước');
            var lines = $t.val().split('\n').filter(function (l) { return $.trim(l); });
            type.specs.forEach(function (s) {
                var p = s.split('|');
                if (!lines.some(function (l) { return $.trim(l.split('|')[0]).toLowerCase() === p[0].toLowerCase(); })) lines.push(p[0] + ' | ' + (p[1] || ''));
            });
            $t.val(lines.join('\n')).trigger('focus');
        }).on('click', '[data-doc-upload]', function (e) { e.preventDefault(); $('#am-pm-doc').val('').trigger('click'); });
        $('#am-product-form').on('click', '[data-og-upload]', function (e) { e.preventDefault(); $('#am-pm-og').val('').trigger('click'); })
            .on('input change', '[name="ogImage"]', renderOgPreview);
        $('#am-pm-og').on('change', function () {
            var file = this.files[0], $f = $('#am-product-form'), $btn = $f.find('[data-og-upload]'), fd = new FormData();
            if (!file) return;
            fd.append('file', file);
            $btn.prop('disabled', true).text('Đang tải...');
            $.ajax({ url: cfg.uploadUrl, type: 'POST', data: fd, processData: false, contentType: false, dataType: 'json' }).done(function (res) {
                if (!res || !res.status) return setError($f, 'ogImage', (res && res.message) || 'Tải ảnh thất bại');
                $f.find('[name="ogImage"]').val(res.url).trigger('input');
                $f.find('[name="ogImage"]').closest('.am-field').removeClass('has-error').find('.am-field-error').text('');
                if (res.width && res.height && (res.width < 600 || res.height < 315)) AM.toast('⚠ Ảnh hơi nhỏ (' + res.width + '×' + res.height + '), nên dùng 1200×630', false);
            }).fail(function (x) { setError($f, 'ogImage', 'Tải ảnh thất bại (HTTP ' + x.status + ')'); })
              .always(function () { $btn.prop('disabled', false).text('+ Tải ảnh lên'); });
        });
        $('#am-pm-doc').on('change', function () {
            var file = this.files[0], $f = $('#am-product-form'), fd = new FormData();
            if (!file) return;
            fd.append('file', file);
            $.ajax({ url: AM.url('upload-doc'), type: 'POST', data: fd, processData: false, contentType: false, dataType: 'json' }).done(function (res) {
                if (!res || !res.status) return setError($f, 'documents', (res && res.message) || 'Tải file thất bại');
                var $t = $f.find('[name="documents"]');
                $t.val($.trim($t.val() + '\n' + file.name.replace(/\.pdf$/i, '').replace(/\|/g, ' ') + ' | ' + res.url));
            }).fail(function (x) { setError($f, 'documents', 'Tải file thất bại (HTTP ' + x.status + ')'); });
        });
        $('[data-action="new-product"]').on('click', function () { openProductForm(null); });
        // ?edit=SP001: mở thẳng form sửa (link "Khai báo ngay" từ đơn lắp ráp), cuộn tới khung linh kiện
        var editCode = AM.query('edit');
        if (editCode) {
            AM.lookup('product', { code: editCode }).done(function (res) {
                if (!res.row) return AM.toast('⚠ Không tìm thấy sản phẩm ' + editCode, false);
                if (!byId(products, res.row.id)) products.push(res.row);
                openProductForm(res.row.id);
                var $bom = $('#am-pm-bom');
                setTimeout(function () { $bom[0].scrollIntoView({ block: 'center' }); $bom.find('[data-bom-pick]').trigger('focus'); }, 150);
            });
        }
        $('#am-product-grid').on('click', '[data-edit]', function () { openProductForm($(this).data('edit')); })
            // Bấm vào bất kỳ chỗ nào trên thẻ (trừ các nút) → mở chi tiết sản phẩm
            .on('click', '[data-card]', function (e) {
                if ($(e.target).closest('button, a, input, select, textarea').length) return;
                openProductForm($(this).data('card'));
            })
            .on('click', '[data-bom-edit]', function () { openBomForm(byId(products, $(this).data('bom-edit'))); });
        $('[data-action="new-category"]').on('click', function () {
            var $f = $('#am-category-form');
            $f[0].reset();
            clearErrors($f);
            var active = byId(categories, state.cat);
            $f.find('[name="parentId"]').html('<option value="">— Danh mục cấp 1 —</option>' + categoryOptions(true))
                .val(active ? (active.parent || active.id) : '');
            openModal('#am-category-modal');
        });

        bindBomEditor($('#am-pm-bom-box'), function () { return pmBom; }, renderPmBom);
        $('#am-product-form')
            .on('click', '[data-quick]', function (e) { e.preventDefault(); openQuick($(this).data('quick')); })
            .on('click', '[data-quick-save]', function () { saveQuick($(this).closest('[data-quick-box]').data('quick-box')); })
            .on('click', '[data-quick-cancel]', function () { closeQuick($(this).closest('[data-quick-box]').data('quick-box')); })
            .on('keydown', '[data-quick-box] input', function (e) {
                if (e.key === 'Enter') { e.preventDefault(); saveQuick($(this).closest('[data-quick-box]').data('quick-box')); }
            });
        $('#am-product-form').on('change', '[name="sourceType"],[name="unit"]', renderPmBom).on('input', '[name="cost"]', renderPmBom);
        $('#am-product-form').on('input', '[name="metaTitle"],[name="metaDescription"]', renderCounters)
            .on('input', '[name="metaTitle"],[name="metaDescription"],[name="focusKeyword"],[name="imageAlt"],[name="name"],[name="description"]', renderSeoCheck);
        $('#am-product-form').on('submit', function (e) { e.preventDefault(); saveProduct(); })
            .on('input change', 'input:not([type=file]),select', function () {
                $(this).closest('.am-field').removeClass('has-error').find('.am-field-error').text('');
                renderPreview();
            });
        $('#am-pm-images')
            .on('click', '[data-img-add]', function () { $('#am-pm-file').val('').trigger('click'); })
            .on('click', '[data-img-remove]', function () { dropImage($(this).data('img-remove')); renderImages(); })
            .on('click', '[data-img-cover]', function () {
                var key = $(this).data('img-cover'), img = state.images.filter(function (x) { return x.key === key; })[0];
                dropImage(key);
                state.images.unshift(img);
                renderImages();
            })
            .on('dragstart', '.am-img-tile', function (e) {
                state.dragKey = $(this).data('key');
                e.originalEvent.dataTransfer.effectAllowed = 'move';
                e.originalEvent.dataTransfer.setData('text/plain', state.dragKey);
            })
            .on('dragend', function () { state.dragKey = null; })
            .on('dragover dragenter', function (e) { e.preventDefault(); $(this).addClass('drag'); })
            .on('dragleave drop', function (e) { e.preventDefault(); $(this).removeClass('drag'); })
            .on('drop', function (e) {
                if (!state.dragKey) return addFiles(e.originalEvent.dataTransfer.files);
                var from = state.images.findIndex(function (x) { return x.key === state.dragKey; });
                var target = $(e.target).closest('.am-img-tile').data('key');
                var to = state.images.findIndex(function (x) { return x.key === target; });
                state.dragKey = null;
                if (from < 0 || to < 0 || from === to) return;
                state.images.splice(to, 0, state.images.splice(from, 1)[0]);
                renderImages();
            });
        $('#am-pm-file').on('change', function () { addFiles(this.files); });
        $('#am-category-form').on('submit', function (e) { e.preventDefault(); saveCategory(); });
        $('#am-product-grid').on('click', '[data-order]', function () {
            window.location.href = AM.url('orders', { new: 1, product: $(this).data('order') });
        });
    });
})(jQuery, window.AM);
