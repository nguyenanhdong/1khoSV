/* 1Kho CMS – Nhà cung cấp: danh sách, thêm/sửa, công nợ phải trả (phiếu chi, điều chỉnh, sổ nợ), phiếu trả hàng nhiều dòng */
(function ($, AM) {
    'use strict';

    var cfg = window.AM_SUPPLIER_PAGE || {};
    var suppliers = cfg.suppliers || [], products = cfg.products || [];
    var RETURN_STATUS = {
        pending: ['Chờ gửi', '#b45309', '#fef3c7'],
        sent: ['Đã gửi NCC', '#2563eb', '#dbeafe'],
        done: ['NCC đã nhận', '#059669', '#d1fae5'],
        rejected: ['Bị từ chối', '#ef4444', '#fee2e2']
    };
    var NEXT_STATUS = { pending: ['sent', '✈ Đã gửi (xuất kho)'], sent: ['done', '✓ NCC đã nhận'] };
    var LEDGER_TYPE = {
        'import': ['📥 Nhập hàng', '#b45309'], payment: ['💸 Trả tiền', '#059669'], payment_void: ['⊘ Huỷ phiếu chi', '#dc2626'],
        'return': ['↩ Trả hàng', '#2563eb'], adjust: ['⚖ Điều chỉnh', '#6b7280']
    };
    /** Bảng dòng của phiếu trả: máy + linh kiện, chỉ gợi ý hàng còn tồn, cảnh báo vượt tồn */
    var RETURN_LINES = { kinds: ['product', 'part'], instock: true, stockCheck: true };

    function byId(list, id) {
        return list.filter(function (x) { return x.id === id; })[0] || null;
    }

    function apply(data) {
        if (data && data.suppliers) AM.replace(suppliers, data.suppliers);
        renderGrid();
    }

    function debtBox(s) {
        var debt = s.debt || 0;
        return '<div class="am-sup-debt' + (debt > 0 ? ' owe' : '') + '">' +
            '<div><span>Đang nợ NCC</span><b>' + (debt < 0 ? 'NCC nợ lại ' + AM.money(-debt) : AM.money(debt)) + '</b></div>' +
            '<div class="am-sup-debt-btns">' +
            (debt > 0 ? '<button type="button" class="am-btn am-btn-sm" data-pay="' + s.id + '" style="background:#059669;color:#fff">💸 Chi trả</button>' : '') +
            '<button type="button" class="am-btn am-btn-sm" data-ledger="' + s.id + '" style="background:#fff;color:#374151;border:1px solid #e5e7eb">📒 Sổ nợ</button>' +
            '</div></div>';
    }

    function returnHtml(r) {
        var st = RETURN_STATUS[r.status] || ['', '#6b7280', '#f1f5f9'], next = NEXT_STATUS[r.status];
        return '<div class="am-sup-return">' +
            '<div style="font-weight:600;color:#374151">' + (r.items || []).map(function (i) {
                return (i.itemType === 'part' ? '🔩 ' : '🚜 ') + AM.esc(i.item) + ' × ' + i.qty;
            }).join('<br>') + '</div>' +
            '<div style="color:#9ca3af;margin:2px 0 5px">' + AM.esc(r.id) + ' · ' + AM.esc(r.date) + ' · ' + AM.esc(r.reason || '') +
            (r.total ? ' · ' + AM.money(r.total) + (r.deductDebt ? ' (trừ nợ)' : '') : '') + '</div>' +
            '<div style="display:flex;align-items:center;justify-content:space-between;gap:6px">' + AM.badge(st[0], st[1], st[2], 10) +
            (next ? '<button type="button" data-return-next="' + r.id + '" class="am-sup-next">' + next[1] + '</button>' : '') +
            '</div></div>';
    }

    function renderGrid() {
        $('#am-supplier-grid').html(suppliers.map(function (s) {
            var supplied = products.filter(function (p) { return p.supId === s.id; });
            var returns = s.returns || [], pending = returns.filter(function (r) { return r.status === 'pending'; }).length;
            return '<div class="am-card-lg" style="overflow:hidden">' +
                '<div class="am-dark-gradient" style="padding:16px 18px;display:flex;justify-content:space-between;align-items:flex-start"><div>' +
                '<div style="font-weight:800;color:#fff;font-size:15px">' + AM.esc(s.name) + '</div>' +
                '<div style="font-size:11px;color:rgba(255,255,255,0.5);margin-top:3px">' + AM.esc(s.id) + (s.taxCode ? ' · MST ' + AM.esc(s.taxCode) : '') + '</div></div>' +
                '<button data-edit="' + s.id + '" title="Sửa" style="background:rgba(255,255,255,0.12);border:none;color:#fff;border-radius:6px;padding:4px 8px;cursor:pointer;font-size:11px">✏️</button></div>' +
                '<div style="padding:14px 16px">' + debtBox(s) +
                '<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:12px">' +
                AM.info('📞', 'Liên hệ', s.contact) + AM.info('📍', 'Địa chỉ', s.address) + '</div>' +
                (s.email ? '<div style="font-size:11px;color:#6b7280;margin:-4px 0 10px">✉ ' + AM.esc(s.email) + '</div>' : '') +
                '<div style="font-size:11px;font-weight:700;color:#6b7280;margin-bottom:7px">SẢN PHẨM CUNG CẤP</div>' +
                '<div style="display:flex;flex-wrap:wrap;gap:5px;margin-bottom:12px">' +
                (supplied.length ? supplied.slice(0, 12).map(function (p) {
                    return '<span style="background:#f1f5f9;color:#374151;padding:3px 8px;border-radius:6px;font-size:11px;font-weight:600">' + AM.esc(p.name) + '</span>';
                }).join('') + (supplied.length > 12 ? '<span style="font-size:11px;color:#9ca3af">+' + (supplied.length - 12) + '</span>' : '')
                    : '<span style="font-size:11px;color:#9ca3af">Chưa có sản phẩm</span>') + '</div>' +
                (pending ? '<div style="background:#fef3c7;border-radius:8px;padding:8px 10px;margin-bottom:8px;font-size:12px;color:#b45309">⚠ ' + pending + ' phiếu trả hàng đang chờ gửi</div>' : '') +
                (returns.length ? '<div style="margin-bottom:10px">' + returns.slice(0, 5).map(returnHtml).join('') + '</div>' : '') +
                '<div style="display:flex;gap:7px">' +
                (AM.canOpen('inventory') ? '<button class="am-btn" data-import="' + s.id + '" style="flex:1;padding:8px 6px;white-space:nowrap">📦 Nhập hàng</button>' : '') +
                '<button class="am-btn" data-return="' + s.id + '" style="flex:1;padding:8px 6px;white-space:nowrap;background:#f59e0b;color:#0f2027">↩ Trả hàng</button>' +
                '</div></div></div>';
        }).join('') || '<div class="am-empty" style="padding:30px">Chưa có nhà cung cấp</div>');
    }

    function openSupplierForm(s) {
        AM.form.open({
            title: s ? '✏️ Sửa nhà cung cấp ' + s.id : '🏭 Thêm nhà cung cấp',
            width: 560,
            submitLabel: s ? '💾 Cập nhật' : '💾 Lưu nhà cung cấp',
            fields: [
                { name: 'code', label: 'Mã NCC', readonly: true },
                { name: 'taxCode', label: 'Mã số thuế', placeholder: '10 số' },
                { name: 'name', label: 'Tên nhà cung cấp', required: true, full: true, placeholder: 'VD: Shibaura Vietnam' },
                { name: 'contact', label: 'Số điện thoại', type: 'tel', required: true, placeholder: 'VD: 028.1234.5678' },
                { name: 'email', label: 'Email', type: 'email', placeholder: 'VD: sales@shibaura.vn' },
                { name: 'address', label: 'Địa chỉ', full: true, placeholder: 'VD: Q.1, TP.HCM' }
            ],
            values: s ? $.extend({ code: s.id }, s) : { code: AM.nextCode(suppliers, 'NCC', 2) },
            validate: function (v) {
                var e = {}, name = v.name.toLowerCase();
                if (v.name && suppliers.some(function (x) { return x.name.toLowerCase() === name && (!s || x.id !== s.id); })) e.name = 'Nhà cung cấp đã tồn tại';
                if (v.contact && !/^[\d.\s-]{8,15}$/.test(v.contact)) e.contact = 'Số điện thoại không hợp lệ';
                if (v.email && !AM.isEmail(v.email)) e.email = 'Email không hợp lệ';
                if (v.taxCode && !/^\d{10}(-\d{3})?$/.test(v.taxCode)) e.taxCode = 'Mã số thuế gồm 10 số (hoặc 10 số-3 số)';
                return e;
            },
            onSubmit: function (v) {
                return AM.api('supplier.save', $.extend({}, v, { id: s ? s.id : '' })).done(apply);
            }
        });
    }

    /** Phiếu trả hàng NCC: nhiều dòng (máy + linh kiện); chọn trừ vào công nợ NCC khi NCC nhận hàng */
    function openReturnForm(s) {
        var api = AM.form.open({
            title: '↩ Phiếu trả hàng — ' + s.name,
            sub: 'Phiếu ở trạng thái Chờ gửi; khi bấm "Đã gửi" hệ thống tự xuất kho',
            width: 760,
            submitLabel: '💾 Tạo phiếu trả',
            submitColor: '#f59e0b',
            fields: [
                { name: 'lines', type: 'html', html: '<div class="am-field am-field-full" data-field="lines"><label>Hàng trả <span class="am-req">*</span></label>' +
                    AM.lx.html(RETURN_LINES) + '<div class="am-field-error"></div></div>' },
                { name: 'deductDebt', label: 'Xử lý công nợ', type: 'select', required: true, full: true,
                  options: [['1', '➖ Trừ vào công nợ NCC khi NCC nhận hàng (theo giá vốn)'], ['0', '🔁 Đổi hàng / NCC hoàn tiền riêng — không trừ nợ']] },
                { name: 'reason', label: 'Lý do trả hàng', type: 'textarea', required: true, full: true, placeholder: 'VD: Lỗi kỹ thuật từ nhà sản xuất, giao sai model...' }
            ],
            values: { deductDebt: (s.debt || 0) > 0 ? '1' : '0' },
            validate: function () {
                var r = AM.lx.read($lx());
                if (r.error) return { lines: r.error };
                return r.lines.length ? {} : { lines: 'Vui lòng thêm ít nhất một dòng hàng' };
            },
            onSubmit: function (v) {
                return AM.api('supplier.return', { supplierId: s.id, lines: AM.lx.read($lx()).lines, deductDebt: v.deductDebt, reason: v.reason }).done(apply);
            }
        });
        function $lx() { return api.$form.find('.am-lx'); }
        AM.lx.init($lx(), $.extend({ defaultKind: 'product' }, RETURN_LINES));
    }

    /** Chi trả NCC (phiếu chi) */
    function openPayForm(s) {
        var methods = AM.data.paidMethods || [], debt = s.debt || 0;
        AM.form.open({
            title: '💸 Chi trả nhà cung cấp — ' + s.name,
            sub: 'Đang nợ ' + AM.money(debt),
            width: 500,
            submitLabel: '💾 Ghi phiếu chi',
            submitColor: '#059669',
            fields: [
                { name: 'amount', label: 'Số tiền trả (đ)', type: 'money', min: 1, max: debt, required: true,
                  hintHtml: '<a href="javascript:;" data-pay-all style="color:#2563eb;font-weight:700">Trả hết ' + AM.esc(AM.money(debt)) + '</a>' },
                { name: 'date', label: 'Ngày trả', type: 'date', required: true },
                { name: 'method', label: 'Hình thức', type: 'select', required: true, options: methods.map(function (m) { return [m, m]; }) },
                { name: 'note', label: 'Ghi chú', placeholder: 'Số UNC, hoá đơn NCC...' }
            ],
            values: { date: AM.isoToday(), method: methods[0] || '' },
            onChange: function (api) {
                var a = Math.min(+api.get('amount') || 0, debt);
                api.preview('<div style="background:#f8fafc;border-radius:8px;padding:10px 14px;font-size:12px;color:#374151">Còn nợ sau khi trả: <b style="color:' +
                    (debt - a > 0 ? '#b45309' : '#059669') + '">' + AM.money(debt - a) + '</b></div>');
            },
            onSubmit: function (v) {
                return AM.api('supplier.pay', $.extend({ supplierId: s.id }, v)).done(apply);
            }
        }).$form.on('click', '[data-pay-all]', function () {
            $(this).closest('form').find('[name="amount"]').val(debt).trigger('input');
        });
    }

    /** Điều chỉnh công nợ: số dư đầu kỳ, chiết khấu, đối chiếu cuối tháng... */
    function openAdjustForm(s) {
        AM.form.open({
            title: '⚖ Điều chỉnh công nợ — ' + s.name,
            sub: 'Đang nợ ' + AM.money(s.debt || 0) + ' · dùng cho số dư đầu kỳ, chiết khấu NCC, đối chiếu',
            width: 500,
            submitLabel: '💾 Ghi điều chỉnh',
            fields: [
                { name: 'direction', label: 'Loại', type: 'select', required: true, full: true,
                  options: [['up', '➕ Tăng nợ (VD: nợ đầu kỳ chưa nhập lên hệ thống)'], ['down', '➖ Giảm nợ (VD: NCC chiết khấu, đối chiếu lệch)']] },
                { name: 'amount', label: 'Số tiền (đ)', type: 'money', min: 1, required: true },
                { name: 'date', label: 'Ngày', type: 'date', required: true },
                { name: 'note', label: 'Lý do', type: 'textarea', required: true, full: true, placeholder: 'VD: Số dư nợ đầu kỳ theo biên bản đối chiếu 30/11/2026' }
            ],
            values: { direction: 'up', date: AM.isoToday() },
            onSubmit: function (v) {
                return AM.api('supplier.adjust', $.extend({ supplierId: s.id }, v)).done(apply);
            }
        });
    }

    /** Sổ công nợ: mọi phát sinh + phiếu chi (huỷ được, có lý do) */
    function openLedger(s) {
        var log = s.debtLog || [], pays = s.payments || [];
        var html = '<div class="am-row-between" style="margin-bottom:10px"><div style="font-size:13px">Đang nợ: <b style="font-size:16px;color:#b45309">' + AM.money(s.debt || 0) + '</b></div>' +
            '<button type="button" class="am-btn am-btn-sm" data-adjust="' + s.id + '">⚖ Điều chỉnh</button></div>' +
            '<div class="am-label" style="margin-bottom:6px">PHÁT SINH CÔNG NỢ</div>' +
            (log.length ? '<div style="overflow-x:auto"><table class="am-mini-table"><tr class="h"><td>Ngày</td><td>Loại</td><td>Diễn giải</td><td class="r">Số tiền</td><td class="r">Còn nợ</td></tr>' +
                log.map(function (l) {
                    var t = LEDGER_TYPE[l.type] || [l.type, '#6b7280'];
                    return '<tr><td style="white-space:nowrap">' + AM.esc(l.date) + '</td><td style="white-space:nowrap;color:' + t[1] + ';font-weight:700">' + t[0] + '</td>' +
                        '<td>' + AM.esc(l.note || '') + '<div class="am-mini-sub">' + AM.esc(l.by || '') + '</div></td>' +
                        '<td class="r b" style="color:' + (l.amount > 0 ? '#b45309' : '#059669') + '">' + (l.amount > 0 ? '+' : '−') + AM.money(Math.abs(l.amount)) + '</td>' +
                        '<td class="r">' + AM.money(l.balance) + '</td></tr>';
                }).join('') + '</table></div>'
                : '<div style="font-size:12px;color:#9ca3af;padding:6px 0">Chưa có phát sinh</div>') +
            '<div class="am-label" style="margin:14px 0 6px">PHIẾU CHI</div>' +
            (pays.length ? pays.map(function (p) {
                return '<div class="am-pay' + (p.voided ? ' voided' : '') + '"><div class="am-pay-main"><b>' + AM.money(p.amount) + '</b><span>' + AM.esc(p.date) + ' · ' + AM.esc(p.method) + '</span>' +
                    (!p.voided ? '<button type="button" class="am-pay-void" data-sp-void="' + AM.esc(p.code) + '" title="Huỷ phiếu chi">⊘</button>' : '') + '</div>' +
                    '<div class="am-pay-sub">' + AM.esc(p.code) + (p.voucher ? ' · phiếu nhập ' + AM.esc(p.voucher) : '') + ' · ' + AM.esc(p.by || '—') + (p.note ? ' · ' + AM.esc(p.note) : '') + '</div>' +
                    (p.voided ? '<div class="am-pay-void-note">Đã huỷ bởi ' + AM.esc(p.voidedBy || '—') + ': ' + AM.esc(p.voidReason || '') + '</div>' : '') + '</div>';
            }).join('') : '<div style="font-size:12px;color:#9ca3af;padding:6px 0">Chưa có phiếu chi</div>');
        AM.form.open({
            title: '📒 Sổ công nợ — ' + s.name,
            width: 720,
            submitLabel: '💸 Chi trả',
            submitColor: '#059669',
            fields: [{ name: 'ledger', type: 'html', html: html }],
            onSubmit: function () {
                if (!((s.debt || 0) > 0)) { AM.toast('Không còn nợ nhà cung cấp này', false); return false; }
                setTimeout(function () { openPayForm(s); }, 0);
            }
        }).$form.on('click', '[data-adjust]', function () {
            openAdjustForm(s);
        }).on('click', '[data-sp-void]', function () {
            var code = $(this).data('sp-void'), pay = pays.filter(function (p) { return p.code === code; })[0];
            AM.form.open({
                title: '⊘ Huỷ phiếu chi ' + code,
                sub: s.name + ' · ' + AM.money(pay.amount) + ' · ' + pay.method + ' · ngày ' + pay.date,
                width: 460,
                submitLabel: '⊘ Huỷ phiếu chi',
                submitColor: '#dc2626',
                fields: [{ name: 'reason', label: 'Lý do huỷ', type: 'textarea', required: true, full: true, placeholder: 'VD: Nhập nhầm số tiền...' }],
                onSubmit: function (v) { return AM.api('supplier.payVoid', { code: code, reason: v.reason }).done(apply); }
            });
        });
    }

    $(function () {
        renderGrid();

        $('[data-action="new-supplier"]').on('click', function () { openSupplierForm(null); });
        $('#am-supplier-grid')
            .on('click', '[data-edit]', function () { openSupplierForm(byId(suppliers, $(this).data('edit'))); })
            .on('click', '[data-return]', function () { openReturnForm(byId(suppliers, $(this).data('return'))); })
            .on('click', '[data-pay]', function () { openPayForm(byId(suppliers, $(this).data('pay'))); })
            .on('click', '[data-ledger]', function () { openLedger(byId(suppliers, $(this).data('ledger'))); })
            .on('click', '[data-import]', function () {
                window.location.href = AM.url('inventory', { import: 1, supplier: $(this).data('import') });
            })
            .on('click', '[data-return-next]', function () {
                var $btn = $(this).prop('disabled', true);
                AM.api('supplier.returnNext', { id: $btn.data('return-next') }).done(apply).always(function () { $btn.prop('disabled', false); });
            });
    });
})(jQuery, window.AM);
